<?php
/**
 * Tests for the sanitize_title callback.
 *
 * @package Cyrlitera
 */

use PHPUnit\Framework\TestCase;

/**
 * Test WCTR_Helper::sanitizeTitle() in its caller contexts.
 */
final class SanitizeTitleTest extends TestCase {

	/**
	 * Reset the isolated plugin state before each test.
	 */
	protected function setUp(): void {
		$GLOBALS['wctr_test_locale']              = 'ru_RU';
		$GLOBALS['wctr_test_custom_symbols_pack'] = '';
		$GLOBALS['wctr_test_is_admin']            = false;
		$GLOBALS['wctr_test_peak_memory']         = 0;
	}

	/**
	 * Remove the database stand-in.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
	}

	/**
	 * Titles are transliterated outside query and term contexts.
	 */
	public function test_title_is_transliterated(): void {
		$this->assertSame( 'Privet-mir', WCTR_Helper::sanitizeTitle( 'Привет мир' ) );
	}

	/**
	 * Frontend queries keep the original title so Cyrillic slugs still resolve.
	 */
	public function test_frontend_query_keeps_original_title(): void {
		$this->assertSame( 'Привет мир', ( new WP() )->query_posts( 'Привет мир' ) );
	}

	/**
	 * Page lookups preserve each stored slug before the main query runs.
	 *
	 * @dataProvider cyrillic_page_paths
	 * @param string $path Page path.
	 */
	public function test_frontend_page_lookup_keeps_original_slugs( string $path ): void {
		$parts = array_map( 'rawurlencode', explode( '/', urldecode( $path ) ) );

		$this->assertSame( $parts, get_page_by_path( $path ) );

		$GLOBALS['wctr_test_is_admin'] = true;
		$this->assertSame( $parts, get_page_by_path( $path ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function cyrillic_page_paths(): array {
		return [
			'cyrillic page'       => [ 'о-компании' ],
			'encoded page'        => [ rawurlencode( 'о-компании' ) ],
			'cyrillic hierarchy'  => [ 'компания/контакты' ],
			'mixed hierarchy'     => [ 'company/' . rawurlencode( 'контакты' ) ],
		];
	}

	/**
	 * Admin queries are still transliterated.
	 */
	public function test_admin_query_transliterates_title(): void {
		$GLOBALS['wctr_test_is_admin'] = true;

		$this->assertSame( 'Privet-mir', ( new WP() )->query_posts( 'Привет мир' ) );
	}

	/**
	 * Inserting a term with an existing name reuses that term's slug.
	 */
	public function test_inserted_term_reuses_existing_slug(): void {
		$GLOBALS['wpdb'] = new class() {

			/**
			 * Terms table name.
			 *
			 * @var string
			 */
			public string $terms = 'wp_terms';

			/**
			 * Build the query with its single placeholder filled in.
			 *
			 * @param string $query Query with a %s placeholder.
			 * @param string $name  Term name.
			 * @return string
			 */
			public function prepare( string $query, string $name ): string {
				return str_replace( '%s', "'" . $name . "'", $query );
			}

			/**
			 * Return the stored slug for the one known term name.
			 *
			 * @param string $query Prepared query.
			 * @return string|null
			 */
			public function get_var( string $query ): ?string {
				return "SELECT slug FROM wp_terms WHERE name = 'Привет мир'" === $query ? 'privet-mir-2' : null;
			}
		};

		$this->assertSame( 'privet-mir-2', wp_insert_term( 'Привет мир' ) );
	}

	/**
	 * Collecting the caller context must not copy every caller's arguments.
	 */
	public function test_caller_arguments_are_not_copied(): void {
		$arguments = array_fill( 0, 100000, 'x' );

		$bytes = $this->sanitize_title_with_caller_arguments( 'Привет мир', ...$arguments );

		$this->assertLessThan( count( $arguments ), $bytes );
	}

	/**
	 * Sanitize a title from a frame holding extra arguments.
	 *
	 * @param string $title Title to sanitize.
	 * @return int Bytes held while the caller context was inspected.
	 */
	private function sanitize_title_with_caller_arguments( string $title ): int {
		$before                           = memory_get_usage();
		$GLOBALS['wctr_test_peak_memory'] = $before;

		WCTR_Helper::sanitizeTitle( $title );

		return $GLOBALS['wctr_test_peak_memory'] - $before;
	}
}
