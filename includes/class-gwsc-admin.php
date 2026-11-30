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
		add_action( 'admin_post_gwsc_story_now', array( __CLASS__, 'story_now' ) );
		add_action( 'admin_post_gwsc_queue_clear', array( __CLASS__, 'queue_clear' ) );
		add_action( 'admin_post_gwsc_resend', array( __CLASS__, 'resend' ) );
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
		$out['story_summary']  = empty( $in['story_summary'] ) ? 0 : 1;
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
		$ov_url = $s['overlay_id'] ? wp_get_attachment_url( $s['overlay_id'] ) : GWSC_URL . 'assets/overlay.png';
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
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_test' ), 'gwsc_test' ) ); ?>">Tes koneksi ke n8n</a>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'gwsc' ); ?>
				<input type="hidden" name="<?php echo esc_attr( $o ); ?>[_form]" value="1">
				<h2>Koneksi n8n</h2>
				<table class="form-table" role="presentation">
					<tr><th>Aktif</th><td><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?>> Kirim otomatis saat artikel terbit</label></td></tr>
					<tr><th><label for="gwsc-url">URL webhook n8n</label></th><td><input id="gwsc-url" type="url" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[webhook_url]" value="<?php echo esc_attr( $s['webhook_url'] ); ?>"><p class="description">Gunakan <em>Production URL</em> dari node Webhook (bukan Test URL).</p></td></tr>
					<tr><th>Secret key</th><td><input type="text" readonly class="regular-text code" value="<?php echo esc_attr( $s['secret'] ); ?>" onclick="this.select()"> <a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_regen_secret' ), 'gwsc_regen_secret' ) ); ?>" onclick="return confirm('Buat secret baru? Secret di n8n juga harus diganti.');">Buat ulang</a><p class="description">Salin ke <code>secret</code> di node <strong>⚙️ CONFIG</strong> pada workflow n8n.</p></td></tr>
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
						'Lainnya'       => array( 'threads' => 'Threads', 'pinterest' => 'Pinterest' ),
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
				<p class="description">Pinterest tetap butuh <code>pinterest_board_id</code> di n8n. Story tidak bisa diberi link (batasan API), jadi CTA ada di gambar.</p>

				<h2>Story (1080×1920)</h2>
				<?php $ff = GWSC_Story::ffmpeg_path( (string) $s['ffmpeg_path'] ); ?>
				<table class="form-table" role="presentation">
					<tr><th>Status ffmpeg</th><td>
						<?php if ( $ff ) : ?>
							<span style="color:#008a20">✅ Ditemukan (<code><?php echo esc_html( $ff ); ?></code>), story dibuat sebagai <strong>video</strong>.</span>
						<?php else : ?>
							<span style="color:#b32d2e">⚠️ ffmpeg tidak ditemukan / fungsi exec() dimatikan, story dibuat sebagai <strong>gambar statis</strong>.</span>
							<p class="description">Pasang di server: <code>apt install ffmpeg</code>, lalu isi path di bawah kalau tidak terdeteksi otomatis.</p>
						<?php endif; ?>
						<p>Path ffmpeg (opsional) <input type="text" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[ffmpeg_path]" value="<?php echo esc_attr( $s['ffmpeg_path'] ); ?>" placeholder="/usr/bin/ffmpeg"></p>
					</td></tr>
					<tr><th>Overlay story PNG</th><td>
						<?php $sov = $s['story_overlay_id'] ? wp_get_attachment_url( $s['story_overlay_id'] ) : GWSC_URL . 'assets/overlay-story.png'; ?>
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
				<?php submit_button(); ?>
			</form>
		</div>
		<script>
		jQuery(function($){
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
			$('#gwsc-sov-reset').on('click', function(){ $('#gwsc-sov').val(0); $('#gwsc-sov-img').attr('src', '<?php echo esc_js( GWSC_URL . 'assets/overlay-story.png' ); ?>'); });
			$('#gwsc-ov-reset').on('click', function(){ $('#gwsc-ov').val(0); $('#gwsc-ov-img').attr('src', '<?php echo esc_js( GWSC_URL . 'assets/overlay.png' ); ?>'); });
		});
		</script>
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

		<?php if ( 'publish' === $post->post_status && has_post_thumbnail( $post ) ) : ?>
			<p>
				<a class="button" target="_blank" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_preview&post_id=' . $post->ID ), 'gwsc_preview_' . $post->ID ) ); ?>">Preview</a>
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
				$icons = array( 'success' => '✅', 'sent' => '📤', 'error' => '❌', 'skip' => '⏭️' );
				foreach ( array_reverse( array_slice( $log, -8 ) ) as $row ) :
					$icon   = isset( $icons[ $row['status'] ] ) ? $icons[ $row['status'] ] : '•';
					$labels = array( 'n8n' => 'n8n', 'wordpress' => 'WordPress', 'instagram' => 'Instagram', 'threads' => 'Threads', 'facebook' => 'Facebook', 'pinterest' => 'Pinterest', 'instagram_story' => 'IG Story', 'facebook_story' => 'FB Story' );
					$label  = isset( $labels[ $row['platform'] ] ) ? $labels[ $row['platform'] ] : ucfirst( $row['platform'] );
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
		if ( ! empty( $_POST['gwsc_skip'] ) ) {
			update_post_meta( $post_id, '_gwsc_skip', 1 );
		} else {
			delete_post_meta( $post_id, '_gwsc_skip' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Aksi                                                                */
	/* ------------------------------------------------------------------ */

	public static function story_now() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		check_admin_referer( 'gwsc_story_now_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		GWSC_Plugin::dequeue_story( $post_id );
		$story = GWSC_Plugin::build_story( $post_id );
		$r     = is_wp_error( $story ) ? $story : GWSC_Plugin::send_story_only( $post_id, $story );
		wp_safe_redirect( add_query_arg( 'gwsc_msg', rawurlencode( is_wp_error( $r ) ? '❌ ' . $r->get_error_message() : '📤 Story dikirim ke n8n.' ), get_edit_post_link( $post_id, 'url' ) ) );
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
		$story = GWSC_Plugin::build_story( $post_id, true );
		if ( is_wp_error( $story ) ) {
			wp_die( esc_html( $story->get_error_message() ) );
		}
		wp_redirect( add_query_arg( 'v', time(), $story['url'] ) ); // phpcs:ignore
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
		$r    = GWSC_Plugin::process( $post_id, true );
		$back = get_edit_post_link( $post_id, 'url' );
		wp_safe_redirect( add_query_arg( 'gwsc_msg', is_wp_error( $r ) ? rawurlencode( '❌ ' . $r->get_error_message() ) : rawurlencode( '📤 Terkirim ke n8n. Hasil posting akan muncul di kotak Social Card.' ), $back ) );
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
