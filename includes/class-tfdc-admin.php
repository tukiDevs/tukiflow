<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin settings page for TukiFlow.
 *
 * Renders a React-powered UI (via @wordpress/components) mounted on
 * #tfdc-admin-root. Settings are read/written through the REST API.
 */
class TFDC_Admin {

	/** @var self|null */
	private static $instance = null;

	/**
	 * Default settings values.
	 *
	 * @var array
	 */
	private static $defaults = array(
		// General.
		'buy_now_enabled'    => true,
		'buy_now_text'       => 'Buy Now',
		'buy_now_position'   => 'after_cart',
		'buy_now_on_loop'    => true,
		'sticky_buy_now'     => 'disabled',
		'buy_now_clear_cart' => false,
		'hide_add_to_cart'   => false,
		// Add to cart goes straight to checkout (1.4.0). A new key: the old `skip_cart` became `hide_add_to_cart`.
		'skip_cart_enabled'  => false,
		// Store-wide.
		'remove_data_on_uninstall' => true,
		// Button style mode: 'theme' uses the theme's button styles, 'custom' applies the values below.
		'button_style'                   => 'theme',
		'loop_same_style'                => true,
		// Default space between Buy Now and Add to cart when no gap is set. Off for stores updated from before 1.3.0, so their layout does not change.
		'default_gap'                    => true,
		// Single product button style.
		'btn_single_bg'                  => '#6f43df',
		'btn_single_bg_hover'            => '#4c27ad',
		'btn_single_color'               => '#ffffff',
		'btn_single_color_hover'         => '#ffffff',
		'btn_single_border_color'        => '#6f43df',
		'btn_single_border_color_hover'  => '#4c27ad',
		'btn_single_border_width'        => '',
		'btn_single_font_size'           => '',
		'btn_single_font_weight'         => '',
		'btn_single_padding_top'         => '',
		'btn_single_padding_right'       => '',
		'btn_single_padding_bottom'      => '',
		'btn_single_padding_left'        => '',
		'btn_single_radius_top_left'     => '',
		'btn_single_radius_top_right'    => '',
		'btn_single_radius_bottom_right' => '',
		'btn_single_radius_bottom_left'  => '',
		'btn_single_gap'                 => '',
		'btn_single_width'               => '',
		'btn_single_width_custom'        => '',
		// Loop / archive button style.
		'btn_loop_bg'                    => '#6f43df',
		'btn_loop_bg_hover'              => '#4c27ad',
		'btn_loop_color'                 => '#ffffff',
		'btn_loop_color_hover'           => '#ffffff',
		'btn_loop_border_color'          => '#6f43df',
		'btn_loop_border_color_hover'    => '#4c27ad',
		'btn_loop_border_width'          => '',
		'btn_loop_font_size'             => '',
		'btn_loop_font_weight'           => '',
		'btn_loop_padding_top'           => '',
		'btn_loop_padding_right'         => '',
		'btn_loop_padding_bottom'        => '',
		'btn_loop_padding_left'          => '',
		'btn_loop_radius_top_left'       => '',
		'btn_loop_radius_top_right'      => '',
		'btn_loop_radius_bottom_right'   => '',
		'btn_loop_radius_bottom_left'    => '',
		'btn_loop_gap'                   => '',
		'btn_loop_width'                 => '',
		'btn_loop_width_custom'          => '',
	);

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
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_head', array( $this, 'print_admin_menu_icon_styles' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_react_admin' ) );
		add_action( 'wp_ajax_tfdc_search_products', array( $this, 'ajax_search_landing_page_products' ) );
		add_action( 'wp_ajax_tfdc_search_coupons', array( $this, 'ajax_search_landing_page_coupons' ) );
		add_filter( 'plugin_action_links_tukiflow-direct-checkout-woocommerce/tukiflow-direct-checkout-woocommerce.php', array( $this, 'add_settings_link' ) );
	}

	/**
	 * Get merged settings (stored + defaults).
	 *
	 * @return array
	 */
	public static function get_settings() {
		$stored   = get_option( 'tfdc_settings', array() );
		$stored   = is_array( $stored ) ? self::migrate_legacy_style( $stored ) : array();
		$settings = wp_parse_args( $stored, self::$defaults );

		if ( ! array_key_exists( 'hide_add_to_cart', $stored ) && ! empty( $stored['skip_cart'] ) ) {
			$settings['hide_add_to_cart'] = true;
		}

		return $settings;
	}

	/**
	 * Get the default settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return self::$defaults;
	}

	/**
	 * Style keys for one button, after the `btn_{context}_` prefix.
	 *
	 * @return string[]
	 */
	public static function style_keys() {
		return array( 'bg', 'bg_hover', 'color', 'color_hover', 'border_color', 'border_color_hover', 'border_width', 'radius_top_left', 'radius_top_right', 'radius_bottom_right', 'radius_bottom_left', 'font_size', 'font_weight', 'padding_top', 'padding_right', 'padding_bottom', 'padding_left', 'width', 'width_custom' );
	}

	/**
	 * Convert padding and radius saved before four-side controls.
	 *
	 * `padding_y` becomes top and bottom, `padding_x` left and right, and
	 * `border_radius` all four corners. Keys already in the new format win.
	 * The output CSS stays the same as before the conversion.
	 *
	 * @param array $stored Stored settings.
	 * @return array Settings without the old keys.
	 */
	public static function migrate_legacy_style( $stored ) {
		$map = array(
			'padding_y'     => array( 'padding_top', 'padding_bottom' ),
			'padding_x'     => array( 'padding_right', 'padding_left' ),
			'border_radius' => array( 'radius_top_left', 'radius_top_right', 'radius_bottom_right', 'radius_bottom_left' ),
		);

		foreach ( array( 'single', 'loop' ) as $ctx ) {
			// Earlier builds wrote `padding:{y} {x}` with 0 for an empty axis.
			$y = $stored[ "btn_{$ctx}_padding_y" ] ?? '';
			$x = $stored[ "btn_{$ctx}_padding_x" ] ?? '';
			if ( '' !== $y && '' === $x ) {
				$stored[ "btn_{$ctx}_padding_x" ] = 0;
			} elseif ( '' === $y && '' !== $x ) {
				$stored[ "btn_{$ctx}_padding_y" ] = 0;
			}

			foreach ( $map as $old => $new_keys ) {
				$old_key = "btn_{$ctx}_{$old}";
				if ( ! array_key_exists( $old_key, $stored ) ) {
					continue;
				}
				foreach ( $new_keys as $new ) {
					if ( ! array_key_exists( "btn_{$ctx}_{$new}", $stored ) ) {
						$stored[ "btn_{$ctx}_{$new}" ] = $stored[ $old_key ];
					}
				}
				unset( $stored[ $old_key ] );
			}
		}

		return $stored;
	}

	/**
	 * Save converted padding and radius values once, so the Customizer, which
	 * reads the option directly, sees them.
	 */
	public static function maybe_migrate_stored_settings() {
		$stored = get_option( 'tfdc_settings', array() );
		if ( ! is_array( $stored ) ) {
			return;
		}

		$migrated = self::migrate_legacy_style( $stored );
		if ( $migrated !== $stored ) {
			update_option( 'tfdc_settings', $migrated );
		}
	}

	/**
	 * Sanitize one setting with the same rules as a full save.
	 *
	 * Used by the Customizer, so both places accept exactly the same values.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Raw value.
	 * @return mixed Sanitized value.
	 */
	public static function sanitize_value( $key, $value ) {
		// Start from the defaults, not the stored option: in the Customizer
		// preview, reading the option runs this sanitizer again.
		$input         = self::$defaults;
		$input[ $key ] = $value;
		$input['_tab'] = 'all';

		$clean = self::get_instance()->sanitize_settings( $input, self::$defaults );

		return array_key_exists( $key, $clean ) ? $clean[ $key ] : null;
	}

	/**
	 * Customizer links that open a Buy Now section on a real store page.
	 *
	 * `product` previews the newest published product (null when the store has
	 * none) and `shop` previews the shop page.
	 *
	 * @param bool $customize True for Customizer URLs, false for the store page URLs.
	 * @return array{product: string|null, shop: string}
	 */
	public static function get_customize_links( $customize = true ) {
		$products = wc_get_products(
			array(
				'status'     => 'publish',
				'visibility' => 'visible',
				'type'       => array( 'simple', 'variable' ),
				'limit'      => 1,
				'orderby'    => 'date',
				'order'      => 'DESC',
			)
		);
		$shop_url    = wc_get_page_permalink( 'shop' );
		$product_url = $products ? get_permalink( $products[0]->get_id() ) : null;
		$shop_url    = $shop_url ? $shop_url : home_url( '/' );

		if ( ! $customize ) {
			return array(
				'product' => $product_url,
				'shop'    => $shop_url,
			);
		}

		return array(
			'product' => $product_url ? self::customize_url( $product_url, TFDC_Customizer::SECTION_PRODUCT ) : null,
			'shop'    => self::customize_url( $shop_url, TFDC_Customizer::SECTION_SHOP ),
		);
	}

	/**
	 * Customizer URL that previews a page with a Buy Now section open.
	 *
	 * @param string $preview_url Store page to preview.
	 * @param string $section     Section to open.
	 * @return string
	 */
	private static function customize_url( $preview_url, $section ) {
		return add_query_arg(
			array(
				'autofocus[section]' => $section,
				'url'                => rawurlencode( $preview_url ),
				'return'             => rawurlencode( self::screen_url( 'tukiflow-buy-now' ) ),
			),
			admin_url( 'customize.php' )
		);
	}

	/**
	 * Admin screens, keyed by page slug.
	 *
	 * Every screen is a WordPress submenu page rendered by the same React app,
	 * so the WordPress menu is the navigation and each screen has its own URL.
	 *
	 * @return array<string, array{screen: string, title: string}>
	 */
	public static function get_screens() {
		$screens = array(
			'tukiflow'               => array(
				'screen' => 'home',
				'title'  => __( 'Home', 'tukiflow-direct-checkout-woocommerce' ),
			),
			'tukiflow-landing-pages' => array(
				'screen' => 'landing-pages',
				'title'  => __( 'Landing pages', 'tukiflow-direct-checkout-woocommerce' ),
			),
			'tukiflow-buy-now'       => array(
				'screen' => 'buy-now',
				'title'  => __( 'Buy Now', 'tukiflow-direct-checkout-woocommerce' ),
			),
			'tukiflow-analytics'     => array(
				'screen' => 'analytics',
				'title'  => __( 'Analytics', 'tukiflow-direct-checkout-woocommerce' ),
			),
			'tukiflow-settings'      => array(
				'screen' => 'settings',
				'title'  => __( 'Settings', 'tukiflow-direct-checkout-woocommerce' ),
			),
		);

		/**
		 * Filters the TukiFlow admin screens, in menu order.
		 *
		 * Keys are page slugs. Each screen needs a `screen` name, which the
		 * admin app renders through the `tukiflow.admin.screens` JS filter,
		 * and a menu `title`.
		 *
		 * @since 1.3.0
		 *
		 * @param array<string, array{screen: string, title: string}> $screens Screens keyed by page slug.
		 */
		$filtered = apply_filters( 'tfdc_admin_screens', $screens );
		if ( ! is_array( $filtered ) ) {
			return $screens;
		}

		$valid = array();
		foreach ( $filtered as $slug => $screen ) {
			$slug = sanitize_key( $slug );
			if ( '' === $slug || ! is_array( $screen ) || empty( $screen['screen'] ) || empty( $screen['title'] ) ) {
				continue;
			}

			$valid[ $slug ] = array(
				'screen' => sanitize_key( $screen['screen'] ),
				'title'  => wp_strip_all_tags( (string) $screen['title'] ),
			);
		}

		// The home screen is the menu's first page and must always exist.
		return isset( $valid['tukiflow'] ) ? $valid : $screens;
	}

	/**
	 * Get the URL of an admin screen.
	 *
	 * @param string $slug Page slug from get_screens().
	 * @param array  $args Extra query arguments.
	 * @return string
	 */
	public static function screen_url( $slug, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Register the TukiFlow menu and its screens.
	 */
	public function add_menu() {
		add_menu_page(
			__( 'TukiFlow', 'tukiflow-direct-checkout-woocommerce' ),
			__( 'TukiFlow', 'tukiflow-direct-checkout-woocommerce' ),
			'manage_options',
			'tukiflow',
			array( $this, 'render_app' ),
			TFDC_URL . 'assets/tukiflow-icon.svg',
			56
		);

		foreach ( self::get_screens() as $slug => $screen ) {
			add_submenu_page(
				'tukiflow',
				/* translators: %s: admin screen name. */
				sprintf( __( '%s ‹ TukiFlow', 'tukiflow-direct-checkout-woocommerce' ), $screen['title'] ),
				$screen['title'],
				'manage_options',
				$slug,
				array( $this, 'render_app' )
			);
		}
	}

	/**
	 * Keep the branded menu icon aligned with WordPress admin menu sizing.
	 */
	public function print_admin_menu_icon_styles() {
		?>
		<style>
			#adminmenu .toplevel_page_tukiflow .wp-menu-image img {
				border-radius: 0;
				box-shadow: none;
				box-sizing: border-box;
				height: auto;
				object-fit: contain;
				padding-top: 8px;
				width: 22px;
				opacity: 1 !important;
			}
		</style>
		<?php
	}

	/**
	 * Enqueue the React admin bundle on the TukiFlow settings page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_react_admin( $hook ) {
		$slug = $this->get_current_screen_slug();
		if ( ! $slug ) {
			return;
		}

		$asset_file = TFDC_DIR . 'assets/admin/index.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			// Build hasn't run yet — show a notice and bail.
			add_action( 'admin_notices', function () {
				echo '<div class="notice notice-error"><p>';
				echo esc_html__( 'TukiFlow: admin build missing. Run `npm run build:admin` to generate assets/admin/.', 'tukiflow-direct-checkout-woocommerce' );
				echo '</p></div>';
			} );
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			'tfdc-admin',
			TFDC_URL . 'assets/admin/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_set_script_translations( 'tfdc-admin', 'tukiflow-direct-checkout-woocommerce', TFDC_DIR . 'languages' );

		if ( file_exists( TFDC_DIR . 'assets/admin/index.css' ) ) {
			wp_enqueue_style(
				'tfdc-admin',
				TFDC_URL . 'assets/admin/index.css',
				array( 'wp-components' ),
				$asset['version']
			);
			// Right-to-left admins get the mirrored build (index-rtl.css).
			wp_style_add_data( 'tfdc-admin', 'rtl', 'replace' );
		}

		$screens = self::get_screens();
		$screen  = $screens[ $slug ]['screen'];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing between admin screens.
		if ( 'landing-pages' === $screen && isset( $_GET['action'] ) && 'new' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) {
			$screen = 'create-landing-page';
		}

		$urls = array();
		$menu = array();
		foreach ( $screens as $screen_slug => $config ) {
			$urls[ $config['screen'] ] = self::screen_url( $screen_slug );
			$menu[]                    = array(
				'screen' => $config['screen'],
				'title'  => $config['title'],
				'url'    => $urls[ $config['screen'] ],
			);
		}
		$urls['create-landing-page'] = self::screen_url( 'tukiflow-landing-pages', array( 'action' => 'new' ) );

		wp_localize_script(
			'tfdc-admin',
			'tfdcAdminData',
			array(
				'screen'             => $screen,
				'urls'               => $urls,
				'menu'               => $menu,
				/**
				 * Filters the help links shown in the TukiFlow admin header.
				 *
				 * @since 1.3.0
				 *
				 * @param array $links Links with `label`, `url` and optional `icon` (`docs`, `support` or `review`) keys.
				 */
				'helpLinks'          => apply_filters(
					'tfdc_admin_help_links',
					array(
						array(
							'label' => __( 'Docs', 'tukiflow-direct-checkout-woocommerce' ),
							'url'   => 'https://tukidevs.com/docs/tukiflow/',
							'icon'  => 'docs',
						),
						array(
							'label' => __( 'Support', 'tukiflow-direct-checkout-woocommerce' ),
							'url'   => 'https://wordpress.org/support/plugin/tukiflow-direct-checkout-woocommerce/',
							'icon'  => 'support',
						),
						array(
							'label' => __( 'Review us', 'tukiflow-direct-checkout-woocommerce' ),
							'url'   => 'https://wordpress.org/support/plugin/tukiflow-direct-checkout-woocommerce/reviews/#new-post',
							'icon'  => 'review',
						),
					)
				),
				'version'            => TFDC_VER,
				'settings'           => self::get_settings(),
				'home'               => 'home' === $screen ? TFDC_Admin_Home::get_data() : null,
				'customize'          => 'buy-now' === $screen && current_user_can( 'customize' ) ? self::get_customize_links() : null,
				'apiUrl'             => rest_url( 'tukiflow/v1/settings' ),
				'landingPagesUrl'    => rest_url( 'tukiflow/v1/landing-pages' ),
				'homeDismissUrl'     => rest_url( 'tukiflow/v1/home/dismiss' ),
				'ajaxUrl'            => admin_url( 'admin-ajax.php' ),
				'wcSearchNonce'      => wp_create_nonce( 'search-products' ),
				'couponSearchNonce'  => wp_create_nonce( TFDC_Landing_Checkout::COUPON_SEARCH_NONCE_ACTION ),
				'wpNonce'            => wp_create_nonce( 'wp_rest' ),
				'pro'                => tfdc_pro_admin_data(),
				'preselectedProduct' => 'create-landing-page' === $screen ? $this->get_preselected_product() : null,
				'milestone'          => $this->get_milestone(),
				'siteUrl'            => home_url( '/' ),
				'brand'              => array(
					'logoUrl' => TFDC_URL . 'assets/tukiflow-icon.svg',
				),
			)
		);
	}

	/**
	 * The product the Create landing page screen opens with, from `product_id`
	 * (the product screens link there with it).
	 *
	 * @since 1.4.0
	 *
	 * @return array|null Product in the same shape as a product search result, or null.
	 */
	private function get_preselected_product() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: only preselects a product in the form.
		$product_id = isset( $_GET['product_id'] ) ? absint( wp_unslash( $_GET['product_id'] ) ) : 0;
		$product    = $product_id ? wc_get_product( $product_id ) : null;

		if ( ! TFDC_Product_Settings::can_create_landing_page( $product ) ) {
			return null;
		}

		return $this->format_search_product( $product );
	}

	/**
	 * The one-time notice after the store's 25th paid TukiFlow order.
	 *
	 * Shown on TukiFlow screens only, until the user closes it, and never
	 * while an add-on reports its features active.
	 *
	 * @since 1.4.0
	 *
	 * @return array|null `count`, `dismissId` and `url`, or null.
	 */
	private function get_milestone() {
		if ( tfdc_addon_features_active() || ! current_user_can( 'manage_options' ) ) {
			return null;
		}

		if ( TFDC_Admin_Home::is_dismissed( TFDC_Order_Source::MILESTONE_DISMISS ) || ! TFDC_Order_Source::reached_milestone() ) {
			return null;
		}

		return array(
			'count'     => TFDC_Order_Source::MILESTONE,
			'dismissId' => TFDC_Order_Source::MILESTONE_DISMISS,
		);
	}

	/**
	 * Get the TukiFlow screen slug for the current admin request.
	 *
	 * @return string Page slug, or an empty string outside TukiFlow screens.
	 */
	private function get_current_screen_slug() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		return array_key_exists( $page, self::get_screens() ) ? $page : '';
	}

	/**
	 * Render the mount point shared by every TukiFlow admin screen.
	 */
	public function render_app() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'tukiflow-direct-checkout-woocommerce' ) );
		}
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline screen-reader-text"><?php esc_html_e( 'TukiFlow', 'tukiflow-direct-checkout-woocommerce' ); ?></h1>
			<div id="tfdc-admin-root" class="tfdc-app"></div>
		</div>
		<?php
	}

	/**
	 * AJAX product search for the landing page popup.
	 *
	 * Keeps WooCommerce's native search behavior while avoiding shared
	 * WooCommerce AJAX hooks that third-party plugins can alter.
	 */
	public function ajax_search_landing_page_products() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Insufficient permissions.', 'tukiflow-direct-checkout-woocommerce' ),
				),
				403
			);
		}

		check_ajax_referer( 'search-products', 'security' );

		$term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
		$term = trim( $term );

		if ( '' === $term ) {
			wp_send_json( array() );
		}

		$product_ids = $this->search_landing_page_products( $term );
		$results     = array();

		foreach ( $product_ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! TFDC_Landing_Checkout::is_selectable_product( $product ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				continue;
			}

			// Admins can buy drafts, shoppers cannot: offer published products only.
			$listed = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
			if ( ! $listed || 'publish' !== $listed->get_status() ) {
				continue;
			}

			$results[] = $this->format_search_product( $product );
		}

		wp_send_json( $results );
	}

	/**
	 * A product as the Create landing page screen lists it.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	private function format_search_product( $product ) {
		$variations = array();
		foreach ( TFDC_Variations::get_variation_labels( $product ) as $id => $label ) {
			$variations[] = array(
				'id'    => $id,
				'label' => wp_strip_all_tags( $label ),
			);
		}

		if ( $product->is_type( 'variable' ) ) {
			$regular = $this->get_formatted_product_price( $product->get_variation_regular_price( 'min' ) );
			$sale    = '';
			if ( $product->is_on_sale() ) {
				$sale = $this->get_formatted_product_price( $product->get_variation_sale_price( 'min' ) );
			}
		} else {
			$regular = $this->get_formatted_product_price( $product->get_regular_price() );
			$sale    = $this->get_formatted_product_price( $product->get_sale_price() );
		}

		return array(
			'id'            => (string) $product->get_id(),
			'name'          => wp_strip_all_tags( $product->get_formatted_name() ),
			'image'         => $this->get_product_image_url( $product ),
			'regular_price' => $regular,
			'sale_price'    => $sale,
			'type'          => $product->get_type(),
			'variations'    => $variations,
		);
	}

	/**
	 * AJAX coupon search for landing-page selectors.
	 *
	 * The query is constrained to published WooCommerce coupons and returns a
	 * limited result set. Cart-dependent validity remains a runtime concern.
	 */
	public function ajax_search_landing_page_coupons() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Insufficient permissions.', 'tukiflow-direct-checkout-woocommerce' ),
				),
				403
			);
		}

		check_ajax_referer( TFDC_Landing_Checkout::COUPON_SEARCH_NONCE_ACTION, 'security' );

		$term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
		$term = trim( $term );

		if ( '' === $term ) {
			wp_send_json( array() );
		}

		$query = new WP_Query(
			array(
				'post_type'              => 'shop_coupon',
				'post_status'            => 'publish',
				's'                      => $term,
				'posts_per_page'         => 20,
				'fields'                 => 'ids',
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);

		$results = array();
		foreach ( $query->posts as $coupon_id ) {
			if ( is_wp_error( TFDC_Landing_Checkout::get_selectable_coupon( $coupon_id ) ) ) {
				continue;
			}

			$coupon_data = TFDC_Landing_Checkout::get_coupon_admin_data( $coupon_id );
			if ( $coupon_data ) {
				$results[] = $coupon_data;
			}
		}

		wp_send_json( $results );
	}

	/**
	 * Search products for the landing page modal.
	 *
	 * Uses WooCommerce's native product datastore first, then falls back to a
	 * simple WordPress product query if another plugin causes the datastore
	 * search to return no matches unexpectedly.
	 *
	 * @param string $term Search term.
	 * @return int[]
	 */
	private function search_landing_page_products( $term ) {
		$product_ids = array();
		$data_store  = WC_Data_Store::load( 'product' );

		if ( is_object( $data_store ) && method_exists( $data_store, 'search_products' ) ) {
			$product_ids = $data_store->search_products( $term, '', true, true, 30 );
		}

		if ( ! empty( $product_ids ) ) {
			return array_values( array_unique( array_map( 'absint', $product_ids ) ) );
		}

		$fallback_query = new WP_Query(
			array(
				'post_type'              => array( 'product', 'product_variation' ),
				'post_status'            => array_keys( get_post_stati() ),
				's'                      => $term,
				'posts_per_page'         => 30,
				'fields'                 => 'ids',
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( empty( $fallback_query->posts ) ) {
			return array();
		}

		return array_values( array_unique( array_map( 'absint', $fallback_query->posts ) ) );
	}

	/**
	 * Get a product thumbnail URL, falling back to the parent product for variations.
	 *
	 * @param WC_Product $product Product object.
	 * @return string
	 */
	private function get_product_image_url( $product ) {
		$image_id = $product->get_image_id();

		if ( ! $image_id && $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent ) {
				$image_id = $parent->get_image_id();
			}
		}

		return $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';
	}

	/**
	 * Format a raw WooCommerce price for admin display.
	 *
	 * @param string $price Raw product price.
	 * @return string
	 */
	private function get_formatted_product_price( $price ) {
		if ( '' === $price || null === $price ) {
			return '';
		}

		$formatted_price = html_entity_decode(
			wp_strip_all_tags( wc_price( wc_format_decimal( $price ) ) ),
			ENT_QUOTES,
			get_bloginfo( 'charset' )
		);

		$formatted_price = preg_replace( '/\x{00A0}+/u', '', $formatted_price );

		return is_string( $formatted_price ) ? trim( $formatted_price ) : '';
	}

	/**
	 * Sanitize settings before saving.
	 *
	 * When `_tab` is 'all' (REST API path), every field is processed at once.
	 * When `_tab` is a specific tab key, only that tab's fields are updated
	 * and all other stored values are preserved (legacy Settings API path).
	 *
	 * @param array      $input Raw input.
	 * @param array|null $base  Values for fields not in the input. Defaults to the stored settings.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( $input, $base = null ) {
		$clean = null === $base ? self::get_settings() : $base;
		$tab   = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : 'general';

		if ( 'all' === $tab ) {
			$clean = $this->sanitize_general( $input, $clean );
			$clean = $this->sanitize_button_style( $input, $clean );
			return $clean;
		}

		switch ( $tab ) {
			case 'general':
				$clean = $this->sanitize_general( $input, $clean );
				break;
			case 'button-style':
				$clean = $this->sanitize_button_style( $input, $clean );
				break;
		}

		return $clean;
	}

	// -------------------------------------------------------------------------
	// Private sanitization helpers
	// -------------------------------------------------------------------------

	/**
	 * @param array $input
	 * @param array $clean
	 * @return array
	 */
	private function sanitize_general( $input, $clean ) {
		unset( $clean['skip_cart'] );
		$allowed_sticky_modes = array( 'disabled', 'mobile', 'all' );

		$clean['buy_now_enabled']  = ! empty( $input['buy_now_enabled'] );
		$clean['buy_now_text']     = isset( $input['buy_now_text'] ) ? sanitize_text_field( $input['buy_now_text'] ) : 'Buy Now';
		$clean['buy_now_position'] = in_array( $input['buy_now_position'] ?? '', array( 'after_cart', 'before_cart' ), true )
			? $input['buy_now_position']
			: 'after_cart';
		$clean['buy_now_on_loop']    = ! empty( $input['buy_now_on_loop'] );
		$clean['sticky_buy_now']     = in_array( $input['sticky_buy_now'] ?? '', $allowed_sticky_modes, true )
			? $input['sticky_buy_now']
			: 'disabled';
		$clean['buy_now_clear_cart'] = ! empty( $input['buy_now_clear_cart'] );
		$clean['hide_add_to_cart']   = ! empty( $input['hide_add_to_cart'] );
		$clean['skip_cart_enabled']  = ! empty( $input['skip_cart_enabled'] );

		if ( array_key_exists( 'remove_data_on_uninstall', $input ) ) {
			$clean['remove_data_on_uninstall'] = ! empty( $input['remove_data_on_uninstall'] );
		}

		return $clean;
	}

	/**
	 * @param array $input
	 * @param array $clean
	 * @return array
	 */
	private function sanitize_button_style( $input, $clean ) {
		$allowed_weights = array( '', '400', '500', '600', '700' );
		$allowed_widths  = array( '', 'auto', 'fit-content', 'full', 'custom' );

		if ( array_key_exists( 'button_style', $input ) ) {
			$clean['button_style'] = 'custom' === $input['button_style'] ? 'custom' : 'theme';
		}
		if ( array_key_exists( 'loop_same_style', $input ) ) {
			$clean['loop_same_style'] = ! empty( $input['loop_same_style'] );
		}

		foreach ( array( 'single', 'loop' ) as $ctx ) {
			$p = "btn_{$ctx}_";

			$clean["{$p}bg"]                 = sanitize_hex_color( $input["{$p}bg"] ?? '' ) ?? '';
			$clean["{$p}bg_hover"]           = sanitize_hex_color( $input["{$p}bg_hover"] ?? '' ) ?? '';
			$clean["{$p}color"]              = sanitize_hex_color( $input["{$p}color"] ?? '' ) ?? '';
			$clean["{$p}color_hover"]        = sanitize_hex_color( $input["{$p}color_hover"] ?? '' ) ?? '';
			$clean["{$p}border_color"]       = sanitize_hex_color( $input["{$p}border_color"] ?? '' ) ?? '';
			$clean["{$p}border_color_hover"] = sanitize_hex_color( $input["{$p}border_color_hover"] ?? '' ) ?? '';

			foreach ( array( 'border_width', 'font_size', 'gap', 'padding_top', 'padding_right', 'padding_bottom', 'padding_left', 'radius_top_left', 'radius_top_right', 'radius_bottom_right', 'radius_bottom_left' ) as $key ) {
				$clean[ $p . $key ] = '' !== ( $input[ $p . $key ] ?? '' ) ? absint( $input[ $p . $key ] ) : '';
			}

			$clean["{$p}font_weight"]  = in_array( $input["{$p}font_weight"] ?? '', $allowed_weights, true )
				? $input["{$p}font_weight"]
				: '';
			$clean["{$p}width"]        = in_array( $input["{$p}width"] ?? '', $allowed_widths, true )
				? $input["{$p}width"]
				: '';
			$clean["{$p}width_custom"] = self::sanitize_css_dimension( $input["{$p}width_custom"] ?? '' );
		}

		return $clean;
	}

	/**
	 * Sanitize a CSS dimension value (e.g. 200px, 50%, 2rem).
	 *
	 * @param string $value Raw value.
	 * @return string Sanitized value or empty string if invalid.
	 */
	private static function sanitize_css_dimension( $value ) {
		$value = trim( sanitize_text_field( $value ) );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '/^[\d.]+(px|em|rem|%|vh|vw|vmin|vmax|ch|ex|cm|mm|in|pt|pc)?$/i', $value ) ) {
			return $value;
		}
		return '';
	}

	/**
	 * Add "Settings" link on the plugins list page.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function add_settings_link( $links ) {
		$settings_link = '<a href="' . esc_url( self::screen_url( 'tukiflow-settings' ) ) . '">' . __( 'Settings', 'tukiflow-direct-checkout-woocommerce' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
}
