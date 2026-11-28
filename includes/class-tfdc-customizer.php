<?php
defined( 'ABSPATH' ) || exit;

/**
 * Buy Now section in the Customizer.
 *
 * Edits the same `tfdc_settings` option as the admin screen, one key per
 * Customizer setting, so neither place keeps a copy of the other's values.
 * Style changes re-render only the Buy Now stylesheet in the preview.
 */
class TFDC_Customizer {

	/**
	 * Customizer panel ID.
	 */
	const PANEL = 'tfdc_buy_now';

	/**
	 * Section for the product page button and the sticky bar.
	 */
	const SECTION_PRODUCT = 'tfdc_buy_now_product';

	/**
	 * Section for shop and category page buttons.
	 */
	const SECTION_SHOP = 'tfdc_buy_now_shop';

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
		add_action( 'customize_register', array( $this, 'register' ) );
		// Late, after themes such as Astra move the WooCommerce panel.
		add_action( 'customize_register', array( $this, 'place_panel' ), 1000 );
		add_action( 'customize_controls_enqueue_scripts', array( $this, 'enqueue_controls' ) );
		add_action( 'customize_preview_init', array( $this, 'enqueue_preview' ) );
	}

	/**
	 * Register the panel, sections, settings, controls and stylesheet partial.
	 *
	 * @param WP_Customize_Manager $wp_customize Customizer manager.
	 */
	public function register( $wp_customize ) {
		require_once TFDC_DIR . 'includes/class-tfdc-customize-controls.php';

		$wp_customize->add_panel(
			self::PANEL,
			array(
				'title'    => __( 'Buy Now', 'tukiflow-direct-checkout-woocommerce' ),
				'priority' => 205,
			)
		);
		$wp_customize->add_section(
			self::SECTION_PRODUCT,
			array(
				'title'       => __( 'Product page', 'tukiflow-direct-checkout-woocommerce' ),
				'description' => __( 'The button next to Add to cart, also used in the sticky Buy Now bar.', 'tukiflow-direct-checkout-woocommerce' ),
				'panel'       => self::PANEL,
			)
		);
		$wp_customize->add_section(
			self::SECTION_SHOP,
			array(
				'title'       => __( 'Shop pages', 'tukiflow-direct-checkout-woocommerce' ),
				'description' => __( 'The button on product cards in your shop, category and tag pages.', 'tukiflow-direct-checkout-woocommerce' ),
				'panel'       => self::PANEL,
			)
		);

		// Button text, style mode and "same style" change which controls show, so they reload the preview.
		$this->add_setting( $wp_customize, 'buy_now_text', 'refresh' );
		$this->add_setting( $wp_customize, 'button_style', 'refresh' );
		$this->add_setting( $wp_customize, 'loop_same_style', 'refresh' );

		$style_choices = array(
			'theme'  => __( 'Match my theme', 'tukiflow-direct-checkout-woocommerce' ),
			'custom' => __( 'Custom', 'tukiflow-direct-checkout-woocommerce' ),
		);

		foreach ( array( self::SECTION_PRODUCT, self::SECTION_SHOP ) as $section ) {
			$wp_customize->add_control(
				"tfdc_text_{$section}",
				array(
					'label'       => __( 'Button text', 'tukiflow-direct-checkout-woocommerce' ),
					'description' => __( 'Used on every page. Products with their own button text keep it.', 'tukiflow-direct-checkout-woocommerce' ),
					'section'     => $section,
					'settings'    => $this->setting_id( 'buy_now_text' ),
					'type'        => 'text',
				)
			);
			$wp_customize->add_control(
				new TFDC_Customize_Segmented_Control(
					$wp_customize,
					"tfdc_style_{$section}",
					array(
						'label'       => __( 'Style', 'tukiflow-direct-checkout-woocommerce' ),
						'description' => __( 'Applies to all Buy Now buttons.', 'tukiflow-direct-checkout-woocommerce' ),
						'section'     => $section,
						'settings'    => $this->setting_id( 'button_style' ),
						'choices'     => $style_choices,
					)
				)
			);
		}

		$wp_customize->add_control(
			new TFDC_Customize_Toggle_Control(
				$wp_customize,
				$this->setting_id( 'loop_same_style' ),
				array(
					'label'           => __( 'Same style as the product page', 'tukiflow-direct-checkout-woocommerce' ),
					'description'     => __( 'Turn off to design this button separately.', 'tukiflow-direct-checkout-woocommerce' ),
					'section'         => self::SECTION_SHOP,
					'active_callback' => array( $this, 'is_custom_style' ),
				)
			)
		);

		$partial_settings = array_merge(
			$this->add_design_control( $wp_customize, 'single', self::SECTION_PRODUCT, array( $this, 'is_custom_style' ) ),
			$this->add_design_control( $wp_customize, 'loop', self::SECTION_SHOP, array( $this, 'is_separate_loop_style' ) )
		);

		// The gap applies in both style modes, so it sits outside the design controls.
		$settings = TFDC_Admin::get_settings();
		$empty    = empty( $settings['default_gap'] )
			? __( 'Leave empty to keep your theme’s spacing.', 'tukiflow-direct-checkout-woocommerce' )
			: __( 'Leave empty for the default (about 8px).', 'tukiflow-direct-checkout-woocommerce' );
		$gaps     = array(
			'single' => array( self::SECTION_PRODUCT, __( 'Between Buy Now and Add to cart.', 'tukiflow-direct-checkout-woocommerce' ) . ' ' . $empty ),
			'loop'   => array( self::SECTION_SHOP, __( 'Between Buy Now and Add to cart on product cards.', 'tukiflow-direct-checkout-woocommerce' ) . ' ' . $empty ),
		);
		foreach ( $gaps as $ctx => $gap ) {
			$partial_settings[] = $this->add_setting( $wp_customize, "btn_{$ctx}_gap", 'postMessage' );
			$wp_customize->add_control(
				new TFDC_Customize_Number_Control(
					$wp_customize,
					$this->setting_id( "btn_{$ctx}_gap" ),
					array(
						'label'       => __( 'Space from Add to cart', 'tukiflow-direct-checkout-woocommerce' ),
						'description' => $gap[1],
						'section'     => $gap[0],
						'input_attrs' => array(
							'min' => 0,
							'max' => 80,
						),
					)
				)
			);
		}

		if ( isset( $wp_customize->selective_refresh ) ) {
			$wp_customize->selective_refresh->add_partial(
				'tfdc_buy_now_css',
				array(
					'selector'            => '#tfdc-buy-now-inline-css',
					'settings'            => $partial_settings,
					'container_inclusive' => false,
					'render_callback'     => array( TFDC_Buy_Now::get_instance(), 'get_button_css' ),
				)
			);
		}
	}

	/**
	 * Show the Buy Now panel right after the WooCommerce panel.
	 *
	 * @param WP_Customize_Manager $wp_customize Customizer manager.
	 */
	public function place_panel( $wp_customize ) {
		$woocommerce = $wp_customize->get_panel( 'woocommerce' );
		$buy_now     = $wp_customize->get_panel( self::PANEL );

		if ( $woocommerce && $buy_now ) {
			$buy_now->priority = (int) $woocommerce->priority + 1;
		}
	}

	/**
	 * Load the scripts and styles for the Buy Now controls.
	 */
	public function enqueue_controls() {
		wp_enqueue_style( 'tfdc-customize-controls', TFDC_URL . 'assets/customizer/controls.css', array(), TFDC_VER );
		wp_enqueue_script( 'tfdc-customize-controls', TFDC_URL . 'assets/customizer/controls.js', array( 'customize-controls', 'jquery' ), TFDC_VER, true );

		$links = TFDC_Admin::get_customize_links( false );
		wp_localize_script(
			'tfdc-customize-controls',
			'tfdcCustomize',
			array(
				'sections'    => array(
					'product' => self::SECTION_PRODUCT,
					'shop'    => self::SECTION_SHOP,
				),
				'previewUrls' => array(
					'product' => $links['product'],
					'shop'    => $links['shop'],
				),
			)
		);
	}

	/**
	 * Load the preview script that reports the kind of page shown.
	 */
	public function enqueue_preview() {
		wp_enqueue_script( 'tfdc-customize-preview', TFDC_URL . 'assets/customizer/preview.js', array( 'customize-preview' ), TFDC_VER, true );
	}

	/**
	 * Whether the custom button style is selected in the current Customizer state.
	 *
	 * @return bool
	 */
	public function is_custom_style() {
		return 'custom' === $this->current( 'button_style' );
	}

	/**
	 * Whether shop page buttons have their own style.
	 *
	 * @return bool
	 */
	public function is_separate_loop_style() {
		return $this->is_custom_style() && ! $this->current( 'loop_same_style' );
	}

	/**
	 * Add the design control and its settings for one button context.
	 *
	 * @param WP_Customize_Manager $wp_customize    Customizer manager.
	 * @param string               $ctx             'single' or 'loop'.
	 * @param string               $section         Section ID.
	 * @param callable             $active_callback When the control shows.
	 * @return string[] Setting IDs, for the stylesheet partial.
	 */
	private function add_design_control( $wp_customize, $ctx, $section, $active_callback ) {
		$defaults = TFDC_Admin::get_defaults();
		$settings = array();
		$values   = array();

		foreach ( TFDC_Admin::style_keys() as $key ) {
			$settings[ $key ] = $this->add_setting( $wp_customize, "btn_{$ctx}_{$key}", 'postMessage' );
			$values[ $key ]   = $defaults[ "btn_{$ctx}_{$key}" ];
		}

		$wp_customize->add_control(
			new TFDC_Customize_Button_Design_Control(
				$wp_customize,
				"tfdc_design_{$ctx}",
				array(
					'section'         => $section,
					'settings'        => $settings,
					'defaults'        => $values,
					'active_callback' => $active_callback,
				)
			)
		);

		return array_values( $settings );
	}

	/**
	 * Register one `tfdc_settings` key as a Customizer setting.
	 *
	 * @param WP_Customize_Manager $wp_customize Customizer manager.
	 * @param string               $key          Settings key.
	 * @param string               $transport    'refresh' or 'postMessage'.
	 * @return string Setting ID.
	 */
	private function add_setting( $wp_customize, $key, $transport ) {
		$defaults = TFDC_Admin::get_defaults();
		$id       = $this->setting_id( $key );

		$wp_customize->add_setting(
			$id,
			array(
				'type'              => 'option',
				'capability'        => 'manage_options',
				'default'           => $defaults[ $key ],
				'transport'         => $transport,
				'sanitize_callback' => static function ( $value ) use ( $key ) {
					return TFDC_Admin::sanitize_value( $key, $value );
				},
			)
		);

		return $id;
	}

	/**
	 * Customizer setting ID for a settings key.
	 *
	 * @param string $key Settings key.
	 * @return string
	 */
	private function setting_id( $key ) {
		return "tfdc_settings[{$key}]";
	}

	/**
	 * Current value of a settings key, including unsaved Customizer changes.
	 *
	 * @param string $key Settings key.
	 * @return mixed
	 */
	private function current( $key ) {
		global $wp_customize;

		$setting = $wp_customize instanceof WP_Customize_Manager ? $wp_customize->get_setting( $this->setting_id( $key ) ) : null;
		if ( $setting ) {
			return $setting->value();
		}

		$settings = TFDC_Admin::get_settings();
		return $settings[ $key ];
	}
}
