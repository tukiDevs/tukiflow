<?php
/**
 * Variable product helpers for landing pages and `[tukiflow]` pages.
 *
 * @package TukiFlow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves which variation a page sells and what the shopper may pick, and
 * renders the option picker shown above the checkout.
 *
 * Moved from TukiFlow Pro (`TFDC_Pro_Variations`) in 1.4.0 with the same
 * public static methods, so Pro and the free plugin share one implementation.
 *
 * @since 1.4.0
 */
class TFDC_Variations {

	const SCRIPT_HANDLE = 'tfdc-variation-picker';
	const STYLE_HANDLE  = 'tfdc-variation-picker';

	/**
	 * Register the picker script and style so any page can enqueue them.
	 */
	public static function register_assets() {
		if ( ! wp_script_is( self::SCRIPT_HANDLE, 'registered' ) ) {
			wp_register_script( self::SCRIPT_HANDLE, TFDC_URL . 'assets/frontend/variation-picker.js', array(), TFDC_VER, true );
			wp_localize_script(
				self::SCRIPT_HANDLE,
				'tfdcVariationPickerL10n',
				array(
					'unavailable' => __( 'This combination is not available. Please choose different options.', 'tukiflow-direct-checkout-woocommerce' ),
				)
			);
		}

		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			wp_register_style( self::STYLE_HANDLE, TFDC_URL . 'assets/frontend/variation-picker.css', array(), TFDC_VER );
		}
	}

	/**
	 * Whether a variation has a value for every attribute.
	 *
	 * Variations with an "Any …" attribute need a shopper choice, so they can
	 * only be sold through their variable parent.
	 *
	 * @param WC_Product $variation Variation product.
	 * @return bool
	 */
	public static function is_fully_specified( $variation ) {
		if ( ! $variation instanceof WC_Product || ! $variation->is_type( 'variation' ) ) {
			return false;
		}

		foreach ( $variation->get_variation_attributes() as $value ) {
			if ( '' === (string) $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a variation can be added to the cart right now.
	 *
	 * @param WC_Product|false|null $variation Variation product.
	 * @return bool
	 */
	public static function is_available( $variation ) {
		return $variation instanceof WC_Product
			&& $variation->is_type( 'variation' )
			&& $variation->is_purchasable()
			&& $variation->is_in_stock()
			&& 'publish' === get_post_status( $variation->get_id() );
	}

	/**
	 * Pick the variation a variable product starts with.
	 *
	 * Order: the merchant's choice, WooCommerce's default attributes, then the
	 * first available variation.
	 *
	 * @param WC_Product $product   Variable product.
	 * @param int        $preferred Variation chosen by the merchant, or 0.
	 * @return int Variation ID, or 0 when nothing is available.
	 */
	public static function get_default_variation_id( $product, $preferred = 0 ) {
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
			return 0;
		}

		$preferred = absint( $preferred );
		if ( $preferred && self::is_child( $product, $preferred ) && self::is_available( wc_get_product( $preferred ) ) ) {
			return $preferred;
		}

		$defaults = $product->get_default_attributes();
		if ( $defaults ) {
			$attributes = array();
			foreach ( $defaults as $name => $value ) {
				$attributes[ 'attribute_' . sanitize_title( $name ) ] = $value;
			}

			$match = ( new WC_Product_Data_Store_CPT() )->find_matching_product_variation( $product, $attributes );
			if ( $match && self::is_available( wc_get_product( $match ) ) ) {
				return absint( $match );
			}
		}

		foreach ( $product->get_children() as $child_id ) {
			if ( self::is_available( wc_get_product( $child_id ) ) ) {
				return absint( $child_id );
			}
		}

		return 0;
	}

	/**
	 * Resolve a shopper's choice into a variation ID and complete attributes.
	 *
	 * Attributes the variation fixes always win. "Any …" attributes take the
	 * posted value when it is one of the product's options, otherwise the
	 * first option.
	 *
	 * @param WC_Product $product      Variable product.
	 * @param int        $variation_id Requested variation ID.
	 * @param array      $posted       Posted `attribute_*` values.
	 * @return array|WP_Error Array with `variation_id` and `variation`, or an error.
	 */
	public static function resolve( $product, $variation_id, $posted = array() ) {
		$variation_id = absint( $variation_id );
		$variation    = $variation_id ? wc_get_product( $variation_id ) : null;

		if ( ! self::is_child( $product, $variation_id ) || ! self::is_available( $variation ) ) {
			return new WP_Error( 'tfdc_variation_unavailable', __( 'The selected option is not available.', 'tukiflow-direct-checkout-woocommerce' ) );
		}

		$posted     = is_array( $posted ) ? $posted : array();
		$options    = self::get_attribute_options( $product );
		$attributes = array();

		foreach ( $variation->get_variation_attributes() as $key => $value ) {
			if ( '' !== (string) $value ) {
				$attributes[ $key ] = $value;
				continue;
			}

			$allowed = isset( $options[ $key ] ) ? array_map( 'strval', array_keys( $options[ $key ]['options'] ) ) : array();
			$choice  = isset( $posted[ $key ] ) && is_scalar( $posted[ $key ] ) ? wc_clean( (string) $posted[ $key ] ) : '';

			if ( '' !== $choice && in_array( $choice, $allowed, true ) ) {
				$attributes[ $key ] = $choice;
			} elseif ( $allowed ) {
				$attributes[ $key ] = reset( $allowed );
			} else {
				return new WP_Error( 'tfdc_variation_unavailable', __( 'The selected option is not available.', 'tukiflow-direct-checkout-woocommerce' ) );
			}
		}

		return array(
			'variation_id' => $variation_id,
			'variation'    => $attributes,
		);
	}

	/**
	 * Attribute choices for a variable product, keyed by `attribute_*` name.
	 *
	 * @param WC_Product $product Variable product.
	 * @return array<string, array{label: string, options: array<string, string>}>
	 */
	public static function get_attribute_options( $product ) {
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
			return array();
		}

		$result = array();
		foreach ( $product->get_variation_attributes() as $name => $values ) {
			$options = array();

			if ( taxonomy_exists( $name ) ) {
				$terms = wc_get_product_terms( $product->get_id(), $name, array( 'fields' => 'all' ) );
				foreach ( $terms as $term ) {
					if ( in_array( $term->slug, $values, true ) ) {
						$options[ $term->slug ] = $term->name;
					}
				}
			} else {
				foreach ( $values as $value ) {
					$options[ $value ] = $value;
				}
			}

			$result[ 'attribute_' . sanitize_title( $name ) ] = array(
				'label'   => wc_attribute_label( $name, $product ),
				'options' => $options,
			);
		}

		return $result;
	}

	/**
	 * Available variations for the shopper-facing picker.
	 *
	 * @param WC_Product $product Variable product.
	 * @return array[] Rows with `id`, `attributes`, `price_html`, and `max`.
	 */
	public static function get_available_variations( $product ) {
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
			return array();
		}

		$variations = array();
		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( ! self::is_available( $variation ) ) {
				continue;
			}

			$variations[] = array(
				'id'         => $variation->get_id(),
				'attributes' => $variation->get_variation_attributes(),
				'price_html' => wp_kses_post( $variation->get_price_html() ),
				'max'        => self::get_max_quantity( $variation ),
			);
		}

		return $variations;
	}

	/**
	 * Admin labels for every available variation of a product.
	 *
	 * @param WC_Product $product Variable product.
	 * @return array<int, string> Labels keyed by variation ID.
	 */
	public static function get_variation_labels( $product ) {
		$labels = array();
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
			return $labels;
		}

		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( self::is_available( $variation ) ) {
				$labels[ $variation->get_id() ] = wc_get_formatted_variation( $variation, true, false, false );
			}
		}

		return $labels;
	}

	/**
	 * Largest quantity a shopper may choose, or 0 when unlimited.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return int
	 */
	public static function get_max_quantity( $product ) {
		if ( $product->is_sold_individually() ) {
			return 1;
		}

		$max = (int) $product->get_max_purchase_quantity();

		return $max > 0 ? $max : 0;
	}

	/**
	 * Option picker markup for a variable product.
	 *
	 * One select per attribute. The variations are printed in
	 * `data-variations`, so `window.tfdcVariationPicker.init()` can match the
	 * shopper's choice without a request. The caller enqueues the
	 * `tfdc-variation-picker` script and style and decides what a change does.
	 *
	 * @param WC_Product $product               Variable product.
	 * @param int        $selected_variation_id Variation to show selected.
	 * @param array      $selected_attributes   Complete `attribute_*` values of that variation.
	 * @param string     $field_prefix          Prefix for field IDs and names, unique on the page.
	 * @return string Escaped HTML, or an empty string when the product has nothing to pick.
	 */
	public static function render_picker( $product, $selected_variation_id, $selected_attributes, $field_prefix ) {
		$variations = self::get_available_variations( $product );
		if ( empty( $variations ) ) {
			return '';
		}

		$selected_attributes = is_array( $selected_attributes ) ? $selected_attributes : array();
		$field_prefix        = sanitize_key( $field_prefix );
		$field_prefix        = '' !== $field_prefix ? $field_prefix : 'tfdc-picker-' . $product->get_id();

		ob_start();
		?>
		<div
			class="tfdc-variation-picker"
			data-product-id="<?php echo esc_attr( $product->get_id() ); ?>"
			data-variation-id="<?php echo esc_attr( absint( $selected_variation_id ) ); ?>"
			data-variations="<?php echo esc_attr( wp_json_encode( $variations ) ); ?>"
		>
			<?php
			foreach ( self::get_attribute_options( $product ) as $key => $attribute ) :
				$select_id = $field_prefix . '-' . sanitize_html_class( $key );
				$current   = isset( $selected_attributes[ $key ] ) ? (string) $selected_attributes[ $key ] : '';
				?>
				<div class="tfdc-variation-picker__field">
					<label class="tfdc-variation-picker__label" for="<?php echo esc_attr( $select_id ); ?>"><?php echo esc_html( $attribute['label'] ); ?></label>
					<select
						id="<?php echo esc_attr( $select_id ); ?>"
						class="tfdc-variation-picker__select"
						name="<?php echo esc_attr( $field_prefix . '[' . $key . ']' ); ?>"
						data-attribute="<?php echo esc_attr( $key ); ?>"
					>
						<?php foreach ( $attribute['options'] as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endforeach; ?>
			<p class="tfdc-variation-picker__notice" role="alert" hidden></p>
		</div>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Whether a variation belongs to a variable product.
	 *
	 * @param WC_Product $product      Variable product.
	 * @param int        $variation_id Variation ID.
	 * @return bool
	 */
	private static function is_child( $product, $variation_id ) {
		return $product instanceof WC_Product && $variation_id && in_array( absint( $variation_id ), array_map( 'absint', $product->get_children() ), true );
	}
}
