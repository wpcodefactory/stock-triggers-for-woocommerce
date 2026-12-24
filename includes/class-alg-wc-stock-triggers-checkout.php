<?php
/**
 * Stock Triggers for WooCommerce - Checkout Class
 *
 * Keeps stock right when a shopper pays for the same order again, e.g., after a declined card.
 *
 * WooCommerce reuses the unpaid order and creates its items again, so the note of how much stock was taken is lost. The stock could not be restored later, and the shopper could not buy the last unit, which their own order was holding.
 *
 * @version 2.0.0
 * @since   2.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Stock_Triggers
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Triggers_Checkout' ) ) :

	/**
	 * Alg_WC_Stock_Triggers_Checkout class.
	 *
	 * @version 2.0.0
	 * @since   2.0.0
	 */
	class Alg_WC_Stock_Triggers_Checkout {

		/**
		 * ID of the order that gave its stock back for the time of the retry.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @var int
		 */
		public $retry_order_id = 0;

		/**
		 * Quantities taken by the shopper's own unpaid order: product ID => quantity.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @var array
		 */
		public $own_stock = array();

		/**
		 * Is WooCommerce's stock hold switched off for the current order.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @var bool
		 */
		public $hold_removed = false;

		/**
		 * Constructor.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function __construct() {
			// Retry: give the stock back before the checks, take it again after the order is ready.
			add_action( 'woocommerce_before_checkout_process', array( $this, 'retry_start' ) );
			add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( $this, 'retry_start_block' ), 10, 2 );
			add_action( 'woocommerce_checkout_order_processed', array( $this, 'retry_end' ), PHP_INT_MAX );
			add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'retry_end' ), PHP_INT_MAX );
			add_action( 'shutdown', array( $this, 'retry_aborted' ), 0 );

			// Cart and checkout pages: do not count the shopper's own order against them.
			add_action( 'woocommerce_check_cart_items', array( $this, 'check_cart_start' ), 0 );
			add_action( 'woocommerce_check_cart_items', array( $this, 'check_cart_end' ), 2 );

			// Do not count the same units twice: as taken and as held.
			add_action( 'woocommerce_checkout_order_created', array( $this, 'skip_hold' ), 9 );
			add_action( 'woocommerce_checkout_order_created', array( $this, 'restore_hold' ), 11 );
			add_action( 'woocommerce_reduce_order_stock', array( $this, 'release_hold' ) );
		}

		/**
		 * Is stock reduced.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param WC_Order $order Order.
		 *
		 * @return bool
		 */
		public function is_stock_reduced( $order ) {
			return (bool) $order->get_data_store()->get_stock_reduced( $order->get_id() );
		}

		/**
		 * Get the shopper's own unpaid order with stock taken, if it is for the same cart.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $session_key Session key with the order ID.
		 *
		 * @return WC_Order|false
		 */
		public function get_own_order( $session_key ) {
			if ( ! WC()->session || ! WC()->cart ) {
				return false;
			}
			$order_id = absint( WC()->session->get( $session_key ) );
			$order    = ( $order_id ? wc_get_order( $order_id ) : false );
			return (
				is_a( $order, 'WC_Order' ) &&
				$order->has_status( array( 'pending', 'failed' ) ) &&
				$order->has_cart_hash( WC()->cart->get_cart_hash() ) &&
				$this->is_stock_reduced( $order ) ?
				$order :
				false
			);
		}

		/**
		 * Retry start.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function retry_start() {
			$this->give_back( $this->get_own_order( 'order_awaiting_payment' ) );
		}

		/**
		 * Retry start (block checkout).
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param WC_Customer     $customer Customer.
		 * @param WP_REST_Request $request  Request.
		 */
		public function retry_start_block( $customer, $request ) {
			if (
				is_a( $request, 'WP_REST_Request' ) &&
				'POST' === $request->get_method() &&
				preg_match( '#^/wc/store(/v\d+)?/checkout$#', $request->get_route() )
			) {
				$this->give_back( $this->get_own_order( 'store_api_draft_order' ) );
			}
		}

		/**
		 * Give back.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param WC_Order|false $order Order.
		 */
		public function give_back( $order ) {
			if ( ! $order || $this->retry_order_id ) {
				return;
			}
			wc_maybe_increase_stock_levels( $order->get_id() );
			$this->retry_order_id = $order->get_id();

			// The cart holds product objects that were loaded before the stock was given back.
			foreach ( WC()->cart->cart_contents as $key => $values ) {
				$product = ( isset( $values['data'] ) ? $values['data'] : false );
				if ( is_a( $product, 'WC_Product' ) && $product->managing_stock() ) {
					$fresh = wc_get_product( $product->get_id() );
					if ( $fresh ) {
						if ( 'parent' === $product->get_manage_stock() ) {
							$product->set_parent_data( $fresh->get_parent_data() );
						} else {
							$product->set_stock_quantity( $fresh->get_stock_quantity( 'edit' ) );
						}
						$product->set_stock_status( $fresh->get_stock_status( 'edit' ) );
					}
				}
			}
		}

		/**
		 * Retry end.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function retry_end() {
			$order_id             = $this->retry_order_id;
			$this->retry_order_id = 0;
			if ( $order_id ) {
				// Does nothing when a trigger has already taken the stock.
				wc_maybe_reduce_stock_levels( $order_id );
			}
		}

		/**
		 * Retry aborted, e.g., because of a missing field: the order takes its stock again, if it is still there.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function retry_aborted() {
			if ( ! $this->retry_order_id ) {
				return;
			}
			$order = wc_get_order( $this->retry_order_id );
			if ( ! $order || ! $order->has_status( array( 'pending', 'failed' ) ) || $this->is_stock_reduced( $order ) ) {
				return;
			}
			$needed = array();
			foreach ( $order->get_items() as $item ) {
				$product = $item->get_product();
				if ( $product && $product->managing_stock() && ! $product->backorders_allowed() ) {
					$id            = $product->get_stock_managed_by_id();
					$needed[ $id ] = ( isset( $needed[ $id ] ) ? $needed[ $id ] : 0 ) + $item->get_quantity();
					if ( $product->get_stock_quantity() < $needed[ $id ] ) {
						return;
					}
				}
			}
			$this->retry_end();
		}

		/**
		 * Check cart start.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function check_cart_start() {
			$order = $this->get_own_order( 'order_awaiting_payment' );
			if ( ! $order ) {
				return;
			}
			foreach ( $order->get_items() as $item ) {
				$product = $item->get_product();
				$reduced = $item->get_meta( '_reduced_stock', true );
				if ( $product && $reduced ) {
					$id                     = $product->get_stock_managed_by_id();
					$this->own_stock[ $id ] = ( isset( $this->own_stock[ $id ] ) ? $this->own_stock[ $id ] : 0 ) + $reduced;
				}
			}
			if ( $this->own_stock ) {
				add_filter( 'woocommerce_product_is_in_stock', array( $this, 'own_is_in_stock' ), PHP_INT_MAX, 2 );
				add_filter( 'woocommerce_cart_item_required_stock_is_not_enough', array( $this, 'own_is_not_enough' ), PHP_INT_MAX, 2 );
			}
		}

		/**
		 * Check cart end.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function check_cart_end() {
			$this->own_stock = array();
			remove_filter( 'woocommerce_product_is_in_stock', array( $this, 'own_is_in_stock' ), PHP_INT_MAX );
			remove_filter( 'woocommerce_cart_item_required_stock_is_not_enough', array( $this, 'own_is_not_enough' ), PHP_INT_MAX );
		}

		/**
		 * Own is in stock.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param bool       $is_in_stock Is in stock.
		 * @param WC_Product $product     Product.
		 *
		 * @return bool
		 */
		public function own_is_in_stock( $is_in_stock, $product ) {
			return ( $is_in_stock || ! empty( $this->own_stock[ $product->get_stock_managed_by_id() ] ) );
		}

		/**
		 * Own is not enough.
		 *
		 * The cart is the same as the order, so the order's own units cover it.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param bool       $is_not_enough Is not enough.
		 * @param WC_Product $product       Product.
		 *
		 * @return bool
		 */
		public function own_is_not_enough( $is_not_enough, $product ) {
			return ( $is_not_enough && empty( $this->own_stock[ $product->get_stock_managed_by_id() ] ) );
		}

		/**
		 * Skip hold.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param WC_Order $order Order.
		 */
		public function skip_hold( $order ) {
			if ( is_a( $order, 'WC_Order' ) && $this->is_stock_reduced( $order ) ) {
				$this->hold_removed = remove_action( 'woocommerce_checkout_order_created', 'wc_reserve_stock_for_order' );
			}
		}

		/**
		 * Restore hold.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function restore_hold() {
			if ( $this->hold_removed ) {
				add_action( 'woocommerce_checkout_order_created', 'wc_reserve_stock_for_order' );
				$this->hold_removed = false;
			}
		}

		/**
		 * Release hold.
		 *
		 * WooCommerce does this itself since v11.3.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param WC_Order $order Order.
		 */
		public function release_hold( $order ) {
			if ( function_exists( 'wc_release_stock_for_order' ) ) {
				wc_release_stock_for_order( $order );
			}
		}
	}

endif;

return new Alg_WC_Stock_Triggers_Checkout();
