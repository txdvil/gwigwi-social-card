<?php
/**
 * Posting langsung ke Instagram, Facebook Page & Threads lewat Postiz (Public API v1), tanpa n8n.
 *
 * Alur per kanal: unggah media dari disk -> buat post "now" -> check() lewat WP-Cron membaca hasilnya.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GWSC_Postiz {

	const META  = '_gwsc_postiz';
	const MEDIA = '_gwsc_postiz_media';
	const CACHE = 'gwsc_postiz_data';

	/** kanal => [ target di pengaturan, setting akun, label, setting caption, batas karakter ] */
	const CHANNELS = array(
		'instagram'       => array( 'ig_feed', 'postiz_instagram', 'Instagram', 'ig_caption', 2150 ),
		'facebook'        => array( 'fb_feed', 'postiz_facebook', 'Facebook', 'fb_caption', 5000 ),
		'threads'         => array( 'threads', 'postiz_threads', 'Threads', 'th_caption', 490 ),
		'instagram_story' => array( 'ig_story', 'postiz_instagram', 'IG Story', '', 0 ),
		'facebook_story'  => array( 'fb_story', 'postiz_facebook', 'FB Story', '', 0 ),
	);
	const FEED  = array( 'instagram', 'facebook', 'threads' );
	const STORY = array( 'instagram_story', 'facebook_story' );

	/** Jeda (menit) kirim ulang saat Postiz tidak bisa dihubungi atau batas API per jam tercapai. */
	const RETRY = array( 2, 10, 30, 60 );
	/** Jeda (menit) antar pengecekan hasil. */
	const CHECKS = array( 3, 5, 10, 30, 60 );

	public static function init() {
		add_action( 'gwsc_postiz_send', array( __CLASS__, 'attempt' ), 10, 2 );
		add_action( 'gwsc_postiz_check', array( __CLASS__, 'check' ), 10, 2 );
	}

	public static function deactivate() {
		wp_unschedule_hook( 'gwsc_postiz_send' );
		wp_unschedule_hook( 'gwsc_postiz_check' );
	}

	public static function label( $channel ) {
		return self::CHANNELS[ $channel ][2] ?? $channel;
	}

	/* ------------------------------------------------------------------ */
	/* Konfigurasi                                                         */
	/* ------------------------------------------------------------------ */

	public static function active() {
		return 'postiz' === GWSC_Plugin::get( 'meta_via' );
	}

	public static function key() {
		if ( defined( 'GWSC_POSTIZ_KEY' ) && GWSC_POSTIZ_KEY ) {
			return (string) GWSC_POSTIZ_KEY;
		}
		return (string) GWSC_Plugin::get( 'postiz_key' );
	}

	/** Alamat API dari alamat Postiz yang diisi, mis. https://post.situs.com -> .../api/public/v1. */
	public static function api_url() {
		$u = untrailingslashit( trim( (string) GWSC_Plugin::get( 'postiz_url' ) ) );
		if ( '' === $u ) {
			return '';
		}
		if ( preg_match( '#^https?://api\.postiz\.com#i', $u ) ) {
			return 'https://api.postiz.com/public/v1';
		}
		return preg_replace( '#/(api|public)(/.*)?$#i', '', $u ) . '/api/public/v1';
	}

	/** Kanal ini dicentang DAN dikirim lewat Postiz? */
	public static function wants( $channel ) {
		$t = GWSC_Plugin::targets();
		return self::active() && ! empty( $t[ self::CHANNELS[ $channel ][0] ] );
	}

	/** Kanal aktif dari daftar. @return string[] */
	public static function wanted( $channels ) {
		return array_values( array_filter( $channels, array( __CLASS__, 'wants' ) ) );
	}

	public static function account_id( $channel ) {
		return (string) GWSC_Plugin::get( self::CHANNELS[ $channel ][1] );
	}

	/** @return true|WP_Error */
	public static function ready( $channel ) {
		if ( '' === self::api_url() || '' === self::key() ) {
			return new WP_Error( 'gwsc_postiz_cfg', 'Alamat atau API key Postiz belum diisi di Settings → GwiGwi Social Card.' );
		}
		if ( '' === self::account_id( $channel ) ) {
			return new WP_Error( 'gwsc_postiz_acc', 'Akun ' . self::label( $channel ) . ' di Postiz belum dipilih di Settings → GwiGwi Social Card.' );
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* HTTP                                                                */
	/* ------------------------------------------------------------------ */

	/** @return array|WP_Error Data WP_Error: status, retry. */
	private static function request( $method, $path, $body = null, $headers = array(), $timeout = 30 ) {
		$res = wp_remote_request(
			self::api_url() . $path,
			array(
				'method'  => $method,
				'timeout' => $timeout,
				'headers' => $headers + array(
					'Authorization' => self::key(), // Postiz: tanpa "Bearer"
					'Accept'        => 'application/json',
				),
				'body'    => $body,
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'gwsc_postiz_http', 'Gagal menghubungi Postiz: ' . $res->get_error_message(), array( 'status' => 0, 'retry' => true ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$json   = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $status >= 200 && $status < 300 ) {
			if ( ! is_array( $json ) ) {
				return new WP_Error( 'gwsc_postiz_json', 'Alamat Postiz tidak menjawab sebagai API. Cek alamatnya.', array( 'status' => $status, 'retry' => false ) );
			}
			return $json;
		}
		$msg = '';
		if ( is_array( $json ) ) {
			foreach ( array( 'error', 'msg', 'message' ) as $k ) {
				if ( ! empty( $json[ $k ] ) ) {
					$msg = is_array( $json[ $k ] ) ? wp_json_encode( $json[ $k ] ) : (string) $json[ $k ];
					break;
				}
			}
		}
		$msg = '' !== $msg ? $msg : 'HTTP ' . $status;
		if ( 401 === $status ) {
			$msg = 'API key ditolak. Cek API key Postiz di pengaturan.';
		} elseif ( 404 === $status ) {
			$msg = 'Alamat API tidak ditemukan. Cek alamat Postiz di pengaturan.';
		} elseif ( 413 === $status ) {
			$msg = 'File terlalu besar untuk server Postiz.';
		} elseif ( 429 === $status ) {
			$msg = 'Batas kiriman per jam tercapai (API_LIMIT di Postiz).';
		}
		return new WP_Error( 'gwsc_postiz_api', 'Postiz: ' . mb_substr( $msg, 0, 300 ), array( 'status' => $status, 'retry' => $status >= 500 || 429 === $status ) );
	}

	/** Unggah 1 file dari disk. Hasilnya diingat per artikel supaya gambar yang sama tidak diunggah ulang untuk tiap akun. */
	private static function upload( $post_id, $path ) {
		$done = get_post_meta( $post_id, self::MEDIA, true );
		$done = is_array( $done ) ? $done : array();
		$name = basename( $path );
		if ( isset( $done[ $name ] ) && $done[ $name ]['for'] === self::hash() ) {
			return array( 'id' => $done[ $name ]['id'], 'path' => $done[ $name ]['path'] );
		}
		$data = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $data ) {
			return new WP_Error( 'gwsc_postiz_file', 'File gambar/video tidak ditemukan. Klik "Kirim ulang".', array( 'status' => 0, 'retry' => false ) );
		}
		$type  = wp_check_filetype( $name );
		$bound = 'gwsc' . wp_generate_password( 24, false );
		$body  = "--$bound\r\nContent-Disposition: form-data; name=\"file\"; filename=\"$name\"\r\nContent-Type: " . ( $type['type'] ? $type['type'] : 'application/octet-stream' ) . "\r\n\r\n" . $data . "\r\n--$bound--\r\n";
		$r     = self::request( 'POST', '/upload', $body, array( 'Content-Type' => 'multipart/form-data; boundary=' . $bound ), 60 );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( empty( $r['id'] ) || empty( $r['path'] ) ) {
			return new WP_Error( 'gwsc_postiz_upload', 'Postiz tidak mengembalikan alamat file.', array( 'status' => 200, 'retry' => false ) );
		}
		$done[ $name ] = array( 'id' => (string) $r['id'], 'path' => (string) $r['path'], 'for' => self::hash() );
		update_post_meta( $post_id, self::MEDIA, wp_slash( array_slice( $done, -30, null, true ) ) );
		return array( 'id' => $done[ $name ]['id'], 'path' => $done[ $name ]['path'] );
	}

	/* ------------------------------------------------------------------ */
	/* Daftar akun                                                         */
	/* ------------------------------------------------------------------ */

	private static function hash() {
		return wp_hash( self::api_url() . '|' . self::key() );
	}

	public static function data() {
		$d = get_option( self::CACHE, array() );
		return is_array( $d ) && isset( $d['key'] ) && hash_equals( (string) $d['key'], self::hash() ) ? $d : array();
	}

	/** @return true|WP_Error */
	public static function refresh() {
		if ( '' === self::api_url() || '' === self::key() ) {
			return new WP_Error( 'gwsc_postiz_cfg', 'Alamat atau API key Postiz belum diisi.' );
		}
		$rows = self::request( 'GET', '/integrations' );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$acc = array();
		foreach ( $rows as $a ) {
			if ( ! is_array( $a ) || empty( $a['id'] ) || empty( $a['identifier'] ) ) {
				continue;
			}
			$platform = preg_replace( '/-standalone$/', '', (string) $a['identifier'] );
			if ( ! in_array( $platform, self::FEED, true ) ) {
				continue;
			}
			$acc[] = array(
				'id'       => (string) $a['id'],
				'platform' => $platform,
				'type'     => (string) $a['identifier'],
				'name'     => (string) ( $a['name'] ?? $a['id'] ) . ( ! empty( $a['profile'] ) && ( $a['name'] ?? '' ) !== $a['profile'] ? ' (@' . ltrim( (string) $a['profile'], '@' ) . ')' : '' ) . ( ! empty( $a['customer']['name'] ) ? ' [' . $a['customer']['name'] . ']' : '' ),
				'disabled' => ! empty( $a['disabled'] ),
			);
		}
		update_option( self::CACHE, array( 'key' => self::hash(), 'time' => time(), 'accounts' => $acc ), false );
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

	/* ------------------------------------------------------------------ */
	/* Isi postingan                                                       */
	/* ------------------------------------------------------------------ */

	/** Postiz menyimpan caption sebagai HTML: tiap baris jadi satu paragraf, karakter khusus di-escape. */
	public static function html( $text ) {
		$out = '';
		foreach ( explode( "\n", str_replace( "\r", '', (string) $text ) ) as $line ) {
			$out .= '<p>' . htmlspecialchars( $line, ENT_NOQUOTES, 'UTF-8' ) . '</p>';
		}
		return $out;
	}

	/** Pengaturan khusus platform. */
	private static function settings( $channel ) {
		$platform = preg_replace( '/_story$/', '', $channel );
		$type     = $platform;
		foreach ( self::accounts( $platform ) as $a ) {
			if ( $a['id'] === self::account_id( $channel ) ) {
				$type = $a['type'];
			}
		}
		$s = array( '__type' => $type );
		if ( 'threads' !== $platform ) {
			$s['post_type'] = $platform === $channel ? 'post' : 'story';
		}
		if ( 'instagram' === $platform ) {
			$s['collaborators'] = array();
		}
		return $s;
	}

	/* ------------------------------------------------------------------ */
	/* Kirim & cek hasil                                                   */
	/* ------------------------------------------------------------------ */

	private static function state( $post_id, $channel ) {
		$all = get_post_meta( $post_id, self::META, true );
		return is_array( $all ) && ! empty( $all[ $channel ] ) ? $all[ $channel ] : array();
	}

	private static function save( $post_id, $channel, $state ) {
		$all             = get_post_meta( $post_id, self::META, true );
		$all             = is_array( $all ) ? $all : array();
		$all[ $channel ] = $state;
		update_post_meta( $post_id, self::META, wp_slash( $all ) );
	}

	/** Lupakan kiriman story sebelumnya supaya antrean boleh mengirimnya lagi. */
	public static function forget_story( $post_id ) {
		foreach ( self::STORY as $c ) {
			if ( self::state( $post_id, $c ) ) {
				self::save( $post_id, $c, array() );
			}
		}
	}

	private static function later( $hook, $post_id, $channel, $minutes ) {
		$args = array( (int) $post_id, $channel );
		wp_clear_scheduled_hook( $hook, $args );
		wp_schedule_single_event( time() + $minutes * MINUTE_IN_SECONDS, $hook, $args );
	}

	/**
	 * Kirim artikel ke feed Instagram / Facebook / Threads yang aktif.
	 *
	 * @return array<string,true|WP_Error>
	 */
	public static function dispatch( $post_id, $card, $force = false, $only = '' ) {
		$files = array( $card['path'] );
		foreach ( ! empty( $card['carousel'] ) ? $card['carousel'] : array() as $s ) {
			$files[] = $s['path'];
		}
		$chain = array();
		if ( GWSC_Plugin::get( 'th_chain' ) ) {
			foreach ( ! empty( $card['carousel'] ) ? $card['carousel'] : array() as $s ) {
				$chain[] = array( 'file' => $s['path'], 'text' => mb_substr( trim( $s['title'] . "\n\n" . ( $s['text'] ?? '' ) ), 0, 490 ) );
			}
		}
		return self::start( $post_id, self::FEED, array_slice( $files, 0, 20 ), $force, $only, $chain );
	}

	/** Kirim story (hasil GWSC_Plugin::build_story). @return array<string,true|WP_Error> */
	public static function dispatch_story( $post_id, $story, $force = false, $only = '' ) {
		return self::start( $post_id, self::STORY, array( $story['path'] ), $force, $only );
	}

	private static function start( $post_id, $channels, $files, $force, $only = '', $chain = array() ) {
		$post = get_post( $post_id );
		$out  = array();
		foreach ( self::wanted( $channels ) as $c ) {
			if ( '' !== $only && $only !== $c ) {
				continue;
			}
			if ( ! $force && self::state( $post_id, $c ) ) {
				continue; // sudah dikirim (mis. proses diulang karena n8n gagal)
			}
			$ok = self::ready( $c );
			if ( is_wp_error( $ok ) ) {
				GWSC_Plugin::log( $post_id, $c, 'error', $ok->get_error_message() );
				$out[ $c ] = $ok;
				continue;
			}
			wp_clear_scheduled_hook( 'gwsc_postiz_send', array( (int) $post_id, $c ) );
			wp_clear_scheduled_hook( 'gwsc_postiz_check', array( (int) $post_id, $c ) );
			$tpl = self::CHANNELS[ $c ][3];
			$th  = 'threads' === $c ? $chain : array(); // listicle di Threads: utas, satu balasan per poin
			self::save(
				$post_id,
				$c,
				array(
					'account' => self::account_id( $c ),
					'text'    => $tpl ? GWSC_Zernio::fill( GWSC_Plugin::get( $tpl ), $post, self::CHANNELS[ $c ][4] ) : '',
					'files'   => $th ? array_slice( $files, 0, 1 ) : $files,
					'chain'   => $th,
					'id'      => '',
					'tries'   => 0,
					'checks'  => 0,
				)
			);
			$out[ $c ] = self::attempt( $post_id, $c );
		}
		return $out;
	}

	/** Unggah media lalu buat post. Dipanggil langsung dan oleh percobaan ulang. */
	public static function attempt( $post_id, $channel ) {
		$s = self::state( $post_id, $channel );
		if ( ! $s || ! empty( $s['id'] ) || ! empty( $s['failed'] ) || empty( $s['files'] ) ) {
			return true;
		}
		@set_time_limit( 180 );

		// Percobaan sebelumnya mungkin sebenarnya masuk tapi jawabannya terputus: Postiz tidak punya kunci anti-ganda.
		if ( ! empty( $s['unsure'] ) ) {
			$found = self::find( $s, (int) $s['unsure'] );
			if ( is_wp_error( $found ) ) {
				return self::failed( $post_id, $channel, $s, $found );
			}
			if ( $found ) {
				return self::sent( $post_id, $channel, $s, (string) $found['id'] );
			}
			unset( $s['unsure'] );
		}

		$media = array();
		foreach ( $s['files'] as $f ) {
			$m = self::upload( $post_id, $f );
			if ( is_wp_error( $m ) ) {
				return self::failed( $post_id, $channel, $s, $m );
			}
			$media[] = $m;
		}
		$value = array( array( 'content' => '' !== $s['text'] ? self::html( $s['text'] ) : '', 'image' => $media ) );
		foreach ( ! empty( $s['chain'] ) ? $s['chain'] : array() as $x ) {
			$m = self::upload( $post_id, $x['file'] );
			if ( is_wp_error( $m ) ) {
				return self::failed( $post_id, $channel, $s, $m );
			}
			$value[] = array( 'content' => self::html( $x['text'] ), 'image' => array( $m ) );
		}

		$body = array(
			'type'      => 'now',
			'date'      => gmdate( 'Y-m-d\TH:i:s.000\Z' ),
			'shortLink' => false,
			'tags'      => array(),
			'posts'     => array(
				array(
					'integration' => array( 'id' => $s['account'] ),
					'value'       => $value,
					'settings'    => self::settings( $channel ),
				),
			),
		);
		$body  = (array) apply_filters( 'gwsc_postiz_body', $body, get_post( $post_id ), $channel );
		$start = time();
		$r     = self::request( 'POST', '/posts', wp_json_encode( $body ), array( 'Content-Type' => 'application/json' ), 45 );
		if ( is_wp_error( $r ) ) {
			$d = (array) $r->get_error_data();
			if ( 0 === $d['status'] || $d['status'] >= 500 ) {
				$s['unsure'] = $start;
			}
			return self::failed( $post_id, $channel, $s, $r );
		}
		$id = (string) ( $r[0]['postId'] ?? '' );
		return self::sent( $post_id, $channel, $s, $id );
	}

	private static function sent( $post_id, $channel, $s, $id ) {
		$n    = count( $s['files'] );
		$what = preg_match( '/\.mp4$/i', $s['files'][0] ) ? 'Video' : ( $n > 1 ? 'Carousel ' . $n . ' foto' : 'Gambar' );
		$what = ! empty( $s['chain'] ) ? 'Utas ' . ( count( $s['chain'] ) + 1 ) . ' post' : $what;
		$s    = array( 'account' => $s['account'], 'id' => $id, 'time' => time(), 'checks' => 0 );
		if ( '' === $id ) {
			$s['done'] = 1;
		}
		self::save( $post_id, $channel, $s );
		GWSC_Plugin::log( $post_id, $channel, 'sent', $what . ' dikirim ke Postiz.' );
		if ( '' !== $id ) {
			self::later( 'gwsc_postiz_check', $post_id, $channel, self::CHECKS[0] );
		}
		return true;
	}

	private static function failed( $post_id, $channel, $s, $err ) {
		$d   = (array) $err->get_error_data();
		$msg = $err->get_error_message();
		if ( ! empty( $d['retry'] ) && $s['tries'] < count( self::RETRY ) ) {
			$wait = self::RETRY[ $s['tries'] ];
			$s['tries']++;
			self::later( 'gwsc_postiz_send', $post_id, $channel, $wait );
			$msg .= ' — dicoba lagi otomatis dalam ' . $wait . ' menit.';
		} else {
			$s['failed'] = 1;
		}
		self::save( $post_id, $channel, $s );
		GWSC_Plugin::log( $post_id, $channel, 'error', $msg );
		return $err;
	}

	/** Post di Postiz dalam rentang waktu. @return array|WP_Error */
	private static function posts( $from, $to ) {
		$r = self::request( 'GET', '/posts?startDate=' . rawurlencode( gmdate( 'Y-m-d\TH:i:s\Z', $from ) ) . '&endDate=' . rawurlencode( gmdate( 'Y-m-d\TH:i:s\Z', $to ) ) );
		return is_wp_error( $r ) ? $r : (array) ( $r['posts'] ?? array() );
	}

	/** Cari post yang mungkin sudah terlanjur dibuat: akun sama, isi sama, dibuat sekitar $since. */
	private static function find( $s, $since ) {
		$rows = self::posts( $since - 5 * MINUTE_IN_SECONDS, $since + 5 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$norm = function ( $h ) {
			return preg_replace( '/\s+/u', '', html_entity_decode( wp_strip_all_tags( (string) $h ), ENT_QUOTES, 'UTF-8' ) );
		};
		foreach ( $rows as $p ) {
			if ( ( $p['integration']['id'] ?? '' ) === $s['account'] && $norm( $p['content'] ?? '' ) === $norm( htmlspecialchars( $s['text'], ENT_NOQUOTES, 'UTF-8' ) ) ) {
				return $p;
			}
		}
		return null;
	}

	/** Lanjutkan kiriman yang terputus. Kalau ternyata sudah masuk ke Postiz, tidak dikirim lagi. null = buat kiriman baru. */
	public static function resume( $post_id, $channel ) {
		$s = self::state( $post_id, $channel );
		if ( ! $s || ! empty( $s['id'] ) || empty( $s['files'] ) ) {
			return null;
		}
		wp_clear_scheduled_hook( 'gwsc_postiz_send', array( (int) $post_id, $channel ) );
		if ( ! empty( $s['unsure'] ) ) {
			$found = self::find( $s, (int) $s['unsure'] );
			if ( is_wp_error( $found ) ) {
				$s['tries'] = count( self::RETRY ); // jangan jadwalkan lagi: pengguna mencoba manual
				return self::failed( $post_id, $channel, $s, $found );
			}
			if ( $found ) {
				return self::sent( $post_id, $channel, $s, (string) $found['id'] );
			}
		}
		return null; // pasti belum masuk: kirim baru dengan akun, caption, dan gambar terbaru
	}

	/** Baca lagi hasil yang belum diketahui. false = tidak ada kiriman yang bisa dicek. */
	public static function recheck( $post_id, $channel ) {
		$s = self::state( $post_id, $channel );
		if ( empty( $s['id'] ) ) {
			return false;
		}
		unset( $s['done'] );
		$s['checks'] = 0;
		self::save( $post_id, $channel, $s );
		self::check( $post_id, $channel );
		return true;
	}

	/** Baca hasil posting dari Postiz lalu tulis ke Riwayat. */
	public static function check( $post_id, $channel ) {
		$s = self::state( $post_id, $channel );
		if ( ! $s || empty( $s['id'] ) || ! empty( $s['done'] ) ) {
			return;
		}
		$rows = self::posts( $s['time'] - HOUR_IN_SECONDS, $s['time'] + HOUR_IN_SECONDS );
		if ( ! is_wp_error( $rows ) ) {
			foreach ( $rows as $p ) {
				if ( ( $p['id'] ?? '' ) !== $s['id'] ) {
					continue;
				}
				if ( 'PUBLISHED' === ( $p['state'] ?? '' ) ) {
					$s['done'] = 1;
					GWSC_Plugin::log( $post_id, $channel, 'success', 'Terbit di ' . self::label( $channel ) . '.', (string) ( $p['releaseURL'] ?? '' ) );
				} elseif ( 'ERROR' === ( $p['state'] ?? '' ) ) {
					$s['done'] = 1;
					$why       = is_string( $p['error'] ?? null ) ? trim( $p['error'] ) : '';
					GWSC_Plugin::log( $post_id, $channel, 'error', 'Gagal terbit' . ( '' !== $why ? ': ' . mb_substr( $why, 0, 300 ) : '. Buka kalender Postiz untuk melihat penyebabnya.' ) );
				}
			}
		}
		$s['checks']++;
		if ( empty( $s['done'] ) ) {
			if ( $s['checks'] < count( self::CHECKS ) ) {
				self::later( 'gwsc_postiz_check', $post_id, $channel, self::CHECKS[ $s['checks'] ] );
			} else {
				$s['done'] = 1;
				GWSC_Plugin::log( $post_id, $channel, 'unknown', 'Hasil belum diketahui. Cek kalender Postiz.' );
			}
		}
		self::save( $post_id, $channel, $s );
	}
}
