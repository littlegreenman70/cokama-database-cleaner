<?php
/**
 * Activation (per site on network activate). Installing changes nothing in the database.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Support;

/**
 * Activation hooks.
 */
final class Installer {

	const OPTION_VERSION = 'iwiedc_db_version';
	const VERSION        = '1';

	/**
	 * @param bool $network_wide Network-wide.
	 * @return void
	 */
	public static function activate( $network_wide ) {
		if ( $network_wide && is_multisite() ) {
			$sites = get_sites(
				array(
					'fields' => 'ids',
					'number' => 500,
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
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( (string) get_option( self::OPTION_VERSION, '' ) !== self::VERSION ) {
			self::install_site();
		}
	}

	/**
	 * Stores a version option only. No rows are deleted.
	 *
	 * @return void
	 */
	private static function install_site() {
		update_option( self::OPTION_VERSION, self::VERSION, false );
		Settings::defaults_if_missing();
	}
}
