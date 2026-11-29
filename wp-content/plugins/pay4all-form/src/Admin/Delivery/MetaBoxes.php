<?php
namespace Pay4All\Form\Admin\Delivery;

use Pay4All\Form\PostTypes;
use Pay4All\Form\Domain\DeliveryMethod;
use Pay4All\Form\Services\Currency;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MetaBoxes {

	public const NONCE = 'p4all_delivery_save';

	public static function register() : void {
		add_action( 'add_meta_boxes', [ self::class, 'add_boxes' ] );
		add_action( 'save_post_' . PostTypes::DELIVERY, [ self::class, 'save' ], 10, 2 );
		add_filter( 'manage_' . PostTypes::DELIVERY . '_posts_columns', [ self::class, 'columns' ] );
		add_action( 'manage_' . PostTypes::DELIVERY . '_posts_custom_column', [ self::class, 'render_column' ], 10, 2 );
		add_action( 'admin_notices', [ self::class, 'render_activation_reminder' ] );
	}

	/**
	 * Permanent reminder shown at the top of every delivery post edit /
	 * create screen (both post-new.php?post_type=p4all_delivery and
	 * post.php?post=X&action=edit for a p4all_delivery). Also visible after
	 * save because WordPress re-renders admin_notices on the reload.
	 * A merchant who forgets to tick the mode in Forms > Deliveries won't
	 * see the new mode on their public form ; this notice avoids that
	 * silent oops.
	 */
	public static function render_activation_reminder() : void {
		if ( ! function_exists( 'get_current_screen' ) ) { return; }
		$screen = get_current_screen();
		if ( ! $screen ) { return; }
		if ( $screen->post_type !== PostTypes::DELIVERY ) { return; }
		if ( $screen->base !== 'post' ) { return; } // only the edit / new screens.
		?>
		<div class="notice notice-info" style="border-left-color:#7F56D9;">
			<p style="margin:.5em 0;">
				<strong><?php esc_html_e( 'Reminder:', 'pay4all-form' ); ?></strong>
				<?php esc_html_e( 'Remember to enable this delivery mode in your form (Forms > edit form > Deliveries block).', 'pay4all-form' ); ?>
			</p>
		</div>
		<?php
	}

	public static function add_boxes() : void {
		add_meta_box(
			'p4all_delivery_data',
			__( 'Delivery method settings', 'pay4all-form' ),
			[ self::class, 'render_box' ],
			PostTypes::DELIVERY,
			'normal',
			'high'
		);
	}

	public static function render_box( \WP_Post $post ) : void {
		wp_nonce_field( self::NONCE, '_p4all_delivery_nonce' );
		$type        = DeliveryMethod::type( $post->ID );
		$price       = DeliveryMethod::price( $post->ID );
		$free_from   = DeliveryMethod::free_from( $post->ID );
		$address     = DeliveryMethod::address( $post->ID );
		$instruct    = DeliveryMethod::instructions( $post->ID );
		$currency    = Currency::symbol();
		// Merchant-chosen decimal separator (Réglages › Devise). Formatting the
		// input with it (rather than number_format_i18n() which uses the WP
		// locale) so a French site with '.' configured actually renders '.'.
		$p4a_dec_sep = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'currency_dec_sep', '.' );

		$languages = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'languages', [] );
		$languages = array_values( array_intersect( $languages, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES ) );
		if ( empty( $languages ) ) { $languages = \Pay4All\Form\Admin\Settings\Schema::default_languages(); }
		$lang_labels = [
			'fr' => __( 'French', 'pay4all-form' ),
			'de' => __( 'German', 'pay4all-form' ),
			'it' => __( 'Italian',  'pay4all-form' ),
			'en' => __( 'English',  'pay4all-form' ),
		];
		$titles    = DeliveryMethod::display_titles( $post->ID );
		$descs     = DeliveryMethod::descriptions( $post->ID );
		$addresses = DeliveryMethod::addresses( $post->ID );
		$instructs = DeliveryMethod::instructions_all( $post->ID );
		// Legacy fallback: when no per-language override has been saved
		// yet, pre-fill the primary language pane with the legacy single
		// value so the merchant doesn't have to retype it.
		if ( empty( $descs ) ) {
			$legacy = DeliveryMethod::description( $post->ID );
			if ( $legacy !== '' ) { $descs[ $languages[0] ] = $legacy; }
		}
		if ( empty( $addresses ) && $address !== '' ) {
			$addresses[ $languages[0] ] = $address;
		}
		if ( empty( $instructs ) && $instruct !== '' ) {
			$instructs[ $languages[0] ] = $instruct;
		}
		// Technical settings (Type + Price + Free-from) come first so the
		// merchant picks the delivery type before writing the customer-facing
		// texts (the type drives which price fields matter). The per-language
		// title / description block sits right below.
		?>
		<table class="form-table" style="margin-top:0;">
			<tr>
				<th><label for="p4all_delivery_type"><?php esc_html_e( 'Type', 'pay4all-form' ); ?></label></th>
				<td>
					<select id="p4all_delivery_type" name="p4all_delivery_type">
						<option value="pickup"            <?php selected( $type, 'pickup' ); ?>><?php esc_html_e( 'Pick up at an address', 'pay4all-form' ); ?></option>
						<option value="free"              <?php selected( $type, 'free' ); ?>><?php esc_html_e( 'Free delivery', 'pay4all-form' ); ?></option>
						<option value="free_from_amount"  <?php selected( $type, 'free_from_amount' ); ?>><?php esc_html_e( 'Free delivery over an amount', 'pay4all-form' ); ?></option>
						<option value="flat_rate"         <?php selected( $type, 'flat_rate' ); ?>><?php esc_html_e( 'Flat-rate shipping', 'pay4all-form' ); ?></option>
						<option value="rate_table"        <?php selected( $type, 'rate_table' ); ?>><?php esc_html_e( 'Rate table', 'pay4all-form' ); ?></option>
						<option value="no_delivery"       <?php selected( $type, 'no_delivery' ); ?>><?php esc_html_e( 'No delivery', 'pay4all-form' ); ?></option>
					</select>
				</td>
			</tr>
			<tr class="p4all-delivery-price-row">
				<th><label for="p4all_delivery_price"><?php esc_html_e( 'Price', 'pay4all-form' ); ?></label></th>
				<td><input id="p4all_delivery_price" type="text" inputmode="decimal" name="p4all_delivery_price" value="<?php echo esc_attr( number_format( $price, 2, $p4a_dec_sep, '' ) ); ?>" style="width:120px;"> <code><?php echo esc_html( $currency ); ?></code></td>
			</tr>
			<tr class="p4all-delivery-freefrom-row">
				<th><label for="p4all_delivery_free_from"><?php esc_html_e( 'Free from', 'pay4all-form' ); ?></label></th>
				<td><input id="p4all_delivery_free_from" type="text" inputmode="decimal" name="p4all_delivery_free_from" value="<?php echo esc_attr( number_format( $free_from, 2, $p4a_dec_sep, '' ) ); ?>" style="width:120px;"> <code><?php echo esc_html( $currency ); ?></code></td>
			</tr>
		</table>

		<h3 style="margin-top:28px;"><?php esc_html_e( 'Title & description (per language)', 'pay4all-form' ); ?></h3>
		<p class="description" style="margin-bottom:12px;">
			<?php esc_html_e( 'Enter the name and description shown to the customer for each enabled language. The version in the site\'s active language is selected automatically (WPML / Polylang compatible).', 'pay4all-form' ); ?>
		</p>

		<div id="p4all_delivery_i18n">
			<div class="p4all-delivery-i18n-tabs">
				<?php foreach ( $languages as $i => $code ) :
					$lbl = $lang_labels[ $code ] ?? strtoupper( $code ); ?>
					<div class="p4all-delivery-i18n-tab <?php echo $i === 0 ? 'is-active' : ''; ?>" data-target="p4all-delivery-pane-<?php echo esc_attr( $code ); ?>">
						<?php echo esc_html( $lbl ); ?><small>(<?php echo esc_html( $code ); ?>)</small>
					</div>
				<?php endforeach; ?>
			</div>

			<?php foreach ( $languages as $i => $code ) :
				// Per-type built-in defaults for this language (English source
				// routed through gettext). Used as `placeholder=""` on every
				// field AND as prefilled `value=""` when the merchant hasn't
				// saved anything yet, so a brand-new pickup / free / flat-rate
				// mode starts with a sensible customer-facing copy the merchant
				// can tweak or leave as-is.
				$type_defaults = DeliveryMethod::type_defaults_for( $type, $code );
				$title_val   = $titles[ $code ]    ?? '';
				$desc_val    = $descs[ $code ]     ?? '';
				$address_val = $addresses[ $code ] ?? '';
				$instruct_val= $instructs[ $code ] ?? '';
				// Prefill value with the type default when nothing saved yet,
				// but ONLY on a brand-new post (auto-draft) — editing an
				// existing delivery must not resurrect a default the merchant
				// deliberately blanked.
				$is_new = in_array( $post->post_status, [ 'auto-draft', 'draft' ], true )
					&& empty( array_filter( [ $title_val, $desc_val, $address_val, $instruct_val ] ) );
				if ( $is_new ) {
					if ( $title_val    === '' ) { $title_val    = $type_defaults['title']; }
					if ( $desc_val     === '' ) { $desc_val     = $type_defaults['description']; }
					if ( $address_val  === '' ) { $address_val  = $type_defaults['address']; }
					if ( $instruct_val === '' ) { $instruct_val = $type_defaults['instructions']; }
				}
				?>
				<div id="p4all-delivery-pane-<?php echo esc_attr( $code ); ?>"
				     class="p4all-delivery-i18n-pane <?php echo $i === 0 ? 'is-active' : ''; ?>"
				     data-lang="<?php echo esc_attr( $code ); ?>">
					<p>
						<label for="p4all_delivery_display_title_<?php echo esc_attr( $code ); ?>">
							<?php esc_html_e( 'Delivery method name (shown to customer)', 'pay4all-form' ); ?>
						</label>
						<input type="text"
						       id="p4all_delivery_display_title_<?php echo esc_attr( $code ); ?>"
						       name="p4all_delivery_display_title[<?php echo esc_attr( $code ); ?>]"
						       value="<?php echo esc_attr( $title_val ); ?>"
						       placeholder="<?php echo esc_attr( $type_defaults['title'] ?: $post->post_title ); ?>"
						       data-p4all-default-title="1">
					</p>
					<p style="margin-top:14px;">
						<label for="p4all_delivery_description_i18n_<?php echo esc_attr( $code ); ?>">
							<?php esc_html_e( 'Description (shown under the method name)', 'pay4all-form' ); ?>
						</label>
						<textarea id="p4all_delivery_description_i18n_<?php echo esc_attr( $code ); ?>"
						          name="p4all_delivery_description_i18n[<?php echo esc_attr( $code ); ?>]"
						          rows="3"
						          placeholder="<?php echo esc_attr( $type_defaults['description'] ); ?>"
						          data-p4all-default-description="1"><?php echo esc_textarea( $desc_val ); ?></textarea>
					</p>
					<p class="p4all-delivery-address-row" style="margin-top:14px;">
						<label for="p4all_delivery_address_i18n_<?php echo esc_attr( $code ); ?>">
							<?php esc_html_e( 'Pickup address', 'pay4all-form' ); ?>
						</label>
						<textarea id="p4all_delivery_address_i18n_<?php echo esc_attr( $code ); ?>"
						          name="p4all_delivery_address_i18n[<?php echo esc_attr( $code ); ?>]"
						          rows="3" class="large-text"
						          placeholder="<?php echo esc_attr( $type_defaults['address'] ); ?>"
						          data-p4all-default-address="1"><?php echo esc_textarea( $address_val ); ?></textarea>
					</p>
					<p style="margin-top:14px;">
						<label for="p4all_delivery_instructions_i18n_<?php echo esc_attr( $code ); ?>">
							<?php esc_html_e( 'Instructions', 'pay4all-form' ); ?>
						</label>
						<textarea id="p4all_delivery_instructions_i18n_<?php echo esc_attr( $code ); ?>"
						          name="p4all_delivery_instructions_i18n[<?php echo esc_attr( $code ); ?>]"
						          rows="3" class="large-text"
						          placeholder="<?php echo esc_attr( $type_defaults['instructions'] ); ?>"
						          data-p4all-default-instructions="1"><?php echo esc_textarea( $instruct_val ); ?></textarea>
						<span class="description"><?php esc_html_e( 'Shown to the customer after ordering.', 'pay4all-form' ); ?></span>
					</p>
				</div>
			<?php endforeach; ?>
		</div>

		<?php // Tab switching auto-bound by assets/admin/js/admin.js via P4allAdmin.bindTabs(). ?>

		<?php
		// Rate table (type = 'rate_table'). Section shown only when the Type
		// select is on 'rate_table' - bindDeliveryType() toggles the wrapper
		// via CSS. Each tier is [from, to, price]; on save the priciest tier
		// with `from <= cart_value` wins.
		$rate_basis = DeliveryMethod::rate_basis( (int) $post->ID );
		$rate_tiers = DeliveryMethod::rate_tiers( (int) $post->ID );
		if ( empty( $rate_tiers ) ) {
			// Seed a single blank row so the UI never renders an empty <tbody>.
			$rate_tiers = [ [ 'from' => 0, 'to' => 0, 'price' => 0 ] ];
		}
		$weight_unit = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'weight_unit', 'kg' );
		?>
		<div class="p4all-delivery-rate-table" style="<?php echo $type === 'rate_table' ? '' : 'display:none;'; ?>margin-top:24px;">
			<h3 style="margin-top:0;"><?php esc_html_e( 'Rate table', 'pay4all-form' ); ?></h3>
			<p class="description" style="margin-bottom:12px;">
				<?php esc_html_e( 'Shipping price is picked from the tier that matches the cart value. The tier with the highest starting bound less than or equal to the cart value wins - beyond the last tier the last price applies.', 'pay4all-form' ); ?>
			</p>

			<table class="form-table" style="margin-top:0;">
				<tr>
					<th><label for="p4all_delivery_rate_basis"><?php esc_html_e( 'Based on', 'pay4all-form' ); ?></label></th>
					<td>
						<select id="p4all_delivery_rate_basis" name="p4all_delivery_rate_basis">
							<option value="weight"   <?php selected( $rate_basis, 'weight' ); ?>><?php esc_html_e( 'Cart weight', 'pay4all-form' ); ?></option>
							<option value="amount"   <?php selected( $rate_basis, 'amount' ); ?>><?php esc_html_e( 'Order amount', 'pay4all-form' ); ?></option>
							<option value="quantity" <?php selected( $rate_basis, 'quantity' ); ?>><?php esc_html_e( 'Number of items', 'pay4all-form' ); ?></option>
						</select>
					</td>
				</tr>
			</table>

			<table class="widefat striped p4all-delivery-tiers-table" style="max-width:680px;">
				<thead>
					<tr>
						<th style="width:30%;">
							<span data-p4all-rate-label="from">
								<?php /* translators: %s = weight unit (kg or lb) */ ?>
								<span class="p4all-rate-label-weight"   style="<?php echo $rate_basis === 'weight'   ? '' : 'display:none;'; ?>"><?php echo esc_html( sprintf( __( 'From (%s)', 'pay4all-form' ), $weight_unit ) ); ?></span>
								<?php /* translators: %s = currency symbol (e.g. « CHF ») */ ?>
								<span class="p4all-rate-label-amount"   style="<?php echo $rate_basis === 'amount'   ? '' : 'display:none;'; ?>"><?php echo esc_html( sprintf( __( 'From (%s)', 'pay4all-form' ), $currency ) ); ?></span>
								<span class="p4all-rate-label-quantity" style="<?php echo $rate_basis === 'quantity' ? '' : 'display:none;'; ?>"><?php esc_html_e( 'From (items)', 'pay4all-form' ); ?></span>
							</span>
						</th>
						<th style="width:30%;">
							<span data-p4all-rate-label="to">
								<?php /* translators: %s = weight unit (kg or lb) */ ?>
								<span class="p4all-rate-label-weight"   style="<?php echo $rate_basis === 'weight'   ? '' : 'display:none;'; ?>"><?php echo esc_html( sprintf( __( 'To (%s)', 'pay4all-form' ), $weight_unit ) ); ?></span>
								<?php /* translators: %s = currency symbol (e.g. « CHF ») */ ?>
								<span class="p4all-rate-label-amount"   style="<?php echo $rate_basis === 'amount'   ? '' : 'display:none;'; ?>"><?php echo esc_html( sprintf( __( 'To (%s)', 'pay4all-form' ), $currency ) ); ?></span>
								<span class="p4all-rate-label-quantity" style="<?php echo $rate_basis === 'quantity' ? '' : 'display:none;'; ?>"><?php esc_html_e( 'To (items)', 'pay4all-form' ); ?></span>
							</span>
						</th>
						<?php /* translators: %s = currency symbol (e.g. « CHF ») */ ?>
						<th style="width:30%;"><?php echo esc_html( sprintf( __( 'Price (%s)', 'pay4all-form' ), $currency ) ); ?></th>
						<th style="width:10%;"></th>
					</tr>
				</thead>
				<tbody id="p4all-delivery-tiers-body">
					<?php foreach ( $rate_tiers as $ti => $tier ) : ?>
						<tr class="p4all-delivery-tier-row">
							<td><input type="text" inputmode="decimal" name="p4all_delivery_rate_tiers[<?php echo (int) $ti; ?>][from]"  value="<?php echo esc_attr( number_format( (float) $tier['from'],  3, $p4a_dec_sep, '' ) ); ?>" style="width:100%;"></td>
							<td><input type="text" inputmode="decimal" name="p4all_delivery_rate_tiers[<?php echo (int) $ti; ?>][to]"    value="<?php echo esc_attr( number_format( (float) $tier['to'],    3, $p4a_dec_sep, '' ) ); ?>" style="width:100%;"></td>
							<td><input type="text" inputmode="decimal" name="p4all_delivery_rate_tiers[<?php echo (int) $ti; ?>][price]" value="<?php echo esc_attr( number_format( (float) $tier['price'], 2, $p4a_dec_sep, '' ) ); ?>" style="width:100%;"></td>
							<td style="text-align:center;"><button type="button" class="button-link p4all-delivery-tier-del" style="color:#a00;" aria-label="<?php esc_attr_e( 'Remove tier', 'pay4all-form' ); ?>">×</button></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p style="margin-top:8px;">
				<button type="button" class="button" id="p4all-delivery-tier-add">
					<?php esc_html_e( '+ Add a tier', 'pay4all-form' ); ?>
				</button>
			</p>
		</div>
		<?php
		// Expose the full [ type ][ lang ][ field ] defaults matrix to JS so
		// bindDeliveryType() can rewrite value + placeholder of every i18n
		// pane when the merchant changes the Type dropdown - keeps the
		// prefill live without a save/reload round-trip.
		$js_defaults = [];
		foreach ( array_keys( DeliveryMethod::type_defaults_en() ) as $type_key ) {
			foreach ( $languages as $lang_code ) {
				$js_defaults[ $type_key ][ $lang_code ] = DeliveryMethod::type_defaults_for( $type_key, $lang_code );
			}
		}
		?>
		<script>window.P4allDeliveryDefaults = <?php echo wp_json_encode( $js_defaults ); ?>;</script>

		<?php
		// Two independent opt-ins now : « Livraison à certaines heures »
		// (customer picks a date + time inside the merchant's global schedule
		// — see Réglages › Horaires de livraison) and « Livraison à certains
		// lieux » (mode only visible on the order form to shoppers whose NPA
		// is in this delivery's own allow-list). A mode can enable one, the
		// other, both, or neither.
		$slot_enabled       = DeliveryMethod::has_slot_booking( (int) $post->ID );
		$loc_enabled        = DeliveryMethod::has_location_filter( (int) $post->ID );
		$loc_npas_raw       = DeliveryMethod::allowed_npas_raw( (int) $post->ID );
		$country_enabled    = DeliveryMethod::has_country_filter( (int) $post->ID );
		$country_saved      = array_flip( DeliveryMethod::allowed_countries( (int) $post->ID ) );
		// The picker only lists countries the merchant enabled on the
		// global settings page (Countries enabled). Empty commerce_countries
		// setting -> the picker uses the full 249-country list so the
		// merchant can still restrict by country even without a global
		// whitelist.
		$country_admin_lang = function_exists( 'get_user_locale' )
			? strtolower( substr( get_user_locale(), 0, 2 ) )
			: \Pay4All\Form\Domain\Language::current();
		$country_options    = \Pay4All\Form\Admin\Settings\Schema::commerce_countries( $country_admin_lang );
		$slot_settings_url  = admin_url( 'admin.php?page=' . \Pay4All\Form\Admin\Menu::SLUG_SETTINGS . '&tab=delivery_hours' );
		$slot_day_labels    = \Pay4All\Form\Admin\Settings\Schema::delivery_day_labels();
		$slot_days_saved    = (array) \Pay4All\Form\Admin\Settings\Schema::get( 'delivery_days', [] );
		$slot_holidays_raw  = trim( (string) \Pay4All\Form\Admin\Settings\Schema::get( 'delivery_holidays', '' ) );
		$slot_interval      = (int) \Pay4All\Form\Admin\Settings\Schema::get( 'delivery_slot_interval', 30 );
		?>
		<h3 style="margin-top:24px;"><?php esc_html_e( 'Delivery to certain countries', 'pay4all-form' ); ?></h3>
		<input type="hidden" name="p4all_delivery_has_country_filter_submitted" value="1">
		<label class="p4all-delivery-country-toggle" style="display:inline-flex;align-items:center;gap:8px;">
			<input type="checkbox"
			       id="p4all_delivery_has_country_filter"
			       name="p4all_delivery_has_country_filter"
			       value="1"
			       <?php checked( $country_enabled ); ?>>
			<?php esc_html_e( 'Restrict this mode to certain countries', 'pay4all-form' ); ?>
		</label>
		<p class="description" style="margin-top:4px;">
			<?php esc_html_e( 'This mode will only be visible on the form when the customer picks one of the ticked countries. Nothing ticked = no restriction (visible everywhere). Useful to run one delivery for France and another for Switzerland, for example.', 'pay4all-form' ); ?>
		</p>
		<div class="p4all-delivery-country-panel" style="<?php echo $country_enabled ? '' : 'display:none;'; ?>margin-top:10px;">
			<?php if ( empty( $country_options ) ) : ?>
				<p class="description" style="color:#a00;">
					<?php esc_html_e( 'Country list unavailable - please redeploy the plugin.', 'pay4all-form' ); ?>
				</p>
			<?php else : ?>
				<fieldset id="p4all-delivery-countries" style="max-width:640px;max-height:280px;overflow-y:auto;border:1px solid #dcdcde;border-radius:4px;padding:10px 12px;column-count:2;column-gap:22px;background:#fff;">
					<?php foreach ( $country_options as $iso2 => $country_label ) :
						$checked = isset( $country_saved[ $iso2 ] );
						?>
						<label style="display:block;margin-bottom:4px;break-inside:avoid;">
							<input type="checkbox"
							       name="p4all_delivery_allowed_countries[]"
							       value="<?php echo esc_attr( $iso2 ); ?>"
							       <?php checked( $checked ); ?>>
							<?php echo esc_html( $country_label ); ?>
							<small style="color:#888;">(<?php echo esc_html( $iso2 ); ?>)</small>
						</label>
					<?php endforeach; ?>
				</fieldset>
			<?php endif; ?>
		</div>

		<h3 style="margin-top:24px;"><?php esc_html_e( 'Delivery to certain places', 'pay4all-form' ); ?></h3>
		<input type="hidden" name="p4all_delivery_has_location_filter_submitted" value="1">
		<label class="p4all-delivery-loc-toggle" style="display:inline-flex;align-items:center;gap:8px;">
			<input type="checkbox"
			       id="p4all_delivery_has_location_filter"
			       name="p4all_delivery_has_location_filter"
			       value="1"
			       <?php checked( $loc_enabled ); ?>>
			<?php esc_html_e( 'Restrict this mode to certain postal codes', 'pay4all-form' ); ?>
		</label>
		<p class="description" style="margin-top:4px;">
			<?php esc_html_e( 'This mode will only be visible on the form if the customer\'s postal code is in the list below. Empty list = no restriction (visible everywhere).', 'pay4all-form' ); ?>
		</p>
		<p class="description" style="margin-top:2px;font-style:italic;">
			<?php esc_html_e( 'To detect the customer\'s postal code, please use a field of type « Postal code / ZIP » in your order form.', 'pay4all-form' ); ?>
		</p>
		<div class="p4all-delivery-loc-panel" style="<?php echo $loc_enabled ? '' : 'display:none;'; ?>margin-top:10px;">
			<label for="p4all_delivery_allowed_npas" style="display:block;font-weight:600;font-size:13px;margin-bottom:4px;">
				<?php esc_html_e( 'Allowed postal codes', 'pay4all-form' ); ?>
			</label>
			<textarea id="p4all_delivery_allowed_npas"
			          name="p4all_delivery_allowed_npas"
			          rows="4"
			          style="width:100%;max-width:520px;font-family:monospace;"
			          placeholder="2000, 2001, 2002"><?php echo esc_textarea( $loc_npas_raw ); ?></textarea>
			<p class="description" style="margin-top:4px;">
				<?php esc_html_e( 'Separate postal codes with commas, semicolons, spaces or line breaks. The « * » character stands for any single digit: « 20** » covers 2000-2099.', 'pay4all-form' ); ?>
			</p>
		</div>

		<h3 style="margin-top:24px;"><?php esc_html_e( 'Delivery at certain hours', 'pay4all-form' ); ?></h3>
		<input type="hidden" name="p4all_delivery_has_slot_booking_submitted" value="1">
		<label class="p4all-delivery-slot-toggle" style="display:inline-flex;align-items:center;gap:8px;">
			<input type="checkbox"
			       id="p4all_delivery_has_slot_booking"
			       name="p4all_delivery_has_slot_booking"
			       value="1"
			       <?php checked( $slot_enabled ); ?>>
			<?php esc_html_e( 'Enable date / time picker', 'pay4all-form' ); ?>
		</label>
		<p class="description" style="margin-top:4px;">
			<?php esc_html_e( 'When the customer picks this mode, they must choose a valid date and time within the schedule configured in Settings > Delivery hours.', 'pay4all-form' ); ?>
		</p>
		<div class="p4all-delivery-slot-summary" style="<?php echo $slot_enabled ? '' : 'display:none;'; ?>margin-top:10px;padding:12px 14px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;">
			<p style="margin:0 0 8px;">
				<a href="<?php echo esc_url( $slot_settings_url ); ?>">
					<?php esc_html_e( 'Edit these settings from Settings > Delivery hours and locations', 'pay4all-form' ); ?>
				</a>
			</p>
			<div style="display:flex;flex-wrap:wrap;gap:20px;font-size:12px;color:#3c434a;">
				<div>
					<strong><?php esc_html_e( 'Hours', 'pay4all-form' ); ?></strong>
					<ul style="margin:4px 0 0;padding-left:16px;">
						<?php foreach ( $slot_day_labels as $d_code => $d_label ) :
							$d_row    = isset( $slot_days_saved[ $d_code ] ) && is_array( $slot_days_saved[ $d_code ] ) ? $slot_days_saved[ $d_code ] : [];
							$d_closed = ! empty( $d_row['closed'] );
							$d_slots  = isset( $d_row['slots'] ) && is_array( $d_row['slots'] ) ? $d_row['slots'] : [];
							$parts    = [];
							foreach ( $d_slots as $sl ) {
								if ( is_array( $sl ) && ! empty( $sl['start'] ) && ! empty( $sl['end'] ) ) {
									$parts[] = $sl['start'] . ' - ' . $sl['end'];
								}
							}
							?>
							<li>
								<strong><?php echo esc_html( $d_label ); ?> :</strong>
								<?php if ( $d_closed || empty( $parts ) ) : ?>
									<em><?php esc_html_e( 'Closed', 'pay4all-form' ); ?></em>
								<?php else : ?>
									<?php echo esc_html( implode( ' · ', $parts ) ); ?>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
					<p style="margin:6px 0 0;font-style:italic;">
						<?php
						/* translators: %d = minutes */
						echo esc_html( sprintf( __( 'Customer slots every %d minutes', 'pay4all-form' ), $slot_interval ) );
						?>
					</p>
				</div>
				<div style="min-width:180px;">
					<strong><?php esc_html_e( 'Holidays and vacations', 'pay4all-form' ); ?></strong>
					<?php if ( $slot_holidays_raw === '' ) : ?>
						<p style="margin:4px 0 0;font-style:italic;"><?php esc_html_e( 'None', 'pay4all-form' ); ?></p>
					<?php else : ?>
						<ul style="margin:4px 0 0;padding-left:16px;">
							<?php foreach ( array_filter( array_map( 'trim', preg_split( '/\r?\n/', $slot_holidays_raw ) ) ) as $h_line ) : ?>
								<li><?php echo esc_html( $h_line ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</div>
		</div>

		<?php
		// VAT section — only rendered when the global toggle is on. Each
		// mode can opt into VAT with its own rate override (empty = global
		// default). When VAT is globally off, the whole section is skipped
		// so the merchant isn't confused by an inert control.
		if ( ! empty( \Pay4All\Form\Admin\Settings\Schema::get( 'vat_enabled', 0 ) ) ) :
			$tax_enabled  = DeliveryMethod::has_tax( (int) $post->ID );
			$rate_default = (float) \Pay4All\Form\Admin\Settings\Schema::get( 'vat_default_rate', 8.1 );
			$has_override = DeliveryMethod::has_tax_rate_override( (int) $post->ID );
			$rate_current = $has_override ? DeliveryMethod::tax_rate( (int) $post->ID ) : $rate_default;
			?>
			<h3 style="margin-top:24px;"><?php esc_html_e( 'VAT', 'pay4all-form' ); ?></h3>
			<input type="hidden" name="p4all_delivery_has_tax_submitted" value="1">
			<label class="p4all-delivery-tax-toggle" style="display:inline-flex;align-items:center;gap:8px;">
				<input type="checkbox"
				       id="p4all_delivery_has_tax"
				       name="p4all_delivery_has_tax"
				       value="1"
				       <?php checked( $tax_enabled ); ?>>
				<?php esc_html_e( 'Apply VAT on the delivery price', 'pay4all-form' ); ?>
			</label>
			<div class="p4all-delivery-tax-panel" style="<?php echo $tax_enabled ? '' : 'display:none;'; ?>margin-top:8px;">
				<span class="p4all-vat-badge-wrap" style="display:inline-flex;align-items:center;gap:6px;">
					<button type="button" class="p4all-delivery-vat-badge" style="background:#e6f3ec;color:#0a4b78;border:0;padding:3px 10px;border-radius:10px;font-size:11px;font-weight:600;cursor:pointer;line-height:1;">
						<?php /* translators: %s: VAT rate percentage (e.g. « 8.1 » for 8.1%). */ ?>
						<?php echo esc_html( sprintf( __( 'incl. VAT %s%%', 'pay4all-form' ), rtrim( rtrim( number_format( $rate_current, 2, '.', '' ), '0' ), '.' ) ) ); ?>
					</button>
					<span class="p4all-delivery-vat-edit" style="display:none;align-items:center;gap:4px;">
						<input type="number" name="p4all_delivery_tax_rate" class="p4all-delivery-vat-rate-input" value="<?php echo esc_attr( $has_override ? $rate_current : '' ); ?>" min="0" max="100" step="0.01" placeholder="<?php echo esc_attr( number_format( $rate_default, 2, '.', '' ) ); ?>" style="width:80px;">
						<span>%</span>
						<span class="description"><?php esc_html_e( 'Empty = default rate', 'pay4all-form' ); ?></span>
					</span>
				</span>
			</div>
		<?php endif; ?>

		<script>
		(function () {
			var cbHrs = document.getElementById('p4all_delivery_has_slot_booking');
			var cbLoc = document.getElementById('p4all_delivery_has_location_filter');
			var cbCou = document.getElementById('p4all_delivery_has_country_filter');
			var cbTax = document.getElementById('p4all_delivery_has_tax');
			var pnlHrs = document.querySelector('.p4all-delivery-slot-summary');
			var pnlLoc = document.querySelector('.p4all-delivery-loc-panel');
			var pnlCou = document.querySelector('.p4all-delivery-country-panel');
			var pnlTax = document.querySelector('.p4all-delivery-tax-panel');
			if (cbHrs && pnlHrs) {
				cbHrs.addEventListener('change', function () {
					pnlHrs.style.display = cbHrs.checked ? '' : 'none';
				});
			}
			if (cbLoc && pnlLoc) {
				cbLoc.addEventListener('change', function () {
					pnlLoc.style.display = cbLoc.checked ? '' : 'none';
				});
			}
			if (cbCou && pnlCou) {
				cbCou.addEventListener('change', function () {
					pnlCou.style.display = cbCou.checked ? '' : 'none';
				});
			}
			if (cbTax && pnlTax) {
				cbTax.addEventListener('change', function () {
					pnlTax.style.display = cbTax.checked ? '' : 'none';
				});
			}
			var vatBadge = document.querySelector('.p4all-delivery-vat-badge');
			var vatEdit  = document.querySelector('.p4all-delivery-vat-edit');
			if (vatBadge && vatEdit) {
				vatBadge.addEventListener('click', function () {
					vatBadge.style.display = 'none';
					vatEdit.style.display  = 'inline-flex';
					var input = vatEdit.querySelector('.p4all-delivery-vat-rate-input');
					if (input) { input.focus(); input.select(); }
				});
			}
		})();
		</script>

		<?php
		// "Modes de paiement acceptés" section. Discover available methods
		// via the same filter the checkout uses; default = all checked when
		// the merchant hasn't saved anything yet (per agreement).
		$available_methods = apply_filters( 'p4all_available_payment_methods', [], (int) $post->ID );
		$saved_methods = DeliveryMethod::has_payment_methods_set( $post->ID )
			? DeliveryMethod::payment_methods( $post->ID )
			: array_keys( $available_methods );
		?>
		<h3 style="margin-top:24px;"><?php esc_html_e( 'Accepted payment methods', 'pay4all-form' ); ?></h3>
		<p class="description" style="margin-bottom:8px;">
			<?php esc_html_e( 'Check the payment methods offered to the customer when they choose this delivery method.', 'pay4all-form' ); ?>
		</p>
		<input type="hidden" name="p4all_delivery_payment_methods_submitted" value="1">
		<?php
		// Companion-plugin teasers rendered after the manual methods. Each
		// teaser advertises the payment method the merchant would unlock by
		// installing the matching Pay4All add-on. When the plugin IS active,
		// it registers itself into `p4all_available_payment_methods` above so
		// the checkbox is real (and this teaser code silently skips its row).
		$p4a_addons_url = admin_url( 'admin.php?page=' . \Pay4All\Form\Admin\Menu::SLUG_ADDONS );
		// Detect the two specific companion plugins directly, NOT via
		// Pro::is_active() (which also flips true when the general Pay4All Pro
		// plugin is installed and would incorrectly hide the TWINT/Stripe
		// teasers). The presence of the payment-method key in
		// $available_methods is the ground truth : once the companion plugin
		// registers itself into `p4all_available_payment_methods`, its label
		// shows up as a real checkbox above and this teaser code correctly
		// silences itself.
		$p4a_method_keys   = array_map( 'strval', array_keys( $available_methods ) );
		$p4a_twint_active  = (bool) array_intersect( $p4a_method_keys, [ 'twint', 'twint_auto', 'twint_manual' ] );
		$p4a_stripe_active = (bool) array_intersect( $p4a_method_keys, [ 'stripe', 'stripe_checkout' ] );
		$p4a_mypos_active  = in_array( 'mypos', $p4a_method_keys, true );
		?>
		<?php if ( empty( $available_methods ) && $p4a_twint_active && $p4a_stripe_active && $p4a_mypos_active ) : ?>
			<p><em><?php esc_html_e( 'No payment methods available. Check your settings.', 'pay4all-form' ); ?></em></p>
		<?php else :
			// Merchant-controlled order (drag-drop) : sort $available_methods
			// so the entries listed in $saved_methods appear FIRST in the
			// saved order, and the rest (unchecked / newly-appeared methods)
			// come after, in their original discovery order. The browser
			// submits `p4all_delivery_payment_methods[]` in DOM order, so
			// after a drag-drop rearrangement the save handler receives the
			// new order without any extra hidden input.
			$sorted_methods = [];
			foreach ( (array) $saved_methods as $k ) {
				$k = (string) $k;
				if ( isset( $available_methods[ $k ] ) ) {
					$sorted_methods[ $k ] = $available_methods[ $k ];
				}
			}
			foreach ( $available_methods as $k => $meta ) {
				if ( ! isset( $sorted_methods[ $k ] ) ) {
					$sorted_methods[ $k ] = $meta;
				}
			}
			?>
			<ul class="p4all-delivery-pm-order" data-p4all-delivery-pm-order style="margin:0;padding:0;list-style:none;background:#fff;border:1px solid #ccd0d4;border-radius:6px;box-shadow:0 1px 1px rgba(0,0,0,.04);overflow:hidden;">
				<?php foreach ( $sorted_methods as $key => $meta ) :
					// Prefer `admin_label` when the gateway supplied one : it
					// carries a « avec Stripe » / « avec myPOS » qualifier so
					// the merchant can distinguish two rows that share the
					// same customer-facing « Carte de crédit » label.
					$label = (string) ( $meta['admin_label'] ?? $meta['label'] ?? $key );
					$checked = in_array( (string) $key, $saved_methods, true ); ?>
					<li class="p4all-delivery-pm-item" data-key="<?php echo esc_attr( $key ); ?>" draggable="true" style="display:flex;align-items:center;gap:10px;padding:12px 16px;border-top:1px dashed #e6e6e6;background:#fff;transition:background .15s;">
						<span class="p4all-delivery-pm-handle" aria-hidden="true" style="cursor:grab;user-select:none;color:#8c8f94;font-size:18px;line-height:1;flex:0 0 auto;">☰</span>
						<label style="flex:1;display:flex;align-items:center;gap:10px;margin:0;cursor:pointer;">
							<input type="checkbox"
							       name="p4all_delivery_payment_methods[]"
							       value="<?php echo esc_attr( $key ); ?>"
							       style="margin:0;"
							       <?php checked( $checked ); ?>>
							<span style="font-size:13px;text-transform:uppercase;letter-spacing:.05em;color:var(--wp-admin-theme-color,#2271b1);font-weight:600;">
								<?php echo esc_html( $label ); ?>
							</span>
						</label>
					</li>
				<?php endforeach; ?>

				<?php if ( ! $p4a_twint_active ) : ?>
					<li class="p4all-addon-teaser p4all-delivery-pm-item" style="display:flex;align-items:center;gap:10px;padding:12px 16px;border-top:1px dashed #e6e6e6;background:#fff;opacity:.55;">
						<span class="p4all-delivery-pm-handle" aria-hidden="true" style="visibility:hidden;user-select:none;color:#8c8f94;font-size:18px;line-height:1;flex:0 0 auto;">☰</span>
						<label style="flex:1;display:flex;align-items:center;gap:10px;margin:0;">
							<input type="checkbox" disabled style="margin:0;">
							<span style="font-size:13px;text-transform:uppercase;letter-spacing:.05em;color:var(--wp-admin-theme-color,#2271b1);font-weight:600;">
								<?php esc_html_e( 'TWINT', 'pay4all-form' ); ?>
							</span>
							<em style="color:#555;font-style:normal;"> : <?php esc_html_e( 'Activate your TWINT account', 'pay4all-form' ); ?></em>
						</label>
					</li>
				<?php endif; ?>

				<?php if ( ! $p4a_stripe_active ) : ?>
					<li class="p4all-addon-teaser p4all-delivery-pm-item" style="display:flex;align-items:center;gap:10px;padding:12px 16px;border-top:1px dashed #e6e6e6;background:#fff;opacity:.55;">
						<span class="p4all-delivery-pm-handle" aria-hidden="true" style="visibility:hidden;user-select:none;color:#8c8f94;font-size:18px;line-height:1;flex:0 0 auto;">☰</span>
						<label style="flex:1;display:flex;align-items:center;gap:10px;margin:0;">
							<input type="checkbox" disabled style="margin:0;">
							<span style="font-size:13px;text-transform:uppercase;letter-spacing:.05em;color:var(--wp-admin-theme-color,#2271b1);font-weight:600;">
								<?php esc_html_e( 'Credit card', 'pay4all-form' ); ?>
							</span>
							<em style="color:#555;font-style:normal;"> : <?php esc_html_e( 'Activate your Stripe account', 'pay4all-form' ); ?></em>
						</label>
					</li>
				<?php endif; ?>

				<?php if ( ! $p4a_mypos_active ) : ?>
					<li class="p4all-addon-teaser p4all-delivery-pm-item" style="display:flex;align-items:center;gap:10px;padding:12px 16px;border-top:1px dashed #e6e6e6;background:#fff;opacity:.55;">
						<span class="p4all-delivery-pm-handle" aria-hidden="true" style="visibility:hidden;user-select:none;color:#8c8f94;font-size:18px;line-height:1;flex:0 0 auto;">☰</span>
						<label style="flex:1;display:flex;align-items:center;gap:10px;margin:0;">
							<input type="checkbox" disabled style="margin:0;">
							<span style="font-size:13px;text-transform:uppercase;letter-spacing:.05em;color:var(--wp-admin-theme-color,#2271b1);font-weight:600;">
								<?php esc_html_e( 'myPOS', 'pay4all-form' ); ?>
							</span>
							<em style="color:#555;font-style:normal;"> : <?php esc_html_e( 'Activate your myPOS account', 'pay4all-form' ); ?></em>
						</label>
					</li>
				<?php endif; ?>

				<?php if ( ! $p4a_twint_active || ! $p4a_stripe_active || ! $p4a_mypos_active ) : ?>
					<li style="padding:10px 16px;border-top:1px dashed #e6e6e6;color:#555;font-size:12px;font-style:italic;background:#fafafa;">
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s = link to the add-ons page (contains anchor tag) */
								__( 'Install the free extensions from %s to enable automated payments.', 'pay4all-form' ),
								'<a href="' . esc_url( $p4a_addons_url ) . '">' . esc_html__( 'Add-ons', 'pay4all-form' ) . '</a>'
							),
							[ 'a' => [ 'href' => [] ] ]
						);
						?>
					</li>
				<?php endif; ?>
			</ul>
			<p class="description" style="margin:4px 0 0;">
				<?php esc_html_e( 'Drag each row to choose the display order at checkout.', 'pay4all-form' ); ?>
			</p>
			<script>
			(function () {
				// HTML5 drag-and-drop reorder for the payment-method list.
				// Native form submission preserves DOM order for repeated
				// `p4all_delivery_payment_methods[]` inputs, so no hidden
				// mirror is needed - reordering <li>s IS the persistence.
				var list = document.querySelector('[data-p4all-delivery-pm-order]');
				if (!list) { return; }
				var dragging = null;
				list.addEventListener('dragstart', function (e) {
					var li = e.target && e.target.closest ? e.target.closest('.p4all-delivery-pm-item') : null;
					if (!li) { return; }
					dragging = li;
					li.style.opacity = '.5';
					if (e.dataTransfer) {
						e.dataTransfer.effectAllowed = 'move';
						try { e.dataTransfer.setData('text/plain', li.getAttribute('data-key') || ''); } catch (err) {}
					}
				});
				list.addEventListener('dragend', function () {
					if (dragging) { dragging.style.opacity = ''; dragging = null; }
				});
				list.addEventListener('dragover', function (e) {
					if (!dragging) { return; }
					e.preventDefault();
					var over = e.target && e.target.closest ? e.target.closest('.p4all-delivery-pm-item') : null;
					if (!over || over === dragging) { return; }
					var rect = over.getBoundingClientRect();
					var after = (e.clientY - rect.top) > (rect.height / 2);
					if (after) { over.parentNode.insertBefore(dragging, over.nextSibling); }
					else       { over.parentNode.insertBefore(dragging, over); }
				});
				// Prevent the browser drop default (open file / navigate) if
				// the customer drops outside a valid target.
				list.addEventListener('drop', function (e) { e.preventDefault(); });
			})();
			</script>
		<?php endif; ?>

		<?php // Delivery type toggle auto-bound by assets/admin/js/admin.js via P4allAdmin.bindDeliveryType(). ?>
		<?php
	}

	public static function save( int $post_id, \WP_Post $post ) : void {
		if ( ! isset( $_POST['_p4all_delivery_nonce'] ) ) { return; }
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_p4all_delivery_nonce'] ) ), self::NONCE ) ) { return; }
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
		if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }
		if ( $post->post_type !== PostTypes::DELIVERY ) { return; }

		$type = isset( $_POST['p4all_delivery_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['p4all_delivery_type'] ) ) : 'pickup';
		if ( ! in_array( $type, DeliveryMethod::TYPES, true ) ) { $type = 'pickup'; }

		update_post_meta( $post_id, DeliveryMethod::META_TYPE, $type );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed by parse_decimal().
		$price_raw = isset( $_POST['p4all_delivery_price'] ) ? wp_unslash( (string) $_POST['p4all_delivery_price'] ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed by parse_decimal().
		$free_raw  = isset( $_POST['p4all_delivery_free_from'] ) ? wp_unslash( (string) $_POST['p4all_delivery_free_from'] ) : '';
		update_post_meta( $post_id, DeliveryMethod::META_PRICE,     $price_raw !== '' ? self::parse_decimal( $price_raw ) : 0.0 );
		update_post_meta( $post_id, DeliveryMethod::META_FREE_FROM, $free_raw  !== '' ? self::parse_decimal( $free_raw )  : 0.0 );

		// Rate table (type = 'rate_table'): basis + tiers list.
		$rate_basis_raw = isset( $_POST['p4all_delivery_rate_basis'] )
			? sanitize_key( wp_unslash( (string) $_POST['p4all_delivery_rate_basis'] ) )
			: 'weight';
		if ( ! in_array( $rate_basis_raw, DeliveryMethod::RATE_BASES, true ) ) { $rate_basis_raw = 'weight'; }
		update_post_meta( $post_id, DeliveryMethod::META_RATE_BASIS, $rate_basis_raw );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- per-element parse_decimal below.
		$tiers_in = ( isset( $_POST['p4all_delivery_rate_tiers'] ) && is_array( $_POST['p4all_delivery_rate_tiers'] ) )
			? wp_unslash( $_POST['p4all_delivery_rate_tiers'] )
			: [];
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$tiers_clean = [];
		foreach ( $tiers_in as $row ) {
			if ( ! is_array( $row ) ) { continue; }
			$from  = isset( $row['from'] )  ? self::parse_decimal( (string) $row['from'] )  : 0.0;
			$to    = isset( $row['to'] )    ? self::parse_decimal( (string) $row['to'] )    : 0.0;
			$price = isset( $row['price'] ) ? self::parse_decimal( (string) $row['price'] ) : 0.0;
			// Drop rows where price is zero AND both bounds are zero (empty
			// placeholder row the merchant left untouched). A tier with a
			// legitimate 0.- price still stores if bounds differ.
			if ( $price <= 0 && $from <= 0 && $to <= 0 ) { continue; }
			$tiers_clean[] = [ 'from' => $from, 'to' => $to, 'price' => $price ];
		}
		// Sort tiers by `from` so consumers get a stable order.
		usort( $tiers_clean, static function ( $a, $b ) : int { return $a['from'] <=> $b['from']; } );
		update_post_meta( $post_id, DeliveryMethod::META_RATE_TIERS, $tiers_clean );
		// Multi-language display title + description + pickup address +
		// post-order instructions. Each lang/value pair is sanitized
		// individually ; only non-empty entries are persisted so an
		// untouched language doesn't pollute the bag. Legacy single-string
		// META_ADDRESS / META_INSTRUCT are kept in sync with the primary
		// language so old code paths + external consumers keep working.
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- per-element sanitization below.
		$titles_in = ( isset( $_POST['p4all_delivery_display_title'] ) && is_array( $_POST['p4all_delivery_display_title'] ) )
			? wp_unslash( $_POST['p4all_delivery_display_title'] )
			: [];
		$descs_in = ( isset( $_POST['p4all_delivery_description_i18n'] ) && is_array( $_POST['p4all_delivery_description_i18n'] ) )
			? wp_unslash( $_POST['p4all_delivery_description_i18n'] )
			: [];
		$addr_in = ( isset( $_POST['p4all_delivery_address_i18n'] ) && is_array( $_POST['p4all_delivery_address_i18n'] ) )
			? wp_unslash( $_POST['p4all_delivery_address_i18n'] )
			: [];
		$instruct_in = ( isset( $_POST['p4all_delivery_instructions_i18n'] ) && is_array( $_POST['p4all_delivery_instructions_i18n'] ) )
			? wp_unslash( $_POST['p4all_delivery_instructions_i18n'] )
			: [];
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$titles_clean = [];
		foreach ( $titles_in as $lang => $val ) {
			$lang = strtolower( sanitize_key( (string) $lang ) );
			if ( ! in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) { continue; }
			$val = sanitize_text_field( (string) $val );
			if ( $val !== '' ) { $titles_clean[ $lang ] = $val; }
		}
		$descs_clean = [];
		foreach ( $descs_in as $lang => $val ) {
			$lang = strtolower( sanitize_key( (string) $lang ) );
			if ( ! in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) { continue; }
			$val = sanitize_textarea_field( (string) $val );
			if ( $val !== '' ) { $descs_clean[ $lang ] = $val; }
		}
		$addr_clean = [];
		foreach ( $addr_in as $lang => $val ) {
			$lang = strtolower( sanitize_key( (string) $lang ) );
			if ( ! in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) { continue; }
			$val = sanitize_textarea_field( (string) $val );
			if ( $val !== '' ) { $addr_clean[ $lang ] = $val; }
		}
		$instruct_clean = [];
		foreach ( $instruct_in as $lang => $val ) {
			$lang = strtolower( sanitize_key( (string) $lang ) );
			if ( ! in_array( $lang, \Pay4All\Form\Admin\Settings\Schema::SUPPORTED_LANGUAGES, true ) ) { continue; }
			$val = sanitize_textarea_field( (string) $val );
			if ( $val !== '' ) { $instruct_clean[ $lang ] = $val; }
		}
		update_post_meta( $post_id, DeliveryMethod::META_DISPLAY_TITLE_I18N, $titles_clean );
		update_post_meta( $post_id, DeliveryMethod::META_DESCRIPTION_I18N,   $descs_clean );
		update_post_meta( $post_id, DeliveryMethod::META_ADDRESS_I18N,       $addr_clean );
		update_post_meta( $post_id, DeliveryMethod::META_INSTRUCT_I18N,      $instruct_clean );
		// Keep the legacy single-string metas in sync with the primary
		// language so any consumer still calling ::address() / ::instructions()
		// on this delivery keeps reading the current value (fallback chain).
		$primary_lang = $titles_clean !== [] ? array_key_first( $titles_clean ) : ( \Pay4All\Form\Admin\Settings\Schema::default_languages()[0] ?? 'fr' );
		update_post_meta( $post_id, DeliveryMethod::META_ADDRESS,  $addr_clean[ $primary_lang ]     ?? '' );
		update_post_meta( $post_id, DeliveryMethod::META_INSTRUCT, $instruct_clean[ $primary_lang ] ?? '' );

		// Keep the legacy single-string description in sync with the primary
		// language so old code paths (DeliveryMethod::description()) still
		// return something useful until they migrate to description_l10n().
		$primary    = \Pay4All\Form\Admin\Settings\Schema::primary_language_code();
		$primary_desc = $descs_clean[ $primary ] ?? '';
		update_post_meta( $post_id, DeliveryMethod::META_DESCRIPTION, $primary_desc );

		// Slot-booking toggle. Guarded by a hidden submitted-flag so any
		// admin path that doesn't render the metabox (Quick Edit / REST /
		// bulk edit) can't accidentally wipe the opt-in state.
		if ( isset( $_POST['p4all_delivery_has_slot_booking_submitted'] ) ) {
			$flag = ! empty( $_POST['p4all_delivery_has_slot_booking'] ) ? 1 : 0;
			update_post_meta( $post_id, DeliveryMethod::META_HAS_SLOT_BOOKING, $flag );
		}

		// Location filter toggle + per-mode NPA allow-list. Same submitted-
		// flag guard. NPA raw string is stored unnormalised so the merchant's
		// spacing / newlines round-trip cleanly ; DeliveryMethod::allowed_npas
		// does the strict parse + dedup on read.
		if ( isset( $_POST['p4all_delivery_has_location_filter_submitted'] ) ) {
			$flag = ! empty( $_POST['p4all_delivery_has_location_filter'] ) ? 1 : 0;
			update_post_meta( $post_id, DeliveryMethod::META_HAS_LOCATION_FILTER, $flag );
			// sanitize_textarea_field strips tags + normalizes whitespace
			// without losing newlines, so the merchant's own formatting
			// (one NPA per line, comma-separated, whatever) is preserved.
			// Wrapping wp_unslash + sanitize on the SAME expression so
			// wp.org's automated review sees the escape call next to the
			// $_POST read (static analysers don't follow variables).
			$npas_raw = isset( $_POST['p4all_delivery_allowed_npas'] )
				? sanitize_textarea_field( wp_unslash( $_POST['p4all_delivery_allowed_npas'] ) )
				: '';
			// Clamp to a sane length so a bulk paste can't inflate wp_postmeta.
			if ( strlen( $npas_raw ) > 4000 ) { $npas_raw = substr( $npas_raw, 0, 4000 ); }
			update_post_meta( $post_id, DeliveryMethod::META_ALLOWED_NPAS, $npas_raw );
		}

		// Country filter toggle + per-mode country allow-list. Same
		// submitted-marker pattern. Whitelist entries against the global
		// Countries class so a forged POST can't slip invalid codes in.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked at the top of save_post_p4all_delivery.
		if ( isset( $_POST['p4all_delivery_has_country_filter_submitted'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked at the top of save_post_p4all_delivery.
			$flag = ! empty( $_POST['p4all_delivery_has_country_filter'] ) ? 1 : 0;
			update_post_meta( $post_id, DeliveryMethod::META_HAS_COUNTRY_FILTER, $flag );
			// Sanitize inline (map(sanitize_text_field, unslash(...)))
			// so the sniffer sees the sanitize call on the SAME expression
			// as the $_POST read - a phpcs:ignore isn't enough for the
			// wp.org Plugin Check pass which uses its own analyser.
			$raw_countries = isset( $_POST['p4all_delivery_allowed_countries'] ) && is_array( $_POST['p4all_delivery_allowed_countries'] )
				? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['p4all_delivery_allowed_countries'] ) )
				: [];
			$clean = [];
			if ( class_exists( '\\Pay4All\\Form\\Domain\\Countries' ) ) {
				foreach ( $raw_countries as $c ) {
					$iso2 = strtoupper( (string) $c );
					if ( \Pay4All\Form\Domain\Countries::is_valid( $iso2 ) ) {
						$clean[ $iso2 ] = true;
					}
				}
			}
			update_post_meta( $post_id, DeliveryMethod::META_ALLOWED_COUNTRIES, array_keys( $clean ) );
		}

		// VAT toggle + rate on delivery. Only touched when the guard flag is
		// present (VAT is globally on and the metabox rendered the fields),
		// so a mode saved before VAT was enabled keeps its state intact.
		if ( isset( $_POST['p4all_delivery_has_tax_submitted'] ) ) {
			$flag = ! empty( $_POST['p4all_delivery_has_tax'] ) ? 1 : 0;
			update_post_meta( $post_id, DeliveryMethod::META_HAS_TAX, $flag );
			$raw_rate = isset( $_POST['p4all_delivery_tax_rate'] )
				? trim( sanitize_text_field( wp_unslash( $_POST['p4all_delivery_tax_rate'] ) ) )
				: '';
			if ( $raw_rate === '' ) {
				delete_post_meta( $post_id, DeliveryMethod::META_TAX_RATE );
			} else {
				$rate = (float) str_replace( ',', '.', $raw_rate );
				if ( $rate < 0 )   { $rate = 0.0; }
				if ( $rate > 100 ) { $rate = 100.0; }
				update_post_meta( $post_id, DeliveryMethod::META_TAX_RATE, round( $rate, 2 ) );
			}
		}

		// Allowed payment methods. Guarded by a hidden submitted-flag so
		// Quick Edit / REST updates that don't render this metabox don't
		// silently wipe the saved selection.
		if ( isset( $_POST['p4all_delivery_payment_methods_submitted'] ) ) {
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value passes through sanitize_key below.
			$pm_in = ( isset( $_POST['p4all_delivery_payment_methods'] ) && is_array( $_POST['p4all_delivery_payment_methods'] ) )
				? wp_unslash( $_POST['p4all_delivery_payment_methods'] )
				: [];
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$pm_clean = array_values( array_unique( array_filter( array_map( 'sanitize_key', $pm_in ) ) ) );
			update_post_meta( $post_id, DeliveryMethod::META_PAYMENT_METHODS, $pm_clean );
		}
	}

	private static function parse_decimal( string $value ) : float {
		$value = trim( str_replace( [ "'", ' ', "\xC2\xA0" ], '', $value ) );
		$value = str_replace( ',', '.', $value );
		return $value === '' ? 0.0 : (float) $value;
	}

	public static function columns( array $cols ) : array {
		$new = [];
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( $k === 'title' ) {
				$new['p4all_delivery_type']  = __( 'Type', 'pay4all-form' );
				$new['p4all_delivery_price'] = __( 'Price', 'pay4all-form' );
			}
		}
		return $new;
	}

	public static function render_column( string $col, int $post_id ) : void {
		switch ( $col ) {
			case 'p4all_delivery_type':
				$labels = [
					'pickup'           => __( 'Pickup', 'pay4all-form' ),
					'free'             => __( 'Free', 'pay4all-form' ),
					'free_from_amount' => __( 'Free over amount', 'pay4all-form' ),
					'flat_rate'        => __( 'Flat-rate', 'pay4all-form' ),
					'no_delivery'      => __( 'Unavailable', 'pay4all-form' ),
				];
				$t = DeliveryMethod::type( $post_id );
				echo esc_html( $labels[ $t ] ?? $t );
				break;
			case 'p4all_delivery_price':
				$type = DeliveryMethod::type( $post_id );
				if ( in_array( $type, [ 'free', 'pickup', 'no_delivery' ], true ) ) {
					echo '—';
				} else {
					echo esc_html( Currency::format( DeliveryMethod::price( $post_id ) ) );
				}
				break;
		}
	}
}
