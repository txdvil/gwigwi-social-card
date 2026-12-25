<?php
/**
 * Pekerjaan video lewat WP-Cron.
 *
 * Di server yang mematikan exec() untuk PHP web, ffmpeg hanya bisa dijalankan PHP CLI
 * (cron server yang menjalankan wp-cron.php). Tombol manual diteruskan ke sana supaya
 * hasilnya tetap video. Kalau PHP web bisa menjalankan ffmpeg, kelas ini tidak ikut campur.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GWSC_Background {

	const HOOK   = 'gwsc_manual';
	const STATUS = 'gwsc_cron_ffmpeg';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ), 10, 2 );
		// Prioritas 1: dicatat sebelum antrean story diproses.
		add_action( 'gwsc_story_tick', array( __CLASS__, 'record' ), 1 );
	}

	public static function deactivate() {
		wp_unschedule_hook( self::HOOK );
		delete_option( self::STATUS );
	}

	/** Dicatat tiap 5 menit dari dalam WP-Cron: apakah ffmpeg bisa dijalankan di sana? */
	public static function record() {
		$path = GWSC_Story::ffmpeg_path( (string) GWSC_Plugin::get( 'ffmpeg_path' ) );
		if ( '' === $path && '' !== self::cron_ffmpeg() ) {
			return; // wp-cron.php sedang dipanggil lewat web: jangan timpa catatan dari cron server
		}
		update_option( self::STATUS, array( 'time' => time(), 'path' => $path ), false );
	}

	/** Pengaturan sekarang menghasilkan video (story atau TikTok)? */
	public static function wants_video() {
		return GWSC_Plugin::story_enabled() || self::tiktok_video();
	}

	public static function tiktok_video() {
		return GWSC_Zernio::wants( 'tiktok' ) && 'photo' !== GWSC_Plugin::get( 'tt_format' );
	}

	/** wp-cron.php dibuka lewat web (mis. bot) padahal video hanya bisa dibuat cron server? */
	public static function wrong_cron() {
		return wp_doing_cron() && self::needed();
	}

	/** Kembalikan pekerjaan ke jadwal supaya diambil cron server. Tidak berulang selamanya: catatan cron kedaluwarsa dalam 30 menit. */
	public static function defer( $hook, array $args ) {
		if ( ! self::wrong_cron() ) {
			return false;
		}
		return wp_next_scheduled( $hook, $args ) || true === wp_schedule_single_event( time() + 30, $hook, $args );
	}

	/** Path ffmpeg yang terbukti jalan di WP-Cron dalam 30 menit terakhir, atau ''. */
	public static function cron_ffmpeg() {
		$s = get_option( self::STATUS );
		return is_array( $s ) && ! empty( $s['path'] ) && time() - (int) $s['time'] < 30 * MINUTE_IN_SECONDS ? (string) $s['path'] : '';
	}

	/** Harus lewat cron? Hanya kalau PHP web tidak bisa, tapi cron bisa. */
	public static function needed() {
		return '' !== self::cron_ffmpeg() && '' === GWSC_Story::ffmpeg_path( (string) GWSC_Plugin::get( 'ffmpeg_path' ) );
	}

	/** Klik ganda aman: pekerjaan yang sama tidak dijadwalkan dua kali. */
	public static function queue( $post_id, $task ) {
		$args = array( (int) $post_id, (string) $task );
		if ( wp_next_scheduled( self::HOOK, $args ) ) {
			return true;
		}
		$r = wp_schedule_single_event( time(), self::HOOK, $args, true );
		return is_wp_error( $r ) ? $r : true;
	}

	private static function preview_key( $post_id, $for ) {
		return 'gwsc_prev_' . (int) $post_id . '_' . ( 'tiktok' === $for ? 'tiktok' : 'story' );
	}

	/** Mulai preview baru: hasil lama dibuang. */
	public static function queue_preview( $post_id, $for ) {
		delete_transient( self::preview_key( $post_id, $for ) );
		return self::queue( $post_id, 'tiktok' === $for ? 'preview_tiktok' : 'preview_story' );
	}

	/** @return array{url?:string,error?:string}|null null = belum selesai. */
	public static function preview_result( $post_id, $for ) {
		$r = get_transient( self::preview_key( $post_id, $for ) );
		return is_array( $r ) ? $r : null;
	}

	public static function run( $post_id, $task ) {
		$post_id = (int) $post_id;
		if ( self::defer( self::HOOK, array( $post_id, (string) $task ) ) ) {
			return;
		}
		if ( 'preview_story' === $task || 'preview_tiktok' === $task ) {
			$for = 'preview_tiktok' === $task ? 'tiktok' : '';
			$r   = GWSC_Plugin::build_story( $post_id, true, $for );
			set_transient( self::preview_key( $post_id, $for ), is_wp_error( $r ) ? array( 'error' => $r->get_error_message() ) : array( 'url' => $r['url'] ), 10 * MINUTE_IN_SECONDS );
			return;
		}
		if ( 'publish' !== get_post_status( $post_id ) ) {
			return; // artikel ditarik setelah tombol diklik
		}
		if ( 0 === strpos( $task, 'retry_' ) ) {
			GWSC_Log::retry( $post_id, substr( $task, 6 ) ); // mencatat hasilnya sendiri
		} elseif ( 'resend' === $task ) {
			GWSC_Plugin::process( $post_id, true ); // mencatat errornya sendiri
		} elseif ( 'story' === $task ) {
			$r = GWSC_Plugin::send_story_now( $post_id );
			if ( is_wp_error( $r ) ) {
				GWSC_Plugin::log( $post_id, 'wordpress', 'error', 'Story gagal: ' . $r->get_error_message() );
			}
		} elseif ( 'zernio' === $task ) {
			$card = GWSC_Plugin::build_all( $post_id );
			if ( is_wp_error( $card ) ) {
				GWSC_Plugin::log( $post_id, 'wordpress', 'error', $card->get_error_message() );
			} else {
				GWSC_Zernio::dispatch( $post_id, $card, true );
			}
		}
	}
}
