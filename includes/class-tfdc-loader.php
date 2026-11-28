<?php
defined( 'ABSPATH' ) || exit;

/**
 * Main plugin loader — singleton bootstrap.
 */
class TFDC_Loader {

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
	 * Constructor — runs once.
	 */
	private function __construct() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'wc_missing_notice' ) );
			add_action( 'admin_menu', array( $this, 'register_wc_missing_page' ) );
			return;
		}

		$this->load_files();
		$this->init_hooks();
	}

	/**
	 * Require all plugin files.
	 */
	private function load_files() {
		// Includes.
		require_once TFDC_DIR . 'includes/class-tfdc-cart-service.php';
		require_once TFDC_DIR . 'includes/class-tfdc-variations.php';
		require_once TFDC_DIR . 'includes/class-tfdc-landing-variations.php';
		require_once TFDC_DIR . 'includes/class-tfdc-order-source.php';
		require_once TFDC_DIR . 'includes/class-tfdc-skip-cart.php';
		require_once TFDC_DIR . 'includes/class-tfdc-shortcode.php';
		require_once TFDC_DIR . 'includes/class-tfdc-admin.php';
		require_once TFDC_DIR . 'includes/class-tfdc-admin-home.php';
		require_once TFDC_DIR . 'includes/class-tfdc-buy-now.php';
		require_once TFDC_DIR . 'includes/class-tfdc-customizer.php';
		require_once TFDC_DIR . 'includes/class-tfdc-product-settings.php';
		require_once TFDC_DIR . 'includes/class-tfdc-landing-checkout.php';

		// REST API.
		require_once TFDC_DIR . 'includes/api/class-tfdc-endpoint-base.php';
		require_once TFDC_DIR . 'includes/api/class-tfdc-endpoint-settings.php';
		require_once TFDC_DIR . 'includes/api/class-tfdc-endpoint-landing-pages.php';
		require_once TFDC_DIR . 'includes/api/class-tfdc-endpoint-home.php';
		require_once TFDC_DIR . 'includes/api/class-tfdc-api.php';
	}

	/**
	 * Register hooks.
	 */
	private function init_hooks() {
		// Shortcode.
		TFDC_Shortcode::get_instance();

		// REST API.
		TFDC_Api::get_instance();

		// Native checkout landing pages.
		TFDC_Landing_Checkout::get_instance();

		// Variable products on landing pages and [tukiflow] pages.
		TFDC_Landing_Variations::get_instance();

		// Tag orders that came through TukiFlow.
		TFDC_Order_Source::get_instance();

		// Add to cart goes straight to checkout.
		TFDC_Skip_Cart::get_instance();

		// Admin settings and AJAX handlers.
		if ( is_admin() || wp_doing_ajax() ) {
			TFDC_Admin::get_instance();
		}

		// Product-level settings.
		TFDC_Product_Settings::get_instance();

		// Buy Now buttons.
		TFDC_Buy_Now::get_instance();

		// Buy Now section in the Customizer.
		TFDC_Customizer::get_instance();

		// Convert two-value padding and radius saved by earlier builds.
		add_action( 'init', array( 'TFDC_Admin', 'maybe_migrate_stored_settings' ), 1 );
	}

	/**
	 * Notice when WooCommerce is not active.
	 *
	 * Shown only on the Dashboard and Plugins screens, where an administrator
	 * can act on it, instead of on every admin page.
	 */
	public function wc_missing_notice() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->base, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<?php $this->render_wc_missing_message(); ?>
		</div>
		<?php
	}

	/**
	 * Keep TukiFlow's admin links working while WooCommerce is off.
	 *
	 * The page is not in the menu. Bookmarks and links to TukiFlow screens show
	 * what is needed instead of a permission error.
	 */
	public function register_wc_missing_page() {
		$slugs = array( 'tukiflow', 'tukiflow-landing-pages', 'tukiflow-buy-now', 'tukiflow-analytics', 'tukiflow-settings' );
		foreach ( $slugs as $slug ) {
			add_submenu_page(
				'options.php',
				__( 'TukiFlow', 'tukiflow-direct-checkout-woocommerce' ),
				__( 'TukiFlow', 'tukiflow-direct-checkout-woocommerce' ),
				'manage_options',
				$slug,
				array( $this, 'render_wc_missing_page' )
			);
		}
	}

	/**
	 * TukiFlow screen shown while WooCommerce is off.
	 */
	public function render_wc_missing_page() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'TukiFlow', 'tukiflow-direct-checkout-woocommerce' ); ?></h1>
			<div class="card">
				<?php $this->render_wc_missing_message(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Explain what is paused and offer the next step for this site.
	 */
	private function render_wc_missing_message() {
		$plugin    = 'woocommerce/woocommerce.php';
		$installed = file_exists( WP_PLUGIN_DIR . '/' . $plugin );
		$url       = '';
		$label     = '';

		if ( $installed ) {
			if ( current_user_can( 'activate_plugin', $plugin ) ) {
				$url   = wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'activate',
							'plugin' => $plugin,
						),
						self_admin_url( 'plugins.php' )
					),
					'activate-plugin_' . $plugin
				);
				$label = __( 'Turn on WooCommerce', 'tukiflow-direct-checkout-woocommerce' );
			}
		} elseif ( current_user_can( 'install_plugins' ) ) {
			$url   = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'install-plugin',
						'plugin' => 'woocommerce',
					),
					self_admin_url( 'update.php' )
				),
				'install-plugin_woocommerce'
			);
			$label = __( 'Install WooCommerce', 'tukiflow-direct-checkout-woocommerce' );
		}
		?>
		<p>
			<?php if ( $installed ) : ?>
				<strong><?php esc_html_e( 'WooCommerce is turned off, so TukiFlow is paused.', 'tukiflow-direct-checkout-woocommerce' ); ?></strong>
				<?php esc_html_e( 'Turn it back on and your Buy Now buttons and landing pages work again.', 'tukiflow-direct-checkout-woocommerce' ); ?>
			<?php else : ?>
				<strong><?php esc_html_e( 'TukiFlow runs on WooCommerce.', 'tukiflow-direct-checkout-woocommerce' ); ?></strong>
				<?php esc_html_e( 'Install WooCommerce and your Buy Now buttons and landing pages work again.', 'tukiflow-direct-checkout-woocommerce' ); ?>
			<?php endif; ?>
			<?php esc_html_e( 'Your settings are still here.', 'tukiflow-direct-checkout-woocommerce' ); ?>
		</p>
		<?php if ( $url ) : ?>
			<p><a class="button button-primary" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a></p>
		<?php endif; ?>
		<?php
	}
}
