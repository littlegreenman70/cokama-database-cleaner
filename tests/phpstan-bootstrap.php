<?php
/**
 * PHPStan bootstrap stubs.
 *
 * @package IWorksIE\DatabaseCleaner
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}
if ( ! defined( 'IWIEDC_VERSION' ) ) {
	define( 'IWIEDC_VERSION', '1.2.19' );
}
if ( ! defined( 'IWIEDC_FILE' ) ) {
	define( 'IWIEDC_FILE', '/tmp/iworksie-database-cleaner/iworksie-database-cleaner.php' );
}
if ( ! defined( 'IWIEDC_PATH' ) ) {
	define( 'IWIEDC_PATH', '/tmp/iworksie-database-cleaner/' );
}
if ( ! defined( 'IWIEDC_URL' ) ) {
	define( 'IWIEDC_URL', 'https://example.com/wp-content/plugins/iworksie-database-cleaner/' );
}
if ( ! defined( 'IWIEDC_MIN_PHP' ) ) {
	define( 'IWIEDC_MIN_PHP', '7.4' );
}
if ( ! defined( 'IWIEDC_MIN_WP' ) ) {
	define( 'IWIEDC_MIN_WP', '6.5' );
}

if ( ! class_exists( '\IWorksIE\DatabaseCleaner\Vendor\IWorksIE\Core\Core' ) && is_readable( dirname( __DIR__ ) . '/vendor-prefixed/autoload.php' ) ) {
	require_once dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';
}
