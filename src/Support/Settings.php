<?php
/**
 * Plugin settings. Safe defaults: schedule off, keep last 5 revisions.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Support;

/**
 * Settings option.
 */
final class Settings {

	const OPTION = 'iwiedc_settings';

	/**
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'keep_revisions'      => 5,
			'schedule'            => false,
			'schedule_categories' => array( Categories::EXPIRED_TRANSIENTS ),
		);
	}

	/**
	 * @return void
	 */
	public static function defaults_if_missing() {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * @param array<string,mixed> $input Raw.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ) {
		$keep = isset( $input['keep_revisions'] ) ? absint( $input['keep_revisions'] ) : 5;
		if ( $keep < 1 ) {
			$keep = 1;
		}
		if ( $keep > 50 ) {
			$keep = 50;
		}
		$cats = array();
		if ( isset( $input['schedule_categories'] ) && is_array( $input['schedule_categories'] ) ) {
			foreach ( $input['schedule_categories'] as $cat ) {
				$key = sanitize_key( (string) $cat );
				if ( in_array( $key, Categories::deletable_ids(), true ) ) {
					$cats[] = $key;
				}
			}
		}
		if ( ! $cats ) {
			$cats = array( Categories::EXPIRED_TRANSIENTS );
		}
		return array(
			'keep_revisions'      => $keep,
			'schedule'            => ! empty( $input['schedule'] ),
			'schedule_categories' => array_values( array_unique( $cats ) ),
		);
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return void
	 */
	public static function save( $settings ) {
		update_option( self::OPTION, self::sanitize( $settings ), false );
		if ( ! empty( $settings['schedule'] ) ) {
			Scheduler::enable();
		} else {
			Scheduler::clear_all();
		}
	}
}
