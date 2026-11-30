<?php
/**
 * Multisite network-category guards and uninstall.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Tests\Integration;

use IWorksIE\DatabaseCleaner\Support\Categories;
use IWorksIE\DatabaseCleaner\Support\Installer;
use IWorksIE\DatabaseCleaner\Support\Scheduler;
use WP_UnitTestCase;

/**
 * @covers \IWorksIE\DatabaseCleaner\Support\Categories
 * @covers \IWorksIE\DatabaseCleaner\Support\Installer
 */
final class MultisiteGuardTest extends WP_UnitTestCase {

	/**
	 * A sub-site administrator cannot see or run network categories.
	 *
	 * @return void
	 */
	public function test_subsite_admin_cannot_see_or_run_network_categories() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only' );
		}
		Installer::activate( false );
		$blog_id = self::factory()->blog->create();
		switch_to_blog( $blog_id );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$this->assertFalse( Categories::can_run_network_categories() );
		$this->assertFalse( Categories::user_can_run( Categories::ORPHANED_USERMETA ) );
		$this->assertFalse( Categories::user_can_run( Categories::EXPIRED_SITE_TRANSIENTS ) );
		$this->assertNotContains( Categories::ORPHANED_USERMETA, Categories::allowed_ids() );
		$this->assertNotContains( Categories::EXPIRED_SITE_TRANSIENTS, Categories::allowed_ids() );
		$this->assertContains( Categories::EXPIRED_TRANSIENTS, Categories::allowed_ids() );

		restore_current_blog();
	}

	/**
	 * Uninstall on multisite clears every site's options and cron.
	 *
	 * @return void
	 */
	public function test_uninstall_on_multisite_clears_every_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only' );
		}
		Installer::activate( true );
		$blog_id = self::factory()->blog->create();
		update_option( 'iwiedc_settings', array( 'keep_revisions' => 4 ) );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', Scheduler::WEEKLY );

		switch_to_blog( $blog_id );
		Installer::activate( false );
		update_option( 'iwiedc_settings', array( 'keep_revisions' => 3 ) );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', Scheduler::WEEKLY );
		restore_current_blog();

		Installer::uninstall();

		$this->assertFalse( get_option( 'iwiedc_settings', false ) );
		$this->assertFalse( wp_next_scheduled( Scheduler::WEEKLY ) );

		switch_to_blog( $blog_id );
		$this->assertFalse( get_option( 'iwiedc_settings', false ) );
		$this->assertFalse( wp_next_scheduled( Scheduler::WEEKLY ) );
		restore_current_blog();
	}
}
