<?php
namespace Pay4All\Form\Admin\Products;

use Pay4All\Form\Admin\Assets;
use Pay4All\Form\PostTypes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Content picker sitting next to each per-language « Learn more » URL field
 * on the product edit screen. The merchant clicks « 🔗 Rechercher », types
 * a few characters, picks a result (page / post / product / any public CPT
 * or media attachment) and the full permalink lands in the URL input.
 *
 * WPML / Polylang aware — for regular posts we filter by the language of
 * the tab that opened the picker so the DE tab only surfaces DE pages, etc.
 * Media attachments stay language-agnostic (a PDF is the same file in every
 * locale, and duplicating it per language would be surprising).
 *
 * Sécurité : nonce + `edit_posts`, allowlist des post_types (pas de
 * revisions / nav_menu_item / auto-drafts).
 */
final class LinkPicker {

	public const AJAX_ACTION = 'p4all_link_search';
	public const NONCE       = 'p4all_link_search_nonce';
	public const MAX_RESULTS = 20;

	public static function register() : void {
		add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue' ] );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, [ self::class, 'handle_ajax' ] );
	}

	public static function enqueue( $hook ) : void {
		// Uniquement sur l'écran d'édition d'un produit Pay4All Shop.
		if ( $hook !== 'post.php' && $hook !== 'post-new.php' ) { return; }
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->post_type !== PostTypes::PRODUCT ) { return; }

		$data = [
			'ajaxurl'  => admin_url( 'admin-ajax.php' ),
			'action'   => self::AJAX_ACTION,
			'nonce'    => wp_create_nonce( self::NONCE ),
			'labels'   => [
				'search_ph'  => __( 'Search a page, post, product or media…', 'pay4all-form' ),
				'searching'  => __( 'Searching…', 'pay4all-form' ),
				'no_results' => __( 'No results.', 'pay4all-form' ),
				'open'       => __( 'Search for a link', 'pay4all-form' ),
				'close'      => __( 'Close', 'pay4all-form' ),
				'error'      => __( 'Error, please try again.', 'pay4all-form' ),
			],
		];

		wp_add_inline_script(
			Assets::HANDLE_JS,
			'window.p4allLinkPicker = ' . wp_json_encode( $data ) . ';',
			'before'
		);
	}

	/**
	 * AJAX handler. Expects `s` (query) and `lang` (fr/de/it/en).
	 * Returns [ { title, url, type_label, is_media } ] JSON.
	 */
	public static function handle_ajax() : void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => 'forbidden' ], 403 );
		}
		check_ajax_referer( self::NONCE, 'nonce' );

		$s    = isset( $_POST['s'] )    ? sanitize_text_field( wp_unslash( (string) $_POST['s'] ) )    : '';
		$lang = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) )        : '';
		if ( strlen( $s ) < 2 ) {
			wp_send_json_success( [] );
		}

		$results = [];

		// -----------------------------------------------------------------
		// 1) Pages / posts / products / public CPTs — filtered by language.
		// -----------------------------------------------------------------
		$post_types = self::searchable_post_types();

		// WPML / Polylang: switch to the requested language BEFORE running
		// the query so their translation glue kicks in transparently.
		$restore = self::switch_language( $lang );

		$q = new \WP_Query( [
			's'                   => $s,
			'post_type'           => $post_types,
			'post_status'         => [ 'publish', 'private' ],
			'posts_per_page'      => self::MAX_RESULTS,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'orderby'             => 'relevance',
			'suppress_filters'    => false, // laisse WPML/Polylang filtrer
		] );
		if ( $q->have_posts() ) {
			foreach ( $q->posts as $p ) {
				$results[] = [
					'title'      => (string) get_the_title( $p ),
					'url'        => (string) get_permalink( $p ),
					'type_label' => self::type_label( (string) $p->post_type ),
					'is_media'   => false,
				];
			}
		}

		if ( $restore ) { $restore(); }

		// -----------------------------------------------------------------
		// 2) Médias / attachments — non filtrés par langue (option (a)).
		//    On les cherche à part parce que wp_link_query / la boîte
		//    Insert Link n'inclut jamais les attachments.
		// -----------------------------------------------------------------
		$slots_left = self::MAX_RESULTS - count( $results );
		if ( $slots_left > 0 ) {
			// SECURITY / i18n: we intentionally bypass WPML / Polylang
			// filters on the media query so a PDF (or image) can be linked
			// from every language tab of the product regardless of any
			// language WPML/Polylang may have attached to the attachment
			// row. This is the explicit design choice — one media file is
			// shared across all locales, not duplicated.
			// phpcs:disable WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- language-agnostic media search is required by the picker UX.
			$m = new \WP_Query( [
				's'                => $s,
				'post_type'        => 'attachment',
				'post_status'      => 'inherit',
				'posts_per_page'   => $slots_left,
				'no_found_rows'    => true,
				'orderby'          => 'relevance',
				'suppress_filters' => true,
			] );
			// phpcs:enable WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters
			if ( $m->have_posts() ) {
				foreach ( $m->posts as $p ) {
					$url = (string) wp_get_attachment_url( $p->ID );
					if ( $url === '' ) { continue; }
					$mime  = (string) get_post_mime_type( $p );
					$ext   = self::extension_from_mime( $mime, $url );
					$title = (string) get_the_title( $p );
					if ( $title === '' ) { $title = basename( wp_parse_url( $url, PHP_URL_PATH ) ?: '' ); }
					$results[] = [
						'title'      => $title,
						'url'        => $url,
						'type_label' => $ext !== '' ? strtoupper( $ext ) : __( 'Media', 'pay4all-form' ),
						'is_media'   => true,
					];
				}
			}
		}

		wp_send_json_success( $results );
	}

	// ---------------------------------------------------------------------
	// Internals
	// ---------------------------------------------------------------------

	/**
	 * Post types recherchables : tous les publics + tous ceux
	 * `show_in_menu` / `show_in_admin_bar`, moins la liste noire technique.
	 * @return string[]
	 */
	private static function searchable_post_types() : array {
		$types = get_post_types( [ 'public' => true ], 'names' );
		$blacklist = [ 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' ];
		foreach ( $blacklist as $b ) { unset( $types[ $b ] ); }
		return array_values( $types );
	}

	/**
	 * Switch WPML / Polylang à la langue demandée le temps d'un `WP_Query`.
	 * Retourne un callback à appeler pour rétablir l'état d'origine, ou
	 * `null` si aucune bascule n'a été effectuée (langue vide, plugin
	 * absent, ou langue déjà active).
	 */
	private static function switch_language( string $lang ) : ?callable {
		if ( $lang === '' ) { return null; }

		// -- Polylang -----------------------------------------------------
		if ( function_exists( 'pll_current_language' ) && function_exists( 'PLL' ) ) {
			$previous = (string) pll_current_language();
			if ( $previous !== $lang ) {
				// PLL()->curlang est un objet PLL_Language.
				$model = \PLL()->model ?? null;
				if ( $model && method_exists( $model, 'get_language' ) ) {
					$target = $model->get_language( $lang );
					if ( $target ) {
						$prev_obj = \PLL()->curlang ?? null;
						\PLL()->curlang = $target;
						return static function () use ( $prev_obj ) {
							\PLL()->curlang = $prev_obj;
						};
					}
				}
			}
			return null;
		}

		// -- WPML ---------------------------------------------------------
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- wpml_switch_language is WPML's own public API ; it must be invoked verbatim (not prefixed) to trigger their language switcher.
		if ( defined( 'ICL_LANGUAGE_CODE' ) && has_filter( 'wpml_current_language' ) ) {
			do_action( 'wpml_switch_language', $lang );
			return static function () {
				do_action( 'wpml_switch_language', null );
			};
		}
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		return null;
	}

	private static function type_label( string $post_type ) : string {
		$obj = get_post_type_object( $post_type );
		if ( $obj && ! empty( $obj->labels->singular_name ) ) {
			return (string) $obj->labels->singular_name;
		}
		return ucfirst( $post_type );
	}

	private static function extension_from_mime( string $mime, string $url ) : string {
		if ( $mime !== '' ) {
			$map = [
				'application/pdf'    => 'pdf',
				'image/jpeg'         => 'jpg',
				'image/png'          => 'png',
				'image/gif'          => 'gif',
				'image/svg+xml'      => 'svg',
				'image/webp'         => 'webp',
				'audio/mpeg'         => 'mp3',
				'video/mp4'          => 'mp4',
				'application/zip'    => 'zip',
				'text/plain'         => 'txt',
				'text/csv'           => 'csv',
				'application/msword' => 'doc',
			];
			if ( isset( $map[ $mime ] ) ) { return $map[ $mime ]; }
		}
		$ext = pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION );
		return is_string( $ext ) ? strtolower( $ext ) : '';
	}
}
