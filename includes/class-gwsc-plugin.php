<?php
/**
 * Logika inti: deteksi publish, buat gambar, kirim ke n8n, terima laporan balik.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GWSC_Plugin {

	const OPT = 'gwsc_settings';

	public static function fonts() {
		return array(
			'OpenSauceSans-Medium.ttf'    => 'Open Sauce Sans Medium',
			'OpenSauceSans-SemiBold.ttf'  => 'Open Sauce Sans SemiBold',
			'OpenSauceSans-Bold.ttf'      => 'Open Sauce Sans Bold',
			'OpenSauceSans-ExtraBold.ttf' => 'Open Sauce Sans ExtraBold',
		);
	}

	public static function defaults() {
		return array(
			'enabled'       => 1,
			'webhook_url'   => 'https://n8n.thomm.my.id/webhook/gwigwi-social',
			'secret'        => '',
			'post_types'    => array( 'post' ),
			'template'      => '', // kosong = ditebak dari domain
			'overlay_id'    => 0,
			'font'          => 'OpenSauceSans-Bold.ttf',
			'font_size'     => 44,
			'min_font_size' => 34,
			'line_height'   => 1.07,
			'text_x'        => 108,
			'text_y'        => 948,
			'max_width'     => 880,
			'max_lines'     => 3,
			'text_color'    => '#ffffff',
			'text_source'   => 'title',
			'jpeg_quality'  => 90,
			'fit_mode'        => 'auto',
			'ratio_tolerance' => 0.03,
			'zone_top'        => 200,
			'zone_bottom'     => 828,
			'delay'         => 20,
			// Carousel listicle.
			'carousel'          => 1,
			'carousel_min'      => 3,
			'carousel_max'      => 10,
			'slide_overlay_id'  => 0,
			'slide_text_bottom' => 1197,
			'slide_zone_top'    => 290,
			'kicker_size'       => 28,
			'pin_carousel'      => 1,
			// Tombol sampul khusus Pinterest (link di Pinterest bisa diklik).
			'pin_cta'           => 1,
			'pin_cta_text'      => '',
			'cta_box'           => '105,1155,388,1208',
			// Target posting per platform.
			'targets'            => array(
				'ig_feed'   => 1,
				'ig_story'  => 0,
				'fb_feed'   => 1,
				'fb_story'  => 0,
				'threads'   => 1,
				'pinterest' => 1,
				'tiktok'    => 0,
			),
			// Zernio (TikTok & Pinterest).
			'pin_via'          => 'n8n',
			// Postiz (Instagram, Facebook & Threads).
			'meta_via'         => 'n8n',
			'postiz_url'       => '',
			'postiz_key'       => '',
			'postiz_instagram' => '',
			'postiz_facebook'  => '',
			'postiz_threads'   => '',
			'ig_caption'       => "{judul}\n\n{ringkasan}\n\nBaca selengkapnya di {situs} (link di bio)\n\n{hashtag}",
			'fb_caption'       => "{judul}\n\n{ringkasan}\n\nBaca selengkapnya: {url}\n\n{hashtag}",
			'th_chain'         => 1, // listicle di Threads (lewat Postiz) jadi utas
			'th_caption'       => "{judul}\n\n{ringkasan}\n\n{url}",
			'zernio_key'       => '',
			'zernio_tiktok'    => '',
			'zernio_pinterest' => '',
			'zernio_board'     => '',
			'tt_mode'          => 'direct',
			'tt_format'        => 'story',
			'tt_lift'          => 280,
			'tt_music'         => 1, // v1.13, dibaca GWSC_Zernio::music_mode() kalau tt_music_mode belum diisi
			'tt_music_mode'    => '',
			'story_music'        => array(), // ID audio di Media Library
			'story_music_on'     => 1,
			'story_music_volume' => 80,
			'tt_genre'         => '',
			'tt_country'       => 'ID',
			'tt_picks'         => array(),
			'tt_comment'       => 1,
			'tt_caption'       => "{ringkasan}\n\nBaca lengkapnya di {situs} (link di bio)\n\n{hashtag}",
			'pin_caption'      => "{ringkasan}\n\n{hashtag}",
			// Story 9:16.
			'story_overlay_id'   => 0,
			'story_duration'     => 10,
			'story_motion'       => 'random',
			'story_schedule'     => 0,
			'story_interval'     => 30,
			'story_hour_start'   => 7,
			'story_hour_end'     => 22,
			'story_summary'      => 1,
			'story_summary_size' => 30,
			'story_title_y'      => 1293,
			'story_text_bottom'  => 1705,
			'story_zone_top'     => 262,
			'story_zone_bottom'  => 1168,
			'ffmpeg_path'        => '',
			'update_url'         => '',
			'update_repo'        => '',
			'update_token'       => '',
		);
	}

	public static function targets() {
		$d = self::defaults()['targets'];
		$t = (array) self::get( 'targets' );
		$out = array();
		foreach ( $d as $k => $v ) {
			$out[ $k ] = isset( $t[ $k ] ) ? (bool) $t[ $k ] : (bool) $v;
		}
		return $out;
	}

	/** Target yang dikerjakan n8n (tanpa yang dikirim langsung lewat Zernio / Postiz). */
	public static function n8n_targets() {
		$t = self::targets();
		unset( $t['tiktok'] );
		if ( 'zernio' === self::get( 'pin_via' ) ) {
			$t['pinterest'] = false;
		}
		if ( GWSC_Postiz::active() ) {
			foreach ( array( 'ig_feed', 'ig_story', 'fb_feed', 'fb_story', 'threads' ) as $k ) {
				$t[ $k ] = false;
			}
		}
		return $t;
	}

	public static function story_enabled() {
		$t = self::targets();
		return $t['ig_story'] || $t['fb_story'];
	}

	public static function get( $key = null ) {
		$s = wp_parse_args( (array) get_option( self::OPT, array() ), self::defaults() );
		return null === $key ? $s : ( isset( $s[ $key ] ) ? $s[ $key ] : null );
	}

	public static function activate() {
		$s = (array) get_option( self::OPT, array() );
		if ( empty( $s['secret'] ) ) {
			$s['secret'] = wp_generate_password( 32, false );
			update_option( self::OPT, $s );
		}
	}

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		add_action( 'gwsc_process', array( __CLASS__, 'process' ), 10, 1 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( 'gwsc_story_tick', array( __CLASS__, 'story_tick' ) );
		add_action( 'init', array( __CLASS__, 'ensure_tick' ) );
	}

	public static function cron_schedules( $s ) {
		$s['gwsc_5min'] = array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Tiap 5 menit (GwiGwi Social Card)' );
		return $s;
	}

	public static function ensure_tick() {
		if ( ! wp_next_scheduled( 'gwsc_story_tick' ) ) {
			wp_schedule_event( time() + 60, 'gwsc_5min', 'gwsc_story_tick' );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'gwsc_story_tick' );
		GWSC_Zernio::deactivate();
		GWSC_Postiz::deactivate();
		GWSC_Background::deactivate();
	}

	/** Ada target feed yang dikirim lewat n8n? */
	public static function feed_enabled() {
		$t = self::n8n_targets();
		return $t['ig_feed'] || $t['fb_feed'] || $t['threads'] || $t['pinterest'];
	}

	/* ------------------------------------------------------------------ */
	/* Deteksi artikel baru terbit                                          */
	/* ------------------------------------------------------------------ */

	public static function on_transition( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old ) {
			return;
		}
		if ( ! self::get( 'enabled' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, (array) self::get( 'post_types' ), true ) ) {
			return;
		}
		if ( get_post_meta( $post->ID, '_gwsc_sent', true ) ) {
			return;
		}
		// Diberi jeda agar featured image & isian meta box tersimpan dulu.
		if ( ! wp_next_scheduled( 'gwsc_process', array( $post->ID ) ) ) {
			wp_schedule_single_event( time() + max( 5, (int) self::get( 'delay' ) ), 'gwsc_process', array( $post->ID ) );
		}
	}

	/**
	 * Buat gambar lalu kirim ke n8n.
	 *
	 * @return true|WP_Error
	 */
	public static function process( $post_id, $force = false, $manual = false ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return new WP_Error( 'gwsc_not_published', 'Artikel belum terbit.' );
		}
		if ( ! $force && ! $manual ) {
			if ( get_post_meta( $post_id, '_gwsc_sent', true ) ) {
				return true;
			}
			if ( GWSC_Background::wants_video() && GWSC_Background::defer( 'gwsc_process', array( $post_id ) ) ) {
				return true;
			}
			if ( get_post_meta( $post_id, '_gwsc_skip', true ) ) {
				self::log( $post_id, 'wordpress', 'skip', 'Dilewati: "Jangan posting otomatis" dicentang.' );
				return true;
			}
		}

		// Percobaan ulang ke n8n memakai gambar yang sama: file lama mungkin masih diunduh Zernio.
		$card = ! $force && get_post_meta( $post_id, '_gwsc_attempts', true ) ? self::existing_card( $post_id ) : null;
		if ( ! $card ) {
			$card = self::build_all( $post_id );
		}
		if ( is_wp_error( $card ) ) {
			self::log( $post_id, 'wordpress', 'error', $card->get_error_message() );
			return $card;
		}
		$carousel = $card['carousel'];

		// Instagram / Facebook / Threads lewat Postiz, TikTok / Pinterest lewat Zernio: berdiri sendiri, tidak tergantung n8n.
		GWSC_Postiz::dispatch( $post_id, $card, $force );
		GWSC_Zernio::dispatch( $post_id, $card, $force );

		$story     = null;
		$scheduled = self::story_enabled() && self::get( 'story_schedule' );
		if ( $scheduled ) {
			if ( $force ) {
				GWSC_Postiz::forget_story( $post_id ); // supaya antrean mengirim ulang
			}
			// Percobaan ulang n8n: story yang sudah diantre atau sudah terkirim tidak diantre lagi.
			$again = ( $manual || get_post_meta( $post_id, '_gwsc_attempts', true ) ) && ! $force;
			if ( ! $again ) {
				$pos = self::enqueue_story( $post_id );
				self::log( $post_id, 'wordpress', 'sent', 'Story masuk antrean (urutan #' . $pos . ', perkiraan ' . wp_date( 'j M H:i', self::estimate_time( $pos ) ) . ').' );
			}
			if ( ! self::feed_enabled() ) {
				update_post_meta( $post_id, '_gwsc_sent', time() );
				return true;
			}
		} elseif ( self::story_enabled() ) {
			$story = self::build_story( $post_id );
			if ( is_wp_error( $story ) ) {
				self::log( $post_id, 'wordpress', 'error', 'Story gagal dibuat: ' . $story->get_error_message() . ' (feed tetap dikirim)' );
				$story = null;
			}
			if ( $story ) {
				GWSC_Postiz::dispatch_story( $post_id, $story, $force );
				$story = self::n8n_story() ? $story : null;
			}
			if ( $story && ! self::feed_enabled() ) {
				$r = self::send_story_only( $post_id, $story );
				if ( ! is_wp_error( $r ) ) {
					update_post_meta( $post_id, '_gwsc_sent', time() );
				}
				return $r;
			}
		}

		if ( ! self::feed_enabled() ) {
			// Semua target feed lewat Zernio / Postiz (atau tidak ada): n8n tidak perlu dipanggil.
			update_post_meta( $post_id, '_gwsc_sent', time() );
			return true;
		}

		$targets = self::n8n_targets();
		if ( $scheduled ) {
			$targets['ig_story'] = false;
			$targets['fb_story'] = false;
		}
		$sent = self::send( $post_id, $card, $story, $targets );
		if ( is_wp_error( $sent ) ) {
			// Coba lagi otomatis: 2, 5, lalu 15 menit kemudian.
			$delays   = array( 2, 5, 15 );
			$attempts = (int) get_post_meta( $post_id, '_gwsc_attempts', true );
			if ( $attempts < count( $delays ) ) {
				update_post_meta( $post_id, '_gwsc_attempts', $attempts + 1 );
				delete_post_meta( $post_id, '_gwsc_sent' ); // sisa kiriman lama membuat percobaan otomatis setelah Kirim ulang terlewat
				wp_clear_scheduled_hook( 'gwsc_process', array( $post_id ) );
				wp_schedule_single_event( time() + $delays[ $attempts ] * MINUTE_IN_SECONDS, 'gwsc_process', array( $post_id ) );
				self::log( $post_id, 'n8n', 'error', $sent->get_error_message() . ' — dicoba lagi otomatis dalam ' . $delays[ $attempts ] . ' menit.' );
			} else {
				delete_post_meta( $post_id, '_gwsc_attempts' );
				self::log( $post_id, 'n8n', 'error', $sent->get_error_message() . ' — sudah 3x dicoba ulang, klik Coba lagi di tab Log.' );
			}
			return $sent;
		}

		delete_post_meta( $post_id, '_gwsc_attempts' );
		update_post_meta( $post_id, '_gwsc_sent', time() );
		self::log( $post_id, 'n8n', 'sent', $carousel ? 'Carousel (' . ( count( $carousel ) + 1 ) . ' slide) dibuat & dikirim ke n8n.' : 'Gambar dibuat & dikirim ke n8n.', $card['url'] );
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Gambar                                                              */
	/* ------------------------------------------------------------------ */

	public static function overlay_path() {
		$id = (int) self::get( 'overlay_id' );
		if ( $id ) {
			$p = get_attached_file( $id );
			if ( $p && is_readable( $p ) ) {
				return $p;
			}
		}
		return GWSC_DIR . GWSC_Template::overlay( 'feed' );
	}

	public static function pin_cta_text() {
		$t = trim( (string) self::get( 'pin_cta_text' ) );
		if ( '' !== $t ) {
			return $t;
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return 'Baca di ' . preg_replace( '/^www\./i', '', $host );
	}

	public static function font_path() {
		$f = self::get( 'font' );
		if ( ! isset( self::fonts()[ $f ] ) ) {
			$f = 'OpenSauceSans-Bold.ttf';
		}
		return GWSC_DIR . 'assets/fonts/' . $f;
	}

	public static function clean( $s ) {
		// Beri spasi di batas blok agar paragraf tidak menempel saat tag dibuang.
		$s = preg_replace( '#(</(p|div|h[1-6]|li|blockquote|figcaption)>|<br\s*/?>)#i', '$1 ', (string) $s );
		$s = html_entity_decode( wp_strip_all_tags( $s ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $s ) );
	}

	public static function excerpt( $post ) {
		if ( has_excerpt( $post ) ) {
			return self::clean( $post->post_excerpt );
		}
		$yoast = get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true );
		if ( $yoast && false === strpos( $yoast, '%%' ) ) {
			return self::clean( $yoast );
		}
		return wp_trim_words( self::clean( strip_shortcodes( $post->post_content ) ), 40, '…' );
	}

	public static function card_text( $post ) {
		$custom = trim( (string) get_post_meta( $post->ID, '_gwsc_card_text', true ) );
		if ( '' !== $custom ) {
			return $custom;
		}
		if ( 'excerpt' === self::get( 'text_source' ) ) {
			return self::excerpt( $post );
		}
		return self::clean( get_the_title( $post ) );
	}

	/**
	 * Foto sumber kartu & story. Bila artikel punya foto khusus (meta _gwsc_photo_id, mis. kolase portrait 1080×1350
	 * dari GwiGwi Paraphraser untuk listicle anime), foto itu dipakai; selain itu featured image.
	 */
	public static function photo_id( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return 0;
		}
		$id   = (int) get_post_meta( $post->ID, '_gwsc_photo_id', true );
		$file = $id ? get_attached_file( $id ) : '';
		if ( ! $file || ! is_readable( $file ) ) {
			$id = (int) get_post_thumbnail_id( $post );
		}
		return (int) apply_filters( 'gwsc_photo_id', self::original_id( $id ), $post );
	}

	/**
	 * Gambar asli di balik kanvas buatan plugin lain. GwiGwi Paraphraser mengganti featured image yang
	 * lebarnya < 1200 px dengan kanvas 1200×675 berlatar blur (meta _gwp_wide_of = ID gambar asli).
	 * Kanvas itu sudah berisi latar blur, jadi kartu sosmed memakai gambar aslinya supaya rasionya benar.
	 */
	public static function original_id( $id ) {
		$id = (int) $id;
		for ( $i = 0; $id && $i < 3; $i++ ) {
			$orig = (int) get_post_meta( $id, '_gwp_wide_of', true );
			$file = $orig ? get_attached_file( $orig ) : '';
			if ( ! $file || ! is_readable( $file ) ) {
				break;
			}
			$id = $orig;
		}
		return (int) apply_filters( 'gwsc_original_id', $id );
	}

	/** Render ke GD image (dipakai untuk simpan & preview). */
	public static function render_image( $post, $pinterest = false ) {
		$thumb_id = self::photo_id( $post );
		$photo    = $thumb_id ? get_attached_file( $thumb_id ) : '';
		if ( ! $photo || ! is_readable( $photo ) ) {
			return new WP_Error( 'gwsc_no_thumb', 'Artikel tidak punya featured image.' );
		}
		$s            = GWSC_Template::options( self::get(), 'feed' );
		$s['summary'] = self::excerpt( $post );
		if ( $pinterest && GWSC_Template::has_cta() ) {
			$s['cta'] = array(
				'text' => self::pin_cta_text(),
				'box'  => array_map( 'intval', explode( ',', (string) $s['cta_box'] ) ),
				'font' => GWSC_DIR . 'assets/fonts/OpenSauceSans-Bold.ttf',
				'size' => 18,
			);
			if ( 4 !== count( $s['cta']['box'] ) ) {
				unset( $s['cta'] );
			}
		}
		try {
			return GWSC_Renderer::render( $photo, self::overlay_path(), self::font_path(), self::card_text( $post ), $s );
		} catch ( Exception $e ) {
			return new WP_Error( 'gwsc_render', $e->getMessage() );
		}
	}

	/** Kartu + slide carousel (kalau ada target yang memakainya). @return array|WP_Error */
	public static function build_all( $post_id ) {
		$card = self::build_card( $post_id );
		if ( is_wp_error( $card ) ) {
			return $card;
		}
		$card['carousel'] = array();
		if ( self::feed_enabled() || GWSC_Postiz::wanted( GWSC_Postiz::FEED ) || ( GWSC_Zernio::wants( 'tiktok' ) && 'photo' === self::get( 'tt_format' ) ) ) {
			$slides = GWSC_Carousel::build( $post_id );
			if ( is_wp_error( $slides ) ) {
				self::log( $post_id, 'wordpress', 'error', 'Carousel gagal dibuat: ' . $slides->get_error_message() . ' (dikirim sebagai gambar tunggal)' );
			} else {
				$card['carousel'] = $slides;
			}
		}
		return $card;
	}

	/** Kartu yang sudah pernah dibuat, kalau semua filenya masih ada. */
	private static function existing_card( $post_id ) {
		$card = get_post_meta( $post_id, '_gwsc_image', true );
		if ( ! is_array( $card ) || empty( $card['path'] ) || ! file_exists( $card['path'] ) ) {
			return null;
		}
		$slides           = get_post_meta( $post_id, '_gwsc_carousel', true );
		$card['carousel'] = is_array( $slides ) ? $slides : array();
		foreach ( $card['carousel'] as $s ) {
			if ( ! file_exists( $s['path'] ) ) {
				return null;
			}
		}
		return $card;
	}

	/** Kartu untuk mengulang satu media sosial: gambar yang baru dibuat dipakai lagi, karena mungkin masih diambil media sosial lain. */
	public static function card_for_retry( $post_id ) {
		$card = self::existing_card( $post_id );
		$busy = false;
		foreach ( array( 'gwsc_postiz_send', 'gwsc_zernio_send' ) as $hook ) {
			foreach ( array_merge( GWSC_Postiz::FEED, GWSC_Zernio::PLATFORMS ) as $p ) {
				$busy = $busy || wp_next_scheduled( $hook, array( (int) $post_id, $p ) );
			}
		}
		$made = $card ? (int) filemtime( $card['path'] ) : 0;
		if ( $card && ( $busy || ( $made > time() - HOUR_IN_SECONDS && $made >= (int) get_post_modified_time( 'U', true, $post_id ) ) ) ) {
			return $card;
		}
		return self::build_all( $post_id );
	}

	/** @return array{path:string,url:string,text:string}|WP_Error */
	public static function build_card( $post_id ) {
		$post = get_post( $post_id );
		$img  = self::render_image( $post );
		if ( is_wp_error( $img ) ) {
			return $img;
		}

		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'gwigwi-social';
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'gwsc_dir', 'Folder uploads/gwigwi-social tidak bisa dibuat.' );
		}

		// Hapus gambar lama artikel ini.
		$old = get_post_meta( $post_id, '_gwsc_image', true );
		if ( is_array( $old ) && ! empty( $old['path'] ) && file_exists( $old['path'] ) ) {
			wp_delete_file( $old['path'] );
		}
		if ( is_array( $old ) && ! empty( $old['pin_path'] ) && file_exists( $old['pin_path'] ) ) {
			wp_delete_file( $old['pin_path'] );
		}

		$name = $post_id . '-' . sanitize_title( mb_substr( $post->post_name ? $post->post_name : 'post', 0, 60 ) ) . '-' . time() . '.jpg';
		$path = trailingslashit( $dir ) . $name;
		$ok   = imagejpeg( $img, $path, max( 60, min( 100, (int) self::get( 'jpeg_quality' ) ) ) );
		imagedestroy( $img );
		if ( ! $ok ) {
			return new WP_Error( 'gwsc_save', 'Gagal menyimpan gambar.' );
		}

		$card = array(
			'path' => $path,
			'url'  => trailingslashit( $up['baseurl'] ) . 'gwigwi-social/' . $name,
			'text' => self::card_text( $post ),
		);

		// Sampul khusus Pinterest: tombol "Baca di gwigwi.com" (link di Pinterest bisa diklik).
		$t = self::targets();
		if ( $t['pinterest'] && self::get( 'pin_cta' ) && GWSC_Template::has_cta() ) {
			$pin = self::render_image( $post, true );
			if ( ! is_wp_error( $pin ) ) {
				$pname = str_replace( '.jpg', '-pin.jpg', $name );
				if ( imagejpeg( $pin, trailingslashit( $dir ) . $pname, max( 60, min( 100, (int) self::get( 'jpeg_quality' ) ) ) ) ) {
					$card['pin_path'] = trailingslashit( $dir ) . $pname;
					$card['pin_url']  = trailingslashit( $up['baseurl'] ) . 'gwigwi-social/' . $pname;
				}
				imagedestroy( $pin );
			}
		}
		update_post_meta( $post_id, '_gwsc_image', $card );
		return $card;
	}

	public static function story_overlay_path() {
		$id = (int) self::get( 'story_overlay_id' );
		if ( $id ) {
			$p = get_attached_file( $id );
			if ( $p && is_readable( $p ) ) {
				return $p;
			}
		}
		return GWSC_DIR . GWSC_Template::overlay( 'story' );
	}

	public static function story_options() {
		$s                  = GWSC_Template::options( self::get(), 'story' );
		$s['line_height']   = 1.09;
		$s['min_font_size'] = max( (float) $s['min_font_size'], 36 );
		return $s;
	}

	/** Tata letak story untuk TikTok: teks dinaikkan & sedikit dipersempit supaya tidak tertutup caption dan tombol TikTok. */
	public static function tiktok_options() {
		$s    = self::story_options();
		$lift = max( 0, min( 400, (int) $s['tt_lift'] ) );

		$s['lift']              = $lift;
		$s['story_title_y']     = (int) $s['story_title_y'] - $lift;
		$s['story_text_bottom'] = (int) $s['story_text_bottom'] - $lift - ( $lift && 'label' !== ( $s['style'] ?? '' ) ? 30 : 0 ); // jarak ke tombol merah di overlay GwiGwi
		$s['story_zone_bottom'] = max( (int) $s['story_zone_top'] + 300, (int) $s['story_zone_bottom'] - $lift );
		if ( $lift ) {
			$s['max_width'] = min( (int) $s['max_width'], 820 );
		}
		return $s;
	}

	/**
	 * Buat story: video MP4 (kalau ffmpeg tersedia) atau JPG statis.
	 *
	 * @param bool $preview Simpan sebagai file preview (tidak menimpa meta).
	 * @param string $for '' = Instagram/Facebook, 'tiktok' = versi TikTok (file & meta terpisah).
	 * @return array{path:string,url:string,type:string}|WP_Error
	 */
	public static function build_story( $post_id, $preview = false, $for = '' ) {
		$post     = get_post( $post_id );
		$thumb_id = self::photo_id( $post );
		$photo    = $thumb_id ? get_attached_file( $thumb_id ) : '';
		if ( ! $photo || ! is_readable( $photo ) ) {
			return new WP_Error( 'gwsc_no_thumb', 'Artikel tidak punya featured image.' );
		}

		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'gwigwi-social';
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'gwsc_dir', 'Folder uploads/gwigwi-social tidak bisa dibuat.' );
		}
		$work = trailingslashit( get_temp_dir() ) . 'gwsc-story-' . $post_id . '-' . wp_generate_password( 6, false, false );

		@set_time_limit( 120 );
		try {
			$p = GWSC_Story::prepare(
				$photo,
				self::story_overlay_path(),
				self::font_path(),
				GWSC_DIR . 'assets/fonts/OpenSauceSans-Regular.ttf',
				self::card_text( $post ),
				self::excerpt( $post ),
				'tiktok' === $for ? self::tiktok_options() : self::story_options(),
				$work
			);
			$p['motion'] = GWSC_Story::pick_motion( (string) self::get( 'story_motion' ), $post_id );
			$base        = $post_id . ( 'tiktok' === $for ? '-tiktok-' : '-story-' ) . ( $preview ? 'preview' : time() );
			$ffmpeg = GWSC_Story::ffmpeg_path( (string) self::get( 'ffmpeg_path' ) );
			if ( $ffmpeg ) {
				$name = $base . '.mp4';
				$song = GWSC_Music::next( $for, $preview );
				if ( $song ) {
					$p['music'] = array( 'path' => $song['path'], 'volume' => GWSC_Music::volume() );
				}
				try {
					GWSC_Story::render_video( $p, $ffmpeg, trailingslashit( $dir ) . $name, (int) self::get( 'story_duration' ) );
				} catch ( RuntimeException $e ) {
					if ( ! $song ) {
						throw $e;
					}
					unset( $p['music'] ); // file lagu rusak: story tetap dibuat, tanpa musik
					GWSC_Story::render_video( $p, $ffmpeg, trailingslashit( $dir ) . $name, (int) self::get( 'story_duration' ) );
					if ( ! $preview ) {
						self::log( $post_id, 'wordpress', 'sent', 'Lagu "' . $song['name'] . '" tidak bisa dipakai, videonya dibuat tanpa musik.' );
					}
				}
				$type = 'video';
			} else {
				$name = $base . '.jpg';
				copy( $work . '/still.jpg', trailingslashit( $dir ) . $name );
				$type = 'image';
			}
		} catch ( Exception $e ) {
			GWSC_Story::cleanup( $work );
			return new WP_Error( 'gwsc_story', $e->getMessage() );
		}
		GWSC_Story::cleanup( $work );

		$story = array(
			'path' => trailingslashit( $dir ) . $name,
			'url'  => trailingslashit( $up['baseurl'] ) . 'gwigwi-social/' . $name,
			'type' => $type,
		);
		if ( ! $preview ) {
			$meta = 'tiktok' === $for ? '_gwsc_tiktok' : '_gwsc_story';
			$old  = get_post_meta( $post_id, $meta, true );
			if ( is_array( $old ) && ! empty( $old['path'] ) && $old['path'] !== $story['path'] && file_exists( $old['path'] ) ) {
				wp_delete_file( $old['path'] );
			}
			update_post_meta( $post_id, $meta, $story );
		}
		return $story;
	}

	/* ------------------------------------------------------------------ */
	/* Kirim ke n8n                                                        */
	/* ------------------------------------------------------------------ */

	public static function payload( $post, $card, $story = null, $targets = null ) {
		$terms = function ( $tax ) use ( $post ) {
			$t = get_the_terms( $post, $tax );
			return ( $t && ! is_wp_error( $t ) ) ? wp_list_pluck( $t, 'name' ) : array();
		};
		$content = self::clean( strip_shortcodes( $post->post_content ) );
		$content = preg_replace( '/\s+/u', ' ', $content );

		return array(
			'event'        => 'post_published',
			'post_id'      => $post->ID,
			'title'        => self::clean( get_the_title( $post ) ),
			'excerpt'      => self::excerpt( $post ),
			'content'      => mb_substr( $content, 0, 3000 ),
			'url'          => get_permalink( $post ),
			'categories'   => $terms( 'category' ),
			'tags'         => $terms( 'post_tag' ),
			'image_url'    => $card['url'],
			'card_text'    => $card['text'],
			'pinterest_image_url' => ! empty( $card['pin_url'] ) ? $card['pin_url'] : $card['url'],
			'carousel'     => array_map(
				function ( $s ) {
					return array( 'url' => $s['url'], 'title' => $s['title'] );
				},
				! empty( $card['carousel'] ) ? $card['carousel'] : array()
			),
			'pin_carousel' => (bool) self::get( 'pin_carousel' ),
			'story_url'    => $story ? $story['url'] : '',
			'story_type'   => $story ? $story['type'] : '',
			'targets'      => null === $targets ? self::n8n_targets() : $targets,
			'site_name'    => get_bloginfo( 'name' ),
			'callback_url' => rest_url( 'gwigwi-social/v1/result' ),
		);
	}

	public static function post_webhook( array $body ) {
		$url = trim( (string) self::get( 'webhook_url' ) );
		if ( ! $url ) {
			return new WP_Error( 'gwsc_no_url', 'URL webhook n8n belum diisi.' );
		}
		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 20,
				'headers' => array(
					'Content-Type'    => 'application/json',
					'X-GwiGwi-Secret' => self::get( 'secret' ),
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'gwsc_http', 'Gagal menghubungi n8n: ' . $res->get_error_message() );
		}
		$code = wp_remote_retrieve_response_code( $res );
		if ( $code < 200 || $code >= 300 ) {
			$hint = 404 === $code ? ' (workflow n8n belum di-Activate/Publish, atau path webhook beda)' : '';
			return new WP_Error( 'gwsc_http', 'n8n membalas HTTP ' . $code . $hint . ': ' . mb_substr( wp_remote_retrieve_body( $res ), 0, 200 ) );
		}
		return true;
	}

	public static function send( $post_id, $card, $story = null, $targets = null ) {
		return self::post_webhook( self::payload( get_post( $post_id ), $card, $story, $targets ) );
	}

	/** Ada story yang dikirim lewat n8n? */
	public static function n8n_story() {
		$t = self::n8n_targets();
		return $t['ig_story'] || $t['fb_story'];
	}

	/** Kirim story lewat jalurnya masing-masing (Postiz atau n8n). @return true|WP_Error */
	public static function deliver_story( $post_id, $story, $force = false ) {
		$res = GWSC_Postiz::dispatch_story( $post_id, $story, $force );
		if ( self::n8n_story() ) {
			return self::send_story_only( $post_id, $story );
		}
		// Postiz punya percobaan ulang sendiri: antrean tidak perlu mengulang, tombol manual menampilkan errornya.
		$err = $force ? array_values( array_filter( $res, 'is_wp_error' ) ) : array();
		return $err ? $err[0] : true;
	}

	/** Tombol "Kirim story sekarang". @return true|WP_Error */
	public static function send_story_now( $post_id ) {
		self::dequeue_story( $post_id );
		$story = self::build_story( $post_id );
		return is_wp_error( $story ) ? $story : self::deliver_story( $post_id, $story, true );
	}

	/** Kirim story saja lewat n8n (tanpa feed & tanpa caption AI). */
	public static function send_story_only( $post_id, $story, $targets = null, $log = true ) {
		$post = get_post( $post_id );
		$t    = null === $targets ? self::n8n_targets() : $targets;
		$img  = get_post_meta( $post_id, '_gwsc_image', true );
		$body = array(
			'event'        => 'story_only',
			'post_id'      => $post_id,
			'title'        => self::clean( get_the_title( $post ) ),
			'excerpt'      => self::excerpt( $post ),
			'url'          => get_permalink( $post ),
			'image_url'    => is_array( $img ) && ! empty( $img['url'] ) ? $img['url'] : '',
			'story_url'    => $story['url'],
			'story_type'   => $story['type'],
			'targets'      => array(
				'ig_feed'   => false,
				'ig_story'  => $t['ig_story'],
				'fb_feed'   => false,
				'fb_story'  => $t['fb_story'],
				'threads'   => false,
				'pinterest' => false,
			),
			'site_name'    => get_bloginfo( 'name' ),
			'callback_url' => rest_url( 'gwigwi-social/v1/result' ),
		);
		$r = self::post_webhook( $body );
		if ( ! $log ) {
			return $r;
		}
		if ( is_wp_error( $r ) ) {
			self::log( $post_id, 'n8n', 'error', 'Story gagal dikirim: ' . $r->get_error_message() );
		} else {
			self::log( $post_id, 'n8n', 'sent', 'Story (' . ( 'video' === $story['type'] ? 'video' : 'gambar' ) . ') dikirim ke n8n.', $story['url'] );
		}
		return $r;
	}

	/* ------------------------------------------------------------------ */
	/* Antrean story terjadwal                                             */
	/* ------------------------------------------------------------------ */

	const QUEUE = 'gwsc_story_queue';

	public static function queue() {
		return array_values( array_map( 'intval', (array) get_option( self::QUEUE, array() ) ) );
	}

	public static function enqueue_story( $post_id ) {
		$q = array_values( array_diff( self::queue(), array( (int) $post_id ) ) );
		$q[] = (int) $post_id;
		update_option( self::QUEUE, $q, false );
		update_post_meta( $post_id, '_gwsc_story_queued', time() );
		return count( $q );
	}

	public static function dequeue_story( $post_id ) {
		update_option( self::QUEUE, array_values( array_diff( self::queue(), array( (int) $post_id ) ) ), false );
		delete_post_meta( $post_id, '_gwsc_story_queued' );
	}

	public static function in_hours( $ts ) {
		$start = (int) self::get( 'story_hour_start' );
		$end   = (int) self::get( 'story_hour_end' );
		if ( $start === $end ) {
			return true; // 24 jam
		}
		$h = (int) wp_date( 'G', $ts );
		return $start < $end ? ( $h >= $start && $h < $end ) : ( $h >= $start || $h < $end );
	}

	/** Perkiraan waktu kirim untuk urutan ke-$pos di antrean. */
	public static function estimate_time( $pos ) {
		$interval = max( 5, (int) self::get( 'story_interval' ) ) * MINUTE_IN_SECONDS;
		$last     = (int) get_option( 'gwsc_story_last', 0 );
		$t        = max( time(), $last + $interval );
		for ( $i = 1; $i <= $pos; $i++ ) {
			$guard = 0;
			while ( ! self::in_hours( $t ) && $guard++ < 96 ) {
				$t += 15 * MINUTE_IN_SECONDS;
			}
			if ( $i < $pos ) {
				$t += $interval;
			}
		}
		return $t;
	}

	/** Dijalankan WP-Cron tiap 5 menit: kirim 1 story kalau sudah waktunya. */
	public static function story_tick() {
		$q = self::queue();
		if ( ! $q || GWSC_Background::wrong_cron() ) {
			return; // dipanggil lewat web: tunggu giliran cron server supaya hasilnya video
		}
		$interval = max( 5, (int) self::get( 'story_interval' ) ) * MINUTE_IN_SECONDS;
		$last     = (int) get_option( 'gwsc_story_last', 0 );
		if ( time() - $last < $interval - 30 || ! self::in_hours( time() ) ) {
			return;
		}
		if ( get_transient( 'gwsc_story_lock' ) ) {
			return;
		}
		set_transient( 'gwsc_story_lock', 1, 5 * MINUTE_IN_SECONDS );

		while ( $q ) {
			$post_id = array_shift( $q );
			$post    = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status || get_post_meta( $post_id, '_gwsc_skip', true ) || ! self::story_enabled() ) {
				self::dequeue_story( $post_id );
				continue;
			}
			$story = self::build_story( $post_id );
			if ( is_wp_error( $story ) ) {
				self::log( $post_id, 'wordpress', 'error', 'Story gagal dibuat: ' . $story->get_error_message() . ' (dihapus dari antrean)' );
				self::dequeue_story( $post_id );
				continue;
			}
			$r = self::deliver_story( $post_id, $story );
			update_option( 'gwsc_story_last', time(), false );
			if ( is_wp_error( $r ) ) {
				$tries = (int) get_post_meta( $post_id, '_gwsc_story_tries', true ) + 1;
				if ( $tries >= 3 ) {
					delete_post_meta( $post_id, '_gwsc_story_tries' );
					self::dequeue_story( $post_id );
				} else {
					update_post_meta( $post_id, '_gwsc_story_tries', $tries ); // tetap di depan antrean, dicoba lagi di slot berikutnya
				}
			} else {
				delete_post_meta( $post_id, '_gwsc_story_tries' );
				self::dequeue_story( $post_id );
			}
			break; // satu story per slot
		}
		delete_transient( 'gwsc_story_lock' );
	}

	/* ------------------------------------------------------------------ */
	/* Log & laporan balik dari n8n                                        */
	/* ------------------------------------------------------------------ */

	public static function log( $post_id, $platform, $status, $message, $url = '' ) {
		$log = get_post_meta( $post_id, '_gwsc_log', true );
		$log = is_array( $log ) ? $log : array();
		$log[] = array(
			'time'     => time(),
			'platform' => $platform,
			'status'   => $status,
			'message'  => $message,
			'url'      => $url,
		);
		$log = array_slice( $log, -60 );
		update_post_meta( $post_id, '_gwsc_log', wp_slash( $log ) );
		GWSC_Log::index( $post_id, $log );
	}

	public static function register_rest() {
		register_rest_route(
			'gwigwi-social/v1',
			'/result',
			array(
				'methods'             => 'POST',
				'permission_callback' => function ( WP_REST_Request $r ) {
					$secret = (string) GWSC_Plugin::get( 'secret' );
					return '' !== $secret && hash_equals( $secret, (string) $r->get_header( 'x-gwigwi-secret' ) );
				},
				'callback'            => function ( WP_REST_Request $r ) {
					$post_id = (int) $r->get_param( 'post_id' );
					if ( ! get_post( $post_id ) ) {
						return new WP_Error( 'gwsc_no_post', 'Post tidak ditemukan.', array( 'status' => 404 ) );
					}
					GWSC_Plugin::log(
						$post_id,
						sanitize_key( $r->get_param( 'platform' ) ),
						sanitize_key( $r->get_param( 'status' ) ),
						sanitize_text_field( (string) $r->get_param( 'message' ) ),
						esc_url_raw( (string) $r->get_param( 'url' ) )
					);
					return array( 'ok' => true );
				},
			)
		);
	}
}
