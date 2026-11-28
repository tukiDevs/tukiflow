<?php
defined( 'ABSPATH' ) || exit;

/**
 * GET + POST /tukiflow/v1/settings — Read and update plugin settings.
 *
 * Both routes require the `manage_options` capability and a valid WP REST nonce.
 */
class TFDC_Endpoint_Settings extends TFDC_Endpoint_Base {

	/**
	 * Register routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);
	}

	/**
	 * Permission: manage_options + valid WP REST nonce.
	 *
	 * @param WP_REST_Request $request
	 * @return bool|WP_Error
	 */
	public function check_permission( WP_REST_Request $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Insufficient permissions.', 'tukiflow-direct-checkout-woocommerce' ), array( 'status' => 403 ) );
		}
		$nonce_check = $this->check_nonce( $request );
		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}
		return true;
	}

	/**
	 * GET /settings — Return current settings.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function get_settings( WP_REST_Request $request ) {
		return rest_ensure_response( TFDC_Admin::get_settings() );
	}

	/**
	 * POST /settings — Validate and save settings.
	 *
	 * The admin sends only the fields it changed (`changes`) and the values it
	 * started from (`base`). Fields changed elsewhere since then, for example in
	 * the Customizer, are kept: if one of them is also in `changes`, nothing is
	 * saved and a 409 returns the current settings, unless `force` is set.
	 *
	 * A body without `changes` is treated as a full settings object.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_settings( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return $this->json_error( __( 'Invalid request body.', 'tukiflow-direct-checkout-woocommerce' ), 400 );
		}

		$current = TFDC_Admin::get_settings();

		if ( isset( $body['changes'] ) ) {
			$changes = is_array( $body['changes'] ) ? array_intersect_key( $body['changes'], $current ) : array();
			$base    = isset( $body['base'] ) && is_array( $body['base'] ) ? $body['base'] : array();

			if ( empty( $body['force'] ) ) {
				$conflicts = array();
				foreach ( array_keys( $changes ) as $key ) {
					if ( array_key_exists( $key, $base ) && ! self::same_value( $base[ $key ], $current[ $key ] ) ) {
						$conflicts[] = $key;
					}
				}

				if ( $conflicts ) {
					return new WP_Error(
						'tfdc_settings_conflict',
						__( 'Some of these settings were changed somewhere else after you opened this page.', 'tukiflow-direct-checkout-woocommerce' ),
						array(
							'status'    => 409,
							'conflicts' => $conflicts,
							'settings'  => $current,
						)
					);
				}
			}

			$body = array_merge( $current, $changes );
		}

		// Tell sanitize_settings() to process every tab at once.
		$body['_tab'] = 'all';

		$admin     = TFDC_Admin::get_instance();
		$sanitized = $admin->sanitize_settings( $body );

		update_option( 'tfdc_settings', $sanitized );

		return rest_ensure_response( TFDC_Admin::get_settings() );
	}

	/**
	 * Compare two setting values the way they round-trip through JSON.
	 *
	 * @param mixed $a First value.
	 * @param mixed $b Second value.
	 * @return bool
	 */
	private static function same_value( $a, $b ) {
		$normalize = static function ( $value ) {
			if ( is_bool( $value ) ) {
				return $value ? '1' : '';
			}
			return is_scalar( $value ) || null === $value ? (string) $value : wp_json_encode( $value );
		};

		return $normalize( $a ) === $normalize( $b );
	}
}
