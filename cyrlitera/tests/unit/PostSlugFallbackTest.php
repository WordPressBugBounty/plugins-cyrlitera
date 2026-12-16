<?php
/** @package Cyrlitera */

use PHPUnit\Framework\TestCase;

final class PostSlugFallbackTest extends TestCase {
	protected function tearDown(): void {
		unset( $GLOBALS['wctr_test_hooks'], $GLOBALS['wctr_test_query_results'] );
	}

	/** @dataProvider slug_selectors */
	public function test_slug_query_uses_original_before_transliteration( string $field, $requested, $expected ): void {
		$GLOBALS['wctr_test_hooks'] = [];
		$GLOBALS['wctr_test_is_admin'] = false;
		$GLOBALS['wctr_test_locale'] = 'ru_RU';
		$existing = [ 'привет-мир' ];
		$GLOBALS['wctr_test_query_results'] = function ( $args ) use ( &$existing, $field ) {
			$this->assertSame( '', $args['post_status'] );
			$slug = (array) $args[ $field ];
			return in_array( urldecode( $slug[0] ), $existing, true ) ? [ 1 ] : [];
		};
		( new WCTR_Test_Slug_Configurate( false ) )->registerActionsAndFilters();
		$query = new WP_Query( [ $field => $requested, 'post_type' => 'book' === $field ? 'book' : 'post', 'post_status' => '', 'paged' => 2 ] );
		foreach ( $GLOBALS['wctr_test_hooks']['pre_get_posts'] ?? [] as $hook ) {
			$hook[0]( $query );
		}
		$this->assertSame( $expected, $query->get( $field ) );
		$existing = array_map( 'urldecode', (array) $requested );
		$query->set( $field, $requested );
		foreach ( $GLOBALS['wctr_test_hooks']['pre_get_posts'] ?? [] as $hook ) {
			$hook[0]( $query );
		}
		$this->assertSame( $requested, $query->get( $field ) );
		$this->assertSame( 2, $query->get( 'paged' ) );
	}

	public static function slug_selectors(): array {
		return [
			'post name' => [ 'name', 'новость-дня', 'novost-dnja' ],
			'encoded post name' => [ 'name', rawurlencode( 'новость-дня' ), 'novost-dnja' ],
			'REST slug list' => [ 'post_name__in', [ 'новость-дня', 'привет-мир' ], [ 'novost-dnja', 'привет-мир' ] ],
			'attachment name' => [ 'attachment', 'новость-дня', 'novost-dnja' ],
			'custom post type query variable' => [ 'book', 'новость-дня', 'novost-dnja' ],
		];
	}
}
