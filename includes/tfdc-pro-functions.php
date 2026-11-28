<?php
/**
 * Helpers that describe where the site stands with TukiFlow Pro.
 *
 * The free plugin never contains Pro features. These helpers only decide which
 * upgrade, licence, or activation prompt is accurate for the current site.
 *
 * @package TukiFlow
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'TFDC_PRO_BASENAME_DEFAULT' ) ) {
	define( 'TFDC_PRO_BASENAME_DEFAULT', 'tukiflow-pro/tukiflow-pro.php' );
}

if ( ! function_exists( 'tfdc_is_pro_running' ) ) {
	/**
	 * Whether the TukiFlow Pro code is loaded on this request.
	 *
	 * The constant is used instead of Freemius' is_premium(): with parallel
	 * activation both builds share tfdc_fs(), and only the first one loaded
	 * registers it, so is_premium() reports load order rather than what runs.
	 *
	 * @return bool
	 */
	function tfdc_is_pro_running() {
		return defined( 'TFDC_PRO_VER' );
	}
}

if ( ! function_exists( 'tfdc_addon_features_active' ) ) {
	/**
	 * Whether an add-on reports that its features are running on this site.
	 *
	 * The free plugin checks no licence. An add-on such as TukiFlow Pro
	 * answers through the `tfdc_addon_features_active` filter; the answer only
	 * hides the upgrade spots and the plan label. No free feature depends on it.
	 *
	 * @since 1.4.0
	 *
	 * @return bool
	 */
	function tfdc_addon_features_active() {
		/**
		 * Filters whether an add-on's features are running on this site.
		 *
		 * @since 1.4.0
		 *
		 * @param bool $active Default false.
		 */
		return (bool) apply_filters( 'tfdc_addon_features_active', false );
	}
}

if ( ! function_exists( 'tfdc_pro_plugin_exists' ) ) {
	/**
	 * Whether the Pro plugin files are installed, active or not.
	 *
	 * @return bool
	 */
	function tfdc_pro_plugin_exists() {
		return file_exists( WP_PLUGIN_DIR . '/' . TFDC_PRO_BASENAME_DEFAULT );
	}
}

if ( ! function_exists( 'tfdc_pro_state' ) ) {
	/**
	 * Which upgrade message fits this site, in one word. Only decides what the
	 * upgrade spots say; the free plugin checks no licence itself.
	 *
	 * - 'pro'      Pro is running and says its features are active.
	 * - 'license'  Pro is running but says its features are off (it needs a licence).
	 * - 'activate' Pro is installed but inactive.
	 * - 'buy'      Pro is not installed.
	 *
	 * @return string
	 */
	function tfdc_pro_state() {
		if ( tfdc_is_pro_running() ) {
			return tfdc_addon_features_active() ? 'pro' : 'license';
		}

		return tfdc_pro_plugin_exists() ? 'activate' : 'buy';
	}
}

if ( ! function_exists( 'tfdc_upgrade_url' ) ) {
	/**
	 * Get the Pro upgrade destination.
	 *
	 * Freemius unregisters its in-admin pricing screen once a licence is active,
	 * so the public pricing page is used whenever that screen is unavailable.
	 *
	 * @return string
	 */
	function tfdc_upgrade_url() {
		$fallback = 'https://tukidevs.com/tukiflow-direct-checkout-for-woocommerce/#pricing';

		if ( ! function_exists( 'tfdc_fs' ) ) {
			return $fallback;
		}

		$fs = tfdc_fs();
		if ( method_exists( $fs, 'is_pricing_page_visible' ) && $fs->is_pricing_page_visible() ) {
			return $fs->get_upgrade_url();
		}

		return $fallback;
	}
}

if ( ! function_exists( 'tfdc_license_url' ) ) {
	/**
	 * Get where an administrator activates or manages the Pro licence.
	 *
	 * Freemius only registers its Account page once the site is connected.
	 * Before that, licences are activated from the "Activate License" link
	 * Freemius adds to the TukiFlow row on the Plugins screen.
	 *
	 * @return string
	 */
	function tfdc_license_url() {
		if ( function_exists( 'tfdc_fs' ) && tfdc_fs()->is_registered() ) {
			return tfdc_fs()->get_account_url();
		}

		return add_query_arg( 's', rawurlencode( 'TukiFlow' ), admin_url( 'plugins.php' ) );
	}
}

if ( ! function_exists( 'tfdc_pro_action' ) ) {
	/**
	 * The one Pro step that is accurate for this site, for PHP-rendered upgrade spots.
	 *
	 * Mirrors `proAction()` in the admin app.
	 *
	 * @since 1.4.0
	 *
	 * @return array|null `label`, `url` and `external`, or null when Pro is running with a licence.
	 */
	function tfdc_pro_action() {
		switch ( tfdc_pro_state() ) {
			case 'license':
				return array(
					'label'    => __( 'Activate your licence', 'tukiflow-direct-checkout-woocommerce' ),
					'url'      => tfdc_license_url(),
					'external' => false,
				);
			case 'activate':
				return array(
					'label'    => __( 'Activate TukiFlow Pro', 'tukiflow-direct-checkout-woocommerce' ),
					'url'      => add_query_arg( 's', rawurlencode( 'TukiFlow Pro' ), admin_url( 'plugins.php' ) ),
					'external' => false,
				);
			case 'buy':
				$url = tfdc_upgrade_url();
				return array(
					'label'    => __( 'See Pro plans', 'tukiflow-direct-checkout-woocommerce' ),
					'url'      => $url,
					'external' => false === strpos( $url, admin_url() ),
				);
			default:
				return null;
		}
	}
}

if ( ! function_exists( 'tfdc_pro_admin_data' ) ) {
	/**
	 * Pro state and destinations for the admin UI.
	 *
	 * @return array
	 */
	function tfdc_pro_admin_data() {
		return array(
			'state'      => tfdc_pro_state(),
			'upgradeUrl' => tfdc_upgrade_url(),
			'accountUrl' => tfdc_license_url(),
			'pluginsUrl' => add_query_arg( 's', rawurlencode( 'TukiFlow Pro' ), admin_url( 'plugins.php' ) ),
		);
	}
}
