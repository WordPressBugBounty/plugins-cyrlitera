<?php
/** @package Cyrlitera */

use PHPUnit\Framework\TestCase;

final class ThemeAndSidebarLookupTest extends TestCase {
	protected function tearDown(): void {
		unset( $GLOBALS['wctr_test_hooks'], $GLOBALS['wctr_test_query_results'] );
		$GLOBALS['wctr_test_sidebars_widgets'] = [];
		$GLOBALS['wp_registered_sidebars']    = [];
	}

	public function test_custom_css_lookup_uses_original_before_transliteration(): void {
		$GLOBALS['wctr_test_hooks']  = [];
		$GLOBALS['wctr_test_locale'] = 'ru_RU';
		$existing                    = [ 'moja-tema' => 41 ];

		$GLOBALS['wctr_test_query_results'] = static function ( array $args ) use ( &$existing ): array {
			$slug = urldecode( (string) ( $args['name'] ?? '' ) );
			return isset( $existing[ $slug ] ) ? [ $existing[ $slug ] ] : [];
		};

		( new WCTR_Test_Slug_Configurate( false ) )->registerActionsAndFilters();

		$this->assertSame( 41, wp_get_custom_css_post( 'моя-тема' ) );

		$existing['моя-тема'] = 42;
		$this->assertSame( 42, wp_get_custom_css_post( 'моя-тема' ) );
		$this->assertSame( 'moja-tema', WCTR_Helper::sanitizeTitle( 'моя-тема' ) );
	}

	public function test_sidebar_lookups_preserve_original_registered_id_before_transliteration(): void {
		$GLOBALS['wctr_test_locale'] = 'ru_RU';
		$encoded_id                  = strtolower( rawurlencode( 'сайдбар' ) );

		$GLOBALS['wctr_test_sidebars_widgets'] = [
			$encoded_id => [ 'text-1' ],
			'sajdbar'   => [ 'text-2' ],
		];
		$GLOBALS['wp_registered_sidebars'] = [
			$encoded_id => [ 'id' => $encoded_id, 'name' => 'Left Sidebar' ],
			'by-name'   => [ 'id' => 'by-name', 'name' => 'Правый сайдбар' ],
		];

		$this->assertTrue( is_active_sidebar( $encoded_id ) );
		$this->assertSame( $encoded_id, dynamic_sidebar( $encoded_id ) );
		$this->assertSame( 'by-name', dynamic_sidebar( 'Правый сайдбар' ) );

		unset( $GLOBALS['wctr_test_sidebars_widgets'][ $encoded_id ] );
		$this->assertTrue( is_active_sidebar( $encoded_id ) );
		$this->assertSame( 'sajdbar', WCTR_Helper::sanitizeTitle( $encoded_id ) );
	}
}
