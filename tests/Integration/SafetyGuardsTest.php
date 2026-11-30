<?php
/**
 * Near-miss rows must not be deleted.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Tests\Integration;

use IWorksIE\DatabaseCleaner\Support\Categories;
use IWorksIE\DatabaseCleaner\Support\Installer;
use IWorksIE\DatabaseCleaner\Support\Job;
use IWorksIE\DatabaseCleaner\Support\Settings;
use WP_UnitTestCase;

/**
 * @covers \IWorksIE\DatabaseCleaner\Support\Categories
 */
final class SafetyGuardsTest extends WP_UnitTestCase {

	/**
	 * Recent auto-drafts, fresh trash, fresh oEmbed and live meta stay put.
	 *
	 * @return void
	 */
	public function test_does_not_delete_near_misses() {
		global $wpdb;
		Installer::activate( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$recent_draft = self::factory()->post->create(
			array(
				'post_status' => 'auto-draft',
				'post_date'   => current_time( 'mysql' ),
			)
		);

		$young_trash = self::factory()->post->create( array( 'post_status' => 'trash' ) );
		add_post_meta( $young_trash, '_wp_trash_meta_time', (string) ( time() - DAY_IN_SECONDS ) );

		$post = self::factory()->post->create_and_get( array( 'post_status' => 'publish' ) );
		$young_comment = self::factory()->comment->create(
			array(
				'comment_approved' => 'trash',
				'comment_post_ID'  => $post->ID,
				'comment_date'     => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
			)
		);

		add_post_meta( $post->ID, '_oembed_time_fresh', (string) time() );
		add_post_meta( $post->ID, '_oembed_fresh', 'cached' );

		$draft  = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$priv   = self::factory()->post->create( array( 'post_status' => 'private' ) );
		add_post_meta( $draft, 'draft_meta', 'keep' );
		add_post_meta( $priv, 'private_meta', 'keep' );

		$user = self::factory()->user->create();
		update_user_meta( $user, 'live_user_meta', 'keep' );
		$comment = self::factory()->comment->create( array( 'comment_post_ID' => $post->ID ) );
		add_comment_meta( $comment, 'live_comment_meta', 'keep' );

		wp_set_object_terms( $post->ID, 'hello', 'category' );

		register_taxonomy( 'iwiedc_user_tax', 'user' );
		$term = wp_insert_term( 'member', 'iwiedc_user_tax' );
		$this->assertIsArray( $term );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->term_relationships,
			array(
				'object_id'        => $user,
				'term_taxonomy_id' => (int) $term['term_taxonomy_id'],
				'term_order'       => 7,
			)
		);

		$this->assertSame( 'auto-draft', get_post_status( $recent_draft ) );
		$this->assertSame( 0, Categories::count( Categories::OLD_TRASH_POSTS ) );
		$this->assertGreaterThan( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE ID = %d", $young_trash ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( 0, Categories::count( Categories::OLD_TRASH_COMMENTS ) );
		$this->assertSame( 0, Categories::count( Categories::EXPIRED_OEMBED ) );
		$this->assertSame( 0, Categories::count( Categories::ORPHANED_POSTMETA ) );
		$this->assertSame( 0, Categories::count( Categories::ORPHANED_USERMETA ) );
		$this->assertSame( 0, Categories::count( Categories::ORPHANED_COMMENTMETA ) );

		$rel_before = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE object_id = %d", $post->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$user_rel   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE object_id = %d AND term_taxonomy_id = %d", $user, $term['term_taxonomy_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertGreaterThan( 0, $rel_before );
		$this->assertSame( 1, $user_rel );
		$this->assertSame( 0, Categories::count( Categories::ORPHANED_TERM_REL ) );

		$cats      = Categories::allowed_ids();
		$confirmed = array();
		foreach ( $cats as $id ) {
			$confirmed[ $id ] = Categories::count( $id );
		}
		Job::start( $cats, $confirmed );
		for ( $i = 0; $i < 20; $i++ ) {
			$job = Job::tick();
			if ( ! empty( $job['done'] ) ) {
				break;
			}
		}

		$this->assertSame( 'auto-draft', get_post_status( $recent_draft ) );
		$this->assertNotNull( get_post( $young_trash ) );
		$this->assertNotNull( get_comment( $young_comment ) );
		$this->assertSame( 'cached', get_post_meta( $post->ID, '_oembed_fresh', true ) );
		$this->assertSame( 'keep', get_post_meta( $draft, 'draft_meta', true ) );
		$this->assertSame( 'keep', get_post_meta( $priv, 'private_meta', true ) );
		$this->assertSame( 'keep', get_user_meta( $user, 'live_user_meta', true ) );
		$this->assertSame( 'keep', get_comment_meta( $comment, 'live_comment_meta', true ) );
		$this->assertSame( $rel_before, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE object_id = %d", $post->ID ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( 1, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE object_id = %d AND term_taxonomy_id = %d", $user, $term['term_taxonomy_id'] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Changing keep_revisions changes how many newest revisions survive.
	 *
	 * @return void
	 */
	public function test_keep_revisions_setting_is_honoured() {
		global $wpdb;
		Installer::activate( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Settings::save(
			array(
				'keep_revisions'      => 2,
				'schedule'            => false,
				'schedule_categories' => array(),
			)
		);
		Categories::forget_revision_cache( 2 );

		$post = self::factory()->post->create_and_get( array( 'post_status' => 'publish' ) );
		for ( $i = 0; $i < 6; $i++ ) {
			self::factory()->post->create(
				array(
					'post_type'   => 'revision',
					'post_parent' => $post->ID,
					'post_name'   => $post->ID . '-revision-v' . $i,
					'post_date'   => gmdate( 'Y-m-d H:i:s', time() - ( 6 - $i ) * MINUTE_IN_SECONDS ),
				)
			);
		}

		$this->assertSame( 4, Categories::count( Categories::OLD_REVISIONS ) );
		Job::start( array( Categories::OLD_REVISIONS ), array( Categories::OLD_REVISIONS => 4 ) );
		for ( $i = 0; $i < 10; $i++ ) {
			$job = Job::tick();
			if ( ! empty( $job['done'] ) ) {
				break;
			}
		}
		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_parent = %d", 'revision', $post->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$this->assertSame( 2, $left );
	}
}
