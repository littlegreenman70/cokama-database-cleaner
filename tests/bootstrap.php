<?php
/**
 * PHPUnit bootstrap.
 *
 * @package Cokama\DatabaseCleaner
 */

$cokama_dc_root = dirname( __DIR__ );

require_once $cokama_dc_root . '/vendor/autoload.php';

$cokama_dc_prefixed = $cokama_dc_root . '/vendor-prefixed/autoload.php';
if ( is_readable( $cokama_dc_prefixed ) ) {
	require_once $cokama_dc_prefixed;
}

$cokama_dc_suite = getenv( 'COKAMA_DC_TESTSUITE' );
if ( ! $cokama_dc_suite ) {
	$cokama_dc_suite = 'unit';
}

if ( 'integration' === $cokama_dc_suite ) {
	$cokama_dc_wp_tests = getenv( 'WP_TESTS_DIR' );
	if ( ! $cokama_dc_wp_tests ) {
		$cokama_dc_wp_tests = $cokama_dc_root . '/tests/wordpress/wordpress-tests-lib';
	}
	if ( ! is_readable( $cokama_dc_wp_tests . '/includes/functions.php' ) ) {
		fwrite( STDERR, "WP test suite not found at {$cokama_dc_wp_tests}. Run bin/install-wp-tests.sh first.\n" );
		exit( 1 );
	}
	require_once $cokama_dc_wp_tests . '/includes/functions.php';

	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $cokama_dc_root ) {
			$plugin = $cokama_dc_root . '/cokama-database-cleaner.php';
			if ( is_readable( $plugin ) ) {
				require $plugin;
				add_action(
					'init',
					static function () {
						\Cokama\DatabaseCleaner\Plugin::instance()->boot();
					},
					5
				);
			}
		}
	);

	require_once $cokama_dc_wp_tests . '/includes/bootstrap.php';
}
