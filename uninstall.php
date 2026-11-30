<?php
/**
 * Uninstall cleanup for iWorks.ie Database Cleaner.
 *
 * @package IWorksIE\DatabaseCleaner
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$iwiedc_prefixed = __DIR__ . '/vendor-prefixed/autoload.php';
if ( is_readable( $iwiedc_prefixed ) ) {
	require_once $iwiedc_prefixed;
}

$iwiedc_autoload = __DIR__ . '/vendor/autoload.php';
if ( is_readable( $iwiedc_autoload ) ) {
	require_once $iwiedc_autoload;
} else {
	spl_autoload_register(
		static function ( $class_name ) {
			$prefix = 'IWorksIE\\DatabaseCleaner\\';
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

if ( class_exists( '\IWorksIE\DatabaseCleaner\Support\Installer' ) ) {
	\IWorksIE\DatabaseCleaner\Support\Installer::uninstall();
}
