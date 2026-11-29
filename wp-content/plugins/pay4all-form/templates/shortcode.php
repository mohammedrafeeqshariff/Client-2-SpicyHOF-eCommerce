<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template file included from a method (Shortcode::render). Variables are scoped to the rendering call, not true globals.

use Pay4All\Form\Domain\Product;
use Pay4All\Form\Domain\DeliveryMethod;
use Pay4All\Form\Services\Currency;
use Pay4All\Form\Frontend\Shortcode;
use Pay4All\Form\Admin\Settings\Schema;
use Pay4All\Form\Domain\Form;

/** @var int       $form_id */
/** @var \WP_Post  $post */
/** @var string    $layout */
/** @var array     $fields */
/** @var \WP_Post[] $products */
/** @var \WP_Post[] $deliveries */
/** @var array     $methods */

// Per-form threshold — configured on the form editor screen (see
// `Admin\Forms\Builder::render_min_order`). Legacy global fallback kicks
// in when the form has never saved its own value.
$_min_amount = (float) Form::min_order_amount( $form_id );
$js_data = [
	'form_id'           => $form_id,
	'nonce'             => wp_create_nonce( 'p4all_form_submit_' . $form_id ),
	'products'          => Shortcode::form_data_for_js( $products ),
	'deliveries'        => Shortcode::delivery_data_for_js( $deliveries ),
	// Minimum-order threshold (in currency units) + localised error message
	// pre-formatted with the amount. When the threshold is 0 the front-end
	// JS skips the check entirely — no error box is ever shown.
	'min_order_amount'  => $_min_amount,
	'min_order_message' => $_min_amount > 0 ? Schema::min_order_message_text( $_min_amount, null, $form_id ) : '',
	// Promo-code feature switch. True when at least one enabled promo
	// applies to this form ; the JS then binds the Apply / Remove
	// buttons rendered in the summary step. False = zero-cost feature
	// for merchants who don't use codes (the input is still in the DOM
	// but hidden by inline style — kept in the template so switching a
	// code on doesn't need a re-render, only a data refresh).
	'has_promo'         => \Pay4All\Form\Domain\PromoCode::has_active_promo_for_form( $form_id ),
	// Same action key referenced by Frontend\PromoAjax::ACTION - the
	// admin-ajax URL itself lives at window.ajaxurl (WP core injects
	// it on every admin page ; on the public front we ship it via
	// wp_localize_script from Frontend\Assets).
	'promo_action'      => \Pay4All\Form\Frontend\PromoAjax::ACTION,
];
// Integration point : companion plugins (pay4all-age…) can enrich the
// data-config bundle carried by <form data-config="…">, e.g. to inject
// a KYC session token and product-id list read by their own JS module.
/** @noinspection PhpUnusedParameterInspection */
$js_data = apply_filters( 'p4all_form_js_data', $js_data, $form_id, $products );
// Per-form overrides take precedence; empty string falls back to the global
// Réglages › Affichage value.
$display       = isset( $display ) && is_array( $display ) ? $display : [ 'show_photos' => '', 'show_descriptions' => '', 'show_step_nav' => '1' ];
$show_photos   = $display['show_photos']       !== '' ? (bool) $display['show_photos']       : (bool) Schema::get( 'show_photos',       1 );
$show_desc     = $display['show_descriptions'] !== '' ? (bool) $display['show_descriptions'] : (bool) Schema::get( 'show_descriptions', 1 );
$show_step_nav = ! isset( $display['show_step_nav'] ) || (string) $display['show_step_nav'] !== '0';
// Heading level for product titles, re-whitelisted here : display_settings()
// already clamps it, this second pass means the value printed as a tag name
// can never be anything but h1-h6 even if the meta were tampered with.
//
// Empty = « Par défaut » : h4 keeping the plugin's .p4all-product-title
// styling. A merchant pick renders that tag BARE, so the theme's own rules
// for that heading level apply — which is the whole point of the option.
$p4all_title_pick  = isset( $display['title_tag'] ) && in_array( (string) $display['title_tag'], \Pay4All\Form\Domain\Form::TITLE_TAGS, true )
	? (string) $display['title_tag']
	: '';
$p4all_title_tag   = $p4all_title_pick !== '' ? $p4all_title_pick : 'h4';
$p4all_title_class = $p4all_title_pick !== '' ? '' : ' class="p4all-product-title"';
// How several values of the same filter combine, read by form.js.
$p4all_filter_logic = isset( $display['filter_logic'] ) && (string) $display['filter_logic'] === 'and' ? 'and' : 'or';
$terms_pid   = (int) Schema::get( 'terms_page_id', 0 );
$terms_url   = $terms_pid ? get_permalink( $terms_pid ) : '';

// Renumber the visible steps sequentially so the JS navigation never lands on
// a missing step. Delivery / Payment / KYC are conditional; products / customer
// / summary always render.
//
// The KYC step (age verification, ID + selfie capture) is opt-in via the filter
// `p4all_form_has_kyc_step`. The pay4all-age companion plugin returns true when
// the form's product list contains at least one age-restricted item, in which
// case a dedicated step is allocated between « Coordonnées » and « Livraison »
// and the two hooks below fire inside it.
$step_n = 0;
$step_n++; $step_products = $step_n;
$step_n++; $step_customer = $step_n;
$step_kyc      = 0;
$step_delivery = 0;
$step_payment  = 0;
$has_kyc_step  = (bool) apply_filters( 'p4all_form_has_kyc_step', false, $form_id, $products );
if ( $has_kyc_step )          { $step_n++; $step_kyc      = $step_n; }
if ( ! empty( $deliveries ) ) { $step_n++; $step_delivery = $step_n; }
if ( ! empty( $methods ) )    { $step_n++; $step_payment  = $step_n; }
$step_n++; $step_summary = $step_n;

// Merchant-configurable wrapper colors (Réglages › Affichage). The wrapper
// also sets `color` so labels inherit the chosen text colour without us
// having to repeat the inline style on every <label> in the template.
$form_bg   = (string) Schema::get( 'color_form_bg',   '#ffffff' );
$form_text = (string) Schema::get( 'color_form_text', '#333333' );

// Per-form photo size override (Form editor › Affichage). 0 = fall back to
// pure CSS defaults. When set, we expose it as two CSS custom properties
// (--p4all-photo-w and --p4all-photo-h) on the wrapper's inline style, and
// the enqueued form.css consumes them — this way no `<style>` block is
// emitted inline (WP.org §7 rule) and the JS side stays free of layout.
$photo_size_px = (int) \Pay4All\Form\Domain\Form::photo_size_px( $display );
$photo_size_style = '';
if ( $photo_size_px > 0 ) {
	// Grid : constrain HEIGHT (card width is set by CSS grid). List :
	// constrain WIDTH (photos sit next to the name on a single row).
	if ( $layout === 'grid' ) {
		$photo_size_style = ';--p4all-photo-w:auto;--p4all-photo-h:' . $photo_size_px . 'px';
	} else {
		$photo_size_style = ';--p4all-photo-w:' . $photo_size_px . 'px;--p4all-photo-h:auto';
	}
}
// Grid column count : merchant-picked value in 1-4 (default 2, enforced
// by Form::display_settings). Emitted as a CSS custom property so the
// enqueued form.css consumes it without an inline <style> block (wp.org
// §7). Mobile viewports drop to 1 column via a media query in form.css
// regardless of this value.
$grid_cols = (int) ( $display['grid_columns'] ?? 2 );
if ( $layout === 'grid' ) {
	if ( $grid_cols < 1 || $grid_cols > 4 ) { $grid_cols = 2; }
	$photo_size_style .= ';--p4all-grid-cols:' . $grid_cols;
}
?>
<div class="p4all-form-wrap" id="p4all-form-<?php echo (int) $form_id; ?>" style="background:<?php echo esc_attr( $form_bg ); ?>;color:<?php echo esc_attr( $form_text ); ?>;padding:24px;border-radius:8px<?php echo esc_attr( $photo_size_style ); ?>;">
<form class="p4all-form p4all-layout-<?php echo esc_attr( $layout ); ?>"
      data-config='<?php echo esc_attr( wp_json_encode( $js_data ) ); ?>'
      <?php // Expose the KYC step number + the tab it should surface as so the
      // JS keeps the « Coordonnées » nav tab highlighted while the customer
      // is inside the (invisible) age-verification step. At the merchant's
      // request the KYC step is no longer surfaced as its own tab — the
      // customer feels like they are still filling in their coordonnées. ?>
      <?php if ( $step_kyc ) : ?>
      data-kyc-step="<?php echo (int) $step_kyc; ?>"
      data-kyc-visible-as="<?php echo (int) $step_customer; ?>"
      <?php endif; ?>
      <?php if ( ! empty( $recovered ) ) : ?>
      data-recovered='<?php echo esc_attr( wp_json_encode( [
          'customer'       => (array) ( $recovered['customer']    ?? [] ),
          'items'          => (array) ( $recovered['items']       ?? [] ),
          'delivery_id'    => (int)   ( $recovered['delivery_id'] ?? 0 ),
          'payment_method' => (string)( $recovered['payment_method'] ?? '' ),
      ] ) ); ?>'
      <?php endif; ?>
      method="post" novalidate>

	<input type="hidden" name="p4all_form_id" value="<?php echo esc_attr( $form_id ); ?>">
	<input type="hidden" name="p4all_nonce" value="<?php echo esc_attr( $js_data['nonce'] ); ?>">
	<?php
	// Capture the visitor's current language at render time — the frontend
	// page request goes through WPML / Polylang / WP locale switching,
	// whereas the AJAX submission later lands on /wp-admin/admin-ajax.php
	// where get_locale() returns the admin locale. Persisting the lang
	// here means the order keeps its true source language for ALL future
	// emails (including status changes sent from the back-office months
	// later by a staff user whose WP runs in another language).
	?>
	<input type="hidden" name="p4all_lang" value="<?php echo esc_attr( \Pay4All\Form\Domain\Language::current() ); ?>">

	<?php // Two independent anti-spam guards (Réglages › Données) : the
	// decoy field, and the timestamp backing the minimum submission delay.
	// Each is rendered only when its own setting is on, so turning one off
	// doesn't drag the other down with it. ?>
	<?php if ( Schema::get( 'antispam_honeypot', 1 ) ) : ?>
		<div style="position:absolute;left:-9999px;top:-9999px;" aria-hidden="true">
			<label>Website <input type="text" name="p4all_website" value="" tabindex="-1" autocomplete="off"></label>
		</div>
	<?php endif; ?>
	<?php if ( (int) Schema::get( 'antispam_min_seconds', 2 ) > 0 ) : ?>
		<input type="hidden" name="p4all_ts" value="<?php echo (int) time(); ?>">
	<?php endif; ?>

	<?php if ( $show_step_nav ) : ?>
	<?php
	// Compute the VISIBLE step numbers (1, 2, 3…) separately from the internal
	// data-step values. The KYC step is not surfaced in the nav (merchant wants
	// the customer to think they're still on « Coordonnées » while validating
	// their age), so it doesn't consume a visible number and the tabs after it
	// keep their sequential 1-2-3-4-5 look.
	$visible_step_num = 0;
	$visible_step_num++; $visible_num_products = $visible_step_num;
	$visible_step_num++; $visible_num_customer = $visible_step_num;
	$visible_num_delivery = 0;
	$visible_num_payment  = 0;
	if ( $step_delivery ) { $visible_step_num++; $visible_num_delivery = $visible_step_num; }
	if ( $step_payment )  { $visible_step_num++; $visible_num_payment  = $visible_step_num; }
	$visible_step_num++; $visible_num_summary = $visible_step_num;
	?>
	<?php
	// Merchant-configurable labels for every step-bar tab. Each lookup
	// returns the override for the visitor's language (or the primary
	// language as fallback), empty when nothing was customised. Empty
	// strings are replaced by the built-in translation, so any tab left
	// blank in the editor keeps working exactly like before.
	$step_lang         = \Pay4All\Form\Domain\Language::current();
	$step_lbl_products = \Pay4All\Form\Domain\Form::step_label_for( $form_id, 'products', $step_lang );
	$step_lbl_customer = \Pay4All\Form\Domain\Form::step_label_for( $form_id, 'customer', $step_lang );
	$step_lbl_delivery = \Pay4All\Form\Domain\Form::step_label_for( $form_id, 'delivery', $step_lang );
	$step_lbl_payment  = \Pay4All\Form\Domain\Form::step_label_for( $form_id, 'payment',  $step_lang );
	$step_lbl_summary  = \Pay4All\Form\Domain\Form::step_label_for( $form_id, 'summary',  $step_lang );
	$step_lbl_products = $step_lbl_products !== '' ? $step_lbl_products : __( 'Products',        'pay4all-form' );
	$step_lbl_customer = $step_lbl_customer !== '' ? $step_lbl_customer : __( 'Contact details', 'pay4all-form' );
	$step_lbl_delivery = $step_lbl_delivery !== '' ? $step_lbl_delivery : __( 'Delivery',        'pay4all-form' );
	$step_lbl_payment  = $step_lbl_payment  !== '' ? $step_lbl_payment  : __( 'Payment',         'pay4all-form' );
	$step_lbl_summary  = $step_lbl_summary  !== '' ? $step_lbl_summary  : __( 'Confirmation',    'pay4all-form' );
	?>
	<ol class="p4all-steps">
		<li data-step="<?php echo (int) $step_products; ?>" class="is-active"><span class="p4all-step-num"><?php echo (int) $visible_num_products; ?></span><span class="p4all-step-label"><?php echo esc_html( $step_lbl_products ); ?></span></li>
		<li data-step="<?php echo (int) $step_customer; ?>"><span class="p4all-step-num"><?php echo (int) $visible_num_customer; ?></span><span class="p4all-step-label"><?php echo esc_html( $step_lbl_customer ); ?></span></li>
		<?php if ( $step_delivery ) : ?><li data-step="<?php echo (int) $step_delivery; ?>"><span class="p4all-step-num"><?php echo (int) $visible_num_delivery; ?></span><span class="p4all-step-label"><?php echo esc_html( $step_lbl_delivery ); ?></span></li><?php endif; ?>
		<?php if ( $step_payment )  : ?><li data-step="<?php echo (int) $step_payment;  ?>"><span class="p4all-step-num"><?php echo (int) $visible_num_payment;  ?></span><span class="p4all-step-label"><?php echo esc_html( $step_lbl_payment ); ?></span></li><?php endif; ?>
		<li data-step="<?php echo (int) $step_summary; ?>"><span class="p4all-step-num"><?php echo (int) $visible_num_summary; ?></span><span class="p4all-step-label"><?php echo esc_html( $step_lbl_summary ); ?></span></li>
	</ol>
	<?php endif; ?>

	<?php
	/**
	 * Product filter widget insertion point. Pay4All Pro hooks this to
	 * render the categories + brands + sort selector bar just above the
	 * products step (only when the merchant enabled `show_filters` on the
	 * form). The action receives the full display context so the widget
	 * can honour the palette + count-visibility toggles.
	 *
	 * @param int                 $form_id
	 * @param array<\WP_Post>     $products
	 * @param array<string,mixed> $display
	 */
	do_action( 'p4all_form_filter_widget', $form_id, $products, $display );
	?>

	<div class="p4all-step p4all-step-products" data-step="<?php echo (int) $step_products; ?>">
		<?php if ( empty( $products ) ) : ?>
			<p><?php esc_html_e( 'No products are associated with this form.', 'pay4all-form' ); ?></p>
		<?php else :
			// $product_layout is the rich mix of products + section headings;
			// when absent (older templates / call sites) fall back to a flat
			// product loop built from $products.
			$render_items = isset( $product_layout ) && is_array( $product_layout ) && ! empty( $product_layout )
				? $product_layout
				: array_map( static function ( $pp ) { return [ 'kind' => 'product', 'pid' => (int) $pp->ID, 'post' => $pp ]; }, $products );
			?>
			<div class="p4all-products p4all-<?php echo esc_attr( $layout ); ?>" data-filter-logic="<?php echo esc_attr( $p4all_filter_logic ); ?>">
				<?php foreach ( $render_items as $item ) :
					if ( ( $item['kind'] ?? '' ) === 'heading' ) : ?>
						<h2 class="p4all-product-section"><?php echo esc_html( (string) $item['title'] ); ?></h2>
						<?php continue;
					endif;
					$p      = $item['post'];
					$pid    = $p->ID;
					// Produit masqué par l'admin : on le saute entièrement
					// (différent de Rupture de stock qui le laisse visible
					// mais désactivé).
					if ( Product::is_hidden( $pid ) ) { continue; }
					$price  = Product::price( $pid );
					$reg    = Product::regular_price( $pid );
					$sale   = Product::sale_price( $pid );
					$step   = Product::qty_step( $pid );
					$min    = Product::min_qty( $pid );
					$max    = Product::max_qty( $pid );
					$short  = Product::short_desc( $pid );
					$thumb  = $show_photos && has_post_thumbnail( $pid ) ? get_the_post_thumbnail( $pid, 'medium_large' ) : '';
					// Full-size URL for the lightbox opened when the shopper
					// clicks the product thumbnail. Empty string when there is
					// no attached image, in which case the thumb stays inert.
					$thumb_full = $thumb ? (string) get_the_post_thumbnail_url( $pid, 'full' ) : '';
					$info_url   = Product::info_url( $pid );
					$info_text  = Product::info_text( $pid );
					if ( $info_url !== '' && $info_text === '' ) {
						// Hardcoded per-lang default so a DE shopper sees the DE
						// label even when the merchant left it blank.
						$info_text = Product::default_info_text( \Pay4All\Form\Domain\Language::current() );
					}
					$oos    = Product::is_out_of_stock( $pid );
					// Si la gestion de stock est active, le max admissible
					// devient le minimum entre le max configuré et le stock
					// restant. Sinon le max reste celui du produit (ou 0 =
					// illimité).
					if ( Product::manages_stock( $pid ) ) {
						$stock_left = Product::stock_qty( $pid );
						$max        = $max > 0 ? min( $max, $stock_left ) : $stock_left;
					}
					$ptype = Product::type( $pid );

					// Variable product : base visible price = sum of the first
					// option of each REQUIRED group. Optional groups start
					// unselected. The frontend JS then updates the shown
					// price as the customer picks options in any group.
					$variation_groups = [];
					$stock_matrix_js  = '';
					if ( $ptype === Product::TYPE_VARIABLE ) {
						$variation_groups = Product::variation_groups( $pid );
						$price = Product::base_variable_price( $pid );
						$reg   = $price;
						$sale  = 0.0;
						// Expose the matrix so the frontend JS can tighten
						// the qty-input max to the combo the customer just
						// picked. Empty JSON when no group is stock-managed.
						$matrix = Product::stock_matrix( $pid );
						if ( ! empty( $matrix ) ) {
							$stock_matrix_js = wp_json_encode( $matrix );
							if ( ! is_string( $stock_matrix_js ) ) { $stock_matrix_js = ''; }
						}
					}
					/**
					 * Extra data-* attributes appended to the product card.
					 * Pay4All Pro returns `data-cats`, `data-brands` and
					 * `data-price` here so the filter widget JS can hide /
					 * show / re-sort products without a server round-trip.
					 *
					 * Filter shape: array<string,string> keyed by attribute
					 * name (with or without the leading `data-`).
					 *
					 * @param array<string,string> $attrs
					 * @param int                  $pid
					 * @param int                  $form_id
					 */
					$card_attrs = (array) apply_filters( 'p4all_form_product_card_attrs', [], $pid, $form_id );
					?>
					<?php
					// Base per-unit weight advertised to the frontend JS.
					// Variable products always emit 0 (their weight comes
					// from the picked variations, matching the price).
					$base_weight = $ptype === Product::TYPE_VARIABLE ? 0.0 : Product::weight( $pid );
					?>
					<div class="p4all-product <?php echo $oos ? 'is-out-of-stock' : ''; ?><?php echo $ptype === Product::TYPE_TRAINING ? ' p4all-product--training' : ''; ?>"
					     data-pid="<?php echo esc_attr( $pid ); ?>"
					     data-type="<?php echo esc_attr( $ptype ); ?>"
					     data-base-price="<?php echo esc_attr( (string) (float) $price ); ?>"
					     data-base-weight="<?php echo esc_attr( (string) (float) $base_weight ); ?>"
					     <?php if ( $stock_matrix_js !== '' ) : ?>data-stock-matrix="<?php echo esc_attr( $stock_matrix_js ); ?>"<?php endif; ?>
					     <?php foreach ( $card_attrs as $k => $v ) :
					        $name = strpos( (string) $k, 'data-' ) === 0 ? (string) $k : 'data-' . (string) $k;
					        echo esc_attr( $name ) . '="' . esc_attr( (string) $v ) . '" ';
					     endforeach; ?>
					>
						<?php if ( $thumb ) : ?>
							<div class="p4all-product-thumb<?php echo $thumb_full !== '' ? ' is-zoomable' : ''; ?>"
							     <?php if ( $thumb_full !== '' ) : ?>
							     data-lightbox-src="<?php echo esc_url( $thumb_full ); ?>"
							     data-lightbox-alt="<?php echo esc_attr( Product::display_title( $pid ) ); ?>"
							     role="button" tabindex="0"
							     aria-label="<?php esc_attr_e( 'Enlarge photo', 'pay4all-form' ); ?>"
							     <?php endif; ?>>
								<?php echo wp_kses_post( $thumb ); ?>
							</div>
						<?php endif; ?>
						<div class="p4all-product-body">
							<div class="p4all-product-head">
								<?php // Heading level chosen per form (Affichage › Niveau de
								// titre des produits). Whitelisted to h1-h6 on save and
								// again on read, so it can only ever be a heading tag.
								// `data-p4all-title` is the hook the cart summary reads :
								// an attribute rather than a class, so dropping the class
								// to inherit the theme's heading style doesn't take the
								// product names out of the recap with it. ?>
								<<?php echo esc_attr( $p4all_title_tag ); ?> data-p4all-title<?php
									// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal ' class="p4all-product-title"' or '', built above.
									echo $p4all_title_class; ?>><?php echo esc_html( Product::display_title( $pid ) ); ?></<?php echo esc_attr( $p4all_title_tag ); ?>>
								<?php if ( $show_desc && $short !== '' ) : ?>
									<?php // nl2br() runs AFTER wp_kses so the merchant's own
									// line breaks (typed as plain \n in the admin, since
									// TinyMCE stores Shift+Enter as \n without wrapping in
									// a tag) survive the newline strip in Shortcode::render().
									// wp_kses is applied first : it HTML-escapes text nodes
									// + drops disallowed tags ; the <br> that nl2br injects
									// afterwards is therefore trusted output. ?>
									<p class="p4all-product-desc"><?php echo nl2br( wp_kses( $short, Product::ALLOWED_SHORT_DESC_HTML ) ); ?></p>
								<?php endif; ?>
								<?php if ( $info_url !== '' ) : ?>
									<p class="p4all-product-info">
										<a href="<?php echo esc_url( $info_url ); ?>"
										   class="p4all-product-info-link"
										   target="_blank" rel="noopener noreferrer">
											<?php echo esc_html( $info_text ); ?>
										</a>
									</p>
								<?php endif; ?>
								<?php if ( $oos ) : ?>
									<span class="p4all-badge p4all-badge-oos"><?php esc_html_e( 'Out of stock', 'pay4all-form' ); ?></span>
								<?php endif; ?>

								<?php if ( $ptype === Product::TYPE_VARIABLE && ! empty( $variation_groups ) ) : ?>
									<?php
									// Rendered INSIDE .p4all-product-head so
									// the pickers always stack under the title
									// + description. One block per group ; the
									// frontend JS reads every group's checked
									// option (or none if optional) and sums
									// the prices to update the visible total.
									$active_lang = \Pay4All\Form\Domain\Language::current();
									?>
									<div class="p4all-variations" data-pid="<?php echo esc_attr( (string) $pid ); ?>">
										<?php foreach ( array_values( $variation_groups ) as $g_index => $g ) :
											// The FIRST group anchors the product price ; every
											// subsequent group is a supplement rendered « +CHF X »
											// on the buttons + « (+CHF X) » in the select. Server
											// side sums every picked option's price identically
											// (see Totals.php), so admins are expected to enter
											// absolute values in group 1 and delta values in the
											// « supplement » groups. The admin metabox mirrors this
											// convention with a « + » marker in front of the price
											// input for group 2+ options.
											$is_supplement_group = ( $g_index > 0 );
											$gid          = (string) $g['id'];
											$g_title      = Product::group_title( $g, $active_lang );
											$g_required   = ! empty( $g['required'] );
											$g_ui         = (string) $g['ui_mode'];
											$g_options    = $g['options'];
											if ( empty( $g_options ) ) { continue; }
											// Default-selected option : first available
											// one for required groups, none for optional.
											$default_vid = '';
											if ( $g_required ) {
												foreach ( $g_options as $opt ) {
													if ( ! Product::variation_is_out_of_stock( $opt ) ) {
														$default_vid = (string) $opt['id']; break;
													}
												}
												if ( $default_vid === '' ) { $default_vid = (string) $g_options[0]['id']; }
											}
											$first_desc = '';
											if ( $default_vid !== '' ) {
												foreach ( $g_options as $opt ) {
													if ( (string) $opt['id'] === $default_vid ) {
														$first_desc = Product::variation_description( $opt, $active_lang );
														break;
													}
												}
											}
											?>
											<div class="p4all-variation-group p4all-variation-group--<?php echo esc_attr( $g_ui ); ?>"
											     data-gid="<?php echo esc_attr( $gid ); ?>"
											     data-required="<?php echo $g_required ? '1' : '0'; ?>"
											     data-stock-managed="<?php echo ! empty( $g['stock_managed'] ) ? '1' : '0'; ?>"
											     data-group-label="<?php echo esc_attr( \Pay4All\Form\Domain\Product::group_display_label( $g, $active_lang ) ); ?>">
												<?php if ( $g_title !== '' ) : ?>
													<div class="p4all-variation-group-title">
														<?php echo esc_html( $g_title ); ?>
														<?php if ( $g_required ) : ?>
															<span class="p4all-required" aria-hidden="true">*</span>
														<?php else : ?>
															<span class="p4all-optional">(<?php esc_html_e( 'optional', 'pay4all-form' ); ?>)</span>
														<?php endif; ?>
													</div>
												<?php endif; ?>

												<?php if ( $g_ui === 'select' ) : ?>
													<select class="p4all-variation-select"
													        name="p4all_variation[<?php echo esc_attr( (string) $pid ); ?>][<?php echo esc_attr( $gid ); ?>]"
													        aria-label="<?php echo esc_attr( $g_title !== '' ? $g_title : __( 'Choose an option', 'pay4all-form' ) ); ?>">
														<?php if ( ! $g_required ) : ?>
															<option value=""
															        data-price="0"
															        data-desc=""
															        <?php selected( $default_vid, '' ); ?>>
																- <?php esc_html_e( 'None', 'pay4all-form' ); ?> -
															</option>
														<?php endif; ?>
														<?php foreach ( $g_options as $v ) :
															$v_label = Product::variation_label( $v, $active_lang );
															$v_oos   = Product::variation_is_out_of_stock( $v );
															$v_price = (float) $v['price'];
															// data-tax : per-variation VAT rate override with the
															// usual fallback chain (variation → product → global).
															// Emitted as 0 when VAT is globally off so the JS skips
															// the breakdown for this option.
															if ( \Pay4All\Form\Services\Tax::is_enabled() ) {
																$v_tax = array_key_exists( 'tax_rate', $v )
																	? (float) $v['tax_rate']
																	: Product::tax_rate( (int) $pid );
															} else {
																$v_tax = 0.0;
															}
															?>
															<option value="<?php echo esc_attr( $v['id'] ); ?>"
															        data-price="<?php echo esc_attr( (string) $v_price ); ?>"
															        data-weight="<?php echo esc_attr( (string) (float) ( $v['weight'] ?? 0 ) ); ?>"
															        data-tax="<?php echo esc_attr( (string) $v_tax ); ?>"
															        data-stock="<?php echo esc_attr( $v['stock_qty'] === null ? '' : (string) (int) $v['stock_qty'] ); ?>"
															        data-desc="<?php echo esc_attr( Product::variation_description( $v, $active_lang ) ); ?>"
															        <?php if ( $v_oos ) : ?>disabled<?php endif; ?>
															        <?php selected( $default_vid, (string) $v['id'] ); ?>>
																<?php echo esc_html( $v_label ); ?>
																<?php if ( $v_price > 0 ) : ?>
																	- <?php if ( $is_supplement_group ) : ?>+<?php echo esc_html( Currency::format( $v_price ) ); ?><?php else : ?><?php echo esc_html( Currency::format( $v_price ) ); ?><?php endif; ?>
																<?php endif; ?>
																<?php if ( $v_oos ) : ?>&nbsp;(<?php esc_html_e( 'out of stock', 'pay4all-form' ); ?>)<?php endif; ?>
															</option>
														<?php endforeach; ?>
													</select>
												<?php else :
													// Every variation option is a checkbox (was radio before
													// 1.6.x). Rationale : a radio traps the selection - the
													// customer cannot un-pick once they picked. Checkboxes
													// let them click the current option to unselect. Mutual
													// exclusion (only one checked at a time) is enforced by
													// form.js on the `.p4all-variation-buttons` container.
													?>
													<div class="p4all-variation-buttons p4all-variation-buttons--single"
													     role="group"
													     aria-label="<?php echo esc_attr( $g_title !== '' ? $g_title : __( 'Choose an option', 'pay4all-form' ) ); ?>">
														<?php foreach ( $g_options as $v ) :
															$v_label = Product::variation_label( $v, $active_lang );
															$v_oos   = Product::variation_is_out_of_stock( $v );
															$v_price = (float) $v['price'];
															$vid_dom = 'p4all_var_' . (int) $pid . '_' . preg_replace( '/[^a-z0-9_]/i', '', $gid . '_' . $v['id'] );
															$is_default = ( (string) $v['id'] === $default_vid );
															// data-tax : per-variation VAT rate override with the
															// usual fallback chain (variation → product → global).
															if ( \Pay4All\Form\Services\Tax::is_enabled() ) {
																$v_tax = array_key_exists( 'tax_rate', $v )
																	? (float) $v['tax_rate']
																	: Product::tax_rate( (int) $pid );
															} else {
																$v_tax = 0.0;
															}
															?>
															<label class="p4all-variation-btn<?php echo $v_oos ? ' is-oos' : ''; ?>" for="<?php echo esc_attr( $vid_dom ); ?>">
																<input type="checkbox" id="<?php echo esc_attr( $vid_dom ); ?>"
																       name="p4all_variation[<?php echo esc_attr( (string) $pid ); ?>][<?php echo esc_attr( $gid ); ?>]"
																       value="<?php echo esc_attr( $v['id'] ); ?>"
																       data-price="<?php echo esc_attr( (string) $v_price ); ?>"
																       data-weight="<?php echo esc_attr( (string) (float) ( $v['weight'] ?? 0 ) ); ?>"
																       data-tax="<?php echo esc_attr( (string) $v_tax ); ?>"
																       data-stock="<?php echo esc_attr( $v['stock_qty'] === null ? '' : (string) (int) $v['stock_qty'] ); ?>"
																       data-desc="<?php echo esc_attr( Product::variation_description( $v, $active_lang ) ); ?>"
																       <?php checked( $is_default ); ?>
																       <?php disabled( $v_oos ); ?>>
																<span class="p4all-variation-btn-label"><?php echo esc_html( $v_label ); ?></span>
																<?php if ( $v_price > 0 ) : ?>
																	<span class="p4all-variation-btn-sep" aria-hidden="true">-</span>
																	<?php if ( $is_supplement_group ) : ?>
																		<span class="p4all-variation-btn-price">+<?php echo esc_html( Currency::format( $v_price ) ); ?></span>
																	<?php else : ?>
																		<span class="p4all-variation-btn-price"><?php echo esc_html( Currency::format( $v_price ) ); ?></span>
																	<?php endif; ?>
																<?php endif; ?>
																<?php if ( $v_oos ) : ?>
																	<span class="p4all-variation-btn-oos"><?php esc_html_e( 'out of stock', 'pay4all-form' ); ?></span>
																<?php endif; ?>
															</label>
														<?php endforeach; ?>
													</div>
												<?php endif; ?>

												<p class="p4all-variation-desc"<?php echo $first_desc === '' ? ' hidden' : ''; ?>>
													<?php echo esc_html( $first_desc ); ?>
												</p>
											</div>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>

								<?php
								// Add-on option GROUPS : each group renders one
								// section with a title (if set), and its
								// options as either checkboxes (mode=multiple)
								// or radios (mode=single). Options flagged
								// « allow_message » reveal a textarea below
								// themselves once picked.
								$addon_groups = Product::addon_groups( $pid );
								$active_lang_addons = \Pay4All\Form\Domain\Language::current();
								if ( ! empty( $addon_groups ) ) :
								?>
									<div class="p4all-addons" data-pid="<?php echo esc_attr( (string) $pid ); ?>">
										<?php foreach ( $addon_groups as $ag ) :
											if ( empty( $ag['options'] ) ) { continue; }
											$ag_gid   = (string) $ag['id'];
											$ag_title = Product::addon_group_title( $ag, $active_lang_addons );
											$ag_mode  = (string) $ag['mode'];
											$field_name = 'p4all_addons[' . (int) $pid . '][' . esc_attr( $ag_gid ) . ']'
												. ( $ag_mode === 'single' ? '' : '[]' );
											// Since 1.6.x every addon input is a `checkbox` (was `radio`
											// when mode=single). Rationale : a radio traps the selection
											// with no way to un-pick. Mutual exclusion for single-mode
											// groups is enforced by form.js on the .p4all-addon-group
											// container based on the data-mode attribute.
											$input_type = 'checkbox';
											?>
											<div class="p4all-addon-group p4all-addon-group--<?php echo esc_attr( $ag_mode ); ?>"
											     data-gid="<?php echo esc_attr( $ag_gid ); ?>"
											     data-mode="<?php echo esc_attr( $ag_mode ); ?>"
											     data-group-label="<?php echo esc_attr( \Pay4All\Form\Domain\Product::addon_group_display_label( $ag, $active_lang_addons ) ); ?>">
												<?php if ( $ag_title !== '' ) : ?>
													<div class="p4all-addon-group-title"><?php echo esc_html( $ag_title ); ?></div>
												<?php endif; ?>
												<?php foreach ( $ag['options'] as $a ) :
													$a_title = Product::addon_title( $a, $active_lang_addons );
													$a_desc  = Product::addon_description( $a, $active_lang_addons );
													if ( $a_title === '' ) { continue; }
													$a_ph      = Product::addon_message_placeholder( $a, $active_lang_addons );
													$aid_dom   = 'p4all_addon_' . (int) $pid . '_' . preg_replace( '/[^a-z0-9_]/i', '', $ag_gid . '_' . $a['id'] );
													$allow_msg = ! empty( $a['allow_message'] );
													// data-message-required = « 1 » forces recomputeCard() to add
													// the required attribute on the textarea once the option gets
													// picked. Empty message then blocks the « Suivant » transition
													// at step 1 (see form.js) + rejects the order server side.
													$msg_required = $allow_msg && ! empty( $a['message_required'] );
													// data-multiply drives the runtime price math : one-off fees
													// (multiply_by_qty = false) are added ONCE to the line total,
													// per-unit fees are multiplied by the ordered quantity.
													$multiply  = ! isset( $a['multiply_by_qty'] ) || ! empty( $a['multiply_by_qty'] );
													// Same principle for weight, driven by its OWN flag. Default
													// TRUE (per-unit) so a « 250g gift card » add-on grows the
													// shipping weight with the qty. Merchants who want a flat
													// « +2kg gift wrapping » surcharge uncheck it.
													$multiply_weight = ! isset( $a['multiply_weight_by_qty'] ) || ! empty( $a['multiply_weight_by_qty'] );
													$a_weight = (float) ( $a['weight'] ?? 0 );
													// data-tax = effective VAT rate for THIS option. Falls back
													// through option → product → global default. Emitted as 0
													// when VAT is globally off so the JS skips the breakdown.
													$vat_on_addon = \Pay4All\Form\Services\Tax::is_enabled();
													if ( $vat_on_addon ) {
														$a_tax = array_key_exists( 'tax_rate', $a )
															? (float) $a['tax_rate']
															: Product::tax_rate( (int) $pid );
													} else {
														$a_tax = 0.0;
													}
													?>
													<label class="p4all-addon-btn" for="<?php echo esc_attr( $aid_dom ); ?>">
														<input type="<?php echo esc_attr( $input_type ); ?>"
														       id="<?php echo esc_attr( $aid_dom ); ?>"
														       name="<?php echo $field_name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped above. ?>"
														       value="<?php echo esc_attr( $a['id'] ); ?>"
														       data-aid="<?php echo esc_attr( $a['id'] ); ?>"
														       data-price="<?php echo esc_attr( (string) (float) $a['price'] ); ?>"
														       data-weight="<?php echo esc_attr( (string) $a_weight ); ?>"
														       data-multiply="<?php echo $multiply ? '1' : '0'; ?>"
														       data-multiply-weight="<?php echo $multiply_weight ? '1' : '0'; ?>"
														       data-message-required="<?php echo $msg_required ? '1' : '0'; ?>"
														       data-tax="<?php echo esc_attr( (string) $a_tax ); ?>"
														       <?php echo $allow_msg ? 'data-allow-message="1"' : ''; ?>>
														<span class="p4all-addon-btn-check" aria-hidden="true">
															<svg width="12" height="12" viewBox="0 0 16 16" fill="none"><path d="M3 8l3 3 7-7" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
														</span>
														<span class="p4all-addon-btn-label"><?php echo esc_html( $a_title ); ?></span>
														<?php if ( (float) $a['price'] > 0 ) : ?>
															<span class="p4all-addon-btn-price">+<?php echo esc_html( Currency::format( (float) $a['price'] ) ); ?></span>
														<?php endif; ?>
														<?php if ( $a_desc !== '' ) : ?>
															<?php // nl2br() so merchant-typed line breaks in the
															// addon description survive Shortcode::render()'s
															// newline strip. esc_html handles quoting first,
															// then nl2br injects trusted <br>. ?>
															<span class="p4all-addon-btn-desc"><?php echo nl2br( esc_html( $a_desc ) ); ?></span>
														<?php endif; ?>
														<?php if ( $allow_msg ) : ?>
															<textarea class="p4all-addon-message"
															          data-for="<?php echo esc_attr( $aid_dom ); ?>"
															          name="p4all_addon_messages[<?php echo esc_attr( (string) $pid ); ?>][<?php echo esc_attr( $a['id'] ); ?>]"
															          rows="2"
															          maxlength="500"
															          placeholder="<?php echo esc_attr( $a_ph ); ?>"
															          hidden></textarea>
														<?php endif; ?>
													</label>
												<?php endforeach; ?>
											</div>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
							</div>

							<div class="p4all-product-trail">
								<?php if ( $ptype === Product::TYPE_TRAINING ) :
									$training_modules    = Product::training_modules( $pid );
									$training_sequential = Product::training_is_sequential( $pid );
									$training_stock      = \Pay4All\Form\Domain\TrainingStock::by_module( $pid );
									$training_lang       = \Pay4All\Form\Domain\Language::current();
									$training_date_fmt   = (string) get_option( 'date_format', 'Y-m-d' );
									// « Earliest bookable date » : today + merchant-defined lead
									// time (default 1 day, blocks same-day sign-up). Sessions
									// earlier than this cutoff are dropped entirely from the
									// picker AND rejected server-side in Submission::handle().
									$training_lead_days = Product::training_lead_days( $pid );
									$training_min_iso   = (string) wp_date( 'Y-m-d', time() + ( max( 0, $training_lead_days ) * DAY_IN_SECONDS ) );
								?>
									<div class="p4all-product-price">
										<?php if ( $sale > 0 && $reg > 0 ) : ?>
											<del><?php echo esc_html( Currency::format( $reg ) ); ?></del>
											<strong><?php echo esc_html( Currency::format( $sale ) ); ?></strong>
										<?php else : ?>
											<strong><?php echo esc_html( Currency::format( $price ) ); ?></strong>
										<?php endif; ?>
									</div>
									<div class="p4all-training"
									     data-pid="<?php echo esc_attr( (string) $pid ); ?>"
									     data-sequential="<?php echo $training_sequential ? '1' : '0'; ?>">
										<?php if ( empty( $training_modules ) ) : ?>
											<p class="p4all-training-empty">
												<?php esc_html_e( 'This training has no modules yet. Please contact the shop.', 'pay4all-form' ); ?>
											</p>
										<?php else : ?>
											<ul class="p4all-training-modules">
												<?php foreach ( $training_modules as $m_index => $module ) :
													$mid   = (string) $module['id'];
													$label = (string) ( $module['labels'][ $training_lang ] ?? '' );
													if ( $label === '' ) {
														// Fallback to any non-empty label so the customer isn't left with a blank line.
														foreach ( $module['labels'] as $l ) { if ( trim( (string) $l ) !== '' ) { $label = (string) $l; break; } }
													}
													if ( $label === '' ) {
														/* translators: %d = ordinal position of the training module (1, 2, 3...) */
														$label = sprintf( __( 'Module %d', 'pay4all-form' ), $m_index + 1 );
													}
													// Sequential mode : prefix « 1. » / « 2. » so the customer
													// sees the ORDER they must follow. In free mode we drop
													// the numbering - the merchant might expose modules in
													// any pedagogical order that isn't strictly linear.
													$display_label = $training_sequential
														? ( ( $m_index + 1 ) . '. ' . $label )
														: $label;
													// Optional per-language description, same fallback chain
													// as the title so a customer in a language the merchant
													// didn't fill still sees SOMETHING readable.
													$module_descs = isset( $module['descriptions'] ) && is_array( $module['descriptions'] ) ? $module['descriptions'] : [];
													$module_desc  = (string) ( $module_descs[ $training_lang ] ?? '' );
													if ( $module_desc === '' ) {
														foreach ( $module_descs as $d ) { if ( trim( (string) $d ) !== '' ) { $module_desc = (string) $d; break; } }
													}
													$slots = isset( $training_stock[ $mid ] ) ? $training_stock[ $mid ] : [];
												?>
													<li class="p4all-training-module"
													    data-module-id="<?php echo esc_attr( $mid ); ?>"
													    data-module-index="<?php echo esc_attr( (string) $m_index ); ?>">
														<label class="p4all-training-module__label">
															<span class="p4all-training-module__title"><?php echo esc_html( $display_label ); ?></span>
															<?php if ( $module_desc !== '' ) :
																// Convert raw newlines saved from the admin <textarea> into
																// explicit <br> tags AFTER esc_html has neutralised any HTML in
																// the merchant content. Stripping the residual newline chars
																// avoids doubling when the CSS also carries
																// `white-space: pre-line` (belt-and-suspenders : works
																// regardless of whether the CSS asset was cache-busted).
																$p4all_module_desc_html = str_replace(
																	[ "\r\n", "\n", "\r" ],
																	'<br>',
																	esc_html( $module_desc )
																);
																?>
																<span class="p4all-training-module__desc"><?php echo wp_kses( $p4all_module_desc_html, [ 'br' => [] ] ); ?></span>
															<?php endif; ?>
															<select class="p4all-training-module__select"
															        name="p4all_training_pick[<?php echo esc_attr( (string) $pid ); ?>][<?php echo esc_attr( $mid ); ?>]">
																<option value=""><?php esc_html_e( '-- Pick a date --', 'pay4all-form' ); ?></option>
																<?php foreach ( $slots as $slot ) :
																	$d_iso = (string) $slot['session_date'];
																	// Sessions before « today + lead_days » are dropped
																	// entirely - past dates AND same-day-when-lead-days>=1
																	// are pointless clutter in the picker.
																	if ( $d_iso < $training_min_iso ) { continue; }
																	$ts    = strtotime( $d_iso );
																	$d_lbl = $ts ? (string) wp_date( $training_date_fmt, $ts ) : $d_iso;
																	$left  = (int) $slot['remaining'];
																	$is_full = ( $left <= 0 );
																	// « (full) » text prefix + disabled attribute is the only
																	// cross-browser way to mark an <option> as unavailable ;
																	// native <option> styling (line-through) is honoured by
																	// Chrome/Edge but ignored by Firefox on the closed state.
																	$suffix = '';
																	if ( $is_full ) {
																		$suffix = ' - ' . __( 'full', 'pay4all-form' );
																	} elseif ( $left <= 3 ) {
																		/* translators: %d = seats left */
																		$suffix = ' (' . sprintf( _n( '%d seat left', '%d seats left', $left, 'pay4all-form' ), $left ) . ')';
																	}
																?>
																	<option value="<?php echo esc_attr( $d_iso ); ?>"
																	        data-remaining="<?php echo esc_attr( (string) $left ); ?>"
																	        data-full="<?php echo $is_full ? '1' : '0'; ?>"
																	        <?php disabled( $is_full ); ?>
																	        <?php if ( $is_full ) : ?>style="text-decoration:line-through;color:#999;"<?php endif; ?>>
																		<?php echo esc_html( $d_lbl . $suffix ); ?>
																	</option>
																<?php endforeach; ?>
															</select>
														</label>
													</li>
												<?php endforeach; ?>
											</ol>
											<?php if ( $training_sequential ) : ?>
												<p class="p4all-training-hint">
													<?php esc_html_e( 'Modules are followed in order: each session must take place strictly after the previous one.', 'pay4all-form' ); ?>
												</p>
											<?php endif; ?>
										<?php endif; ?>
										<?php // Hidden qty flips 0 -> 1 as soon as every module has a date picked.
										     // The JS controller re-computes it on every select change. ?>
										<input type="hidden"
										       name="p4all_products[<?php echo esc_attr( (string) $pid ); ?>]"
										       value="0"
										       class="p4all-qty-input p4all-training-qty">
									</div>
								<?php elseif ( $ptype === Product::TYPE_SUBSCRIPTION ) :
									$sub_intervals = Product::subscription_intervals( $pid );
									$sub_labels = [
										'day'      => __( 'Daily',       'pay4all-form' ),
										'week'     => __( 'Weekly',      'pay4all-form' ),
										'month'    => __( 'Monthly',     'pay4all-form' ),
										'quarter'  => __( 'Quarterly',   'pay4all-form' ),
										'semester' => __( 'Semi-annual', 'pay4all-form' ),
										'year'     => __( 'Annual',      'pay4all-form' ),
									];
								?>
									<div class="p4all-subscription" data-pid="<?php echo esc_attr( (string) $pid ); ?>">
										<?php if ( empty( $sub_intervals ) ) : ?>
											<p class="p4all-subscription-empty" style="color:#a00;">
												<?php esc_html_e( 'This subscription has no configured billing interval.', 'pay4all-form' ); ?>
											</p>
										<?php else : ?>
											<?php foreach ( $sub_intervals as $sub_key => $sub_row ) :
												$sub_charged = $sub_row['price_promo'] > 0 ? (float) $sub_row['price_promo'] : (float) $sub_row['price_normal'];
												$sub_normal  = (float) $sub_row['price_normal'];
												$sub_input_id = 'p4all-sub-' . $pid . '-' . $sub_key;
												$sub_is_default = ! empty( $sub_row['is_default'] );
												// Free-window resolution : reuses the shared helper so the
												// customer note follows the same rules as the Stripe bridge
												// (yearly-recurring window, from/until inclusive, timezone
												// consistency).
												$sub_free_window       = Product::subscription_free_window( $sub_row );
												$sub_free_until_label  = '';
												$sub_first_bill_label  = '';
												if ( $sub_free_window['active'] && $sub_free_window['until'] !== null ) {
													$sub_date_fmt = (string) get_option( 'date_format', 'd.m.Y' );
													$sub_until_ts = $sub_free_window['until']->getTimestamp();
													$sub_first_ts = $sub_free_window['until']->modify( '+1 second' )->getTimestamp();
													$sub_free_until_label = wp_date( $sub_date_fmt, $sub_until_ts );
													$sub_first_bill_label = wp_date( $sub_date_fmt, $sub_first_ts );
												}
												$sub_desc = '';
												$sub_current_lang = class_exists( '\\Pay4All\\Form\\Domain\\Language' )
												? (string) \Pay4All\Form\Domain\Language::current()
												: 'fr';
											foreach ( [ $sub_current_lang, 'fr', 'en' ] as $try_lang ) {
													if ( ! empty( $sub_row['descriptions'][ $try_lang ] ) ) {
														$sub_desc = (string) $sub_row['descriptions'][ $try_lang ];
														break;
													}
												}
											?>
												<label class="p4all-subscription-plan<?php echo $sub_is_default ? ' is-default' : ''; ?>" for="<?php echo esc_attr( $sub_input_id ); ?>"
												       style="display:block;border:1px solid #dcdcde;border-radius:6px;padding:10px 12px;margin-bottom:8px;cursor:pointer;">
													<span style="display:flex;align-items:center;gap:10px;">
														<input type="radio"
														       id="<?php echo esc_attr( $sub_input_id ); ?>"
														       name="p4all_subscription_interval[<?php echo esc_attr( (string) $pid ); ?>]"
														       value="<?php echo esc_attr( $sub_key ); ?>"
														       class="p4all-subscription-radio"
														       <?php checked( $sub_is_default ); ?>
														       data-price="<?php echo esc_attr( (string) $sub_charged ); ?>"
														       data-interval="<?php echo esc_attr( $sub_key ); ?>">
														<strong><?php echo esc_html( $sub_labels[ $sub_key ] ?? $sub_key ); ?></strong>
														<span class="p4all-subscription-price" style="margin-left:auto;">
															<?php if ( $sub_row['price_promo'] > 0 && $sub_normal > $sub_charged ) : ?>
																<del><?php echo esc_html( Currency::format( $sub_normal ) ); ?></del>
															<?php endif; ?>
															<strong><?php echo esc_html( Currency::format( $sub_charged ) ); ?></strong>
														</span>
													</span>
													<?php if ( $sub_desc !== '' ) : ?>
														<p class="p4all-subscription-desc" style="margin:6px 0 0 26px;font-size:13px;color:#50575e;">
															<?php echo nl2br( esc_html( $sub_desc ) ); ?>
														</p>
													<?php endif; ?>
													<?php if ( $sub_free_until_label !== '' ) : ?>
														<p class="p4all-subscription-freeuntil" style="margin:6px 0 0 26px;font-size:13px;color:#0a7d3e;">
															<?php echo esc_html( sprintf(
																/* translators: 1: free-until date, 2: first invoice date */
																__( 'Free until %1$s, first invoice on %2$s.', 'pay4all-form' ),
																$sub_free_until_label,
																$sub_first_bill_label
															) ); ?>
														</p>
													<?php endif; ?>
												</label>
											<?php endforeach; ?>
										<?php endif; ?>

										<?php // Effective price mirror for the totals JS (updated by radio change). ?>
										<input type="hidden"
										       class="p4all-subscription-price-input"
										       name="p4all_subscription_price[<?php echo esc_attr( (string) $pid ); ?>]"
										       value="0">
										<?php // Fixed qty : flips 0 -> 1 as soon as an interval is picked. ?>
										<input type="hidden"
										       name="p4all_products[<?php echo esc_attr( (string) $pid ); ?>]"
										       value="0"
										       class="p4all-qty-input p4all-subscription-qty">
									</div>
								<?php elseif ( $ptype === Product::TYPE_GIFTCARD ) :
									$gc_mode     = Product::giftcard_mode( $pid );
									$gc_amounts  = Product::giftcard_amounts( $pid );
									$gc_default  = Product::giftcard_default_index( $pid );
									$gc_free     = Product::giftcard_free_enabled( $pid );
									// Pre-picked default tier (multi mode) : card lands in
									// cart with qty=1. Single / free-only / multi-without-
									// default : qty starts at 0 and the customer signals
									// intent via a tier click OR by typing in the fields
									// (form.js handler flips qty=1 accordingly).
									$gc_amount0 = 0.0;
									if ( $gc_mode === Product::GIFTCARD_MODE_MULTIPLE && $gc_default >= 0 && isset( $gc_amounts[ $gc_default ] ) ) {
										$gc_amount0 = (float) $gc_amounts[ $gc_default ];
									}
									if ( $gc_mode === Product::GIFTCARD_MODE_SINGLE && ! empty( $gc_amounts ) ) {
										// Amount input keeps the merchant value so the JS
										// handler knows what to bill when fields are typed,
										// but qty stays 0 until intent is signalled.
										$gc_amount0 = (float) $gc_amounts[0];
									}
									$gc_qty_value = ( $gc_mode === Product::GIFTCARD_MODE_MULTIPLE && $gc_default >= 0 ) ? 1 : 0;
								?>
									<div class="p4all-giftcard"
									     data-pid="<?php echo esc_attr( (string) $pid ); ?>"
									     data-free="<?php echo $gc_free ? '1' : '0'; ?>"
									     data-mode="<?php echo esc_attr( $gc_mode ); ?>">
										<?php if ( $gc_mode === Product::GIFTCARD_MODE_MULTIPLE && ! empty( $gc_amounts ) ) : ?>
											<?php // Reuses .p4all-donation-choices + .p4all-donation-btn
											      // so donation CSS applies (grey pill / hover / selected).
											      // .p4all-giftcard-choices adds the 3x2 grid layout.
											      // .p4all-giftcard-btn stays as the JS-hook class. ?>
											<div class="p4all-giftcard-choices p4all-donation-choices">
												<?php foreach ( $gc_amounts as $i => $amount ) : ?>
													<button type="button"
													        class="p4all-giftcard-btn p4all-donation-btn<?php echo $gc_default === (int) $i ? ' is-selected' : ''; ?>"
													        data-amount="<?php echo esc_attr( (string) (float) $amount ); ?>"
													        data-index="<?php echo esc_attr( (string) $i ); ?>">
														<?php echo esc_html( Currency::format( (float) $amount ) ); ?>
													</button>
												<?php endforeach; ?>
												<?php if ( $gc_free ) : ?>
													<div class="p4all-giftcard-free-input p4all-donation-free-input">
														<input type="text" inputmode="decimal"
														       class="p4all-giftcard-free-value p4all-donation-free-value"
														       placeholder="<?php esc_attr_e( 'Amount', 'pay4all-form' ); ?>">
														<code><?php echo esc_html( Currency::symbol() ); ?></code>
													</div>
												<?php endif; ?>
											</div>
										<?php elseif ( $gc_mode === Product::GIFTCARD_MODE_SINGLE ) : ?>
											<div class="p4all-giftcard-fixed">
												<strong><?php echo esc_html( Currency::format( $gc_amount0 ) ); ?></strong>
											</div>
										<?php elseif ( $gc_free ) : ?>
											<div class="p4all-giftcard-free-input p4all-donation-free-input" style="display:inline-flex;">
												<input type="text" inputmode="decimal"
												       class="p4all-giftcard-free-value p4all-donation-free-value"
												       placeholder="<?php esc_attr_e( 'Amount', 'pay4all-form' ); ?>">
												<code><?php echo esc_html( Currency::symbol() ); ?></code>
											</div>
										<?php endif; ?>

										<!-- Amount hidden input read by form.js gift-card handler on picks. -->
										<input type="hidden"
										       name="p4all_giftcard_amount[<?php echo esc_attr( (string) $pid ); ?>]"
										       class="p4all-giftcard-amount"
										       value="<?php echo esc_attr( (string) $gc_amount0 ); ?>">

										<!-- Gift-card-specific fields : sender, recipient, message. Recipient
										     e-mail is REQUIRED server-side (Validator rejects empty). Styling
										     is inherited from .p4all-giftcard-fields in form.css (column stack). -->
										<div class="p4all-giftcard-fields">
											<input type="text"
											       name="p4all_giftcard_fields[<?php echo esc_attr( (string) $pid ); ?>][sender_name]"
											       placeholder="<?php esc_attr_e( 'From (your name)', 'pay4all-form' ); ?>"
											       autocomplete="name">
											<input type="text"
											       name="p4all_giftcard_fields[<?php echo esc_attr( (string) $pid ); ?>][recipient_name]"
											       placeholder="<?php esc_attr_e( 'Recipient name', 'pay4all-form' ); ?>">
											<input type="email"
											       name="p4all_giftcard_fields[<?php echo esc_attr( (string) $pid ); ?>][recipient_email]"
											       placeholder="<?php esc_attr_e( 'Recipient e-mail', 'pay4all-form' ); ?>"
											       autocomplete="email">
											<textarea
											       name="p4all_giftcard_fields[<?php echo esc_attr( (string) $pid ); ?>][message]"
											       rows="3"
											       placeholder="<?php esc_attr_e( 'Personal message (optional)', 'pay4all-form' ); ?>"></textarea>
										</div>

										<?php // No qty widget : gift-cards are always qty=1 (same story as
										      // subscriptions). Ordering « several cards of the same amount »
										      // now means multiple checkouts (each captures its own recipient
										      // e-mail = distinct card code). The hidden p4all_products[pid]
										      // mirrors « amount is picked » : 1 as soon as a tier is picked,
										      // 0 otherwise so Validator drops the item. Kept in sync by the
										      // gift-card JS handler in form.js. ?>
										<input type="hidden"
										       name="p4all_products[<?php echo esc_attr( (string) $pid ); ?>]"
										       value="<?php echo esc_attr( (string) $gc_qty_value ); ?>"
										       class="p4all-qty-input p4all-giftcard-qty">
									</div>
								<?php elseif ( $ptype === Product::TYPE_DONATION ) :
									$don_amounts   = Product::donation_amounts( $pid );
									$don_default   = Product::donation_default_index( $pid );
									$don_free      = Product::donation_free_enabled( $pid );
									$don_qty_value = $don_default >= 0 ? 1 : 0;
									$don_amount    = $don_default >= 0 && isset( $don_amounts[ $don_default ] ) ? (float) $don_amounts[ $don_default ] : 0.0;
								?>
									<div class="p4all-donation" data-pid="<?php echo esc_attr( (string) $pid ); ?>" data-free="<?php echo $don_free ? '1' : '0'; ?>">
										<div class="p4all-donation-choices">
											<?php foreach ( $don_amounts as $i => $amount ) : ?>
												<button type="button"
												        class="p4all-donation-btn<?php echo $don_default === (int) $i ? ' is-selected' : ''; ?>"
												        data-amount="<?php echo esc_attr( (string) (float) $amount ); ?>"
												        data-index="<?php echo esc_attr( (string) $i ); ?>">
													<?php echo esc_html( Currency::format( (float) $amount ) ); ?>
												</button>
											<?php endforeach; ?>
											<?php if ( $don_free ) : ?>
												<div class="p4all-donation-free-input">
													<input type="text"
													       inputmode="decimal"
													       class="p4all-donation-free-value"
													       placeholder="<?php esc_attr_e( 'Amount', 'pay4all-form' ); ?>">
													<code><?php echo esc_html( Currency::symbol() ); ?></code>
												</div>
											<?php endif; ?>
										</div>
										<input type="hidden"
										       name="p4all_donation_amount[<?php echo esc_attr( (string) $pid ); ?>]"
										       class="p4all-donation-amount"
										       value="<?php echo esc_attr( (string) $don_amount ); ?>">
										<input type="hidden"
										       name="p4all_products[<?php echo esc_attr( (string) $pid ); ?>]"
										       value="<?php echo esc_attr( (string) $don_qty_value ); ?>"
										       class="p4all-qty-input">
									</div>
								<?php else : ?>
									<div class="p4all-product-price">
										<?php if ( $sale > 0 && $reg > 0 ) : ?>
											<del><?php echo esc_html( Currency::format( $reg ) ); ?></del>
											<strong><?php echo esc_html( Currency::format( $sale ) ); ?></strong>
										<?php else : ?>
											<strong><?php echo esc_html( Currency::format( $price ) ); ?></strong>
										<?php endif; ?>
									</div>
									<div class="p4all-qty">
										<input type="number" name="p4all_products[<?php echo esc_attr( $pid ); ?>]"
										       value="0" min="0" <?php if ( $max > 0 ) : ?>max="<?php echo esc_attr( $max ); ?>"<?php endif; ?>
										       step="<?php echo esc_attr( $step ); ?>"
										       inputmode="numeric" class="p4all-qty-input"
										       <?php disabled( $oos ); ?>>
										<span class="p4all-line-total" data-empty="—">—</span>
									</div>
								<?php endif; ?>
								<?php
								// Stock hint rendered here so it sits under
								// the qty input in both list + grid layouts.
								// Server-side pre-fill for SIMPLE products
								// with managed stock (variable products get
								// filled by the JS on load + on any pick).
								$hint_txt   = '';
								$hint_class = '';
								if ( $ptype !== Product::TYPE_VARIABLE
									&& Product::manages_stock( $pid )
									&& ! $oos ) {
									$stock_left = Product::stock_qty( $pid );
									if ( $stock_left > 0 && $stock_left <= 10 ) {
										if ( $stock_left === 1 ) {
											$hint_txt   = __( 'Last one in stock', 'pay4all-form' );
											$hint_class = ' is-last';
										} else {
											/* translators: %d = units left in stock */
											$hint_txt = sprintf( __( 'Only %d left in stock', 'pay4all-form' ), $stock_left );
										}
									}
								}
								?>
								<p class="p4all-stock-hint<?php echo esc_attr( $hint_class ); ?>"<?php echo $hint_txt === '' ? ' hidden' : ''; ?>><?php echo esc_html( $hint_txt ); ?></p>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php // Sticky footer for step 1 : keeps the running total, category
		// errors and « Suivant » button pinned to the bottom of the viewport
		// while the shopper scrolls the product list, so they can validate the
		// step from anywhere on the page. Styled from
		// `.p4all-step-products .p4all-products-footer` in form.css
		// (position: sticky, high z-index, opaque background). ?>
		<div class="p4all-products-footer">
			<?php if ( ! empty( $products ) ) : ?>
				<div class="p4all-product p4all-product-total" data-empty="<?php echo esc_attr( Currency::format( 0 ) ); ?>">
					<div class="p4all-product-total-label"><?php esc_html_e( 'Total', 'pay4all-form' ); ?></div>
					<div class="p4all-product-total-value"><?php echo esc_html( Currency::format( 0 ) ); ?></div>
				</div>
			<?php endif; ?>
			<div class="p4all-cat-errors" aria-live="polite"></div>
			<div class="p4all-min-order-error" role="alert" aria-live="polite" hidden></div>
			<p class="p4all-actions"><button type="button" class="p4all-next button button-primary"><?php esc_html_e( 'Next', 'pay4all-form' ); ?></button></p>
		</div>
	</div>

	<div class="p4all-step p4all-step-customer" data-step="<?php echo (int) $step_customer; ?>" hidden>
		<h3><?php esc_html_e( 'Your contact details', 'pay4all-form' ); ?></h3>
		<?php
		/**
		 * Companion-plugin injection point rendered just below the H3 of
		 * the coordonnées step. Pay4All Pro hooks it to print the "Vous
		 * avez déjà commandé ?" quick-login link + open the account popup.
		 *
		 * @param int $form_id
		 */
		do_action( 'p4all_customer_step_intro', (int) $form_id );
		?>
		<?php
		// URL-injected customer fields. Each accepted key from the request
		// query string ("?casier=44") either prefills a matching form field
		// (locked, non-editable) or falls into an "extra" bucket appended
		// after the standard loop. The global "?hide" flag switches every
		// injected input to type=hidden so the customer sees nothing at all
		// (but the value still travels through the submission and lands on
		// the order + email). Extraction + validation happens server-side
		// in Frontend\Shortcode::extract_injected_params().
		$injected_params = isset( $injected_params ) && is_array( $injected_params ) ? $injected_params : [];
		$hide_injected   = ! empty( $hide_injected );
		$injected_used   = []; // Keys that matched an existing form field.
		?>
		<div class="p4all-fields-grid">
		<?php foreach ( $fields as $f ) :
			$key      = $f['key'];
			$label    = $f['label'];
			$req      = ! empty( $f['required'] );
			$ph       = $f['placeholder'] ?? '';
			$help     = $f['help'] ?? '';
			$name     = 'p4all_fields[' . $key . ']';
			$req_attr = $req ? 'required' : '';
			$req_mark = $req ? ' <span class="p4all-req" aria-hidden="true">*</span>' : '';
			// Prefill from ?query string when the URL supplied this key.
			$injected_value = isset( $injected_params[ $key ] ) ? (string) $injected_params[ $key ] : null;
			if ( $injected_value !== null ) { $injected_used[ $key ] = true; }
			$field_locked   = $injected_value !== null;
			$field_hidden   = $field_locked && $hide_injected;
			// Desktop width picker (25/33/50/66/75/100 %). Default 100 for
			// legacy forms that predate the picker. Mobile always collapses
			// to 100 % via the CSS media query in form.css.
			$fw = isset( $f['width'] ) ? (int) $f['width'] : 100;
			if ( ! in_array( $fw, [ 25, 33, 50, 66, 75, 100 ], true ) ) { $fw = 100; }
			?>
			<div class="p4all-field p4all-field-<?php echo esc_attr( $f['type'] ); ?><?php echo $field_locked ? ' p4all-field-locked' : ''; ?>"
			     data-key="<?php echo esc_attr( $key ); ?>"
			     data-width="<?php echo esc_attr( (string) $fw ); ?>"
			     style="--p4all-fw:<?php echo esc_attr( (string) $fw ); ?>%"
			     <?php echo $field_hidden ? 'hidden' : ''; ?>>
				<?php switch ( $f['type'] ) :
					case 'paragraph': ?>
						<div class="p4all-paragraph"><?php echo wp_kses_post( $f['html'] ?? '' ); ?></div>
						<?php break;
					case 'divider': ?>
						<hr><?php if ( $label !== '' ) : ?><h4><?php echo esc_html( $label ); ?></h4><?php endif;
						break;
					case 'textarea': ?>
						<label><?php echo esc_html( $label ); ?><?php echo wp_kses( $req_mark, [ 'span' => [ 'class' => [], 'aria-hidden' => [] ] ] ); ?></label>
						<textarea name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $ph ); ?>" rows="3" <?php echo esc_attr( $req_attr ); ?>></textarea>
						<?php if ( $help !== '' ) : ?><span class="p4all-field-help"><?php echo esc_html( $help ); ?></span><?php endif;
						break;
					case 'select': ?>
						<label><?php echo esc_html( $label ); ?><?php echo wp_kses( $req_mark, [ 'span' => [ 'class' => [], 'aria-hidden' => [] ] ] ); ?></label>
						<select name="<?php echo esc_attr( $name ); ?>" <?php echo esc_attr( $req_attr ); ?>>
							<option value=""><?php esc_html_e( '— Choose —', 'pay4all-form' ); ?></option>
							<?php foreach ( $f['options'] as $opt ) : ?>
								<option value="<?php echo esc_attr( $opt ); ?>"><?php echo esc_html( $opt ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php if ( $help !== '' ) : ?><span class="p4all-field-help"><?php echo esc_html( $help ); ?></span><?php endif;
						break;
					case 'country':
						// Country picker : dynamic <option> list built from
						// Schema::commerce_countries() in the customer's own
						// language. Empty commerce_countries setting -> all
						// 249 countries are offered. The field is protected
						// (see Form::PROTECTED_KEYS) so the builder always
						// keeps it in the form.
						//
						// Two behaviours based on how many countries the
						// merchant ships to :
						//   - 1 country  : auto-select it, no "- Choose -"
						//                  placeholder (nothing to pick).
						//   - 2+ countries : force required so the customer
						//                  MUST pick one, even if the admin
						//                  left the field as optional.
						$country_lang_render = \Pay4All\Form\Domain\Language::current();
						$country_options     = \Pay4All\Form\Admin\Settings\Schema::commerce_countries( $country_lang_render );
						$country_count       = count( $country_options );
						$country_single      = $country_count === 1;
						// Multi-country picker is always required, single-country
						// stays as-is (the value is auto-picked so required has
						// no effect either way).
						$country_req_attr    = $country_count > 1 ? 'required' : $req_attr;
						$country_req_mark    = ( $country_count > 1 && ! $req )
							? ' <span class="p4all-req" aria-hidden="true">*</span>'
							: $req_mark;
						$country_default_iso = $country_single ? (string) array_key_first( $country_options ) : '';
						?>
						<label><?php echo esc_html( $label ); ?><?php echo wp_kses( $country_req_mark, [ 'span' => [ 'class' => [], 'aria-hidden' => [] ] ] ); ?></label>
						<?php
							// Multi-country pickers get a data attribute so form.js
							// can call the IP -> country AJAX endpoint and pre-select
							// the matching option. Single-country pickers already
							// have their only option selected server-side so no
							// detection is needed.
							$country_auto_attr = ( $country_count > 1 ) ? ' data-p4all-country-detect="1"' : '';
							?>
							<select name="<?php echo esc_attr( $name ); ?>" <?php echo esc_attr( $country_req_attr ); ?><?php echo $country_auto_attr; /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal string built above from a boolean, no user input. */ ?>>
							<?php if ( ! $country_single ) : ?>
								<option value=""><?php esc_html_e( '— Choose —', 'pay4all-form' ); ?></option>
							<?php endif; ?>
							<?php foreach ( $country_options as $iso2 => $country_name ) : ?>
								<option value="<?php echo esc_attr( $iso2 ); ?>" <?php selected( $country_default_iso, $iso2 ); ?>><?php echo esc_html( $country_name ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php if ( $help !== '' ) : ?><span class="p4all-field-help"><?php echo esc_html( $help ); ?></span><?php endif;
						break;
					case 'radio': ?>
						<fieldset><legend><?php echo esc_html( $label ); ?><?php echo wp_kses( $req_mark, [ 'span' => [ 'class' => [], 'aria-hidden' => [] ] ] ); ?></legend>
						<?php foreach ( $f['options'] as $opt ) : ?>
							<label><input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $opt ); ?>" <?php echo esc_attr( $req_attr ); ?>> <?php echo esc_html( $opt ); ?></label>
						<?php endforeach; ?>
						</fieldset>
						<?php if ( $help !== '' ) : ?><span class="p4all-field-help"><?php echo esc_html( $help ); ?></span><?php endif;
						break;
					case 'checkbox':
						// Acceptance-style checkboxes (« J'accepte les CGV »,
						// « Politique de confidentialité »...) : if the merchant
						// embedded an <a href="..."> in the label, extract the
						// URL, keep the text inline in the label, and append a
						// standalone « (read) » link at the end pointing to the
						// URL. This normalises the visual pattern across every
						// acceptance checkbox on the form.
						$p4all_acceptance_url   = '';
						$p4all_acceptance_label = (string) $label;
						if ( preg_match( '#<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#i', $p4all_acceptance_label, $p4all_m ) ) {
							$p4all_acceptance_url   = (string) $p4all_m[2];
							// Strip only the first <a>...</a> - keep its inner text.
							$p4all_acceptance_label = (string) preg_replace(
								'#<a\s[^>]*>(.*?)</a>#i',
								'$1',
								$p4all_acceptance_label,
								1
							);
						}
						// Fallback for the built-in « terms » checkbox : if the
						// merchant didn't embed a link in the label, we still
						// use the CGV page picked in the settings.
						if ( $p4all_acceptance_url === '' && $key === 'terms' && $terms_url ) {
							$p4all_acceptance_url = (string) $terms_url;
						}
						?>
						<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php echo esc_attr( $req_attr ); ?>><span class="p4all-acceptance-text"><?php
							echo wp_kses_post( $p4all_acceptance_label );
							if ( $p4all_acceptance_url !== '' ) :
								?> (<a class="p4all-terms-link" href="<?php echo esc_url( $p4all_acceptance_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'read', 'pay4all-form' ); ?></a>)<?php
							endif;
						?></span></label>
						<?php if ( $help !== '' ) : ?><span class="p4all-field-help"><?php echo esc_html( $help ); ?></span><?php endif;
						break;
					case 'checkbox_group': ?>
						<fieldset><legend><?php echo esc_html( $label ); ?><?php echo wp_kses( $req_mark, [ 'span' => [ 'class' => [], 'aria-hidden' => [] ] ] ); ?></legend>
						<?php foreach ( $f['options'] as $opt ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $opt ); ?>"> <?php echo esc_html( $opt ); ?></label>
						<?php endforeach; ?>
						</fieldset><?php
						break;
					case 'hidden': ?>
						<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="">
						<?php break;
					case 'date': ?>
						<label><?php echo esc_html( $label ); ?><?php echo wp_kses( $req_mark, [ 'span' => [ 'class' => [], 'aria-hidden' => [] ] ] ); ?></label>
						<input type="date" name="<?php echo esc_attr( $name ); ?>" <?php echo esc_attr( $req_attr ); ?>>
						<?php if ( $help !== '' ) : ?><span class="p4all-field-help"><?php echo esc_html( $help ); ?></span><?php endif;
						break;
					default:
						// The « npa » type is rendered as a plain text input
						// (browsers don't have a dedicated « postal code »
						// input) but carries a per-form id="pay4allshop_npa_<id>"
						// AND data-purpose="npa" so downstream JS (delivery
						// slot booking NPA check) can find it without hard-
						// coding the field key. The id used to be a global
						// « pay4allshop_npa » but that broke as soon as two
						// pay4all_form shortcodes lived on the same page :
						// duplicate ids are invalid HTML and every
						// `document.getElementById('pay4allshop_npa')` would
						// silently return the FIRST form's input, so the
						// second form's NPA gate consulted the wrong value.
						// The suffix restores per-form uniqueness ; the JS
						// now scopes its lookup via `form.querySelector(
						// 'input[data-purpose="npa"]')` which stays valid
						// regardless of the id shape. Falls through to the
						// generic renderer for every other type.
						$is_npa    = ( ( $f['type'] ?? '' ) === 'npa' );
						$html_type = $is_npa ? 'text' : (string) $f['type'];
						$purpose   = $is_npa ? ' data-purpose="npa" id="pay4allshop_npa_' . (int) $form_id . '"' : '';
						// URL-injected prefill : when the shortcode read a
						// matching key from the request, echo the value +
						// mark the input readonly (or flip it to hidden if
						// the ?hide flag was on).
						$inj_value_attr = $injected_value !== null ? ' value="' . esc_attr( $injected_value ) . '"' : '';
						$inj_lock_attr  = $field_locked  ? ' readonly' : '';
						if ( $field_hidden ) {
							$html_type = 'hidden';
						}
						?>
						<?php if ( ! $field_hidden ) : ?>
							<label><?php echo esc_html( $label ); ?><?php echo wp_kses( $req_mark, [ 'span' => [ 'class' => [], 'aria-hidden' => [] ] ] ); ?></label>
						<?php endif; ?>
						<input type="<?php echo esc_attr( $html_type ); ?>"
						       name="<?php echo esc_attr( $name ); ?>"
						       placeholder="<?php echo esc_attr( $ph ); ?>"
						       <?php echo $purpose; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static string built from literal above. ?>
						       <?php echo $inj_value_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() above. ?>
						       <?php echo $inj_lock_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static "readonly" or empty. ?>
						       <?php echo esc_attr( $req_attr ); ?>>
						<?php if ( ! $field_hidden && $help !== '' ) : ?><span class="p4all-field-help"><?php echo esc_html( $help ); ?></span><?php endif;
				endswitch; ?>
			</div>
		<?php endforeach; ?>

		<?php
		// URL-injected fields that didn't match any declared form key are
		// appended at the end of the coordonnées grid as their own row.
		// Visible mode: readonly text input with a capitalised label + name.
		// Hidden mode: plain <input type=hidden> without a wrapper label.
		foreach ( $injected_params as $inj_key => $inj_val ) :
			if ( isset( $injected_used[ $inj_key ] ) ) { continue; }
			if ( $hide_injected ) : ?>
				<input type="hidden" name="p4all_fields[<?php echo esc_attr( $inj_key ); ?>]" value="<?php echo esc_attr( (string) $inj_val ); ?>">
			<?php else :
				// Human label = « Casier » from « casier », « Casier bis » from
				// « casier_bis ». Merchant can override by declaring a real
				// form field with the same key (path A).
				$inj_label = ucfirst( str_replace( [ '_', '-' ], ' ', (string) $inj_key ) );
				?>
				<div class="p4all-field p4all-field-text p4all-field-locked"
				     data-key="<?php echo esc_attr( $inj_key ); ?>"
				     data-width="100"
				     style="--p4all-fw:100%">
					<label><?php echo esc_html( $inj_label ); ?></label>
					<input type="text"
					       name="p4all_fields[<?php echo esc_attr( $inj_key ); ?>]"
					       value="<?php echo esc_attr( (string) $inj_val ); ?>"
					       readonly>
				</div>
			<?php endif;
		endforeach;
		?>
		</div><!-- /.p4all-fields-grid -->

		<?php
		// BC integration point kept in place so third-party plugins that already
		// hook `p4all_form_customer_step_before_actions` (any plugin other than
		// pay4all-age) keep working. pay4all-age itself has been moved to the
		// dedicated KYC step further down.
		do_action( 'p4all_form_customer_step_before_actions', $form_id, $products );
		?>

		<p class="p4all-remember-me">
			<label>
				<input type="checkbox" name="p4all_remember_me" value="1">
				<?php esc_html_e( 'Remember my information for my next order', 'pay4all-form' ); ?>
			</label>
		</p>

		<p class="p4all-actions">
			<button type="button" class="p4all-prev button"><?php esc_html_e( 'Previous', 'pay4all-form' ); ?></button>
			<button type="button" class="p4all-next button button-primary"><?php esc_html_e( 'Next', 'pay4all-form' ); ?></button>
		</p>

		<?php
		// BC integration point (see note above).
		do_action( 'p4all_form_customer_step_after_actions', $form_id, $products );
		?>
	</div>

	<?php if ( $step_kyc ) : ?>
	<div class="p4all-step p4all-step-kyc" data-step="<?php echo (int) $step_kyc; ?>" hidden>
		<h3><?php esc_html_e( 'Age verification', 'pay4all-form' ); ?></h3>
		<?php
		// Integration point : companion plugins (pay4all-age) render their KYC
		// panel here — photos recto/verso, QR-code cross-device capture, live
		// polling until the required slots are filled. This step only exists
		// when the `p4all_form_has_kyc_step` filter returned true above.
		do_action( 'p4all_form_kyc_step_content', $form_id, $products );
		?>

		<p class="p4all-actions">
			<button type="button" class="p4all-prev button"><?php esc_html_e( 'Previous', 'pay4all-form' ); ?></button>
			<button type="button" class="p4all-next button button-primary"><?php esc_html_e( 'Next', 'pay4all-form' ); ?></button>
		</p>

		<?php
		// Integration point : right below the buttons. Used for the persistent
		// Â« Documents reçus Â» green banner that stays visible when the panel
		// scrolls out of view.
		do_action( 'p4all_form_kyc_step_after_actions', $form_id, $products );
		?>
	</div>
	<?php endif; ?>

	<?php if ( ! empty( $deliveries ) ) : ?>
		<?php
		// Pre-select the first usable method (no_delivery excluded). Mirrors
		// the payment-step behaviour so the customer never lands on a step
		// with nothing checked.
		$delivery_choices = array_values( array_filter(
			$deliveries,
			static function ( $d ) { return DeliveryMethod::type( $d->ID ) !== 'no_delivery'; }
		) );
		$first_delivery_id = ! empty( $delivery_choices ) ? (int) $delivery_choices[0]->ID : 0;
		?>
	<div class="p4all-step" data-step="<?php echo (int) $step_delivery; ?>" hidden>
		<h3><?php esc_html_e( 'Delivery method', 'pay4all-form' ); ?></h3>
		<div class="p4all-deliveries">
		<?php
		// Slot-booking config is per-form (global settings), so we compute it
		// ONCE outside the delivery loop and inject a copy into every slot-
		// enabled mode's picker. Duplicating the JSON blob is trivially cheap
		// and keeps the JS simple (no cross-referencing needed).
		$slot_booking_cfg = DeliveryMethod::slot_booking_config();
		// JSON string is left raw here ; each usage site calls esc_attr()
		// directly so wp.org's automated review can see the escaping call
		// next to the output (static analysers don't follow variables).
		$slot_cfg_json    = (string) wp_json_encode( $slot_booking_cfg );
		?>
		<?php foreach ( $deliveries as $d ) :
			$type = DeliveryMethod::type( $d->ID );
			if ( $type === 'no_delivery' ) { continue; }
			$desc  = DeliveryMethod::description_l10n( $d->ID );
			$title = DeliveryMethod::display_title( $d->ID );
			$slot  = DeliveryMethod::has_slot_booking( (int) $d->ID );
			// Per-mode NPA allow-list, only meaningful when the merchant
			// opted into « Livraison à certains lieux » for this mode.
			// Empty array under the flag = merchant convention « no
			// restriction, visible everywhere ». JSON-encoded so form.js
			// can Array.indexOf() against it directly.
			$loc_filter = DeliveryMethod::has_location_filter( (int) $d->ID );
			$mode_npas  = $loc_filter ? DeliveryMethod::allowed_npas( (int) $d->ID ) : [];
			$mode_npas_json = (string) wp_json_encode( array_values( $mode_npas ) );
			// Per-mode country whitelist. Empty array under the flag =
			// merchant convention "no restriction". JSON-encoded so form.js
			// can indexOf() the ISO2 code directly.
			$country_filter      = DeliveryMethod::has_country_filter( (int) $d->ID );
			$mode_countries      = $country_filter ? DeliveryMethod::allowed_countries( (int) $d->ID ) : [];
			$mode_countries_json = (string) wp_json_encode( array_values( $mode_countries ) );
			?>
			<label class="p4all-delivery<?php echo $slot ? ' p4all-delivery--slot' : ''; ?>"
			       data-id="<?php echo esc_attr( $d->ID ); ?>"
			       data-slot-booking="<?php echo $slot ? '1' : '0'; ?>"
			       data-location-filter="<?php echo $loc_filter ? '1' : '0'; ?>"
			       data-allowed-npas="<?php echo esc_attr( $mode_npas_json ); ?>"
			       data-country-filter="<?php echo $country_filter ? '1' : '0'; ?>"
			       data-allowed-countries="<?php echo esc_attr( $mode_countries_json ); ?>">
				<input type="radio" name="p4all_delivery_id" value="<?php echo esc_attr( $d->ID ); ?>" required <?php checked( $first_delivery_id, (int) $d->ID ); ?>>
				<span class="p4all-delivery-title"><?php echo esc_html( $title ); ?></span>
				<span class="p4all-delivery-price"></span>
				<?php if ( $desc !== '' ) : ?><span class="p4all-delivery-desc"><?php echo nl2br( esc_html( $desc ) ); ?></span><?php endif; ?>
				<?php // Filled by form.js on any NPA change when this mode has
				      // has_location_filter=1 AND the customer's zip doesn't
				      // match the mode's own allow-list. Hidden by default. ?>
				<span class="p4all-delivery-unavailable" hidden></span>
				<?php if ( $slot ) : ?>
					<?php
					// Per-mode date + time picker. Every slot-booking mode
					// carries its own picker block ; form.js keeps the inputs
					// of non-checked modes `disabled` so only the active mode
					// submits its values (PHP receives a single date + time).
					// The inputs also stopPropagation on click so typing
					// inside them doesn't toggle the parent label's radio.
					?>
					<div class="p4all-delivery-slot" hidden aria-live="polite"
					     data-config="<?php echo esc_attr( $slot_cfg_json ); ?>">
						<div class="p4all-delivery-slot-fields">
							<div class="p4all-slot-cal-wrap">
								<span class="p4all-slot-cal-label"><?php esc_html_e( 'Delivery date', 'pay4all-form' ); ?></span>
								<?php
								// Custom calendar : native <input type=date>
								// can't visually gray out closed days / holidays /
								// dates before the merchant's notice period.
								// The trigger button opens a popup calendar
								// (rendered by form.js `renderCalendarInto`)
								// that grays out unavailable days. The picked
								// date lives in the hidden input so PHP +
								// Validator keep receiving the same field
								// name (`p4all_delivery_slot_date`) unchanged.
								?>
								<button type="button"
								        class="p4all-slot-date-trigger"
								        aria-haspopup="dialog"
								        aria-expanded="false"
								        disabled>
									<span class="p4all-slot-date-label"><?php esc_html_e( 'Choisir une date', 'pay4all-form' ); ?></span>
									<span class="p4all-slot-date-caret" aria-hidden="true">▾</span>
								</button>
								<input type="hidden"
								       name="p4all_delivery_slot_date"
								       class="p4all-slot-date-hidden"
								       disabled>
								<div class="p4all-slot-cal-popup" hidden role="dialog">
									<div class="p4all-slot-cal"></div>
								</div>
							</div>
							<?php
							// NOT a <label> — the enclosing .p4all-delivery is
							// already a <label>, and HTML forbids nested labels.
							// Browsers auto-close the outer label the moment
							// they see a nested one, wrecking the DOM tree
							// (mode B ends up rendered « inside » mode A and
							// stops being clickable). A <div> with a sibling
							// <span> caption keeps the same visual result
							// without corrupting the parser.
							?>
							<div class="p4all-slot-time-wrap">
								<span><?php esc_html_e( 'Delivery time', 'pay4all-form' ); ?></span>
								<select name="p4all_delivery_slot_time" disabled>
									<option value=""><?php esc_html_e( '— Choose a date —', 'pay4all-form' ); ?></option>
								</select>
							</div>
						</div>
						<p class="p4all-delivery-slot-error" hidden role="alert"></p>
					</div>
				<?php endif; ?>
			</label>
		<?php endforeach; ?>
		</div>

		<p class="p4all-actions">
			<button type="button" class="p4all-prev button"><?php esc_html_e( 'Previous', 'pay4all-form' ); ?></button>
			<button type="button" class="p4all-next button button-primary"><?php esc_html_e( 'Next', 'pay4all-form' ); ?></button>
		</p>
	</div>
	<?php endif; ?>

	<?php if ( ! empty( $methods ) ) : ?>
		<?php $first_method_key = array_key_first( $methods ); ?>
	<div class="p4all-step p4all-step-payment" data-step="<?php echo (int) $step_payment; ?>" hidden>
		<h3><?php esc_html_e( 'Payment method', 'pay4all-form' ); ?></h3>
		<div class="p4all-methods">
		<?php foreach ( $methods as $key => $m ) : ?>
			<label class="p4all-method" data-key="<?php echo esc_attr( $key ); ?>">
				<input type="radio" name="p4all_payment_method" value="<?php echo esc_attr( $key ); ?>" required <?php checked( $first_method_key, $key ); ?>>
				<span class="p4all-method-title"><?php echo esc_html( $m['label'] ?? $key ); ?></span>
				<?php if ( ! empty( $m['description'] ) ) : ?>
					<?php // Preserve merchant newlines (bank transfer IBAN / BIC /
					// beneficiary are typed on their own lines). nl2br is required
					// because Shortcode::render() strips all \n from the buffered
					// HTML before returning ; without it, white-space:pre-wrap has
					// nothing to display multi-line-style. esc_html runs first for
					// quoting, then nl2br injects trusted <br>. ?>
					<span class="p4all-method-desc"><?php echo nl2br( esc_html( $m['description'] ) ); ?></span>
				<?php endif; ?>
			</label>
		<?php endforeach; ?>
		</div>
		<p class="p4all-actions">
			<button type="button" class="p4all-prev button"><?php esc_html_e( 'Previous', 'pay4all-form' ); ?></button>
			<button type="button" class="p4all-next button button-primary"><?php esc_html_e( 'Next', 'pay4all-form' ); ?></button>
		</p>
	</div>
	<?php endif; ?>

	<div class="p4all-step p4all-step-summary" data-step="<?php echo (int) $step_summary; ?>" hidden>
		<h3><?php esc_html_e( 'Summary', 'pay4all-form' ); ?></h3>
		<div class="p4all-summary"></div>
		<?php
		// Promo-code input sits BETWEEN the recap table and the
		// Confirm / Previous buttons - matches the checkout convention
		// « I first see what I'm paying, then I try a code, then I
		// confirm ». Hidden by inline style when no active code applies
		// to this form (has_promo=false in the js_data bundle) ;
		// form.js flips the display via `.p4all-promo[hidden]` once
		// it reads the has_promo flag.
		?>
		<?php
		// URL-injected promo code ("?code=SUMMER25") — prefills the input
		// so the customer lands on the form with the code already in
		// place. form.js watches for a preloaded value and auto-clicks
		// Apply once the widget is bound.
		$promo_prefill = isset( $injected_promo_code ) ? (string) $injected_promo_code : '';
		?>
		<div class="p4all-promo" <?php echo empty( $js_data['has_promo'] ) ? 'hidden' : ''; ?> data-preapply="<?php echo esc_attr( $promo_prefill !== '' ? '1' : '' ); ?>">
			<label for="p4all_promo_code_<?php echo (int) $form_id; ?>" class="p4all-promo-label">
				<?php esc_html_e( 'Promo code or gift card', 'pay4all-form' ); ?>
			</label>
			<div class="p4all-promo-row">
				<input type="text"
				       id="p4all_promo_code_<?php echo (int) $form_id; ?>"
				       class="p4all-promo-input"
				       autocomplete="off"
				       spellcheck="false"
				       maxlength="64"
				       style="text-transform:uppercase;letter-spacing:.05em;font-family:monospace;"
				       value="<?php echo esc_attr( $promo_prefill ); ?>"
				       placeholder="<?php esc_attr_e( 'Enter your promo code or gift card', 'pay4all-form' ); ?>">
				<button type="button" class="p4all-promo-apply button">
					<?php esc_html_e( 'Apply', 'pay4all-form' ); ?>
				</button>
				<button type="button" class="p4all-promo-remove button" hidden>
					<?php esc_html_e( 'Remove', 'pay4all-form' ); ?>
				</button>
			</div>
			<div class="p4all-promo-feedback" aria-live="polite"></div>
			<?php // form.js fills this hidden input from the AJAX
			      // response so Submission.php receives the canonical
			      // code without trusting the customer-typed casing.
			      // Empty value = no code applied. ?>
			<input type="hidden" name="p4all_promo_code" value="">
		</div>
		<div class="p4all-errors" aria-live="polite"></div>
		<p class="p4all-actions">
			<button type="button" class="p4all-prev button"><?php esc_html_e( 'Previous', 'pay4all-form' ); ?></button>
			<button type="submit" class="p4all-submit button button-primary"><?php esc_html_e( 'Confirm order', 'pay4all-form' ); ?></button>
		</p>
	</div>
</form>
</div><!-- .p4all-form-wrap -->
