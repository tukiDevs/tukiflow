<?php
defined( 'ABSPATH' ) || exit;

/**
 * Product-level settings for TukiFlow Buy Now behavior.
 */
class TFDC_Product_Settings {

	/** @var self|null */
	private static $instance = null;

	const TAB_KEY                   = 'tfdc_product_settings';
	const META_DISABLE_BUY_NOW      = '_tfdc_disable_buy_now';
	const META_DISABLE_ADD_TO_CART  = '_tfdc_disable_add_to_cart';
	const META_DEFAULT_QUANTITY     = '_tfdc_default_quantity';
	const META_BUTTON_TEXT          = '_tfdc_button_text';
	const META_SKIP_CART            = '_tfdc_skip_cart';
	const NONCE_ACTION              = 'tfdc_save_product_settings';
	const NONCE_NAME                = 'tfdc_product_settings_nonce';

	/**
	 * Get the singleton instance.
	 *
	 * @return self
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		if ( is_admin() ) {
			add_filter( 'woocommerce_product_data_tabs', array( $this, 'register_product_tab' ), 15 );
			add_action( 'woocommerce_product_data_panels', array( $this, 'render_product_panel' ) );
			add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product_settings' ) );
			add_filter( 'post_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		}

		add_filter( 'woocommerce_quantity_input_args', array( $this, 'filter_quantity_input_args' ), 10, 2 );
	}

	/**
	 * Get normalized product settings.
	 *
	 * @param int $product_id Product ID.
	 * @return array
	 */
	public static function get_settings( $product_id ) {
		$product_id = self::resolve_product_meta_id( $product_id );

		return array(
			'disable_buy_now'     => 'yes' === get_post_meta( $product_id, self::META_DISABLE_BUY_NOW, true ),
			'disable_add_to_cart' => 'yes' === get_post_meta( $product_id, self::META_DISABLE_ADD_TO_CART, true ),
			'default_quantity'    => max( 1, absint( get_post_meta( $product_id, self::META_DEFAULT_QUANTITY, true ) ?: 1 ) ),
			'button_text'         => sanitize_text_field( (string) get_post_meta( $product_id, self::META_BUTTON_TEXT, true ) ),
			'skip_cart'           => self::sanitize_skip_cart( get_post_meta( $product_id, self::META_SKIP_CART, true ) ),
		);
	}

	/**
	 * Whether Add to cart sends shoppers straight to checkout for a product.
	 *
	 * The product's own choice wins; otherwise the store-wide
	 * "Add to cart goes straight to checkout" setting applies.
	 *
	 * @since 1.4.0
	 *
	 * @param int $product_id Product or variation ID.
	 * @return bool
	 */
	public static function is_skip_cart_enabled( $product_id ) {
		$choice = self::get_settings( $product_id )['skip_cart'];
		if ( '' !== $choice ) {
			return 'yes' === $choice;
		}

		$settings = TFDC_Admin::get_settings();

		return ! empty( $settings['skip_cart_enabled'] );
	}

	/**
	 * Normalize the per-product skip cart choice.
	 *
	 * @param mixed $value Stored or posted value.
	 * @return string `yes`, `no`, or an empty string to use the store setting.
	 */
	private static function sanitize_skip_cart( $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';

		return in_array( $value, array( 'yes', 'no' ), true ) ? $value : '';
	}

	/**
	 * Link that opens the Create landing page screen with a product chosen.
	 *
	 * @since 1.4.0
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public static function create_landing_page_url( $product_id ) {
		return TFDC_Admin::screen_url(
			'tukiflow-landing-pages',
			array(
				'action'     => 'new',
				'product_id' => absint( $product_id ),
			)
		);
	}

	/**
	 * Whether a product can start a landing page from the product screens.
	 *
	 * @since 1.4.0
	 *
	 * @param WC_Product|false|null $product Product.
	 * @return bool
	 */
	public static function can_create_landing_page( $product ) {
		return $product instanceof WC_Product
			&& 'publish' === $product->get_status()
			&& TFDC_Landing_Checkout::is_selectable_product( $product )
			&& $product->is_purchasable()
			&& $product->is_in_stock();
	}

	/**
	 * "Create landing page" in the Products list row actions.
	 *
	 * @since 1.4.0
	 *
	 * @param string[] $actions Row actions.
	 * @param WP_Post  $post    Post in the row.
	 * @return string[]
	 */
	public function add_row_action( $actions, $post ) {
		if ( ! $post instanceof WP_Post || 'product' !== $post->post_type || 'publish' !== $post->post_status || ! current_user_can( 'manage_options' ) ) {
			return $actions;
		}

		if ( ! self::can_create_landing_page( wc_get_product( $post->ID ) ) ) {
			return $actions;
		}

		$actions['tfdc_landing_page'] = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( self::create_landing_page_url( $post->ID ) ),
			/* translators: %s: product name. */
			esc_attr( sprintf( __( 'Create a landing page for “%s”', 'tukiflow-direct-checkout-woocommerce' ), get_the_title( $post ) ) ),
			esc_html__( 'Create landing page', 'tukiflow-direct-checkout-woocommerce' )
		);

		return $actions;
	}

	/**
	 * Whether Buy Now is disabled for a product.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public static function is_buy_now_disabled( $product_id ) {
		$settings = self::get_settings( $product_id );
		return ! empty( $settings['disable_buy_now'] );
	}

	/**
	 * Whether Add to cart is disabled on the single product page.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public static function is_single_add_to_cart_disabled( $product_id ) {
		$settings = self::get_settings( $product_id );
		return ! empty( $settings['disable_add_to_cart'] );
	}

	/**
	 * Get the default quantity for a product.
	 *
	 * @param int $product_id Product ID.
	 * @return int
	 */
	public static function get_default_quantity( $product_id ) {
		$settings = self::get_settings( $product_id );
		return absint( $settings['default_quantity'] );
	}

	/**
	 * Get the product-specific button text.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public static function get_button_text( $product_id ) {
		$settings = self::get_settings( $product_id );
		return $settings['button_text'];
	}

	/**
	 * Add the TukiFlow tab right after WooCommerce's General tab.
	 *
	 * @param array $tabs Existing tabs.
	 * @return array
	 */
	public function register_product_tab( $tabs ) {
		$new_tab = array(
			self::TAB_KEY => array(
				'label'    => __( 'TukiFlow', 'tukiflow-direct-checkout-woocommerce' ),
				'target'   => self::TAB_KEY . '_data',
				'class'    => array(),
				'priority' => 11,
			),
		);

		$ordered_tabs = array();

		foreach ( $tabs as $key => $tab ) {
			$ordered_tabs[ $key ] = $tab;

			if ( 'general' === $key ) {
				$ordered_tabs = array_merge( $ordered_tabs, $new_tab );
			}
		}

		if ( ! isset( $ordered_tabs[ self::TAB_KEY ] ) ) {
			$ordered_tabs = array_merge( $ordered_tabs, $new_tab );
		}

		return $ordered_tabs;
	}

	/**
	 * Render the product data panel fields.
	 */
	public function render_product_panel() {
		global $post;

		if ( ! $post instanceof WP_Post || 'product' !== $post->post_type ) {
			return;
		}

		$settings = self::get_settings( $post->ID );
		?>
		<div id="<?php echo esc_attr( self::TAB_KEY . '_data' ); ?>" class="panel woocommerce_options_panel hidden">
			<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME ); ?>
			<div class="options_group">
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'          => self::META_DISABLE_BUY_NOW,
						'label'       => __( 'Hide Buy Now', 'tukiflow-direct-checkout-woocommerce' ),
						'description' => __( 'Hide the TukiFlow Buy Now button for this product.', 'tukiflow-direct-checkout-woocommerce' ),
						'desc_tip'    => true,
						'value'       => $settings['disable_buy_now'] ? 'yes' : 'no',
						'cbvalue'     => 'yes',
					)
				);

				woocommerce_wp_checkbox(
					array(
						'id'          => self::META_DISABLE_ADD_TO_CART,
						'label'       => __( 'Hide Add to cart', 'tukiflow-direct-checkout-woocommerce' ),
						'description' => __( 'Hide WooCommerce\'s Add to cart button on the single product page for this product.', 'tukiflow-direct-checkout-woocommerce' ),
						'desc_tip'    => true,
						'value'       => $settings['disable_add_to_cart'] ? 'yes' : 'no',
						'cbvalue'     => 'yes',
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'                => self::META_DEFAULT_QUANTITY,
						'label'             => __( 'Default quantity', 'tukiflow-direct-checkout-woocommerce' ),
						'description'       => __( 'Used as the initial quantity on the product page and when Buy Now runs without a quantity field.', 'tukiflow-direct-checkout-woocommerce' ),
						'desc_tip'          => true,
						'type'              => 'number',
						'value'             => $settings['default_quantity'],
						'custom_attributes' => array(
							'min'  => '1',
							'step' => '1',
						),
					)
				);

				woocommerce_wp_select(
					array(
						'id'          => self::META_SKIP_CART,
						'label'       => __( 'Skip the cart', 'tukiflow-direct-checkout-woocommerce' ),
						'description' => __( 'Add to cart goes straight to checkout for this product. "Use the store setting" follows TukiFlow → Buy Now.', 'tukiflow-direct-checkout-woocommerce' ),
						'desc_tip'    => true,
						'value'       => $settings['skip_cart'],
						'options'     => array(
							''    => __( 'Use the store setting', 'tukiflow-direct-checkout-woocommerce' ),
							'yes' => __( 'On', 'tukiflow-direct-checkout-woocommerce' ),
							'no'  => __( 'Off', 'tukiflow-direct-checkout-woocommerce' ),
						),
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'          => self::META_BUTTON_TEXT,
						'label'       => __( 'Button text', 'tukiflow-direct-checkout-woocommerce' ),
						'description' => __( 'Overrides the global Buy Now text for this product only.', 'tukiflow-direct-checkout-woocommerce' ),
						'desc_tip'    => true,
						'value'       => $settings['button_text'],
					)
				);
				?>
			</div>
			<?php $this->render_landing_page_group( $post ); ?>
			<?php
			/**
			 * Fires at the end of the TukiFlow product data panel.
			 *
			 * Output a complete `options_group` block. Saving is up to the
			 * callback (for example on `woocommerce_process_product_meta`).
			 *
			 * @since 1.3.0
			 *
			 * @param WP_Post $post Product being edited.
			 */
			do_action( 'tfdc_product_options', $post );
			?>
		</div>
		<?php
	}

	/**
	 * "Create landing page" in the TukiFlow product panel.
	 *
	 * Opens the Create landing page screen with this product chosen.
	 *
	 * @since 1.4.0
	 *
	 * @param WP_Post $post Product being edited.
	 */
	private function render_landing_page_group( $post ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="options_group">
			<p class="form-field">
				<label><?php esc_html_e( 'Landing page', 'tukiflow-direct-checkout-woocommerce' ); ?></label>
				<?php if ( self::can_create_landing_page( wc_get_product( $post->ID ) ) ) : ?>
					<a class="button" href="<?php echo esc_url( self::create_landing_page_url( $post->ID ) ); ?>"><?php esc_html_e( 'Create landing page', 'tukiflow-direct-checkout-woocommerce' ); ?></a>
					<span class="description" style="display:block;clear:both;margin-top:6px;"><?php esc_html_e( 'Makes a draft page that sells this product with WooCommerce checkout under it.', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
				<?php else : ?>
					<span class="description"><?php esc_html_e( 'Publish this product, in stock and with a price, to create a landing page for it.', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Save product tab values.
	 *
	 * @param WC_Product $product Product object.
	 */
	public function save_product_settings( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		$product->update_meta_data(
			self::META_DISABLE_BUY_NOW,
			isset( $_POST[ self::META_DISABLE_BUY_NOW ] ) ? 'yes' : 'no'
		);

		$product->update_meta_data(
			self::META_DISABLE_ADD_TO_CART,
			isset( $_POST[ self::META_DISABLE_ADD_TO_CART ] ) ? 'yes' : 'no'
		);

		$default_quantity = isset( $_POST[ self::META_DEFAULT_QUANTITY ] ) ? absint( wp_unslash( $_POST[ self::META_DEFAULT_QUANTITY ] ) ) : 1;
		$product->update_meta_data( self::META_DEFAULT_QUANTITY, max( 1, $default_quantity ) );

		$skip_cart = self::sanitize_skip_cart( isset( $_POST[ self::META_SKIP_CART ] ) ? sanitize_key( wp_unslash( $_POST[ self::META_SKIP_CART ] ) ) : '' );
		if ( '' === $skip_cart ) {
			$product->delete_meta_data( self::META_SKIP_CART );
		} else {
			$product->update_meta_data( self::META_SKIP_CART, $skip_cart );
		}

		$button_text = isset( $_POST[ self::META_BUTTON_TEXT ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::META_BUTTON_TEXT ] ) ) : '';

		if ( '' === $button_text ) {
			$product->delete_meta_data( self::META_BUTTON_TEXT );
		} else {
			$product->update_meta_data( self::META_BUTTON_TEXT, $button_text );
		}
	}

	/**
	 * Apply product-level default quantity on single product pages.
	 *
	 * @param array      $args    Quantity args.
	 * @param WC_Product $product Product object.
	 * @return array
	 */
	public function filter_quantity_input_args( $args, $product ) {
		if ( is_admin() || ! is_product() || ! $product instanceof WC_Product ) {
			return $args;
		}

		$queried_product_id = absint( get_queried_object_id() );
		if ( ! $queried_product_id || self::resolve_product_meta_id( $product->get_id() ) !== self::resolve_product_meta_id( $queried_product_id ) ) {
			return $args;
		}

		$default_quantity = self::get_default_quantity( $product->get_id() );

		if ( $default_quantity > 1 ) {
			$args['input_value'] = $default_quantity;
		}

		return $args;
	}

	/**
	 * Resolve variation IDs to their parent product for shared settings.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return int
	 */
	private static function resolve_product_meta_id( $product_id ) {
		$product_id = absint( $product_id );

		if ( ! $product_id ) {
			return 0;
		}

		$product = wc_get_product( $product_id );
		if ( $product && $product->is_type( 'variation' ) ) {
			return absint( $product->get_parent_id() ) ?: $product_id;
		}

		return $product_id;
	}
}
