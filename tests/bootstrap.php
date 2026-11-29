<?php
/**
 * PHPUnit bootstrap.
 *
 * @package IWorksIE\DatabaseCleaner
 */

$iwiedc_root = dirname( __DIR__ );

require_once $iwiedc_root . '/vendor/autoload.php';

$iwiedc_prefixed = $iwiedc_root . '/vendor-prefixed/autoload.php';
if ( is_readable( $iwiedc_prefixed ) ) {
	require_once $iwiedc_prefixed;
}

$iwiedc_suite = getenv( 'IWIEDC_TESTSUITE' );
if ( ! $iwiedc_suite ) {
	$iwiedc_suite = 'unit';
}

if ( 'integration' === $iwiedc_suite ) {
	$iwiedc_wp_tests = getenv( 'WP_TESTS_DIR' );
	if ( ! $iwiedc_wp_tests ) {
		$iwiedc_wp_tests = $iwiedc_root . '/tests/wordpress/wordpress-tests-lib';
	}
	if ( ! is_readable( $iwiedc_wp_tests . '/includes/functions.php' ) ) {
		fwrite( STDERR, "WP test suite not found at {$iwiedc_wp_tests}. Run bin/install-wp-tests.sh first.\n" );
		exit( 1 );
	}
	require_once $iwiedc_wp_tests . '/includes/functions.php';

	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $iwiedc_root ) {
			$plugin = $iwiedc_root . '/iworksie-database-cleaner.php';
			if ( is_readable( $plugin ) ) {
				require $plugin;
				add_action(
					'init',
					static function () {
						\IWorksIE\DatabaseCleaner\Plugin::instance()->boot();
					},
					5
				);
			}
		}
	);

	require_once $iwiedc_wp_tests . '/includes/bootstrap.php';
}
