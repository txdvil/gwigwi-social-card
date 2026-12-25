<?php
/**
 * Plugin Name:       GwiGwi Social Card
 * Description:       Saat artikel terbit, otomatis membuat gambar post (1080×1350), carousel listicle, dan story video 9:16 dari template tiap website, lalu mempostingnya ke Instagram, Threads, Facebook Page (Postiz atau n8n) serta TikTok & Pinterest (Zernio).
 * Version:           1.19.0
 * Author:            GwiGwi
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * License:           GPLv2 or later
 * Text Domain:       gwigwi-social-card
 * Update URI:        https://github.com/txdvil/gwigwi-social-card
 * Plugin URI:        https://github.com/txdvil/gwigwi-social-card
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GWSC_VERSION', '1.19.0' );
define( 'GWSC_FILE', __FILE__ );
define( 'GWSC_DIR', plugin_dir_path( __FILE__ ) );
define( 'GWSC_URL', plugin_dir_url( __FILE__ ) );

require_once GWSC_DIR . 'includes/class-gwsc-renderer.php';
require_once GWSC_DIR . 'includes/class-gwsc-story.php';
require_once GWSC_DIR . 'includes/class-gwsc-carousel.php';
require_once GWSC_DIR . 'includes/class-gwsc-plugin.php';
require_once GWSC_DIR . 'includes/class-gwsc-template.php';
require_once GWSC_DIR . 'includes/class-gwsc-zernio.php';
require_once GWSC_DIR . 'includes/class-gwsc-postiz.php';
require_once GWSC_DIR . 'includes/class-gwsc-background.php';
require_once GWSC_DIR . 'includes/class-gwsc-log.php';
require_once GWSC_DIR . 'includes/class-gwsc-music.php';
require_once GWSC_DIR . 'includes/class-gwsc-admin.php';
require_once GWSC_DIR . 'includes/class-gwsc-updater.php';

register_activation_hook( __FILE__, array( 'GWSC_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'GWSC_Plugin', 'deactivate' ) );

GWSC_Plugin::init();
GWSC_Zernio::init();
GWSC_Postiz::init();
GWSC_Background::init();
if ( is_admin() ) {
	GWSC_Admin::init();
	GWSC_Log::init();
}
GWSC_Updater::init();
