<?php
namespace Pay4All\Form\Admin\AddOns;

use Pay4All\Form\Integrations\Pro;
use Pay4All\Form\Integrations\Stripe;
use Pay4All\Form\Integrations\MyPos;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Two admin pages, both anchored under Pay4All SHOP:
 *
 *   - Add-ons (SLUG_ADDONS) : one card per free companion plugin (Pay4All Age,
 *     Pay4All for TWINT, Pay4All Stripe), each showing an « actif ✓ » banner
 *     when the plugin is loaded or an install/download call-to-action otherwise.
 *
 *   - Passer à la PRO (SLUG_GO_PRO) : marketing page for the future Pay4All
 *     Shop Pro plugin (categories, brands, tickets, abandoned cart recovery,
 *     product filter widget). Distributed outside wp.org from pay4all.net.
 */
final class Page {

	public static function register() : void {
		// Presentation-only pages, no hooks needed.
	}

	public static function render_addons() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- scoped variables read by templates/admin/addons.php.
		$age_active    = is_plugin_active( 'pay4all-age-verification/pay4all-age-verification.php' );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- scoped variables read by templates/admin/addons.php.
		$twint_active  = Pro::is_twint_active();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- scoped variables read by templates/admin/addons.php.
		$stripe_active = Stripe::is_active();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- scoped variables read by templates/admin/addons.php.
		$mypos_active  = MyPos::is_active();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- scoped variables read by templates/admin/addons.php.
		$win_active    = defined( 'P4ALL_WIN_VERSION' );
		include P4ALL_FORM_PATH . 'templates/admin/addons.php';
	}

	public static function render_go_pro() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		include P4ALL_FORM_PATH . 'templates/admin/go-pro.php';
	}

	/**
	 * Teaser page reached when the merchant clicks the Pro-tagged « Catégories »
	 * submenu. Shows a friendly explanation of what the Categories feature does
	 * and points at the Passer à la PRO submenu.
	 */
	public static function render_categories_pro() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		self::render_pro_feature(
			__( 'Product categories', 'pay4all-form' ),
			__( 'Group your products by category and set order rules: minimum, maximum, by multiple (case of 6), minimum + multiple, exact quantity. Each category has a multilingual label and a display order adjustable via drag-and-drop. Ideal for wine, cheese or take-away food sales.', 'pay4all-form' )
		);
	}

	/**
	 * Same teaser pattern for the Brands taxonomy.
	 */
	public static function render_brands_pro() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		self::render_pro_feature(
			__( 'Product brands', 'pay4all-form' ),
			__( 'A second "Brands" taxonomy (grape varieties, estates, producers…) with the same quantity rules as categories. Labels are multilingual (FR, DE, IT, EN) and display order is adjustable via drag-and-drop.', 'pay4all-form' )
		);
	}

	/**
	 * Teaser for the abandoned-cart recovery feature.
	 */
	public static function render_carts_pro() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		self::render_pro_feature(
			__( 'Abandoned cart recovery', 'pay4all-form' ),
			__( 'Automatic capture as soon as the customer enters their e-mail. A reminder e-mail is sent after a configurable delay with a link that pre-fills the entire form. Dedicated admin page with filters (pending / reminded / recovered / converted), totals and delete action. Automatic purge of carts older than 90 days (GDPR).', 'pay4all-form' )
		);
	}

	/**
	 * Teaser for the Ticket product type + QR-code validation flow.
	 */
	public static function render_tickets_pro() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		self::render_pro_feature(
			__( 'Tickets and QR codes', 'pay4all-form' ),
			__( 'A "Ticket" product type that generates a unique QR code per seat. Sent in the confirmation e-mail, public validation page, scan screen for event entry access control. Search by name / e-mail / city and CSV export from the Tickets page.', 'pay4all-form' )
		);
	}

	/**
	 * Teaser for the « Modular training » product type + trainings admin.
	 */
	public static function render_trainings_pro() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		self::render_pro_feature(
			__( 'Modular trainings', 'pay4all-form' ),
			__( 'A "Modular training" product type that lets you build a course with ordered modules and per-date booking slots the customer picks from. Sequential-order enforcement, per-session seat counter, sign-up lead time, translated module titles and descriptions. Dedicated Formations admin page with per-module occupancy gauge, participants accordion, CSV + XLS exports sorted chronologically for the teacher.', 'pay4all-form' )
		);
	}

	/**
	 * Teaser for the multilingual newsletter feature (Pay4All Pro).
	 */
	public static function render_newsletters_pro() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		self::render_pro_feature(
			__( 'Newsletters', 'pay4all-form' ),
			__( 'Create multilingual e-mail campaigns (FR / DE / IT / EN) and broadcast them to your customer list. Pre-built templates for free announcements, a specific product or a promo code. TinyMCE editor with clickable variables ({first_name}, {product_title}, {promo_code}…), per-language CTA button, one-click unsubscribe. Send throttled in batches (default 20 / 15 min) so shared hosts stay happy.', 'pay4all-form' )
		);
	}

	/**
	 * Teaser for the Gift card product type (Pay4All Pro). Description is
	 * auto-translated via .po/.mo, so a merchant browsing in FR / DE / IT
	 * lands on the right language.
	 */
	public static function render_giftcards_pro() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		self::render_pro_feature(
			__( 'Gift cards', 'pay4all-form' ),
			__( 'A « Gift card » product type that sells prepaid vouchers with preset or free amounts. Each purchased card gets a unique 6-character code (letters + digits, case-insensitive at redemption), redeemable online as a promo code with automatic partial deduction. Buyer and recipient both receive a branded e-mail with the code, amount, expiry and (optionally) the store address for in-person use. Includes a staff-facing QR scan page for in-store balance checks, deductions and quick issuance of blank physical cards.', 'pay4all-form' )
		);
	}

	/**
	 * Teaser for the recurring-billing Subscription product type (Pay4All Pro
	 * + Pay4All Stripe). Description is auto-translated via .po/.mo, so a
	 * merchant browsing in FR / DE / IT lands on the right language.
	 */
	public static function render_subscriptions_pro() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		self::render_pro_feature(
			__( 'Subscriptions', 'pay4all-form' ),
			__( 'A « Subscription » product type that sells recurring plans (day / week / month / quarter / semester / year), each with its own price and description. Handles free trials, cancellations and reactivations from the customer account. Requires Pay4All Stripe as the recurring-billing engine. Dedicated « Subscriptions » admin page with product / status filters, XLS export and per-row deletion.', 'pay4all-form' )
		);
	}

	/**
	 * Shared teaser renderer for Pro-only submenu entries. Kept here (not in a
	 * dedicated template) because the payload is a two-string bag — inlining
	 * beats juggling include vars.
	 */
	private static function render_pro_feature( string $title, string $description ) : void {
		$go_pro_url = admin_url( 'admin.php?page=' . \Pay4All\Form\Admin\Menu::SLUG_GO_PRO );
		?>
		<div class="wrap p4all-pro">
			<h1>
				<?php echo esc_html( $title ); ?>
				<span style="display:inline-block;background:#ffba00;color:#1d2327;font-weight:700;font-size:12px;padding:2px 10px;border-radius:12px;margin-left:10px;vertical-align:middle;text-transform:uppercase;letter-spacing:.02em;">PRO</span>
			</h1>

			<div class="notice notice-warning inline" style="margin:12px 0 18px;padding:14px 18px;border-left-width:4px;background:#fff8e5;max-width:780px;">
				<p style="margin:0;font-size:14px;">
					<strong><?php esc_html_e( 'This feature is part of Pay4All Shop Pro.', 'pay4all-form' ); ?></strong>
				</p>
			</div>

			<div class="p4all-color-section" style="max-width:780px;">
				<p style="font-size:14px;line-height:1.6;">
					<?php echo esc_html( $description ); ?>
				</p>
				<p style="margin-top:24px;">
					<a class="button button-primary button-hero" href="<?php echo esc_url( $go_pro_url ); ?>">
						<?php esc_html_e( 'Upgrade to PRO', 'pay4all-form' ); ?>
					</a>
				</p>
				<p style="margin-top:14px;color:#555;">
					<?php esc_html_e( 'Pay4All Shop Pro is distributed from pay4all.net with a one-month free trial. No licence key required until the trial ends.', 'pay4all-form' ); ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Resolve the pay4all.net landing-page locale from the current admin locale.
	 * Reused by both templates so links deep-link the visitor's language.
	 */
	public static function admin_lang() : string {
		$lang = strtolower( substr( (string) determine_locale(), 0, 2 ) );
		return in_array( $lang, [ 'fr', 'de', 'it', 'en' ], true ) ? $lang : 'fr';
	}
}
