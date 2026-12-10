<?php
/**
 * Languages.
 *
 * - The configurator's words in the shopper's language: an iJewel configurator names each step and option with a
 *   `label` (in the configurator's own language) and may give translations in `labels` ({"fr": "Métal"}).
 * - Multilingual stores (WPML, and Polylang through the same calls): a product's translation is its own post, with
 *   the 3D fields copied from the original (wpml-config.xml). The matches stay in the original's words ("Yellow Gold
 *   => Metal=Gold"), so on a translation each value the shopper picks ("Or jaune") is read as the original's value.
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * Languages.
 */
class Ijewel_I18n {

	/**
	 * The group of the configurators' names in WPML String Translation and Polylang's strings.
	 */
	const GROUP = 'iJewel configurator';

	/**
	 * The option with every configurator name the plugin has read (name => name), and the one with those registered in
	 * WPML. A string is its words, not a step's or option's key: "Metal" is translated once for every configurator, and
	 * two configurators that name the same key differently do not share one string.
	 */
	const STRINGS      = 'ijewel_3d_strings';
	const STRINGS_WPML = 'ijewel_3d_strings_wpml';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'polylang_strings' ) );
	}

	/**
	 * Polylang lists the strings registered on each admin page: the configurators' names, in Languages › Translations.
	 */
	public static function polylang_strings() {
		// Polylang with its WPML API takes them as WPML's (register_names()).
		if ( ! function_exists( 'pll_register_string' ) || has_action( 'wpml_register_single_string' ) ) {
			return;
		}
		$names = get_option( self::STRINGS );
		foreach ( is_array( $names ) ? $names : array() as $value ) {
			pll_register_string( self::string_name( (string) $value ), (string) $value, self::GROUP );
		}
	}

	/**
	 * A configurator's names become strings of the store's translation plugin, so the shop translates them there,
	 * without code: WPML String Translation (each name once), Polylang (from the option, on its admin pages).
	 *
	 * @param array $v2 A published form.
	 */
	public static function register_names( $v2 ) {
		$names = array();
		foreach ( ! empty( $v2['manifest']['axes'] ) && is_array( $v2['manifest']['axes'] ) ? $v2['manifest']['axes'] : array() as $axis ) {
			if ( ! is_array( $axis ) || empty( $axis['key'] ) ) {
				continue;
			}
			$name           = self::own_name( $axis );
			$names[ $name ] = $name;
			foreach ( isset( $axis['options'] ) && is_array( $axis['options'] ) ? $axis['options'] : array() as $option ) {
				if ( is_array( $option ) && ! empty( $option['key'] ) ) {
					$name           = self::own_name( $option );
					$names[ $name ] = $name;
				}
			}
		}
		$known = get_option( self::STRINGS );
		$known = is_array( $known ) ? $known : array();
		$all   = $known + $names;
		if ( $all !== $known ) {
			update_option( self::STRINGS, $all, false );
		}
		if ( ! has_action( 'wpml_register_single_string' ) ) {
			return;
		}
		$done = get_option( self::STRINGS_WPML );
		$new  = array_diff_assoc( $all, is_array( $done ) ? $done : array() );
		foreach ( $new as $value ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's documented API is this action.
			do_action( 'wpml_register_single_string', self::GROUP, self::string_name( (string) $value ), (string) $value );
		}
		if ( $new ) {
			update_option( self::STRINGS_WPML, $all, false );
		}
	}

	/**
	 * A step's or option's name in the configurator's own language: its label, else its key.
	 *
	 * @param array $item A step or an option of the published form.
	 * @return string
	 */
	private static function own_name( $item ) {
		return isset( $item['label'] ) && '' !== (string) $item['label'] ? (string) $item['label'] : (string) ( $item['key'] ?? '' );
	}

	/**
	 * The name of a string in WPML and Polylang: its words (a long one by their hash: WPML keeps 160 characters).
	 *
	 * @param string $text The words.
	 * @return string
	 */
	private static function string_name( $text ) {
		return strlen( $text ) <= 160 ? $text : md5( $text );
	}

	/**
	 * A name as the store translates it: WPML String Translation, else Polylang, else as it is.
	 *
	 * @param string $text The name.
	 * @return string
	 */
	private static function store_translation( $text ) {
		if ( has_filter( 'wpml_translate_single_string' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's documented API is this filter.
			$text = apply_filters( 'wpml_translate_single_string', $text, self::GROUP, self::string_name( $text ) );
		} elseif ( function_exists( 'pll__' ) ) {
			$text = pll__( $text );
		}
		return (string) $text;
	}

	/**
	 * The language codes to look for, most precise first: fr_CA → fr_CA, fr-CA, fr-ca, fr.
	 *
	 * @return string[]
	 */
	public static function codes() {
		$locale = (string) ( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() );
		$dashed = str_replace( '_', '-', $locale );
		$parts  = explode( '-', $dashed );
		return array_values( array_unique( array_filter( array( $locale, $dashed, strtolower( $dashed ), strtolower( $parts[0] ) ) ) ) );
	}

	/**
	 * The name of a configurator step or option in the shopper's language: its translation when the configurator has
	 * one, else the store's (WPML String Translation, Polylang: register_names()), else its label, else its key. The
	 * filter `ijewel3d_label` changes it, for a shop that translates the names some other way: the 3D's choices, the
	 * cart and the order all use this name.
	 *
	 * @param array  $item A step or an option of the published form.
	 * @param string $step For an option: the key of its step. For a step: ''.
	 * @return string
	 */
	public static function label( $item, $step = '' ) {
		$text   = null;
		$labels = isset( $item['labels'] ) && is_array( $item['labels'] ) ? $item['labels'] : array();
		foreach ( self::codes() as $code ) {
			if ( isset( $labels[ $code ] ) && is_string( $labels[ $code ] ) && '' !== $labels[ $code ] ) {
				$text = $labels[ $code ];
				break;
			}
		}
		if ( null === $text ) {
			$text = self::store_translation( self::own_name( $item ) );
		}
		/**
		 * The name of a configurator step or option, as the shopper reads it.
		 *
		 * @param string $text The name: the configurator's translation for the shopper's language, else its own label.
		 * @param array  $item The step or option of the published configurator: key, label, labels.
		 * @param string $step For an option: the key of its step. For a step: ''.
		 */
		$filtered = apply_filters( 'ijewel3d_label', $text, $item, (string) $step );
		return is_string( $filtered ) && '' !== $filtered ? $filtered : $text;
	}

	/**
	 * The store's default language, when a multilingual plugin runs ('' otherwise).
	 *
	 * @return string
	 */
	public static function default_language() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's documented API is this filter.
		$lang = apply_filters( 'wpml_default_language', null );
		if ( ! $lang && function_exists( 'pll_default_language' ) ) {
			$lang = pll_default_language();
		}
		return is_string( $lang ) ? $lang : '';
	}

	/**
	 * The id of a post or term in the store's default language: the original of a translation, itself otherwise.
	 *
	 * @param int    $id   Post or term id.
	 * @param string $type Post type or taxonomy.
	 * @param bool   $term Whether it is a term.
	 * @return int
	 */
	public static function original( $id, $type, $term = false ) {
		$id   = (int) $id;
		$lang = self::default_language();
		if ( '' === $lang || ! $id ) {
			return $id;
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's documented API is this filter.
		$to = (int) apply_filters( 'wpml_object_id', $id, $type, true, $lang );
		if ( $to === $id ) {
			if ( $term && function_exists( 'pll_get_term' ) ) {
				$to = (int) pll_get_term( $id, $lang );
			} elseif ( ! $term && function_exists( 'pll_get_post' ) ) {
				$to = (int) pll_get_post( $id, $lang );
			}
		}
		return $to > 0 ? $to : $id;
	}

	/**
	 * The original of a product that is a translation, or null.
	 *
	 * @param WC_Product $product Product.
	 * @return WC_Product|null
	 */
	public static function original_product( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return null;
		}
		$id = self::original( $product->get_id(), 'product' );
		if ( $id === $product->get_id() ) {
			return null;
		}
		$original = wc_get_product( $id );
		return $original instanceof WC_Product ? $original : null;
	}

	/**
	 * The name of an attribute term in the store's default language (the words of the matches).
	 *
	 * @param WP_Term $term Term.
	 * @return string
	 */
	public static function term_name( $term ) {
		$id = self::original( $term->term_id, $term->taxonomy, true );
		if ( $id !== (int) $term->term_id ) {
			global $wpdb;
			// Read straight from the table: WPML may hand get_term() back in the current language.
			$name = $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->terms} WHERE term_id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( is_string( $name ) && '' !== $name ) {
				return wp_specialchars_decode( $name, ENT_QUOTES );
			}
		}
		return wp_specialchars_decode( $term->name, ENT_QUOTES );
	}
}
