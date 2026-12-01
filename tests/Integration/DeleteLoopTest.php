<?php
/**
 * Delete-loop correctness: finish, real counts, zero-row stop, confirmed cap.
 *
 * @package Cokama\DatabaseCleaner
 */

namespace Cokama\DatabaseCleaner\Tests\Integration;

use Cokama\DatabaseCleaner\Support\Categories;
use Cokama\DatabaseCleaner\Support\Installer;
use Cokama\DatabaseCleaner\Support\Job;
use WP_UnitTestCase;

/**
 * @covers \Cokama\DatabaseCleaner\Support\Categories
 * @covers \Cokama\DatabaseCleaner\Support\Job
 */
final class DeleteLoopTest extends WP_UnitTestCase {

	/**
	 * An orphaned timeout row with no value row is removed and the job finishes.
	 *
	 * @return void
	 */
	public function test_orphaned_timeout_row_is_removed_and_job_finishes() {
		global $wpdb;
		Installer::activate( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$wpdb->insert( $wpdb->options, array( 'option_name' => '_transient_timeout_cokama_dc_orphan', 'option_value' => '1', 'autoload' => 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		$this->assertSame( 1, Categories::count( Categories::EXPIRED_TRANSIENTS ) );
		Job::start( array( Categories::EXPIRED_TRANSIENTS ), array( Categories::EXPIRED_TRANSIENTS => 1 ) );
		$job = Job::tick();
		$this->assertTrue( ! empty( $job['done'] ) );
		$this->assertSame( 1, (int) $job['removed'][ Categories::EXPIRED_TRANSIENTS ] );
		$this->assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", '_transient_timeout_cokama_dc_orphan' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Direct deletes still finish when an external object cache is flagged on.
	 *
	 * @return void
	 */
	public function test_object_cache_drop_in_still_finishes_and_removes_rows() {
		global $wpdb;
		Installer::activate( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_using_ext_object_cache( true );
		$wpdb->insert( $wpdb->options, array( 'option_name' => '_transient_timeout_cokama_dc_ext', 'option_value' => '1', 'autoload' => 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $wpdb->options, array( 'option_name' => '_transient_cokama_dc_ext', 'option_value' => 'x', 'autoload' => 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		Job::start( array( Categories::EXPIRED_TRANSIENTS ), array( Categories::EXPIRED_TRANSIENTS => 1 ) );
		$job = Job::tick();
		wp_using_ext_object_cache( false );

		$this->assertTrue( ! empty( $job['done'] ) );
		$this->assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name IN (%s,%s)", '_transient_timeout_cokama_dc_ext', '_transient_cokama_dc_ext' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * delete_batch never reports more removed rows than actually disappeared.
	 *
	 * @return void
	 */
	public function test_delete_batch_does_not_over_report() {
		global $wpdb;
		Installer::activate( false );
		$before = Categories::count( Categories::EXPIRED_TRANSIENTS );
		for ( $i = 0; $i < 3; $i++ ) {
			$wpdb->insert( $wpdb->options, array( 'option_name' => '_transient_timeout_cokama_dc_rep_' . $i, 'option_value' => '1', 'autoload' => 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		}
		$result = Categories::delete_batch( Categories::EXPIRED_TRANSIENTS );
		$after  = Categories::count( Categories::EXPIRED_TRANSIENTS );
		$gone   = $before + 3 - $after;
		$this->assertSame( $gone, (int) $result['removed'] );
	}

	/**
	 * A batch that removes 0 rows stops the category with a warning.
	 *
	 * @return void
	 */
	public function test_zero_removed_batch_stops_the_category() {
		global $wpdb;
		Installer::activate( false );
		$wpdb->insert( $wpdb->options, array( 'option_name' => '_transient_timeout_cokama_dc_zero', 'option_value' => '1', 'autoload' => 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		add_filter( 'cokama_dc_row_deleted', '__return_false' );
		$result = Categories::delete_batch( Categories::EXPIRED_TRANSIENTS );
		remove_filter( 'cokama_dc_row_deleted', '__return_false' );
		$this->assertTrue( $result['done'] );
		$this->assertSame( 0, (int) $result['removed'] );
		$this->assertNotSame( '', $result['warning'] );
		$this->assertSame( 1, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", '_transient_timeout_cokama_dc_zero' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", '_transient_timeout_cokama_dc_zero' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Clean stops when the run-time count exceeds the confirmed count plus 10%.
	 *
	 * @return void
	 */
	public function test_clean_stops_when_count_exceeds_confirmed_cap() {
		global $wpdb;
		Installer::activate( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$existing = Categories::count( Categories::EXPIRED_TRANSIENTS );
		for ( $i = 0; $i < 25; $i++ ) {
			$wpdb->insert( $wpdb->options, array( 'option_name' => '_transient_timeout_cokama_dc_cap_' . $i, 'option_value' => '1', 'autoload' => 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		}
		Job::start( array( Categories::EXPIRED_TRANSIENTS ), array( Categories::EXPIRED_TRANSIENTS => $existing ) );
		for ( $i = 0; $i < 10; $i++ ) {
			$job = Job::tick();
			if ( ! empty( $job['done'] ) ) {
				break;
			}
		}
		$cap = Categories::confirmed_cap( $existing );
		$this->assertTrue( ! empty( $job['done'] ) );
		$this->assertSame( $cap, (int) $job['removed'][ Categories::EXPIRED_TRANSIENTS ] );
		$this->assertArrayHasKey( Categories::EXPIRED_TRANSIENTS, $job['warnings'] );
		$this->assertGreaterThan( 0, Categories::count( Categories::EXPIRED_TRANSIENTS ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_timeout_cokama_dc_cap_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
