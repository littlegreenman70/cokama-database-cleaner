<?php
/**
 * Uninstall cleanup for iWorks.ie Database Cleaner.
 *
 * @package IWorksIE\DatabaseCleaner
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

wp_clear_scheduled_hook( 'iwiedc_weekly' );
wp_clear_scheduled_hook( 'iwiedc_cron_batch' );

$iwiedc_prefix = 'iwiedc_';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$iwiedc_options = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( $iwiedc_prefix ) . '%'
	)
);

if ( is_array( $iwiedc_options ) ) {
	foreach ( $iwiedc_options as $iwiedc_option ) {
		delete_option( $iwiedc_option );
	}
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$iwiedc_transients = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_' . $iwiedc_prefix ) . '%',
		$wpdb->esc_like( '_transient_timeout_' . $iwiedc_prefix ) . '%'
	)
);

if ( is_array( $iwiedc_transients ) ) {
	foreach ( $iwiedc_transients as $iwiedc_transient_option ) {
		if ( 0 === strpos( $iwiedc_transient_option, '_transient_timeout_' ) ) {
			$iwiedc_key = substr( $iwiedc_transient_option, strlen( '_transient_timeout_' ) );
			delete_transient( $iwiedc_key );
			continue;
		}
		if ( 0 === strpos( $iwiedc_transient_option, '_transient_' ) ) {
			$iwiedc_key = substr( $iwiedc_transient_option, strlen( '_transient_' ) );
			delete_transient( $iwiedc_key );
		}
	}
}

if ( is_multisite() ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$iwiedc_site_options = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( $iwiedc_prefix ) . '%'
		)
	);
	if ( is_array( $iwiedc_site_options ) ) {
		foreach ( $iwiedc_site_options as $iwiedc_site_option ) {
			delete_site_option( $iwiedc_site_option );
		}
	}
}
