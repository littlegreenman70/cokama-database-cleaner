<?php
/**
 * Admin screens for scan, last run and settings.
 *
 * @package Cokama\DatabaseCleaner
 */

namespace Cokama\DatabaseCleaner\Admin;

use Cokama\DatabaseCleaner\Support\Categories;
use Cokama\DatabaseCleaner\Support\Job;
use Cokama\DatabaseCleaner\Support\Log;
use Cokama\DatabaseCleaner\Support\Scheduler;
use Cokama\DatabaseCleaner\Support\Settings;
use Cokama\DatabaseCleaner\Support\SqlExport;
use Cokama\DatabaseCleaner\Vendor\Cokama\Core\Core;

/**
 * Pages under Cokama Tools → Database Cleaner.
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
		add_action( 'admin_post_cokama_dc_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_cokama_dc_export_sql', array( $this, 'export_sql' ) );
	}

	/**
	 * Render the plugin page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cokama-database-cleaner' ) );
		}
		$this->core->page()->render(
			array(
				'title'   => (string) $this->core->config( 'name' ),
				'version' => (string) $this->core->config( 'version' ),
				'tagline' => (string) $this->core->config( 'tagline' ),
				'tabs'    => array(
					'scan'     => __( 'Scan', 'cokama-database-cleaner' ),
					'results'  => __( 'Last run', 'cokama-database-cleaner' ),
					'settings' => __( 'Settings', 'cokama-database-cleaner' ),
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
		echo '<div class="notice notice-error" id="cokama-dc-error" hidden></div>';
		echo '<p>' . esc_html__( 'Deletions are permanent. Take a full database backup through your host or a backup plugin first. The SQL download is an undo file for the rows this clean removes, not a full backup.', 'cokama-database-cleaner' ) . '</p>';
		echo '<p>' . esc_html__( 'Nothing is selected. Open Show me for each category, tick what you want to clean, confirm you have a backup, then download the SQL if you want an undo file. Installing this plugin changes nothing.', 'cokama-database-cleaner' ) . '</p>';

		if ( is_multisite() && ! Categories::can_run_network_categories() ) {
			echo '<p class="description">' . esc_html__( 'Orphaned user meta and expired site transients are network-level. A network administrator can run them on the main site.', 'cokama-database-cleaner' ) . '</p>';
		}

		echo '<table class="widefat striped" id="cokama-dc-scan">';
		echo '<thead><tr><th></th><th>' . esc_html__( 'Category', 'cokama-database-cleaner' ) . '</th><th>' . esc_html__( 'Count', 'cokama-database-cleaner' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( Categories::allowed_ids() as $id ) {
			echo '<tr data-category="' . esc_attr( $id ) . '">';
			echo '<td><input type="checkbox" class="cokama-dc-cat" name="categories[]" value="' . esc_attr( $id ) . '" disabled="disabled" /></td>';
			echo '<td><strong>' . esc_html( Categories::label( $id ) ) . '</strong><br /><span class="description">' . esc_html( Categories::help( $id ) ) . '</span></td>';
			echo '<td class="cokama-dc-count"><span class="spinner is-active"></span></td>';
			echo '<td><button type="button" class="button-link" data-cokama-dc-preview="' . esc_attr( $id ) . '">' . esc_html__( 'Show me', 'cokama-database-cleaner' ) . '</button></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Report only (this plugin will not delete these)', 'cokama-database-cleaner' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'On InnoDB, “free space” is often a shared tablespace, not reclaimable per table. Values under 1 MB are hidden.', 'cokama-database-cleaner' ) . '</p>';
		foreach ( Categories::report_ids() as $id ) {
			echo '<h3>' . esc_html( Categories::label( $id ) ) . '</h3>';
			echo '<p class="description">' . esc_html( Categories::help( $id ) ) . '</p>';
			echo '<table class="widefat striped" data-cokama-dc-report="' . esc_attr( $id ) . '"><tbody><tr><td><span class="spinner is-active"></span></td></tr></tbody></table>';
		}

		echo '<div id="cokama-dc-preview" hidden></div>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="cokama-dc-export-form">';
		echo '<input type="hidden" name="action" value="cokama_dc_export_sql" />';
		wp_nonce_field( 'cokama_dc_export_sql' );
		echo '<p class="description">' . esc_html__( 'The SQL download is an undo file for the rows this clean removes, not a full backup. Take a full database backup through your host or a backup plugin first.', 'cokama-database-cleaner' ) . '</p>';
		submit_button( __( 'Download these rows as SQL', 'cokama-database-cleaner' ), 'secondary', 'cokama-dc-download', false );
		echo '</form>';

		echo '<p><label><input type="checkbox" id="cokama-dc-backup" /> ' . esc_html__( 'I have a recent backup of this site', 'cokama-database-cleaner' ) . '</label></p>';
		echo '<p class="cokama-dc-progress-wrap"><span id="cokama-dc-progress-label">' . esc_html__( 'Not running.', 'cokama-database-cleaner' ) . '</span></p>';
		echo '<div class="cokama-dc-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="cokama-dc-bar"><span></span></div>';
		$job        = Job::get();
		$expired    = Job::is_expired( $job );
		$can_resume = ! empty( $job['categories'] ) && empty( $job['done'] ) && ! $expired;
		echo '<p>';
		echo '<button type="button" class="button button-primary" id="cokama-dc-clean" disabled>' . esc_html__( 'Clean selected', 'cokama-database-cleaner' ) . '</button> ';
		echo '<button type="button" class="button" id="cokama-dc-resume"' . ( $can_resume ? '' : ' disabled="disabled"' ) . '>' . esc_html__( 'Resume', 'cokama-database-cleaner' ) . '</button>';
		echo '</p>';
		if ( $expired ) {
			echo '<p class="description">' . esc_html__( 'A previous clean paused more than 24 hours ago. Scan again and start a new clean.', 'cokama-database-cleaner' ) . '</p>';
		} elseif ( $can_resume ) {
			echo '<p class="description">' . esc_html__( 'A clean is already in progress. Resume to continue from where it stopped.', 'cokama-database-cleaner' ) . '</p>';
		}
		echo '<div id="cokama-dc-results" hidden></div>';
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
			echo '<h2>' . esc_html__( 'Last clean', 'cokama-database-cleaner' ) . '</h2>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Category', 'cokama-database-cleaner' ) . '</th><th>' . esc_html__( 'Rows removed', 'cokama-database-cleaner' ) . '</th><th>' . esc_html__( 'Bytes (approx)', 'cokama-database-cleaner' ) . '</th></tr></thead><tbody>';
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
		echo '<h2>' . esc_html__( 'Previous runs', 'cokama-database-cleaner' ) . '</h2>';
		if ( ! $log ) {
			echo '<p>' . esc_html__( 'No cleans yet.', 'cokama-database-cleaner' ) . '</p>';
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
		echo '<input type="hidden" name="action" value="cokama_dc_save_settings" />';
		wp_nonce_field( 'cokama_dc_save_settings' );
		echo '<table class="form-table"><tr><th>' . esc_html__( 'Keep revisions', 'cokama-database-cleaner' ) . '</th><td>';
		echo '<input type="number" name="keep_revisions" min="1" max="50" value="' . esc_attr( (string) $s['keep_revisions'] ) . '" />';
		echo '<p class="description">' . esc_html__( 'When cleaning revisions, keep the last N per post. Default 5.', 'cokama-database-cleaner' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Weekly clean', 'cokama-database-cleaner' ) . '</th><td>';
		echo '<label><input type="checkbox" name="schedule" value="1"' . checked( ! empty( $s['schedule'] ), true, false ) . ' /> ' . esc_html__( 'Once a week, clean the low-risk categories ticked below (off by default).', 'cokama-database-cleaner' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Weekly schedule may only include expired transients, expired oEmbed cache, and spam comments older than 15 days. It will not start while a manual clean is unfinished.', 'cokama-database-cleaner' ) . '</p>';
		echo '<p class="description">' . esc_html( Scheduler::next_run_label() ) . '</p>';
		echo '<p>';
		$picked = isset( $s['schedule_categories'] ) ? $s['schedule_categories'] : array();
		foreach ( Categories::schedule_ids() as $id ) {
			echo '<label><input type="checkbox" name="schedule_categories[]" value="' . esc_attr( $id ) . '"' . checked( in_array( $id, $picked, true ), true, false ) . ' /> ' . esc_html( Categories::label( $id ) ) . '</label><br />';
		}
		echo '</p></td></tr></table>';
		submit_button( __( 'Save settings', 'cokama-database-cleaner' ) );
		echo '</form>';
		echo '<p class="description">' . esc_html__( 'This plugin never runs OPTIMIZE TABLE. That locks tables on shared hosting.', 'cokama-database-cleaner' ) . '</p>';
	}

	/**
	 * Save settings.
	 *
	 * @return void
	 */
	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cokama-database-cleaner' ) );
		}
		check_admin_referer( 'cokama_dc_save_settings' );
		$keep = isset( $_POST['keep_revisions'] ) ? absint( $_POST['keep_revisions'] ) : 5;
		Categories::forget_revision_cache( $keep );
		Settings::save(
			array(
				'keep_revisions'      => $keep,
				'schedule'            => ! empty( $_POST['schedule'] ),
				'schedule_categories' => isset( $_POST['schedule_categories'] ) ? (array) wp_unslash( $_POST['schedule_categories'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Settings::sanitize.
			)
		);
		wp_safe_redirect( admin_url( 'admin.php?page=cokama-database-cleaner&tab=settings' ) );
		exit;
	}

	/**
	 * Stream the SQL undo file.
	 *
	 * @return void
	 */
	public function export_sql() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cokama-database-cleaner' ) );
		}
		check_admin_referer( 'cokama_dc_export_sql' );
		$cats  = isset( $_POST['categories'] ) ? (array) wp_unslash( $_POST['categories'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$clean = array();
		foreach ( $cats as $id ) {
			$key = sanitize_key( (string) $id );
			if ( ! Categories::user_can_run( $key ) ) {
				wp_die( esc_html__( 'That category is network-level. A network administrator can run it on the main site.', 'cokama-database-cleaner' ) );
			}
			$clean[] = $key;
		}
		SqlExport::stream( $clean );
	}
}
