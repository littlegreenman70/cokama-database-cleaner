<?php
/**
 * Last 20 clean runs.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Support;

/**
 * Run log option.
 */
final class Log {

	const OPTION = 'iwiedc_log';
	const MAX    = 20;

	/**
	 * Return stored log entries.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all() {
		$rows = get_option( self::OPTION, array() );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Append one log entry and keep the last 20.
	 *
	 * @param array<string,mixed> $entry Entry.
	 * @return void
	 */
	public static function add( $entry ) {
		$rows   = self::all();
		$rows[] = $entry;
		if ( count( $rows ) > self::MAX ) {
			$rows = array_slice( $rows, -1 * self::MAX );
		}
		update_option( self::OPTION, $rows, false );
	}
}
