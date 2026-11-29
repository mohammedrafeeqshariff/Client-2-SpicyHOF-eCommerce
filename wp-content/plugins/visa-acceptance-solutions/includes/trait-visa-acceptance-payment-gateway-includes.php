<?php
/**
 * Trait Visa_Acceptance_Payment_Gateway_Includes_Trait
 * The admin-specific functionality of the plugin.
 *
 * @package    Visa_Acceptance_Solutions
 * @subpackage Visa_Acceptance_Solutions/admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load translation constants for API error messages.
require_once __DIR__ . '/visa-acceptance-translation-constants.php';

/**
 * Trait Visa_Acceptance_Payment_Gateway_Includes_Trait
 */
trait Visa_Acceptance_Payment_Gateway_Includes_Trait {

	/**
	 * The gateway object of this plugin.
	 *
	 * @var      object    $plugin_public    The current payment gateways public object.
	 */
	public $is_subscriptions_activated = false;

	/**
	 * Gets the token based on token id.
	 *
	 * @param string $token_id token id.
	 * @param string $current_user_id customer user id.
	 */
	public function get_wc_token( $token_id, $current_user_id ) {
		$selected_token = null;
		$core_tokens    = \WC_Payment_Tokens::get_customer_tokens( $current_user_id, $this->gateway->get_id() );
		if ( ! empty( $core_tokens ) ) {
			foreach ( $core_tokens as $token ) {
				if ( ! $token instanceof \WC_Payment_Token ) {
                    continue;
                }
				$data = $token->get_data();
				if ( ! strcmp( $token_id, $data['token'] ) ) {
					$selected_token = $token;
					break;
				}
			}
		}
		return $selected_token;
	}

	/**
	 * Checks whether the token already exists.
	 *
	 * @param array         $payment_response payment response array.
	 * @param WC_Order|null $order order object.
	 * @param bool          $is_echeck whether this is an echeck payment.
	 *
	 * @return array
	 */
	public function save_payment_method( $payment_response, $order = null, $is_echeck = false ) {
		$settings        = $this->gateway->get_config_settings();
		$payment_methods = new Visa_Acceptance_Payment_Methods( $this->gateway );
		$customer_data   = $payment_methods->get_order_for_add_payment_method();
		$core_token      = $payment_methods->check_token_exist( $payment_response, $customer_data, $is_echeck );
		if ( $core_token ) {
			$return_result = $is_echeck
				? array( 'message' => null, 'status' => true, 'token' => $core_token->get_token() )
				: $payment_methods->update_token( $core_token, $payment_response, $settings, $customer_data );
		} else {
			$return_result = $payment_methods->get_token_Response_Array( $payment_response, $customer_data, $is_echeck );
		}
		return $return_result;
	}

	/**
	 * Updates the order status if transaction is failed.
	 *
	 * @param WC_Order $order order details.
	 * @param array    $payment_response_array payment response array.
	 *
	 * @return void
	 */
	public function update_failed_order( $order, $payment_response_array ) {
        $title_value = method_exists( $this, 'get_title' ) ? $this->get_title() : $this->gateway->get_title();
       
        if ( ! empty( $payment_response_array ) ) {
            $auth_failed_message = sprintf(
                /* translators: %1$s: gateway title, %2$s: transaction ID */
                __( '%1$s - Authorization Failed: (Transaction ID %2$s)', 'visa-acceptance-solutions' ),
                $title_value,
                $payment_response_array['transaction_id']
            );
            $order->add_order_note( $auth_failed_message );
           
            $transaction_failed_message = sprintf(
                /* translators: %1$s: gateway title, %2$s: error message */
                __( '%1$s - Transaction Failed (%2$s).', 'visa-acceptance-solutions' ),
                $title_value,
                $payment_response_array['message']
            );
            $message = $transaction_failed_message;
            $this->add_transaction_data( $order, $payment_response_array );
        } else {
            $message = sprintf(
                /* translators: %s: gateway title */
                __( '%s - Authorization Failed', 'visa-acceptance-solutions' ),
                $title_value
            );
            $order->add_order_note( $message );
        }
        $order->update_status( VISA_ACCEPTANCE_WOOCOMMERCE_ORDER_STATUS_FAILED, $message );
    }

	/**
	 * Creates a mock order for adding payment method.
	 *
	 * @return array
	 */
	public function get_order_for_add_payment_method() {
		$user        = get_userdata( get_current_user_id() );
		$customer_id = ( $user && isset( $user->ID ) ) ? $user->ID : VISA_ACCEPTANCE_STRING_EMPTY;

		$properties = array(
			'currency'    => get_woocommerce_currency(), // default to base store currency.
			'customer_id' => $customer_id,
		);
		return $properties;
	}

	/**
	 * Updates order meta.
	 *
	 * @param \WC_Order $order order details.
	 * @param string    $key array key.
	 * @param string    $value value.
	 *
	 * @return array
	 */
	public function update_order_meta( $order, $key, $value ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}
		if ( $order instanceof \WC_Order ) {
			$prefix = VISA_ACCEPTANCE_SV_GATEWAY_ID === $order->get_payment_method() ? '_wc_' . VISA_ACCEPTANCE_SV_GATEWAY_ID . VISA_ACCEPTANCE_UNDERSCORE : $this->get_order_meta_prefix_includes();
			if ( visa_acceptance_handle_hpos_compatibility() ) {
				$order->update_meta_data( $prefix . $key, $value );
				$order->save_meta_data();
			} else {
				update_post_meta( $order->get_id(), $prefix . $key, $value );
			}
		}
		return $order instanceof \WC_Order;
	}

	/**
	 * Gets the order meta prefix used for order meta
	 *
	 * @return string
	 */
	public function get_order_meta_prefix_includes() {
		return VISA_ACCEPTANCE_UNDERSCORE . VISA_ACCEPTANCE_WC_UNDERSCORE . $this->gateway->get_id() . VISA_ACCEPTANCE_UNDERSCORE;
	}

	/**
	 * Gets supported features.
	 *
	 * @return array
	 */
	public function get_supported_features() {
		$services_supported = array(
			'products',
			'tokenization',
		);
		
		if ( $this->gateway->is_subscriptions_activated ) {
			$services_supported = array_merge(
				$services_supported,
				array(
					'subscriptions',
					'subscription_cancellation',
					'subscription_suspension',
					'subscription_reactivation',
					'subscription_amount_changes',
					'subscription_date_changes',
					'subscription_payment_method_change',
					'subscription_payment_method_change_customer',
					'subscription_payment_method_change_admin',
					'multiple_subscriptions',
				)
			);
		}
		return $services_supported;
	}

	/**
	 * Returns if this payment method should be active. If false, the scripts will not be enqueued.
	 *
	 * @return boolean
	 */
	public function is_active() {
		return true;
	}

	/**
	 * Order total.
	 *
	 * @param \WC_Order $order order details.
	 *
	 * @return array
	 */
	protected function get_order_totals( \WC_Order $order ) {
		$response = array();
		if ( isset( $order ) ) {
			$response = array(
				'subtotal' => $order->get_subtotal(),
				'discount' => $order->get_discount_total(),
				'shipping' => $order->get_shipping_total(),
				'fees'     => $order->get_total_fees(),
				'taxes'    => $order->get_total_tax(),
			);
		}
		return $response;
	}
	
	/**
	 * Detect whether a CyberSource API response body includes a successful ics_bill (capture) service.
	 *
	 * @param mixed $response_body Raw response body from the CyberSource API.
	 * @return bool True if ics_bill with rCode=1 is present; false otherwise.
	 */
	protected function detect_ics_bill( $response_body ) {
        if ( is_object( $response_body ) && method_exists( $response_body, 'swaggerTypes' ) ) {
            // A deserialized SDK model keeps its data behind getters, not public properties — it
            // must go through the SDK's own serializer before wp_json_encode() can see anything.
            $response_body = json_decode(
                wp_json_encode( \Pymt_Vas\Dependencies\CyberSource\ObjectSerializer::sanitizeForSerialization( $response_body ) ),
                true
            );
        } elseif ( is_object( $response_body ) ) {
            // A plain stdClass (e.g. a generically decoded error response).
            $response_body = json_decode( wp_json_encode( $response_body ), true );
        } elseif ( is_string( $response_body ) ) {
            $response_body = json_decode( $response_body, true );
        }
        $applications = $response_body['applicationInformation']['applications'] ?? array();
        foreach ( $applications as $app ) {
            if (
                ( $app['name'] ?? '' ) === 'ics_bill' &&
                (string) ( $app['rCode'] ?? '' ) === '1'
            ) {
                return true;
            }
        }
        return false;
    }
}
