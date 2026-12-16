<?php
/**
 * Tests for page template bootstrap asset requests and uncached enqueuing.
 *
 * @package Cyrlitera
 */

namespace WBCR\Factory_Templates_134\Pages {
	if ( ! class_exists( PageBase::class ) ) {
		/**
		 * Minimal page base used by the isolated template asset test.
		 */
		class PageBase {
		}
	}
}

namespace {
	use PHPUnit\Framework\TestCase;

	if ( ! defined( 'FACTORY_TEMPLATES_134_URL' ) ) {
		define( 'FACTORY_TEMPLATES_134_URL', 'https://example.com/libs/factory/templates' );
	}
	if ( ! defined( 'FACTORY_BOOTSTRAP_482_DIR' ) ) {
		define( 'FACTORY_BOOTSTRAP_482_DIR', dirname( __DIR__, 2 ) . '/libs/factory/bootstrap' );
	}
	if ( ! defined( 'FACTORY_BOOTSTRAP_482_URL' ) ) {
		define( 'FACTORY_BOOTSTRAP_482_URL', 'https://example.com/libs/factory/bootstrap' );
	}
	if ( ! defined( 'FACTORY_FLAT_ADMIN' ) ) {
		define( 'FACTORY_FLAT_ADMIN', true );
	}

	if ( ! function_exists( 'add_action' ) ) {
		/**
		 * No-op hook registration stub.
		 *
		 * @param string   $hook     Hook name.
		 * @param callable $callback Callback.
		 */
		function add_action( $hook, $callback ): void {
			unset( $hook, $callback );
		}
	}
	if ( ! function_exists( 'add_filter' ) ) {
		/**
		 * No-op filter registration stub.
		 *
		 * @param string   $hook     Hook name.
		 * @param callable $callback Callback.
		 */
		function add_filter( $hook, $callback ): void {
			unset( $hook, $callback );
		}
	}
	if ( ! function_exists( 'sanitize_text_field' ) ) {
		/**
		 * Minimal sanitize_text_field stub.
		 *
		 * @param string $str Input string.
		 * @return string
		 */
		function sanitize_text_field( $str ): string {
			return trim( (string) $str );
		}
	}
	if ( ! function_exists( 'wp_is_writable' ) ) {
		/**
		 * Simulate an unwritable directory so bootstrap falls back to direct enqueues.
		 *
		 * @param string $path Directory path.
		 * @return bool
		 */
		function wp_is_writable( $path ): bool {
			unset( $path );
			return false;
		}
	}
	if ( ! function_exists( 'do_action' ) ) {
		/**
		 * No-op action trigger stub.
		 *
		 * @param string $hook Hook name.
		 * @param mixed  ...$args Arguments.
		 */
		function do_action( $hook, ...$args ): void {
			unset( $hook, $args );
		}
	}
	if ( ! function_exists( 'wp_enqueue_script' ) ) {
		/**
		 * Record enqueued script calls for assertions.
		 *
		 * @param string     $handle Handle.
		 * @param string     $src    Source URL.
		 * @param array|bool $deps   Dependencies.
		 * @param string     $ver    Version.
		 */
		function wp_enqueue_script( $handle, $src = '', $deps = [], $ver = '' ): void {
			$GLOBALS['wctr_test_enqueued_scripts'][] = [
				'handle' => $handle,
				'src'    => $src,
				'deps'   => $deps,
				'ver'    => $ver,
			];
		}
	}
	if ( ! function_exists( 'wp_enqueue_style' ) ) {
		/**
		 * Record enqueued style calls for assertions.
		 *
		 * @param string $handle Handle.
		 * @param string $src    Source URL.
		 * @param array  $deps   Dependencies.
		 * @param string $ver    Version.
		 */
		function wp_enqueue_style( $handle, $src = '', $deps = [], $ver = '' ): void {
			$GLOBALS['wctr_test_enqueued_styles'][] = [
				'handle' => $handle,
				'src'    => $src,
				'deps'   => $deps,
				'ver'    => $ver,
			];
		}
	}

	if ( ! class_exists( 'Wbcr_FactoryPages480_AdminPage' ) ) {
		/**
		 * Minimal admin page base stub.
		 */
		class Wbcr_FactoryPages480_AdminPage {
		}
	}

	if ( ! class_exists( 'Wbcr_Factory480_Plugin' ) ) {
		/**
		 * Minimal plugin stub for bootstrap manager tests.
		 */
		class Wbcr_Factory480_Plugin {

			/**
			 * Return a dummy plugin name.
			 *
			 * @return string
			 */
			public function getPluginName(): string {
				return 'cyrlitera';
			}

			/**
			 * Return a dummy plugin version.
			 *
			 * @return string
			 */
			public function getPluginVersion(): string {
				return '1.3.10';
			}
		}
	}

	/**
	 * Recorder for script/style asset list requests.
	 */
	class WCTR_Test_Asset_List {

		/**
		 * Requested bootstrap handles.
		 *
		 * @var string[]
		 */
		public array $bootstrap_handles = [];

		/**
		 * Record requested asset handles.
		 *
		 * @param string|string[] $handles Asset handles.
		 * @param string          $source  Asset source.
		 */
		public function request( $handles, string $source = '' ): void {
			if ( 'bootstrap' !== $source ) {
				return;
			}
			foreach ( (array) $handles as $handle ) {
				$this->bootstrap_handles[] = $handle;
			}
		}

		/**
		 * Accept and ignore direct asset URLs.
		 *
		 * @param string $url Asset URL.
		 */
		public function add( string $url ): void {
			unset( $url );
		}
	}

	require_once dirname( __DIR__, 2 ) . '/libs/factory/templates/pages/templates/impressive/class-page-template-impressive.php';
	require_once dirname( __DIR__, 2 ) . '/libs/factory/templates/pages/templates/impressive-lite/class-page-template-impressive-lite.php';
	require_once dirname( __DIR__, 2 ) . '/libs/factory/bootstrap/includes/functions.php';

	/**
	 * Concrete Impressive template stub skipping parent constructor.
	 */
	class WCTR_Test_Impressive_Template extends \WBCR\Factory_Templates_134\Impressive {

		/**
		 * @var WCTR_Test_Asset_List
		 */
		public $scripts;

		/**
		 * @var WCTR_Test_Asset_List
		 */
		public $styles;

		/**
		 * Skip framework constructor.
		 */
		public function __construct() {
			$this->scripts = new WCTR_Test_Asset_List();
			$this->styles  = new WCTR_Test_Asset_List();
		}
	}

	/**
	 * Concrete ImpressiveLite template stub.
	 */
	class WCTR_Test_Impressive_Lite_Template extends \WBCR\Factory_Templates_134\ImpressiveLite {

		/**
		 * @var WCTR_Test_Asset_List
		 */
		public $scripts;

		/**
		 * @var WCTR_Test_Asset_List
		 */
		public $styles;

		/**
		 * Initialize asset recorders.
		 */
		public function __construct() {
			$this->scripts = new WCTR_Test_Asset_List();
			$this->styles  = new WCTR_Test_Asset_List();
		}
	}

	/**
	 * Verify template asset requests and uncached bootstrap asset enqueuing.
	 */
	final class TemplateAssetsTest extends TestCase {

		/**
		 * Reset global enqueue logs before each test.
		 */
		protected function setUp(): void {
			$GLOBALS['wctr_test_enqueued_scripts'] = [];
			$GLOBALS['wctr_test_enqueued_styles']  = [];
		}

		/**
		 * Provide page template stub classes that request bootstrap assets.
		 *
		 * @return array<string, array{0: class-string}>
		 */
		public function provide_template_classes(): array {
			return [
				'impressive'      => [ WCTR_Test_Impressive_Template::class ],
				'impressive-lite' => [ WCTR_Test_Impressive_Lite_Template::class ],
			];
		}

		/**
		 * Templates only request bootstrap scripts and styles that exist on disk.
		 *
		 * @dataProvider provide_template_classes
		 *
		 * @param class-string $template_class Template stub class name.
		 */
		public function test_template_only_requests_existing_bootstrap_assets( string $template_class ): void {
			$template = new $template_class();
			$template->assets( $template->scripts, $template->styles );

			$this->assertNotEmpty( $template->scripts->bootstrap_handles );
			foreach ( $template->scripts->bootstrap_handles as $handle ) {
				$path = FACTORY_BOOTSTRAP_482_DIR . "/assets/js-min/{$handle}.min.js";
				$this->assertFileExists( $path, "Missing bootstrap script: {$handle}" );
			}

			$this->assertNotEmpty( $template->styles->bootstrap_handles );
			foreach ( $template->styles->bootstrap_handles as $handle ) {
				$path = FACTORY_BOOTSTRAP_482_DIR . "/assets/css-min/{$handle}.min.css";
				$this->assertFileExists( $path, "Missing bootstrap style: {$handle}" );
			}
		}

		/**
		 * Uncached bootstrap manager skips missing files and preserves dependencies on the first existing script.
		 */
		public function test_bootstrap_manager_skips_missing_assets_when_uncached(): void {
			$manager = new Wbcr_FactoryBootstrap482_Manager( new Wbcr_Factory480_Plugin() );
			$manager->enqueueScript( [ 'nonexistent.first', 'control.checkbox', 'control.color' ] );
			$manager->enqueueStyle( [ 'control.color', 'control.checkbox' ] );

			$manager->loadAssets( 'settings_page_cyrlitera' );

			$this->assertCount( 1, $GLOBALS['wctr_test_enqueued_scripts'] );
			$this->assertStringEndsWith(
				'/assets/js-min/control.checkbox.min.js',
				$GLOBALS['wctr_test_enqueued_scripts'][0]['src']
			);
			$this->assertIsArray( $GLOBALS['wctr_test_enqueued_scripts'][0]['deps'] );
			$this->assertContains( 'jquery', $GLOBALS['wctr_test_enqueued_scripts'][0]['deps'] );

			$this->assertCount( 1, $GLOBALS['wctr_test_enqueued_styles'] );
			$this->assertStringEndsWith(
				'/assets/css-min/control.checkbox.min.css',
				$GLOBALS['wctr_test_enqueued_styles'][0]['src']
			);
		}
	}
}
