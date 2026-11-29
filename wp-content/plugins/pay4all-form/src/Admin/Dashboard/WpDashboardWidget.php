<?php
namespace Pay4All\Form\Admin\Dashboard;

use Pay4All\Form\Admin\Menu;
use Pay4All\Form\Admin\Orders\Statuses;
use Pay4All\Form\PostTypes;
use Pay4All\Form\Services\Currency;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Adds a « Pay4All SHOP » widget to the main WordPress dashboard
 * (index.php) so the merchant sees monthly / yearly / lifetime order
 * counts + revenue and the current backlog without opening the plugin
 * menu. Values reuse Dashboard\Page::stats() so the two dashboards
 * cannot drift.
 */
final class WpDashboardWidget {

	private const WIDGET_ID = 'p4all_shop_overview';

	public static function register() : void {
		add_action( 'wp_dashboard_setup', [ self::class, 'add_widget' ] );
	}

	public static function add_widget() : void {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		wp_add_dashboard_widget(
			self::WIDGET_ID,
			__( 'Pay4All SHOP', 'pay4all-form' ),
			[ self::class, 'render' ]
		);
	}

	public static function render() : void {
		$stats = Page::stats();

		$orders_url  = admin_url( 'edit.php?post_type=' . PostTypes::ORDER );
		$new_url     = add_query_arg( 'post_status', Statuses::NEW_ORDER, $orders_url );
		$process_url = add_query_arg( 'post_status', Statuses::PROCESS,   $orders_url );
		$products_url = admin_url( 'edit.php?post_type=' . PostTypes::PRODUCT );
		$forms_url    = admin_url( 'edit.php?post_type=' . PostTypes::FORM );
		$shop_url    = admin_url( 'admin.php?page=' . Menu::SLUG_DASHBOARD );

		$rows = [
			[
				'label'  => __( 'Orders this month', 'pay4all-form' ),
				'count'  => (int) $stats['orders_month'],
				'amount' => Currency::format_amount( (float) $stats['revenue_month'] ),
				'url'    => $orders_url,
			],
			[
				'label'  => __( 'Orders this year', 'pay4all-form' ),
				'count'  => (int) $stats['orders_year'],
				'amount' => Currency::format_amount( (float) $stats['revenue_year'] ),
				'url'    => $orders_url,
			],
			[
				'label'  => __( 'Total orders', 'pay4all-form' ),
				'count'  => (int) $stats['orders_total'],
				'amount' => Currency::format_amount( (float) $stats['revenue_total'] ),
				'url'    => $orders_url,
			],
		];

		$backlog = [
			[
				'label'   => __( 'New to process', 'pay4all-form' ),
				'count'   => (int) $stats['orders_pending'],
				'caption' => __( 'Status "New"', 'pay4all-form' ),
				'url'     => $new_url,
			],
			[
				'label'   => __( 'Processing', 'pay4all-form' ),
				'count'   => (int) $stats['orders_processing'],
				'caption' => __( 'Orders in progress', 'pay4all-form' ),
				'url'     => $process_url,
			],
			[
				'label'   => __( 'Active products', 'pay4all-form' ),
				'count'   => (int) $stats['products_count'],
				'caption' => __( 'Published', 'pay4all-form' ),
				'url'     => $products_url,
			],
			[
				'label'   => __( 'Published forms', 'pay4all-form' ),
				'count'   => (int) $stats['forms_count'],
				'caption' => __( 'Published', 'pay4all-form' ),
				'url'     => $forms_url,
			],
		];

		self::print_styles();
		?>
		<div class="p4all-wp-widget">
			<div class="p4all-wp-widget__grid p4all-wp-widget__grid--money">
				<?php foreach ( $rows as $row ) : ?>
					<a class="p4all-wp-widget__card" href="<?php echo esc_url( $row['url'] ); ?>">
						<span class="p4all-wp-widget__label"><?php echo esc_html( $row['label'] ); ?></span>
						<span class="p4all-wp-widget__count"><?php echo esc_html( number_format_i18n( $row['count'] ) ); ?></span>
						<span class="p4all-wp-widget__amount"><?php echo esc_html( $row['amount'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
			<div class="p4all-wp-widget__grid p4all-wp-widget__grid--counters">
				<?php foreach ( $backlog as $row ) : ?>
					<a class="p4all-wp-widget__card p4all-wp-widget__card--compact" href="<?php echo esc_url( $row['url'] ); ?>">
						<span class="p4all-wp-widget__label"><?php echo esc_html( $row['label'] ); ?></span>
						<span class="p4all-wp-widget__count"><?php echo esc_html( number_format_i18n( $row['count'] ) ); ?></span>
						<span class="p4all-wp-widget__caption"><?php echo esc_html( $row['caption'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
			<p class="p4all-wp-widget__footer">
				<a href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'Open the Pay4All SHOP dashboard →', 'pay4all-form' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Inline CSS scoped to `.p4all-wp-widget` so we don't leak into other
	 * dashboard widgets. Emitted with the widget content because
	 * `wp_add_dashboard_widget` runs after `admin_enqueue_scripts`, which
	 * would otherwise be the natural spot for wp_add_inline_style().
	 */
	private static function print_styles() : void {
		static $printed = false;
		if ( $printed ) { return; }
		$printed = true;
		echo '<style id="p4all-wp-widget-css">'
			. '.p4all-wp-widget__grid{display:grid;gap:8px;margin-bottom:12px;}'
			. '.p4all-wp-widget__grid--money{grid-template-columns:repeat(3,1fr);}'
			. '.p4all-wp-widget__grid--counters{grid-template-columns:repeat(2,1fr);}'
			. '.p4all-wp-widget__card{display:flex;flex-direction:column;gap:2px;padding:10px 12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;text-decoration:none;color:inherit;transition:background .15s ease,border-color .15s ease;}'
			. '.p4all-wp-widget__card:hover{background:#f0f6fc;border-color:#2271b1;}'
			. '.p4all-wp-widget__card:focus{outline:2px solid #2271b1;outline-offset:1px;}'
			. '.p4all-wp-widget__label{font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.03em;color:#50575e;}'
			. '.p4all-wp-widget__count{font-size:20px;font-weight:700;color:#1d2327;line-height:1.1;}'
			. '.p4all-wp-widget__amount{font-size:13px;font-weight:600;color:#2271b1;}'
			. '.p4all-wp-widget__caption{font-size:11px;color:#646970;}'
			. '.p4all-wp-widget__footer{margin:8px 0 0;text-align:right;}'
			. '.p4all-wp-widget__footer a{text-decoration:none;font-weight:500;}'
			. '@media(max-width:782px){.p4all-wp-widget__grid--money,.p4all-wp-widget__grid--counters{grid-template-columns:1fr 1fr;}}'
			. '</style>';
	}
}
