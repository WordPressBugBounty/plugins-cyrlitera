<?php
/**
 * Tests for link transliteration.
 *
 * @package Cyrlitera
 */

use PHPUnit\Framework\TestCase;

/**
 * Test the public transliteration helper.
 */
final class TransliterationTest extends TestCase {

	/**
	 * Reset the isolated plugin state before each test.
	 */
	protected function setUp(): void {
		$GLOBALS['wctr_test_locale']              = 'sr_RS';
		$GLOBALS['wctr_test_custom_symbols_pack'] = '';
	}

	/**
	 * Cyrillic Je must be preserved in generated Latin links.
	 */
	public function test_cyrillic_je_is_transliterated_in_links() {
		$this->assertSame( 'J', WCTR_Helper::transliterate( 'Ј' ) );
		$this->assertSame( 'j', WCTR_Helper::transliterate( 'ј' ) );
		$this->assertSame( 'Jabuka-jezik', WCTR_Helper::transliterate( 'Јабука језик' ) );
	}
}
