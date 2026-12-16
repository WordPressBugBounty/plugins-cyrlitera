<?php
/** @package Cyrlitera */

use PHPUnit\Framework\TestCase;

final class TermSlugLookupTest extends TestCase {
	/** @dataProvider term_lookup_paths */
	public function test_admin_term_lookup_preserves_stored_slug( callable $lookup ): void {
		$GLOBALS['wctr_test_is_admin'] = true;
		$GLOBALS['wctr_test_locale'] = 'ru_RU';
		$slug = strtolower( rawurlencode( 'новости-тег' ) );
		try {
			$this->assertSame( $slug, $lookup( $slug ) );
			$this->assertSame( 'novosti-teg', WCTR_Helper::sanitizeTitle( $slug ) );
		} finally {
			$GLOBALS['wctr_test_is_admin'] = false;
		}
	}

	public static function term_lookup_paths(): array {
		return [
			'term query' => [ [ new WP_Term_Query(), 'get_terms' ] ],
			'admin tag query' => [ [ new WP_Query(), 'parse_tax_query' ] ],
			'term existence' => [ 'term_exists' ],
			'category path' => [ 'get_category_by_path' ],
		];
	}
}
