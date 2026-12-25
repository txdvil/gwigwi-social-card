<?php
/**
 * Halaman pengaturan, meta box di editor, preview, kirim ulang.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GWSC_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta' ), 10, 2 );
		add_action( 'admin_post_gwsc_preview', array( __CLASS__, 'preview' ) );
		add_action( 'admin_post_gwsc_preview_story', array( __CLASS__, 'preview_story' ) );
		add_action( 'admin_post_gwsc_preview_carousel', array( __CLASS__, 'preview_carousel' ) );
		add_action( 'admin_post_gwsc_story_now', array( __CLASS__, 'story_now' ) );
		add_action( 'admin_post_gwsc_queue_clear', array( __CLASS__, 'queue_clear' ) );
		add_action( 'admin_post_gwsc_resend', array( __CLASS__, 'resend' ) );
		add_action( 'admin_post_gwsc_zernio_refresh', array( __CLASS__, 'zernio_refresh' ) );
		add_action( 'admin_post_gwsc_postiz_refresh', array( __CLASS__, 'postiz_refresh' ) );
		add_action( 'admin_post_gwsc_zernio_now', array( __CLASS__, 'zernio_now' ) );
		add_action( 'admin_post_gwsc_test', array( __CLASS__, 'test_webhook' ) );
		add_action( 'admin_post_gwsc_regen_secret', array( __CLASS__, 'regen_secret' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GWSC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=gwsc' ) ) . '">Pengaturan</a>' );
		return $links;
	}

	public static function menu() {
		$hook = add_options_page( 'GwiGwi Social Card', 'GwiGwi Social Card', 'manage_options', 'gwsc', array( __CLASS__, 'page' ) );
		add_action( 'admin_print_scripts-' . $hook, 'wp_enqueue_media' );
	}

	public static function register() {
		register_setting( 'gwsc', GWSC_Plugin::OPT, array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	public static function sanitize( $in ) {
		$d   = GWSC_Plugin::defaults();
		$cur = GWSC_Plugin::get();
		$in  = (array) $in;
		// Dipanggil dari kode (bukan form pengaturan): simpan apa adanya.
		if ( empty( $in['_form'] ) ) {
			return wp_parse_args( $in, $cur );
		}
		$out = array(
			'enabled'       => empty( $in['enabled'] ) ? 0 : 1,
			'webhook_url'   => esc_url_raw( trim( (string) ( $in['webhook_url'] ?? '' ) ) ),
			'secret'        => $cur['secret'] ? $cur['secret'] : wp_generate_password( 32, false ),
			'post_types'    => array_values( array_intersect( (array) ( $in['post_types'] ?? array() ), get_post_types( array( 'public' => true ) ) ) ),
			'template'      => isset( GWSC_Template::all()[ $in['template'] ?? '' ] ) ? (string) $in['template'] : (string) $cur['template'],
			'overlay_id'    => absint( $in['overlay_id'] ?? 0 ),
			'font'          => isset( GWSC_Plugin::fonts()[ $in['font'] ?? '' ] ) ? $in['font'] : $d['font'],
			'text_color'    => sanitize_hex_color( $in['text_color'] ?? '' ) ? sanitize_hex_color( $in['text_color'] ) : $d['text_color'],
			'fit_mode'      => in_array( $in['fit_mode'] ?? '', array( 'auto', 'cover', 'blur' ), true ) ? $in['fit_mode'] : 'auto',
			'text_source'   => in_array( $in['text_source'] ?? '', array( 'title', 'excerpt' ), true ) ? $in['text_source'] : 'title',
		);
		$out['targets'] = array();
		foreach ( array_keys( $d['targets'] ) as $k ) {
			$out['targets'][ $k ] = empty( $in['targets'][ $k ] ) ? 0 : 1;
		}
		foreach ( array( 'carousel', 'pin_carousel', 'pin_cta' ) as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		$out['carousel_min']     = max( 2, min( 10, absint( $in['carousel_min'] ?? $d['carousel_min'] ) ) );
		$out['carousel_max']     = max( 2, min( 10, absint( $in['carousel_max'] ?? $d['carousel_max'] ) ) );
		$out['slide_overlay_id'] = absint( $in['slide_overlay_id'] ?? 0 );
		$out['pin_cta_text']     = sanitize_text_field( $in['pin_cta_text'] ?? '' );
		$out['cta_box']          = preg_match( '/^\s*\d+\s*,\s*\d+\s*,\s*\d+\s*,\s*\d+\s*$/', (string) ( $in['cta_box'] ?? '' ) ) ? preg_replace( '/\s+/', '', $in['cta_box'] ) : $d['cta_box'];
		foreach ( array( 'slide_text_bottom', 'slide_zone_top', 'kicker_size' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) && is_numeric( $in[ $k ] ) ? (int) $in[ $k ] : $d[ $k ];
		}
		$zk                 = trim( sanitize_text_field( $in['zernio_key'] ?? '' ) );
		$out['zernio_key']  = ! empty( $in['zernio_key_clear'] ) ? '' : ( GWSC_Zernio::valid_key( $zk ) ? $zk : (string) $cur['zernio_key'] );
		if ( '' !== $zk && ! GWSC_Zernio::valid_key( $zk ) ) {
			add_settings_error( 'gwsc', 'gwsc_zernio_key', 'API key Zernio tidak disimpan: formatnya harus diawali "sk_".' );
		}
		// Postiz.
		$out['meta_via']   = 'postiz' === ( $in['meta_via'] ?? '' ) ? 'postiz' : 'n8n';
		$out['postiz_url'] = esc_url_raw( trim( (string) ( $in['postiz_url'] ?? '' ) ), array( 'https', 'http' ) );
		$pk                = trim( sanitize_text_field( $in['postiz_key'] ?? '' ) );
		$pk_ok             = (bool) preg_match( '/^[A-Za-z0-9_\-.=+\/]{20,}$/', $pk );
		$out['postiz_key'] = ! empty( $in['postiz_key_clear'] ) ? '' : ( $pk_ok ? $pk : (string) $cur['postiz_key'] );
		if ( '' !== $pk && ! $pk_ok ) {
			add_settings_error( 'gwsc', 'gwsc_postiz_key', 'API key Postiz tidak disimpan: formatnya tidak dikenali.' );
		}
		foreach ( array( 'postiz_instagram', 'postiz_facebook', 'postiz_threads' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $in[ $k ] ) : (string) $cur[ $k ];
		}
		$out['th_chain']   = empty( $in['th_chain'] ) ? 0 : 1;
		$out['pin_via']     = 'zernio' === ( $in['pin_via'] ?? '' ) ? 'zernio' : 'n8n';
		$out['tt_format']   = 'photo' === ( $in['tt_format'] ?? '' ) ? 'photo' : 'story';
		$out['tt_lift']     = isset( $in['tt_lift'] ) && is_numeric( $in['tt_lift'] ) ? max( 0, min( 400, (int) $in['tt_lift'] ) ) : (int) $cur['tt_lift'];
		$out['tt_mode']     = 'draft' === ( $in['tt_mode'] ?? '' ) ? 'draft' : 'direct';
		$out['tt_music_mode'] = in_array( $in['tt_music_mode'] ?? '', array( 'auto', 'random', 'picks', 'own', 'none' ), true ) ? $in['tt_music_mode'] : GWSC_Zernio::music_mode();
		$out['tt_country']    = isset( $in['tt_country'] ) ? strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $in['tt_country'] ), 0, 2 ) ) : (string) $cur['tt_country'];
		$out['tt_country']    = 2 === strlen( $out['tt_country'] ) ? $out['tt_country'] : '';
		$out['tt_genre']      = isset( $in['tt_genre'] ) ? sanitize_text_field( $in['tt_genre'] ) : (string) $cur['tt_genre'];
		$out['tt_picks']      = (array) $cur['tt_picks'];
		if ( isset( $in['tt_picks_form'] ) ) {
			$known = $out['tt_picks']; // lagu yang sudah keluar dari chart tetap boleh dipertahankan
			$rows  = GWSC_Zernio::sounds();
			foreach ( is_wp_error( $rows ) ? array() : $rows as $r ) {
				$known[ $r['id'] ] = $r['name'] . ' – ' . $r['artist'];
			}
			$out['tt_picks'] = array_intersect_key( $known, array_flip( array_map( 'strval', (array) ( $in['tt_picks'] ?? array() ) ) ) );
		}
		$out['tt_comment']  = empty( $in['tt_comment'] ) ? 0 : 1;
		foreach ( array( 'zernio_tiktok', 'zernio_pinterest', 'zernio_board' ) as $k ) {
			// Kolom tidak tampil selama daftar akun belum dimuat: pertahankan nilai lama.
			$out[ $k ] = isset( $in[ $k ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $in[ $k ] ) : (string) $cur[ $k ];
		}
		foreach ( array( 'tt_caption', 'pin_caption', 'ig_caption', 'fb_caption', 'th_caption' ) as $k ) {
			$v         = trim( sanitize_textarea_field( $in[ $k ] ?? '' ) );
			$out[ $k ] = '' !== $v ? $v : $d[ $k ];
		}
		$out['story_summary']  = empty( $in['story_summary'] ) ? 0 : 1;
		$out['story_music']        = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $in['story_music'] ?? array() ) ) ) ) );
		$out['story_music_on']     = empty( $in['story_music_on'] ) ? 0 : 1;
		$out['story_music_volume'] = max( 5, min( 100, absint( $in['story_music_volume'] ?? 80 ) ) );
		$out['story_schedule'] = empty( $in['story_schedule'] ) ? 0 : 1;
		$out['story_interval'] = max( 5, absint( $in['story_interval'] ?? 30 ) );
		$out['story_hour_start'] = min( 23, absint( $in['story_hour_start'] ?? 7 ) );
		$out['story_hour_end']   = min( 23, absint( $in['story_hour_end'] ?? 22 ) );
		$out['story_motion']  = in_array( $in['story_motion'] ?? '', array_merge( array( 'random' ), GWSC_Story::MOTIONS ), true ) ? $in['story_motion'] : 'random';
		$out['ffmpeg_path']   = sanitize_text_field( $in['ffmpeg_path'] ?? '' );
		$out['update_url']    = esc_url_raw( trim( (string) ( $in['update_url'] ?? '' ) ) );
		$out['update_repo']   = preg_match( '#^[\w.-]+/[\w.-]+$#', trim( (string) ( $in['update_repo'] ?? '' ) ) ) ? trim( $in['update_repo'] ) : '';
		$tok                  = trim( sanitize_text_field( $in['update_token'] ?? '' ) );
		// Hanya terima format token GitHub (cegah password yang terisi otomatis oleh browser).
		$out['update_token']  = preg_match( '/^(ghp_|github_pat_|gho_|ghs_)[A-Za-z0-9_]+$/', $tok ) ? $tok : '';
		foreach ( array( 'story_overlay_id', 'story_duration', 'story_title_y', 'story_text_bottom', 'story_zone_top', 'story_zone_bottom' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) && is_numeric( $in[ $k ] ) ? (int) $in[ $k ] : $d[ $k ];
		}
		$out['story_duration']     = max( 5, min( 30, $out['story_duration'] ) );
		$out['story_summary_size'] = isset( $in['story_summary_size'] ) && is_numeric( $in['story_summary_size'] ) ? (float) $in['story_summary_size'] : $d['story_summary_size'];
		foreach ( array( 'font_size', 'min_font_size', 'line_height', 'ratio_tolerance' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) && is_numeric( $in[ $k ] ) ? (float) $in[ $k ] : $d[ $k ];
		}
		foreach ( array( 'text_x', 'text_y', 'max_width', 'max_lines', 'jpeg_quality', 'delay', 'zone_top', 'zone_bottom' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) && is_numeric( $in[ $k ] ) ? (int) $in[ $k ] : $d[ $k ];
		}
		if ( empty( $out['post_types'] ) ) {
			$out['post_types'] = array( 'post' );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */

	private static function latest_post_with_thumb() {
		$q = get_posts(
			array(
				'post_type'      => (array) GWSC_Plugin::get( 'post_types' ),
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'meta_key'       => '_thumbnail_id', // phpcs:ignore
			)
		);
		return $q ? $q[0] : null;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s      = GWSC_Plugin::get();
		$o      = GWSC_Plugin::OPT;
		$issues = GWSC_Renderer::check();
		$latest = self::latest_post_with_thumb();
		$fails  = GWSC_Log::fail_count();
		$ov_url = $s['overlay_id'] ? wp_get_attachment_url( $s['overlay_id'] ) : GWSC_URL . GWSC_Template::overlay( 'feed' );
		?>
		<div class="wrap">
			<h1>GwiGwi Social Card</h1>
			<?php if ( $issues ) : ?>
				<div class="notice notice-error"><p><strong>Server belum siap:</strong> <?php echo esc_html( implode( ' ', $issues ) ); ?></p></div>
			<?php endif; ?>

			<p>
				<?php if ( $latest ) : ?>
					<a class="button button-primary" target="_blank" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_preview&post_id=' . $latest->ID ), 'gwsc_preview_' . $latest->ID ) ); ?>">Preview gambar (artikel terbaru)</a>
					<a class="button" target="_blank" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_preview_story&post_id=' . $latest->ID ), 'gwsc_preview_story_' . $latest->ID ) ); ?>">Preview story</a>
				<?php endif; ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'gwsc' ); ?>
				<input type="hidden" name="<?php echo esc_attr( $o ); ?>[_form]" value="1">
				<h2 class="nav-tab-wrapper" id="gwsc-tabs" style="display:none">
					<?php foreach ( array( 'umum' => 'Umum', 'log' => 'Log', 'desain' => 'Desain', 'story' => 'Story & video', 'postiz' => 'Postiz', 'zernio' => 'Zernio', 'n8n' => 'n8n', 'update' => 'Update' ) as $k => $l ) : ?>
						<a class="nav-tab" href="#gwsc-tab-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?><?php if ( 'log' === $k && $fails ) : ?> <span style="background:#d63638;color:#fff;border-radius:9px;padding:1px 7px;font-size:11px"><?php echo (int) $fails; ?></span><?php endif; ?></a>
					<?php endforeach; ?>
				</h2>
				<?php
				// Overlay bawaan memuat logo & kontak GwiGwi.
				if ( 'gwigwi' === GWSC_Template::current() && ! GWSC_Template::matches_site() ) :
					$need = array_keys( array_filter( array( 'gambar feed' => ! $s['overlay_id'], 'slide carousel' => ! $s['slide_overlay_id'], 'story & video TikTok' => ! $s['story_overlay_id'] ) ) );
					if ( $need ) :
						?>
						<div class="notice notice-warning inline"><p>⚠️ Overlay bawaan memakai logo dan kontak <strong>GwiGwi</strong>. Pilih template lain di tab Desain, atau ganti overlay untuk: <strong><?php echo esc_html( implode( ', ', $need ) ); ?></strong>.</p></div>
						<?php
					endif;
				endif;
				?>

				<div class="gwsc-panel" id="gwsc-tab-umum">
				<h2>Umum</h2>
				<table class="form-table" role="presentation">
					<tr><th>Posting otomatis</th><td><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?>> <strong>Kirim otomatis saat artikel terbit</strong></label>
						<p class="description">Saklar utama untuk semua media sosial, baik lewat Postiz, Zernio, maupun n8n. Kalau mati, artikel hanya terkirim lewat tombol di editor.</p></td></tr>
					<tr><th>Tipe konten</th><td>
						<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) : if ( 'attachment' === $pt->name ) { continue; } ?>
							<label style="margin-right:12px"><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[post_types][]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( in_array( $pt->name, (array) $s['post_types'], true ) ); ?>> <?php echo esc_html( $pt->labels->singular_name ); ?></label>
						<?php endforeach; ?>
					</td></tr>
					<tr><th><label for="gwsc-delay">Jeda sebelum proses</label></th><td><input id="gwsc-delay" type="number" min="5" class="small-text" name="<?php echo esc_attr( $o ); ?>[delay]" value="<?php echo esc_attr( $s['delay'] ); ?>"> detik</td></tr>
				</table>

				<h2>Posting ke mana</h2>
				<table class="form-table" role="presentation">
					<?php
					$tg   = GWSC_Plugin::targets();
					$rows = array(
						'Instagram'     => array( 'ig_feed' => 'Feed (post)', 'ig_story' => 'Story (video 9:16)' ),
						'Facebook Page' => array( 'fb_feed' => 'Feed (post)', 'fb_story' => 'Story (video 9:16)' ),
						'Lainnya'       => array( 'threads' => 'Threads', 'pinterest' => 'Pinterest', 'tiktok' => 'TikTok (lewat Zernio)' ),
					);
					foreach ( $rows as $label => $opts ) :
						?>
						<tr><th><?php echo esc_html( $label ); ?></th><td>
							<?php foreach ( $opts as $k => $l ) : ?>
								<label style="margin-right:16px"><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[targets][<?php echo esc_attr( $k ); ?>]" value="1" <?php checked( $tg[ $k ] ); ?>> <?php echo esc_html( $l ); ?></label>
							<?php endforeach; ?>
						</td></tr>
					<?php endforeach; ?>
				</table>
				<?php self::routes(); ?>
				<p class="description">Jalur Instagram, Facebook, dan Threads dipilih di tab Postiz. Jalur Pinterest dipilih di tab Zernio. Story tidak bisa diberi link (batasan API), jadi CTA ada di gambar.</p>
				</div>

				<div class="gwsc-panel" id="gwsc-tab-log">
					<?php GWSC_Log::render(); ?>
				</div>

				<div class="gwsc-panel" id="gwsc-tab-desain">
				<h2>Template desain</h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="gwsc-tpl">Template</label></th><td>
						<select id="gwsc-tpl" name="<?php echo esc_attr( $o ); ?>[template]">
							<?php foreach ( GWSC_Template::all() as $k => $t ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( GWSC_Template::current(), $k ); ?>><?php echo esc_html( $t['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">Dipakai untuk gambar feed, slide carousel, story, dan video TikTok. Setelah diganti, klik Save lalu cek dengan tombol Preview.<?php if ( GWSC_Template::fixed_text() ) : ?> Template ini mengatur posisi dan ukuran teksnya sendiri, jadi isian ukuran font dan posisi teks tidak berpengaruh.<?php endif; ?> Overlay yang Anda unggah sendiri tetap didahulukan.</p>
					</td></tr>
				</table>

				<h2>Template gambar (1080×1350)</h2>
				<table class="form-table" role="presentation">
					<tr><th>Overlay PNG</th><td>
						<img id="gwsc-ov-img" src="<?php echo esc_url( $ov_url ); ?>" style="width:160px;height:200px;object-fit:cover;background:#ccc repeat;border:1px solid #ddd;display:block;margin-bottom:6px">
						<input type="hidden" id="gwsc-ov" name="<?php echo esc_attr( $o ); ?>[overlay_id]" value="<?php echo esc_attr( $s['overlay_id'] ); ?>">
						<button type="button" class="button" id="gwsc-ov-pick">Ganti overlay…</button>
						<button type="button" class="button-link" id="gwsc-ov-reset">Pakai bawaan</button>
						<p class="description">PNG transparan 1080×1350 (foto & judul tidak ikut).</p>
					</td></tr>
					<tr><th>Foto yang rasionya beda</th><td>
						<select name="<?php echo esc_attr( $o ); ?>[fit_mode]">
							<option value="auto" <?php selected( $s['fit_mode'], 'auto' ); ?>>Otomatis (disarankan)</option>
							<option value="blur" <?php selected( $s['fit_mode'], 'blur' ); ?>>Selalu foto utuh + latar blur</option>
							<option value="cover" <?php selected( $s['fit_mode'], 'cover' ); ?>>Selalu penuhi kanvas (foto dipotong)</option>
						</select>
						Toleransi <input type="number" step="0.01" min="0" max="1" class="small-text" name="<?php echo esc_attr( $o ); ?>[ratio_tolerance]" value="<?php echo esc_attr( $s['ratio_tolerance'] ); ?>">
						<p class="description">Otomatis: foto yang rasionya hampir pas (selisih ≤ toleransi, 0.03 = 3%) dipakai penuh. Foto portrait/kotak tampil utuh selebar/setinggi kanvas dengan latar blur (tidak dipotong). Foto landscape dipasang utuh di area foto di bawah. Berlaku untuk feed dan story.</p>
						<p>Area foto utuh: dari Y <input type="number" class="small-text" name="<?php echo esc_attr( $o ); ?>[zone_top]" value="<?php echo esc_attr( $s['zone_top'] ); ?>"> sampai Y <input type="number" class="small-text" name="<?php echo esc_attr( $o ); ?>[zone_bottom]" value="<?php echo esc_attr( $s['zone_bottom'] ); ?>"> px</p>
					</td></tr>
					<tr><th>Teks di gambar</th><td>
						<select name="<?php echo esc_attr( $o ); ?>[text_source]">
							<option value="title" <?php selected( $s['text_source'], 'title' ); ?>>Judul artikel</option>
							<option value="excerpt" <?php selected( $s['text_source'], 'excerpt' ); ?>>Ringkasan (excerpt / meta description Yoast)</option>
						</select>
						<p class="description">Bisa diganti per artikel lewat kotak "Social Card" di editor.</p>
					</td></tr>
					<tr><th>Font</th><td><select name="<?php echo esc_attr( $o ); ?>[font]">
						<?php foreach ( GWSC_Plugin::fonts() as $file => $label ) : ?>
							<option value="<?php echo esc_attr( $file ); ?>" <?php selected( $s['font'], $file ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
					<tr><th>Ukuran font</th><td>
						<input type="number" step="0.5" class="small-text" name="<?php echo esc_attr( $o ); ?>[font_size]" value="<?php echo esc_attr( $s['font_size'] ); ?>"> maks &nbsp;
						<input type="number" step="0.5" class="small-text" name="<?php echo esc_attr( $o ); ?>[min_font_size]" value="<?php echo esc_attr( $s['min_font_size'] ); ?>"> min
						<p class="description">Angkanya sama dengan font size di Canva. Judul panjang otomatis mengecil sampai ukuran min, lalu dipotong dengan "…".</p>
					</td></tr>
					<tr><th>Jarak baris</th><td><input type="number" step="0.01" class="small-text" name="<?php echo esc_attr( $o ); ?>[line_height]" value="<?php echo esc_attr( $s['line_height'] ); ?>"> × ukuran font</td></tr>
					<tr><th>Area teks (px)</th><td>
						X <input type="number" class="small-text" name="<?php echo esc_attr( $o ); ?>[text_x]" value="<?php echo esc_attr( $s['text_x'] ); ?>">
						Y atas <input type="number" class="small-text" name="<?php echo esc_attr( $o ); ?>[text_y]" value="<?php echo esc_attr( $s['text_y'] ); ?>">
						Lebar maks <input type="number" class="small-text" name="<?php echo esc_attr( $o ); ?>[max_width]" value="<?php echo esc_attr( $s['max_width'] ); ?>">
						Baris maks <input type="number" min="1" class="small-text" name="<?php echo esc_attr( $o ); ?>[max_lines]" value="<?php echo esc_attr( $s['max_lines'] ); ?>">
					</td></tr>
					<tr><th>Warna teks</th><td><input type="text" class="small-text code" name="<?php echo esc_attr( $o ); ?>[text_color]" value="<?php echo esc_attr( $s['text_color'] ); ?>"></td></tr>
					<tr><th>Kualitas JPEG</th><td><input type="number" min="60" max="100" class="small-text" name="<?php echo esc_attr( $o ); ?>[jpeg_quality]" value="<?php echo esc_attr( $s['jpeg_quality'] ); ?>"></td></tr>
				</table>

				<h2>Carousel listicle</h2>
				<table class="form-table" role="presentation">
					<tr><th>Carousel otomatis</th><td>
						<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[carousel]" value="1" <?php checked( $s['carousel'] ); ?>> Artikel listicle diposting sebagai <strong>carousel</strong> (sampul + 1 slide per poin)</label>
						<p class="description">Listicle dikenali dari subjudul H2/H3 bernomor ("1. …", "2. …") minimal
						<input type="number" min="2" max="10" class="small-text" name="<?php echo esc_attr( $o ); ?>[carousel_min]" value="<?php echo esc_attr( $s['carousel_min'] ); ?>"> poin.
						Foto tiap slide = gambar pertama di bawah subjudul (kalau tidak ada: featured image). Per artikel bisa dipaksa/dimatikan di kotak Social Card.</p>
						<p>Maksimal <input type="number" min="2" max="10" class="small-text" name="<?php echo esc_attr( $o ); ?>[carousel_max]" value="<?php echo esc_attr( $s['carousel_max'] ); ?>"> slide termasuk sampul (Instagram maks 10).</p>
					</td></tr>
					<tr><th>Overlay slide poin</th><td>
						<?php $slov = $s['slide_overlay_id'] ? wp_get_attachment_url( $s['slide_overlay_id'] ) : GWSC_URL . GWSC_Template::overlay( 'slide' ); ?>
						<img id="gwsc-slov-img" src="<?php echo esc_url( $slov ); ?>" style="width:160px;height:200px;object-fit:cover;background:#ccc;border:1px solid #ddd;display:block;margin-bottom:6px">
						<input type="hidden" id="gwsc-slov" name="<?php echo esc_attr( $o ); ?>[slide_overlay_id]" value="<?php echo esc_attr( $s['slide_overlay_id'] ); ?>">
						<button type="button" class="button" id="gwsc-slov-pick">Ganti overlay slide…</button>
						<button type="button" class="button-link" id="gwsc-slov-reset">Pakai bawaan</button>
						<p class="description">PNG transparan 1080×1350. Judul poin rata bawah (baris terakhir di Y <input type="number" class="small-text" name="<?php echo esc_attr( $o ); ?>[slide_text_bottom]" value="<?php echo esc_attr( $s['slide_text_bottom'] ); ?>">),
						judul artikel di atasnya dalam kotak merah (ukuran <input type="number" class="small-text" name="<?php echo esc_attr( $o ); ?>[kicker_size]" value="<?php echo esc_attr( $s['kicker_size'] ); ?>">, maks 2 baris), foto mulai Y <input type="number" class="small-text" name="<?php echo esc_attr( $o ); ?>[slide_zone_top]" value="<?php echo esc_attr( $s['slide_zone_top'] ); ?>">.</p>
					</td></tr>
					<tr><th>Pinterest</th><td>
						<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[pin_carousel]" value="1" <?php checked( $s['pin_carousel'] ); ?>> Listicle jadi carousel pin (maks 5 kartu: sampul + 4 poin pertama; hanya lewat n8n)</label><br>
						<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[pin_cta]" value="1" <?php checked( $s['pin_cta'] ); ?>> Ganti tombol sampul untuk Pinterest menjadi</label>
						<input type="text" class="regular-text" name="<?php echo esc_attr( $o ); ?>[pin_cta_text]" value="<?php echo esc_attr( $s['pin_cta_text'] ); ?>" placeholder="<?php echo esc_attr( GWSC_Plugin::pin_cta_text() ); ?>">
						<p class="description">Di Pinterest link bisa diklik, jadi "Full story in the bio" diganti. Posisi tombol di overlay (x1,y1,x2,y2): <input type="text" class="code" style="width:150px" name="<?php echo esc_attr( $o ); ?>[cta_box]" value="<?php echo esc_attr( $s['cta_box'] ); ?>"></p>
					</td></tr>
				</table>
				</div>

				<div class="gwsc-panel" id="gwsc-tab-story">
				<h2>Story (1080×1920)</h2>
				<?php $ff = GWSC_Story::ffmpeg_path( (string) $s['ffmpeg_path'] ); ?>
				<table class="form-table" role="presentation">
					<tr><th>Status ffmpeg</th><td>
						<?php if ( $ff ) : ?>
							<span style="color:#008a20">✅ Ditemukan (<code><?php echo esc_html( $ff ); ?></code>), story dibuat sebagai <strong>video</strong>.</span>
						<?php elseif ( GWSC_Background::cron_ffmpeg() ) : ?>
							<span style="color:#008a20">✅ Jalan lewat cron server (<code><?php echo esc_html( GWSC_Background::cron_ffmpeg() ); ?></code>), story dibuat sebagai <strong>video</strong>.</span>
							<p class="description">exec() mati di PHP web dan itu tidak masalah. Tombol kirim dan preview diproses di latar belakang, mulai sekitar 1 menit setelah diklik.</p>
						<?php else : ?>
							<span style="color:#b32d2e">⚠️ ffmpeg tidak ditemukan / fungsi exec() dimatikan, story dibuat sebagai <strong>gambar statis</strong>.</span>
							<p class="description">Pasang di server: <code>apt install ffmpeg</code>, lalu isi path di bawah kalau tidak terdeteksi otomatis. Kalau exec() sengaja dimatikan di PHP web, jalankan <code>wp-cron.php</code> lewat cron server (PHP CLI). Status ini berubah sendiri paling lama ±5 menit setelah cron jalan.</p>
						<?php endif; ?>
						<p>Path ffmpeg (opsional) <input type="text" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[ffmpeg_path]" value="<?php echo esc_attr( $s['ffmpeg_path'] ); ?>" placeholder="/usr/bin/ffmpeg"></p>
					</td></tr>
					<tr><th>Overlay story PNG</th><td>
						<?php $sov = $s['story_overlay_id'] ? wp_get_attachment_url( $s['story_overlay_id'] ) : GWSC_URL . GWSC_Template::overlay( 'story' ); ?>
						<img id="gwsc-sov-img" src="<?php echo esc_url( $sov ); ?>" style="width:113px;height:200px;object-fit:cover;background:#ccc;border:1px solid #ddd;display:block;margin-bottom:6px">
						<input type="hidden" id="gwsc-sov" name="<?php echo esc_attr( $o ); ?>[story_overlay_id]" value="<?php echo esc_attr( $s['story_overlay_id'] ); ?>">
						<button type="button" class="button" id="gwsc-sov-pick">Ganti overlay story…</button>
						<button type="button" class="button-link" id="gwsc-sov-reset">Pakai bawaan</button>
					</td></tr>
					<tr><th>Jadwal story</th><td>
						<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[story_schedule]" value="1" <?php checked( $s['story_schedule'] ); ?>> <strong>Aktifkan antrean story</strong></label>
						<p class="description">Aktif: feed tetap langsung terkirim saat artikel terbit, sedangkan story masuk antrean dan dikirim satu per satu. Nonaktif: story langsung terkirim bersama feed.</p>
						<p>Kirim 1 story setiap <input type="number" min="5" class="small-text" name="<?php echo esc_attr( $o ); ?>[story_interval]" value="<?php echo esc_attr( $s['story_interval'] ); ?>"> menit,
						hanya antara jam <input type="number" min="0" max="23" class="small-text" name="<?php echo esc_attr( $o ); ?>[story_hour_start]" value="<?php echo esc_attr( $s['story_hour_start'] ); ?>">
						sampai <input type="number" min="0" max="23" class="small-text" name="<?php echo esc_attr( $o ); ?>[story_hour_end]" value="<?php echo esc_attr( $s['story_hour_end'] ); ?>">
						(zona waktu situs: <?php echo esc_html( wp_timezone_string() ); ?>; isi angka sama, mis. 0–0, untuk 24 jam).</p>
						<?php
						$q = GWSC_Plugin::queue();
						if ( $q ) :
							?>
							<p><strong>Antrean saat ini (<?php echo count( $q ); ?>):</strong></p>
							<ol style="margin-top:0">
								<?php foreach ( array_slice( $q, 0, 15 ) as $i => $qid ) : ?>
									<li><a href="<?php echo esc_url( get_edit_post_link( $qid ) ); ?>"><?php echo esc_html( get_the_title( $qid ) ); ?></a> — ±<?php echo esc_html( wp_date( 'j M H:i', GWSC_Plugin::estimate_time( $i + 1 ) ) ); ?></li>
								<?php endforeach; ?>
							</ol>
							<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_queue_clear' ), 'gwsc_queue_clear' ) ); ?>" onclick="return confirm('Kosongkan semua antrean story?');">Kosongkan antrean</a>
						<?php else : ?>
							<p class="description">Antrean kosong.</p>
						<?php endif; ?>
						<p class="description">Antrean diproses oleh WP-Cron tiap 5 menit. Agar tepat waktu, pasang cron job server yang memanggil <code>wp-cron.php</code> tiap 1–5 menit.</p>
					</td></tr>
					<tr><th>Gerakan foto</th><td>
						<select name="<?php echo esc_attr( $o ); ?>[story_motion]">
							<?php
							$motions = array(
								'random'    => 'Acak (berbeda tiap artikel)',
								'zoom_in'   => 'Zoom in',
								'zoom_out'  => 'Zoom out',
								'pan_left'  => 'Geser ke kiri',
								'pan_right' => 'Geser ke kanan',
								'pan_up'    => 'Geser ke atas',
								'pan_down'  => 'Geser ke bawah',
							);
							foreach ( $motions as $k => $l ) :
								?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['story_motion'], $k ); ?>><?php echo esc_html( $l ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">Acak = dipilih otomatis dari 6 gerakan, tetap sama untuk artikel yang sama (preview = hasil posting).</p>
					</td></tr>
					<tr><th>Durasi video</th><td><input type="number" min="5" max="30" class="small-text" name="<?php echo esc_attr( $o ); ?>[story_duration]" value="<?php echo esc_attr( $s['story_duration'] ); ?>"> detik</td></tr>
					<tr><th>Musik latar</th><td>
						<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[story_music_on]" value="1" <?php checked( $s['story_music_on'] ); ?>> Pakai musik di story Instagram &amp; Facebook</label>
						&nbsp; volume <input type="number" min="5" max="100" class="small-text" name="<?php echo esc_attr( $o ); ?>[story_music_volume]" value="<?php echo esc_attr( $s['story_music_volume'] ); ?>"> %
						<ul id="gwsc-music" style="margin:8px 0">
							<?php foreach ( GWSC_Music::tracks() as $mid => $m ) : ?>
								<li style="display:flex;align-items:center;gap:8px;margin:4px 0">
									<input type="hidden" name="<?php echo esc_attr( $o ); ?>[story_music][]" value="<?php echo (int) $mid; ?>">
									<audio controls preload="none" src="<?php echo esc_url( $m['url'] ); ?>" style="height:32px;width:240px"></audio>
									<span><?php echo esc_html( $m['name'] ); ?></span>
									<button type="button" class="button-link gwsc-music-del" style="color:#b32d2e">Hapus</button>
								</li>
							<?php endforeach; ?>
						</ul>
						<button type="button" class="button" id="gwsc-music-add">Tambah musik…</button>
						<p class="description">Bisa unggah atau pilih beberapa MP3 sekaligus, lalu Save. Lagunya bergiliran acak: semua terpakai dulu sebelum ada yang terulang. Lagu dipotong sesuai durasi video. Untuk TikTok, pilih "Musik latar sendiri" di tab Zernio. Pakai hanya musik yang lisensinya mengizinkan pemakaian berulang di media sosial.</p>
					</td></tr>
					<tr><th>Ringkasan berita</th><td>
						<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[story_summary]" value="1" <?php checked( $s['story_summary'] ); ?>> Tampilkan ringkasan di bawah judul</label>
						&nbsp; ukuran <input type="number" step="0.5" class="small-text" name="<?php echo esc_attr( $o ); ?>[story_summary_size]" value="<?php echo esc_attr( $s['story_summary_size'] ); ?>">
						<p class="description">Sumber: excerpt / meta description Yoast / awal artikel. Otomatis dipotong "…" sesuai sisa ruang.</p>
					</td></tr>
					<tr><th>Posisi (px)</th><td>
						Judul Y <input type="number" class="small-text" name="<?php echo esc_attr( $o ); ?>[story_title_y]" value="<?php echo esc_attr( $s['story_title_y'] ); ?>">
						Batas bawah teks <input type="number" class="small-text" name="<?php echo esc_attr( $o ); ?>[story_text_bottom]" value="<?php echo esc_attr( $s['story_text_bottom'] ); ?>">
						Area foto Y <input type="number" class="small-text" name="<?php echo esc_attr( $o ); ?>[story_zone_top]" value="<?php echo esc_attr( $s['story_zone_top'] ); ?>"> – <input type="number" class="small-text" name="<?php echo esc_attr( $o ); ?>[story_zone_bottom]" value="<?php echo esc_attr( $s['story_zone_bottom'] ); ?>">
					</td></tr>
				</table>
				</div>

				<div class="gwsc-panel" id="gwsc-tab-postiz">
				<h2>Postiz (Instagram, Facebook &amp; Threads)</h2>
				<?php self::postiz_section( $s, $o ); ?>
				</div>

				<div class="gwsc-panel" id="gwsc-tab-zernio">
				<h2>Zernio (TikTok &amp; Pinterest)</h2>
				<?php self::zernio_section( $s, $o ); ?>
				</div>

				<div class="gwsc-panel" id="gwsc-tab-n8n">
				<h2>Koneksi n8n</h2>
				<?php if ( ! array_filter( GWSC_Plugin::n8n_targets() ) ) : ?>
					<div class="notice notice-info inline"><p>Website ini tidak memakai n8n. Isian di bawah boleh diabaikan.</p></div>
				<?php endif; ?>
				<table class="form-table" role="presentation">
					<tr><th><label for="gwsc-url">URL webhook n8n</label></th><td><input id="gwsc-url" type="url" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[webhook_url]" value="<?php echo esc_attr( $s['webhook_url'] ); ?>"><p class="description">Gunakan <em>Production URL</em> dari node Webhook (bukan Test URL).</p></td></tr>
					<tr><th>Secret key</th><td><input type="password" readonly id="gwsc-secret" class="regular-text code" autocomplete="off" data-lpignore="true" data-1p-ignore value="<?php echo esc_attr( $s['secret'] ); ?>" onclick="this.select()"> <button type="button" class="button button-small" id="gwsc-secret-show">Tampilkan</button> <a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_regen_secret' ), 'gwsc_regen_secret' ) ); ?>" onclick="return confirm('Buat secret baru? Secret di n8n juga harus diganti.');">Buat ulang</a><p class="description">Salin ke <code>secret</code> di node <strong>⚙️ CONFIG</strong> pada workflow n8n.</p></td></tr>
				</table>
				<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_test' ), 'gwsc_test' ) ); ?>">Tes koneksi ke n8n</a></p>
				</div>

				<div class="gwsc-panel" id="gwsc-tab-update">
				<h2>Update plugin</h2>
				<table class="form-table" role="presentation">
					<tr><th>Sumber update</th><td>
						<p>Versi terpasang: <strong><?php echo esc_html( GWSC_VERSION ); ?></strong> — sumber: <code><?php echo esc_html( GWSC_Updater::source_label() ); ?></code>
						&nbsp; <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_check_update' ), 'gwsc_check_update' ) ); ?>">Cek update sekarang</a></p>
						<p>Repo GitHub <input type="text" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[update_repo]" value="<?php echo esc_attr( $s['update_repo'] ); ?>" placeholder="<?php echo esc_attr( GWSC_Updater::DEFAULT_REPO ); ?>"></p>
						<p>Token GitHub <input type="password" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[update_token]" value="<?php echo esc_attr( $s['update_token'] ); ?>" autocomplete="new-password" data-lpignore="true" data-1p-ignore placeholder="kosongkan untuk repo public"> <span class="description">hanya untuk repo private</span></p>
						<p>atau URL file JSON <input type="url" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[update_url]" value="<?php echo esc_attr( $s['update_url'] ); ?>"> <span class="description">kosongkan untuk memakai GitHub</span></p>
						<p class="description">Aktifkan <strong>Enable auto-updates</strong> di halaman Plugins supaya versi baru terpasang otomatis.</p>
					</td></tr>
				</table>
				</div>

				<?php submit_button(); ?>
			</form>
		</div>
		<script>
		jQuery(function($){
			// Tab: semua panel tetap satu form, jadi Save menyimpan semuanya. Tanpa JS semua panel tampil.
			var tabs = $('#gwsc-tabs').show().find('a'), KEY = 'gwscTab';
			function show(hash){
				var t = tabs.filter(function(){ return $(this).attr('href') === hash; });
				if (!t.length) { t = tabs.first(); hash = t.attr('href'); }
				tabs.removeClass('nav-tab-active').removeAttr('aria-current');
				t.addClass('nav-tab-active').attr('aria-current', 'true');
				$('.gwsc-panel').hide().filter(hash).show();
				$('#submit').closest('p').toggle(hash !== '#gwsc-tab-log'); // tidak ada yang disimpan di Log
				try { sessionStorage.setItem(KEY, hash); } catch (e) {}
			}
			var last = '';
			try { last = sessionStorage.getItem(KEY) || ''; } catch (e) {}
			var h = location.hash.replace('#tab-', '#gwsc-tab-'); // bukan id elemen: halaman tidak melompat ke bawah
			show(h.indexOf('#gwsc-tab-') === 0 ? h : last);
			tabs.on('click', function(e){ e.preventDefault(); show($(this).attr('href')); });
			$('.gwsc-goto').on('click', function(e){ e.preventDefault(); show($(this).attr('href')); });
			// Isian yang ditolak browser di tab tersembunyi: buka tabnya, kalau tidak Save diam saja.
			var opened = false;
			$('.gwsc-panel').closest('form').get(0).addEventListener('invalid', function(e){
				if (opened) { return; }
				opened = true; setTimeout(function(){ opened = false; }, 0);
				show('#' + $(e.target).closest('.gwsc-panel').attr('id'));
			}, true);
			// Sekali klik saja: percobaan bisa berjalan beberapa detik.
			$('#gwsc-log').on('click', '.gwsc-retry', function(e){
				if ($(this).data('busy')) { e.preventDefault(); return; }
				$(this).data('busy', 1).css('opacity', .6).text('Memproses…');
			});
			$('#gwsc-secret-show').on('click', function(){
				var f = $('#gwsc-secret'), hid = f.attr('type') === 'password';
				f.attr('type', hid ? 'text' : 'password'); $(this).text(hid ? 'Sembunyikan' : 'Tampilkan');
			});
			var frame;
			$('#gwsc-ov-pick').on('click', function(e){
				e.preventDefault();
				frame = frame || wp.media({ title: 'Pilih overlay PNG', library: { type: 'image/png' }, multiple: false });
				frame.off('select').on('select', function(){
					var a = frame.state().get('selection').first().toJSON();
					$('#gwsc-ov').val(a.id); $('#gwsc-ov-img').attr('src', a.url);
				});
				frame.open();
			});
			var sframe;
			$('#gwsc-sov-pick').on('click', function(e){
				e.preventDefault();
				sframe = sframe || wp.media({ title: 'Pilih overlay story PNG', library: { type: 'image/png' }, multiple: false });
				sframe.off('select').on('select', function(){
					var a = sframe.state().get('selection').first().toJSON();
					$('#gwsc-sov').val(a.id); $('#gwsc-sov-img').attr('src', a.url);
				});
				sframe.open();
			});
			var slframe;
			$('#gwsc-slov-pick').on('click', function(e){
				e.preventDefault();
				slframe = slframe || wp.media({ title: 'Pilih overlay slide PNG', library: { type: 'image/png' }, multiple: false });
				slframe.off('select').on('select', function(){
					var a = slframe.state().get('selection').first().toJSON();
					$('#gwsc-slov').val(a.id); $('#gwsc-slov-img').attr('src', a.url);
				});
				slframe.open();
			});
			var mframe;
			$('#gwsc-music-add').on('click', function(){
				mframe = mframe || wp.media({ title: 'Pilih musik latar', library: { type: 'audio' }, multiple: 'add' });
				mframe.off('select').on('select', function(){
					mframe.state().get('selection').each(function(m){
						var a = m.toJSON(), name = '<?php echo esc_js( $o ); ?>[story_music][]';
						if (a.type !== 'audio' || $('#gwsc-music input[value="' + a.id + '"]').length) { return; }
						$('<li>').css({ display: 'flex', alignItems: 'center', gap: '8px', margin: '4px 0' }).append(
							$('<input type="hidden">').attr('name', name).val(a.id),
							$('<audio controls preload="none">').attr('src', a.url).css({ height: '32px', width: '240px' }),
							$('<span>').text(a.title),
							$('<button type="button" class="button-link gwsc-music-del">').css('color', '#b32d2e').text('Hapus')
						).appendTo('#gwsc-music');
					});
				});
				mframe.open();
			});
			$('#gwsc-music').on('click', '.gwsc-music-del', function(){ $(this).closest('li').remove(); });
			$('#gwsc-slov-reset').on('click', function(){ $('#gwsc-slov').val(0); $('#gwsc-slov-img').attr('src', '<?php echo esc_js( GWSC_URL . GWSC_Template::overlay( 'slide' ) ); ?>'); });
			$('#gwsc-sov-reset').on('click', function(){ $('#gwsc-sov').val(0); $('#gwsc-sov-img').attr('src', '<?php echo esc_js( GWSC_URL . GWSC_Template::overlay( 'story' ) ); ?>'); });
			$('#gwsc-ov-reset').on('click', function(){ $('#gwsc-ov').val(0); $('#gwsc-ov-img').attr('src', '<?php echo esc_js( GWSC_URL . GWSC_Template::overlay( 'feed' ) ); ?>'); });
		});
		</script>
		<?php
	}

	/** Ringkasan di tab Umum: target yang dicentang dikirim lewat mana, plus peringatan yang mudah terlewat. */
	private static function routes() {
		$names = array( 'ig_feed' => 'Instagram feed', 'ig_story' => 'Instagram story', 'fb_feed' => 'Facebook feed', 'fb_story' => 'Facebook story', 'threads' => 'Threads', 'pinterest' => 'Pinterest', 'tiktok' => 'TikTok' );
		$n8n   = GWSC_Plugin::n8n_targets();
		$via   = array();
		foreach ( array_keys( array_filter( GWSC_Plugin::targets() ) ) as $k ) {
			if ( isset( $names[ $k ] ) ) {
				$r           = ! empty( $n8n[ $k ] ) ? 'n8n' : ( in_array( $k, array( 'pinterest', 'tiktok' ), true ) ? 'Zernio' : 'Postiz' );
				$via[ $r ][] = $names[ $k ];
			}
		}
		if ( ! $via ) {
			echo '<p>⚠️ Belum ada media sosial yang dicentang.</p>';
			return;
		}
		echo '<p><strong>Jalur yang tersimpan:</strong></p><ul style="list-style:disc;margin-left:20px">';
		foreach ( $via as $r => $l ) {
			echo '<li>' . esc_html( implode( ', ', $l ) ) . ' → <a class="gwsc-goto" href="#gwsc-tab-' . esc_attr( strtolower( $r ) ) . '">' . esc_html( $r ) . '</a></li>';
		}
		echo '</ul>';
		// Workflow n8n bawaan memposting ke akun GwiGwi.
		$d = GWSC_Plugin::defaults();
		if ( isset( $via['n8n'] ) && GWSC_Plugin::get( 'webhook_url' ) === $d['webhook_url'] && false === stripos( (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'gwigwi' ) ) {
			echo '<div class="notice notice-error inline"><p>⚠️ <strong>' . esc_html( implode( ', ', $via['n8n'] ) ) . '</strong> masih lewat workflow n8n milik <strong>GwiGwi</strong>, jadi bisa terposting ke akun GwiGwi. Pindahkan ke Postiz atau Zernio, atau hapus centangnya.</p></div>';
		}
	}

	/** Dropdown akun/board; pilihan tersimpan yang sudah hilang tetap ditampilkan. */
	private static function pick( $o, $name, $rows, $current, $empty, $from ) {
		echo '<select name="' . esc_attr( $o . '[' . $name . ']' ) . '"><option value="">' . esc_html( $empty ) . '</option>';
		$found = '' === $current;
		foreach ( $rows as $id => $label ) {
			$found = $found || (string) $id === $current;
			echo '<option value="' . esc_attr( $id ) . '" ' . selected( (string) $id, $current, false ) . '>' . esc_html( $label ) . '</option>';
		}
		if ( ! $found ) {
			echo '<option value="' . esc_attr( $current ) . '" selected>' . esc_html( $current . ' (tidak ditemukan di ' . $from . ')' ) . '</option>';
		}
		echo '</select>';
	}

	/** Isian Postiz di halaman pengaturan. */
	private static function postiz_section( $s, $o ) {
		$key = GWSC_Postiz::key();
		$set = '' !== $key && '' !== GWSC_Postiz::api_url();
		$err = $set && ! GWSC_Postiz::data() ? GWSC_Postiz::refresh() : null;
		$has = $set && GWSC_Postiz::data();
		?>
		<table class="form-table" role="presentation">
			<tr><th>Kirim lewat</th><td>
				<select name="<?php echo esc_attr( $o ); ?>[meta_via]">
					<option value="n8n" <?php selected( $s['meta_via'], 'n8n' ); ?>>n8n (caption AI)</option>
					<option value="postiz" <?php selected( $s['meta_via'], 'postiz' ); ?>>Postiz (tanpa n8n, caption template)</option>
				</select>
				<p class="description">Berlaku untuk Instagram, Facebook Page, dan Threads, termasuk story. Platform yang dikirim dipilih di tab Umum.</p>
			</td></tr>
			<tr><th><label for="gwsc-pu">Alamat Postiz</label></th><td>
				<input id="gwsc-pu" type="url" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[postiz_url]" value="<?php echo esc_attr( $s['postiz_url'] ); ?>" placeholder="https://post.situsanda.com">
			</td></tr>
			<tr><th><label for="gwsc-pk">API key Postiz</label></th><td>
				<?php if ( defined( 'GWSC_POSTIZ_KEY' ) && GWSC_POSTIZ_KEY ) : ?>
					<p>✅ Diambil dari <code>GWSC_POSTIZ_KEY</code> di wp-config.php.</p>
				<?php else : ?>
					<input id="gwsc-pk" type="password" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[postiz_key]" value="" autocomplete="new-password" data-lpignore="true" data-1p-ignore placeholder="<?php echo '' !== $key ? esc_attr( 'tersimpan (…' . substr( $key, -4 ) . ')' ) : ''; ?>">
					<?php if ( '' !== $key ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[postiz_key_clear]" value="1"> Hapus key</label>
					<?php endif; ?>
					<p class="description">Di Postiz: Settings → Public API. Tempel di sini, lalu Save. Kosongkan untuk memakai key yang sudah tersimpan.</p>
				<?php endif; ?>
				<?php if ( is_wp_error( $err ) ) : ?>
					<p style="color:#b32d2e">❌ <?php echo esc_html( $err->get_error_message() ); ?></p>
				<?php elseif ( $has ) : ?>
					<p>✅ Tersambung. <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_postiz_refresh' ), 'gwsc_postiz_refresh' ) ); ?>">Muat ulang akun</a></p>
				<?php endif; ?>
			</td></tr>
			<?php foreach ( array( 'instagram' => array( 'Instagram', 'ig_caption', 6 ), 'facebook' => array( 'Facebook Page', 'fb_caption', 6 ), 'threads' => array( 'Threads', 'th_caption', 4 ) ) as $p => $x ) : ?>
				<tr><th><?php echo esc_html( $x[0] ); ?></th><td>
					<?php
					if ( $has ) {
						$rows = array();
						foreach ( GWSC_Postiz::accounts( $p ) as $a ) {
							$rows[ $a['id'] ] = $a['name'] . ( $a['disabled'] ? ' ⚠️ nonaktif' : '' );
						}
						echo '<p>Akun ';
						self::pick( $o, 'postiz_' . $p, $rows, GWSC_Postiz::account_id( $p ), $rows ? '— pilih akun —' : '— belum ada akun di Postiz —', 'Postiz' );
						echo '</p>';
					}
					?>
					<p><label for="gwsc-c-<?php echo esc_attr( $p ); ?>">Caption</label><br><textarea id="gwsc-c-<?php echo esc_attr( $p ); ?>" rows="<?php echo (int) $x[2]; ?>" class="large-text" name="<?php echo esc_attr( $o ); ?>[<?php echo esc_attr( $x[1] ); ?>]"><?php echo esc_textarea( $s[ $x[1] ] ); ?></textarea></p>
					<?php if ( 'threads' === $p ) : ?>
						<p><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[th_chain]" value="1" <?php checked( $s['th_chain'] ); ?>> Listicle jadi <strong>utas</strong> (post berantai)</label></p>
						<p class="description">Post pertama: sampul dan caption di atas. Tiap poin jadi balasan berikutnya dengan gambar dan isi singkatnya. Kalau tidak dicentang, listicle jadi carousel. Hanya lewat Postiz.</p>
					<?php endif; ?>
				</td></tr>
			<?php endforeach; ?>
			<tr><th>Kode untuk caption</th><td><code>{judul}</code> <code>{ringkasan}</code> <code>{hashtag}</code> <code>{situs}</code> <code>{url}</code>
				<p class="description">Threads maks 500 karakter; ringkasan dipendekkan otomatis. Listicle jadi carousel. Postiz membatasi jumlah kiriman API per jam (<code>API_LIMIT</code>); kelebihannya dicoba lagi otomatis.</p></td></tr>
		</table>
		<?php
	}

	/** Isian Zernio di halaman pengaturan. */
	private static function zernio_section( $s, $o ) {
		$key = GWSC_Zernio::key();
		$err = null;
		if ( '' !== $key && ! GWSC_Zernio::data() ) {
			$err = GWSC_Zernio::refresh(); // API key baru: muat daftar akun & board sekali
		}
		$const = defined( 'GWSC_ZERNIO_KEY' ) && GWSC_ZERNIO_KEY;
		$pick  = function ( $name, $rows, $current, $empty ) use ( $o ) {
			self::pick( $o, $name, $rows, $current, $empty, 'Zernio' );
		};
		$accs = function ( $platform ) {
			$out = array();
			foreach ( GWSC_Zernio::accounts( $platform ) as $a ) {
				$out[ $a['id'] ] = $a['name'] . ( $a['reconnect'] ? ' ⚠️ perlu disambungkan ulang' : '' );
			}
			return $out;
		};
		?>
		<table class="form-table" role="presentation">
			<tr><th><label for="gwsc-zk">API key Zernio</label></th><td>
				<?php if ( $const ) : ?>
					<p>✅ Diambil dari <code>GWSC_ZERNIO_KEY</code> di wp-config.php.</p>
				<?php else : ?>
					<input id="gwsc-zk" type="password" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[zernio_key]" value="" autocomplete="new-password" data-lpignore="true" data-1p-ignore placeholder="<?php echo '' !== $key ? esc_attr( 'tersimpan (…' . substr( $key, -4 ) . ')' ) : 'sk_…'; ?>">
					<?php if ( '' !== $key ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[zernio_key_clear]" value="1"> Hapus key</label>
					<?php endif; ?>
					<p class="description">Buat di <a href="https://zernio.com/dashboard/api-keys" target="_blank" rel="noopener">zernio.com → API keys</a>, tempel di sini, lalu Save. Kosongkan untuk memakai key yang sudah tersimpan.</p>
				<?php endif; ?>
				<?php if ( is_wp_error( $err ) ) : ?>
					<p style="color:#b32d2e">❌ <?php echo esc_html( $err->get_error_message() ); ?></p>
				<?php elseif ( '' !== $key ) : ?>
					<p>✅ Tersambung: <?php echo count( GWSC_Zernio::accounts( 'tiktok' ) ); ?> akun TikTok, <?php echo count( GWSC_Zernio::accounts( 'pinterest' ) ); ?> akun Pinterest.
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_zernio_refresh' ), 'gwsc_zernio_refresh' ) ); ?>">Muat ulang akun &amp; board</a></p>
				<?php endif; ?>
			</td></tr>
			<tr><th>TikTok</th><td>
				<?php if ( GWSC_Zernio::data() ) : ?>
					<p>Akun <?php $pick( 'zernio_tiktok', $accs( 'tiktok' ), GWSC_Zernio::account_id( 'tiktok' ), '— pilih akun —' ); ?></p>
				<?php endif; ?>
				<p>Format <select name="<?php echo esc_attr( $o ); ?>[tt_format]">
					<option value="story" <?php selected( $s['tt_format'], 'story' ); ?>>Video 9:16 seperti Story</option>
					<option value="photo" <?php selected( $s['tt_format'], 'photo' ); ?>>Foto / carousel</option>
				</select>
				&nbsp; Naikkan teks <input type="number" min="0" max="400" step="10" class="small-text" name="<?php echo esc_attr( $o ); ?>[tt_lift]" value="<?php echo esc_attr( $s['tt_lift'] ); ?>"> px</p>
				<p class="description">Video memakai overlay, gerakan foto, dan durasi dari tab Story &amp; video. Teksnya dinaikkan supaya tidak tertutup caption dan tombol TikTok. Terbit di feed (API TikTok tidak bisa posting ke Story). Tanpa ffmpeg, yang dikirim gambar 9:16.</p>
				<p>Cara posting <select name="<?php echo esc_attr( $o ); ?>[tt_mode]">
					<option value="direct" <?php selected( $s['tt_mode'], 'direct' ); ?>>Langsung terbit (publik)</option>
					<option value="draft" <?php selected( $s['tt_mode'], 'draft' ); ?>>Draft ke inbox aplikasi TikTok</option>
				</select></p>
				<?php self::music_section( $s, $o ); ?>
				<p><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[tt_comment]" value="1" <?php checked( $s['tt_comment'] ); ?>> Izinkan komentar</label></p>
				<p><label for="gwsc-ttc">Caption</label><br><textarea id="gwsc-ttc" rows="5" class="large-text" name="<?php echo esc_attr( $o ); ?>[tt_caption]"><?php echo esc_textarea( $s['tt_caption'] ); ?></textarea></p>
				<p class="description">Judul artikel otomatis ditaruh di awal post. Format foto: listicle jadi carousel. TikTok membatasi 15 post per 24 jam; kelebihannya ditahan Zernio lalu terbit sendiri. Draft: maks 5 yang belum diselesaikan. Dengan mencentang TikTok, Anda menyetujui artikel diposting otomatis tanpa pratinjau per post.</p>
			</td></tr>
			<tr><th>Pinterest</th><td>
				<p>Kirim lewat <select name="<?php echo esc_attr( $o ); ?>[pin_via]">
					<option value="n8n" <?php selected( $s['pin_via'], 'n8n' ); ?>>n8n (API Pinterest sendiri)</option>
					<option value="zernio" <?php selected( $s['pin_via'], 'zernio' ); ?>>Zernio</option>
				</select></p>
				<?php
				if ( GWSC_Zernio::data() ) :
					$names  = $accs( 'pinterest' );
					$boards = array();
					foreach ( GWSC_Zernio::boards() as $b ) {
						$boards[ $b['id'] ] = $b['name'] . ( $b['secret'] ? ' (rahasia)' : '' ) . ( count( $names ) > 1 && isset( $names[ $b['account'] ] ) ? ' — ' . $names[ $b['account'] ] : '' );
					}
					?>
					<p>Akun <?php $pick( 'zernio_pinterest', $names, GWSC_Zernio::account_id( 'pinterest' ), '— pilih akun —' ); ?>
					&nbsp; Board <?php $pick( 'zernio_board', $boards, (string) $s['zernio_board'], '— pilih board —' ); ?></p>
				<?php endif; ?>
				<p><label for="gwsc-pc">Deskripsi pin</label><br><textarea id="gwsc-pc" rows="3" class="large-text" name="<?php echo esc_attr( $o ); ?>[pin_caption]"><?php echo esc_textarea( $s['pin_caption'] ); ?></textarea></p>
				<p class="description">Judul pin = judul artikel, link pin = URL artikel. Lewat Zernio satu pin hanya bisa satu gambar (sampul), tanpa carousel pin.</p>
			</td></tr>
			<tr><th>Kode untuk caption</th><td><code>{judul}</code> <code>{ringkasan}</code> <code>{hashtag}</code> <code>{situs}</code> <code>{url}</code>
				<p class="description">{ringkasan} = excerpt / meta description Yoast / awal artikel. {hashtag} = maks 5, dari tag lalu kategori artikel.</p></td></tr>
		</table>
		<?php
	}

	/** Pilihan musik TikTok. */
	private static function music_section( $s, $o ) {
		$mode = GWSC_Zernio::music_mode();
		$rows = GWSC_Zernio::data() ? GWSC_Zernio::sounds() : array();
		$err  = is_wp_error( $rows ) ? $rows->get_error_message() : '';
		$rows = is_wp_error( $rows ) ? array() : $rows;
		?>
		<p>Musik <select id="gwsc-mm" name="<?php echo esc_attr( $o ); ?>[tt_music_mode]">
			<option value="auto" <?php selected( $mode, 'auto' ); ?>>Otomatis dari TikTok</option>
			<option value="random" <?php selected( $mode, 'random' ); ?>>Acak dari lagu tren</option>
			<option value="picks" <?php selected( $mode, 'picks' ); ?>>Acak dari lagu yang saya centang</option>
			<option value="own" <?php selected( $mode, 'own' ); ?>>Musik latar sendiri (tab Story &amp; video)</option>
			<option value="none" <?php selected( $mode, 'none' ); ?>>Tanpa musik</option>
		</select></p>
		<?php if ( 'own' === $mode && 'photo' === $s['tt_format'] ) : ?>
			<p class="description">Musik sendiri hanya untuk format video. Post foto memakai musik otomatis dari TikTok.</p>
		<?php elseif ( 'own' === $mode && ! GWSC_Music::tracks() ) : ?>
			<p style="color:#b32d2e">⚠️ Belum ada musik di tab Story &amp; video, jadi video TikTok terbit tanpa suara.</p>
		<?php endif; ?>
		<?php if ( $err ) : ?>
			<p style="color:#b32d2e">❌ Daftar lagu: <?php echo esc_html( $err ); ?></p>
		<?php elseif ( $rows ) : ?>
			<?php
			$genres = array();
			foreach ( $rows as $r ) {
				foreach ( $r['genres'] as $g ) {
					$genres[ $g ] = ( $genres[ $g ] ?? 0 ) + 1;
				}
			}
			unset( $genres['ALL'] );
			ksort( $genres );
			if ( '' !== $s['tt_genre'] && ! isset( $genres[ $s['tt_genre'] ] ) ) {
				$genres[ $s['tt_genre'] ] = 0;
			}
			$nice  = function ( $g ) {
				return ucwords( strtolower( str_replace( '_', ' ', $g ) ), ' /' );
			};
			$picks = (array) $s['tt_picks'];
			$seen  = array();
			// Yang dicentang tampil paling atas, termasuk yang sudah keluar dari chart.
			$items = array();
			foreach ( $rows as $r ) {
				$r['label']        = $r['name'] . ' – ' . $r['artist'];
				$seen[ $r['id'] ]  = 1;
				$items[]           = $r;
			}
			foreach ( $picks as $id => $label ) {
				if ( ! isset( $seen[ $id ] ) ) {
					$items[] = array( 'id' => (string) $id, 'label' => $label, 'genres' => array(), 'sec' => 0, 'preview' => '' );
				}
			}
			$top   = array_filter(
				$items,
				function ( $r ) use ( $picks ) {
					return isset( $picks[ $r['id'] ] );
				}
			);
			$items = $top + $items;
			?>
			<p>Chart negara <input type="text" class="small-text code" maxlength="2" name="<?php echo esc_attr( $o ); ?>[tt_country]" value="<?php echo esc_attr( $s['tt_country'] ); ?>" placeholder="ID">
			&nbsp; Genre untuk acak <select name="<?php echo esc_attr( $o ); ?>[tt_genre]">
				<option value="">Semua (tanpa lagu anak, rohani &amp; efek suara)</option>
				<?php foreach ( $genres as $g => $n ) : ?>
					<option value="<?php echo esc_attr( $g ); ?>" <?php selected( $s['tt_genre'], $g ); ?>><?php echo esc_html( $nice( $g ) . ' (' . $n . ')' ); ?></option>
				<?php endforeach; ?>
			</select></p>
			<details id="gwsc-songs" <?php echo 'picks' === $mode ? 'open' : ''; ?>><summary style="cursor:pointer">Daftar lagu tren (<?php echo count( $rows ); ?>), <span id="gwsc-songs-n"><?php echo count( $picks ); ?></span> dicentang</summary>
				<input type="hidden" name="<?php echo esc_attr( $o ); ?>[tt_picks_form]" value="1">
				<div style="max-height:320px;overflow:auto;background:#fff;border:1px solid #c3c4c7;padding:4px 10px;margin:8px 0">
					<?php foreach ( $items as $r ) : ?>
						<div style="display:flex;align-items:center;gap:8px;padding:4px 0;border-bottom:1px solid #f0f0f1">
							<button type="button" class="button button-small gwsc-play" data-src="<?php echo esc_url( $r['preview'] ); ?>" aria-label="<?php echo esc_attr( 'Putar ' . $r['label'] ); ?>" <?php disabled( '' === $r['preview'] ); ?>>▶</button>
							<label style="flex:1"><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[tt_picks][]" value="<?php echo esc_attr( $r['id'] ); ?>" <?php checked( isset( $picks[ $r['id'] ] ) ); ?>> <?php echo esc_html( $r['label'] ); ?></label>
							<span style="color:#646970;font-size:12px"><?php echo $r['sec'] ? esc_html( $nice( implode( ', ', array_diff( $r['genres'], array( 'ALL' ) ) ) ) . ' ' . $r['sec'] . ' dtk' ) : 'di luar chart sekarang'; ?></span>
						</div>
					<?php endforeach; ?>
				</div>
			</details>
			<p class="description">Lagu berasal dari Commercial Music Library TikTok (boleh dipakai akun bisnis), diperbarui tiap 24 jam. Lagu yang baru dipakai dihindari. Centang beberapa lagu supaya bervariasi, atau satu saja supaya selalu sama. Mode Otomatis: untuk video, lagunya diacak dari lagu tren, karena TikTok hanya bisa memilihkan lagu untuk foto. Untuk cara posting Draft, lagu dipilih di aplikasi TikTok.</p>
			<script>
			(function(){
				var box = document.getElementById('gwsc-songs'), a = new Audio(), cur = null;
				function stop(){ a.pause(); if (cur) { cur.textContent = '▶'; cur = null; } }
				a.addEventListener('ended', stop);
				box.addEventListener('click', function(e){
					var b = e.target.closest('.gwsc-play');
					if (!b) { return; }
					var same = b === cur; stop();
					if (!same) { cur = b; b.textContent = '⏸'; a.src = b.dataset.src; a.play().catch(function(){ if (cur === b) { stop(); } b.textContent = '✕'; b.title = 'Tidak bisa diputar'; }); }
				});
				box.addEventListener('change', function(){ document.getElementById('gwsc-songs-n').textContent = box.querySelectorAll('input:checked').length; });
				document.getElementById('gwsc-mm').addEventListener('change', function(){ if (this.value === 'picks') { box.open = true; } });
			})();
			</script>
		<?php endif; ?>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Meta box di editor                                                  */
	/* ------------------------------------------------------------------ */

	public static function meta_box() {
		foreach ( (array) GWSC_Plugin::get( 'post_types' ) as $pt ) {
			add_meta_box( 'gwsc_box', 'Social Card (Media Sosial)', array( __CLASS__, 'render_box' ), $pt, 'side', 'default' );
		}
	}

	public static function render_box( $post ) {
		wp_nonce_field( 'gwsc_save', 'gwsc_nonce' );
		$text = get_post_meta( $post->ID, '_gwsc_card_text', true );
		$skip = get_post_meta( $post->ID, '_gwsc_skip', true );
		$sent = get_post_meta( $post->ID, '_gwsc_sent', true );
		$img  = get_post_meta( $post->ID, '_gwsc_image', true );
		$log  = get_post_meta( $post->ID, '_gwsc_log', true );
		?>
		<p><label for="gwsc-text"><strong>Teks di gambar</strong> (opsional)</label>
		<textarea id="gwsc-text" name="gwsc_card_text" rows="3" style="width:100%" placeholder="Kosong = pakai <?php echo 'excerpt' === GWSC_Plugin::get( 'text_source' ) ? 'ringkasan' : 'judul'; ?>"><?php echo esc_textarea( $text ); ?></textarea></p>
		<p><label><input type="checkbox" name="gwsc_skip" value="1" <?php checked( $skip ); ?>> Jangan posting otomatis</label></p>
		<?php $cm = GWSC_Carousel::mode( $post->ID ); ?>
		<p><label for="gwsc-cm"><strong>Carousel</strong></label>
			<select id="gwsc-cm" name="gwsc_carousel_mode" style="width:100%">
				<option value="" <?php selected( $cm, '' ); ?>>Otomatis (listicle → carousel)</option>
				<option value="on" <?php selected( $cm, 'on' ); ?>>Selalu carousel</option>
				<option value="off" <?php selected( $cm, 'off' ); ?>>Gambar tunggal saja</option>
			</select>
			<?php
			if ( 'publish' === $post->post_status || 'future' === $post->post_status || 'draft' === $post->post_status ) {
				$ci = GWSC_Carousel::items_for( $post );
				echo '<span class="description">' . ( $ci ? '📚 Terdeteksi ' . count( $ci ) . ' poin listicle.' : 'Bukan listicle (gambar tunggal).' ) . '</span>';
			}
			?>
		</p>

		<?php if ( 'publish' === $post->post_status && has_post_thumbnail( $post ) ) : ?>
			<p>
				<a class="button" target="_blank" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_preview&post_id=' . $post->ID ), 'gwsc_preview_' . $post->ID ) ); ?>">Preview</a>
				<?php if ( GWSC_Carousel::items_for( $post ) ) : ?>
					<a class="button" target="_blank" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_preview_carousel&post_id=' . $post->ID ), 'gwsc_preview_carousel_' . $post->ID ) ); ?>">Preview carousel</a>
				<?php endif; ?>
				<?php if ( GWSC_Zernio::wants( 'tiktok' ) && 'photo' !== GWSC_Plugin::get( 'tt_format' ) ) : ?>
					<a class="button" target="_blank" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_preview_story&for=tiktok&post_id=' . $post->ID ), 'gwsc_preview_story_' . $post->ID ) ); ?>">Preview TikTok</a>
				<?php endif; ?>
				<?php if ( GWSC_Plugin::story_enabled() ) : ?>
					<a class="button" target="_blank" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_preview_story&post_id=' . $post->ID ), 'gwsc_preview_story_' . $post->ID ) ); ?>">Preview story</a>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_story_now&post_id=' . $post->ID ), 'gwsc_story_now_' . $post->ID ) ); ?>" onclick="return confirm('Kirim story artikel ini sekarang (tanpa menunggu antrean)?');">Kirim story sekarang</a>
				<?php endif; ?>
			</p>
			<?php
			$qpos = array_search( (int) $post->ID, GWSC_Plugin::queue(), true );
			if ( false !== $qpos ) :
				?>
				<p>🕒 Story dalam antrean: urutan #<?php echo (int) $qpos + 1; ?>, perkiraan <?php echo esc_html( wp_date( 'j M H:i', GWSC_Plugin::estimate_time( $qpos + 1 ) ) ); ?></p>
			<?php endif; ?>
			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_resend&post_id=' . $post->ID ), 'gwsc_resend_' . $post->ID ) ); ?>" onclick="return confirm('Buat gambar baru & kirim ulang ke semua media sosial?');"><?php echo $sent ? 'Kirim ulang' : 'Kirim sekarang'; ?></a>
				<?php
				$zp = array_map( array( 'GWSC_Zernio', 'label' ), array_filter( GWSC_Zernio::PLATFORMS, array( 'GWSC_Zernio', 'wants' ) ) );
				if ( $zp ) :
					$zl = implode( ' & ', $zp );
					?>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_zernio_now&post_id=' . $post->ID ), 'gwsc_zernio_now_' . $post->ID ) ); ?>" onclick="return confirm('Posting artikel ini ke <?php echo esc_js( $zl ); ?> sekarang?');">Kirim ke <?php echo esc_html( $zl ); ?> saja</a>
				<?php endif; ?>
				<?php
				$pp = array_map( array( 'GWSC_Postiz', 'label' ), GWSC_Postiz::wanted( GWSC_Postiz::FEED ) );
				if ( $pp ) :
					$pl = implode( ', ', $pp );
					?>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_zernio_now&via=postiz&post_id=' . $post->ID ), 'gwsc_zernio_now_' . $post->ID ) ); ?>" onclick="return confirm('Posting artikel ini ke <?php echo esc_js( $pl ); ?> sekarang?');">Kirim ke <?php echo esc_html( $pl ); ?> saja</a>
				<?php endif; ?>
			</p>
			<p class="description">Simpan (Update) dulu sebelum Preview kalau teks baru diubah.</p>
		<?php elseif ( ! has_post_thumbnail( $post ) ) : ?>
			<p class="description">Pasang featured image agar gambar bisa dibuat.</p>
		<?php else : ?>
			<p class="description">Gambar dibuat & diposting otomatis ±<?php echo (int) GWSC_Plugin::get( 'delay' ); ?> detik setelah artikel terbit.</p>
		<?php endif; ?>

		<?php if ( is_array( $img ) && ! empty( $img['url'] ) ) : ?>
			<p><a href="<?php echo esc_url( $img['url'] ); ?>" target="_blank"><img src="<?php echo esc_url( $img['url'] ); ?>" style="width:100%;height:auto;border:1px solid #ddd"></a></p>
		<?php endif; ?>

		<?php if ( is_array( $log ) && $log ) : ?>
			<p><strong>Riwayat</strong></p>
			<ul style="margin:0;font-size:12px">
				<?php
				$icons = array( 'success' => '✅', 'sent' => '📤', 'error' => '❌', 'unknown' => '❓', 'skip' => '⏭️' );
				foreach ( array_reverse( array_slice( $log, -8 ) ) as $row ) :
					$icon   = isset( $icons[ $row['status'] ] ) ? $icons[ $row['status'] ] : '•';
					$label = GWSC_Log::label( $row['platform'] );
					?>
					<li style="margin-bottom:4px"><?php echo esc_html( $icon . ' ' . $label ); ?> —
						<?php echo esc_html( $row['message'] ); ?>
						<?php if ( ! empty( $row['url'] ) ) : ?> <a href="<?php echo esc_url( $row['url'] ); ?>" target="_blank">lihat</a><?php endif; ?>
						<br><span style="color:#888"><?php echo esc_html( wp_date( 'j M H:i', $row['time'] ) ); ?></span></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	public static function save_meta( $post_id, $post ) {
		if ( ! isset( $_POST['gwsc_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gwsc_nonce'] ) ), 'gwsc_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$text = isset( $_POST['gwsc_card_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['gwsc_card_text'] ) ) : '';
		if ( '' === trim( $text ) ) {
			delete_post_meta( $post_id, '_gwsc_card_text' );
		} else {
			update_post_meta( $post_id, '_gwsc_card_text', $text );
		}
		$cm = isset( $_POST['gwsc_carousel_mode'] ) ? sanitize_key( wp_unslash( $_POST['gwsc_carousel_mode'] ) ) : '';
		if ( in_array( $cm, array( 'on', 'off' ), true ) ) {
			update_post_meta( $post_id, '_gwsc_carousel_mode', $cm );
		} else {
			delete_post_meta( $post_id, '_gwsc_carousel_mode' );
		}
		if ( ! empty( $_POST['gwsc_skip'] ) ) {
			update_post_meta( $post_id, '_gwsc_skip', 1 );
		} else {
			delete_post_meta( $post_id, '_gwsc_skip' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Aksi                                                                */
	/* ------------------------------------------------------------------ */

	/** Teruskan tombol manual ke WP-Cron (PHP web tidak bisa menjalankan ffmpeg), lalu kembali ke editor. */
	private static function to_background( $post_id, $task ) {
		$r = GWSC_Background::queue( $post_id, $task );
		wp_safe_redirect( add_query_arg( 'gwsc_msg', rawurlencode( is_wp_error( $r ) ? '❌ ' . $r->get_error_message() : '⏳ Video dibuat di latar belakang lalu dikirim, mulai ±1 menit lagi. Hasilnya muncul di kotak Social Card.' ), get_edit_post_link( $post_id, 'url' ) ) );
		exit;
	}

	/** Halaman tunggu preview video yang dibuat WP-Cron. */
	private static function preview_wait( $post_id, $for ) {
		$start = isset( $_GET['wait'] ) ? absint( $_GET['wait'] ) : 0; // phpcs:ignore -- nonce dicek pemanggil
		$err   = '';
		if ( ! $start ) {
			$start = time();
			$r     = GWSC_Background::queue_preview( $post_id, $for );
			$err   = is_wp_error( $r ) ? $r->get_error_message() : '';
		} else {
			$r = GWSC_Background::preview_result( $post_id, $for );
			if ( $r && ! empty( $r['url'] ) ) {
				wp_redirect( add_query_arg( 'v', time(), $r['url'] ) ); // phpcs:ignore
				exit;
			}
			$err = $r ? (string) $r['error'] : ( time() - $start > 5 * MINUTE_IN_SECONDS ? 'Belum selesai setelah 5 menit. Pastikan cron server yang menjalankan wp-cron.php masih aktif.' : '' );
		}
		if ( $err ) {
			wp_die( esc_html( $err ) );
		}
		$url = add_query_arg(
			array(
				'action'   => 'gwsc_preview_story',
				'post_id'  => $post_id,
				'for'      => $for,
				'wait'     => $start,
				'_wpnonce' => wp_create_nonce( 'gwsc_preview_story_' . $post_id ),
			),
			admin_url( 'admin-post.php' )
		);
		nocache_headers();
		echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta http-equiv="refresh" content="5;url=' . esc_attr( $url ) . '"><title>Membuat preview…</title>';
		echo '<body style="margin:0;padding:15vh 24px;background:#f0f0f1;font-family:system-ui,sans-serif;text-align:center"><h2>⏳ Membuat video preview…</h2><p>Biasanya 1–2 menit. Halaman ini memuat ulang sendiri dan menampilkan videonya kalau sudah jadi.</p></body>';
		exit;
	}

	public static function story_now() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		check_admin_referer( 'gwsc_story_now_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		if ( 'publish' === get_post_status( $post_id ) && GWSC_Background::needed() ) {
			GWSC_Plugin::dequeue_story( $post_id ); // jangan sampai antrean ikut mengirimnya
			self::to_background( $post_id, 'story' );
		}
		$r = GWSC_Plugin::send_story_now( $post_id );
		wp_safe_redirect( add_query_arg( 'gwsc_msg', rawurlencode( is_wp_error( $r ) ? '❌ ' . $r->get_error_message() : '📤 Story dikirim.' ), get_edit_post_link( $post_id, 'url' ) ) );
		exit;
	}

	public static function queue_clear() {
		check_admin_referer( 'gwsc_queue_clear' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		foreach ( GWSC_Plugin::queue() as $qid ) {
			delete_post_meta( $qid, '_gwsc_story_queued' );
		}
		delete_option( GWSC_Plugin::QUEUE );
		wp_safe_redirect( add_query_arg( 'gwsc_msg', rawurlencode( '🗑️ Antrean story dikosongkan.' ), admin_url( 'options-general.php?page=gwsc' ) ) );
		exit;
	}

	public static function preview_story() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		check_admin_referer( 'gwsc_preview_story_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		$for = isset( $_GET['for'] ) && 'tiktok' === $_GET['for'] ? 'tiktok' : '';
		if ( isset( $_GET['wait'] ) || GWSC_Background::needed() ) {
			self::preview_wait( $post_id, $for );
		}
		$story = GWSC_Plugin::build_story( $post_id, true, $for );
		if ( is_wp_error( $story ) ) {
			wp_die( esc_html( $story->get_error_message() ) );
		}
		wp_redirect( add_query_arg( 'v', time(), $story['url'] ) ); // phpcs:ignore
		exit;
	}

	public static function preview_carousel() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		check_admin_referer( 'gwsc_preview_carousel_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		$slides = GWSC_Carousel::build( $post_id, true );
		if ( is_wp_error( $slides ) ) {
			wp_die( esc_html( $slides->get_error_message() ) );
		}
		if ( ! $slides ) {
			wp_die( 'Artikel ini tidak terdeteksi sebagai listicle (subjudul bernomor kurang dari ' . (int) GWSC_Plugin::get( 'carousel_min' ) . ').' );
		}
		$cover = wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_preview&post_id=' . $post_id ), 'gwsc_preview_' . $post_id );
		nocache_headers();
		echo '<!doctype html><meta charset="utf-8"><title>Preview carousel</title><body style="margin:0;padding:24px;background:#f0f0f1;font-family:system-ui,sans-serif">';
		echo '<h2 style="margin-top:0">Preview carousel — ' . esc_html( get_the_title( $post_id ) ) . '</h2>';
		echo '<p>Slide 1 (sampul) + ' . count( $slides ) . ' slide poin. Pinterest memakai sampul + 4 poin pertama (lewat Zernio: sampul saja). TikTok memakai semua slide kalau formatnya Foto / carousel.</p><div style="display:flex;flex-wrap:wrap;gap:16px">';
		echo '<figure style="margin:0;width:270px"><img src="' . esc_url( $cover ) . '" style="width:100%;display:block"><figcaption>1. Sampul</figcaption></figure>';
		foreach ( $slides as $i => $sl ) {
			echo '<figure style="margin:0;width:270px"><img src="' . esc_url( add_query_arg( 'v', time(), $sl['url'] ) ) . '" style="width:100%;display:block"><figcaption>' . (int) ( $i + 2 ) . '. ' . esc_html( $sl['title'] ) . '</figcaption></figure>';
		}
		echo '</div></body>';
		exit;
	}

	public static function preview() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		check_admin_referer( 'gwsc_preview_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		$img = GWSC_Plugin::render_image( get_post( $post_id ) );
		if ( is_wp_error( $img ) ) {
			wp_die( esc_html( $img->get_error_message() ) );
		}
		nocache_headers();
		header( 'Content-Type: image/jpeg' );
		imagejpeg( $img, null, 90 );
		imagedestroy( $img );
		exit;
	}

	public static function resend() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		check_admin_referer( 'gwsc_resend_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		if ( 'publish' === get_post_status( $post_id ) && GWSC_Background::wants_video() && GWSC_Background::needed() ) {
			self::to_background( $post_id, 'resend' );
		}
		$r    = GWSC_Plugin::process( $post_id, true );
		$back = get_edit_post_link( $post_id, 'url' );
		wp_safe_redirect( add_query_arg( 'gwsc_msg', is_wp_error( $r ) ? rawurlencode( '❌ ' . $r->get_error_message() ) : rawurlencode( '📤 Terkirim. Hasil posting akan muncul di kotak Social Card.' ), $back ) );
		exit;
	}

	public static function zernio_refresh() {
		check_admin_referer( 'gwsc_zernio_refresh' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		$r = GWSC_Zernio::refresh();
		wp_safe_redirect( add_query_arg( 'gwsc_msg', rawurlencode( is_wp_error( $r ) ? '❌ ' . $r->get_error_message() : '✅ Daftar akun & board Zernio diperbarui.' ), admin_url( 'options-general.php?page=gwsc' ) ) );
		exit;
	}

	public static function postiz_refresh() {
		check_admin_referer( 'gwsc_postiz_refresh' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		$r = GWSC_Postiz::refresh();
		wp_safe_redirect( add_query_arg( 'gwsc_msg', rawurlencode( is_wp_error( $r ) ? '❌ ' . $r->get_error_message() : '✅ Daftar akun Postiz diperbarui.' ), admin_url( 'options-general.php?page=gwsc' ) ) );
		exit;
	}

	/** Kirim lewat satu jalur saja: Zernio (TikTok/Pinterest) atau Postiz (Instagram/Facebook/Threads). */
	public static function zernio_now() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		check_admin_referer( 'gwsc_zernio_now_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		$err = array();
		$via = isset( $_GET['via'] ) && 'postiz' === $_GET['via'] ? 'GWSC_Postiz' : 'GWSC_Zernio';
		if ( 'publish' !== get_post_status( $post_id ) ) {
			$err[] = 'Artikel belum terbit.';
		} elseif ( 'GWSC_Zernio' === $via && GWSC_Background::tiktok_video() && GWSC_Background::needed() ) {
			self::to_background( $post_id, 'zernio' );
		} else {
			$card = GWSC_Plugin::build_all( $post_id );
			if ( is_wp_error( $card ) ) {
				$err[] = $card->get_error_message();
			} else {
				foreach ( $via::dispatch( $post_id, $card, true ) as $p => $r ) {
					if ( is_wp_error( $r ) ) {
						$err[] = $via::label( $p ) . ': ' . $r->get_error_message();
					}
				}
			}
		}
		wp_safe_redirect( add_query_arg( 'gwsc_msg', rawurlencode( $err ? '❌ ' . implode( ' | ', $err ) : '📤 Terkirim. Hasilnya muncul di kotak Social Card ±3 menit lagi.' ), get_edit_post_link( $post_id, 'url' ) ) );
		exit;
	}

	public static function test_webhook() {
		check_admin_referer( 'gwsc_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		$r = GWSC_Plugin::post_webhook( array( 'event' => 'test', 'site_name' => get_bloginfo( 'name' ) ) );
		wp_safe_redirect( add_query_arg( 'gwsc_msg', rawurlencode( is_wp_error( $r ) ? '❌ ' . $r->get_error_message() : '✅ n8n merespons OK.' ), admin_url( 'options-general.php?page=gwsc' ) ) );
		exit;
	}

	public static function regen_secret() {
		check_admin_referer( 'gwsc_regen_secret' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		$s           = (array) get_option( GWSC_Plugin::OPT, array() );
		$s['secret'] = wp_generate_password( 32, false );
		update_option( GWSC_Plugin::OPT, $s );
		wp_safe_redirect( add_query_arg( 'gwsc_msg', rawurlencode( '🔑 Secret baru dibuat. Jangan lupa ganti juga di n8n.' ), admin_url( 'options-general.php?page=gwsc' ) ) );
		exit;
	}

	public static function notices() {
		if ( empty( $_GET['gwsc_msg'] ) ) { // phpcs:ignore
			return;
		}
		$msg = sanitize_text_field( wp_unslash( $_GET['gwsc_msg'] ) ); // phpcs:ignore
		$cls = 0 === strpos( $msg, '❌' ) ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $cls ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}
}
