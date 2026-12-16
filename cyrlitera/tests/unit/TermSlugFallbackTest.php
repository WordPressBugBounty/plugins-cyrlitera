<?php
/** @package Cyrlitera */

use PHPUnit\Framework\TestCase;

final class TermSlugFallbackTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['wctr_test_locale'] = 'ru_RU';
		$GLOBALS['wctr_test_hooks'] = [];
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wctr_test_term_results'], $GLOBALS['wctr_test_category_paths'] );
		$GLOBALS['wctr_test_hooks'] = [];
	}

	/** @dataProvider modes */
	public function test_term_exists_keeps_original_before_converted_slug( bool $force ): void {
		( new WCTR_Test_Slug_Configurate( $force ) )->registerActionsAndFilters();
		$stored = [ 'novosti-teg' => 13 ];
		$GLOBALS['wctr_test_term_results'] = static function ( array $args ) use ( &$stored ): array {
			if ( 'post_tag' !== $args['taxonomy'] || 7 !== $args['parent'] || $args['hide_empty'] ) {
				return [];
			}
			return array_values( array_intersect_key( $stored, array_flip( array_map( 'urldecode', $args['slug'] ) ) ) );
		};
		$this->assertSame( 13, term_exists( 'новости-тег', 'post_tag', 7 ) );
		$stored['новости-тег'] = 14;
		$this->assertSame( 14, term_exists( 'новости-тег', 'post_tag', 7 ) );
		$this->assertNull( term_exists( 'новости-тег', 'category', 7 ) );
		$this->assertNull( term_exists( 'новости-тег', 'post_tag', 8 ) );
	}

	/** @dataProvider modes */
	public function test_term_slug_list_resolves_each_alias_without_changing_pagination( bool $force ): void {
		( new WCTR_Test_Slug_Configurate( $force ) )->registerActionsAndFilters();
		$GLOBALS['wctr_test_term_results'] = static function ( array $args ): array {
			return in_array( 'новости-тег', array_map( 'urldecode', $args['slug'] ), true ) ? [ 14 ] : [];
		};
		$query = new WP_Term_Query( [ 'slug' => [ 'новости-тег', 'рубрика' ], 'number' => 10, 'offset' => 20 ] );
		$this->assertSame( [ 'новости-тег', 'rubrika' ], $query->query_vars['slug'] );
		$this->assertSame( 10, $query->query_vars['number'] );
		$this->assertSame( 20, $query->query_vars['offset'] );
	}

	/** @dataProvider category_paths */
	public function test_category_path_preserves_full_original_before_fallback( string $path, string $converted ): void {
		$GLOBALS['wctr_test_category_paths'] = [ $converted, 'other/тег' ];
		$this->assertSame( $converted, get_category_by_path( $path ) );
		$GLOBALS['wctr_test_category_paths'][] = $path;
		$this->assertSame( $path, get_category_by_path( $path ) );
	}

	public static function modes(): array {
		return [ 'normal' => [ false ], 'force' => [ true ] ];
	}

	public static function category_paths(): array {
		return [ 'flat' => [ 'рубрика', 'rubrika' ], 'nested' => [ 'рубрика/тег', 'rubrika/teg' ] ];
	}
}
