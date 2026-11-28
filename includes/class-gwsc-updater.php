<?php
/**
 * Update otomatis dari GitHub Releases (atau file JSON sendiri sebagai alternatif).
 * WordPress mengecek rilis terbaru, lalu menampilkan notifikasi "Update now"
 * di halaman Plugins / Dashboard → Updates seperti plugin biasa.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GWSC_Updater {

	const SLUG         = 'gwigwi-social-card';
	const CACHE_KEY    = 'gwsc_update_info';
	const DEFAULT_REPO = 'txdvil/gwigwi-social-card';
	const ASSET        = 'gwigwi-social-card.zip';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'flush' ), 10, 2 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'admin_post_gwsc_check_update', array( __CLASS__, 'check_now' ) );
		add_filter( 'http_request_args', array( __CLASS__, 'auth_download' ), 10, 2 );
	}

	private static function basename() {
		return plugin_basename( GWSC_FILE );
	}

	public static function repo() {
		$r = trim( (string) GWSC_Plugin::get( 'update_repo' ) );
		return $r ? $r : self::DEFAULT_REPO;
	}

	private static $token_rejected = false;

	private static function token() {
		if ( self::$token_rejected ) {
			return '';
		}
		$t = trim( (string) GWSC_Plugin::get( 'update_token' ) );
		return preg_match( '/^(ghp_|github_pat_|gho_|ghs_)[A-Za-z0-9_]+$/', $t ) ? $t : '';
	}

	/** Sumber yang dipakai, untuk ditampilkan di pengaturan. */
	public static function source_label() {
		$json = trim( (string) GWSC_Plugin::get( 'update_url' ) );
		return $json ? $json : 'github.com/' . self::repo() . ' (Releases)';
	}

	/** Penyebab gagal terakhir (untuk ditampilkan ke admin). */
	private static $errors = array();

	private static $last_http = 0;

	private static function fail( $where, $res ) {
		self::$last_http = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( is_wp_error( $res ) ) {
			self::$errors[] = $where . ': ' . $res->get_error_message();
		} else {
			$code = wp_remote_retrieve_response_code( $res );
			$msg  = $where . ': HTTP ' . $code;
			if ( 403 === $code || 429 === $code ) {
				$msg .= ' (batas akses API GitHub per IP server tercapai)';
			} elseif ( 404 === $code ) {
				$msg .= ' (repo/rilis tidak ditemukan atau repo private tanpa token)';
			}
			self::$errors[] = $msg;
		}
		return null;
	}

	public static function last_error() {
		$e = get_transient( 'gwsc_update_error' );
		return $e ? $e : '';
	}

	/** Ambil info rilis terbaru (cache 6 jam). */
	public static function info( $force = false ) {
		if ( ! $force ) {
			$c = get_transient( self::CACHE_KEY );
			if ( false !== $c ) {
				return $c ? $c : null;
			}
		}
		self::$errors = array();
		$json = trim( (string) GWSC_Plugin::get( 'update_url' ) );
		if ( $json ) {
			$data = self::from_json( $json );
		} else {
			$data = self::from_github();
			if ( ! $data && self::token() && self::$token_rejected === false && self::$last_http === 401 ) {
				self::$token_rejected = true; // token ditolak: coba lagi tanpa token
				self::$errors[]       = 'token GitHub ditolak (401), dicoba tanpa token';
				$data                 = self::from_github();
			}
			if ( ! $data && ! self::token() ) {
				$data = self::from_raw(); // cadangan tanpa API (repo public)
			}
		}
		if ( $data ) {
			delete_transient( 'gwsc_update_error' );
		} else {
			set_transient( 'gwsc_update_error', implode( ' | ', self::$errors ), DAY_IN_SECONDS );
		}
		set_transient( self::CACHE_KEY, $data ? $data : 0, $data ? 6 * HOUR_IN_SECONDS : 30 * MINUTE_IN_SECONDS );
		return $data;
	}

	private static function from_json( $url ) {
		$res = wp_remote_get( add_query_arg( 'v', GWSC_VERSION, $url ), array( 'timeout' => 15 ) );
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return self::fail( 'JSON', $res );
		}
		$j = json_decode( wp_remote_retrieve_body( $res ), true );
		return ( is_array( $j ) && ! empty( $j['version'] ) && ! empty( $j['download_url'] ) ) ? $j : null;
	}

	private static function from_github() {
		$headers = array(
			'Accept'     => 'application/vnd.github+json',
			'User-Agent' => 'GwiGwi-Social-Card/' . GWSC_VERSION,
		);
		if ( self::token() ) {
			$headers['Authorization'] = 'Bearer ' . self::token();
		}
		$res = wp_remote_get( 'https://api.github.com/repos/' . self::repo() . '/releases/latest', array( 'timeout' => 15, 'headers' => $headers ) );
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return self::fail( 'API GitHub', $res );
		}
		$r = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $r ) || empty( $r['tag_name'] ) ) {
			return null;
		}
		$zip = '';
		foreach ( (array) ( $r['assets'] ?? array() ) as $a ) {
			if ( isset( $a['name'] ) && self::ASSET === $a['name'] ) {
				// Repo private: unduh lewat API (butuh token); public: link langsung.
				$zip = self::token() ? $a['url'] : $a['browser_download_url'];
				break;
			}
		}
		if ( ! $zip ) {
			self::$errors[] = 'API GitHub: rilis ' . $r['tag_name'] . ' belum berisi ' . self::ASSET;
			return null;
		}
		return array(
			'version'      => ltrim( $r['tag_name'], 'vV' ),
			'download_url' => $zip,
			'homepage'     => $r['html_url'] ?? 'https://github.com/' . self::repo(),
			'last_updated' => $r['published_at'] ?? '',
			'requires'     => '5.8',
			'requires_php' => '7.4',
			'sections'     => array(
				'description' => 'Membuat gambar & story video dari artikel lalu mengirimnya ke n8n untuk diposting ke Instagram, Facebook Page, Threads & Pinterest.',
				'changelog'   => self::md_to_html( (string) ( $r['body'] ?? '' ) ),
			),
		);
	}

	/** Cadangan: baca versi dari file plugin di branch main, zip dari halaman Release. */
	private static function from_raw() {
		$base = 'https://raw.githubusercontent.com/' . self::repo() . '/main/';
		$res  = wp_remote_get( $base . 'gwigwi-social-card.php?t=' . time(), array( 'timeout' => 15 ) );
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return self::fail( 'raw.githubusercontent.com', $res );
		}
		if ( ! preg_match( '/^\s*\*\s*Version:\s*([0-9.]+)/m', wp_remote_retrieve_body( $res ), $m ) ) {
			self::$errors[] = 'raw: versi tidak terbaca';
			return null;
		}
		$ver       = $m[1];
		$changelog = '';
		$cl        = wp_remote_get( $base . 'CHANGELOG.md?t=' . time(), array( 'timeout' => 10 ) );
		if ( ! is_wp_error( $cl ) && 200 === wp_remote_retrieve_response_code( $cl ) ) {
			$changelog = self::md_to_html( wp_remote_retrieve_body( $cl ) );
		}
		return array(
			'version'      => $ver,
			'download_url' => 'https://github.com/' . self::repo() . '/releases/download/v' . $ver . '/' . self::ASSET,
			'homepage'     => 'https://github.com/' . self::repo() . '/releases',
			'requires'     => '5.8',
			'requires_php' => '7.4',
			'sections'     => array( 'changelog' => $changelog ),
		);
	}

	/** Markdown sederhana → HTML untuk popup "View details". */
	private static function md_to_html( $md ) {
		$out  = '';
		$list = false;
		foreach ( preg_split( '/\r?\n/', esc_html( $md ) ) as $line ) {
			$t = trim( $line );
			if ( preg_match( '/^[-*]\s+(.*)$/', $t, $m ) ) {
				$out .= ( $list ? '' : '<ul>' ) . '<li>' . $m[1] . '</li>';
				$list = true;
				continue;
			}
			if ( $list ) {
				$out .= '</ul>';
				$list = false;
			}
			if ( preg_match( '/^#{1,6}\s+(.*)$/', $t, $m ) ) {
				$out .= '<h4>' . $m[1] . '</h4>';
			} elseif ( '' !== $t ) {
				$out .= '<p>' . $t . '</p>';
			}
		}
		$out .= $list ? '</ul>' : '';
		return preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $out );
	}

	/** Repo private: tambahkan token saat WordPress mengunduh zip dari API GitHub. */
	public static function auth_download( $args, $url ) {
		if ( self::token() && 0 === strpos( $url, 'https://api.github.com/repos/' . self::repo() . '/releases/assets/' ) ) {
			$args['headers']                  = isset( $args['headers'] ) ? (array) $args['headers'] : array();
			$args['headers']['Authorization'] = 'Bearer ' . self::token();
			$args['headers']['Accept']        = 'application/octet-stream';
		}
		return $args;
	}

	public static function inject( $transient ) {
		if ( ! is_object( $transient ) ) {
			$transient = new stdClass();
		}
		$info = self::info();
		if ( ! $info ) {
			return $transient;
		}
		$item = (object) array(
			'id'           => 'github.com/' . self::repo(),
			'slug'         => self::SLUG,
			'plugin'       => self::basename(),
			'new_version'  => $info['version'],
			'url'          => $info['homepage'] ?? '',
			'package'      => $info['download_url'],
			'requires'     => $info['requires'] ?? '',
			'tested'       => $info['tested'] ?? '',
			'requires_php' => $info['requires_php'] ?? '',
			'icons'        => array(),
		);
		if ( version_compare( $info['version'], GWSC_VERSION, '>' ) ) {
			$transient->response[ self::basename() ] = $item;
			unset( $transient->no_update[ self::basename() ] );
		} else {
			// Masuk "no_update" agar tombol "Enable auto-updates" tetap muncul.
			$transient->no_update[ self::basename() ] = $item;
		}
		return $transient;
	}

	/** Isi popup "View details". */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$info = self::info();
		if ( ! $info ) {
			return $result;
		}
		return (object) array(
			'name'          => 'GwiGwi Social Card',
			'slug'          => self::SLUG,
			'version'       => $info['version'],
			'author'        => '<a href="https://www.gwigwi.com">GwiGwi</a>',
			'homepage'      => $info['homepage'] ?? '',
			'requires'      => $info['requires'] ?? '',
			'tested'        => $info['tested'] ?? '',
			'requires_php'  => $info['requires_php'] ?? '',
			'last_updated'  => $info['last_updated'] ?? '',
			'download_link' => $info['download_url'],
			'sections'      => (array) ( $info['sections'] ?? array( 'changelog' => '' ) ),
		);
	}

	public static function flush( $upgrader = null, $opts = array() ) {
		delete_transient( self::CACHE_KEY );
	}

	public static function row_meta( $links, $file ) {
		if ( self::basename() === $file && current_user_can( 'update_plugins' ) ) {
			$links[] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gwsc_check_update' ), 'gwsc_check_update' ) ) . '">Cek update sekarang</a>';
		}
		return $links;
	}

	public static function check_now() {
		check_admin_referer( 'gwsc_check_update' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		$info = self::info( true );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		if ( ! $info ) {
			$msg = '❌ Info rilis tidak bisa dibaca dari ' . self::source_label() . '. Penyebab: ' . ( self::last_error() ? self::last_error() : 'tidak diketahui' );
		} elseif ( version_compare( $info['version'], GWSC_VERSION, '>' ) ) {
			$msg = '🔔 Versi baru ' . $info['version'] . ' tersedia. Klik "update now" di bawah.';
		} else {
			$msg = '✅ Sudah versi terbaru (' . GWSC_VERSION . ').';
		}
		wp_safe_redirect( add_query_arg( 'gwsc_msg', rawurlencode( $msg ), admin_url( 'plugins.php' ) ) );
		exit;
	}
}
