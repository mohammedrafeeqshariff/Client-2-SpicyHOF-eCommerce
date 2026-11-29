<?php
namespace Pay4All\Form\Admin\Customers;

use Pay4All\Form\Admin\Menu;
use Pay4All\Form\Admin\Settings\Schema;
use Pay4All\Form\Domain\Customer;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Admin page "Pay4All Shop > Customers".
 *
 * Sortable list of every customer captured by CustomerRecorder + a CSV
 * import textarea with a mandatory "existing customers" attestation.
 * Every mutation goes through an admin-post handler with nonce + cap
 * check. Kept minimalist : pagination is 200 rows, search filters via
 * LIKE.
 */
final class Page {

	public const SLUG                 = 'pay4all-form-customers';
	public const IMPORT_ACTION        = 'p4all_customers_import';
	public const TOGGLE_OPTOUT_ACTION = 'p4all_customers_toggle_optout';
	public const DELETE_ACTION        = 'p4all_customers_delete';
	public const BULK_DELETE_ACTION   = 'p4all_customers_bulk_delete';
	public const EDIT_ACTION          = 'p4all_customers_edit';
	// Export actions. CSV lives here (built-in) ; XLS is registered by
	// Pay4All Pro (see pay4all-pro/src/Integrations/CustomersXlsxExport.php)
	// and reuses this class's `export_dataset()` helper for the payload.
	public const EXPORT_CSV_ACTION    = 'p4all_customers_export_csv';
	public const EXPORT_XLS_ACTION    = 'p4all_customers_export_xls';
	public const EXPORT_NONCE_ACTION  = 'p4all_customers_export';

	public const PER_PAGE_META = 'p4all_customers_per_page';
	public const HIDDEN_META   = 'manage' . 'customerspagepay4all-formcustomers' . 'columnshidden'; // matches WP's magic key for hidden columns.

	public static function register() : void {
		add_action( 'admin_menu',                              [ self::class, 'add_submenu' ], 20 );
		add_action( 'admin_post_' . self::IMPORT_ACTION,       [ self::class, 'handle_import' ] );
		add_action( 'admin_post_' . self::TOGGLE_OPTOUT_ACTION,[ self::class, 'handle_toggle_optout' ] );
		add_action( 'admin_post_' . self::DELETE_ACTION,       [ self::class, 'handle_delete' ] );
		add_action( 'admin_post_' . self::BULK_DELETE_ACTION,  [ self::class, 'handle_bulk_delete' ] );
		add_action( 'admin_post_' . self::EDIT_ACTION,         [ self::class, 'handle_edit' ] );
		add_action( 'admin_post_' . self::EXPORT_CSV_ACTION,   [ self::class, 'handle_export_csv' ] );
		// Persist the merchant's screen-option choices ; WP's default
		// filter refuses unknown option keys unless a plugin whitelists them.
		add_filter( 'set-screen-option',        [ self::class, 'save_screen_option' ], 10, 3 );
		add_filter( 'set_screen_option_' . self::PER_PAGE_META, [ self::class, 'save_screen_option' ], 10, 3 );
	}

	public static function add_submenu() : void {
		$hook = add_submenu_page(
			Menu::SLUG_TOP,
			__( 'Customers', 'pay4all-form' ),
			__( 'Customers', 'pay4all-form' ),
			'manage_options',
			self::SLUG,
			[ self::class, 'render' ]
		);
		if ( $hook ) {
			// Register screen options / column headers only when the
			// merchant actually loads the page — earlier registration is
			// wasted work + WP's add_screen_option() only takes effect
			// during the load-{hook} phase.
			add_action( 'load-' . $hook, [ self::class, 'on_load' ] );
		}
	}

	/**
	 * Screen Options setup : per-page selector + column visibility. Runs
	 * on the load-{page_hook} phase so WP wires the built-in « Screen
	 * Options » drop-down + « Hide columns » checkboxes for free.
	 */
	public static function on_load() : void {
		add_screen_option( 'per_page', [
			'label'   => __( 'Customers per page', 'pay4all-form' ),
			'default' => 50,
			'option'  => self::PER_PAGE_META,
		] );

		// Column-visibility bag — WP's manage_columns filter powers the
		// « Screen Options » checkbox list. Column keys must match what
		// render() emits in <th data-colname="…"> below.
		add_filter( 'manage_' . get_current_screen()->id . '_columns', [ self::class, 'screen_columns' ] );
	}

	/**
	 * Column catalogue used by the Screen Options « Hide columns »
	 * checkbox list. Not every entry is togglable : Email + actions stay
	 * visible so a merchant can't lock themselves out of the row.
	 *
	 * @return array<string,string>
	 */
	public static function screen_columns() : array {
		return [
			'firstname'     => __( 'First name',    'pay4all-form' ),
			'lastname'      => __( 'Last name',     'pay4all-form' ),
			'phone'         => __( 'Phone',         'pay4all-form' ),
			'lang'          => __( 'Language',      'pay4all-form' ),
			'orders_count'  => __( 'Orders',        'pay4all-form' ),
			'opt_out_promo' => __( 'Mailing',       'pay4all-form' ),
			'source'        => __( 'Source',        'pay4all-form' ),
			'created_at'    => __( 'Created',       'pay4all-form' ),
			'updated_at'    => __( 'Updated',       'pay4all-form' ),
		];
	}

	/**
	 * Whitelisting hook so `set_user_setting()` persists our per-page
	 * value. Returning $value tells WP « yes, we own this option key »
	 * ; returning $status keeps WP's default handling for anything else.
	 *
	 * @param mixed  $status
	 * @param string $option
	 * @param mixed  $value
	 * @return mixed
	 */
	public static function save_screen_option( $status, $option, $value ) {
		if ( $option === self::PER_PAGE_META ) {
			$v = (int) $value;
			return $v > 0 && $v <= 500 ? $v : 50;
		}
		return $status;
	}

	/**
	 * Reads the merchant's saved per-page choice ; falls back to 50 when
	 * unset (their first visit) or nulled by save_screen_option's clamp.
	 */
	private static function per_page() : int {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) { return 50; }
		$v = (int) get_user_meta( $user_id, self::PER_PAGE_META, true );
		return $v > 0 ? $v : 50;
	}

	/**
	 * Reads the merchant's hidden-columns picks so we can skip the
	 * matching <th>/<td> during render.
	 *
	 * @return string[]
	 */
	private static function hidden_columns() : array {
		$screen = get_current_screen();
		if ( ! $screen ) { return []; }
		$raw = (array) get_hidden_columns( $screen );
		return array_values( array_filter( $raw ) );
	}

	public static function render() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		// Sub-view routing : the Statistics screen lives on the same
		// admin slug (no extra submenu entry needed) — merchants click
		// the « Statistics » button next to Search to switch view.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view routing.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( (string) $_GET['action'] ) ) : '';
		if ( $action === 'stats' ) {
			StatsPage::render();
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only URL flag ; the mutating handler uses a separate nonce.
		$edit_id = isset( $_GET['edit_id'] ) ? absint( wp_unslash( $_GET['edit_id'] ) ) : 0;
		if ( $edit_id > 0 ) {
			self::render_edit_form( $edit_id );
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search filter.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paginator.
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$per_page = self::per_page();
		$offset   = ( $paged - 1 ) * $per_page;
		$rows     = Customer::list_rows( $per_page, $offset, $search );
		$total    = Customer::count_all();
		$hidden   = self::hidden_columns();
		$is_hidden = static function ( string $col ) use ( $hidden ) : string {
			return in_array( $col, $hidden, true ) ? ' class="hidden"' : '';
		};
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Customers', 'pay4all-form' ); ?></h1>
			<p class="description" style="margin:0 0 16px;">
				<?php
				printf(
					/* translators: %d = total number of customers in the directory. */
					esc_html( _n( '%d customer stored.', '%d customers stored.', $total, 'pay4all-form' ) ),
					(int) $total
				);
				?>
			</p>

			<?php self::render_flash(); ?>

			<form method="get" style="margin:8px 0 16px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>"
				       placeholder="<?php esc_attr_e( 'Search (email, name, phone)', 'pay4all-form' ); ?>"
				       style="min-width:280px;">
				<button type="submit" class="button"><?php esc_html_e( 'Search', 'pay4all-form' ); ?></button>
				<a class="button"
				   href="<?php echo esc_url( add_query_arg( [ 'page' => self::SLUG, 'action' => 'stats' ], admin_url( 'admin.php' ) ) ); ?>">
					<span class="dashicons dashicons-chart-line" style="vertical-align:middle;font-size:14px;line-height:1.4;"></span>
					<?php esc_html_e( 'Statistics', 'pay4all-form' ); ?>
				</a>

				<?php
					// Export buttons : CSV always available, XLS only when
					// Pay4All Pro is installed (Pro owns the .xlsx writer).
					// Both preserve the current search filter so exporting
					// after a search only ships the matching rows.
					$p4a_export_csv_url = wp_nonce_url(
						add_query_arg(
							[ 'action' => self::EXPORT_CSV_ACTION, 's' => $search ],
							admin_url( 'admin-post.php' )
						),
						self::EXPORT_NONCE_ACTION
					);
					$p4a_export_xls_url = wp_nonce_url(
						add_query_arg(
							[ 'action' => self::EXPORT_XLS_ACTION, 's' => $search ],
							admin_url( 'admin-post.php' )
						),
						self::EXPORT_NONCE_ACTION
					);
					$p4a_export_pro = \Pay4All\Form\Integrations\Pro::is_pay4all_pro_installed();
				?>
				<a class="button" href="<?php echo esc_url( $p4a_export_csv_url ); ?>">
					<span class="dashicons dashicons-media-spreadsheet" style="vertical-align:middle;font-size:14px;line-height:1.4;"></span>
					<?php esc_html_e( 'Export CSV', 'pay4all-form' ); ?>
				</a>
				<?php if ( $p4a_export_pro ) : ?>
					<a class="button" href="<?php echo esc_url( $p4a_export_xls_url ); ?>">
						<span class="dashicons dashicons-media-spreadsheet" style="vertical-align:middle;font-size:14px;line-height:1.4;"></span>
						<?php esc_html_e( 'Export XLS', 'pay4all-form' ); ?>
					</a>
				<?php endif; ?>
				<?php if ( $search !== '' ) : ?>
					<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>">
						<?php esc_html_e( 'Clear', 'pay4all-form' ); ?>
					</a>
				<?php endif; ?>
			</form>

			<?php self::render_import_box(); ?>

			<?php if ( empty( $rows ) ) : ?>
				<p><?php esc_html_e( 'No customers to display.', 'pay4all-form' ); ?></p>
			<?php else :
				$bulk_form_id = 'p4all-customers-bulk-form';
				$bulk_nonce   = wp_create_nonce( self::BULK_DELETE_ACTION );
				?>
				<form id="<?php echo esc_attr( $bulk_form_id ); ?>"
				      method="post"
				      action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
				      onsubmit="return p4allCustomersBulkConfirm(this);">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::BULK_DELETE_ACTION ); ?>">
					<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $bulk_nonce ); ?>">
				</form>
				<div class="tablenav top" style="margin:8px 0;display:flex;align-items:center;gap:8px;">
					<button type="submit" form="<?php echo esc_attr( $bulk_form_id ); ?>" class="button button-primary" id="p4all-customers-bulk-btn" disabled>
						<?php esc_html_e( 'Delete selection', 'pay4all-form' ); ?>
						(<span id="p4all-customers-bulk-count">0</span>)
					</button>
				</div>
				<table class="widefat striped" id="p4all-customers-table">
					<thead>
						<tr>
							<td class="check-column" style="width:2.2em;">
								<input type="checkbox" id="p4all-customers-select-all" aria-label="<?php esc_attr_e( 'Select all', 'pay4all-form' ); ?>">
							</td>
							<th><?php esc_html_e( 'Email', 'pay4all-form' ); ?></th>
							<th<?php echo $is_hidden( 'firstname' );     // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- inline `class="hidden"` string literal. ?>><?php esc_html_e( 'First name', 'pay4all-form' ); ?></th>
							<th<?php echo $is_hidden( 'lastname' );      // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php esc_html_e( 'Last name', 'pay4all-form' ); ?></th>
							<th<?php echo $is_hidden( 'phone' );         // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php esc_html_e( 'Phone', 'pay4all-form' ); ?></th>
							<th<?php echo $is_hidden( 'lang' );          // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php esc_html_e( 'Language', 'pay4all-form' ); ?></th>
							<th<?php echo $is_hidden( 'orders_count' );  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php esc_html_e( 'Orders', 'pay4all-form' ); ?></th>
							<th<?php echo $is_hidden( 'opt_out_promo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php esc_html_e( 'Mailing', 'pay4all-form' ); ?></th>
							<th<?php echo $is_hidden( 'source' );        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php esc_html_e( 'Source', 'pay4all-form' ); ?></th>
							<th<?php echo $is_hidden( 'created_at' );    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php esc_html_e( 'Created', 'pay4all-form' ); ?></th>
							<th<?php echo $is_hidden( 'updated_at' );    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php esc_html_e( 'Updated', 'pay4all-form' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'pay4all-form' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td class="check-column">
								<input type="checkbox"
								       class="p4all-customers-row-cb"
								       name="ids[]"
								       value="<?php echo (int) $row['id']; ?>"
								       form="<?php echo esc_attr( $bulk_form_id ); ?>"
								       style="margin-left:10px;"
								       aria-label="<?php
								       printf(
								           /* translators: %s = customer email. */
								           esc_attr__( 'Select %s', 'pay4all-form' ),
								           esc_attr( (string) $row['email'] )
								       );
								       ?>">
							</td>
							<?php
							$edit_url = add_query_arg(
								[ 'page' => self::SLUG, 'edit_id' => (int) $row['id'] ],
								admin_url( 'admin.php' )
							);
							$is_optout = (int) $row['opt_out_promo'] === 1;
							$optout_label = $is_optout
								? __( 'Opted out - click to re-enable promotional e-mails', 'pay4all-form' )
								: __( 'Opted in - click to block promotional e-mails', 'pay4all-form' );
							?>
							<td>
								<a href="<?php echo esc_url( $edit_url ); ?>">
									<?php echo esc_html( (string) $row['email'] ); ?>
								</a>
							</td>
							<td<?php echo $is_hidden( 'firstname' );     // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( (string) $row['firstname'] ); ?></td>
							<td<?php echo $is_hidden( 'lastname' );      // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( (string) $row['lastname'] ); ?></td>
							<td<?php echo $is_hidden( 'phone' );         // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( (string) $row['phone'] ); ?></td>
							<td<?php echo $is_hidden( 'lang' );          // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( strtoupper( (string) ( $row['lang'] ?? '' ) ) ); ?></td>
							<td<?php echo $is_hidden( 'orders_count' );  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo (int) $row['orders_count']; ?></td>
							<td<?php echo $is_hidden( 'opt_out_promo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
									<?php wp_nonce_field( self::TOGGLE_OPTOUT_ACTION, '_p4all_customer_nonce' ); ?>
									<input type="hidden" name="action" value="<?php echo esc_attr( self::TOGGLE_OPTOUT_ACTION ); ?>">
									<input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
									<?php // The visible control is either a Lucide « ban »
										// (blocked) or a Lucide « check » (allowed) icon.
										// The real checkbox is visually hidden so the merchant's
										// click still fires the toggle path.
										$icon_color = $is_optout ? '#d63638' : '#00a32a';
										$icon_svg   = $is_optout
											? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line></svg>'
											: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';
									?>
									<label class="p4all-optout-toggle" title="<?php echo esc_attr( $optout_label ); ?>"
									       style="display:inline-flex;align-items:center;justify-content:center;cursor:pointer;width:28px;height:28px;border-radius:4px;color:<?php echo esc_attr( $icon_color ); ?>;">
										<input type="checkbox"
										       name="opt_out_promo"
										       value="1"
										       <?php checked( $is_optout ); ?>
										       onchange="this.form.submit();"
										       style="position:absolute;opacity:0;pointer-events:none;">
										<span class="screen-reader-text"><?php esc_html_e( 'Opt-out of promotions', 'pay4all-form' ); ?></span>
										<?php echo wp_kses( $icon_svg, [
											'svg'      => [ 'width' => [], 'height' => [], 'viewbox' => [], 'fill' => [], 'stroke' => [], 'stroke-width' => [], 'stroke-linecap' => [], 'stroke-linejoin' => [], 'aria-hidden' => [] ],
											'circle'   => [ 'cx' => [], 'cy' => [], 'r' => [] ],
											'line'     => [ 'x1' => [], 'y1' => [], 'x2' => [], 'y2' => [] ],
											'polyline' => [ 'points' => [] ],
										] ); ?>
									</label>
								</form>
							</td>
							<td<?php echo $is_hidden( 'source' );     // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( self::source_label( (string) $row['source'] ) ); ?></td>
							<td<?php echo $is_hidden( 'created_at' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( self::fmt_date( (string) $row['created_at'] ) ); ?></td>
							<td<?php echo $is_hidden( 'updated_at' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( self::fmt_date( (string) ( $row['updated_at'] ?? '' ) ) ); ?></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;"
								      onsubmit="return confirm('<?php echo esc_js( __( 'Delete this customer?', 'pay4all-form' ) ); ?>');">
									<?php wp_nonce_field( self::DELETE_ACTION, '_p4all_customer_nonce' ); ?>
									<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ACTION ); ?>">
									<input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
									<button class="button button-small button-link-delete" type="submit" title="<?php esc_attr_e( 'Delete', 'pay4all-form' ); ?>">×</button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<?php
				// Pagination bar — WP's native paginate_links() rendered
				// with the current search preserved so the merchant can
				// keep browsing narrowed results across pages.
				$total_pages = (int) ceil( $total / max( 1, $per_page ) );
				if ( $total_pages > 1 ) {
					$base = add_query_arg( [ 'page' => self::SLUG, 's' => $search ], admin_url( 'admin.php' ) );
					$links = paginate_links( [
						'base'      => add_query_arg( 'paged', '%#%', $base ),
						'format'    => '',
						'current'   => $paged,
						'total'     => $total_pages,
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
					] );
					if ( $links ) {
						echo '<div class="tablenav bottom" style="margin-top:12px;"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
					}
				}
				?>

				<script>
				(function () {
					var table   = document.getElementById('p4all-customers-table');
					if (!table) return;
					var master  = document.getElementById('p4all-customers-select-all');
					var rowCbs  = table.querySelectorAll('.p4all-customers-row-cb');
					var btn     = document.getElementById('p4all-customers-bulk-btn');
					var counter = document.getElementById('p4all-customers-bulk-count');
					function refresh() {
						var n = 0;
						for (var i = 0; i < rowCbs.length; i++) { if (rowCbs[i].checked) n++; }
						counter.textContent = n;
						btn.disabled = (n === 0);
						if (master) { master.checked = (n > 0 && n === rowCbs.length); }
					}
					if (master) {
						master.addEventListener('change', function () {
							for (var i = 0; i < rowCbs.length; i++) { rowCbs[i].checked = master.checked; }
							refresh();
						});
					}
					for (var i = 0; i < rowCbs.length; i++) {
						rowCbs[i].addEventListener('change', refresh);
					}
					window.p4allCustomersBulkConfirm = function () {
						var n = 0;
						for (var i = 0; i < rowCbs.length; i++) { if (rowCbs[i].checked) n++; }
						if (n === 0) return false;
						return window.confirm(
							<?php echo wp_json_encode( __( 'Delete the selected customers permanently?', 'pay4all-form' ) ); ?>
							+ ' (' + n + ')'
						);
					};
					refresh();
				})();
				</script>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Simple edit view — reached by clicking a customer's e-mail on the
	 * list. E-mail is the row identity so we render it read-only ; the
	 * merchant can update every other profile field + the opt-out flag
	 * from a single form. Save posts to admin-post ( handle_edit() ) and
	 * bounces back to the list with an ?updated=1 flash.
	 */
	private static function render_edit_form( int $id ) : void {
		$row = Customer::find_by_id( $id );
		$back_url = admin_url( 'admin.php?page=' . self::SLUG );
		if ( ! $row ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Customer not found', 'pay4all-form' ) . '</h1>';
			echo '<p><a class="button" href="' . esc_url( $back_url ) . '">' . esc_html__( 'Back to the list', 'pay4all-form' ) . '</a></p></div>';
			return;
		}
		$languages = (array) Schema::get( 'languages', [] );
		$languages = array_values( array_intersect( $languages, Schema::SUPPORTED_LANGUAGES ) );
		if ( empty( $languages ) ) { $languages = Schema::default_languages(); }
		$lang_labels = [
			'fr' => __( 'French',  'pay4all-form' ),
			'de' => __( 'German',  'pay4all-form' ),
			'it' => __( 'Italian', 'pay4all-form' ),
			'en' => __( 'English', 'pay4all-form' ),
		];
		?>
		<div class="wrap">
			<h1>
				<?php esc_html_e( 'Edit customer', 'pay4all-form' ); ?>
				<a href="<?php echo esc_url( $back_url ); ?>" class="page-title-action">← <?php esc_html_e( 'Back to the list', 'pay4all-form' ); ?></a>
			</h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( self::EDIT_ACTION, '_p4all_customer_nonce' ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::EDIT_ACTION ); ?>">
				<input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
				<table class="form-table">
					<tr>
						<th><label for="p4all_ce_email"><?php esc_html_e( 'Email', 'pay4all-form' ); ?></label></th>
						<td><input id="p4all_ce_email" type="email" value="<?php echo esc_attr( (string) $row['email'] ); ?>" class="regular-text" readonly>
							<p class="description"><?php esc_html_e( 'E-mail is the row identifier and cannot be changed here.', 'pay4all-form' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="p4all_ce_firstname"><?php esc_html_e( 'First name', 'pay4all-form' ); ?></label></th>
						<td><input id="p4all_ce_firstname" name="firstname" type="text" value="<?php echo esc_attr( (string) $row['firstname'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th><label for="p4all_ce_lastname"><?php esc_html_e( 'Last name', 'pay4all-form' ); ?></label></th>
						<td><input id="p4all_ce_lastname" name="lastname" type="text" value="<?php echo esc_attr( (string) $row['lastname'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th><label for="p4all_ce_phone"><?php esc_html_e( 'Phone', 'pay4all-form' ); ?></label></th>
						<td><input id="p4all_ce_phone" name="phone" type="text" value="<?php echo esc_attr( (string) $row['phone'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th><label for="p4all_ce_company"><?php esc_html_e( 'Company', 'pay4all-form' ); ?></label></th>
						<td><input id="p4all_ce_company" name="company" type="text" value="<?php echo esc_attr( (string) ( $row['company'] ?? '' ) ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th><label for="p4all_ce_address"><?php esc_html_e( 'Address', 'pay4all-form' ); ?></label></th>
						<td><input id="p4all_ce_address" name="address" type="text" value="<?php echo esc_attr( (string) ( $row['address'] ?? '' ) ); ?>" class="regular-text" style="width:100%;max-width:400px;"></td>
					</tr>
					<tr>
						<th><label for="p4all_ce_npa"><?php esc_html_e( 'ZIP code', 'pay4all-form' ); ?></label></th>
						<td><input id="p4all_ce_npa" name="npa" type="text" value="<?php echo esc_attr( (string) ( $row['npa'] ?? '' ) ); ?>" style="width:120px;"></td>
					</tr>
					<tr>
						<th><label for="p4all_ce_city"><?php esc_html_e( 'City', 'pay4all-form' ); ?></label></th>
						<td><input id="p4all_ce_city" name="city" type="text" value="<?php echo esc_attr( (string) ( $row['city'] ?? '' ) ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th><label for="p4all_ce_country"><?php esc_html_e( 'Country', 'pay4all-form' ); ?></label></th>
						<td>
							<?php
							$country_val = strtoupper( (string) ( $row['country'] ?? '' ) );
							$countries   = class_exists( '\\Pay4All\\Form\\Domain\\Countries' )
								? (array) \Pay4All\Form\Domain\Countries::all( 'en' )
								: [];
							if ( ! empty( $countries ) ) : ?>
								<select id="p4all_ce_country" name="country">
									<option value=""></option>
									<?php foreach ( $countries as $iso => $label ) : ?>
										<option value="<?php echo esc_attr( $iso ); ?>" <?php selected( $country_val, strtoupper( (string) $iso ) ); ?>><?php echo esc_html( (string) $label ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php else : ?>
								<input id="p4all_ce_country" name="country" type="text" maxlength="2" value="<?php echo esc_attr( $country_val ); ?>" style="width:80px;text-transform:uppercase;">
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th><label for="p4all_ce_lang"><?php esc_html_e( 'Language', 'pay4all-form' ); ?></label></th>
						<td>
							<select id="p4all_ce_lang" name="lang">
								<option value=""><?php esc_html_e( '(auto)', 'pay4all-form' ); ?></option>
								<?php foreach ( $languages as $code ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( strtolower( (string) $row['lang'] ), $code ); ?>>
										<?php echo esc_html( $lang_labels[ $code ] ?? strtoupper( $code ) ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Opt-out promo', 'pay4all-form' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="opt_out_promo" value="1" <?php checked( (int) $row['opt_out_promo'], 1 ); ?>>
								<?php esc_html_e( 'Do not send promotional e-mails to this customer', 'pay4all-form' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Orders', 'pay4all-form' ); ?></th>
						<td><?php echo (int) $row['orders_count']; ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Created', 'pay4all-form' ); ?></th>
						<td><?php echo esc_html( self::fmt_date( (string) $row['created_at'] ) ); ?></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save customer', 'pay4all-form' ) ); ?>
			</form>
		</div>
		<?php
	}

	private static function render_import_box() : void {
		$merchant_name = trim( (string) Schema::get( 'merchant_name', '' ) );
		if ( $merchant_name === '' ) { $merchant_name = (string) get_bloginfo( 'name' ); }
		$attestation = sprintf(
			/* translators: %s = merchant name (site name if the merchant hasn't set a display name). */
			__( 'I certify that these people are already customers of %s.', 'pay4all-form' ),
			$merchant_name
		);
		?>
		<details style="margin:16px 0;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:8px 14px;">
			<summary style="cursor:pointer;font-weight:600;font-size:14px;padding:6px 0;">
				<?php esc_html_e( 'Import customers', 'pay4all-form' ); ?>
			</summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:10px;">
				<?php wp_nonce_field( self::IMPORT_ACTION, '_p4all_customer_nonce' ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::IMPORT_ACTION ); ?>">
				<p class="description">
					<?php esc_html_e( 'One line per customer. Format: email, first name, last name, phone, language (fr / de / it / en, optional). Separate with commas. The header row is ignored automatically. Existing emails are updated.', 'pay4all-form' ); ?>
				</p>
				<textarea name="csv" rows="8"
				          style="width:100%;font-family:Menlo,Consolas,monospace;font-size:12px;"
				          placeholder="jean.dupont@example.com, Jean, Dupont, +41 79 000 00 00, fr&#10;marie.durand@example.com, Marie, Durand, +33 6 12 34 56 78, fr"></textarea>
				<p style="margin-top:10px;display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
					<button type="submit" class="button button-primary">
						<?php esc_html_e( 'Import', 'pay4all-form' ); ?>
					</button>
					<label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;">
						<input type="checkbox" name="attestation" value="1" required>
						<span><?php echo esc_html( $attestation ); ?></span>
					</label>
				</p>
			</form>
		</details>
		<?php
	}

	private static function render_flash() : void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only flags set by our own redirects.
		if ( isset( $_GET['import_err'] ) && sanitize_key( wp_unslash( (string) $_GET['import_err'] ) ) === 'attestation' ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Import refused: you must tick the attestation before importing.', 'pay4all-form' ) . '</p></div>';
		}
		if ( isset( $_GET['imported'] ) || isset( $_GET['updated'] ) || isset( $_GET['skipped'] ) ) {
			$imp = isset( $_GET['imported'] ) ? (int) $_GET['imported'] : 0;
			$upd = isset( $_GET['updated'] )  ? (int) $_GET['updated']  : 0;
			$skp = isset( $_GET['skipped'] )  ? (int) $_GET['skipped']  : 0;
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf(
				/* translators: 1: number of new customers, 2: number of updated customers, 3: number of skipped lines. */
				__( 'Import complete: %1$d new, %2$d updated, %3$d skipped.', 'pay4all-form' ),
				$imp, $upd, $skp
			) ) . '</p></div>';
		}
		if ( ! empty( $_GET['bulk_deleted'] ) ) {
			$n = (int) $_GET['bulk_deleted'];
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf(
				/* translators: %d = number of deleted customers. */
				_n( '%d customer deleted.', '%d customers deleted.', $n, 'pay4all-form' ),
				$n
			) ) . '</p></div>';
		}
		if ( ! empty( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Customer saved.', 'pay4all-form' ) . '</p></div>';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Localised label for the customer source. Values are stored as raw
	 * strings ('order', 'import', 'manual') by CustomerRecorder / the CSV
	 * importer / the admin add-form ; the merchant should see a proper
	 * localised label in the list column instead of the internal token.
	 * Unknown values fall through to the raw string so a future source
	 * added by a companion plugin still renders something.
	 */
	private static function source_label( string $source ) : string {
		// Distinct msgids for the source column so they don't collide with
		// the existing « Import » button label (verb, translated as
		// « Importer » in FR) or the « Order » email header.
		switch ( $source ) {
			case Customer::SOURCE_ORDER:   return __( 'From an order', 'pay4all-form' );
			case Customer::SOURCE_IMPORT:  return __( 'Imported',      'pay4all-form' );
			case Customer::SOURCE_MANUAL:  return __( 'Signup',        'pay4all-form' );
			case Customer::SOURCE_CONTEST: return __( 'Contest',       'pay4all-form' );
		}
		return $source;
	}

	private static function fmt_date( string $mysql ) : string {
		if ( $mysql === '' ) { return ''; }
		return (string) get_date_from_gmt( $mysql, 'd.m.Y H:i' );
	}

	public static function handle_import() : void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) ); }
		check_admin_referer( self::IMPORT_ACTION, '_p4all_customer_nonce' );

		// Server-side enforcement of the mandatory attestation. HTML5
		// `required` already blocks browser submits ; this guards against
		// crafted POSTs.
		if ( empty( $_POST['attestation'] ) ) {
			wp_safe_redirect( add_query_arg(
				[ 'page' => self::SLUG, 'import_err' => 'attestation' ],
				admin_url( 'admin.php' )
			) );
			exit;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- textarea parsed line-by-line by Customer::import_csv_text.
		$csv = isset( $_POST['csv'] ) ? wp_unslash( (string) $_POST['csv'] ) : '';
		$summary = Customer::import_csv_text( $csv );
		wp_safe_redirect( add_query_arg(
			[
				'page'     => self::SLUG,
				'imported' => (int) $summary['imported'],
				'updated'  => (int) $summary['updated'],
				'skipped'  => (int) $summary['skipped'],
			],
			admin_url( 'admin.php' )
		) );
		exit;
	}

	public static function handle_toggle_optout() : void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) ); }
		check_admin_referer( self::TOGGLE_OPTOUT_ACTION, '_p4all_customer_nonce' );
		$id     = isset( $_POST['id'] )            ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$optout = isset( $_POST['opt_out_promo'] ) && (int) $_POST['opt_out_promo'] === 1;
		if ( $id > 0 ) { Customer::set_opt_out( $id, $optout ); }
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	public static function handle_delete() : void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) ); }
		check_admin_referer( self::DELETE_ACTION, '_p4all_customer_nonce' );
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		if ( $id > 0 ) { Customer::delete( $id ); }
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	public static function handle_edit() : void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) ); }
		check_admin_referer( self::EDIT_ACTION, '_p4all_customer_nonce' );
		$id        = isset( $_POST['id'] )        ? absint( wp_unslash( $_POST['id'] ) )                             : 0;
		$firstname = isset( $_POST['firstname'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['firstname'] ) ) : '';
		$lastname  = isset( $_POST['lastname'] )  ? sanitize_text_field( wp_unslash( (string) $_POST['lastname'] ) )  : '';
		$phone     = isset( $_POST['phone'] )     ? sanitize_text_field( wp_unslash( (string) $_POST['phone'] ) )     : '';
		$lang      = isset( $_POST['lang'] )      ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) )              : '';
		$company   = isset( $_POST['company'] )   ? sanitize_text_field( wp_unslash( (string) $_POST['company'] ) )   : '';
		$address   = isset( $_POST['address'] )   ? sanitize_text_field( wp_unslash( (string) $_POST['address'] ) )   : '';
		$npa       = isset( $_POST['npa'] )       ? sanitize_text_field( wp_unslash( (string) $_POST['npa'] ) )       : '';
		$city      = isset( $_POST['city'] )      ? sanitize_text_field( wp_unslash( (string) $_POST['city'] ) )      : '';
		$country   = isset( $_POST['country'] )   ? sanitize_text_field( wp_unslash( (string) $_POST['country'] ) )   : '';
		$optout    = ! empty( $_POST['opt_out_promo'] );
		if ( $id > 0 ) {
			Customer::update_by_id( $id, [
				'firstname' => $firstname,
				'lastname'  => $lastname,
				'phone'     => $phone,
				'lang'      => $lang,
				'company'   => $company,
				'address'   => $address,
				'npa'       => $npa,
				'city'      => $city,
				'country'   => $country,
			] );
			Customer::set_opt_out( $id, $optout );
		}
		wp_safe_redirect( add_query_arg(
			[ 'page' => self::SLUG, 'updated' => 1 ],
			admin_url( 'admin.php' )
		) );
		exit;
	}

	public static function handle_bulk_delete() : void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) ); }
		check_admin_referer( self::BULK_DELETE_ACTION );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- values coerced to int below.
		$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? (array) wp_unslash( $_POST['ids'] ) : [];
		$n = 0;
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( $id > 0 ) { Customer::delete( $id ); $n++; }
		}
		wp_safe_redirect( add_query_arg(
			[ 'page' => self::SLUG, 'bulk_deleted' => $n ],
			admin_url( 'admin.php' )
		) );
		exit;
	}

	/**
	 * Shared payload builder for the CSV + XLS exports. Reads every
	 * customer matching $search (no LIMIT) and returns a two-tuple :
	 *   - $headers : ordered list of column headers (localised).
	 *   - $rows    : list of flat rows, same column order as $headers.
	 *
	 * Kept public so the Pro-side XLSX handler
	 * (\Pay4All\Pro\Integrations\CustomersXlsxExport) can reuse it without
	 * duplicating the column layout.
	 *
	 * @return array{0:string[],1:array<int,array<int,string>>}
	 */
	public static function export_dataset( string $search = '' ) : array {
		$headers = [
			__( 'ID', 'pay4all-form' ),
			__( 'Email', 'pay4all-form' ),
			__( 'First name', 'pay4all-form' ),
			__( 'Last name', 'pay4all-form' ),
			__( 'Phone', 'pay4all-form' ),
			__( 'Company', 'pay4all-form' ),
			__( 'Address', 'pay4all-form' ),
			__( 'ZIP', 'pay4all-form' ),
			__( 'City', 'pay4all-form' ),
			__( 'Country', 'pay4all-form' ),
			__( 'Language', 'pay4all-form' ),
			__( 'Orders', 'pay4all-form' ),
			__( 'Mailing opt-out', 'pay4all-form' ),
			__( 'Source', 'pay4all-form' ),
			__( 'Created', 'pay4all-form' ),
			__( 'Updated', 'pay4all-form' ),
		];

		// Paginated read to keep memory flat even on 100k+ directories.
		// PHP_INT_MAX would work but the underlying prepare() binds an
		// integer, so we use a large-but-finite window and loop.
		$rows      = [];
		$per_batch = 1000;
		$offset    = 0;
		while ( true ) {
			$batch = Customer::list_rows( $per_batch, $offset, $search );
			if ( empty( $batch ) ) { break; }
			foreach ( $batch as $r ) {
				$rows[] = [
					(string) ( $r['id']            ?? '' ),
					(string) ( $r['email']         ?? '' ),
					(string) ( $r['firstname']     ?? '' ),
					(string) ( $r['lastname']      ?? '' ),
					(string) ( $r['phone']         ?? '' ),
					(string) ( $r['company']       ?? '' ),
					(string) ( $r['address']       ?? '' ),
					(string) ( $r['npa']           ?? '' ),
					(string) ( $r['city']          ?? '' ),
					(string) ( $r['country']       ?? '' ),
					(string) ( $r['lang']          ?? '' ),
					(string) ( $r['orders_count']  ?? '0' ),
					! empty( $r['opt_out_promo'] ) ? '1' : '0',
					(string) ( $r['source']        ?? '' ),
					(string) ( $r['created_at']    ?? '' ),
					(string) ( $r['updated_at']    ?? '' ),
				];
			}
			if ( count( $batch ) < $per_batch ) { break; }
			$offset += $per_batch;
		}
		return [ $headers, $rows ];
	}

	/**
	 * Builds a « customers-YYYYMMDD-HHMM.ext » filename in the site's
	 * timezone so the download name matches what the merchant sees on
	 * screen.
	 */
	public static function export_filename( string $ext ) : string {
		$stamp = wp_date( 'Ymd-Hi' );
		return 'customers-' . $stamp . '.' . ltrim( $ext, '.' );
	}

	/**
	 * Streams the customer directory as a CSV file. Content-Type +
	 * Content-Disposition are sent verbatim so the browser prompts the
	 * merchant to save. UTF-8 BOM prepended so Excel autodetects the
	 * charset without asking.
	 */
	public static function handle_export_csv() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		check_admin_referer( self::EXPORT_NONCE_ACTION );

		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '';
		[ $headers, $rows ] = self::export_dataset( $search );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . self::export_filename( 'csv' ) . '"' );

		// UTF-8 BOM so Excel autodetects the charset without asking.
		echo "\xEF\xBB\xBF";

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://output stream, no WP_Filesystem equivalent.
		$out = fopen( 'php://output', 'w' );
		if ( $out === false ) { exit; }
		fputcsv( $out, $headers );
		foreach ( $rows as $r ) {
			fputcsv( $out, $r );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output opened above.
		fclose( $out );
		exit;
	}
}
