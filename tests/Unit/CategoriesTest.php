<?php
/**
 * Keep-N revision logic and category helpers.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Tests\Unit;

use IWorksIE\DatabaseCleaner\Support\Categories;
use PHPUnit\Framework\TestCase;

/**
 * @covers \IWorksIE\DatabaseCleaner\Support\Categories
 */
final class CategoriesTest extends TestCase {

	/**
	 * Keep 5 drops the older IDs.
	 *
	 * @return void
	 */
	public function test_keep_five_drops_the_older_ids() {
		$newest_first = array( 10, 9, 8, 7, 6, 5, 4, 3 );
		$drop         = Categories::drop_oldest_after_keep( $newest_first, 5 );
		$this->assertSame( array( 5, 4, 3 ), $drop );
	}

	/**
	 * Keep all when there are fewer than N.
	 *
	 * @return void
	 */
	public function test_keep_all_when_fewer_than_n() {
		$this->assertSame( array(), Categories::drop_oldest_after_keep( array( 3, 2, 1 ), 5 ) );
	}

	/**
	 * Reports are not deletable.
	 *
	 * @return void
	 */
	public function test_deletable_does_not_include_reports() {
		$del = Categories::deletable_ids();
		$this->assertContains( Categories::EXPIRED_TRANSIENTS, $del );
		$this->assertNotContains( Categories::AUTOLOAD_REPORT, $del );
		$this->assertNotContains( Categories::OVERHEAD_REPORT, $del );
	}

	/**
	 * Confirmed cap is 10% with a minimum slack of 10 rows.
	 *
	 * @return void
	 */
	public function test_confirmed_cap_uses_ten_percent_or_ten_rows() {
		$this->assertSame( 15, Categories::confirmed_cap( 5 ) );
		$this->assertSame( 110, Categories::confirmed_cap( 100 ) );
		$this->assertSame( 220, Categories::confirmed_cap( 200 ) );
	}

	/**
	 * Weekly schedule is the three low-risk categories.
	 *
	 * @return void
	 */
	public function test_schedule_ids_are_low_risk_only() {
		$ids = Categories::schedule_ids();
		$this->assertSame(
			array(
				Categories::EXPIRED_TRANSIENTS,
				Categories::EXPIRED_OEMBED,
				Categories::SPAM_COMMENTS,
			),
			$ids
		);
		$this->assertNotContains( Categories::OLD_REVISIONS, $ids );
		$this->assertNotContains( Categories::ORPHANED_USERMETA, $ids );
	}
}
