<?php
/**
 * Preview and clean AJAX (DC5, DC10-style errors).
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Admin;

use IWorksIE\DatabaseCleaner\Support\Categories;
use IWorksIE\DatabaseCleaner\Support\Job;
use IWorksIE\DatabaseCleaner\Vendor\IWorksIE\Core\Core;

/**
 * AJAX handlers.
 */
final class Ajax {

	/**
	 * @var Core
	 */
	private $core;

	/**
	 * @param Core $core Core.
	 */
	public function __construct( Core $core ) {
		$this->core = $core;
	}

	/**
	 * @return void
	 */
	public function hooks() {
		add_action( 'wp_ajax_iwiedc_preview', array( $this, 'preview' ) );
		add_action( 'wp_ajax_iwiedc_clean_start', array( $this, 'clean_start' ) );
		add_action( 'wp_ajax_iwiedc_clean_tick', array( $this, 'clean_tick' ) );
		add_action( 'wp_ajax_iwiedc_clean_pause', array( $this, 'clean_pause' ) );
		add_action( 'wp_ajax_iwiedc_clean_resume', array( $this, 'clean_resume' ) );
	}

	/**
	 * @return void
	 */
	private function guard() {
		check_ajax_referer( 'iwiedc_job', 'nonce' );
		$cap = (string) $this->core->config( 'capability' );
		if ( ! current_user_can( $cap ? $cap : 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot run this tool.', 'iworksie-database-cleaner' ) ), 403 );
		}
	}

	/**
	 * @return void
	 */
	public function preview() {
		$this->guard();
		$id   = isset( $_POST['category'] ) ? sanitize_key( wp_unslash( (string) $_POST['category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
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
	 * @return void
	 */
	public function clean_start() {
		$this->guard();
		$backup = ! empty( $_POST['backup'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $backup ) {
			wp_send_json_error( array( 'message' => __( 'Tick “I have a recent backup of this site” first.', 'iworksie-database-cleaner' ) ) );
		}
		$cats = isset( $_POST['categories'] ) ? (array) wp_unslash( $_POST['categories'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$job  = Job::start( $cats );
		if ( empty( $job['categories'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Tick at least one category.', 'iworksie-database-cleaner' ) ) );
		}
		wp_send_json_success( Job::tick() );
	}

	/**
	 * @return void
	 */
	public function clean_tick() {
		$this->guard();
		wp_send_json_success( Job::tick() );
	}

	/**
	 * @return void
	 */
	public function clean_pause() {
		$this->guard();
		Job::pause();
		wp_send_json_success( array( 'paused' => true ) );
	}

	/**
	 * @return void
	 */
	public function clean_resume() {
		$this->guard();
		wp_send_json_success( Job::resume() );
	}
}
