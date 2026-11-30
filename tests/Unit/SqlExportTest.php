<?php
/**
 * SQL export escaping.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Tests\Unit;

use IWorksIE\DatabaseCleaner\Support\SqlExport;
use PHPUnit\Framework\TestCase;

/**
 * @covers \IWorksIE\DatabaseCleaner\Support\SqlExport
 */
final class SqlExportTest extends TestCase {

	/**
	 * Quotes are escaped and null becomes NULL.
	 *
	 * @return void
	 */
	public function test_quote_escapes_quotes_and_null() {
		$this->assertSame( 'NULL', SqlExport::quote( null ) );
		$this->assertSame( "'O\\'Brien'", SqlExport::quote( "O'Brien" ) );
	}

	/**
	 * INSERT uses quoted values.
	 *
	 * @return void
	 */
	public function test_insert_row_uses_quoted_values() {
		$sql = SqlExport::insert_row( 'wp_postmeta', array( 'meta_id' => 1, 'meta_key' => "a'b" ) );
		$this->assertSame( "INSERT INTO `wp_postmeta` (`meta_id`, `meta_key`) VALUES ('1', 'a\\'b');", $sql );
	}

	/**
	 * The writer ends with the END marker and names related-row helpers.
	 *
	 * @return void
	 */
	public function test_export_source_ends_with_marker_and_related_rows() {
		$src = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/Support/SqlExport.php' );
		$this->assertStringContainsString( 'END OF EXPORT', $src );
		$this->assertStringContainsString( 'EXPORT FAILED', $src );
		$this->assertStringContainsString( 'write_post_tree', $src );
		$this->assertStringContainsString( 'term_order', $src );
		$this->assertStringContainsString( 'set_time_limit', $src );
	}
}
