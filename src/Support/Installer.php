<?php
/**
 * Activation and uninstall. Installing changes nothing in the database.
 *
 * @package Cokama\DatabaseCleaner
 */

namespace Cokama\DatabaseCleaner\Support;

/**
 * Activation and uninstall helpers.
 */
final class Installer {

	const OPTION_VERSION = 'cokama_dc_db_version';
	const VERSION        = '1.2.20';

	/**
	 * Run install for one site, or every site on a network activate.
	 *
	 * @param bool $network_wide Network-wide.
	 * @return void
	 */
	public static function activate( $network_wide ) {
		if ( $network_wide && is_multisite() ) {
			$sites = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $sites as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::install_site();
				restore_current_blog();
			}
			return;
		}
		self::install_site();
	}

	/**
	 * Install on a newly created site when the plugin is network-active.
	 *
	 * @param mixed $site New site.
	 * @return void
	 */
	public static function activate_new_site( $site ) {
		$id = 0;
		if ( is_object( $site ) && isset( $site->blog_id ) ) {
			$id = (int) $site->blog_id;
		}
		if ( $id < 1 ) {
			return;
		}
		switch_to_blog( $id );
		self::install_site();
		restore_current_blog();
	}

	/**
	 * Store the version option when it does not match this release.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( (string) get_option( self::OPTION_VERSION, '' ) !== self::VERSION ) {
			self::install_site();
		}
	}

	/**
	 * Remove options, transients and cron on every site, then network options.
	 *
	 * @return void
	 */
	public static function uninstall() {
		if ( is_multisite() ) {
			$sites = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $sites as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::uninstall_site();
				restore_current_blog();
			}
			self::uninstall_network();
			return;
		}
		self::uninstall_site();
	}

	/**
	 * Remove this plugin's options, transients and cron on the current site.
	 *
	 * @return void
	 */
	public static function uninstall_site() {
		global $wpdb;

		wp_clear_scheduled_hook( Scheduler::WEEKLY );
		wp_clear_scheduled_hook( Scheduler::BATCH );

		$prefix = 'cokama_dc_';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$options = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( $prefix ) . '%'
			)
		);
		if ( is_array( $options ) ) {
			foreach ( $options as $option ) {
				delete_option( $option );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$transients = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . $prefix ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
			)
		);
		if ( is_array( $transients ) ) {
			foreach ( $transients as $transient_option ) {
				if ( 0 === strpos( $transient_option, '_transient_timeout_' ) ) {
					delete_transient( substr( $transient_option, strlen( '_transient_timeout_' ) ) );
					continue;
				}
				if ( 0 === strpos( $transient_option, '_transient_' ) ) {
					delete_transient( substr( $transient_option, strlen( '_transient_' ) ) );
				}
			}
		}
	}

	/**
	 * Remove this plugin's sitemeta keys.
	 *
	 * @return void
	 */
	private static function uninstall_network() {
		global $wpdb;
		if ( ! is_multisite() ) {
			return;
		}
		$prefix = 'cokama_dc_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$site_options = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like( $prefix ) . '%'
			)
		);
		if ( is_array( $site_options ) ) {
			foreach ( $site_options as $site_option ) {
				delete_site_option( $site_option );
			}
		}
	}

	/**
	 * Store a version option only. No rows are deleted.
	 *
	 * @return void
	 */
	private static function install_site() {
		update_option( self::OPTION_VERSION, self::VERSION, false );
		Settings::defaults_if_missing();
	}
}
