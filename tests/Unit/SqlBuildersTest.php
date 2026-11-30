<?php
/**
 * Category SQL stays prepared, prefix-aware and cursor-based.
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
	 * LIKE clauses use prepare and tables come from $wpdb, never hard-coded wp_.
	 *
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
	 * Report categories have no delete path. Deletes use a primary-key cursor.
	 *
	 * @return void
	 */
	public function test_report_categories_have_no_delete_path() {
		$src = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/Support/Categories.php' );
		$this->assertStringContainsString( 'option_id > %d', $src );
		$this->assertStringContainsString( 'DELETE FROM {$wpdb->options} WHERE option_name = %s', $src );
		$this->assertStringContainsString( 'wp_cache_delete( $timeout_name, \'options\' )', $src );
		$this->assertStringContainsString( 'ROW_NUMBER() OVER', $src );
		foreach ( Categories::report_ids() as $id ) {
			$this->assertFalse( in_array( $id, Categories::deletable_ids(), true ) );
		}
	}
}
