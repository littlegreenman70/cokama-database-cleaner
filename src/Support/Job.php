<?php
/**
 * Clean job state for batched AJAX (DC5).
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Support;

/**
 * Job option.
 */
final class Job {

	const OPTION = 'iwiedc_job';

	/**
	 * @return array<string,mixed>
	 */
	public static function get() {
		$job = get_option( self::OPTION, array() );
		return is_array( $job ) ? $job : array();
	}

	/**
	 * @param array<int,string> $categories Categories.
	 * @return array<string,mixed>
	 */
	public static function start( $categories ) {
		$clean = array();
		foreach ( $categories as $id ) {
			$key = sanitize_key( (string) $id );
			if ( in_array( $key, Categories::deletable_ids(), true ) ) {
				$clean[] = $key;
			}
		}
		$job = array(
			'categories' => $clean,
			'index'      => 0,
			'removed'    => array(),
			'bytes'      => array(),
			'paused'     => false,
			'started'    => time(),
		);
		foreach ( $clean as $id ) {
			$job['removed'][ $id ] = 0;
			$job['bytes'][ $id ]   = 0;
		}
		update_option( self::OPTION, $job, false );
		return $job;
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function tick() {
		$job = self::get();
		if ( empty( $job['categories'] ) ) {
			$job['done']    = true;
			$job['percent'] = 100;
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
		$id                    = $cats[ $index ];
		$result                = Categories::delete_batch( $id );
		$job['removed'][ $id ] = ( isset( $job['removed'][ $id ] ) ? (int) $job['removed'][ $id ] : 0 ) + (int) $result['removed'];
		$job['bytes'][ $id ]   = ( isset( $job['bytes'][ $id ] ) ? (int) $job['bytes'][ $id ] : 0 ) + (int) $result['bytes'];
		if ( ! empty( $result['done'] ) ) {
			$job['index'] = $index + 1;
		}
		if ( $job['index'] >= count( $cats ) ) {
			return self::finish( $job );
		}
		$total          = count( $cats );
		$job['percent'] = (int) floor( ( $job['index'] / max( 1, $total ) ) * 100 );
		$job['done']    = false;
		$job['current'] = $id;
		update_option( self::OPTION, $job, false );
		return $job;
	}

	/**
	 * @return void
	 */
	public static function pause() {
		$job           = self::get();
		$job['paused'] = true;
		update_option( self::OPTION, $job, false );
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function resume() {
		$job           = self::get();
		$job['paused'] = false;
		update_option( self::OPTION, $job, false );
		return self::tick();
	}

	/**
	 * @param array<string,mixed> $job Job.
	 * @return array<string,mixed>
	 */
	private static function finish( $job ) {
		$job['done']    = true;
		$job['percent'] = 100;
		$job['paused']  = false;
		Log::add(
			array(
				'date'       => gmdate( 'c' ),
				'categories' => isset( $job['categories'] ) ? $job['categories'] : array(),
				'removed'    => isset( $job['removed'] ) ? $job['removed'] : array(),
				'bytes'      => isset( $job['bytes'] ) ? $job['bytes'] : array(),
			)
		);
		update_option( self::OPTION, $job, false );
		return $job;
	}
}
