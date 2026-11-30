<?php
/**
 * Admin screens for scan, last run and settings.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Admin;

use IWorksIE\DatabaseCleaner\Support\Categories;
use IWorksIE\DatabaseCleaner\Support\Job;
use IWorksIE\DatabaseCleaner\Support\Log;
use IWorksIE\DatabaseCleaner\Support\Scheduler;
use IWorksIE\DatabaseCleaner\Support\Settings;
use IWorksIE\DatabaseCleaner\Support\SqlExport;
use IWorksIE\DatabaseCleaner\Vendor\IWorksIE\Core\Core;

/**
 * Pages under iWorks Tools → Database Cleaner.
 */
final class Screens {

	/**
	 * Core instance.
	 *
	 * @var Core
	 */
	private $core;

	/**
	 * Store the shared tools core.
	 *
	 * @param Core $core Core.
	 */
	public function __construct( Core $core ) {
		$this->core = $core;
	}

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_post_iwiedc_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_iwiedc_export_sql', array( $this, 'export_sql' ) );
	}

	/**
	 * Render the plugin page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'iworksie-database-cleaner' ) );
		}
		$this->core->page()->render(
			array(
				'title'   => (string) $this->core->config( 'name' ),
				'version' => (string) $this->core->config( 'version' ),
				'tagline' => (string) $this->core->config( 'tagline' ),
				'tabs'    => array(
					'scan'     => __( 'Scan', 'iworksie-database-cleaner' ),
					'results'  => __( 'Last run', 'iworksie-database-cleaner' ),
					'settings' => __( 'Settings', 'iworksie-database-cleaner' ),
				),
			),
			function ( $active ) {
				if ( 'settings' === $active ) {
					$this->render_settings();
				} elseif ( 'results' === $active ) {
					$this->render_results();
				} else {
					$this->render_scan();
				}
			}
		);
	}

	/**
	 * Render the scan tab. Counts load over AJAX so the page appears at once.
	 *
	 * @return void
	 */
	private function render_scan() {
		echo '<div class="notice notice-error" id="iwiedc-error" hidden></div>';
		echo '<p>' . esc_html__( 'Deletions are permanent. Take a full database backup through your host or a backup plugin first. The SQL download is an undo file for the rows this clean removes, not a full backup.', 'iworksie-database-cleaner' ) . '</p>';
		echo '<p>' . esc_html__( 'Nothing is selected. Open Show me for each category, tick what you want to clean, confirm you have a backup, then download the SQL if you want an undo file. Installing this plugin changes nothing.', 'iworksie-database-cleaner' ) . '</p>';

		if ( is_multisite() && ! Categories::can_run_network_categories() ) {
			echo '<p class="description">' . esc_html__( 'Orphaned user meta and expired site transients are network-level. A network administrator can run them on the main site.', 'iworksie-database-cleaner' ) . '</p>';
		}

		echo '<table class="widefat striped" id="iwiedc-scan">';
		echo '<thead><tr><th></th><th>' . esc_html__( 'Category', 'iworksie-database-cleaner' ) . '</th><th>' . esc_html__( 'Count', 'iworksie-database-cleaner' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( Categories::allowed_ids() as $id ) {
			echo '<tr data-category="' . esc_attr( $id ) . '">';
			echo '<td><input type="checkbox" class="iwiedc-cat" name="categories[]" value="' . esc_attr( $id ) . '" disabled="disabled" /></td>';
			echo '<td><strong>' . esc_html( Categories::label( $id ) ) . '</strong><br /><span class="description">' . esc_html( Categories::help( $id ) ) . '</span></td>';
			echo '<td class="iwiedc-count"><span class="spinner is-active"></span></td>';
			echo '<td><button type="button" class="button-link" data-iwiedc-preview="' . esc_attr( $id ) . '">' . esc_html__( 'Show me', 'iworksie-database-cleaner' ) . '</button></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Report only (this plugin will not delete these)', 'iworksie-database-cleaner' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'On InnoDB, “free space” is often a shared tablespace, not reclaimable per table. Values under 1 MB are hidden.', 'iworksie-database-cleaner' ) . '</p>';
		foreach ( Categories::report_ids() as $id ) {
			echo '<h3>' . esc_html( Categories::label( $id ) ) . '</h3>';
			echo '<p class="description">' . esc_html( Categories::help( $id ) ) . '</p>';
			echo '<table class="widefat striped" data-iwiedc-report="' . esc_attr( $id ) . '"><tbody><tr><td><span class="spinner is-active"></span></td></tr></tbody></table>';
		}

		echo '<div id="iwiedc-preview" hidden></div>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="iwiedc-export-form">';
		echo '<input type="hidden" name="action" value="iwiedc_export_sql" />';
		wp_nonce_field( 'iwiedc_export_sql' );
		echo '<p class="description">' . esc_html__( 'The SQL download is an undo file for the rows this clean removes, not a full backup. Take a full database backup through your host or a backup plugin first.', 'iworksie-database-cleaner' ) . '</p>';
		submit_button( __( 'Download these rows as SQL', 'iworksie-database-cleaner' ), 'secondary', 'iwiedc-download', false );
		echo '</form>';

		echo '<p><label><input type="checkbox" id="iwiedc-backup" /> ' . esc_html__( 'I have a recent backup of this site', 'iworksie-database-cleaner' ) . '</label></p>';
		echo '<p class="iwiedc-progress-wrap"><span id="iwiedc-progress-label">' . esc_html__( 'Not running.', 'iworksie-database-cleaner' ) . '</span></p>';
		echo '<div class="iwiedc-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="iwiedc-bar"><span></span></div>';
		$job        = Job::get();
		$expired    = Job::is_expired( $job );
		$can_resume = ! empty( $job['categories'] ) && empty( $job['done'] ) && ! $expired;
		echo '<p>';
		echo '<button type="button" class="button button-primary" id="iwiedc-clean" disabled>' . esc_html__( 'Clean selected', 'iworksie-database-cleaner' ) . '</button> ';
		echo '<button type="button" class="button" id="iwiedc-resume"' . ( $can_resume ? '' : ' disabled="disabled"' ) . '>' . esc_html__( 'Resume', 'iworksie-database-cleaner' ) . '</button>';
		echo '</p>';
		if ( $expired ) {
			echo '<p class="description">' . esc_html__( 'A previous clean paused more than 24 hours ago. Scan again and start a new clean.', 'iworksie-database-cleaner' ) . '</p>';
		} elseif ( $can_resume ) {
			echo '<p class="description">' . esc_html__( 'A clean is already in progress. Resume to continue from where it stopped.', 'iworksie-database-cleaner' ) . '</p>';
		}
		echo '<div id="iwiedc-results" hidden></div>';
	}

	/**
	 * Render the last-run tab.
	 *
	 * @return void
	 */
	private function render_results() {
		$job = Job::get();
		$log = Log::all();
		if ( ! empty( $job['done'] ) && ! empty( $job['removed'] ) ) {
			echo '<h2>' . esc_html__( 'Last clean', 'iworksie-database-cleaner' ) . '</h2>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Category', 'iworksie-database-cleaner' ) . '</th><th>' . esc_html__( 'Rows removed', 'iworksie-database-cleaner' ) . '</th><th>' . esc_html__( 'Bytes (approx)', 'iworksie-database-cleaner' ) . '</th></tr></thead><tbody>';
			foreach ( $job['removed'] as $id => $count ) {
				$bytes = isset( $job['bytes'][ $id ] ) ? (int) $job['bytes'][ $id ] : 0;
				echo '<tr><td>' . esc_html( Categories::label( (string) $id ) ) . '</td><td>' . esc_html( (string) $count ) . '</td><td>' . esc_html( (string) $bytes ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( ! empty( $job['warnings'] ) && is_array( $job['warnings'] ) ) {
				echo '<ul>';
				foreach ( $job['warnings'] as $warning ) {
					echo '<li>' . esc_html( (string) $warning ) . '</li>';
				}
				echo '</ul>';
			}
		}
		echo '<h2>' . esc_html__( 'Previous runs', 'iworksie-database-cleaner' ) . '</h2>';
		if ( ! $log ) {
			echo '<p>' . esc_html__( 'No cleans yet.', 'iworksie-database-cleaner' ) . '</p>';
			return;
		}
		echo '<ol>';
		foreach ( array_reverse( $log ) as $entry ) {
			$date = isset( $entry['date'] ) ? (string) $entry['date'] : '';
			$cats = array();
			if ( isset( $entry['categories'] ) && is_array( $entry['categories'] ) ) {
				foreach ( $entry['categories'] as $id ) {
					$cats[] = Categories::label( (string) $id );
				}
			}
			echo '<li>' . esc_html( $date . ': ' . implode( ', ', $cats ) ) . '</li>';
		}
		echo '</ol>';
	}

	/**
	 * Render the settings tab.
	 *
	 * @return void
	 */
	private function render_settings() {
		$s = Settings::get();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="iwiedc_save_settings" />';
		wp_nonce_field( 'iwiedc_save_settings' );
		echo '<table class="form-table"><tr><th>' . esc_html__( 'Keep revisions', 'iworksie-database-cleaner' ) . '</th><td>';
		echo '<input type="number" name="keep_revisions" min="1" max="50" value="' . esc_attr( (string) $s['keep_revisions'] ) . '" />';
		echo '<p class="description">' . esc_html__( 'When cleaning revisions, keep the last N per post. Default 5.', 'iworksie-database-cleaner' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Weekly clean', 'iworksie-database-cleaner' ) . '</th><td>';
		echo '<label><input type="checkbox" name="schedule" value="1"' . checked( ! empty( $s['schedule'] ), true, false ) . ' /> ' . esc_html__( 'Once a week, clean the low-risk categories ticked below (off by default).', 'iworksie-database-cleaner' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Weekly schedule may only include expired transients, expired oEmbed cache, and spam comments older than 15 days. It will not start while a manual clean is unfinished.', 'iworksie-database-cleaner' ) . '</p>';
		echo '<p class="description">' . esc_html( Scheduler::next_run_label() ) . '</p>';
		echo '<p>';
		$picked = isset( $s['schedule_categories'] ) ? $s['schedule_categories'] : array();
		foreach ( Categories::schedule_ids() as $id ) {
			echo '<label><input type="checkbox" name="schedule_categories[]" value="' . esc_attr( $id ) . '"' . checked( in_array( $id, $picked, true ), true, false ) . ' /> ' . esc_html( Categories::label( $id ) ) . '</label><br />';
		}
		echo '</p></td></tr></table>';
		submit_button( __( 'Save settings', 'iworksie-database-cleaner' ) );
		echo '</form>';
		echo '<p class="description">' . esc_html__( 'This plugin never runs OPTIMIZE TABLE. That locks tables on shared hosting.', 'iworksie-database-cleaner' ) . '</p>';
	}

	/**
	 * Save settings.
	 *
	 * @return void
	 */
	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'iworksie-database-cleaner' ) );
		}
		check_admin_referer( 'iwiedc_save_settings' );
		$keep = isset( $_POST['keep_revisions'] ) ? absint( $_POST['keep_revisions'] ) : 5;
		Categories::forget_revision_cache( $keep );
		Settings::save(
			array(
				'keep_revisions'      => $keep,
				'schedule'            => ! empty( $_POST['schedule'] ),
				'schedule_categories' => isset( $_POST['schedule_categories'] ) ? (array) wp_unslash( $_POST['schedule_categories'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Settings::sanitize.
			)
		);
		wp_safe_redirect( admin_url( 'admin.php?page=iworksie-database-cleaner&tab=settings' ) );
		exit;
	}

	/**
	 * Stream the SQL undo file.
	 *
	 * @return void
	 */
	public function export_sql() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'iworksie-database-cleaner' ) );
		}
		check_admin_referer( 'iwiedc_export_sql' );
		$cats  = isset( $_POST['categories'] ) ? (array) wp_unslash( $_POST['categories'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$clean = array();
		foreach ( $cats as $id ) {
			$key = sanitize_key( (string) $id );
			if ( ! Categories::user_can_run( $key ) ) {
				wp_die( esc_html__( 'That category is network-level. A network administrator can run it on the main site.', 'iworksie-database-cleaner' ) );
			}
			$clean[] = $key;
		}
		SqlExport::stream( $clean );
	}
}
