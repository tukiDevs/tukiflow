<?php
defined( 'ABSPATH' ) || exit;

/**
 * Prepares WooCommerce carts for TukiFlow checkout flows.
 */
class TFDC_Cart_Service {

	/**
	 * Validate and add a product to the WooCommerce cart.
	 *
	 * @param int        $product_id    Product or parent product ID.
	 * @param int|float  $quantity      Requested quantity.
	 * @param int        $variation_id  Variation ID, when applicable.
	 * @param array      $variation     Selected variation attributes.
	 * @param bool       $clear_cart    Whether to replace the existing cart.
	 * @return string|WP_Error Cart item key on success, or an error.
	 */
	public static function add_product( $product_id, $quantity = 1, $variation_id = 0, $variation = array(), $clear_cart = false ) {
		self::ensure_cart_loaded();

		if ( ! WC()->cart ) {
			return new WP_Error( 'tfdc_cart_unavailable', __( 'The WooCommerce cart is unavailable.', 'tukiflow-direct-checkout-woocommerce' ) );
		}

		$item = self::prepare_item( $product_id, $quantity, $variation_id, $variation );
		if ( is_wp_error( $item ) ) {
			return $item;
		}

		$previous_contents  = WC()->cart->get_cart_contents();
		$previous_coupons   = WC()->cart->get_applied_coupons();
		$error_notice_count = count( wc_get_notices( 'error' ) );

		if ( $clear_cart ) {
			WC()->cart->empty_cart( false );
		}

		$cart_item_key = WC()->cart->add_to_cart( $item['product_id'], $item['quantity'], $item['variation_id'], $item['variation'] );
		if ( ! $cart_item_key ) {
			if ( $clear_cart ) {
				self::restore_cart( $previous_contents, $previous_coupons );
			}

			return new WP_Error( 'tfdc_add_to_cart_failed', self::get_error_message( __( 'Unable to add this product to the cart.', 'tukiflow-direct-checkout-woocommerce' ), $error_notice_count ) );
		}

		WC()->cart->calculate_totals();

		return $cart_item_key;
	}

	/**
	 * Normalize and validate one cart item without changing the cart.
	 *
	 * Runs WooCommerce's add-to-cart validation, so extensions that build
	 * their own carts keep the same rules as Buy Now.
	 *
	 * @since 1.3.0
	 *
	 * @param int       $product_id   Product or parent product ID.
	 * @param int|float $quantity     Requested quantity.
	 * @param int       $variation_id Variation ID, when applicable.
	 * @param array     $variation    Selected variation attributes.
	 * @return array|WP_Error Normalized item, or an error.
	 */
	public static function prepare_item( $product_id, $quantity, $variation_id, $variation ) {
		$product_id   = absint( $product_id );
		$variation_id = absint( $variation_id );
		$quantity     = wc_stock_amount( $quantity );
		$variation    = self::sanitize_variation_attributes( $variation );

		if ( $quantity <= 0 ) {
			return new WP_Error( 'tfdc_invalid_quantity', __( 'Please choose a valid quantity.', 'tukiflow-direct-checkout-woocommerce' ) );
		}

		$product = wc_get_product( $product_id );
		if ( $product && $product->is_type( 'variation' ) ) {
			$variation_id = $product->get_id();
			$product_id   = $product->get_parent_id();
			$variation    = array_merge( $product->get_variation_attributes(), $variation );
		}

		$product_data = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( ! $product_data || ! $product_data->is_purchasable() || ! $product_data->is_in_stock() ) {
			return new WP_Error( 'tfdc_product_unavailable', __( 'This product is not available for purchase.', 'tukiflow-direct-checkout-woocommerce' ) );
		}

		if ( $variation_id ) {
			if ( ! $product_data->is_type( 'variation' ) || absint( $product_data->get_parent_id() ) !== $product_id ) {
				return new WP_Error( 'tfdc_invalid_variation', __( 'The selected variation is invalid.', 'tukiflow-direct-checkout-woocommerce' ) );
			}

			$variation = array_merge( $product_data->get_variation_attributes(), $variation );
		} elseif ( $product_data->is_type( 'variable' ) ) {
			return new WP_Error( 'tfdc_variation_required', __( 'Please choose product options before buying now.', 'tukiflow-direct-checkout-woocommerce' ) );
		}

		$error_notice_count = count( wc_get_notices( 'error' ) );
		$passed_validation  = apply_filters(
			// Required WooCommerce extension compatibility hook.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			'woocommerce_add_to_cart_validation',
			true,
			$product_id,
			$quantity,
			$variation_id,
			$variation
		);

		if ( ! $passed_validation ) {
			return new WP_Error( 'tfdc_add_to_cart_validation_failed', self::get_error_message( __( 'This product could not be added to the cart.', 'tukiflow-direct-checkout-woocommerce' ), $error_notice_count ) );
		}

		return array(
			'product_id'   => $product_id,
			'quantity'     => $quantity,
			'variation_id' => $variation_id,
			'variation'    => $variation,
		);
	}

	/**
	 * Restore a cart snapshot after a failed replacement.
	 *
	 * @since 1.3.0
	 *
	 * @param array $contents Previous cart contents.
	 * @param array $coupons  Previous applied coupon codes.
	 */
	public static function restore_cart( $contents, $coupons ) {
		WC()->cart->set_cart_contents( $contents );
		WC()->cart->set_applied_coupons( $coupons );
		WC()->cart->calculate_totals();
	}

	/**
	 * Return the most recent WooCommerce error notice.
	 *
	 * @since 1.3.0
	 *
	 * @param string $fallback           Fallback message.
	 * @param int    $existing_error_count Error notices present before this add.
	 * @return string
	 */
	public static function get_error_message( $fallback, $existing_error_count = 0 ) {
		$notices = wc_get_notices( 'error' );
		$notice  = end( $notices );

		if ( count( $notices ) > $existing_error_count && is_array( $notice ) && ! empty( $notice['notice'] ) ) {
			return wp_specialchars_decode( wp_strip_all_tags( $notice['notice'] ), ENT_QUOTES );
		}

		return $fallback;
	}

	/**
	 * Sanitize variation attribute keys and values.
	 *
	 * @param array $variation Raw variation attributes.
	 * @return array
	 */
	private static function sanitize_variation_attributes( $variation ) {
		if ( ! is_array( $variation ) ) {
			return array();
		}

		$clean = array();
		foreach ( $variation as $key => $value ) {
			if ( 0 !== strpos( (string) $key, 'attribute_' ) || ! is_scalar( $value ) ) {
				continue;
			}

			$clean[ sanitize_title( $key ) ] = wc_clean( (string) $value );
		}

		return $clean;
	}

	/**
	 * Ensure WooCommerce session, customer, and cart objects are available.
	 *
	 * @since 1.3.0
	 */
	public static function ensure_cart_loaded() {
		if ( is_null( WC()->session ) ) {
			WC()->session = new WC_Session_Handler();
			WC()->session->init();
		}

		if ( is_null( WC()->customer ) ) {
			WC()->customer = new WC_Customer( get_current_user_id(), true );
		}

		if ( is_null( WC()->cart ) ) {
			WC()->cart = new WC_Cart();
		}
	}
}
