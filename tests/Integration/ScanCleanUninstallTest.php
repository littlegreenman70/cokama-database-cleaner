<?php
/**
 * Scan, preview, clean and uninstall.
 *
 * @package Cokama\DatabaseCleaner
 */

namespace Cokama\DatabaseCleaner\Tests\Integration;

use Cokama\DatabaseCleaner\Support\Categories;
use Cokama\DatabaseCleaner\Support\Installer;
use Cokama\DatabaseCleaner\Support\Job;
use Cokama\DatabaseCleaner\Support\SqlExport;
use WP_UnitTestCase;

/**
 * @covers \Cokama\DatabaseCleaner\Support\Categories
 */
final class ScanCleanUninstallTest extends WP_UnitTestCase {

	/**
	 * Scan, preview and clean leave near-misses in place.
	 *
	 * @return void
	 */
	public function test_scan_preview_clean_leaves_near_misses() {
		global $wpdb;
		Installer::activate( false );
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}

		set_transient( 'cokama_dc_alive', 'yes', HOUR_IN_SECONDS );
		$wpdb->insert( $wpdb->options, array( 'option_name' => '_transient_timeout_cokama_dc_dead', 'option_value' => '1', 'autoload' => 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $wpdb->options, array( 'option_name' => '_transient_cokama_dc_dead', 'option_value' => 'gone', 'autoload' => 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		$post = self::factory()->post->create_and_get( array( 'post_status' => 'publish' ) );
		add_post_meta( $post->ID, 'keep_me', 'yes' );
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => 999999001, 'meta_key' => 'orphan', 'meta_value' => 'x' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		for ( $i = 0; $i < 8; $i++ ) {
			self::factory()->post->create(
				array(
					'post_type'   => 'revision',
					'post_parent' => $post->ID,
					'post_name'   => $post->ID . '-revision-v' . $i,
					'post_date'   => gmdate( 'Y-m-d H:i:s', time() - ( 8 - $i ) * MINUTE_IN_SECONDS ),
				)
			);
		}

		self::factory()->post->create(
			array(
				'post_status' => 'auto-draft',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ),
			)
		);
		self::factory()->post->create( array( 'post_status' => 'auto-draft', 'post_date' => gmdate( 'Y-m-d H:i:s' ) ) );

		self::factory()->comment->create(
			array(
				'comment_approved' => 'spam',
				'comment_post_ID'  => $post->ID,
				'comment_date'     => gmdate( 'Y-m-d H:i:s', time() - 16 * DAY_IN_SECONDS ),
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - 16 * DAY_IN_SECONDS ),
			)
		);

		$wpdb->insert( $wpdb->commentmeta, array( 'comment_id' => 999999002, 'meta_key' => 'orphan_c', 'meta_value' => 'x' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $wpdb->usermeta, array( 'user_id' => 999999003, 'meta_key' => 'orphan_u', 'meta_value' => 'x' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $wpdb->term_relationships, array( 'object_id' => 999999004, 'term_taxonomy_id' => 1, 'term_order' => 4 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		add_post_meta( $post->ID, '_oembed_time_dead', (string) ( time() - ( 2 * DAY_IN_SECONDS ) ) );
		add_post_meta( $post->ID, '_oembed_dead', 'cached' );

		$this->assertGreaterThan( 0, Categories::count( Categories::EXPIRED_TRANSIENTS ) );
		$this->assertGreaterThan( 0, Categories::count( Categories::ORPHANED_POSTMETA ) );
		$this->assertGreaterThan( 0, Categories::count( Categories::ORPHANED_COMMENTMETA ) );
		$this->assertGreaterThan( 0, Categories::count( Categories::ORPHANED_USERMETA ) );
		$this->assertGreaterThan( 0, Categories::count( Categories::ORPHANED_TERM_REL ) );
		$this->assertGreaterThan( 0, Categories::count( Categories::OLD_REVISIONS ) );
		$this->assertGreaterThan( 0, Categories::count( Categories::OLD_AUTODRAFTS ) );
		$this->assertGreaterThan( 0, Categories::count( Categories::SPAM_COMMENTS ) );
		$this->assertGreaterThan( 0, Categories::count( Categories::EXPIRED_OEMBED ) );

		$preview = Categories::preview( Categories::ORPHANED_POSTMETA, 50 );
		$this->assertNotEmpty( $preview );

		$orphan = $wpdb->get_row( $wpdb->prepare( "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", 999999001, 'orphan' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertIsArray( $orphan );
		$sql = SqlExport::insert_row( $wpdb->postmeta, $orphan );
		$this->assertStringContainsString( 'INSERT INTO', $sql );

		$cats = array(
			Categories::EXPIRED_TRANSIENTS,
			Categories::ORPHANED_POSTMETA,
			Categories::ORPHANED_COMMENTMETA,
			Categories::ORPHANED_USERMETA,
			Categories::ORPHANED_TERM_REL,
			Categories::OLD_REVISIONS,
			Categories::OLD_AUTODRAFTS,
			Categories::SPAM_COMMENTS,
			Categories::EXPIRED_OEMBED,
		);
		$confirmed = array();
		foreach ( $cats as $id ) {
			$confirmed[ $id ] = Categories::count( $id );
		}
		Job::start( $cats, $confirmed );
		for ( $i = 0; $i < 40; $i++ ) {
			$job = Job::tick();
			if ( ! empty( $job['done'] ) ) {
				break;
			}
		}

		$this->assertSame( 'yes', get_transient( 'cokama_dc_alive' ) );
		$this->assertSame( 'yes', get_post_meta( $post->ID, 'keep_me', true ) );
		$this->assertSame( 'publish', get_post_status( $post->ID ) );
		$left_revisions = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_parent = %d", 'revision', $post->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( 5, (int) $left_revisions );
		$this->assertSame( 0, Categories::count( Categories::ORPHANED_POSTMETA ) );
		$this->assertSame( 0, Categories::count( Categories::ORPHANED_COMMENTMETA ) );
		$this->assertSame( 0, Categories::count( Categories::ORPHANED_USERMETA ) );
		$this->assertSame( 0, Categories::count( Categories::SPAM_COMMENTS ) );
		$this->assertSame( 0, Categories::count( Categories::EXPIRED_OEMBED ) );

		$wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared -- restoring the exported INSERT.
		$this->assertGreaterThan( 0, Categories::count( Categories::ORPHANED_POSTMETA ) );
	}

	/**
	 * Uninstall targets this prefix only and does not drop tables.
	 *
	 * @return void
	 */
	public function test_uninstall_file_targets_only_this_prefix() {
		$src = (string) file_get_contents( dirname( __DIR__, 2 ) . '/uninstall.php' );
		$this->assertStringContainsString( 'Installer::uninstall', $src );
		$this->assertStringNotContainsString( 'DROP TABLE', $src );
		$installer = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/Support/Installer.php' );
		$this->assertStringContainsString( "'cokama_dc_'", $installer );
		$this->assertStringContainsString( "'number' => 0", $installer );
	}
}
