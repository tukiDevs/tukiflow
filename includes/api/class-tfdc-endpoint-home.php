<?php
defined( 'ABSPATH' ) || exit;

/**
 * POST /tukiflow/v1/home/dismiss — Dismiss the Home checklist or a suggestion.
 */
class TFDC_Endpoint_Home extends TFDC_Endpoint_Base {

	/**
	 * Register routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/home/dismiss',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dismiss' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'id' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && '' !== sanitize_key( $value ) && strlen( $value ) <= 64;
						},
					),
				),
			)
		);
	}

	/**
	 * Permission: manage_options + valid WP REST nonce.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return true|WP_Error
	 */
	public function check_permission( WP_REST_Request $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Insufficient permissions.', 'tukiflow-direct-checkout-woocommerce' ), array( 'status' => 403 ) );
		}

		return $this->check_nonce( $request );
	}

	/**
	 * Store the dismissal for the current user.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function dismiss( WP_REST_Request $request ) {
		TFDC_Admin_Home::dismiss( $request->get_param( 'id' ) );

		return rest_ensure_response( array( 'dismissed' => $request->get_param( 'id' ) ) );
	}
}
