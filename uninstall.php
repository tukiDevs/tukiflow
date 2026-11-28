<?php
/**
 * TukiFlow uninstall — runs when plugin is deleted via WP admin.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove TukiFlow settings and post metadata for the current site.
 *
 * Landing-page posts are intentionally preserved so uninstalling the plugin
 * never deletes merchant-authored page content.
 */
function tfdc_uninstall_site_data() {
	$settings = get_option( 'tfdc_settings', array() );
	if ( is_array( $settings ) && array_key_exists( 'remove_data_on_uninstall', $settings ) && ! $settings['remove_data_on_uninstall'] ) {
		return;
	}

	delete_option( 'tfdc_version' );
	delete_option( 'tfdc_settings' );
	delete_option( 'tfdc_landing_checkout_page_ids' );
	delete_option( 'tfdc_order_milestone' );
	delete_transient( 'tfdc_order_source_stats' );

	$meta_keys = array(
		'_tfdc_enabled',
		'_tfdc_product_id',
		'_tfdc_quantity',
		'_tfdc_variation_id',
		'_tfdc_coupon_id',
		'_tfdc_new_page_notice',
		'_tfdc_product_ids',
		'_tfdc_quantities',
		'_tfdc_disable_buy_now',
		'_tfdc_disable_add_to_cart',
		'_tfdc_default_quantity',
		'_tfdc_button_text',
		'_tfdc_skip_cart',
		'_tfdc_template_id',
		'_tfdc_template_builder',
	);

	foreach ( $meta_keys as $meta_key ) {
		delete_post_meta_by_key( $meta_key );
	}

	// Orders keep their `_tfdc_source` / `_tfdc_source_id` tags: they are the store's order history.
}

if ( is_multisite() ) {
	$tfdc_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $tfdc_site_ids as $tfdc_site_id ) {
		switch_to_blog( $tfdc_site_id );
		tfdc_uninstall_site_data();
		restore_current_blog();
	}
} else {
	tfdc_uninstall_site_data();
}
