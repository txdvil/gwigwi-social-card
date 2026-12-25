<?php
/**
 * Story 9:16 (1080×1920): video bergerak (ffmpeg) atau gambar statis (cadangan).
 * Murni PHP GD + ffmpeg, tanpa fungsi WordPress.
 */

if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) {
	exit;
}

class GWSC_Story {

	const W    = 1080;
	const H    = 1920;
	const ZOOM = 1.10; // seberapa jauh foto bergeser (efek Ken Burns)

	/** Cari ffmpeg yang bisa dijalankan. Kembalikan path atau ''. */
	public static function ffmpeg_path( $preferred = '' ) {
		if ( ! function_exists( 'exec' ) ) {
			return '';
		}
		$disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
		if ( in_array( 'exec', $disabled, true ) ) {
			return '';
		}
		$candidates = array_filter( array( $preferred, 'ffmpeg', '/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg', '/snap/bin/ffmpeg' ) );
		foreach ( array_unique( $candidates ) as $c ) {
			$out  = array();
			$code = 1;
			@exec( escapeshellarg( $c ) . ' -version 2>&1', $out, $code );
			if ( 0 === $code && $out && false !== stripos( $out[0], 'ffmpeg' ) ) {
				return $c;
			}
		}
		return '';
	}

	/** Hitung tata letak foto: penuh (cover) atau utuh di area foto (fit + blur). */
	private static function layout( $sw, $sh, array $o ) {
		$mode = isset( $o['fit_mode'] ) ? $o['fit_mode'] : 'auto';
		if ( 'auto' === $mode ) {
			$target = self::W / self::H;
			$mode   = GWSC_Renderer::auto_mode( $sw / $sh, $target, $o );
		}
		if ( 'full' === $mode ) {
			// Portrait/kotak: utuh selebar/setinggi layar, sisa ruang latar blur.
			$s = min( self::W / $sw, self::H / $sh );
			$w = (int) round( $sw * $s );
			$h = (int) round( $sh * $s );
			$y = $h >= self::H ? 0 : (int) max( 0, round( ( (int) $o['story_title_y'] - 40 - $h ) / 2 ) );
			return array( 'mode' => 'blur', 'x' => (int) round( ( self::W - $w ) / 2 ), 'y' => $y, 'w' => $w, 'h' => $h );
		}
		if ( 'cover' === $mode ) {
			return array( 'mode' => 'cover', 'x' => 0, 'y' => 0, 'w' => self::W, 'h' => self::H );
		}
		$top    = (int) $o['story_zone_top'];
		$zone_h = max( 200, (int) $o['story_zone_bottom'] - $top );
		$s      = min( self::W / $sw, $zone_h / $sh );
		$w      = (int) round( $sw * $s );
		$h      = (int) round( $sh * $s );
		return array(
			'mode' => 'blur',
			'x'    => (int) round( ( self::W - $w ) / 2 ),
			'y'    => (int) round( $top + ( $zone_h - $h ) / 2 ),
			'w'    => $w,
			'h'    => $h,
		);
	}

	/**
	 * Naikkan bagian bawah overlay (label, gradasi, tombol, kontak) sejauh $lift px; logo di atas tetap.
	 * Dipakai untuk TikTok, yang menutup ±20% bawah layar dengan caption & tombolnya.
	 */
	private static function lift_overlay( $ov, $lift ) {
		// Potong di baris paling transparan antara logo dan blok teks.
		$cut  = 600;
		$best = PHP_INT_MAX;
		for ( $y = 1000; $y >= 320 + $lift; $y -= 20 ) {
			$sum = 0;
			for ( $x = 0; $x < self::W; $x += 20 ) {
				$sum += 127 - ( ( imagecolorat( $ov, $x, $y ) >> 24 ) & 127 );
			}
			if ( $sum < $best ) {
				$best = $sum;
				$cut  = $y;
			}
		}
		$new = imagecreatetruecolor( self::W, self::H );
		imagealphablending( $new, false );
		imagesavealpha( $new, true );
		imagefill( $new, 0, 0, imagecolorallocatealpha( $new, 0, 0, 0, 127 ) );
		imagecopy( $new, $ov, 0, 0, 0, 0, self::W, $cut - $lift );
		imagecopy( $new, $ov, 0, $cut - $lift, 0, $cut, self::W, self::H - $cut );
		// Sisa di bawah: teruskan baris terakhir (biasanya hitam).
		imagecopyresized( $new, $ov, 0, self::H - $lift, 0, self::H - 1, self::W, $lift, self::W, 1 );
		imagedestroy( $ov );
		return $new;
	}

	/** Gambar sumber dipotong ke rasio kotak (untuk mode cover). */
	private static function crop_to_ratio( $src, $ratio ) {
		$sw = imagesx( $src );
		$sh = imagesy( $src );
		if ( $sw / $sh > $ratio ) {
			$cw = (int) round( $sh * $ratio );
			$ch = $sh;
		} else {
			$cw = $sw;
			$ch = (int) round( $sw / $ratio );
		}
		$out = imagecreatetruecolor( $cw, $ch );
		imagecopy( $out, $src, 0, 0, (int) ( ( $sw - $cw ) / 2 ), (int) ( ( $sh - $ch ) / 2 ), $cw, $ch );
		return $out;
	}

	private static function blur_background( $src ) {
		$sw    = imagesx( $src );
		$sh    = imagesy( $src );
		$steps = array( array( 72, 128, 10 ), array( 216, 384, 8 ), array( 540, 960, 4 ) );
		$prev  = null;
		foreach ( $steps as $st ) {
			list( $w, $h, $passes ) = $st;
			$layer = imagecreatetruecolor( $w, $h );
			if ( null === $prev ) {
				$scale = max( $w / $sw, $h / $sh );
				$cw    = $w / $scale;
				$ch    = $h / $scale;
				imagecopyresampled( $layer, $src, 0, 0, (int) ( ( $sw - $cw ) / 2 ), (int) ( ( $sh - $ch ) / 2 ), $w, $h, (int) $cw, (int) $ch );
			} else {
				imagecopyresampled( $layer, $prev, 0, 0, 0, 0, $w, $h, imagesx( $prev ), imagesy( $prev ) );
				imagedestroy( $prev );
			}
			for ( $i = 0; $i < $passes; $i++ ) {
				imagefilter( $layer, IMG_FILTER_GAUSSIAN_BLUR );
			}
			$prev = $layer;
		}
		$bg = imagecreatetruecolor( self::W, self::H );
		imagecopyresampled( $bg, $prev, 0, 0, 0, 0, self::W, self::H, imagesx( $prev ), imagesy( $prev ) );
		imagedestroy( $prev );
		imagefilter( $bg, IMG_FILTER_GAUSSIAN_BLUR );
		imagefilter( $bg, IMG_FILTER_BRIGHTNESS, -30 );
		return $bg;
	}

	/** Buat PNG transparan berisi teks multi-baris. Kembalikan [image, tinggi_terpakai]. */
	private static function text_png( $font, $size, $line_h, $lines, $rgb, $alpha = 0 ) {
		$cap_box = imagettfbbox( $size, 0, $font, 'H' );
		$cap     = abs( $cap_box[7] - $cap_box[1] );
		$lh      = $size * 96 / 72 * $line_h;
		$h       = (int) ceil( $cap + ( count( $lines ) - 1 ) * $lh + $size * 0.6 );
		$img     = imagecreatetruecolor( 940, max( 1, $h ) );
		imagealphablending( $img, false );
		imagesavealpha( $img, true );
		imagefill( $img, 0, 0, imagecolorallocatealpha( $img, 0, 0, 0, 127 ) );
		imagealphablending( $img, true );
		$col = imagecolorallocatealpha( $img, $rgb[0], $rgb[1], $rgb[2], $alpha );
		foreach ( $lines as $i => $line ) {
			imagettftext( $img, $size, 0, 0, (int) round( $cap + $i * $lh ), $col, $font, $line );
		}
		return array( $img, $cap, $lh );
	}

	private static function fit_lines( $font, $size, $min, $text, $max_w, $max_lines ) {
		$text  = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
		$lines = GWSC_Renderer::wrap( $font, $size, $text, $max_w );
		while ( count( $lines ) > $max_lines && $size - 1 >= $min ) {
			$size -= 1;
			$lines = GWSC_Renderer::wrap( $font, $size, $text, $max_w );
		}
		if ( count( $lines ) > $max_lines ) {
			$lines = array_slice( $lines, 0, $max_lines );
			$last  = $lines[ $max_lines - 1 ];
			while ( '' !== $last && GWSC_Renderer::width( $font, $size, $last . '…' ) > $max_w ) {
				$cut  = mb_strrpos( $last, ' ' );
				$last = false === $cut ? mb_substr( $last, 0, -1 ) : mb_substr( $last, 0, $cut );
			}
			$lines[ $max_lines - 1 ] = rtrim( $last, ' ,.;:-' ) . '…';
		}
		return array( $lines, $size );
	}

	/**
	 * Siapkan semua lapisan ke folder kerja.
	 *
	 * @return array Info tata letak + path lapisan.
	 */
	public static function prepare( $photo, $overlay, $font_bold, $font_reg, $title, $summary, array $o, $dir ) {
		$issues = GWSC_Renderer::check();
		if ( $issues ) {
			throw new RuntimeException( implode( ' ', $issues ) );
		}
		if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0755, true ) ) {
			throw new RuntimeException( 'Folder kerja story tidak bisa dibuat.' );
		}

		$src = GWSC_Renderer::load( $photo );
		$box = self::layout( imagesx( $src ), imagesy( $src ), $o );

		// Latar.
		if ( 'blur' === $box['mode'] ) {
			$bg     = self::blur_background( $src );
			$shadow = imagecolorallocatealpha( $bg, 0, 0, 0, 90 );
			for ( $k = 1; $k <= 6; $k++ ) {
				imagefilledrectangle( $bg, $box['x'] - $k, $box['y'] - $k + 4, $box['x'] + $box['w'] + $k - 1, $box['y'] + $box['h'] + $k + 3, $shadow );
			}
			$work = $src;
		} else {
			$bg   = imagecreatetruecolor( self::W, self::H );
			$work = self::crop_to_ratio( $src, self::W / self::H );
		}
		imagejpeg( $bg, $dir . '/bg.jpg', 92 );

		// Foto sedikit diperbesar supaya bisa digeser pelan.
		$zw = (int) ( round( $box['w'] * self::ZOOM / 2 ) * 2 );
		$zh = (int) ( round( $box['h'] * self::ZOOM / 2 ) * 2 );
		$ph = imagecreatetruecolor( $zw, $zh );
		imagecopyresampled( $ph, $work, 0, 0, 0, 0, $zw, $zh, imagesx( $work ), imagesy( $work ) );
		imagejpeg( $ph, $dir . '/photo.jpg', 92 );

		// Versi statis foto (untuk gambar cadangan).
		$still = $bg;
		imagecopyresampled( $still, $work, $box['x'], $box['y'], 0, 0, $box['w'], $box['h'], imagesx( $work ), imagesy( $work ) );

		if ( $work !== $src ) {
			imagedestroy( $work );
		}
		imagedestroy( $src );
		imagedestroy( $ph );

		// Overlay.
		$ov = @imagecreatefrompng( $overlay );
		if ( ! $ov ) {
			throw new RuntimeException( 'Overlay story PNG tidak bisa dibaca.' );
		}
		if ( imagesx( $ov ) !== self::W || imagesy( $ov ) !== self::H ) {
			$sc = imagecreatetruecolor( self::W, self::H );
			imagealphablending( $sc, false );
			imagesavealpha( $sc, true );
			imagefill( $sc, 0, 0, imagecolorallocatealpha( $sc, 0, 0, 0, 127 ) );
			imagecopyresampled( $sc, $ov, 0, 0, 0, 0, self::W, self::H, imagesx( $ov ), imagesy( $ov ) );
			imagedestroy( $ov );
			$ov = $sc;
		}
		if ( ! empty( $o['lift'] ) ) {
			$ov = self::lift_overlay( $ov, (int) $o['lift'] );
		}
		imagealphablending( $ov, false );
		imagesavealpha( $ov, true );
		imagepng( $ov, $dir . '/overlay.png', 3 );
		imagealphablending( $still, true );
		imagecopy( $still, $ov, 0, 0, 0, 0, self::W, self::H );
		imagedestroy( $ov );

		// Gaya label (rata tengah): lapisan selebar kanvas, jadi x = 0.
		if ( isset( $o['style'] ) && 'label' === $o['style'] ) {
			$layer = function ( $h ) {
				$i = imagecreatetruecolor( self::W, max( 1, (int) ceil( $h ) ) );
				imagealphablending( $i, false );
				imagesavealpha( $i, true );
				imagefill( $i, 0, 0, imagecolorallocatealpha( $i, 0, 0, 0, 127 ) );
				imagealphablending( $i, true );
				return $i;
			};
			$l     = GWSC_Renderer::label_layout( $font_bold, $title, $o );
			$ty    = (int) $o['story_title_y'];
			$t_img = $layer( $l['h'] );
			GWSC_Renderer::draw_label( $t_img, $font_bold, $l, 0, $o );
			imagepng( $t_img, $dir . '/title.png', 3 );
			imagecopy( $still, $t_img, 0, $ty, 0, 0, self::W, imagesy( $t_img ) );
			imagedestroy( $t_img );

			$sy   = (int) round( $ty + $l['h'] + 36 );
			$size = (float) $o['story_summary_size'];
			$room = (int) floor( ( (int) $o['story_text_bottom'] - $sy - $size ) / ( $size * 96 / 72 * 1.38 ) ) + 1;
			$s    = GWSC_Renderer::summary_layout( $font_reg, $summary, $size, (float) $o['summary_track'], (int) $o['max_width'] - 60, empty( $o['story_summary'] ) ? 0 : max( 0, min( 4, $room ) ) );
			if ( $s['lines'] ) {
				$s_img = $layer( $s['h'] + $size );
				GWSC_Renderer::draw_summary( $s_img, $font_reg, $s, 2 );
				imagepng( $s_img, $dir . '/summary.png', 3 );
				imagecopy( $still, $s_img, 0, $sy, 0, 0, self::W, imagesy( $s_img ) );
				imagedestroy( $s_img );
			}
			imagejpeg( $still, $dir . '/still.jpg', 90 );
			imagedestroy( $still );
			return array( 'dir' => $dir, 'box' => $box, 'tx' => 0, 'ty' => $ty, 'sy' => $sy, 'has_summary' => (bool) $s['lines'] );
		}

		// Judul.
		$rgb   = GWSC_Renderer::hex( $o['text_color'] );
		$max_w = (int) $o['max_width'];
		list( $t_lines, $t_size ) = self::fit_lines( $font_bold, (float) $o['font_size'], (float) $o['min_font_size'], $title, $max_w, (int) $o['max_lines'] );
		list( $t_img, $t_cap, $t_lh ) = self::text_png( $font_bold, $t_size, (float) $o['line_height'], $t_lines, $rgb );
		imagepng( $t_img, $dir . '/title.png', 3 );
		$tx = (int) $o['text_x'];
		$ty = (int) $o['story_title_y'];
		imagecopy( $still, $t_img, $tx, $ty, 0, 0, imagesx( $t_img ), imagesy( $t_img ) );
		imagedestroy( $t_img );

		// Ringkasan: mengisi sisa ruang sampai batas bawah.
		$has_summary = false;
		$sy          = 0;
		$summary     = trim( (string) $summary );
		if ( '' !== $summary && ! empty( $o['story_summary'] ) ) {
			$s_size   = (float) $o['story_summary_size'];
			$s_lh     = $s_size * 96 / 72 * 1.1;
			$cap_box  = imagettfbbox( $s_size, 0, $font_reg, 'H' );
			$s_cap    = abs( $cap_box[7] - $cap_box[1] );
			$title_bl = $ty + $t_cap + ( count( $t_lines ) - 1 ) * $t_lh;
			$sy       = (int) round( $title_bl + 34 );
			$room     = (int) floor( ( (int) $o['story_text_bottom'] - ( $sy + $s_cap ) ) / $s_lh ) + 1;
			$room     = min( 6, $room );
			if ( $room >= 1 ) {
				list( $s_lines ) = self::fit_lines( $font_reg, $s_size, $s_size, $summary, $max_w, $room );
				list( $s_img )   = self::text_png( $font_reg, $s_size, 1.1, $s_lines, $rgb, 8 );
				imagepng( $s_img, $dir . '/summary.png', 3 );
				imagecopy( $still, $s_img, $tx, $sy, 0, 0, imagesx( $s_img ), imagesy( $s_img ) );
				imagedestroy( $s_img );
				$has_summary = true;
			}
		}

		imagejpeg( $still, $dir . '/still.jpg', 90 );
		imagedestroy( $still );

		return array(
			'dir'         => $dir,
			'box'         => $box,
			'tx'          => $tx,
			'ty'          => $ty,
			'sy'          => $sy,
			'has_summary' => $has_summary,
		);
	}

	const MOTIONS = array( 'zoom_in', 'zoom_out', 'pan_left', 'pan_right', 'pan_up', 'pan_down' );

	/** Pilih gerakan: tetap, atau acak tapi konsisten per artikel. */
	public static function pick_motion( $setting, $seed ) {
		if ( in_array( $setting, self::MOTIONS, true ) ) {
			return $setting;
		}
		return self::MOTIONS[ abs( (int) $seed ) % count( self::MOTIONS ) ];
	}

	/** Filter ffmpeg untuk gerakan foto (dengan easing halus di awal & akhir). */
	private static function motion_filter( $motion, $w, $h, $d ) {
		$e = "(1-cos(PI*t/{$d}))/2"; // 0 -> 1, halus
		switch ( $motion ) {
			case 'pan_left':
				return "crop={$w}:{$h}:x='(iw-{$w})*(1-{$e})':y='(ih-{$h})/2'";
			case 'pan_up':
				return "crop={$w}:{$h}:x='(iw-{$w})/2':y='(ih-{$h})*(1-{$e})'";
			case 'pan_down':
				return "crop={$w}:{$h}:x='(iw-{$w})/2':y='(ih-{$h})*{$e}'";
			case 'zoom_in':
			case 'zoom_out':
				$n  = $d * 30;
				$pe = "(1-cos(PI*on/{$n}))/2";
				$z  = 'zoom_in' === $motion ? "1+0.10*{$pe}" : "1.10-0.10*{$pe}";
				// Diperbesar 1.5x dulu supaya zoom tidak bergetar.
				return "scale=iw*1.5:-2,zoompan=z='{$z}':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d=1:s={$w}x{$h}:fps=30";
			case 'pan_right':
			default:
				return "crop={$w}:{$h}:x='(iw-{$w})*{$e}':y='(ih-{$h})/2'";
		}
	}

	/** Render video MP4 dari lapisan hasil prepare(). Hemat memori: tiap gambar didekode sekali. $p['music'] (opsional): path & volume. */
	public static function render_video( array $p, $ffmpeg, $out, $duration = 10 ) {
		$d   = max( 5, min( 30, (int) $duration ) );
		$dir = $p['dir'];
		$b   = $p['box'];

		$files = array( "$dir/bg.jpg", "$dir/photo.jpg", "$dir/overlay.png", "$dir/title.png" );
		if ( $p['has_summary'] ) {
			$files[] = "$dir/summary.png";
		}
		$inputs = array();
		foreach ( $files as $f ) {
			$inputs[] = '-threads 1 -i ' . escapeshellarg( $f );
		}
		$audio_idx = count( $inputs );
		$music     = ! empty( $p['music']['path'] ) ? $p['music'] : null;
		$inputs[]  = $music
			? '-stream_loop -1 -t ' . ( $d + 1 ) . ' -i ' . escapeshellarg( $music['path'] ) // diulang kalau lagunya lebih pendek
			: '-f lavfi -t ' . $d . ' -i anullsrc=r=44100:cl=stereo';

		// Satu gambar diam -> aliran video D detik @30fps.
		$still = function ( $i, $label, $extra = '' ) use ( $d ) {
			return "[{$i}]loop=loop=-1:size=1:start=0,setpts=N/30/TB,trim=duration={$d}" . ( $extra ? ",$extra" : '' ) . "[{$label}]";
		};

		$ty   = $p['ty'];
		$fg   = array();
		$fg[] = $still( 0, 'bg' );
		$fg[] = $still( 1, 'ph', self::motion_filter( isset( $p['motion'] ) ? $p['motion'] : 'pan_right', $b['w'], $b['h'], $d ) );
		$fg[] = $still( 2, 'ov', 'format=rgba' );
		$fg[] = $still( 3, 't', 'format=rgba,fade=t=in:st=0.4:d=0.6:alpha=1' );
		$fg[] = "[bg][ph]overlay={$b['x']}:{$b['y']}[a]";
		$fg[] = '[a][ov]overlay=0:0[b]';
		$fg[] = "[b][t]overlay={$p['tx']}:y='if(lt(t,0.4),{$ty}+40,if(lt(t,1.0),{$ty}+40-(t-0.4)/0.6*40,{$ty}))'[c]";
		$last = 'c';
		if ( $p['has_summary'] ) {
			$fg[] = $still( 4, 's', 'format=rgba,fade=t=in:st=1.1:d=0.6:alpha=1' );
			$fg[] = "[c][s]overlay={$p['tx']}:{$p['sy']}[e]";
			$last = 'e';
		}
		$fo   = $d - 0.5;
		$fg[] = "[{$last}]format=yuv420p,fade=t=out:st={$fo}:d=0.5[v]";

		$amap = $audio_idx . ':a';
		if ( $music ) {
			// Kenyaringan disamakan antar lagu, lalu volume pilihan pengguna, naik & turun halus.
			$fg[] = "[{$audio_idx}:a:0]aresample=44100,aformat=channel_layouts=stereo,loudnorm=I=-16:TP=-1.5:LRA=11,aresample=44100,volume=" . number_format( (float) $music['volume'], 2, '.', '' )
				. ",atrim=duration={$d},afade=t=in:st=0:d=0.3,afade=t=out:st=" . ( $d - 1.2 ) . ':d=1.2[aud]';
			$amap = '"[aud]"';
		}

		$prefix = '';
		$tmo    = array();
		@exec( 'command -v timeout 2>/dev/null', $tmo );
		if ( ! empty( $tmo[0] ) ) {
			$prefix = 'timeout 150 ';
		}

		// MALLOC_ARENA_MAX: cegah tiap thread memesan blok memori besar (penting di server dengan batas memori proses, mis. LiteSpeed).
		$cmd = 'MALLOC_ARENA_MAX=2 ' . $prefix . escapeshellarg( $ffmpeg ) . ' -y -loglevel error -filter_threads 1 -filter_complex_threads 1 ' . implode( ' ', $inputs )
			. ' -filter_complex ' . escapeshellarg( implode( ';', $fg ) )
			. ' -map "[v]" -map ' . $amap . ' -t ' . $d
			. ' -c:v libx264 -preset veryfast -crf 21 -threads 1 -x264-params lookahead-threads=1:sliced-threads=0:rc-lookahead=10:ref=2 -r 30 -pix_fmt yuv420p'
			. ' -c:a aac -b:a ' . ( $music ? '128k' : '64k' ) . ' -movflags +faststart ' . escapeshellarg( $out ) . ' 2>&1';

		$log  = array();
		$code = 1;
		exec( $cmd, $log, $code );
		if ( 0 !== $code || ! file_exists( $out ) || filesize( $out ) < 1000 ) {
			$msg = 124 === $code ? 'waktu habis (lebih dari 150 detik)' : mb_substr( implode( ' ', array_unique( $log ) ), 0, 300 );
			throw new RuntimeException( 'ffmpeg gagal: ' . $msg );
		}
		return $out;
	}

	public static function cleanup( $dir ) {
		foreach ( array( 'bg.jpg', 'bg.png', 'photo.jpg', 'overlay.png', 'title.png', 'summary.png', 'still.jpg' ) as $f ) {
			if ( file_exists( "$dir/$f" ) ) {
				@unlink( "$dir/$f" );
			}
		}
		@rmdir( $dir );
	}
}
