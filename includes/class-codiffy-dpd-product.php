<?php
/**
 * Storefront promotion tools: prices in the shop, "Your price", volume pricing table, offer banners and countdown.
 *
 * @package Codiffy_Dynamic_Pricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product page and catalogue output.
 */
class Codiffy_DPD_Product {

	/**
	 * Products already given their product-page output in this request.
	 *
	 * @var array
	 */
	private static $done = array();

	/**
	 * Request cache of prices.
	 *
	 * @var array
	 */
	private static $prices = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 20, 2 );
		add_action( 'woocommerce_before_add_to_cart_form', array( __CLASS__, 'before_form' ) );
		add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'after_form' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Unit price of a product when a quantity is added to the current cart.
	 *
	 * @param WC_Product $product  Product or variation.
	 * @param int        $qty      Quantity.
	 * @param bool       $simple   Only use "Simple adjustment" rules.
	 * @return array array( base, price ).
	 */
	public static function price_for( WC_Product $product, $qty, $simple = false ) {
		$cache = $product->get_id() . ':' . $qty . ':' . ( $simple ? 1 : 0 );
		if ( isset( self::$prices[ $cache ] ) ) {
			return self::$prices[ $cache ];
		}
		$items = array();
		if ( function_exists( 'WC' ) && WC()->cart && did_action( 'woocommerce_cart_loaded_from_session' ) ) {
			$items = Codiffy_DPD_Cart::cart_items( WC()->cart );
		}
		$new     = Codiffy_DPD::item( $product, $qty, 'codiffy-dpd-preview' );
		$items[] = $new;
		$rules   = Codiffy_DPD::rules( 'pricing' );
		if ( $simple ) {
			$rules = array_values(
				array_filter(
					$rules,
					function ( $rule ) {
						return in_array( $rule['method'], array( 'simple', 'exclusion' ), true );
					}
				)
			);
		}
		$engine = new Codiffy_DPD_Engine( $items, Codiffy_DPD::context( $items ) );
		$result = $engine->run( $rules, Codiffy_DPD::setting( 'pricing_selection' ) );
		$line   = $result['lines']['codiffy-dpd-preview'];
		$base   = $new['price'];
		$price  = $line['rules'] ? $line['price'] : (float) $product->get_price( 'edit' );

		self::$prices[ $cache ] = array( $base, $price, $result['applied'] );
		return self::$prices[ $cache ];
	}

	/**
	 * Show rule prices in the shop ("Change display prices in shop").
	 *
	 * @param string     $html    Price HTML.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function price_html( $html, $product ) {
		$mode = Codiffy_DPD::setting( 'display_prices' );
		if ( 'no' === $mode || is_admin() || ! $product instanceof WC_Product || '' === $product->get_price( 'edit' ) ) {
			return $html;
		}
		if ( $product->is_type( 'variable' ) ) {
			$prices = array();
			foreach ( array_slice( $product->get_visible_children(), 0, 50 ) as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child && '' !== $child->get_price( 'edit' ) ) {
					$prices[] = wc_get_price_to_display( $child, array( 'price' => self::price_for( $child, 1, 'simple' === $mode )[1] ) );
				}
			}
			if ( ! $prices ) {
				return $html;
			}
			$min = min( $prices );
			$max = max( $prices );
			return $min === $max ? wc_price( $min ) . $product->get_price_suffix() : wc_format_price_range( $min, $max ) . $product->get_price_suffix();
		}
		if ( ! $product->is_type( array( 'simple', 'variation' ) ) ) {
			return $html;
		}
		list( , $price ) = self::price_for( $product, 1, 'simple' === $mode );
		$current         = (float) $product->get_price( 'edit' );
		if ( abs( $price - $current ) < 0.0000001 ) {
			return $html;
		}
		$from = $product->is_on_sale( 'edit' ) ? (float) $product->get_regular_price( 'edit' ) : $current;
		return wc_format_sale_price( wc_get_price_to_display( $product, array( 'price' => max( $from, $current ) ) ), wc_get_price_to_display( $product, array( 'price' => $price ) ) ) . $product->get_price_suffix();
	}

	/**
	 * Pricing rules that apply to a product for the current customer (ignoring quantity).
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public static function rules_for( WC_Product $product ) {
		$items = function_exists( 'WC' ) && WC()->cart ? Codiffy_DPD_Cart::cart_items( WC()->cart ) : array();
		$ctx   = Codiffy_DPD::context( $items );
		$item  = Codiffy_DPD::item( $product, 1, 'codiffy-dpd-view' );
		$found = array();
		foreach ( Codiffy_DPD::rules( 'pricing' ) as $rule ) {
			if ( ! empty( $rule['enabled'] ) && ! in_array( $rule['method'], array( 'exclusion', 'restrict' ), true ) && Codiffy_DPD_Conditions::gates_match( $rule, $ctx ) && Codiffy_DPD_Conditions::item_matches( $rule, $item ) ) {
				$found[] = $rule;
			}
		}
		return $found;
	}

	/**
	 * Output above the add to cart form.
	 */
	public static function before_form() {
		global $product;
		if ( ! $product instanceof WC_Product || ! is_product() ) {
			return;
		}
		$rules = self::rules_for( $product );
		if ( 'yes' === Codiffy_DPD::setting( 'banners' ) ) {
			self::banners( $rules );
		}
		if ( 'yes' === Codiffy_DPD::setting( 'countdown' ) ) {
			self::countdown( $rules );
		}
		if ( 'yes' === Codiffy_DPD::setting( 'table' ) && 'before_cart' === Codiffy_DPD::setting( 'table_position' ) ) {
			self::table( $product, $rules );
		}
	}

	/**
	 * Output below the add to cart form.
	 */
	public static function after_form() {
		global $product;
		if ( ! $product instanceof WC_Product || ! is_product() ) {
			return;
		}
		if ( 'yes' === Codiffy_DPD::setting( 'your_price' ) && $product->is_type( array( 'simple', 'variable' ) ) ) {
			list( , $price ) = $product->is_type( 'simple' ) ? self::price_for( $product, 1 ) : array( 0, 0 );
			printf(
				'<p class="codiffy-dpd-your-price" data-product="%1$d" %2$s><span class="codiffy-dpd-your-price-label">%3$s</span> <span class="codiffy-dpd-your-price-value" aria-live="polite">%4$s</span></p>',
				(int) $product->get_id(),
				$product->is_type( 'variable' ) ? 'hidden' : '',
				esc_html( Codiffy_DPD::setting( 'your_price_label' ) ),
				$product->is_type( 'simple' ) ? wp_kses_post( wc_price( wc_get_price_to_display( $product, array( 'price' => $price ) ) ) ) : ''
			);
		}
		if ( 'yes' === Codiffy_DPD::setting( 'table' ) && 'after_cart' === Codiffy_DPD::setting( 'table_position' ) ) {
			self::table( $product, self::rules_for( $product ) );
		}
	}

	/**
	 * Offer banners: the public descriptions of the rules that apply to this product.
	 *
	 * @param array $rules Rules.
	 */
	private static function banners( array $rules ) {
		$lines = array();
		foreach ( $rules as $rule ) {
			if ( '' !== $rule['description'] ) {
				$lines[] = $rule['description'];
			}
		}
		if ( ! $lines ) {
			return;
		}
		echo '<div class="codiffy-dpd-banner" role="note">';
		foreach ( array_unique( $lines ) as $line ) {
			echo '<p>' . esc_html( $line ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Countdown for rules that end soon (rules with a date range that has an end).
	 *
	 * @param array $rules Rules.
	 */
	private static function countdown( array $rules ) {
		$end = null;
		foreach ( $rules as $rule ) {
			foreach ( $rule['conditions'] as $c ) {
				if ( 'date' === $c['type'] && '' !== $c['to'] ) {
					$time = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $c['to'], wp_timezone() );
					if ( $time && ( null === $end || $time < $end ) ) {
						$end = $time;
					}
				}
			}
		}
		if ( ! $end ) {
			return;
		}
		$left = $end->getTimestamp() + 60 - time(); // The end minute is included.
		if ( $left <= 0 || $left > (float) Codiffy_DPD::setting( 'countdown_hours' ) * HOUR_IN_SECONDS ) {
			return;
		}
		printf(
			'<p class="codiffy-dpd-countdown" data-end="%1$d"><span>%2$s</span> <strong class="codiffy-dpd-countdown-time">%3$s</strong></p>',
			(int) ( $end->getTimestamp() + 60 ),
			esc_html( Codiffy_DPD::setting( 'countdown_label' ) ),
			esc_html( sprintf( '%02d:%02d:%02d', floor( $left / 3600 ), floor( $left % 3600 / 60 ), $left % 60 ) )
		);
	}

	/**
	 * Volume pricing table for bulk and tiered rules.
	 *
	 * @param WC_Product $product Product.
	 * @param array      $rules   Applicable rules.
	 */
	private static function table( WC_Product $product, array $rules ) {
		$rule = null;
		foreach ( $rules as $candidate ) {
			if ( in_array( $candidate['method'], array( 'bulk', 'tiered' ), true ) && $candidate['ranges'] ) {
				$rule = $candidate;
				break;
			}
		}
		if ( ! $rule || $product->is_type( 'variable' ) && ! $product->get_price( 'edit' ) ) {
			return;
		}
		$base = Codiffy_DPD::item( $product, 1, 'table' )['price'];
		$rows = array();
		foreach ( $rule['ranges'] as $range ) {
			$label  = $range['to'] ? ( $range['from'] === $range['to'] ? (string) $range['from'] : $range['from'] . ' - ' . $range['to'] ) : $range['from'] . '+';
			$rows[] = array( $label, wc_price( wc_get_price_to_display( $product, array( 'price' => Codiffy_DPD_Engine::adjust( $base, $range ) ) ) ) );
		}
		$title      = Codiffy_DPD::setting( 'table_title' );
		$horizontal = 'horizontal' === Codiffy_DPD::setting( 'table_layout' );
		ob_start();
		echo '<table class="codiffy-dpd-table' . ( $horizontal ? ' is-horizontal' : '' ) . '">';
		if ( $horizontal ) {
			echo '<tr><th scope="row">' . esc_html__( 'Quantity', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</th>';
			foreach ( $rows as $row ) {
				echo '<td>' . esc_html( $row[0] ) . '</td>';
			}
			echo '</tr><tr><th scope="row">' . esc_html__( 'Price', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</th>';
			foreach ( $rows as $row ) {
				echo '<td>' . wp_kses_post( $row[1] ) . '</td>';
			}
			echo '</tr>';
		} else {
			echo '<thead><tr><th scope="col">' . esc_html__( 'Quantity', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</th><th scope="col">' . esc_html__( 'Price', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				echo '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . wp_kses_post( $row[1] ) . '</td></tr>';
			}
			echo '</tbody>';
		}
		echo '</table>';
		$table = (string) ob_get_clean();

		if ( 'modal' === Codiffy_DPD::setting( 'table_display' ) ) {
			echo '<p class="codiffy-dpd-table-link"><button type="button" class="codiffy-dpd-open-table">' . esc_html( $title ) . '</button></p>';
			echo '<dialog class="codiffy-dpd-dialog" aria-label="' . esc_attr( $title ) . '"><h2>' . esc_html( $title ) . '</h2>' . $table . '<form method="dialog"><button type="submit">' . esc_html__( 'Close', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) . '</button></form></dialog>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $table is built above from escaped parts.
		} else {
			echo '<div class="codiffy-dpd-table-wrap"><h3>' . esc_html( $title ) . '</h3>' . $table . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $table is built above from escaped parts.
		}
	}

	/**
	 * Front-end assets on product pages and on the block cart/checkout.
	 */
	public static function assets() {
		$settings = Codiffy_DPD::settings();
		$product  = is_product() && ( 'yes' === $settings['your_price'] || 'yes' === $settings['countdown'] || 'yes' === $settings['table'] || 'yes' === $settings['banners'] );
		$blocks   = 'yes' === $settings['saved'] && ( has_block( 'woocommerce/cart' ) || has_block( 'woocommerce/checkout' ) );
		if ( ! $product && ! $blocks ) {
			return;
		}
		wp_enqueue_style( 'codiffy-dpd', CODIFFY_DPD_URL . 'assets/css/frontend.css', array(), CODIFFY_DPD_VERSION );
		wp_enqueue_script(
			'codiffy-dpd',
			CODIFFY_DPD_URL . 'assets/js/frontend.js',
			$blocks ? array( 'wp-data' ) : array(),
			CODIFFY_DPD_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'codiffy-dpd',
			'codiffyDpd',
			array(
				'priceUrl' => esc_url_raw( rest_url( 'codiffy-dpd/v1/price' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * REST route for the live "Your price".
	 */
	public static function routes() {
		register_rest_route(
			'codiffy-dpd/v1',
			'/price',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true', // Public and read-only: it prices a visible product for the current shopper.
				'callback'            => array( __CLASS__, 'rest_price' ),
				'args'                => array(
					'product' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'qty'     => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
						'maximum' => 10000,
					),
				),
			)
		);
	}

	/**
	 * Price for a product and quantity.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_price( $request ) {
		$product = wc_get_product( absint( $request['product'] ) );
		$main = $product ? ( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() ) : 0;
		// Published and not password protected: the same products anyone can open (catalogue-hidden ones too).
		if ( ! $product || ! $product->is_purchasable() || 'publish' !== get_post_status( $main ) || '' !== (string) get_post_field( 'post_password', $main ) ) {
			return new WP_Error( 'codiffy_dpd_product', __( 'Product not found.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), array( 'status' => 404 ) );
		}
		if ( function_exists( 'wc_load_cart' ) && ( ! WC()->cart ) ) {
			wc_load_cart();
		}
		if ( WC()->cart && ! did_action( 'woocommerce_cart_loaded_from_session' ) ) {
			WC()->cart->get_cart();
		}
		list( , $price ) = self::price_for( $product, max( 1, min( 10000, absint( $request['qty'] ) ) ) );
		return rest_ensure_response(
			array(
				'html' => wc_price( wc_get_price_to_display( $product, array( 'price' => $price ) ) ),
			)
		);
	}
}
