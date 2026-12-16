<?php
/**
 * Plugin Name:       Cokama Database Cleaner
 * Plugin URI:        https://cokama.com/plugins/database-cleaner/
 * Description:       Finds database clutter, shows a preview, and deletes only what you tick after you confirm a backup.
 * Version:           1.2.22
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            iWorks Ireland
 * Author URI:        https://cokama.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cokama-database-cleaner
 * Domain Path:       /languages
 *
 * @package Cokama\DatabaseCleaner
 */

defined( 'ABSPATH' ) || exit;

define( 'COKAMA_DC_VERSION', '1.2.22' );
define( 'COKAMA_DC_FILE', __FILE__ );
define( 'COKAMA_DC_PATH', plugin_dir_path( __FILE__ ) );
define( 'COKAMA_DC_URL', plugin_dir_url( __FILE__ ) );
define( 'COKAMA_DC_MIN_PHP', '7.4' );
define( 'COKAMA_DC_MIN_WP', '6.5' );

/**
 * Admin notice when requirements are not met.
 *
 * @param string $message Notice text.
 * @return void
 */
function cokama_dc_requirements_notice( $message ) {
	add_action(
		'admin_notices',
		static function () use ( $message ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
		}
	);
}

if ( version_compare( PHP_VERSION, COKAMA_DC_MIN_PHP, '<' ) ) {
	cokama_dc_requirements_notice(
		sprintf(
			/* translators: 1: required PHP version, 2: current PHP version */
			__( 'Cokama Database Cleaner requires PHP %1$s or higher. This site is running PHP %2$s.', 'cokama-database-cleaner' ),
			COKAMA_DC_MIN_PHP,
			PHP_VERSION
		)
	);
	return;
}

global $wp_version;
if ( isset( $wp_version ) && version_compare( $wp_version, COKAMA_DC_MIN_WP, '<' ) ) {
	cokama_dc_requirements_notice(
		sprintf(
			/* translators: 1: required WordPress version, 2: current WordPress version */
			__( 'Cokama Database Cleaner requires WordPress %1$s or higher. This site is running WordPress %2$s.', 'cokama-database-cleaner' ),
			COKAMA_DC_MIN_WP,
			$wp_version
		)
	);
	return;
}

$cokama_dc_prefixed = COKAMA_DC_PATH . 'vendor-prefixed/autoload.php';
if ( ! is_readable( $cokama_dc_prefixed ) ) {
	cokama_dc_requirements_notice(
		__( 'Cokama Database Cleaner is missing its vendor-prefixed library. Run composer install, or install the release zip from cokama.com.', 'cokama-database-cleaner' )
	);
	return;
}
require_once $cokama_dc_prefixed;

$cokama_dc_autoload = COKAMA_DC_PATH . 'vendor/autoload.php';
if ( is_readable( $cokama_dc_autoload ) ) {
	require_once $cokama_dc_autoload;
} else {
	spl_autoload_register(
		static function ( $class_name ) {
			$prefix = 'Cokama\\DatabaseCleaner\\';
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				return;
			}
			$relative = substr( $class_name, strlen( $prefix ) );
			$file     = COKAMA_DC_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( '\Cokama\DatabaseCleaner\Vendor\Cokama\Core\Core' ) ) {
			cokama_dc_requirements_notice(
				__( 'Cokama Database Cleaner could not load its shared tools library.', 'cokama-database-cleaner' )
			);
			return;
		}
		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! wp_doing_ajax() ) {
			return;
		}
		add_action(
			'init',
			static function () {
				\Cokama\DatabaseCleaner\Plugin::instance()->boot();
			},
			5
		);
	},
	5
);

register_activation_hook(
	__FILE__,
	static function ( $network_wide ) {
		require_once COKAMA_DC_PATH . 'vendor-prefixed/autoload.php';
		$cokama_dc_autoload = COKAMA_DC_PATH . 'vendor/autoload.php';
		if ( is_readable( $cokama_dc_autoload ) ) {
			require_once $cokama_dc_autoload;
		}
		\Cokama\DatabaseCleaner\Support\Installer::activate( (bool) $network_wide );
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		if ( class_exists( '\Cokama\DatabaseCleaner\Support\Scheduler' ) ) {
			\Cokama\DatabaseCleaner\Support\Scheduler::clear_all();
		} else {
			wp_clear_scheduled_hook( 'cokama_dc_weekly' );
			wp_clear_scheduled_hook( 'cokama_dc_cron_batch' );
		}
	}
);

add_action(
	'wp_initialize_site',
	static function ( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active_for_network( plugin_basename( COKAMA_DC_FILE ) ) ) {
			\Cokama\DatabaseCleaner\Support\Installer::activate_new_site( $site );
		}
	}
);
