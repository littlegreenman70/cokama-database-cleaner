<?php
/**
 * Category SQL builders stay prepared and prefix-aware (DC1, DC6).
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Tests\Unit;

use IWorksIE\DatabaseCleaner\Support\Categories;
use PHPUnit\Framework\TestCase;

/**
 * @covers \IWorksIE\DatabaseCleaner\Support\Categories
 */
final class SqlBuildersTest extends TestCase {

	/**
	 * @return void
	 */
	public function test_every_like_or_user_value_query_uses_prepare() {
		$src = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/Support/Categories.php' );
		$this->assertMatchesRegularExpression( '/\$wpdb->prepare\(.*LIKE %s/s', $src );
		$this->assertDoesNotMatchRegularExpression( '/get_(?:var|results|col|row)\(\s*"[^"]*%[sd]/', $src );
		$this->assertStringNotContainsString( 'wp_posts', $src );
		$this->assertStringNotContainsString( 'wp_options', $src );
		$this->assertStringNotContainsString( 'OPTIMIZE TABLE', $src );
		$this->assertSame( 500, Categories::BATCH );
	}

	/**
	 * @return void
	 */
	public function test_report_categories_have_no_delete_path() {
		$src = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/Support/Categories.php' );
		$this->assertStringContainsString( 'delete_expired_transients() is all-or-nothing', $src );
		foreach ( Categories::report_ids() as $id ) {
			$this->assertFalse( in_array( $id, Categories::deletable_ids(), true ) );
		}
	}
}
