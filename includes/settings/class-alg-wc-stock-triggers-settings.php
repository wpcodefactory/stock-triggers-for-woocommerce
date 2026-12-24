<?php
/**
 * Stock Triggers for WooCommerce - Settings
 *
 * @version 2.0.0
 * @since   1.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Stock_Triggers\Settings
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Stock_Triggers_Settings' ) ) :

	/**
	 * Alg_WC_Stock_Triggers_Settings class.
	 *
	 * @version 2.0.0
	 * @since   1.0.0
	 */
	class Alg_WC_Stock_Triggers_Settings extends WC_Settings_Page {

		/**
		 * Constructor.
		 *
		 * @version 2.0.0
		 * @since   1.0.0
		 */
		public function __construct() {
			$this->id    = 'alg_wc_stock_triggers';
			$this->label = __( 'Stock Triggers', 'stock-triggers-for-woocommerce' );
			parent::__construct();

			// Sections.
			require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-stock-triggers-settings-section.php';
			require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-stock-triggers-settings-general.php';
			require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-stock-triggers-settings-admin.php';

			// Header.
			add_action( 'all_admin_notices', array( $this, 'remove_library_title' ), 0 );
			add_action( 'all_admin_notices', array( $this, 'output_header' ) );
		}

		/**
		 * Is it the plugin's settings tab?
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return bool
		 */
		public function is_settings_tab() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			return (
				isset( $_GET['page'], $_GET['tab'] ) &&
				'wc-settings' === $_GET['page'] &&
				$this->id === $_GET['tab']
			);
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}

		/**
		 * Remove the title that the WPFactory admin menu library prints. On the plugin's own tab the header replaces it.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function remove_library_title() {
			global $wp_filter;
			if ( ! $this->is_settings_tab() || empty( $wp_filter['all_admin_notices']->callbacks[10] ) ) {
				return;
			}
			foreach ( $wp_filter['all_admin_notices']->callbacks[10] as $callback ) {
				if (
					is_array( $callback['function'] ) &&
					'add_page_title' === $callback['function'][1] &&
					is_a( $callback['function'][0], '\WPFactory\WPFactory_Admin_Menu\WC_Settings_Menu_Item_Swapper' )
				) {
					remove_action( 'all_admin_notices', $callback['function'] );
				}
			}
		}

		/**
		 * Output the bar at the top of the settings tab: logo, name, version, links and sections.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function output_header() {
			global $current_section;
			if ( ! $this->is_settings_tab() ) {
				return;
			}
			$sections = $this->get_sections();
			?>
			<div class="alg-wc-st-header wpfam-woocommerce-layout__header">
				<img src="<?php echo esc_url( alg_wc_stock_triggers()->plugin_url() . '/assets/images/icon.svg' ); ?>" alt="" width="40" height="40">
				<div class="alg-wc-st-header__name">
					<h1><?php esc_html_e( 'Automated Stock Update Triggers for WooCommerce', 'stock-triggers-for-woocommerce' ); ?></h1>
					<span>
						<?php
						/* Translators: %s: Version number. */
						echo esc_html( sprintf( __( 'Version %s', 'stock-triggers-for-woocommerce' ), ALG_WC_STOCK_TRIGGERS_VERSION ) );
						?>
					</span>
				</div>
				<div class="alg-wc-st-header__links">
					<a href="https://wpfactory.com/docs/automated-stock-update-triggers/" target="_blank"><?php esc_html_e( 'Documentation', 'stock-triggers-for-woocommerce' ); ?></a>
					<a href="https://wpfactory.com/contact-us/" target="_blank"><?php esc_html_e( 'Support', 'stock-triggers-for-woocommerce' ); ?></a>
				</div>
				<?php if ( count( $sections ) > 1 ) : ?>
					<nav class="alg-wc-st-header__tabs" aria-label="<?php esc_attr_e( 'Stock Triggers sections', 'stock-triggers-for-woocommerce' ); ?>">
						<?php foreach ( $sections as $id => $label ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=' . $this->id . '&section=' . sanitize_title( $id ) ) ); ?>"<?php echo ( (string) $current_section === (string) $id ? ' class="current" aria-current="page"' : '' ); ?>><?php echo esc_html( $label ); ?></a>
						<?php endforeach; ?>
					</nav>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * Output sections. They are tabs in the header.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @see Alg_WC_Stock_Triggers_Settings::output_header()
		 */
		public function output_sections() {}

		/**
		 * Get settings.
		 *
		 * @version 1.0.0
		 * @since   1.0.0
		 */
		public function get_settings() {
			global $current_section;
			return array_merge(
				apply_filters( 'woocommerce_get_settings_' . $this->id . '_' . $current_section, array() ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				array(
					array(
						'title' => __( 'Reset Settings', 'stock-triggers-for-woocommerce' ),
						'type'  => 'title',
						'id'    => $this->id . '_' . $current_section . '_reset_options',
					),
					array(
						'title'    => __( 'Reset section settings', 'stock-triggers-for-woocommerce' ),
						'desc'     => '<strong>' . __( 'Reset', 'stock-triggers-for-woocommerce' ) . '</strong>',
						'desc_tip' => __( 'Check the box and save changes to reset.', 'stock-triggers-for-woocommerce' ),
						'id'       => $this->id . '_' . $current_section . '_reset',
						'default'  => 'no',
						'type'     => 'checkbox',
					),
					array(
						'type' => 'sectionend',
						'id'   => $this->id . '_' . $current_section . '_reset_options',
					),
				)
			);
		}

		/**
		 * Output.
		 *
		 * The fields are printed by WooCommerce, as before; each section is wrapped in a card.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function output() {
			$sections = array( array() );
			foreach ( $this->get_settings() as $field ) {
				$sections[ count( $sections ) - 1 ][] = $field;
				if ( 'sectionend' === $field['type'] ) {
					$sections[] = array();
				}
			}

			$pro_box = apply_filters( 'alg_wc_stock_triggers_settings', $this->get_pro_box_html() );
			echo '<div class="alg-wc-st' . ( $pro_box ? ' has-pro-box' : '' ) . '">' . wp_kses_post( $pro_box ) . '<div class="alg-wc-st-fields">';
			foreach ( array_filter( $sections ) as $fields ) {
				ob_start();
				WC_Admin_Settings::output_fields( $fields );
				echo '<div class="alg-wc-st-card">' . $this->add_pro_badges( ob_get_clean(), $fields ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</div></div>';
		}

		/**
		 * Add "Pro" badges next to the names of the options that are only in Pro.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @param string $html   Section HTML.
		 * @param array  $fields Section fields.
		 *
		 * @return string
		 */
		public function add_pro_badges( $html, $fields ) {
			foreach ( $fields as $field ) {
				if ( empty( $field['custom_attributes']['readonly'] ) ) {
					continue;
				}
				$label = strpos( $html, '<label for="' . esc_attr( $field['id'] ) . '"' );
				$end   = ( false !== $label ? strpos( $html, '</label>', $label ) : false );
				if ( false !== $end ) {
					$html = substr_replace(
						$html,
						'</label> <a class="alg-wc-st-pro-badge" target="_blank" href="' . esc_url( $this->get_pro_url() ) . '">' .
							esc_html__( 'Pro', 'stock-triggers-for-woocommerce' ) .
						'</a>',
						$end,
						strlen( '</label>' )
					);
				}
			}
			return $html;
		}

		/**
		 * Get the URL of the Pro version.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return string
		 */
		public function get_pro_url() {
			return 'https://wpfactory.com/item/stock-triggers-for-woocommerce/';
		}

		/**
		 * Get "Do more with Pro" box HTML.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 *
		 * @return string
		 */
		public function get_pro_box_html() {
			$features = array(
				__( 'Use your custom order statuses as triggers', 'stock-triggers-for-woocommerce' ),
				__( 'Add any action as a trigger by typing its name', 'stock-triggers-for-woocommerce' ),
				__( 'Keep the settings you have now', 'stock-triggers-for-woocommerce' ),
			);
			return '<div class="alg-wc-st-card alg-wc-st-pro-box">' .
				'<h2>' . esc_html__( 'Do more with Pro', 'stock-triggers-for-woocommerce' ) . '</h2>' .
				'<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $features ) ) . '</li></ul>' .
				'<a class="button button-primary" target="_blank" href="' . esc_url( $this->get_pro_url() ) . '">' .
					esc_html__( 'Get the Pro version', 'stock-triggers-for-woocommerce' ) .
				'</a>' .
			'</div>';
		}

		/**
		 * Maybe reset settings.
		 *
		 * @version 1.0.0
		 * @since   1.0.0
		 */
		public function maybe_reset_settings() {
			global $current_section;
			if ( 'yes' === get_option( $this->id . '_' . $current_section . '_reset', 'no' ) ) {
				foreach ( $this->get_settings() as $value ) {
					if ( isset( $value['id'] ) ) {
						$id = explode( '[', $value['id'] );
						delete_option( $id[0] );
					}
				}
				add_action(
					'admin_notices',
					array( $this, 'admin_notices_settings_reset_success' ),
					PHP_INT_MAX
				);
			}
		}

		/**
		 * Admin notices settings reset success.
		 *
		 * @version 1.8.0
		 * @since   1.0.0
		 */
		public function admin_notices_settings_reset_success() {
			echo '<div class="notice notice-success is-dismissible"><p><strong>' .
				esc_html__( 'Your settings have been reset.', 'stock-triggers-for-woocommerce' ) .
			'</strong></p></div>';
		}

		/**
		 * Save.
		 *
		 * @version 1.0.0
		 * @since   1.0.0
		 */
		public function save() {
			parent::save();
			$this->maybe_reset_settings();
		}
	}

endif;

return new Alg_WC_Stock_Triggers_Settings();
