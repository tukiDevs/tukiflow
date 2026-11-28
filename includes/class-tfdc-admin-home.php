<?php
/**
 * Data for the TukiFlow Home screen.
 *
 * @package TukiFlow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the Home screen's checklist, suggestions, and summary.
 *
 * Everything is computed server-side and printed with the page, so Home is
 * correct on its first paint instead of filling in after a request.
 * Dismissals are stored per user: one administrator finishing setup does not
 * change what the others see.
 */
class TFDC_Admin_Home {

	const META_CHECKLIST_DISMISSED = 'tfdc_home_checklist_dismissed';
	const META_DISMISSED           = 'tfdc_home_dismissed';

	/**
	 * Days a landing page may stay a draft before Home suggests publishing it.
	 */
	const STALE_DRAFT_DAYS = 3;

	/**
	 * Most suggestions shown at once.
	 */
	const MAX_SUGGESTIONS = 5;

	/**
	 * Build the Home screen data.
	 *
	 * @return array
	 */
	public static function get_data() {
		$settings  = TFDC_Admin::get_settings();
		$pages     = self::get_landing_pages();
		$published = 0;
		$drafts    = 0;

		foreach ( $pages as $page ) {
			if ( 'publish' === $page->post_status ) {
				++$published;
			} else {
				++$drafts;
			}
		}

		$user_id             = get_current_user_id();
		$checklist_dismissed = (bool) get_user_meta( $user_id, self::META_CHECKLIST_DISMISSED, true );
		$checklist           = self::get_checklist( $settings, count( $pages ), $published );
		$setup_complete      = ! in_array( false, wp_list_pluck( $checklist, 'done' ), true );

		return array(
			'isNew'          => 0 === count( $pages ),
			'checklist'      => $checklist,
			'showChecklist'  => ! $checklist_dismissed && ! $setup_complete,
			'suggestions'    => self::get_suggestions( $settings, $pages ),
			'recent'         => array_map( array( __CLASS__, 'format_page' ), array_slice( $pages, 0, 5 ) ),
			'stats'          => array(
				'published' => $published,
				'drafts'    => $drafts,
				'buyNow'    => self::describe_buy_now( $settings ),
			),
			'orders'         => TFDC_Order_Source::get_stats(),
		);
	}

	/**
	 * Whether the current user dismissed a suggestion or notice.
	 *
	 * @since 1.4.0
	 *
	 * @param string $id Suggestion or notice ID.
	 * @return bool
	 */
	public static function is_dismissed( $id ) {
		return in_array( sanitize_key( $id ), self::get_dismissed(), true );
	}

	/**
	 * Dismiss the checklist or one suggestion for the current user.
	 *
	 * @param string $id `checklist` or a suggestion ID.
	 * @return bool
	 */
	public static function dismiss( $id ) {
		$user_id = get_current_user_id();
		$id      = sanitize_key( $id );

		if ( ! $user_id || '' === $id ) {
			return false;
		}

		if ( 'checklist' === $id ) {
			return (bool) update_user_meta( $user_id, self::META_CHECKLIST_DISMISSED, 1 );
		}

		$dismissed   = self::get_dismissed();
		$dismissed[] = $id;

		return (bool) update_user_meta( $user_id, self::META_DISMISSED, array_values( array_unique( $dismissed ) ) );
	}

	/**
	 * Landing pages and shortcode pages, most recently modified first.
	 *
	 * @return WP_Post[]
	 */
	private static function get_landing_pages() {
		$page_ids = TFDC_Landing_Checkout::get_listed_page_ids();
		if ( empty( $page_ids ) ) {
			return array();
		}

		return get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => TFDC_Landing_Checkout::LISTED_STATUSES,
				'post__in'       => $page_ids,
				'posts_per_page' => 100,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
	}

	/**
	 * Setup steps and whether each is done.
	 *
	 * @param array $settings  Plugin settings.
	 * @param int   $count     Landing page count.
	 * @param int   $published Published landing page count.
	 * @return array[]
	 */
	private static function get_checklist( $settings, $count, $published ) {
		return array(
			array(
				'id'          => 'buy-now',
				'title'       => __( 'Turn on Buy Now', 'tukiflow-direct-checkout-woocommerce' ),
				'description' => __( 'Shoppers go from a product page straight to checkout.', 'tukiflow-direct-checkout-woocommerce' ),
				'done'        => ! empty( $settings['buy_now_enabled'] ),
				'action'      => __( 'Set up Buy Now', 'tukiflow-direct-checkout-woocommerce' ),
				'url'         => TFDC_Admin::screen_url( 'tukiflow-buy-now' ),
			),
			array(
				'id'          => 'create',
				'title'       => __( 'Create a landing page', 'tukiflow-direct-checkout-woocommerce' ),
				'description' => __( 'Pick a product, and TukiFlow builds a page with checkout under it.', 'tukiflow-direct-checkout-woocommerce' ),
				'done'        => $count > 0,
				'action'      => __( 'Create', 'tukiflow-direct-checkout-woocommerce' ),
				'url'         => TFDC_Admin::screen_url( 'tukiflow-landing-pages', array( 'action' => 'new' ) ),
			),
			array(
				'id'          => 'publish',
				'title'       => __( 'Publish it', 'tukiflow-direct-checkout-woocommerce' ),
				'description' => __( 'Review the draft in the editor, publish it, and share the link.', 'tukiflow-direct-checkout-woocommerce' ),
				'done'        => $published > 0,
				'action'      => __( 'Open landing pages', 'tukiflow-direct-checkout-woocommerce' ),
				'url'         => TFDC_Admin::screen_url( 'tukiflow-landing-pages' ),
			),
		);
	}

	/**
	 * Observations about the store a merchant could act on today.
	 *
	 * @param array     $settings Plugin settings.
	 * @param WP_Post[] $pages    Landing pages.
	 * @return array[]
	 */
	private static function get_suggestions( $settings, $pages ) {
		$suggestions = array();

		if ( empty( $settings['buy_now_enabled'] ) ) {
			$suggestions[] = array(
				'id'          => 'buy-now-off',
				'title'       => __( 'Buy Now is turned off', 'tukiflow-direct-checkout-woocommerce' ),
				'description' => __( 'Shoppers have to go through the cart to buy.', 'tukiflow-direct-checkout-woocommerce' ),
				'action'      => __( 'Turn it on', 'tukiflow-direct-checkout-woocommerce' ),
				'url'         => TFDC_Admin::screen_url( 'tukiflow-buy-now' ),
			);
		} elseif ( empty( $settings['buy_now_on_loop'] ) ) {
			$suggestions[] = array(
				'id'          => 'loop-off',
				'title'       => __( 'Buy Now is off on shop pages', 'tukiflow-direct-checkout-woocommerce' ),
				'description' => __( 'Shoppers browsing your shop grid have to open each product first.', 'tukiflow-direct-checkout-woocommerce' ),
				'action'      => __( 'Show it on shop pages', 'tukiflow-direct-checkout-woocommerce' ),
				'url'         => TFDC_Admin::screen_url( 'tukiflow-buy-now' ),
			);
		}

		foreach ( $pages as $page ) {
			$title = html_entity_decode( wp_strip_all_tags( get_the_title( $page ) ), ENT_QUOTES, get_bloginfo( 'charset' ) );

			if ( 'publish' === $page->post_status && ! self::page_product_is_available( $page ) ) {
				$suggestions[] = array(
					'id'          => 'stock-' . $page->ID,
					'title'       => sprintf(
						/* translators: %s: landing page title. */
						__( '“%s” sells a product that can’t be bought right now', 'tukiflow-direct-checkout-woocommerce' ),
						$title
					),
					'description' => __( 'Shoppers see a notice instead of checkout. Restock the product or choose another one.', 'tukiflow-direct-checkout-woocommerce' ),
					'action'      => __( 'Edit page', 'tukiflow-direct-checkout-woocommerce' ),
					'url'         => (string) get_edit_post_link( $page->ID, 'raw' ),
				);
			}

			$age = time() - (int) get_post_timestamp( $page, 'modified' );
			if ( 'draft' === $page->post_status && $age > self::STALE_DRAFT_DAYS * DAY_IN_SECONDS ) {
				$suggestions[] = array(
					'id'          => 'draft-' . $page->ID,
					'title'       => sprintf(
						/* translators: %s: landing page title. */
						__( '“%s” is still a draft', 'tukiflow-direct-checkout-woocommerce' ),
						$title
					),
					'description' => sprintf(
						/* translators: %s: time since the page was edited, e.g. "5 days". */
						__( 'Last edited %s ago. Shoppers can’t see it until you publish it.', 'tukiflow-direct-checkout-woocommerce' ),
						human_time_diff( (int) get_post_timestamp( $page, 'modified' ) )
					),
					'action'      => __( 'Review and publish', 'tukiflow-direct-checkout-woocommerce' ),
					'url'         => (string) get_edit_post_link( $page->ID, 'raw' ),
				);
			}
		}

		$dismissed   = self::get_dismissed();
		$suggestions = array_values(
			array_filter(
				$suggestions,
				function ( $suggestion ) use ( $dismissed ) {
					return ! in_array( $suggestion['id'], $dismissed, true );
				}
			)
		);

		return array_slice( $suggestions, 0, self::MAX_SUGGESTIONS );
	}

	/**
	 * Whether a landing page's main product can be bought right now.
	 *
	 * @param WP_Post $page Page post.
	 * @return bool
	 */
	private static function page_product_is_available( $page ) {
		$product = self::get_page_product( $page );

		return $product && $product->is_purchasable() && $product->is_in_stock();
	}

	/**
	 * Summarize where Buy Now is shown.
	 *
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	private static function describe_buy_now( $settings ) {
		if ( empty( $settings['buy_now_enabled'] ) ) {
			return __( 'Off', 'tukiflow-direct-checkout-woocommerce' );
		}

		$places = array( __( 'Product pages', 'tukiflow-direct-checkout-woocommerce' ) );
		if ( ! empty( $settings['buy_now_on_loop'] ) ) {
			$places[] = __( 'shop pages', 'tukiflow-direct-checkout-woocommerce' );
		}
		if ( 'disabled' !== $settings['sticky_buy_now'] ) {
			$places[] = __( 'sticky bar', 'tukiflow-direct-checkout-woocommerce' );
		}

		return implode( ' · ', $places );
	}

	/**
	 * Format a landing page for the recent list.
	 *
	 * @param WP_Post $page Page post.
	 * @return array
	 */
	private static function format_page( $page ) {
		$product = self::get_page_product( $page );
		$status  = get_post_status_object( $page->post_status );

		return array(
			'id'          => $page->ID,
			'title'       => html_entity_decode( wp_strip_all_tags( get_the_title( $page ) ), ENT_QUOTES, get_bloginfo( 'charset' ) ),
			'status'      => $page->post_status,
			'statusLabel' => $status ? $status->label : $page->post_status,
			'product'     => $product ? wp_strip_all_tags( $product->get_name() ) : '',
			'modified'    => sprintf(
				/* translators: %s: time since the page was edited, e.g. "2 days". */
				__( '%s ago', 'tukiflow-direct-checkout-woocommerce' ),
				human_time_diff( (int) get_post_timestamp( $page, 'modified' ) )
			),
			'editUrl'     => (string) get_edit_post_link( $page->ID, 'raw' ),
		);
	}

	/**
	 * The product a landing page or shortcode page sells.
	 *
	 * @param WP_Post $page Page post.
	 * @return WC_Product|false|null
	 */
	private static function get_page_product( $page ) {
		$listed = TFDC_Landing_Checkout::get_listed_product( $page );

		return wc_get_product( $listed['product_id'] );
	}

	/**
	 * Suggestion IDs the current user dismissed.
	 *
	 * @return string[]
	 */
	private static function get_dismissed() {
		$dismissed = get_user_meta( get_current_user_id(), self::META_DISMISSED, true );

		return is_array( $dismissed ) ? array_map( 'sanitize_key', $dismissed ) : array();
	}
}
