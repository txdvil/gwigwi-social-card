<?php
/**
 * Tab "Log": status posting tiap artikel per media sosial, plus tombol coba lagi.
 *
 * Sumbernya riwayat per artikel (_gwsc_log). Dua meta kecil dipakai untuk mengurutkan & menyaring:
 * _gwsc_log_time (kejadian terakhir) dan _gwsc_log_fail (ada yang gagal).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GWSC_Log {

	const TIME    = '_gwsc_log_time';
	const FAIL    = '_gwsc_log_fail';
	const INDEXED = 'gwsc_log_indexed';
	const PER     = 20;

	/** Kunci platform => [label, target di pengaturan]. */
	const PLATFORMS = array(
		'instagram'       => array( 'Instagram', 'ig_feed' ),
		'instagram_story' => array( 'IG Story', 'ig_story' ),
		'facebook'        => array( 'Facebook', 'fb_feed' ),
		'facebook_story'  => array( 'FB Story', 'fb_story' ),
		'threads'         => array( 'Threads', 'threads' ),
		'pinterest'       => array( 'Pinterest', 'pinterest' ),
		'tiktok'          => array( 'TikTok', 'tiktok' ),
	);

	public static function init() {
		add_action( 'admin_post_gwsc_retry', array( __CLASS__, 'handle_retry' ) );
	}

	public static function label( $p ) {
		$extra = array( 'n8n' => 'n8n', 'wordpress' => 'WordPress', 'all' => 'Pembuatan gambar', 'story' => 'Story' );
		return self::PLATFORMS[ $p ][0] ?? ( $extra[ $p ] ?? ucfirst( (string) $p ) );
	}

	/* ------------------------------------------------------------------ */
	/* Status                                                              */
	/* ------------------------------------------------------------------ */

	private static function entries( $post_id ) {
		$l = get_post_meta( $post_id, '_gwsc_log', true );
		return is_array( $l ) ? array_values( $l ) : array();
	}

	private static function is_unknown( $e ) {
		return 'unknown' === $e['status'] || ( 'error' === $e['status'] && 0 === strpos( (string) $e['message'], 'Hasil belum diketahui' ) );
	}

	/** Error proses (bukan dari satu media sosial) => tugas untuk mengulanginya. */
	private static function process_task( $e ) {
		if ( 'error' !== $e['status'] || ! in_array( $e['platform'], array( 'wordpress', 'n8n' ), true ) ) {
			return '';
		}
		if ( 0 === strpos( (string) $e['message'], 'Story gagal' ) ) {
			return 'story';
		}
		return 'n8n' === $e['platform'] ? 'n8n' : 'all';
	}

	/** Error proses dianggap selesai kalau langkah yang sama kemudian berhasil. */
	private static function solves( $task, $e ) {
		$story = false !== strpos( $e['platform'], '_story' ) || ( 'error' !== $e['status'] && 0 === strpos( (string) $e['message'], 'Story' ) );
		if ( 'story' === $task ) {
			return $story;
		}
		if ( 'n8n' === $task ) {
			return 'n8n' === $e['platform'] && 'sent' === $e['status'] && ! $story;
		}
		return 'wordpress' !== $e['platform'];
	}

	/**
	 * Keadaan terakhir per media sosial.
	 *
	 * @return array<string,array{kind:string,message:string,url:string,time:int}> kind: success|sent|error|unknown
	 */
	public static function rows( $post_id, $log = null ) {
		$log = null === $log ? self::entries( $post_id ) : $log;
		$out = array();
		foreach ( $log as $e ) {
			$p = (string) $e['platform'];
			foreach ( array( 'all', 'story', 'n8n' ) as $t ) {
				if ( isset( $out[ $t ] ) && self::solves( $t, $e ) ) {
					unset( $out[ $t ] );
				}
			}
			if ( isset( self::PLATFORMS[ $p ] ) ) {
				$key = $p;
			} else {
				$key = self::process_task( $e );
				if ( '' === $key ) {
					continue;
				}
			}
			unset( $out[ $key ] );
			$out[ $key ] = array(
				'kind'    => self::is_unknown( $e ) ? 'unknown' : ( in_array( $e['status'], array( 'success', 'sent', 'error' ), true ) ? $e['status'] : 'sent' ),
				'message' => (string) $e['message'],
				'url'     => (string) ( $e['url'] ?? '' ),
				'time'    => (int) $e['time'],
			);
		}
		if ( isset( $out['n8n'] ) && ! array_filter( GWSC_Plugin::n8n_targets() ) ) {
			unset( $out['n8n'] ); // n8n sudah tidak dipakai
		}
		return $out;
	}

	private static function failing( $rows ) {
		return array_filter(
			$rows,
			function ( $r ) {
				return in_array( $r['kind'], array( 'error', 'unknown' ), true );
			}
		);
	}

	/** Dipanggil setiap ada catatan baru. */
	public static function index( $post_id, $log = null ) {
		$log = null === $log ? self::entries( $post_id ) : $log;
		if ( ! $log ) {
			return;
		}
		$last = end( $log );
		update_post_meta( $post_id, self::TIME, (int) $last['time'] );
		if ( self::failing( self::rows( $post_id, $log ) ) ) {
			update_post_meta( $post_id, self::FAIL, 1 );
		} else {
			delete_post_meta( $post_id, self::FAIL );
		}
	}

	private static function query( $args ) {
		return new WP_Query(
			$args + array(
				'post_type'           => array_values( get_post_types( array( 'public' => true ) ) ),
				'post_status'         => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'fields'              => 'ids',
				'ignore_sticky_posts' => true,
				'suppress_filters'    => true,
			)
		);
	}

	/** Riwayat dari versi sebelumnya belum punya meta pengurut: diisi sekali, bertahap. */
	private static function backfill() {
		if ( get_option( self::INDEXED ) ) {
			return;
		}
		$q = self::query(
			array(
				'posts_per_page' => 300,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore
					array( 'key' => '_gwsc_log', 'compare' => 'EXISTS' ),
					array( 'key' => self::TIME, 'compare' => 'NOT EXISTS' ),
				),
			)
		);
		foreach ( $q->posts as $id ) {
			if ( self::entries( $id ) ) {
				self::index( $id );
			} else {
				update_post_meta( $id, self::TIME, 0 );
			}
		}
		if ( count( $q->posts ) < 300 ) {
			update_option( self::INDEXED, 1, false );
		}
	}

	public static function fail_count() {
		self::backfill();
		$q = self::query( array( 'posts_per_page' => 1, 'meta_key' => self::FAIL, 'meta_value' => 1 ) ); // phpcs:ignore
		return (int) $q->found_posts;
	}

	/** Waktu percobaan otomatis berikutnya, atau 0. */
	private static function auto_retry( $post_id, $p ) {
		$t = 'n8n' === $p
			? wp_next_scheduled( 'gwsc_process', array( (int) $post_id ) )
			: max( (int) wp_next_scheduled( 'gwsc_postiz_send', array( (int) $post_id, $p ) ), (int) wp_next_scheduled( 'gwsc_zernio_send', array( (int) $post_id, $p ) ) );
		return (int) $t;
	}

	private static function checking( $post_id, $p ) {
		return wp_next_scheduled( 'gwsc_postiz_check', array( (int) $post_id, $p ) ) || wp_next_scheduled( 'gwsc_zernio_check', array( (int) $post_id, $p ) );
	}

	/* ------------------------------------------------------------------ */
	/* Coba lagi                                                           */
	/* ------------------------------------------------------------------ */

	/** Perlu ffmpeg, jadi harus lewat cron kalau PHP web tidak bisa? */
	private static function needs_video( $p ) {
		if ( 'tiktok' === $p ) {
			return GWSC_Background::tiktok_video();
		}
		if ( 'all' === $p || 'n8n' === $p ) {
			return GWSC_Background::wants_video();
		}
		return 'story' === $p || false !== strpos( $p, '_story' );
	}

	/**
	 * Ulangi satu media sosial saja; yang sudah terbit tidak disentuh.
	 *
	 * @return true|WP_Error
	 */
	public static function retry( $post_id, $p ) {
		if ( 'publish' !== get_post_status( $post_id ) ) {
			return new WP_Error( 'gwsc_not_published', 'Artikel tidak sedang terbit.' );
		}
		$rows = self::failing( self::rows( $post_id ) );
		if ( ! isset( $rows[ $p ] ) ) {
			return new WP_Error( 'gwsc_nothing', self::label( $p ) . ' sudah tidak berstatus gagal.' );
		}
		$lock = 'gwsc_retry_' . (int) $post_id . '_' . $p;
		if ( get_transient( $lock ) ) {
			return new WP_Error( 'gwsc_busy', 'Percobaan ' . self::label( $p ) . ' masih berjalan. Muat ulang halaman ini sebentar lagi.' );
		}
		set_transient( $lock, 1, 3 * MINUTE_IN_SECONDS );
		$r = self::run( $post_id, $p, 'unknown' === $rows[ $p ]['kind'] );
		delete_transient( $lock );
		return $r;
	}

	private static function run( $post_id, $p, $unknown ) {
		if ( 'all' === $p ) {
			return GWSC_Plugin::process( $post_id, true );
		}
		if ( 'n8n' === $p ) {
			wp_clear_scheduled_hook( 'gwsc_process', array( (int) $post_id ) );
			return GWSC_Plugin::process( $post_id, false, true );
		}
		if ( 'story' === $p ) {
			$r = GWSC_Plugin::send_story_now( $post_id );
			if ( is_wp_error( $r ) && in_array( $r->get_error_code(), array( 'gwsc_story', 'gwsc_no_thumb', 'gwsc_dir' ), true ) ) {
				GWSC_Plugin::log( $post_id, 'wordpress', 'error', 'Story gagal dibuat: ' . $r->get_error_message() );
			}
			return $r;
		}

		$zernio = GWSC_Zernio::wants( $p );
		$postiz = isset( GWSC_Postiz::CHANNELS[ $p ] ) && GWSC_Postiz::wants( $p );
		$class  = $zernio ? 'GWSC_Zernio' : ( $postiz ? 'GWSC_Postiz' : '' );

		// Mungkin sebenarnya sudah terbit: baca hasilnya lagi, jangan kirim ulang.
		if ( $unknown && $class && $class::recheck( $post_id, $p ) ) {
			return true;
		}
		$t = GWSC_Plugin::targets();
		if ( ! $class && empty( $t[ self::PLATFORMS[ $p ][1] ] ) ) {
			return new WP_Error( 'gwsc_off', self::label( $p ) . ' sudah tidak dicentang di tab Umum.' );
		}
		if ( $class ) {
			// Kiriman lama yang belum pernah masuk dilanjutkan dulu: aman dari posting dobel.
			$r = $class::resume( $post_id, $p );
			if ( null !== $r ) {
				return $r;
			}
		}

		if ( false !== strpos( $p, '_story' ) ) {
			$story = GWSC_Plugin::build_story( $post_id );
			if ( is_wp_error( $story ) ) {
				GWSC_Plugin::log( $post_id, $p, 'error', 'Story gagal dibuat: ' . $story->get_error_message() );
				return $story;
			}
			if ( $postiz ) {
				return self::one( GWSC_Postiz::dispatch_story( $post_id, $story, true, $p ), $p );
			}
			$r = GWSC_Plugin::send_story_only( $post_id, $story, self::only( $p ), false );
			return self::note_n8n( $post_id, $p, $r );
		}

		$card = GWSC_Plugin::card_for_retry( $post_id );
		if ( is_wp_error( $card ) ) {
			GWSC_Plugin::log( $post_id, $p, 'error', $card->get_error_message() );
			return $card;
		}
		if ( $class ) {
			return self::one( $class::dispatch( $post_id, $card, true, $p ), $p );
		}
		return self::note_n8n( $post_id, $p, GWSC_Plugin::send( $post_id, $card, null, self::only( $p ) ) );
	}

	private static function one( $res, $p ) {
		return $res[ $p ] ?? new WP_Error( 'gwsc_off', self::label( $p ) . ' tidak aktif di pengaturan.' );
	}

	/** Target n8n: hanya satu media sosial. */
	private static function only( $p ) {
		$t = array_fill_keys( array( 'ig_feed', 'ig_story', 'fb_feed', 'fb_story', 'threads', 'pinterest' ), false );

		$t[ self::PLATFORMS[ $p ][1] ] = true;
		return $t;
	}

	private static function note_n8n( $post_id, $p, $r ) {
		if ( is_wp_error( $r ) ) {
			GWSC_Plugin::log( $post_id, $p, 'error', $r->get_error_message() );
		} else {
			GWSC_Plugin::log( $post_id, $p, 'sent', 'Dikirim ulang lewat n8n, menunggu hasil.' );
		}
		return $r;
	}

	public static function handle_retry() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		$p       = isset( $_GET['platform'] ) ? sanitize_key( wp_unslash( $_GET['platform'] ) ) : '';
		check_admin_referer( 'gwsc_retry_' . $post_id . '_' . $p );
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		$rows = self::failing( self::rows( $post_id ) );
		if ( isset( $rows[ $p ] ) && 'unknown' !== $rows[ $p ]['kind'] && 'publish' === get_post_status( $post_id ) && self::needs_video( $p ) && GWSC_Background::needed() ) {
			$r   = GWSC_Background::queue( $post_id, 'retry_' . $p );
			$msg = '⏳ ' . self::label( $p ) . ' dicoba lagi di latar belakang, mulai ±1 menit lagi.';
		} else {
			$r   = self::retry( $post_id, $p );
			$msg = isset( $rows[ $p ] ) && 'unknown' === $rows[ $p ]['kind'] ? '🔎 Hasil ' . self::label( $p ) . ' dicek lagi. Lihat statusnya di bawah.' : '📤 ' . self::label( $p ) . ' dikirim ulang. Hasilnya muncul di sini beberapa menit lagi.';
		}
		$back = array(
			'gwsc_view' => isset( $_GET['gwsc_view'] ) && 'gagal' === $_GET['gwsc_view'] ? 'gagal' : false,
			'gwsc_p'    => isset( $_GET['gwsc_p'] ) && absint( $_GET['gwsc_p'] ) > 1 ? absint( $_GET['gwsc_p'] ) : false,
			'gwsc_msg'  => rawurlencode( is_wp_error( $r ) ? '❌ ' . $r->get_error_message() : $msg ),
		);
		wp_safe_redirect( add_query_arg( $back, admin_url( 'options-general.php?page=gwsc' ) ) . '#tab-log' );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Tampilan                                                            */
	/* ------------------------------------------------------------------ */

	private static function when( $t ) {
		return wp_date( 'j M Y H:i', (int) $t );
	}

	/** @return array{0:string,1:string,2:string} ikon + teks, warna, keterangan tambahan */
	private static function badge( $post_id, $p, $r ) {
		if ( wp_next_scheduled( GWSC_Background::HOOK, array( (int) $post_id, 'retry_' . $p ) ) ) {
			return array( '⏳ Diproses', '#996800', 'Menunggu cron server.' );
		}
		if ( 'success' === $r['kind'] ) {
			return array( '✅ Terbit', '#008a20', '' );
		}
		if ( 'sent' === $r['kind'] || ( 'unknown' === $r['kind'] && self::checking( $post_id, $p ) ) ) {
			$old = time() - $r['time'] > 2 * HOUR_IN_SECONDS && ! self::checking( $post_id, $p );
			return array( $old ? '📤 Dikirim' : '📤 Menunggu hasil', '#996800', '' );
		}
		if ( 'unknown' === $r['kind'] ) {
			return array( '❓ Belum diketahui', '#996800', '' );
		}
		$auto = self::auto_retry( $post_id, $p );
		return array( '❌ Gagal', '#b32d2e', $auto ? 'Percobaan otomatis berikutnya ±' . wp_date( 'H:i', $auto ) . '.' : '' );
	}

	public static function render() {
		self::backfill();
		$view = isset( $_GET['gwsc_view'] ) && 'gagal' === $_GET['gwsc_view'] ? 'gagal' : ''; // phpcs:ignore
		$page = isset( $_GET['gwsc_p'] ) ? max( 1, absint( $_GET['gwsc_p'] ) ) : 1; // phpcs:ignore
		$args = array( 'posts_per_page' => self::PER, 'paged' => $page, 'meta_key' => self::TIME, 'orderby' => 'meta_value_num', 'order' => 'DESC' ); // phpcs:ignore
		if ( $view ) {
			$args['meta_query'] = array( array( 'key' => self::FAIL, 'value' => 1 ) ); // phpcs:ignore
		}
		$q    = self::query( $args );
		$base = admin_url( 'options-general.php?page=gwsc' );
		$link = function ( $v, $n = 1 ) use ( $base ) {
			return add_query_arg( array( 'gwsc_view' => $v ? $v : false, 'gwsc_p' => $n > 1 ? $n : false ), $base ) . '#tab-log';
		};
		$fail = self::fail_count();
		?>
		<h2>Log posting</h2>
		<p>
			<a class="button<?php echo $view ? '' : ' button-primary'; ?>" href="<?php echo esc_url( $link( '' ) ); ?>">Semua</a>
			<a class="button<?php echo $view ? ' button-primary' : ''; ?>" href="<?php echo esc_url( $link( 'gagal' ) ); ?>">Gagal / perlu dicek (<?php echo (int) $fail; ?>)</a>
			<a class="button-link" style="margin-left:8px" href="<?php echo esc_url( add_query_arg( 'gwsc_r', time(), str_replace( '#tab-log', '', $link( $view, $page ) ) ) . '#tab-log' ); ?>">Muat ulang</a>
		</p>
		<?php if ( ! $q->posts ) : ?>
			<p><?php echo $view ? '✅ Tidak ada posting yang gagal.' : 'Belum ada artikel yang diposting.'; ?></p>
			<?php
			return;
		endif;
		?>
		<table class="widefat" id="gwsc-log">
			<thead><tr><th style="width:26%">Artikel</th><th>Media sosial</th><th>Status</th><th style="width:32%">Keterangan</th><th>Waktu</th><th></th></tr></thead>
			<tbody>
			<?php
			foreach ( $q->posts as $n => $id ) :
				$log  = self::entries( $id );
				$rows = self::rows( $id, $log );
				if ( $view ) {
					$rows = self::failing( $rows );
				}
				$span  = max( 1, count( $rows ) );
				$first = true;
				$bg    = $n % 2 ? '' : 'background:#f6f7f7;';
				foreach ( $rows ? $rows : array( '' => null ) as $p => $r ) :
					?>
					<tr style="<?php echo esc_attr( $bg ); ?>">
						<?php if ( $first ) : ?>
							<td rowspan="<?php echo (int) $span; ?>">
								<a href="<?php echo esc_url( (string) get_edit_post_link( $id ) ); ?>"><strong><?php echo esc_html( get_the_title( $id ) ); ?></strong></a>
								<details style="margin-top:6px"><summary style="cursor:pointer;color:#646970">Riwayat lengkap (<?php echo count( $log ); ?>)</summary>
									<ul style="font-size:12px;margin:6px 0 0">
										<?php foreach ( array_reverse( $log ) as $e ) : ?>
											<li><?php echo esc_html( self::when( $e['time'] ) . ' — ' . self::label( $e['platform'] ) . ': ' . $e['message'] ); ?></li>
										<?php endforeach; ?>
									</ul>
								</details>
							</td>
							<?php
						endif;
						$first = false;
						if ( ! $r ) :
							?>
							<td colspan="5" style="color:#646970"><?php echo esc_html( $log ? end( $log )['message'] : '' ); ?></td>
							<?php
						else :
							$p = (string) $p;
							$b = self::badge( $id, $p, $r );
							?>
							<td><?php echo esc_html( self::label( $p ) ); ?></td>
							<td style="white-space:nowrap;color:<?php echo esc_attr( $b[1] ); ?>"><strong><?php echo esc_html( $b[0] ); ?></strong></td>
							<td><?php echo esc_html( trim( $r['message'] . ' ' . $b[2] ) ); ?>
								<?php if ( 'success' === $r['kind'] && $r['url'] ) : ?>
									<a href="<?php echo esc_url( $r['url'] ); ?>" target="_blank" rel="noopener">Lihat post</a>
								<?php endif; ?></td>
							<td style="white-space:nowrap"><?php echo esc_html( self::when( $r['time'] ) ); ?></td>
							<td style="white-space:nowrap">
								<?php
								if ( '❌' === mb_substr( $b[0], 0, 1 ) || '❓' === mb_substr( $b[0], 0, 1 ) ) :
									$url = add_query_arg( array( 'action' => 'gwsc_retry', 'post_id' => $id, 'platform' => $p, 'gwsc_view' => $view ? $view : false, 'gwsc_p' => $page > 1 ? $page : false ), admin_url( 'admin-post.php' ) );
									?>
									<a class="button button-small gwsc-retry" href="<?php echo esc_url( wp_nonce_url( $url, 'gwsc_retry_' . $id . '_' . $p ) ); ?>"><?php echo 'unknown' === $r['kind'] ? 'Cek lagi' : 'Coba lagi'; ?></a>
								<?php endif; ?>
							</td>
						<?php endif; ?>
					</tr>
					<?php
				endforeach;
			endforeach;
			?>
			</tbody>
		</table>
		<?php if ( $q->max_num_pages > 1 ) : ?>
			<p>
				<?php if ( $page > 1 ) : ?><a class="button" href="<?php echo esc_url( $link( $view, $page - 1 ) ); ?>">‹ Lebih baru</a><?php endif; ?>
				Halaman <?php echo (int) $page; ?> dari <?php echo (int) $q->max_num_pages; ?>
				<?php if ( $page < $q->max_num_pages ) : ?><a class="button" href="<?php echo esc_url( $link( $view, $page + 1 ) ); ?>">Lebih lama ›</a><?php endif; ?>
			</p>
		<?php endif; ?>
		<p class="description">Coba lagi hanya mengirim media sosial di baris itu, yang sudah terbit tidak ikut terkirim. "Belum diketahui" berarti post mungkin sudah terbit, jadi tombolnya mengecek hasil, bukan mengirim ulang.</p>
		<?php
	}
}
