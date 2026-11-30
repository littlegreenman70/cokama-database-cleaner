<?php
/**
 * Optional weekly clean. Off by default. Low-risk categories only.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Support;

/**
 * WP-Cron hooks for the weekly clean and its five-minute batches.
 */
final class Scheduler {

	const WEEKLY = 'iwiedc_weekly';
	const BATCH  = 'iwiedc_cron_batch';

	/**
	 * Register cron hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- batched deletes every five minutes until done.
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) );
		add_action( self::WEEKLY, array( self::class, 'start_weekly' ) );
		add_action( self::BATCH, array( self::class, 'run_batch' ) );
	}

	/**
	 * Add a five-minute interval for batched deletes.
	 *
	 * @param array<string,array<string,mixed>> $schedules Schedules.
	 * @return array<string,array<string,mixed>>
	 */
	public static function schedules( $schedules ) {
		if ( ! isset( $schedules['iwiedc_five_minutes'] ) ) {
			$schedules['iwiedc_five_minutes'] = array(
				'interval' => 5 * MINUTE_IN_SECONDS, // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- batched deletes.
				'display'  => __( 'Every five minutes (iWorks.ie Database Cleaner)', 'iworksie-database-cleaner' ),
			);
		}
		return $schedules;
	}

	/**
	 * Schedule the weekly event if it is not already queued.
	 *
	 * @return void
	 */
	public static function enable() {
		if ( ! wp_next_scheduled( self::WEEKLY ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', self::WEEKLY );
		}
	}

	/**
	 * Clear weekly and batch events.
	 *
	 * @return void
	 */
	public static function clear_all() {
		wp_clear_scheduled_hook( self::WEEKLY );
		wp_clear_scheduled_hook( self::BATCH );
	}

	/**
	 * Start a weekly job, or skip if a manual job is still unfinished.
	 *
	 * @return void
	 */
	public static function start_weekly() {
		$settings = Settings::get();
		if ( empty( $settings['schedule'] ) ) {
			return;
		}
		if ( Job::is_unfinished_manual() ) {
			Log::add(
				array(
					'date'    => gmdate( 'c' ),
					'skipped' => 'weekly_blocked_by_manual_job',
					'why'     => __( 'Weekly clean skipped because a manual clean is still unfinished.', 'iworksie-database-cleaner' ),
				)
			);
			return;
		}
		$cats = isset( $settings['schedule_categories'] ) ? $settings['schedule_categories'] : array();
		$cats = Settings::filter_schedule_categories( is_array( $cats ) ? $cats : array() );
		if ( ! $cats ) {
			return;
		}
		$confirmed = array();
		foreach ( $cats as $id ) {
			$confirmed[ $id ] = Categories::count( $id );
		}
		$allowed = array_keys( $confirmed );
		if ( ! $allowed ) {
			return;
		}
		Job::start( $allowed, $confirmed, false );
		if ( ! wp_next_scheduled( self::BATCH ) ) {
			wp_schedule_event( time() + 60, 'iwiedc_five_minutes', self::BATCH );
		}
	}

	/**
	 * Run one cron batch using the same stop rules as the AJAX job.
	 *
	 * @return void
	 */
	public static function run_batch() {
		$job = Job::tick();
		if ( ! empty( $job['done'] ) || ! empty( $job['expired'] ) ) {
			wp_clear_scheduled_hook( self::BATCH );
		}
	}

	/**
	 * Return a label for the next weekly run.
	 *
	 * @return string
	 */
	public static function next_run_label() {
		$ts = wp_next_scheduled( self::WEEKLY );
		if ( ! $ts ) {
			return __( 'Not scheduled.', 'iworksie-database-cleaner' );
		}
		return sprintf(
			/* translators: %s: local datetime */
			__( 'Next weekly clean: %s', 'iworksie-database-cleaner' ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts )
		);
	}
}
