<?php
/**
 * Cart integration: product prices, cart discounts (as automatic coupons), checkout fees, free products,
 * purchase restrictions, cart item descriptions, notifications and "You saved".
 *
 * @package Codiffy_Dynamic_Pricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cart hooks.
 */
class Codiffy_DPD_Cart {

	/**
	 * Original price per cart line: key => array( product object, price ). Holding the object keeps its identity.
	 *
	 * @var array
	 */
	private static $originals = array();

	/**
	 * Last engine result.
	 *
	 * @var array|null
	 */
	private static $result = null;

	/**
	 * Cart items after product pricing (for discounts and fees).
	 *
	 * @var array|null
	 */
	private static $priced = null;

	/**
	 * Automatic coupons: code => array( amount, product_ids, title, rules ).
	 *
	 * @var array
	 */
	private static $virtual = array();

	/**
	 * Fees added: list of array( rule, amount ).
	 *
	 * @var array
	 */
	private static $fees = array();

	/**
	 * Re-entry guard for adding free products.
	 *
	 * @var bool
	 */
	private static $busy = false;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'auto_add' ), 5 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'price_cart' ), 20 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'sync_discounts' ), 30 );
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'add_fees' ) );
		add_action( 'woocommerce_after_calculate_totals', array( __CLASS__, 'notify' ) );
		add_filter( 'woocommerce_get_shop_coupon_data', array( __CLASS__, 'coupon_data' ), 10, 2 );
		add_filter( 'woocommerce_cart_totals_coupon_label', array( __CLASS__, 'coupon_label' ), 10, 2 );
		add_filter( 'woocommerce_cart_totals_coupon_html', array( __CLASS__, 'coupon_html' ), 10, 2 );
		add_filter( 'woocommerce_coupon_is_valid', array( __CLASS__, 'coupon_valid' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_price', array( __CLASS__, 'item_price' ), 10, 3 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_add' ), 10, 4 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_restricted' ) );
		add_action( 'woocommerce_cart_totals_after_order_total', array( __CLASS__, 'saved_row' ) );
		add_action( 'woocommerce_review_order_after_order_total', array( __CLASS__, 'saved_row' ) );
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'store_api' ) );
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( __CLASS__, 'checkout_payment_method' ), 10, 2 );
	}

	/**
	 * Store API checkout: the cart is recalculated before WooCommerce stores the posted payment method, so
	 * "Payment method" conditions would see an older choice from the session. Use the method of this order.
	 *
	 * @param WC_Customer     $customer Customer.
	 * @param WP_REST_Request $request  Checkout request.
	 */
	public static function checkout_payment_method( $customer, $request ) {
		if ( ! $request instanceof WP_REST_Request || ! WC()->session ) {
			return;
		}
		$id       = wc_clean( wp_unslash( (string) $request->get_param( 'payment_method' ) ) );
		$gateways = WC()->payment_gateways()->get_available_payment_gateways();
		WC()->session->set( 'chosen_payment_method', isset( $gateways[ $id ] ) ? $id : '' ); // WooCommerce refuses an unknown method later.
	}

	/**
	 * Should prices be changed in this request? Not in wp-admin screens (order editing) outside AJAX.
	 *
	 * @return bool
	 */
	private static function storefront() {
		return ! is_admin() || wp_doing_ajax();
	}

	/**
	 * Normalised cart items with their original (rule-free) base prices.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return array
	 */
	public static function cart_items( $cart ) {
		$items = array();
		foreach ( $cart->get_cart() as $key => $line ) {
			$product = isset( $line['data'] ) ? $line['data'] : null;
			if ( ! $product instanceof WC_Product || (int) $line['quantity'] < 1 ) {
				continue;
			}
			if ( ! isset( self::$originals[ $key ] ) || self::$originals[ $key ][0] !== $product ) {
				self::$originals[ $key ] = array( $product, (float) $product->get_price( 'edit' ) );
			}
			$original = self::$originals[ $key ][1];
			$regular  = (float) $product->get_regular_price( 'edit' );
			$base     = 'regular' === Codiffy_DPD::setting( 'sale_base' ) && $regular > 0 ? $regular : $original;
			$items[]  = Codiffy_DPD::item( $product, (int) $line['quantity'], $key, $base );
		}
		return $items;
	}

	/**
	 * Apply the product pricing rules to the cart.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function price_cart( $cart ) {
		if ( ! self::storefront() || ! $cart instanceof WC_Cart ) {
			return;
		}
		$items        = self::cart_items( $cart );
		$engine       = new Codiffy_DPD_Engine( $items, Codiffy_DPD::context( $items ) );
		self::$result = $engine->run( Codiffy_DPD::rules( 'pricing' ), Codiffy_DPD::setting( 'pricing_selection' ) );

		$contents = $cart->get_cart();
		$priced   = array();
		foreach ( $items as $item ) {
			$key     = $item['key'];
			$line    = self::$result['lines'][ $key ];
			$product = $contents[ $key ]['data'];
			$price   = $line['rules'] ? $line['price'] : self::$originals[ $key ][1];
			$product->set_price( $price );
			$item['value']     = $price * $item['qty'];
			$item['value_tax'] = $item['value'];
			$priced[]          = $item;
		}
		self::$priced = $priced;
	}

	/**
	 * Did any product pricing rule change a price?
	 *
	 * @return bool
	 */
	private static function pricing_applied() {
		if ( ! self::$result ) {
			return false;
		}
		foreach ( self::$result['lines'] as $line ) {
			if ( $line['rules'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Context for discounts and fees: cart values after product pricing.
	 *
	 * @return Codiffy_DPD_Context
	 */
	private static function totals_context() {
		$ctx = Codiffy_DPD::context( (array) self::$priced );
		$ctx->set( 'pricing_applied', self::pricing_applied() );
		return $ctx;
	}

	/**
	 * Work out the cart discounts and keep the matching automatic coupons applied.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function sync_discounts( $cart ) {
		if ( ! self::storefront() || ! $cart instanceof WC_Cart || null === self::$priced ) {
			return;
		}
		$found   = Codiffy_DPD_Totals::calculate( Codiffy_DPD::rules( 'discount' ), Codiffy_DPD::setting( 'discount_selection' ), self::$priced, self::totals_context(), true );
		$virtual = array();

		if ( $found && 'yes' !== Codiffy_DPD::setting( 'discount_individual' ) ) {
			foreach ( $cart->get_applied_coupons() as $code ) {
				if ( in_array( $code, self::virtual_codes(), true ) ) {
					continue;
				}
				$coupon = new WC_Coupon( $code );
				if ( $coupon->get_individual_use() ) {
					$found = array(); // "Apply with individual use coupons" is off.
					break;
				}
			}
		}

		$product_ids = array();
		foreach ( (array) self::$priced as $item ) {
			$product_ids[ $item['key'] ] = (int) $item['product_id'];
		}
		if ( $found && 'yes' === Codiffy_DPD::setting( 'discount_combine' ) ) {
			$amount = 0.0;
			$rules  = array();
			foreach ( $found as $f ) {
				$amount += $f['amount'];
				$rules[] = $f['rule'];
			}
			$title = __( 'Discount', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
			$virtual[ self::code_for( $title ) ] = array(
				'amount'      => $amount,
				'product_ids' => array(),
				'title'       => $title,
				'rules'       => $rules,
			);
		} else {
			foreach ( $found as $f ) {
				$title = '' !== $f['rule']['title'] ? $f['rule']['title'] : __( 'Discount', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
				$code  = self::code_for( $title );
				while ( isset( $virtual[ $code ] ) ) {
					$code .= '+';
				}
				$ids = array();
				if ( 'items' === $f['rule']['scope'] ) {
					foreach ( $f['keys'] as $key ) {
						$ids[] = $product_ids[ $key ];
					}
				}
				$virtual[ $code ] = array(
					'amount'      => $f['amount'],
					'product_ids' => array_values( array_unique( $ids ) ),
					'title'       => $title,
					'rules'       => array( $f['rule'] ),
				);
			}
		}

		$previous      = self::virtual_codes();
		self::$virtual = $virtual;
		$applied       = array_values( array_diff( $cart->get_applied_coupons(), $previous ) );
		$applied       = array_merge( $applied, array_keys( $virtual ) );
		$cart->set_applied_coupons( $applied );
		if ( WC()->session ) {
			WC()->session->set( 'codiffy_dpd_codes', array_keys( $virtual ) );
		}
	}

	/**
	 * A coupon code for an automatic discount that never collides with a real coupon.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	private static function code_for( $title ) {
		// Plain, trimmed text, so formatting the code again (as WooCommerce and coupon_data() do) gives the same code.
		$code = wc_format_coupon_code( trim( wp_strip_all_tags( html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) ) ) );
		$code = '' !== $code ? $code : wc_format_coupon_code( __( 'Discount', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ) );
		if ( wc_get_coupon_id_by_code( $code ) ) {
			$code = wc_format_coupon_code( $code . ' (auto)' );
		}
		return $code;
	}

	/**
	 * Codes of the automatic coupons (current and from the session).
	 *
	 * @return array
	 */
	public static function virtual_codes() {
		$codes = array_keys( self::$virtual );
		if ( function_exists( 'WC' ) && WC()->session ) {
			$codes = array_merge( $codes, (array) WC()->session->get( 'codiffy_dpd_codes', array() ) );
		}
		return array_values( array_unique( array_map( 'strval', $codes ) ) );
	}

	/**
	 * Data for the automatic coupons. A code still in the session but not yet recalculated gets a zero amount,
	 * so WooCommerce never reports it as an unknown coupon.
	 *
	 * @param mixed  $data Data (false for real coupons).
	 * @param string $code Code.
	 * @return mixed
	 */
	public static function coupon_data( $data, $code ) {
		$code = wc_format_coupon_code( $code );
		if ( isset( self::$virtual[ $code ] ) ) {
			return array(
				'discount_type' => 'fixed_cart',
				'amount'        => self::$virtual[ $code ]['amount'],
				'product_ids'   => self::$virtual[ $code ]['product_ids'],
				'virtual'       => true,
			);
		}
		if ( in_array( $code, self::virtual_codes(), true ) ) {
			return array(
				'discount_type' => 'fixed_cart',
				'amount'        => 0,
				'virtual'       => true,
			);
		}
		return $data;
	}

	/**
	 * Show the rule title instead of "Coupon: code" in the classic cart.
	 *
	 * @param string    $label  Label.
	 * @param WC_Coupon $coupon Coupon.
	 * @return string
	 */
	public static function coupon_label( $label, $coupon ) {
		$code = $coupon instanceof WC_Coupon ? $coupon->get_code() : '';
		return isset( self::$virtual[ $code ] ) ? esc_html( self::$virtual[ $code ]['title'] ) : $label;
	}

	/**
	 * Automatic discounts have no "Remove" link in the classic cart.
	 *
	 * @param string    $html   HTML.
	 * @param WC_Coupon $coupon Coupon.
	 * @return string
	 */
	public static function coupon_html( $html, $coupon ) {
		$code = $coupon instanceof WC_Coupon ? $coupon->get_code() : '';
		if ( ! isset( self::$virtual[ $code ] ) || ! WC()->cart ) {
			return $html;
		}
		$amount = WC()->cart->get_coupon_discount_amount( $code, WC()->cart->display_cart_ex_tax );
		return '-' . wc_price( $amount );
	}

	/**
	 * Automatic coupons are always valid; regular coupons may be refused while automatic discounts apply.
	 *
	 * @param bool      $valid  Valid.
	 * @param WC_Coupon $coupon Coupon.
	 * @return bool
	 * @throws Exception When regular coupons are not allowed with cart discounts.
	 */
	public static function coupon_valid( $valid, $coupon ) {
		$code = $coupon instanceof WC_Coupon ? $coupon->get_code() : '';
		if ( in_array( $code, self::virtual_codes(), true ) ) {
			return true;
		}
		// The session codes count too: a coupon can be applied before this request recalculates the cart.
		if ( $valid && self::virtual_codes() && 'no' === Codiffy_DPD::setting( 'discount_coupons' ) ) {
			throw new Exception( esc_html__( 'Coupons cannot be used together with the automatic discounts in your cart.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 100 );
		}
		return $valid;
	}

	/**
	 * Add checkout fees.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function add_fees( $cart ) {
		self::$fees = array();
		if ( ! self::storefront() || ! $cart instanceof WC_Cart || null === self::$priced ) {
			return;
		}
		$found = Codiffy_DPD_Totals::calculate( Codiffy_DPD::rules( 'fee' ), Codiffy_DPD::setting( 'fee_selection' ), self::$priced, self::totals_context(), false );
		if ( ! $found ) {
			return;
		}
		$class   = Codiffy_DPD::setting( 'fee_tax_class' );
		$taxable = 'none' !== $class;
		$class   = 'standard' === $class ? '' : $class;
		if ( 'yes' === Codiffy_DPD::setting( 'fee_combine' ) ) {
			$total = 0.0;
			foreach ( $found as $f ) {
				$total += $f['amount'];
			}
			$cart->add_fee( __( 'Fees', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), $total, $taxable, $class );
		} else {
			$names = array();
			foreach ( $found as $f ) {
				$name = '' !== $f['rule']['title'] ? $f['rule']['title'] : __( 'Fee', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
				while ( isset( $names[ $name ] ) ) {
					$name .= ' ';
				}
				$names[ $name ] = true;
				$cart->add_fee( $name, $f['amount'], $taxable, $class );
			}
		}
		self::$fees = $found;
	}

	/**
	 * Add or remove free products for "buy x get y" rules whose free product is one product or variation.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function auto_add( $cart ) {
		if ( self::$busy || ! self::storefront() || ! $cart instanceof WC_Cart || 'yes' !== Codiffy_DPD::setting( 'auto_add' ) ) {
			return;
		}
		self::$busy = true;
		$items      = self::cart_items( $cart );
		$ctx        = Codiffy_DPD::context( $items );
		$contents   = $cart->get_cart();
		$wanted     = array();
		foreach ( Codiffy_DPD::rules( 'pricing' ) as $rule ) {
			if ( empty( $rule['enabled'] ) || ! in_array( $rule['method'], array( 'bxgy', 'bxgy_r' ), true ) || 'product' !== $rule['get']['kind'] || 1 !== count( $rule['get']['ids'] ) ) {
				continue;
			}
			$free = (int) $rule['get']['ids'][0];
			$buy  = 0;
			$have = 0;
			foreach ( $items as $item ) {
				$auto = ! empty( $contents[ $item['key'] ]['codiffy_dpd_auto'] );
				if ( ! $auto && Codiffy_DPD_Conditions::item_matches( $rule, $item ) && ! Codiffy_DPD_Conditions::in_selector( $item, 'product', array( $free ) ) ) {
					$buy += $item['qty'];
				}
				if ( ! $auto && in_array( $free, array( (int) $item['product_id'], (int) $item['variation_id'] ), true ) ) {
					$have += $item['qty'];
				}
			}
			$deals = Codiffy_DPD_Conditions::gates_match( $rule, $ctx ) ? (int) floor( $buy / max( 1, $rule['buy_qty'] ) ) : 0;
			$deals = 'bxgy_r' === $rule['method'] ? $deals : min( 1, $deals );
			$wanted[ $rule['id'] ] = array( $free, max( 0, $deals * $rule['get_qty'] - $have ) );
		}

		foreach ( $contents as $key => $line ) {
			if ( empty( $line['codiffy_dpd_auto'] ) ) {
				continue;
			}
			$rule_id = $line['codiffy_dpd_auto'];
			$need    = isset( $wanted[ $rule_id ] ) ? $wanted[ $rule_id ][1] : 0;
			if ( (int) $line['quantity'] !== $need ) {
				$cart->set_quantity( $key, $need, false );
			}
			unset( $wanted[ $rule_id ] );
		}
		foreach ( $wanted as $rule_id => $want ) {
			list( $free, $need ) = $want;
			$product             = wc_get_product( $free );
			if ( $need > 0 && $product && $product->is_purchasable() && $product->is_in_stock() ) {
				$parent     = $product->get_parent_id();
				$attributes = $parent ? $product->get_variation_attributes() : array();
				$cart->add_to_cart( $parent ? $parent : $free, $need, $parent ? $free : 0, $attributes, array( 'codiffy_dpd_auto' => (string) $rule_id ) );
			}
		}
		self::$busy = false;
	}

	/**
	 * Show the descriptions of the rules that changed a cart item's price.
	 *
	 * @param array $data      Item data.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public static function item_data( $data, $cart_item ) {
		if ( 'yes' !== Codiffy_DPD::setting( 'item_descriptions' ) || ! self::$result || empty( $cart_item['key'] ) || empty( self::$result['lines'][ $cart_item['key'] ] ) ) {
			return $data;
		}
		$rules = array();
		foreach ( Codiffy_DPD::rules( 'pricing' ) as $rule ) {
			$rules[ $rule['id'] ] = $rule;
		}
		foreach ( self::$result['lines'][ $cart_item['key'] ]['rules'] as $id ) {
			if ( isset( $rules[ $id ] ) && '' !== $rules[ $id ]['description'] ) {
				$data[] = array(
					'key'   => __( 'Offer', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
					'value' => $rules[ $id ]['description'],
				);
			}
		}
		return $data;
	}

	/**
	 * Show the price before the discount crossed out in the classic cart.
	 *
	 * @param string $html      Price HTML.
	 * @param array  $cart_item Cart item.
	 * @param string $key       Cart item key.
	 * @return string
	 */
	public static function item_price( $html, $cart_item, $key ) {
		if ( 'yes' !== Codiffy_DPD::setting( 'show_regular' ) || ! self::$result || empty( self::$result['lines'][ $key ]['rules'] ) ) {
			return $html;
		}
		$line    = self::$result['lines'][ $key ];
		$product = $cart_item['data'];
		if ( $line['price'] >= $line['base'] - 0.0000001 ) {
			return $html;
		}
		return wc_format_sale_price( wc_get_price_to_display( $product, array( 'price' => $line['base'] ) ), wc_get_price_to_display( $product, array( 'price' => $line['price'] ) ) );
	}

	/**
	 * Is a product restricted from purchase right now?
	 *
	 * @param WC_Product $product Product.
	 * @return string|null The rule description (may be '') when restricted.
	 */
	public static function restriction( WC_Product $product ) {
		$rules = array_filter(
			Codiffy_DPD::rules( 'pricing' ),
			function ( $rule ) {
				return ! empty( $rule['enabled'] ) && 'restrict' === $rule['method'];
			}
		);
		if ( ! $rules ) {
			return null;
		}
		$items = WC()->cart ? self::cart_items( WC()->cart ) : array();
		$ctx   = Codiffy_DPD::context( $items );
		$item  = Codiffy_DPD::item( $product, 1, 'check' );
		foreach ( $rules as $rule ) {
			if ( Codiffy_DPD_Conditions::gates_match( $rule, $ctx ) && Codiffy_DPD_Conditions::item_matches( $rule, $item ) ) {
				return $rule['description'];
			}
		}
		return null;
	}

	/**
	 * Refuse adding restricted products to the cart.
	 *
	 * @param bool $passed       Passed.
	 * @param int  $product_id   Product ID.
	 * @param int  $quantity     Quantity.
	 * @param int  $variation_id Variation ID.
	 * @return bool
	 */
	public static function validate_add( $passed, $product_id, $quantity, $variation_id = 0 ) {
		$product = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( ! $passed || ! $product ) {
			return $passed;
		}
		$reason = self::restriction( $product );
		if ( null !== $reason ) {
			wc_add_notice( self::restricted_message( $product, $reason ), 'error' );
			return false;
		}
		return $passed;
	}

	/**
	 * Block checkout while the cart holds restricted products.
	 */
	public static function check_restricted() {
		if ( ! self::$result || empty( self::$result['restricted'] ) || ! WC()->cart ) {
			return;
		}
		$contents = WC()->cart->get_cart();
		foreach ( self::$result['restricted'] as $key => $reason ) {
			if ( isset( $contents[ $key ] ) ) {
				wc_add_notice( self::restricted_message( $contents[ $key ]['data'], $reason ), 'error' );
			}
		}
	}

	/**
	 * Message for a restricted product.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $reason  Rule description.
	 * @return string
	 */
	private static function restricted_message( $product, $reason ) {
		/* translators: %s: product name. */
		$message = sprintf( __( '%s cannot be purchased right now.', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), $product->get_name() );
		return '' !== $reason ? $message . ' ' . $reason : $message;
	}

	/**
	 * Tell the customer when a rule with a notification message starts to apply.
	 */
	public static function notify() {
		if ( ! self::storefront() || 'yes' !== Codiffy_DPD::setting( 'notifications' ) || ! WC()->session ) {
			return;
		}
		$messages = array();
		if ( self::$result ) {
			foreach ( Codiffy_DPD::rules( 'pricing' ) as $rule ) {
				if ( '' !== $rule['notify'] && in_array( $rule['id'], self::$result['applied'], true ) ) {
					$messages[ 'p' . $rule['id'] ] = str_replace( array( '{title}', '{amount}' ), array( $rule['title'], '' ), $rule['notify'] );
				}
			}
		}
		foreach ( self::$virtual as $code => $virtual ) {
			foreach ( $virtual['rules'] as $rule ) {
				if ( '' !== $rule['notify'] && WC()->cart ) {
					$amount                        = wp_strip_all_tags( wc_price( WC()->cart->get_coupon_discount_amount( $code, WC()->cart->display_cart_ex_tax ) ) );
					$messages[ 'd' . $rule['id'] ] = str_replace( array( '{title}', '{amount}' ), array( $rule['title'], $amount ), $rule['notify'] );
				}
			}
		}
		foreach ( self::$fees as $fee ) {
			if ( '' !== $fee['rule']['notify'] ) {
				$messages[ 'f' . $fee['rule']['id'] ] = str_replace( array( '{title}', '{amount}' ), array( $fee['rule']['title'], wp_strip_all_tags( wc_price( $fee['amount'] ) ) ), $fee['rule']['notify'] );
			}
		}
		$shown = (array) WC()->session->get( 'codiffy_dpd_notified', array() );
		foreach ( $messages as $id => $message ) {
			if ( ! in_array( $id, $shown, true ) && ! wc_has_notice( $message, 'success' ) ) {
				wc_add_notice( esc_html( $message ), 'success' );
			}
		}
		WC()->session->set( 'codiffy_dpd_notified', array_keys( $messages ) );
	}

	/**
	 * How much the customer saves with the rules (and optionally the cart discounts).
	 *
	 * @return float
	 */
	public static function savings() {
		if ( ! self::$result || ! WC()->cart ) {
			return 0.0;
		}
		$tax      = 'yes' === Codiffy_DPD::setting( 'saved_tax' );
		$contents = WC()->cart->get_cart();
		$total    = 0.0;
		foreach ( self::$result['lines'] as $key => $line ) {
			$diff = $line['base'] - $line['price'];
			if ( $diff > 0 && isset( $contents[ $key ] ) ) {
				$qty    = (int) $contents[ $key ]['quantity'];
				$total += $tax ? wc_get_price_including_tax(
					$contents[ $key ]['data'],
					array(
						'price' => $diff,
						'qty'   => $qty,
					)
				) : $diff * $qty;
			}
		}
		if ( 'yes' === Codiffy_DPD::setting( 'saved_discounts' ) ) {
			foreach ( array_keys( self::$virtual ) as $code ) {
				$total += WC()->cart->get_coupon_discount_amount( $code, ! $tax );
			}
		}
		return round( $total, wc_get_price_decimals() );
	}

	/**
	 * "You saved" HTML, or '' below the threshold.
	 *
	 * @return string
	 */
	public static function saved_html() {
		if ( 'yes' !== Codiffy_DPD::setting( 'saved' ) ) {
			return '';
		}
		$saved = self::savings();
		return $saved > 0 && $saved >= (float) Codiffy_DPD::setting( 'saved_threshold' ) ? wc_price( $saved ) : '';
	}

	/**
	 * "You saved" row in the classic cart and checkout totals.
	 */
	public static function saved_row() {
		$html = self::saved_html();
		if ( '' === $html ) {
			return;
		}
		$label = Codiffy_DPD::setting( 'saved_label' );
		echo '<tr class="codiffy-dpd-saved"><th>' . esc_html( $label ) . '</th><td data-title="' . esc_attr( $label ) . '">' . wp_kses_post( $html ) . '</td></tr>';
	}

	/**
	 * Expose "You saved" to the block cart and checkout through the Store API.
	 */
	public static function store_api() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
				'namespace'       => 'codiffy-dpd',
				'data_callback'   => function () {
					return array(
						'saved' => wp_strip_all_tags( html_entity_decode( self::saved_html(), ENT_QUOTES, 'UTF-8' ) ),
						'label' => (string) Codiffy_DPD::setting( 'saved_label' ),
					);
				},
				'schema_callback' => function () {
					return array(
						'saved' => array(
							'description' => 'Amount saved',
							'type'        => 'string',
							'readonly'    => true,
						),
						'label' => array(
							'description' => 'Label',
							'type'        => 'string',
							'readonly'    => true,
						),
					);
				},
				'schema_type'     => ARRAY_A,
			)
		);
	}
}
