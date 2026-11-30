<?php
/**
 * Pembuat gambar kartu sosial (murni PHP GD, tanpa fungsi WordPress).
 */

if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) {
	exit;
}

class GWSC_Renderer {

	const W = 1080;
	const H = 1350;

	/** Kembalikan daftar masalah server (kosong = siap). */
	public static function check() {
		$issues = array();
		if ( ! extension_loaded( 'gd' ) ) {
			$issues[] = 'Ekstensi PHP GD tidak aktif.';
		} elseif ( ! function_exists( 'imagettftext' ) ) {
			$issues[] = 'PHP GD aktif tetapi tanpa dukungan FreeType (imagettftext).';
		}
		return $issues;
	}

	/**
	 * Buat gambar.
	 *
	 * @param string|null $photo   Path foto (featured image). Null = latar gelap polos.
	 * @param string      $overlay Path PNG overlay transparan.
	 * @param string      $font    Path file TTF.
	 * @param string      $text    Teks judul.
	 * @param array       $o       Opsi: font_size, min_font_size, line_height, text_x, text_y, max_width, max_lines, text_color.
	 * @return resource|\GdImage
	 */
	public static function render( $photo, $overlay, $font, $text, array $o ) {
		$issues = self::check();
		if ( $issues ) {
			throw new RuntimeException( implode( ' ', $issues ) );
		}
		if ( ! is_readable( $font ) ) {
			throw new RuntimeException( 'File font tidak ditemukan: ' . basename( $font ) );
		}

		$canvas = imagecreatetruecolor( self::W, self::H );
		imagealphablending( $canvas, true );
		imagefill( $canvas, 0, 0, imagecolorallocate( $canvas, 18, 18, 18 ) );

		if ( $photo ) {
			$src  = self::load( $photo );
			$mode = isset( $o['fit_mode'] ) ? $o['fit_mode'] : 'auto';
			if ( 'auto' === $mode ) {
				$ratio  = imagesx( $src ) / imagesy( $src );
				$target = self::W / self::H; // 0.8
				$mode   = self::auto_mode( $ratio, $target, $o );
			}
			if ( 'full' === $mode ) {
				$o['_full'] = true;
				$mode       = 'blur';
			}
			if ( 'blur' === $mode ) {
				self::fit_blur( $canvas, $src, $o );
			} else {
				self::cover( $canvas, $src );
			}
			imagedestroy( $src );
		}

		$ov = @imagecreatefrompng( $overlay );
		if ( ! $ov ) {
			throw new RuntimeException( 'Overlay PNG tidak bisa dibaca.' );
		}
		if ( imagesx( $ov ) !== self::W || imagesy( $ov ) !== self::H ) {
			$scaled = imagecreatetruecolor( self::W, self::H );
			imagealphablending( $scaled, false );
			imagesavealpha( $scaled, true );
			imagefill( $scaled, 0, 0, imagecolorallocatealpha( $scaled, 0, 0, 0, 127 ) );
			imagecopyresampled( $scaled, $ov, 0, 0, 0, 0, self::W, self::H, imagesx( $ov ), imagesy( $ov ) );
			imagedestroy( $ov );
			$ov = $scaled;
		}
		imagecopy( $canvas, $ov, 0, 0, 0, 0, self::W, self::H );
		imagedestroy( $ov );

		self::draw_text( $canvas, $font, $text, $o );

		return $canvas;
	}

	/**
	 * Mode otomatis: rasio hampir pas → penuh (cover); portrait/kotak → foto utuh
	 * selebar/setinggi kanvas + latar blur (full); landscape → utuh di area foto (blur).
	 */
	public static function auto_mode( $ratio, $target, array $o ) {
		$tol = isset( $o['ratio_tolerance'] ) ? (float) $o['ratio_tolerance'] : 0.03;
		if ( abs( $tol - 0.12 ) < 0.0001 ) {
			$tol = 0.03; // default lama (v1.2–1.9) → default baru.
		}
		if ( abs( $ratio - $target ) / $target <= $tol ) {
			return 'cover';
		}
		return $ratio <= 1.001 ? 'full' : 'blur';
	}

	public static function load( $path ) {
		$data = @file_get_contents( $path );
		$img  = $data ? @imagecreatefromstring( $data ) : false;
		if ( ! $img ) {
			throw new RuntimeException( 'Featured image tidak bisa dibaca (format tidak didukung server?): ' . basename( $path ) );
		}
		if ( ! imageistruecolor( $img ) ) {
			imagepalettetotruecolor( $img );
		}
		return $img;
	}

	/** Tempel foto memenuhi kanvas (crop tengah, seperti object-fit: cover). */
	private static function cover( $canvas, $src ) {
		$sw    = imagesx( $src );
		$sh    = imagesy( $src );
		$scale = max( self::W / $sw, self::H / $sh );
		$cw    = self::W / $scale;
		$ch    = self::H / $scale;
		$sx    = ( $sw - $cw ) / 2;
		$sy    = ( $sh - $ch ) / 2;
		imagecopyresampled( $canvas, $src, 0, 0, (int) round( $sx ), (int) round( $sy ), self::W, self::H, (int) round( $cw ), (int) round( $ch ) );
	}

	/**
	 * Foto dipasang utuh (tanpa terpotong) di area foto, latar belakangnya
	 * versi blur dari foto yang sama.
	 */
	private static function fit_blur( $canvas, $src, array $o ) {
		$sw = imagesx( $src );
		$sh = imagesy( $src );

		// 1) Latar: cover + blur kuat (perkecil drastis lalu perbesar lagi) + sedikit digelapkan.
		// Diperbesar bertahap dengan blur di tiap tahap supaya halus (tidak kotak-kotak).
		$steps = array( array( 72, 90, 10 ), array( 216, 270, 8 ), array( 540, 675, 4 ) );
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
		imagecopyresampled( $canvas, $prev, 0, 0, 0, 0, self::W, self::H, imagesx( $prev ), imagesy( $prev ) );
		imagedestroy( $prev );
		imagefilter( $canvas, IMG_FILTER_GAUSSIAN_BLUR );
		imagefilter( $canvas, IMG_FILTER_BRIGHTNESS, -25 );

		// 2) Foto utuh di area foto (antara logo dan label), tanpa crop.
		$full   = ! empty( $o['_full'] );
		$top    = $full ? 0 : ( isset( $o['zone_top'] ) ? (int) $o['zone_top'] : 200 );
		$bottom = $full ? self::H : ( isset( $o['zone_bottom'] ) ? (int) $o['zone_bottom'] : 828 );
		$zone_h = max( 100, $bottom - $top );
		$s      = min( self::W / $sw, $zone_h / $sh );
		$dw     = (int) round( $sw * $s );
		$dh     = (int) round( $sh * $s );
		$dx     = (int) round( ( self::W - $dw ) / 2 );
		$dy     = (int) round( $top + ( $zone_h - $dh ) / 2 );
		if ( $full ) {
			// Foto lebih lebar dari 4:5: taruh di atas, tengah ruang di atas teks.
			$text_y = isset( $o['text_y'] ) ? (int) $o['text_y'] : 948;
			$dy     = (int) max( 0, round( ( $text_y - 40 - $dh ) / 2 ) );
		}

		// Bayangan halus agar foto terpisah dari latar.
		$shadow = imagecolorallocatealpha( $canvas, 0, 0, 0, 90 );
		for ( $k = 1; $k <= 6; $k++ ) {
			imagefilledrectangle( $canvas, $dx - $k, $dy - $k + 4, $dx + $dw + $k - 1, $dy + $dh + $k + 3, $shadow );
		}
		imagecopyresampled( $canvas, $src, $dx, $dy, 0, 0, $dw, $dh, $sw, $sh );
	}

	public static function width( $font, $size, $s ) {
		$b = imagettfbbox( $size, 0, $font, $s );
		return max( $b[2], $b[4] ) - min( $b[0], $b[6] );
	}

	public static function wrap( $font, $size, $text, $max_w ) {
		$words = preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$lines = array();
		$cur   = '';
		foreach ( $words as $w ) {
			$try = '' === $cur ? $w : $cur . ' ' . $w;
			if ( '' !== $cur && self::width( $font, $size, $try ) > $max_w ) {
				$lines[] = $cur;
				$cur     = $w;
			} else {
				$cur = $try;
			}
		}
		if ( '' !== $cur ) {
			$lines[] = $cur;
		}
		return $lines;
	}

	private static function draw_text( $canvas, $font, $text, array $o ) {
		$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
		if ( '' === $text ) {
			return;
		}
		$size  = (float) $o['font_size'];
		$min   = min( $size, (float) $o['min_font_size'] );
		$max_w = (int) $o['max_width'];
		$max_l = max( 1, (int) $o['max_lines'] );

		// Kecilkan font bertahap sampai muat di jumlah baris maksimal.
		$lines = self::wrap( $font, $size, $text, $max_w );
		while ( count( $lines ) > $max_l && $size - 1 >= $min ) {
			$size -= 1;
			$lines = self::wrap( $font, $size, $text, $max_w );
		}
		// Masih kepanjangan: potong dan beri elipsis.
		if ( count( $lines ) > $max_l ) {
			$lines = array_slice( $lines, 0, $max_l );
			$last  = $lines[ $max_l - 1 ];
			while ( '' !== $last && self::width( $font, $size, $last . '…' ) > $max_w ) {
				$cut  = mb_strrpos( $last, ' ' );
				$last = false === $cut ? mb_substr( $last, 0, -1 ) : mb_substr( $last, 0, $cut );
			}
			$lines[ $max_l - 1 ] = rtrim( $last, " ,.;:-" ) . '…';
		}

		list( $r, $g, $b ) = self::hex( $o['text_color'] );
		$color = imagecolorallocate( $canvas, $r, $g, $b );

		// Ukuran GD dalam point (96 dpi) => sama dengan angka font size di Canva.
		$px       = $size * 96 / 72;
		$line_h   = $px * (float) $o['line_height'];
		$cap_box  = imagettfbbox( $size, 0, $font, 'H' );
		$cap      = abs( $cap_box[7] - $cap_box[1] );
		$baseline = (float) $o['text_y'] + $cap;

		foreach ( $lines as $line ) {
			imagettftext( $canvas, $size, 0, (int) $o['text_x'], (int) round( $baseline ), $color, $font, $line );
			$baseline += $line_h;
		}
	}

	public static function hex( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
			$hex = 'ffffff';
		}
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}
}
