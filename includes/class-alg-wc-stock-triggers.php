<?php
/**
 * Stock Triggers for WooCommerce - Main Class
 *
 * @version 2.0.0
 * @since   1.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Stock_Triggers
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Triggers' ) ) :

	/**
	 * Main Alg_WC_Stock_Triggers Class.
	 *
	 * @version 2.0.0
	 * @since   1.0.0
	 */
	final class Alg_WC_Stock_Triggers {

		/**
		 * Plugin version.
		 *
		 * @version 1.0.0
		 * @since   1.0.0
		 *
		 * @var string
		 */
		public $version = ALG_WC_STOCK_TRIGGERS_VERSION;

		/**
		 * Core.
		 *
		 * @version 1.7.0
		 * @since   1.7.0
		 *
		 * @var Alg_WC_Stock_Triggers_Core
		 */
		public $core;

		/**
		 * The single instance of the class.
		 *
		 * @version 1.9.0
		 * @since   1.0.0
		 *
		 * @var Alg_WC_Stock_Triggers
		 */
		protected static $instance = null;

		/**
		 * Main Alg_WC_Stock_Triggers Instance.
		 *
		 * Ensures only one instance of Alg_WC_Stock_Triggers is loaded or can be loaded.
		 *
		 * @version 1.9.0
		 * @since   1.0.0
		 *
		 * @static
		 *
		 * @return Alg_WC_Stock_Triggers
		 */
		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Alg_WC_Stock_Triggers Constructor.
		 *
		 * @version 1.9.0
		 * @since   1.0.0
		 *
		 * @access public
		 */
		public function __construct() {
			// Check for active WooCommerce plugin.
			if ( ! function_exists( 'WC' ) ) {
				return;
			}

			// Load libs.
			if ( is_admin() ) {
				require_once plugin_dir_path( ALG_WC_STOCK_TRIGGERS_FILE ) . 'vendor/autoload.php';
			}

			// Declare compatibility with custom order tables for WooCommerce.
			add_action( 'before_woocommerce_init', array( $this, 'wc_declare_compatibility' ) );

			// Pro.
			if ( 'stock-triggers-for-woocommerce-pro.php' === basename( ALG_WC_STOCK_TRIGGERS_FILE ) ) {
				require_once plugin_dir_path( __FILE__ ) . 'pro/class-alg-wc-stock-triggers-pro.php';
			}

			// Include required files.
			$this->includes();

			// Admin.
			if ( is_admin() ) {
				$this->admin();
			}
		}

		/**
		 * WC declare compatibility.
		 *
		 * @version 2.0.0
		 * @since   1.7.0
		 *
		 * @see https://developer.woocommerce.com/docs/features/high-performance-order-storage/recipe-book/
		 */
		public function wc_declare_compatibility() {
			if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
				$files = (
					defined( 'ALG_WC_STOCK_TRIGGERS_FILE_FREE' ) ?
					array( ALG_WC_STOCK_TRIGGERS_FILE, ALG_WC_STOCK_TRIGGERS_FILE_FREE ) :
					array( ALG_WC_STOCK_TRIGGERS_FILE )
				);
				foreach ( $files as $file ) {
					foreach ( array( 'custom_order_tables', 'cart_checkout_blocks' ) as $feature ) {
						\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
							$feature,
							$file,
							true
						);
					}
				}
			}
		}

		/**
		 * Includes.
		 *
		 * @version 1.8.0
		 * @since   1.0.0
		 */
		public function includes() {
			// Core.
			$this->core = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-stock-triggers-core.php';
		}

		/**
		 * Admin.
		 *
		 * @version 2.0.0
		 * @since   1.0.0
		 */
		public function admin() {
			// Action links.
			add_filter(
				'plugin_action_links_' . plugin_basename( ALG_WC_STOCK_TRIGGERS_FILE ),
				array( $this, 'action_links' )
			);

			// "Recommendations" page.
			add_action(
				'init',
				array( $this, 'add_cross_selling_library' )
			);

			// WC Settings tab as WPFactory submenu item.
			add_action(
				'init',
				array( $this, 'move_wc_settings_tab_to_wpfactory_menu' )
			);

			// Settings.
			add_filter(
				'woocommerce_get_settings_pages',
				array( $this, 'add_woocommerce_settings_tab' )
			);

			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_style' ) );

			// "Require products" mode.
			if ( '' === get_option( 'alg_wc_stock_triggers_require_mode', '' ) ) {
				add_action( 'admin_init', array( $this, 'maybe_set_require_mode' ) );
			}
			add_action( 'admin_post_alg_wc_stock_triggers_require_mode', array( $this, 'handle_require_mode' ) );
			add_action( 'admin_notices', array( $this, 'require_mode_notice' ) );

			// Version update.
			if ( get_option( 'alg_wc_stock_triggers_version', '' ) !== $this->version ) {
				add_action(
					'admin_init',
					array( $this, 'version_updated' )
				);
			}
		}

		/**
		 * Action links.
		 *
		 * @version 1.8.0
		 * @since   1.0.0
		 *
		 * @param mixed $links Action links.
		 *
		 * @return array
		 */
		public function action_links( $links ) {
			$custom_links = array();

			$custom_links[] = '<a href="' . admin_url( 'admin.php?page=wc-settings&tab=alg_wc_stock_triggers' ) . '">' .
				__( 'Settings', 'stock-triggers-for-woocommerce' ) .
			'</a>';

			if ( 'stock-triggers-for-woocommerce.php' === basename( ALG_WC_STOCK_TRIGGERS_FILE ) ) {
				$custom_links[] = '<a target="_blank" style="font-weight: bold; color: green;" href="https://wpfactory.com/item/stock-triggers-for-woocommerce/">' .
					__( 'Go Pro', 'stock-triggers-for-woocommerce' ) .
				'</a>';
			}

			return array_merge( $custom_links, $links );
		}

		/**
		 * Add cross selling library.
		 *
		 * @version 1.8.0
		 * @since   1.8.0
		 */
		public function add_cross_selling_library() {
			if ( ! class_exists( '\WPFactory\WPFactory_Cross_Selling\WPFactory_Cross_Selling' ) ) {
				return;
			}

			$cross_selling = new \WPFactory\WPFactory_Cross_Selling\WPFactory_Cross_Selling();
			$cross_selling->setup( array( 'plugin_file_path' => ALG_WC_STOCK_TRIGGERS_FILE ) );
			$cross_selling->init();
		}

		/**
		 * Move WC settings tab to WPFactory menu.
		 *
		 * @version 1.8.1
		 * @since   1.8.0
		 */
		public function move_wc_settings_tab_to_wpfactory_menu() {
			if ( ! class_exists( '\WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu' ) ) {
				return;
			}

			$wpfactory_admin_menu = \WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu::get_instance();

			if ( ! method_exists( $wpfactory_admin_menu, 'move_wc_settings_tab_to_wpfactory_menu' ) ) {
				return;
			}

			$wpfactory_admin_menu->move_wc_settings_tab_to_wpfactory_menu(
				array(
					'wc_settings_tab_id' => 'alg_wc_stock_triggers',
					'menu_title'         => __( 'Stock Triggers', 'stock-triggers-for-woocommerce' ),
					'page_title'         => __( 'Stock Triggers', 'stock-triggers-for-woocommerce' ),
					'plugin_icon'        => array(
						'get_url_method'    => 'wporg_plugins_api',
						'wporg_plugin_slug' => 'stock-triggers-for-woocommerce',
					),
				)
			);
		}

		/**
		 * Add WooCommerce settings tab.
		 *
		 * @version 1.8.0
		 * @since   1.0.0
		 *
		 * @param array $settings WooCommerce settings.
		 */
		public function add_woocommerce_settings_tab( $settings ) {
			$settings[] = require_once plugin_dir_path( __FILE__ ) . 'settings/class-alg-wc-stock-triggers-settings.php';
			return $settings;
		}

		/**
		 * Enqueue the style of the plugin's settings tab.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function enqueue_admin_style() {
			$page = ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$tab  = ( isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'wc-settings' !== $page || 'alg_wc_stock_triggers' !== $tab ) {
				return;
			}
			$file = 'assets/css/alg-wc-stock-triggers-admin.css';
			wp_enqueue_style(
				'alg-wc-stock-triggers-admin',
				$this->plugin_url() . '/' . $file,
				array( 'woocommerce_admin_styles' ),
				$this->version . '.' . filemtime( plugin_dir_path( ALG_WC_STOCK_TRIGGERS_FILE ) . $file ) // Caches must not serve an older file.
			);
		}

		/**
		 * Maybe set require mode.
		 *
		 * Before v2.0.0, the "Require products" and "Require product categories" options had no effect on WooCommerce's standard triggers. Shops that have them set keep that behavior until they choose; all other shops start with the fixed one.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function maybe_set_require_mode() {
			if ( ! $this->core->is_requirement_bypassed() ) {
				update_option( 'alg_wc_stock_triggers_require_mode', 'strict' );
			}
		}

		/**
		 * Handle require mode.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function handle_require_mode() {
			check_admin_referer( 'alg_wc_stock_triggers_require_mode' );
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'You are not allowed to do this.', 'stock-triggers-for-woocommerce' ) );
			}
			$mode = ( isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : '' );
			if ( in_array( $mode, array( 'strict', 'legacy' ), true ) ) {
				update_option( 'alg_wc_stock_triggers_require_mode', $mode );
			}
			wp_safe_redirect( admin_url( 'admin.php?page=wc-settings&tab=alg_wc_stock_triggers' ) );
			exit;
		}

		/**
		 * Require mode notice, on the plugin's settings page only.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function require_mode_notice() {
			if (
				! isset( $_GET['tab'] ) || 'alg_wc_stock_triggers' !== $_GET['tab'] || // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'' !== get_option( 'alg_wc_stock_triggers_require_mode', '' ) ||
				! current_user_can( 'manage_woocommerce' ) ||
				! $this->core->is_requirement_bypassed()
			) {
				return;
			}
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=alg_wc_stock_triggers_require_mode' ), 'alg_wc_stock_triggers_require_mode' );
			echo '<div class="notice notice-warning"><p>' .
				esc_html__( 'Your required products or categories are not applied to all orders. WooCommerce also changes the stock itself on its standard triggers, so orders that do not match are changed too.', 'stock-triggers-for-woocommerce' ) .
			'</p><p>' .
				'<a class="button button-primary" href="' . esc_url( add_query_arg( 'mode', 'strict', $url ) ) . '">' .
					esc_html__( 'Apply to all orders', 'stock-triggers-for-woocommerce' ) .
				'</a> ' .
				'<a class="button" href="' . esc_url( add_query_arg( 'mode', 'legacy', $url ) ) . '">' .
					esc_html__( 'Keep as is', 'stock-triggers-for-woocommerce' ) .
				'</a>' .
			'</p></div>';
		}

		/**
		 * Version updated.
		 *
		 * @version 1.0.0
		 * @since   1.0.0
		 */
		public function version_updated() {
			update_option( 'alg_wc_stock_triggers_version', $this->version );
		}

		/**
		 * Plugin URL.
		 *
		 * @version 1.4.0
		 * @since   1.0.0
		 *
		 * @return string
		 */
		public function plugin_url() {
			return untrailingslashit( plugin_dir_url( ALG_WC_STOCK_TRIGGERS_FILE ) );
		}

		/**
		 * Plugin path.
		 *
		 * @version 1.4.0
		 * @since   1.0.0
		 *
		 * @return string
		 */
		public function plugin_path() {
			return untrailingslashit( plugin_dir_path( ALG_WC_STOCK_TRIGGERS_FILE ) );
		}
	}

endif;
