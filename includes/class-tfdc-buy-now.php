<?php
defined( 'ABSPATH' ) || exit;

/**
 * Injects Buy Now buttons on product pages and the shop loop.
 *
 * Handles:
 * - Single product page button (after/before Add to cart)
 * - Shop/archive loop button
 * - AJAX add-to-cart + redirect handler
 * - Optional WooCommerce Add to cart button hiding
 */
class TFDC_Buy_Now {

	/** @var self|null */
	private static $instance = null;

	/** @var bool Whether frontend assets have been enqueued this request. */
	private $assets_enqueued = false;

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
	 * Constructor — registers hooks.
	 */
	private function __construct() {
		$settings = TFDC_Admin::get_settings();

		// Single product page.
		if ( ! empty( $settings['buy_now_enabled'] ) ) {
			$position = $settings['buy_now_position'];
			if ( 'before_cart' === $position ) {
				add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'render_button' ) );
			} else {
				// Default: after_cart.
				add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'render_button' ) );
			}
		}

		// Shop/archive loop.
		if ( ! empty( $settings['buy_now_on_loop'] ) ) {
			add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'filter_loop_add_to_cart_link' ), 10, 3 );
			add_action( 'wp_footer', array( $this, 'print_late_styles' ), 99 );
		}

		if ( ! empty( $settings['buy_now_enabled'] ) || ! empty( $settings['buy_now_on_loop'] ) ) {
			// Cache-safe WooCommerce AJAX handler.
			add_action( 'wc_ajax_tfdc_add_and_redirect', array( $this, 'ajax_add_and_redirect' ) );

			// Enqueue frontend assets only where Buy Now can appear.
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		}

		add_filter( 'body_class', array( $this, 'filter_body_classes' ) );
	}

	/**
	 * Render Buy Now button on single product pages.
	 */
	public function render_button() {
		global $product;
		if ( ! $product || ! $this->can_render_button( $product ) ) {
			return;
		}
		echo wp_kses_post( $this->button_html( $product, 'single' ) );
	}

	/**
	 * Add Buy Now buttons wherever WooCommerce prints loop Add to cart links.
	 *
	 * @param string     $html    Existing Add to cart HTML.
	 * @param WC_Product $product Product instance.
	 * @param array      $_args   WooCommerce loop button args.
	 * @return string
	 */
	public function filter_loop_add_to_cart_link( $html, $product, $_args = array() ) {
		if ( ! $this->can_render_button( $product ) || ( ! $product->is_type( 'simple' ) && ! $product->is_type( 'variable' ) ) ) {
			return $html;
		}

		// Covers product grids rendered outside the standard WooCommerce archives.
		$this->enqueue_assets();

		$settings   = TFDC_Admin::get_settings();
		$block_look = $this->get_block_button_look( $html );
		$button     = $this->button_html( $product, 'loop', $block_look );

		if ( ! empty( $settings['hide_add_to_cart'] ) ) {
			return $button;
		}

		// The Product Button block wraps Add to cart in its own box. Put Buy Now
		// inside it so both buttons can share a row.
		$wrapper_end = strrpos( $html, '</div>' );
		if ( $block_look && false !== $wrapper_end ) {
			return substr_replace( $html, $button, $wrapper_end, 0 );
		}

		return $html . $button;
	}

	/**
	 * The look of the Add to cart button in a Product Button block.
	 *
	 * The block styles its button as a block button (padding, font size and
	 * colors from the block), not with WooCommerce's classic `button` class.
	 * Buy Now copies those classes and the inline style, so both buttons match.
	 *
	 * @param string $html Loop Add to cart HTML.
	 * @return array{classes:string[],style:string}|null Null outside the block.
	 */
	private function get_block_button_look( $html ) {
		if ( ! preg_match( '/<(?:button|a)\b[^>]*\bclass="([^"]*\bwc-block-components-product-button__button\b[^"]*)"[^>]*>/', $html, $tag ) ) {
			return null;
		}

		$classes = array_values( preg_grep( '/^(wp-block-button__link|wp-element-button|has-[a-z0-9-]+|is-style-[a-z0-9-]+)$/', preg_split( '/\s+/', $tag[1] ) ) );
		$style   = preg_match( '/\bstyle="([^"]*)"/', $tag[0], $match ) ? html_entity_decode( $match[1], ENT_QUOTES, get_bloginfo( 'charset' ) ) : '';

		return array(
			'classes' => $classes,
			'style'   => $style,
		);
	}

	/**
	 * Whether the Buy Now button should render for a product.
	 *
	 * @param WC_Product $product Product instance.
	 * @return bool
	 */
	private function can_render_button( $product ) {
		return $product instanceof WC_Product
			&& $product->is_purchasable()
			&& $product->is_in_stock()
			&& ! TFDC_Product_Settings::is_buy_now_disabled( $product->get_id() );
	}

	/**
	 * Build the Buy Now button HTML.
	 *
	 * @param WC_Product $product    WooCommerce product.
	 * @param string     $context    'single' or 'loop'.
	 * @param array|null $block_look Classes and style copied from a Product Button block, if any.
	 * @return string
	 */
	private function button_html( $product, $context = 'single', $block_look = null ) {
		$product_id       = $product->get_id();
		$settings         = TFDC_Admin::get_settings();
		$product_text     = TFDC_Product_Settings::get_button_text( $product_id );
		$default_quantity = TFDC_Product_Settings::get_default_quantity( $product_id );
		$text             = '' !== $product_text ? $product_text : ( ! empty( $settings['buy_now_text'] ) ? $settings['buy_now_text'] : __( 'Buy Now', 'tukiflow-direct-checkout-woocommerce' ) );
		$product_name     = $product->get_name();
		$price_html       = $product->get_price_html();

		if ( $product->is_type( 'variable' ) ) {
			$minimum_price = $product->get_variation_price( 'min', true );
			$maximum_price = $product->get_variation_price( 'max', true );
			$price_html    = wc_price( $minimum_price );

			if ( $maximum_price > $minimum_price ) {
				$price_html .= ' - ' . wc_price( $maximum_price );
			}
		} elseif ( '' !== $product->get_price() ) {
			$price_html = wc_price( wc_get_price_to_display( $product ) );
		}

		$product_price    = html_entity_decode( wp_strip_all_tags( $price_html ), ENT_QUOTES, get_bloginfo( 'charset' ) );
		$product_price    = trim( preg_replace( '/\s+/u', ' ', $product_price ) );
		$product_url      = '';

		if ( 'loop' === $context && $product->is_type( 'variable' ) ) {
			$product_url = add_query_arg( 'tfdc_buy_now', '1', get_permalink( $product_id ) );
		}

		/**
		 * Filter the CSS classes applied to the Buy Now button.
		 *
		 * Defaults mirror WooCommerce's single-product Add to cart button so the
		 * button inherits the active theme's button styles automatically.
		 *
		 * Example — add a Divi-compatible class:
		 *   add_filter( 'tfdc_buy_now_button_classes', function( $classes ) {
		 *       $classes[] = 'et_pb_button';
		 *       return $classes;
		 *   } );
		 *
		 * @param string[] $classes CSS class list.
		 * @param int      $product_id Product ID.
		 */
		$default_classes = array( 'tfdc-buy-now-btn', 'button', 'alt' );

		// Block themes style buttons through theme.json with this class, as on
		// WooCommerce's own Add to cart button.
		$element_class = function_exists( 'wc_wp_theme_get_element_class_name' ) ? wc_wp_theme_get_element_class_name( 'button' ) : '';
		if ( $element_class ) {
			$default_classes[] = $element_class;
		}

		$classes = apply_filters(
			'tfdc_buy_now_button_classes',
			$default_classes,
			absint( $product_id )
		);

		// Product form or product card, so each gets its own design wherever it appears.
		$classes[] = 'tfdc-buy-now-btn--' . ( 'loop' === $context ? 'loop' : 'single' );

		if ( $product_url ) {
			$classes[] = 'tfdc-buy-now-select-options';
		}

		// Inside a Product Button block, look like the block's button instead of
		// WooCommerce's classic one, whose theme styles add their own padding and margin.
		$style = '';
		if ( $block_look ) {
			$classes = array_merge( array_diff( $classes, array( 'button', 'alt' ) ), $block_look['classes'] );
			$style   = $block_look['style'];
		}

		return sprintf(
			'<a href="%s" class="%s"%s data-product-id="%d" data-default-quantity="%d" data-product-url="%s" data-product-name="%s" data-product-price="%s">%s</a>',
			esc_url( $product_url ? $product_url : '#' ),
			esc_attr( implode( ' ', array_unique( array_map( 'sanitize_html_class', $classes ) ) ) ),
			'' !== $style ? ' style="' . esc_attr( $style ) . '"' : '',
			absint( $product_id ),
			absint( $default_quantity ),
			esc_url( $product_url ),
			esc_attr( $product_name ),
			esc_attr( $product_price ),
			esc_html( $text )
		);
	}

	/**
	 * AJAX handler: add product to cart and return a redirect URL.
	 */
	public function ajax_add_and_redirect() {
		// Public WooCommerce-style cart action; nonce-free so cached product pages remain usable.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$request_data = wc_clean( wp_unslash( $_POST ) );
		$product_id   = isset( $request_data['product_id'] ) && is_scalar( $request_data['product_id'] ) ? absint( $request_data['product_id'] ) : 0;
		$quantity     = isset( $request_data['quantity'] ) && is_scalar( $request_data['quantity'] ) ? sanitize_text_field( (string) $request_data['quantity'] ) : '1';
		$qty          = max( 1, wc_stock_amount( $quantity ) );
		$variation_id = isset( $request_data['variation_id'] ) && is_scalar( $request_data['variation_id'] ) ? absint( $request_data['variation_id'] ) : 0;

		if ( ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product.', 'tukiflow-direct-checkout-woocommerce' ) ) );
		}

		if ( TFDC_Product_Settings::is_buy_now_disabled( $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Buy Now is disabled for this product.', 'tukiflow-direct-checkout-woocommerce' ) ) );
		}

		// Collect variation attributes when a variation is selected.
		$attributes = array();
		if ( $variation_id ) {
			foreach ( $request_data as $key => $value ) {
				if ( 0 === strpos( (string) $key, 'attribute_' ) && is_scalar( $value ) ) {
					$attributes[ sanitize_title( $key ) ] = sanitize_text_field( (string) $value );
				}
			}
		}

		$settings = TFDC_Admin::get_settings();

		$added = TFDC_Cart_Service::add_product( $product_id, $qty, $variation_id, $attributes, ! empty( $settings['buy_now_clear_cart'] ) );
		if ( is_wp_error( $added ) ) {
			wp_send_json_error( array( 'message' => $added->get_error_message() ), 422 );
		}

		/**
		 * Fires after Buy Now adds a product to the cart.
		 *
		 * @since 1.3.0
		 *
		 * @param int    $product_id    Product ID sent by the button.
		 * @param int    $quantity      Quantity added.
		 * @param int    $variation_id  Variation ID, or 0.
		 * @param string $cart_item_key Cart item key.
		 */
		do_action( 'tfdc_buy_now_added', $product_id, $qty, $variation_id, $added );

		/**
		 * Filters where Buy Now sends the shopper after adding the product.
		 *
		 * @since 1.3.0
		 *
		 * @param string $redirect     Checkout URL.
		 * @param int    $product_id   Product ID sent by the button.
		 * @param int    $quantity     Quantity added.
		 * @param int    $variation_id Variation ID, or 0.
		 */
		$redirect = apply_filters( 'tfdc_buy_now_redirect', wc_get_checkout_url(), $product_id, $qty, $variation_id );
		$redirect = wp_validate_redirect( esc_url_raw( (string) $redirect ), wc_get_checkout_url() );

		wp_send_json_success( array( 'redirect' => $redirect ) );
	}

	/**
	 * Enqueue Buy Now assets only where a button may be rendered.
	 */
	public function enqueue_scripts() {
		if ( ! $this->should_enqueue_assets() ) {
			return;
		}

		$this->enqueue_assets();
	}

	/**
	 * Enqueue the frontend script and generated button styles.
	 */
	private function enqueue_assets() {
		if ( $this->assets_enqueued ) {
			return;
		}

		$this->assets_enqueued = true;
		$settings              = TFDC_Admin::get_settings();

		wp_enqueue_script( 'tfdc-buy-now', TFDC_URL . 'assets/frontend/buy-now.js', array(), TFDC_VER, true );
		wp_localize_script(
			'tfdc-buy-now',
			'tfdcBuyNow',
			array(
				'ajaxUrl'          => WC_AJAX::get_endpoint( 'tfdc_add_and_redirect' ),
				'genericError'     => __( 'Unable to add this product to the cart.', 'tukiflow-direct-checkout-woocommerce' ),
				'variationRequired' => __( 'Please choose product options before buying now.', 'tukiflow-direct-checkout-woocommerce' ),
				'stickyMode'       => $settings['sticky_buy_now'],
				'matchTheme'       => 'custom' !== $settings['button_style'],
				'stickyBreakpoint' => 782,
				/**
				 * Filters the fixed bottom bars the sticky Buy Now bar sits above, such as a theme's phone footer bar.
				 *
				 * @since 1.3.0
				 *
				 * @param string[] $selectors CSS selectors.
				 */
				'stickyAvoid'      => array_values( (array) apply_filters( 'tfdc_sticky_buy_now_avoid', array( '.storefront-handheld-footer-bar' ) ) ),
			)
		);

		// Inline CSS from Button Style settings.
		$css = $this->build_button_css( $settings );
		if ( $css ) {
			wp_register_style( 'tfdc-buy-now', false, array(), TFDC_VER );
			wp_enqueue_style( 'tfdc-buy-now' );
			wp_add_inline_style( 'tfdc-buy-now', $css );
		}
	}

	/**
	 * Print styles enqueued by a product grid after wp_head has already run.
	 */
	public function print_late_styles() {
		if ( wp_style_is( 'tfdc-buy-now', 'enqueued' ) && ! wp_style_is( 'tfdc-buy-now', 'done' ) ) {
			wp_print_styles( 'tfdc-buy-now' );
		}
	}

	/**
	 * Whether frontend assets are needed for the current request.
	 *
	 * @return bool
	 */
	private function should_enqueue_assets() {
		$settings = TFDC_Admin::get_settings();

		if ( is_product() && ! empty( $settings['buy_now_enabled'] ) ) {
			return true;
		}

		if ( ! empty( $settings['buy_now_on_loop'] ) && ( is_shop() || is_product_category() || is_product_tag() || is_product_taxonomy() ) ) {
			return true;
		}

		if ( empty( $settings['buy_now_on_loop'] ) || ! is_singular() ) {
			return false;
		}

		$post = get_post();
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		$shortcodes = array( 'products', 'product', 'product_page', 'product_category', 'product_categories', 'sale_products', 'best_selling_products', 'top_rated_products', 'recent_products', 'featured_products' );
		foreach ( $shortcodes as $shortcode ) {
			if ( has_shortcode( $post->post_content, $shortcode ) ) {
				return true;
			}
		}

		return has_block( 'woocommerce/all-products', $post ) || has_block( 'woocommerce/product-collection', $post ) || has_block( 'woocommerce/handpicked-products', $post );
	}

	/**
	 * Scope native Add to cart hiding to products with a usable Buy Now button.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public function filter_body_classes( $classes ) {
		if ( ! is_product() ) {
			return $classes;
		}

		$product_id = absint( get_queried_object_id() );
		$product    = $product_id ? wc_get_product( $product_id ) : null;
		$settings   = TFDC_Admin::get_settings();
		$hide_cart  = ! empty( $settings['hide_add_to_cart'] ) || ( $product && TFDC_Product_Settings::is_single_add_to_cart_disabled( $product->get_id() ) );

		if ( ! empty( $settings['buy_now_enabled'] ) && $hide_cart && $this->can_render_button( $product ) ) {
			$classes[] = 'tfdc-hide-native-add-to-cart';
		}

		return array_values( array_unique( $classes ) );
	}

	/**
	 * Buy Now stylesheet for the current settings.
	 *
	 * Also renders the Customizer preview after a style change.
	 *
	 * @return string CSS string.
	 */
	public function get_button_css() {
		return $this->build_button_css( TFDC_Admin::get_settings() );
	}

	/**
	 * Build CSS for both button contexts from saved settings.
	 *
	 * @param array $settings Plugin settings.
	 * @return string CSS string (may be empty).
	 */
	private function build_button_css( $settings ) {
		$css  = '.tfdc-hide-native-add-to-cart .single_add_to_cart_button:not(.tfdc-buy-now-btn){display:none!important}' . "\n";
		$css .= '.tfdc-buy-now-error{margin:.5rem 0 0;color:#b32d2e;font-size:.875em;line-height:1.4}' . "\n";

		// Space Buy Now from Add to cart. An empty gap uses the default, unless the
		// store was updated from a version without it.
		$single_gap = $this->gap_value( $settings, 'single' );
		$loop_gap   = $this->gap_value( $settings, 'loop' );

		// The gap is a trailing margin on the button before Buy Now, so nothing is
		// left over when a narrow card or form wraps Buy Now onto its own line.

		// Shop cards: Buy Now is printed right after the Add to cart button. The
		// longer selector outranks theme resets such as Astra's
		// `.woocommerce ul.products li.product.desktop-align-left .button{margin-left:0;margin-right:0}`.
		if ( $loop_gap ) {
			$css .= '.button:not(.tfdc-buy-now-btn):has(+.tfdc-buy-now-btn--loop),.woocommerce ul.products li.product .button:not(.tfdc-buy-now-btn):has(+.tfdc-buy-now-btn--loop){margin-inline-end:' . $loop_gap . '}' . "\n";
		}

		// Product Button block (block themes): its box stacks children in a column.
		// Lay Add to cart and Buy Now out in a row and keep "View cart" on its own line.
		$block_button = '.wp-block-button.wc-block-components-product-button:has(>.tfdc-buy-now-btn--loop)';
		$css         .= $block_button . '{flex-direction:row;flex-wrap:wrap' . ( $loop_gap ? ';column-gap:' . $loop_gap : '' ) . '}' . "\n";
		$css         .= $block_button . '.align-left{justify-content:flex-start}' . $block_button . '.align-right{justify-content:flex-end}' . "\n";
		$css         .= $block_button . '>span{order:1;flex-basis:100%;text-align:center}' . "\n";

		// Product form: like WooCommerce does for its own Add to cart, drop the top
		// margin some themes give `.woocommerce a.button` (Twenty Twenty-Three adds
		// 1rem), so Buy Now lines up with Add to cart instead of sitting lower.
		$css .= '.woocommerce div.product form.cart .tfdc-buy-now-btn{margin-top:0;margin-bottom:0;vertical-align:middle}' . "\n";

		// Product form: the gap goes between Buy Now and its neighbour.
		if ( $single_gap && 'before_cart' === $settings['buy_now_position'] ) {
			$css .= '.woocommerce div.product form.cart .tfdc-buy-now-btn{margin-inline-end:' . $single_gap . '}' . "\n";
		} elseif ( $single_gap ) {
			$css .= 'body:not(.tfdc-hide-native-add-to-cart) .woocommerce div.product form.cart .single_add_to_cart_button:not(.tfdc-buy-now-btn):has(+.tfdc-buy-now-btn),body:not(.tfdc-hide-native-add-to-cart).woocommerce div.product form.cart .single_add_to_cart_button:not(.tfdc-buy-now-btn):has(+.tfdc-buy-now-btn){margin-inline-end:' . $single_gap . '}' . "\n";
		}

		// Block themes: the Add to cart form block lays the form out as a grid and
		// gives every element except the quantity and Add to cart its own full-width
		// row. Lay the quantity and the two buttons out in a wrapping row instead:
		// they share a line while they fit, and Buy Now moves to its own line in a
		// narrow column rather than squeezing the buttons. Other elements, such as
		// add-on fields, keep a full row as in WooCommerce's grid. Variable product
		// forms keep that grid for the options table; only their button row wraps.
		$block_form = '.wp-block-woocommerce-add-to-cart-form :is(form.cart:not(.variations_form),.variations_button)';
		$css       .= $block_form . '{display:flex;flex-wrap:wrap;align-items:stretch;row-gap:.5em}' . "\n";
		$css       .= $block_form . '>:not(.quantity):not(.single_add_to_cart_button):not(.tfdc-buy-now-btn){flex-basis:100%}' . "\n";

		if ( 'custom' === $settings['button_style'] ) {
			$loop_settings = $settings;
			if ( ! empty( $settings['loop_same_style'] ) ) {
				foreach ( $settings as $key => $value ) {
					if ( 0 === strpos( $key, 'btn_single_' ) ) {
						$loop_settings[ 'btn_loop_' . substr( $key, strlen( 'btn_single_' ) ) ] = $value;
					}
				}
			}

			// Product cards inside a product page (related products, upsells) use the
			// shop design, so the product page selector skips them.
			$css .= $this->build_context_css( $settings, 'single', '.woocommerce div.product .tfdc-buy-now-btn:not(.tfdc-buy-now-btn--loop),body.single-product .tfdc-sticky-buy-now button.tfdc-sticky-buy-now__button' );
			$css .= $this->build_context_css( $loop_settings, 'loop', 'body:not(.single-product) .tfdc-buy-now-btn,body .tfdc-buy-now-btn.tfdc-buy-now-btn--loop' );
		} else {
			// Theme style: keep the theme's button look, only stop flex layouts from stretching it.
			$css .= '.woocommerce div.product .tfdc-buy-now-btn:not(.tfdc-buy-now-btn--loop){text-decoration:none;flex:0 0 auto}' . "\n";
		}

		if ( 'disabled' !== $settings['sticky_buy_now'] ) {
			$css .= $this->build_sticky_css();
		}

		return $css;
	}

	/**
	 * CSS length for the space between Buy Now and Add to cart.
	 *
	 * @param array  $settings Plugin settings.
	 * @param string $ctx      'single' or 'loop'.
	 * @return string Length, or an empty string to leave spacing to the theme.
	 */
	private function gap_value( $settings, $ctx ) {
		$gap = $settings[ "btn_{$ctx}_gap" ];
		if ( '' !== $gap ) {
			return absint( $gap ) . 'px';
		}
		return empty( $settings['default_gap'] ) ? '' : '.5em';
	}

	/**
	 * Build the fixed sticky Buy Now bar styles.
	 *
	 * CSS custom properties let themes make small compatibility adjustments
	 * without requiring another settings surface.
	 *
	 * @return string CSS string.
	 */
	private function build_sticky_css() {
		return '.tfdc-sticky-buy-now{box-sizing:border-box;position:fixed;z-index:999;right:auto;bottom:calc(var(--tfdc-sticky-buy-now-offset,0px) + var(--tfdc-sticky-buy-now-avoid,0px) + 24px);left:50%;width:min(calc(100% - 48px),var(--tfdc-sticky-buy-now-max-width,1200px));padding:14px;border:1px solid var(--tfdc-sticky-buy-now-border,rgba(15,23,42,.1));border-radius:18px;background:var(--tfdc-sticky-buy-now-background,rgba(255,255,255,.94));-webkit-backdrop-filter:blur(18px) saturate(140%);backdrop-filter:blur(18px) saturate(140%);box-shadow:0 22px 50px rgba(15,23,42,.18),0 3px 12px rgba(15,23,42,.08),inset 0 1px 0 rgba(255,255,255,.7);opacity:0;visibility:hidden;transform:translate(-50%,calc(100% + 48px));transition:opacity .22s ease,transform .22s cubic-bezier(.16,1,.3,1),visibility 0s linear .22s;pointer-events:none}' . "\n"
			. '.tfdc-sticky-buy-now.is-visible{opacity:1;visibility:visible;transform:translate(-50%,0);transition-delay:0s}' . "\n"
			. '.tfdc-sticky-buy-now__inner{box-sizing:border-box;display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:20px;width:100%;pointer-events:auto}' . "\n"
			. '.tfdc-sticky-buy-now__details{display:flex;min-width:0;flex-direction:column;gap:3px;padding-left:4px}' . "\n"
			. '.tfdc-sticky-buy-now__name{overflow:hidden;color:var(--tfdc-sticky-buy-now-text,#1f2937);font-size:15px;font-weight:650;line-height:1.25;text-overflow:ellipsis;white-space:nowrap}' . "\n"
			. '.tfdc-sticky-buy-now__price{color:var(--tfdc-sticky-buy-now-muted,#667085);font-size:13px;font-weight:600;line-height:1.25;white-space:nowrap}' . "\n"
			. '.tfdc-sticky-buy-now__button{box-sizing:border-box;display:block!important;width:auto!important;min-width:220px;max-width:none!important;min-height:46px;margin:0!important;text-align:center;white-space:nowrap;transition:filter .16s ease,transform .16s ease}' . "\n"
			. '.tfdc-sticky-buy-now__button:active{transform:scale(.985)}' . "\n"
			. '.tfdc-sticky-buy-now__button:focus-visible{outline:2px solid var(--tfdc-sticky-buy-now-focus,#1f2937);outline-offset:3px}' . "\n"
			. '.tfdc-sticky-buy-now__spacer{height:0}' . "\n"
			. '.tfdc-sticky-buy-now__spacer.is-visible{height:var(--tfdc-sticky-buy-now-height,0px)}' . "\n"
			. '.tfdc-sticky-buy-now .tfdc-buy-now-error{grid-column:1/-1;width:100%;margin:0}' . "\n"
			. '@media (max-width:782px){.tfdc-sticky-buy-now{bottom:calc(var(--tfdc-sticky-buy-now-offset,0px) + var(--tfdc-sticky-buy-now-avoid,0px) + 12px + env(safe-area-inset-bottom));width:calc(100% - 24px);padding:12px;border-radius:16px}.tfdc-sticky-buy-now__inner{grid-template-columns:minmax(0,1fr);gap:10px}.tfdc-sticky-buy-now__details{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:baseline;gap:12px;padding:0 2px}.tfdc-sticky-buy-now__button{width:100%!important;min-width:0}}' . "\n"
			. '@media (prefers-reduced-transparency:reduce){.tfdc-sticky-buy-now{background:var(--tfdc-sticky-buy-now-background-solid,#fff);-webkit-backdrop-filter:none;backdrop-filter:none}}' . "\n"
			. '@media (prefers-reduced-motion:reduce){.tfdc-sticky-buy-now,.tfdc-sticky-buy-now__spacer{transition:none}}' . "\n";
	}

	/**
	 * Build CSS rules for one button context.
	 *
	 * Only outputs declarations for properties that are explicitly set —
	 * empty values are skipped so the theme styles remain in effect.
	 *
	 * @param array  $settings Plugin settings.
	 * @param string $ctx      'single' or 'loop'.
	 * @param string $selector CSS selector for this context.
	 * @return string CSS string (may be empty).
	 */
	private function build_context_css( $settings, $ctx, $selector ) {
		$p     = "btn_{$ctx}_";
		$rules = array();
		$hover = array();

		$rules[] = 'text-decoration:none';
		$hover[] = 'text-decoration:none';

		if ( ! empty( $settings["{$p}bg"] ) ) {
			$rules[] = 'background-color:' . $settings["{$p}bg"];
		}
		if ( ! empty( $settings["{$p}bg_hover"] ) ) {
			$hover[] = 'background-color:' . $settings["{$p}bg_hover"];
		}
		if ( ! empty( $settings["{$p}color"] ) ) {
			$rules[] = 'color:' . $settings["{$p}color"];
		}
		if ( ! empty( $settings["{$p}color_hover"] ) ) {
			$hover[] = 'color:' . $settings["{$p}color_hover"];
		}
		if ( ! empty( $settings["{$p}border_color"] ) ) {
			$rules[] = 'border-color:' . $settings["{$p}border_color"];
		}
		if ( ! empty( $settings["{$p}border_color_hover"] ) ) {
			$hover[] = 'border-color:' . $settings["{$p}border_color_hover"];
		}
		if ( '' !== $settings["{$p}border_width"] ) {
			$rules[] = 'border-width:' . absint( $settings["{$p}border_width"] ) . 'px;border-style:solid';
		}
		foreach ( array( 'top_left', 'top_right', 'bottom_right', 'bottom_left' ) as $corner ) {
			if ( '' !== $settings["{$p}radius_{$corner}"] ) {
				$rules[] = 'border-' . str_replace( '_', '-', $corner ) . '-radius:' . absint( $settings["{$p}radius_{$corner}"] ) . 'px';
			}
		}
		if ( '' !== $settings["{$p}font_size"] ) {
			$rules[] = 'font-size:' . absint( $settings["{$p}font_size"] ) . 'px';
		}
		if ( ! empty( $settings["{$p}font_weight"] ) ) {
			$rules[] = 'font-weight:' . $settings["{$p}font_weight"];
		}
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			if ( '' !== $settings["{$p}padding_{$side}"] ) {
				$rules[] = "padding-{$side}:" . absint( $settings["{$p}padding_{$side}"] ) . 'px';
			}
		}

		// For the single product context, always prevent flex-child stretching
		// (e.g. WoodMart's `form.cart > * { flex: 1 1 100% }`). Full-width
		// overrides this intentionally; other themes are unaffected.
		if ( 'single' === $ctx ) {
			$rules[] = 'flex:0 0 auto';
		}

		$width = $settings["{$p}width"];
		if ( 'full' === $width ) {
			$rules[] = 'width:100%;display:block;flex:1 1 100%';
		} elseif ( 'auto' === $width ) {
			$rules[] = 'width:auto;display:inline-block';
		} elseif ( 'fit-content' === $width ) {
			$rules[] = 'width:fit-content;display:inline-block';
		} elseif ( 'custom' === $width && ! empty( $settings["{$p}width_custom"] ) ) {
			$rules[] = 'width:' . $settings["{$p}width_custom"];
		}

		$css = '';
		if ( $rules ) {
			$css .= "{$selector}{" . implode( ';', $rules ) . "}\n";
		}
		if ( $hover ) {
			// Add :hover to every selector in the list, not only the last one.
			$hover_selector = implode( ',', array_map( static function ( $part ) {
				return trim( $part ) . ':hover';
			}, explode( ',', $selector ) ) );
			$css           .= "{$hover_selector}{" . implode( ';', $hover ) . "}\n";
		}

		return $css;
	}
}
