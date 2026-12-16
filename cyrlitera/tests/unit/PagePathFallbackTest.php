<?php
/**
 * Tests for original and converted page-path lookup precedence.
 *
 * @package Cyrlitera
 */

use PHPUnit\Framework\TestCase;

final class PagePathFallbackTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['wctr_test_locale'] = 'ru_RU';
		$GLOBALS['wctr_test_custom_symbols_pack'] = '';
		$GLOBALS['wctr_test_is_admin'] = false;
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wctr_test_page_paths'] );
		$GLOBALS['wctr_test_is_admin'] = false;
	}

	/**
	 * @dataProvider converted_page_paths
	 * @param string $path Requested path.
	 * @param string $stored_path Converted stored path.
	 * @param string|string[] $post_type Requested post types.
	 */
	public function test_page_lookup_falls_back_to_converted_path( string $path, string $stored_path, $post_type ): void {
		$GLOBALS['wctr_test_page_paths'] = [
			'page' => [ 'other/' . rawurlencode( 'контакты' ) ],
			'book' => [],
		];
		foreach ( (array) $post_type as $type ) {
			$GLOBALS['wctr_test_page_paths'][ $type ][] = $stored_path;
		}

		$this->assertSame( explode( '/', $stored_path ), get_page_by_path( $path, OBJECT, $post_type ) );
		$GLOBALS['wctr_test_is_admin'] = true;
		$this->assertSame( explode( '/', $stored_path ), get_page_by_path( $path, OBJECT, $post_type ) );

		$original_parts = array_map( 'rawurlencode', explode( '/', urldecode( $path ) ) );
		foreach ( (array) $post_type as $type ) {
			$GLOBALS['wctr_test_page_paths'][ $type ][] = implode( '/', $original_parts );
		}
		$this->assertSame( $original_parts, get_page_by_path( $path, OBJECT, $post_type ) );
	}

	/**
	 * @return array<string, array{string, string, string|string[]}>
	 */
	public static function converted_page_paths(): array {
		return [
			'flat page'        => [ 'о-компании', 'o-kompanii', 'page' ],
			'nested page'      => [ 'компания/контакты', 'kompanija/kontakty', 'page' ],
			'encoded page'     => [ rawurlencode( 'о-компании' ), 'o-kompanii', 'page' ],
			'custom type'      => [ 'компания/контакты', 'kompanija/kontakty', 'book' ],
			'exact type list'  => [ 'компания/контакты', 'kompanija/kontakty', [ 'book' ] ],
		];
	}

}
