<?php
/**
 * Plugin bootstrap.
 *
 * @package Cokama\DatabaseCleaner
 */

namespace Cokama\DatabaseCleaner;

use Cokama\DatabaseCleaner\Admin\Ajax;
use Cokama\DatabaseCleaner\Admin\Screens;
use Cokama\DatabaseCleaner\Support\Categories;
use Cokama\DatabaseCleaner\Support\Installer;
use Cokama\DatabaseCleaner\Support\Scheduler;
use Cokama\DatabaseCleaner\Vendor\Cokama\Core\Core;

/**
 * Singleton plugin entry.
 */
final class Plugin {

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Shared tools core.
	 *
	 * @var Core|null
	 */
	private $core = null;

	/**
	 * Return the shared instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Return the shared tools core.
	 *
	 * @return Core|null
	 */
	public function core() {
		return $this->core;
	}

	/**
	 * Boot admin screens, AJAX and the weekly schedule.
	 *
	 * @return void
	 */
	public function boot() {
		if ( null !== $this->core ) {
			return;
		}

		Installer::maybe_upgrade();
		Scheduler::hooks();

		$this->core = Core::boot(
			array(
				'plugin_file'   => COKAMA_DC_FILE,
				'slug'          => 'cokama-database-cleaner',
				'prefix'        => 'cokama_dc',
				'name'          => __( 'Database Cleaner', 'cokama-database-cleaner' ),
				'version'       => COKAMA_DC_VERSION,
				'text_domain'   => 'cokama-database-cleaner',
				'capability'    => 'manage_options',
				'wporg_url'     => 'https://wordpress.org/plugins/cokama-database-cleaner/',
				'description'   => __( 'Finds database clutter, shows a preview, and deletes only what you tick after you confirm a backup.', 'cokama-database-cleaner' ),
				'icon'          => 'dashicons-database',
				'tagline'       => __( 'Nothing is deleted until you preview it and confirm you have a backup.', 'cokama-database-cleaner' ),
				'site_page_url' => 'https://cokama.com/plugins/database-cleaner/',
				'service_line'  => __( 'Want your database kept lean without the risk? iWorks Ireland can look after it on a yearly plan →', 'cokama-database-cleaner' ),
			)
		);

		$screens = new Screens( $this->core );
		$screens->hooks();
		$this->core->menu()->add_submenu(
			__( 'Database Cleaner', 'cokama-database-cleaner' ),
			__( 'Database Cleaner', 'cokama-database-cleaner' ),
			'cokama-database-cleaner',
			array( $screens, 'render' )
		);

		$ajax = new Ajax( $this->core );
		$ajax->hooks();
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Enqueue the scan-screen script and styles.
	 *
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( null === $this->core || false === strpos( (string) $hook, 'cokama-database-cleaner' ) ) {
			return;
		}
		wp_enqueue_script(
			'cokama-dc-admin',
			COKAMA_DC_URL . 'assets/js/admin.js',
			array( 'jquery', 'cokama_dc-iwt-core', 'wp-i18n' ),
			COKAMA_DC_VERSION,
			true
		);
		wp_set_script_translations( 'cokama-dc-admin', 'cokama-database-cleaner', COKAMA_DC_PATH . 'languages' );
		$labels = array();
		foreach ( array_merge( Categories::deletable_ids(), Categories::report_ids() ) as $id ) {
			$labels[ $id ] = Categories::label( $id );
		}
		/* translators: 1: number of rows, 2: category labels */
		$confirm_clean = __( 'This will permanently delete %1$d rows from: %2$s. This can\'t be undone. Continue?', 'cokama-database-cleaner' );
		wp_localize_script(
			'cokama-dc-admin',
			'cokama_dcAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cokama_dc_job' ),
				'labels'  => $labels,
				'strings' => array(
					'running'      => __( 'Cleaning a batch of rows…', 'cokama-database-cleaner' ),
					'done'         => __( 'Clean finished.', 'cokama-database-cleaner' ),
					'finished'     => __( 'Clean finished', 'cokama-database-cleaner' ),
					'none'         => __( 'None.', 'cokama-database-cleaner' ),
					'paused'       => __( 'Stopped. Click Resume to continue from here.', 'cokama-database-cleaner' ),
					'ajaxFailed'   => __( 'The clean stopped because the request failed. Check you are still logged in, then click Resume.', 'cokama-database-cleaner' ),
					'nonceFailed'  => __( 'Your login session expired. Refresh this page, then click Resume.', 'cokama-database-cleaner' ),
					'timeout'      => __( 'The server took too long to answer. Click Resume to try the same batch again.', 'cokama-database-cleaner' ),
					'server'       => __( 'The server returned an error (HTTP 500). Click Resume. If it happens again, look in wp-content/debug.log.', 'cokama-database-cleaner' ),
					'needBackup'   => __( 'Tick at least one category and confirm you have a recent backup before cleaning.', 'cokama-database-cleaner' ),
					'needPreview'  => __( 'Open Show me for each ticked category before cleaning.', 'cokama-database-cleaner' ),
					'countFailed'  => __( 'Count failed', 'cokama-database-cleaner' ),
					'countNotice'  => __( 'A category count failed. You can retry by refreshing this page.', 'cokama-database-cleaner' ),
					'expiredJob'   => __( 'This clean paused more than 24 hours ago. Scan again and start a new clean.', 'cokama-database-cleaner' ),
					'confirmClean' => $confirm_clean,
				),
			)
		);
		wp_enqueue_style(
			'cokama-dc-admin',
			COKAMA_DC_URL . 'assets/css/admin.css',
			array( 'cokama_dc-iwt-core' ),
			COKAMA_DC_VERSION
		);
	}
}
