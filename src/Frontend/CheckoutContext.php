<?php
namespace CoderEmbassy\CheckoutFieldsManager\Frontend;

defined( 'ABSPATH' ) || exit;

use CoderEmbassy\CheckoutFieldsManager\ExtensionPoints;

/**
 * Snapshot of the current checkout request.
 *
 * This is the payload handed to every extension point, so an add-on can make
 * visibility, required and pricing decisions without re-querying WooCommerce.
 * It is deliberately free of any rule-evaluation logic — it only describes
 * what is true right now.
 */
class CheckoutContext {

	/**
	 * @return array<string, mixed>
	 */
	public function build(): array {
		$cart_products   = array();
		$cart_categories = array();
		$coupon_codes    = array();
		$cart_total      = 0.0;
		$cart_subtotal   = 0.0;

		if ( function_exists( 'WC' ) && WC()->cart ) {
			$cart_total    = (float) WC()->cart->get_total( 'edit' );
			$cart_subtotal = (float) WC()->cart->get_subtotal();
			$coupon_codes  = WC()->cart->get_applied_coupons();

			foreach ( WC()->cart->get_cart() as $item ) {
				$product_id = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
				if ( $product_id > 0 ) {
					$cart_products[] = $product_id;
					$terms           = get_the_terms( $product_id, 'product_cat' );
					if ( is_array( $terms ) ) {
						foreach ( $terms as $term ) {
							$cart_categories[] = (int) $term->term_id;
						}
					}
				}
			}
		}

		$user     = wp_get_current_user();
		$role     = is_array( $user->roles ) && ! empty( $user->roles ) ? (string) $user->roles[0] : 'guest';
		$country  = '';
		$state    = '';
		$payment  = '';
		$shipping = '';

		if ( function_exists( 'WC' ) && WC()->customer ) {
			$country = (string) WC()->customer->get_billing_country();
			$state   = (string) WC()->customer->get_billing_state();
		}

		if ( function_exists( 'WC' ) && WC()->session ) {
			$payment  = (string) WC()->session->get( 'chosen_payment_method', '' );
			$shipping = (string) WC()->session->get( 'chosen_shipping_methods', array( '' ) )[0];
		}

		// While the shopper is changing the form (WooCommerce's order review
		// refresh) or submitting it, what they have just chosen is only in the
		// request, not yet in the customer or session. Rules must see that.
		$posted      = $this->postedCheckoutData();
		$field_vals  = array();
		foreach ( $posted as $posted_key => $posted_value ) {
			$field_vals[ (string) $posted_key ] = is_array( $posted_value )
				? implode( ',', array_map( 'strval', $posted_value ) )
				: (string) $posted_value;
		}
		if ( isset( $posted['payment_method'] ) && is_string( $posted['payment_method'] ) && '' !== $posted['payment_method'] ) {
			$payment = $posted['payment_method'];
		}
		if ( isset( $posted['billing_country'] ) && is_string( $posted['billing_country'] ) && '' !== $posted['billing_country'] ) {
			$country = strtoupper( $posted['billing_country'] );
		}
		if ( isset( $posted['shipping_method'] ) ) {
			$posted_shipping = is_array( $posted['shipping_method'] ) ? (string) reset( $posted['shipping_method'] ) : (string) $posted['shipping_method'];
			if ( '' !== $posted_shipping ) {
				$shipping = $posted_shipping;
			}
		}

		return array(
			// Free has no customer type engine; the add-on answers this filter.
			'customer_type'   => (string) apply_filters( ExtensionPoints::CURRENT_CUSTOMER_TYPE, '', array( 'source' => 'context' ) ),
			'cart_total'      => $cart_total,
			'cart_subtotal'   => $cart_subtotal,
			'cart_products'   => array_values( array_unique( $cart_products ) ),
			'cart_categories' => array_values( array_unique( $cart_categories ) ),
			'user_role'       => $role,
			'user_id'         => get_current_user_id(),
			'country'         => $country,
			'state'           => $state,
			'payment_method'  => $payment,
			'shipping_method' => $shipping,
			'coupon_codes'    => array_map( 'strval', $coupon_codes ),
			'field_values'    => $field_vals,
		);
	}

	/**
	 * The checkout form values in the current request, sanitised.
	 *
	 * Two request shapes carry them: WooCommerce's order review refresh sends
	 * the whole form URL-encoded in `post_data`; the final submit posts the
	 * fields directly. Anything else (a normal page view) has none.
	 *
	 * Read-only: the result only feeds show/hide and required decisions, it is
	 * never stored. WooCommerce verifies its own nonce on both requests.
	 *
	 * @return array<string, string|array<int, string>>
	 */
	private function postedCheckoutData(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$raw = array();
		if ( isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed, then every value is sanitised below.
			\parse_str( \wp_unslash( $_POST['post_data'] ), $raw );
		} elseif ( isset( $_POST['woocommerce-process-checkout-nonce'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every value is sanitised below.
			$raw = \wp_unslash( $_POST );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$clean = array();
		foreach ( $raw as $key => $value ) {
			if ( ! is_string( $key ) || '' === $key ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$clean[ $key ] = array_map(
					static fn ( $v ): string => is_scalar( $v ) ? \sanitize_text_field( (string) $v ) : '',
					array_values( $value )
				);
			} elseif ( is_scalar( $value ) ) {
				$clean[ $key ] = \sanitize_text_field( (string) $value );
			}
		}

		return $clean;
	}
}
