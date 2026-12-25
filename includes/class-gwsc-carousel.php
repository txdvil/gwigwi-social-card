<?php
/**
 * Carousel untuk artikel listicle: deteksi subjudul bernomor (H2/H3),
 * ambil gambar pertama di bawah tiap subjudul, lalu buat slide per poin.
 */

if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) {
	exit;
}

class GWSC_Carousel {

	/** Pola subjudul bernomor: "1. Judul", "1) Judul", "#1 Judul", "1 - Judul", "No. 1: Judul". */
	const NUMBERED = '/^\s*(?:no\.?\s*)?#?\s*\d{1,2}\s*(?:[\.\):\-–—]\s*|\s+(?=\S))\S/iu';

	/**
	 * Cari poin listicle di HTML artikel.
	 *
	 * @param string $html  Isi artikel (HTML).
	 * @param int    $min   Minimal jumlah poin bernomor agar dianggap listicle.
	 * @param bool   $force Paksa: kalau tidak ada yang bernomor, pakai semua H2 (minimal 2).
	 * @return array<int,array{title:string,img:string,img_id:int}>
	 */
	public static function parse( $html, $min = 3, $force = false ) {
		$html = (string) $html;
		if ( ! preg_match_all( '#<h([23])\b[^>]*>(.*?)</h\1>#is', $html, $m, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$heads = array();
		foreach ( $m[0] as $i => $full ) {
			$text    = self::text( $m[2][ $i ][0] );
			$heads[] = array(
				'lvl'   => (int) $m[1][ $i ][0],
				'start' => $full[1],
				'end'   => $full[1] + strlen( $full[0] ),
				'text'  => $text,
				'num'   => (bool) preg_match( self::NUMBERED, $text ),
			);
		}

		// Pilih level yang paling banyak subjudul bernomornya.
		$count = array( 2 => 0, 3 => 0 );
		foreach ( $heads as $h ) {
			if ( $h['num'] ) {
				$count[ $h['lvl'] ]++;
			}
		}
		$lvl      = $count[3] > $count[2] ? 3 : 2;
		$numbered = true;
		if ( $count[ $lvl ] < max( 2, (int) $min ) ) {
			if ( ! $force ) {
				return array();
			}
			if ( $count[ $lvl ] < 2 ) {
				$numbered = false; // paksa: semua H2
				$lvl      = 2;
			}
		}

		$items = array();
		$n     = count( $heads );
		foreach ( $heads as $i => $h ) {
			if ( $h['lvl'] !== $lvl || ( $numbered && ! $h['num'] ) ) {
				continue;
			}
			// Bagian poin: sampai subjudul berikutnya yang levelnya sama/lebih tinggi.
			$end = strlen( $html );
			for ( $j = $i + 1; $j < $n; $j++ ) {
				if ( $heads[ $j ]['lvl'] <= $lvl ) {
					$end = $heads[ $j ]['start'];
					break;
				}
			}
			$section = substr( $html, $h['end'], $end - $h['end'] );
			list( $src, $id ) = self::first_image( $section );
			$items[] = array(
				'title'  => $h['text'],
				'img'    => $src,
				'img_id' => $id,
				'text'   => self::summary( $section ),
			);
		}
		return count( $items ) >= 2 ? $items : array();
	}

	public static function text( $html ) {
		$s = html_entity_decode( strip_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $s ) );
	}

	/** Isi singkat satu poin: kalimat utuh dari paragrafnya, maks $max karakter. */
	public static function summary( $html, $max = 380 ) {
		$html = preg_replace( '#<(figure|figcaption|script|style|table|h[1-6]|iframe|blockquote|noscript)\b[^>]*>.*?</\1>#is', ' ', (string) $html );
		$html = preg_replace( '#\[/?[a-z][^\]]*\]#i', ' ', $html ); // shortcode
		$text = self::text( preg_replace( '#</(p|li|div)>|<br\s*/?>#i', ' ', $html ) );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$out = '';
		foreach ( preg_split( '/(?<=[.!?])\s+/u', $text ) as $s ) {
			if ( mb_strlen( $out . ' ' . $s ) > $max ) {
				break;
			}
			$out = trim( $out . ' ' . $s );
		}
		return mb_strlen( $out ) >= 60 ? $out : preg_replace( '/\s+\S*$/u', '', mb_substr( $text, 0, $max - 1 ) ) . '…';
	}

	/** @return array{0:string,1:int} src & ID attachment (0 kalau tidak diketahui). */
	public static function first_image( $html ) {
		if ( ! preg_match( '#<img\b[^>]*>#i', $html, $tag ) ) {
			return array( '', 0 );
		}
		$tag = $tag[0];
		$id  = preg_match( '/\bwp-image-(\d+)\b/', $tag, $mm ) ? (int) $mm[1] : 0;
		$src = '';
		foreach ( array( 'data-orig-file', 'data-lazy-src', 'data-src', 'src' ) as $attr ) {
			if ( preg_match( '/\s' . preg_quote( $attr, '/' ) . '\s*=\s*(["\'])(.*?)\1/i', $tag, $mm ) && '' !== trim( $mm[2] ) && 0 !== strpos( trim( $mm[2] ), 'data:' ) ) {
				$src = html_entity_decode( trim( $mm[2] ), ENT_QUOTES, 'UTF-8' );
				break;
			}
		}
		return array( $src, $id );
	}

	/* ------------------------------------------------------------------ */
	/* Bagian WordPress                                                    */
	/* ------------------------------------------------------------------ */

	/** Mode per artikel: '' (otomatis), 'on' (paksa), 'off' (jangan). */
	public static function mode( $post_id ) {
		$m = (string) get_post_meta( $post_id, '_gwsc_carousel_mode', true );
		return in_array( $m, array( 'on', 'off' ), true ) ? $m : '';
	}

	/** Poin listicle artikel ini (kosong = bukan carousel). */
	public static function items_for( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return array();
		}
		$mode = self::mode( $post->ID );
		if ( 'off' === $mode || ( '' === $mode && ! GWSC_Plugin::get( 'carousel' ) ) ) {
			return array();
		}
		$html = $post->post_content;
		if ( function_exists( 'do_blocks' ) && has_blocks( $html ) ) {
			$html = do_blocks( $html );
		}
		return self::parse( $html, (int) GWSC_Plugin::get( 'carousel_min' ), 'on' === $mode );
	}

	/**
	 * Path file lokal untuk gambar poin. Gambar dari situs lain diunduh sementara.
	 *
	 * @return array{0:string,1:bool} path & apakah file sementara (harus dihapus).
	 */
	public static function local_image( $item, $fallback ) {
		$id = (int) $item['img_id'];
		if ( ! $id && $item['img'] ) {
			$url = preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+(?:\?|$))/i', '', $item['img'] );
			$url = preg_replace( '/-scaled(?=\.[a-z0-9]+(?:\?|$))/i', '', $url );
			$id  = (int) attachment_url_to_postid( $url );
			if ( ! $id ) {
				$id = (int) attachment_url_to_postid( $item['img'] );
			}
		}
		$id = GWSC_Plugin::original_id( $id );
		if ( $id ) {
			$p = get_attached_file( $id );
			if ( $p && is_readable( $p ) ) {
				return array( $p, false );
			}
		}
		if ( $item['img'] ) {
			$up  = wp_upload_dir();
			$url = preg_replace( '#^https?:#', '', $item['img'] );
			$base = preg_replace( '#^https?:#', '', $up['baseurl'] );
			if ( 0 === strpos( $url, $base ) ) {
				$p = $up['basedir'] . substr( strtok( $url, '?' ), strlen( $base ) );
				if ( is_readable( $p ) ) {
					return array( $p, false );
				}
			}
			if ( preg_match( '#^https?://#i', $item['img'] ) ) {
				if ( ! function_exists( 'download_url' ) ) {
					require_once ABSPATH . 'wp-admin/includes/file.php';
				}
				$tmp = download_url( $item['img'], 20 );
				if ( ! is_wp_error( $tmp ) ) {
					return array( $tmp, true );
				}
			}
		}
		return array( $fallback, false );
	}

	public static function overlay_path() {
		$id = (int) GWSC_Plugin::get( 'slide_overlay_id' );
		if ( $id ) {
			$p = get_attached_file( $id );
			if ( $p && is_readable( $p ) ) {
				return $p;
			}
		}
		return GWSC_DIR . GWSC_Template::overlay( 'slide' );
	}

	/** Render satu slide (GD image). */
	public static function render( $photo, $title, $kicker ) {
		return GWSC_Renderer::render_slide(
			$photo,
			self::overlay_path(),
			GWSC_Plugin::font_path(),
			GWSC_DIR . 'assets/fonts/OpenSauceSans-Medium.ttf',
			$title,
			$kicker,
			GWSC_Template::options( GWSC_Plugin::get(), 'feed' )
		);
	}

	/**
	 * Buat semua slide poin dan simpan ke uploads/gwigwi-social.
	 *
	 * @param bool $preview Simpan sebagai file preview (meta artikel tidak diubah).
	 * @return array<int,array{path:string,url:string,title:string}>|WP_Error  Kosong = bukan listicle.
	 */
	public static function build( $post_id, $preview = false ) {
		$post  = get_post( $post_id );
		$items = self::items_for( $post );
		if ( ! $preview ) {
			self::delete_files( $post_id );
		}
		if ( ! $items ) {
			return array();
		}
		$thumb_id = GWSC_Plugin::photo_id( $post );
		$fallback = $thumb_id ? get_attached_file( $thumb_id ) : '';
		$max      = max( 1, min( 9, (int) GWSC_Plugin::get( 'carousel_max' ) - 1 ) ); // IG maks 10 item (termasuk sampul)
		$items    = array_slice( $items, 0, $max );
		$kicker   = GWSC_Plugin::clean( get_the_title( $post ) );

		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'gwigwi-social';
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'gwsc_dir', 'Folder uploads/gwigwi-social tidak bisa dibuat.' );
		}
		@set_time_limit( 120 );
		$stamp  = $preview ? 'preview' : time();
		$slides = array();
		foreach ( $items as $i => $item ) {
			list( $photo, $temp ) = self::local_image( $item, $fallback );
			if ( ! $photo ) {
				return new WP_Error( 'gwsc_no_photo', 'Poin "' . $item['title'] . '" tidak punya gambar dan artikel tidak punya featured image.' );
			}
			try {
				$img = self::render( $photo, $item['title'], $kicker );
			} catch ( Exception $e ) {
				if ( $temp ) {
					wp_delete_file( $photo );
				}
				return new WP_Error( 'gwsc_slide', 'Slide poin ' . ( $i + 1 ) . ': ' . $e->getMessage() );
			}
			if ( $temp ) {
				wp_delete_file( $photo );
			}
			$name = $post_id . '-slide-' . ( $i + 1 ) . '-' . $stamp . '.jpg';
			$ok   = imagejpeg( $img, trailingslashit( $dir ) . $name, max( 60, min( 100, (int) GWSC_Plugin::get( 'jpeg_quality' ) ) ) );
			imagedestroy( $img );
			if ( ! $ok ) {
				return new WP_Error( 'gwsc_save', 'Gagal menyimpan slide.' );
			}
			$slides[] = array(
				'path'  => trailingslashit( $dir ) . $name,
				'url'   => trailingslashit( $up['baseurl'] ) . 'gwigwi-social/' . $name,
				'title' => $item['title'],
				'text'  => $item['text'],
			);
		}
		if ( ! $preview ) {
			update_post_meta( $post_id, '_gwsc_carousel', wp_slash( $slides ) );
		}
		return $slides;
	}

	public static function delete_files( $post_id ) {
		$old = get_post_meta( $post_id, '_gwsc_carousel', true );
		if ( is_array( $old ) ) {
			foreach ( $old as $s ) {
				if ( ! empty( $s['path'] ) && file_exists( $s['path'] ) ) {
					wp_delete_file( $s['path'] );
				}
			}
		}
		delete_post_meta( $post_id, '_gwsc_carousel' );
	}
}
