<?php
/**
 * Musik latar milik sendiri untuk video story (dan TikTok kalau dipilih).
 *
 * File audio diunggah ke Media Library. Diputar bergiliran acak: semua lagu terpakai dulu
 * sebelum ada yang terulang.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GWSC_Music {

	const BAG = 'gwsc_music_bag';

	/** Lagu yang filenya masih ada. @return array<int,array{path:string,name:string,url:string}> */
	public static function tracks() {
		$out = array();
		foreach ( (array) GWSC_Plugin::get( 'story_music' ) as $id ) {
			$path = get_attached_file( (int) $id );
			if ( $path && is_readable( $path ) && 0 === strpos( (string) get_post_mime_type( (int) $id ), 'audio/' ) ) {
				$out[ (int) $id ] = array( 'path' => $path, 'name' => get_the_title( (int) $id ), 'url' => (string) wp_get_attachment_url( (int) $id ) );
			}
		}
		return $out;
	}

	/** Video ini diberi musik sendiri? $for: '' = story Instagram/Facebook, 'tiktok'. */
	public static function active( $for = '' ) {
		return 'tiktok' === $for ? 'own' === GWSC_Zernio::music_mode() : (bool) GWSC_Plugin::get( 'story_music_on' );
	}

	/**
	 * Lagu berikutnya.
	 *
	 * @param bool $peek true = preview: tidak menghabiskan giliran.
	 * @return array{path:string,name:string,url:string}|null
	 */
	public static function next( $for = '', $peek = false ) {
		$tracks = self::active( $for ) ? self::tracks() : array();
		if ( ! $tracks ) {
			return null;
		}
		$s    = get_option( self::BAG, array() );
		$last = (int) ( $s['last'] ?? 0 );
		$bag  = array_values( array_intersect( array_map( 'intval', (array) ( $s['bag'] ?? array() ) ), array_keys( $tracks ) ) );
		if ( ! $bag ) {
			$bag = array_keys( $tracks );
			shuffle( $bag );
			if ( count( $bag ) > 1 && $bag[0] === $last ) {
				$bag[] = array_shift( $bag ); // putaran baru jangan mulai dengan lagu terakhir
			}
		}
		$id = $bag[0];
		if ( ! $peek ) {
			array_shift( $bag );
			$last = $id;
		}
		update_option( self::BAG, array( 'bag' => $bag, 'last' => $last ), false );
		return $tracks[ $id ];
	}

	/** Volume 0.05–1. */
	public static function volume() {
		return max( 5, min( 100, (int) GWSC_Plugin::get( 'story_music_volume' ) ) ) / 100;
	}
}
