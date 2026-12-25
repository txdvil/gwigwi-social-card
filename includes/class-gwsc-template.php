<?php
/**
 * Template desain per website: overlay bawaan + gaya teks.
 *
 * Menambah template: taruh overlay.png, overlay-slide.png (1080x1350) dan overlay-story.png (1080x1920)
 * di assets/<nama>/, lalu tambahkan entri di all().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GWSC_Template {

	/** @return array<string,array> */
	public static function all() {
		$t = array(
			'gwigwi'    => array(
				'label' => 'GwiGwi (rata kiri, label News Updates)',
				'dir'   => '',
				'host'  => 'gwigwi',
				'cta'   => true, // overlay punya tombol yang teksnya diganti untuk Pinterest
			),
			'ryokotomo' => array(
				'label' => 'Ryokotomo (rata tengah, judul kotak merah + ringkasan)',
				'dir'   => 'ryokotomo/',
				'host'  => 'ryokotomo',
				'cta'   => false,
			) + self::label_style( '#de192a' ),
			'todaykpop' => array(
				'label' => 'TodayKpop (rata tengah, judul kotak biru + ringkasan)',
				'dir'   => 'todaykpop/',
				'host'  => 'todaykpop',
				'cta'   => false,
			) + self::label_style( '#1d69b2' ),
		);
		return (array) apply_filters( 'gwsc_templates', $t );
	}

	/** Gaya rata tengah dengan judul berkotak warna. Nilai ini menggantikan pengaturan posisi/ukuran teks. */
	private static function label_style( $color ) {
		return array(
			'feed'  => array(
				'style'         => 'label',
				'label_bg'      => $color,
				'label_size'    => 38,
				'label_min'     => 29,
				'label_lines'   => 3,
				'label_track'   => 3.4,
				'summary_size'  => 21,
				'summary_track' => 1.4,
				'summary_lines' => 2,
				'max_width'     => 850,
				'text_bottom'   => 1196,
				'zone_top'      => 196,
			),
			'story' => array(
				'style'              => 'label',
				'label_bg'           => $color,
				'label_size'         => 42,
				'label_min'          => 32,
				'label_lines'        => 4,
				'label_track'        => 3.4,
				'story_summary_size' => 26,
				'summary_track'      => 1.2,
				'max_width'          => 880,
				'story_title_y'      => 1300,
				'story_text_bottom'  => 1750,
				'story_zone_top'     => 292,
				'story_zone_bottom'  => 1240,
			),
		);
	}

	/** Template yang dipakai; belum dipilih = ditebak dari domain. */
	public static function current() {
		$all = self::all();
		$id  = (string) GWSC_Plugin::get( 'template' );
		if ( isset( $all[ $id ] ) ) {
			return $id;
		}
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( $all as $k => $t ) {
			if ( ! empty( $t['host'] ) && false !== stripos( $host, $t['host'] ) ) {
				return $k;
			}
		}
		return 'gwigwi';
	}

	private static function data() {
		return self::all()[ self::current() ];
	}

	/** Template ini dibuat untuk website yang sedang dibuka? */
	public static function matches_site() {
		$t = self::data();
		return empty( $t['host'] ) || false !== stripos( (string) wp_parse_url( home_url(), PHP_URL_HOST ), $t['host'] );
	}

	public static function has_cta() {
		return ! empty( self::data()['cta'] );
	}

	/** Path relatif overlay bawaan. $kind: feed | slide | story. */
	public static function overlay( $kind ) {
		$f = array( 'feed' => 'overlay.png', 'slide' => 'overlay-slide.png', 'story' => 'overlay-story.png' );
		return 'assets/' . self::data()['dir'] . $f[ $kind ];
	}

	/** Pengaturan + nilai khusus template. $kind: feed | story. */
	public static function options( array $s, $kind ) {
		$t = self::data();
		return array_merge( $s, isset( $t[ $kind ] ) ? $t[ $kind ] : array() );
	}

	public static function fixed_text() {
		return isset( self::data()['feed'] );
	}
}
