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

		if ( isset( $o['style'] ) && 'label' === $o['style'] ) {
			return self::render_label( $photo, $overlay, $font, $text, isset( $o['summary'] ) ? $o['summary'] : '', $o );
		}

		$canvas = self::base_canvas( $photo, $o );
		self::apply_overlay( $canvas, $overlay, isset( $o['cta'] ) ? $o['cta'] : null );
		self::draw_text( $canvas, $font, $text, $o );

		return $canvas;
	}

	/* ---- Gaya "label": rata tengah, judul kapital di kotak warna per baris, ringkasan di bawahnya ---- */

	/** Lebar teks dengan jarak antar huruf. */
	public static function spaced_width( $font, $size, $s, $track ) {
		return self::width( $font, $size, $s ) + max( 0, mb_strlen( $s ) - 1 ) * $track;
	}

	/** Tulis teks rata tengah dengan jarak antar huruf. */
	private static function spaced_text( $img, $font, $size, $s, $track, $cx, $baseline, $color ) {
		$x0 = $cx - self::spaced_width( $font, $size, $s, $track ) / 2;
		$n  = mb_strlen( $s );
		for ( $i = 0; $i < $n; $i++ ) {
			$ch = mb_substr( $s, $i, 1 );
			if ( ' ' === $ch ) {
				continue;
			}
			// Posisi = lebar awalan (termasuk kerning) dikurangi lebar huruf itu sendiri.
			$pre = imagettfbbox( $size, 0, $font, mb_substr( $s, 0, $i + 1 ) );
			$own = imagettfbbox( $size, 0, $font, $ch );
			imagettftext( $img, $size, 0, (int) round( $x0 + $pre[2] - $own[2] + $i * $track ), (int) round( $baseline ), $color, $font, $ch );
		}
	}

	private static function wrap_spaced( $font, $size, $text, $track, $max_w ) {
		$lines = array();
		$cur   = '';
		foreach ( preg_split( '/\s+/u', trim( (string) $text ), -1, PREG_SPLIT_NO_EMPTY ) as $w ) {
			$try = '' === $cur ? $w : $cur . ' ' . $w;
			if ( '' !== $cur && self::spaced_width( $font, $size, $try, $track ) > $max_w ) {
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

	private static function clamp_spaced( $font, $size, array $lines, $track, $max_w, $max_l ) {
		if ( count( $lines ) <= $max_l ) {
			return $lines;
		}
		$lines = array_slice( $lines, 0, $max_l );
		$last  = $lines[ $max_l - 1 ];
		while ( '' !== $last && self::spaced_width( $font, $size, $last . '…', $track ) > $max_w ) {
			$cut  = mb_strrpos( $last, ' ' );
			$last = false === $cut ? mb_substr( $last, 0, -1 ) : mb_substr( $last, 0, $cut );
		}
		$lines[ $max_l - 1 ] = rtrim( $last, ' ,.;:-' ) . '…';
		return $lines;
	}

	/** Tata letak judul berkotak. @return array lines, size, track, box (tinggi kotak), pitch, h (tinggi total) */
	public static function label_layout( $font, $text, array $o ) {
		$text  = mb_strtoupper( trim( (string) $text ), 'UTF-8' );
		$size  = (float) $o['label_size'];
		$base  = $size;
		$max_w = (int) $o['max_width'] - 24;
		$max_l = (int) $o['label_lines'];
		do {
			$track = (float) $o['label_track'] * $size / $base;
			$lines = self::wrap_spaced( $font, $size, $text, $track, $max_w );
		} while ( count( $lines ) > $max_l && --$size >= (float) $o['label_min'] );
		$size  = max( $size, (float) $o['label_min'] );
		$lines = self::clamp_spaced( $font, $size, $lines, $track, $max_w, $max_l );
		$box   = (int) round( $size * 96 / 72 * 1.34 );
		$pitch = $box + 10;
		return array( 'lines' => $lines, 'size' => $size, 'track' => $track, 'box' => $box, 'pitch' => $pitch, 'h' => $lines ? count( $lines ) * $pitch - 10 : 0 );
	}

	public static function draw_label( $img, $font, array $l, $y, array $o ) {
		list( $r, $g, $b ) = self::hex( $o['label_bg'] );
		$bg  = imagecolorallocate( $img, $r, $g, $b );
		$fg  = imagecolorallocate( $img, 255, 255, 255 );
		$cx  = imagesx( $img ) / 2;
		$cap = self::cap( $font, $l['size'] );
		foreach ( $l['lines'] as $i => $line ) {
			$top = (int) round( $y + $i * $l['pitch'] );
			$w   = self::spaced_width( $font, $l['size'], $line, $l['track'] );
			imagefilledrectangle( $img, (int) round( $cx - $w / 2 - 12 ), $top, (int) round( $cx + $w / 2 + 12 ), $top + $l['box'] - 1, $bg );
			self::spaced_text( $img, $font, $l['size'], $line, $l['track'], $cx, $top + ( $l['box'] + $cap ) / 2, $fg );
		}
	}

	/** Tata letak ringkasan rata tengah. */
	public static function summary_layout( $font, $text, $size, $track, $max_w, $max_l ) {
		$lines = $max_l > 0 ? self::clamp_spaced( $font, $size, self::wrap_spaced( $font, $size, $text, $track, $max_w ), $track, $max_w, $max_l ) : array();
		$pitch = $size * 96 / 72 * 1.38;
		$cap   = self::cap( $font, $size );
		return array( 'lines' => $lines, 'size' => $size, 'track' => $track, 'pitch' => $pitch, 'cap' => $cap, 'h' => $lines ? $cap + ( count( $lines ) - 1 ) * $pitch : 0 );
	}

	/** $y = atas huruf kapital baris pertama. */
	public static function draw_summary( $img, $font, array $l, $y ) {
		$fg = imagecolorallocate( $img, 255, 255, 255 );
		foreach ( $l['lines'] as $i => $line ) {
			self::spaced_text( $img, $font, $l['size'], $line, $l['track'], imagesx( $img ) / 2, $y + $l['cap'] + $i * $l['pitch'], $fg );
		}
	}

	/** Kartu feed / slide gaya label. $kicker (slide): judul artikel kecil di atas judul poin. */
	private static function render_label( $photo, $overlay, $font, $title, $summary, array $o, $kicker = '' ) {
		$reg    = dirname( $font ) . '/OpenSauceSans-Regular.ttf';
		$reg    = is_readable( $reg ) ? $reg : $font;
		$l      = self::label_layout( $font, $title, $o );
		$s      = self::summary_layout( $reg, $summary, (float) $o['summary_size'], (float) $o['summary_track'], (int) $o['max_width'] - 90, (int) $o['summary_lines'] );
		$k      = self::summary_layout( $reg, $kicker, (float) $o['summary_size'], (float) $o['summary_track'], (int) $o['max_width'], 2 );
		$bottom = (int) $o['text_bottom'];
		$sy     = $bottom - $s['h'];
		$ly     = ( $s['lines'] ? $sy - 36 : $bottom ) - $l['h'];
		$ky     = $ly - 30 - $k['h'];
		$top    = $k['lines'] ? $ky - 14 : $ly;

		$o['zone_bottom'] = max( (int) $o['zone_top'] + 300, (int) round( $top - 24 ) );
		$o['text_y']      = (int) round( $top );
		$canvas           = self::base_canvas( $photo, $o );
		self::apply_overlay( $canvas, $overlay );
		if ( $k['lines'] ) {
			// Pelat gelap tipis supaya terbaca di atas foto terang.
			$w = 0;
			foreach ( $k['lines'] as $line ) {
				$w = max( $w, self::spaced_width( $reg, $k['size'], $line, $k['track'] ) );
			}
			imagefilledrectangle( $canvas, (int) ( self::W / 2 - $w / 2 - 16 ), (int) $ky - 14, (int) ( self::W / 2 + $w / 2 + 16 ), (int) ( $ky + $k['h'] ) + 14, imagecolorallocatealpha( $canvas, 0, 0, 0, 50 ) );
			self::draw_summary( $canvas, $reg, $k, $ky );
		}
		self::draw_label( $canvas, $font, $l, $ly, $o );
		self::draw_summary( $canvas, $reg, $s, $sy );
		return $canvas;
	}

	/** Kanvas + foto (penuh / utuh + blur sesuai mode). */
	private static function base_canvas( $photo, array $o ) {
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
		return $canvas;
	}

	/**
	 * Tempel overlay PNG. $cta (opsional): ganti teks tombol merah di overlay,
	 * array( 'text' => ..., 'box' => array( x1, y1, x2, y2 ), 'font' => path TTF, 'size' => pt ).
	 */
	private static function apply_overlay( $canvas, $overlay, $cta = null ) {
		$ov = @imagecreatefrompng( $overlay );
		if ( ! $ov ) {
			throw new RuntimeException( 'Overlay PNG tidak bisa dibaca.' );
		}
		if ( ! imageistruecolor( $ov ) ) {
			imagepalettetotruecolor( $ov );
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
		if ( $cta && ! empty( $cta['text'] ) && ! empty( $cta['box'] ) ) {
			self::replace_cta( $ov, $cta );
		}
		imagecopy( $canvas, $ov, 0, 0, 0, 0, self::W, self::H );
		imagedestroy( $ov );
	}

	/** Hapus tombol lama di overlay lalu gambar tombol pil merah baru dengan teks lain. */
	private static function replace_cta( $ov, array $cta ) {
		list( $x1, $y1, $x2, $y2 ) = array_map( 'intval', $cta['box'] );
		$font = $cta['font'];
		$size = isset( $cta['size'] ) ? (float) $cta['size'] : 18;
		if ( ! is_readable( $font ) ) {
			return;
		}
		// Warna ujung kiri & kanan tombol lama (gradasi).
		$mid = (int) ( ( $y1 + $y2 ) / 2 );
		$cl  = imagecolorsforindex( $ov, imagecolorat( $ov, $x1 + 10, $mid ) );
		$cr  = imagecolorsforindex( $ov, imagecolorat( $ov, $x2 - 10, $mid ) );

		// 1) Hapus tombol: isi dengan warna latar overlay di baris yang sama (sebelah kanan tombol).
		imagealphablending( $ov, false );
		$sx = min( self::W - 1, $x2 + 30 );
		for ( $y = $y1 - 2; $y <= $y2 + 2; $y++ ) {
			$c   = imagecolorsforindex( $ov, imagecolorat( $ov, $sx, $y ) );
			$col = imagecolorallocatealpha( $ov, $c['red'], $c['green'], $c['blue'], $c['alpha'] );
			imageline( $ov, $x1 - 2, $y, $x2 + 2, $y, $col );
		}

		// 2) Tombol baru (digambar 4x lalu diperkecil supaya tepinya halus).
		$h     = $y2 - $y1;
		$pad   = (int) round( $h * 0.6 );
		$b     = imagettfbbox( $size, 0, $font, $cta['text'] );
		$tw    = $b[2] - $b[0];
		$w     = min( self::W - $x1 - 20, $tw + 2 * $pad );
		$k     = 4;
		$tmp   = imagecreatetruecolor( $w * $k, $h * $k );
		imagealphablending( $tmp, false );
		imagesavealpha( $tmp, true );
		imagefill( $tmp, 0, 0, imagecolorallocatealpha( $tmp, 0, 0, 0, 127 ) );
		$r = $h * $k / 2;
		for ( $x = 0; $x < $w * $k; $x++ ) {
			$t   = $x / max( 1, $w * $k - 1 );
			$col = imagecolorallocatealpha( $tmp,
				(int) round( $cl['red'] + ( $cr['red'] - $cl['red'] ) * $t ),
				(int) round( $cl['green'] + ( $cr['green'] - $cl['green'] ) * $t ),
				(int) round( $cl['blue'] + ( $cr['blue'] - $cl['blue'] ) * $t ), 0 );
			$dx  = 0;
			if ( $x < $r ) {
				$dx = $r - $x;
			} elseif ( $x > $w * $k - $r ) {
				$dx = $x - ( $w * $k - $r );
			}
			$half = $dx > 0 ? sqrt( max( 0, $r * $r - $dx * $dx ) ) : $r;
			imageline( $tmp, $x, (int) round( $r - $half ), $x, (int) round( $r + $half ) - 1, $col );
		}
		imagealphablending( $ov, true );
		imagecopyresampled( $ov, $tmp, $x1, $y1, 0, 0, $w, $h, $w * $k, $h * $k );
		imagedestroy( $tmp );

		// 3) Teks putih di tengah tombol.
		$cap   = imagettfbbox( $size, 0, $font, 'H' );
		$caph  = abs( $cap[7] - $cap[1] );
		$white = imagecolorallocatealpha( $ov, 255, 255, 255, 0 );
		imagettftext( $ov, $size, 0, (int) round( $x1 + ( $w - $tw ) / 2 - $b[0] ), (int) round( $y1 + ( $h + $caph ) / 2 ), $white, $font, $cta['text'] );
		imagesavealpha( $ov, true );
	}

	/**
	 * Slide poin listicle: foto, overlay slide, judul artikel kecil (kotak merah) + judul poin,
	 * teks rata bawah di atas footer.
	 *
	 * Opsi tambahan: slide_text_bottom (baseline baris terakhir judul poin), kicker_size,
	 * kicker_lines, kicker_bg, kicker_color, slide_zone_top.
	 */
	public static function render_slide( $photo, $overlay, $font, $font_kicker, $title, $kicker, array $o ) {
		$issues = self::check();
		if ( $issues ) {
			throw new RuntimeException( implode( ' ', $issues ) );
		}
		if ( isset( $o['style'] ) && 'label' === $o['style'] ) {
			return self::render_label( $photo, $overlay, $font, $title, '', $o, $kicker );
		}
		$o['line_height'] = isset( $o['slide_line_height'] ) ? (float) $o['slide_line_height'] : 1.09;

		// 1) Tata letak teks dihitung dulu (rata bawah), supaya area foto tidak tertutup.
		list( $lines, $size ) = self::fit_lines( $font, $title, $o );
		$px      = $size * 96 / 72;
		$line_h  = $px * $o['line_height'];
		$cap     = self::cap( $font, $size );
		$bottom  = isset( $o['slide_text_bottom'] ) ? (int) $o['slide_text_bottom'] : 1197;
		$text_y  = $bottom - ( count( $lines ) - 1 ) * $line_h - $cap; // atas huruf kapital baris pertama
		$top     = $text_y;

		$k_lines = array();
		$ks      = isset( $o['kicker_size'] ) ? (float) $o['kicker_size'] : 28;
		$k_pitch = $ks * 96 / 72 * 1.18 + 8;
		$k_cap   = 0;
		$k_base  = $text_y - 34;
		$kicker  = trim( preg_replace( '/\s+/u', ' ', (string) $kicker ) );
		if ( '' !== $kicker && is_readable( $font_kicker ) ) {
			$k_max   = isset( $o['kicker_lines'] ) ? max( 1, (int) $o['kicker_lines'] ) : 2;
			$k_lines = self::clamp_lines( $font_kicker, $ks, self::wrap( $font_kicker, $ks, $kicker, (int) $o['max_width'] ), $k_max, (int) $o['max_width'] );
			$k_cap   = self::cap( $font_kicker, $ks );
			$top     = $k_base - ( count( $k_lines ) - 1 ) * $k_pitch - $k_cap - 14;
		}

		// 2) Foto di area antara logo dan blok teks.
		$o['zone_top']    = isset( $o['slide_zone_top'] ) ? (int) $o['slide_zone_top'] : 290;
		$o['zone_bottom'] = max( $o['zone_top'] + 200, (int) round( $top - 36 ) );
		$o['text_y']      = (int) round( $top ); // untuk posisi foto mode "full"
		$canvas           = self::base_canvas( $photo, $o );
		self::apply_overlay( $canvas, $overlay );

		// 3) Judul artikel kecil: kotak merah per baris, teks putih.
		if ( $k_lines ) {
			list( $br, $bg, $bb ) = self::hex( isset( $o['kicker_bg'] ) ? $o['kicker_bg'] : '#d50011' );
			list( $tr, $tg, $tb ) = self::hex( isset( $o['kicker_color'] ) ? $o['kicker_color'] : '#ffffff' );
			$box = imagecolorallocate( $canvas, $br, $bg, $bb );
			$col = imagecolorallocate( $canvas, $tr, $tg, $tb );
			$x   = (int) $o['text_x'];
			$n   = count( $k_lines );
			foreach ( $k_lines as $i => $line ) {
				$y = (int) round( $k_base - ( $n - 1 - $i ) * $k_pitch );
				$w = self::width( $font_kicker, $ks, $line );
				imagefilledrectangle( $canvas, $x - 14, $y - $k_cap - 14, $x + $w + 14, $y + 14, $box );
				imagettftext( $canvas, $ks, 0, $x, $y, $col, $font_kicker, $line );
			}
		}

		// 4) Judul poin.
		self::draw_lines( $canvas, $font, $size, $lines, (int) $o['text_x'], $text_y + $cap, $line_h, $o['text_color'] );
		return $canvas;
	}

	private static function cap( $font, $size ) {
		$b = imagettfbbox( $size, 0, $font, 'H' );
		return abs( $b[7] - $b[1] );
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
		if ( ! $img && $data ) {
			$img = self::load_imagick( $data );
		}
		if ( ! $img ) {
			throw new RuntimeException( 'Featured image tidak bisa dibaca (format tidak didukung server?): ' . basename( $path ) );
		}
		if ( ! imageistruecolor( $img ) ) {
			imagepalettetotruecolor( $img );
		}
		return $img;
	}

	/** AVIF/HEIC saat GD di server tidak mendukungnya. Format lain sengaja tidak diteruskan ke ImageMagick. */
	private static function load_imagick( $data ) {
		if ( ! class_exists( 'Imagick' ) || ! preg_match( '/^.{4}ftyp(avif|avis|heic|heix|mif1)/s', substr( $data, 0, 12 ) ) ) {
			return false;
		}
		try {
			$im = new Imagick();
			$im->readImageBlob( $data );
			$im->setIteratorIndex( 0 );
			if ( max( $im->getImageWidth(), $im->getImageHeight() ) > 3000 ) {
				$im->thumbnailImage( 3000, 3000, true );
			}
			$im->setImageFormat( 'png' );
			$im->setImageCompressionQuality( 10 ); // sementara saja: utamakan cepat
			$png = $im->getImageBlob();
			$im->clear();
			return @imagecreatefromstring( $png );
		} catch ( Exception $e ) {
			return false;
		}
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

	/** Bungkus teks: kecilkan font sampai muat max_lines, lalu potong dengan elipsis. */
	private static function fit_lines( $font, $text, array $o ) {
		$text  = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
		$size  = (float) $o['font_size'];
		$min   = min( $size, (float) $o['min_font_size'] );
		$max_w = (int) $o['max_width'];
		$max_l = max( 1, (int) $o['max_lines'] );
		if ( '' === $text ) {
			return array( array(), $size );
		}

		// Kecilkan font bertahap sampai muat di jumlah baris maksimal.
		$lines = self::wrap( $font, $size, $text, $max_w );
		while ( count( $lines ) > $max_l && $size - 1 >= $min ) {
			$size -= 1;
			$lines = self::wrap( $font, $size, $text, $max_w );
		}
		return array( self::clamp_lines( $font, $size, $lines, $max_l, $max_w ), $size );
	}

	/** Batasi jumlah baris; kalau terpotong, baris terakhir diberi elipsis. */
	private static function clamp_lines( $font, $size, array $lines, $max_l, $max_w ) {
		if ( count( $lines ) <= $max_l ) {
			return $lines;
		}
		$lines = array_slice( $lines, 0, $max_l );
		$last  = $lines[ $max_l - 1 ];
		while ( '' !== $last && self::width( $font, $size, $last . '…' ) > $max_w ) {
			$cut  = mb_strrpos( $last, ' ' );
			$last = false === $cut ? mb_substr( $last, 0, -1 ) : mb_substr( $last, 0, $cut );
		}
		$lines[ $max_l - 1 ] = rtrim( $last, " ,.;:-" ) . '…';
		return $lines;
	}

	private static function draw_lines( $canvas, $font, $size, array $lines, $x, $baseline, $line_h, $hex ) {
		list( $r, $g, $b ) = self::hex( $hex );
		$color = imagecolorallocate( $canvas, $r, $g, $b );
		foreach ( $lines as $line ) {
			imagettftext( $canvas, $size, 0, $x, (int) round( $baseline ), $color, $font, $line );
			$baseline += $line_h;
		}
	}

	private static function draw_text( $canvas, $font, $text, array $o ) {
		list( $lines, $size ) = self::fit_lines( $font, $text, $o );
		if ( ! $lines ) {
			return;
		}
		// Ukuran GD dalam point (96 dpi) => sama dengan angka font size di Canva.
		$px     = $size * 96 / 72;
		$line_h = $px * (float) $o['line_height'];
		self::draw_lines( $canvas, $font, $size, $lines, (int) $o['text_x'], (float) $o['text_y'] + self::cap( $font, $size ), $line_h, $o['text_color'] );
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
