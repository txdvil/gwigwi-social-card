<?php
/**
 * Posting langsung ke TikTok & Pinterest lewat Zernio (API v2), tanpa n8n.
 *
 * Alur: dispatch() membuat 1 post terjadwal (±1 menit lagi) per platform, lalu check() lewat WP-Cron
 * membaca hasilnya dan menulisnya ke Riwayat di kotak Social Card.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GWSC_Zernio {

	const API       = 'https://api.zernio.com/v2';
	const META      = '_gwsc_zernio';
	const CACHE     = 'gwsc_zernio_data';
	const SOUNDS    = 'gwsc_zernio_sounds';
	const PLATFORMS = array( 'tiktok', 'pinterest' );

	/** Jeda (menit) kirim ulang saat Zernio tidak bisa dihubungi. */
	const RETRY = array( 2, 5, 15 );
	/** Jeda (menit) antar pengecekan hasil. Total ±28 jam: post di atas batas harian TikTok ditahan lalu terbit sendiri. */
	const CHECKS = array( 3, 5, 10, 30, 60, 120, 240, 480, 720 );

	public static function init() {
		add_action( 'gwsc_zernio_send', array( __CLASS__, 'attempt' ), 10, 2 );
		add_action( 'gwsc_zernio_check', array( __CLASS__, 'check' ), 10, 2 );
	}

	public static function deactivate() {
		wp_unschedule_hook( 'gwsc_zernio_send' );
		wp_unschedule_hook( 'gwsc_zernio_check' );
	}

	public static function label( $platform ) {
		return 'tiktok' === $platform ? 'TikTok' : 'Pinterest';
	}

	/* ------------------------------------------------------------------ */
	/* Konfigurasi                                                         */
	/* ------------------------------------------------------------------ */

	public static function key() {
		if ( defined( 'GWSC_ZERNIO_KEY' ) && GWSC_ZERNIO_KEY ) {
			return (string) GWSC_ZERNIO_KEY;
		}
		return (string) GWSC_Plugin::get( 'zernio_key' );
	}

	public static function valid_key( $key ) {
		return (bool) preg_match( '/^sk_[A-Za-z0-9_-]{10,}$/', (string) $key );
	}

	/** Platform ini dicentang DAN dikirim lewat Zernio? */
	public static function wants( $platform ) {
		$t = GWSC_Plugin::targets();
		if ( empty( $t[ $platform ] ) ) {
			return false;
		}
		return 'tiktok' === $platform || ( 'pinterest' === $platform && 'zernio' === GWSC_Plugin::get( 'pin_via' ) );
	}

	public static function enabled() {
		return self::wants( 'tiktok' ) || self::wants( 'pinterest' );
	}

	/** Akun yang dipilih di pengaturan. Tidak pernah ditebak: satu Zernio bisa berisi akun beberapa website. */
	public static function account_id( $platform ) {
		return (string) GWSC_Plugin::get( 'tiktok' === $platform ? 'zernio_tiktok' : 'zernio_pinterest' );
	}

	/** @return true|WP_Error */
	public static function ready( $platform ) {
		if ( '' === self::key() ) {
			return new WP_Error( 'gwsc_zernio_key', 'API key Zernio belum diisi di Settings → GwiGwi Social Card.' );
		}
		if ( '' === self::account_id( $platform ) ) {
			return new WP_Error( 'gwsc_zernio_acc', 'Akun ' . self::label( $platform ) . ' Zernio belum dipilih di Settings → GwiGwi Social Card.' );
		}
		if ( 'pinterest' === $platform && '' === (string) GWSC_Plugin::get( 'zernio_board' ) ) {
			return new WP_Error( 'gwsc_zernio_board', 'Board Pinterest belum dipilih di Settings → GwiGwi Social Card.' );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* HTTP                                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array|WP_Error Isi JSON + '_location'. Data WP_Error: status, code, retry.
	 */
	public static function request( $method, $path, $body = null, $idempotency = '' ) {
		$args = array(
			'method'  => $method,
			'timeout' => 25,
			'headers' => array(
				'Authorization' => 'Bearer ' . self::key(),
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		if ( '' !== $idempotency ) {
			$args['headers']['Idempotency-Key'] = $idempotency;
		}
		$res = wp_remote_request( self::API . $path, $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'gwsc_zernio_http', 'Gagal menghubungi Zernio: ' . $res->get_error_message(), array( 'status' => 0, 'code' => '', 'retry' => true ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$json   = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $status >= 200 && $status < 300 ) {
			$json              = is_array( $json ) ? $json : array();
			$json['_location'] = (string) wp_remote_retrieve_header( $res, 'location' );
			return $json;
		}
		$err  = is_array( $json ) && isset( $json['error'] ) && is_array( $json['error'] ) ? $json['error'] : array();
		$code = isset( $err['code'] ) ? (string) $err['code'] : '';
		$msg  = isset( $err['message'] ) ? (string) $err['message'] : 'HTTP ' . $status;
		if ( 401 === $status && 'reconnect_required' !== $code ) {
			$msg = 'API key ditolak. Cek API key di pengaturan. (' . $msg . ')';
		} elseif ( in_array( $code, array( 'reconnect_required', 'account_reconnect_required' ), true ) ) {
			$msg = 'Akun perlu disambungkan ulang di zernio.com. (' . $msg . ')';
		} elseif ( 'duplicate_content' === $code ) {
			$msg = 'Konten yang sama sudah diposting dalam 24 jam terakhir.';
		}
		return new WP_Error(
			'gwsc_zernio_api',
			'Zernio: ' . mb_substr( $msg, 0, 300 ),
			array(
				'status' => $status,
				'code'   => $code,
				'retry'  => $status >= 500 || 429 === $status || 'idempotency_conflict' === $code || ! empty( $err['retryable'] ),
			)
		);
	}

	/** Ambil semua baris dari endpoint daftar (maks 10 halaman). */
	private static function all( $path ) {
		$rows   = array();
		$cursor = '';
		for ( $i = 0; $i < 10; $i++ ) {
			$r = self::request( 'GET', $path . ( $cursor ? ( false === strpos( $path, '?' ) ? '?' : '&' ) . 'cursor=' . rawurlencode( $cursor ) : '' ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$rows   = array_merge( $rows, isset( $r['data'] ) && is_array( $r['data'] ) ? $r['data'] : array() );
			$cursor = ! empty( $r['pagination']['hasMore'] ) && ! empty( $r['pagination']['nextCursor'] ) ? (string) $r['pagination']['nextCursor'] : '';
			if ( '' === $cursor ) {
				break;
			}
		}
		return $rows;
	}

	/* ------------------------------------------------------------------ */
	/* Daftar akun & board (disimpan supaya halaman pengaturan cepat)       */
	/* ------------------------------------------------------------------ */

	/** Data tersimpan untuk API key yang sekarang; kosong kalau belum pernah dimuat. */
	public static function data() {
		$d = get_option( self::CACHE, array() );
		return is_array( $d ) && isset( $d['key'] ) && hash_equals( (string) $d['key'], self::key_hash() ) ? $d : array();
	}

	private static function key_hash() {
		return wp_hash( self::key() );
	}

	/** @return true|WP_Error */
	public static function refresh() {
		if ( '' === self::key() ) {
			return new WP_Error( 'gwsc_zernio_key', 'API key Zernio belum diisi.' );
		}
		$rows = self::all( '/accounts?platforms=tiktok,pinterest&limit=100' );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$acc    = array();
		$boards = array();
		foreach ( $rows as $a ) {
			if ( empty( $a['id'] ) || ! in_array( $a['platform'] ?? '', self::PLATFORMS, true ) ) {
				continue;
			}
			$acc[] = array(
				'id'        => (string) $a['id'],
				'platform'  => (string) $a['platform'],
				'name'      => (string) ( $a['username'] ?? ( $a['displayName'] ?? $a['id'] ) ),
				'reconnect' => ! empty( $a['needsReconnection'] ) || 'connected' !== ( $a['status'] ?? 'connected' ),
			);
			if ( 'pinterest' === $a['platform'] ) {
				$list = self::all( '/accounts/' . rawurlencode( $a['id'] ) . '/destinations' );
				if ( is_wp_error( $list ) ) {
					return $list;
				}
				foreach ( $list as $b ) {
					if ( ! empty( $b['id'] ) && 'PROTECTED' !== ( $b['privacy'] ?? '' ) ) {
						$boards[] = array(
							'id'      => (string) $b['id'],
							'name'    => (string) ( $b['name'] ?? $b['id'] ),
							'account' => (string) $a['id'],
							'secret'  => 'SECRET' === ( $b['privacy'] ?? '' ),
						);
					}
				}
			}
		}
		update_option( self::CACHE, array( 'key' => self::key_hash(), 'time' => time(), 'accounts' => $acc, 'boards' => $boards ), false );
		return true;
	}

	public static function accounts( $platform ) {
		$d = self::data();
		return array_values(
			array_filter(
				$d['accounts'] ?? array(),
				function ( $a ) use ( $platform ) {
					return $a['platform'] === $platform;
				}
			)
		);
	}

	public static function boards() {
		$d = self::data();
		return $d['boards'] ?? array();
	}

	/* ------------------------------------------------------------------ */
	/* Musik TikTok (Commercial Music Library)                             */
	/* ------------------------------------------------------------------ */

	/** auto = dipilih TikTok, random = acak dari lagu tren, picks = acak dari lagu yang dicentang, none = tanpa musik. */
	public static function music_mode() {
		$m = (string) GWSC_Plugin::get( 'tt_music_mode' );
		if ( in_array( $m, array( 'auto', 'random', 'picks', 'own', 'none' ), true ) ) {
			return $m;
		}
		return GWSC_Plugin::get( 'tt_music' ) ? 'auto' : 'none';
	}

	/**
	 * 100 lagu tren (disimpan 24 jam). Saat gagal memuat, daftar lama untuk negara yang sama tetap dipakai.
	 *
	 * @return array<int,array{id:string,name:string,artist:string,sec:int,genres:string[],preview:string}>|WP_Error
	 */
	public static function sounds() {
		$acc = self::account_id( 'tiktok' );
		if ( '' === self::key() || '' === $acc ) {
			return new WP_Error( 'gwsc_zernio_acc', 'Akun TikTok Zernio belum dipilih.' );
		}
		$country = (string) GWSC_Plugin::get( 'tt_country' );
		$c       = get_option( self::SOUNDS, array() );
		$c       = is_array( $c ) && ( $c['for'] ?? '' ) === $acc . $country ? $c : array();
		if ( ! empty( $c['rows'] ) && time() - (int) $c['time'] < DAY_IN_SECONDS ) {
			return $c['rows'];
		}
		$r = self::request( 'GET', '/accounts/' . rawurlencode( $acc ) . '/sounds' . ( '' !== $country ? '?countryCode=' . rawurlencode( $country ) : '' ) );
		if ( is_wp_error( $r ) || empty( $r['data'] ) ) {
			if ( ! empty( $c['rows'] ) ) {
				return $c['rows'];
			}
			return is_wp_error( $r ) ? $r : new WP_Error( 'gwsc_zernio_sounds', 'Daftar lagu TikTok kosong.' );
		}
		$rows = array();
		foreach ( $r['data'] as $x ) {
			// ID klip yang dipakai: ID lagu penuh bisa "tidak tersedia" di sebagian negara.
			if ( empty( $x['clip']['id'] ) ) {
				continue;
			}
			$rows[] = array(
				'id'      => (string) $x['clip']['id'],
				'name'    => sanitize_text_field( (string) ( $x['name'] ?? '' ) ),
				'artist'  => sanitize_text_field( (string) ( $x['artist'] ?? '' ) ),
				'sec'     => (int) ( $x['clip']['durationSec'] ?? 0 ),
				'genres'  => array_values( array_map( 'strval', (array) ( $x['genres'] ?? array() ) ) ),
				'preview' => esc_url_raw( (string) ( $x['clip']['previewUrl'] ?? '' ) ),
			);
		}
		update_option( self::SOUNDS, array( 'for' => $acc . $country, 'time' => time(), 'rows' => $rows ), false );
		return $rows;
	}

	/** Lagu tren yang boleh dipilih acak. Tanpa filter genre: lagu anak, lagu rohani, dan yang tak bergenre (sering efek suara) dilewati. */
	public static function pool( $rows, $genre ) {
		return array_values(
			array_filter(
				$rows,
				function ( $s ) use ( $genre ) {
					return '' !== $genre ? in_array( $genre, $s['genres'], true ) : $s['genres'] && ! array_intersect( $s['genres'], array( 'ALL', 'CHILDHOOD', 'DEVOTIONAL' ) );
				}
			)
		);
	}

	/** Pilih lagu untuk satu post, menghindari yang baru dipakai. @return array{id:string,name:string}|null null = serahkan ke TikTok. */
	public static function pick_sound( $video = false ) {
		$mode = self::music_mode();
		if ( $video && ( 'auto' === $mode || ( 'picks' === $mode && ! GWSC_Plugin::get( 'tt_picks' ) ) ) ) {
			// TikTok hanya bisa memilihkan lagu untuk foto; untuk video diambil acak dari lagu tren.
			$mode = 'random';
		}
		$list = array();
		if ( 'picks' === $mode ) {
			foreach ( (array) GWSC_Plugin::get( 'tt_picks' ) as $id => $name ) {
				$list[] = array( 'id' => (string) $id, 'name' => (string) $name );
			}
		} elseif ( 'random' === $mode ) {
			$rows = self::sounds();
			if ( ! is_wp_error( $rows ) ) {
				$pool = self::pool( $rows, (string) GWSC_Plugin::get( 'tt_genre' ) );
				foreach ( $pool ? $pool : self::pool( $rows, '' ) as $s ) {
					$list[] = array( 'id' => $s['id'], 'name' => $s['name'] . ' – ' . $s['artist'] );
				}
			}
		}
		if ( ! $list ) {
			return null;
		}
		$used  = array_map( 'strval', (array) get_option( 'gwsc_zernio_used', array() ) );
		$avoid = array_slice( $used, 0, min( 20, count( $list ) - 1 ) );
		$fresh = array_values(
			array_filter(
				$list,
				function ( $s ) use ( $avoid ) {
					return ! in_array( $s['id'], $avoid, true );
				}
			)
		);
		$s     = $fresh[ wp_rand( 0, count( $fresh ) - 1 ) ];
		update_option( 'gwsc_zernio_used', array_slice( array_values( array_unique( array_merge( array( $s['id'] ), $used ) ) ), 0, 20 ), false );
		return $s;
	}

	/* ------------------------------------------------------------------ */
	/* Isi postingan                                                       */
	/* ------------------------------------------------------------------ */

	/** Hashtag dari tag lalu kategori artikel: "HP Gaming" → #HPGaming. */
	public static function hashtags( $post, $max = 5 ) {
		$out = array();
		foreach ( array( 'post_tag', 'category' ) as $tax ) {
			$terms = get_the_terms( $post, $tax );
			if ( ! $terms || is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				if ( in_array( $term->slug, array( 'uncategorized', 'tak-berkategori' ), true ) ) {
					continue;
				}
				$tag = '';
				foreach ( preg_split( '/[^\p{L}\p{N}]+/u', html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY ) as $w ) {
					$tag .= mb_strtoupper( mb_substr( $w, 0, 1 ) ) . mb_substr( $w, 1 );
				}
				// Hashtag yang isinya angka saja tidak bisa diklik.
				if ( '' === $tag || mb_strlen( $tag ) > 40 || preg_match( '/^\d+$/', $tag ) ) {
					continue;
				}
				$out[ mb_strtolower( $tag ) ] = '#' . $tag;
			}
		}
		return array_slice( array_values( $out ), 0, max( 0, (int) $max ) );
	}

	/** Potong di batas kata. */
	public static function cut( $s, $max ) {
		$s = trim( (string) $s );
		if ( mb_strlen( $s ) <= $max ) {
			return $s;
		}
		$c  = mb_substr( $s, 0, $max - 1 );
		$sp = mb_strrpos( $c, ' ' );
		if ( $sp && $sp > $max * 0.6 ) {
			$c = mb_substr( $c, 0, $sp );
		}
		return rtrim( $c, " \t\n.,:;-–—" ) . '…';
	}

	public static function fill( $template, $post, $max ) {
		$make = function ( $excerpt ) use ( $template, $post ) {
			$s = strtr(
				(string) $template,
				array(
					'{judul}'     => GWSC_Plugin::clean( get_the_title( $post ) ),
					'{ringkasan}' => $excerpt,
					'{url}'       => get_permalink( $post ),
					'{situs}'     => preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
					'{hashtag}'   => implode( ' ', self::hashtags( $post ) ),
				)
			);
			return trim( preg_replace( "/\n{3,}/", "\n\n", str_replace( "\r", '', $s ) ) );
		};
		$excerpt = GWSC_Plugin::excerpt( $post );
		$text    = $make( $excerpt );
		$over    = mb_strlen( $text ) - $max;
		if ( $over > 0 && mb_strlen( $excerpt ) - $over > 40 ) {
			// Ringkasan yang dipendekkan, supaya hashtag & ajakan di akhir tidak terpotong.
			$text = $make( self::cut( $excerpt, mb_strlen( $excerpt ) - $over ) );
		}
		return self::cut( $text, $max );
	}

	/** Body POST /v2/posts untuk satu platform. */
	public static function body( $post, $card, $platform, $sound = null, $video = null ) {
		$title = GWSC_Plugin::clean( get_the_title( $post ) );
		$image = function ( $url ) {
			return array( 'type' => 'image', 'url' => $url );
		};
		if ( 'tiktok' === $platform && $video ) {
			$media    = array( array( 'type' => 'video', 'url' => $video['url'] ) );
			$template = (string) GWSC_Plugin::get( 'tt_caption' );
			// Video tidak punya kolom judul: judul jadi baris pertama caption.
			$content = self::fill( ( false === strpos( $template, '{judul}' ) ? "{judul}\n\n" : '' ) . $template, $post, 2000 );
			$opts    = array(
				'privacyLevel'            => 'PUBLIC_TO_EVERYONE',
				'allowComment'            => (bool) GWSC_Plugin::get( 'tt_comment' ),
				'allowDuet'               => true,
				'allowStitch'             => true,
				'videoCoverTimestampMs'   => 3000, // judul & ringkasan sudah tampil penuh
				'contentPreviewConfirmed' => true,
				'expressConsentGiven'     => true,
				'draft'                   => 'draft' === GWSC_Plugin::get( 'tt_mode' ),
			);
			if ( $sound ) {
				$opts['videoOriginalSoundVolume'] = 0;
				$opts['musicSoundInfo']           = array(
					'musicSoundId'     => $sound['id'],
					'musicSoundVolume' => 100,
					'musicSoundStart'  => 0,
					'musicSoundEnd'    => 1000 * max( 5, min( 30, (int) GWSC_Plugin::get( 'story_duration' ) ) ),
				);
			}
		} elseif ( 'tiktok' === $platform ) {
			$media = array( $image( $card['url'] ) );
			foreach ( ! empty( $card['carousel'] ) ? $card['carousel'] : array() as $s ) {
				$media[] = $image( $s['url'] );
			}
			// Zernio membuang kata berawalan # dari judul TikTok, jadi tandanya saja yang dihapus.
			$content = self::cut( str_replace( '#', '', $title ), 90 );
			$opts    = array(
				'privacyLevel'            => 'PUBLIC_TO_EVERYONE',
				'allowComment'            => (bool) GWSC_Plugin::get( 'tt_comment' ),
				'photoCoverIndex'         => 0,
				'description'             => self::fill( GWSC_Plugin::get( 'tt_caption' ), $post, 2000 ),
				'autoAddMusic'            => 'none' !== self::music_mode(),
				'contentPreviewConfirmed' => true,
				'expressConsentGiven'     => true,
				'draft'                   => 'draft' === GWSC_Plugin::get( 'tt_mode' ),
			);
			if ( $sound ) {
				$opts['autoAddMusic']   = false;
				$opts['musicSoundInfo'] = array( 'musicSoundId' => $sound['id'] );
			}
		} else {
			// Lewat Zernio satu pin = satu gambar (carousel pin tidak didukung).
			$media   = array( $image( ! empty( $card['pin_url'] ) ? $card['pin_url'] : $card['url'] ) );
			$content = self::fill( GWSC_Plugin::get( 'pin_caption' ), $post, 500 );
			$opts    = array(
				'boardId' => (string) GWSC_Plugin::get( 'zernio_board' ),
				'title'   => self::cut( $title, 100 ),
				'link'    => get_permalink( $post ),
			);
		}
		$body = array(
			'content'      => $content,
			'mediaItems'   => array_slice( $media, 0, 35 ),
			'platforms'    => array(
				array(
					'platform'        => $platform,
					'accountId'       => self::account_id( $platform ),
					'platformOptions' => $opts,
				),
			),
			// Terjadwal 1 menit lagi: Zernio langsung menjawab, tanpa menunggu proses upload.
			'scheduledFor' => gmdate( 'Y-m-d\TH:i:s\Z', time() + MINUTE_IN_SECONDS ),
			'timezone'     => 'UTC',
		);
		return (array) apply_filters( 'gwsc_zernio_body', $body, $post, $platform );
	}

	/* ------------------------------------------------------------------ */
	/* Kirim & cek hasil                                                   */
	/* ------------------------------------------------------------------ */

	private static function state( $post_id, $platform ) {
		$all = get_post_meta( $post_id, self::META, true );
		return is_array( $all ) && isset( $all[ $platform ] ) ? $all[ $platform ] : array();
	}

	private static function save( $post_id, $platform, $state ) {
		$all              = get_post_meta( $post_id, self::META, true );
		$all              = is_array( $all ) ? $all : array();
		$all[ $platform ] = $state;
		// wp_slash: update_post_meta membuang garis miring terbalik.
		update_post_meta( $post_id, self::META, wp_slash( $all ) );
	}

	private static function later( $hook, $post_id, $platform, $minutes ) {
		$args = array( (int) $post_id, $platform );
		wp_clear_scheduled_hook( $hook, $args );
		wp_schedule_single_event( time() + $minutes * MINUTE_IN_SECONDS, $hook, $args );
	}

	/**
	 * Kirim artikel ke semua platform Zernio yang aktif.
	 *
	 * @param bool $force true = kirim lagi walau sudah pernah (tombol Kirim ulang).
	 * @return array<string,true|WP_Error>
	 */
	public static function dispatch( $post_id, $card, $force = false, $only = '' ) {
		$post = get_post( $post_id );
		$out  = array();
		// Pinterest dulu: render video TikTok butuh waktu.
		foreach ( array_reverse( self::PLATFORMS ) as $p ) {
			if ( ( '' !== $only && $only !== $p ) || ! self::wants( $p ) || ( ! $force && self::state( $post_id, $p ) ) ) {
				continue; // tidak aktif, atau sudah dikirim (mis. proses diulang karena n8n gagal)
			}
			$ok = self::ready( $p );
			if ( is_wp_error( $ok ) ) {
				GWSC_Plugin::log( $post_id, $p, 'error', $ok->get_error_message() );
				$out[ $p ] = $ok;
				continue;
			}
			wp_clear_scheduled_hook( 'gwsc_zernio_send', array( (int) $post_id, $p ) );
			wp_clear_scheduled_hook( 'gwsc_zernio_check', array( (int) $post_id, $p ) );
			$video = null;
			$c     = $card;
			if ( 'tiktok' === $p && 'photo' !== GWSC_Plugin::get( 'tt_format' ) ) {
				$story = GWSC_Plugin::build_story( $post_id, false, 'tiktok' );
				if ( is_wp_error( $story ) ) {
					GWSC_Plugin::log( $post_id, $p, 'error', 'Video gagal dibuat: ' . $story->get_error_message() . ' (dikirim sebagai foto)' );
				} elseif ( 'video' === $story['type'] ) {
					$video = $story;
				} else {
					$c = array( 'url' => $story['url'] ); // tanpa ffmpeg: gambar 9:16
				}
			}
			$sound = 'tiktok' === $p ? self::pick_sound( (bool) $video ) : null;
			self::save(
				$post_id,
				$p,
				array(
					'sound'  => $sound ? $sound['name'] : '',
					'key'    => wp_generate_uuid4(),
					'time'   => time(),
					'body'   => self::body( $post, $c, $p, $sound, $video ),
					'id'     => '',
					'tries'  => 0,
					'checks' => 0,
				)
			);
			$out[ $p ] = self::attempt( $post_id, $p );
		}
		return $out;
	}

	/** Kirim (atau ulangi) 1 post. Idempotency-Key yang sama mencegah posting ganda saat diulang. */
	public static function attempt( $post_id, $platform ) {
		$s = self::state( $post_id, $platform );
		if ( ! $s || empty( $s['body'] ) || ! empty( $s['id'] ) ) {
			return true;
		}
		$r = self::request( 'POST', '/posts', $s['body'], $s['key'] );
		if ( ! is_wp_error( $r ) ) {
			// 201 = body post; 202 (waktunya sudah lewat) = id ada di header Location: /v2/jobs/job_post_{id}.
			$id = '';
			if ( preg_match( '#job_post_([a-f0-9]{24})#i', $r['_location'], $m ) || preg_match( '#/posts/([a-f0-9]{24})#i', $r['_location'], $m ) ) {
				$id = $m[1];
			} elseif ( ! empty( $r['id'] ) ) {
				$id = str_replace( 'job_post_', '', (string) $r['id'] );
			}
			$n          = count( $s['body']['mediaItems'] );
			$what       = 'video' === $s['body']['mediaItems'][0]['type'] ? 'Video 9:16' : ( $n > 1 ? 'Carousel ' . $n . ' foto' : 'Gambar' );
			$s['id']    = $id;
			$s['draft'] = ! empty( $s['body']['platforms'][0]['platformOptions']['draft'] );
			unset( $s['body'] );
			self::save( $post_id, $platform, $s );
			GWSC_Plugin::log( $post_id, $platform, 'sent', $what . ' dikirim ke Zernio, terbit ±1 menit lagi.' . ( ! empty( $s['sound'] ) ? ' Lagu: ' . $s['sound'] : '' ) );
			if ( '' !== $id ) {
				self::later( 'gwsc_zernio_check', $post_id, $platform, self::CHECKS[0] );
			}
			return true;
		}
		$data = (array) $r->get_error_data();
		if ( ! empty( $data['retry'] ) && $s['tries'] < count( self::RETRY ) ) {
			$wait = self::RETRY[ $s['tries'] ];
			$s['tries']++;
			self::save( $post_id, $platform, $s );
			self::later( 'gwsc_zernio_send', $post_id, $platform, $wait );
			GWSC_Plugin::log( $post_id, $platform, 'error', $r->get_error_message() . ' — dicoba lagi otomatis dalam ' . $wait . ' menit.' );
		} else {
			if ( empty( $data['retry'] ) ) {
				unset( $s['body'] ); // ditolak; kalau hanya putus koneksi, disimpan supaya bisa dilanjutkan dengan kunci yang sama
			}
			$s['failed'] = 1;
			self::save( $post_id, $platform, $s );
			GWSC_Plugin::log( $post_id, $platform, 'error', $r->get_error_message() );
		}
		return $r;
	}

	/** Lanjutkan kiriman yang terputus dengan Idempotency-Key yang sama. null = tidak ada, buat kiriman baru. */
	public static function resume( $post_id, $platform ) {
		$s = self::state( $post_id, $platform );
		if ( ! $s || empty( $s['body'] ) || ! empty( $s['id'] ) || time() - (int) ( $s['time'] ?? 0 ) > 12 * HOUR_IN_SECONDS ) {
			return null;
		}
		wp_clear_scheduled_hook( 'gwsc_zernio_send', array( (int) $post_id, $platform ) );
		unset( $s['failed'] );
		$s['tries'] = 0;
		self::save( $post_id, $platform, $s );
		return self::attempt( $post_id, $platform );
	}

	/** Baca lagi hasil yang belum diketahui. false = tidak ada kiriman yang bisa dicek. */
	public static function recheck( $post_id, $platform ) {
		$s = self::state( $post_id, $platform );
		if ( empty( $s['id'] ) ) {
			return false;
		}
		unset( $s['done'] );
		$s['checks'] = 0;
		self::save( $post_id, $platform, $s );
		self::check( $post_id, $platform );
		return true;
	}

	/** Baca hasil posting dari Zernio lalu tulis ke Riwayat. */
	public static function check( $post_id, $platform ) {
		$s = self::state( $post_id, $platform );
		if ( ! $s || empty( $s['id'] ) || ! empty( $s['done'] ) ) {
			return;
		}
		$r    = self::request( 'GET', '/posts/' . rawurlencode( $s['id'] ) );
		$stop = false;
		$leg  = array();
		if ( is_wp_error( $r ) ) {
			$data = (array) $r->get_error_data();
			if ( empty( $data['retry'] ) ) {
				$stop = true;
				GWSC_Plugin::log( $post_id, $platform, 'error', 404 === $data['status'] ? 'Post sudah dihapus di Zernio.' : $r->get_error_message() );
			}
		} else {
			foreach ( (array) ( $r['platforms'] ?? array() ) as $x ) {
				if ( ( $x['platform'] ?? '' ) === $platform ) {
					$leg = $x;
				}
			}
			$status = (string) ( $leg['status'] ?? '' );
			if ( 'published' === $status ) {
				$stop = true;
				GWSC_Plugin::log(
					$post_id,
					$platform,
					'success',
					! empty( $s['draft'] ) ? 'Draft masuk ke inbox aplikasi TikTok. Buka notifikasinya untuk menerbitkan.' : 'Terbit di ' . self::label( $platform ) . '.',
					(string) ( $leg['platformPostUrl'] ?? '' )
				);
			} elseif ( in_array( $status, array( 'failed', 'cancelled' ), true ) ) {
				$stop = true;
				GWSC_Plugin::log( $post_id, $platform, 'error', 'Gagal terbit: ' . mb_substr( (string) ( $leg['errorMessage'] ?? $status ), 0, 300 ) );
			} elseif ( empty( $s['held'] ) && ! empty( $leg['scheduledFor'] ) && strtotime( $leg['scheduledFor'] ) > time() + 10 * MINUTE_IN_SECONDS ) {
				$s['held'] = 1;
				GWSC_Plugin::log( $post_id, $platform, 'sent', 'Ditahan Zernio karena batas posting, terbit otomatis ±' . wp_date( 'j M H:i', strtotime( $leg['scheduledFor'] ) ) . '.' );
			}
		}
		$s['checks']++;
		if ( $stop ) {
			$s['done'] = 1;
		} elseif ( $s['checks'] < count( self::CHECKS ) ) {
			self::later( 'gwsc_zernio_check', $post_id, $platform, self::CHECKS[ $s['checks'] ] );
		} else {
			$s['done'] = 1;
			GWSC_Plugin::log( $post_id, $platform, 'unknown', 'Hasil belum diketahui. Cek di zernio.com/dashboard.' );
		}
		self::save( $post_id, $platform, $s );
	}
}
