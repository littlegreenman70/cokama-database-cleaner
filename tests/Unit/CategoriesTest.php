<?php
/**
 * Keep-N revision logic (DC).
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
	 * @return void
	 */
	public function test_keep_five_drops_the_older_ids() {
		$newest_first = array( 10, 9, 8, 7, 6, 5, 4, 3 );
		$drop         = Categories::drop_oldest_after_keep( $newest_first, 5 );
		$this->assertSame( array( 5, 4, 3 ), $drop );
	}

	/**
	 * @return void
	 */
	public function test_keep_all_when_fewer_than_n() {
		$this->assertSame( array(), Categories::drop_oldest_after_keep( array( 3, 2, 1 ), 5 ) );
	}

	/**
	 * @return void
	 */
	public function test_deletable_does_not_include_reports() {
		$del = Categories::deletable_ids();
		$this->assertContains( Categories::EXPIRED_TRANSIENTS, $del );
		$this->assertNotContains( Categories::AUTOLOAD_REPORT, $del );
		$this->assertNotContains( Categories::OVERHEAD_REPORT, $del );
	}
}
