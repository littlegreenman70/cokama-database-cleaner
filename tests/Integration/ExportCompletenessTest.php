<?php
/**
 * SQL undo file includes related rows and an END marker.
 *
 * @package Cokama\DatabaseCleaner
 */

namespace Cokama\DatabaseCleaner\Tests\Integration;

use Cokama\DatabaseCleaner\Support\Categories;
use Cokama\DatabaseCleaner\Support\Installer;
use Cokama\DatabaseCleaner\Support\SqlExport;
use WP_UnitTestCase;

/**
 * @covers \Cokama\DatabaseCleaner\Support\SqlExport
 */
final class ExportCompletenessTest extends WP_UnitTestCase {

	/**
	 * Export contains the value transient, related post rows, real term_order, and END.
	 *
	 * @return void
	 */
	public function test_export_contains_related_rows_and_end_marker() {
		global $wpdb;
		Installer::activate( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$wpdb->insert( $wpdb->options, array( 'option_name' => '_transient_timeout_cokama_dc_exp', 'option_value' => '1', 'autoload' => 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $wpdb->options, array( 'option_name' => '_transient_cokama_dc_exp', 'option_value' => 'payload', 'autoload' => 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		$post = self::factory()->post->create_and_get(
			array(
				'post_status' => 'auto-draft',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ),
			)
		);
		add_post_meta( $post->ID, 'draft_extra', 'yes' );
		$comment = self::factory()->comment->create( array( 'comment_post_ID' => $post->ID ) );
		add_comment_meta( $comment, 'cmeta', 'yes' );

		$wpdb->insert( $wpdb->term_relationships, array( 'object_id' => 999888777, 'term_taxonomy_id' => 1, 'term_order' => 9 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		$sql = SqlExport::dump(
			array(
				Categories::EXPIRED_TRANSIENTS,
				Categories::OLD_AUTODRAFTS,
				Categories::ORPHANED_TERM_REL,
			)
		);

		$this->assertStringContainsString( '_transient_timeout_cokama_dc_exp', $sql );
		$this->assertStringContainsString( '_transient_cokama_dc_exp', $sql );
		$this->assertStringContainsString( 'payload', $sql );
		$this->assertStringContainsString( 'draft_extra', $sql );
		$this->assertStringContainsString( 'cmeta', $sql );
		$this->assertStringContainsString( "'9'", $sql );
		$this->assertMatchesRegularExpression( '/-- END OF EXPORT, \d+ rows/', $sql );
		$this->assertStringContainsString( 'not a full backup', $sql );
		$this->assertStringContainsString( 'Attachment files on disk are not included', $sql );
	}
}
