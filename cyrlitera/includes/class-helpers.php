<?php

/**
 * Helpers functions
 *
 * @author        Alexander Kovalev <alex.kovalevv@gmail.com>, Github: https://github.com/alexkovalevv
 * @copyright (c) 2017 Webraftic Ltd
 * @version       1.0
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCTR_Helper {
	private static bool $checking_lookup_path = false;

	private const BACKUP_CLAIM_TTL = 60;

	/**
	 * Name and token of the claim row withOptionBackupLock() holds; slug and backup writes join it.
	 *
	 * @var array{0: string, 1: string}|null
	 */
	private static $claim = null;

	public static function transliterate( $title, $ignore_special_symbols = false ) {
		$origin_title = $title;
		$iso9_table   = self::getSymbolsPack();

		$title = urldecode( $title );
		$title = strtr( $title, $iso9_table );

		if ( function_exists( 'iconv' ) ) {
			$title = iconv( 'UTF-8', 'UTF-8//TRANSLIT//IGNORE', $title );
		}

		if ( ! $ignore_special_symbols ) {
			$title = preg_replace( "/[^A-Za-z0-9'_\-\.]/", '-', $title );
			$title = preg_replace( '/\-+/', '-', $title );
			$title = preg_replace( '/^-+/', '', $title );
			$title = preg_replace( '/-+$/', '', $title );
		}

		return apply_filters( 'wbcr_cyrlitera_transliterate', $title, $origin_title, $iso9_table );
	}

	/**
	 * @param string $title Sanitized title.
	 * @param string $raw_title Original title supplied by the filter.
	 * @param string $context Sanitization context.
	 *
	 * @return mixed|string
	 */
	public static function sanitizeTitle( $title, $raw_title = '', $context = 'save' ) {
		global $wpdb, $wp_version;

		$origin_title = $title;

		$is_term   = false;
		$backtrace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS );
		foreach ( $backtrace as $backtrace_entry ) {
			if ( $backtrace_entry['function'] == 'wp_insert_term' ) {
				$is_term = true;
				break;
			}
		}

		foreach ( $backtrace as $frame_index => $backtrace_entry ) {
			if ( in_array( $backtrace_entry['function'], [ 'get_page_by_path', 'get_category_by_path' ], true ) && ! isset( $backtrace_entry['class'] ) ) {
				// Read only as far as the lookup frame: upstream callers may hold large argument lists.
				$lookup_args = debug_backtrace( 0, $frame_index + 1 )[ $frame_index ]['args'];

				return self::sanitizeLookupPathTitle( $title, $lookup_args, $backtrace_entry['function'] );
			}
		}

		foreach ( $backtrace as $frame_index => $backtrace_entry ) {
			if ( 'term_exists' === $backtrace_entry['function'] && ! isset( $backtrace_entry['class'] ) && version_compare( $wp_version, '6.0', '<' ) ) {
				// Older cores query terms directly, bypassing pre_get_terms.
				$lookup_args = debug_backtrace( 0, $frame_index + 1 )[ $frame_index ]['args'];
				return self::sanitizeLegacyTermSlug( $title, $lookup_args );
			}
			if ( in_array( $backtrace_entry['function'], [ 'is_active_sidebar', 'dynamic_sidebar' ], true ) && ! isset( $backtrace_entry['class'] ) && self::isRegisteredSidebarKey( $title, $backtrace_entry['function'] ) ) {
				return $origin_title;
			}
			if ( self::isSlugLookupFrame( $backtrace_entry ) ) {
				return $origin_title;
			}

			if ( isset( $backtrace_entry['function'] ) && isset( $backtrace_entry['class'] ) ) {

				# WOOCOMMERCE FIXES
				# We need to cancel the transliteration of attributes for variable products,
				# as this brings harm to users.
				#------------------------------------
				/*if ( class_exists( 'WooCommerce' ) ) {
					$is_woo_variations = in_array( $backtrace_entry['function'], array(
							'set_attributes',
							'output',
							'load_variations',
							'prepare_set_attributes',
							'save_attributes',
							'add_variation',
							'save_variations',
							'read_variation_attributes'
						) ) && in_array( $backtrace_entry['class'], array(
							'WC_AJAX',
							'WC_Product',
							'WC_Meta_Box_Product_Data',
							'WC_Product_Variable_Data_Store_CPT'
						) );
					
					if ( $is_woo_variations ) {
						return $origin_title;
					}
				}*/ #------------------------------------

				# FRONTEND FIXES
				#------------------------------------
				if ( ! is_admin() && 'WP' === $backtrace_entry['class'] && 'query_posts' === $backtrace_entry['function'] ) {
					return $origin_title;
				}
				#------------------------------------
			}
		}

		if ( 'query' === $context ) {
			return $origin_title;
		}

		$term = $is_term ? $wpdb->get_var( $wpdb->prepare( "SELECT slug FROM {$wpdb->terms} WHERE name = %s", $title ) ) : '';

		if ( empty( $term ) ) {
			$title = self::transliterate( $title );
		} else {
			$title = $term;
		}

		return apply_filters( 'wbcr_cyrlitera_sanitize_title', $title, $origin_title );
	}

	/**
	 * @param string $title Requested slug.
	 * @param array{0: string, 1?: string, 2?: int|float|string|null} $lookup_args Term lookup arguments.
	 * @return string
	 */
	private static function sanitizeLegacyTermSlug( $title, array $lookup_args ) {
		if ( self::transliterate( $title ) === $title ) {
			return $title;
		}
		$taxonomy = $lookup_args[1] ?? '';
		$args     = [
			'slug'       => $title,
			'hide_empty' => false,
			'number'     => 1,
			'orderby'    => 'term_id',
			'order'      => 'ASC',
			'fields'     => 'slugs',
		];
		if ( '' !== $taxonomy ) {
			$args['taxonomy'] = $taxonomy;
			if ( isset( $lookup_args[2] ) && is_numeric( $lookup_args[2] ) ) {
				$args['parent'] = (int) $lookup_args[2];
			}
		}
		$query = new WP_Term_Query( $args );
		return $query->terms[0] ?? $title;
	}

	/**
	 * @param string                                $title  Requested sidebar ID or name.
	 * @param 'is_active_sidebar'|'dynamic_sidebar' $lookup Core sidebar lookup function.
	 * @return bool
	 */
	private static function isRegisteredSidebarKey( $title, string $lookup ): bool {
		global $wp_registered_sidebars;
		if ( self::transliterate( $title ) === $title ) {
			return false;
		}
		// Each core lookup reads a different store: is_active_sidebar() only checks widgets.
		$sidebars = 'is_active_sidebar' === $lookup ? wp_get_sidebars_widgets() : $wp_registered_sidebars;
		return ! empty( $sidebars[ sanitize_title_with_dashes( $title ) ] );
	}

	/** @param array{function: string, class?: string} $frame Backtrace frame. */
	private static function isSlugLookupFrame( array $frame ): bool {
		if ( isset( $frame['class'] ) ) {
			return ( 'WP_Term_Query' === $frame['class'] && 'get_terms' === $frame['function'] )
				|| ( 'WP_Query' === $frame['class'] && 'parse_tax_query' === $frame['function'] )
				|| ( 'WP_Abilities_Content' === $frame['class'] && 'normalize_slugs' === $frame['function'] );
		}
		return in_array( $frame['function'], [ 'term_exists', 'wp_get_custom_css_post', 'wp_parse_slug_list' ], true );
	}

	/**
	 * Resolve term aliases within the caller's taxonomy and query constraints.
	 *
	 * @param WP_Term_Query $query Term query.
	 * @return void
	 */
	public static function resolveTermQuerySlugs( $query ) {
		static $checking_slug = false;
		$slugs = $query->query_vars['slug'] ?? '';
		if ( $checking_slug || self::$checking_lookup_path || '' === $slugs || [] === $slugs ) {
			return;
		}
		$checking_slug = true;
		try {
			$resolved = array_map( static function ( $slug ) use ( $query ) {
				$transliterated = self::transliterate( $slug );
				if ( $transliterated === $slug ) {
					return $slug;
				}
				$args = $query->query_vars;
				$args['slug'] = [ $slug ];
				$args['fields'] = 'ids';
				$args['number'] = 1;
				$args['offset'] = 0;
				$probe = new WP_Term_Query( $args );
				return $probe->terms ? $slug : $transliterated;
			}, (array) $slugs );
			$query->query_vars['slug'] = is_array( $slugs ) ? $resolved : $resolved[0];
		} finally {
			$checking_slug = false;
		}
	}

	/**
	 * Resolve post slug aliases before core builds its query.
	 *
	 * @param WP_Query $query Post query.
	 * @return void
	 */
	public static function resolvePostQuerySlugs( $query ) {
		static $checking_slug = false;
		if ( $checking_slug ) {
			return;
		}
		$field = self::getPostSlugQueryField( $query );
		if ( null === $field ) {
			return;
		}
		$slugs = $query->get( $field );
		$checking_slug = true;
		try {
			$resolved = array_map( static function ( $slug ) use ( $query, $field ) {
				return self::resolvePostQuerySlug( $slug, $query, $field );
			}, (array) $slugs );
			$query->set( $field, is_array( $slugs ) ? $resolved : $resolved[0] );
		} finally {
			$checking_slug = false;
		}
	}

	private static function getPostSlugQueryField( $query ) {
		foreach ( (array) $query->get( 'post_type' ) as $type ) {
			$object = get_post_type_object( $type );
			if ( $object && $object->query_var && $query->get( $object->query_var ) ) {
				return $object->hierarchical ? null : $object->query_var;
			}
		}
		foreach ( [ 'name', 'pagename', 'attachment', 'post_name__in' ] as $field ) {
			$value = $query->get( $field );
			if ( '' !== $value && [] !== $value ) {
				return 'pagename' === $field ? null : $field;
			}
		}
		return null;
	}

	private static function resolvePostQuerySlug( $slug, $query, $field ) {
		$transliterated = self::transliterate( $slug );
		if ( $transliterated === $slug ) {
			return $slug;
		}
		$args = $query->query_vars;
		$args[ $field ] = 'post_name__in' === $field ? [ $slug ] : $slug;
		$args['posts_per_page'] = 1;
		$args['nopaging'] = false;
		$args['paged'] = 1;
		$args['offset'] = 0;
		$args['fields'] = 'ids';
		$args['suppress_filters'] = (bool) $query->get( 'suppress_filters' );
		$args['no_found_rows'] = true;
		$args['ignore_sticky_posts'] = true;
		$probe = new WP_Query( $args );

		return $probe->posts ? $slug : $transliterated;
	}

	/**
	 * @param string $title Path segment being sanitized.
	 * @param array{0: string, 1?: string|bool, 2?: string|string[]} $lookup_args Core lookup arguments.
	 * @param 'get_page_by_path'|'get_category_by_path' $lookup Core lookup function.
	 * @return string
	 */
	private static function sanitizeLookupPathTitle( $title, array $lookup_args, string $lookup ) {
		if ( self::$checking_lookup_path ) {
			return $title;
		}

		self::$checking_lookup_path = true;
		try {
			$result = $lookup( ...$lookup_args );
		} finally {
			self::$checking_lookup_path = false;
		}

		if ( $result ) {
			return $title;
		}

		return apply_filters( 'wbcr_cyrlitera_sanitize_title', self::transliterate( $title ), $title );
	}

	/**
	 * @return array
	 */
	public static function getSymbolsPack() {
		$loc = get_locale();

		$ret = [
			// russian
			'А'  => 'A',
			'а'  => 'a',
			'Б'  => 'B',
			'б'  => 'b',
			'В'  => 'V',
			'в'  => 'v',
			'Г'  => 'G',
			'г'  => 'g',
			'Д'  => 'D',
			'д'  => 'd',
			'Е'  => 'E',
			'е'  => 'e',
			'Ё'  => 'Jo',
			'ё'  => 'jo',
			'Ж'  => 'Zh',
			'ж'  => 'zh',
			'З'  => 'Z',
			'з'  => 'z',
			'И'  => 'I',
			'и'  => 'i',
			'Й'  => 'J',
			'й'  => 'j',
			'К'  => 'K',
			'к'  => 'k',
			'Л'  => 'L',
			'л'  => 'l',
			'М'  => 'M',
			'м'  => 'm',
			'Н'  => 'N',
			'н'  => 'n',
			'О'  => 'O',
			'о'  => 'o',
			'П'  => 'P',
			'п'  => 'p',
			'Р'  => 'R',
			'р'  => 'r',
			'С'  => 'S',
			'с'  => 's',
			'Т'  => 'T',
			'т'  => 't',
			'У'  => 'U',
			'у'  => 'u',
			'Ф'  => 'F',
			'ф'  => 'f',
			'Х'  => 'H',
			'х'  => 'h',
			'Ц'  => 'C',
			'ц'  => 'c',
			'Ч'  => 'Ch',
			'ч'  => 'ch',
			'Ш'  => 'Sh',
			'ш'  => 'sh',
			'Щ'  => 'Shh',
			'щ'  => 'shh',
			'Ъ'  => '',
			'ъ'  => '',
			'Ы'  => 'Y',
			'ы'  => 'y',
			'Ь'  => '',
			'ь'  => '',
			'Э'  => 'Je',
			'э'  => 'je',
			'Ю'  => 'Ju',
			'ю'  => 'ju',
			'Я'  => 'Ja',
			'я'  => 'ja',
			// global
			'Ґ'  => 'G',
			'ґ'  => 'g',
			'Є'  => 'Ie',
			'є'  => 'ie',
			'І'  => 'I',
			'і'  => 'i',
			'Ї'  => 'I',
			'ї'  => 'i',
			'Ј'  => 'J',
			'ј'  => 'j',
			'Ї' => 'i',
			'ї' => 'i',
			'Ё' => 'Jo',
			'ё' => 'jo',
			'й' => 'i',
			'Й' => 'I'
		];

		// ukrainian
		if ( $loc == 'uk' ) {
			$ret = array_merge( $ret, [
				'Г' => 'H',
				'г' => 'h',
				'И' => 'Y',
				'и' => 'y',
				'Х' => 'Kh',
				'х' => 'kh',
				'Ц' => 'Ts',
				'ц' => 'ts',
				'Щ' => 'Shch',
				'щ' => 'shch',
				'Ю' => 'Iu',
				'ю' => 'iu',
				'Я' => 'Ia',
				'я' => 'ia',

			] );
			//bulgarian
		} else if ( $loc == 'bg' || $loc == 'bg_BG' ) {
			$ret = array_merge( $ret, [
				'Щ' => 'Sht',
				'щ' => 'sht',
				'Ъ' => 'a',
				'ъ' => 'a'
			] );
		}

		if ( $loc == 'ka_GE' ) {
			$ret = [
				'ა' => 'a',
				'ბ' => 'b',
				'გ' => 'g',
				'დ' => 'd',
				'ე' => 'e',
				'ვ' => 'v',
				'ზ' => 'z',
				'თ' => 'th',
				'ი' => 'i',
				'კ' => 'k',
				'ლ' => 'l',
				'მ' => 'm',
				'ნ' => 'n',
				'ო' => 'o',
				'პ' => 'p',
				'ჟ' => 'zh',
				'რ' => 'r',
				'ს' => 's',
				'ტ' => 't',
				'უ' => 'u',
				'ფ' => 'ph',
				'ქ' => 'q',
				'ღ' => 'gh',
				'ყ' => 'qh',
				'შ' => 'sh',
				'ჩ' => 'ch',
				'ც' => 'ts',
				'ძ' => 'dz',
				'წ' => 'ts',
				'ჭ' => 'tch',
				'ხ' => 'kh',
				'ჯ' => 'j',
				'ჰ' => 'h'
			];
		}

		// Armenian
		if ( $loc == 'hy' ) {
			$ret = array_merge( $ret, [
				'Ա'  => 'A',
				'ա'  => 'a',
				'Բ'  => 'B',
				'բ'  => 'b',
				'Գ'  => 'G',
				'գ'  => 'g',
				'Դ'  => 'D',
				'դ'  => 'd',
				' Ե' => ' Ye',
				'Ե'  => 'E',
				' ե' => ' ye',
				'ե'  => 'e',
				'Զ'  => 'Z',
				'զ'  => 'z',
				'Է'  => 'E',
				'է'  => 'e',
				'Ը'  => 'Y',
				'ը'  => 'y',
				'Թ'  => 'T',
				'թ'  => 't',
				'Ժ'  => 'Zh',
				'ժ'  => 'zh',
				'Ի'  => 'I',
				'ի'  => 'i',
				'Լ'  => 'L',
				'լ'  => 'l',
				'Խ'  => 'KH',
				'խ'  => 'kh',
				'Ծ'  => 'TS',
				'ծ'  => 'ts',
				'Կ'  => 'K',
				'կ'  => 'K',
				'Հ'  => 'H',
				'հ'  => 'h',
				'Ձ'  => 'DZ',
				'ձ'  => 'dz',
				'Ղ'  => 'GH',
				'ղ'  => 'gh',
				'Ճ'  => 'J',
				'Ճ'  => 'j',
				'Մ'  => 'M',
				'մ'  => 'm',
				'Յ'  => 'Y',
				'յ'  => 'y',
				'Ն'  => 'N',
				'ն'  => 'n',
				'Շ'  => 'SH',
				'շ'  => 'sh',
				' Ո' => 'VO',
				'Ո'  => 'VO',
				' ո' => ' vo',
				'ո'  => 'o',
				'Չ'  => 'Ch',
				'չ'  => 'ch',
				'Պ'  => 'P',
				'պ'  => 'p',
				'Ջ'  => 'J',
				'ջ'  => 'j',
				'Ռ'  => 'R',
				'ռ'  => 'r',
				'Ս'  => 'S',
				'ս'  => 's',
				'Վ'  => 'V',
				'վ'  => 'v',
				'Տ'  => 'T',
				'տ'  => 't',
				'Ր'  => 'R',
				'ր'  => 'r',
				'Ց'  => 'C',
				'ց'  => 'c',
				'Ու' => 'U',
				'ու' => 'u',
				'Փ'  => 'P',
				'փ'  => 'p',
				'Ք'  => 'Q',
				'ք'  => 'q',
				'Եվ' => 'EV',
				'և'  => 'ev',
				'Օ'  => 'O',
				'օ'  => 'o',
				'Ֆ'  => 'F',
				'ֆ'  => 'f'
			] );
		}

		// Serbian
		if ( $loc == 'sr_RS' ) {
			$ret = array_merge( $ret, [
				"Ђ"  => "DJ",
				"Ж"  => "Z",
				"З"  => "Z",
				"Љ"  => "LJ",
				"Њ"  => "NJ",
				"Ш"  => "S",
				"Ћ"  => "C",
				"Ц"  => "C",
				"Ч"  => "C",
				"Џ"  => "DZ",
				"ђ"  => "dj",
				"ж"  => "z",
				"з"  => "z",
				"и"  => "i",
				"љ"  => "lj",
				"њ"  => "nj",
				"ш"  => "s",
				"ћ"  => "c",
				"ч"  => "c",
				"џ"  => "dz",
				"Ња" => "Nja",
				"Ње" => "Nje",
				"Њи" => "Nji",
				"Њо" => "Njo",
				"Њу" => "Nju",
				"Ља" => "Lja",
				"Ље" => "Lje",
				"Љи" => "Lji",
				"Љо" => "Ljo",
				"Љу" => "Lju",
				"Џа" => "Dza",
				"Џе" => "Dze",
				"Џи" => "Dzi",
				"Џо" => "Dzo",
				"Џу" => "Dzu"
			] );
		}

		$custom_rules = WCTR_Plugin::app()->getPopulateOption( 'custom_symbols_pack' );

		if ( ! empty( $custom_rules ) ) {
			$split_rules = explode( ',', $custom_rules );
			$split_rules = array_map( 'trim', $split_rules );

			foreach ( $split_rules as $rule ) {
				$split_symbols = explode( '=', $rule );

				if ( sizeof( $split_symbols ) === 2 ) {
					if ( empty( $split_symbols[0] ) ) {
						continue;
					}

					$ret[ $split_symbols[0] ] = $split_symbols[1];
				}
			}
		}

		return apply_filters( 'wbcr_cyrlitera_default_symbols_pack', $ret );
	}

	/**
	 * Делает откат изменений после выполнения метода convertExistingSlugs,
	 * этот метод не восстановливает вновь конвертированные слаги.
	 */
	public static function rollbackUrlChanges() {
		self::rollbackPostSlugs();
		self::rollbackTermSlugs();

		self::processThirdPartySlugs( 'rollbackTableSlugs' );
	}

	private static function rollbackPostSlugs() {
		global $wpdb;

		$posts = $wpdb->get_results( "SELECT p.ID, p.post_name, m.meta_value as old_post_name FROM {$wpdb->posts} p
						LEFT JOIN {$wpdb->postmeta} m
						ON p.ID = m.post_id
						WHERE p.post_status
						IN ('publish', 'future', 'private') AND m.meta_key='wbcr_wp_old_slug' AND m.meta_value IS NOT NULL" );

		foreach ( (array) $posts as $post ) {
			if ( $post->post_name == $post->old_post_name ) {
				continue;
			}

			if ( ! self::isPostSlugAvailable( $post->ID, $post->old_post_name ) ) {
				continue;
			}

			$current = get_post( $post->ID );
			if ( ! $current ) {
				continue;
			}

			$result = self::updatePostSlug( $post->ID, $current->post_name, $post->old_post_name );
			if ( 1 === $result ) {
				delete_post_meta( $post->ID, 'wbcr_wp_old_slug', $post->old_post_name );
				clean_post_cache( $post->ID );
			}
		}
	}

	private static function rollbackTermSlugs() {
		global $wpdb;

		$terms = $wpdb->get_results( "SELECT t.term_id, t.slug, o.option_value as old_term_slug FROM {$wpdb->terms} t
						LEFT JOIN {$wpdb->options} o
						ON o.option_name=concat('wbcr_wp_term_',t.term_id, '_old_slug')
						WHERE o.option_value IS NOT NULL" );

		foreach ( (array) $terms as $term ) {
			if ( $term->slug == $term->old_term_slug ) {
				continue;
			}

			$term_object = get_term( $term->term_id );
			if ( ! $term_object || is_wp_error( $term_object ) ) {
				continue;
			}

			// Term query APIs sanitize slug arguments and would transliterate the original again.
			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->terms} t
				INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
				WHERE t.slug = %s AND tt.taxonomy = %s AND t.term_id != %d LIMIT 1", $term->old_term_slug, $term_object->taxonomy, $term->term_id ) );
			if ( null !== $existing ) {
				continue;
			}

			$option_name = 'wbcr_wp_term_' . $term->term_id . '_old_slug';
			self::withOptionBackupLock( $option_name, static function () use ( $option_name, $term, $term_object ) {
				if ( self::getOptionBackup( $option_name ) !== $term->old_term_slug ) {
					return;
				}
				$result = self::updateTermSlug( $term_object, $term->slug, $term->old_term_slug );
				if ( 1 === $result ) {
					self::swapOptionBackup( $option_name, $term->old_term_slug, null );
					clean_term_cache( $term->term_id, $term_object->taxonomy );
				}
			} );
		}
	}

	private static function rollbackTableSlugs( $table, $id_column, $backup_prefix ) {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.{$id_column}, t.slug, o.option_value as old_term_slug FROM {$table} t
			LEFT JOIN {$wpdb->options} o ON o.option_name = concat(%s, t.{$id_column}, '_old_slug')
			WHERE o.option_value IS NOT NULL", $backup_prefix ) );
		foreach ( (array) $rows as $row ) {
			if ( $row->slug == $row->old_term_slug || self::hasTableSlugCollision( $table, $id_column, $row->{$id_column}, $row->old_term_slug ) ) {
				continue;
			}

			$option_name = $backup_prefix . $row->{$id_column} . '_old_slug';
			self::withOptionBackupLock( $option_name, static function () use ( $option_name, $row, $table, $id_column ) {
				if ( self::getOptionBackup( $option_name ) !== $row->old_term_slug ) {
					return;
				}
				$result = self::updateTableSlug( $table, $id_column, $row->{$id_column}, $row->slug, $row->old_term_slug );
				if ( 1 === $result ) {
					self::swapOptionBackup( $option_name, $row->old_term_slug, null );
				}
			} );
		}
	}

	/**
	 * Массово конвертирует слаги для страниц, записей, терминов и т.д.
	 * Делает бекап старого слага, чтобы можно было восстановить его. А также использовать в других плагинах.
	 */
	public static function convertExistingSlugs() {
		self::convertPostSlugs();
		self::convertTermSlugs();

		self::processThirdPartySlugs( 'convertTableSlugs' );
	}

	private static function convertPostSlugs() {
		global $wpdb;

		$posts = $wpdb->get_results( "SELECT ID, post_name FROM {$wpdb->posts}
 					WHERE post_name REGEXP('[^_A-Za-z0-9\-]+') AND post_status IN ('publish', 'future', 'private')" );

		foreach ( (array) $posts as $post ) {
			$sanitized_name = WCTR_Helper::sanitizeTitle( urldecode( $post->post_name ) );

			if ( $post->post_name == $sanitized_name ) {
				continue;
			}

			if ( ! self::isPostSlugAvailable( $post->ID, $sanitized_name ) ) {
				continue;
			}

			$backup_id = add_post_meta( $post->ID, 'wbcr_wp_old_slug', $post->post_name );

			$result = self::updatePostSlug( $post->ID, $post->post_name, $sanitized_name );
			if ( 1 !== $result ) {
				if ( is_int( $backup_id ) ) {
					delete_metadata_by_mid( 'post', $backup_id );
				}
				continue;
			}

			clean_post_cache( $post->ID );
		}
	}

	private static function convertTermSlugs() {
		global $wpdb;

		$terms = $wpdb->get_results( "SELECT term_id, slug FROM {$wpdb->terms} WHERE slug REGEXP('[^_A-Za-z0-9\-]+')" );

		foreach ( (array) $terms as $term ) {
			$sanitized_slug = WCTR_Helper::sanitizeTitle( urldecode( $term->slug ) );

			if ( $term->slug == $sanitized_slug ) {
				continue;
			}

			$term_object = get_term( $term->term_id );
			if ( ! $term_object || is_wp_error( $term_object ) || '' === $sanitized_slug || wp_unique_term_slug( $sanitized_slug, $term_object ) !== $sanitized_slug ) {
				continue;
			}

			$option_name = 'wbcr_wp_term_' . $term->term_id . '_old_slug';
			$converted = self::withOptionBackupLock( $option_name, static function () use ( $wpdb, $option_name, $term, $term_object, $sanitized_slug ) {
				$previous_backup = self::getOptionBackup( $option_name );
				if ( ! self::swapOptionBackup( $option_name, $previous_backup, $term->slug ) ) {
					return false;
				}

				$result = self::updateTermSlug( $term_object, $term->slug, $sanitized_slug );
				if ( 1 !== $result ) {
					self::restoreOptionBackup( $option_name, $term->slug, $previous_backup, $sanitized_slug, $wpdb->terms, 'term_id', $term->term_id );
					return false;
				}

				return true;
			} );
			if ( ! $converted ) {
				continue;
			}

			clean_term_cache( $term->term_id, $term_object->taxonomy );
		}
	}

	/**
	 * Convert third-party slugs using table and column names supplied only by this class.
	 */
	private static function convertTableSlugs( $table, $id_column, $backup_prefix ) {
		global $wpdb;

		$rows = $wpdb->get_results( "SELECT {$id_column}, slug FROM {$table} WHERE slug REGEXP('%|[^_A-Za-z0-9\\-]+')" );
		foreach ( (array) $rows as $row ) {
			$slug = self::sanitizeTitle( urldecode( $row->slug ) );
			if ( $row->slug === $slug || '' === $slug ) {
				continue;
			}

			if ( self::hasTableSlugCollision( $table, $id_column, $row->{$id_column}, $slug ) ) {
				continue;
			}

			$option_name = $backup_prefix . $row->{$id_column} . '_old_slug';
			self::withOptionBackupLock( $option_name, static function () use ( $option_name, $row, $table, $id_column, $slug ) {
				$previous_backup = self::getOptionBackup( $option_name );
				if ( ! self::swapOptionBackup( $option_name, $previous_backup, $row->slug ) ) {
					return;
				}

				$result = self::updateTableSlug( $table, $id_column, $row->{$id_column}, $row->slug, $slug );
				if ( 1 !== $result ) {
					self::restoreOptionBackup( $option_name, $row->slug, $previous_backup, $slug, $table, $id_column, $row->{$id_column} );
				}
			} );
		}
	}

	/**
	 * Keep backup replacement, slug writes and rollback exclusive for each item, so overlapping runs skip it.
	 * The claim is an options row because named locks are not available on every database;
	 * a claim older than BACKUP_CLAIM_TTL belongs to a run that stopped, and is taken over.
	 * Every write inside joins the claim row, so a run whose claim was taken over writes nothing.
	 */
	private static function withOptionBackupLock( $option_name, $operation ) {
		global $wpdb;

		$claim   = $option_name . '_lock';
		$token   = sprintf( '%.6F', microtime( true ) );
		$claimed = 1 === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $claim, $token ) )
			|| 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value < %d", $token, $claim, time() - self::BACKUP_CLAIM_TTL ) );
		if ( ! $claimed ) {
			return false;
		}

		$outer_claim = self::$claim;
		self::$claim = [ $claim, $token ];
		try {
			return $operation();
		} finally {
			self::$claim = $outer_claim;
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = BINARY %s", $claim, $token ) );
		}
	}

	/**
	 * Put back the backup a failed write replaced, unless another run already converted the slug.
	 */
	private static function restoreOptionBackup( $option_name, $stored_backup, $previous_backup, $new_slug, $table, $id_column, $id ) {
		global $wpdb;

		$current_slug = $wpdb->get_var( $wpdb->prepare( "SELECT slug FROM {$table} WHERE {$id_column} = %d", $id ) );
		if ( $current_slug !== $new_slug ) {
			self::swapOptionBackup( $option_name, $stored_backup, $previous_backup );
		}
	}

	/**
	 * Read the backup from the table, as the object cache may lag behind another run's write.
	 */
	private static function getOptionBackup( $option_name ) {
		global $wpdb;

		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option_name ) );
	}

	/**
	 * Replace the backup only while it still holds $expected.
	 * Null stands for a missing option.
	 */
	private static function swapOptionBackup( $option_name, $expected, $value ) {
		global $wpdb;

		if ( $expected === $value ) {
			return true;
		}

		$claimed = self::claimCondition();
		if ( null === $expected ) {
			$changed = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload)
				SELECT %s, %s, 'no' FROM {$wpdb->options} AS claim WHERE {$claimed}", $option_name, $value ) );
		} elseif ( null === $value ) {
			$changed = $wpdb->query( $wpdb->prepare( "DELETE backup FROM {$wpdb->options} AS backup
				INNER JOIN {$wpdb->options} AS claim ON {$claimed}
				WHERE backup.option_name = %s AND backup.option_value = BINARY %s", $option_name, $expected ) );
		} else {
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} AS backup
				INNER JOIN {$wpdb->options} AS claim ON {$claimed}
				SET backup.option_value = %s WHERE backup.option_name = %s AND backup.option_value = BINARY %s", $value, $option_name, $expected ) );
		}

		wp_cache_delete( $option_name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		return 1 === $changed;
	}

	/**
	 * SQL condition on the `claim` alias that holds only while this run's claim row is unchanged.
	 */
	private static function claimCondition() {
		global $wpdb;

		return $wpdb->prepare( 'claim.option_name = %s AND claim.option_value = %s', self::$claim[0], self::$claim[1] );
	}

	private static function isPostSlugAvailable( $id, $slug ) {
		$post = get_post( $id );

		return $post && '' !== $slug && wp_unique_post_slug( $slug, $post->ID, $post->post_status, $post->post_type, $post->post_parent ) === $slug;
	}

	private static function hasTableSlugCollision( $table, $id_column, $id, $slug ) {
		global $wpdb;

		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT {$id_column} FROM {$table} WHERE slug = %s AND {$id_column} != %d LIMIT 1", $slug, $id ) );
	}

	private static function thirdPartySlugTables() {
		global $wpdb;

		return [
			'buddypress/bp-loader.php' => [
				[ $wpdb->prefix . 'bp_groups', 'id', 'wbcr_bp_groups_' ],
			],
			'asgaros-forum/asgaros-forum.php' => [
				[ $wpdb->prefix . 'forum_forums', 'id', 'wbcr_asgaros_forums_' ],
				[ $wpdb->prefix . 'forum_topics', 'id', 'wbcr_asgaros_topics_' ],
			],
			'wpforo/wpforo.php' => [
				[ $wpdb->prefix . 'wpforo_forums', 'forumid', 'wbcr_wpforo_forums_' ],
				[ $wpdb->prefix . 'wpforo_topics', 'topicid', 'wbcr_wpforo_topics_' ],
			],
		];
	}

	private static function processThirdPartySlugs( $method ) {
		foreach ( self::thirdPartySlugTables() as $plugin => $tables ) {
			if ( ! is_plugin_active( $plugin ) ) {
				continue;
			}

			foreach ( $tables as $table ) {
				self::$method( ...$table );
			}

			if ( 'wpforo/wpforo.php' === $plugin ) {
				WPF()->phrase->clear_cache();
				WPF()->member->clear_db_cache();
				wpforo_clean_cache();
			}
		}
	}

	private static function updatePostSlug( $id, $from, $to ) {
		global $wpdb;

		$post = get_post( $id );
		if ( ! $post ) {
			return 0;
		}

		$scope = 'existing.post_type = target.post_type';
		if ( 'attachment' === $post->post_type ) {
			$scope = '1 = 1';
		} elseif ( 'user_request' === $post->post_type ) {
			$scope = '0 = 1';
		} elseif ( is_post_type_hierarchical( $post->post_type ) ) {
			$scope = 'nav_menu_item' === $post->post_type ? '0 = 1'
				: "existing.post_type IN (target.post_type, 'attachment') AND existing.post_parent = target.post_parent";
		}

		// Check occupancy and the source slug in the same statement that writes the target.
		return $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} AS target
			LEFT JOIN {$wpdb->posts} AS existing ON existing.ID != target.ID AND existing.post_name = %s AND ({$scope})
			SET target.post_name = %s
			WHERE target.ID = %d AND target.post_name = %s AND existing.ID IS NULL
			AND target.post_type = %s AND target.post_parent = %d AND target.post_status IN ('publish', 'future', 'private')",
			$to, $to, $id, $from, $post->post_type, $post->post_parent ) );
	}

	private static function updateTermSlug( $term, $from, $to ) {
		global $wpdb;

		$claimed = self::claimCondition();

		return $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->terms} AS target
			INNER JOIN {$wpdb->term_taxonomy} AS target_taxonomy ON target_taxonomy.term_id = target.term_id
			INNER JOIN {$wpdb->options} AS claim ON {$claimed}
			LEFT JOIN ({$wpdb->terms} AS existing
				INNER JOIN {$wpdb->term_taxonomy} AS existing_taxonomy ON existing_taxonomy.term_id = existing.term_id)
			ON existing.term_id != target.term_id AND existing.slug = %s AND existing_taxonomy.taxonomy = target_taxonomy.taxonomy
			SET target.slug = %s
			WHERE target.term_id = %d AND target.slug = %s AND existing.term_id IS NULL AND target_taxonomy.taxonomy = %s",
			$to, $to, $term->term_id, $from, $term->taxonomy ) );
	}

	private static function updateTableSlug( $table, $id_column, $id, $from, $to ) {
		global $wpdb;

		$claimed = self::claimCondition();

		return $wpdb->query( $wpdb->prepare( "UPDATE {$table} AS target
			INNER JOIN {$wpdb->options} AS claim ON {$claimed}
			LEFT JOIN {$table} AS existing ON existing.{$id_column} != target.{$id_column} AND existing.slug = %s
			SET target.slug = %s
			WHERE target.{$id_column} = %d AND target.slug = %s AND existing.{$id_column} IS NULL", $to, $to, $id, $from ) );
	}

}
