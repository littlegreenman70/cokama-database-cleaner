<?php
/**
 * Batched clean job stored in an option.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Support;

/**
 * Job option: start, tick, pause, resume, expire after 24 hours.
 */
final class Job {

	const OPTION = 'iwiedc_job';
	const TTL    = 86400;

	/**
	 * Return the current job array.
	 *
	 * @return array<string,mixed>
	 */
	public static function get() {
		$job = get_option( self::OPTION, array() );
		return is_array( $job ) ? $job : array();
	}

	/**
	 * Whether a paused or running job is older than 24 hours.
	 *
	 * @param array<string,mixed>|null $job Job.
	 * @return bool
	 */
	public static function is_expired( $job = null ) {
		if ( null === $job ) {
			$job = self::get();
		}
		if ( empty( $job['started'] ) || ! empty( $job['done'] ) ) {
			return false;
		}
		if ( empty( $job['categories'] ) ) {
			return false;
		}
		return ( time() - (int) $job['started'] ) > self::TTL;
	}

	/**
	 * Start a clean of the given categories with the counts the user confirmed.
	 *
	 * @param array<int,string> $categories Categories.
	 * @param array<string,int> $confirmed  Per-category counts from the scan.
	 * @param bool              $manual     Whether a person started this job.
	 * @return array<string,mixed>
	 */
	public static function start( $categories, $confirmed = array(), $manual = true ) {
		$clean = array();
		foreach ( $categories as $id ) {
			$key = sanitize_key( (string) $id );
			if ( ! in_array( $key, Categories::allowed_ids(), true ) ) {
				continue;
			}
			$clean[] = $key;
		}
		$job = array(
			'categories' => $clean,
			'index'      => 0,
			'removed'    => array(),
			'bytes'      => array(),
			'confirmed'  => array(),
			'after'      => array(),
			'after_ttid' => array(),
			'warnings'   => array(),
			'paused'     => false,
			'started'    => time(),
			'done'       => false,
			'manual'     => (bool) $manual,
		);
		if ( ! is_array( $confirmed ) ) {
			$confirmed = array();
		}
		foreach ( $clean as $id ) {
			$job['removed'][ $id ]    = 0;
			$job['bytes'][ $id ]      = 0;
			$job['after'][ $id ]      = 0;
			$job['after_ttid'][ $id ] = 0;
			$job['confirmed'][ $id ]  = isset( $confirmed[ $id ] ) ? max( 0, (int) $confirmed[ $id ] ) : 0;
		}
		update_option( self::OPTION, $job, false );
		return $job;
	}

	/**
	 * Run one batch of the current category.
	 *
	 * @return array<string,mixed>
	 */
	public static function tick() {
		$job = self::get();
		if ( empty( $job['categories'] ) ) {
			$job['done']    = true;
			$job['percent'] = 100;
			return $job;
		}
		if ( self::is_expired( $job ) ) {
			$job['expired'] = true;
			$job['done']    = false;
			$job['paused']  = true;
			update_option( self::OPTION, $job, false );
			return $job;
		}
		if ( ! empty( $job['paused'] ) ) {
			$job['done'] = false;
			return $job;
		}
		$cats  = $job['categories'];
		$index = isset( $job['index'] ) ? (int) $job['index'] : 0;
		if ( $index >= count( $cats ) ) {
			return self::finish( $job );
		}
		$id        = $cats[ $index ];
		$already   = isset( $job['removed'][ $id ] ) ? (int) $job['removed'][ $id ] : 0;
		$confirmed = isset( $job['confirmed'][ $id ] ) ? (int) $job['confirmed'][ $id ] : 0;
		$cap       = Categories::confirmed_cap( $confirmed );
		if ( $already >= $cap ) {
			$job['warnings'][ $id ] = self::over_cap_notice( $id, $confirmed );
			$job['index']           = $index + 1;
			return self::after_category( $job, $cats, $id );
		}
		$budget                   = min( Categories::BATCH, $cap - $already );
		$after                    = isset( $job['after'][ $id ] ) ? (int) $job['after'][ $id ] : 0;
		$ttid                     = isset( $job['after_ttid'][ $id ] ) ? (int) $job['after_ttid'][ $id ] : 0;
		$result                   = Categories::delete_batch( $id, $after, $ttid, $budget );
		$job['removed'][ $id ]    = $already + (int) $result['removed'];
		$job['bytes'][ $id ]      = ( isset( $job['bytes'][ $id ] ) ? (int) $job['bytes'][ $id ] : 0 ) + (int) $result['bytes'];
		$job['after'][ $id ]      = isset( $result['after'] ) ? (int) $result['after'] : $after;
		$job['after_ttid'][ $id ] = isset( $result['after_ttid'] ) ? (int) $result['after_ttid'] : $ttid;
		if ( ! empty( $result['warning'] ) ) {
			$job['warnings'][ $id ] = (string) $result['warning'];
		}
		if ( $job['removed'][ $id ] >= $cap && empty( $result['done'] ) ) {
			$job['warnings'][ $id ] = self::over_cap_notice( $id, $confirmed );
			$result['done']         = true;
		}
		if ( ! empty( $result['done'] ) ) {
			$job['index'] = $index + 1;
		}
		return self::after_category( $job, $cats, $id );
	}

	/**
	 * Persist progress or finish the job.
	 *
	 * @param array<string,mixed> $job  Job.
	 * @param array<int,string>   $cats Categories.
	 * @param string              $id   Current category.
	 * @return array<string,mixed>
	 */
	private static function after_category( $job, $cats, $id ) {
		if ( $job['index'] >= count( $cats ) ) {
			return self::finish( $job );
		}
		$total          = count( $cats );
		$job['percent'] = (int) floor( ( $job['index'] / max( 1, $total ) ) * 100 );
		$job['done']    = false;
		$job['current'] = $id;
		$job['labels']  = self::labels_for( $job );
		update_option( self::OPTION, $job, false );
		return $job;
	}

	/**
	 * Pause the job.
	 *
	 * @return void
	 */
	public static function pause() {
		$job           = self::get();
		$job['paused'] = true;
		update_option( self::OPTION, $job, false );
	}

	/**
	 * Resume a job, or refuse if it has expired.
	 *
	 * @return array<string,mixed>
	 */
	public static function resume() {
		$job = self::get();
		if ( self::is_expired( $job ) ) {
			$job['expired'] = true;
			$job['paused']  = true;
			$job['done']    = false;
			update_option( self::OPTION, $job, false );
			return $job;
		}
		$job['paused'] = false;
		update_option( self::OPTION, $job, false );
		return self::tick();
	}

	/**
	 * Whether an unfinished manual job should block the weekly schedule.
	 *
	 * @return bool
	 */
	public static function is_unfinished_manual() {
		$job = self::get();
		if ( empty( $job['categories'] ) || ! empty( $job['done'] ) ) {
			return false;
		}
		if ( self::is_expired( $job ) ) {
			return false;
		}
		return ! empty( $job['manual'] );
	}

	/**
	 * Finish the job and append a log entry.
	 *
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 */
	private static function finish( $job ) {
		$job['done']    = true;
		$job['percent'] = 100;
		$job['paused']  = false;
		$job['labels']  = self::labels_for( $job );
		Log::add(
			array(
				'date'       => gmdate( 'c' ),
				'categories' => isset( $job['categories'] ) ? $job['categories'] : array(),
				'removed'    => isset( $job['removed'] ) ? $job['removed'] : array(),
				'bytes'      => isset( $job['bytes'] ) ? $job['bytes'] : array(),
				'warnings'   => isset( $job['warnings'] ) ? $job['warnings'] : array(),
			)
		);
		update_option( self::OPTION, $job, false );
		return $job;
	}

	/**
	 * Map category ids to labels for the results list.
	 *
	 * @param array<string,mixed> $job Job.
	 * @return array<string,string>
	 */
	private static function labels_for( $job ) {
		$out = array();
		$ids = isset( $job['categories'] ) && is_array( $job['categories'] ) ? $job['categories'] : array();
		foreach ( $ids as $id ) {
			$out[ $id ] = Categories::label( (string) $id );
		}
		return $out;
	}

	/**
	 * Notice when the live count exceeds the confirmed count plus slack.
	 *
	 * @param string $id        Category.
	 * @param int    $confirmed Confirmed count.
	 * @return string
	 */
	private static function over_cap_notice( $id, $confirmed ) {
		return sprintf(
			/* translators: 1: category label, 2: confirmed row count */
			__( 'Stopped “%1$s” because more rows appeared than the %2$d you confirmed. Scan again and confirm the new count before cleaning.', 'iworksie-database-cleaner' ),
			Categories::label( $id ),
			(int) $confirmed
		);
	}
}
