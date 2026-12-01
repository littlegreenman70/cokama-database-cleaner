<?php
/**
 * PHPStan bootstrap stubs.
 *
 * @package Cokama\DatabaseCleaner
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}
if ( ! defined( 'COKAMA_DC_VERSION' ) ) {
	define( 'COKAMA_DC_VERSION', '1.2.20' );
}
if ( ! defined( 'COKAMA_DC_FILE' ) ) {
	define( 'COKAMA_DC_FILE', '/tmp/cokama-database-cleaner/cokama-database-cleaner.php' );
}
if ( ! defined( 'COKAMA_DC_PATH' ) ) {
	define( 'COKAMA_DC_PATH', '/tmp/cokama-database-cleaner/' );
}
if ( ! defined( 'COKAMA_DC_URL' ) ) {
	define( 'COKAMA_DC_URL', 'https://example.com/wp-content/plugins/cokama-database-cleaner/' );
}
if ( ! defined( 'COKAMA_DC_MIN_PHP' ) ) {
	define( 'COKAMA_DC_MIN_PHP', '7.4' );
}
if ( ! defined( 'COKAMA_DC_MIN_WP' ) ) {
	define( 'COKAMA_DC_MIN_WP', '6.5' );
}

if ( ! class_exists( '\Cokama\DatabaseCleaner\Vendor\Cokama\Core\Core' ) && is_readable( dirname( __DIR__ ) . '/vendor-prefixed/autoload.php' ) ) {
	require_once dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';
}
