<?php
/**
 * SQL export escaping (DC4).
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
	 * @return void
	 */
	public function test_quote_escapes_quotes_and_null() {
		$this->assertSame( 'NULL', SqlExport::quote( null ) );
		$this->assertSame( "'O\\'Brien'", SqlExport::quote( "O'Brien" ) );
	}

	/**
	 * @return void
	 */
	public function test_insert_row_uses_quoted_values() {
		$sql = SqlExport::insert_row( 'wp_postmeta', array( 'meta_id' => 1, 'meta_key' => "a'b" ) );
		$this->assertSame( "INSERT INTO `wp_postmeta` (`meta_id`, `meta_key`) VALUES ('1', 'a\\'b');", $sql );
	}
}
