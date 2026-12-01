<?php
/**
 * Preview, count and clean AJAX handlers.
 *
 * @package Cokama\DatabaseCleaner
 */

namespace Cokama\DatabaseCleaner\Admin;

use Cokama\DatabaseCleaner\Support\Categories;
use Cokama\DatabaseCleaner\Support\Job;
use Cokama\DatabaseCleaner\Vendor\Cokama\Core\Core;

/**
 * AJAX handlers for the scan screen.
 */
final class Ajax {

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
	 * Register AJAX actions.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'wp_ajax_cokama_dc_count', array( $this, 'count' ) );
		add_action( 'wp_ajax_cokama_dc_preview', array( $this, 'preview' ) );
		add_action( 'wp_ajax_cokama_dc_clean_start', array( $this, 'clean_start' ) );
		add_action( 'wp_ajax_cokama_dc_clean_tick', array( $this, 'clean_tick' ) );
		add_action( 'wp_ajax_cokama_dc_clean_pause', array( $this, 'clean_pause' ) );
		add_action( 'wp_ajax_cokama_dc_clean_resume', array( $this, 'clean_resume' ) );
	}

	/**
	 * Require a valid nonce and manage_options.
	 *
	 * @return void
	 */
	private function guard() {
		check_ajax_referer( 'cokama_dc_job', 'nonce' );
		$cap = (string) $this->core->config( 'capability' );
		if ( ! current_user_can( $cap ? $cap : 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot run this tool.', 'cokama-database-cleaner' ) ), 403 );
		}
	}

	/**
	 * Return the eligible row count for one category.
	 *
	 * @return void
	 */
	public function count() {
		$this->guard();
		$id = isset( $_POST['category'] ) ? sanitize_key( wp_unslash( (string) $_POST['category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! Categories::user_can_run( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'That category is network-level. A network administrator can run it on the main site.', 'cokama-database-cleaner' ) ), 403 );
		}
		global $wpdb;
		$count = Categories::count( $id );
		$error = isset( $wpdb->last_error ) ? (string) $wpdb->last_error : '';
		if ( '' !== $error ) {
			wp_send_json_error( array( 'message' => __( 'The count query failed. Check wp-content/debug.log.', 'cokama-database-cleaner' ) ) );
		}
		wp_send_json_success(
			array(
				'category' => $id,
				'count'    => $count,
			)
		);
	}

	/**
	 * Return a 50-row preview and remember that this user opened it.
	 *
	 * @return void
	 */
	public function preview() {
		$this->guard();
		$id = isset( $_POST['category'] ) ? sanitize_key( wp_unslash( (string) $_POST['category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! Categories::user_can_run( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'That category is network-level. A network administrator can run it on the main site.', 'cokama-database-cleaner' ) ), 403 );
		}
		self::mark_previewed( $id );
		$rows = Categories::preview( $id, 50 );
		wp_send_json_success(
			array(
				'category' => $id,
				'label'    => Categories::label( $id ),
				'rows'     => $rows,
			)
		);
	}

	/**
	 * Start a clean of the ticked categories.
	 *
	 * @return void
	 */
	public function clean_start() {
		$this->guard();
		$backup = ! empty( $_POST['backup'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $backup ) {
			wp_send_json_error( array( 'message' => __( 'Tick “I have a recent backup of this site” first.', 'cokama-database-cleaner' ) ) );
		}
		$cats       = isset( $_POST['categories'] ) ? (array) wp_unslash( $_POST['categories'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw_counts = isset( $_POST['counts'] ) ? (array) wp_unslash( $_POST['counts'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$confirmed  = array();
		foreach ( $raw_counts as $key => $value ) {
			$confirmed[ sanitize_key( (string) $key ) ] = absint( $value );
		}
		$clean = array();
		foreach ( $cats as $id ) {
			$key = sanitize_key( (string) $id );
			if ( ! Categories::user_can_run( $key ) ) {
				wp_send_json_error( array( 'message' => __( 'That category is network-level. A network administrator can run it on the main site.', 'cokama-database-cleaner' ) ), 403 );
			}
			if ( in_array( $key, Categories::deletable_ids(), true ) && ! self::was_previewed( $key ) ) {
				wp_send_json_error( array( 'message' => __( 'Open Show me for each ticked category before cleaning.', 'cokama-database-cleaner' ) ) );
			}
			$clean[] = $key;
		}
		$job = Job::start( $clean, $confirmed, true );
		if ( empty( $job['categories'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Tick at least one category.', 'cokama-database-cleaner' ) ) );
		}
		wp_send_json_success( Job::tick() );
	}

	/**
	 * Run the next delete batch.
	 *
	 * @return void
	 */
	public function clean_tick() {
		$this->guard();
		$job = Job::tick();
		if ( ! empty( $job['expired'] ) ) {
			wp_send_json_error( array( 'message' => __( 'This clean paused more than 24 hours ago. Scan again and start a new clean.', 'cokama-database-cleaner' ) ) );
		}
		wp_send_json_success( $job );
	}

	/**
	 * Pause the job.
	 *
	 * @return void
	 */
	public function clean_pause() {
		$this->guard();
		Job::pause();
		wp_send_json_success( array( 'paused' => true ) );
	}

	/**
	 * Resume the job, or refuse if it has expired.
	 *
	 * @return void
	 */
	public function clean_resume() {
		$this->guard();
		$job = Job::resume();
		if ( ! empty( $job['expired'] ) ) {
			wp_send_json_error( array( 'message' => __( 'This clean paused more than 24 hours ago. Scan again and start a new clean.', 'cokama-database-cleaner' ) ) );
		}
		wp_send_json_success( $job );
	}

	/**
	 * Remember that the current user opened a category preview.
	 *
	 * @param string $id Category.
	 * @return void
	 */
	public static function mark_previewed( $id ) {
		$key  = self::preview_key();
		$seen = get_transient( $key );
		if ( ! is_array( $seen ) ) {
			$seen = array();
		}
		$seen[] = sanitize_key( $id );
		set_transient( $key, array_values( array_unique( $seen ) ), HOUR_IN_SECONDS );
	}

	/**
	 * Whether the current user has opened Show me for a category.
	 *
	 * @param string $id Category.
	 * @return bool
	 */
	public static function was_previewed( $id ) {
		$seen = get_transient( self::preview_key() );
		return is_array( $seen ) && in_array( sanitize_key( $id ), $seen, true );
	}

	/**
	 * Transient key for this user's previewed categories.
	 *
	 * @return string
	 */
	private static function preview_key() {
		return 'cokama_dc_previewed_' . get_current_user_id();
	}
}
