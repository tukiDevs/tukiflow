<?php
defined( 'ABSPATH' ) || exit;

/**
 * Customizer controls for the Buy Now section.
 *
 * Markup is rendered in PHP; assets/customizer/controls.js binds it to the
 * Customizer settings. Loaded on `customize_register`, after WP_Customize_Control.
 */

/**
 * One choice from a short list, shown as a segmented button group.
 */
class TFDC_Customize_Segmented_Control extends WP_Customize_Control {

	/**
	 * Control type.
	 *
	 * @var string
	 */
	public $type = 'tfdc_segmented';

	/**
	 * Render the button group.
	 */
	protected function render_content() {
		?>
		<span class="customize-control-title"><?php echo esc_html( $this->label ); ?></span>
		<div class="tfdc-cz-segmented" role="radiogroup" aria-label="<?php echo esc_attr( $this->label ); ?>">
			<?php foreach ( $this->choices as $value => $label ) : ?>
				<button type="button" role="radio" class="tfdc-cz-segmented__item" data-value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></button>
			<?php endforeach; ?>
		</div>
		<?php if ( $this->description ) : ?>
			<p class="description customize-control-description"><?php echo esc_html( $this->description ); ?></p>
		<?php endif; ?>
		<?php
	}
}

/**
 * On/off switch for a boolean setting.
 */
class TFDC_Customize_Toggle_Control extends WP_Customize_Control {

	/**
	 * Control type.
	 *
	 * @var string
	 */
	public $type = 'tfdc_toggle';

	/**
	 * Render the switch.
	 */
	protected function render_content() {
		$id = 'tfdc-cz-toggle-' . $this->id;
		?>
		<div class="tfdc-cz-toggle">
			<label for="<?php echo esc_attr( $id ); ?>" class="tfdc-cz-toggle__label">
				<?php echo esc_html( $this->label ); ?>
				<?php if ( $this->description ) : ?>
					<span class="tfdc-cz-toggle__desc"><?php echo esc_html( $this->description ); ?></span>
				<?php endif; ?>
			</label>
			<input id="<?php echo esc_attr( $id ); ?>" type="checkbox" role="switch" class="tfdc-cz-toggle__input" <?php $this->link(); ?> <?php checked( (bool) $this->value() ); ?> />
		</div>
		<?php
	}
}

/**
 * Number in pixels, in the same boxed style as the design controls.
 */
class TFDC_Customize_Number_Control extends WP_Customize_Control {

	/**
	 * Control type.
	 *
	 * @var string
	 */
	public $type = 'tfdc_number';

	/**
	 * Render the field.
	 */
	protected function render_content() {
		$id = 'tfdc-cz-number-' . $this->id;
		?>
		<label for="<?php echo esc_attr( $id ); ?>" class="customize-control-title"><?php echo esc_html( $this->label ); ?></label>
		<span class="tfdc-cz-box tfdc-cz-box--single">
			<input id="<?php echo esc_attr( $id ); ?>" type="number" step="1" inputmode="numeric" placeholder="–" <?php $this->input_attrs(); ?> value="<?php echo esc_attr( $this->value() ); ?>" <?php $this->link(); ?> />
			<span class="tfdc-cz-box__unit">px</span>
		</span>
		<?php if ( $this->description ) : ?>
			<p class="description customize-control-description"><?php echo esc_html( $this->description ); ?></p>
		<?php endif; ?>
		<?php
	}
}

/**
 * All style controls for one Buy Now button: presets, colors, font,
 * padding, border and width.
 *
 * Settings are keyed by their suffix (`bg`, `bg_hover`, `padding_top`, ...).
 */
class TFDC_Customize_Button_Design_Control extends WP_Customize_Control {

	/**
	 * Control type.
	 *
	 * @var string
	 */
	public $type = 'tfdc_button_design';

	/**
	 * Default values, keyed like the settings.
	 *
	 * @var array
	 */
	public $defaults = array();

	/**
	 * Data for the control script.
	 */
	public function to_json() {
		parent::to_json();
		$this->json['defaults'] = $this->defaults;
	}

	/**
	 * Render the control.
	 */
	protected function render_content() {
		$colors = array(
			'color'        => __( 'Text', 'tukiflow-direct-checkout-woocommerce' ),
			'bg'           => __( 'Background', 'tukiflow-direct-checkout-woocommerce' ),
			'border_color' => __( 'Border', 'tukiflow-direct-checkout-woocommerce' ),
		);
		$weights = array(
			''    => __( 'Theme', 'tukiflow-direct-checkout-woocommerce' ),
			'400' => __( 'Normal', 'tukiflow-direct-checkout-woocommerce' ),
			'500' => __( 'Medium', 'tukiflow-direct-checkout-woocommerce' ),
			'600' => __( 'Semi-bold', 'tukiflow-direct-checkout-woocommerce' ),
			'700' => __( 'Bold', 'tukiflow-direct-checkout-woocommerce' ),
		);
		$widths = array(
			''            => __( 'Theme', 'tukiflow-direct-checkout-woocommerce' ),
			'fit-content' => __( 'Fit', 'tukiflow-direct-checkout-woocommerce' ),
			'full'        => __( 'Full', 'tukiflow-direct-checkout-woocommerce' ),
			'custom'      => __( 'Custom', 'tukiflow-direct-checkout-woocommerce' ),
		);
		$reset = '<svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M10 3a7 7 0 1 1-6.93 8h1.53A5.5 5.5 0 1 0 6.1 6.1L8 8H3V3l2.04 2.04A6.97 6.97 0 0 1 10 3Z"/></svg>';
		?>
		<?php if ( $this->label ) : ?>
			<span class="customize-control-title"><?php echo esc_html( $this->label ); ?></span>
		<?php endif; ?>

		<div class="tfdc-cz-group">
			<div class="tfdc-cz-row">
				<span class="tfdc-cz-label"><?php esc_html_e( 'Presets', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
			</div>
			<div class="tfdc-cz-presets">
				<?php
				$presets = array(
					'solid-square'   => __( 'Solid, square corners', 'tukiflow-direct-checkout-woocommerce' ),
					'solid-soft'     => __( 'Solid, soft corners', 'tukiflow-direct-checkout-woocommerce' ),
					'solid-round'    => __( 'Solid, round', 'tukiflow-direct-checkout-woocommerce' ),
					'outline-square' => __( 'Outline, square corners', 'tukiflow-direct-checkout-woocommerce' ),
					'outline-soft'   => __( 'Outline, soft corners', 'tukiflow-direct-checkout-woocommerce' ),
					'outline-round'  => __( 'Outline, round', 'tukiflow-direct-checkout-woocommerce' ),
				);
				foreach ( $presets as $preset => $label ) :
					?>
					<button type="button" class="tfdc-cz-preset tfdc-cz-preset--<?php echo esc_attr( $preset ); ?>" data-preset="<?php echo esc_attr( $preset ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>">
						<?php esc_html_e( 'Buy Now', 'tukiflow-direct-checkout-woocommerce' ); ?>
					</button>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="tfdc-cz-group">
			<div class="tfdc-cz-row tfdc-cz-row--head">
				<span class="tfdc-cz-label"><?php esc_html_e( 'Colors', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
				<span class="tfdc-cz-colhead"><?php esc_html_e( 'Normal', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
				<span class="tfdc-cz-colhead"><?php esc_html_e( 'Hover', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
			</div>
			<?php foreach ( $colors as $key => $label ) : ?>
				<div class="tfdc-cz-row tfdc-cz-colors">
					<span class="tfdc-cz-label tfdc-cz-label--plain"><?php echo esc_html( $label ); ?></span>
					<button type="button" class="tfdc-cz-reset" data-reset="<?php echo esc_attr( $key . ',' . $key . '_hover' ); ?>" title="<?php esc_attr_e( 'Reset', 'tukiflow-direct-checkout-woocommerce' ); ?>">
						<?php echo $reset; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?>
						<span class="screen-reader-text">
							<?php
							/* translators: %s: color name, e.g. Background. */
							echo esc_html( sprintf( __( 'Reset %s colors', 'tukiflow-direct-checkout-woocommerce' ), $label ) );
							?>
						</span>
					</button>
					<?php foreach ( array( $key, $key . '_hover' ) as $color_key ) : ?>
						<label class="tfdc-cz-swatch" data-color="<?php echo esc_attr( $color_key ); ?>">
							<input type="color" aria-label="<?php echo esc_attr( $label . ( $color_key === $key ? '' : ' ' . __( 'on hover', 'tukiflow-direct-checkout-woocommerce' ) ) ); ?>" />
						</label>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="tfdc-cz-group">
			<span class="tfdc-cz-label"><?php esc_html_e( 'Font', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
			<div class="tfdc-cz-boxes tfdc-cz-boxes--2">
				<label class="tfdc-cz-box">
					<input type="number" min="0" max="64" step="1" inputmode="numeric" data-field="font_size" placeholder="–" />
					<span class="tfdc-cz-box__unit">px</span>
					<span class="tfdc-cz-box__cap"><?php esc_html_e( 'Size', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
				</label>
				<label class="tfdc-cz-box">
					<select data-field="font_weight">
						<?php foreach ( $weights as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="tfdc-cz-box__cap"><?php esc_html_e( 'Weight', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
				</label>
			</div>
		</div>

		<div class="tfdc-cz-group">
			<?php
			$this->render_sides(
				__( 'Padding', 'tukiflow-direct-checkout-woocommerce' ),
				array(
					'padding_top'    => __( 'Top', 'tukiflow-direct-checkout-woocommerce' ),
					'padding_right'  => __( 'Right', 'tukiflow-direct-checkout-woocommerce' ),
					'padding_bottom' => __( 'Bottom', 'tukiflow-direct-checkout-woocommerce' ),
					'padding_left'   => __( 'Left', 'tukiflow-direct-checkout-woocommerce' ),
				),
				true
			);
			?>
		</div>

		<div class="tfdc-cz-group">
			<span class="tfdc-cz-label"><?php esc_html_e( 'Border width', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
			<span class="tfdc-cz-box tfdc-cz-box--single">
				<input type="number" min="0" max="20" step="1" inputmode="numeric" data-field="border_width" placeholder="–" aria-label="<?php esc_attr_e( 'Border width', 'tukiflow-direct-checkout-woocommerce' ); ?>" />
				<span class="tfdc-cz-box__unit">px</span>
			</span>
		</div>

		<div class="tfdc-cz-group">
			<?php
			$this->render_sides(
				__( 'Border radius', 'tukiflow-direct-checkout-woocommerce' ),
				array(
					'radius_top_left'     => __( 'Top left corner', 'tukiflow-direct-checkout-woocommerce' ),
					'radius_top_right'    => __( 'Top right corner', 'tukiflow-direct-checkout-woocommerce' ),
					'radius_bottom_right' => __( 'Bottom right corner', 'tukiflow-direct-checkout-woocommerce' ),
					'radius_bottom_left'  => __( 'Bottom left corner', 'tukiflow-direct-checkout-woocommerce' ),
				),
				false
			);
			?>
		</div>

		<div class="tfdc-cz-group">
			<span class="tfdc-cz-label"><?php esc_html_e( 'Width', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
			<div class="tfdc-cz-segmented" role="radiogroup" aria-label="<?php esc_attr_e( 'Button width', 'tukiflow-direct-checkout-woocommerce' ); ?>" data-field="width">
				<?php foreach ( $widths as $value => $label ) : ?>
					<button type="button" role="radio" class="tfdc-cz-segmented__item" data-value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></button>
				<?php endforeach; ?>
			</div>
			<label class="tfdc-cz-box tfdc-cz-box--wide tfdc-cz-width-custom">
				<input type="text" data-field="width_custom" placeholder="<?php esc_attr_e( 'e.g. 220px or 50%', 'tukiflow-direct-checkout-woocommerce' ); ?>" />
				<span class="tfdc-cz-box__cap"><?php esc_html_e( 'Custom width', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
			</label>
		</div>
		<?php
	}

	/**
	 * Four joined number boxes with a link button that sets all four at once.
	 *
	 * @param string $label    Group label.
	 * @param array  $fields   Setting suffix => accessible name, clockwise from the top.
	 * @param bool   $captions Show the names under the boxes.
	 */
	private function render_sides( $label, $fields, $captions ) {
		?>
		<span class="tfdc-cz-label tfdc-cz-label--unit"><?php echo esc_html( $label ); ?> <span class="tfdc-cz-label__unit">px</span></span>
		<div class="tfdc-cz-sides">
			<?php foreach ( $fields as $key => $name ) : ?>
				<label class="tfdc-cz-box" title="<?php echo esc_attr( $name ); ?>">
					<input type="number" min="0" max="200" step="1" inputmode="numeric" data-field="<?php echo esc_attr( $key ); ?>" data-side placeholder="–" aria-label="<?php echo esc_attr( $label . ': ' . $name ); ?>" />
					<?php if ( $captions ) : ?>
						<span class="tfdc-cz-box__cap"><?php echo esc_html( $name ); ?></span>
					<?php endif; ?>
				</label>
			<?php endforeach; ?>
			<button type="button" class="tfdc-cz-link" aria-pressed="true" title="<?php esc_attr_e( 'Same value on all sides', 'tukiflow-direct-checkout-woocommerce' ); ?>">
				<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/><path class="tfdc-cz-link__cut" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M5 5l14 14"/></svg>
				<span class="screen-reader-text"><?php esc_html_e( 'Same value on all sides', 'tukiflow-direct-checkout-woocommerce' ); ?></span>
			</button>
		</div>
		<?php
	}
}
