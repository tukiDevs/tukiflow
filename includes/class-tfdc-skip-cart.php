<?php
/**
 * "Add to cart goes straight to checkout".
 *
 * @package TukiFlow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends shoppers to checkout after WooCommerce's own Add to cart, for the
 * store (setting `skip_cart_enabled`) or one product (product tab override).
 *
 * Uses WooCommerce's add-to-cart redirect, so WooCommerce still adds the
 * product and runs its validation. AJAX add to cart is turned off for these
 * products, because an AJAX add never reaches the redirect: their shop and
 * block product buttons become normal links that add, then redirect.
 *
 * @since 1.4.0
 */
class TFDC_Skip_Cart {

	/** @var self|null */
	private static $instance = null;

	/**
	 * Get the single instance.
	 *
	 * @return self
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'filter_redirect' ), 20, 2 );
		add_filter( 'woocommerce_product_supports', array( $this, 'filter_supports' ), 10, 3 );
		add_filter( 'wc_add_to_cart_message_html', array( $this, 'filter_message' ), 20, 2 );
	}

	/**
	 * Go to checkout after a successful Add to cart.
	 *
	 * WooCommerce also runs this filter with no product to build the cart
	 * link for its scripts; that call is left alone.
	 *
	 * @param string                $url     Redirect URL, empty to stay on the page.
	 * @param WC_Product|false|null $product Product added to the cart.
	 * @return string
	 */
	public function filter_redirect( $url, $product = null ) {
		if ( $product instanceof WC_Product && TFDC_Product_Settings::is_skip_cart_enabled( $product->get_id() ) ) {
			return wc_get_checkout_url();
		}

		return $url;
	}

	/**
	 * Turn off AJAX add to cart for products that go straight to checkout.
	 *
	 * @param bool       $supports Whether the product supports the feature.
	 * @param string     $feature  Feature name.
	 * @param WC_Product $product  Product.
	 * @return bool
	 */
	public function filter_supports( $supports, $feature, $product ) {
		if ( 'ajax_add_to_cart' === $feature && $supports && $product instanceof WC_Product && TFDC_Product_Settings::is_skip_cart_enabled( $product->get_id() ) ) {
			return false;
		}

		return $supports;
	}

	/**
	 * Drop the "added to your cart" notice when every product goes straight to
	 * checkout; on the checkout page it would only point back to the cart.
	 *
	 * @param string $message  Notice HTML.
	 * @param array  $products Quantities keyed by product ID.
	 * @return string
	 */
	public function filter_message( $message, $products ) {
		if ( wp_doing_ajax() || ! is_array( $products ) || empty( $products ) ) {
			return $message;
		}

		foreach ( array_keys( $products ) as $product_id ) {
			if ( ! TFDC_Product_Settings::is_skip_cart_enabled( $product_id ) ) {
				return $message;
			}
		}

		return '';
	}
}
