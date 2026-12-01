<?php
/**
 * Uninstall cleanup for Cokama Database Cleaner.
 *
 * @package Cokama\DatabaseCleaner
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$cokama_dc_prefixed = __DIR__ . '/vendor-prefixed/autoload.php';
if ( is_readable( $cokama_dc_prefixed ) ) {
	require_once $cokama_dc_prefixed;
}

$cokama_dc_autoload = __DIR__ . '/vendor/autoload.php';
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
			$file     = __DIR__ . '/src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

if ( class_exists( '\Cokama\DatabaseCleaner\Support\Installer' ) ) {
	\Cokama\DatabaseCleaner\Support\Installer::uninstall();
}
