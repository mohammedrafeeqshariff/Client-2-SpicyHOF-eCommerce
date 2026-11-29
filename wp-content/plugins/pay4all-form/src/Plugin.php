<?php
namespace Pay4All\Form;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Main plugin bootstrap. Wires every subsystem.
 */
final class Plugin {

	/** @var Plugin|null */
	private static $instance = null;

	/** @var bool */
	private $booted = false;

	public static function instance() : Plugin {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot() : void {
		if ( $this->booted ) { return; }
		$this->booted = true;

		I18n::register();
		PostTypes::register();
		Domain\Order::register();
		Admin\Orders\Statuses::register();

		if ( is_admin() ) {
			Admin\Assets::register();
			Admin\Menu::register();
			Admin\PostStates::register();
			Admin\Dashboard\Page::register();
			Admin\Dashboard\WpDashboardWidget::register();
			Admin\ShortcodeVideoTutorial::register();
			Admin\Forms\Builder::register();
			Admin\Forms\Duplicator::register();
			Admin\Products\MetaBoxes::register();
			Admin\Products\LinkPicker::register();
			Admin\Products\Duplicator::register();
			Admin\Delivery\MetaBoxes::register();
			Admin\Orders\ListTable::register();
			Admin\Orders\Detail::register();
			Admin\Orders\PdfDownload::register();
			Admin\Orders\RegenerateDownloads::register();
			Admin\Settings\Page::register();
			Admin\Help\Page::register();
			Admin\AddOns\Page::register();
			Admin\Notices\ProPromotion::register();
			Admin\Notices\StripePromotion::register();
			Admin\Csv\Exporter::register();
			Admin\Products\PortManager::register();
			Admin\Customers\Page::register();
			Admin\Promos\MetaBoxes::register();
			Admin\Promos\UsagesPage::register();
		}

		Frontend\Assets::register();
		Frontend\Shortcode::register();
		Frontend\Submission::register();
		Frontend\NonceRefresh::register();
		Frontend\ThankyouEndpoint::register();
		Frontend\Endpoints::register();
		Frontend\FormPreview::register();
		Frontend\CustomerRecorder::register();
		Frontend\PromoAjax::register();
		Integrations\AccountShortcodeFallback::register();
		Frontend\CountryDetect::register();
		Frontend\Signup::register();
		Frontend\SignupAjax::register();
		Frontend\SignupEndpoint::register();

		Services\Privacy::register();
		Services\TermsPageSync::register();
		Services\Mailer::register();
		Integrations\Pro::register();

		// File-copy upgrade safety net for the customers table : dbDelta
		// is a no-op when the schema is already up to date, so checking
		// once per boot only costs one option lookup.
		self::ensure_customers_schema();
		self::ensure_promo_usages_schema();
		self::ensure_training_stock_schema();
	}

	/**
	 * Bumps and runs the customers table install for merchants who
	 * file-copy the plugin (skipping the activation hook). Version-gated
	 * so dbDelta only re-runs when the schema signature changes.
	 *   1 : initial table (email + firstname + lastname + phone + opt_out_promo + source + orders_count + last_form_id + last_order_id + timestamps)
	 *   2 : + lang column, + unsubscribe_token column
	 */
	private static function ensure_customers_schema() : void {
		$target    = '2';
		$installed = (string) get_option( 'p4all_form_customers_schema', '' );
		if ( $installed === $target ) { return; }
		Activator::install_customers_table();
		update_option( 'p4all_form_customers_schema', $target, false );
	}

	/**
	 * Same safety net for the promo-code usage history table. Bumped
	 * whenever the schema changes shape (new column, new index).
	 *   1 : initial table (promo_id + order_id + code + email + discount_amount + order_total + created_at ; UNIQUE promo_id/order_id).
	 */
	private static function ensure_promo_usages_schema() : void {
		$target    = '1';
		$installed = (string) get_option( 'p4all_form_promo_usages_schema', '' );
		if ( $installed === $target ) { return; }
		Activator::install_promo_usages_table();
		update_option( 'p4all_form_promo_usages_schema', $target, false );
	}

	/**
	 * Training-stock table (per-date bookings for TYPE_TRAINING products,
	 * unlocked by pay4all-pro). Guarded so free installs that never see
	 * a training product still get the table for free -- reactivating
	 * Pro later then finds the schema already in place.
	 *   1 : initial table (product_id + module_id + session_date + stock + sold).
	 *   2 : + sort column (merchant drag-drop order of session rows).
	 */
	private static function ensure_training_stock_schema() : void {
		$target    = '2';
		$installed = (string) get_option( 'p4all_form_training_stock_schema', '' );
		if ( $installed === $target ) { return; }
		Domain\TrainingStock::install();
		update_option( 'p4all_form_training_stock_schema', $target, false );
	}
}
