<?php
/**
 * PHPUnit bootstrap.
 *
 * @package Cyrlitera
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );

$GLOBALS['wctr_test_locale']              = 'en_US';
$GLOBALS['wctr_test_custom_symbols_pack'] = '';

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
