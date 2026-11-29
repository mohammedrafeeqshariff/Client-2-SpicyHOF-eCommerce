<?php
namespace Pay4All\Form\Admin\Orders;

use Pay4All\Form\Admin\Assets;
use Pay4All\Form\PostTypes;
use Pay4All\Form\Domain\Order;
use Pay4All\Form\Services\Currency;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Order edit screen: replaces the standard editor with a structured detail view,
 * + meta boxes for status/payment/notes.
 */
final class Detail {

	public const NONCE        = 'p4all_order_save';
	public const NONCE_RESEND = 'p4all_order_resend_customer';

	public static function register() : void {
		add_action( 'add_meta_boxes', [ self::class, 'add_boxes' ] );
		add_action( 'edit_form_after_title', [ self::class, 'render_order_view' ] );
		add_action( 'save_post_' . PostTypes::ORDER, [ self::class, 'save' ], 10, 2 );
		add_action( 'admin_post_p4all_add_order_note', [ self::class, 'handle_add_note' ] );
		add_action( 'admin_post_p4all_resend_customer_email', [ self::class, 'handle_resend_customer_email' ] );
		add_action( 'admin_notices', [ self::class, 'render_resend_notice' ] );

		// post_status comes from a non-standard field (p4all_order_status). We
		// inject it via wp_insert_post_data so WordPress writes the right
		// status on the same UPDATE — no recursive wp_update_post() needed.
		add_filter( 'wp_insert_post_data', [ self::class, 'override_post_status' ], 10, 2 );

		// Force the post-save redirect to land on the order edit screen. WP's
		// default logic sometimes drifts to /edit.php (the generic articles
		// list) for CPTs that don't sit at the menu root.
		add_filter( 'redirect_post_location', [ self::class, 'redirect_after_save' ], 10, 2 );
	}

	/**
	 * @param array<string,mixed> $data
	 * @param array<string,mixed> $postarr
	 * @return array<string,mixed>
	 */
	public static function override_post_status( $data, $postarr ) {
		if ( ! is_array( $data ) || ( $data[ 'post_type' ] ?? '' ) !== PostTypes::ORDER ) {
			return $data;
		}
		if ( ! isset( $_POST[ 'p4all_order_status' ], $_POST[ '_p4all_order_nonce' ] ) ) {
			return $data;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST[ '_p4all_order_nonce' ] ) ), self::NONCE ) ) {
			return $data;
		}
		$new = sanitize_key( wp_unslash( (string) $_POST[ 'p4all_order_status' ] ) );
		if ( array_key_exists( $new, Statuses::all() ) ) {
			$data[ 'post_status' ] = $new;
		}
		return $data;
	}

	public static function redirect_after_save( $location, $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || $post->post_type !== PostTypes::ORDER ) {
			return $location;
		}
		return add_query_arg( 'message', 1, get_edit_post_link( $post_id, 'url' ) );
	}

	public static function add_boxes() : void {
		add_meta_box( 'p4all_order_status', __( 'Status', 'pay4all-form' ),
			[ self::class, 'render_status_box' ], PostTypes::ORDER, 'side', 'high' );

		add_meta_box( 'p4all_order_resend', __( 'E-mail client', 'pay4all-form' ),
			[ self::class, 'render_resend_box' ], PostTypes::ORDER, 'side', 'default' );

		add_meta_box( 'p4all_order_notes', __( 'Notes', 'pay4all-form' ),
			[ self::class, 'render_notes_box' ], PostTypes::ORDER, 'normal', 'default' );
	}

	public static function render_resend_box( \WP_Post $post ) : void {
		$customer = Order::customer( $post->ID );
		$to       = (string) ( $customer['email'] ?? '' );
		?>
		<?php if ( ! is_email( $to ) ) : ?>
			<p class="description" style="margin:0;"><?php esc_html_e( 'No valid e-mail address on this order.', 'pay4all-form' ); ?></p>
			<?php return; endif; ?>
		<p style="margin:0 0 10px;color:#555;font-size:13px;">
			<?php echo esc_html( sprintf(
				/* translators: %s = customer email */
				__( 'Recipient: %s', 'pay4all-form' ),
				$to
			) ); ?>
		</p>
		<?php
		// The order edit screen wraps its content in a top-level <form id="post">
		// so a nested <form> would be silently dropped. We pre-build one nonced
		// URL per template and let a small inline script swap the button's href
		// when the merchant picks another option in the select.
		$templates = [
			'customer-new-order'       => __( 'Order confirmation', 'pay4all-form' ),
			'customer-order-completed' => __( 'Order completed', 'pay4all-form' ),
		];
		$urls = [];
		foreach ( $templates as $key => $label ) {
			$urls[ $key ] = wp_nonce_url(
				add_query_arg(
					[
						'action'   => 'p4all_resend_customer_email',
						'order_id' => (int) $post->ID,
						'type'     => $key,
					],
					admin_url( 'admin-post.php' )
				),
				self::NONCE_RESEND,
				'_p4all_resend_nonce'
			);
		}
		$default_key = 'customer-new-order';
		$default_url = $urls[ $default_key ];
		?>
		<p style="margin:0 0 6px;">
			<label for="p4all_resend_type" style="font-weight:600;">
				<?php esc_html_e( 'Template to send', 'pay4all-form' ); ?>
			</label>
		</p>
		<select id="p4all_resend_type" class="widefat" style="margin-bottom:10px;">
			<?php foreach ( $templates as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $urls[ $key ] ); ?>" <?php selected( $key, $default_key ); ?>>
					<?php echo esc_html( $label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<a id="p4all_resend_btn" class="button button-primary" style="width:100%;text-align:center;box-sizing:border-box;" href="<?php echo esc_url( $default_url ); ?>">
			<?php esc_html_e( 'Send', 'pay4all-form' ); ?>
		</a>
		<p class="description" style="margin:8px 0 0;font-size:12px;">
			<?php esc_html_e( 'The e-mail follows the template and the language saved on the order.', 'pay4all-form' ); ?>
		</p>
		<script>
		(function () {
			var sel = document.getElementById('p4all_resend_type');
			var btn = document.getElementById('p4all_resend_btn');
			if (!sel || !btn) { return; }
			sel.addEventListener('change', function () {
				if (sel.value) { btn.setAttribute('href', sel.value); }
			});
		})();
		</script>
		<?php
	}

	/**
	 * Renders the « E-mail renvoyé » / « Échec de l'envoi » banner at the
	 * top of the order edit screen after handle_resend_customer_email()
	 * redirects back with `?p4all_resent=0|1`. Hooked to `admin_notices`
	 * (rather than embedded in the metabox) so the message sits at the
	 * top of the page where WP standard success notices live.
	 */
	public static function render_resend_notice() : void {
		global $post;
		if ( ! $post || $post->post_type !== PostTypes::ORDER ) { return; }
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only UI flag set by our post-resend redirect.
		if ( ! isset( $_GET['p4all_resent'] ) ) { return; }
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$flag = sanitize_text_field( wp_unslash( (string) $_GET['p4all_resent'] ) );
		if ( $flag === '1' ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Email resent to the customer.', 'pay4all-form' ) . '</p></div>';
		} elseif ( $flag === '0' ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Sending failed - check the SMTP configuration in the server logs.', 'pay4all-form' ) . '</p></div>';
		}
	}

	public static function handle_resend_customer_email() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ), '', [ 'response' => 403 ] );
		}
		// admin-post.php accepts both GET and POST; the metabox link posts via
		// GET so it doesn't nest inside the outer <form id="post">.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified via wp_verify_nonce below on the same request.
		$order_id = isset( $_REQUEST['order_id'] ) ? absint( wp_unslash( $_REQUEST['order_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce    = isset( $_REQUEST['_p4all_resend_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['_p4all_resend_nonce'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type     = isset( $_REQUEST['type'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['type'] ) ) : 'customer-new-order';
		if ( $order_id <= 0 || ! wp_verify_nonce( $nonce, self::NONCE_RESEND ) ) {
			wp_die( esc_html__( 'Invalid request.', 'pay4all-form' ), '', [ 'response' => 403 ] );
		}
		$post = get_post( $order_id );
		if ( ! $post || $post->post_type !== PostTypes::ORDER ) {
			wp_die( esc_html__( 'Order not found.', 'pay4all-form' ), '', [ 'response' => 404 ] );
		}
		// Route to the sender that matches the chosen template. Unknown values
		// fall back to the new-order confirmation to preserve the previous
		// behaviour of the button.
		if ( $type === 'customer-order-completed' ) {
			$ok = \Pay4All\Form\Services\Mailer::send_customer_order_completed( $order_id );
		} else {
			$ok = \Pay4All\Form\Services\Mailer::send_customer_new_order( $order_id );
		}
		// Build the edit URL directly - get_edit_post_link() can return an
		// empty value when the CPT capability map doesn't match `edit_post`,
		// which would leave wp_safe_redirect() with an unresolved location
		// and land the merchant on /wp-admin/ instead of the order screen.
		$edit_url = admin_url( 'post.php?post=' . $order_id . '&action=edit' );
		wp_safe_redirect( add_query_arg( [ 'p4all_resent' => $ok ? '1' : '0' ], $edit_url ) );
		exit;
	}

	public static function render_order_view( \WP_Post $post ) : void {
		if ( $post->post_type !== PostTypes::ORDER ) { return; }
		$customer = Order::customer( $post->ID );
		$items    = Order::items( $post->ID );
		$totals   = Order::totals( $post->ID );
		$delivery = Order::delivery( $post->ID );
		$payment  = Order::payment( $post->ID );
		$form_id  = Order::form_id( $post->ID );
		$cur_ctx  = Order::currency_context( $post->ID );
		?>
		<div class="p4all-order-view">
			<h2 style="margin-bottom:.4em;">
				<?php /* translators: %s = order number */ ?>
				<?php echo esc_html( sprintf( __( 'Order %s', 'pay4all-form' ), Order::number( $post->ID ) ) ); ?>
			</h2>

			<div class="p4all-grid-2">
				<div class="p4all-card">
					<h3><?php esc_html_e( 'Customer', 'pay4all-form' ); ?></h3>
					<table class="widefat striped">
						<?php foreach ( self::customer_labels() as $key => $label ) :
							$val = $customer[ $key ] ?? '';
							if ( $val === '' && $key !== 'comment' ) { continue; } ?>
							<tr>
								<th style="width:35%;"><?php echo esc_html( $label ); ?></th>
								<td><?php echo nl2br( esc_html( (string) $val ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						<?php
						// URL-injected extras persisted by the customer form
						// (?casier=44 style prefills). Rendered below the
						// standard bloc, one row per key, with a title-cased
						// label built from the key.
						$p4a_std_keys = array_keys( self::customer_labels() );
						foreach ( (array) $customer as $p4a_ck => $p4a_cv ) :
							$p4a_ck = (string) $p4a_ck;
							if ( $p4a_ck === '' || in_array( $p4a_ck, $p4a_std_keys, true ) ) { continue; }
							if ( ! \Pay4All\Form\Frontend\Shortcode::is_injectable_key( $p4a_ck ) ) { continue; }
							$p4a_val = is_array( $p4a_cv ) ? implode( ', ', array_map( 'strval', $p4a_cv ) ) : (string) $p4a_cv;
							$p4a_val = trim( $p4a_val );
							if ( $p4a_val === '' ) { continue; }
							$p4a_label = ucfirst( str_replace( [ '_', '-' ], ' ', $p4a_ck ) );
							?>
							<tr>
								<th style="width:35%;"><?php echo esc_html( $p4a_label ); ?></th>
								<td><?php echo esc_html( $p4a_val ); ?></td>
							</tr>
						<?php endforeach; ?>
					</table>
				</div>

				<div class="p4all-card">
					<h3><?php esc_html_e( 'Delivery & Payment', 'pay4all-form' ); ?></h3>
					<table class="widefat striped">
						<tr><th><?php esc_html_e( 'Delivery method', 'pay4all-form' ); ?></th><td><?php echo esc_html( $delivery['label'] ?? '—' ); ?></td></tr>
						<?php
						// Slot-booking pick — only rendered when the delivery
						// mode required date + time (empty strings otherwise so
						// we can rely on trim() to hide the row for legacy /
						// pickup / simple modes).
						$slot_date_raw = trim( (string) ( $delivery['slot_date'] ?? '' ) );
						$slot_time_raw = trim( (string) ( $delivery['slot_time'] ?? '' ) );
						if ( $slot_date_raw !== '' || $slot_time_raw !== '' ) :
							$slot_date_label = $slot_date_raw;
							if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $slot_date_raw, $m ) ) {
								$slot_date_label = $m[3] . '.' . $m[2] . '.' . $m[1];
							}
							?>
							<tr><th><?php esc_html_e( 'Delivery date', 'pay4all-form' ); ?></th><td><?php echo esc_html( $slot_date_label ); ?></td></tr>
							<?php if ( $slot_time_raw !== '' ) : ?>
								<tr><th><?php esc_html_e( 'Delivery time', 'pay4all-form' ); ?></th><td><?php echo esc_html( $slot_time_raw ); ?></td></tr>
							<?php endif; ?>
						<?php endif; ?>
						<tr><th><?php esc_html_e( 'Delivery fee', 'pay4all-form' ); ?></th><td><?php echo esc_html( Currency::format_amount( (float) ( $delivery['price'] ?? 0 ), $cur_ctx ) ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Payment method', 'pay4all-form' ); ?></th><td><?php echo esc_html( ListTable::payment_method_label( (string) ( $payment['method'] ?? '' ) ) ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Payment status', 'pay4all-form' ); ?></th><td><strong style="color:<?php echo esc_attr( ListTable::payment_color( (string) ( $payment['status'] ?? 'unpaid' ) ) ); ?>;"><?php echo esc_html( Statuses::payment_label( (string) ( $payment['status'] ?? 'unpaid' ) ) ); ?></strong></td></tr>
					</table>
					<?php
					/**
					 * Fires inside the "Livraison & Paiement" card at the end,
					 * so companion plugins (KYC, TWINT status widgets, etc.)
					 * can append order-scoped info without needing a separate
					 * side metabox.
					 *
					 * @param \WP_Post              $post
					 * @param array<string,mixed>   $payment
					 * @param array<string,mixed>   $delivery
					 */
					do_action( 'p4all_order_livraison_paiement_after', $post, $payment, $delivery );
					?>
				</div>
			</div>

			<div class="p4all-card" style="margin-top:16px;">
				<h3><?php esc_html_e( 'Ordered products', 'pay4all-form' ); ?></h3>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Product', 'pay4all-form' ); ?></th>
							<th style="text-align:right;width:80px;"><?php esc_html_e( 'Qty', 'pay4all-form' ); ?></th>
							<th style="text-align:right;width:120px;"><?php esc_html_e( 'Unit price', 'pay4all-form' ); ?></th>
							<th style="text-align:right;width:120px;"><?php esc_html_e( 'Total', 'pay4all-form' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $items as $it ) :
						// New : one entry per picked group (variable products with
						// grouped variations). Legacy flat-variation items still
						// carry the old variation_label / variation_description
						// fields — we support both for read-back.
						$picked_groups = isset( $it['variations'] ) && is_array( $it['variations'] ) ? $it['variations'] : [];
						$picked_addons = isset( $it['addons'] )     && is_array( $it['addons'] )     ? $it['addons']     : [];
						$legacy_label  = (string) ( $it['variation_label'] ?? '' );
						$legacy_desc   = (string) ( $it['variation_description'] ?? '' );
						?>
						<tr<?php echo ! empty( $it['is_gift'] ) ? ' class="p4all-order-gift" style="background:#eef7ee;"' : ''; ?>>
							<td>
								<?php if ( ! empty( $it['is_gift'] ) ) : ?>
									<span title="<?php esc_attr_e( 'Offered with a promo code', 'pay4all-form' ); ?>" style="display:inline-block;color:#0a7d3e;margin-right:4px;vertical-align:-2px;">
										<?php // Lucide « gift » icon (lucide.dev, ISC). Inlined ; safe HTML with no dynamic data. ?>
										<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="8" width="18" height="4" rx="1"></rect><path d="M12 8v13"></path><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"></path><path d="M7.5 8a2.5 2.5 0 0 1 0-5A4.8 8 0 0 1 12 8a4.8 8 0 0 1 4.5-5 2.5 2.5 0 0 1 0 5"></path></svg>
									</span>
								<?php endif; ?>
								<?php echo esc_html( $it['title'] ?? '-' ); ?>
								<?php if ( ! empty( $it['is_gift'] ) ) : ?>
									<small style="color:#0a7d3e;font-weight:600;margin-left:4px;">
										<?php esc_html_e( 'Free (promo)', 'pay4all-form' ); ?>
									</small>
								<?php endif; ?>
								<?php if ( ! empty( $picked_groups ) ) : ?>
									<?php foreach ( $picked_groups as $pv ) :
										// Prefer the merchant's internal label (visible in
										// the order) over the customer-facing title. Older
										// orders that only carry group_title still work via
										// the fallback chain below.
										$g_title = (string) ( $pv['group_label'] ?? '' );
										if ( $g_title === '' ) { $g_title = (string) ( $pv['group_title'] ?? '' ); }
										$v_label = (string) ( $pv['variation_label']       ?? '' );
										$v_desc  = (string) ( $pv['variation_description'] ?? '' );
										if ( $v_label === '' ) { continue; }
										?>
										<br><small>
											<?php if ( $g_title !== '' ) : ?><strong><?php echo esc_html( $g_title ); ?>:</strong>&nbsp;<?php endif; ?>
											<?php echo esc_html( $v_label ); ?>
											<?php if ( $v_desc !== '' ) : ?> - <em><?php echo esc_html( $v_desc ); ?></em><?php endif; ?>
										</small>
									<?php endforeach; ?>
								<?php elseif ( $legacy_label !== '' ) : ?>
									<br><small><?php echo esc_html( $legacy_label ); ?><?php if ( $legacy_desc !== '' ) : ?> - <em><?php echo esc_html( $legacy_desc ); ?></em><?php endif; ?></small>
								<?php endif; ?>
								<?php foreach ( $picked_addons as $pa ) :
									$a_title  = (string) ( $pa['title'] ?? '' );
									// Prefer the merchant's internal label (visible in the
									// order) over the customer-facing title, with fallback
									// for older orders that only carry group_title.
									$g_title  = (string) ( $pa['group_label'] ?? '' );
									if ( $g_title === '' ) { $g_title = (string) ( $pa['group_title'] ?? '' ); }
									$a_price  = (float) ( $pa['price'] ?? 0 );
									$a_msg    = (string) ( $pa['message'] ?? '' );
									if ( $a_title === '' ) { continue; }
									?>
									<br><small>
										<?php if ( $g_title !== '' ) : ?><strong><?php echo esc_html( $g_title ); ?>:</strong>&nbsp;<?php endif; ?>
										<?php echo esc_html( $a_title ); ?>
										<?php if ( $a_price > 0 ) : ?>
											(+<?php echo esc_html( Currency::format_amount( $a_price, $cur_ctx ) ); ?>)
										<?php endif; ?>
										<?php if ( $a_msg !== '' ) : ?>
											<br>&nbsp;&nbsp;&nbsp;&nbsp;<em>« <?php echo esc_html( $a_msg ); ?> »</em>
										<?php endif; ?>
									</small>
								<?php endforeach; ?>
								<?php
								// Training : list each picked (module - date) below
								// the product title so the merchant sees exactly
								// what the customer booked. Uses the primary site
								// language for labels (admin view is language-
								// agnostic) with a fallback to any non-empty label.
								$picked_training = isset( $it['training_picks'] ) && is_array( $it['training_picks'] ) ? $it['training_picks'] : [];
								if ( ! empty( $picked_training ) ) :
									$item_pid  = (int) ( $it['product_id'] ?? 0 );
									$date_fmt  = (string) get_option( 'date_format', 'Y-m-d' );
									$labels_by = [];
									if ( $item_pid > 0 ) {
										$modules = \Pay4All\Form\Domain\Product::training_modules( $item_pid );
										foreach ( $modules as $mod ) {
											$mid   = (string) $mod['id'];
											$label = '';
											foreach ( $mod['labels'] as $l ) { if ( trim( (string) $l ) !== '' ) { $label = (string) $l; break; } }
											$labels_by[ $mid ] = $label;
										}
									}
									$counter = 0;
									foreach ( $picked_training as $pt ) :
										$mid   = (string) ( $pt['module_id']    ?? '' );
										$date  = (string) ( $pt['session_date'] ?? '' );
										if ( $mid === '' || $date === '' ) { continue; }
										$counter++;
										$label = (string) ( $labels_by[ $mid ] ?? '' );
										if ( $label === '' ) {
											/* translators: %d = ordinal position of the training module (1, 2, 3...) */
											$label = sprintf( __( 'Module %d', 'pay4all-form' ), $counter );
										}
										$ts    = strtotime( $date );
										$d_lbl = $ts ? (string) wp_date( $date_fmt, $ts ) : $date;
									?>
										<br><small><strong><?php echo esc_html( $label ); ?>:</strong>&nbsp;<?php echo esc_html( $d_lbl ); ?></small>
									<?php endforeach; ?>
								<?php endif; ?>
							</td>
							<td style="text-align:right;"><?php echo (int) ( $it['qty'] ?? 0 ); ?></td>
							<td style="text-align:right;"><?php echo esc_html( Currency::format_amount( (float) ( $it['unit_price'] ?? 0 ), $cur_ctx ) ); ?></td>
							<td style="text-align:right;"><?php echo esc_html( Currency::format_amount( (float) ( $it['line_total'] ?? 0 ), $cur_ctx ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					<tr><th colspan="3" style="text-align:right;"><?php esc_html_e( 'Subtotal', 'pay4all-form' ); ?></th>
						<td style="text-align:right;"><?php echo esc_html( Currency::format_amount( (float) ( $totals['subtotal'] ?? 0 ), $cur_ctx ) ); ?></td></tr>
					<tr><th colspan="3" style="text-align:right;"><?php esc_html_e( 'Delivery', 'pay4all-form' ); ?></th>
						<td style="text-align:right;"><?php echo esc_html( Currency::format_amount( (float) ( $totals['delivery'] ?? 0 ), $cur_ctx ) ); ?></td></tr>
					<?php
					// Promo-code line - rendered only when a code was
					// actually applied to this order (discount_amount > 0).
					// Reads the frozen snapshot on the order meta so the
					// label stays historical even if the merchant later
					// tweaks the code.
					$order_promo = Order::promo( $post->ID );
					$order_disc  = isset( $totals['discount'] ) ? (float) $totals['discount'] : (float) ( $order_promo['discount_amount'] ?? 0 );
					if ( $order_disc > 0 && ! empty( $order_promo['code'] ) ) :
						// A snapshot with promo_id = 0 is a virtual promo -
						// gift-card redemption injected by Pro's promo bridge.
						// Swap the label so the merchant reads « Carte cadeau »
						// instead of « Code promo » in the order recap.
						$order_is_giftcard = empty( $order_promo['promo_id'] );
						?>
						<?php
						// Extract each label to its own line so PHPCS sees the
						// translators comment DIRECTLY above the esc_html__ call.
						// A ternary at the printf argument site leaves both
						// branches on the same expression and Plugin Check
						// won't associate the comment with either.
						/* translators: %s = gift-card code (uppercase) */
						$gc_label_fmt    = esc_html__( 'Gift card [%s]', 'pay4all-form' );
						/* translators: %s = promo code (uppercase) */
						$promo_label_fmt = esc_html__( 'Promo code [%s]', 'pay4all-form' );
						?>
						<tr>
							<th colspan="3" style="text-align:right;color:#0a7d3e;">
								<?php
								// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText, WordPress.Security.EscapeOutput.OutputNotEscaped -- both format strings come from esc_html__() above, the %s value is esc_html()'d.
								printf( $order_is_giftcard ? $gc_label_fmt : $promo_label_fmt, esc_html( (string) $order_promo['code'] ) );
								?>
							</th>
							<td style="text-align:right;color:#0a7d3e;">
								- <?php echo esc_html( Currency::format_amount( $order_disc, $cur_ctx ) ); ?>
							</td>
						</tr>
					<?php endif; ?>
					<tr><th colspan="3" style="text-align:right;font-size:1.1em;"><?php esc_html_e( 'Total', 'pay4all-form' ); ?></th>
						<td style="text-align:right;font-size:1.1em;"><strong><?php echo esc_html( Currency::format_amount( (float) ( $totals['total'] ?? 0 ), $cur_ctx ) ); ?></strong></td></tr>
					</tbody>
				</table>
			</div>

			<?php
			/**
			 * Fires after the "Produits commandés" card on the order detail
			 * screen. Companion plugins (e.g. Pay4All Stripe) hook here to
			 * inject payment-method-specific panels — refund UI, payment
			 * reconciliation, etc. — directly next to the order recap.
			 *
			 * @param \WP_Post              $post    The order post object.
			 * @param array<string,mixed>   $totals  Order totals array.
			 * @param array<string,mixed>   $payment Payment info array.
			 */
			do_action( 'p4all_order_after_items', $post, $totals, $payment );
			?>
		</div>
		<?php
	}

	private static function customer_labels() : array {
		return [
			'firstname' => __( 'First name', 'pay4all-form' ),
			'lastname'  => __( 'Last name', 'pay4all-form' ),
			'email'     => __( 'Email', 'pay4all-form' ),
			'phone'     => __( 'Phone', 'pay4all-form' ),
			'company'   => __( 'Company', 'pay4all-form' ),
			'address'   => __( 'Address', 'pay4all-form' ),
			'zip'       => __( 'ZIP', 'pay4all-form' ),
			'city'      => __( 'City', 'pay4all-form' ),
			'country'   => __( 'Country', 'pay4all-form' ),
			'comment'   => __( 'Comment', 'pay4all-form' ),
		];
	}

	public static function render_status_box( \WP_Post $post ) : void {
		wp_nonce_field( self::NONCE, '_p4all_order_nonce' );
		$current  = (string) $post->post_status;
		$payment  = Order::payment( $post->ID );
		$pstatus  = $payment['status'] ?? 'unpaid';
		?>
		<p>
			<label for="p4all_order_status"><strong><?php esc_html_e( 'Order status', 'pay4all-form' ); ?></strong></label>
			<select id="p4all_order_status" name="p4all_order_status" class="widefat" style="margin-top:4px;">
				<?php foreach ( Statuses::all() as $slug => $data ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $current, $slug ); ?>><?php echo esc_html( $data['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="p4all_payment_status"><strong><?php esc_html_e( 'Payment status', 'pay4all-form' ); ?></strong></label>
			<select id="p4all_payment_status" name="p4all_payment_status" class="widefat" style="margin-top:4px;">
				<?php foreach ( Statuses::payment_statuses() as $slug => $label ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $pstatus, $slug ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	public static function render_notes_box( \WP_Post $post ) : void {
		$notes      = Order::notes( $post->ID );
		$nonce      = wp_create_nonce( 'p4all_add_note' );
		$action_url = admin_url( 'admin-post.php' );
		?>
		<div class="p4all-notes">
			<?php if ( empty( $notes ) ) : ?>
				<p><em><?php esc_html_e( 'No notes.', 'pay4all-form' ); ?></em></p>
			<?php else : ?>
				<ul class="p4all-notes-list">
					<?php foreach ( $notes as $n ) : /** @var \WP_Comment $n */
						$customer = (int) get_comment_meta( $n->comment_ID, '_customer_visible', true ); ?>
						<li>
							<div class="p4all-note-meta">
								<?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $n->comment_date ) ); ?>
								<?php if ( $customer ) : ?>
									<span class="p4all-pill p4all-pill-cust"><?php esc_html_e( 'Customer visible', 'pay4all-form' ); ?></span>
								<?php else : ?>
									<span class="p4all-pill p4all-pill-int"><?php esc_html_e( 'Internal note', 'pay4all-form' ); ?></span>
								<?php endif; ?>
							</div>
							<div class="p4all-note-body"><?php echo wp_kses_post( wpautop( $n->comment_content ) ); ?></div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php
			// HTML forbids nested <form>, and this meta box is rendered inside
			// WordPress's main <form name="post">. Embedding a real <form> here
			// would silently merge its inputs into the parent form (and break
			// the "Mettre à jour" button). So we only render fields + a vanilla
			// <button type="button">, and let the inline JS below build a real
			// standalone form on submit, append it to <body>, and POST it to
			// admin-post.php — outside the parent post form.
			?>
			<div class="p4all-add-note" style="margin-top:12px;">
				<textarea id="p4all-note-text-<?php echo (int) $post->ID; ?>" rows="3" class="widefat" placeholder="<?php esc_attr_e( 'Add a note…', 'pay4all-form' ); ?>"></textarea>
				<p style="margin-top:6px;">
					<label>
						<input type="checkbox" id="p4all-note-visible-<?php echo (int) $post->ID; ?>" value="1">
						<?php esc_html_e( 'Visible to customer (sent by email)', 'pay4all-form' ); ?>
					</label>
				</p>
				<p>
					<button type="button" class="button" id="p4all-note-submit-<?php echo (int) $post->ID; ?>">
						<?php esc_html_e( 'Add note', 'pay4all-form' ); ?>
					</button>
				</p>
			</div>
		</div>

		<?php
		// Order note submit handler — sent through wp_add_inline_script
		// against the central admin JS handle (wp.org guideline: don't
		// print raw <script> tags in PHP).
		$order_id_js = (int) $post->ID;
		wp_add_inline_script( Assets::HANDLE_JS,
			"(function(){"
			. "var orderId = " . $order_id_js . ";"
			. "var nonce = " . wp_json_encode( $nonce ) . ";"
			. "var actionUrl = " . wp_json_encode( $action_url ) . ";"
			. "var btn = document.getElementById('p4all-note-submit-' + orderId);"
			. "var textarea = document.getElementById('p4all-note-text-' + orderId);"
			. "var visible = document.getElementById('p4all-note-visible-' + orderId);"
			. "if (!btn || !textarea) return;"
			. "btn.addEventListener('click', function() {"
			. "var note = (textarea.value || '').trim();"
			. "if (!note) return;"
			. "btn.disabled = true;"
			. "var f = document.createElement('form');"
			. "f.method = 'POST'; f.action = actionUrl; f.style.display = 'none';"
			. "function input(name, value){ var i = document.createElement('input'); i.type='hidden'; i.name=name; i.value=value; f.appendChild(i); }"
			. "input('action','p4all_add_order_note');"
			. "input('_p4all_note_nonce', nonce);"
			. "input('order_id', orderId);"
			. "input('note', note);"
			. "if (visible && visible.checked) { input('customer_visible','1'); }"
			. "document.body.appendChild(f); f.submit();"
			. "});"
			. "})();"
		);
	}

	public static function save( int $post_id, \WP_Post $post ) : void {
		if ( ! isset( $_POST['_p4all_order_nonce'] ) ) { return; }
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_p4all_order_nonce'] ) ), self::NONCE ) ) { return; }
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
		if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }
		if ( $post->post_type !== PostTypes::ORDER ) { return; }

		// post_status is set by override_post_status (wp_insert_post_data filter)
		// before WordPress writes the UPDATE — no need to wp_update_post here.

		if ( isset( $_POST['p4all_payment_status'] ) ) {
			$new = sanitize_key( wp_unslash( (string) $_POST['p4all_payment_status'] ) );
			$valid = array_keys( Statuses::payment_statuses() );
			if ( in_array( $new, $valid, true ) ) {
				$pay  = Order::payment( $post_id );
				if ( ( $pay['status'] ?? '' ) !== $new ) {
					Order::update_payment_status( $post_id, $new );
				}
			}
		}
	}

	public static function handle_add_note() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}
		check_admin_referer( 'p4all_add_note', '_p4all_note_nonce' );

		$order_id = isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0;
		$note     = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['note'] ) ) : '';
		$visible  = ! empty( $_POST['customer_visible'] );

		if ( $order_id > 0 && $note !== '' ) {
			Order::add_note( $order_id, $note, $visible, get_current_user_id() );
		}

		wp_safe_redirect( get_edit_post_link( $order_id, 'redirect' ) );
		exit;
	}
}
