<?php
/**
 * Plugin Name:       ZooZ – product video ads for WooCommerce
 * Plugin URI:        https://zooz.cz/help/woocommerce
 * Description:       Adds a "Create video" button to a WooCommerce product. One click sends that product to ZooZ, which makes a short video ad from its photos and description.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.9
 * WC tested up to:   11.4
 * Author:            ZooZ
 * Author URI:        https://zooz.cz
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zooz-video
 *
 * @package Zooz_Video
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ZOOZ_VIDEO_VERSION', '1.0.0' );
define( 'ZOOZ_VIDEO_FILE', __FILE__ );

if ( ! defined( 'ZOOZ_VIDEO_ENDPOINT' ) ) {
	// Can be overridden in wp-config.php to test against a development server.
	define( 'ZOOZ_VIDEO_ENDPOINT', 'https://zooz.cz/api/integrations/woocommerce/handoff' );
}

// Declare compatibility with High-Performance Order Storage (the plugin touches no orders).
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ZOOZ_VIDEO_FILE, true );
		}
	}
);

/**
 * Whether WooCommerce is active.
 *
 * @return bool
 */
function zooz_video_woocommerce_active() {
	return class_exists( 'WooCommerce' );
}

/**
 * Admin notice shown instead of the plugin when WooCommerce is missing.
 */
function zooz_video_missing_woocommerce_notice() {
	echo '<div class="notice notice-error"><p>' . esc_html__( 'ZooZ product video ads needs WooCommerce. Install and activate WooCommerce to use it.', 'zooz-video' ) . '</p></div>';
}

/**
 * Load the plugin once all plugins are loaded.
 */
function zooz_video_boot() {
	if ( ! zooz_video_woocommerce_active() ) {
		add_action( 'admin_notices', 'zooz_video_missing_woocommerce_notice' );
		return;
	}

	require_once __DIR__ . '/includes/class-zooz-video-payload.php';
	require_once __DIR__ . '/includes/class-zooz-video-admin.php';
	Zooz_Video_Admin::init();
}
add_action( 'plugins_loaded', 'zooz_video_boot' );
