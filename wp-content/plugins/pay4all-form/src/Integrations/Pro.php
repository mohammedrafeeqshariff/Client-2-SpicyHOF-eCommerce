<?php
namespace Pay4All\Form\Integrations;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Detection of Pay4All Pro + filter scaffolding for the manual payment methods.
 *
 * Pay4All Pro can:
 *  - add itself to `p4all_available_payment_methods`
 *  - hook into `p4all_after_order_created` to launch a TWINT charge
 *  - filter `p4all_payment_required` and `p4all_process_payment`
 */
final class Pro {

	public static function register() : void {
		add_filter( 'p4all_available_payment_methods', [ self::class, 'manual_methods' ], 10, 2 );
	}

	public static function is_active() : bool {
		return defined( 'P4ALL_PRO_VERSION' ) || function_exists( 'p4all_pro_is_active' ) ||
			class_exists( '\\Twnt4All\\Pay4All\\LicenseManager' );
	}

	/**
	 * Stricter check : is the actual Pay4All Pro plugin loaded ? Some sibling
	 * plugins (notably pay4all-for-twint) also set the shared
	 * P4ALL_PRO_VERSION flag consumed by is_active(), so is_active() alone is
	 * too loose to gate features that ONLY Pay4All Pro ships : Excel exports,
	 * product import/export, colour theming, abandoned-cart admin, etc.
	 *
	 * The bootstrap class \Pay4All\Pro\Plugin only exists in pay4all-pro, so
	 * class_exists() gives us the specific plugin without coupling to a
	 * versioned constant.
	 */
	public static function is_pay4all_pro_installed() : bool {
		return class_exists( '\\Pay4All\\Pro\\Plugin' );
	}

	/**
	 * Truthiness of the Pro *licence*, not just the plugin's presence on
	 * disk. Delegates to the `p4all_form_pro_active` filter which the Pro
	 * plugin hooks with its `LicenseManager::is_feature_allowed()` result
	 * (see Pay4All\Pro\Integrations\Pay4AllForm::is_licensed).
	 *
	 * When Pro is missing altogether, no callback answers the filter and
	 * we get back the default `false`. When Pro is installed but the
	 * trial/subscription has expired, the callback returns false so we
	 * behave as if Pro were absent - the free plugin can then re-expose
	 * its Pro-teaser submenu entries so the merchant sees why the Pro
	 * features have gone.
	 */
	public static function is_licensed() : bool {
		return (bool) apply_filters( 'p4all_form_pro_active', false );
	}

	/**
	 * Strict check : is pay4all-for-twint really loaded ? Used to decide
	 * whether to lock the store currency to CHF on /pay4all-form-settings.
	 * `is_active()` is too broad because it also fires for pay4all-pro OR
	 * any sibling plugin that shares the P4ALL_PRO_VERSION flag - and CHF
	 * only makes sense when TWINT charging is actually available, which
	 * requires the pay4all-for-twint plugin specifically.
	 *
	 * The bootstrap class \Twnt4All\Bootstrap only loads when
	 * pay4all-for-twint is active, so class_exists() gives us the exact
	 * signal without coupling to a shared constant.
	 */
	public static function is_twint_active() : bool {
		return class_exists( '\\Twnt4All\\Bootstrap' );
	}

	public static function version() : string {
		if ( defined( 'P4ALL_PRO_VERSION' ) ) { return (string) P4ALL_PRO_VERSION; }
		return '';
	}

	/**
	 * Returns the manual payment methods registered by Pay4All Form (Pro adds its own).
	 *
	 * @param array<string,array{label:string,description?:string}> $methods
	 * @param int $form_id
	 * @return array<string,array{label:string,description?:string}>
	 */
	public static function manual_methods( array $methods, int $form_id ) : array {
		// Manual methods are always available globally. The per-form picker
		// decides which ones are actually proposed at checkout.
		// Descriptions come from Schema::payment_description() which handles
		// the per-language override chain (current lang → primary lang →
		// legacy single-string setting → built-in localised default).
		$methods['pickup'] = [
			'label'       => __( 'Pay at pickup', 'pay4all-form' ),
			'description' => \Pay4All\Form\Admin\Settings\Schema::payment_description( 'pickup' ),
		];
		$methods['on_delivery'] = [
			'label'       => __( 'Pay on delivery', 'pay4all-form' ),
			'description' => \Pay4All\Form\Admin\Settings\Schema::payment_description( 'on_delivery' ),
		];
		$methods['bank_transfer'] = [
			'label'       => __( 'Bank transfer', 'pay4all-form' ),
			// Multi-line description : IBAN / BIC / Beneficiary — the placeholder
			// text is a template with fake data, so a merchant who leaves the
			// field empty at least sees the expected shape at checkout instead
			// of nothing.
			'description' => \Pay4All\Form\Admin\Settings\Schema::payment_description( 'bank_transfer' ),
		];
		// TWINT payments go through Pay4All Pro, which adds 'twint_auto' on
		// top of this list via its own filter when the licence is active.
		return $methods;
	}
}
