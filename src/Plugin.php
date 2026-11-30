<?php
/**
 * Plugin bootstrap.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner;

use IWorksIE\DatabaseCleaner\Admin\Ajax;
use IWorksIE\DatabaseCleaner\Admin\Screens;
use IWorksIE\DatabaseCleaner\Support\Categories;
use IWorksIE\DatabaseCleaner\Support\Installer;
use IWorksIE\DatabaseCleaner\Support\Scheduler;
use IWorksIE\DatabaseCleaner\Vendor\IWorksIE\Core\Core;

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
				'plugin_file'   => IWIEDC_FILE,
				'slug'          => 'iworksie-database-cleaner',
				'prefix'        => 'iwiedc',
				'name'          => __( 'Database Cleaner', 'iworksie-database-cleaner' ),
				'version'       => IWIEDC_VERSION,
				'text_domain'   => 'iworksie-database-cleaner',
				'capability'    => 'manage_options',
				'wporg_url'     => 'https://wordpress.org/plugins/iworksie-database-cleaner/',
				'description'   => __( 'Finds database clutter, shows a preview, and deletes only what you tick after you confirm a backup.', 'iworksie-database-cleaner' ),
				'icon'          => 'dashicons-database',
				'tagline'       => __( 'Nothing is deleted until you preview it and confirm you have a backup.', 'iworksie-database-cleaner' ),
				'site_page_url' => 'https://iworks.ie/wp-tools/database-cleaner/',
				'service_line'  => __( 'Want your database kept lean without the risk? iWorks can look after it on a yearly plan →', 'iworksie-database-cleaner' ),
			)
		);

		$screens = new Screens( $this->core );
		$screens->hooks();
		$this->core->menu()->add_submenu(
			__( 'Database Cleaner', 'iworksie-database-cleaner' ),
			__( 'Database Cleaner', 'iworksie-database-cleaner' ),
			'iworksie-database-cleaner',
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
		if ( null === $this->core || false === strpos( (string) $hook, 'iworksie-database-cleaner' ) ) {
			return;
		}
		wp_enqueue_script(
			'iwiedc-admin',
			IWIEDC_URL . 'assets/js/admin.js',
			array( 'jquery', 'iwiedc-iwt-core' ),
			IWIEDC_VERSION,
			true
		);
		$labels = array();
		foreach ( array_merge( Categories::deletable_ids(), Categories::report_ids() ) as $id ) {
			$labels[ $id ] = Categories::label( $id );
		}
		/* translators: 1: number of rows, 2: category labels */
		$confirm_clean = __( 'This will permanently delete %1$d rows from: %2$s. This can\'t be undone. Continue?', 'iworksie-database-cleaner' );
		wp_localize_script(
			'iwiedc-admin',
			'iwiedcAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'iwiedc_job' ),
				'labels'  => $labels,
				'strings' => array(
					'running'      => __( 'Cleaning a batch of rows…', 'iworksie-database-cleaner' ),
					'done'         => __( 'Clean finished.', 'iworksie-database-cleaner' ),
					'finished'     => __( 'Clean finished', 'iworksie-database-cleaner' ),
					'none'         => __( 'None.', 'iworksie-database-cleaner' ),
					'paused'       => __( 'Stopped. Click Resume to continue from here.', 'iworksie-database-cleaner' ),
					'ajaxFailed'   => __( 'The clean stopped because the request failed. Check you are still logged in, then click Resume.', 'iworksie-database-cleaner' ),
					'nonceFailed'  => __( 'Your login session expired. Refresh this page, then click Resume.', 'iworksie-database-cleaner' ),
					'timeout'      => __( 'The server took too long to answer. Click Resume to try the same batch again.', 'iworksie-database-cleaner' ),
					'server'       => __( 'The server returned an error (HTTP 500). Click Resume. If it happens again, look in wp-content/debug.log.', 'iworksie-database-cleaner' ),
					'needBackup'   => __( 'Tick at least one category and confirm you have a recent backup before cleaning.', 'iworksie-database-cleaner' ),
					'needPreview'  => __( 'Open Show me for each ticked category before cleaning.', 'iworksie-database-cleaner' ),
					'countFailed'  => __( 'Count failed', 'iworksie-database-cleaner' ),
					'countNotice'  => __( 'A category count failed. You can retry by refreshing this page.', 'iworksie-database-cleaner' ),
					'expiredJob'   => __( 'This clean paused more than 24 hours ago. Scan again and start a new clean.', 'iworksie-database-cleaner' ),
					'confirmClean' => $confirm_clean,
				),
			)
		);
		wp_enqueue_style(
			'iwiedc-admin',
			IWIEDC_URL . 'assets/css/admin.css',
			array( 'iwiedc-iwt-core' ),
			IWIEDC_VERSION
		);
	}
}
