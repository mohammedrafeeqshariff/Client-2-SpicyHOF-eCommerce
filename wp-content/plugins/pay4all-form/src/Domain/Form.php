<?php
namespace Pay4All\Form\Domain;

use Pay4All\Form\PostTypes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Thin data accessor around a p4all_form post.
 */
final class Form {

	public const META_FIELDS              = '_p4all_form_fields';
	public const META_PRODUCTS            = '_p4all_form_products';
	public const META_PRODUCT_LAYOUT      = '_p4all_form_product_layout';
	public const META_DELIVERY            = '_p4all_form_deliveries';
	public const META_PAYMENTS            = '_p4all_form_payments';
	public const META_DISPLAY             = '_p4all_form_display';

	/** Heading levels offered for the product title. */
	public const TITLE_TAGS = [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ];
	public const META_SETTINGS            = '_p4all_form_settings';
	public const META_MIN_ORDER_AMOUNT    = '_p4all_form_min_order_amount';
	public const META_MIN_ORDER_MESSAGES  = '_p4all_form_min_order_messages';
	public const META_STEP_LABELS         = '_p4all_form_step_labels';

	/**
	 * Hardcoded translations for the default client fields shipped with a
	 * fresh form. Used by default_fields() to pre-populate the i18n bag of
	 * every default field so a merchant who creates a new form in a
	 * multi-language site doesn't have to manually translate "Prénom",
	 * "Nom" etc. into every activated language.
	 *
	 * Custom fields added afterwards still go through the editor's
	 * language switcher as before.
	 *
	 * @var array<string,array<string,string>>
	 */
	private const DEFAULT_FIELD_I18N = [
		'firstname' => [ 'fr' => 'Prénom',                          'de' => 'Vorname',                    'it' => 'Nome',                              'en' => 'First name' ],
		'lastname'  => [ 'fr' => 'Nom',                             'de' => 'Nachname',                   'it' => 'Cognome',                           'en' => 'Last name' ],
		'email'     => [ 'fr' => 'E-mail',                          'de' => 'E-Mail',                     'it' => 'E-mail',                            'en' => 'Email' ],
		'phone'     => [ 'fr' => 'Téléphone',                       'de' => 'Telefon',                    'it' => 'Telefono',                          'en' => 'Phone' ],
		'company'   => [ 'fr' => 'Entreprise',                      'de' => 'Firma',                      'it' => 'Azienda',                           'en' => 'Company' ],
		'address'   => [ 'fr' => 'Adresse',                         'de' => 'Adresse',                    'it' => 'Indirizzo',                         'en' => 'Address' ],
		'zip'       => [ 'fr' => 'NPA',                             'de' => 'PLZ',                        'it' => 'CAP',                               'en' => 'ZIP / Postal code' ],
		'city'      => [ 'fr' => 'Localité',                        'de' => 'Ort',                        'it' => 'Località',                          'en' => 'City' ],
		'country'   => [ 'fr' => 'Pays',                            'de' => 'Land',                       'it' => 'Paese',                             'en' => 'Country' ],
		'comment'   => [ 'fr' => 'Commentaire',                     'de' => 'Bemerkung',                  'it' => 'Commento',                          'en' => 'Comment' ],
		'terms'     => [
			'fr' => 'En passant commande, vous acceptez nos Conditions générales de vente et notre Politique de confidentialité. Votre adresse e-mail pourra également être utilisée pour vous proposer occasionnellement des offres concernant nos produits ou services similaires. Vous pouvez vous y opposer à tout moment.',
			'de' => 'Mit Ihrer Bestellung akzeptieren Sie unsere Allgemeinen Geschäftsbedingungen und unsere Datenschutzerklärung. Ihre E-Mail-Adresse kann auch verwendet werden, um Ihnen gelegentlich Angebote zu ähnlichen Produkten oder Dienstleistungen zu unterbreiten. Sie können dem jederzeit widersprechen.',
			'it' => 'Con l\'invio dell\'ordine accettate le nostre Condizioni generali di vendita e la nostra Informativa sulla privacy. Il vostro indirizzo e-mail potrà inoltre essere utilizzato per proporvi occasionalmente offerte relative a prodotti o servizi simili. Potete opporvi in qualsiasi momento.',
			'en' => 'By placing your order, you accept our Terms and Conditions and our Privacy Policy. Your email address may also be used to occasionally send you offers concerning our similar products or services. You can opt out at any time.',
		],
	];

	/**
	 * Default client fields used when a new form is created.
	 *
	 * Each field is pre-translated into every activated language (other
	 * than the primary one) via the DEFAULT_FIELD_I18N constant — the
	 * primary lang sits in the top-level `label`, secondary langs in the
	 * `i18n[lang]` bag, same shape as ensure_field_shape() expects.
	 */
	public static function default_fields() : array {
		$activated = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
		$activated = array_values( array_intersect( $activated, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES ) );
		if ( empty( $activated ) ) { $activated = \Pay4All\Form\Admin\Settings\Schema::default_languages(); }
		$primary = $activated[0];

		// Ordre + largeurs par défaut retenus par le marchand :
		//   Entreprise (100)                  ← optionnel, sert d'en-tête
		//   Prénom (50) / Nom (50)            ← ligne à deux colonnes
		//   E-mail (100) / Téléphone (100)    ← lignes pleine largeur
		//   Adresse (100)
		//   NPA (25) / Localité (75)          ← code postal court + ville large
		//   Pays (100), Commentaire (100), Terms (100) ← suite standard
		// Les largeurs doivent rester dans l'allow-list de ensure_field_shape().
		$base = [
			[ 'key' => 'company',   'type' => 'text',     'required' => 0, 'enabled' => 1, 'width' => 100 ],
			[ 'key' => 'firstname', 'type' => 'text',     'required' => 1, 'enabled' => 1, 'width' => 50  ],
			[ 'key' => 'lastname',  'type' => 'text',     'required' => 1, 'enabled' => 1, 'width' => 50  ],
			[ 'key' => 'email',     'type' => 'email',    'required' => 1, 'enabled' => 1, 'width' => 100 ],
			[ 'key' => 'phone',     'type' => 'tel',      'required' => 1, 'enabled' => 1, 'width' => 100 ],
			[ 'key' => 'address',   'type' => 'text',     'required' => 1, 'enabled' => 1, 'width' => 100 ],
			[ 'key' => 'zip',       'type' => 'npa',      'required' => 1, 'enabled' => 1, 'width' => 25  ],
			[ 'key' => 'city',      'type' => 'text',     'required' => 1, 'enabled' => 1, 'width' => 75  ],
			[ 'key' => 'country',   'type' => 'country',  'required' => 0, 'enabled' => 1, 'width' => 100 ],
			[ 'key' => 'comment',   'type' => 'textarea', 'required' => 0, 'enabled' => 1, 'width' => 100 ],
			[ 'key' => 'terms',     'type' => 'checkbox', 'required' => 1, 'enabled' => 1, 'width' => 100 ],
		];

		$out = [];
		foreach ( $base as $f ) {
			$key  = $f['key'];
			$bag  = self::DEFAULT_FIELD_I18N[ $key ] ?? [];
			// Primary lang goes to the top-level label so the legacy
			// editors that ignore the i18n bag still render correctly.
			$f['label'] = $bag[ $primary ] ?? $key;
			// Secondary langs go into i18n[lang] so the language
			// switcher in the builder UI is pre-filled.
			$f['i18n']  = [];
			foreach ( $activated as $code ) {
				if ( $code === $primary ) { continue; }
				if ( isset( $bag[ $code ] ) ) {
					$f['i18n'][ $code ] = [ 'label' => $bag[ $code ] ];
				}
			}
			$out[] = $f;
		}
		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function fields( int $form_id ) : array {
		$raw = get_post_meta( $form_id, self::META_FIELDS, true );
		if ( is_string( $raw ) && $raw !== '' ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) { return self::ensure_field_shape( $decoded ); }
		}
		return self::default_fields();
	}

	/**
	 * Locate the key of the field that carries the shopper's postal code
	 * (NPA). Prefers the FIRST field whose type is « npa », falling back to
	 * the legacy « zip » key so pre-existing forms keep working without a
	 * schema migration. Returns an empty string when the form has no
	 * postal-code-shaped field at all.
	 */
	public static function npa_field_key( int $form_id ) : string {
		$fields = self::fields( $form_id );
		// Same lookup strategy as the client-side readCustomerNpa() in
		// form.js — every hop is a fallback so a form that pre-dates the
		// « npa » field type still gets its NPA gate honoured on the
		// server.
		//   1. First enabled field with type === « npa »
		foreach ( $fields as $f ) {
			if ( ( $f['type'] ?? '' ) === 'npa' && ( $f['enabled'] ?? 1 ) ) {
				return (string) ( $f['key'] ?? '' );
			}
		}
		//   2. Legacy exact key « zip »
		foreach ( $fields as $f ) {
			if ( ( $f['key'] ?? '' ) === 'zip' ) { return 'zip'; }
		}
		//   3. Key starts with « npa » (« npa », « npa_xxx » from a duplicate)
		foreach ( $fields as $f ) {
			$k = (string) ( $f['key'] ?? '' );
			if ( $k !== '' && stripos( $k, 'npa' ) === 0 ) { return $k; }
		}
		//   4. Key contains « postal » or « zip » anywhere
		foreach ( $fields as $f ) {
			$k = (string) ( $f['key'] ?? '' );
			if ( $k !== '' && ( stripos( $k, 'postal' ) !== false || stripos( $k, 'zip' ) !== false ) ) {
				return $k;
			}
		}
		return '';
	}

	/**
	 * Field keys that are STRICTLY locked : the builder renders their × as
	 * greyed-out (non-clickable) and save_fields() re-injects them if a
	 * merchant hand-crafted the JSON to drop them. Kept minimal on purpose
	 * so the merchant stays in control of the address / postal-code block.
	 */
	public const PROTECTED_KEYS = [ 'firstname', 'lastname', 'email', 'terms' ];

	/**
	 * Pinned optional-default keys : ship on every new form (via
	 * default_fields()) but the merchant can delete them from the builder.
	 * When re-added via the picker, they keep their pinned key + type +
	 * default labels so downstream code (customer directory sync, delivery
	 * NPA gate, invoice block) keeps finding them by name.
	 */
	public const PRESET_KEYS = [ 'address', 'zip', 'city', 'country', 'phone', 'company', 'comment' ];

	/**
	 * Builds a full field row for one of the PRESET_KEYS, ready to be
	 * pushed into the fields array. Used by the JS builder to seed a
	 * re-added row with the correct key + type + width + per-language
	 * labels. Returns null when the key isn't in PRESET_KEYS.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function preset_row_for( string $key ) : ?array {
		if ( ! in_array( $key, self::PRESET_KEYS, true ) ) { return null; }
		$type_map = [
			'address' => 'text',
			'zip'     => 'npa',
			'city'    => 'text',
			'country' => 'country',
			'phone'   => 'tel',
			'company' => 'text',
			'comment' => 'textarea',
		];
		$width_map = [
			'address' => 100, 'zip' => 25, 'city' => 75, 'country' => 100,
			'phone'   => 100, 'company' => 100, 'comment' => 100,
		];
		$required_map = [
			'address' => 1, 'zip' => 1, 'city' => 1, 'country' => 0,
			'phone'   => 1, 'company' => 0, 'comment' => 0,
		];
		$bag = self::DEFAULT_FIELD_I18N[ $key ] ?? [];
		return [
			'key'       => $key,
			'type'      => $type_map[ $key ] ?? 'text',
			'label'     => $bag['fr'] ?? $key,
			'placeholder' => '',
			'help'      => '',
			'required'  => (int) ( $required_map[ $key ] ?? 0 ),
			'enabled'   => 1,
			'width'     => (int) ( $width_map[ $key ] ?? 100 ),
			'options'   => [],
			'html'      => '',
			'i18n'      => [
				'de' => [ 'label' => $bag['de'] ?? '' ],
				'it' => [ 'label' => $bag['it'] ?? '' ],
				'en' => [ 'label' => $bag['en'] ?? '' ],
			],
		];
	}

	public static function save_fields( int $form_id, array $fields ) : void {
		$clean = self::ensure_field_shape( $fields );

		// Defence in depth : if any protected key went missing (bad JSON,
		// direct DB edit), restore it from default_fields() before persist.
		$present = [];
		foreach ( $clean as $f ) {
			if ( ! empty( $f['key'] ) ) { $present[ (string) $f['key'] ] = true; }
		}
		$missing = array_diff( self::PROTECTED_KEYS, array_keys( $present ) );
		if ( ! empty( $missing ) ) {
			$defaults = self::default_fields();
			foreach ( $defaults as $df ) {
				if ( in_array( (string) $df['key'], $missing, true ) ) {
					$clean[] = $df;
				}
			}
		}

		// JSON_UNESCAPED_UNICODE keeps accents readable in the DB and avoids
		// the "Prénom" literal showing up if the JSON is ever rendered
		// without a decode step.
		update_post_meta( $form_id, self::META_FIELDS, wp_json_encode( $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * @return int[]
	 */
	public static function product_ids( int $form_id ) : array {
		$raw = get_post_meta( $form_id, self::META_PRODUCTS, true );
		if ( ! is_array( $raw ) ) { return []; }
		return array_values( array_map( 'absint', $raw ) );
	}

	/**
	 * Ordered mix of products and section headings, used by the form builder
	 * and the public renderer. Items have one of these shapes:
	 *
	 *   [ 'type' => 'product', 'id' => int ]
	 *   [ 'type' => 'heading', 'id' => string, 'titles' => array<string,string> ]
	 *
	 * Falls back to a flat list of all products in META_PRODUCTS for forms
	 * created before headings existed.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function product_layout( int $form_id ) : array {
		$raw = get_post_meta( $form_id, self::META_PRODUCT_LAYOUT, true );
		if ( is_array( $raw ) && ! empty( $raw ) ) {
			return self::ensure_layout_shape( $raw );
		}
		$out = [];
		foreach ( self::product_ids( $form_id ) as $pid ) {
			$out[] = [ 'type' => 'product', 'id' => (int) $pid ];
		}
		return $out;
	}

	/**
	 * Persist the rich layout AND derive {@see META_PRODUCTS} from it so
	 * existing callers that only need the product IDs (queries, counts,
	 * exports) keep working unchanged.
	 *
	 * @param array<int,array<string,mixed>> $layout
	 */
	public static function save_product_layout( int $form_id, array $layout ) : void {
		$clean = self::ensure_layout_shape( $layout );
		update_post_meta( $form_id, self::META_PRODUCT_LAYOUT, $clean );

		$pids = [];
		foreach ( $clean as $item ) {
			if ( ( $item['type'] ?? '' ) === 'product' && ! empty( $item['id'] ) ) {
				$pids[] = (int) $item['id'];
			}
		}
		update_post_meta( $form_id, self::META_PRODUCTS, array_values( array_unique( $pids ) ) );
	}

	/**
	 * Reads a heading title in the requested language with a fallback chain:
	 * requested lang â†’ primary lang â†’ first non-empty value.
	 */
	public static function heading_title( array $heading_item, ?string $lang = null ) : string {
		$titles = isset( $heading_item['titles'] ) && is_array( $heading_item['titles'] )
			? $heading_item['titles']
			: [];
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}
		if ( isset( $titles[ $lang ] ) && trim( (string) $titles[ $lang ] ) !== '' ) {
			return (string) $titles[ $lang ];
		}
		$activated = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
		$activated = array_values( array_intersect( $activated, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES ) );
		if ( ! empty( $activated ) && isset( $titles[ $activated[0] ] ) && trim( (string) $titles[ $activated[0] ] ) !== '' ) {
			return (string) $titles[ $activated[0] ];
		}
		foreach ( $titles as $val ) {
			if ( trim( (string) $val ) !== '' ) { return (string) $val; }
		}
		return '';
	}

	/**
	 * Sanitises every item of a layout list. Drops items that don't conform
	 * to one of the two known shapes; ignores stray keys.
	 *
	 * @param array<int,array<string,mixed>> $layout
	 * @return array<int,array<string,mixed>>
	 */
	private static function ensure_layout_shape( array $layout ) : array {
		$out = [];
		foreach ( $layout as $item ) {
			if ( ! is_array( $item ) ) { continue; }
			$type = isset( $item['type'] ) ? (string) $item['type'] : '';
			if ( $type === 'product' ) {
				$pid = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
				if ( $pid > 0 ) {
					$out[] = [ 'type' => 'product', 'id' => $pid ];
				}
			} elseif ( $type === 'heading' ) {
				$hid    = isset( $item['id'] ) ? sanitize_key( (string) $item['id'] ) : '';
				if ( $hid === '' ) { $hid = 'h_' . substr( wp_generate_uuid4(), 0, 8 ); }
				$titles = [];
				$bag    = isset( $item['titles'] ) && is_array( $item['titles'] ) ? $item['titles'] : [];
				foreach ( $bag as $lang => $val ) {
					$lang = strtolower( sanitize_key( (string) $lang ) );
					if ( ! in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) { continue; }
					$val = sanitize_text_field( (string) $val );
					if ( $val !== '' ) { $titles[ $lang ] = $val; }
				}
				// Skip a heading where every language is empty — there's nothing
				// to render and it would just create dead rows on reload.
				if ( ! empty( $titles ) ) {
					$out[] = [ 'type' => 'heading', 'id' => $hid, 'titles' => $titles ];
				}
			}
		}
		return $out;
	}

	/**
	 * @return int[]
	 */
	public static function delivery_ids( int $form_id ) : array {
		$raw = get_post_meta( $form_id, self::META_DELIVERY, true );
		if ( ! is_array( $raw ) ) { return []; }
		return array_values( array_map( 'absint', $raw ) );
	}

	/**
	 * Payment methods the merchant explicitly allowed on this form, as a list
	 * of method keys (e.g. ['pickup', 'twint_auto']).
	 *
	 * Returns an empty array in two distinct cases:
	 *   - the picker has never been saved (use {@see has_payment_methods_set}
	 *     to disambiguate; callers usually fall back to "all available")
	 *   - the merchant explicitly unchecked everything
	 *
	 * @return string[]
	 */
	public static function payment_methods( int $form_id ) : array {
		$raw = get_post_meta( $form_id, self::META_PAYMENTS, true );
		if ( ! is_array( $raw ) ) { return []; }
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', $raw ) ) ) );
	}

	/**
	 * Whether the per-form payment picker has been saved at least once.
	 *
	 * Uses {@see metadata_exists} so an explicit empty selection (= "no method
	 * proposed on this form") is preserved correctly across renders instead of
	 * being silently reset to "all checked" by back-compat fallbacks.
	 */
	public static function has_payment_methods_set( int $form_id ) : bool {
		return metadata_exists( 'post', $form_id, self::META_PAYMENTS );
	}

	public static function form_settings( int $form_id ) : array {
		$raw = get_post_meta( $form_id, self::META_SETTINGS, true );
		return is_array( $raw ) ? $raw : [];
	}

	/**
	 * Per-form display overrides for the product picker.
	 *
	 * Each key may be:
	 *   - 'layout'                : ''|'grid'|'list'                     ('' = use global default)
	 *   - 'show_photos'           : ''|'1'|'0'                           ('' = use global default)
	 *   - 'show_descriptions'     : ''|'1'|'0'                           ('' = use global default)
	 *   - 'show_step_nav'         : '1'|'0'                              (default '1')
	 *   - 'show_filters'          : '1'|'0'                              (default '0')
	 *   - 'show_filter_counts'    : '1'|'0'                              (default '1')
	 *   - 'photo_size'            : ''|'small'|'medium'|'large'|'custom' ('' = plugin fallback, 120 px)
	 *   - 'photo_size_custom_px'  : positive int (only meaningful when photo_size = 'custom')
	 *
	 * @return array{layout:string,show_photos:string,show_descriptions:string,show_step_nav:string,show_filters:string,show_filter_counts:string,photo_size:string,photo_size_custom_px:int}
	 */
	public static function display_settings( int $form_id ) : array {
		$raw = get_post_meta( $form_id, self::META_DISPLAY, true );
		if ( ! is_array( $raw ) ) { $raw = []; }
		// A form that has never been saved (or has never touched the display
		// panel) gets photos + descriptions ON by default. Merchant-desired :
		// « lors de la création d'un formulaire, il faut afficher les photos
		// et les descriptions ». Detected by the absence of the meta key
		// itself — once the merchant hits Save (even without changing the
		// display settings), a real array lands here and the current values
		// win, so an explicit « Par défaut » (empty string) survives round-
		// trips.
		$is_new = ! metadata_exists( 'post', $form_id, self::META_DISPLAY );
		$photos_default = $is_new ? '1' : '';
		$descs_default  = $is_new ? '1' : '';
		return [
			'layout'            => isset( $raw['layout'] ) && in_array( $raw['layout'], [ 'grid', 'list' ], true ) ? (string) $raw['layout'] : '',
			'show_photos'       => isset( $raw['show_photos'] )       && in_array( (string) $raw['show_photos'],       [ '0', '1' ], true ) ? (string) $raw['show_photos']       : $photos_default,
			'show_descriptions' => isset( $raw['show_descriptions'] ) && in_array( (string) $raw['show_descriptions'], [ '0', '1' ], true ) ? (string) $raw['show_descriptions'] : $descs_default,
			// Default ON: existing forms keep the step bar visible until the
			// merchant explicitly turns it off.
			'show_step_nav'     => isset( $raw['show_step_nav'] ) && (string) $raw['show_step_nav'] === '0' ? '0' : '1',
			// Default OFF: filter widget stays hidden on existing forms until
			// the merchant explicitly opts in.
			'show_filters'      => isset( $raw['show_filters'] ) && (string) $raw['show_filters'] === '1' ? '1' : '0',
			// Default ON: when the filter widget is enabled, the "(n)" count
			// hint is shown next to each cat / sub-cat / brand / sub-brand.
			'show_filter_counts'=> isset( $raw['show_filter_counts'] ) && (string) $raw['show_filter_counts'] === '0' ? '0' : '1',
			// How several values picked inside the SAME taxonomy combine.
			// 'or' (default) keeps the historical union : a product shows if
			// it matches any one of them. 'and' asks for an intersection :
			// the product must carry every selected value. Different
			// taxonomies are always combined with AND, whatever this says.
			'filter_logic'      => isset( $raw['filter_logic'] ) && (string) $raw['filter_logic'] === 'and' ? 'and' : 'or',
			// Heading level used for product titles.
			//   ''      — « Par défaut » : h4 carrying the plugin's own
			//             .p4all-product-title styling, what every existing
			//             form already renders.
			//   h1..h6  — that tag, WITHOUT the class, so the heading inherits
			//             the theme's own styling for that level.
			'title_tag'         => isset( $raw['title_tag'] ) && in_array( (string) $raw['title_tag'], self::TITLE_TAGS, true ) ? (string) $raw['title_tag'] : '',
			// Empty '' = fall back to the built-in default (120 px). The 3
			// preset sizes are 60 / 120 / 200 px. 'custom' means the merchant
			// picked their own value in photo_size_custom_px below.
			'photo_size'        => isset( $raw['photo_size'] ) && in_array( (string) $raw['photo_size'], [ 'small', 'medium', 'large', 'custom' ], true ) ? (string) $raw['photo_size'] : '',
			// Clamped to a sane range so a merchant typo (e.g. 5000 px) can't
			// visually break the layout. 0 means « unset » — the render layer
			// will fall back to 120 px if photo_size = 'custom' but the input
			// was left empty.
			'photo_size_custom_px' => isset( $raw['photo_size_custom_px'] ) ? max( 0, min( 1000, (int) $raw['photo_size_custom_px'] ) ) : 0,
			// Number of columns for the grid layout. 1-4 (default 2). Only
			// applied on tablets + desktops ; the CSS forces 1 column on
			// smartphones no matter what the merchant picked, so mobile
			// visitors always get a full-width product card.
			'grid_columns'      => isset( $raw['grid_columns'] ) && in_array( (int) $raw['grid_columns'], [ 1, 2, 3, 4 ], true ) ? (int) $raw['grid_columns'] : 2,
		];
	}

	/**
	 * Resolves the effective photo size (in pixels) for a given form based on
	 * its display settings. Returns 0 when the merchant left the picklist on
	 * « Par défaut » — the render layer then applies zero explicit sizing and
	 * lets the CSS defaults kick in.
	 */
	public static function photo_size_px( array $display ) : int {
		$choice = (string) ( $display['photo_size'] ?? '' );
		switch ( $choice ) {
			case 'small':  return 60;
			case 'medium': return 120;
			case 'large':  return 200;
			case 'custom':
				$px = (int) ( $display['photo_size_custom_px'] ?? 0 );
				// Empty custom input → same fallback as « moyenne » so the
				// picklist choice at least gets a visible effect.
				return $px > 0 ? $px : 120;
			default:
				return 0;
		}
	}

	/**
	 * Per-form minimum-order threshold. Legacy fallback : the previous global
	 * setting (Réglages › Commandes › Montant minimum de commande) is used
	 * when the form-scoped meta hasn't been saved yet, so existing installs
	 * keep enforcing the same floor until the merchant reconfigures.
	 */
	public static function min_order_amount( int $form_id ) : float {
		$raw = get_post_meta( $form_id, self::META_MIN_ORDER_AMOUNT, true );
		if ( $raw !== '' && $raw !== null && $raw !== false ) {
			return max( 0.0, (float) $raw );
		}
		$legacy = \Pay4All\Form\Admin\Settings\Schema::get( 'min_order_amount', 0 );
		return max( 0.0, (float) $legacy );
	}

	/**
	 * @return array<string,string> messages by language code
	 */
	public static function min_order_messages( int $form_id ) : array {
		$raw = get_post_meta( $form_id, self::META_MIN_ORDER_MESSAGES, true );
		if ( is_array( $raw ) && ! empty( $raw ) ) { return $raw; }
		$legacy = \Pay4All\Form\Admin\Settings\Schema::get( 'min_order_messages', [] );
		return is_array( $legacy ) ? $legacy : [];
	}

	/**
	 * Whitelist of tab keys the merchant may rename. Anything outside this
	 * list is silently dropped on save so a rogue POST can't stash arbitrary
	 * strings inside our meta.
	 */
	public const STEP_LABEL_KEYS = [ 'products', 'customer', 'delivery', 'payment', 'summary' ];

	/**
	 * Full per-language override table for every step-bar tab. Structure :
	 *   [
	 *     'products' => [ 'fr' => 'Prestations', 'de' => 'Leistungen', ... ],
	 *     'customer' => [ 'fr' => 'Vos infos', ... ],
	 *     ...
	 *   ]
	 * Only non-empty leaves are returned - callers fall back to the
	 * translated default for missing entries.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function step_labels( int $form_id ) : array {
		$raw = get_post_meta( $form_id, self::META_STEP_LABELS, true );
		if ( ! is_array( $raw ) ) { return []; }
		$out = [];
		foreach ( self::STEP_LABEL_KEYS as $key ) {
			if ( ! isset( $raw[ $key ] ) || ! is_array( $raw[ $key ] ) ) { continue; }
			foreach ( $raw[ $key ] as $code => $val ) {
				$c = strtolower( substr( (string) $code, 0, 2 ) );
				$v = trim( (string) $val );
				if ( $c !== '' && $v !== '' ) { $out[ $key ][ $c ] = $v; }
			}
		}
		return $out;
	}

	/**
	 * Resolves the merchant override for a single tab + language, with
	 * fallback through the primary language. Returns an empty string when
	 * nothing has been customised so the template can substitute the
	 * built-in translation.
	 */
	public static function step_label_for( int $form_id, string $tab, string $lang ) : string {
		if ( ! in_array( $tab, self::STEP_LABEL_KEYS, true ) ) { return ''; }
		$all = self::step_labels( $form_id );
		$labels = $all[ $tab ] ?? [];
		if ( isset( $labels[ $lang ] ) && $labels[ $lang ] !== '' ) { return $labels[ $lang ]; }
		$primary = \Pay4All\Form\Domain\Language::primary();
		if ( isset( $labels[ $primary ] ) && $labels[ $primary ] !== '' ) { return $labels[ $primary ]; }
		return '';
	}

	/**
	 * Back-compat wrappers so external code / earlier template edits keep
	 * working after the generalisation to all five tabs.
	 * @deprecated 3.0.2 use step_labels() / step_label_for( $form_id, 'products', $lang )
	 */
	public static function step_products_labels( int $form_id ) : array {
		$all = self::step_labels( $form_id );
		return $all['products'] ?? [];
	}

	public static function step_products_label_for( int $form_id, string $lang ) : string {
		return self::step_label_for( $form_id, 'products', $lang );
	}

	/**
	 * Make sure each field has the expected keys and acceptable values.
	 *
	 * @param array<int,array<string,mixed>> $fields
	 * @return array<int,array<string,mixed>>
	 */
	/** Per-field text keys that can have translations stored in `i18n[$lang]`. */
	public const TRANSLATABLE_KEYS = [ 'label', 'placeholder', 'help', 'options', 'html' ];

	private static function ensure_field_shape( array $fields ) : array {
		$out   = [];
		$types = [ 'text', 'textarea', 'email', 'tel', 'number', 'npa', 'select', 'radio', 'checkbox', 'checkbox_group', 'date', 'hidden', 'paragraph', 'divider', 'country' ];
		foreach ( $fields as $f ) {
			if ( ! is_array( $f ) ) { continue; }
			$key  = isset( $f['key'] ) ? sanitize_key( (string) $f['key'] ) : '';
			$type = isset( $f['type'] ) ? sanitize_key( (string) $f['type'] ) : 'text';
			if ( ! in_array( $type, $types, true ) ) { $type = 'text'; }
			// Auto-upgrade the `country` key from its legacy `text` type
			// to the new dedicated `country` picker type so forms created
			// before the country feature landed pick up the dropdown on
			// the next page render (transparent migration, no data loss).
			if ( $key === 'country' && $type === 'text' ) {
				$type = 'country';
			}
			if ( $key === '' ) {
				$key = $type . '_' . wp_generate_uuid4();
				$key = substr( $key, 0, 60 );
			}

			// Per-language overrides — everything except the primary lang is
			// stored here. Shape: i18n => [ 'de' => [ 'label' => ..., ... ], 'it' => [...], 'en' => [...] ].
			$i18n_raw = isset( $f['i18n'] ) && is_array( $f['i18n'] ) ? $f['i18n'] : [];
			$i18n_out = [];
			foreach ( $i18n_raw as $lang => $vals ) {
				$lang = strtolower( sanitize_key( (string) $lang ) );
				if ( ! in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) || ! is_array( $vals ) ) {
					continue;
				}
				$entry = [];
				if ( isset( $vals['label'] ) )       { $entry['label']       = sanitize_text_field( (string) $vals['label'] ); }
				if ( isset( $vals['placeholder'] ) ) { $entry['placeholder'] = sanitize_text_field( (string) $vals['placeholder'] ); }
				if ( isset( $vals['help'] ) )        { $entry['help']        = sanitize_text_field( (string) $vals['help'] ); }
				if ( isset( $vals['options'] ) && is_array( $vals['options'] ) ) {
					$entry['options'] = array_values( array_filter( array_map( 'sanitize_text_field', $vals['options'] ) ) );
				}
				if ( isset( $vals['html'] ) )        { $entry['html']        = wp_kses_post( (string) $vals['html'] ); }
				if ( ! empty( $entry ) )             { $i18n_out[ $lang ]    = $entry; }
			}

			// Desktop width, in percent. Merchant-editable via a picker in the
			// field editor modal (builder.js). Constrained to a small allow-list
			// so the CSS grid stays predictable. Smartphones fall back to 100 %
			// via a media query in assets/public/css/form.css.
			$width = isset( $f['width'] ) ? (int) $f['width'] : 100;
			if ( ! in_array( $width, [ 25, 33, 50, 66, 75, 100 ], true ) ) { $width = 100; }

			$primary_label = isset( $f['label'] ) ? sanitize_text_field( (string) $f['label'] ) : $key;

			$out[] = [
				'key'         => $key,
				'type'        => $type,
				'label'       => $primary_label,
				'placeholder' => isset( $f['placeholder'] ) ? sanitize_text_field( (string) $f['placeholder'] ) : '',
				'help'        => isset( $f['help'] ) ? sanitize_text_field( (string) $f['help'] ) : '',
				'required'    => empty( $f['required'] ) ? 0 : 1,
				'enabled'     => empty( $f['enabled'] ) ? 0 : 1,
				'width'       => $width,
				'options'     => isset( $f['options'] ) && is_array( $f['options'] )
					? array_values( array_filter( array_map( 'sanitize_text_field', $f['options'] ) ) )
					: [],
				'html'        => isset( $f['html'] ) ? wp_kses_post( (string) $f['html'] ) : '',
				// Cast to object so an empty i18n bag serialises as `{}` and not
				// `[]`. Without this cast the JS builder sees an Array, sets
				// `field.i18n[lang] = {...}` as a non-numeric property, and
				// JSON.stringify silently drops it on save â†’ translations lost.
				'i18n'        => empty( $i18n_out ) ? (object) [] : $i18n_out,
			];
		}
		return $out;
	}

	/**
	 * Returns the field collection with translatable keys (label, placeholder,
	 * help, options, html) flattened to the requested language. Used by the
	 * shortcode renderer so the template stays language-agnostic.
	 *
	 * Resolution per key: i18n[$lang][$key] (if non-empty) â†’ top-level $key.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function fields_localized( int $form_id, ?string $lang = null ) : array {
		if ( $lang === null ) {
			$lang = \Pay4All\Form\Domain\Language::current();
		}
		$out = [];
		foreach ( self::fields( $form_id ) as $f ) {
			$out[] = self::localize_field( $f, $lang );
		}
		return $out;
	}

	/**
	 * Flattens a single field to one language. Untranslated values fall back
	 * to the primary (top-level) values, so a form with a missing translation
	 * silently renders the admin language for that field rather than blank.
	 *
	 * @param array<string,mixed> $field
	 * @return array<string,mixed>
	 */
	public static function localize_field( array $field, string $lang ) : array {
		$i18n = isset( $field['i18n'] ) && is_array( $field['i18n'] ) ? $field['i18n'] : [];
		$tr   = isset( $i18n[ $lang ] ) && is_array( $i18n[ $lang ] ) ? $i18n[ $lang ] : [];
		foreach ( self::TRANSLATABLE_KEYS as $k ) {
			if ( ! isset( $tr[ $k ] ) ) { continue; }
			// Skip empty translations so the primary value wins — otherwise a
			// merchant could accidentally show blank labels by toggling a
			// language and saving without translating.
			if ( is_string( $tr[ $k ] ) && trim( $tr[ $k ] ) === '' ) { continue; }
			if ( is_array( $tr[ $k ] ) && count( $tr[ $k ] ) === 0 )  { continue; }
			$field[ $k ] = $tr[ $k ];
		}
		// The flat shape returned here is what the template expects; it
		// doesn't need the i18n bag to keep walking around in $ctx.
		unset( $field['i18n'] );
		return $field;
	}

	public static function shortcode( int $form_id ) : string {
		return '[pay4all_form id="' . $form_id . '"]';
	}
}
