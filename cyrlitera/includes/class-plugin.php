<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Transliteration core class
 *
 * @author        Alexander Kovalev <alex.kovalevv@gmail.com>, Github: https://github.com/alexkovalevv
 * @copyright (c) 19.02.2018, Webcraftic
 */
class WCTR_Plugin extends Wbcr_Factory480_Plugin {

	/**
	 * @see self::app()
	 * @var Wbcr_Factory480_Plugin
	 */
	private static $app;

	/**
	 * @since  1.1.0
	 * @var array
	 */
	private $plugin_data;

	/**
	 * Конструктор
	 *
	 * Применяет конструктор родительского класса и записывает экземпляр текущего класса в свойство $app.
	 * Подробнее о свойстве $app см. self::app()
	 *
	 * @param string $plugin_path
	 * @param array  $data
	 *
	 * @throws Exception
	 */
	public function __construct( $plugin_path, $data ) {
		parent::__construct( $plugin_path, $data );

		self::$app         = $this;
		$this->plugin_data = $data;

		$this->global_scripts();

		if ( is_admin() ) {
			$this->admin_scripts();
		}

		// Wordpress 6.7 fix
		add_action( 'init', function () {
			if ( is_admin() ) {
				$this->register_pages();
			}
		} );

		add_filter( 'themeisle_sdk_products', [ __CLASS__, 'register_sdk' ] );
		add_filter( 'cyrlitera_ai_connect_metadata', [ __CLASS__, 'ai_connect_metadata' ] );
		add_filter( 'cyrlitera_support_hub_metadata', [ __CLASS__, 'support_hub_metadata' ] );
		add_filter( 'themeisle_sdk_blackfriday_data', [ $this, 'add_black_friday_data' ] );
	}

	/**
	 * Register product into SDK.
	 *
	 * @param array $products All products.
	 *
	 * @return array Registered product.
	 */
	public static function register_sdk( $products ) {
		$products[] = WCTR_BASEFILE;

		return $products;
	}

	/**
	 * Opt in to the SDK module that offers the AI agent connector.
	 *
	 * @return array
	 */
	public static function ai_connect_metadata() {
		return [
			'name'         => 'Cyrlitera',
			'notice_cases' => [
				__( 'preview the Latin slugs of your Cyrillic permalinks', 'cyrlitera' ),
				__( 'transliterate the slugs of your old posts', 'cyrlitera' ),
				__( 'convert your category and tag slugs to Latin', 'cyrlitera' ),
			],
			'prompts'      => [
				__( 'Dry-run Cyrlitera on my posts and pages and show me every slug that would change.', 'cyrlitera' ),
				__( 'Transliterate my category and tag slugs to Latin.', 'cyrlitera' ),
				__( 'Transliterate the slugs of all my posts, in batches, skipping any that would collide.', 'cyrlitera' ),
			],
			'ability_prefix'    => 'slugs',
		];
	}

	/**
	 * Opt in to the SDK Support Hub: the links shown in the Help form.
	 *
	 * Cyrlitera is a free plugin with no Pro tier, so is_pro is always false.
	 *
	 * @return array
	 */
	public static function support_hub_metadata() {
		return [
			'is_pro' => false,
			'links'  => [
				[
					'icon' => 'groups',
					'text' => __( 'Community Forum', 'cyrlitera' ),
					'url'  => 'https://wordpress.org/support/plugin/cyrlitera/',
				],
			],
		];
	}
	/**
	 * Статический метод для быстрого доступа к интерфейсу плагина.
	 *
	 * Позволяет разработчику глобально получить доступ к экземпляру класса плагина в любом месте
	 * плагина, но при этом разработчик не может вносить изменения в основной класс плагина.
	 *
	 * Используется для получения настроек плагина, информации о плагине, для доступа к вспомогательным
	 * классам.
	 *
	 * @return \Wbcr_Factory480_Plugin|\WCTR_Plugin
	 */
	public static function app() {
		return self::$app;
	}

	/**
	 * @author Alexander Kovalev <alex.kovalevv@gmail.com>
	 * @since  1.0.0
	 */
	protected function init_activation() {
		include_once( WCTR_PLUGIN_DIR . '/admin/activation.php' );
		self::app()->registerActivation( 'WCTR_Activation' );
	}

	/**
	 * @author Alexander Kovalev <alex.kovalevv@gmail.com>
	 * @since  1.0.0
	 * @throws \Exception
	 */
	private function register_pages() {
		self::app()->registerPage( 'WCTR_CyrliteraPage', WCTR_PLUGIN_DIR . '/admin/pages/class-page-cyrlitera.php' );
	}

	/**
	 * @author Alexander Kovalev <alex.kovalevv@gmail.com>
	 * @throws \Exception
	 */
	private function admin_scripts() {
		require_once( WCTR_PLUGIN_DIR . '/admin/boot.php' );

		$this->init_activation();
		add_action( 'admin_enqueue_scripts', [ $this, 'mark_internal_page_and_enqueue_tsdk_banner' ] );
	}

	/**
	 * Mark internal plugin pages for the Themeisle SDK and enqueue tsdk banner reposition script.
	 *
	 * @param string $hook The current admin page hook suffix.
	 */
	public function mark_internal_page_and_enqueue_tsdk_banner( $hook ) {
		$is_internal = ( strpos( $hook, 'transliteration' ) !== false || strpos( $hook, 'wbcr_cyrlitera' ) !== false );
		if ( $is_internal ) {
			do_action( 'themeisle_internal_page', WCTR_PRODUCT_SLUG, 'settings' );
			wp_enqueue_script(
				'wctr-tsdk-banner',
				WCTR_PLUGIN_URL . '/admin/assets/js/tsdk-banner.js',
				[],
				WCTR_PLUGIN_VERSION,
				true
			);
		}
	}

	private function global_scripts() {
		require_once( WCTR_PLUGIN_DIR . '/includes/classes/class-configurate-cyrlitera.php' );
		new WCTR_ConfigurateCyrlitera( self::$app );

		require_once( WCTR_PLUGIN_DIR . '/includes/classes/class-abilities.php' );
		new WCTR_Abilities();
	}

	/**
	 * Filters Themeisle SDK Black Friday / promotional notice data for this product.
	 *
	 * @param array<string, array<string, mixed>> $configs Configurations keyed by product slug.
	 *
	 * @return array<string, array<string, mixed>> Modified configs with Cyrlitera-specific notice data under
	 */
	public function add_black_friday_data( $configs ) {
		$config = $configs['default'];

		if ( defined( 'NEVE_VERSION' ) ) {
			return $configs;
		}

		// translators: 1. Number of free licenses, 2. The price of the product.
		$config['message'] = sprintf( __( 'You\'re using Cyrlitera, and the team behind it is celebrating Black Friday by giving away %1$s licences of Neve Pro. A premium WordPress theme worth %2$s, packed with starter sites, a header builder, and WooCommerce layouts. Claim yours before they run out.', 'cyrlitera' ), 100, '$69' );
		$config['cta_label'] = __( 'Get Neve Pro free', 'cyrlitera' );
		$config['plugin_meta_message'] = __( 'Black Friday Sale - Get Neve Pro free', 'cyrlitera' );
		$config['sale_url'] = add_query_arg(
			array(
				'utm_term' => 'free',
			),
			tsdk_translate_link( tsdk_utmify( 'https://themeisle.link/neve-claim-bf', 'bfcm', 'cyrlitera' ) )
		);

		$configs[ WCTR_PRODUCT_SLUG ] = $config;

		return $configs;
	}
}
