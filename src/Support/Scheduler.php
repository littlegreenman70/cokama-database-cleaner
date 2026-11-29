<?php
/**
 * Optional weekly clean (DC8). Off by default.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Support;

/**
 * WP-Cron.
 */
final class Scheduler {

	const WEEKLY = 'iwiedc_weekly';
	const BATCH  = 'iwiedc_cron_batch';

	/**
	 * @return void
	 */
	public static function hooks() {
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- DC8: batched deletes every five minutes until done.
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) );
		add_action( self::WEEKLY, array( self::class, 'start_weekly' ) );
		add_action( self::BATCH, array( self::class, 'run_batch' ) );
	}

	/**
	 * @param array<string,array<string,mixed>> $schedules Schedules.
	 * @return array<string,array<string,mixed>>
	 */
	public static function schedules( $schedules ) {
		if ( ! isset( $schedules['iwiedc_five_minutes'] ) ) {
			$schedules['iwiedc_five_minutes'] = array(
				'interval' => 5 * MINUTE_IN_SECONDS, // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- DC8: batched deletes.
				'display'  => __( 'Every five minutes (iWorks.ie Database Cleaner)', 'iworksie-database-cleaner' ),
			);
		}
		return $schedules;
	}

	/**
	 * @return void
	 */
	public static function enable() {
		if ( ! wp_next_scheduled( self::WEEKLY ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', self::WEEKLY );
		}
	}

	/**
	 * @return void
	 */
	public static function clear_all() {
		wp_clear_scheduled_hook( self::WEEKLY );
		wp_clear_scheduled_hook( self::BATCH );
	}

	/**
	 * @return void
	 */
	public static function start_weekly() {
		$settings = Settings::get();
		if ( empty( $settings['schedule'] ) ) {
			return;
		}
		$cats = isset( $settings['schedule_categories'] ) ? $settings['schedule_categories'] : array();
		if ( ! in_array( Categories::EXPIRED_TRANSIENTS, $cats, true ) ) {
			array_unshift( $cats, Categories::EXPIRED_TRANSIENTS );
		}
		Job::start( $cats );
		if ( ! wp_next_scheduled( self::BATCH ) ) {
			wp_schedule_event( time() + 60, 'iwiedc_five_minutes', self::BATCH );
		}
	}

	/**
	 * @return void
	 */
	public static function run_batch() {
		$job = Job::tick();
		if ( ! empty( $job['done'] ) ) {
			wp_clear_scheduled_hook( self::BATCH );
		}
	}

	/**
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
