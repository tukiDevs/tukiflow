<?php
defined( 'ABSPATH' ) || exit;

/**
 * GET + POST /tukiflow/v1/landing-pages — Manage TukiFlow checkout pages.
 */
class TFDC_Endpoint_Landing_Pages extends TFDC_Endpoint_Base {

	/**
	 * Register routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/landing-pages',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_landing_pages' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_landing_page' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		$id_arg = array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);

		register_rest_route(
			$this->namespace,
			'/landing-pages/(?P<id>\\d+)/duplicate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'duplicate_landing_page' ),
				'permission_callback' => array( $this, 'check_page_permission' ),
				'args'                => $id_arg,
			)
		);

		register_rest_route(
			$this->namespace,
			'/landing-pages/(?P<id>\\d+)/trash',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'trash_landing_page' ),
				'permission_callback' => array( $this, 'check_page_permission' ),
				'args'                => $id_arg,
			)
		);
	}

	/**
	 * Permission for actions on one landing page.
	 *
	 * Requires the general TukiFlow permission plus edit (duplicate) or
	 * delete (trash) rights on that page.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return true|WP_Error
	 */
	public function check_page_permission( WP_REST_Request $request ) {
		$allowed = $this->check_permission( $request );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$page_id = absint( $request->get_param( 'id' ) );
		$page = get_post( $page_id );
		if ( ! $page || 'page' !== $page->post_type || ( ! TFDC_Landing_Checkout::is_enabled_for_page( $page_id ) && ! has_shortcode( $page->post_content, 'tukiflow' ) ) ) {
			return new WP_Error( 'rest_not_found', __( 'Landing page not found.', 'tukiflow-direct-checkout-woocommerce' ), array( 'status' => 404 ) );
		}

		$capability = false !== strpos( $request->get_route(), '/trash' ) ? 'delete_post' : 'edit_post';
		if ( ! current_user_can( $capability, $page_id ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Insufficient permissions.', 'tukiflow-direct-checkout-woocommerce' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Copy a landing page, with its TukiFlow settings, as a new draft.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function duplicate_landing_page( WP_REST_Request $request ) {
		$source = get_post( absint( $request->get_param( 'id' ) ) );

		$page_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => sprintf(
						/* translators: %s: original landing page title. */
						__( '%s (copy)', 'tukiflow-direct-checkout-woocommerce' ),
						$source->post_title
					),
					'post_content' => $source->post_content,
					'post_excerpt' => $source->post_excerpt,
					'post_parent'  => $source->post_parent,
					'menu_order'   => $source->menu_order,
				)
			),
			true
		);

		if ( is_wp_error( $page_id ) ) {
			return $this->json_error( $page_id->get_error_message(), 500 );
		}

		foreach ( get_post_meta( $source->ID ) as $key => $values ) {
			if ( ( 0 !== strpos( $key, '_tfdc_' ) && '_wp_page_template' !== $key ) || TFDC_Landing_Checkout::META_NEW_PAGE_NOTICE === $key ) {
				continue;
			}

			foreach ( $values as $value ) {
				add_post_meta( $page_id, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}

		return rest_ensure_response( $this->format_page( get_post( $page_id ) ) );
	}

	/**
	 * Move a landing page to the trash.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function trash_landing_page( WP_REST_Request $request ) {
		$page_id = absint( $request->get_param( 'id' ) );

		if ( ! wp_trash_post( $page_id ) ) {
			return $this->json_error( __( 'The landing page could not be moved to the trash.', 'tukiflow-direct-checkout-woocommerce' ), 500 );
		}

		return rest_ensure_response( array( 'id' => $page_id ) );
	}

	/**
	 * Permission: manage_options + valid WP REST nonce.
	 *
	 * @param WP_REST_Request $request REST request.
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
	 * Return all TukiFlow checkout landing pages.
	 *
	 * @return WP_REST_Response
	 */
	public function get_landing_pages() {
		$page_ids = TFDC_Landing_Checkout::get_listed_page_ids();
		if ( empty( $page_ids ) ) {
			return rest_ensure_response( array() );
		}

		$query = new WP_Query(
			array(
				'post_type'      => 'page',
				'post_status'    => TFDC_Landing_Checkout::LISTED_STATUSES,
				'posts_per_page' => 100,
				'post__in'       => $page_ids,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);

		$pages = array();
		foreach ( $query->posts as $post ) {
			$pages[] = $this->format_page( $post );
		}

		return rest_ensure_response( $pages );
	}

	/**
	 * Create a checkout landing page.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_landing_page( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return $this->json_error( __( 'Invalid request body.', 'tukiflow-direct-checkout-woocommerce' ), 400 );
		}

		$title      = isset( $body['title'] ) ? sanitize_text_field( $body['title'] ) : '';
		$slug       = isset( $body['slug'] ) ? sanitize_title( $body['slug'] ) : '';
		$product_id = absint( $body['product_id'] ?? 0 );
		$quantity   = max( 1, absint( $body['quantity'] ?? 1 ) );
		$coupon_id  = 0;

		if ( array_key_exists( 'coupon_id', $body ) ) {
			$raw_coupon_id = $body['coupon_id'];
			if ( is_bool( $raw_coupon_id ) || ! is_scalar( $raw_coupon_id ) || ! preg_match( '/^\d+$/', trim( (string) $raw_coupon_id ) ) ) {
				return $this->json_error( __( 'Select a valid WooCommerce coupon.', 'tukiflow-direct-checkout-woocommerce' ), 422 );
			}

			$coupon_id = absint( $raw_coupon_id );
		}

		if ( '' === $title ) {
			return $this->json_error( __( 'Page title is required.', 'tukiflow-direct-checkout-woocommerce' ), 422 );
		}

		/**
		 * Validates a create request before anything is saved.
		 *
		 * Return a WP_Error to reject the request, for example when extra
		 * fields sent by an add-on are invalid.
		 *
		 * @since 1.3.0
		 *
		 * @param null|WP_Error $error Null to continue.
		 * @param array         $body  Decoded JSON request body.
		 */
		$error = apply_filters( 'tfdc_rest_landing_page_validate', null, $body );
		if ( is_wp_error( $error ) ) {
			return $error;
		}

		$products = array(
			array(
				'product_id'   => $product_id,
				'quantity'     => $quantity,
				'variation_id' => absint( $body['variation_id'] ?? 0 ),
			),
		);

		/**
		 * Filters the product rows requested for a new landing page.
		 *
		 * Rows contain `product_id` and `quantity`, and may carry extra keys.
		 * Since 1.4.0 the default row also has `variation_id`, the starting
		 * option of a variable product (0 for the store default).
		 * The first row becomes the page's main product. Return a WP_Error to
		 * reject the request.
		 *
		 * @since 1.3.0
		 *
		 * @param array[]|WP_Error $products Requested product rows.
		 * @param array            $body     Decoded JSON request body.
		 */
		$products = apply_filters( 'tfdc_rest_landing_page_products', $products, $body );
		if ( is_wp_error( $products ) ) {
			return $products;
		}

		if ( ! is_array( $products ) || empty( $products ) ) {
			return $this->json_error( __( 'Select a product that is available for purchase.', 'tukiflow-direct-checkout-woocommerce' ), 422 );
		}

		foreach ( $products as $row ) {
			$product = is_array( $row ) ? wc_get_product( absint( $row['product_id'] ?? 0 ) ) : false;
			if ( ! TFDC_Landing_Checkout::is_selectable_product( $product ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				return $this->json_error( __( 'Select a product that is available for purchase.', 'tukiflow-direct-checkout-woocommerce' ), 422 );
			}
		}

		$primary    = reset( $products );
		$product_id = absint( $primary['product_id'] );
		$quantity   = max( 1, absint( $primary['quantity'] ?? 1 ) );

		if ( $coupon_id ) {
			$coupon = TFDC_Landing_Checkout::get_selectable_coupon( $coupon_id );
			if ( is_wp_error( $coupon ) ) {
				return $coupon;
			}
		}

		// The product lives in the page's TukiFlow settings, so the shortcode only marks where checkout goes.
		$content = self::get_product_blocks( wc_get_product( $product_id ) )
			. "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html__( 'Complete your order', 'tukiflow-direct-checkout-woocommerce' ) . "</h2>\n<!-- /wp:heading -->\n\n"
			. "<!-- wp:shortcode -->\n[tukiflow]\n<!-- /wp:shortcode -->";

		/**
		 * Filters the content of a landing page created from the admin.
		 *
		 * @since 1.3.1
		 *
		 * @param string  $content    Block markup: product photo and description, then checkout.
		 * @param int     $product_id Main product ID.
		 * @param int     $quantity   Quantity.
		 * @param array[] $products   Validated product rows.
		 */
		$content = (string) apply_filters( 'tfdc_landing_page_content', $content, $product_id, $quantity, $products );

		$page_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => $title,
					'post_name'    => $slug,
					'post_content' => $content,
				)
			),
			true
		);

		if ( is_wp_error( $page_id ) ) {
			return $this->json_error( $page_id->get_error_message(), 500 );
		}

		update_post_meta( $page_id, TFDC_Landing_Checkout::META_ENABLED, 'yes' );
		TFDC_Landing_Checkout::set_page_product( $page_id, $product_id, $quantity );
		TFDC_Landing_Checkout::set_page_variation( $page_id, absint( $primary['variation_id'] ?? 0 ) );
		if ( $coupon_id ) {
			update_post_meta( $page_id, TFDC_Landing_Checkout::META_COUPON_ID, $coupon_id );
		} else {
			delete_post_meta( $page_id, TFDC_Landing_Checkout::META_COUPON_ID );
		}
		update_post_meta( $page_id, TFDC_Landing_Checkout::META_NEW_PAGE_NOTICE, 'yes' );

		/**
		 * Fires after a landing page is created from the admin UI.
		 *
		 * @since 1.3.0
		 *
		 * @param int     $page_id  New page ID.
		 * @param array[] $products Validated product rows.
		 * @param array   $body     Decoded JSON request body.
		 */
		do_action( 'tfdc_rest_landing_page_created', $page_id, $products, $body );

		return rest_ensure_response( $this->format_page( get_post( $page_id ) ) );
	}

	/**
	 * Format page data for the admin UI.
	 *
	 * @param WP_Post $post Page post.
	 * @return array
	 */
	private function format_page( $post ) {
		$is_landing = TFDC_Landing_Checkout::is_enabled_for_page( $post->ID );
		$listed     = TFDC_Landing_Checkout::get_listed_product( $post );
		$product_id = $listed['product_id'];
		$quantity   = $listed['quantity'];
		$coupon_id  = $is_landing ? TFDC_Landing_Checkout::get_page_coupon_id( $post->ID ) : 0;
		$product    = $product_id ? wc_get_product( $product_id ) : null;
		$row        = $product ? array(
			'id'       => $product_id,
			'name'     => wp_strip_all_tags( $product->get_formatted_name() ),
			'quantity' => $quantity,
			'image'    => self::get_product_image_url( $product ),
		) : null;

		$status = get_post_status_object( $post->post_status );

		$data = array(
			'id'           => $post->ID,
			'title'        => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
			'slug'         => $post->post_name,
			'source'       => $is_landing ? 'landing' : 'shortcode',
			'status'       => $post->post_status,
			'status_label' => $status ? $status->label : $post->post_status,
			'modified'     => wp_date( get_option( 'date_format' ), (int) get_post_timestamp( $post, 'modified' ) ),
			'preview_url'  => 'publish' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post ),
			'product'   => $row,
			'products'  => $row ? array( $row ) : array(),
			'coupon'    => $coupon_id ? TFDC_Landing_Checkout::get_coupon_admin_data( $coupon_id ) : null,
			'edit_url'  => get_edit_post_link( $post->ID, 'raw' ),
			'view_url'  => get_permalink( $post ),
		);

		/**
		 * Filters landing page data returned to the admin UI.
		 *
		 * @since 1.3.0
		 *
		 * @param array   $data Page data.
		 * @param WP_Post $post Page post.
		 */
		return apply_filters( 'tfdc_rest_landing_page', $data, $post );
	}

	/**
	 * Block markup that introduces the product above the checkout: its photo
	 * beside its name and description. The merchant edits it like any content.
	 *
	 * @param WC_Product|false|null $product Product.
	 * @return string
	 */
	private static function get_product_blocks( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return '';
		}

		$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : null;

		$text = $product->get_short_description();
		if ( '' === trim( wp_strip_all_tags( $text ) ) && $parent ) {
			$text = $parent->get_short_description();
		}
		if ( '' === trim( wp_strip_all_tags( $text ) ) ) {
			$text = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $product->get_description() ? $product->get_description() : ( $parent ? $parent->get_description() : '' ) ) ), 55 );
		}

		$details = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( wp_strip_all_tags( $product->get_name() ) ) . "</h2>\n<!-- /wp:heading -->";

		// Paragraph blocks hold plain text, so keep the description's paragraphs and drop its markup.
		$paragraphs = preg_split( '/\n\s*\n/', trim( wp_strip_all_tags( str_replace( array( '</p>', '<br>', '<br/>', '<br />' ), array( "</p>\n\n", "\n", "\n", "\n" ), $text ) ) ) );
		foreach ( array_filter( array_map( 'trim', $paragraphs ) ) as $paragraph ) {
			$details .= "\n\n<!-- wp:paragraph -->\n<p>" . nl2br( esc_html( $paragraph ), false ) . "</p>\n<!-- /wp:paragraph -->";
		}

		$image_id = $product->get_image_id();
		if ( ! $image_id && $parent ) {
			$image_id = $parent->get_image_id();
		}
		$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'large' ) : '';

		if ( ! $image_url ) {
			return $details . "\n\n";
		}

		$alt = trim( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) );
		$alt = '' !== $alt ? $alt : wp_strip_all_tags( $product->get_name() );

		return '<!-- wp:columns {"verticalAlignment":"center"} -->' . "\n"
			. '<div class="wp-block-columns are-vertically-aligned-center"><!-- wp:column {"verticalAlignment":"center"} -->' . "\n"
			. '<div class="wp-block-column is-vertically-aligned-center"><!-- wp:image {"id":' . absint( $image_id ) . ',"sizeSlug":"large","linkDestination":"none"} -->' . "\n"
			. '<figure class="wp-block-image size-large"><img src="' . esc_url( $image_url ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . absint( $image_id ) . '"/></figure>' . "\n"
			. '<!-- /wp:image --></div>' . "\n"
			. '<!-- /wp:column -->' . "\n\n"
			. '<!-- wp:column {"verticalAlignment":"center"} -->' . "\n"
			. '<div class="wp-block-column is-vertically-aligned-center">' . $details . '</div>' . "\n"
			. '<!-- /wp:column --></div>' . "\n"
			. "<!-- /wp:columns -->\n\n";
	}

	/**
	 * Get a product thumbnail URL, falling back to the parent product for variations.
	 *
	 * @param WC_Product $product Product object.
	 * @return string
	 */
	public static function get_product_image_url( $product ) {
		$image_id = $product->get_image_id();

		if ( ! $image_id && $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent ) {
				$image_id = $parent->get_image_id();
			}
		}

		return $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';
	}
}
