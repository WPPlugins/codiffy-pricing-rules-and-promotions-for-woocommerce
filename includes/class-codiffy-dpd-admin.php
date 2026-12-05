<?php
/**
 * Admin screen: WooCommerce > Pricing Rules (rules, promotion tools, settings, import and export).
 *
 * Rule inputs carry data-field attributes; assets/js/admin.js names the visible ones when the form is saved,
 * so rules, conditions and ranges can be added, removed and reordered freely.
 *
 * @package Codiffy_Dynamic_Pricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class Codiffy_DPD_Admin {

	const PAGE = 'codiffy-pricing-rules';

	/**
	 * Settings page hook.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Option lists cache.
	 *
	 * @var array
	 */
	private static $lists = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_codiffy_dpd_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_codiffy_dpd_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_codiffy_dpd_import', array( __CLASS__, 'import' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CODIFFY_DPD_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'pricing'   => __( 'Product Pricing', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'discount'  => __( 'Cart Discounts', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'fee'       => __( 'Checkout Fees', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'promotion' => __( 'Promotion', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'settings'  => __( 'Settings', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'tools'     => __( 'Import & Export', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
		);
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private static function tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'pricing'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab switch.
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'pricing';
	}

	/**
	 * Add the menu under WooCommerce.
	 */
	public static function menu() {
		self::$hook = add_submenu_page(
			'woocommerce',
			__( 'Pricing Rules', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			__( 'Pricing Rules', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Admin assets on our page only.
	 *
	 * @param string $hook Page hook.
	 */
	public static function assets( $hook ) {
		if ( $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_style( 'codiffy-dpd-admin', CODIFFY_DPD_URL . 'assets/css/admin.css', array(), CODIFFY_DPD_VERSION );
		wp_enqueue_script(
			'codiffy-dpd-admin',
			CODIFFY_DPD_URL . 'assets/js/admin.js',
			array( 'jquery', 'wc-enhanced-select' ),
			CODIFFY_DPD_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'codiffy-dpd-admin',
			'codiffyDpdAdmin',
			array(
				/* translators: %d: rule number. */
				'ruleLabel'     => __( 'Rule %d', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				'confirmRemove' => __( 'Remove this rule?', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				'moved'         => __( 'Rule moved.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				'removed'       => __( 'Rule removed.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			)
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * "Documentation" link in the plugin row.
	 *
	 * @param array  $meta Row meta.
	 * @param string $file Plugin file.
	 * @return array
	 */
	public static function row_meta( $meta, $file ) {
		if ( plugin_basename( CODIFFY_DPD_FILE ) === $file ) {
			$meta[] = '<a href="' . esc_url( CODIFFY_DPD_DOCS_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</a>';
		}
		return $meta;
	}

	/**
	 * Save a tab (rules, promotion or settings).
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'codiffy_dpd_save' );
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		if ( ! array_key_exists( $tab, self::tabs() ) || 'tools' === $tab ) {
			wp_die( esc_html__( 'Unknown screen.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 400 );
		}

		// Posted settings are merged over the saved ones, then every value is validated.
		$posted = isset( $_POST['codiffy_dpd_settings'] ) && is_array( $_POST['codiffy_dpd_settings'] ) ? wp_unslash( $_POST['codiffy_dpd_settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated field by field in Codiffy_DPD_Schema::sanitize_settings().
		$saved  = get_option( Codiffy_DPD::OPT_SETTINGS, array() );
		update_option( Codiffy_DPD::OPT_SETTINGS, Codiffy_DPD_Schema::sanitize_settings( array_merge( is_array( $saved ) ? $saved : array(), $posted ) ) );

		if ( in_array( $tab, array( 'pricing', 'discount', 'fee' ), true ) ) {
			$rules = isset( $_POST['codiffy_dpd_rules'] ) && is_array( $_POST['codiffy_dpd_rules'] ) ? wp_unslash( $_POST['codiffy_dpd_rules'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated field by field in Codiffy_DPD_Schema::sanitize_rules().
			if ( ! empty( $rules['__js'] ) ) { // Without the marker the editor script did not run: keep the saved rules.
				Codiffy_DPD::save_rules( $tab, Codiffy_DPD_Schema::sanitize_rules( $rules, $tab ) );
			}
		}
		Codiffy_DPD::flush();
		wp_safe_redirect( add_query_arg( 'saved', '1', admin_url( 'admin.php?page=' . self::PAGE . '&tab=' . $tab ) ) );
		exit;
	}

	/**
	 * Download all settings and rules as JSON.
	 */
	public static function export() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'codiffy_dpd_export' );
		$data = array(
			'plugin'   => 'codiffy-pricing-rules-and-promotions-for-woocommerce',
			'version'  => CODIFFY_DPD_VERSION,
			'settings' => Codiffy_DPD::settings(),
			'rules'    => array(
				'pricing'  => Codiffy_DPD::rules( 'pricing' ),
				'discount' => Codiffy_DPD::rules( 'discount' ),
				'fee'      => Codiffy_DPD::rules( 'fee' ),
			),
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=codiffy-pricing-rules-' . gmdate( 'Y-m-d' ) . '.json' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT );
		exit;
	}

	/**
	 * Import settings and rules from pasted JSON (every value is validated again).
	 */
	public static function import() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'codiffy_dpd_import' );
		$json = isset( $_POST['codiffy_dpd_import'] ) ? wp_unslash( $_POST['codiffy_dpd_import'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, decoded and validated below.
		$data = is_string( $json ) && strlen( $json ) < 2 * MB_IN_BYTES ? json_decode( $json, true ) : null;
		$ok   = is_array( $data ) && isset( $data['plugin'] ) && 'codiffy-pricing-rules-and-promotions-for-woocommerce' === $data['plugin'];
		if ( $ok ) {
			update_option( Codiffy_DPD::OPT_SETTINGS, Codiffy_DPD_Schema::sanitize_settings( isset( $data['settings'] ) ? $data['settings'] : array() ) );
			foreach ( array( 'pricing', 'discount', 'fee' ) as $section ) {
				Codiffy_DPD::save_rules( $section, Codiffy_DPD_Schema::sanitize_rules( isset( $data['rules'][ $section ] ) ? $data['rules'][ $section ] : array(), $section ) );
			}
		}
		wp_safe_redirect( add_query_arg( $ok ? 'imported' : 'import_error', '1', admin_url( 'admin.php?page=' . self::PAGE . '&tab=tools' ) ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render() {
		$tab = self::tab();
		echo '<div class="wrap codiffy-dpd-wrap"><h1>' . esc_html__( 'Pricing Rules', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Pricing Rules sections', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '">';
		foreach ( self::tabs() as $key => $label ) {
			printf( '<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>', esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&tab=' . $key ) ), $tab === $key ? ' nav-tab-active' : '', $tab === $key ? ' aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</nav>';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only flags set by our own redirects.
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Changes saved.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</p></div>';
		}
		if ( isset( $_GET['imported'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings and rules imported.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</p></div>';
		}
		if ( isset( $_GET['import_error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'That is not a valid Codiffy Pricing Rules and Promotions export. Nothing was changed.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</p></div>';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'tools' === $tab ) {
			self::render_tools();
		} else {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="codiffy-dpd-form">';
			wp_nonce_field( 'codiffy_dpd_save' );
			echo '<input type="hidden" name="action" value="codiffy_dpd_save"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
			if ( 'promotion' === $tab ) {
				self::render_promotion();
			} elseif ( 'settings' === $tab ) {
				self::render_settings();
			} else {
				self::render_rules( $tab );
			}
			submit_button();
			echo '</form>';
		}
		printf(
			'<p class="codiffy-dpd-footer">%s</p>',
			sprintf(
				/* translators: 1: link to documentation, 2: link to Codiffy. */
				esc_html__( 'Need help? Read the %1$s. Codiffy Pricing Rules and Promotions is made by %2$s.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				'<a href="' . esc_url( CODIFFY_DPD_DOCS_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'documentation', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</a>',
				'<a href="https://codiffy.com/" target="_blank" rel="noopener noreferrer">Codiffy</a>'
			)
		);
		echo '</div>';
	}

	/**
	 * Escaped <option> list.
	 *
	 * @param array        $choices  value => label (or label => array for optgroups).
	 * @param string|array $selected Selected value(s).
	 * @param array        $tokens   value => data-tokens.
	 * @return string
	 */
	private static function options( array $choices, $selected, array $tokens = array() ) {
		$html     = '';
		$selected = array_map( 'strval', (array) $selected );
		foreach ( $choices as $value => $label ) {
			$html .= sprintf(
				'<option value="%1$s"%2$s%3$s>%4$s</option>',
				esc_attr( $value ),
				in_array( (string) $value, $selected, true ) ? ' selected' : '',
				isset( $tokens[ $value ] ) ? ' data-tokens="' . esc_attr( $tokens[ $value ] ) . '"' : '',
				esc_html( $label )
			);
		}
		return $html;
	}

	/**
	 * A labelled settings row.
	 *
	 * @param string $label Label.
	 * @param string $field Field HTML (already escaped).
	 * @param string $help  Help text.
	 * @param string $for   ID of the field.
	 */
	private static function row( $label, $field, $help = '', $for = '' ) {
		echo '<tr><th scope="row">' . ( $for ? '<label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>' : esc_html( $label ) ) . '</th><td>' . $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $field is built from escaped parts by the callers.
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Settings field helpers.
	 *
	 * @param string $key   Setting key.
	 * @param array  $args  type (checkbox, select, text, number, multiselect), choices, label.
	 * @return string
	 */
	private static function setting_field( $key, array $args ) {
		$value = Codiffy_DPD::setting( $key );
		$name  = 'codiffy_dpd_settings[' . $key . ']';
		$id    = 'codiffy-dpd-' . str_replace( '_', '-', $key );
		switch ( $args['type'] ) {
			case 'checkbox':
				return '<input type="hidden" name="' . esc_attr( $name ) . '" value="no"><label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="yes"' . checked( 'yes', $value, false ) . '> ' . esc_html( $args['label'] ) . '</label>';
			case 'select':
				return '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">' . self::options( $args['choices'], $value ) . '</select>';
			case 'multiselect':
				return '<input type="hidden" name="' . esc_attr( $name ) . '[]" value=""><select multiple class="wc-enhanced-select" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '[]" data-placeholder="' . esc_attr__( 'None', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '">' . self::options( $args['choices'], $value ) . '</select>';
			case 'number':
				return '<input type="number" min="0" step="any" class="small-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		return '<input type="text" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}

	/**
	 * Settings tab.
	 */
	private static function render_settings() {
		$yes_no  = array(
			'type'  => 'checkbox',
			'label' => '',
		);
		$classes = array(
			'none'     => __( 'Not taxable', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'standard' => __( 'Standard rate', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
		);
		foreach ( WC_Tax::get_tax_rate_classes() as $class ) {
			$classes[ $class->slug ] = $class->name;
		}
		$taxonomies = array();
		foreach ( get_object_taxonomies( 'product', 'objects' ) as $taxonomy ) {
			if ( ! in_array( $taxonomy->name, array( 'product_cat', 'product_tag', 'product_type', 'product_visibility', 'product_shipping_class' ), true ) && 0 !== strpos( $taxonomy->name, 'pa_' ) ) {
				$taxonomies[ $taxonomy->name ] = $taxonomy->labels->name;
			}
		}

		echo '<h2>' . esc_html__( 'General', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</h2><table class="form-table" role="presentation">';
		self::row( __( 'Amounts in conditions include tax', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), self::setting_field( 'conditions_tax', array( 'label' => __( 'Compare cart and product amounts in conditions including tax', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) + $yes_no ) );
		self::row( __( 'Custom taxonomy conditions', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), self::setting_field( 'taxonomies', array( 'type' => 'multiselect', 'choices' => $taxonomies ) ), __( 'Product taxonomies added by other plugins (for example brands) that you want to use in "Custom taxonomy" conditions.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'codiffy-dpd-taxonomies' );
		echo '</table><h2>' . esc_html__( 'Product pricing', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</h2><table class="form-table" role="presentation">';
		self::row(
			__( 'Change display prices in shop', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			self::setting_field(
				'display_prices',
				array(
					'type'    => 'select',
					'choices' => array(
						'no'     => __( 'Do not change', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
						'simple' => __( 'Change - include simple adjustments only', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
						'all'    => __( 'Change - include all adjustment types (price for 1 unit)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					),
				)
			),
			__( 'Shows rule prices in the shop and on product pages. Showing all adjustment types uses more server time.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'codiffy-dpd-display-prices'
		);
		self::row(
			__( 'Base price for products on sale', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			self::setting_field(
				'sale_base',
				array(
					'type'    => 'select',
					'choices' => array(
						'sale'    => __( 'Sale price', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
						'regular' => __( 'Regular price', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
						'skip'    => __( 'Exclude products already on sale', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					),
				)
			),
			'',
			'codiffy-dpd-sale-base'
		);
		self::row( __( 'Free products', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), self::setting_field( 'auto_add', array( 'label' => __( 'Automatically add the free product to the cart (Buy x get y rules whose free item is one product or variation)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) + $yes_no ) );
		self::row( __( 'Regular price', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), self::setting_field( 'show_regular', array( 'label' => __( 'Show the price before the discount crossed out in the cart', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) + $yes_no ) );
		echo '</table><h2>' . esc_html__( 'Cart discounts', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</h2><table class="form-table" role="presentation">';
		self::row( __( 'If several discounts apply', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), self::setting_field( 'discount_combine', array( 'label' => __( 'Combine them into one "Discount" line (otherwise each is shown with its title)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) + $yes_no ) );
		self::row( __( 'Individual use coupons', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), self::setting_field( 'discount_individual', array( 'label' => __( 'Apply cart discounts even when an "individual use only" coupon is used', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) + $yes_no ) );
		self::row( __( 'Regular coupons', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), self::setting_field( 'discount_coupons', array( 'label' => __( 'Allow customers to use coupons while a cart discount applies', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) + $yes_no ) );
		echo '</table><h2>' . esc_html__( 'Checkout fees', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</h2><table class="form-table" role="presentation">';
		self::row( __( 'If several fees apply', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), self::setting_field( 'fee_combine', array( 'label' => __( 'Combine them into one "Fees" line (otherwise each is shown with its title)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) + $yes_no ) );
		self::row(
			__( 'Tax class', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			self::setting_field(
				'fee_tax_class',
				array(
					'type'    => 'select',
					'choices' => $classes,
				)
			),
			'',
			'codiffy-dpd-fee-tax-class'
		);
		echo '</table><h2>' . esc_html__( 'Uninstall', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</h2><table class="form-table" role="presentation">';
		self::row( __( 'Data', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), self::setting_field( 'delete_data', array( 'label' => __( 'Delete all rules and settings when the plugin is deleted', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) + $yes_no ) );
		echo '</table>';
	}

	/**
	 * Promotion tab.
	 */
	private static function render_promotion() {
		$check = function ( $key, $label ) {
			return self::setting_field(
				$key,
				array(
					'type'  => 'checkbox',
					'label' => $label,
				)
			);
		};
		echo '<h2>' . esc_html__( 'Product pages', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</h2><table class="form-table" role="presentation">';
		self::row( __( 'Your price', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), $check( 'your_price', __( 'Show the price the customer pays, updated live as the quantity changes', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) . '<p><label>' . esc_html__( 'Label', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . ' ' . self::setting_field( 'your_price_label', array( 'type' => 'text' ) ) . '</label></p>' );
		self::row( __( 'Product banners', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), $check( 'banners', __( 'Show the public description of the pricing rules that apply to the product', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) );
		self::row( __( 'Countdown timer', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), $check( 'countdown', __( 'Show a countdown for offers that end soon (rules with a date and time range)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) . '<p><label>' . esc_html__( 'Label', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . ' ' . self::setting_field( 'countdown_label', array( 'type' => 'text' ) ) . '</label></p><p><label>' . esc_html__( 'Only when less than this many hours are left', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . ' ' . self::setting_field( 'countdown_hours', array( 'type' => 'number' ) ) . '</label></p>' );
		self::row(
			__( 'Volume pricing table', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			$check( 'table', __( 'Show the quantity price ranges of bulk and tiered pricing rules', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) )
			. '<p><label>' . esc_html__( 'Title', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . ' ' . self::setting_field( 'table_title', array( 'type' => 'text' ) ) . '</label></p>'
			. '<p><label>' . esc_html__( 'Position', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . ' ' . self::setting_field(
				'table_position',
				array(
					'type'    => 'select',
					'choices' => array(
						'before_cart' => __( 'Above the add to cart button', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
						'after_cart'  => __( 'Below the add to cart button', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					),
				)
			) . '</label></p>'
			. '<p><label>' . esc_html__( 'Layout', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . ' ' . self::setting_field(
				'table_layout',
				array(
					'type'    => 'select',
					'choices' => array(
						'vertical'   => __( 'Vertical', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
						'horizontal' => __( 'Horizontal', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					),
				)
			) . '</label></p>'
			. '<p><label>' . esc_html__( 'Display', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . ' ' . self::setting_field(
				'table_display',
				array(
					'type'    => 'select',
					'choices' => array(
						'inline' => __( 'Inline', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
						'modal'  => __( 'In a pop-up opened by a link', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					),
				)
			) . '</label></p>'
		);
		echo '</table><h2>' . esc_html__( 'Cart and checkout', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</h2><table class="form-table" role="presentation">';
		self::row( __( 'Cart item descriptions', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), $check( 'item_descriptions', __( 'Show the public description of the pricing rules under each cart item they apply to', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) );
		self::row( __( 'Customer notifications', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), $check( 'notifications', __( 'Show the notification message of a rule when it starts to apply (set the message in each rule)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) );
		self::row(
			__( 'You saved', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			$check( 'saved', __( 'Show the total saved in the cart and checkout totals', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) )
			. '<p><label>' . esc_html__( 'Label', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . ' ' . self::setting_field( 'saved_label', array( 'type' => 'text' ) ) . '</label></p>'
			. '<p>' . $check( 'saved_discounts', __( 'Include cart discounts', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) . '</p>'
			. '<p>' . $check( 'saved_tax', __( 'Include tax', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) . '</p>'
			. '<p><label>' . esc_html__( 'Only when the amount saved is at least', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . ' ' . self::setting_field( 'saved_threshold', array( 'type' => 'number' ) ) . '</label></p>'
		);
		echo '</table>';
	}

	/**
	 * Import and export tab.
	 */
	private static function render_tools() {
		echo '<h2>' . esc_html__( 'Export', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</h2><p>' . esc_html__( 'Download all rules and settings, for a backup or to copy them to another site.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=codiffy_dpd_export' ), 'codiffy_dpd_export' ) ) . '">' . esc_html__( 'Download export file', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</a></p>';
		echo '<h2>' . esc_html__( 'Import', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</h2><p>' . esc_html__( 'Paste the contents of an export file. This replaces all current rules and settings and cannot be undone.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'codiffy_dpd_import' );
		echo '<input type="hidden" name="action" value="codiffy_dpd_import"><p><label for="codiffy-dpd-import" class="screen-reader-text">' . esc_html__( 'Export file contents', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</label><textarea id="codiffy-dpd-import" name="codiffy_dpd_import" rows="10" class="large-text code"></textarea></p>';
		submit_button( __( 'Import', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * A rules tab.
	 *
	 * @param string $section pricing, discount or fee.
	 */
	private static function render_rules( $section ) {
		$intro = array(
			'pricing'  => __( 'Product pricing rules change the price of products in the cart. Rules are checked from top to bottom; drag rules, or use the arrow buttons, to change their order.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'discount' => __( 'Cart discounts are applied automatically, like a coupon the customer does not need to enter. They show in the cart totals with their title.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'fee'      => __( 'Checkout fees add a charge to the order when their conditions match. They show in the cart totals with their title.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
		);
		$key   = $section . '_selection';
		echo '<p class="codiffy-dpd-intro">' . esc_html( $intro[ $section ] ) . '</p>';
		echo '<p><label for="codiffy-dpd-selection"><strong>' . esc_html__( 'Rule selection', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</strong></label> <select id="codiffy-dpd-selection" name="codiffy_dpd_settings[' . esc_attr( $key ) . ']">' . self::options( Codiffy_DPD_Schema::selections(), Codiffy_DPD::setting( $key ) ) . '</select></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- options() escapes every value and label.
		$rules = Codiffy_DPD::rules( $section );
		echo '<div class="codiffy-dpd-editor" data-section="' . esc_attr( $section ) . '"><ol class="codiffy-dpd-rules">';
		foreach ( $rules as $i => $rule ) {
			echo self::rule( $section, $rule, $i + 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rule() escapes every value.
		}
		echo '</ol><p class="codiffy-dpd-empty"' . ( $rules ? ' hidden' : '' ) . '>' . esc_html__( 'No rules yet.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</p>';
		echo '<p><button type="button" class="button button-primary codiffy-dpd-add-rule">' . esc_html__( 'Add rule', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</button></p>';
		echo '<div class="screen-reader-text codiffy-dpd-live" aria-live="polite"></div>';
		echo '<template class="codiffy-dpd-tpl-rule">' . self::rule( $section, array(), 0 ) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rule() escapes every value.
		echo '<template class="codiffy-dpd-tpl-condition">' . self::condition( $section, array() ) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- condition() escapes every value.
		echo '<template class="codiffy-dpd-tpl-range">' . self::range( array() ) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- range() escapes every value.
		echo '<template class="codiffy-dpd-tpl-group">' . self::group_item( array() ) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- group_item() escapes every value.
		echo '</div>';
	}

	/**
	 * A visible label + control pair (the control is already escaped).
	 *
	 * @param string $label   Label.
	 * @param string $control Control HTML.
	 * @param string $when    data-when tokens ('' = always).
	 * @param string $class   Extra class.
	 * @return string
	 */
	private static function field( $label, $control, $when = '', $class = '' ) {
		return '<label class="codiffy-dpd-field ' . esc_attr( $class ) . '"' . ( '' !== $when ? ' data-when="' . esc_attr( $when ) . '"' : '' ) . '><span>' . esc_html( $label ) . '</span>' . $control . '</label>';
	}

	/**
	 * One rule card.
	 *
	 * @param string $section Section.
	 * @param array  $r       Rule (empty for the template).
	 * @param int    $n       Number.
	 * @return string
	 */
	private static function rule( $section, array $r, $n ) {
		$r = wp_parse_args(
			$r,
			array(
				'id'          => '',
				'enabled'     => true,
				'note'        => '',
				'title'       => '',
				'description' => '',
				'notify'      => '',
				'exclusivity' => 'with',
				'limit'       => '',
				'conditions'  => array(),
				'method'      => 'simple',
				'adjust'      => array(
					'type'  => 'percent',
					'value' => '',
				),
				'qty_basis'   => 'product',
				'ranges'      => array(),
				'buy_qty'     => 1,
				'get_qty'     => 1,
				'get'         => array(
					'kind' => 'product',
					'ids'  => array(),
				),
				'group'       => array(),
				'type'        => 'percent',
				'value'       => '',
				'scope'       => 'cart',
				'items'       => array(
					'kind' => 'product',
					'ids'  => array(),
				),
			)
		);
		$pricing = 'pricing' === $section;
		$methods = Codiffy_DPD_Schema::methods();
		$label   = $pricing ? $methods[ $r['method'] ] : ( '' !== $r['title'] ? $r['title'] : '' );

		$html  = '<li class="codiffy-dpd-rule" draggable="true" data-container="1">';
		$html .= '<input type="hidden" data-field="id" value="' . esc_attr( $r['id'] ) . '">';
		$html .= '<div class="codiffy-dpd-rule-head">';
		$html .= '<span class="codiffy-dpd-handle dashicons dashicons-menu" aria-hidden="true" title="' . esc_attr__( 'Drag to reorder', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '"></span>';
		/* translators: %d: rule number. */
		$html .= '<strong class="codiffy-dpd-rule-num">' . esc_html( sprintf( __( 'Rule %d', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), $n ) ) . '</strong>';
		$html .= '<label class="codiffy-dpd-toggle"><input type="checkbox" data-field="enabled" value="1"' . checked( $r['enabled'], true, false ) . '> ' . esc_html__( 'Enabled', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</label>';
		$html .= '<label class="codiffy-dpd-note"><span class="screen-reader-text">' . esc_html__( 'Private note', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</span><input type="text" data-field="note" value="' . esc_attr( $r['note'] ) . '" placeholder="' . esc_attr__( 'Private note (only shop managers see it)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '"></label>';
		$html .= '<span class="codiffy-dpd-summary">' . esc_html( $label ) . '</span>';
		$html .= '<span class="codiffy-dpd-rule-actions">';
		$html .= '<button type="button" class="button codiffy-dpd-toggle-body" aria-expanded="true" aria-label="' . esc_attr__( 'Collapse or expand rule', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '"><span class="dashicons dashicons-arrow-down" aria-hidden="true"></span></button>';
		$html .= '<button type="button" class="button codiffy-dpd-up" aria-label="' . esc_attr__( 'Move rule up', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>';
		$html .= '<button type="button" class="button codiffy-dpd-down" aria-label="' . esc_attr__( 'Move rule down', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>';
		$html .= '<button type="button" class="button codiffy-dpd-remove-rule" aria-label="' . esc_attr__( 'Remove rule', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>';
		$html .= '</span></div><div class="codiffy-dpd-rule-body">';

		if ( $pricing ) {
			$html .= '<div class="codiffy-dpd-grid">';
			$html .= self::field( __( 'Method', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<select data-field="method" class="codiffy-dpd-driver" data-name="method">' . self::options( $methods, $r['method'] ) . '</select>' );
			$adj   = $r['adjust'];
			$html .= self::field( __( 'Adjustment', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<select data-field="adjust.type">' . self::options( Codiffy_DPD_Schema::adjustments( 'simple' ), $adj['type'] ) . '</select>', 'method:simple' );
			$html .= self::field( __( 'Adjustment of the free / discounted items', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<select data-field="adjust.type">' . self::options( Codiffy_DPD_Schema::adjustments( 'range' ), $adj['type'] ) . '</select>', 'method:bxgy method:bxgy_r method:bxgx method:bxgx_r' );
			$html .= self::field( __( 'Adjustment', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<select data-field="adjust.type">' . self::options( Codiffy_DPD_Schema::adjustments( 'group' ), $adj['type'] ) . '</select>', 'method:group method:group_r' );
			$html .= self::field( __( 'Value', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="number" min="0" step="any" data-field="adjust.value" value="' . esc_attr( $adj['value'] ) . '">', 'method:simple method:bxgy method:bxgy_r method:bxgx method:bxgx_r method:group method:group_r' );
			$html .= self::field( __( 'Quantities based on', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<select data-field="qty_basis">' . self::options( Codiffy_DPD_Schema::quantity_bases(), $r['qty_basis'] ) . '</select>', 'method:bulk method:tiered' );
			$html .= self::field( __( 'Buy quantity (x)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="number" min="1" step="1" data-field="buy_qty" value="' . esc_attr( $r['buy_qty'] ) . '">', 'method:bxgy method:bxgy_r method:bxgx method:bxgx_r' );
			$html .= self::field( __( 'Get quantity (y)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="number" min="1" step="1" data-field="get_qty" value="' . esc_attr( $r['get_qty'] ) . '">', 'method:bxgy method:bxgy_r method:bxgx method:bxgx_r' );
			$html .= '</div>';

			$html .= '<div class="codiffy-dpd-sub" data-when="method:bxgy method:bxgy_r"><p class="codiffy-dpd-sub-title">' . esc_html__( 'Get these products (y). Leave empty to discount the same products the conditions match.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</p>';
			$html .= self::selector( 'get', $r['get'], 'get_kind' ) . '</div>';

			$html .= '<fieldset class="codiffy-dpd-part" data-when="method:bulk method:tiered"><legend>' . esc_html__( 'Quantity ranges', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</legend><ul class="codiffy-dpd-list" data-list="ranges">';
			foreach ( $r['ranges'] as $range ) {
				$html .= self::range( $range );
			}
			$html .= '</ul><button type="button" class="button button-small codiffy-dpd-add" data-add="range">' . esc_html__( 'Add range', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</button></fieldset>';

			$html .= '<fieldset class="codiffy-dpd-part" data-when="method:group method:group_r"><legend>' . esc_html__( 'Products in group', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</legend><ul class="codiffy-dpd-list" data-list="group">';
			foreach ( $r['group'] as $part ) {
				$html .= self::group_item( $part );
			}
			$html .= '</ul><button type="button" class="button button-small codiffy-dpd-add" data-add="group">' . esc_html__( 'Add product', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</button></fieldset>';
		} else {
			$html .= '<div class="codiffy-dpd-grid">';
			$html .= self::field( __( 'Title (shown in the cart totals)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="text" data-field="title" value="' . esc_attr( $r['title'] ) . '">' );
			$html .= self::field(
				'discount' === $section ? __( 'Discount', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) : __( 'Fee', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				'<select data-field="type">' . self::options(
					array(
						'percent' => __( 'Percentage', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
						'amount'  => __( 'Fixed amount', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					),
					$r['type']
				) . '</select>'
			);
			$html .= self::field( __( 'Value', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="number" min="0" step="any" data-field="value" value="' . esc_attr( $r['value'] ) . '">' );
			$html .= self::field(
				__( 'Applies to', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				'<select data-field="scope" class="codiffy-dpd-driver" data-name="scope">' . self::options(
					array(
						'cart'  => __( 'Whole cart', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
						'items' => __( 'Per item (matching products only)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					),
					$r['scope']
				) . '</select>'
			);
			$html .= '</div><div class="codiffy-dpd-sub" data-when="scope:items"><p class="codiffy-dpd-sub-title">' . esc_html__( 'Items: percentages use their subtotal; a fixed amount is charged per unit. Leave empty for every item.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</p>';
			$html .= self::selector( 'items', $r['items'], 'items_kind' ) . '</div>';
		}

		$html .= '<fieldset class="codiffy-dpd-part"><legend>' . esc_html__( 'Conditions', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . ' <span class="codiffy-dpd-hint">' . esc_html( $pricing ? __( '(all must match; product conditions choose which items change)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) : __( '(all must match)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) . '</span></legend><ul class="codiffy-dpd-list" data-list="conditions">';
		foreach ( $r['conditions'] as $c ) {
			$html .= self::condition( $section, $c );
		}
		$html .= '</ul><button type="button" class="button button-small codiffy-dpd-add" data-add="condition">' . esc_html__( 'Add condition', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</button></fieldset>';

		$html .= '<div class="codiffy-dpd-grid">';
		if ( $pricing ) {
			$html .= self::field( __( 'Description (public: shown in the cart and on banners)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="text" data-field="description" value="' . esc_attr( $r['description'] ) . '">', '', 'is-wide' );
		}
		$html .= self::field( __( 'Notification when it applies (optional)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="text" data-field="notify" value="' . esc_attr( $r['notify'] ) . '" placeholder="' . esc_attr( 'pricing' === $section ? __( 'For example: Bulk discount applied!', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) : __( 'For example: {title} of {amount} applied!', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ) . '">', '', 'is-wide' );
		$html .= self::field( __( 'Exclusivity', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<select data-field="exclusivity">' . self::options( Codiffy_DPD_Schema::exclusivity(), $r['exclusivity'] ) . '</select>' );
		$html .= self::field( 'fee' === $section ? __( 'Maximum fee', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) : __( 'Maximum discount', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="number" min="0" step="any" data-field="limit" value="' . esc_attr( $r['limit'] ) . '" placeholder="' . esc_attr__( 'No limit', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '">' );
		$html .= '</div></div></li>';
		return $html;
	}

	/**
	 * Kind + products/terms picker (for "get" products, discount items and group parts).
	 *
	 * @param string $prefix Field prefix ('' for list items).
	 * @param array  $sel    Selector.
	 * @param string $driver Driver name.
	 * @return string
	 */
	private static function selector( $prefix, array $sel, $driver ) {
		$sel   = wp_parse_args(
			$sel,
			array(
				'kind' => 'product',
				'ids'  => array(),
			)
		);
		$p     = '' === $prefix ? '' : $prefix . '.';
		$html  = '<div class="codiffy-dpd-selector">';
		$html .= self::field( __( 'Type', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<select data-field="' . esc_attr( $p ) . 'kind" class="codiffy-dpd-driver" data-name="' . esc_attr( $driver ) . '">' . self::options( Codiffy_DPD_Schema::targets(), $sel['kind'] ) . '</select>' );
		$html .= self::pickers( $p, $sel['kind'], $sel['ids'], $driver );
		return $html . '</div>';
	}

	/**
	 * Products search and term selects, one per kind (only the visible one is posted).
	 *
	 * @param string $p      Field prefix.
	 * @param string $kind   Current kind.
	 * @param array  $ids    Selected IDs.
	 * @param string $driver Driver name.
	 * @return string
	 */
	private static function pickers( $p, $kind, array $ids, $driver ) {
		$html  = self::field( __( 'Products', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), self::product_select( $p . 'products', 'product' === $kind ? $ids : array() ), $driver . ':product', 'is-wide' );
		$names = array(
			'category'       => __( 'Categories', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'tag'            => __( 'Tags', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'attribute'      => __( 'Attributes', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'shipping_class' => __( 'Shipping classes', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
		);
		foreach ( $names as $k => $label ) {
			$html .= self::field( $label, '<select multiple class="wc-enhanced-select" data-field="' . esc_attr( $p ) . 'terms" data-placeholder="' . esc_attr__( 'Choose…', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '">' . self::options( self::terms( $k ), $kind === $k ? $ids : array() ) . '</select>', $driver . ':' . $k, 'is-wide' );
		}
		return $html;
	}

	/**
	 * Product search select with the selected products pre-filled.
	 *
	 * @param string $field Field path.
	 * @param array  $ids   Selected IDs.
	 * @return string
	 */
	private static function product_select( $field, array $ids ) {
		$html = '<select multiple class="wc-product-search" data-action="woocommerce_json_search_products_and_variations" data-field="' . esc_attr( $field ) . '" data-placeholder="' . esc_attr__( 'Search for a product…', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '">';
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$html .= '<option value="' . esc_attr( $id ) . '" selected>' . esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ) . '</option>';
			}
		}
		return $html . '</select>';
	}

	/**
	 * Choices for term pickers and lists.
	 *
	 * @param string $kind category, tag, attribute, shipping_class, taxonomy, role, payment_method, shipping_method, country, state or zone.
	 * @return array
	 */
	private static function terms( $kind ) {
		if ( isset( self::$lists[ $kind ] ) ) {
			return self::$lists[ $kind ];
		}
		$list = array();
		$tax  = array(
			'category'       => array( 'product_cat' ),
			'tag'            => array( 'product_tag' ),
			'attribute'      => wc_get_attribute_taxonomy_names(),
			'shipping_class' => array( 'product_shipping_class' ),
			'taxonomy'       => (array) Codiffy_DPD::setting( 'taxonomies' ),
		);
		if ( isset( $tax[ $kind ] ) ) {
			if ( 'shipping_class' === $kind ) {
				$list[0] = __( 'No shipping class', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
			}
			foreach ( $tax[ $kind ] as $taxonomy ) {
				$object = get_taxonomy( $taxonomy );
				$terms  = taxonomy_exists( $taxonomy ) ? get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => false,
						'number'     => 1000,
					)
				) : array();
				foreach ( is_array( $terms ) ? $terms : array() as $term ) {
					$list[ $term->term_id ] = in_array( $kind, array( 'attribute', 'taxonomy' ), true ) && $object ? $object->labels->singular_name . ': ' . $term->name : $term->name;
				}
			}
		} elseif ( 'role' === $kind ) {
			foreach ( wp_roles()->get_names() as $role => $name ) {
				$list[ $role ] = translate_user_role( $name );
			}
		} elseif ( 'payment_method' === $kind ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
				$list[ $id ] = wp_strip_all_tags( $gateway->get_method_title() ? $gateway->get_method_title() : $id );
			}
		} elseif ( 'shipping_method' === $kind ) {
			foreach ( WC()->shipping()->get_shipping_methods() as $id => $method ) {
				$list[ $id ] = wp_strip_all_tags( $method->get_method_title() );
			}
		} elseif ( 'country' === $kind ) {
			$list = WC()->countries->get_allowed_countries() + WC()->countries->get_shipping_countries();
		} elseif ( 'state' === $kind ) {
			foreach ( WC()->countries->get_shipping_country_states() as $country => $states ) {
				foreach ( (array) $states as $code => $name ) {
					$list[ $country . ':' . $code ] = $country . ' - ' . $name;
				}
			}
		} elseif ( 'zone' === $kind ) {
			foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
				$list[ (string) $zone['id'] ] = $zone['zone_name'];
			}
			$list['0'] = __( 'Locations not covered by your other zones', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
		}
		self::$lists[ $kind ] = $list;
		return $list;
	}

	/**
	 * One quantity range.
	 *
	 * @param array $range Range.
	 * @return string
	 */
	private static function range( array $range ) {
		$range = wp_parse_args(
			$range,
			array(
				'from'  => '',
				'to'    => '',
				'type'  => 'percent',
				'value' => '',
			)
		);
		$html  = '<li class="codiffy-dpd-item" data-container="1">';
		$html .= self::field( __( 'From', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="number" min="1" step="1" data-field="from" value="' . esc_attr( $range['from'] ) . '">' );
		$html .= self::field( __( 'To', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="number" min="1" step="1" data-field="to" value="' . esc_attr( $range['to'] ? $range['to'] : '' ) . '" placeholder="' . esc_attr__( 'No limit', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '">' );
		$html .= self::field( __( 'Adjustment', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<select data-field="type">' . self::options( Codiffy_DPD_Schema::adjustments( 'range' ), $range['type'] ) . '</select>' );
		$html .= self::field( __( 'Value', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="number" min="0" step="any" data-field="value" value="' . esc_attr( $range['value'] ) . '">' );
		return $html . self::remove_button() . '</li>';
	}

	/**
	 * One product of a group.
	 *
	 * @param array $part Group part.
	 * @return string
	 */
	private static function group_item( array $part ) {
		$part = wp_parse_args(
			$part,
			array(
				'kind' => 'product',
				'ids'  => array(),
				'qty'  => 1,
			)
		);
		$html = '<li class="codiffy-dpd-item" data-container="1">' . self::selector( '', $part, 'kind' );
		$html .= self::field( __( 'Quantity', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="number" min="1" step="1" data-field="qty" value="' . esc_attr( $part['qty'] ) . '">' );
		return $html . self::remove_button() . '</li>';
	}

	/**
	 * Remove button for list items.
	 *
	 * @return string
	 */
	private static function remove_button() {
		return '<button type="button" class="button-link codiffy-dpd-remove-item" aria-label="' . esc_attr__( 'Remove', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>';
	}

	/**
	 * One condition.
	 *
	 * @param string $section Section.
	 * @param array  $c       Condition (empty for the template).
	 * @return string
	 */
	private static function condition( $section, array $c ) {
		$defs = Codiffy_DPD_Schema::conditions_for( $section );
		$type = isset( $c['type'] ) && isset( $defs[ $c['type'] ] ) ? $c['type'] : key( $defs );
		$c    = wp_parse_args(
			$c,
			array(
				'op'      => 'in',
				'values'  => array(),
				'min'     => '',
				'max'     => '',
				'value'   => 'yes',
				'key'     => '',
				'compare' => 'equals',
				'text'    => '',
				'target'  => 'product',
				'days'    => '',
				'from'    => '',
				'to'      => '',
			)
		);
		$values = (array) $c['values'];

		// Type select, grouped, with the kind as a token.
		$groups = array();
		foreach ( $defs as $key => $def ) {
			$groups[ $def[0] ][ $key ] = $def;
		}
		$select = '<select data-field="type" class="codiffy-dpd-driver" data-name="type">';
		foreach ( $groups as $group => $types ) {
			$select .= '<optgroup label="' . esc_attr( $group ) . '">';
			foreach ( $types as $key => $def ) {
				$select .= '<option value="' . esc_attr( $key ) . '" data-tokens="k:' . esc_attr( $def[2] ) . '"' . selected( $type, $key, false ) . '>' . esc_html( $def[1] ) . '</option>';
			}
			$select .= '</optgroup>';
		}
		$select .= '</select>';

		$op_in = array(
			'in'     => __( 'is any of', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'not_in' => __( 'is none of', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
		);
		$html  = '<li class="codiffy-dpd-item codiffy-dpd-condition" data-container="1">';
		$html .= '<label class="codiffy-dpd-field"><span class="screen-reader-text">' . esc_html__( 'Condition', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</span>' . $select . '</label>';

		$html .= self::field( __( 'Match', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<select data-field="op">' . self::options( $op_in, $c['op'] ) . '</select>', 'k:products k:terms k:users k:list k:text_list' );
		if ( isset( $defs['product'] ) ) {
			$html .= self::field( __( 'Products', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), self::product_select( 'products', 'product' === $type ? $values : array() ), 'type:product', 'is-wide' );
		}
		foreach ( array( 'category', 'tag', 'attribute', 'taxonomy', 'shipping_class' ) as $k ) {
			if ( ! isset( $defs[ $k ] ) ) {
				continue;
			}
			$html .= self::field( $defs[ $k ][1], '<select multiple class="wc-enhanced-select" data-field="terms" data-placeholder="' . esc_attr__( 'Choose…', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '">' . self::options( self::terms( $k ), $type === $k ? $values : array() ) . '</select>', 'type:' . $k, 'is-wide' );
		}
		$users = '<select multiple class="wc-customer-search" data-field="users" data-placeholder="' . esc_attr__( 'Search for a customer…', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '">';
		foreach ( 'customer' === $type ? $values : array() as $id ) {
			$user = get_userdata( $id );
			if ( $user ) {
				$users .= '<option value="' . esc_attr( $id ) . '" selected>' . esc_html( $user->display_name . ' (#' . $id . ' – ' . $user->user_email . ')' ) . '</option>';
			}
		}
		$html .= self::field( __( 'Customers', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), $users . '</select>', 'type:customer', 'is-wide' );
		foreach ( array( 'role', 'payment_method', 'shipping_method', 'country', 'state', 'zone' ) as $k ) {
			if ( isset( $defs[ $k ] ) ) {
				$html .= self::field( $defs[ $k ][1], '<select multiple class="wc-enhanced-select" data-field="list" data-placeholder="' . esc_attr__( 'Choose…', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '">' . self::options( self::terms( $k ), $type === $k ? $values : array() ) . '</select>', 'type:' . $k, 'is-wide' );
			}
		}
		$text = in_array( $type, array( 'capability', 'postcode', 'coupons' ), true ) ? implode( ', ', $values ) : '';
		$html .= self::field( __( 'Values (separate with commas)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="text" data-field="text" value="' . esc_attr( $text ) . '">', 'k:text_list', 'is-wide' );
		$html .= self::field(
			__( 'Coupons', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'<select data-field="op">' . self::options(
				array(
					'any'    => __( 'At least one coupon applied', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					'none'   => __( 'No coupon applied', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					'in'     => __( 'Any of these coupons applied', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					'not_in' => __( 'None of these coupons applied', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				),
				$c['op']
			) . '</select>',
			'k:coupons'
		);
		$html .= self::field( __( 'Coupon codes (separate with commas)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="text" data-field="text" value="' . esc_attr( 'coupons' === $type ? $text : '' ) . '">', 'k:coupons', 'is-wide' );

		// Cart contents and purchase history.
		$html .= '<div class="codiffy-dpd-selector" data-when="k:target k:target_range">';
		$html .= self::field(
			__( 'Match', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'<select data-field="op">' . self::options(
				array(
					'any'  => __( 'any of', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					'all'  => __( 'only (every item is one of)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					'none' => __( 'none of', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				),
				$c['op']
			) . '</select>',
			'k:target'
		);
		$html .= self::field( __( 'Type', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<select data-field="kind" class="codiffy-dpd-driver" data-name="tkind">' . self::options( Codiffy_DPD_Schema::targets(), $c['target'] ) . '</select>' );
		$html .= self::pickers( '', $c['target'], in_array( $type, array( 'cart_has', 'cart_qty', 'cart_value', 'history', 'history_qty', 'history_value' ), true ) ? $values : array(), 'tkind' );
		$html .= self::field( __( 'In the last (days, empty = ever)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="number" min="0" step="1" data-field="days" value="' . esc_attr( $c['days'] ? $c['days'] : '' ) . '">', 'type:history type:history_qty type:history_value' );
		$html .= '</div>';

		$html .= self::field( __( 'From', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="number" step="any" data-field="min" value="' . esc_attr( $c['min'] ) . '">', 'k:range k:target_range' );
		$html .= self::field( __( 'To', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="number" step="any" data-field="max" value="' . esc_attr( $c['max'] ) . '">', 'k:range k:target_range' );
		$html .= self::field(
			__( 'Value', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'<select data-field="bool">' . self::options(
				array(
					'yes' => __( 'Yes', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					'no'  => __( 'No', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				),
				$c['value']
			) . '</select>',
			'k:bool'
		);
		$html .= self::field( __( 'Meta key', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="text" data-field="key" value="' . esc_attr( $c['key'] ) . '">', 'k:meta' );
		$html .= self::field(
			__( 'Compare', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'<select data-field="compare">' . self::options(
				array(
					'equals'     => __( 'equals', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					'not_equals' => __( 'does not equal', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					'contains'   => __( 'contains', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					'exists'     => __( 'exists', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					'not_exists' => __( 'does not exist', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				),
				$c['compare']
			) . '</select>',
			'k:meta'
		);
		$html .= self::field( __( 'Meta value', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="text" data-field="text" value="' . esc_attr( in_array( $type, array( 'product_meta', 'user_meta' ), true ) ? $c['text'] : '' ) . '">', 'k:meta' );
		$html .= self::field( __( 'From', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="datetime-local" data-field="from" value="' . esc_attr( 'date' === $type ? str_replace( ' ', 'T', $c['from'] ) : '' ) . '">', 'k:datetime' );
		$html .= self::field( __( 'To', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="datetime-local" data-field="to" value="' . esc_attr( 'date' === $type ? str_replace( ' ', 'T', $c['to'] ) : '' ) . '">', 'k:datetime' );
		$html .= self::field( __( 'From', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="time" data-field="from" value="' . esc_attr( 'time' === $type ? $c['from'] : '' ) . '">', 'k:time' );
		$html .= self::field( __( 'To', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), '<input type="time" data-field="to" value="' . esc_attr( 'time' === $type ? $c['to'] : '' ) . '">', 'k:time' );

		$lists = array(
			'weekdays'  => array( 1 => __( 'Mon', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 2 => __( 'Tue', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 3 => __( 'Wed', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 4 => __( 'Thu', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 5 => __( 'Fri', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 6 => __( 'Sat', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 7 => __( 'Sun', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) ),
			'monthdays' => array_combine( range( 1, 31 ), range( 1, 31 ) ),
			'months'    => array(),
		);
		for ( $m = 1; $m <= 12; $m++ ) {
			$lists['months'][ $m ] = wp_date( 'M', mktime( 0, 0, 0, $m, 1, 2026 ) );
		}
		foreach ( $lists as $k => $choices ) {
			$html .= '<span class="codiffy-dpd-days" role="group" aria-label="' . esc_attr( $defs[ $k ][1] ) . '" data-when="type:' . esc_attr( $k ) . '">';
			foreach ( $choices as $number => $label ) {
				$html .= '<label><input type="checkbox" data-field="days_list" value="' . esc_attr( $number ) . '"' . checked( $type === $k && in_array( (int) $number, array_map( 'intval', $values ), true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
			}
			$html .= '</span>';
		}
		return $html . self::remove_button() . '</li>';
	}
}
