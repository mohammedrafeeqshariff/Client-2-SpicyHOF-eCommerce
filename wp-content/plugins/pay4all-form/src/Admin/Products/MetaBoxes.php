<?php
namespace Pay4All\Form\Admin\Products;

use Pay4All\Form\PostTypes;
use Pay4All\Form\Domain\Product;
use Pay4All\Form\Services\Currency;
use Pay4All\Form\Integrations\Pro;
use Pay4All\Form\Admin\Menu;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MetaBoxes {

	public const NONCE = 'p4all_product_save';

	public static function register() : void {
		add_action( 'add_meta_boxes', [ self::class, 'add_boxes' ] );
		add_action( 'save_post_' . PostTypes::PRODUCT, [ self::class, 'save' ], 10, 2 );
		add_filter( 'manage_' . PostTypes::PRODUCT . '_posts_columns', [ self::class, 'columns' ] );
		add_action( 'manage_' . PostTypes::PRODUCT . '_posts_custom_column', [ self::class, 'render_column' ], 10, 2 );
		// Enable file uploads (virtual product file) on the product edit form.
		add_action( 'post_edit_form_tag', [ self::class, 'multipart_form_tag' ] );
		// Title is mandatory : gate the Publish / Update submit both
		// client-side (immediate feedback, focus the field) and server-
		// side (rejects tampered POSTs that skipped the JS check).
		add_action( 'admin_footer-post.php',     [ self::class, 'print_require_title_js' ] );
		add_action( 'admin_footer-post-new.php', [ self::class, 'print_require_title_js' ] );
		add_filter( 'wp_insert_post_data',       [ self::class, 'reject_empty_title' ], 10, 2 );
	}

	/**
	 * Emits a small inline script on the product edit / new screen that
	 * blocks any submit action (Publish, Update, Save Draft) when the
	 * title is empty. Alerts + focuses the title so the merchant sees
	 * what's missing without having to scroll.
	 */
	public static function print_require_title_js() : void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->post_type !== PostTypes::PRODUCT ) { return; }
		$msg = wp_json_encode( __( 'Please give the product a title before saving.', 'pay4all-form' ) );
		?>
		<script>
		(function () {
			var form = document.getElementById('post');
			if (!form) { return; }
			form.addEventListener('submit', function (ev) {
				var titleEl = document.getElementById('title');
				if (!titleEl || titleEl.value.trim() === '') {
					ev.preventDefault();
					if (titleEl) { titleEl.focus(); }
					window.alert(<?php echo $msg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-encoded JSON string. ?>);
				}
			});
		})();
		</script>
		<?php
	}

	/**
	 * Server-side backstop : a POST without a title on a p4all_product
	 * gets rejected before the DB write. Falls back to the previous DB
	 * value (keeps the old title on updates ; reverts to auto-draft on
	 * a fresh post so nothing ever lands published without a title).
	 *
	 * @param array<string,mixed> $data
	 * @param array<string,mixed> $postarr
	 * @return array<string,mixed>
	 */
	public static function reject_empty_title( array $data, array $postarr ) : array {
		if ( ! isset( $data['post_type'] ) || $data['post_type'] !== PostTypes::PRODUCT ) { return $data; }
		$title = isset( $data['post_title'] ) ? trim( (string) $data['post_title'] ) : '';
		if ( $title !== '' ) { return $data; }
		// Empty title : keep the previous stored title if the post
		// already exists, or force auto-draft so the row stays out of
		// the live catalogue.
		$post_id = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		if ( $post_id > 0 ) {
			$existing = get_post( $post_id );
			if ( $existing && $existing->post_title !== '' ) {
				$data['post_title'] = $existing->post_title;
				return $data;
			}
		}
		$data['post_status'] = 'auto-draft';
		return $data;
	}

	public static function multipart_form_tag( $post ) : void {
		if ( $post && $post->post_type === PostTypes::PRODUCT ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	public static function add_boxes() : void {
		add_meta_box(
			'p4all_product_i18n',
			__( 'Title & Description (per language)', 'pay4all-form' ),
			[ self::class, 'render_i18n_box' ],
			PostTypes::PRODUCT,
			'normal',
			'high'
		);

		add_meta_box(
			'p4all_product_data',
			__( 'Product data', 'pay4all-form' ),
			[ self::class, 'render_main_box' ],
			PostTypes::PRODUCT,
			'normal',
			'high'
		);

		add_meta_box(
			'p4all_product_addons',
			__( 'Product options', 'pay4all-form' ),
			[ self::class, 'render_addons_box' ],
			PostTypes::PRODUCT,
			'normal',
			'default'
		);

		add_meta_box(
			'p4all_product_stock',
			__( 'Stock management', 'pay4all-form' ),
			[ self::class, 'render_stock_box' ],
			PostTypes::PRODUCT,
			'normal',
			'default'
		);

		add_meta_box(
			'p4all_product_qty',
			__( 'Quantity', 'pay4all-form' ),
			[ self::class, 'render_qty_box' ],
			PostTypes::PRODUCT,
			'normal',
			'default'
		);
	}

	/**
	 * « Options du produit » metabox — add-on options the customer can
	 * tick on top of the base product (independent from variation groups).
	 * Each option has a per-language title + description and a price. The
	 * frontend shows them as checkboxes ; every ticked option adds its
	 * price to the running unit price.
	 */
	public static function render_addons_box( \WP_Post $post ) : void {
		$languages = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
		$languages = array_values( array_intersect( $languages, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES ) );
		if ( empty( $languages ) ) { $languages = \Pay4All\Form\Admin\Settings\Schema::default_languages(); }
		$lang_labels = [
			'fr' => __( 'French', 'pay4all-form' ),
			'de' => __( 'German', 'pay4all-form' ),
			'it' => __( 'Italian',  'pay4all-form' ),
			'en' => __( 'English',  'pay4all-form' ),
		];
		$groups   = Product::addon_groups( $post->ID );
		$dec_sep  = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'currency_dec_sep', '.' );
		$currency = \Pay4All\Form\Services\Currency::symbol();
		?>
		<p class="description" style="margin-top:0;">
			<?php esc_html_e( 'Group your options (e.g. « Gift wrapping », « Gift card »). For each group, decide whether the customer can pick several options or a single one. For each option, an optional « message » field can be offered to the customer (useful for gift cards).', 'pay4all-form' ); ?>
		</p>

		<?php // Marker : lets the save handler distinguish « metabox not rendered »
			// (=> keep existing meta) from « metabox rendered but the merchant
			// deleted every group » (=> persist empty list). Without this, the
			// last remaining group reappears on save because $_POST['p4all_addons']
			// simply isn't set when the list is emptied. ?>
		<input type="hidden" name="p4all_addons_rendered" value="1">
		<ul class="p4all-addon-groups-list"
		    id="p4all-addon-groups"
		    data-confirm-delete-group="<?php esc_attr_e( 'Delete this group and all its options?', 'pay4all-form' ); ?>"
		    data-confirm-delete-option="<?php esc_attr_e( 'Delete this option?', 'pay4all-form' ); ?>">
			<?php foreach ( $groups as $gi => $g ) : ?>
				<?php self::print_addon_group_card( $g, $gi, $languages, $lang_labels, $dec_sep, $currency, false ); ?>
			<?php endforeach; ?>
		</ul>

		<p style="margin-top:12px;">
			<button type="button" class="button button-primary" id="p4all-add-addon-group">
				+ <?php esc_html_e( 'Add a group', 'pay4all-form' ); ?>
			</button>
		</p>

		<template id="p4all-addon-group-template">
			<?php self::print_addon_group_card( [], -1, $languages, $lang_labels, $dec_sep, $currency, true ); ?>
		</template>
		<template id="p4all-addon-option-template">
			<?php self::print_addon_option_card( [], -1, -1, $languages, $lang_labels, $dec_sep, $currency, true ); ?>
		</template>
		<?php // CSS lives in assets/admin/css/admin.css (.p4all-agroup-*, .p4all-addon-*)
			// and JS in assets/admin/js/admin.js (P4allAdmin.bindProductAddons). ?>
		<?php
	}

	/**
	 * Prints one add-on GROUP card — holds the group's per-language title,
	 * pick mode (single / multiple) and its nested options list.
	 *
	 * @param array<string,mixed>  $group       Empty array for the template.
	 * @param int                  $g_index     -1 for the template.
	 */
	private static function print_addon_group_card( array $group, int $g_index, array $languages, array $lang_labels, string $dec_sep, string $currency, bool $is_template ) : void {
		$gidx    = $is_template ? '__GINDEX__' : (string) $g_index;
		$gid     = (string) ( $group['id'] ?? '' );
		$titles  = is_array( $group['titles'] ?? null ) ? $group['titles'] : [];
		// Per-language admin labels bag ; falls back to the pre-i18n single
		// `label` string when re-editing legacy groups so the merchant sees
		// their old value in the primary language input.
		$labels  = is_array( $group['labels'] ?? null ) ? $group['labels'] : [];
		if ( empty( $labels ) && isset( $group['label'] ) && (string) $group['label'] !== '' ) {
			$labels = [ $languages[0] => (string) $group['label'] ];
		}
		$mode    = isset( $group['mode'] ) && in_array( $group['mode'], Product::ADDON_MODES, true )
			? (string) $group['mode']
			: 'multiple';
		$options = isset( $group['options'] ) && is_array( $group['options'] ) ? $group['options'] : [];
		$title_summary = $titles[ $languages[0] ] ?? '';
		?>
		<li class="p4all-addon-group" data-gid="<?php echo esc_attr( $gid ); ?>">
			<div class="p4all-agroup-head">
				<span class="p4all-agroup-drag" aria-hidden="true">☰</span>
				<span class="p4all-agroup-title">
					<?php echo esc_html( $title_summary !== '' ? $title_summary : __( 'New group', 'pay4all-form' ) ); ?>
				</span>
				<button type="button" class="p4all-agroup-delete" aria-label="<?php esc_attr_e( 'Delete group', 'pay4all-form' ); ?>">×</button>
			</div>

			<div class="p4all-agroup-settings">
				<div class="p4all-agroup-langtabs">
					<?php foreach ( $languages as $i => $code ) : ?>
						<button type="button"
						        class="p4all-agroup-langtab <?php echo $i === 0 ? 'is-active' : ''; ?>"
						        data-lang="<?php echo esc_attr( $code ); ?>">
							<?php echo esc_html( $lang_labels[ $code ] ?? strtoupper( $code ) ); ?>
						</button>
					<?php endforeach; ?>
				</div>
				<?php foreach ( $languages as $i => $code ) : ?>
					<div class="p4all-agroup-langpane <?php echo $i === 0 ? 'is-active' : ''; ?>" data-lang="<?php echo esc_attr( $code ); ?>">
						<label>
							<?php esc_html_e( 'Group title', 'pay4all-form' ); ?>
							<input type="text"
							       name="p4all_addons[<?php echo esc_attr( $gidx ); ?>][titles][<?php echo esc_attr( $code ); ?>]"
							       value="<?php echo esc_attr( (string) ( $titles[ $code ] ?? '' ) ); ?>"
							       placeholder="<?php esc_attr_e( 'Choose the packaging options', 'pay4all-form' ); ?>">
						</label>
						<span class="p4all-agroup-title-hint">
							<?php esc_html_e( 'The group title is shown on the order form.', 'pay4all-form' ); ?>
						</span>
						<label class="p4all-agroup-label">
							<?php esc_html_e( 'Label', 'pay4all-form' ); ?>
							<input type="text"
							       name="p4all_addons[<?php echo esc_attr( $gidx ); ?>][labels][<?php echo esc_attr( $code ); ?>]"
							       value="<?php echo esc_attr( (string) ( $labels[ $code ] ?? '' ) ); ?>"
							       placeholder="<?php esc_attr_e( 'Packaging', 'pay4all-form' ); ?>">
						</label>
						<span class="p4all-agroup-label-hint">
							<?php esc_html_e( 'The label is shown in the order (admin screen and emails).', 'pay4all-form' ); ?>
						</span>
					</div>
				<?php endforeach; ?>

				<div class="p4all-agroup-mode">
					<strong><?php esc_html_e( 'Customer can pick', 'pay4all-form' ); ?> :</strong>
					<label>
						<input type="radio"
						       name="p4all_addons[<?php echo esc_attr( $gidx ); ?>][mode]"
						       value="multiple" <?php checked( $mode, 'multiple' ); ?>>
						<?php esc_html_e( 'several options', 'pay4all-form' ); ?>
					</label>
					<label>
						<input type="radio"
						       name="p4all_addons[<?php echo esc_attr( $gidx ); ?>][mode]"
						       value="single" <?php checked( $mode, 'single' ); ?>>
						<?php esc_html_e( 'a single option', 'pay4all-form' ); ?>
					</label>
				</div>
			</div>

			<ul class="p4all-agroup-options">
				<?php foreach ( $options as $ai => $a ) : ?>
					<?php self::print_addon_option_card( $a, $g_index, $ai, $languages, $lang_labels, $dec_sep, $currency, false ); ?>
				<?php endforeach; ?>
			</ul>

			<p class="p4all-agroup-addrow">
				<button type="button" class="button p4all-agroup-add-option">
					+ <?php esc_html_e( 'Add an option', 'pay4all-form' ); ?>
				</button>
			</p>

			<input type="hidden"
			       name="p4all_addons[<?php echo esc_attr( $gidx ); ?>][id]"
			       value="<?php echo esc_attr( $gid ); ?>">
		</li>
		<?php
	}

	/**
	 * Prints one add-on OPTION card nested inside a group. Adds an
	 * « allow_message » toggle + per-language message placeholder.
	 */
	private static function print_addon_option_card( array $addon, int $g_index, int $a_index, array $languages, array $lang_labels, string $dec_sep, string $currency, bool $is_template ) : void {
		$gidx    = $is_template ? '__GINDEX__' : (string) $g_index;
		$aidx    = $is_template ? '__AINDEX__' : (string) $a_index;
		$aid     = (string) ( $addon['id'] ?? '' );
		$titles  = is_array( $addon['titles'] ?? null )              ? $addon['titles']              : [];
		$descs   = is_array( $addon['descriptions'] ?? null )        ? $addon['descriptions']        : [];
		$phs     = is_array( $addon['message_placeholder'] ?? null ) ? $addon['message_placeholder'] : [];
		$price   = isset( $addon['price'] ) ? number_format( (float) $addon['price'], 2, $dec_sep, '' ) : '';
		$weight  = isset( $addon['weight'] ) ? number_format( (float) $addon['weight'], 3, $dec_sep, '' ) : '';
		$weight_unit_a = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'weight_unit', 'kg' );
		// Weight-multiply defaults to TRUE for both new options and legacy
		// options that predate the field: a per-unit weight (e.g. 250g gift
		// wrap) is naturally cumulative when the customer buys 3 items.
		// Merchants who want a flat one-shot weight surcharge can uncheck.
		$multiply_weight = $is_template
			? true
			: ( ! isset( $addon['multiply_weight_by_qty'] ) || ! empty( $addon['multiply_weight_by_qty'] ) );
		$allow_message    = ! empty( $addon['allow_message'] );
		// « Champ obligatoire » forces the customer to fill in the message
		// textarea when the option is picked. Meaningless when allow_message
		// is off — the admin.js visibility sync hides the checkbox in that
		// case so the flag can't be toggled independently.
		$message_required = ! empty( $addon['message_required'] );
		$prefix  = 'p4all_addons[' . $gidx . '][options][' . $aidx . ']';
		?>
		<li class="p4all-addon" data-aid="<?php echo esc_attr( $aid ); ?>">
			<div class="p4all-addon-head">
				<span class="p4all-addon-drag" aria-hidden="true">☰</span>
				<span class="p4all-addon-title">
					<?php echo esc_html( $titles[ $languages[0] ] ?? '' ) ?: esc_html__( 'New option', 'pay4all-form' ); ?>
				</span>
				<button type="button" class="p4all-addon-delete" aria-label="<?php esc_attr_e( 'Delete option', 'pay4all-form' ); ?>">×</button>
			</div>

			<div class="p4all-addon-langtabs">
				<?php foreach ( $languages as $i => $code ) : ?>
					<button type="button"
					        class="p4all-addon-langtab <?php echo $i === 0 ? 'is-active' : ''; ?>"
					        data-lang="<?php echo esc_attr( $code ); ?>">
						<?php echo esc_html( $lang_labels[ $code ] ?? strtoupper( $code ) ); ?>
					</button>
				<?php endforeach; ?>
			</div>

			<?php // First set of lang panes : Libellé + Description ?>
			<?php foreach ( $languages as $i => $code ) : ?>
				<div class="p4all-addon-langpane <?php echo $i === 0 ? 'is-active' : ''; ?>" data-lang="<?php echo esc_attr( $code ); ?>">
					<label>
						<?php esc_html_e( 'Label', 'pay4all-form' ); ?>
						<input type="text"
						       name="<?php echo esc_attr( $prefix ); ?>[titles][<?php echo esc_attr( $code ); ?>]"
						       value="<?php echo esc_attr( (string) ( $titles[ $code ] ?? '' ) ); ?>">
					</label>
					<label>
						<?php esc_html_e( 'Description', 'pay4all-form' ); ?>
						<textarea rows="2"
						          name="<?php echo esc_attr( $prefix ); ?>[descriptions][<?php echo esc_attr( $code ); ?>]"><?php echo esc_textarea( (string) ( $descs[ $code ] ?? '' ) ); ?></textarea>
					</label>
				</div>
			<?php endforeach; ?>

			<?php
			// « Autoriser » is a single per-option toggle, placed ABOVE the
			// « Message d'aide » lang panes below. bindLangTabs() in admin.js
			// still finds every .p4all-addon-langpane sibling of the tab bar
			// and toggles them together — including the second pane set
			// dedicated to the help text.
			?>
			<div class="p4all-addon-msgrow">
				<label class="p4all-addon-allowmsg">
					<input type="checkbox" value="1"
					       name="<?php echo esc_attr( $prefix ); ?>[allow_message]"
					       <?php checked( $allow_message ); ?>>
					<?php esc_html_e( 'Allow the customer to type a message', 'pay4all-form' ); ?>
				</label>
				<?php
				// Hidden 0-sibling so the key is always present in $_POST even
				// when the merchant unchecks the visible checkbox (browsers
				// omit unchecked checkboxes). Same trick as multiply_by_qty.
				?>
				<label class="p4all-addon-msgreq"<?php echo $allow_message ? '' : ' hidden'; ?>>
					<input type="hidden" name="<?php echo esc_attr( $prefix ); ?>[message_required]" value="0">
					<input type="checkbox" value="1"
					       name="<?php echo esc_attr( $prefix ); ?>[message_required]"
					       <?php checked( $message_required ); ?>>
					<?php esc_html_e( 'Required field', 'pay4all-form' ); ?>
				</label>
			</div>

			<?php // Second set of lang panes : Message d'aide (per language) ?>
			<?php foreach ( $languages as $i => $code ) : ?>
				<div class="p4all-addon-langpane p4all-addon-msgph <?php echo $i === 0 ? 'is-active' : ''; ?>"
				     data-lang="<?php echo esc_attr( $code ); ?>"
				     <?php echo $allow_message ? '' : 'hidden'; ?>>
					<label>
						<?php esc_html_e( 'Help text shown inside the message field', 'pay4all-form' ); ?>
						<input type="text"
						       name="<?php echo esc_attr( $prefix ); ?>[message_placeholder][<?php echo esc_attr( $code ); ?>]"
						       value="<?php echo esc_attr( (string) ( $phs[ $code ] ?? '' ) ); ?>"
						       placeholder="<?php esc_attr_e( 'e.g. Your message (max 200 characters)', 'pay4all-form' ); ?>">
					</label>
				</div>
			<?php endforeach; ?>

			<div class="p4all-addon-price">
				<?php
				// Weight sub-row wrapper: forces a full-width flex break so
				// Price + VAT + multiply-price sit on the row BELOW. See
				// .p4all-addon-weight-row rule in admin.css.
				?>
				<div class="p4all-addon-weight-row">
					<label class="p4all-addon-weight">
						<?php esc_html_e( 'Weight', 'pay4all-form' ); ?> (<?php echo esc_html( $weight_unit_a ); ?>)
						<span class="p4all-addon-weight-input-wrap">
							<span class="p4all-addon-weight-plus" aria-hidden="true">+</span>
							<input type="text" inputmode="decimal"
							       name="<?php echo esc_attr( $prefix ); ?>[weight]"
							       value="<?php echo esc_attr( $weight ); ?>">
						</span>
					</label>
					<label class="p4all-addon-multiply p4all-addon-multiply-weight">
						<?php // Hidden 0-sibling so the key is always present in $_POST. ?>
						<input type="hidden" name="<?php echo esc_attr( $prefix ); ?>[multiply_weight_by_qty]" value="0">
						<input type="checkbox" value="1"
						       name="<?php echo esc_attr( $prefix ); ?>[multiply_weight_by_qty]"
						       <?php checked( $multiply_weight ); ?>>
						<?php esc_html_e( 'Multiply weight by ordered quantity', 'pay4all-form' ); ?>
					</label>
				</div>
				<label>
					<?php esc_html_e( 'Price', 'pay4all-form' ); ?> (<?php echo esc_html( $currency ); ?>)
					<?php
					// Add-on prices are ALWAYS additive supplements on top of
					// the base product price, so the « + » marker is always
					// shown to the left of the input. Contrast with variation
					// groups where the first group's prices are the anchor and
					// only the supplement groups show the marker.
					?>
					<span class="p4all-addon-price-input-wrap">
						<span class="p4all-addon-price-plus" aria-hidden="true">+</span>
						<input type="text" inputmode="decimal"
						       name="<?php echo esc_attr( $prefix ); ?>[price]"
						       value="<?php echo esc_attr( $price ); ?>">
					</span>
				</label>
				<?php
				// Per-option VAT badge. Only rendered when the global VAT
				// toggle is on. Clicking the badge reveals an inline input
				// so the merchant can override the rate for THIS add-on
				// option — useful for e.g. gift-wrap add-ons (8.1%) sold
				// alongside food products (2.6%). Blank input restores the
				// fallback (parent product rate → global default).
				if ( ! empty( \Pay4All\Form\Admin\Settings\Schema::get( 'vat_enabled', 0 ) ) ) :
					$addon_rate_default = (float) \Pay4All\Form\Admin\Settings\Schema::get( 'vat_default_rate', 8.1 );
					$addon_rate_has     = array_key_exists( 'tax_rate', $addon );
					$addon_rate_val     = $addon_rate_has ? (float) $addon['tax_rate'] : $addon_rate_default;
					?>
					<span class="p4all-vat-badge-wrap p4all-addon-vat-wrap" style="display:inline-flex;align-items:center;gap:6px;margin-left:6px;">
						<button type="button" class="p4all-addon-vat-badge" style="background:#e6f3ec;color:#0a4b78;border:0;padding:3px 10px;border-radius:10px;font-size:11px;font-weight:600;cursor:pointer;line-height:1;">
							<?php /* translators: %s: VAT rate percentage (e.g. « 8.1 » for 8.1%). */ ?>
							<?php echo esc_html( sprintf( __( 'incl. VAT %s%%', 'pay4all-form' ), rtrim( rtrim( number_format( $addon_rate_val, 2, '.', '' ), '0' ), '.' ) ) ); ?>
						</button>
						<span class="p4all-addon-vat-edit" style="display:none;align-items:center;gap:4px;">
							<input type="number" name="<?php echo esc_attr( $prefix ); ?>[tax_rate]" class="p4all-addon-vat-rate-input" value="<?php echo esc_attr( $addon_rate_has ? $addon_rate_val : '' ); ?>" min="0" max="100" step="0.01" placeholder="<?php echo esc_attr( number_format( $addon_rate_default, 2, '.', '' ) ); ?>" style="width:80px;">
							<span>%</span>
							<span class="description"><?php esc_html_e( 'Empty = default rate', 'pay4all-form' ); ?></span>
						</span>
					</span>
				<?php endif; ?>
				<label class="p4all-addon-multiply">
					<?php
					// New options (template render) default to UNCHECKED : the
					// merchant must explicitly opt in to price-per-unit. Legacy
					// options saved before this field existed keep multiplying
					// (default TRUE for a missing key) so their historical
					// behaviour is preserved when re-editing.
					//
					// The hidden « 0 » sibling below is submitted whenever the
					// checkbox is unchecked (browsers omit unchecked checkboxes
					// entirely), so the save handler can rely on the field
					// always being present in $_POST.
					$multiply = $is_template
						? false
						: ( ! isset( $addon['multiply_by_qty'] ) || ! empty( $addon['multiply_by_qty'] ) );
					?>
					<input type="hidden" name="<?php echo esc_attr( $prefix ); ?>[multiply_by_qty]" value="0">
					<input type="checkbox" value="1"
					       name="<?php echo esc_attr( $prefix ); ?>[multiply_by_qty]"
					       <?php checked( $multiply ); ?>>
					<?php esc_html_e( 'Multiply price by ordered quantity', 'pay4all-form' ); ?>
				</label>
			</div>

			<input type="hidden"
			       name="<?php echo esc_attr( $prefix ); ?>[id]"
			       value="<?php echo esc_attr( $aid ); ?>">
		</li>
		<?php
	}

	/**
	 * « Gestion des stocks » metabox — hosts the simple product stock
	 * controls (visibility toggle, out-of-stock flag, stock qty). Hidden
	 * as a whole when the product type is « variable » (matrix + per-option
	 * stock live inside the variations metabox above). The row-level
	 * « display:none » trick still applies via .p4all-row-stock-simple so
	 * the JS bindProductType() keeps working without changes.
	 */
	public static function render_stock_box( \WP_Post $post ) : void {
		$type         = Product::type( $post->ID );
		$oos          = Product::is_out_of_stock( $post->ID );
		$hidden       = Product::is_hidden( $post->ID );
		$manage_stock = Product::manages_stock( $post->ID );
		$stock_qty    = Product::stock_qty( $post->ID );
		?>
		<table class="form-table">
			<tr class="p4all-row-stock-simple" style="<?php echo $type === Product::TYPE_VARIABLE ? 'display:none;' : ''; ?>">
				<th><?php esc_html_e( 'Stock', 'pay4all-form' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="p4all_hidden" value="1" <?php checked( $hidden ); ?>>
						<?php esc_html_e( 'Hide this product', 'pay4all-form' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'The product no longer appears in the form at all (useful for archiving a seasonal product without deleting it).', 'pay4all-form' ); ?></p>

					<label style="display:block;margin-top:6px;">
						<input type="checkbox" name="p4all_out_of_stock" value="1" <?php checked( $oos ); ?>>
						<?php esc_html_e( 'Out of stock', 'pay4all-form' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'The product stays visible in the form but the quantity field is grayed out and disabled.', 'pay4all-form' ); ?></p>

					<label style="display:block;margin-top:6px;">
						<input id="p4all_manage_stock" type="checkbox" name="p4all_manage_stock" value="1" <?php checked( $manage_stock ); ?>>
						<?php esc_html_e( 'Manage stock', 'pay4all-form' ); ?>
					</label>
					<div id="p4all_stock_qty_row" style="margin:8px 0 8px 24px;<?php echo $manage_stock ? '' : 'display:none;'; ?>">
						<label for="p4all_stock_qty">
							<?php esc_html_e( 'Quantity available', 'pay4all-form' ); ?>
							<input id="p4all_stock_qty" type="number" min="0" step="1" name="p4all_stock_qty" value="<?php echo esc_attr( (string) $stock_qty ); ?>" style="width:100px;margin-left:8px;">
						</label>
						<p class="description" style="margin-top:4px;">
							<?php esc_html_e( 'Decremented on every order, restored if the order is deleted. At 0, the product is automatically flagged as out of stock.', 'pay4all-form' ); ?>
						</p>
					</div>
				</td>
			</tr>
		</table>

		<?php
		// Cross-product stock matrix panel (visible only for TYPE_VARIABLE).
		// Groups metabox lives one card above ; JS bindProductVariations
		// pushes rebuildStockMatrix() on every change so the table stays in
		// sync. Hidden by CSS until product type flips to « variable ».
		$stock_matrix_initial = wp_json_encode( Product::stock_matrix( $post->ID ) );
		if ( ! is_string( $stock_matrix_initial ) ) { $stock_matrix_initial = '{}'; }
		$variable_display = $type === Product::TYPE_VARIABLE ? '' : 'display:none;';
		?>
		<div class="p4all-stock-matrix-wrap p4all-variable-only"
		     id="p4all-stock-matrix"
		     data-initial-matrix="<?php echo esc_attr( $stock_matrix_initial ); ?>"
		     data-label-stock="<?php esc_attr_e( 'Stock (empty = unlimited)', 'pay4all-form' ); ?>"
		     data-label-oos="<?php esc_attr_e( 'Out of stock', 'pay4all-form' ); ?>"
		     data-placeholder-unlimited="<?php esc_attr_e( 'unlimited', 'pay4all-form' ); ?>"
		     style="<?php echo esc_attr( $variable_display ); ?>">
			<h3 class="p4all-stock-matrix-title">
				<?php esc_html_e( 'Stock', 'pay4all-form' ); ?>
			</h3>
			<p class="description">
				<?php esc_html_e( 'One row per combination of groups you have flagged « Manage stock at group level ». Leave empty or use 0 for unlimited stock.', 'pay4all-form' ); ?>
			</p>
			<table class="widefat p4all-stock-matrix-table">
				<thead><tr></tr></thead>
				<tbody></tbody>
			</table>
			<p class="p4all-stock-matrix-empty" hidden>
				<?php esc_html_e( 'No group is configured for group-level stock management.', 'pay4all-form' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Sits under « Données produit » — hosts the min / max / step selectors
	 * so the main metabox stays focused on price + stock + variations.
	 */
	public static function render_qty_box( \WP_Post $post ) : void {
		$min  = Product::min_qty( $post->ID );
		$max  = Product::max_qty( $post->ID );
		$step = Product::qty_step( $post->ID );
		?>
		<table class="form-table">
			<tr>
				<th><label for="p4all_min_qty"><?php esc_html_e( 'Minimum quantity', 'pay4all-form' ); ?></label></th>
				<td><input id="p4all_min_qty" type="number" min="0" step="1" name="p4all_min_qty" value="<?php echo esc_attr( $min ); ?>" style="width:80px;"></td>
			</tr>
			<tr>
				<th><label for="p4all_max_qty"><?php esc_html_e( 'Maximum quantity', 'pay4all-form' ); ?></label></th>
				<td>
					<input id="p4all_max_qty" type="number" min="0" step="1" name="p4all_max_qty" value="<?php echo esc_attr( $max ); ?>" style="width:80px;">
					<p class="description"><?php esc_html_e( '0 = no limit.', 'pay4all-form' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="p4all_qty_step"><?php esc_html_e( 'Quantity step', 'pay4all-form' ); ?></label></th>
				<td><input id="p4all_qty_step" type="number" min="1" step="1" name="p4all_qty_step" value="<?php echo esc_attr( $step ); ?>" style="width:80px;"></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Multi-language tabs: one tab per activated language. Each tab shows the
	 * "Nom affiché" input + the rich short description editor for that lang.
	 * The post_title (admin-side label) stays untouched, edited as usual in
	 * the WordPress title field above this meta box.
	 */
	public static function render_i18n_box( \WP_Post $post ) : void {
		wp_nonce_field( self::NONCE, '_p4all_product_nonce' );

		$languages = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
		$languages = array_values( array_intersect( $languages, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES ) );
		if ( empty( $languages ) ) { $languages = \Pay4All\Form\Admin\Settings\Schema::default_languages(); }
		$lang_labels = [
			'fr' => __( 'French', 'pay4all-form' ),
			'de' => __( 'German', 'pay4all-form' ),
			'it' => __( 'Italian',  'pay4all-form' ),
			'en' => __( 'English',  'pay4all-form' ),
		];

		$titles     = Product::display_titles( $post->ID );
		$descs      = Product::short_descs( $post->ID );
		$info_urls  = Product::info_urls( $post->ID );
		$info_texts = Product::info_texts( $post->ID );
		?>

		<div class="p4all-i18n-tabs">
			<?php foreach ( $languages as $i => $code ) :
				$lbl = $lang_labels[ $code ] ?? strtoupper( $code ); ?>
				<div class="p4all-i18n-tab <?php echo $i === 0 ? 'is-active' : ''; ?>" data-target="p4all-pane-<?php echo esc_attr( $code ); ?>">
					<?php echo esc_html( $lbl ); ?><small>(<?php echo esc_html( $code ); ?>)</small>
				</div>
			<?php endforeach; ?>
		</div>

		<?php foreach ( $languages as $i => $code ) :
			$title_val          = $titles[ $code ]     ?? '';
			$desc_val           = $descs[ $code ]      ?? '';
			$info_url_val       = $info_urls[ $code ]  ?? '';
			$info_text_default  = Product::default_info_text( $code );
			// Pre-fill with the language-specific default so the admin sees
			// « Découvrez en plus… » on the FR tab, « Erfahren Sie mehr… »
			// on DE, etc. — regardless of their own admin locale. Existing
			// merchant-saved value always wins.
			$info_text_val      = ( isset( $info_texts[ $code ] ) && $info_texts[ $code ] !== '' )
				? $info_texts[ $code ]
				: $info_text_default; ?>
			<div id="p4all-pane-<?php echo esc_attr( $code ); ?>" class="p4all-i18n-pane <?php echo $i === 0 ? 'is-active' : ''; ?>">
				<p>
					<label for="p4all_display_title_<?php echo esc_attr( $code ); ?>">
						<?php esc_html_e( 'Product name (shown in the form)', 'pay4all-form' ); ?>
					</label>
					<input type="text"
					       id="p4all_display_title_<?php echo esc_attr( $code ); ?>"
					       name="p4all_display_title[<?php echo esc_attr( $code ); ?>]"
					       value="<?php echo esc_attr( $title_val ); ?>"
					       placeholder="<?php echo esc_attr( $post->post_title ); ?>"
					       class="widefat">
				</p>

				<div style="margin-top:14px;">
					<label><?php esc_html_e( 'Short description (shown in the form)', 'pay4all-form' ); ?></label>
					<?php
					// Very light TinyMCE : teeny mode + a minimal toolbar
					// (bold, italic, list, link, undo/redo). We drop the
					// Visual / Text tabs and media buttons — the merchant only
					// needs a handful of inline formatting options for a short
					// product blurb. Editor ID must be all-lowercase alnum +
					// underscores (WordPress requirement) — the per-language
					// code (`fr`, `de`, `it`, `en`) satisfies that.
					wp_editor(
						$desc_val,
						'p4all_short_desc_' . $code,
						[
							'textarea_name' => 'p4all_short_desc[' . $code . ']',
							'media_buttons' => false,
							'textarea_rows' => 4,
							'teeny'         => true,
							'quicktags'     => false,
							'tinymce'       => [
								'toolbar1'          => 'bold,italic,bullist,link,unlink,undo,redo',
								'toolbar2'          => '',
								'menubar'           => false,
								'statusbar'         => false,
								'branding'          => false,
								// Keep TinyMCE from injecting `<p>` around every
								// line — the frontend renders the description
								// inline (`.p4all-product-desc`), a wrapping
								// paragraph would add unwanted vertical margin.
								'forced_root_block' => '',
								'force_br_newlines' => true,
								'force_p_newlines'  => false,
							],
						]
					);
					?>
				</div>

				<p style="margin-top:14px;">
					<label for="p4all_info_url_<?php echo esc_attr( $code ); ?>">
						<?php esc_html_e( '« Learn more » link (URL)', 'pay4all-form' ); ?>
					</label>
					<span class="p4all-link-picker" data-lang="<?php echo esc_attr( $code ); ?>">
						<input type="url"
						       id="p4all_info_url_<?php echo esc_attr( $code ); ?>"
						       name="p4all_info_url[<?php echo esc_attr( $code ); ?>]"
						       value="<?php echo esc_attr( $info_url_val ); ?>"
						       placeholder="https://…"
						       class="widefat p4all-link-picker__input">
						<button type="button"
						        class="button p4all-link-picker__toggle"
						        aria-label="<?php esc_attr_e( 'Search for a link', 'pay4all-form' ); ?>">
							🔗 <?php esc_html_e( 'Search', 'pay4all-form' ); ?>
						</button>
					</span>
					<small style="color:#665665;">
						<?php esc_html_e( 'Optional. Shown under the description in the form. Leave blank to hide the link. The « Search » button lets you pick a page, post, product or media file from the site.', 'pay4all-form' ); ?>
					</small>
				</p>

				<p style="margin-top:8px;">
					<label for="p4all_info_text_<?php echo esc_attr( $code ); ?>">
						<?php esc_html_e( 'Link label', 'pay4all-form' ); ?>
					</label>
					<input type="text"
					       id="p4all_info_text_<?php echo esc_attr( $code ); ?>"
					       name="p4all_info_text[<?php echo esc_attr( $code ); ?>]"
					       value="<?php echo esc_attr( $info_text_val ); ?>"
					       placeholder="<?php echo esc_attr( $info_text_default ); ?>"
					       class="widefat">
				</p>
			</div>
		<?php endforeach; ?>

		<?php // Language-tab switching auto-bound by assets/admin/js/admin.js via P4allAdmin.bindTabs(). The rich-text field is now a TinyMCE editor (wp_editor above), no custom JS binding needed. ?>
		<?php
	}

	public static function render_main_box( \WP_Post $post ) : void {
		// The "Titre & Description (par langue)" meta box already prints the
		// nonce; we re-print it here as well so a save still works even if
		// admins reorder / hide that meta box.
		wp_nonce_field( self::NONCE, '_p4all_product_nonce' );
		// Format the input value with the merchant-chosen decimal separator
		// (Réglages › Devise), not the WP-locale one that number_format_i18n()
		// would apply. Prevents the "I set '.' in the settings but the field
		// still shows ',' " bug on French sites. No thousands separator here —
		// prices in the admin field are stored as raw numbers, formatting is
		// only for display in the frontend / order summary.
		$p4a_dec_sep  = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'currency_dec_sep', '.' );
		$price        = number_format( Product::regular_price( $post->ID ), 2, $p4a_dec_sep, '' );
		$sale         = Product::sale_price( $post->ID );
		$sale_str     = $sale > 0 ? number_format( $sale, 2, $p4a_dec_sep, '' ) : '';
		$weight       = Product::weight( $post->ID );
		$weight_str   = $weight > 0 ? number_format( $weight, 3, $p4a_dec_sep, '' ) : '';
		$weight_unit  = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'weight_unit', 'kg' );
		$min          = Product::min_qty( $post->ID );
		$max          = Product::max_qty( $post->ID );
		$step         = Product::qty_step( $post->ID );
		$currency     = Currency::symbol();
		$type         = Product::type( $post->ID );
		$virtual_file = Product::virtual_file( $post->ID );
		// $oos / $hidden / $manage_stock / $stock_qty moved to render_stock_box().
		?>
		<table class="form-table">
			<tr>
				<th><label for="p4all_product_type"><?php esc_html_e( 'Product type', 'pay4all-form' ); ?></label></th>
				<td>
					<?php
					/**
					 * Type options rendered in the select. Pay4All Pro filters
					 * this map to inject its « Billet (QR code envoyé au client) »
					 * entry — Product::TYPES already lists TYPE_TICKET so the
					 * value round-trips through save_meta() without being
					 * rewritten to TYPE_PHYSICAL.
					 *
					 * Filter shape: array<string, string> keyed by the value
					 * we persist in the _p4all_product_type meta.
					 */
					$type_options = apply_filters( 'p4all_product_type_options', [
						Product::TYPE_PHYSICAL => __( 'Physical product', 'pay4all-form' ),
						Product::TYPE_VIRTUAL  => __( 'Virtual product (downloadable file)', 'pay4all-form' ),
						Product::TYPE_VARIABLE => __( 'Variable (per-variation price and stock)', 'pay4all-form' ),
					] );
					?>
					<select id="p4all_product_type" name="p4all_product_type">
						<?php foreach ( $type_options as $value => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $type, $value ); ?>><?php echo esc_html( (string) $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php
					// Show the « Billet » teaser only when the Billet option
					// isn't already in the pick list — Pro::is_active() is
					// too loose here because pay4all-for-twint and legacy
					// twnt-gateway-payment also set the shared P4ALL_PRO_VERSION
					// flag. Tying the guard to the option map means the ad
					// disappears exactly when Pay4All Shop Pro (the plugin
					// that actually registers the Billet type) is active.
					//
					// Bold the product-type name inside each teaser message so
					// the merchant instantly sees what the paragraph is about.
					// The dictionary below mirrors the translated names used by
					// Pay4All Pro / Integrations\Pay4AllForm::add_ticket_type_option
					// so post-processing the translated text via str_replace
					// works in all 4 supported locales without needing to touch
					// the existing msgid catalog.
					$p4all_type_loc = strtolower( substr( function_exists( 'determine_locale' ) ? determine_locale() : get_locale(), 0, 2 ) );
					$p4all_type_dict = [
						'ticket'       => [ 'fr' => 'Billet',              'de' => 'Ticket',            'it' => 'Ticket',             'en' => 'Ticket' ],
						'donation'     => [ 'fr' => 'Collecte de dons',    'de' => 'Spendensammlung',   'it' => 'Raccolta donazioni', 'en' => 'Collect donations' ],
						'training'     => [ 'fr' => 'Formation modulaire', 'de' => 'Modulare Schulung', 'it' => 'Formazione modulare','en' => 'Modular training' ],
						'subscription' => [ 'fr' => 'Abonnement',          'de' => 'Abonnement',        'it' => 'Abbonamento',        'en' => 'Subscription' ],
						'giftcard'     => [ 'fr' => 'Carte cadeaux',       'de' => 'Gift card',         'it' => 'Gift card',          'en' => 'Gift card' ],
					];
					$p4all_bold_type = static function ( string $text, string $key ) use ( $p4all_type_dict, $p4all_type_loc ) : string {
						$name = $p4all_type_dict[ $key ][ $p4all_type_loc ] ?? $p4all_type_dict[ $key ]['en'];
						$pos  = strpos( $text, $name );
						if ( $pos === false ) { return esc_html( $text ); }
						return esc_html( substr( $text, 0, $pos ) )
							. '<strong>' . esc_html( $name ) . '</strong>'
							. esc_html( substr( $text, $pos + strlen( $name ) ) );
					};
					?>
					<?php if ( ! isset( $type_options[ Product::TYPE_TICKET ] ) ) : ?>
						<p class="description" style="margin-top:8px;">
							<span style="display:inline-block;background:#ffba00;color:#1d2327;font-weight:700;font-size:10px;padding:1px 6px;border-radius:8px;margin-right:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>
							<?php
							echo wp_kses(
								$p4all_bold_type(
									__( 'The Ticket type generates one QR code per seat sold, sends it in the confirmation email and provides a validation screen at the event entrance.', 'pay4all-form' ),
									'ticket'
								),
								[ 'strong' => [] ]
							);
							?>
						</p>
					<?php endif; ?>
					<?php if ( ! isset( $type_options[ Product::TYPE_DONATION ] ) ) : ?>
						<p class="description" style="margin-top:4px;">
							<span style="display:inline-block;background:#ffba00;color:#1d2327;font-weight:700;font-size:10px;padding:1px 6px;border-radius:8px;margin-right:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>
							<?php
							echo wp_kses(
								$p4all_bold_type(
									__( 'The Collect donations type lets you propose preset amounts (and optionally a custom amount) to the donor.', 'pay4all-form' ),
									'donation'
								),
								[ 'strong' => [] ]
							);
							?>
						</p>
					<?php endif; ?>
					<?php if ( ! isset( $type_options[ Product::TYPE_TRAINING ] ) ) : ?>
						<p class="description" style="margin-top:4px;">
							<span style="display:inline-block;background:#ffba00;color:#1d2327;font-weight:700;font-size:10px;padding:1px 6px;border-radius:8px;margin-right:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>
							<?php
							echo wp_kses(
								$p4all_bold_type(
									__( 'The Modular training type lets you build a course with ordered modules and per-date booking slots the customer picks from.', 'pay4all-form' ),
									'training'
								),
								[ 'strong' => [] ]
							);
							?>
						</p>
					<?php endif; ?>
					<?php if ( ! isset( $type_options[ Product::TYPE_SUBSCRIPTION ] ) ) : ?>
						<p class="description" style="margin-top:4px;">
							<span style="display:inline-block;background:#ffba00;color:#1d2327;font-weight:700;font-size:10px;padding:1px 6px;border-radius:8px;margin-right:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>
							<?php
							echo wp_kses(
								$p4all_bold_type(
									__( 'The Subscription type sells recurring plans (day / week / month / quarter / semester / year), each with its own price and description. Requires Pay4All Stripe.', 'pay4all-form' ),
									'subscription'
								),
								[ 'strong' => [] ]
							);
							?>
						</p>
					<?php endif; ?>
					<?php if ( ! isset( $type_options[ Product::TYPE_GIFTCARD ] ) ) : ?>
						<p class="description" style="margin-top:4px;">
							<span style="display:inline-block;background:#ffba00;color:#1d2327;font-weight:700;font-size:10px;padding:1px 6px;border-radius:8px;margin-right:6px;text-transform:uppercase;letter-spacing:.02em;">PRO</span>
							<?php
							echo wp_kses(
								$p4all_bold_type(
									__( 'The Gift card type sells prepaid vouchers with preset or free amounts. Each issued card gets a unique 6-character code, redeemable online as a promo code and (optionally) in-store via a staff-scanned QR page. Buyer and recipient both receive an e-mail with the code, the amount and the expiry.', 'pay4all-form' ),
									'giftcard'
								),
								[ 'strong' => [] ]
							);
							?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
			<?php
			// Integration point : companion plugins add their own <tr> rows
			// here — right below the product type. pay4all-age-verification
			// injects the « Vérification d'âge requise » checkbox via this hook.
			do_action( 'p4all_product_data_after_type', $post );

			// Teaser when pay4all-age-verification isn't installed / active :
			// render a greyed-out placeholder so the merchant sees the feature
			// exists and knows which companion plugin unlocks it. Silent no-op
			// when the plugin is active (it already rendered its own row above).
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			if ( ! is_plugin_active( 'pay4all-age-verification/pay4all-age-verification.php' ) ) :
				$p4a_addons_url = admin_url( 'admin.php?page=' . \Pay4All\Form\Admin\Menu::SLUG_ADDONS );
				?>
				<tr class="p4all-addon-teaser" style="opacity:.55;">
					<th><?php esc_html_e( 'Age verification', 'pay4all-form' ); ?></th>
					<td>
						<label>
							<input type="checkbox" disabled>
							<?php esc_html_e( 'This product requires age verification (ID document + selfie)', 'pay4all-form' ); ?>
							<span style="display:inline-block;background:#2271b1;color:#fff;font-weight:700;font-size:10px;padding:1px 6px;border-radius:8px;margin-left:6px;text-transform:uppercase;letter-spacing:.02em;">Pay4All Age Verification</span>
						</label>
						<p class="description" style="opacity:1;margin-top:8px;">
							<?php
							echo wp_kses(
								sprintf(
									/* translators: %s = link to the add-ons page (contains anchor tag) */
									__( 'Install the free %s extension to enable cross-device age verification on products with a minimum-age requirement.', 'pay4all-form' ),
									'<a href="' . esc_url( $p4a_addons_url ) . '">Pay4All Age Verification</a>'
								),
								[ 'a' => [ 'href' => [] ] ]
							);
							?>
						</p>
					</td>
				</tr>
			<?php endif; ?>
			<?php self::render_variations_row( $post, $type ); ?>
			<?php self::render_donation_row( $post, $type ); ?>
			<?php // Manage-stock toggle (show/hide the qty row) is wired
				// centrally in assets/admin/js/admin.js — P4allAdmin.bindManageStock(). ?>
			<tr class="p4all-row-virtual-file" style="<?php echo $type === Product::TYPE_VIRTUAL ? '' : 'display:none;'; ?>">
				<th><label for="p4all_virtual_file_upload"><?php esc_html_e( 'File to deliver', 'pay4all-form' ); ?></label></th>
				<td>
					<?php if ( $virtual_file !== '' ) : ?>
						<p style="margin:0 0 6px;">
							<code><?php echo esc_html( $virtual_file ); ?></code>
							<label style="margin-left:14px;">
								<input type="checkbox" name="p4all_virtual_file_remove" value="1">
								<?php esc_html_e( 'Remove this file', 'pay4all-form' ); ?>
							</label>
						</p>
					<?php endif; ?>
					<input id="p4all_virtual_file_upload" type="file" name="p4all_virtual_file_upload">
					<p class="description"><?php esc_html_e( 'Stored in a private folder. The customer receives a one-time link (60 days).', 'pay4all-form' ); ?></p>
				</td>
			</tr>
		</table>

		<table class="form-table">
			<tr class="p4all-row-price-simple" style="<?php echo in_array( $type, [ Product::TYPE_VARIABLE, Product::TYPE_DONATION, Product::TYPE_SUBSCRIPTION, Product::TYPE_GIFTCARD ], true ) ? 'display:none;' : ''; ?>">
				<th><label for="p4all_price"><?php esc_html_e( 'Price', 'pay4all-form' ); ?></label></th>
				<td>
					<input id="p4all_price" type="text" inputmode="decimal" name="p4all_price" value="<?php echo esc_attr( $price ); ?>" class="regular-text" style="width:120px;">
					<code><?php echo esc_html( $currency ); ?></code>
					<?php
					// « TVA incluse X% » badge — only rendered when VAT is
					// enabled globally. Clicking the badge reveals an inline
					// number input so the merchant can override the rate for
					// THIS product only ; blanking the input restores the
					// global default. Stored in META_TAX_RATE (empty string
					// = fall back to default).
					$vat_on = ! empty( \Pay4All\Form\Admin\Settings\Schema::get( 'vat_enabled', 0 ) );
					if ( $vat_on ) :
						$rate_default = (float) \Pay4All\Form\Admin\Settings\Schema::get( 'vat_default_rate', 8.1 );
						$rate_current = Product::tax_rate( $post->ID );
						$has_override = Product::has_tax_rate_override( $post->ID );
					?>
						<span class="p4all-vat-badge-wrap" style="margin-left:10px;display:inline-flex;align-items:center;gap:6px;">
							<button type="button" class="p4all-vat-badge" style="background:#e6f3ec;color:#0a4b78;border:0;padding:3px 10px;border-radius:10px;font-size:11px;font-weight:600;cursor:pointer;line-height:1;">
								<?php /* translators: %s: VAT rate percentage (e.g. « 8.1 » for 8.1%). */ ?>
								<?php echo esc_html( sprintf( __( 'incl. VAT %s%%', 'pay4all-form' ), rtrim( rtrim( number_format( $rate_current, 2, '.', '' ), '0' ), '.' ) ) ); ?>
							</button>
							<span class="p4all-vat-edit" style="display:none;align-items:center;gap:4px;">
								<input type="number" name="p4all_tax_rate" class="p4all-vat-rate-input" value="<?php echo esc_attr( $has_override ? $rate_current : '' ); ?>" min="0" max="100" step="0.01" placeholder="<?php echo esc_attr( number_format( $rate_default, 2, '.', '' ) ); ?>" style="width:80px;">
								<span>%</span>
								<span class="description"><?php esc_html_e( 'Empty = default rate', 'pay4all-form' ); ?></span>
							</span>
						</span>
						<input type="hidden" name="p4all_tax_rate_submitted" value="1">
					<?php endif; ?>
				</td>
			</tr>
			<tr class="p4all-row-price-simple" style="<?php echo in_array( $type, [ Product::TYPE_VARIABLE, Product::TYPE_DONATION, Product::TYPE_SUBSCRIPTION, Product::TYPE_GIFTCARD ], true ) ? 'display:none;' : ''; ?>">
				<th><label for="p4all_sale_price"><?php esc_html_e( 'Sale price', 'pay4all-form' ); ?></label></th>
				<td>
					<input id="p4all_sale_price" type="text" inputmode="decimal" name="p4all_sale_price" value="<?php echo esc_attr( $sale_str ); ?>" class="regular-text" style="width:120px;">
					<code><?php echo esc_html( $currency ); ?></code>
					<p class="description"><?php esc_html_e( 'Optional - leave empty to hide the sale.', 'pay4all-form' ); ?></p>
				</td>
			</tr>
			<tr class="p4all-row-weight" style="<?php echo in_array( $type, [ Product::TYPE_VIRTUAL, Product::TYPE_TICKET, Product::TYPE_VARIABLE, Product::TYPE_DONATION, Product::TYPE_TRAINING, Product::TYPE_SUBSCRIPTION, Product::TYPE_GIFTCARD ], true ) ? 'display:none;' : ''; ?>">
				<th><label for="p4all_weight"><?php esc_html_e( 'Weight', 'pay4all-form' ); ?></label></th>
				<td>
					<input id="p4all_weight" type="text" inputmode="decimal" name="p4all_weight" value="<?php echo esc_attr( $weight_str ); ?>" class="regular-text" style="width:120px;">
					<code><?php echo esc_html( $weight_unit ); ?></code>
					<p class="description"><?php esc_html_e( 'Optional - unit set under Settings > Currency & weight.', 'pay4all-form' ); ?></p>
				</td>
			</tr>
		</table>
		<?php if ( ! empty( \Pay4All\Form\Admin\Settings\Schema::get( 'vat_enabled', 0 ) ) ) : ?>
			<script>
			(function () {
				var badge = document.querySelector('.p4all-vat-badge');
				var edit  = document.querySelector('.p4all-vat-edit');
				if (!badge || !edit) { return; }
				badge.addEventListener('click', function () {
					badge.style.display = 'none';
					edit.style.display  = 'inline-flex';
					var input = edit.querySelector('.p4all-vat-rate-input');
					if (input) { input.focus(); input.select(); }
				});
			})();
			</script>
		<?php endif; ?>
		<?php
		// Type toggle (show/hide simple price+stock vs variations block) is
		// wired centrally in assets/admin/js/admin.js — P4allAdmin.bindProductType().
	}

	/**
	 * Renders the « Variations » table row (visible only for TYPE_VARIABLE).
	 * Each variation is one card with :
	 *   - a drag handle for reordering
	 *   - language tabs for label + description
	 *   - price + stock inputs
	 *   - an « out of stock » checkbox
	 *   - a delete button
	 * The « Add » button clones an inert <template> so no full page reload
	 * is needed when the merchant is building a new product.
	 *
	 * @param \WP_Post $post
	 * @param string   $type Current product type (used only for the initial
	 *                       display state — the toggle-script above keeps the
	 *                       row in sync when the merchant flips the selector).
	 */
	/**
	 * Renders the « Donation amounts » table row (visible only for
	 * TYPE_DONATION). Merchant fills in an ordered list of amounts (with a
	 * « + » button to add more), picks the pre-selected one via a radio,
	 * and optionally enables a « custom amount » button that swaps into an
	 * input at checkout.
	 */
	private static function render_donation_row( \WP_Post $post, string $type ) : void {
		$amounts       = Product::donation_amounts( $post->ID );
		$default_index = Product::donation_default_index( $post->ID );
		$free_enabled  = Product::donation_free_enabled( $post->ID );
		$currency      = \Pay4All\Form\Services\Currency::symbol();
		$dec_sep       = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'currency_dec_sep', '.' );
		$display       = $type === Product::TYPE_DONATION ? '' : 'display:none;';
		// Ensure at least one row is rendered so the merchant always has an
		// initial input to fill (the JS handles further additions/removals).
		if ( empty( $amounts ) ) {
			$amounts = [ 0.0, 0.0, 0.0 ];
			$default_index = -1;
		}
		// Lucide « trash-2 » SVG (ISC) - kept inline for portability, same
		// icon we use in the summary + gift lines so the admin/customer UI
		// speaks with one voice.
		$trash_svg = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"></path></svg>';
		$trash_svg_kses = [
			'svg'      => [ 'width' => [], 'height' => [], 'viewbox' => [], 'fill' => [], 'stroke' => [], 'stroke-width' => [], 'stroke-linecap' => [], 'stroke-linejoin' => [], 'aria-hidden' => [] ],
			'polyline' => [ 'points' => [] ],
			'path'     => [ 'd' => [] ],
		];
		?>
		<tr class="p4all-row-donation" style="<?php echo esc_attr( $display ); ?>">
			<th><?php esc_html_e( 'Donation amounts', 'pay4all-form' ); ?></th>
			<td>
				<p class="description" style="margin-top:0;">
					<?php esc_html_e( 'List the preset amounts the donor can pick. Tick one to make it the default selection.', 'pay4all-form' ); ?>
				</p>
				<ul class="p4all-donation-amounts" id="p4all-donation-amounts">
					<?php foreach ( $amounts as $idx => $amount ) :
						$val = $amount > 0 ? number_format( (float) $amount, 2, $dec_sep, '' ) : '';
					?>
						<li class="p4all-donation-amount-row" draggable="true" style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
							<span class="p4all-donation-drag" aria-hidden="true" style="cursor:grab;color:#888;user-select:none;">☰</span>
							<label style="display:inline-flex;align-items:center;gap:4px;">
								<input type="radio"
								       name="p4all_donation_default_index"
								       value="<?php echo esc_attr( (string) $idx ); ?>"
								       class="p4all-donation-default"
								       <?php checked( $default_index, (int) $idx ); ?>>
								<span class="screen-reader-text"><?php esc_html_e( 'Default amount', 'pay4all-form' ); ?></span>
							</label>
							<input type="text" inputmode="decimal"
							       name="p4all_donation_amounts[]"
							       value="<?php echo esc_attr( $val ); ?>"
							       placeholder="<?php echo esc_attr( '0' . $dec_sep . '00' ); ?>"
							       class="p4all-donation-amount-input"
							       style="width:120px;">
							<code><?php echo esc_html( $currency ); ?></code>
							<button type="button" class="button-link p4all-donation-remove" aria-label="<?php esc_attr_e( 'Remove this amount', 'pay4all-form' ); ?>"><?php echo wp_kses( $trash_svg, $trash_svg_kses ); ?></button>
						</li>
					<?php endforeach; ?>
				</ul>
				<p style="margin-top:8px;">
					<button type="button" class="button" id="p4all-donation-add">+ <?php esc_html_e( 'Add an amount', 'pay4all-form' ); ?></button>
				</p>
				<p style="margin-top:12px;">
					<label>
						<input type="checkbox"
						       name="p4all_donation_free_enabled"
						       value="1"
						       <?php checked( $free_enabled ); ?>>
						<?php esc_html_e( 'Also let the donor enter a custom amount', 'pay4all-form' ); ?>
					</label>
				</p>
				<template id="p4all-donation-amount-template">
					<li class="p4all-donation-amount-row" draggable="true">
						<span class="p4all-handle p4all-donation-drag" aria-hidden="true">☰</span>
						<label style="display:inline-flex;align-items:center;gap:4px;">
							<input type="radio" name="p4all_donation_default_index" value="__IDX__" class="p4all-donation-default">
							<span class="screen-reader-text"><?php esc_html_e( 'Default amount', 'pay4all-form' ); ?></span>
						</label>
						<input type="text" inputmode="decimal"
						       name="p4all_donation_amounts[]"
						       value=""
						       placeholder="<?php echo esc_attr( '0' . $dec_sep . '00' ); ?>"
						       class="p4all-donation-amount-input"
						       style="width:120px;">
						<code><?php echo esc_html( $currency ); ?></code>
						<button type="button" class="button-link p4all-donation-remove" aria-label="<?php esc_attr_e( 'Remove this amount', 'pay4all-form' ); ?>"><?php echo wp_kses( $trash_svg, $trash_svg_kses ); ?></button>
					</li>
				</template>
			</td>
		</tr>
		<?php
	}

	private static function render_variations_row( \WP_Post $post, string $type ) : void {
		$languages = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
		$languages = array_values( array_intersect( $languages, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES ) );
		if ( empty( $languages ) ) { $languages = \Pay4All\Form\Admin\Settings\Schema::default_languages(); }
		$lang_labels = [
			'fr' => __( 'French', 'pay4all-form' ),
			'de' => __( 'German', 'pay4all-form' ),
			'it' => __( 'Italian',  'pay4all-form' ),
			'en' => __( 'English',  'pay4all-form' ),
		];

		$groups   = Product::variation_groups( $post->ID );
		$dec_sep  = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'currency_dec_sep', '.' );
		$currency = \Pay4All\Form\Services\Currency::symbol();
		$display  = $type === Product::TYPE_VARIABLE ? '' : 'display:none;';
		?>
		<tr class="p4all-row-variations" style="<?php echo esc_attr( $display ); ?>">
			<th><?php esc_html_e( 'Variations', 'pay4all-form' ); ?></th>
			<td>
				<p class="description" style="margin-top:0;">
					<?php esc_html_e( 'Group your variations (e.g. « Choose your bottle », « Vintage »). Each group can be marked required or left optional. The price shown to the customer is the sum of the picked options.', 'pay4all-form' ); ?>
				</p>

				<?php // Marker : same purpose as p4all_addons_rendered on the
					// add-ons metabox. Lets the save handler tell « metabox
					// wasn't rendered because product type changed » from
					// « merchant deleted every group » so an empty list can
					// actually be persisted. ?>
				<input type="hidden" name="p4all_variations_rendered" value="1">
				<ul class="p4all-variation-groups-list"
				    id="p4all-variation-groups"
				    data-confirm-delete-group="<?php esc_attr_e( 'Delete this group and all its options?', 'pay4all-form' ); ?>"
				    data-confirm-delete-option="<?php esc_attr_e( 'Delete this option?', 'pay4all-form' ); ?>">
					<?php foreach ( $groups as $gi => $g ) : ?>
						<?php self::print_variation_group_card( $g, $gi, $languages, $lang_labels, $dec_sep, $currency, false ); ?>
					<?php endforeach; ?>
				</ul>

				<p style="margin-top:12px;">
					<button type="button" class="button button-primary" id="p4all-add-variation-group">
						+ <?php esc_html_e( 'Add a group', 'pay4all-form' ); ?>
					</button>
				</p>
				<?php // The « Stock » matrix panel that used to render here now
				      // lives in the « Gestion des stocks » metabox
				      // (render_stock_box), one metabox down. bindProductVariations()
				      // still triggers rebuildStockMatrix() on any change so the
				      // matrix updates live. ?>

				<template id="p4all-variation-group-template">
					<?php self::print_variation_group_card( [], -1, $languages, $lang_labels, $dec_sep, $currency, true ); ?>
				</template>
				<template id="p4all-variation-option-template">
					<?php self::print_variation_option_card( [], -1, -1, $languages, $lang_labels, $dec_sep, $currency, true ); ?>
				</template>
				<?php // CSS lives in assets/admin/css/admin.css (.p4all-vgroup-*, .p4all-variation-*)
					// and JS in assets/admin/js/admin.js (P4allAdmin.bindProductVariations),
					// both enqueued via Admin\Assets. The delete-confirm strings live on
					// the parent <ul>'s data-* attributes above. ?>
				<script>
				(function () {
					// Show the « le client peut ajouter sans choisir » warning
					// when the merchant unchecks « Groupe obligatoire ». Delegated
					// listener on document so groups cloned from the <template>
					// after the initial render also get the toggle.
					document.addEventListener('change', function (e) {
						var cb = e.target;
						if (!cb || !cb.classList || !cb.classList.contains('p4all-vgroup-required')) { return; }
						var hint = cb.closest('label') && cb.closest('label').parentNode
							? cb.closest('label').parentNode.querySelector('.p4all-vgroup-required-hint')
							: null;
						if (hint) { hint.style.display = cb.checked ? 'none' : 'inline'; }
					});
				})();
				</script>
			</td>
		</tr>
		<?php
	}

	/**
	 * Prints one variation-GROUP <li> — a card holding the group's title
	 * (per language), required flag, UI mode selector and its nested options.
	 * Rendered both for the existing-groups loop and inside the group
	 * <template> cloned by the « Ajouter un groupe » button.
	 *
	 * @param array<string,mixed>  $group        Empty array when rendering the template.
	 * @param int                  $g_index      Group index in field names, -1 for the template.
	 * @param string[]             $languages    Ordered list of active language codes.
	 * @param array<string,string> $lang_labels  Full language names keyed by code.
	 * @param string               $dec_sep      Merchant-chosen decimal separator.
	 * @param string               $currency     Currency symbol.
	 * @param bool                 $is_template  True when we're printing the <template> child.
	 */
	private static function print_variation_group_card( array $group, int $g_index, array $languages, array $lang_labels, string $dec_sep, string $currency, bool $is_template ) : void {
		$gidx     = $is_template ? '__GINDEX__' : (string) $g_index;
		$gid      = (string) ( $group['id'] ?? '' );
		$titles   = is_array( $group['titles'] ?? null ) ? $group['titles'] : [];
		// Per-language admin labels bag ; falls back to the pre-i18n single
		// `label` string when re-editing legacy groups so the merchant sees
		// their old value in the primary language input.
		$labels   = is_array( $group['labels'] ?? null ) ? $group['labels'] : [];
		if ( empty( $labels ) && isset( $group['label'] ) && (string) $group['label'] !== '' ) {
			$labels = [ $languages[0] => (string) $group['label'] ];
		}
		// New groups (rendered from the template or freshly added without a
		// saved `required` key) default to required so a merchant doesn't
		// accidentally ship a variable product where the customer can skip
		// the option pick. An explicit `required => 0` on an existing group
		// still wins so the merchant's uncheck sticks after save.
		$required = array_key_exists( 'required', $group ) ? ! empty( $group['required'] ) : true;
		$ui_mode  = isset( $group['ui_mode'] ) && in_array( $group['ui_mode'], Product::VARIATIONS_UI_MODES, true )
			? (string) $group['ui_mode']
			: 'buttons';
		$stock_managed = ! empty( $group['stock_managed'] );
		$options  = isset( $group['options'] ) && is_array( $group['options'] ) ? $group['options'] : [];
		$title_summary = $titles[ $languages[0] ] ?? '';
		?>
		<li class="p4all-variation-group" data-gid="<?php echo esc_attr( $gid ); ?>">
			<div class="p4all-vgroup-head">
				<span class="p4all-vgroup-drag" aria-hidden="true">☰</span>
				<span class="p4all-vgroup-title">
					<?php echo esc_html( $title_summary !== '' ? $title_summary : __( 'New group', 'pay4all-form' ) ); ?>
				</span>
				<button type="button" class="p4all-vgroup-delete" aria-label="<?php esc_attr_e( 'Delete group', 'pay4all-form' ); ?>">×</button>
			</div>

			<div class="p4all-vgroup-settings">
				<div class="p4all-vgroup-langtabs">
					<?php foreach ( $languages as $i => $code ) : ?>
						<button type="button"
						        class="p4all-vgroup-langtab <?php echo $i === 0 ? 'is-active' : ''; ?>"
						        data-lang="<?php echo esc_attr( $code ); ?>">
							<?php echo esc_html( $lang_labels[ $code ] ?? strtoupper( $code ) ); ?>
						</button>
					<?php endforeach; ?>
				</div>
				<?php foreach ( $languages as $i => $code ) : ?>
					<div class="p4all-vgroup-langpane <?php echo $i === 0 ? 'is-active' : ''; ?>" data-lang="<?php echo esc_attr( $code ); ?>">
						<label>
							<?php esc_html_e( 'Group title', 'pay4all-form' ); ?>
							<input type="text"
							       name="p4all_variations[<?php echo esc_attr( $gidx ); ?>][titles][<?php echo esc_attr( $code ); ?>]"
							       value="<?php echo esc_attr( (string) ( $titles[ $code ] ?? '' ) ); ?>"
							       placeholder="<?php esc_attr_e( 'e.g. Choose the vintage', 'pay4all-form' ); ?>">
						</label>
						<span class="p4all-vgroup-title-hint">
							<?php esc_html_e( 'The group title is shown on the order form.', 'pay4all-form' ); ?>
						</span>
						<label class="p4all-vgroup-label">
							<?php esc_html_e( 'Label', 'pay4all-form' ); ?>
							<input type="text"
							       name="p4all_variations[<?php echo esc_attr( $gidx ); ?>][labels][<?php echo esc_attr( $code ); ?>]"
							       value="<?php echo esc_attr( (string) ( $labels[ $code ] ?? '' ) ); ?>"
							       placeholder="<?php esc_attr_e( 'e.g. vintage', 'pay4all-form' ); ?>">
						</label>
						<span class="p4all-vgroup-label-hint">
							<?php esc_html_e( 'The label is shown in the order (admin screen and emails).', 'pay4all-form' ); ?>
						</span>
					</div>
				<?php endforeach; ?>

				<div class="p4all-vgroup-opts">
					<label>
						<input type="checkbox" value="1"
						       class="p4all-vgroup-required"
						       name="p4all_variations[<?php echo esc_attr( $gidx ); ?>][required]"
						       <?php checked( $required ); ?>>
						<?php esc_html_e( 'Required group (customer must pick an option)', 'pay4all-form' ); ?>
					</label>
					<span class="p4all-vgroup-required-hint" style="display:<?php echo $required ? 'none' : 'inline'; ?>;color:#996800;font-size:12px;margin-left:4px;">
						<?php esc_html_e( '⚠ The customer can add the product without picking an option.', 'pay4all-form' ); ?>
					</span>

					<label>
						<input type="checkbox" value="1"
						       class="p4all-vgroup-stock-managed"
						       name="p4all_variations[<?php echo esc_attr( $gidx ); ?>][stock_managed]"
						       <?php checked( $stock_managed ); ?>>
						<?php esc_html_e( 'Manage stock at group level (combinations)', 'pay4all-form' ); ?>
					</label>

					<div class="p4all-vgroup-uimode">
						<strong><?php esc_html_e( 'Display', 'pay4all-form' ); ?> :</strong>
						<label>
							<input type="radio"
							       name="p4all_variations[<?php echo esc_attr( $gidx ); ?>][ui_mode]"
							       value="buttons" <?php checked( $ui_mode, 'buttons' ); ?>>
							<?php esc_html_e( 'Buttons', 'pay4all-form' ); ?>
						</label>
						<label>
							<input type="radio"
							       name="p4all_variations[<?php echo esc_attr( $gidx ); ?>][ui_mode]"
							       value="select" <?php checked( $ui_mode, 'select' ); ?>>
							<?php esc_html_e( 'Dropdown list', 'pay4all-form' ); ?>
						</label>
					</div>
				</div>
			</div>

			<ul class="p4all-vgroup-options">
				<?php foreach ( $options as $vi => $v ) : ?>
					<?php self::print_variation_option_card( $v, $g_index, $vi, $languages, $lang_labels, $dec_sep, $currency, false ); ?>
				<?php endforeach; ?>
			</ul>

			<p class="p4all-vgroup-addrow">
				<button type="button" class="button p4all-vgroup-add-option">
					+ <?php esc_html_e( 'Add an option', 'pay4all-form' ); ?>
				</button>
			</p>

			<input type="hidden"
			       name="p4all_variations[<?php echo esc_attr( $gidx ); ?>][id]"
			       value="<?php echo esc_attr( $gid ); ?>">
		</li>
		<?php
	}

	/**
	 * Prints one variation OPTION <li> nested inside a group. Same shape as
	 * before the groups feature landed, only the POST field names now carry
	 * an extra `[options]` segment scoped to the parent group index.
	 *
	 * @param array<string,mixed>  $variation
	 * @param int                  $g_index      Parent group index, -1 for template.
	 * @param int                  $v_index      Option index within the group, -1 for template.
	 * @param string[]             $languages
	 * @param array<string,string> $lang_labels
	 * @param string               $dec_sep
	 * @param string               $currency
	 * @param bool                 $is_template
	 */
	private static function print_variation_option_card( array $variation, int $g_index, int $v_index, array $languages, array $lang_labels, string $dec_sep, string $currency, bool $is_template ) : void {
		$gidx   = $is_template ? '__GINDEX__' : (string) $g_index;
		$vidx   = $is_template ? '__VINDEX__' : (string) $v_index;
		$vid    = (string) ( $variation['id'] ?? '' );
		$labels = is_array( $variation['labels'] ?? null )       ? $variation['labels']       : [];
		$descs  = is_array( $variation['descriptions'] ?? null ) ? $variation['descriptions'] : [];
		$price  = isset( $variation['price'] ) ? number_format( (float) $variation['price'], 2, $dec_sep, '' ) : '';
		$weight = isset( $variation['weight'] ) ? number_format( (float) $variation['weight'], 3, $dec_sep, '' ) : '';
		$stock  = $variation['stock_qty'] ?? null;
		$oos    = ! empty( $variation['out_of_stock'] );
		$prefix = 'p4all_variations[' . $gidx . '][options][' . $vidx . ']';
		$weight_unit = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'weight_unit', 'kg' );
		?>
		<li class="p4all-variation" data-vid="<?php echo esc_attr( $vid ); ?>">
			<div class="p4all-variation-head">
				<span class="p4all-variation-drag" aria-hidden="true">☰</span>
				<span class="p4all-variation-title">
					<?php echo esc_html( $labels[ $languages[0] ] ?? '' ) ?: esc_html__( 'New option', 'pay4all-form' ); ?>
				</span>
				<button type="button" class="p4all-variation-delete" aria-label="<?php esc_attr_e( 'Delete option', 'pay4all-form' ); ?>">×</button>
			</div>

			<div class="p4all-variation-langtabs">
				<?php foreach ( $languages as $i => $code ) : ?>
					<button type="button"
					        class="p4all-variation-langtab <?php echo $i === 0 ? 'is-active' : ''; ?>"
					        data-lang="<?php echo esc_attr( $code ); ?>">
						<?php echo esc_html( $lang_labels[ $code ] ?? strtoupper( $code ) ); ?>
					</button>
				<?php endforeach; ?>
			</div>

			<?php foreach ( $languages as $i => $code ) : ?>
				<div class="p4all-variation-langpane <?php echo $i === 0 ? 'is-active' : ''; ?>" data-lang="<?php echo esc_attr( $code ); ?>">
					<label>
						<?php esc_html_e( 'Label', 'pay4all-form' ); ?>
						<input type="text"
						       name="<?php echo esc_attr( $prefix ); ?>[labels][<?php echo esc_attr( $code ); ?>]"
						       value="<?php echo esc_attr( (string) ( $labels[ $code ] ?? '' ) ); ?>">
					</label>
					<label>
						<?php esc_html_e( 'Description', 'pay4all-form' ); ?>
						<textarea rows="3"
						          name="<?php echo esc_attr( $prefix ); ?>[descriptions][<?php echo esc_attr( $code ); ?>]"><?php echo esc_textarea( (string) ( $descs[ $code ] ?? '' ) ); ?></textarea>
					</label>
				</div>
			<?php endforeach; ?>

			<div class="p4all-variation-pricestock">
				<?php
				// Weight sub-row wrapper: forces a full-width flex break so
				// Price + VAT + stock sit on the row BELOW, not next to the
				// weight input. See .p4all-variation-weight-row rule in
				// admin.css.
				?>
				<div class="p4all-variation-weight-row">
					<label class="p4all-variation-weight">
						<?php esc_html_e( 'Weight', 'pay4all-form' ); ?> (<?php echo esc_html( $weight_unit ); ?>)
						<span class="p4all-variation-weight-input-wrap">
							<span class="p4all-variation-weight-plus" aria-hidden="true">+</span>
							<input type="text" inputmode="decimal"
							       name="<?php echo esc_attr( $prefix ); ?>[weight]"
							       value="<?php echo esc_attr( $weight ); ?>">
						</span>
					</label>
				</div>
				<label>
					<?php esc_html_e( 'Price', 'pay4all-form' ); ?> (<?php echo esc_html( $currency ); ?>)
					<?php
					// The « + » marker sits INSIDE the input row (to the left of
					// the field) and is hidden by default. CSS reveals it for
					// every variation option of a group that isn't the first
					// group in .p4all-variation-groups-list (rule in admin.css).
					// The first group anchors the product price ; subsequent
					// groups are supplements shown as « +CHF X » to the
					// customer. Rendered every time so drag-reorder + add /
					// remove keep the right groups prefixed with no JS.
					?>
					<span class="p4all-variation-price-input-wrap">
						<span class="p4all-variation-price-plus" aria-hidden="true">+</span>
						<input type="text" inputmode="decimal"
						       name="<?php echo esc_attr( $prefix ); ?>[price]"
						       value="<?php echo esc_attr( $price ); ?>">
					</span>
				</label>
				<?php
				// Per-variation VAT badge. Only rendered when the global VAT
				// toggle is on. Clicking the badge reveals an inline input so
				// the merchant can override the rate for THIS variation option
				// (useful for e.g. a "bouteille" variation taxed at 8.1%
				// alongside a "verre" variation at 2.6%). Blank input restores
				// the fallback (parent product rate → global default).
				if ( ! empty( \Pay4All\Form\Admin\Settings\Schema::get( 'vat_enabled', 0 ) ) ) :
					$var_rate_default = (float) \Pay4All\Form\Admin\Settings\Schema::get( 'vat_default_rate', 8.1 );
					$var_rate_has     = array_key_exists( 'tax_rate', $variation );
					$var_rate_val     = $var_rate_has ? (float) $variation['tax_rate'] : $var_rate_default;
					?>
					<span class="p4all-vat-badge-wrap p4all-variation-vat-wrap" style="display:inline-flex;align-items:center;gap:6px;margin-left:6px;">
						<button type="button" class="p4all-variation-vat-badge" style="background:#e6f3ec;color:#0a4b78;border:0;padding:3px 10px;border-radius:10px;font-size:11px;font-weight:600;cursor:pointer;line-height:1;">
							<?php /* translators: %s: VAT rate percentage (e.g. « 8.1 » for 8.1%). */ ?>
							<?php echo esc_html( sprintf( __( 'incl. VAT %s%%', 'pay4all-form' ), rtrim( rtrim( number_format( $var_rate_val, 2, '.', '' ), '0' ), '.' ) ) ); ?>
						</button>
						<span class="p4all-variation-vat-edit" style="display:none;align-items:center;gap:4px;">
							<input type="number" name="<?php echo esc_attr( $prefix ); ?>[tax_rate]" class="p4all-variation-vat-rate-input" value="<?php echo esc_attr( $var_rate_has ? $var_rate_val : '' ); ?>" min="0" max="100" step="0.01" placeholder="<?php echo esc_attr( number_format( $var_rate_default, 2, '.', '' ) ); ?>" style="width:80px;">
							<span>%</span>
							<span class="description"><?php esc_html_e( 'Empty = default rate', 'pay4all-form' ); ?></span>
						</span>
					</span>
				<?php endif; ?>
				<label>
					<?php esc_html_e( 'Stock', 'pay4all-form' ); ?>
					<input type="number" min="0" step="1"
					       name="<?php echo esc_attr( $prefix ); ?>[stock_qty]"
					       value="<?php echo esc_attr( $stock === null ? '' : (string) (int) $stock ); ?>"
					       placeholder="<?php esc_attr_e( 'unlimited', 'pay4all-form' ); ?>">
				</label>
				<label class="p4all-variation-oos">
					<input type="checkbox" value="1"
					       name="<?php echo esc_attr( $prefix ); ?>[out_of_stock]"
					       <?php checked( $oos ); ?>>
					<?php esc_html_e( 'Out of stock', 'pay4all-form' ); ?>
				</label>
			</div>

			<input type="hidden"
			       name="<?php echo esc_attr( $prefix ); ?>[id]"
			       value="<?php echo esc_attr( $vid ); ?>">
		</li>
		<?php
	}

	public static function save( int $post_id, \WP_Post $post ) : void {
		if ( ! isset( $_POST['_p4all_product_nonce'] ) ) { return; }
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_p4all_product_nonce'] ) ), self::NONCE ) ) { return; }
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
		if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }
		if ( $post->post_type !== PostTypes::PRODUCT ) { return; }

		// parse_decimal() casts to float and strips formatting characters; absint()
		// is the WPCS-recognised sanitisation for integers.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed by parse_decimal().
		$price = isset( $_POST['p4all_price'] ) ? self::parse_decimal( wp_unslash( (string) $_POST['p4all_price'] ) ) : 0.0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed by parse_decimal().
		$sale  = isset( $_POST['p4all_sale_price'] ) ? self::parse_decimal( wp_unslash( (string) $_POST['p4all_sale_price'] ) ) : 0.0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed by parse_decimal().
		$weight = isset( $_POST['p4all_weight'] ) ? self::parse_decimal( wp_unslash( (string) $_POST['p4all_weight'] ) ) : 0.0;
		$min   = isset( $_POST['p4all_min_qty'] )  ? absint( wp_unslash( $_POST['p4all_min_qty'] ) )  : 0;
		$max   = isset( $_POST['p4all_max_qty'] )  ? absint( wp_unslash( $_POST['p4all_max_qty'] ) )  : 0;
		$step  = isset( $_POST['p4all_qty_step'] ) ? max( 1, absint( wp_unslash( $_POST['p4all_qty_step'] ) ) ) : 1;

		update_post_meta( $post_id, Product::META_PRICE,      $price );
		update_post_meta( $post_id, Product::META_SALE_PRICE, $sale );
		// Weight is stored only when > 0 so a virtual / ticket product that
		// never got a value stays clean (empty string in DB = "not declared").
		if ( $weight > 0 ) {
			update_post_meta( $post_id, Product::META_WEIGHT, $weight );
		} else {
			delete_post_meta( $post_id, Product::META_WEIGHT );
		}
		update_post_meta( $post_id, Product::META_MIN_QTY,    $min );
		update_post_meta( $post_id, Product::META_MAX_QTY,    $max );
		update_post_meta( $post_id, Product::META_QTY_STEP,   $step );

		// --- Donation amounts (TYPE_DONATION) ---
		// Always persisted regardless of the current type so an admin who
		// temporarily flips a Donation product to another type and back
		// doesn't lose the list. Only saved when the array key is present in
		// POST (i.e. the row was actually rendered).
		if ( isset( $_POST['p4all_donation_amounts'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed with parse_decimal below.
			$raw_amounts   = is_array( $_POST['p4all_donation_amounts'] ) ? wp_unslash( $_POST['p4all_donation_amounts'] ) : [];
			$clean_amounts = [];
			foreach ( $raw_amounts as $raw ) {
				$val = self::parse_decimal( (string) $raw );
				if ( $val > 0 ) { $clean_amounts[] = round( $val, 2 ); }
			}
			update_post_meta( $post_id, Product::META_DONATION_AMOUNTS, $clean_amounts );

			$default_index = isset( $_POST['p4all_donation_default_index'] )
				? (int) $_POST['p4all_donation_default_index']
				: -1;
			if ( $default_index < 0 || $default_index >= count( $clean_amounts ) ) {
				$default_index = -1;
			}
			update_post_meta( $post_id, Product::META_DONATION_DEFAULT_INDEX, $default_index );

			$free_enabled = ! empty( $_POST['p4all_donation_free_enabled'] ) ? '1' : '0';
			update_post_meta( $post_id, Product::META_DONATION_FREE_ENABLED, $free_enabled );
		}

		// Per-product VAT rate override. Only touch the meta when the form
		// actually rendered the badge (guard flag) — this way the badge
		// being hidden while VAT is globally OFF doesn't wipe existing
		// overrides. An empty submitted value clears the override so the
		// product falls back to the global default rate.
		if ( isset( $_POST['p4all_tax_rate_submitted'] ) ) {
			$raw_rate = isset( $_POST['p4all_tax_rate'] )
				? trim( sanitize_text_field( wp_unslash( (string) $_POST['p4all_tax_rate'] ) ) )
				: '';
			if ( $raw_rate === '' ) {
				delete_post_meta( $post_id, Product::META_TAX_RATE );
			} else {
				$rate = self::parse_decimal( $raw_rate );
				if ( $rate < 0 )   { $rate = 0.0; }
				if ( $rate > 100 ) { $rate = 100.0; }
				update_post_meta( $post_id, Product::META_TAX_RATE, round( $rate, 2 ) );
			}
		}

		// Multi-language display title — only persist non-empty entries so
		// the bag stays clean (empty languages fall through to the primary
		// language → post_title fallback chain in Product::display_title).
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each lang/value pair sanitized below.
		$titles_in = ( isset( $_POST['p4all_display_title'] ) && is_array( $_POST['p4all_display_title'] ) )
			? wp_unslash( $_POST['p4all_display_title'] )
			: [];
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$titles_clean = [];
		foreach ( $titles_in as $lang => $val ) {
			$lang = strtolower( sanitize_key( (string) $lang ) );
			if ( ! in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) { continue; }
			$val = sanitize_text_field( (string) $val );
			if ( $val !== '' ) { $titles_clean[ $lang ] = $val; }
		}
		update_post_meta( $post_id, Product::META_DISPLAY_TITLE, $titles_clean );

		// Multi-language short description — sanitized via wp_kses with the
		// strict whitelist (strong / em / b / i / br) defined on the Product
		// domain.
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each lang/value pair filtered through wp_kses below.
		$descs_in = ( isset( $_POST['p4all_short_desc'] ) && is_array( $_POST['p4all_short_desc'] ) )
			? wp_unslash( $_POST['p4all_short_desc'] )
			: [];
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$descs_clean = [];
		foreach ( $descs_in as $lang => $val ) {
			$lang = strtolower( sanitize_key( (string) $lang ) );
			if ( ! in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) { continue; }
			$val = wp_kses( (string) $val, Product::ALLOWED_SHORT_DESC_HTML );
			if ( trim( $val ) !== '' ) { $descs_clean[ $lang ] = $val; }
		}
		update_post_meta( $post_id, Product::META_SHORT_DESC_I18N, $descs_clean );

		// --- « En savoir plus » : URL + libellé, par langue ---
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each lang/value pair sanitized below.
		$urls_in = ( isset( $_POST['p4all_info_url'] ) && is_array( $_POST['p4all_info_url'] ) )
			? wp_unslash( $_POST['p4all_info_url'] )
			: [];
		$txts_in = ( isset( $_POST['p4all_info_text'] ) && is_array( $_POST['p4all_info_text'] ) )
			? wp_unslash( $_POST['p4all_info_text'] )
			: [];
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$urls_clean = [];
		foreach ( $urls_in as $lang => $val ) {
			$lang = strtolower( sanitize_key( (string) $lang ) );
			if ( ! in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) { continue; }
			// esc_url_raw refuse tout ce qui n'est pas http / https / etc. ;
			// on rejette également les javascript: résiduels par principe.
			$val = trim( (string) $val );
			if ( $val === '' ) { continue; }
			$url = esc_url_raw( $val, [ 'http', 'https', 'mailto', 'tel' ] );
			if ( $url !== '' ) { $urls_clean[ $lang ] = $url; }
		}
		update_post_meta( $post_id, Product::META_INFO_URL_I18N, $urls_clean );

		$txts_clean = [];
		foreach ( $txts_in as $lang => $val ) {
			$lang = strtolower( sanitize_key( (string) $lang ) );
			if ( ! in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) { continue; }
			$val = sanitize_text_field( (string) $val );
			if ( $val !== '' ) { $txts_clean[ $lang ] = $val; }
		}
		update_post_meta( $post_id, Product::META_INFO_TEXT_I18N, $txts_clean );

		// --- Product type + out-of-stock flag ---
		$type = isset( $_POST['p4all_product_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['p4all_product_type'] ) ) : Product::TYPE_PHYSICAL;
		if ( ! in_array( $type, Product::TYPES, true ) ) { $type = Product::TYPE_PHYSICAL; }
		update_post_meta( $post_id, Product::META_TYPE, $type );

		// --- Masquage complet du produit ---
		update_post_meta( $post_id, Product::META_HIDDEN, ! empty( $_POST['p4all_hidden'] ) ? '1' : '0' );

		// --- Stock management (opt-in) ---
		$manage_stock = ! empty( $_POST['p4all_manage_stock'] );
		update_post_meta( $post_id, Product::META_MANAGE_STOCK, $manage_stock ? '1' : '0' );
		$stock_qty = isset( $_POST['p4all_stock_qty'] ) ? absint( wp_unslash( $_POST['p4all_stock_qty'] ) ) : 0;
		update_post_meta( $post_id, Product::META_STOCK_QTY, $stock_qty );

		// Rupture manuelle, OU forcée si la gestion du stock est active et le
		// stock est à 0 (sécurité : l'admin a oublié de cocher la case).
		$oos_manual = ! empty( $_POST['p4all_out_of_stock'] );
		$oos_auto   = $manage_stock && $stock_qty === 0;
		update_post_meta( $post_id, Product::META_OUT_OF_STOCK, ( $oos_manual || $oos_auto ) ? '1' : '0' );

		// --- Variations (TYPE_VARIABLE) ---
		// Always persisted regardless of the current type so an admin who
		// temporarily flips a Variable product to Physical and back doesn't
		// lose their groups + options. Only saved when the array is present
		// in POST (i.e. the metabox was actually rendered).
		// Gate on the `p4all_variations_rendered` marker : distinguishes
		// « the merchant flipped product type to Physical so the metabox
		// wasn't rendered » (keep the meta as-is) from « the merchant
		// deleted every group while editing a Variable product » (persist
		// the empty list). See the twin comment on p4all_addons above.
		if ( ! empty( $_POST['p4all_variations_rendered'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- raw array kept intact ; each nested scalar is sanitised individually in the loop below (sanitize_key / sanitize_text_field / intval).
			$rows_g = ( isset( $_POST['p4all_variations'] ) && is_array( $_POST['p4all_variations'] ) ) ? wp_unslash( $_POST['p4all_variations'] ) : [];
			$clean_groups = [];
			$seen_gids    = [];
			$seen_vids    = [];
			foreach ( (array) $rows_g as $g_row ) {
				if ( ! is_array( $g_row ) ) { continue; }

				$gid = isset( $g_row['id'] ) ? sanitize_key( (string) $g_row['id'] ) : '';
				if ( $gid === '' || isset( $seen_gids[ $gid ] ) ) {
					$gid = Product::new_group_id();
				}
				$seen_gids[ $gid ] = true;

				$titles_in = isset( $g_row['titles'] ) && is_array( $g_row['titles'] ) ? $g_row['titles'] : [];
				$titles    = [];
				foreach ( \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES as $lang ) {
					$titles[ $lang ] = sanitize_text_field( (string) ( $titles_in[ $lang ] ?? '' ) );
				}
				$required      = ! empty( $g_row['required'] );
				$stock_managed = ! empty( $g_row['stock_managed'] );
				$ui_mode       = isset( $g_row['ui_mode'] ) ? sanitize_key( (string) $g_row['ui_mode'] ) : 'buttons';
				if ( ! in_array( $ui_mode, Product::VARIATIONS_UI_MODES, true ) ) { $ui_mode = 'buttons'; }

				// Options nested inside the group.
				$rows_v = isset( $g_row['options'] ) && is_array( $g_row['options'] ) ? $g_row['options'] : [];
				$clean_options = [];
				foreach ( $rows_v as $v_row ) {
					if ( ! is_array( $v_row ) ) { continue; }
					$vid = isset( $v_row['id'] ) ? sanitize_key( (string) $v_row['id'] ) : '';
					if ( $vid === '' || isset( $seen_vids[ $vid ] ) ) {
						$vid = Product::new_variation_id();
					}
					$seen_vids[ $vid ] = true;

					$labels_in = isset( $v_row['labels'] ) && is_array( $v_row['labels'] ) ? $v_row['labels'] : [];
					$descs_in  = isset( $v_row['descriptions'] ) && is_array( $v_row['descriptions'] ) ? $v_row['descriptions'] : [];
					$labels    = [];
					$descs     = [];
					foreach ( \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES as $lang ) {
						$labels[ $lang ] = sanitize_text_field( (string) ( $labels_in[ $lang ] ?? '' ) );
						$descs[ $lang ]  = sanitize_textarea_field( (string) ( $descs_in[ $lang ] ?? '' ) );
					}

					// Skip fully-empty option rows (Add clicked but nothing typed).
					$has_label = false;
					foreach ( $labels as $l ) { if ( $l !== '' ) { $has_label = true; break; } }
					$price_raw  = (string) ( $v_row['price'] ?? '' );
					$price      = self::parse_decimal( $price_raw );
					$weight_raw = (string) ( $v_row['weight'] ?? '' );
					$weight     = self::parse_decimal( $weight_raw );
					if ( ! $has_label && $price <= 0 && $weight <= 0 ) { continue; }

					$stock_raw  = $v_row['stock_qty'] ?? '';
					$stock      = ( is_string( $stock_raw ) && trim( $stock_raw ) === '' )
						? null
						: max( 0, (int) $stock_raw );
					$oos_manual = ! empty( $v_row['out_of_stock'] );
					$oos_auto   = $stock === 0;

					// Per-variation VAT rate. Blank / missing = fall back to
					// the product rate (no key stored). Same clamping as the
					// product-level override.
					$v_tax_raw  = isset( $v_row['tax_rate'] ) ? trim( (string) $v_row['tax_rate'] ) : '';
					$v_tax_rate = null;
					if ( $v_tax_raw !== '' ) {
						$v_tax_rate = self::parse_decimal( $v_tax_raw );
						if ( $v_tax_rate < 0 )   { $v_tax_rate = 0.0; }
						if ( $v_tax_rate > 100 ) { $v_tax_rate = 100.0; }
						$v_tax_rate = round( $v_tax_rate, 2 );
					}

					$opt_out = [
						'id'           => $vid,
						'labels'       => $labels,
						'descriptions' => $descs,
						'price'        => max( 0, $price ),
						'weight'       => max( 0, $weight ),
						'stock_qty'    => $stock,
						'out_of_stock' => ( $oos_manual || $oos_auto ),
					];
					if ( $v_tax_rate !== null ) {
						$opt_out['tax_rate'] = $v_tax_rate;
					}
					$clean_options[] = $opt_out;
				}

				// Skip fully-empty groups (Add clicked but no options AND
				// no title in any language).
				$has_title = false;
				foreach ( $titles as $t ) { if ( $t !== '' ) { $has_title = true; break; } }
				if ( ! $has_title && empty( $clean_options ) ) { continue; }

				$labels_in = isset( $g_row['labels'] ) && is_array( $g_row['labels'] ) ? $g_row['labels'] : [];
				$labels    = [];
				foreach ( \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES as $lang ) {
					$labels[ $lang ] = sanitize_text_field( (string) ( $labels_in[ $lang ] ?? '' ) );
				}

				$clean_groups[] = [
					'id'            => $gid,
					'titles'        => $titles,
					// Per-language admin labels bag (new). The legacy « label »
					// single-string key is no longer written : re-saving a
					// legacy group promotes its old value into $labels[ primary
					// lang ] via the admin form pre-fill, so the migration is
					// transparent on the next save.
					'labels'        => $labels,
					'required'      => $required,
					'ui_mode'       => $ui_mode,
					'stock_managed' => $stock_managed,
					'options'       => $clean_options,
				];
			}
			update_post_meta( $post_id, Product::META_VARIATIONS, $clean_groups );
			// Legacy top-level per-product UI mode meta is no longer written ;
			// each group carries its own ui_mode now. We drop the row to keep
			// wp_postmeta tidy.
			delete_post_meta( $post_id, Product::META_VARIATIONS_UI );

			// --- Stock matrix (cross-product of stock-managed groups) ---
			// The JS in admin.js builds combo_keys of the form
			// « gid1:vid1|gid2:vid2 » (gids sorted alphabetically). We only
			// keep matrix rows whose key still resolves to a live combo of
			// stock-managed groups + options — orphan combos are dropped
			// (per merchant decision: no history of deleted combos).
			$matrix_in = [];
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
			if ( isset( $_POST['p4all_stock_matrix'] ) && is_array( $_POST['p4all_stock_matrix'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys + values sanitised below.
				$matrix_in = wp_unslash( $_POST['p4all_stock_matrix'] );
			}
			// Rebuild the reference set of valid combo_keys from the freshly
			// saved groups + options.
			$managed_groups = [];
			foreach ( $clean_groups as $g ) {
				if ( empty( $g['stock_managed'] ) ) { continue; }
				$opt_ids = [];
				foreach ( $g['options'] as $o ) { $opt_ids[] = (string) $o['id']; }
				$managed_groups[ (string) $g['id'] ] = $opt_ids;
			}
			$valid_keys = self::build_combo_keys( $managed_groups );

			$clean_matrix = [];
			foreach ( (array) $matrix_in as $key => $row ) {
				$key = (string) $key;
				if ( $key === '' || ! isset( $valid_keys[ $key ] ) ) { continue; }
				if ( ! is_array( $row ) ) { continue; }
				$qty_raw = $row['stock_qty'] ?? '';
				$qty     = ( is_string( $qty_raw ) && trim( $qty_raw ) === '' )
					? null
					: max( 0, (int) $qty_raw );
				$oos_manual = ! empty( $row['out_of_stock'] );
				$oos_auto   = $qty === 0;
				$clean_matrix[ $key ] = [
					'stock_qty'    => $qty,
					'out_of_stock' => ( $oos_manual || $oos_auto ),
				];
			}
			update_post_meta( $post_id, Product::META_STOCK_MATRIX, $clean_matrix );
		}

		// --- Add-on option GROUPS ---
		// Always persisted regardless of product type. Structure : groups
		// containing options ; each option carries a per-language title,
		// description, message-input placeholder, price and an
		// allow_message flag.
		//
		// Gate on the `p4all_addons_rendered` marker (a hidden input printed
		// alongside the groups list) rather than on the presence of the
		// p4all_addons array. When the merchant deletes every group the JS
		// reindex leaves no p4all_addons[...] input in the form ; without the
		// marker guard the sanitize block was skipped and the just-deleted
		// group came back on the next page load.
		if ( ! empty( $_POST['p4all_addons_rendered'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- raw array kept intact ; each nested scalar is sanitised individually in the loop below (sanitize_key / sanitize_text_field / intval).
			$rows_ag = ( isset( $_POST['p4all_addons'] ) && is_array( $_POST['p4all_addons'] ) ) ? wp_unslash( $_POST['p4all_addons'] ) : [];
			$clean_groups = [];
			$seen_gids    = [];
			$seen_aids    = [];
			foreach ( (array) $rows_ag as $g_row ) {
				if ( ! is_array( $g_row ) ) { continue; }

				$gid = isset( $g_row['id'] ) ? sanitize_key( (string) $g_row['id'] ) : '';
				if ( $gid === '' || isset( $seen_gids[ $gid ] ) ) {
					$gid = Product::new_addon_group_id();
				}
				$seen_gids[ $gid ] = true;

				$titles_in = isset( $g_row['titles'] ) && is_array( $g_row['titles'] ) ? $g_row['titles'] : [];
				$titles    = [];
				foreach ( \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES as $lang ) {
					$titles[ $lang ] = sanitize_text_field( (string) ( $titles_in[ $lang ] ?? '' ) );
				}
				$mode = isset( $g_row['mode'] ) ? sanitize_key( (string) $g_row['mode'] ) : 'multiple';
				if ( ! in_array( $mode, Product::ADDON_MODES, true ) ) { $mode = 'multiple'; }

				$rows_a = isset( $g_row['options'] ) && is_array( $g_row['options'] ) ? $g_row['options'] : [];
				$clean_options = [];
				foreach ( $rows_a as $a_row ) {
					if ( ! is_array( $a_row ) ) { continue; }
					$aid = isset( $a_row['id'] ) ? sanitize_key( (string) $a_row['id'] ) : '';
					if ( $aid === '' || isset( $seen_aids[ $aid ] ) ) {
						$aid = Product::new_addon_id();
					}
					$seen_aids[ $aid ] = true;

					$a_titles_in = isset( $a_row['titles'] )              && is_array( $a_row['titles'] )              ? $a_row['titles']              : [];
					$a_descs_in  = isset( $a_row['descriptions'] )        && is_array( $a_row['descriptions'] )        ? $a_row['descriptions']        : [];
					$a_ph_in     = isset( $a_row['message_placeholder'] ) && is_array( $a_row['message_placeholder'] ) ? $a_row['message_placeholder'] : [];
					$a_titles    = [];
					$a_descs     = [];
					$a_ph        = [];
					foreach ( \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES as $lang ) {
						$a_titles[ $lang ] = sanitize_text_field( (string) ( $a_titles_in[ $lang ] ?? '' ) );
						$a_descs[ $lang ]  = sanitize_textarea_field( (string) ( $a_descs_in[ $lang ] ?? '' ) );
						$a_ph[ $lang ]     = sanitize_text_field( (string) ( $a_ph_in[ $lang ] ?? '' ) );
					}
					$has_title = false;
					foreach ( $a_titles as $t ) { if ( $t !== '' ) { $has_title = true; break; } }
					$price_raw  = (string) ( $a_row['price'] ?? '' );
					$price      = self::parse_decimal( $price_raw );
					$weight_raw = (string) ( $a_row['weight'] ?? '' );
					$a_weight   = self::parse_decimal( $weight_raw );
					if ( ! $has_title && $price <= 0 && $a_weight <= 0 ) { continue; }

					// The template renders a hidden « 0 » sibling before the
					// « Multiplier par la quantité » checkbox, so the key is
					// always present in $_POST — no key means the row was built
					// by legacy code, in which case we default to TRUE to
					// preserve the historical multiply-by-qty behaviour.
					$multiply = array_key_exists( 'multiply_by_qty', $a_row )
						? ! empty( $a_row['multiply_by_qty'] )
						: true;
					// Same treatment for the weight-multiply flag. Missing key
					// on a legacy row = default TRUE (per-unit weight is the
					// natural expectation for an add-on).
					$multiply_weight = array_key_exists( 'multiply_weight_by_qty', $a_row )
						? ! empty( $a_row['multiply_weight_by_qty'] )
						: true;

					// « Champ obligatoire » only has meaning when the merchant
					// enabled « Autoriser le client à saisir un message ». Force
					// it back to FALSE otherwise so a stale hidden state can't
					// slip through when the merchant later re-hides the message.
					$allow_msg    = ! empty( $a_row['allow_message'] );
					$msg_required = $allow_msg && ! empty( $a_row['message_required'] );

					// Per-option VAT rate override. Empty string = fall back
					// to the parent product's rate (which itself may fall back
					// to the global default). A merchant explicitly picking a
					// rate on the add-on (e.g. Swiss reduced 2.6% on food add-
					// ons of a « livraison » product) is respected as-is.
					$tax_raw = isset( $a_row['tax_rate'] ) ? trim( (string) $a_row['tax_rate'] ) : '';
					if ( $tax_raw === '' ) {
						$tax_rate = null;
					} else {
						$tax_rate = self::parse_decimal( $tax_raw );
						if ( $tax_rate < 0 )   { $tax_rate = 0.0; }
						if ( $tax_rate > 100 ) { $tax_rate = 100.0; }
						$tax_rate = round( $tax_rate, 2 );
					}

					$row_out = [
						'id'                       => $aid,
						'titles'                   => $a_titles,
						'descriptions'             => $a_descs,
						'price'                    => max( 0, $price ),
						'weight'                   => max( 0, $a_weight ),
						'allow_message'            => $allow_msg,
						'message_required'         => $msg_required,
						'message_placeholder'      => $a_ph,
						'multiply_by_qty'          => $multiply,
						'multiply_weight_by_qty'   => $multiply_weight,
					];
					if ( $tax_rate !== null ) {
						$row_out['tax_rate'] = $tax_rate;
					}
					$clean_options[] = $row_out;
				}

				$has_gtitle = false;
				foreach ( $titles as $t ) { if ( $t !== '' ) { $has_gtitle = true; break; } }
				if ( ! $has_gtitle && empty( $clean_options ) ) { continue; }

				$labels_in = isset( $g_row['labels'] ) && is_array( $g_row['labels'] ) ? $g_row['labels'] : [];
				$labels    = [];
				foreach ( \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES as $lang ) {
					$labels[ $lang ] = sanitize_text_field( (string) ( $labels_in[ $lang ] ?? '' ) );
				}

				$clean_groups[] = [
					'id'      => $gid,
					'titles'  => $titles,
					// Per-language admin labels bag (new). The legacy « label »
					// single-string key is no longer written : re-saving a
					// legacy group promotes its old value into $labels[ primary
					// lang ] via the admin form pre-fill, so the migration is
					// transparent on the next save.
					'labels'  => $labels,
					'mode'    => $mode,
					'options' => $clean_options,
				];
			}
			update_post_meta( $post_id, Product::META_ADDONS, $clean_groups );
		}

		// --- Virtual file upload / removal ---
		// Files are kept in a private folder under wp-content/uploads/p4all-virtual
		// guarded by .htaccess. Only the plugin's download endpoint with a
		// valid order token can stream them out.
		if ( $type === Product::TYPE_VIRTUAL ) {
			if ( ! empty( $_POST['p4all_virtual_file_remove'] ) ) {
				$old = Product::virtual_file( $post_id );
				if ( $old !== '' ) {
					$path = Product::virtual_dir() . DIRECTORY_SEPARATOR . $old;
					if ( is_file( $path ) ) { wp_delete_file( $path ); }
				}
				delete_post_meta( $post_id, Product::META_VIRTUAL_FILE );
			}
			if ( isset( $_FILES['p4all_virtual_file_upload']['name'] )
			     && ! empty( $_FILES['p4all_virtual_file_upload']['name'] ) ) {
				self::store_virtual_upload( $post_id );
			}
		}
	}

	/**
	 * Hands the upload off to wp_handle_upload() (which does the security
	 * dance: extension whitelist, MIME sniffing, is_uploaded_file check,
	 * size limits, etc.) and then moves the resulting file into our
	 * private folder. wp_handle_upload reads $_FILES itself, so we don't
	 * need to sanitise it manually here.
	 *
	 * Returns silently on failure — the merchant just sees the field
	 * unchanged on reload.
	 */
	private static function store_virtual_upload( int $product_id ) : void {
		// Defensive guard — save() already checks this, but Plugin Check
		// analyses store_virtual_upload() in isolation and flags the bare
		// access as "possibly undefined superglobal array index". The
		// nonce IS verified by the caller save() before this method is
		// reached, so the NonceVerification.Missing sniff on the $_FILES
		// access below is a false positive.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by save() upstream.
		if ( ! isset( $_FILES['p4all_virtual_file_upload'] ) ) { return; }
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		// Extension allowlist — enforced BEFORE wp_handle_upload() because
		// we run it with `test_type=false` (merchants deliver PDFs, mp3s,
		// epubs, etc.). Blocks executables (`.php`, `.exe`, `.phtml`, `.htaccess`…).
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by save() upstream ; array read for extension only.
		$upload_name = isset( $_FILES['p4all_virtual_file_upload']['name'] )
			? sanitize_file_name( wp_unslash( (string) $_FILES['p4all_virtual_file_upload']['name'] ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$allowed_raw = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'virtual_allowed_ext', '' );
		if ( trim( $allowed_raw ) !== '' ) {
			$allowed = array_filter( array_map(
				static function ( $e ) { return strtolower( trim( $e, ". \t" ) ); },
				explode( ',', $allowed_raw )
			) );
			$ext = strtolower( (string) pathinfo( $upload_name, PATHINFO_EXTENSION ) );
			if ( $ext === '' || ! in_array( $ext, $allowed, true ) ) {
				// Silently reject : the merchant sees no download saved and
				// can re-upload a supported file. A future iteration can
				// surface this via a settings-errors notice.
				return;
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce is verified by the caller save() before this method is reached; wp_handle_upload() validates and sanitises the upload payload itself.
		$file_array = $_FILES['p4all_virtual_file_upload'];
		$moved = wp_handle_upload(
			$file_array,
			[
				'test_form' => false,
				// Skip the type check so merchants can deliver PDFs, mp3s,
				// epubs, anything they want — the file is never served
				// from the uploads folder directly, only through our
				// token-protected download endpoint.
				'test_type' => false,
			]
		);
		if ( ! is_array( $moved ) || ! empty( $moved['error'] ) || empty( $moved['file'] ) ) {
			return;
		}

		// Make sure the private folder exists and is guarded.
		$dir = Product::virtual_dir();
		if ( ! is_dir( $dir ) ) {
			if ( ! wp_mkdir_p( $dir ) ) {
				wp_delete_file( $moved['file'] );
				return;
			}
		}
		$htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
		if ( ! is_file( $htaccess ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-shot bootstrap of the .htaccess protection file.
			@file_put_contents( $htaccess, "Order Allow,Deny\nDeny from all\n" );
		}
		// IIS equivalent : block direct URL access to the folder. Twin of
		// the .htaccess guard for hosts running Windows / IIS instead of
		// Apache. Same one-shot bootstrap semantics.
		$webconfig = $dir . DIRECTORY_SEPARATOR . 'web.config';
		if ( ! is_file( $webconfig ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-shot bootstrap of the web.config protection file.
			@file_put_contents(
				$webconfig,
				"<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
				. "<configuration>\n\t<system.webServer>\n"
				. "\t\t<authorization>\n\t\t\t<deny users=\"*\" />\n\t\t</authorization>\n"
				. "\t</system.webServer>\n</configuration>\n"
			);
		}
		// Extra belt-and-suspenders : per-directory `index.php` so a
		// mis-configured server cannot list the folder contents.
		$index = $dir . DIRECTORY_SEPARATOR . 'index.php';
		if ( ! is_file( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-shot bootstrap of the index.php guard.
			@file_put_contents( $index, "<?php // Silence is golden.\n" );
		}

		// Random prefix prevents URL guessing and lets us keep the
		// original filename for the customer's download dialog.
		$random = wp_generate_password( 16, false, false );
		$stored = $random . '_' . basename( (string) $moved['file'] );
		$dest   = $dir . DIRECTORY_SEPARATOR . $stored;

		// Move the file wp_handle_upload() placed in /uploads/YYYY/MM/ to
		// our private folder via WP_Filesystem (preferred over the PHP
		// `rename` so credentialed-filesystem hosts keep working).
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		$ok = $wp_filesystem
			? $wp_filesystem->move( (string) $moved['file'], $dest, true )
			: false;
		if ( ! $ok ) {
			// Fallback: copy + delete the source — keeps the upload
			// usable on hosts where WP_Filesystem fails to initialise.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- WP_Filesystem unavailable; one-shot post-save copy.
			if ( ! @copy( (string) $moved['file'], $dest ) ) {
				wp_delete_file( $moved['file'] );
				return;
			}
			wp_delete_file( $moved['file'] );
		}

		// Replace any previous file so we don't pile up orphans.
		$old = Product::virtual_file( $product_id );
		if ( $old !== '' && $old !== $stored ) {
			$old_path = $dir . DIRECTORY_SEPARATOR . $old;
			if ( is_file( $old_path ) ) { wp_delete_file( $old_path ); }
		}
		update_post_meta( $product_id, Product::META_VIRTUAL_FILE, $stored );
	}

	private static function parse_decimal( string $value ) : float {
		$value = trim( $value );
		if ( $value === '' ) { return 0.0; }
		$value = str_replace( [ "'", ' ', "\xC2\xA0" ], '', $value );
		$value = str_replace( ',', '.', $value );
		return (float) $value;
	}

	/**
	 * Enumerates every combo_key you can build from a set of stock-managed
	 * groups. Mirrors the JS builder in admin.js (same sort + separator +
	 * key shape) so a POSTed key survives the round-trip through the
	 * whitelist gate in save().
	 *
	 * @param array<string,string[]> $groups  [ gid => [ vid, vid, … ] ]
	 * @return array<string,true>             Set of valid keys (as a lookup).
	 */
	private static function build_combo_keys( array $groups ) : array {
		if ( empty( $groups ) ) { return []; }
		ksort( $groups ); // stable order matches combo_key()
		$gids   = array_keys( $groups );
		$out    = [ '' ];  // seed with an empty prefix
		foreach ( $gids as $gid ) {
			$next = [];
			foreach ( $groups[ $gid ] as $vid ) {
				if ( $vid === '' ) { continue; }
				$seg = $gid . ':' . $vid;
				foreach ( $out as $prefix ) {
					$next[] = $prefix === '' ? $seg : $prefix . '|' . $seg;
				}
			}
			$out = $next;
		}
		$set = [];
		foreach ( $out as $k ) { if ( $k !== '' ) { $set[ $k ] = true; } }
		return $set;
	}

	public static function columns( array $cols ) : array {
		$new = [];
		foreach ( $cols as $key => $label ) {
			$new[ $key ] = $label;
			if ( $key === 'title' ) {
				$new['p4all_price'] = __( 'Price', 'pay4all-form' );
				$new['p4all_stock'] = __( 'Stock', 'pay4all-form' );
				$new['p4all_thumb'] = __( 'Photo', 'pay4all-form' );
			}
		}
		return $new;
	}

	public static function render_column( string $column, int $post_id ) : void {
		switch ( $column ) {
			case 'p4all_price':
				// The type dropdown is authoritative here : each type has
				// its own price semantics (single value vs range vs free
				// amount) and mixing them - as the earlier drift-safe
				// fallback did - meant a Ticket at 290.- got rendered as
				// « 10.00 - 200 » because leftover subscription meta from a
				// prior configuration took precedence. Now we branch on
				// the declared type first ; the drift-safe fallback only
				// kicks in when the type-based branch would print 0.00.
				$type = Product::type( $post_id );

				// Variable products : additive « min - max » across every
				// group. Min = sum of the cheapest option of each required
				// group. Max = sum of the priciest option of every group
				// (required + optional, i.e. the fullest possible order).
				// Single-price display when the spread is nil, dash when
				// no groups are defined yet.
				if ( $type === Product::TYPE_VARIABLE ) {
					$groups = Product::variation_groups( $post_id );
					if ( empty( $groups ) ) {
						echo '<span style="color:#888;">-</span>';
						break;
					}
					$min = Product::min_variable_price( $post_id );
					$max = Product::max_variable_price( $post_id );
					if ( abs( $max - $min ) < 0.005 ) {
						echo esc_html( Currency::format( $min ) );
					} else {
						// Keep the currency symbol on BOTH sides of the range so
						// the merchant reads a self-contained « 10.00 € - 100.00 € »
						// (or « CHF 12.00 - CHF 23.00 ») - the previous style
						// dropped the symbol from the max value and looked
						// unfinished with a suffix currency (« 10.00 € - 100.00 »).
						echo esc_html( Currency::format( $min ) ) . ' - ' . esc_html( Currency::format( $max ) );
					}
					break;
				}
				// Subscription products : « min - max » across every enabled
				// billing interval. Uses the promo price when set, otherwise
				// the normal price - matches what the customer will actually
				// be charged on the order form.
				if ( $type === Product::TYPE_SUBSCRIPTION ) {
					$intervals = Product::subscription_intervals( $post_id );
					if ( empty( $intervals ) ) {
						echo '<span style="color:#888;">-</span>';
						break;
					}
					self::render_price_range_from_intervals( $intervals );
					break;
				}
				// Gift cards : « min - max » across the preset amounts. When
				// only free-amount is allowed (no presets), fall back to a
				// dash so the merchant knows nothing is fixed.
				if ( $type === Product::TYPE_GIFTCARD ) {
					$amounts = Product::giftcard_amounts( $post_id );
					if ( empty( $amounts ) ) {
						echo '<span style="color:#888;">-</span>';
						break;
					}
					self::render_price_range_from_amounts( $amounts );
					break;
				}
				// Simple-price types (physical, virtual, ticket, training,
				// donation) : the stored META_PRICE / sale is authoritative
				// ; donations return their default palier via Product::price().
				$price = Product::price( $post_id );
				if ( $price > 0 ) {
					echo esc_html( Currency::format( $price ) );
					break;
				}
				// Drift-safe fallback : the declared type has no price
				// configured but the product carries orphan sub or gift
				// card meta from a prior configuration. Surface something
				// actionable instead of « 0.00 » so the merchant can spot
				// and fix the drift.
				$sub_intervals_probe = Product::subscription_intervals( $post_id );
				if ( ! empty( $sub_intervals_probe ) ) {
					self::render_price_range_from_intervals( $sub_intervals_probe );
					break;
				}
				$gc_amounts_probe = Product::giftcard_amounts( $post_id );
				if ( ! empty( $gc_amounts_probe ) ) {
					self::render_price_range_from_amounts( $gc_amounts_probe );
					break;
				}
				echo esc_html( Currency::format( 0.0 ) );
				break;
			case 'p4all_stock':
				if ( ! Product::manages_stock( $post_id ) ) {
					echo '<span style="color:#888;">—</span>';
					break;
				}
				$qty = Product::stock_qty( $post_id );
				$threshold = (int) \Pay4All\Form\Admin\Settings\Schema::get( 'low_stock_threshold', 0 );
				if ( $qty === 0 ) {
					echo '<strong style="color:#c0392b;">0</strong> '
					   . '<span style="font-size:.85em;color:#c0392b;">'
					   . esc_html__( 'Out of stock', 'pay4all-form' )
					   . '</span>';
				} elseif ( $threshold > 0 && $qty <= $threshold ) {
					echo '<strong style="color:#c47c0a;">' . esc_html( (string) $qty ) . '</strong>';
				} else {
					echo esc_html( (string) $qty );
				}
				break;
			case 'p4all_thumb':
				if ( has_post_thumbnail( $post_id ) ) {
					echo get_the_post_thumbnail( $post_id, [ 40, 40 ] );
				} else {
					echo '<span style="display:inline-block;width:40px;height:40px;background:#eee;border-radius:4px;"></span>';
				}
				break;
		}
	}

	/**
	 * Renders a « min - max » price range (or a single value when the
	 * spread is nil) from an array of subscription intervals. Picks the
	 * promo price when set, else the normal price ; ignores 0-priced rows
	 * so a disabled interval doesn't drag the min down to zero.
	 *
	 * @param array<string,array<string,mixed>> $intervals
	 */
	private static function render_price_range_from_intervals( array $intervals ) : void {
		$prices = [];
		foreach ( $intervals as $row ) {
			$p = ( ! empty( $row['price_promo'] ) && (float) $row['price_promo'] > 0 )
				? (float) $row['price_promo']
				: (float) ( $row['price_normal'] ?? 0 );
			if ( $p > 0 ) { $prices[] = $p; }
		}
		if ( empty( $prices ) ) {
			echo esc_html( Currency::format( 0.0 ) );
			return;
		}
		$min = min( $prices );
		$max = max( $prices );
		if ( abs( $max - $min ) < 0.005 ) {
			echo esc_html( Currency::format( $min ) );
		} else {
			echo esc_html( Currency::format( $min ) ) . ' - ' . esc_html( Currency::format( $max ) );
		}
	}

	/**
	 * Renders a « min - max » price range from an array of numeric amounts
	 * (gift card preset amounts). Same output style as intervals — full
	 * currency formatting on both sides so the merchant reads a self-
	 * contained « 10.00 € - 100.00 € ».
	 *
	 * @param array<int|string,float|int|string> $amounts
	 */
	private static function render_price_range_from_amounts( array $amounts ) : void {
		$nums = array_map( 'floatval', array_values( $amounts ) );
		if ( empty( $nums ) ) {
			echo esc_html( Currency::format( 0.0 ) );
			return;
		}
		$min = min( $nums );
		$max = max( $nums );
		if ( abs( $max - $min ) < 0.005 ) {
			echo esc_html( Currency::format( $min ) );
		} else {
			echo esc_html( Currency::format( $min ) ) . ' - ' . esc_html( Currency::format( $max ) );
		}
	}
}
