<?php
namespace Pay4All\Form\Admin\Forms;

use Pay4All\Form\Admin\Assets;
use Pay4All\Form\PostTypes;
use Pay4All\Form\Domain\Form;
use Pay4All\Form\Integrations\Pro;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Form admin UI: builder for fields, products picker, delivery picker, shortcode box.
 */
final class Builder {

	public const NONCE = 'p4all_form_save';

	public static function register() : void {
		add_action( 'add_meta_boxes', [ self::class, 'add_boxes' ] );
		add_action( 'save_post_' . PostTypes::FORM, [ self::class, 'save' ], 10, 2 );
		add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue' ] );
		// Standalone « Mettre à jour » button rendered below every metabox on
		// the form editor screen (outside any single metabox card).
		add_action( 'edit_form_advanced', [ self::class, 'render_bottom_save_button' ] );

		add_filter( 'manage_' . PostTypes::FORM . '_posts_columns', [ self::class, 'columns' ] );
		add_action( 'manage_' . PostTypes::FORM . '_posts_custom_column', [ self::class, 'render_column' ], 10, 2 );
		add_action( 'admin_head-edit.php', [ self::class, 'inject_list_css' ] );
		// Tutorial pointer displayed right under the « Order forms » H1 on
		// the CPT list screen. Replaces the two inline « Watch tutorial »
		// buttons removed from the shortcode metabox / bottom of the form
		// edit screen so the entry point stays discoverable from a single,
		// less crowded spot.
		add_action( 'admin_notices', [ self::class, 'render_tutorial_notice' ] );
	}

	/**
	 * Renders a friendly notice on the p4all_form list screen encouraging
	 * the merchant to open the shortcode video tutorial. Guarded to the
	 * exact screen so we don't pollute unrelated admin pages.
	 */
	public static function render_tutorial_notice() : void {
		if ( ! function_exists( 'get_current_screen' ) ) { return; }
		$screen = get_current_screen();
		if ( ! $screen instanceof \WP_Screen ) { return; }
		if ( ( $screen->post_type ?? '' ) !== PostTypes::FORM ) { return; }
		if ( $screen->base !== 'edit' ) { return; }

		$link = \Pay4All\Form\Admin\ShortcodeVideoTutorial::trigger( __( 'Watch the video tutorial', 'pay4all-form' ), 'link' );
		?>
		<div class="notice notice-info" style="border-left-color:#7F56D9;">
			<p style="margin:.5em 0;">
				<?php esc_html_e( 'Watch the short tutorial to see how to embed an order form in a page.', 'pay4all-form' ); ?>
				&nbsp;
				<?php
				echo wp_kses(
					$link,
					[
						'a'    => [ 'href' => true, 'class' => true, 'role' => true, 'style' => true ],
						'span' => [ 'class' => true, 'aria-hidden' => true ],
					]
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Inline column-width tuning for the forms list — shortcode column wide
	 * enough for the full shortcode, count columns slightly wider so the
	 * "Commandes" header doesn't get cropped, title column constrained so the
	 * counts and shortcode breathe.
	 */
	public static function inject_list_css() : void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen ) { return; }
		if ( $screen->post_type !== PostTypes::FORM || $screen->base !== 'edit' ) { return; }
		// Attach to the central admin handles so wp.org doesn't flag a
		// raw <style>/<script> tag in PHP.
		wp_add_inline_style( Assets::HANDLE_CSS,
			'.wp-list-table .column-p4all_shortcode{width:240px}'
			. '.wp-list-table .column-p4all_products{width:76px;text-align:right}'
			. '.wp-list-table .column-p4all_orders{width:90px;text-align:right}'
			. '.wp-list-table th.column-p4all_products,.wp-list-table th.column-p4all_orders{text-align:right}'
			. '.wp-list-table .column-title{width:25%}'
			// Layout : shortcode input on its own row (click it to copy),
			// then the « Tutoriel » link below. No separate button — the
			// input itself is the copy trigger.
			. '.p4all-shortcode-cell{display:block;width:100%}'
			. '.p4all-shortcode-cell .p4all-shortcode-input-wrap{position:relative;margin-bottom:8px}'
			. '.p4all-shortcode-cell input.p4all-shortcode-input{display:block;width:100%;font-family:monospace;cursor:pointer}'
			. '.p4all-shortcode-cell input.p4all-shortcode-input:hover{background:#f6f7f7}'
			// « Copié ! » green pill tag that flashes over the input's
			// right edge on successful copy. Show/hide is driven via
			// inline style="display:..." on the element (specificity
			// 1000) so no wp-admin stylesheet rule can interfere.
			// Palette + dimensions match the pill button we had before —
			// clearly readable, visually anchored to the input.
			. '.p4all-shortcode-cell .p4all-shortcode-copied{position:absolute;top:50%;right:8px;transform:translateY(-50%);background:#00a32a;color:#fff !important;font-size:12px;font-weight:600;padding:4px 12px;border-radius:10px;pointer-events:none;white-space:nowrap;z-index:2;line-height:1;letter-spacing:.02em;box-shadow:0 1px 3px rgba(0,0,0,.15)}'
			. '.p4all-shortcode-actions{display:flex;flex-wrap:wrap;gap:12px;align-items:center}'
		);
		wp_add_inline_script( Assets::HANDLE_JS,
			// Click-to-copy on the shortcode input. Selects its value,
			// writes to clipboard, then flashes the « Copié ! » badge for
			// ~1.5s via inline style toggle (bulletproof against wp-admin
			// cascade). Delegated at document level so it survives list
			// re-renders (search / pagination / filter).
			"document.addEventListener('click', function (e) {"
			. "var input = e.target.closest('.p4all-shortcode-input'); if (!input) return;"
			. "try { input.select(); } catch (_) {}"
			. "var ok = false;"
			. "try { if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(input.value); ok = true; } else { document.execCommand('copy'); ok = true; } } catch (_) {}"
			. "if (!ok) return;"
			. "var hint = input.parentNode && input.parentNode.querySelector('.p4all-shortcode-copied');"
			. "if (!hint) return;"
			. "hint.style.display = 'inline-block';"
			. "clearTimeout(hint._t); hint._t = setTimeout(function () { hint.style.display = 'none'; }, 1500);"
			. "});"
		);
	}

	public static function enqueue( string $hook ) : void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen ) { return; }
		if ( $screen->post_type !== PostTypes::FORM ) { return; }
		if ( ! in_array( $screen->base, [ 'post', 'post-new' ], true ) ) { return; }

		wp_enqueue_style( 'p4all-form-admin', P4ALL_FORM_URL . 'assets/admin/css/admin.css', [], P4ALL_FORM_VERSION );
		wp_enqueue_script( 'p4all-form-builder', P4ALL_FORM_URL . 'assets/admin/js/builder.js', [ 'wp-i18n' ], P4ALL_FORM_VERSION, true );
		wp_set_script_translations( 'p4all-form-builder', 'pay4all-form' );

		// Click-to-copy for the Shortcode metabox: clicking the input
		// selects its content, writes it to the clipboard, and flashes a
		// « Copié ! » badge over the field for ~1.5s.
		wp_add_inline_style( 'p4all-form-admin',
			'.p4all-shortcode-input:hover{background:#f6f7f7}'
			. '.p4all-shortcode-copied{position:absolute;top:50%;right:8px;transform:translateY(-50%);background:#00a32a;color:#fff;font-size:11px;font-weight:600;padding:2px 8px;border-radius:10px;opacity:0;pointer-events:none;transition:opacity .18s ease}'
			. '.p4all-shortcode-copied.is-visible{opacity:1}'
		);
		wp_add_inline_script( 'p4all-form-builder',
			"document.addEventListener('click', function (e) {"
			. "var input = e.target.closest('.p4all-shortcode-input'); if (!input) return;"
			. "input.select();"
			. "var ok = false;"
			. "try { if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(input.value); ok = true; } else { document.execCommand('copy'); ok = true; } } catch (_) {}"
			. "if (!ok) return;"
			. "var hint = input.parentNode && input.parentNode.querySelector('.p4all-shortcode-copied');"
			. "if (!hint) return;"
			. "hint.classList.add('is-visible');"
			. "clearTimeout(hint._t); hint._t = setTimeout(function () { hint.classList.remove('is-visible'); }, 1500);"
			. "});"
			// Bottom « Publier / Mettre à jour » button — delegates the click to
			// WordPress's own #publish button so the standard save pipeline runs
			// (removes the beforeunload handler, no « changes may not be saved »
			// warning). Falls back to raw form.submit() if the publish button is
			// missing for some reason.
			. "document.addEventListener('click', function (e) {"
			. "var trg = e.target.closest('.p4all-form-bottom-save-btn'); if (!trg) return;"
			. "e.preventDefault();"
			. "var pub = document.getElementById('publish');"
			. "if (pub) { pub.click(); return; }"
			. "var form = document.getElementById('post'); if (form) { form.submit(); }"
			. "});"
		);

		// Activated languages for the form builder language switcher.
		$activated = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
		$activated = array_values( array_intersect( $activated, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES ) );
		if ( empty( $activated ) ) {
			$activated = \Pay4All\Form\Admin\Settings\Schema::default_languages();
		}
		$primary     = $activated[0];
		$lang_labels = [
			'fr' => __( 'French', 'pay4all-form' ),
			'de' => __( 'German', 'pay4all-form' ),
			'it' => __( 'Italian',  'pay4all-form' ),
			'en' => __( 'English',  'pay4all-form' ),
		];
		$languages = [];
		foreach ( $activated as $code ) {
			$languages[] = [
				'code'      => $code,
				'label'     => $lang_labels[ $code ] ?? strtoupper( $code ),
				'isPrimary' => $code === $primary,
			];
		}

		// Preset picker entries : re-addable pay4all-shop-compatible fields
		// (address / zip / city / country / phone / company / comment).
		// Each entry ships the full row payload so the JS can push a new
		// field in one click - with the pinned key + type + per-language
		// labels + default width + default required flag.
		$preset_options = [];
		$preset_labels_hr = [
			'address' => __( 'Address', 'pay4all-form' ),
			'zip'     => __( 'Postal code / ZIP', 'pay4all-form' ),
			'city'    => __( 'City', 'pay4all-form' ),
			'country' => __( 'Country', 'pay4all-form' ),
			'phone'   => __( 'Phone', 'pay4all-form' ),
			'company' => __( 'Company', 'pay4all-form' ),
			'comment' => __( 'Comment', 'pay4all-form' ),
		];
		foreach ( \Pay4All\Form\Domain\Form::PRESET_KEYS as $preset_key ) {
			$row = \Pay4All\Form\Domain\Form::preset_row_for( $preset_key );
			if ( $row === null ) { continue; }
			$preset_options[] = [
				'key'   => $preset_key,
				'label' => $preset_labels_hr[ $preset_key ] ?? $preset_key,
				'row'   => $row,
			];
		}

		wp_localize_script( 'p4all-form-builder', 'P4ALL_BUILDER', [
			'fieldTypes'        => self::field_types(),
			'languages'         => $languages,
			'primaryLanguage'   => $primary,
			'translatableKeys'  => \Pay4All\Form\Domain\Form::TRANSLATABLE_KEYS,
			// Keys whose delete button is greyed out - shipped by
			// default_fields() and hard-referenced by every downstream
			// code path (delivery / invoice / order summary). Server-side
			// re-injection in Form::save_fields() catches any hand-crafted
			// JSON that tries to drop them.
			'protectedKeys'     => \Pay4All\Form\Domain\Form::PROTECTED_KEYS,
			// Optional pay4all-shop-compatible fields the merchant can
			// re-add via the picker after deleting them. Each entry ships
			// its full row payload (key + type + labels + width).
			'presetOptions'     => $preset_options,
			'i18n'              => [
				'add_field'    => __( 'Add a field', 'pay4all-form' ),
				'edit'         => __( 'Edit', 'pay4all-form' ),
				'delete'       => __( 'Delete', 'pay4all-form' ),
				'required'     => __( 'Required', 'pay4all-form' ),
				'enabled'      => __( 'Enabled', 'pay4all-form' ),
				'width'        => __( 'Width (desktop) — 100% on mobile', 'pay4all-form' ),
				'label'        => __( 'Label', 'pay4all-form' ),
				'placeholder'  => __( 'Placeholder', 'pay4all-form' ),
				'help'         => __( 'Help text', 'pay4all-form' ),
				'options'      => __( 'Options (one per line)', 'pay4all-form' ),
				'html'         => __( 'HTML', 'pay4all-form' ),
				'confirm_del'      => __( 'Delete this field?', 'pay4all-form' ),
				'protected_field'  => __( 'This field cannot be deleted.', 'pay4all-form' ),
				'preset_group'     => __( 'Contact-details field types', 'pay4all-form' ),
				'standard_group'   => __( 'Standard field types', 'pay4all-form' ),
				'type'         => __( 'Type', 'pay4all-form' ),
				'key'          => __( 'Identifier', 'pay4all-form' ),
				'no_fields'    => __( 'No fields. Drag and drop or click Add a field.', 'pay4all-form' ),
				'drag_help'    => __( 'Drag the handle to reorder.', 'pay4all-form' ),
				'cancel'       => __( 'Cancel', 'pay4all-form' ),
				'save'         => __( 'Save', 'pay4all-form' ),
				'translate_in' => __( 'Translate to:', 'pay4all-form' ),
				'primary_hint' => __( 'Default text (untranslated):', 'pay4all-form' ),
				'untranslated' => __( 'not translated', 'pay4all-form' ),
			],
		] );
	}

	public static function add_boxes() : void {
		add_meta_box( 'p4all_form_shortcode', __( 'Shortcode', 'pay4all-form' ),
			[ self::class, 'render_shortcode' ], PostTypes::FORM, 'side', 'high' );

		add_meta_box( 'p4all_form_builder', __( 'Field builder (drag and drop)', 'pay4all-form' ),
			[ self::class, 'render_builder' ], PostTypes::FORM, 'normal', 'high' );

		add_meta_box( 'p4all_form_products', __( 'Displayed products', 'pay4all-form' ),
			[ self::class, 'render_products' ], PostTypes::FORM, 'normal', 'default' );

		add_meta_box( 'p4all_form_deliveries', __( 'Delivery methods', 'pay4all-form' ),
			[ self::class, 'render_deliveries' ], PostTypes::FORM, 'normal', 'default' );

		add_meta_box( 'p4all_form_payments', __( 'Payment methods', 'pay4all-form' ),
			[ self::class, 'render_payments' ], PostTypes::FORM, 'normal', 'default' );

		// Registered right before « Affichage des produits » so it renders
		// just above it in the default metabox order.
		add_meta_box( 'p4all_form_min_order', __( 'Minimum order amount', 'pay4all-form' ),
			[ self::class, 'render_min_order' ], PostTypes::FORM, 'normal', 'default' );

		add_meta_box( 'p4all_form_display', __( 'Product display', 'pay4all-form' ),
			[ self::class, 'render_display' ], PostTypes::FORM, 'normal', 'default' );
	}

	public static function render_shortcode( \WP_Post $post ) : void {
		if ( $post->post_status === 'auto-draft' ) {
			echo '<p>' . esc_html__( 'Save the form to get the shortcode.', 'pay4all-form' ) . '</p>';
			return;
		}
		$code = Form::shortcode( $post->ID );
		?>
		<p><?php esc_html_e( 'Copy this shortcode into a page or post:', 'pay4all-form' ); ?></p>
		<p style="position:relative;">
			<input type="text" readonly class="p4all-shortcode-input"
				value="<?php echo esc_attr( $code ); ?>"
				onfocus="this.select()"
				title="<?php esc_attr_e( 'Click to copy', 'pay4all-form' ); ?>"
				style="width:100%;font-family:monospace;cursor:pointer;">
			<span class="p4all-shortcode-copied" aria-hidden="true">✓ <?php esc_html_e( 'Copied!', 'pay4all-form' ); ?></span>
		</p>
		<p style="margin-top:6px;display:flex;flex-wrap:wrap;gap:6px;align-items:center;justify-content:flex-start;">
			<a href="<?php echo esc_url( \Pay4All\Form\Frontend\FormPreview::url( (int) $post->ID ) ); ?>"
			   class="button"
			   target="_blank"
			   rel="noopener"
			   style="vertical-align:middle;">
				<?php esc_html_e( 'Preview', 'pay4all-form' ); ?>
			</a>
		</p>
		<?php
	}

	public static function render_builder( \WP_Post $post ) : void {
		wp_nonce_field( self::NONCE, '_p4all_form_nonce' );
		$fields = Form::fields( $post->ID );
		$json   = wp_json_encode( $fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		?>
		<div id="p4all-builder" data-fields="<?php echo esc_attr( $json ); ?>"></div>
		<input type="hidden" id="p4all_form_fields_json" name="p4all_form_fields" value="<?php echo esc_attr( $json ); ?>">
		<noscript><p><?php esc_html_e( 'JavaScript is required to use the builder.', 'pay4all-form' ); ?></p></noscript>

		<?php
		// Discreet, pedagogical block that explains the URL-injection feature.
		// Rendered here (right below the builder's field-type picker + Add
		// button) so the merchant sees it while editing fields but is free
		// to keep it collapsed. Written for non-technical readers : concrete
		// URL examples, plain-language "what happens".
		?>
		<?php
		// Dynamic site URL used in the URL examples so the merchant sees
		// their own domain, not a placeholder. The tail path ("/your-page/")
		// is intentionally generic and translated per language so translators
		// can localise both the path and the variable names in the query
		// string.
		$p4a_site_url = untrailingslashit( (string) home_url() );
		?>
		<details class="p4all-url-inject-tip" style="margin-top:12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;padding:8px 12px;">
			<summary style="cursor:pointer;color:#555;font-size:13px;">
				<?php esc_html_e( 'Tip: prefill a field from the page address (URL)', 'pay4all-form' ); ?>
			</summary>
			<div style="margin-top:8px;color:#444;font-size:13px;line-height:1.55;">
				<p style="margin:0 0 8px;">
					<?php esc_html_e( 'You can pass information to the form directly in the page address. This is handy when you print a QR code, share a link on a poster, or send an e-mail with a personalised link.', 'pay4all-form' ); ?>
				</p>

				<p style="margin:0 0 4px;font-weight:600;">
					<?php esc_html_e( 'Example 1 - visible, locked field', 'pay4all-form' ); ?>
				</p>
				<p style="margin:0 0 4px;">
					<code><?php
					/* translators: %s = site URL prefix (e.g. https://your-site.com). The path segment and query-string variable name/value can be localised. */
					printf( esc_html__( '%s/your-page/?your-label=hello', 'pay4all-form' ), esc_html( $p4a_site_url ) );
					?></code>
				</p>
				<p style="margin:0 0 12px;color:#555;">
					<?php esc_html_e( 'A field named "Your label" appears in the customer step with the value "hello" already filled in. The customer sees it but cannot change it. The value is saved with the order and shown in the confirmation e-mails.', 'pay4all-form' ); ?>
				</p>

				<p style="margin:0 0 4px;font-weight:600;">
					<?php esc_html_e( 'Example 2 - hidden field (same URL + &hide)', 'pay4all-form' ); ?>
				</p>
				<p style="margin:0 0 4px;">
					<code><?php
					/* translators: %s = site URL prefix. Localise the path + variable name/value the same way as Example 1. */
					printf( esc_html__( '%s/your-page/?your-label=hello&amp;hide', 'pay4all-form' ), esc_html( $p4a_site_url ) );
					?></code>
				</p>
				<p style="margin:0 0 12px;color:#555;">
					<?php esc_html_e( 'The customer sees nothing extra on the form, but the value "hello" still travels with the order and appears in the confirmation e-mails and in the order detail (admin side).', 'pay4all-form' ); ?>
				</p>

				<p style="margin:0 0 4px;font-weight:600;">
					<?php esc_html_e( 'Example 3 - several values at once', 'pay4all-form' ); ?>
				</p>
				<p style="margin:0 0 4px;">
					<code><?php
					/* translators: %s = site URL prefix. Localise the path + variable names/values. */
					printf( esc_html__( '%s/your-page/?your-label=hello&amp;your-other=Every body', 'pay4all-form' ), esc_html( $p4a_site_url ) );
					?></code>
				</p>
				<p style="margin:0 0 12px;color:#555;">
					<?php esc_html_e( 'Each name becomes its own field on the order.', 'pay4all-form' ); ?>
				</p>

				<p style="margin:0 0 4px;font-weight:600;">
					<?php esc_html_e( 'Example 4 - preload a promo code / gift card', 'pay4all-form' ); ?>
				</p>
				<p style="margin:0 0 4px;">
					<code><?php
					/* translators: %s = site URL prefix. Keep the "code" parameter name unchanged - it is the reserved key that pre-applies the promo code / gift card. Localise the path segment and the example value. */
					printf( esc_html__( '%s/your-page/?code=Your discount code', 'pay4all-form' ), esc_html( $p4a_site_url ) );
					?></code>
				</p>
				<p style="margin:0 0 12px;color:#555;">
					<?php esc_html_e( 'The "code" parameter is reserved: it prefills the promo code / gift card field on the summary step and the code is checked automatically as soon as the form loads. Only valid codes stay applied.', 'pay4all-form' ); ?>
				</p>

				<p style="margin:0 0 4px;font-weight:600;">
					<?php esc_html_e( 'What is allowed', 'pay4all-form' ); ?>
				</p>
				<ul style="margin:0 0 8px 20px;padding:0;color:#555;">
					<li><?php esc_html_e( 'Name: letters, digits, dash or underscore. Example: your-label, lot_44, delivery-code.', 'pay4all-form' ); ?></li>
					<li><?php esc_html_e( 'Value: letters, digits, spaces and dashes only. Example: hello, A-12, Every body.', 'pay4all-form' ); ?></li>
					<li><?php esc_html_e( 'Anything else (accents, punctuation, HTML) is refused for safety - the field simply does not show up.', 'pay4all-form' ); ?></li>
				</ul>

				<p style="margin:0;color:#777;font-size:12px;">
					<?php esc_html_e( 'Good to know: values passed by URL are never memorised by the customer\'s browser. If the same customer opens the form again later without the URL, the field is empty again - the URL is the only source of truth.', 'pay4all-form' ); ?>
				</p>
			</div>
		</details>
		<?php
	}

	public static function render_products( \WP_Post $post ) : void {
		$layout   = Form::product_layout( $post->ID );
		$selected = Form::product_ids( $post->ID );
		$query    = new \WP_Query( [
			'post_type'      => PostTypes::PRODUCT,
			'post_status'    => [ 'publish', 'draft' ],
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		] );

		$activated = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
		$activated = array_values( array_intersect( $activated, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES ) );
		if ( empty( $activated ) ) { $activated = \Pay4All\Form\Admin\Settings\Schema::default_languages(); }
		?>
		<p class="description"><?php esc_html_e( 'Pick the products to display in this form. Drag to reorder and insert section titles to group products.', 'pay4all-form' ); ?></p>
		<ul id="p4all-form-products" class="p4all-sortable">
			<?php foreach ( $layout as $item ) :
				if ( ( $item['type'] ?? '' ) === 'product' ) :
					$pid = (int) ( $item['id'] ?? 0 );
					$p   = $pid ? get_post( $pid ) : null;
					if ( ! $p ) { continue; }
					// Emit data-type so builder.js can lock the Stripe checkbox
					// in the Payment methods metabox as soon as at least one
					// Subscription product is in the form layout.
					$ptype = \Pay4All\Form\Domain\Product::type( $pid );
					?>
					<li data-kind="product" data-id="<?php echo esc_attr( (string) $pid ); ?>" data-type="<?php echo esc_attr( $ptype ); ?>">
						<span class="p4all-handle">&#x2630;</span>
						<input type="hidden" name="p4all_form_layout[][product_id]" value="<?php echo esc_attr( (string) $pid ); ?>">
						<span class="p4all-product-label"><?php echo esc_html( $p->post_title ); ?></span>
						<button type="button" class="button button-small p4all-remove">×</button>
					</li>
				<?php elseif ( ( $item['type'] ?? '' ) === 'heading' ) :
					$hid    = (string) ( $item['id'] ?? '' );
					$titles = isset( $item['titles'] ) && is_array( $item['titles'] ) ? $item['titles'] : [];
					?>
					<li data-kind="heading" data-id="<?php echo esc_attr( $hid ); ?>" class="p4all-layout-heading">
						<span class="p4all-handle">&#x2630;</span>
						<input type="hidden" name="p4all_form_layout[][heading_id]" value="<?php echo esc_attr( $hid ); ?>">
						<span class="p4all-heading-inputs">
							<?php foreach ( $activated as $code ) :
								$val = (string) ( $titles[ $code ] ?? '' ); ?>
								<label class="p4all-heading-lang">
									<span class="p4all-lang-tag"><?php echo esc_html( strtoupper( $code ) ); ?></span>
									<input type="text"
									       name="p4all_form_headings[<?php echo esc_attr( $hid ); ?>][<?php echo esc_attr( $code ); ?>]"
									       value="<?php echo esc_attr( $val ); ?>"
									       placeholder="<?php esc_attr_e( 'Section title', 'pay4all-form' ); ?>">
								</label>
							<?php endforeach; ?>
						</span>
						<button type="button" class="button button-small p4all-remove">×</button>
					</li>
				<?php endif;
			endforeach; ?>
		</ul>
		<p style="margin-top:8px;">
			<select id="p4all-product-picker">
				<option value=""><?php esc_html_e( 'Add a product…', 'pay4all-form' ); ?></option>
				<?php foreach ( $query->posts as $p ) :
					// Same data-type as the already-rendered rows so builder.js
					// can propagate it onto the new <li> when the merchant picks
					// a product from the dropdown. ?>
					<option value="<?php echo esc_attr( (string) $p->ID ); ?>"
						data-title="<?php echo esc_attr( $p->post_title ); ?>"
						data-type="<?php echo esc_attr( \Pay4All\Form\Domain\Product::type( (int) $p->ID ) ); ?>"
						<?php echo in_array( (int) $p->ID, $selected, true ) ? 'disabled' : ''; ?>>
						<?php echo esc_html( $p->post_title ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="button" id="p4all-add-heading"
			        data-langs="<?php echo esc_attr( wp_json_encode( $activated ) ); ?>"
			        data-placeholder="<?php esc_attr_e( 'Section title', 'pay4all-form' ); ?>">
				<?php esc_html_e( '+ Add section title', 'pay4all-form' ); ?>
			</button>
		</p>
		<input type="hidden" name="p4all_form_layout_submitted" value="1">
		<p style="margin-top:8px;">
			<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . PostTypes::PRODUCT ) ); ?>"
			   target="_blank"><?php esc_html_e( 'Create a new product ↗', 'pay4all-form' ); ?></a>
		</p>
		<?php
	}

	public static function render_deliveries( \WP_Post $post ) : void {
		$selected = Form::delivery_ids( $post->ID );
		$query    = new \WP_Query( [
			'post_type'      => PostTypes::DELIVERY,
			'post_status'    => [ 'publish', 'draft' ],
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		] );
		$all = $query->posts;

		// Ordering: keep what the merchant already saved, then append any new
		// deliveries (created since last save) at the end.
		$by_id = [];
		foreach ( $all as $d ) { $by_id[ (int) $d->ID ] = $d; }
		$ordered = [];
		foreach ( $selected as $id ) {
			if ( isset( $by_id[ (int) $id ] ) ) { $ordered[] = $by_id[ (int) $id ]; unset( $by_id[ (int) $id ] ); }
		}
		foreach ( $by_id as $d ) { $ordered[] = $d; }

		$type_labels = [
			'pickup'           => __( 'Pickup',                 'pay4all-form' ),
			'free'             => __( 'Free',                'pay4all-form' ),
			'free_from_amount' => __( 'Free over an amount', 'pay4all-form' ),
			'flat_rate'        => __( 'Flat rate',                 'pay4all-form' ),
			'no_delivery'      => __( 'No delivery',        'pay4all-form' ),
		];
		?>
		<p class="description"><?php esc_html_e( 'Check the methods to offer and drag-drop to change their display order.', 'pay4all-form' ); ?></p>

		<?php if ( empty( $ordered ) ) : ?>
			<p><em><?php esc_html_e( 'No delivery method has been configured yet.', 'pay4all-form' ); ?></em></p>
		<?php else : ?>
			<ul class="p4all-drag-list" id="p4all-form-deliveries-list">
				<?php foreach ( $ordered as $d ) :
					$type       = \Pay4All\Form\Domain\DeliveryMethod::type( $d->ID );
					$price      = \Pay4All\Form\Domain\DeliveryMethod::price( $d->ID );
					$show_price = ! in_array( $type, [ 'free', 'pickup', 'no_delivery' ], true );
					?>
					<li class="p4all-drag-row" draggable="true">
						<span class="p4all-handle" title="<?php esc_attr_e( 'Drag to reorder', 'pay4all-form' ); ?>">☰</span>
						<label>
							<input type="checkbox" name="p4all_form_deliveries[]"
							       value="<?php echo esc_attr( $d->ID ); ?>"
							       <?php checked( in_array( (int) $d->ID, $selected, true ) ); ?>>
							<strong><?php echo esc_html( $d->post_title ); ?></strong>
							<small style="color:#665665;margin-left:6px;">
								<?php echo esc_html( $type_labels[ $type ] ?? $type ); ?>
								<?php if ( $show_price ) : ?>
									· <?php echo esc_html( \Pay4All\Form\Services\Currency::format( $price ) ); ?>
								<?php endif; ?>
							</small>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
			<input type="hidden" name="p4all_form_deliveries_submitted" value="1">
		<?php endif; ?>

		<p style="margin-top:10px;">
			<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . PostTypes::DELIVERY ) ); ?>"
			   target="_blank"><?php esc_html_e( 'Create a new delivery method ↗', 'pay4all-form' ); ?></a>
		</p>
		<?php
	}

	public static function render_min_order( \WP_Post $post ) : void {
		$form_id = (int) $post->ID;
		$amount  = (float) Form::min_order_amount( $form_id );
		$saved_msgs = Form::min_order_messages( $form_id );

		$active_langs = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
		$active_langs = array_values( array_intersect(
			$active_langs,
			\Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES
		) );
		if ( empty( $active_langs ) ) {
			$active_langs = \Pay4All\Form\Admin\Settings\Schema::default_languages();
		}
		$lang_labels = [
			'fr' => __( 'French', 'pay4all-form' ),
			'de' => __( 'German', 'pay4all-form' ),
			'it' => __( 'Italian',  'pay4all-form' ),
			'en' => __( 'English',  'pay4all-form' ),
		];
		// Localised placeholders shown next to each language's textarea in the
		// form builder. Uses switch_to_locale so the placeholder matches the
		// row's language regardless of the admin's own WordPress locale.
		$placeholder_by_lang = [];
		$wp_map = [ 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US' ];
		foreach ( $active_langs as $lang_code ) {
			$wp_locale = $wp_map[ $lang_code ] ?? '';
			$switched  = ( $wp_locale !== '' && $wp_locale !== 'en_US' && function_exists( 'switch_to_locale' ) )
				? switch_to_locale( $wp_locale ) : false;
			/* translators: %s = formatted minimum-order amount (currency + value). */
			$placeholder_by_lang[ $lang_code ] = __( 'Minimum order: %s.', 'pay4all-form' );
			if ( $switched && function_exists( 'restore_previous_locale' ) ) {
				restore_previous_locale();
			}
		}
		$currency_symbol = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'currency_symbol', '' );
		?>
		<p class="description">
			<?php esc_html_e( 'Reject any order whose product subtotal (before delivery) is below this amount. Leave at 0 to disable the check.', 'pay4all-form' ); ?>
		</p>
		<table class="form-table">
			<tr>
				<th><label for="p4all_form_min_order_amount"><?php esc_html_e( 'Minimum order amount', 'pay4all-form' ); ?></label></th>
				<td>
					<input id="p4all_form_min_order_amount" type="text" inputmode="decimal"
					       name="p4all_form_min_order_amount"
					       value="<?php echo esc_attr( $amount > 0 ? (string) $amount : '0' ); ?>"
					       style="width:120px;">
					<span style="color:#665665;margin-left:6px;"><?php echo esc_html( $currency_symbol ); ?></span>
					<p class="description"><?php esc_html_e( 'Expressed in the configured currency. E.g. 20 for 20 CHF.', 'pay4all-form' ); ?></p>
				</td>
			</tr>
		</table>

		<h3 style="margin-top:14px;font-size:13px;"><?php esc_html_e( 'Customer-facing message per language', 'pay4all-form' ); ?></h3>
		<p class="description">
			<?php
			/* translators: %s = the printf-style placeholder tag written literally in the customer message; do not translate. */
			esc_html_e( 'Message shown when the order does not reach the minimum amount. Use %s where the amount should appear. An empty field shows an automatic message.', 'pay4all-form' );
			?>
		</p>
		<table class="form-table">
			<?php foreach ( $active_langs as $code ) :
				$saved = (string) ( $saved_msgs[ $code ] ?? '' );
				$lbl   = $lang_labels[ $code ] ?? strtoupper( $code );
				$ph    = $placeholder_by_lang[ $code ] ?? 'Minimum order: %s.';
				?>
				<tr>
					<th>
						<label for="p4all_form_min_order_msg_<?php echo esc_attr( $code ); ?>">
							<?php echo esc_html( $lbl ); ?>
							<small style="color:#888;font-weight:400;">(<?php echo esc_html( $code ); ?>)</small>
						</label>
					</th>
					<td>
						<input id="p4all_form_min_order_msg_<?php echo esc_attr( $code ); ?>"
						       type="text"
						       name="p4all_form_min_order_messages[<?php echo esc_attr( $code ); ?>]"
						       value="<?php echo esc_attr( $saved !== '' ? $saved : $ph ); ?>"
						       placeholder="<?php echo esc_attr( $ph ); ?>"
						       class="regular-text">
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<input type="hidden" name="p4all_form_min_order_submitted" value="1">
		<?php
	}

	public static function render_display( \WP_Post $post ) : void {
		$d = Form::display_settings( $post->ID );
		$global_layout = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'layout_default', 'list' );
		$global_photos = (int) \Pay4All\Form\Admin\Settings\Schema::get( 'show_photos', 1 ) ? __( 'Yes', 'pay4all-form' ) : __( 'No', 'pay4all-form' );
		$global_descs  = (int) \Pay4All\Form\Admin\Settings\Schema::get( 'show_descriptions', 1 ) ? __( 'Yes', 'pay4all-form' ) : __( 'No', 'pay4all-form' );
		$global_layout_label = $global_layout === 'grid' ? __( 'Grid', 'pay4all-form' ) : __( 'List', 'pay4all-form' );
		?>
		<p class="description"><?php esc_html_e( 'Display settings specific to this form. "Default" uses the global value (Settings › Display).', 'pay4all-form' ); ?></p>
		<table class="form-table">
			<tr>
				<th><label for="p4all_form_display_title_tag"><?php esc_html_e( 'Product title level', 'pay4all-form' ); ?></label></th>
				<td>
					<?php $title_tag_current = in_array( $d['title_tag'] ?? '', Form::TITLE_TAGS, true ) ? $d['title_tag'] : ''; ?>
					<select id="p4all_form_display_title_tag" name="p4all_form_display[title_tag]">
						<option value="" <?php selected( $title_tag_current, '' ); ?>><?php esc_html_e( 'Default', 'pay4all-form' ); ?></option>
						<?php foreach ( Form::TITLE_TAGS as $p4a_tag ) : ?>
							<option value="<?php echo esc_attr( $p4a_tag ); ?>" <?php selected( $title_tag_current, $p4a_tag ); ?>>
								<?php echo esc_html( strtoupper( $p4a_tag ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description">
						<?php esc_html_e( 'HTML heading level used for product titles on the public form. "Default" keeps the plugin styling (H4). Picking a level renders that heading without the plugin class, so your theme styles it like any other title of that level.', 'pay4all-form' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th><label for="p4all_form_display_layout"><?php esc_html_e( 'Layout', 'pay4all-form' ); ?></label></th>
				<td>
					<?php
					// "Default (Liste)" option removed at merchant's request :
					// the picker only exposes the two concrete choices now.
					// Legacy forms saved with layout="" auto-resolve to "list"
					// via the fallback below, and the shortcode itself falls
					// back to the same "list" default on the frontend.
					$layout_current = in_array( $d['layout'], [ 'list', 'grid' ], true ) ? $d['layout'] : 'list';
					?>
					<select id="p4all_form_display_layout" name="p4all_form_display[layout]" class="p4all-layout-picker">
						<option value="list" <?php selected( $layout_current, 'list' ); ?>><?php esc_html_e( 'List', 'pay4all-form' ); ?></option>
						<option value="grid" <?php selected( $layout_current, 'grid' ); ?>><?php esc_html_e( 'Grid', 'pay4all-form' ); ?></option>
					</select>
				</td>
			</tr>
			<?php
			// Grid column count : only meaningful when layout = grid. The row
			// is hidden by inline style when the picker is on list ; a tiny
			// inline JS toggles the display when the layout picker changes.
			// « Par défaut » = 0 = CSS auto-fill responsive grid ; 1-4 = fixed
			// columns. Effective layout = per-form value or global fallback.
			$effective_layout = $d['layout'] !== '' ? $d['layout'] : $global_layout;
			?>
			<tr class="p4all-grid-cols-row" style="<?php echo $effective_layout === 'grid' ? '' : 'display:none;'; ?>">
				<th><label for="p4all_form_display_grid_cols"><?php esc_html_e( 'Number of columns (grid)', 'pay4all-form' ); ?></label></th>
				<td>
					<select id="p4all_form_display_grid_cols" name="p4all_form_display[grid_columns]">
						<option value="1" <?php selected( $d['grid_columns'], 1 ); ?>>1</option>
						<option value="2" <?php selected( $d['grid_columns'], 2 ); ?>>2</option>
						<option value="3" <?php selected( $d['grid_columns'], 3 ); ?>>3</option>
						<option value="4" <?php selected( $d['grid_columns'], 4 ); ?>>4</option>
					</select>
					<p class="description"><?php esc_html_e( 'Column count for the product grid on tablets and desktops. On smartphones a single column is always shown regardless of the pick.', 'pay4all-form' ); ?></p>
				</td>
			</tr>
			<script>
			(function () {
				var lp  = document.getElementById('p4all_form_display_layout');
				var row = document.querySelector('.p4all-grid-cols-row');
				if (!lp || !row) { return; }
				var globalIsGrid = <?php echo wp_json_encode( $global_layout === 'grid' ); ?>;
				function sync() {
					var v = lp.value;
					var isGrid = (v === 'grid') || (v === '' && globalIsGrid);
					row.style.display = isGrid ? '' : 'none';
				}
				lp.addEventListener('change', sync);
				sync();
			})();
			</script>
			<tr>
				<th><label for="p4all_form_display_photos"><?php esc_html_e( 'Show photos', 'pay4all-form' ); ?></label></th>
				<td>
					<select id="p4all_form_display_photos" name="p4all_form_display[show_photos]">
						<option value=""  <?php selected( $d['show_photos'], '' );  ?>><?php
							/* translators: %s = global default value (Oui / Non) */
							echo esc_html( sprintf( __( 'Default (%s)', 'pay4all-form' ), $global_photos ) );
						?></option>
						<option value="1" <?php selected( $d['show_photos'], '1' ); ?>><?php esc_html_e( 'Yes', 'pay4all-form' ); ?></option>
						<option value="0" <?php selected( $d['show_photos'], '0' ); ?>><?php esc_html_e( 'No', 'pay4all-form' ); ?></option>
					</select>
				</td>
			</tr>
			<?php
			// Photo size picker on its own row, directly under the Yes/No above.
			// The « Par défaut » option label carries the effective fallback
			// pixel value in parentheses (130 for list, 280 for grid) so the
			// merchant knows what leaving it on default actually means. The
			// « largeur / hauteur en pixels » unit hint sits to the right of
			// the picklist ; the JS toggles both bits when the layout picker
			// changes so the merchant never sees a mismatch.
			$initial_layout = $d['layout'] !== '' ? $d['layout'] : $global_layout;
			$default_px     = $initial_layout === 'grid' ? 280 : 130;
			/* translators: %d = default photo size in pixels */
			$default_label  = sprintf( __( 'Default (%d px)', 'pay4all-form' ), $default_px );
			$unit_list      = __( 'width in pixels', 'pay4all-form' );
			$unit_grid      = __( 'height in pixels', 'pay4all-form' );
			$initial_unit   = $initial_layout === 'grid' ? $unit_grid : $unit_list;
			?>
			<tr>
				<th><label for="p4all_form_display_photo_size"><?php esc_html_e( 'Photo size:', 'pay4all-form' ); ?></label></th>
				<td class="p4all-photo-size-wrap"
				    data-default-list-px="130"
				    data-default-grid-px="280"
				    <?php /* translators: %d = default photo size in pixels — placeholder is filled in at runtime by the picker's JS. */ ?>
				    data-default-label-tpl="<?php echo esc_attr( __( 'Default (%d px)', 'pay4all-form' ) ); ?>"
				    data-unit-list="<?php echo esc_attr( $unit_list ); ?>"
				    data-unit-grid="<?php echo esc_attr( $unit_grid ); ?>">
					<select id="p4all_form_display_photo_size" name="p4all_form_display[photo_size]" class="p4all-photo-size-picker">
						<option value=""       <?php selected( $d['photo_size'], '' );       ?>><?php echo esc_html( $default_label ); ?></option>
						<option value="small"  <?php selected( $d['photo_size'], 'small' );  ?>><?php esc_html_e( 'Small (60 px)', 'pay4all-form' ); ?></option>
						<option value="medium" <?php selected( $d['photo_size'], 'medium' ); ?>><?php esc_html_e( 'Medium (120 px)', 'pay4all-form' ); ?></option>
						<option value="large"  <?php selected( $d['photo_size'], 'large' );  ?>><?php esc_html_e( 'Large (200 px)', 'pay4all-form' ); ?></option>
						<option value="custom" <?php selected( $d['photo_size'], 'custom' ); ?>><?php esc_html_e( 'Custom…', 'pay4all-form' ); ?></option>
					</select>
					<span class="p4all-photo-size-unit" style="margin-left:8px;color:#646970;font-style:italic;"><?php echo esc_html( $initial_unit ); ?></span>
					<input type="number"
					       id="p4all_form_display_photo_size_custom_px"
					       name="p4all_form_display[photo_size_custom_px]"
					       class="p4all-photo-size-custom"
					       min="20" max="1000" step="1"
					       placeholder="120"
					       value="<?php echo esc_attr( (string) ( $d['photo_size_custom_px'] > 0 ? $d['photo_size_custom_px'] : '' ) ); ?>"
					       style="width:80px;margin-left:6px;<?php echo $d['photo_size'] === 'custom' ? '' : 'display:none;'; ?>"
					       aria-label="<?php esc_attr_e( 'Custom size in pixels', 'pay4all-form' ); ?>">
					<?php // JS wiring lives in assets/admin/js/builder.js (bindPhotoSizePicker). ?>
				</td>
			</tr>
			<tr>
				<th><label for="p4all_form_display_descs"><?php esc_html_e( 'Show descriptions', 'pay4all-form' ); ?></label></th>
				<td>
					<select id="p4all_form_display_descs" name="p4all_form_display[show_descriptions]">
						<option value=""  <?php selected( $d['show_descriptions'], '' );  ?>><?php
							/* translators: %s = global default value (Oui / Non) */
							echo esc_html( sprintf( __( 'Default (%s)', 'pay4all-form' ), $global_descs ) );
						?></option>
						<option value="1" <?php selected( $d['show_descriptions'], '1' ); ?>><?php esc_html_e( 'Yes', 'pay4all-form' ); ?></option>
						<option value="0" <?php selected( $d['show_descriptions'], '0' ); ?>><?php esc_html_e( 'No', 'pay4all-form' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Step bar', 'pay4all-form' ); ?></th>
				<td>
					<label>
						<input type="checkbox" id="p4all_form_display_show_step_nav" name="p4all_form_display[show_step_nav]" value="1" <?php checked( $d['show_step_nav'], '1' ); ?>>
						<?php esc_html_e( 'Display numbered tabs (Products, Contact details, Delivery, Payment, Confirmation) at the top of the form.', 'pay4all-form' ); ?>
					</label>
					<?php
					// Per-language override for every tab of the step bar. Merchants
					// can rename "Products", "Contact details", "Delivery", "Payment"
					// and "Confirmation" independently in each active language.
					// Rendered as a native <details> accordion — one panel per
					// language — so 20 potential inputs (5 tabs x 4 langs) stay
					// compact and scannable. Blank fields fall back to the built-in
					// translation at render time.
					$step_labels_active_langs = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
					$step_labels_active_langs = array_values( array_intersect(
						$step_labels_active_langs,
						\Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES
					) );
					if ( empty( $step_labels_active_langs ) ) {
						$step_labels_active_langs = \Pay4All\Form\Admin\Settings\Schema::default_languages();
					}
					$step_labels_lang_names = [
						'fr' => __( 'French',  'pay4all-form' ),
						'de' => __( 'German',  'pay4all-form' ),
						'it' => __( 'Italian', 'pay4all-form' ),
						'en' => __( 'English', 'pay4all-form' ),
					];
					$step_labels_wp_map = [ 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'en' => 'en_US' ];
					$step_labels_saved  = Form::step_labels( $post->ID );

					// Tab metadata : key -> label shown in the admin UI. Kept in
					// display order (matches the frontend step sequence).
					$step_labels_tabs = [
						'products' => __( 'Products',        'pay4all-form' ),
						'customer' => __( 'Contact details', 'pay4all-form' ),
						'delivery' => __( 'Delivery',        'pay4all-form' ),
						'payment'  => __( 'Payment',         'pay4all-form' ),
						'summary'  => __( 'Confirmation',    'pay4all-form' ),
					];

					// Build the placeholder matrix : for each language x tab, run
					// the translation lookup under that locale so the merchant sees
					// the default word he would be overriding (e.g. "Produits" for
					// FR, "Livraison" for FR, "Lieferung" for DE...), regardless
					// of the WP admin's own locale.
					$step_labels_ph = [];
					$defaults_source = [
						'products' => 'Products',
						'customer' => 'Contact details',
						'delivery' => 'Delivery',
						'payment'  => 'Payment',
						'summary'  => 'Confirmation',
					];
					foreach ( $step_labels_active_langs as $lc ) {
						$wp_loc  = $step_labels_wp_map[ $lc ] ?? '';
						$switched = ( $wp_loc !== '' && $wp_loc !== 'en_US' && function_exists( 'switch_to_locale' ) )
							? switch_to_locale( $wp_loc ) : false;
						foreach ( $defaults_source as $tab_key => $src ) {
							// translators : default label of a step-bar tab used as a
							// placeholder in the form editor. Do not add punctuation.
							$step_labels_ph[ $lc ][ $tab_key ] = __( $src, 'pay4all-form' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText,WordPress.WP.I18n.LowLevelTranslationFunction
						}
						if ( $switched && function_exists( 'restore_previous_locale' ) ) {
							restore_previous_locale();
						}
					}

					// Primary language is opened by default in the accordion so
					// the merchant sees the fields he'll fill in most often
					// without an extra click.
					$primary_lang = \Pay4All\Form\Domain\Language::primary();
					?>
					<div class="p4all-step-labels-wrap" style="margin-top:10px;<?php echo $d['show_step_nav'] === '0' ? 'display:none;' : ''; ?>">
						<p class="description" style="margin:6px 0 8px;">
							<?php esc_html_e( 'Rename each tab per language. Leave a field blank to keep the default label.', 'pay4all-form' ); ?>
						</p>
						<?php foreach ( $step_labels_active_langs as $code ) :
							$lbl_lang = $step_labels_lang_names[ $code ] ?? strtoupper( $code );
							$is_open  = ( $code === $primary_lang );
							$saved_l  = isset( $step_labels_saved ) && is_array( $step_labels_saved ) ? $step_labels_saved : [];
							// Count how many fields the merchant already filled for this
							// language, shown in the accordion header so the summary
							// state is meaningful when the panel is collapsed.
							$filled = 0;
							foreach ( $step_labels_tabs as $tk => $_lbl ) {
								if ( ! empty( $saved_l[ $tk ][ $code ] ) ) { $filled++; }
							}
							?>
							<details class="p4all-step-labels-accordion" <?php echo $is_open ? 'open' : ''; ?>
							         style="margin:6px 0;border:1px solid #dcdcde;border-radius:4px;background:#fff;">
								<summary style="cursor:pointer;padding:8px 12px;font-weight:600;color:#1d2327;background:#f6f7f7;border-radius:4px;">
									<?php echo esc_html( $lbl_lang ); ?>
									<small style="color:#646970;font-weight:400;margin-left:6px;">(<?php echo esc_html( $code ); ?>)</small>
									<?php if ( $filled > 0 ) : ?>
										<span style="margin-left:8px;display:inline-block;background:#2271b1;color:#fff;font-size:11px;font-weight:600;padding:1px 8px;border-radius:10px;vertical-align:middle;">
											<?php
											/* translators: %1$d = number of renamed tabs, %2$d = total tabs (5). */
											echo esc_html( sprintf( __( '%1$d / %2$d renamed', 'pay4all-form' ), $filled, count( $step_labels_tabs ) ) );
											?>
										</span>
									<?php endif; ?>
								</summary>
								<div style="padding:10px 14px;">
									<?php foreach ( $step_labels_tabs as $tab_key => $tab_lbl ) :
										$saved_v = (string) ( $saved_l[ $tab_key ][ $code ] ?? '' );
										$ph      = $step_labels_ph[ $code ][ $tab_key ] ?? '';
										?>
										<div style="display:flex;align-items:center;gap:10px;margin:4px 0;">
											<label for="p4all_step_label_<?php echo esc_attr( $tab_key . '_' . $code ); ?>"
											       style="min-width:130px;color:#50575e;font-weight:500;">
												<?php echo esc_html( $tab_lbl ); ?>
											</label>
											<input type="text"
											       id="p4all_step_label_<?php echo esc_attr( $tab_key . '_' . $code ); ?>"
											       name="p4all_form_step_labels[<?php echo esc_attr( $tab_key ); ?>][<?php echo esc_attr( $code ); ?>]"
											       value="<?php echo esc_attr( $saved_v ); ?>"
											       placeholder="<?php echo esc_attr( $ph ); ?>"
											       style="flex:1;max-width:280px;">
										</div>
									<?php endforeach; ?>
								</div>
							</details>
						<?php endforeach; ?>
					</div>
					<?php
					// Toggle the whole accordion block based on the "Step bar"
					// checkbox above. Sent through the central admin JS handle
					// so wp.org doesn't flag a raw inline <script> tag (§7).
					wp_add_inline_script( \Pay4All\Form\Admin\Assets::HANDLE_JS, <<<'JS'
					(function () {
						var cb = document.getElementById('p4all_form_display_show_step_nav');
						var wrap = document.querySelector('.p4all-step-labels-wrap');
						if (!cb || !wrap) { return; }
						cb.addEventListener('change', function () {
							wrap.style.display = cb.checked ? '' : 'none';
						});
					})();
					JS );
					?>
				</td>
			</tr>
			<?php
			// The product-filter widget (categories + brands + sort) is a Pro
			// feature. When Pro is missing we still show the row so the merchant
			// knows the feature exists, but the checkboxes carry `disabled` and
			// a PRO pill. The value stays whatever was previously saved so a
			// downgrade doesn't visibly flip the state.
			// Strict check : the filter widget ships in pay4all-pro only. The
			// loose Pro::is_active() would say "true" on sites running sibling
			// PRO plugins (e.g. pay4all-for-twint) that share the
			// P4ALL_PRO_VERSION define, leaving the checkboxes wrongly enabled.
			$p4a_pro_active = Pro::is_pay4all_pro_installed();
			$p4a_disabled   = $p4a_pro_active ? '' : ' disabled';
			$p4a_pro_pill   = '<span style="display:inline-block;background:#ffba00;color:#1d2327;font-weight:700;font-size:10px;padding:1px 6px;border-radius:8px;margin-left:6px;text-transform:uppercase;letter-spacing:.02em;vertical-align:middle;">PRO</span>';
			?>
			<tr>
				<th>
					<?php esc_html_e( 'Product filters', 'pay4all-form' ); ?>
					<?php if ( ! $p4a_pro_active ) { echo $p4a_pro_pill; /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal marketing pill, no user input. */ } ?>
				</th>
				<td<?php echo $p4a_pro_active ? '' : ' style="opacity:.55;"'; ?>>
					<label>
						<input type="checkbox" name="p4all_form_display[show_filters]" value="1" <?php checked( $d['show_filters'], '1' ); ?> class="p4all-toggle-filters"<?php
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $p4a_disabled is a literal " disabled" or '', not user input.
							echo $p4a_disabled; ?>>
						<?php esc_html_e( 'Show, below the step bar, a filter bar letting the customer narrow products by category / subcategory, brand / sub-brand, and sort by ascending or descending price.', 'pay4all-form' ); ?>
					</label>
					<?php // display:block, not inline-block : the option belongs on
					// its own line under the parent « Show filters » checkbox
					// rather than running on after its label. ?>
					<label class="p4all-filter-counts-row" style="margin-top:6px;<?php echo $d['show_filters'] === '1' ? 'display:block;' : 'display:none;'; ?>">
						<input type="checkbox" name="p4all_form_display[show_filter_counts]" value="1" <?php checked( $d['show_filter_counts'], '1' ); ?><?php
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $p4a_disabled is a literal " disabled" or '', not user input.
							echo $p4a_disabled; ?>>
						<?php esc_html_e( 'Show the number of products per category / brand next to each filter option.', 'pay4all-form' ); ?>
					</label>
					<?php // How several values of the SAME taxonomy combine. Different
					// taxonomies always AND together, whatever is picked here. ?>
					<label class="p4all-filter-logic-row" style="margin-top:6px;<?php echo $d['show_filters'] === '1' ? 'display:block;' : 'display:none;'; ?>">
						<?php esc_html_e( 'When several options are selected:', 'pay4all-form' ); ?>
						<select name="p4all_form_display[filter_logic]" style="margin-left:6px;"<?php
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $p4a_disabled is a literal " disabled" or '', not user input.
							echo $p4a_disabled; ?>>
							<option value="or" <?php selected( ( $d['filter_logic'] ?? 'or' ), 'or' ); ?>>
								<?php esc_html_e( 'OR - show a product matching any of them', 'pay4all-form' ); ?>
							</option>
							<option value="and" <?php selected( ( $d['filter_logic'] ?? 'or' ), 'and' ); ?>>
								<?php esc_html_e( 'AND - show a product only if it matches all of them', 'pay4all-form' ); ?>
							</option>
						</select>
						<span class="description" style="display:block;margin-top:4px;">
							<?php esc_html_e( 'Applies inside one filter (two categories, for instance). A category and a brand are always combined with AND.', 'pay4all-form' ); ?>
						</span>
					</label>
					<?php if ( ! $p4a_pro_active ) : ?>
						<p class="description" style="margin-top:8px;opacity:1;">
							<?php
							echo wp_kses(
								sprintf(
									/* translators: %s = link to the Passer à la PRO page (contains anchor tag) */
									__( 'This filter widget is part of %s.', 'pay4all-form' ),
									'<a href="' . esc_url( admin_url( 'admin.php?page=' . \Pay4All\Form\Admin\Menu::SLUG_GO_PRO ) ) . '">Pay4All Shop Pro</a>'
								),
								[ 'a' => [ 'href' => [] ] ]
							);
							?>
						</p>
					<?php endif; ?>
					<?php
					// Toggle the "show counts" row visibility based on the parent
					// "show filter" checkbox — no point exposing a count option
					// when the filter widget itself is disabled. Sent through
					// wp_add_inline_script() against the central admin JS handle.
					wp_add_inline_script( \Pay4All\Form\Admin\Assets::HANDLE_JS, <<<'JS'
					(function () {
						var cb = document.querySelector('.p4all-toggle-filters');
						if (!cb) { return; }
						var rows = document.querySelectorAll('.p4all-filter-counts-row, .p4all-filter-logic-row');
						if (!rows.length) { return; }
						cb.addEventListener('change', function () {
							Array.prototype.forEach.call(rows, function (row) {
								row.style.display = cb.checked ? 'block' : 'none';
							});
						});
					})();
JS );
					?>
				</td>
			</tr>
		</table>
		<input type="hidden" name="p4all_form_display_submitted" value="1">
		<?php
	}

	/**
	 * Renders a « Mettre à jour » submit button below every metabox on the
	 * form editor screen. Hooked on `edit_form_advanced`, which fires inside
	 * the main post editor <form> AFTER all normal-column metaboxes have
	 * been rendered — so the button sits outside any metabox card, framed
	 * by the page rather than by the « Affichage des produits » section.
	 * Clicking it triggers the standard WordPress post-save flow.
	 */
	public static function render_bottom_save_button( \WP_Post $post ) : void {
		if ( $post->post_type !== PostTypes::FORM ) { return; }
		// Match the label WordPress core uses in the publish metabox : « Publier »
		// while the form isn't published yet (auto-draft / draft / pending /
		// future), « Mettre à jour » once it's live.
		$is_new = in_array( $post->post_status, [ 'auto-draft', 'draft', 'pending', 'future' ], true );
		// type="button" (not "submit") + delegating the click to WordPress's own
		// #publish button so the standard save pipeline runs : it clears the
		// « changed » flag that would otherwise trigger the browser's
		// « Les modifications que vous avez apportées ne seront peut-être pas
		// enregistrées » warning, handles autosave-locking and produces the
		// post-save redirect / notice.
		?>
		<p class="p4all-form-bottom-save" style="margin:16px 0 24px;text-align:right;">
			<button type="button" class="button button-primary button-large p4all-form-bottom-save-btn">
				<?php echo $is_new
					? esc_html__( 'Publish', 'pay4all-form' )
					: esc_html__( 'Update', 'pay4all-form' ); ?>
			</button>
		</p>
		<?php
	}

	public static function render_payments( \WP_Post $post ) : void {
		$selected = Form::payment_methods( $post->ID );
		// `apply_filters` returns every method registered by Form + Pro at the
		// current state of the install. If Pro is missing, only manual methods
		// are exposed; if the licence is inactive, twint_auto won't appear.
		$available = apply_filters( 'p4all_available_payment_methods', [], (int) $post->ID );

		// Distinguish "never saved" (default = check everything for back-compat)
		// from "saved, possibly empty" (respect the explicit selection — that's
		// what fixes the bug where unchecking everything was ignored on reload).
		$has_saved = Form::has_payment_methods_set( $post->ID );

		// Per merchant decision: payment methods are now managed per delivery
		// method (Modes de paiement acceptés section on each delivery post).
		// This metabox is only useful when the form has NO delivery selected
		// — that's the "aucun mode de livraison" fallback path. Otherwise
		// show a notice pointing to the delivery edit screen.
		$delivery_ids = Form::delivery_ids( $post->ID );
		if ( ! empty( $delivery_ids ) ) :
			?>
			<p class="description">
				<?php esc_html_e( 'Payment methods offered to the customer are now defined per delivery method.', 'pay4all-form' ); ?>
				<br>
				<?php
				printf(
					/* translators: %s = link to the deliveries admin list */
					esc_html__( 'Edit each delivery method to check the accepted payments (section "Accepted payment methods"). %s', 'pay4all-form' ),
					'<a href="' . esc_url( admin_url( 'edit.php?post_type=' . PostTypes::DELIVERY ) ) . '">' . esc_html__( 'Open the deliveries list →', 'pay4all-form' ) . '</a>'
				);
				?>
			</p>
			<?php
			return;
		endif;
		?>
		<p class="description"><?php esc_html_e( 'If no delivery method is selected, choose the payment methods.', 'pay4all-form' ); ?></p>

		<?php if ( empty( $available ) ) : ?>
			<p><em><?php esc_html_e( 'No payment method is currently active. Activate at least one in Settings > Payments.', 'pay4all-form' ); ?></em></p>
		<?php else :
			// Ordering: saved selection first (in its saved order), then any
			// newly-available method not yet picked.
			$ordered_keys = [];
			foreach ( $selected as $k ) {
				if ( isset( $available[ $k ] ) ) { $ordered_keys[] = $k; }
			}
			foreach ( array_keys( $available ) as $k ) {
				if ( ! in_array( $k, $ordered_keys, true ) ) { $ordered_keys[] = $k; }
			}
			?>
			<ul class="p4all-drag-list" id="p4all-form-payments-list"
			    data-lock-hint="<?php esc_attr_e( 'Stripe is required (subscription in the form).', 'pay4all-form' ); ?>">
				<?php foreach ( $ordered_keys as $key ) :
					$meta    = $available[ $key ];
					$checked = $has_saved ? in_array( $key, $selected, true ) : true; ?>
					<li class="p4all-drag-row" draggable="true">
						<span class="p4all-handle" title="<?php esc_attr_e( 'Drag to reorder', 'pay4all-form' ); ?>">☰</span>
						<label>
							<input type="checkbox" name="p4all_form_payments[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $checked ); ?>>
							<strong><?php echo esc_html( (string) ( $meta['admin_label'] ?? $meta['label'] ?? $key ) ); ?></strong>
							<?php if ( ! empty( $meta[ 'description' ] ) ) : ?>
								<br><small style="color:#665665;margin-left:24px;display:inline-block;"><?php echo esc_html( (string) $meta[ 'description' ] ); ?></small>
							<?php endif; ?>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
			<input type="hidden" name="p4all_form_payments_submitted" value="1">
		<?php endif; ?>
		<?php
	}

	public static function save( int $post_id, \WP_Post $post ) : void {
		if ( ! isset( $_POST['_p4all_form_nonce'] ) ) { return; }
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_p4all_form_nonce'] ) ), self::NONCE ) ) { return; }
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
		if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }
		if ( $post->post_type !== PostTypes::FORM ) { return; }

		// Fields JSON — sanitized field-by-field by Form::save_fields() via
		// ensure_field_shape(), so we keep the raw JSON intact at this step
		// (sanitize_text_field would corrupt it).
		if ( isset( $_POST['p4all_form_fields'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed as JSON and sanitized in Form::save_fields().
			$raw = wp_unslash( (string) $_POST['p4all_form_fields'] );
			$arr = json_decode( $raw, true );
			if ( is_array( $arr ) ) {
				Form::save_fields( $post_id, $arr );
			}
		}

		// Products + optional section headings. The hidden flag guards against
		// Quick Edit / REST writes wiping the saved layout when the metabox
		// isn't rendered.
		if ( isset( $_POST['p4all_form_layout_submitted'] ) ) {
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- shape walked + each leaf sanitized below.
			$raw_layout   = isset( $_POST['p4all_form_layout'] )   && is_array( $_POST['p4all_form_layout'] )
				? wp_unslash( $_POST['p4all_form_layout'] )
				: [];
			$raw_headings = isset( $_POST['p4all_form_headings'] ) && is_array( $_POST['p4all_form_headings'] )
				? wp_unslash( $_POST['p4all_form_headings'] )
				: [];
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

			$layout = [];
			foreach ( $raw_layout as $row ) {
				if ( ! is_array( $row ) ) { continue; }
				if ( isset( $row['product_id'] ) ) {
					$pid = absint( $row['product_id'] );
					if ( $pid > 0 ) {
						$layout[] = [ 'type' => 'product', 'id' => $pid ];
					}
				} elseif ( isset( $row['heading_id'] ) ) {
					$hid    = sanitize_key( (string) $row['heading_id'] );
					$titles = ( $hid !== '' && isset( $raw_headings[ $hid ] ) && is_array( $raw_headings[ $hid ] ) )
						? $raw_headings[ $hid ]
						: [];
					// Form::ensure_layout_shape() will drop empty-title headings
					// and re-sanitise the rest, so we just hand the bag over raw.
					$layout[] = [ 'type' => 'heading', 'id' => $hid, 'titles' => $titles ];
				}
			}
			Form::save_product_layout( $post_id, $layout );
		}

		// Deliveries. Only persist when the metabox was actually rendered, so
		// Quick Edit / REST updates don't wipe the saved selection.
		if ( isset( $_POST['p4all_form_deliveries_submitted'] ) ) {
			$deliveries = isset( $_POST['p4all_form_deliveries'] ) && is_array( $_POST['p4all_form_deliveries'] )
				? array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['p4all_form_deliveries'] ) ) ) ) )
				: [];
			update_post_meta( $post_id, Form::META_DELIVERY, $deliveries );
		}

		// Display overrides. Same submitted-flag guard so Quick Edit doesn't wipe.
		if ( isset( $_POST['p4all_form_display_submitted'] ) ) {
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each key is whitelisted + sanitized below.
			$raw = ( isset( $_POST['p4all_form_display'] ) && is_array( $_POST['p4all_form_display'] ) )
				? wp_unslash( $_POST['p4all_form_display'] )
				: [];
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$clean = [
				// Empty / invalid values fall back to "list" now that the
				// "Default" picker option has been removed - keeps every
				// newly saved form on a concrete layout key rather than
				// relying on the global-default indirection.
				'layout'            => isset( $raw['layout'] )            && in_array( $raw['layout'],            [ 'grid', 'list' ], true ) ? (string) $raw['layout']            : 'list',
				'show_photos'       => isset( $raw['show_photos'] )       && in_array( (string) $raw['show_photos'],       [ '0', '1' ], true ) ? (string) $raw['show_photos']       : '',
				'show_descriptions' => isset( $raw['show_descriptions'] ) && in_array( (string) $raw['show_descriptions'], [ '0', '1' ], true ) ? (string) $raw['show_descriptions'] : '',
				// Unchecked HTML checkboxes are absent from $_POST, so the missing
				// key explicitly means "0" (hidden), and any value present means "1".
				'show_step_nav'     => isset( $raw['show_step_nav'] ) ? '1' : '0',
				'show_filters'      => isset( $raw['show_filters'] ) ? '1' : '0',
				'show_filter_counts'=> isset( $raw['show_filter_counts'] ) ? '1' : '0',
				// Combination of several values picked inside the same
				// taxonomy : union ('or', the historical behaviour) or
				// intersection ('and').
				'filter_logic'      => isset( $raw['filter_logic'] ) && (string) $raw['filter_logic'] === 'and' ? 'and' : 'or',
				// Heading level of the product titles : '' = « Par défaut »
				// (h4 + the plugin's styling), h1-h6 = that tag bare, styled
				// by the theme.
				'title_tag'         => isset( $raw['title_tag'] ) && in_array( (string) $raw['title_tag'], Form::TITLE_TAGS, true ) ? (string) $raw['title_tag'] : '',
				// Photo size picker. Whitelist enum + clamp the custom pixel
				// value between 20 and 1000 so a merchant typo can't visually
				// break the layout for their customers.
				'photo_size'        => isset( $raw['photo_size'] ) && in_array( (string) $raw['photo_size'], [ 'small', 'medium', 'large', 'custom' ], true ) ? (string) $raw['photo_size'] : '',
				'photo_size_custom_px' => isset( $raw['photo_size_custom_px'] ) ? max( 0, min( 1000, (int) $raw['photo_size_custom_px'] ) ) : 0,
				// Grid column count : 1-4 (default 2). Only meaningful when
				// layout = 'grid' ; the render layer ignores it in list mode.
				// Mobile viewports always drop to 1 column via CSS media query
				// regardless of the merchant pick.
				'grid_columns'      => isset( $raw['grid_columns'] ) && in_array( (int) $raw['grid_columns'], [ 1, 2, 3, 4 ], true ) ? (int) $raw['grid_columns'] : 2,
			];
			// Server-side guard : without pay4all-pro the two filter checkboxes
			// render `disabled` above, but a savvy user could still POST them
			// via DevTools. We preserve the previously-saved value instead of
			// silently flipping to 0, matching the "downgrade shouldn't visibly
			// change state" contract advertised on the UI.
			if ( ! Pro::is_pay4all_pro_installed() ) {
				$existing = (array) get_post_meta( $post_id, Form::META_DISPLAY, true );
				$clean['show_filters']       = isset( $existing['show_filters'] )       ? (string) $existing['show_filters']       : '0';
				$clean['show_filter_counts'] = isset( $existing['show_filter_counts'] ) ? (string) $existing['show_filter_counts'] : '0';
				// Same reasoning : the picker renders disabled without Pro, and
				// a disabled field posts nothing, which would silently reset a
				// merchant's « et » back to « ou » on every save.
				$clean['filter_logic']       = isset( $existing['filter_logic'] )       ? (string) $existing['filter_logic']       : 'or';
			}
			update_post_meta( $post_id, Form::META_DISPLAY, $clean );

			// Per-language overrides for every step-bar tab. Walks the tab
			// whitelist so a rogue POST cannot stash arbitrary keys. Empty
			// leaves are stripped ; if nothing is left after the walk we
			// delete the meta entirely so the frontend falls back to the
			// built-in translations everywhere.
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each leaf is sanitised via sanitize_text_field() below.
			$raw_step_labels = ( isset( $_POST['p4all_form_step_labels'] ) && is_array( $_POST['p4all_form_step_labels'] ) )
				? wp_unslash( $_POST['p4all_form_step_labels'] )
				: [];
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$active_langs_labels = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
			$active_langs_labels = array_values( array_intersect(
				$active_langs_labels,
				\Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES
			) );
			if ( empty( $active_langs_labels ) ) {
				$active_langs_labels = \Pay4All\Form\Admin\Settings\Schema::default_languages();
			}
			$clean_step_labels = [];
			foreach ( Form::STEP_LABEL_KEYS as $tab_key ) {
				$raw_tab = ( isset( $raw_step_labels[ $tab_key ] ) && is_array( $raw_step_labels[ $tab_key ] ) )
					? $raw_step_labels[ $tab_key ]
					: [];
				$clean_tab = [];
				foreach ( $active_langs_labels as $code ) {
					$v = isset( $raw_tab[ $code ] ) ? sanitize_text_field( (string) $raw_tab[ $code ] ) : '';
					if ( $v !== '' ) { $clean_tab[ $code ] = $v; }
				}
				if ( ! empty( $clean_tab ) ) { $clean_step_labels[ $tab_key ] = $clean_tab; }
			}
			if ( ! empty( $clean_step_labels ) ) {
				update_post_meta( $post_id, Form::META_STEP_LABELS, $clean_step_labels );
			} else {
				delete_post_meta( $post_id, Form::META_STEP_LABELS );
			}
		}

		// Minimum-order (amount + per-language messages). Same submitted-
		// flag guard so Quick Edit / REST writes don't wipe the saved values.
		if ( isset( $_POST['p4all_form_min_order_submitted'] ) ) {
			// Amount : accept "12,50" / "12.50" / "12", clamp to 0. Sanitised
			// via sanitize_text_field before the numeric parse.
			$raw_amount = isset( $_POST['p4all_form_min_order_amount'] )
				? sanitize_text_field( wp_unslash( (string) $_POST['p4all_form_min_order_amount'] ) )
				: '';
			$normalised = str_replace( ',', '.', trim( $raw_amount ) );
			$amount     = is_numeric( $normalised ) ? max( 0.0, round( (float) $normalised, 2 ) ) : 0.0;
			update_post_meta( $post_id, Form::META_MIN_ORDER_AMOUNT, $amount );

			// Messages — per-language, filtered by the currently active
			// languages so we don't persist ghost keys from disabled locales.
			// Each leaf is sanitised via sanitize_text_field() a few lines below.
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see per-leaf sanitize_text_field() below.
			$raw_msgs = ( isset( $_POST['p4all_form_min_order_messages'] ) && is_array( $_POST['p4all_form_min_order_messages'] ) )
				? wp_unslash( $_POST['p4all_form_min_order_messages'] )
				: [];
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$active_langs = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
			$active_langs = array_values( array_intersect(
				$active_langs,
				\Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES
			) );
			if ( empty( $active_langs ) ) {
				$active_langs = \Pay4All\Form\Admin\Settings\Schema::default_languages();
			}
			$clean_msgs = [];
			foreach ( $active_langs as $code ) {
				$v = isset( $raw_msgs[ $code ] ) ? sanitize_text_field( (string) $raw_msgs[ $code ] ) : '';
				if ( $v !== '' ) { $clean_msgs[ $code ] = $v; }
			}
			update_post_meta( $post_id, Form::META_MIN_ORDER_MESSAGES, $clean_msgs );
		}

		// Payments. Only persist if the form was actually shown (otherwise we'd
		// nuke the saved selection every time someone uses Quick Edit).
		if ( isset( $_POST['p4all_form_payments_submitted'] ) ) {
			$payments = isset( $_POST['p4all_form_payments'] ) && is_array( $_POST['p4all_form_payments'] )
				? array_values( array_unique( array_filter( array_map( 'sanitize_key', wp_unslash( $_POST['p4all_form_payments'] ) ) ) ) )
				: [];
			update_post_meta( $post_id, Form::META_PAYMENTS, $payments );
		}
	}

	public static function columns( array $cols ) : array {
		$new = [];
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( $k === 'title' ) {
				$new['p4all_shortcode']         = __( 'Shortcode', 'pay4all-form' );
				$new['p4all_products']          = __( 'Products', 'pay4all-form' );
				$new['p4all_orders_new']        = __( 'New orders', 'pay4all-form' );
				$new['p4all_orders_processing'] = __( 'Orders in progress', 'pay4all-form' );
				$new['p4all_orders_completed']  = __( 'Completed orders', 'pay4all-form' );
			}
		}
		return $new;
	}

	public static function render_column( string $col, int $post_id ) : void {
		switch ( $col ) {
			case 'p4all_shortcode':
				$code        = Form::shortcode( $post_id );
				$preview_url = \Pay4All\Form\Frontend\FormPreview::url( $post_id );
				echo '<div class="p4all-shortcode-cell">'
				   . '<div class="p4all-shortcode-input-wrap">'
				   . '<input type="text" readonly class="p4all-shortcode-input" value="' . esc_attr( $code ) . '"'
				   . ' aria-label="' . esc_attr__( 'Cliquez pour copier le shortcode', 'pay4all-form' ) . '">'
				   . '<span class="p4all-shortcode-copied" style="display:none;" aria-hidden="true">✓ ' . esc_html__( 'Copied!', 'pay4all-form' ) . '</span>'
				   . '</div>'
				   . '<div class="p4all-shortcode-actions" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">'
				   . '<a href="' . esc_url( $preview_url ) . '" class="button" target="_blank" rel="noopener" style="vertical-align:middle;">'
				   . esc_html__( 'Preview', 'pay4all-form' )
				   . '</a>'
				   . '</div>'
				   . '</div>';
				break;
			case 'p4all_products':
				echo (int) count( Form::product_ids( $post_id ) );
				break;
			case 'p4all_orders_new':
				self::render_orders_count_column(
					$post_id,
					[ \Pay4All\Form\Admin\Orders\Statuses::NEW_ORDER ]
				);
				break;
			case 'p4all_orders_processing':
				// "In progress" bucket = every status that's neither the
				// initial "New" nor the terminal "Completed" / "Cancelled" -
				// currently Processing, Awaiting pickup and Shipped.
				self::render_orders_count_column(
					$post_id,
					[
						\Pay4All\Form\Admin\Orders\Statuses::PROCESS,
						\Pay4All\Form\Admin\Orders\Statuses::PICKUP,
						\Pay4All\Form\Admin\Orders\Statuses::SHIPPED,
					]
				);
				break;
			case 'p4all_orders_completed':
				self::render_orders_count_column(
					$post_id,
					[ \Pay4All\Form\Admin\Orders\Statuses::DONE ]
				);
				break;
		}
	}

	/**
	 * Renders one cell with the number of orders that belong to $post_id
	 * (via meta `_p4all_form_id`) AND whose post_status is in the
	 * $statuses whitelist. The number is a link to the filtered orders
	 * list. Zero renders as a plain "0" - no link, keeps the row calm.
	 *
	 * @param int      $post_id  Form ID.
	 * @param string[] $statuses List of order post statuses to include.
	 */
	private static function render_orders_count_column( int $post_id, array $statuses ) : void {
		$q = new \WP_Query( [
			'post_type'      => PostTypes::ORDER,
			'post_status'    => $statuses,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin list column, one query per row.
			'meta_key'       => '_p4all_form_id',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- admin list column.
			'meta_value'     => $post_id,
			'posts_per_page' => 1,
			'fields'         => 'ids',
		] );
		$total = (int) $q->found_posts;
		if ( $total <= 0 ) {
			echo '0';
			return;
		}
		$args = [
			'post_type'         => PostTypes::ORDER,
			'p4all_form_filter' => $post_id,
		];
		// Multiple statuses -> use post_status[]=A&post_status[]=B so
		// WordPress' list-table filter accepts every bucket entry.
		if ( count( $statuses ) === 1 ) {
			$args['post_status'] = $statuses[0];
		} else {
			$args['post_status'] = implode( ',', $statuses );
		}
		$url = add_query_arg( $args, admin_url( 'edit.php' ) );
		printf( '<a href="%s">%d</a>', esc_url( $url ), (int) $total );
	}

	/**
	 * @return array<string,array{label:string,supports:array<string,bool>}>
	 */
	private static function field_types() : array {
		return [
			'text'           => [ 'label' => __( 'Short text', 'pay4all-form' ),     'supports' => [ 'label' => true, 'placeholder' => true, 'help' => true, 'required' => true ] ],
			'textarea'       => [ 'label' => __( 'Long text', 'pay4all-form' ),      'supports' => [ 'label' => true, 'placeholder' => true, 'help' => true, 'required' => true ] ],
			'email'          => [ 'label' => __( 'Email', 'pay4all-form' ),          'supports' => [ 'label' => true, 'placeholder' => true, 'help' => true, 'required' => true ] ],
			'tel'            => [ 'label' => __( 'Phone', 'pay4all-form' ),       'supports' => [ 'label' => true, 'placeholder' => true, 'help' => true, 'required' => true ] ],
			'number'         => [ 'label' => __( 'Number', 'pay4all-form' ),          'supports' => [ 'label' => true, 'placeholder' => true, 'help' => true, 'required' => true ] ],
			// NPA / code postal — text input marked with data-purpose="npa"
			// so front-end code (delivery slot booking, NPA allow-list) can
			// discover the field by role instead of by hard-coded key name.
			'npa'            => [ 'label' => __( 'Postal code / ZIP', 'pay4all-form' ), 'supports' => [ 'label' => true, 'placeholder' => true, 'help' => true, 'required' => true ] ],
			'date'           => [ 'label' => __( 'Date', 'pay4all-form' ),            'supports' => [ 'label' => true, 'help' => true, 'required' => true ] ],
			'select'         => [ 'label' => __( 'Dropdown list', 'pay4all-form' ),'supports' => [ 'label' => true, 'help' => true, 'required' => true, 'options' => true ] ],
			// Country picker : options are provided by
			// Schema::commerce_countries() at render time, not by the
			// merchant, so no `options` support (nothing to edit).
			'country'        => [ 'label' => __( 'Country picker', 'pay4all-form' ), 'supports' => [ 'label' => true, 'help' => true, 'required' => true ] ],
			'radio'          => [ 'label' => __( 'Radio buttons', 'pay4all-form' ),   'supports' => [ 'label' => true, 'help' => true, 'required' => true, 'options' => true ] ],
			'checkbox'       => [ 'label' => __( 'Single checkbox', 'pay4all-form' ),     'supports' => [ 'label' => true, 'help' => true, 'required' => true ] ],
			'checkbox_group' => [ 'label' => __( 'Multiple checkboxes', 'pay4all-form' ), 'supports' => [ 'label' => true, 'help' => true, 'required' => true, 'options' => true ] ],
			'hidden'         => [ 'label' => __( 'Hidden field', 'pay4all-form' ),     'supports' => [ 'label' => true ] ],
			'paragraph'      => [ 'label' => __( 'HTML block', 'pay4all-form' ),       'supports' => [ 'label' => true, 'html' => true ] ],
			'divider'        => [ 'label' => __( 'Divider', 'pay4all-form' ),      'supports' => [ 'label' => true ] ],
		];
	}
}
