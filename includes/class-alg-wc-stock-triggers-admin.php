<?php
/**
 * Stock Triggers for WooCommerce - Admin Class
 *
 * @version 2.0.0
 * @since   1.6.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Stock_Triggers
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Triggers_Admin' ) ) :

	/**
	 * Alg_WC_Stock_Triggers_Admin class.
	 *
	 * @version 2.0.0
	 * @since   1.6.0
	 */
	class Alg_WC_Stock_Triggers_Admin {

		/**
		 * On AJAX order.
		 *
		 * @version 1.7.0
		 * @since   1.7.0
		 *
		 * @var string On AJAX order setting.
		 */
		public $on_ajax_order;

		/**
		 * Adjust line item product stock data.
		 *
		 * @version 1.7.0
		 * @since   1.7.0
		 *
		 * @var array
		 */
		public $adjust_line_item_product_stock_data;

		/**
		 * Constructor.
		 *
		 * @version 1.9.0
		 * @since   1.6.0
		 */
		public function __construct() {
			// Adjust line item product stock.
			if ( 'yes' === get_option( 'alg_wc_stock_triggers_adjust_line_item_product_stock_enabled', 'no' ) ) {
				add_action( 'woocommerce_before_save_order_items', array( $this, 'adjust_line_item_product_stock_start' ) );
				add_action( 'woocommerce_before_save_order_item', array( $this, 'adjust_line_item_product_stock' ), PHP_INT_MAX );
				add_action( 'woocommerce_saved_order_items', array( $this, 'adjust_line_item_product_stock_end' ) );
			}

			// Admin new order.
			$this->on_ajax_order = get_option( 'alg_wc_stock_triggers_increase_on_ajax_order', 'no' );
			if ( 'no' !== $this->on_ajax_order ) {
				add_action( 'woocommerce_ajax_order_items_added', array( $this, 'ajax_order_items_added' ), PHP_INT_MAX, 2 );
			}

			// Bulk actions.
			if ( 'yes' === get_option( 'alg_wc_stock_triggers_shop_order_bulk_actions', 'no' ) ) {
				add_filter( 'bulk_actions-edit-shop_order', array( $this, 'add_bulk_actions' ) );
				add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'add_bulk_actions' ) );
				add_filter( 'handle_bulk_actions-edit-shop_order', array( $this, 'handle_bulk_actions' ), 10, 3 );
				add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( $this, 'handle_bulk_actions' ), 10, 3 );
				add_action( 'admin_notices', array( $this, 'bulk_actions_notice' ) );
			}

			// Debug.
			if ( 'yes' === get_option( 'alg_wc_stock_triggers_debug', 'no' ) ) {
				add_action( 'woocommerce_reduce_order_stock', array( $this, 'debug' ) );
				add_action( 'woocommerce_restore_order_stock', array( $this, 'debug' ) );
			}
		}

		/**
		 * Debug.
		 *
		 * @version 2.0.0
		 * @since   1.2.0
		 *
		 * @param WC_Order $order Order object.
		 */
		public function debug( $order ) {
			// Doing filters.
			$doing_filters = array();
			$triggers      = array_keys( alg_wc_stock_triggers()->core->triggers );
			foreach ( array_keys( alg_wc_stock_triggers()->core->sections ) as $section_id ) {
				$triggers = array_merge( $triggers, apply_filters( 'alg_wc_stock_triggers_section_triggers', array(), $section_id ) );
			}
			foreach ( array_unique( array_filter( $triggers ) ) as $trigger ) {
				if ( doing_filter( $trigger ) ) {
					$doing_filters[] = $trigger;
				}
			}
			$doing_filters = (
				! empty( $doing_filters ) ?
				implode( ', ', $doing_filters ) :
				'n/a'
			);

			// Order items.
			$order_items = array();
			foreach ( $order->get_items() as $item ) {
				if ( ! $item->is_type( 'line_item' ) ) {
					continue;
				}
				$item_stock_reduced = $item->get_meta( '_reduced_stock', true );
				$order_items[]      = sprintf(
					'item_stock_reduced: %s (item_id: %s)',
					( $item_stock_reduced ? $item_stock_reduced : 0 ),
					$item->get_id()
				);
			}
			$order_items = (
				! empty( $order_items ) ?
				implode( ', ', $order_items ) :
				'n/a'
			);

			// Final message.
			$message = sprintf(
				'order_id: %s; current_filter: %s; doing_filters: %s; order_items: %s',
				$order->get_id(),
				current_filter(),
				$doing_filters,
				$order_items
			);
			alg_wc_stock_triggers()->core->add_to_log( $message );
		}

		/**
		 * Adjust line item product stock start.
		 *
		 * @version 1.9.0
		 * @since   1.5.0
		 *
		 * @param int $order_id The order ID.
		 *
		 * @see https://github.com/woocommerce/woocommerce/blob/5.4.1/includes/admin/wc-admin-functions.php#L267
		 */
		public function adjust_line_item_product_stock_start( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$this->adjust_line_item_product_stock_data = array(
					'order'                  => $order,
					'order_id'               => $order_id,
					'qty_change_order_notes' => array(),
				);
			} else {
				unset( $this->adjust_line_item_product_stock_data );
			}
		}

		/**
		 * Adjust line item product stock.
		 *
		 * @version 1.5.0
		 * @since   1.5.0
		 *
		 * @param WC_Order_Item $item The order item.
		 *
		 * @see https://github.com/woocommerce/woocommerce/blob/5.4.1/includes/admin/wc-admin-functions.php#L341
		 */
		public function adjust_line_item_product_stock( $item ) {
			if (
				isset( $this->adjust_line_item_product_stock_data ) &&
				isset( $this->adjust_line_item_product_stock_data['order'] ) && is_a( $this->adjust_line_item_product_stock_data['order'], 'WC_Order' ) &&
				in_array(
					$this->adjust_line_item_product_stock_data['order']->get_status(),
					get_option( 'alg_wc_stock_triggers_adjust_line_item_product_stock_statuses', array( 'processing', 'completed', 'on-hold' ) ),
					true
				)
			) {
				$item->save();
				$changed_stock = wc_maybe_adjust_line_item_product_stock( $item );
				if ( $changed_stock && ! is_wp_error( $changed_stock ) ) {
					$this->adjust_line_item_product_stock_data['qty_change_order_notes'][] = (
						$item->get_name() .
						' (' .
							$changed_stock['from'] .
							'&rarr;' .
							$changed_stock['to'] .
						')'
					);
				}
			}
		}

		/**
		 * Adjust line item product stock end.
		 *
		 * @version 1.9.0
		 * @since   1.5.0
		 *
		 * @param int $order_id The order ID.
		 *
		 * @see https://github.com/woocommerce/woocommerce/blob/5.4.1/includes/admin/wc-admin-functions.php#L418
		 */
		public function adjust_line_item_product_stock_end( $order_id ) {
			if ( isset( $this->adjust_line_item_product_stock_data ) ) {
				if (
					! empty( $this->adjust_line_item_product_stock_data['qty_change_order_notes'] ) &&
					! empty( $this->adjust_line_item_product_stock_data['order_id'] ) &&
					intval( $order_id ) === intval( $this->adjust_line_item_product_stock_data['order_id'] ) &&
					isset( $this->adjust_line_item_product_stock_data['order'] ) &&
					is_a( $this->adjust_line_item_product_stock_data['order'], 'WC_Order' )
				) {
					$this->adjust_line_item_product_stock_data['order']->add_order_note(
						sprintf(
							/* Translators: %s: Item name. */
							__( 'Adjusted stock: %s', 'stock-triggers-for-woocommerce' ),
							implode( ', ', $this->adjust_line_item_product_stock_data['qty_change_order_notes'] )
						),
						false,
						true
					);
				}
				unset( $this->adjust_line_item_product_stock_data );
			}
		}

		/**
		 * AJAX order items added.
		 *
		 * @version 2.0.0
		 * @since   1.1.1
		 *
		 * @param array    $added_items The added items.
		 * @param WC_Order $order       The order object.
		 */
		public function ajax_order_items_added( $added_items, $order ) {
			switch ( $this->on_ajax_order ) {
				case 'maybe_reduce':
					$func = 'wc_maybe_reduce_stock_levels';
					break;
				case 'maybe_increase':
					$func = 'wc_maybe_increase_stock_levels';
					break;
				case 'reduce':
					$func = 'wc_reduce_stock_levels';
					break;
				default:
					$func = 'wc_increase_stock_levels';
			}

			$func( $order->get_id() );

			if ( in_array( $this->on_ajax_order, array( 'reduce', 'maybe_reduce' ), true ) ) {
				$this->complete_ajax_order_decrease( $order->get_id() );
			}
		}

		/**
		 * Complete AJAX order decrease.
		 *
		 * Decreases the products that were added after the first one, and marks the order, so its stock is restored when the order is cancelled.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param int $order_id Order ID.
		 */
		public function complete_ajax_order_decrease( $order_id ) {
			// Products with already decreased stock are skipped by WooCommerce.
			if ( 'maybe_reduce' === $this->on_ajax_order ) {
				wc_reduce_stock_levels( $order_id );
			}

			$order = wc_get_order( $order_id );
			if ( ! $order || $order->get_data_store()->get_stock_reduced( $order_id ) ) {
				return;
			}
			foreach ( $order->get_items() as $item ) {
				if ( $item->get_meta( '_reduced_stock', true ) ) {
					$order->get_data_store()->set_stock_reduced( $order_id, true );
					return;
				}
			}
		}

		/**
		 * Bulk actions notice.
		 *
		 * @version 2.0.0
		 * @since   1.5.3
		 */
		public function bulk_actions_notice() {
			if (
				! empty( $_REQUEST['alg_wc_stock_triggers_count'] ) && // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				! empty( $_REQUEST['alg_wc_stock_triggers_action'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			) {
				$count  = wc_clean( wp_unslash( $_REQUEST['alg_wc_stock_triggers_count'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended
				$action = wc_clean( wp_unslash( $_REQUEST['alg_wc_stock_triggers_action'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended
				$same   = ( isset( $_REQUEST['alg_wc_stock_triggers_same'] ) ? absint( $_REQUEST['alg_wc_stock_triggers_same'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$action = (
					'alg_wc_stock_triggers_decrease' === $action ?
					__( 'stock decrease', 'stock-triggers-for-woocommerce' ) :
					__( 'stock increase', 'stock-triggers-for-woocommerce' )
				);
				echo '<div class="notice notice-success is-dismissible"><p>' .
					sprintf(
						/* Translators: %1$d: Order count, %2$s: Action name. */
						esc_html( _n( '%1$d order processed (%2$s).', '%1$d orders processed (%2$s).', (int) $count, 'stock-triggers-for-woocommerce' ) ),
						(int) $count,
						esc_html( $action )
					) .
					(
						$same ?
						' ' . sprintf(
							/* Translators: %d: Order count. */
							esc_html( _n( '%d of them needed no change.', '%d of them needed no change.', $same, 'stock-triggers-for-woocommerce' ) ),
							(int) $same
						) :
						''
					) .
				'</p></div>';
			}
		}

		/**
		 * Handle bulk actions.
		 *
		 * @version 2.0.0
		 * @since   1.5.3
		 *
		 * @param string $redirect_url The redirect URL.
		 * @param string $action       The bulk action being performed.
		 * @param array  $post_ids     The IDs of the posts being acted upon.
		 */
		public function handle_bulk_actions( $redirect_url, $action, $post_ids ) {
			if ( in_array( $action, array( 'alg_wc_stock_triggers_decrease', 'alg_wc_stock_triggers_increase' ), true ) ) {
				$do_decrease = ( 'alg_wc_stock_triggers_decrease' === $action );
				$func        = ( $do_decrease ? 'wc_maybe_reduce_stock_levels' : 'wc_maybe_increase_stock_levels' );
				$same        = 0;
				foreach ( $post_ids as $order_id ) {
					$order = wc_get_order( $order_id );
					if ( $order && (bool) $order->get_data_store()->get_stock_reduced( $order_id ) === $do_decrease ) {
						++$same;
					}
					$func( $order_id );
				}
				$redirect_url = add_query_arg(
					array(
						'alg_wc_stock_triggers_count'  => count( $post_ids ),
						'alg_wc_stock_triggers_action' => $action,
						'alg_wc_stock_triggers_same'   => $same,
					),
					$redirect_url
				);
			}
			return $redirect_url;
		}

		/**
		 * Add bulk actions.
		 *
		 * @version 1.5.3
		 * @since   1.5.3
		 *
		 * @param array $bulk_actions The existing bulk actions.
		 *
		 * @return array The modified bulk actions.
		 *
		 * @see https://awhitepixel.com/blog/wordpress-admin-add-custom-bulk-action/
		 *
		 * @todo (feature) __( 'Force decrease stock', 'stock-triggers-for-woocommerce' ) and __( 'Force increase stock', 'stock-triggers-for-woocommerce' ).
		 */
		public function add_bulk_actions( $bulk_actions ) {
			$bulk_actions['alg_wc_stock_triggers_decrease'] = __( 'Decrease stock', 'stock-triggers-for-woocommerce' );
			$bulk_actions['alg_wc_stock_triggers_increase'] = __( 'Increase stock', 'stock-triggers-for-woocommerce' );
			return $bulk_actions;
		}
	}

endif;

return new Alg_WC_Stock_Triggers_Admin();
