<?php
/**
 * Tests for stored-slug query sanitization.
 *
 * @package Cyrlitera
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/libs/factory/templates/includes/class-configurate.php';
require_once dirname( __DIR__, 2 ) . '/includes/classes/class-configurate-cyrlitera.php';

/**
 * The escaped slugs in these tests already have core's final dash format.
 *
 * @param string $title Escaped slug.
 * @return string
 */
function sanitize_title_with_dashes( $title ) {
	return $title;
}

final class SlugQueryTest extends TestCase {

	/** @dataProvider registration_modes */
	public function test_slug_filter_receives_query_context( bool $force ): void {
		$GLOBALS['wctr_test_hooks'] = [];
		$GLOBALS['wctr_test_is_admin'] = false;
		$configurate = new WCTR_Test_Slug_Configurate( $force );
		$configurate->registerActionsAndFilters();

		$this->assertSame( 3, $GLOBALS['wctr_test_hooks']['sanitize_title'][0][2] );
		$this->assertSame( $force ? [ $configurate, 'forceSanitizeTitle' ] : 'WCTR_Helper::sanitizeTitle', $GLOBALS['wctr_test_hooks']['sanitize_title'][0][0] );
	}

	public static function registration_modes(): array {
		return [ 'normal' => [ false ], 'force' => [ true ] ];
	}

	/**
	 * @dataProvider slug_queries
	 * @param string $slug Stored slug.
	 * @param bool $admin Whether this is an admin query.
	 * @param bool $force Whether force mode handles the filter.
	 */
	public function test_query_context_preserves_stored_slug( string $slug, bool $admin, bool $force ): void {
		$GLOBALS['wctr_test_locale'] = 'ru_RU';
		$GLOBALS['wctr_test_custom_symbols_pack'] = '';
		$GLOBALS['wctr_test_is_admin'] = $admin;
		$configurate = ( new ReflectionClass( WCTR_ConfigurateCyrlitera::class ) )->newInstanceWithoutConstructor();

		try {
			$result = $force ? $configurate->forceSanitizeTitle( $slug, $slug, 'query' ) : WCTR_Helper::sanitizeTitle( $slug, $slug, 'query' );
			$this->assertSame( $slug, $result );
			$saved = $force ? $configurate->forceSanitizeTitle( $slug, $slug, 'save' ) : WCTR_Helper::sanitizeTitle( $slug, $slug, 'save' );
			$this->assertSame( WCTR_Helper::transliterate( $slug ), $saved );
		} finally {
			$GLOBALS['wctr_test_is_admin'] = false;
		}
	}

	/**
	 * @return array<string, array{string, bool, bool}>
	 */
	public static function slug_queries(): array {
		$page = strtolower( rawurlencode( 'о-компании' ) );
		$post = strtolower( rawurlencode( 'привет-мир' ) );
		return [
			'page query'        => [ $page, false, false ],
			'post query'        => [ $post, false, false ],
			'admin page query'  => [ $page, true, false ],
			'admin post query'  => [ $post, true, false ],
			'force page query'  => [ $page, false, true ],
			'force post query'  => [ $post, false, true ],
			'force admin query' => [ $post, true, true ],
		];
	}
}
