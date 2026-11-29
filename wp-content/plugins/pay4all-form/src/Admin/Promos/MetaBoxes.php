<?php
namespace Pay4All\Form\Admin\Promos;

use Pay4All\Form\PostTypes;
use Pay4All\Form\Domain\PromoCode;
use Pay4All\Form\Domain\PromoUsage;
use Pay4All\Form\Services\Currency;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Merchant-facing editor for a p4all_promo post. Metaboxes only ; the
 * post title is repurposed as the internal label so the merchant can
 * remember which campaign a code belongs to without leaking marketing
 * intent to the customer.
 *
 * Two metaboxes, ordered top-down so the merchant fills the mandatory
 * rules first :
 *   1. « Promo code settings » (code + toggle + discount + limits +
 *      form allow-list)
 *   2. « Recent usages » (read-only history preview with a link to the
 *      full page - only rendered when the code has been used at least
 *      once)
 */
final class MetaBoxes {

	public const NONCE = 'p4all_promo_save';

	public static function register() : void {
		add_action( 'add_meta_boxes',                        [ self::class, 'add_boxes' ] );
		add_action( 'save_post_' . PostTypes::PROMO,         [ self::class, 'save' ], 10, 2 );
		add_filter( 'manage_' . PostTypes::PROMO . '_posts_columns',        [ self::class, 'columns' ] );
		add_action( 'manage_' . PostTypes::PROMO . '_posts_custom_column',  [ self::class, 'render_column' ], 10, 2 );
		// Notice on wp-admin/edit.php?post_type=p4all_promo explaining the
		// ?code=XXX URL trick that pre-applies a promo. Uses the first
		// enabled + published code as the concrete example.
		add_action( 'admin_notices',                                        [ self::class, 'render_list_notice' ] );
	}

	/**
	 * Look up the earliest published + enabled promo code so the notice on
	 * the list page can show a concrete example URL (e.g. « ?code=SUMMER25 »)
	 * that the merchant can copy-paste. Falls back to an empty string when
	 * no code is defined yet - the notice then shows a placeholder value.
	 */
	private static function sample_promo_code() : string {
		$q = new \WP_Query( [
			'post_type'      => PostTypes::PROMO,
			'post_status'    => 'publish',
			'posts_per_page' => 5,
			'orderby'        => 'date',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'cache_results'  => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-shot lookup on a merchant-scoped screen ; the promo list rarely holds more than a handful of rows.
			'meta_query'     => [
				[ 'key' => PromoCode::META_ENABLED, 'value' => '1' ],
			],
		] );
		foreach ( (array) $q->posts as $pid ) {
			$code = PromoCode::code( (int) $pid );
			if ( $code !== '' ) { return $code; }
		}
		return '';
	}

	/**
	 * Renders the discreet « URL trick » notice at the top of the promo
	 * list screen (wp-admin/edit.php?post_type=p4all_promo). Scoped to
	 * that exact screen via get_current_screen()->id so it never leaks
	 * elsewhere in the admin.
	 */
	public static function render_list_notice() : void {
		if ( ! function_exists( 'get_current_screen' ) ) { return; }
		$screen = get_current_screen();
		if ( ! $screen instanceof \WP_Screen || $screen->id !== 'edit-' . PostTypes::PROMO ) { return; }
		if ( ! current_user_can( 'manage_options' ) ) { return; }

		$sample_code = self::sample_promo_code();
		if ( $sample_code === '' ) {
			$sample_code = __( 'YOUR-CODE', 'pay4all-form' );
		}
		$site_url = untrailingslashit( (string) home_url() );
		$example  = sprintf(
			/* translators: 1: site URL prefix, 2: sample promo code (e.g. SUMMER25) */
			__( '%1$s/your-page/?code=%2$s', 'pay4all-form' ),
			$site_url,
			$sample_code
		);
		?>
		<div class="notice notice-info" style="border-left-color:#7531E3;">
			<p style="margin:0 0 6px;">
				<strong><?php esc_html_e( 'Tip: pre-apply a code from a URL', 'pay4all-form' ); ?></strong>
			</p>
			<p style="margin:0 0 6px;color:#555;">
				<?php esc_html_e( 'Share a link that already carries the code and the customer gets the discount applied automatically as soon as the order form loads. Handy for newsletters, QR codes on flyers, or a personalised e-mail.', 'pay4all-form' ); ?>
			</p>
			<p style="margin:0 0 6px;">
				<code><?php echo esc_html( $example ); ?></code>
			</p>
			<p style="margin:0;color:#777;font-size:12px;">
				<?php esc_html_e( 'The customer sees the code preloaded on the summary step and it is checked automatically. Invalid or expired codes are silently ignored - the customer can still type another one by hand.', 'pay4all-form' ); ?>
			</p>
		</div>
		<?php
	}

	public static function add_boxes() : void {
		add_meta_box(
			'p4all_promo_data',
			__( 'Promo code settings', 'pay4all-form' ),
			[ self::class, 'render_settings_box' ],
			PostTypes::PROMO,
			'normal',
			'high'
		);
		add_meta_box(
			'p4all_promo_history',
			__( 'Recent usages', 'pay4all-form' ),
			[ self::class, 'render_history_box' ],
			PostTypes::PROMO,
			'normal',
			'default'
		);
	}

	public static function render_settings_box( \WP_Post $post ) : void {
		wp_nonce_field( self::NONCE, '_p4all_promo_nonce' );

		$code       = PromoCode::code( $post->ID );
		$enabled    = PromoCode::is_enabled( $post->ID );
		$type       = PromoCode::discount_type( $post->ID );
		$value      = PromoCode::discount_value( $post->ID );
		$start      = PromoCode::start_at( $post->ID );
		$end        = PromoCode::end_at( $post->ID );
		$min_spend  = PromoCode::min_spend( $post->ID );
		$max_spend  = PromoCode::max_spend( $post->ID );
		$limit_tot  = PromoCode::usage_limit( $post->ID );
		$limit_mail = PromoCode::usage_limit_per_email( $post->ID );
		$form_ids   = PromoCode::form_ids( $post->ID );
		$currency   = Currency::symbol();

		// Merchant's own decimal separator (Settings > Currency) so the
		// input reads « 12.50 » or « 12,50 » depending on the site's
		// locale - same convention as the delivery editor.
		$dec_sep = (string) \Pay4All\Form\Admin\Settings\Schema::get( 'currency_dec_sep', '.' );

		// Auto-suggest a random code on brand-new drafts so the merchant
		// gets a fresh unique string to tweak (or wipe). We only prefill
		// when NO code was ever saved on this post - editing an existing
		// promo keeps whatever the merchant entered.
		$suggested = $code;
		if ( $suggested === '' && in_array( $post->post_status, [ 'auto-draft', 'draft' ], true ) ) {
			$suggested = strtoupper( wp_generate_password( 8, false, false ) );
		}

		// Available forms picker. Only PUBLISHED forms qualify (a code
		// pointing at a draft form would silently not work). Trashed
		// forms are excluded by post_status='publish'.
		$forms = get_posts( [
			'post_type'      => PostTypes::FORM,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		] );
		?>
		<table class="form-table" style="margin-top:0;">
			<tr>
				<th><label for="p4all_promo_enabled" style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;">
					<?php esc_html_e( 'Enabled', 'pay4all-form' ); ?>
				</label></th>
				<td>
					<label style="display:inline-flex;align-items:center;gap:8px;">
						<input type="checkbox" id="p4all_promo_enabled" name="p4all_promo_enabled" value="1" <?php checked( $enabled ); ?>>
						<?php esc_html_e( 'This code is active and usable on the ticked forms below.', 'pay4all-form' ); ?>
					</label>
					<?php
					// Forms picker rendered right under the Enabled toggle
					// (merchant convention agreed with shop owner) - no
					// label, the previous line already tells the merchant
					// what the checkboxes are for. Guarded flag stays
					// mandatory so a Quick-Edit save doesn't wipe the list.
					?>
					<div style="margin-top:10px;">
						<?php if ( empty( $forms ) ) : ?>
							<p><em><?php esc_html_e( 'No published order form yet. Publish a form first, then come back to tick it.', 'pay4all-form' ); ?></em></p>
						<?php else : ?>
							<fieldset style="max-width:520px;max-height:220px;overflow-y:auto;border:1px solid #dcdcde;border-radius:4px;padding:10px 12px;background:#fff;">
								<?php foreach ( $forms as $f ) :
									$checked = in_array( (int) $f->ID, $form_ids, true );
									?>
									<label style="display:block;margin-bottom:4px;">
										<input type="checkbox" name="p4all_promo_form_ids[]" value="<?php echo esc_attr( (string) (int) $f->ID ); ?>" <?php checked( $checked ); ?>>
										<?php echo esc_html( get_the_title( $f ) ); ?>
										<small style="color:#888;">(#<?php echo (int) $f->ID; ?>)</small>
									</label>
								<?php endforeach; ?>
							</fieldset>
						<?php endif; ?>
						<input type="hidden" name="p4all_promo_form_ids_submitted" value="1">
					</div>
				</td>
			</tr>
			<tr>
				<th><label for="p4all_promo_code"><?php esc_html_e( 'Code', 'pay4all-form' ); ?></label></th>
				<td>
					<input type="text"
					       id="p4all_promo_code"
					       name="p4all_promo_code"
					       value="<?php echo esc_attr( $suggested ); ?>"
					       style="width:280px;font-family:monospace;letter-spacing:.05em;text-transform:uppercase;"
					       maxlength="64"
					       required>
					<p class="description"><?php esc_html_e( 'The customer will type this exact string. Case-insensitive on entry, stored uppercase. Must be unique across all active codes.', 'pay4all-form' ); ?></p>
				</td>
			</tr>

			<tr>
				<th><label for="p4all_promo_discount_type"><?php esc_html_e( 'Discount', 'pay4all-form' ); ?></label></th>
				<td>
					<select id="p4all_promo_discount_type" name="p4all_promo_discount_type">
						<option value="fixed"         <?php selected( $type, 'fixed' ); ?>><?php esc_html_e( 'Fixed amount', 'pay4all-form' ); ?></option>
						<option value="percent"       <?php selected( $type, 'percent' ); ?>><?php esc_html_e( 'Percentage', 'pay4all-form' ); ?></option>
						<option value="free_shipping" <?php selected( $type, 'free_shipping' ); ?>><?php esc_html_e( 'Free shipping', 'pay4all-form' ); ?></option>
						<option value="free_product"  <?php selected( $type, 'free_product' ); ?>><?php esc_html_e( 'Free product', 'pay4all-form' ); ?></option>
					</select>
					<span class="p4all-promo-value-wrap" style="margin-left:12px;<?php echo ( $type === 'free_shipping' || $type === 'free_product' ) ? 'display:none;' : ''; ?>">
						<input type="text"
						       inputmode="decimal"
						       id="p4all_promo_discount_value"
						       name="p4all_promo_discount_value"
						       value="<?php echo esc_attr( number_format( $value, 2, $dec_sep, '' ) ); ?>"
						       style="width:120px;">
						<code class="p4all-promo-value-suffix">
							<?php echo esc_html( $type === 'percent' ? '%' : $currency ); ?>
						</code>
					</span>
					<p class="description">
						<?php esc_html_e( 'Fixed / percentage apply to the product subtotal only ; the shipping is never discounted. A fixed voucher larger than the products is capped at the products total (customer never goes below 0 - they still pay the shipping). « Free product » adds the ticked products to the order at price 0 without changing the customer\'s money total.', 'pay4all-form' ); ?>
					</p>
				</td>
			</tr>

			<?php
			// Product picker for the « Free product » type. Only shown
			// when the type is TYPE_FREE_PRODUCT ; JS in this metabox
			// flips the row visibility live when the merchant changes
			// the select. Every ticked product is added to the order as
			// a gift line (qty = 1, unit_price = 0) when the code is
			// applied. Nothing ticked = the code cannot fire.
			$free_pids = PromoCode::free_product_ids( $post->ID );
			$products  = get_posts( [
				'post_type'      => PostTypes::PRODUCT,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			] );
			?>
			<tr class="p4all-promo-free-products-row" style="<?php echo $type === 'free_product' ? '' : 'display:none;'; ?>">
				<th><?php esc_html_e( 'Free products', 'pay4all-form' ); ?></th>
				<td>
					<?php if ( empty( $products ) ) : ?>
						<p><em><?php esc_html_e( 'No published product yet. Publish a product first, then come back to tick it.', 'pay4all-form' ); ?></em></p>
					<?php else : ?>
						<fieldset style="max-width:520px;max-height:260px;overflow-y:auto;border:1px solid #dcdcde;border-radius:4px;padding:10px 12px;background:#fff;">
							<?php foreach ( $products as $p ) :
								$checked = in_array( (int) $p->ID, $free_pids, true );
								$price   = \Pay4All\Form\Domain\Product::price( (int) $p->ID );
								?>
								<label style="display:block;margin-bottom:4px;">
									<input type="checkbox" name="p4all_promo_free_product_ids[]" value="<?php echo esc_attr( (string) (int) $p->ID ); ?>" <?php checked( $checked ); ?>>
									<?php echo esc_html( get_the_title( $p ) ); ?>
									<small style="color:#888;">
										(#<?php echo (int) $p->ID; ?><?php if ( $price > 0 ) : ?> - <?php echo esc_html( \Pay4All\Form\Services\Currency::format( $price ) ); ?><?php endif; ?>)
									</small>
								</label>
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Every ticked product is added to the order at price 0 when the code is applied. Out-of-stock or hidden products are silently skipped.', 'pay4all-form' ); ?></p>
					<?php endif; ?>
					<input type="hidden" name="p4all_promo_free_product_ids_submitted" value="1">
				</td>
			</tr>

			<tr>
				<th><?php esc_html_e( 'Validity window', 'pay4all-form' ); ?></th>
				<td>
					<label style="display:inline-flex;align-items:center;gap:6px;margin-right:20px;">
						<?php esc_html_e( 'From', 'pay4all-form' ); ?>
						<input type="date" name="p4all_promo_start_at" value="<?php echo esc_attr( $start ); ?>">
					</label>
					<label style="display:inline-flex;align-items:center;gap:6px;">
						<?php esc_html_e( 'To', 'pay4all-form' ); ?>
						<input type="date" name="p4all_promo_end_at"   value="<?php echo esc_attr( $end ); ?>">
					</label>
				</td>
			</tr>

			<tr>
				<th><?php esc_html_e( 'Spend bounds', 'pay4all-form' ); ?></th>
				<td>
					<label style="display:inline-flex;align-items:center;gap:6px;margin-right:20px;">
						<?php esc_html_e( 'Minimum', 'pay4all-form' ); ?>
						<input type="text" inputmode="decimal" name="p4all_promo_min_spend" value="<?php echo esc_attr( $min_spend > 0 ? number_format( $min_spend, 2, $dec_sep, '' ) : '' ); ?>" style="width:120px;" placeholder="0.00">
						<code><?php echo esc_html( $currency ); ?></code>
					</label>
					<label style="display:inline-flex;align-items:center;gap:6px;">
						<?php esc_html_e( 'Maximum', 'pay4all-form' ); ?>
						<input type="text" inputmode="decimal" name="p4all_promo_max_spend" value="<?php echo esc_attr( $max_spend > 0 ? number_format( $max_spend, 2, $dec_sep, '' ) : '' ); ?>" style="width:120px;" placeholder="0.00">
						<code><?php echo esc_html( $currency ); ?></code>
					</label>
				</td>
			</tr>

			<tr>
				<th><?php esc_html_e( 'Usage limits', 'pay4all-form' ); ?></th>
				<td>
					<label style="display:inline-flex;align-items:center;gap:6px;margin-right:20px;">
						<?php esc_html_e( 'Total', 'pay4all-form' ); ?>
						<input type="number" min="0" step="1" name="p4all_promo_usage_limit" value="<?php echo esc_attr( $limit_tot > 0 ? (string) $limit_tot : '' ); ?>" style="width:110px;" placeholder="<?php esc_attr_e( 'unlimited', 'pay4all-form' ); ?>">
					</label>
					<label style="display:inline-flex;align-items:center;gap:6px;">
						<?php esc_html_e( 'Per email', 'pay4all-form' ); ?>
						<input type="number" min="0" step="1" name="p4all_promo_usage_limit_per_email" value="<?php echo esc_attr( $limit_mail > 0 ? (string) $limit_mail : '' ); ?>" style="width:110px;" placeholder="<?php esc_attr_e( 'unlimited', 'pay4all-form' ); ?>">
					</label>
				</td>
			</tr>

			<?php
			// Restrictions section separator + heading. Groups the two
			// « Only usable with... » pickers below so the merchant
			// visually understands they are optional gates that share
			// the same « nothing ticked = no restriction » semantic.
			?>
			<tr>
				<td colspan="2" style="padding:0;">
					<hr style="margin:18px 0 10px;">
					<h3 style="margin:0 0 8px;font-size:14px;">
						<?php esc_html_e( 'Only usable for:', 'pay4all-form' ); ?>
					</h3>
				</td>
			</tr>

			<?php
			// Delivery-mode restriction. Empty = « no restriction » (any
			// delivery works). Only published delivery posts qualify -
			// draft / trashed modes are dropped so the merchant never
			// picks a mode that won't render on the customer form.
			$delivery_ids_saved = PromoCode::delivery_ids( $post->ID );
			$deliveries = get_posts( [
				'post_type'      => PostTypes::DELIVERY,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			] );
			?>
			<tr>
				<th><?php esc_html_e( 'Only usable with these deliveries', 'pay4all-form' ); ?></th>
				<td>
					<?php if ( empty( $deliveries ) ) : ?>
						<p><em><?php esc_html_e( 'No published delivery method yet. Nothing to restrict.', 'pay4all-form' ); ?></em></p>
					<?php else : ?>
						<fieldset style="max-width:520px;max-height:220px;overflow-y:auto;border:1px solid #dcdcde;border-radius:4px;padding:10px 12px;background:#fff;">
							<?php foreach ( $deliveries as $d ) :
								$checked = in_array( (int) $d->ID, $delivery_ids_saved, true );
								?>
								<label style="display:block;margin-bottom:4px;">
									<input type="checkbox" name="p4all_promo_delivery_ids[]" value="<?php echo esc_attr( (string) (int) $d->ID ); ?>" <?php checked( $checked ); ?>>
									<?php echo esc_html( get_the_title( $d ) ); ?>
									<small style="color:#888;">(#<?php echo (int) $d->ID; ?>)</small>
								</label>
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Tick the deliveries this code is allowed on.', 'pay4all-form' ); ?></p>
						<p class="description"><?php esc_html_e( 'Nothing ticked = no restriction (works with every delivery method).', 'pay4all-form' ); ?></p>
					<?php endif; ?>
					<input type="hidden" name="p4all_promo_delivery_ids_submitted" value="1">
				</td>
			</tr>

			<?php
			// Payment-method restriction. The available keys are
			// discovered at runtime via the same filter the checkout
			// uses so companion plugins (TWINT, Stripe...) contribute
			// their own methods automatically. Empty = « no restriction ».
			$payment_saved = PromoCode::payment_methods( $post->ID );
			$payment_available = apply_filters( 'p4all_available_payment_methods', [], (int) $post->ID );
			?>
			<tr>
				<th><?php esc_html_e( 'Only usable with these payment methods', 'pay4all-form' ); ?></th>
				<td>
					<?php if ( empty( $payment_available ) ) : ?>
						<p><em><?php esc_html_e( 'No payment method registered yet. Nothing to restrict.', 'pay4all-form' ); ?></em></p>
					<?php else : ?>
						<fieldset style="max-width:520px;max-height:220px;overflow-y:auto;border:1px solid #dcdcde;border-radius:4px;padding:10px 12px;background:#fff;">
							<?php foreach ( $payment_available as $key => $meta ) :
								$key     = (string) $key;
								$label   = (string) ( $meta['label'] ?? $key );
								$checked = in_array( $key, $payment_saved, true );
								?>
								<label style="display:block;margin-bottom:4px;">
									<input type="checkbox" name="p4all_promo_payment_methods[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $checked ); ?>>
									<?php echo esc_html( $label ); ?>
									<small style="color:#888;">(<?php echo esc_html( $key ); ?>)</small>
								</label>
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Tick the payment methods this code is allowed with.', 'pay4all-form' ); ?></p>
						<p class="description"><?php esc_html_e( 'Nothing ticked = no restriction (works with every payment method).', 'pay4all-form' ); ?></p>
					<?php endif; ?>
					<input type="hidden" name="p4all_promo_payment_methods_submitted" value="1">
				</td>
			</tr>
		</table>

		<?php
		/**
		 * Fires at the end of the promo « Settings » metabox — Pay4All Pro
		 * hooks this to inject a « Create a newsletter for this promo »
		 * shortcut button, so the merchant can go from the promo edit
		 * screen straight to a pre-filled newsletter draft.
		 */
		do_action( 'p4all_promo_data_after_settings', $post );
		?>

		<script>
		(function () {
			// Live-swap the suffix beside the discount input + toggle
			// the free-products picker row so the merchant only sees
			// the fields that matter for the current type.
			var typeSel   = document.getElementById('p4all_promo_discount_type');
			var wrap      = document.querySelector('.p4all-promo-value-wrap');
			var suffix    = document.querySelector('.p4all-promo-value-suffix');
			var giftRow   = document.querySelector('.p4all-promo-free-products-row');
			var currency  = <?php echo wp_json_encode( $currency ); ?>;
			function refresh () {
				if (!typeSel) { return; }
				var t = typeSel.value;
				if (wrap)   { wrap.style.display = (t === 'free_shipping' || t === 'free_product') ? 'none' : ''; }
				if (suffix) { suffix.textContent = (t === 'percent') ? '%' : currency; }
				if (giftRow){ giftRow.style.display = (t === 'free_product') ? '' : 'none'; }
			}
			if (typeSel) { typeSel.addEventListener('change', refresh); }
			// Uppercase-as-you-type on the code input so the merchant
			// sees exactly what the customer will have to enter.
			var codeIn = document.getElementById('p4all_promo_code');
			if (codeIn) {
				codeIn.addEventListener('input', function () {
					codeIn.value = codeIn.value.toUpperCase();
				});
			}
		})();
		</script>
		<?php
	}

	public static function render_history_box( \WP_Post $post ) : void {
		$rows  = PromoUsage::list_for_promo( (int) $post->ID, 10, 0 );
		$total = PromoUsage::count_for_promo( (int) $post->ID );
		$sum   = PromoUsage::total_discount_for_promo( (int) $post->ID );

		if ( $total === 0 ) {
			echo '<p><em>' . esc_html__( 'No usage recorded yet.', 'pay4all-form' ) . '</em></p>';
			return;
		}
		?>
		<p>
			<?php
			printf(
				esc_html(
					/* translators: 1: total usage count, 2: sum of discount granted */
					_n(
						'%1$d usage, %2$s granted in total.',
						'%1$d usages, %2$s granted in total.',
						(int) $total,
						'pay4all-form'
					)
				),
				(int) $total,
				esc_html( Currency::format( (float) $sum ) )
			);
			?>
		</p>
		<table class="widefat striped" style="max-width:820px;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'pay4all-form' ); ?></th>
					<th><?php esc_html_e( 'Order', 'pay4all-form' ); ?></th>
					<th><?php esc_html_e( 'Email', 'pay4all-form' ); ?></th>
					<th><?php esc_html_e( 'Discount', 'pay4all-form' ); ?></th>
					<th><?php esc_html_e( 'Order total', 'pay4all-form' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) :
					$order_id     = (int) $row['order_id'];
					$order_number = get_post_meta( $order_id, \Pay4All\Form\Domain\Order::META_NUMBER, true );
					$edit_url     = $order_id > 0 ? get_edit_post_link( $order_id ) : '';
					?>
					<tr>
						<td><?php echo esc_html( self::format_datetime( (string) $row['created_at'] ) ); ?></td>
						<td>
							<?php if ( $edit_url ) : ?>
								<a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $order_number ?: ( '#' . $order_id ) ); ?></a>
							<?php else : ?>
								<span style="color:#a00;"><?php esc_html_e( 'Deleted', 'pay4all-form' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( (string) $row['email'] ); ?></td>
						<td><?php echo esc_html( Currency::format( (float) $row['discount_amount'] ) ); ?></td>
						<td><?php echo esc_html( Currency::format( (float) $row['order_total'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $total > count( $rows ) ) :
			$full_url = admin_url( 'admin.php?page=' . UsagesPage::SLUG . '&promo_id=' . (int) $post->ID ); ?>
			<p style="margin-top:10px;">
				<a href="<?php echo esc_url( $full_url ); ?>" class="button">
					<?php esc_html_e( 'View full history', 'pay4all-form' ); ?>
				</a>
			</p>
		<?php endif; ?>
		<?php
	}

	private static function format_datetime( string $utc ) : string {
		if ( $utc === '' ) { return ''; }
		$ts = strtotime( $utc . ' UTC' );
		if ( $ts === false ) { return $utc; }
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts );
	}

	public static function save( int $post_id, \WP_Post $post ) : void {
		if ( ! isset( $_POST['_p4all_promo_nonce'] ) ) { return; }
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['_p4all_promo_nonce'] ) ), self::NONCE ) ) { return; }
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
		if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }
		if ( $post->post_type !== PostTypes::PROMO ) { return; }

		// Enabled toggle. Checkbox-driven so an unchecked box means 0.
		update_post_meta( $post_id, PromoCode::META_ENABLED, ! empty( $_POST['p4all_promo_enabled'] ) ? 1 : 0 );

		// Code : normalise to canonical form (uppercase, trimmed) so
		// lookups are case-insensitive. Reject codes already used by a
		// different active promo - a duplicate would silently pick one
		// row (unpredictable) at lookup time.
		$code_in = isset( $_POST['p4all_promo_code'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['p4all_promo_code'] ) ) : '';
		$code    = PromoCode::normalize_code( $code_in );
		if ( $code !== '' ) {
			$other = PromoCode::find_by_code( $code );
			if ( $other > 0 && $other !== $post_id ) {
				// Silent conflict resolution : blank the code so the
				// merchant's next edit surfaces the empty field and
				// nudges them to pick another one. An admin notice
				// would be nicer but survives redirects poorly on
				// save_post_ ; the empty required field on reload is
				// enough of a hint.
				$code = '';
			}
		}
		update_post_meta( $post_id, PromoCode::META_CODE, $code );

		// Discount type + value. Value zeroed out when type is
		// free_shipping (the field is hidden in the UI anyway, this is
		// belt-and-braces so a tampered payload can't stash a stale
		// number there).
		$type_in = isset( $_POST['p4all_promo_discount_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['p4all_promo_discount_type'] ) ) : PromoCode::TYPE_FIXED;
		if ( ! in_array( $type_in, PromoCode::TYPES, true ) ) { $type_in = PromoCode::TYPE_FIXED; }
		update_post_meta( $post_id, PromoCode::META_DISCOUNT_TYPE, $type_in );

		if ( $type_in === PromoCode::TYPE_FREE_SHIPPING || $type_in === PromoCode::TYPE_FREE_PRODUCT ) {
			// Neither type carries a numeric amount ; wipe any stale
			// value the metabox may have left behind on a previous save.
			update_post_meta( $post_id, PromoCode::META_DISCOUNT_VALUE, 0.0 );
		} else {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed by parse_decimal.
			$val_raw = isset( $_POST['p4all_promo_discount_value'] ) ? wp_unslash( (string) $_POST['p4all_promo_discount_value'] ) : '';
			$val     = self::parse_decimal( $val_raw );
			// Percentage clamped to [0, 100] to prevent a 150%
			// « cashback » typo. Fixed value stays uncapped here ; the
			// runtime cap kicks in via compute_discount().
			if ( $type_in === PromoCode::TYPE_PERCENT ) {
				if ( $val < 0 )   { $val = 0.0; }
				if ( $val > 100 ) { $val = 100.0; }
			} elseif ( $val < 0 ) {
				$val = 0.0;
			}
			update_post_meta( $post_id, PromoCode::META_DISCOUNT_VALUE, round( $val, 4 ) );
		}

		// Validity window - stored raw YYYY-MM-DD, validated for shape.
		$start_in = isset( $_POST['p4all_promo_start_at'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['p4all_promo_start_at'] ) ) : '';
		$end_in   = isset( $_POST['p4all_promo_end_at'] )   ? sanitize_text_field( wp_unslash( (string) $_POST['p4all_promo_end_at'] ) )   : '';
		update_post_meta( $post_id, PromoCode::META_START_AT, self::sanitize_date( $start_in ) );
		update_post_meta( $post_id, PromoCode::META_END_AT,   self::sanitize_date( $end_in ) );

		// Spend bounds. Empty input = delete the meta so the strict
		// « > 0 » check in the accessors treats it as « no bound ».
		// Pass the $_POST key name so save_optional_* can wp_unslash +
		// sanitize the value in a single expression the sniffer sees.
		self::save_optional_decimal( $post_id, PromoCode::META_MIN_SPEND, 'p4all_promo_min_spend' );
		self::save_optional_decimal( $post_id, PromoCode::META_MAX_SPEND, 'p4all_promo_max_spend' );

		// Usage caps. Same « empty = no cap » convention.
		self::save_optional_int( $post_id, PromoCode::META_USAGE_LIMIT,          'p4all_promo_usage_limit' );
		self::save_optional_int( $post_id, PromoCode::META_USAGE_LIMIT_PER_MAIL, 'p4all_promo_usage_limit_per_email' );

		// Form allow-list. Guarded by the submitted-flag so a Quick
		// Edit / REST save that doesn't render the metabox doesn't
		// silently wipe the list.
		if ( isset( $_POST['p4all_promo_form_ids_submitted'] ) ) {
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is cast to int below.
			$raw_ids = isset( $_POST['p4all_promo_form_ids'] ) && is_array( $_POST['p4all_promo_form_ids'] )
				? (array) wp_unslash( $_POST['p4all_promo_form_ids'] )
				: [];
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$clean = [];
			foreach ( $raw_ids as $v ) {
				$v = (int) $v;
				if ( $v > 0 ) { $clean[ $v ] = true; }
			}
			update_post_meta( $post_id, PromoCode::META_FORM_IDS, array_keys( $clean ) );
		}

		// Delivery-mode restriction. Same submitted-flag guard.
		if ( isset( $_POST['p4all_promo_delivery_ids_submitted'] ) ) {
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value cast to int + verified against the delivery CPT below.
			$raw_ids = isset( $_POST['p4all_promo_delivery_ids'] ) && is_array( $_POST['p4all_promo_delivery_ids'] )
				? (array) wp_unslash( $_POST['p4all_promo_delivery_ids'] )
				: [];
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$clean_dids = [];
			foreach ( $raw_ids as $v ) {
				$v = (int) $v;
				if ( $v <= 0 ) { continue; }
				if ( get_post_type( $v ) !== PostTypes::DELIVERY ) { continue; }
				$clean_dids[ $v ] = true;
			}
			update_post_meta( $post_id, PromoCode::META_DELIVERY_IDS, array_keys( $clean_dids ) );
		}

		// Payment-method restriction. Keys sanitized via sanitize_key
		// so a forged POST can only store lowercase/underscore strings.
		if ( isset( $_POST['p4all_promo_payment_methods_submitted'] ) ) {
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value passes sanitize_key below.
			$raw_methods = isset( $_POST['p4all_promo_payment_methods'] ) && is_array( $_POST['p4all_promo_payment_methods'] )
				? (array) wp_unslash( $_POST['p4all_promo_payment_methods'] )
				: [];
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$clean_methods = [];
			foreach ( $raw_methods as $v ) {
				$k = sanitize_key( (string) $v );
				if ( $k !== '' ) { $clean_methods[ $k ] = true; }
			}
			update_post_meta( $post_id, PromoCode::META_PAYMENT_METHODS, array_keys( $clean_methods ) );
		}

		// Free-product picker. Same submitted-flag guard - a save that
		// didn't render the picker keeps whatever was stored. Every ID
		// is cast to int and checked against a matching CPT existence
		// so a forged POST can't attach arbitrary posts to the code.
		if ( isset( $_POST['p4all_promo_free_product_ids_submitted'] ) ) {
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value cast to int + verified against the product CPT below.
			$raw_pids = isset( $_POST['p4all_promo_free_product_ids'] ) && is_array( $_POST['p4all_promo_free_product_ids'] )
				? (array) wp_unslash( $_POST['p4all_promo_free_product_ids'] )
				: [];
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$clean_pids = [];
			foreach ( $raw_pids as $v ) {
				$v = (int) $v;
				if ( $v <= 0 ) { continue; }
				if ( get_post_type( $v ) !== PostTypes::PRODUCT ) { continue; }
				$clean_pids[ $v ] = true;
			}
			update_post_meta( $post_id, PromoCode::META_FREE_PRODUCT_IDS, array_keys( $clean_pids ) );
		}
	}

	/**
	 * Strict YYYY-MM-DD gate. Bad shape = empty string (no meta).
	 */
	private static function sanitize_date( string $v ) : string {
		$v = trim( $v );
		if ( $v === '' ) { return ''; }
		$dt = \DateTime::createFromFormat( 'Y-m-d', $v );
		if ( $dt === false ) { return ''; }
		// createFromFormat is lax about February 30th ; re-format and
		// compare to catch it.
		return $dt->format( 'Y-m-d' ) === $v ? $v : '';
	}

	private static function save_optional_decimal( int $post_id, string $meta_key, string $post_key ) : void {
		// Nonce already verified upstream in save() before this helper
		// is called ; the sniffer can't follow that up the call chain
		// so we silence the nonce warning here.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by save().
		$raw = isset( $_POST[ $post_key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $post_key ] ) ) : '';
		$raw = trim( $raw );
		if ( $raw === '' ) {
			delete_post_meta( $post_id, $meta_key );
			return;
		}
		$v = self::parse_decimal( $raw );
		if ( $v < 0 ) { $v = 0.0; }
		update_post_meta( $post_id, $meta_key, round( $v, 4 ) );
	}

	private static function save_optional_int( int $post_id, string $meta_key, string $post_key ) : void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by save().
		$raw = isset( $_POST[ $post_key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $post_key ] ) ) : '';
		$raw = trim( $raw );
		if ( $raw === '' ) {
			delete_post_meta( $post_id, $meta_key );
			return;
		}
		$v = (int) $raw;
		if ( $v < 0 ) { $v = 0; }
		update_post_meta( $post_id, $meta_key, $v );
	}

	private static function parse_decimal( string $value ) : float {
		$value = trim( str_replace( [ "'", ' ', "\xC2\xA0" ], '', $value ) );
		$value = str_replace( ',', '.', $value );
		return $value === '' ? 0.0 : (float) $value;
	}

	public static function columns( array $cols ) : array {
		$new = [];
		foreach ( $cols as $k => $v ) {
			// Rebuild the columns in a stable order so date lands last.
			if ( $k === 'date' ) { continue; }
			$new[ $k ] = $v;
			if ( $k === 'title' ) {
				$new['p4all_promo_code']     = __( 'Code', 'pay4all-form' );
				$new['p4all_promo_discount'] = __( 'Discount', 'pay4all-form' );
				$new['p4all_promo_forms']    = __( 'Forms', 'pay4all-form' );
				$new['p4all_promo_usage']    = __( 'Usages', 'pay4all-form' );
				$new['p4all_promo_window']   = __( 'Validity', 'pay4all-form' );
				$new['p4all_promo_enabled']  = __( 'Active', 'pay4all-form' );
			}
		}
		if ( isset( $cols['date'] ) ) { $new['date'] = $cols['date']; }
		return $new;
	}

	public static function render_column( string $col, int $post_id ) : void {
		switch ( $col ) {
			case 'p4all_promo_code':
				$code = PromoCode::code( $post_id );
				if ( $code === '' ) {
					echo '<em style="color:#a00;">' . esc_html__( 'Missing', 'pay4all-form' ) . '</em>';
				} else {
					echo '<code style="font-size:12px;">' . esc_html( $code ) . '</code>';
				}
				break;
			case 'p4all_promo_discount':
				echo esc_html( PromoCode::display_discount_label(
					PromoCode::discount_type( $post_id ),
					PromoCode::discount_value( $post_id )
				) );
				break;
			case 'p4all_promo_forms':
				$ids = PromoCode::form_ids( $post_id );
				if ( empty( $ids ) ) {
					echo '<em style="color:#a00;">' . esc_html__( 'None', 'pay4all-form' ) . '</em>';
					break;
				}
				$titles = [];
				foreach ( array_slice( $ids, 0, 3 ) as $fid ) {
					$titles[] = get_the_title( $fid ) ?: ( '#' . $fid );
				}
				echo esc_html( implode( ', ', $titles ) );
				if ( count( $ids ) > 3 ) {
					echo ' <small>' . esc_html( sprintf(
						/* translators: %d = number of additional forms not shown */
						__( '(+%d more)', 'pay4all-form' ),
						count( $ids ) - 3
					) ) . '</small>';
				}
				break;
			case 'p4all_promo_usage':
				$total   = PromoUsage::count_for_promo( $post_id );
				$cap     = PromoCode::usage_limit( $post_id );
				$display = $cap > 0 ? sprintf( '%d / %d', $total, $cap ) : (string) $total;
				$url     = admin_url( 'admin.php?page=' . UsagesPage::SLUG . '&promo_id=' . $post_id );
				echo '<a href="' . esc_url( $url ) . '">' . esc_html( $display ) . '</a>';
				break;
			case 'p4all_promo_window':
				// Two independent info bits shown one per line :
				//   1. Date window : « 01.01.2026 - 31.12.2026 » (WP
				//      date format, « ... » when one bound is empty).
				//   2. Spend bounds : « > 20 », « < 400 » or « 20 - 400 »
				//      depending on which of min / max the merchant set.
				// A code with neither dates nor bounds renders a plain « - ».
				$start = PromoCode::start_at( $post_id );
				$end   = PromoCode::end_at( $post_id );
				$min   = PromoCode::min_spend( $post_id );
				$max   = PromoCode::max_spend( $post_id );

				$parts = [];

				if ( $start !== '' || $end !== '' ) {
					$date_fmt = (string) get_option( 'date_format', 'Y-m-d' );
					$fmt_date = static function ( string $iso ) use ( $date_fmt ) : string {
						if ( $iso === '' ) { return ''; }
						$ts = strtotime( $iso );
						return $ts ? wp_date( $date_fmt, $ts ) : $iso;
					};
					$start_fmt = $fmt_date( $start );
					$end_fmt   = $fmt_date( $end );
					if ( $start_fmt !== '' && $end_fmt !== '' ) {
						$parts[] = esc_html( $start_fmt . ' - ' . $end_fmt );
					} elseif ( $end_fmt !== '' ) {
						/* translators: %s = end date (e.g. 01.08.2028) */
						$parts[] = esc_html( sprintf( __( 'until %s', 'pay4all-form' ), $end_fmt ) );
					} else {
						/* translators: %s = start date (e.g. 01.08.2028) */
						$parts[] = esc_html( sprintf( __( 'from %s', 'pay4all-form' ), $start_fmt ) );
					}
				}

				if ( $min > 0 || $max > 0 ) {
					if ( $min > 0 && $max > 0 ) {
						$bounds = \Pay4All\Form\Services\Currency::format( $min ) . ' - ' . \Pay4All\Form\Services\Currency::format( $max );
					} elseif ( $min > 0 ) {
						$bounds = '> ' . \Pay4All\Form\Services\Currency::format( $min );
					} else {
						$bounds = '< ' . \Pay4All\Form\Services\Currency::format( $max );
					}
					$parts[] = esc_html( $bounds );
				}

				if ( empty( $parts ) ) {
					echo '-';
				} else {
					// <br> is trusted content : all values passed through
					// esc_html() above.
					echo wp_kses( implode( '<br>', $parts ), [ 'br' => [] ] );
				}
				break;
			case 'p4all_promo_enabled':
				$on = PromoCode::is_enabled( $post_id );
				echo $on
					? '<span style="color:#0a7d3e;font-weight:600;">' . esc_html__( 'Yes', 'pay4all-form' ) . '</span>'
					: '<span style="color:#a00;">' . esc_html__( 'No', 'pay4all-form' ) . '</span>';
				break;
		}
	}
}
