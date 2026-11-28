<?php
/**
 * Variable products on landing pages and `[tukiflow]` pages.
 *
 * @package TukiFlow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Puts a variation of the page's variable product in the cart, shows the
 * option picker above the checkout, and swaps the variation in the cart when
 * the shopper picks another one.
 *
 * The shopper's choice is kept in the WooCommerce session, so reloading the
 * page keeps it. The cart is only ever changed through TFDC_Cart_Service, so
 * every change runs WooCommerce's add-to-cart validation.
 *
 * @since 1.4.0
 */
class TFDC_Landing_Variations {

	const AJAX_ACTION  = 'tfdc_landing_select';
	const NONCE_ACTION = 'tfdc-landing-select';
	const SESSION_KEY  = 'tfdc_landing_selection';
	const CHOICE_FIELD = 'tfdc_variation_choice';

	/** @var self|null */
	private static $instance = null;

	/**
	 * What this request put in the cart: `object_id`, `product`, `variation_id`, `attributes`.
	 *
	 * @var array|null
	 */
	private $current = null;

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
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
		add_action( 'wc_ajax_' . self::AJAX_ACTION, array( $this, 'ajax_select' ) );
		add_action( 'woocommerce_checkout_before_customer_details', array( $this, 'print_choice_fields' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_choice' ), 10, 2 );
	}

	/**
	 * Replace the cart with a variation of a variable product.
	 *
	 * Uses the shopper's saved choice for this page when it is still
	 * available, otherwise the starting variation.
	 *
	 * @param int        $object_id Landing page or post ID.
	 * @param WC_Product $product   Variable product.
	 * @param int        $quantity  Quantity.
	 * @param int        $preferred Starting variation chosen by the merchant, or 0.
	 * @return string|WP_Error Cart item key, or an error.
	 */
	public function add_to_cart( $object_id, $product, $quantity, $preferred = 0 ) {
		$object_id = absint( $object_id );
		$saved     = $this->get_session_selection( $object_id, $product->get_id() );

		if ( $saved ) {
			$notices = wc_get_notices();
			$added   = $this->add_variation( $object_id, $product, $quantity, $saved['variation_id'], $saved['attributes'] );
			if ( ! is_wp_error( $added ) ) {
				return $added;
			}

			// A saved choice that is no longer available quietly falls back to the start.
			wc_set_notices( $notices );
		}

		$variation_id = TFDC_Variations::get_default_variation_id( $product, $preferred );
		if ( ! $variation_id ) {
			return new WP_Error( 'tfdc_no_available_variation', __( 'None of this product’s options can be bought right now.', 'tukiflow-direct-checkout-woocommerce' ) );
		}

		return $this->add_variation( $object_id, $product, $quantity, $variation_id, array() );
	}

	/**
	 * Option picker shown above the checkout, when this request put a variation in the cart.
	 *
	 * @param int $object_id Landing page or post ID.
	 * @return string Escaped HTML, or an empty string.
	 */
	public function render( $object_id ) {
		if ( ! $this->current || absint( $object_id ) !== $this->current['object_id'] ) {
			return '';
		}

		$product = $this->current['product'];
		$picker  = TFDC_Variations::render_picker( $product, $this->current['variation_id'], $this->current['attributes'], 'tfdc-landing-' . $this->current['object_id'] );
		if ( '' === $picker ) {
			return '';
		}

		$variation  = wc_get_product( $this->current['variation_id'] );
		$price_html = $variation ? $variation->get_price_html() : $product->get_price_html();

		return sprintf(
			'<div class="tfdc-landing-options" aria-busy="false"><div class="tfdc-landing-options__head"><h3 class="tfdc-landing-options__name">%1$s</h3><span class="tfdc-landing-options__price">%2$s</span></div>%3$s<p class="tfdc-landing-options__notice" role="alert" hidden></p></div>',
			esc_html( wp_strip_all_tags( $product->get_name() ) ),
			wp_kses_post( $price_html ),
			$picker // Escaped by TFDC_Variations::render_picker().
		);
	}

	/**
	 * Hidden checkout fields with the options the shopper sees selected.
	 *
	 * landing-variations.js keeps them in step with the picker, including a
	 * combination that does not exist, so validate_choice() can refuse an order
	 * whose cart no longer matches what the page shows.
	 *
	 * @since 1.4.1
	 */
	public function print_choice_fields() {
		if ( ! $this->current ) {
			return;
		}

		printf( '<input type="hidden" name="%1$s[page]" value="%2$d" />', esc_attr( self::CHOICE_FIELD ), absint( $this->current['object_id'] ) );

		foreach ( TFDC_Variations::get_attribute_options( $this->current['product'] ) as $key => $attribute ) {
			$value = isset( $this->current['attributes'][ $key ] ) ? (string) $this->current['attributes'][ $key ] : '';
			printf(
				'<input type="hidden" class="tfdc-variation-choice" name="%1$s[attributes][%2$s]" data-attribute="%2$s" value="%3$s" />',
				esc_attr( self::CHOICE_FIELD ),
				esc_attr( $key ),
				esc_attr( $value )
			);
		}
	}

	/**
	 * Refuse the order when the cart does not hold the option the shopper chose.
	 *
	 * Runs only when the checkout form posted the picker fields and WooCommerce's
	 * checkout nonce is valid. The cart must hold the page's product as the exact
	 * variation the selects show, and that variation must still be available.
	 *
	 * @since 1.4.1
	 *
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Checkout errors.
	 */
	public function validate_choice( $data, $errors ) {
		if (
			! isset( $_POST['woocommerce-process-checkout-nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ), 'woocommerce-process_checkout' )
			|| ! isset( $_POST[ self::CHOICE_FIELD ]['page'] )
			|| ! WC()->cart
		) {
			return;
		}

		$object_id = absint( wp_unslash( $_POST[ self::CHOICE_FIELD ]['page'] ) );
		$target    = self::get_target( $object_id );
		if ( ! $target ) {
			return;
		}

		$posted = array();
		foreach ( array_keys( TFDC_Variations::get_attribute_options( $target['product'] ) ) as $key ) {
			$posted[ $key ] = isset( $_POST[ self::CHOICE_FIELD ]['attributes'][ $key ] ) && is_string( $_POST[ self::CHOICE_FIELD ]['attributes'][ $key ] )
				? sanitize_text_field( wp_unslash( $_POST[ self::CHOICE_FIELD ]['attributes'][ $key ] ) )
				: '';
		}

		if ( ! self::cart_matches_choice( $target['product'], $posted ) ) {
			$errors->add( 'tfdc_variation_mismatch', __( 'Your order doesn’t match the options you selected. Please choose an available option and try again.', 'tukiflow-direct-checkout-woocommerce' ) );
		}
	}

	/**
	 * Whether the cart holds the product as the variation matching the posted options.
	 *
	 * @param WC_Product $product Variable product.
	 * @param array      $posted  Sanitized `attribute_*` values the shopper sees selected.
	 * @return bool
	 */
	private static function cart_matches_choice( $product, $posted ) {
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( absint( $item['product_id'] ?? 0 ) !== $product->get_id() ) {
				continue;
			}

			if ( ! TFDC_Variations::is_available( wc_get_product( absint( $item['variation_id'] ?? 0 ) ) ) ) {
				continue;
			}

			$in_cart = isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array();
			$matches = true;

			foreach ( $posted as $key => $chosen ) {
				$held = isset( $in_cart[ $key ] ) && is_scalar( $in_cart[ $key ] ) ? sanitize_text_field( (string) $in_cart[ $key ] ) : '';

				if ( '' === $chosen || $chosen !== $held ) {
					$matches = false;
					break;
				}
			}

			if ( $matches ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Load the picker on the page that shows it.
	 */
	public function enqueue_assets() {
		if ( ! $this->current ) {
			return;
		}

		TFDC_Variations::register_assets();
		wp_enqueue_style( TFDC_Variations::STYLE_HANDLE );
		wp_enqueue_script( 'tfdc-landing-variations', TFDC_URL . 'assets/frontend/landing-variations.js', array( 'jquery', TFDC_Variations::SCRIPT_HANDLE ), TFDC_VER, true );
		wp_localize_script(
			'tfdc-landing-variations',
			'tfdcLandingSelect',
			array(
				'ajaxUrl'  => WC_AJAX::get_endpoint( self::AJAX_ACTION ),
				'nonce'    => wp_create_nonce( self::NONCE_ACTION ),
				'objectId' => $this->current['object_id'],
				'i18n'     => array(
					'genericError' => __( 'Your choice could not be updated. Please try again.', 'tukiflow-direct-checkout-woocommerce' ),
					'chooseOption' => __( 'Choose an available option to place your order.', 'tukiflow-direct-checkout-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Put the shopper's chosen variation in the cart.
	 *
	 * The page is never cached (TFDC_Landing_Checkout::prevent_page_caching()),
	 * so the request carries a nonce. The page, product, variation, stock and
	 * WooCommerce's add-to-cart validation are all checked again here.
	 */
	public function ajax_select() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page and try again.', 'tukiflow-direct-checkout-woocommerce' ) ), 403 );
		}

		$object_id = isset( $_POST['page_id'] ) && is_scalar( $_POST['page_id'] ) ? absint( wp_unslash( $_POST['page_id'] ) ) : 0;
		$target    = self::get_target( $object_id );
		if ( ! $target ) {
			wp_send_json_error( array( 'message' => __( 'This checkout page is no longer available.', 'tukiflow-direct-checkout-woocommerce' ) ), 400 );
		}

		$variation_id = isset( $_POST['variation_id'] ) && is_scalar( $_POST['variation_id'] ) ? absint( wp_unslash( $_POST['variation_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wc_clean() sanitizes every value; TFDC_Variations::resolve() keeps only the product's own options.
		$attributes = isset( $_POST['attributes'] ) && is_array( $_POST['attributes'] ) ? wc_clean( wp_unslash( $_POST['attributes'] ) ) : array();

		TFDC_Cart_Service::ensure_cart_loaded();

		$notices = wc_get_notices();
		$coupons = WC()->cart ? WC()->cart->get_applied_coupons() : array();
		$added   = $this->add_variation( $object_id, $target['product'], $target['quantity'], $variation_id, $attributes );

		if ( is_wp_error( $added ) ) {
			wc_set_notices( $notices );
			wp_send_json_error( array( 'message' => $added->get_error_message() ), 422 );
		}

		// Emptying the cart drops coupons; WooCommerce checks each one again against the new item.
		foreach ( $coupons as $coupon_code ) {
			if ( ! WC()->cart->has_discount( $coupon_code ) ) {
				WC()->cart->apply_coupon( $coupon_code );
			}
		}
		WC()->cart->calculate_totals();
		wc_set_notices( $notices );

		if ( 'landing' === $target['source'] ) {
			/** This action is documented in includes/class-tfdc-landing-checkout.php */
			do_action( 'tfdc_landing_cart_prepared', $object_id );
		} else {
			/** This action is documented in includes/class-tfdc-shortcode.php */
			do_action( 'tfdc_shortcode_cart_prepared', $object_id, $target['product']->get_id(), $target['quantity'] );
		}

		$variation = wc_get_product( $this->current['variation_id'] );

		wp_send_json_success(
			array(
				'variation_id' => $this->current['variation_id'],
				'attributes'   => (object) $this->current['attributes'],
				'price_html'   => $variation ? wp_kses_post( $variation->get_price_html() ) : '',
			)
		);
	}

	/**
	 * The variable product a landing page or `[tukiflow]` page sells.
	 *
	 * @param int $object_id Page or post ID.
	 * @return array|null `product`, `quantity`, `preferred` and `source`, or null.
	 */
	public static function get_target( $object_id ) {
		$object_id = absint( $object_id );
		$post      = $object_id ? get_post( $object_id ) : null;

		if ( ! $post || ! ( is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $object_id ) ) ) {
			return null;
		}

		if ( 'page' === $post->post_type && TFDC_Landing_Checkout::is_enabled_for_page( $object_id ) ) {
			$landing    = TFDC_Landing_Checkout::get_page_variable_target( $object_id );
			$product_id = $landing ? $landing['product']->get_id() : 0;
			$quantity   = TFDC_Landing_Checkout::get_page_quantity( $object_id );
			$preferred  = $landing ? $landing['preferred'] : 0;
			$source     = 'landing';
		} elseif ( has_shortcode( $post->post_content, 'tukiflow' ) ) {
			$atts       = TFDC_Shortcode::get_first_shortcode_atts( $post->post_content );
			$product_id = absint( $atts['product_id'] ?? 0 );
			$quantity   = max( 1, absint( $atts['quantity'] ?? 1 ) );
			$preferred  = 0;
			$source     = 'shortcode';
		} else {
			return null;
		}

		$product = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product || ! $product->is_type( 'variable' ) || 'publish' !== $product->get_status() ) {
			return null;
		}

		return array(
			'product'   => $product,
			'quantity'  => $quantity,
			'preferred' => $preferred,
			'source'    => $source,
		);
	}

	/**
	 * Resolve a variation choice and replace the cart with it.
	 *
	 * @param int        $object_id    Page or post ID.
	 * @param WC_Product $product      Variable product.
	 * @param int        $quantity     Quantity, lowered to what the variation allows.
	 * @param int        $variation_id Requested variation.
	 * @param array      $attributes   Posted `attribute_*` values.
	 * @return string|WP_Error Cart item key, or an error.
	 */
	private function add_variation( $object_id, $product, $quantity, $variation_id, $attributes ) {
		$resolved = TFDC_Variations::resolve( $product, $variation_id, $attributes );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$max      = TFDC_Variations::get_max_quantity( wc_get_product( $resolved['variation_id'] ) );
		$quantity = max( 1, absint( $quantity ) );
		if ( $max ) {
			$quantity = min( $quantity, $max );
		}

		$added = TFDC_Cart_Service::add_product( $product->get_id(), $quantity, $resolved['variation_id'], $resolved['variation'], true );
		if ( is_wp_error( $added ) ) {
			return $added;
		}

		$this->current = array(
			'object_id'    => absint( $object_id ),
			'product'      => $product,
			'variation_id' => $resolved['variation_id'],
			'attributes'   => $resolved['variation'],
		);

		if ( WC()->session ) {
			WC()->session->set(
				self::SESSION_KEY,
				array(
					'object_id'    => absint( $object_id ),
					'product_id'   => $product->get_id(),
					'variation_id' => $resolved['variation_id'],
					'attributes'   => $resolved['variation'],
				)
			);
		}

		return $added;
	}

	/**
	 * The shopper's saved choice for this page and product.
	 *
	 * @param int $object_id  Page or post ID.
	 * @param int $product_id Variable product ID.
	 * @return array|null `variation_id` and `attributes`, or null.
	 */
	private function get_session_selection( $object_id, $product_id ) {
		$saved = WC()->session ? WC()->session->get( self::SESSION_KEY ) : null;

		if (
			! is_array( $saved )
			|| absint( $saved['object_id'] ?? 0 ) !== absint( $object_id )
			|| absint( $saved['product_id'] ?? 0 ) !== absint( $product_id )
			|| empty( $saved['variation_id'] )
		) {
			return null;
		}

		return array(
			'variation_id' => absint( $saved['variation_id'] ),
			'attributes'   => is_array( $saved['attributes'] ?? null ) ? $saved['attributes'] : array(),
		);
	}
}
