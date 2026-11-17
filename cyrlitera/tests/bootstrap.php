<?php
/**
 * PHPUnit bootstrap.
 *
 * @package Cyrlitera
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );

$GLOBALS['wctr_test_locale']              = 'en_US';
$GLOBALS['wctr_test_custom_symbols_pack'] = '';
$GLOBALS['wctr_test_is_admin']            = false;
$GLOBALS['wctr_test_peak_memory']         = 0;
$GLOBALS['wctr_test_can_manage']          = false;
$GLOBALS['wctr_test_permission_checks']   = 0;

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
