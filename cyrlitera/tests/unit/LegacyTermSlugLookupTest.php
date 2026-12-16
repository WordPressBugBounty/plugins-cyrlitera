<?php
/** @package Cyrlitera */

use PHPUnit\Framework\TestCase;

final class LegacyTermSlugLookupTest extends TestCase {
	/** @dataProvider legacy_modes */
	public function test_direct_sql_lookup_preserves_original_before_converted_term( string $version, bool $force ): void {
		$GLOBALS['wp_version'] = $version;
		$GLOBALS['wctr_test_locale'] = 'ru_RU';
		$GLOBALS['wctr_test_hooks'] = [];
		( new WCTR_Test_Slug_Configurate( $force ) )->registerActionsAndFilters();
		$stored = [ 'novosti-teg' => 13 ];
		$GLOBALS['wctr_test_term_results'] = static function ( array $args ) use ( &$stored ): array {
			if ( ( isset( $args['taxonomy'] ) && 'post_tag' !== $args['taxonomy'] ) || ( isset( $args['parent'] ) && 7 !== $args['parent'] ) ) {
				return [];
			}
			$matches = array_intersect_key( $stored, array_flip( array_map( 'urldecode', $args['slug'] ) ) );
			return 'slugs' === $args['fields'] ? array_keys( $matches ) : array_values( $matches );
		};
		try {
			$this->assertSame( 13, term_exists( 'новости-тег' ) );
			$this->assertSame( 13, term_exists( 'новости-тег', '', 8 ) );
			$this->assertSame( 13, term_exists( 'новости-тег', 'post_tag', 7 ) );
			$this->assertSame( 13, term_exists( rawurlencode( 'новости-тег' ), 'post_tag', '7' ) );
			$stored['новости-тег'] = 14;
			$this->assertSame( 14, term_exists( 'новости-тег', 'post_tag', 7 ) );
			$this->assertNull( term_exists( 'новости-тег', 'category', 7 ) );
			$this->assertNull( term_exists( 'новости-тег', 'post_tag', 8 ) );
			$this->assertSame( 14, term_exists( 'новости-тег', '', 8 ) );
			$this->assertNull( term_exists( 'нет-термина', 'post_tag' ) );
			$this->assertSame( 'novosti-teg', WCTR_Helper::sanitizeTitle( 'новости-тег' ) );
		} finally {
			$GLOBALS['wp_version'] = '7.2';
			$GLOBALS['wctr_test_hooks'] = [];
			unset( $GLOBALS['wctr_test_term_results'] );
		}
	}

	public static function legacy_modes(): array {
		return [
			'5.6 normal' => [ '5.6', false ],
			'5.6 force' => [ '5.6', true ],
			'5.9 normal' => [ '5.9', false ],
			'5.9 force' => [ '5.9', true ],
		];
	}
}
