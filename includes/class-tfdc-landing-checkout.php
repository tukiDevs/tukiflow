<?php
defined( 'ABSPATH' ) || exit;

/**
 * Native WooCommerce checkout landing pages powered by page meta.
 */
class TFDC_Landing_Checkout {

	const META_ENABLED               = '_tfdc_enabled';
	const META_PRODUCT_ID            = '_tfdc_product_id';
	const META_QUANTITY              = '_tfdc_quantity';
	const META_VARIATION_ID          = '_tfdc_variation_id';
	const META_COUPON_ID             = '_tfdc_coupon_id';
	const META_NEW_PAGE_NOTICE       = '_tfdc_new_page_notice';
	const NONCE_ACTION               = 'tfdc_landing_checkout_meta';
	const NONCE_NAME                 = 'tfdc_landing_checkout_nonce';
	const COUPON_SEARCH_NONCE_ACTION = 'tfdc-search-coupons';
	const VARIATIONS_NONCE_ACTION    = 'tfdc-landing-variations';
	const SETTINGS_NONCE_ACTION      = 'tfdc-landing-settings';
	const SETTINGS_LOADED_FIELD      = 'tfdc_settings_loaded';
	const OPTION_PAGE_IDS            = 'tfdc_landing_checkout_page_ids'; // Index from 1.3.0 and earlier; only the upgrade step reads it.
	const SESSION_PAGE_ID            = 'tfdc_landing_coupon_page_id';
	const SESSION_COUPON_CODE        = 'tfdc_landing_coupon_code';
	const SESSION_FAILURE_NOTIFIED   = 'tfdc_landing_coupon_failure_notified';
	const PAGE_FIELD                 = 'tfdc_landing_page';
	const LISTED_STATUSES            = array( 'publish', 'draft', 'pending', 'private', 'future' );

	/** @var self|null */
	private static $instance = null;

	/** @var bool */
	private $is_landing_checkout = false;

	/** @var int */
	private $landing_page_id = 0;

	/** @var WP_Error|null */
	private $preparation_error = null;

	/** @var bool */
	private $syncing_coupon = false;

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
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_page', array( $this, 'save_page_meta' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_tfdc_landing_variations', array( $this, 'ajax_get_variations' ) );
		add_action( 'wp_ajax_tfdc_landing_product_summary', array( $this, 'ajax_product_summary' ) );
		add_action( 'wp_ajax_tfdc_landing_settings', array( $this, 'ajax_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_assets' ), 30 );
		add_action( 'admin_print_footer_scripts', array( $this, 'print_deferred_assets' ), 100 );
		add_action( 'wp', array( $this, 'maybe_prepare_landing_checkout' ), 5 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'sync_landing_coupon' ), 5 );
		add_action( 'woocommerce_checkout_before_customer_details', array( $this, 'print_page_field' ) );
		add_filter( 'woocommerce_is_checkout', array( $this, 'filter_is_checkout' ) );
	}

	/**
	 * Whether the current request is a TukiFlow native checkout landing page.
	 *
	 * @return bool
	 */
	public function is_landing_checkout() {
		return $this->is_landing_checkout;
	}

	/**
	 * Get the landing page prepared on the current request.
	 *
	 * @return int Page ID, or 0 outside a landing checkout request.
	 */
	public function get_landing_page_id() {
		return $this->landing_page_id;
	}

	/**
	 * Register the page editor metabox.
	 */
	public function add_meta_box() {
		add_meta_box(
			'tfdc-landing-checkout',
			__( 'TukiFlow Checkout', 'tukiflow-direct-checkout-woocommerce' ),
			array( $this, 'render_meta_box' ),
			'page',
			/**
			 * Filters the page editor context of the TukiFlow Checkout metabox.
			 *
			 * @since 1.3.0
			 *
			 * Since 1.4.0 the default is 'normal': a full-width panel under
			 * the page content.
			 *
			 * @param string $context Metabox context: 'side', 'normal', or 'advanced'.
			 */
			apply_filters( 'tfdc_landing_meta_box_context', 'normal' ),
			'default'
		);
	}

	/**
	 * Enqueue WooCommerce's enhanced product select on page edit screens.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'page' !== $screen->post_type ) {
			return;
		}

		// Shown once, the first time a page made in the TukiFlow admin opens.
		$post_id      = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$new_page_tip = '';
		if ( $post_id && 'yes' === get_post_meta( $post_id, self::META_NEW_PAGE_NOTICE, true ) && current_user_can( 'edit_page', $post_id ) ) {
			delete_post_meta( $post_id, self::META_NEW_PAGE_NOTICE );
			$new_page_tip = __( 'Your landing page is ready. TukiFlow added the product photo and description above the checkout. Add your own pitch, such as benefits, reviews or a guarantee, then publish.', 'tukiflow-direct-checkout-woocommerce' );
		}

		wp_enqueue_style(
			'tfdc-landing-checkout-admin',
			TFDC_URL . 'assets/landing-checkout-admin.css',
			array(),
			TFDC_VER
		);
		wp_enqueue_script(
			'tfdc-landing-checkout-admin',
			TFDC_URL . 'assets/landing-checkout-admin.js',
			array( 'jquery' ),
			TFDC_VER,
			true
		);
		wp_localize_script(
			'tfdc-landing-checkout-admin',
			'tfdcLandingCouponData',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'action'          => 'tfdc_search_coupons',
				'nonce'           => wp_create_nonce( self::COUPON_SEARCH_NONCE_ACTION ),
				'placeholder'     => __( 'Search for a coupon...', 'tukiflow-direct-checkout-woocommerce' ),
				'error'           => __( 'Coupons could not be loaded.', 'tukiflow-direct-checkout-woocommerce' ),
				'noResults'       => __( 'No coupons found.', 'tukiflow-direct-checkout-woocommerce' ),
				'searching'       => __( 'Searching coupons...', 'tukiflow-direct-checkout-woocommerce' ),
				'checkoutAdded'   => __( 'Checkout block added at the end of the page. Move it to where checkout should appear.', 'tukiflow-direct-checkout-woocommerce' ),
				'newPageTip'      => $new_page_tip,
				'variationsNonce' => wp_create_nonce( self::VARIATIONS_NONCE_ACTION ),
				'settingsNonce'   => wp_create_nonce( self::SETTINGS_NONCE_ACTION ),
				'postId'          => $post_id,
				'loading'         => __( 'Loading…', 'tukiflow-direct-checkout-woocommerce' ),
				'loadError'       => __( 'The settings could not be loaded. Turn the switch off and on to try again.', 'tukiflow-direct-checkout-woocommerce' ),
			),
		);
	}

	/**
	 * Render the page settings metabox.
	 *
	 * @param WP_Post $post Page post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$enabled = self::is_enabled_for_page( $post->ID );
		?>
		<div class="tfdc-lp<?php echo $enabled ? '' : ' is-off'; ?>">
			<div class="tfdc-lp__head">
				<p class="tfdc-lp__title"><?php esc_html_e( 'Checkout on this page', 'tukiflow-direct-checkout-woocommerce' ); ?></p>
				<label class="tfdc-lp__switch">
					<input type="checkbox" name="tfdc_enabled" value="yes" <?php checked( $enabled ); ?> />
					<span class="tfdc-lp__switch-ui" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php esc_html_e( 'Enable checkout on this page', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
				</label>
			</div>

			<div class="tfdc-lp__body">
				<?php
				// Off: nothing else is rendered or loaded until the switch is turned on.
				if ( $enabled ) {
					$this->render_settings( $post );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * The settings under the switch: product, coupon and add-on fields.
	 *
	 * Rendered with the page box when checkout is on, or through
	 * `wp_ajax_tfdc_landing_settings` when the switch is turned on.
	 *
	 * @since 1.4.0
	 *
	 * @param WP_Post $post Page being edited.
	 */
	public function render_settings( $post ) {
		$coupon_id = self::get_page_coupon_id( $post->ID );
		$coupon    = $coupon_id ? self::get_coupon_admin_data( $coupon_id ) : null;
		$has_pro   = has_action( 'tfdc_landing_meta_box_products' );
		?>
		<input type="hidden" name="<?php echo esc_attr( self::SETTINGS_LOADED_FIELD ); ?>" value="1" />

		<div class="tfdc-lp__section">
			<div class="tfdc-lp__label">
				<h3><?php echo $has_pro ? esc_html__( 'Products', 'tukiflow-direct-checkout-woocommerce' ) : esc_html__( 'Product', 'tukiflow-direct-checkout-woocommerce' ); ?></h3>
			</div>
			<div class="tfdc-lp__fields">
				<?php
				if ( $has_pro ) {
					do_action( 'tfdc_landing_meta_box_products', $post );
				} else {
					$this->render_product_fields( $post );
				}
				?>
			</div>
		</div>

		<div class="tfdc-lp__section">
			<div class="tfdc-lp__label">
				<h3><?php esc_html_e( 'Coupon', 'tukiflow-direct-checkout-woocommerce' ); ?></h3>
			</div>
			<div class="tfdc-lp__fields">
				<div class="tfdc-lp__field tfdc-lp__field--coupon">
					<label for="tfdc_coupon_id" class="screen-reader-text"><?php esc_html_e( 'Coupon', 'tukiflow-direct-checkout-woocommerce' ); ?></label>
					<select
						id="tfdc_coupon_id"
						name="tfdc_coupon_id"
						class="tfdc-coupon-search"
						style="width:100%;"
						data-placeholder="<?php esc_attr_e( 'Search for a coupon...', 'tukiflow-direct-checkout-woocommerce' ); ?>"
						data-allow_clear="true"
					>
						<?php if ( $coupon ) : ?>
							<option value="<?php echo esc_attr( $coupon_id ); ?>" selected="selected"><?php echo esc_html( $coupon['label'] ); ?></option>
						<?php endif; ?>
					</select>
				</div>
				<?php do_action( 'tfdc_landing_meta_box_after_coupon', $post ); ?>
			</div>
		</div>

		<?php
		/**
		 * Fires after the Coupon section of the page box, so add-ons can add
		 * their own sections. Print each one as
		 * `<div class="tfdc-lp__section"><div class="tfdc-lp__label"><h3>…</h3></div><div class="tfdc-lp__fields">…</div></div>`
		 * and save its fields on `tfdc_landing_save_products`.
		 *
		 * @since 1.4.0
		 *
		 * @param WP_Post $post Page being edited.
		 */
		do_action( 'tfdc_landing_meta_box_sections', $post );
		?>

		<?php if ( self::show_pro_spots() ) : ?>
			<div class="tfdc-lp__section">
				<div class="tfdc-lp__label">
					<h3><?php esc_html_e( 'Quantity offers', 'tukiflow-direct-checkout-woocommerce' ); ?></h3>
				</div>
				<div class="tfdc-lp__fields">
					<?php
					self::render_pro_spot(
						__( 'Add quantity offers', 'tukiflow-direct-checkout-woocommerce' ),
						__( 'Show "Buy 1 · Buy 2, save 10% · Buy 3, save 15%" cards above the checkout.', 'tukiflow-direct-checkout-woocommerce' ),
						true
					);
					?>
				</div>
			</div>
			<div class="tfdc-lp__section">
				<div class="tfdc-lp__label">
					<h3><?php esc_html_e( 'Checkout fields', 'tukiflow-direct-checkout-woocommerce' ); ?></h3>
				</div>
				<div class="tfdc-lp__fields">
					<?php
					self::render_pro_spot(
						__( 'Shorten the checkout on this page', 'tukiflow-direct-checkout-woocommerce' ),
						__( 'Use the Quick COD form (name, phone, address), or hide, rename, reorder and require fields on this page only.', 'tukiflow-direct-checkout-woocommerce' ),
						false
					);
					?>
				</div>
			</div>
			<div class="tfdc-lp__section">
				<div class="tfdc-lp__label">
					<h3><?php esc_html_e( 'Order bump', 'tukiflow-direct-checkout-woocommerce' ); ?></h3>
				</div>
				<div class="tfdc-lp__fields">
					<?php
					self::render_pro_spot(
						__( 'Add an order bump', 'tukiflow-direct-checkout-woocommerce' ),
						__( 'Offer an extra item at checkout with one tick.', 'tukiflow-direct-checkout-woocommerce' ),
						true
					);
					?>
				</div>
			</div>
		<?php endif; ?>

		<p class="tfdc-lp__foot"><?php esc_html_e( 'The checkout shows where the [tukiflow] block is.', 'tukiflow-direct-checkout-woocommerce' ); ?></p>
		<?php
	}

	/**
	 * Render the single-product fields in the page metabox.
	 *
	 * @param WP_Post $post Page post.
	 */
	private function render_product_fields( $post ) {
		$product_id   = self::get_page_product_id( $post->ID );
		$quantity     = self::get_page_quantity( $post->ID );
		$product      = $product_id ? wc_get_product( $product_id ) : null;
		$variation_id = self::get_page_variation_id( $post->ID );
		$labels       = $product ? TFDC_Variations::get_variation_labels( $product ) : array();
		?>
		<div class="tfdc-lp__row">
			<div class="tfdc-lp__field tfdc-lp__field--product">
				<label for="tfdc_product_id" class="screen-reader-text"><?php esc_html_e( 'Product', 'tukiflow-direct-checkout-woocommerce' ); ?></label>
				<select
					id="tfdc_product_id"
					name="tfdc_product_id"
					class="wc-product-search"
					style="width:100%;"
					data-placeholder="<?php esc_attr_e( 'Search for a product...', 'tukiflow-direct-checkout-woocommerce' ); ?>"
					data-action="woocommerce_json_search_products_and_variations"
					data-allow_clear="true"
				>
					<?php if ( $product ) : ?>
						<option value="<?php echo esc_attr( $product_id ); ?>" selected="selected">
							<?php echo esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ); ?>
						</option>
					<?php endif; ?>
				</select>
			</div>

			<div class="tfdc-lp__field tfdc-variation-field"<?php echo $labels ? '' : ' hidden'; ?>>
				<label for="tfdc_variation_id"><?php esc_html_e( 'Default option', 'tukiflow-direct-checkout-woocommerce' ); ?></label>
				<select id="tfdc_variation_id" name="tfdc_variation_id">
					<option value="0"><?php esc_html_e( 'Store default', 'tukiflow-direct-checkout-woocommerce' ); ?></option>
					<?php foreach ( $labels as $id => $label ) : ?>
						<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $variation_id, $id ); ?>><?php echo esc_html( wp_strip_all_tags( $label ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="tfdc-lp__field tfdc-lp__field--qty">
				<label for="tfdc_quantity"><?php esc_html_e( 'Quantity', 'tukiflow-direct-checkout-woocommerce' ); ?></label>
				<input type="number" id="tfdc_quantity" name="tfdc_quantity" value="<?php echo esc_attr( $quantity ); ?>" min="1" step="1" />
			</div>
		</div>
		<div class="tfdc-lp__summary" id="tfdc-product-summary" aria-live="polite">
			<?php echo self::get_product_summary_html( $product, $variation_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with esc_* and wp_kses_post() in get_product_summary_html(). ?>
		</div>
		<?php
		self::render_pro_spot(
			__( 'Add another product', 'tukiflow-direct-checkout-woocommerce' ),
			__( 'Sell more than one product on this page.', 'tukiflow-direct-checkout-woocommerce' ),
			true
		);
	}

	/**
	 * A closed "Pro" row in the page box that opens to one line and an upgrade link.
	 *
	 * Neutral upsell only: no Pro code runs here. Hidden once TukiFlow Pro is
	 * running with a licence, because Pro then shows its own fields.
	 *
	 * @since 1.4.0
	 *
	 * @param string $title       Feature name.
	 * @param string $description One line about the feature.
	 * @param bool   $add         Whether the row reads as an add action ("+ …").
	 */
	private static function render_pro_spot( $title, $description, $add = false ) {
		if ( ! self::show_pro_spots() ) {
			return;
		}

		$action = tfdc_pro_action();
		?>
		<details class="tfdc-lp__pro">
			<summary>
				<?php echo esc_html( $add ? '+ ' . $title : $title ); ?>
				<span class="tfdc-lp__badge"><?php esc_html_e( 'PRO', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
			</summary>
			<div class="tfdc-lp__pro-panel">
				<p><?php echo esc_html( $description ); ?></p>
				<a class="button" href="<?php echo esc_url( $action['url'] ); ?>"<?php echo $action['external'] ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo esc_html( $action['label'] ); ?></a>
			</div>
		</details>
		<?php
	}

	/**
	 * Whether the page box shows its Pro upgrade rows.
	 *
	 * @since 1.4.0
	 *
	 * @return bool
	 */
	private static function show_pro_spots() {
		return current_user_can( 'manage_options' ) && 'pro' !== tfdc_pro_state() && (bool) tfdc_pro_action();
	}

	/**
	 * Whether the page open in the editor sells with TukiFlow.
	 *
	 * @return bool
	 */
	private static function is_editing_enabled_page() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.

		return $post_id && self::is_enabled_for_page( $post_id );
	}

	/**
	 * Assets the page box settings need, plus the ones add-ons register.
	 *
	 * @since 1.4.0
	 *
	 * @return array{scripts: string[], styles: string[]}
	 */
	private static function get_settings_assets() {
		/**
		 * Filters the registered script and style handles the page box
		 * settings need. They load with the page when checkout is on, and only
		 * when the switch is turned on otherwise. Register the handles (with
		 * any localized data) before `admin_enqueue_scripts` priority 30.
		 *
		 * @since 1.4.0
		 *
		 * @param array $assets `scripts` and `styles` handle lists.
		 */
		$assets = apply_filters(
			'tfdc_landing_settings_assets',
			array(
				'scripts' => array( 'wc-enhanced-select' ),
				'styles'  => array( 'woocommerce_admin_styles' ),
			)
		);

		return array(
			'scripts' => array_values( array_filter( array_map( 'strval', (array) ( $assets['scripts'] ?? array() ) ) ) ),
			'styles'  => array_values( array_filter( array_map( 'strval', (array) ( $assets['styles'] ?? array() ) ) ) ),
		);
	}

	/**
	 * Whether this admin screen is the page editor.
	 *
	 * @param string $hook Current admin page hook.
	 * @return bool
	 */
	private static function is_page_editor( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return false;
		}

		$screen = get_current_screen();

		return $screen && 'page' === $screen->post_type;
	}

	/**
	 * Load the settings assets with the page when checkout is already on.
	 *
	 * @since 1.4.0
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_settings_assets( $hook ) {
		if ( ! self::is_page_editor( $hook ) || ! self::is_editing_enabled_page() ) {
			return;
		}

		$assets = self::get_settings_assets();
		array_map( 'wp_enqueue_script', $assets['scripts'] );
		array_map( 'wp_enqueue_style', $assets['styles'] );
	}

	/**
	 * When checkout is off, list the settings assets (and their missing
	 * dependencies) for the page box script to load when the switch is turned
	 * on. Nothing is downloaded until then.
	 *
	 * @since 1.4.0
	 */
	public function print_deferred_assets() {
		$hook = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
		if ( ! self::is_page_editor( $hook ) || self::is_editing_enabled_page() ) {
			return;
		}

		$assets = self::get_settings_assets();
		$list   = array(
			'styles'  => self::describe_assets( wp_styles(), $assets['styles'], false ),
			'scripts' => self::describe_assets( wp_scripts(), $assets['scripts'], true ),
		);

		printf( "<script>window.tfdcLandingDeferred = %s;</script>\n", wp_json_encode( $list ) );
	}

	/**
	 * URLs and inline code of handles and their dependencies that this page
	 * hasn't printed yet, in load order.
	 *
	 * @param WP_Dependencies $deps      wp_scripts() or wp_styles().
	 * @param string[]        $handles   Handles to describe.
	 * @param bool            $is_script Scripts (true) or styles.
	 * @return array[]
	 */
	private static function describe_assets( $deps, $handles, $is_script ) {
		$order = array();
		foreach ( $handles as $handle ) {
			self::collect_dependency( $deps, $handle, $order );
		}

		$out = array();
		foreach ( array_keys( $order ) as $handle ) {
			$item = $deps->registered[ $handle ];
			$src  = '';
			if ( $item->src ) {
				$src = (string) $item->src;
				if ( ! preg_match( '|^(https?:)?//|', $src ) && ! ( $deps->content_url && str_starts_with( $src, $deps->content_url ) ) ) {
					$src = $deps->base_url . $src;
				}
				$ver = null === $item->ver ? '' : (string) ( $item->ver ? $item->ver : $deps->default_version );
				$src = $ver ? add_query_arg( 'ver', $ver, $src ) : $src;
			}

			if ( $is_script ) {
				$out[] = array(
					'handle' => $handle,
					'src'    => $src,
					'data'   => (string) $deps->get_data( $handle, 'data' ),
					'before' => $deps->get_inline_script_data( $handle, 'before' ),
					'after'  => $deps->get_inline_script_data( $handle, 'after' ),
				);
			} else {
				$after = $deps->get_data( $handle, 'after' );
				$out[] = array(
					'handle' => $handle,
					'src'    => $src,
					'after'  => is_array( $after ) ? implode( "\n", $after ) : '',
				);
			}
		}

		return $out;
	}

	/**
	 * Add a handle after its dependencies, skipping what is already printed.
	 *
	 * @param WP_Dependencies $deps   wp_scripts() or wp_styles().
	 * @param string          $handle Handle.
	 * @param array           $order  Handles collected so far, as keys.
	 */
	private static function collect_dependency( $deps, $handle, &$order ) {
		if ( isset( $order[ $handle ] ) || in_array( $handle, $deps->done, true ) || ! isset( $deps->registered[ $handle ] ) ) {
			return;
		}

		$order[ $handle ] = false;
		foreach ( (array) $deps->registered[ $handle ]->deps as $dep ) {
			self::collect_dependency( $deps, $dep, $order );
		}

		// Move the handle after its dependencies.
		unset( $order[ $handle ] );
		$order[ $handle ] = true;
	}

	/**
	 * The settings under the switch, when it is turned on in the editor.
	 *
	 * @since 1.4.0
	 */
	public function ajax_settings() {
		check_ajax_referer( self::SETTINGS_NONCE_ACTION, 'security' );

		$post_id = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post || 'page' !== $post->post_type || ! current_user_can( 'edit_page', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'tukiflow-direct-checkout-woocommerce' ) ), 403 );
		}

		ob_start();
		$this->render_settings( $post );

		wp_send_json_success( array( 'html' => (string) ob_get_clean() ) );
	}

	/**
	 * The selected product's summary for the page box: photo, name, price,
	 * SKU, stock and links.
	 *
	 * A variation (or a starting option of a variable product) shows its own
	 * photo and price under the parent's name.
	 *
	 * @since 1.4.0
	 *
	 * @param WC_Product|null|false $product      Product the page sells.
	 * @param int                   $variation_id Starting option, or 0.
	 * @return string Escaped HTML, empty without a product.
	 */
	private static function get_product_summary_html( $product, $variation_id = 0 ) {
		if ( ! $product instanceof WC_Product ) {
			return '';
		}

		$variation = null;
		if ( $product->is_type( 'variation' ) ) {
			$variation = $product;
			$parent    = wc_get_product( $product->get_parent_id() );
			$product   = $parent ? $parent : $product;
		}

		if ( ! $variation && $variation_id ) {
			$candidate = wc_get_product( absint( $variation_id ) );
			if ( $candidate && $candidate->is_type( 'variation' ) && $candidate->get_parent_id() === $product->get_id() ) {
				$variation = $candidate;
			}
		}

		$shown     = $variation ? $variation : $product;
		$image     = $shown->get_image( 'thumbnail', array( 'class' => 'tfdc-lp__summary-img' ) );
		$price     = $shown->get_price_html();
		$sku       = $shown->get_sku();
		$statuses  = wc_get_product_stock_status_options();
		$stock     = $statuses[ $shown->get_stock_status() ] ?? '';
		$in_stock  = $shown->is_in_stock();
		$edit_url  = get_edit_post_link( $product->get_id(), 'raw' );
		$view_url  = get_permalink( $product->get_id() );
		$published = 'publish' === $product->get_status();

		if ( $in_stock && $shown->managing_stock() && null !== $shown->get_stock_quantity() ) {
			/* translators: %d: units in stock. */
			$stock = sprintf( _n( '%d in stock', '%d in stock', (int) $shown->get_stock_quantity(), 'tukiflow-direct-checkout-woocommerce' ), (int) $shown->get_stock_quantity() );
		}

		ob_start();
		?>
		<div class="tfdc-lp__summary-card">
			<div class="tfdc-lp__summary-media"><?php echo wp_kses_post( $image ); ?></div>
			<div class="tfdc-lp__summary-body">
				<p class="tfdc-lp__summary-title"><?php echo esc_html( $product->get_name() ); ?></p>
				<?php if ( $variation ) : ?>
					<p class="tfdc-lp__muted"><?php echo esc_html( wc_get_formatted_variation( $variation, true, false, false ) ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $price ) : ?>
					<p class="tfdc-lp__summary-price"><?php echo wp_kses_post( $price ); ?></p>
				<?php endif; ?>
				<p class="tfdc-lp__summary-meta">
					<span class="tfdc-lp__stock<?php echo $in_stock ? '' : ' is-out'; ?>"><?php echo esc_html( $stock ); ?></span>
					<?php if ( $sku ) : ?>
						<span>
							<?php
							/* translators: %s: product SKU. */
							echo esc_html( sprintf( __( 'SKU: %s', 'tukiflow-direct-checkout-woocommerce' ), $sku ) );
							?>
						</span>
					<?php endif; ?>
					<?php if ( ! $published ) : ?>
						<span class="tfdc-lp__stock is-out"><?php esc_html_e( 'Not published', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
					<?php endif; ?>
				</p>
			</div>
			<div class="tfdc-lp__summary-links">
				<?php if ( $edit_url ) : ?>
					<a href="<?php echo esc_url( $edit_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit product', 'tukiflow-direct-checkout-woocommerce' ); ?></a>
				<?php endif; ?>
				<?php if ( $published && $view_url ) : ?>
					<a href="<?php echo esc_url( $view_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View product', 'tukiflow-direct-checkout-woocommerce' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The product summary when the product or starting option changes.
	 *
	 * @since 1.4.0
	 */
	public function ajax_product_summary() {
		check_ajax_referer( self::VARIATIONS_NONCE_ACTION, 'security' );

		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'tukiflow-direct-checkout-woocommerce' ) ), 403 );
		}

		$product_id   = isset( $_POST['product_id'] ) && is_scalar( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$variation_id = isset( $_POST['variation_id'] ) && is_scalar( $_POST['variation_id'] ) ? absint( wp_unslash( $_POST['variation_id'] ) ) : 0;
		$product      = $product_id ? wc_get_product( $product_id ) : null;

		wp_send_json_success( array( 'html' => self::get_product_summary_html( $product, $variation_id ) ) );
	}

	/**
	 * Variation labels for the "Default option" field when the product changes.
	 *
	 * @since 1.4.0
	 */
	public function ajax_get_variations() {
		check_ajax_referer( self::VARIATIONS_NONCE_ACTION, 'security' );

		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'tukiflow-direct-checkout-woocommerce' ) ), 403 );
		}

		$product_id = isset( $_POST['product_id'] ) && is_scalar( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$options    = array();

		foreach ( TFDC_Variations::get_variation_labels( $product_id ? wc_get_product( $product_id ) : null ) as $id => $label ) {
			$options[] = array(
				'id'    => $id,
				'label' => wp_strip_all_tags( $label ),
			);
		}

		wp_send_json_success( $options );
	}

	/**
	 * Save page checkout meta.
	 *
	 * @param int     $post_id Page ID.
	 * @param WP_Post $post    Page post.
	 */
	public function save_page_meta( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( 'page' !== $post->post_type || ! current_user_can( 'edit_page', $post_id ) ) {
			return;
		}

		$enabled = isset( $_POST['tfdc_enabled'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['tfdc_enabled'] ) );
		if ( $enabled ) {
			update_post_meta( $post_id, self::META_ENABLED, 'yes' );
			$this->ensure_checkout_shortcode( $post_id );
		} else {
			delete_post_meta( $post_id, self::META_ENABLED );
		}

		// Settings that were never loaded (checkout stayed off) keep their saved values.
		$loaded = ! empty( $_POST[ self::SETTINGS_LOADED_FIELD ] );
		if ( ! $loaded ) {
			return;
		}

		if ( has_action( 'tfdc_landing_save_products' ) ) {
			/**
			 * Saves product fields rendered by `tfdc_landing_meta_box_products`.
			 *
			 * Fires after the metabox nonce, autosave, and edit_page capability
			 * checks have passed.
			 *
			 * @since 1.3.0
			 *
			 * @param int $post_id Page ID.
			 */
			do_action( 'tfdc_landing_save_products', $post_id );
		} else {
			$product_id   = absint( $_POST['tfdc_product_id'] ?? 0 );
			$quantity     = absint( $_POST['tfdc_quantity'] ?? 1 );
			$variation_id = absint( $_POST['tfdc_variation_id'] ?? 0 );

			// A page whose shortcode names a product keeps selling it once checkout is
			// turned on, so the product isn't lost when no product is picked here.
			if ( $enabled && ! $product_id ) {
				$atts       = TFDC_Shortcode::get_first_shortcode_atts( (string) get_post_field( 'post_content', $post_id ) );
				$product_id = absint( $atts['product_id'] ?? 0 );
				if ( $product_id && self::is_selectable_product( wc_get_product( $product_id ) ) ) {
					$quantity = max( 1, absint( $atts['quantity'] ?? 1 ) );
				} else {
					$product_id = 0;
				}
			}

			self::set_page_product( $post_id, $product_id, $quantity );
			self::set_page_variation( $post_id, $product_id ? $variation_id : 0 );
		}

		$coupon_id = isset( $_POST['tfdc_coupon_id'] ) && is_scalar( $_POST['tfdc_coupon_id'] ) ? absint( wp_unslash( $_POST['tfdc_coupon_id'] ) ) : 0;
		if ( $coupon_id && ! is_wp_error( self::get_selectable_coupon( $coupon_id ) ) ) {
			update_post_meta( $post_id, self::META_COUPON_ID, $coupon_id );
		} else {
			delete_post_meta( $post_id, self::META_COUPON_ID );
		}
	}

	/**
	 * Add the [tukiflow] checkout to an enabled page that doesn't have it, so
	 * the page never shows nothing.
	 *
	 * @param int $post_id Page ID.
	 */
	private function ensure_checkout_shortcode( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || has_shortcode( $post->post_content, 'tukiflow' ) ) {
			return;
		}

		$use_blocks = has_blocks( $post->post_content ) || ( '' === trim( $post->post_content ) && use_block_editor_for_post( $post ) );
		$checkout   = $use_blocks ? "<!-- wp:shortcode -->\n[tukiflow]\n<!-- /wp:shortcode -->" : '[tukiflow]';
		$content    = '' === trim( $post->post_content ) ? $checkout : rtrim( $post->post_content ) . "\n\n" . $checkout;

		remove_action( 'save_post_page', array( $this, 'save_page_meta' ), 10 );
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => $content,
				)
			)
		);
		add_action( 'save_post_page', array( $this, 'save_page_meta' ), 10, 2 );
	}

	/**
	 * Prepare the cart before the native checkout shortcode renders.
	 */
	public function maybe_prepare_landing_checkout() {
		if ( is_admin() || wp_doing_ajax() || self::is_background_request() ) {
			return;
		}

		if ( ! is_singular( 'page' ) ) {
			$this->release_landing_coupon();
			return;
		}

		$page_id = get_queried_object_id();
		if ( ! $page_id || ! self::is_enabled_for_page( $page_id ) ) {
			$this->release_landing_coupon();
			return;
		}

		$this->is_landing_checkout = true;
		$this->landing_page_id     = $page_id;

		// The page builds each shopper's cart, so page caches must never store it.
		self::prevent_page_caching();

		if ( function_exists( 'is_wc_endpoint_url' ) && ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) ) {
			$this->clear_coupon_context();
			return;
		}

		$this->clear_coupon_context();

		$product_id = self::get_page_product_id( $page_id );
		if ( ! $product_id ) {
			return;
		}

		/**
		 * Filters how the cart is prepared for a landing page.
		 *
		 * Return true or a WP_Error to replace the default single-product cart.
		 * Return null to let TukiFlow add the page product.
		 *
		 * @since 1.3.0
		 *
		 * @param true|WP_Error|null $result  Preparation result.
		 * @param int                $page_id Landing page ID.
		 */
		$result = apply_filters( 'tfdc_landing_prepare_cart', null, $page_id );
		if ( null === $result ) {
			$target = self::get_page_variable_target( $page_id );
			if ( $target ) {
				// The shopper picks the option above the checkout (1.4.0).
				$result = TFDC_Landing_Variations::get_instance()->add_to_cart( $page_id, $target['product'], self::get_page_quantity( $page_id ), $target['preferred'] );
			} else {
				$result = TFDC_Cart_Service::add_product( $product_id, self::get_page_quantity( $page_id ), 0, array(), true );
			}
		}

		if ( is_wp_error( $result ) ) {
			$this->preparation_error = $result;
			return;
		}

		$this->preparation_error = null;
		if ( self::get_page_coupon_id( $page_id ) && WC()->session && WC()->cart ) {
			WC()->session->set( self::SESSION_PAGE_ID, $page_id );
			$this->sync_landing_coupon( WC()->cart );
			WC()->cart->calculate_totals();
		}

		/**
		 * Fires after the landing page cart is ready for checkout.
		 *
		 * @since 1.3.0
		 *
		 * @param int $page_id Landing page ID.
		 */
		do_action( 'tfdc_landing_cart_prepared', $page_id );
	}

	/**
	 * Keep the configured landing-page coupon synchronized with live cart rules.
	 *
	 * @param WC_Cart $cart WooCommerce cart.
	 */
	public function sync_landing_coupon( $cart ) {
		if ( $this->syncing_coupon || ! $cart || ! WC()->session || ! $this->is_coupon_sync_request() ) {
			return;
		}

		$page_id = self::get_posted_page_id();
		if ( $page_id && self::get_page_coupon_id( $page_id ) ) {
			WC()->session->set( self::SESSION_PAGE_ID, $page_id );
		} else {
			$page_id = absint( WC()->session->get( self::SESSION_PAGE_ID ) );
		}

		if ( ! $page_id || ! self::is_enabled_for_page( $page_id ) ) {
			return;
		}

		$this->syncing_coupon = true;
		$notices              = wc_get_notices();
		$previous_code        = (string) WC()->session->get( self::SESSION_COUPON_CODE );
		$coupon_id            = self::get_page_coupon_id( $page_id );
		$coupon_code          = '';
		$coupon_failed        = false;

		try {
			if ( ! $coupon_id ) {
				if ( $previous_code && $cart->has_discount( $previous_code ) ) {
					$cart->remove_coupon( $previous_code );
				}
				$this->clear_coupon_context();
				return;
			}

			$coupon = self::get_selectable_coupon( $coupon_id );
			if ( is_wp_error( $coupon ) ) {
				if ( $previous_code && $cart->has_discount( $previous_code ) ) {
					$cart->remove_coupon( $previous_code );
				}
				$coupon_failed = true;
				return;
			}

			$coupon_code = $coupon->get_code();
			if ( $previous_code && ! wc_is_same_coupon( $previous_code, $coupon_code ) && $cart->has_discount( $previous_code ) ) {
				$cart->remove_coupon( $previous_code );
			}

			WC()->session->set( self::SESSION_COUPON_CODE, $coupon_code );

			if ( $cart->has_discount( $coupon_code ) ) {
				$discounts = new WC_Discounts( $cart );
				$is_valid = $discounts->is_coupon_valid( $coupon );

				if ( is_wp_error( $is_valid ) ) {
					$cart->remove_coupon( $coupon_code );
					$coupon_failed = true;
					return;
				}

				WC()->session->__unset( self::SESSION_FAILURE_NOTIFIED );
				return;
			}

			$applied = $cart->apply_coupon( $coupon_code );
			if ( ! $applied || ! $cart->has_discount( $coupon_code ) ) {
				if ( $cart->has_discount( $coupon_code ) ) {
					$cart->remove_coupon( $coupon_code );
				}
				$coupon_failed = true;
				return;
			}

			WC()->session->__unset( self::SESSION_FAILURE_NOTIFIED );
		} catch ( Throwable $throwable ) {
			$failed_code = $coupon_code ? $coupon_code : $previous_code;
			if ( $failed_code && $cart->has_discount( $failed_code ) ) {
				$cart->remove_coupon( $failed_code );
			}
			$coupon_failed = true;
		} finally {
			wc_set_notices( $notices );
			if ( $coupon_failed && ! WC()->session->get( self::SESSION_FAILURE_NOTIFIED ) ) {
				$message = __( 'This coupon could not be applied. You can continue checkout without the discount.', 'tukiflow-direct-checkout-woocommerce' );
				if ( ! wc_has_notice( $message, 'notice' ) ) {
					wc_add_notice( $message, 'notice' );
				}
				WC()->session->set( self::SESSION_FAILURE_NOTIFIED, true );
			}
			$this->syncing_coupon = false;
		}
	}

	/**
	 * Treat marked landing pages as checkout pages for WooCommerce conditionals.
	 *
	 * @param bool $is_checkout Current checkout state.
	 * @return bool
	 */
	public function filter_is_checkout( $is_checkout ) {
		return $is_checkout || $this->is_landing_checkout;
	}

	/**
	 * Render native WooCommerce checkout for the current landing page.
	 *
	 * @return string
	 */
	public function render_native_checkout() {
		if ( ! $this->is_landing_checkout ) {
			return '';
		}

		if ( is_wp_error( $this->preparation_error ) ) {
			return $this->render_notice( $this->preparation_error->get_error_message() );
		}

		if ( ! self::get_page_product_id( $this->landing_page_id ) ) {
			return $this->render_notice( __( 'No product is selected for this page.', 'tukiflow-direct-checkout-woocommerce' ) );
		}

		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			return $this->render_notice( __( 'TukiFlow could not prepare the checkout cart for this page.', 'tukiflow-direct-checkout-woocommerce' ) );
		}

		/**
		 * Filters HTML printed above the landing page checkout form.
		 *
		 * Returned markup must already be escaped.
		 *
		 * @since 1.3.0
		 * @since 1.4.0 Starts with the option picker when the page sells a variable product.
		 *
		 * @param string $html    Markup to print before checkout.
		 * @param int    $page_id Landing page ID.
		 */
		$before = (string) apply_filters( 'tfdc_landing_before_checkout', TFDC_Landing_Variations::get_instance()->render( $this->landing_page_id ), $this->landing_page_id );

		return $before . do_shortcode( '[woocommerce_checkout]' );
	}

	/**
	 * Whether a product can be sold on a landing page.
	 *
	 * @since 1.3.0
	 *
	 * @param WC_Product|false|null $product Product instance.
	 * @return bool
	 */
	public static function is_selectable_product( $product ) {
		// Variable products, and their variations, are sold with an option
		// picker that starts on the chosen variation (1.4.0).
		$selectable = $product instanceof WC_Product && ! $product->is_type( array( 'grouped', 'external' ) );

		/**
		 * Filters whether a product can be offered on a landing page.
		 *
		 * @since 1.3.0
		 *
		 * @param bool                  $selectable Whether the product is selectable.
		 * @param WC_Product|false|null $product    Product instance.
		 */
		return (bool) apply_filters( 'tfdc_landing_product_is_selectable', $selectable, $product );
	}

	/**
	 * Store the single product a landing page adds to the cart.
	 *
	 * @since 1.3.0
	 *
	 * @param int $page_id    Page ID.
	 * @param int $product_id Product ID, or 0 to clear.
	 * @param int $quantity   Quantity.
	 */
	public static function set_page_product( $page_id, $product_id, $quantity = 1 ) {
		$page_id    = absint( $page_id );
		$product_id = absint( $product_id );

		if ( $product_id ) {
			update_post_meta( $page_id, self::META_PRODUCT_ID, $product_id );
			update_post_meta( $page_id, self::META_QUANTITY, max( 1, absint( $quantity ) ) );
		} else {
			delete_post_meta( $page_id, self::META_PRODUCT_ID );
			delete_post_meta( $page_id, self::META_QUANTITY );
			delete_post_meta( $page_id, self::META_VARIATION_ID );
		}
	}

	/**
	 * Store the variation a landing page with a variable product starts with.
	 *
	 * The shopper can pick another option above the checkout. 0, or a
	 * variation that isn't part of the page's product, means the store default.
	 *
	 * @since 1.4.0
	 *
	 * @param int $page_id      Page ID.
	 * @param int $variation_id Variation ID, or 0.
	 */
	public static function set_page_variation( $page_id, $variation_id ) {
		$page_id      = absint( $page_id );
		$variation_id = absint( $variation_id );
		$product      = wc_get_product( self::get_page_product_id( $page_id ) );
		$variation    = $variation_id ? wc_get_product( $variation_id ) : null;

		if ( $product && $product->is_type( 'variation' ) ) {
			$product = wc_get_product( $product->get_parent_id() );
		}

		if ( $product && $product->is_type( 'variable' ) && $variation && $variation->is_type( 'variation' ) && $variation->get_parent_id() === $product->get_id() ) {
			update_post_meta( $page_id, self::META_VARIATION_ID, $variation_id );
		} else {
			delete_post_meta( $page_id, self::META_VARIATION_ID );
		}
	}

	/**
	 * The variable product a landing page sells, and its starting variation.
	 *
	 * `_tfdc_product_id` may hold the variable product, or one of its
	 * variations (TukiFlow Pro saves the preselected row's variation there).
	 * A variation is sold through its parent and becomes the starting option,
	 * unless `_tfdc_variation_id` names one.
	 *
	 * @since 1.4.0
	 *
	 * @param int $page_id Page ID.
	 * @return array|null `product` (variable) and `preferred` (variation ID or 0), or null.
	 */
	public static function get_page_variable_target( $page_id ) {
		$product   = wc_get_product( self::get_page_product_id( $page_id ) );
		$preferred = self::get_page_variation_id( $page_id );

		if ( $product && $product->is_type( 'variation' ) ) {
			$preferred = $preferred ? $preferred : $product->get_id();
			$product   = wc_get_product( $product->get_parent_id() );
		}

		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return null;
		}

		return array(
			'product'   => $product,
			'preferred' => $preferred,
		);
	}

	/**
	 * The variation a landing page starts with.
	 *
	 * @since 1.4.0
	 *
	 * @param int $page_id Page ID.
	 * @return int Variation ID, or 0 for the store default.
	 */
	public static function get_page_variation_id( $page_id ) {
		return absint( get_post_meta( absint( $page_id ), self::META_VARIATION_ID, true ) );
	}

	/**
	 * Whether a page is configured as a TukiFlow checkout landing page.
	 *
	 * @param int $page_id Page ID.
	 * @return bool
	 */
	public static function is_enabled_for_page( $page_id ) {
		return 'yes' === get_post_meta( absint( $page_id ), self::META_ENABLED, true );
	}

	/**
	 * Landing pages: pages with "Enable checkout on this page" turned on.
	 *
	 * Reads page meta directly, so pages set up by an import or a migration are
	 * found too. Since 1.3.1 nothing is stored in an index option.
	 *
	 * @return int[]
	 */
	public static function get_enabled_page_ids() {
		return array_map(
			'absint',
			get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => self::LISTED_STATUSES,
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_key'       => self::META_ENABLED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin screens only.
					'meta_value'     => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin screens only.
				)
			)
		);
	}

	/**
	 * Pages that use the [tukiflow] shortcode without "Enable checkout on this page".
	 *
	 * @since 1.3.1
	 *
	 * @return int[]
	 */
	public static function get_shortcode_page_ids() {
		global $wpdb;

		$statuses     = self::LISTED_STATUSES;
		$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Admin screens only; placeholders are built above.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status IN ($placeholders) AND post_content LIKE %s",
				array_merge( $statuses, array( '%' . $wpdb->esc_like( '[tukiflow' ) . '%' ) )
			)
		);
		// phpcs:enable

		$page_ids = array();
		foreach ( (array) $rows as $row ) {
			if ( has_shortcode( $row->post_content, 'tukiflow' ) && ! self::is_enabled_for_page( $row->ID ) ) {
				$page_ids[] = absint( $row->ID );
			}
		}

		return $page_ids;
	}

	/**
	 * Every page the admin lists: landing pages and shortcode pages.
	 *
	 * @since 1.3.1
	 *
	 * @return int[]
	 */
	public static function get_listed_page_ids() {
		// get_shortcode_page_ids() already leaves out landing pages, so the lists don't overlap.
		return array_merge( self::get_enabled_page_ids(), self::get_shortcode_page_ids() );
	}

	/**
	 * Product and quantity a listed page sells.
	 *
	 * Landing pages store them in meta; shortcode pages in the shortcode.
	 *
	 * @since 1.3.1
	 *
	 * @param WP_Post $post Page post.
	 * @return array{product_id:int,quantity:int}
	 */
	public static function get_listed_product( $post ) {
		if ( self::is_enabled_for_page( $post->ID ) ) {
			return array(
				'product_id' => self::get_page_product_id( $post->ID ),
				'quantity'   => self::get_page_quantity( $post->ID ),
			);
		}

		$atts = TFDC_Shortcode::get_first_shortcode_atts( $post->post_content );

		return array(
			'product_id' => absint( $atts['product_id'] ?? 0 ),
			'quantity'   => max( 1, absint( $atts['quantity'] ?? 1 ) ),
		);
	}

	/**
	 * Kept for code written against 1.3.0 and earlier, which kept an index of
	 * landing pages in an option. Pages are now found from `_tfdc_enabled`
	 * meta, so there is nothing to sync: set that meta instead.
	 *
	 * @deprecated 1.3.1
	 *
	 * @param int  $page_id Page ID.
	 * @param bool $enabled Whether checkout is enabled.
	 */
	public static function set_page_enabled( $page_id, $enabled ) {}

	/**
	 * Get the selected product for a page.
	 *
	 * @param int $page_id Page ID.
	 * @return int
	 */
	public static function get_page_product_id( $page_id ) {
		return absint( get_post_meta( absint( $page_id ), self::META_PRODUCT_ID, true ) );
	}

	/**
	 * Get the selected product quantity for a page.
	 *
	 * @param int $page_id Page ID.
	 * @return int
	 */
	public static function get_page_quantity( $page_id ) {
		$quantity = absint( get_post_meta( absint( $page_id ), self::META_QUANTITY, true ) );
		if ( $quantity ) {
			return max( 1, $quantity );
		}

		return 1;
	}

	/**
	 * Get the optional coupon configured for a landing page.
	 *
	 * @param int $page_id Page ID.
	 * @return int
	 */
	public static function get_page_coupon_id( $page_id ) {
		return absint( get_post_meta( absint( $page_id ), self::META_COUPON_ID, true ) );
	}

	/**
	 * Load a coupon that is safe to select in the landing-page UI.
	 *
	 * Cart-dependent rules remain WooCommerce's responsibility at runtime.
	 *
	 * @param int $coupon_id Coupon post ID.
	 * @return WC_Coupon|WP_Error
	 */
	public static function get_selectable_coupon( $coupon_id ) {
		$coupon_id = absint( $coupon_id );
		if ( ! $coupon_id ) {
			return new WP_Error( 'tfdc_invalid_coupon', __( 'Select a valid WooCommerce coupon.', 'tukiflow-direct-checkout-woocommerce' ), array( 'status' => 422 ) );
		}

		if ( 'shop_coupon' !== get_post_type( $coupon_id ) || 'publish' !== get_post_status( $coupon_id ) ) {
			return new WP_Error( 'tfdc_coupon_unavailable', __( 'The selected coupon no longer exists or is unavailable.', 'tukiflow-direct-checkout-woocommerce' ), array( 'status' => 422 ) );
		}

		try {
			$coupon = new WC_Coupon( $coupon_id );
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'tfdc_coupon_unavailable', __( 'The selected coupon no longer exists or is unavailable.', 'tukiflow-direct-checkout-woocommerce' ), array( 'status' => 422 ) );
		}

		if ( ! $coupon->get_id() || '' === $coupon->get_code() ) {
			return new WP_Error( 'tfdc_coupon_unavailable', __( 'The selected coupon no longer exists or is unavailable.', 'tukiflow-direct-checkout-woocommerce' ), array( 'status' => 422 ) );
		}

		$expires = $coupon->get_date_expires();
		if ( $expires && time() > $expires->getTimestamp() ) { // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- WooCommerce compares coupon expiry against Unix time.
			return new WP_Error( 'tfdc_coupon_expired', __( 'The selected coupon has expired. Choose another coupon.', 'tukiflow-direct-checkout-woocommerce' ), array( 'status' => 422 ) );
		}

		return $coupon;
	}

	/**
	 * Format coupon details for admin REST and AJAX responses.
	 *
	 * @param int $coupon_id Coupon post ID.
	 * @return array|null
	 */
	public static function get_coupon_admin_data( $coupon_id ) {
		$coupon_id = absint( $coupon_id );
		if ( ! $coupon_id ) {
			return null;
		}

		if ( 'shop_coupon' !== get_post_type( $coupon_id ) ) {
			return array(
				'id'                   => $coupon_id,
				'code'                 => '',
				'discount_type'        => '',
				'discount_type_label'  => '',
				'amount'               => '',
				'formatted_amount'     => '',
				'expiry_date'          => '',
				'free_shipping'        => false,
				'available'            => false,
				'details'              => '',
				'label'                => sprintf(
					/* translators: %d: coupon post ID. */
					__( 'Coupon #%d is unavailable.', 'tukiflow-direct-checkout-woocommerce' ),
					$coupon_id
				),
			);
		}

		try {
			$coupon = new WC_Coupon( $coupon_id );
		} catch ( Throwable $throwable ) {
			return null;
		}

		$discount_type       = $coupon->get_discount_type();
		$discount_type_label = wc_get_coupon_type( $discount_type );
		$formatted_amount    = self::format_coupon_amount( $coupon );
		$expires             = $coupon->get_date_expires();
		$expiry_date         = $expires ? wc_format_datetime( $expires, wc_date_format() ) : '';
		$details             = array_filter( array( $discount_type_label, $formatted_amount ) );

		if ( $expiry_date ) {
			$details[] = sprintf(
				/* translators: %s: coupon expiry date. */
				__( 'Expires %s', 'tukiflow-direct-checkout-woocommerce' ),
				$expiry_date
			);
		}

		if ( $coupon->get_free_shipping() ) {
			$details[] = __( 'Free shipping', 'tukiflow-direct-checkout-woocommerce' );
		}

		$label = $coupon->get_code();
		if ( ! empty( $details ) ) {
			$label = sprintf(
				/* translators: 1: coupon code, 2: coupon details. */
				__( '%1$s — %2$s', 'tukiflow-direct-checkout-woocommerce' ),
				$label,
				implode( ', ', $details )
			);
		}

		return array(
			'id'                  => $coupon_id,
			'code'                => $coupon->get_code(),
			'discount_type'       => $discount_type,
			'discount_type_label' => $discount_type_label,
			'amount'              => (string) $coupon->get_amount(),
			'formatted_amount'    => $formatted_amount,
			'expiry_date'         => $expiry_date,
			'free_shipping'       => (bool) $coupon->get_free_shipping(),
			'available'           => ! is_wp_error( self::get_selectable_coupon( $coupon_id ) ),
			'details'             => implode( ', ', $details ),
			'label'               => $label,
		);
	}

	/**
	 * Format a coupon amount without duplicating discount calculations.
	 *
	 * @param WC_Coupon $coupon Coupon object.
	 * @return string
	 */
	private static function format_coupon_amount( $coupon ) {
		$amount = $coupon->get_amount();
		if ( 'percent' === $coupon->get_discount_type() ) {
			return wc_format_localized_decimal( $amount ) . '%';
		}

		$formatted = html_entity_decode(
			wp_strip_all_tags( wc_price( $amount ) ),
			ENT_QUOTES,
			get_bloginfo( 'charset' )
		);
		$formatted = preg_replace( '/\x{00A0}+/u', '', $formatted );

		return is_string( $formatted ) ? trim( $formatted ) : '';
	}

	/**
	 * Name the landing page in the checkout form, so order review refreshes know it
	 * even when another request cleared the session marker.
	 */
	public function print_page_field() {
		if ( $this->is_landing_checkout && $this->landing_page_id ) {
			printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( self::PAGE_FIELD ), absint( $this->landing_page_id ) );
		}
	}

	/**
	 * The landing page the checkout form sent, if it is one.
	 *
	 * @return int Page ID, or 0.
	 */
	private static function get_posted_page_id() {
		$page_id = 0;

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Read-only lookup; WooCommerce verifies its own checkout nonces.
		if ( isset( $_POST[ self::PAGE_FIELD ] ) && is_scalar( $_POST[ self::PAGE_FIELD ] ) ) {
			$page_id = absint( wp_unslash( $_POST[ self::PAGE_FIELD ] ) );
		} elseif ( isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ) {
			$fields = array();
			parse_str( wp_unslash( $_POST['post_data'] ), $fields ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only one value is read and cast with absint().
			$page_id = isset( $fields[ self::PAGE_FIELD ] ) && is_scalar( $fields[ self::PAGE_FIELD ] ) ? absint( $fields[ self::PAGE_FIELD ] ) : 0;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return $page_id && self::is_enabled_for_page( $page_id ) ? $page_id : 0;
	}

	/**
	 * Requests browsers make on their own (favicon.ico, a missing image) are not
	 * the shopper leaving the landing page.
	 *
	 * @return bool
	 */
	public static function is_background_request() {
		return is_favicon() || is_robots() || is_404() || is_feed() || is_trackback() || is_embed();
	}

	/**
	 * Ask page caches not to store this page and browsers not to reuse it.
	 */
	public static function prevent_page_caching() {
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::set_nocache_constants();
		} elseif ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}

	/**
	 * The shopper left the landing page: take off the coupon TukiFlow applied, so
	 * the landing offer doesn't follow them to the normal checkout. A coupon the
	 * shopper entered themselves is left alone. Returning to the landing page
	 * applies the coupon again.
	 */
	private function release_landing_coupon() {
		// A link prefetch (WordPress speculative loading) doesn't mean the shopper
		// left the page. Missing files, feeds and similar requests never get here:
		// maybe_prepare_landing_checkout() skips them through is_background_request().
		$purpose = '';
		foreach ( array( 'HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_MOZ', 'HTTP_X_PURPOSE' ) as $header ) {
			if ( isset( $_SERVER[ $header ] ) ) {
				$purpose .= ' ' . strtolower( sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
			}
		}
		if ( false !== strpos( $purpose, 'prefetch' ) || false !== strpos( $purpose, 'prerender' ) ) {
			return;
		}

		$code = WC()->session ? (string) WC()->session->get( self::SESSION_COUPON_CODE ) : '';

		if ( '' !== $code && WC()->cart && WC()->cart->has_discount( $code ) ) {
			WC()->cart->remove_coupon( $code );
			WC()->cart->calculate_totals();
		}

		$this->clear_coupon_context();
	}

	/**
	 * Remove the landing coupon marker without changing normal WooCommerce cart state.
	 */
	private function clear_coupon_context() {
		if ( ! WC()->session ) {
			return;
		}

		WC()->session->__unset( self::SESSION_PAGE_ID );
		WC()->session->__unset( self::SESSION_COUPON_CODE );
		WC()->session->__unset( self::SESSION_FAILURE_NOTIFIED );
	}

	/**
	 * Limit automatic coupon synchronization to landing checkout requests.
	 *
	 * @return bool
	 */
	private function is_coupon_sync_request() {
		if ( $this->is_landing_checkout ) {
			return true;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only request routing; WooCommerce validates the checkout AJAX nonce.
		if ( ! wp_doing_ajax() || ! isset( $_GET['wc-ajax'] ) ) {
			return false;
		}

		$is_update_request = 'update_order_review' === sanitize_key( wp_unslash( $_GET['wc-ajax'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return $is_update_request;
	}

	/**
	 * Render a frontend notice.
	 *
	 * @param string $message Notice message.
	 * @return string
	 */
	private function render_notice( $message ) {
		return sprintf(
			'<div class="tfdc-notice tfdc-notice-error">%s</div>',
			esc_html( $message )
		);
	}
}
