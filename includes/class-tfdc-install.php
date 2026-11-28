<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles plugin activation and deactivation.
 */
class TFDC_Install {

	/**
	 * Run data migrations after a plugin update.
	 */
	public static function maybe_upgrade() {
		$installed_version = (string) get_option( 'tfdc_version', '0' );
		if ( version_compare( $installed_version, TFDC_VER, '>=' ) ) {
			return;
		}

		self::migrate_single_product_landing_pages();

		// 1.3.1 finds landing pages from page meta. The old index option was only
		// still read by the migration above, so it can go once that has run.
		delete_option( 'tfdc_landing_checkout_page_ids' );

		if ( version_compare( $installed_version, '1.3.0', '<' ) ) {
			self::keep_existing_button_style( $installed_version );
		}

		update_option( 'tfdc_version', TFDC_VER );
	}

	/**
	 * Plugin activation.
	 */
	public static function activate() {
		update_option( 'tfdc_version', TFDC_VER );
		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Keep the Buy Now look stores had before the "Match my theme" option.
	 *
	 * New installs default to the theme's button style. Stores upgrading from
	 * an earlier version keep the custom colors they were already using, and
	 * keep separate shop-page styles only where they differed.
	 *
	 * @param string $installed_version Previously installed version.
	 */
	private static function keep_existing_button_style( $installed_version ) {
		$stored = get_option( 'tfdc_settings', null );
		if ( '0' === $installed_version && ! is_array( $stored ) ) {
			return;
		}

		$stored = is_array( $stored ) ? $stored : array();
		if ( array_key_exists( 'button_style', $stored ) ) {
			return;
		}

		if ( ! class_exists( 'TFDC_Admin' ) ) {
			require_once TFDC_DIR . 'includes/class-tfdc-admin.php';
		}

		$settings = TFDC_Admin::get_settings();
		$same     = true;
		foreach ( TFDC_Admin::style_keys() as $key ) {
			if ( (string) $settings[ 'btn_single_' . $key ] !== (string) $settings[ 'btn_loop_' . $key ] ) {
				$same = false;
				break;
			}
		}

		$stored['button_style']    = 'custom';
		$stored['loop_same_style'] = $same;
		$stored['default_gap']     = false;
		update_option( 'tfdc_settings', $stored );
	}

	/**
	 * Preserve the first configured product when upgrading older landing pages,
	 * then remove metadata that is no longer used by the free plugin.
	 *
	 * Reads the landing page index option that versions before 1.3.1 kept; the
	 * old metadata only exists on those installs.
	 */
	private static function migrate_single_product_landing_pages() {
		$page_ids = get_option( 'tfdc_landing_checkout_page_ids', array() );
		$page_ids = is_array( $page_ids ) ? array_values( array_filter( array_map( 'absint', $page_ids ) ) ) : array();

		foreach ( $page_ids as $page_id ) {
			$product_id = absint( get_post_meta( $page_id, '_tfdc_product_id', true ) );

			if ( ! $product_id ) {
				$product_ids = get_post_meta( $page_id, '_tfdc_product_ids', true );
				$product_ids = is_array( $product_ids ) ? array_values( array_filter( array_map( 'absint', $product_ids ) ) ) : array();
				$product_id  = $product_ids[0] ?? 0;
			}

			if ( $product_id ) {
				$quantity   = absint( get_post_meta( $page_id, '_tfdc_quantity', true ) );
				$quantities = get_post_meta( $page_id, '_tfdc_quantities', true );

				if ( ! $quantity && is_array( $quantities ) ) {
					$quantity = absint( $quantities[ $product_id ] ?? 1 );
				}

				update_post_meta( $page_id, '_tfdc_product_id', $product_id );
				update_post_meta( $page_id, '_tfdc_quantity', max( 1, $quantity ) );
			}

			delete_post_meta( $page_id, '_tfdc_product_ids' );
			delete_post_meta( $page_id, '_tfdc_quantities' );
			delete_post_meta( $page_id, '_tfdc_template_id' );
			delete_post_meta( $page_id, '_tfdc_template_builder' );
		}
	}
}
