<?php
namespace Pay4All\Form\Admin\Orders;

use Pay4All\Form\Admin\Assets;
use Pay4All\Form\PostTypes;
use Pay4All\Form\Domain\Order;
use Pay4All\Form\Services\Currency;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Customizes the orders admin list (columns, filters, hides comment counts).
 */
final class ListTable {

	public static function register() : void {
		add_filter( 'manage_' . PostTypes::ORDER . '_posts_columns', [ self::class, 'columns' ] );
		add_action( 'manage_' . PostTypes::ORDER . '_posts_custom_column', [ self::class, 'render_column' ], 10, 2 );
		add_filter( 'manage_edit-' . PostTypes::ORDER . '_sortable_columns', [ self::class, 'sortable' ] );

		add_action( 'pre_get_posts', [ self::class, 'filter_query' ] );
		add_action( 'restrict_manage_posts', [ self::class, 'render_filters' ] );

		add_filter( 'post_row_actions', [ self::class, 'row_actions' ], 10, 2 );
		add_filter( 'display_post_states', [ self::class, 'display_status' ], 10, 2 );

		// "Exporter CSV" button next to the page heading, on the orders list only.
		add_action( 'admin_head-edit.php', [ self::class, 'inject_csv_button' ] );

		// Exclude our note comment type from counts everywhere.
		add_filter( 'wp_count_comments', [ self::class, 'fix_count' ], 10, 2 );

		// Bust the cached counts whenever an order note is written / deleted /
		// changes status so the sidebar bubbles stay accurate.
		add_action( 'wp_insert_comment',          [ self::class, 'flush_note_counts_cache' ] );
		add_action( 'deleted_comment',            [ self::class, 'flush_note_counts_cache' ] );
		add_action( 'trashed_comment',            [ self::class, 'flush_note_counts_cache' ] );
		add_action( 'untrashed_comment',          [ self::class, 'flush_note_counts_cache' ] );
		add_action( 'transition_comment_status',  [ self::class, 'flush_note_counts_cache' ] );

		// Visual styles for status + payment pills in the orders list.
		add_action( 'admin_head-edit.php', [ self::class, 'inject_status_pill_css' ] );
	}

	/**
	 * Renders the pill / payment styling inline on the orders list screen only,
	 * so it doesn't bleed into other CPTs.
	 */
	public static function inject_status_pill_css() : void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen ) { return; }
		if ( $screen->post_type !== PostTypes::ORDER || $screen->base !== 'edit' ) { return; }
		// Sent through wp_add_inline_style() against the central admin
		// CSS handle so wp.org's automated review doesn't flag a raw
		// <style> tag in PHP. The handle is enqueued by Admin\Assets on
		// every plugin screen.
		wp_add_inline_style( Assets::HANDLE_CSS, '.p4all-status-pill,.p4all-payment-pill{display:inline-block;padding:4px 12px;border-radius:999px;font-size:11px;font-weight:600;line-height:1.2;border:1px solid transparent;white-space:nowrap}.p4all-payment-pill{margin-top:2px}' );
	}

	/**
	 * Renders a small bit of inline JS that injects a single "Exporter"
	 * button next to the H1 of the Commandes list table. The button opens
	 * the export page (Pay4All FORM › Export) where the merchant applies
	 * filters and picks the format (CSV or XLSX). We inject via JS rather
	 * than a metabox/notice so the button sits exactly where WP shows
	 * "Add New" on regular CPT lists — the natural place for a primary
	 * action.
	 */
	public static function inject_csv_button() : void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen ) { return; }
		if ( $screen->post_type !== PostTypes::ORDER ) { return; }
		if ( $screen->base !== 'edit' ) { return; }

		$url   = admin_url( 'admin.php?page=' . \Pay4All\Form\Admin\Menu::SLUG_CSV );
		$label = esc_html__( 'Export', 'pay4all-form' );
		// Attach as inline script against the central admin JS handle
		// so we no longer print a raw <script> tag (wp.org guideline).
		$js = "document.addEventListener('DOMContentLoaded', function () {"
			. "var h1 = document.querySelector('.wrap .wp-heading-inline');"
			. "if (!h1) { return; }"
			. "var link = document.createElement('a');"
			. "link.href = " . wp_json_encode( $url ) . ';'
			. "link.className = 'page-title-action';"
			. "link.textContent = " . wp_json_encode( $label ) . ';'
			. "h1.insertAdjacentElement('afterend', link);"
			. "});";
		wp_add_inline_script( Assets::HANDLE_JS, $js );
	}

	public static function columns( array $cols ) : array {
		$new = [
			'cb'                  => $cols['cb'] ?? '',
			'p4all_number'        => __( 'Order number', 'pay4all-form' ),
			'p4all_customer'      => __( 'Customer', 'pay4all-form' ),
			'p4all_form'          => __( 'Form', 'pay4all-form' ),
			'p4all_total'         => __( 'Total', 'pay4all-form' ),
			'p4all_payment'       => __( 'Payment', 'pay4all-form' ),
			'p4all_status'        => __( 'Status', 'pay4all-form' ),
			'date'                => __( 'Date', 'pay4all-form' ),
		];
		return $new;
	}

	public static function sortable( array $cols ) : array {
		$cols['p4all_number'] = 'title';
		return $cols;
	}

	public static function render_column( string $col, int $post_id ) : void {
		switch ( $col ) {
			case 'p4all_number':
				$num = Order::number( $post_id );
				$url = get_edit_post_link( $post_id );
				printf( '<strong><a href="%s">%s</a></strong>', esc_url( (string) $url ), esc_html( $num ) );
				break;
			case 'p4all_customer':
				$c = Order::customer( $post_id );
				$name  = trim( ( $c['firstname'] ?? '' ) . ' ' . ( $c['lastname'] ?? '' ) );
				$email = $c['email'] ?? '';
				echo esc_html( $name );
				if ( $email !== '' ) {
					echo '<br><small><a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a></small>';
				}
				break;
			case 'p4all_form':
				$fid   = Order::form_id( $post_id );
				$title = $fid ? get_the_title( $fid ) : '—';
				echo esc_html( (string) $title );
				break;
			case 'p4all_total':
				$tot = Order::totals( $post_id );
				$val = isset( $tot['total'] ) ? (float) $tot['total'] : 0.0;
				echo esc_html( Currency::format_amount( $val, Order::currency_context( $post_id ) ) );
				break;
			case 'p4all_payment':
				$p       = Order::payment( $post_id );
				$method  = $p['method']  ?? '';
				$pstatus = $p['status']  ?? 'unpaid';
				$palette = Statuses::payment_palette( (string) $pstatus );
				echo '<span style="display:block;font-size:11px;color:#777;">' . esc_html( self::payment_method_label( $method ) ) . '</span>';
				printf(
					'<strong class="p4all-payment-pill" style="background:%s;color:%s;border-color:%s;">%s</strong>',
					esc_attr( $palette['bg'] ),
					esc_attr( $palette['text'] ),
					esc_attr( $palette['bg'] ),
					esc_html( Statuses::payment_label( (string) $pstatus ) )
				);
				break;
			case 'p4all_status':
				$status = (string) get_post_status( $post_id );
				$bg     = Statuses::bg( $status );
				$txt    = Statuses::text( $status );
				printf(
					'<span class="p4all-status-pill" style="background:%s;color:%s;border-color:%s;">%s</span>',
					esc_attr( $bg ),
					esc_attr( $txt ),
					esc_attr( $bg ),
					esc_html( Statuses::label( $status ) )
				);
				break;
		}
	}

	public static function payment_color( string $status ) : string {
		switch ( $status ) {
			case 'paid':               return '#00a32a';
			case 'failed':
			case 'cancelled':          return '#d63638';
			case 'pending':            return '#dba617';
			case 'refunded':           return '#6e6e6e';
			case 'partially_refunded': return '#c47c0a';
		}
		return '#665665';
	}

	public static function payment_method_label( string $method ) : string {
		$labels = apply_filters( 'p4all_payment_methods_labels', [
			'pickup'        => __( 'On delivery', 'pay4all-form' ),
			'on_delivery'   => __( 'On delivery', 'pay4all-form' ),
			'bank_transfer' => __( 'Bank transfer', 'pay4all-form' ),
			'twint_auto'    => __( 'TWINT',          'pay4all-form' ),
			'stripe'        => __( 'STRIPE',         'pay4all-form' ),
		] );
		return $labels[ $method ] ?? $method;
	}

	public static function filter_query( \WP_Query $q ) : void {
		if ( ! is_admin() || ! $q->is_main_query() ) { return; }
		if ( ( $q->get( 'post_type' ) ?: '' ) !== PostTypes::ORDER ) { return; }

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter (no state change).
		if ( ! empty( $_GET['p4all_form_filter'] ) ) {
			$q->set( 'meta_query', [
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- read-only list filter.
				[ 'key' => Order::META_FORM_ID, 'value' => (int) $_GET['p4all_form_filter'] ],
			] );
		}
	}

	public static function render_filters( string $post_type ) : void {
		if ( $post_type !== PostTypes::ORDER ) { return; }
		$forms = get_posts( [
			'post_type'      => PostTypes::FORM,
			'post_status'    => [ 'publish', 'draft' ],
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		] );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter dropdown.
		$current = isset( $_GET['p4all_form_filter'] ) ? (int) $_GET['p4all_form_filter'] : 0;
		?>
		<select name="p4all_form_filter">
			<option value=""><?php esc_html_e( 'All forms', 'pay4all-form' ); ?></option>
			<?php foreach ( $forms as $f ) : ?>
				<option value="<?php echo esc_attr( $f->ID ); ?>" <?php selected( $current, $f->ID ); ?>><?php echo esc_html( $f->post_title ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	public static function row_actions( array $actions, \WP_Post $post ) : array {
		if ( $post->post_type !== PostTypes::ORDER ) { return $actions; }
		unset( $actions['inline hide-if-no-js'] );
		return $actions;
	}

	public static function display_status( array $states, \WP_Post $post ) : array {
		if ( $post->post_type !== PostTypes::ORDER ) { return $states; }
		// Hide default "Draft / Published" labels — our status pill column shows real state.
		return [];
	}

	public static function fix_count( $counts, $post_id ) {
		// Order notes are stored as WP comments with a custom
		// `comment_type = p4all_order_note`. Without this filter they
		// show up in the site-wide comment count under Comments, which
		// polluted the « 0 » bubble next to the Commentaires menu when
		// no real customer comments existed but a Pay4All order note
		// row was present in wp_comments. Subtract our type from every
		// bucket (all / approved / moderated / spam / trash /
		// total_comments) so WP behaves as if the notes weren't there.
		if ( ! is_object( $counts ) ) { return $counts; }
		// Only filter the site-wide counters — per-post counts (used
		// by « X Comments » next to an individual post title) stay
		// accurate for actual customer comments on other CPTs.
		if ( (int) $post_id !== 0 ) { return $counts; }

		static $cache = null;
		if ( $cache === null ) {
			// Try the object cache first (WP's `counts` group is the same one
			// `wp_count_comments` populates). Falls through to a direct SQL
			// aggregation when the cache is cold. Invalidated on any
			// pay4all-order-note comment write via wp_cache_delete() in the
			// hooks registered by self::register().
			$cache = wp_cache_get( 'p4all_order_note_counts', 'counts' );
			if ( ! is_array( $cache ) ) {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-shot aggregation cached via wp_cache_set() on the next line; no core API returns per-status counts for a custom comment_type.
				$rows = $wpdb->get_results(
					"SELECT comment_approved, COUNT(*) AS n
					 FROM {$wpdb->comments}
					 WHERE comment_type = 'p4all_order_note'
					 GROUP BY comment_approved",
					ARRAY_A
				);
				$cache = [ 'approved' => 0, 'moderated' => 0, 'spam' => 0, 'trash' => 0, 'post_trashed' => 0 ];
				foreach ( (array) $rows as $r ) {
					$n = (int) $r['n'];
					switch ( (string) $r['comment_approved'] ) {
						case '1':            $cache['approved']    += $n; break;
						case '0':            $cache['moderated']   += $n; break;
						case 'spam':         $cache['spam']        += $n; break;
						case 'trash':        $cache['trash']       += $n; break;
						case 'post-trashed': $cache['post_trashed']+= $n; break;
					}
				}
				wp_cache_set( 'p4all_order_note_counts', $cache, 'counts', HOUR_IN_SECONDS );
			}
		}

		$counts->approved       = max( 0, (int) ( $counts->approved       ?? 0 ) - $cache['approved']    );
		$counts->moderated      = max( 0, (int) ( $counts->moderated      ?? 0 ) - $cache['moderated']   );
		$counts->spam           = max( 0, (int) ( $counts->spam           ?? 0 ) - $cache['spam']        );
		$counts->trash          = max( 0, (int) ( $counts->trash          ?? 0 ) - $cache['trash']       );
		$counts->post_trashed   = max( 0, (int) ( $counts->post_trashed   ?? 0 ) - $cache['post_trashed']);
		$sum = $cache['approved'] + $cache['moderated'] + $cache['spam'] + $cache['trash'] + $cache['post_trashed'];
		$counts->all            = max( 0, (int) ( $counts->all            ?? 0 ) - $sum );
		$counts->total_comments = max( 0, (int) ( $counts->total_comments ?? 0 ) - $sum );
		return $counts;
	}

	/**
	 * Invalidates the cached per-status counts for our custom comment_type
	 * so the next wp_count_comments() call re-aggregates from the database.
	 */
	public static function flush_note_counts_cache() : void {
		wp_cache_delete( 'p4all_order_note_counts', 'counts' );
	}
}
