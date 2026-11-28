<?php
/**
 * Tags WooCommerce orders that came through TukiFlow.
 *
 * @package TukiFlow
 */

defined( 'ABSPATH' ) || exit;

/**
 * Remembers the last TukiFlow step in the shopper's WooCommerce session
 * (Buy Now, a landing page or a `[tukiflow]` page) and copies it onto the
 * order when checkout creates it.
 *
 * Order meta (written through order CRUD, so HPOS on and off both work):
 * - `_tfdc_source`    `buy_now`, `landing` or `shortcode`.
 * - `_tfdc_source_id` Product ID (Buy Now; the parent for a variation) or page/post ID.
 *
 * Moved from TukiFlow Pro's analytics in 1.4.0 with the same keys, so orders
 * Pro tagged before stay valid.
 *
 * @since 1.4.0
 */
class TFDC_Order_Source {

	const SESSION_KEY        = 'tfdc_attribution';
	const META_SOURCE        = '_tfdc_source';
	const META_SOURCE_ID     = '_tfdc_source_id';
	const WINDOW             = DAY_IN_SECONDS;
	const STATS_TRANSIENT    = 'tfdc_order_source_stats';
	const STATS_DAYS         = 30;
	const MILESTONE          = 25;
	const MILESTONE_OPTION   = 'tfdc_order_milestone';
	const MILESTONE_DISMISS  = 'milestone-25';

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
		add_action( 'tfdc_buy_now_added', array( $this, 'remember_buy_now' ), 10, 3 );
		add_action( 'tfdc_landing_cart_prepared', array( $this, 'remember_landing' ) );
		add_action( 'tfdc_shortcode_cart_prepared', array( $this, 'remember_shortcode' ) );
		add_action( 'woocommerce_checkout_order_created', array( $this, 'record' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'record' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'order_changed' ), 10, 4 );
		add_action( 'woocommerce_order_refunded', array( $this, 'order_refunded' ) );
	}

	/**
	 * Source keys, in display order.
	 *
	 * @return string[]
	 */
	public static function sources() {
		return array( 'buy_now', 'landing', 'shortcode' );
	}

	/**
	 * Buy Now filled the cart.
	 *
	 * @param int $product_id   Product ID sent by the button.
	 * @param int $quantity     Quantity added.
	 * @param int $variation_id Variation ID, or 0.
	 */
	public function remember_buy_now( $product_id, $quantity, $variation_id ) {
		$product = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( $product && $product->is_type( 'variation' ) ) {
			$product_id = $product->get_parent_id();
		}

		$this->remember( 'buy_now', absint( $product_id ) );
	}

	/**
	 * A landing page prepared its checkout cart.
	 *
	 * @param int $page_id Landing page ID.
	 */
	public function remember_landing( $page_id ) {
		$this->remember( 'landing', absint( $page_id ) );
	}

	/**
	 * A `[tukiflow]` page prepared its checkout cart.
	 *
	 * @param int $post_id Post containing the shortcode.
	 */
	public function remember_shortcode( $post_id ) {
		$this->remember( 'shortcode', absint( $post_id ) );
	}

	/**
	 * Copy the session's TukiFlow source onto a new checkout order.
	 *
	 * @param WC_Order $order New order.
	 */
	public function record( $order ) {
		if ( ! $order instanceof WC_Order || ! WC()->session || '' !== (string) $order->get_meta( self::META_SOURCE ) ) {
			return;
		}

		$attribution = WC()->session->get( self::SESSION_KEY );
		WC()->session->__unset( self::SESSION_KEY );

		if (
			! is_array( $attribution )
			|| ! in_array( $attribution['source'] ?? '', self::sources(), true )
			|| empty( $attribution['object_id'] )
			|| time() - absint( $attribution['time'] ?? 0 ) > self::WINDOW
		) {
			return;
		}

		$source    = (string) $attribution['source'];
		$object_id = absint( $attribution['object_id'] );

		$order->update_meta_data( self::META_SOURCE, $source );
		$order->update_meta_data( self::META_SOURCE_ID, $object_id );
		$order->save_meta_data();

		delete_transient( self::STATS_TRANSIENT );

		/**
		 * Fires after TukiFlow tagged a new order with the step it came from.
		 *
		 * Runs once per order, at checkout. An order created already paid can
		 * be counted here, since no later status change will report it.
		 *
		 * @since 1.4.0
		 *
		 * @param WC_Order $order     Order.
		 * @param string   $source    `buy_now`, `landing` or `shortcode`.
		 * @param int      $object_id Product ID (Buy Now) or page/post ID.
		 */
		do_action( 'tfdc_order_source_recorded', $order, $source, $object_id );
	}

	/**
	 * A tagged order changed status: the Home numbers are out of date.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Previous status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public function order_changed( $order_id, $from, $to, $order ) {
		if ( $order instanceof WC_Order && '' !== (string) $order->get_meta( self::META_SOURCE ) ) {
			delete_transient( self::STATS_TRANSIENT );
		}
	}

	/**
	 * A tagged order was refunded: the Home revenue is out of date.
	 *
	 * @param int $order_id Order ID.
	 */
	public function order_refunded( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order && '' !== (string) $order->get_meta( self::META_SOURCE ) ) {
			delete_transient( self::STATS_TRANSIENT );
		}
	}

	/**
	 * Where an order came from.
	 *
	 * @param WC_Order|int $order Order or order ID.
	 * @return array{source?: string, object_id?: int} Empty when the order isn't tagged.
	 */
	public static function get( $order ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( absint( $order ) );
		if ( ! $order instanceof WC_Order ) {
			return array();
		}

		$source = (string) $order->get_meta( self::META_SOURCE );
		if ( ! in_array( $source, self::sources(), true ) ) {
			return array();
		}

		return array(
			'source'    => $source,
			'object_id' => absint( $order->get_meta( self::META_SOURCE_ID ) ),
		);
	}

	/**
	 * Tagged orders paid in the last 30 days and their revenue after refunds, for
	 * Home. An order counts on the day it was paid, or, when WooCommerce has no
	 * paid date (cash on delivery while Processing), the day it was placed. Pro
	 * Analytics counts orders on the same day.
	 *
	 * Cached until a tagged order changes status, is refunded, or 12 hours pass.
	 *
	 * @return array{orders: int, revenue: float, revenueFormatted: string, days: int, total: int}
	 */
	public static function get_stats() {
		$stats = get_transient( self::STATS_TRANSIENT );
		if ( is_array( $stats ) && isset( $stats['orders'], $stats['revenue'], $stats['total'] ) ) {
			$stats['revenueFormatted'] = self::format_money( $stats['revenue'] );
			return $stats;
		}

		$since   = time() - self::STATS_DAYS * DAY_IN_SECONDS;
		$revenue = 0.0;
		$ids     = array();

		// Paid in the window, plus orders placed in the window that have no paid date yet.
		$candidates = array_unique(
			array_merge(
				self::query_paid_order_ids(
					array(
						'date_paid' => '>' . $since,
						'limit'     => -1,
					)
				),
				self::query_paid_order_ids(
					array(
						'date_created' => '>' . $since,
						'limit'        => -1,
					)
				)
			)
		);

		foreach ( $candidates as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}

			$day = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();
			if ( ! $day || $day->getTimestamp() <= $since ) {
				continue;
			}

			$ids[]    = $order_id;
			$revenue += (float) $order->get_total() - (float) $order->get_total_refunded();
		}

		// The all-time count only matters up to the milestone.
		$total = count( $ids ) >= self::MILESTONE ? count( $ids ) : count( self::query_paid_order_ids( array( 'limit' => self::MILESTONE ) ) );

		$stats = array(
			'orders'  => count( $ids ),
			'revenue' => round( $revenue, wc_get_price_decimals() ),
			'days'    => self::STATS_DAYS,
			'total'   => $total,
		);

		set_transient( self::STATS_TRANSIENT, $stats, 12 * HOUR_IN_SECONDS );

		$stats['revenueFormatted'] = self::format_money( $stats['revenue'] );

		return $stats;
	}

	/**
	 * Whether the store has reached the tagged-order milestone.
	 *
	 * Remembered once reached, so later screens don't count orders again.
	 *
	 * @return bool
	 */
	public static function reached_milestone() {
		if ( absint( get_option( self::MILESTONE_OPTION ) ) >= self::MILESTONE ) {
			return true;
		}

		$stats = self::get_stats();
		if ( $stats['total'] >= self::MILESTONE ) {
			update_option( self::MILESTONE_OPTION, self::MILESTONE, false );
			return true;
		}

		return false;
	}

	/**
	 * IDs of tagged orders in a paid status.
	 *
	 * `meta_query` works natively with HPOS. The posts storage ignores it in
	 * wc_get_orders(), so it is added back through WooCommerce's CPT query filter.
	 *
	 * @param array $args Extra wc_get_orders() arguments.
	 * @return int[]
	 */
	private static function query_paid_order_ids( $args ) {
		$meta_query = array(
			array(
				'key'     => self::META_SOURCE,
				'compare' => 'EXISTS',
			),
		);

		$add_meta_query = static function ( $query, $query_vars ) use ( $meta_query ) {
			if ( ! empty( $query_vars['tfdc_tagged'] ) ) {
				$query['meta_query']   = isset( $query['meta_query'] ) && is_array( $query['meta_query'] ) ? $query['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				$query['meta_query'][] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			}
			return $query;
		};

		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $add_meta_query, 10, 2 );

		$ids = wc_get_orders(
			array_merge(
				array(
					'type'        => 'shop_order',
					'status'      => wc_get_is_paid_statuses(),
					'meta_query'  => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin Home only, cached.
					'tfdc_tagged' => true,
					'return'      => 'ids',
				),
				$args
			)
		);

		remove_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $add_meta_query, 10 );

		return array_map( 'absint', (array) $ids );
	}

	/**
	 * A plain-text price in the store currency.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private static function format_money( $amount ) {
		$formatted = html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, get_bloginfo( 'charset' ) );

		return trim( (string) preg_replace( '/\x{00A0}+/u', ' ', $formatted ) );
	}

	/**
	 * Remember the TukiFlow step for order tagging.
	 *
	 * @param string $source    Source key.
	 * @param int    $object_id Product or page ID.
	 */
	private function remember( $source, $object_id ) {
		if ( ! $object_id || ! WC()->session || self::is_bot() ) {
			return;
		}

		WC()->session->set(
			self::SESSION_KEY,
			array(
				'source'    => $source,
				'object_id' => $object_id,
				'time'      => time(),
			)
		);
	}

	/**
	 * Skip obvious crawlers and link previews.
	 *
	 * @return bool
	 */
	private static function is_bot() {
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		return '' === $user_agent || (bool) preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|preview|headless|lighthouse/i', $user_agent );
	}
}

if ( ! function_exists( 'tfdc_get_order_source' ) ) {
	/**
	 * Where a WooCommerce order came from in TukiFlow.
	 *
	 * @since 1.4.0
	 *
	 * @param WC_Order|int $order Order or order ID.
	 * @return array `array( 'source' => string, 'object_id' => int )`, or an empty array.
	 */
	function tfdc_get_order_source( $order ) {
		return TFDC_Order_Source::get( $order );
	}
}

if ( ! function_exists( 'tfdc_order_sources' ) ) {
	/**
	 * Order source keys TukiFlow writes to `_tfdc_source`.
	 *
	 * @since 1.4.0
	 *
	 * @return string[] `buy_now`, `landing`, `shortcode`.
	 */
	function tfdc_order_sources() {
		return TFDC_Order_Source::sources();
	}
}
