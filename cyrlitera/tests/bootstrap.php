<?php
/**
 * PHPUnit bootstrap.
 *
 * @package Cyrlitera
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'OBJECT', 'OBJECT' );

$GLOBALS['wp_version'] = '7.2';

$GLOBALS['wctr_test_locale']              = 'en_US';
$GLOBALS['wctr_test_custom_symbols_pack'] = '';
$GLOBALS['wctr_test_is_admin']            = false;
$GLOBALS['wctr_test_peak_memory']         = 0;
$GLOBALS['wctr_test_can_manage']          = false;
$GLOBALS['wctr_test_permission_checks']   = 0;

/** Record hook registrations in the isolated test environment. */
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ): void {
	$GLOBALS['wctr_test_hooks'][ $hook ][] = [ $callback, $priority, $accepted_args ];
}

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ): void {
	add_filter( $hook, $callback, $priority, $accepted_args );
}

/** Active plugins come from the bulk slug fixture's list; none by default. */
function is_plugin_active( $plugin ): bool {
	return in_array( $plugin, $GLOBALS['wctr_bulk_plugins'] ?? [], true );
}

function get_post_type_object( $type ) {
	return (object) [ 'query_var' => 'book' === $type ? 'book' : false, 'hierarchical' => false ];
}

/** Minimal query state for exercising pre_get_posts callbacks. */
class WP_Query {
	public array $query_vars;
	public array $posts = [];

	public function __construct( array $args = [] ) {
		$this->query_vars = $args;
		if ( isset( $GLOBALS['wctr_test_query_results'] ) && 'ids' === ( $args['fields'] ?? '' ) ) {
			foreach ( $GLOBALS['wctr_test_hooks']['pre_get_posts'] ?? [] as $hook ) {
				$hook[0]( $this );
			}
			$this->posts = ( $GLOBALS['wctr_test_query_results'] )( $this->query_vars );
		}
	}

	public function get( $key ) {
		return $this->query_vars[ $key ] ?? '';
	}

	public function set( $key, $value ): void {
		$this->query_vars[ $key ] = $value;
	}

	public function parse_tax_query( string $slug ): string {
		return WCTR_Helper::sanitizeTitle( $slug );
	}
}

class WP_Term_Query {
	public array $query_vars = [];
	public array $terms = [];

	public function __construct( array $args = [] ) {
		$this->query_vars = $args;
		if ( isset( $GLOBALS['wctr_test_term_results'] ) ) {
			foreach ( $GLOBALS['wctr_test_hooks']['pre_get_terms'] ?? [] as $hook ) {
				$hook[0]( $this );
			}
			$this->query_vars['slug'] = array_map( [ $this, 'get_terms' ], (array) ( $this->query_vars['slug'] ?? [] ) );
			$this->terms = ( $GLOBALS['wctr_test_term_results'] )( $this->query_vars );
		}
	}

	public function get_terms( string $slug ): string {
		return WCTR_Helper::sanitizeTitle( $slug );
	}
}

/** Expose the value sanitized before the core term existence query. */
function term_exists( string $slug, string $taxonomy = '', $parent = null ) {
	$slug = WCTR_Helper::sanitizeTitle( $slug );
	if ( isset( $GLOBALS['wctr_test_term_results'] ) ) {
		if ( version_compare( $GLOBALS['wp_version'], '6.0', '<' ) ) {
			$legacy_args = [ 'slug' => [ $slug ], 'parent' => $taxonomy && is_numeric( $parent ) ? (int) $parent : null, 'hide_empty' => false, 'fields' => 'ids' ];
			if ( '' !== $taxonomy ) {
				$legacy_args['taxonomy'] = $taxonomy;
			}
			$results = ( $GLOBALS['wctr_test_term_results'] )( $legacy_args );
			return $results[0] ?? null;
		}
		$query = new WP_Term_Query( [ 'slug' => $slug, 'taxonomy' => $taxonomy, 'parent' => $parent, 'hide_empty' => false ] );
		return $query->terms[0] ?? null;
	}
	return $slug;
}

/** Expose the path segment sanitized before the core category query. */
function get_category_by_path( string $slug, bool $full_match = true, $output = OBJECT ) {
	$parts = explode( '/', trim( $slug, '/' ) );
	$parts = array_map( [ 'WCTR_Helper', 'sanitizeTitle' ], $parts );
	$path = implode( '/', $parts );
	if ( isset( $GLOBALS['wctr_test_category_paths'] ) ) {
		return in_array( $path, $GLOBALS['wctr_test_category_paths'], true ) ? $path : null;
	}
	return $path;
}

function wp_get_custom_css_post( string $stylesheet = '' ) {
	$slug = WCTR_Helper::sanitizeTitle( $stylesheet );
	if ( isset( $GLOBALS['wctr_test_query_results'] ) ) {
		$query = new WP_Query( [
			'post_type'      => 'custom_css',
			'name'           => $slug,
			'posts_per_page' => 1,
			'fields'         => 'ids',
		] );
		return $query->posts[0] ?? null;
	}
	return $slug;
}

$GLOBALS['wctr_test_sidebars_widgets'] = [];
$GLOBALS['wp_registered_sidebars']    = [];

function wp_get_sidebars_widgets(): array {
	return $GLOBALS['wctr_test_sidebars_widgets'];
}

function is_active_sidebar( $index ): bool {
	$index            = is_int( $index ) ? "sidebar-$index" : WCTR_Helper::sanitizeTitle( $index );
	$sidebars_widgets = wp_get_sidebars_widgets();
	return ! empty( $sidebars_widgets[ $index ] );
}

function dynamic_sidebar( $index = 1 ): string {
	global $wp_registered_sidebars;
	$index = is_int( $index ) ? "sidebar-$index" : WCTR_Helper::sanitizeTitle( $index );
	if ( empty( $wp_registered_sidebars[ $index ] ) ) {
		foreach ( (array) $wp_registered_sidebars as $key => $value ) {
			if ( WCTR_Helper::sanitizeTitle( $value['name'] ) === $index ) {
				return (string) $key;
			}
		}
		return '';
	}
	return (string) $index;
}

/** Run the registered sanitize_title filters in save context, as the REST slug parameter does before WordPress 6.1. */
function wp_parse_slug_list( array $list ): array {
	return array_map( static function ( string $slug ): string {
		foreach ( $GLOBALS['wctr_test_hooks']['sanitize_title'] ?? [] as $hook ) {
			$slug = $hook[0]( $slug, $slug, 'save' );
		}
		return $slug;
	}, $list );
}

/** Expose save-context sanitization from the core ability's normalization frame. */
class WP_Abilities_Content {
	public function normalize_slugs( string $slug, bool $force ): string {
		return $force ? ( new WCTR_Test_Slug_Configurate( true ) )->forceSanitizeTitle( $slug, $slug ) : WCTR_Helper::sanitizeTitle( $slug );
	}
}

/**
 * Return the admin context configured by the current test.
 *
 * Also records the memory in use, since WCTR_Helper::sanitizeTitle() calls this while its backtrace is held.
 *
 * @return bool
 */
function is_admin(): bool {
	$GLOBALS['wctr_test_peak_memory'] = max( $GLOBALS['wctr_test_peak_memory'], memory_get_usage() );

	return $GLOBALS['wctr_test_is_admin'];
}

/**
 * Sanitize a title from a wp_insert_term() frame, as core does when inserting a term.
 *
 * @param string $term Term name.
 * @return string
 */
function wp_insert_term( string $term ): string {
	return WCTR_Helper::sanitizeTitle( $term );
}

/**
 * Stand-in exposing the sanitized path segments from core's page lookup frame.
 *
 * @param string          $page_path Page path.
 * @param string          $output Output format (unused).
 * @param string|string[] $post_type Post types to search.
 * @return string[]|null
 */
function get_page_by_path( string $page_path, $output = OBJECT, $post_type = 'page' ): ?array {
	$page_path = rawurlencode( urldecode( $page_path ) );
	$page_path = str_replace( [ '%2F', '%20' ], [ '/', ' ' ], $page_path );
	$parts     = explode( '/', trim( $page_path, '/' ) );

	$parts = array_map( [ 'WCTR_Helper', 'sanitizeTitle' ], $parts );
	if ( isset( $GLOBALS['wctr_test_page_paths'] ) ) {
		foreach ( (array) $post_type as $type ) {
			if ( in_array( implode( '/', $parts ), $GLOBALS['wctr_test_page_paths'][ $type ] ?? [], true ) ) {
				return $parts;
			}
		}
		return null;
	}

	return $parts;
}

/**
 * Stand-in for core's WP class; only its query_posts() frame matters to WCTR_Helper::sanitizeTitle().
 */
class WP {

	/**
	 * Sanitize a title from a WP::query_posts() frame, as the main query does.
	 *
	 * @param string $title Queried title.
	 * @return string
	 */
	public function query_posts( string $title ): string {
		return WCTR_Helper::sanitizeTitle( $title );
	}
}

/**
 * Return the locale configured by the current test.
 *
 * @return string
 */
function get_locale() {
	return $GLOBALS['wctr_test_locale'];
}

/**
 * Return an unmodified value in the isolated unit-test environment.
 *
 * @param string $hook_name Filter name.
 * @param mixed  $value     Filtered value.
 * @param mixed  ...$args   Additional filter arguments.
 * @return mixed
 */
function apply_filters( $hook_name, $value, ...$args ) {
	unset( $hook_name, $args );
	return $value;
}

/**
 * Minimal plugin option provider used by WCTR_Helper.
 */
class WCTR_Test_Plugin_App {

	/**
	 * Return whether the current test user can manage the plugin.
	 *
	 * @return bool
	 */
	public function current_user_can(): bool {
		++$GLOBALS['wctr_test_permission_checks'];

		return $GLOBALS['wctr_test_can_manage'];
	}

	/**
	 * Return a test option.
	 *
	 * @param string $option_name Option name.
	 * @return string
	 */
	public function getPopulateOption( $option_name ) {
		if ( 'custom_symbols_pack' === $option_name ) {
			return $GLOBALS['wctr_test_custom_symbols_pack'];
		}

		return '';
	}
}

/**
 * Minimal plugin singleton used by WCTR_Helper.
 */
class WCTR_Plugin {

	/**
	 * Return the isolated plugin option provider.
	 *
	 * @return WCTR_Test_Plugin_App
	 */
	public static function app() {
		return new WCTR_Test_Plugin_App();
	}
}

require_once dirname( __DIR__ ) . '/includes/class-helpers.php';
require_once dirname( __DIR__ ) . '/libs/factory/templates/includes/class-configurate.php';
require_once dirname( __DIR__ ) . '/includes/classes/class-configurate-cyrlitera.php';

class WCTR_Test_Slug_Configurate extends WCTR_ConfigurateCyrlitera {
	private bool $force;

	public function __construct( bool $force ) {
		$this->force = $force;
	}

	public function getPopulateOption( $name, $default = false ) {
		return 'use_transliteration' === $name || ( 'use_force_transliteration' === $name && $this->force );
	}

	protected function wpForoIsActivated() {
		return false;
	}
}
