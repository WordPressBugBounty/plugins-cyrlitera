<?php
/** @package Cyrlitera */

use PHPUnit\Framework\TestCase;

final class AbilitySlugLookupTest extends TestCase {
	/** @dataProvider lookup_modes */
	public function test_ability_preserves_requested_slug_until_query_resolution( bool $force, bool $original_exists ): void {
		$GLOBALS['wctr_test_locale'] = 'ru_RU';
		$GLOBALS['wctr_test_hooks'] = [];
		( new WCTR_Test_Slug_Configurate( $force ) )->registerActionsAndFilters();
		$GLOBALS['wctr_test_query_results'] = static function ( array $args ) use ( $original_exists ): array {
			return $original_exists && in_array( 'о-компании', $args['post_name__in'], true ) ? [ 10 ] : [];
		};
		try {
			$slug = ( new WP_Abilities_Content() )->normalize_slugs( 'о-компании', $force );
			$this->assertSame( 'о-компании', $slug );
			$query = new WP_Query( [ 'post_name__in' => [ $slug ] ] );
			foreach ( $GLOBALS['wctr_test_hooks']['pre_get_posts'] as $hook ) {
				$hook[0]( $query );
			}
			$this->assertSame( [ $original_exists ? 'о-компании' : 'o-kompanii' ], $query->get( 'post_name__in' ) );
		} finally {
			unset( $GLOBALS['wctr_test_query_results'] );
			$GLOBALS['wctr_test_hooks'] = [];
		}
	}

	public static function lookup_modes(): array {
		return [ 'normal original' => [ false, true ], 'force original' => [ true, true ], 'normal converted' => [ false, false ], 'force converted' => [ true, false ] ];
	}
}
