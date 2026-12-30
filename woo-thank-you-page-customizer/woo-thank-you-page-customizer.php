<?php
/**
 * Plugin Name: Thanko Thank You Page Customizer for WooCommerce
 * Plugin URI: https://villatheme.com/extensions/woo-thank-you-page-customizer
 * Description: Craft a stunning thank you page effortlessly with our user-friendly customization tools, offer coupons to customers after purchase.
 * Version: 1.2.9
 * Author: VillaTheme
 * Author URI: https://villatheme.com
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: woo-thank-you-page-customizer
 * Domain Path: /languages
 * Copyright 2018-2026 VillaTheme.com. All rights reserved.
 * Tested up to: 7.2
 * WC requires at least: 7.0
 * WC tested up to: 11.4.1
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 **/
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WTYPC_VERSION', '1.2.9' );
if ( ! defined( 'VI_WOO_THANK_YOU_PAGE_VERSION' ) ) {
	define( 'VI_WOO_THANK_YOU_PAGE_VERSION', WTYPC_VERSION ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
}
/**
 * Detect plugin. For use on Front End only.
 */
if ( ! function_exists( 'is_plugin_active' ) ) {
	include_once ABSPATH . 'wp-admin/includes/plugin.php';
}

/**
 * Class WTYPC_Plugin
 */
class WTYPC_Plugin {
	public function __construct() {
		//compatible with 'High-Performance order storage (COT)'
		add_action( 'before_woocommerce_init', array( $this, 'before_woocommerce_init' ) );
		if ( is_plugin_active( 'woocommerce-thank-you-page-customizer/woocommerce-thank-you-page-customizer.php' ) ) {
			return;
		}
		if ( is_plugin_active( 'thanko-thank-you-page-customizer/thanko-thank-you-page-customizer.php' ) ) {
			return;
		}
		if ( is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
			$wtypc_init_file = WP_PLUGIN_DIR . DIRECTORY_SEPARATOR . 'woo-thank-you-page-customizer' . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'define.php';
			require_once $wtypc_init_file;
		}
		add_action( 'plugins_loaded', function () {
			if ( ! class_exists( 'VillaTheme_Require_Environment' ) ) {
				include_once WP_PLUGIN_DIR . DIRECTORY_SEPARATOR . "woo-thank-you-page-customizer" . DIRECTORY_SEPARATOR . "includes" . DIRECTORY_SEPARATOR . 'support.php';
			}

			$environment = new \VillaTheme_Require_Environment( [
					'plugin_name'     => 'Thanko Thank You Page Customizer for WooCommerce',
					'php_version'     => '7.4',
					'wp_version'      => '5.2',
					'require_plugins' => [
						[
							'slug' => 'woocommerce',
							'name' => 'WooCommerce',
							'defined_version' => 'WC_VERSION',
							'version' => '7.0'
						],
					]
				]
			);

			if ( $environment->has_error() ) {
				return;
			}
		} );
	}

	public function before_woocommerce_init() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
//			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}

}

new WTYPC_Plugin();
if ( ! class_exists( 'WOO_THANK_YOU_PAGE_CUSTOMIZER', false ) ) {
	class_alias( 'WTYPC_Plugin', 'WOO_THANK_YOU_PAGE_CUSTOMIZER' );
}