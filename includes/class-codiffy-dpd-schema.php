<?php
/**
 * Rule schema: the pricing methods, condition types and settings, and the sanitisers for them.
 *
 * @package Codiffy_Dynamic_Pricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Definitions and sanitising.
 */
class Codiffy_DPD_Schema {

	const MAX_RULES  = 200;
	const MAX_PARTS  = 30;
	const MAX_VALUES = 500;

	/**
	 * Product pricing methods.
	 *
	 * @return array
	 */
	public static function methods() {
		return array(
			'simple'      => __( 'Simple adjustment', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'bulk'        => __( 'Bulk pricing', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'tiered'      => __( 'Tiered pricing', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'group'       => __( 'Group of products', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'group_r'     => __( 'Group of products - Repeating', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'bxgy'        => __( 'Buy x get y', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'bxgy_r'      => __( 'Buy x get y - Repeating', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'bxgx'        => __( 'Buy x get x', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'bxgx_r'      => __( 'Buy x get x - Repeating', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'exclusion'   => __( 'Exclude matched items from other rules', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'restrict'    => __( 'Restrict purchase', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
		);
	}

	/**
	 * Adjustment types per context.
	 *
	 * @param string $context simple, range, bxgy or group.
	 * @return array
	 */
	public static function adjustments( $context ) {
		$discounts = array(
			'percent' => __( 'Percentage discount', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'amount'  => __( 'Price discount', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'fixed'   => __( 'Fixed price', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
		);
		if ( 'simple' === $context ) {
			return $discounts + array(
				'fee_percent' => __( 'Percentage fee (increase price)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				'fee_amount'  => __( 'Price fee (increase price)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			);
		}
		if ( 'group' === $context ) {
			return array(
				'group_price'    => __( 'Fixed price per group', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				'group_discount' => __( 'Discount per group', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				'percent'        => __( 'Percentage discount', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
				'amount'         => __( 'Price discount per product', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			);
		}
		return $discounts;
	}

	/**
	 * How quantities are counted for bulk and tiered pricing.
	 *
	 * @return array
	 */
	public static function quantity_bases() {
		return array(
			'product'   => __( 'Each product (variations added together)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'variation' => __( 'Each variation', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'line'      => __( 'Each cart line item', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'all'       => __( 'All matched products together', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
		);
	}

	/**
	 * Selection method for a list of rules.
	 *
	 * @return array
	 */
	public static function selections() {
		return array(
			'all'      => __( 'Apply all matched rules', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'first'    => __( 'Apply first matched rule', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'biggest'  => __( 'Apply the biggest discount', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'smallest' => __( 'Apply the smallest discount', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
		);
	}

	/**
	 * Per-rule exclusivity.
	 *
	 * @return array
	 */
	public static function exclusivity() {
		return array(
			'with'      => __( 'Apply with other rules', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'if_none'   => __( 'Apply only if no other rule applies', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'exclusive' => __( 'Apply this rule and ignore all others', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
		);
	}

	/**
	 * Targets for cart and purchase history conditions.
	 *
	 * @return array
	 */
	public static function targets() {
		return array(
			'product'        => __( 'Products / variations', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'category'       => __( 'Categories', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'tag'            => __( 'Tags', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'attribute'      => __( 'Attributes', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'shipping_class' => __( 'Shipping classes', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
		);
	}

	/**
	 * Condition types: key => array( group, label, kind, scope ).
	 * Scope "item" decides which cart items a pricing rule changes; "gate" decides whether a rule applies at all.
	 *
	 * @return array
	 */
	public static function conditions() {
		$p  = __( 'Product', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
		$c  = __( 'Cart', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
		$ci = __( 'Products in cart', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
		$u  = __( 'Customer', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
		$v  = __( 'Customer value', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
		$h  = __( 'Purchase history', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
		$k  = __( 'Checkout', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
		$d  = __( 'Date and time', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
		$o  = __( 'Other', 'codiffy-pricing-rules-and-promotions-for-woocommerce' );
		return array(
			'product'          => array( $p, __( 'Product or variation', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'products', 'item' ),
			'category'         => array( $p, __( 'Product category', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'terms', 'item' ),
			'tag'              => array( $p, __( 'Product tag', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'terms', 'item' ),
			'attribute'        => array( $p, __( 'Product attribute', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'terms', 'item' ),
			'taxonomy'         => array( $p, __( 'Custom taxonomy', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'terms', 'item' ),
			'shipping_class'   => array( $p, __( 'Product shipping class', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'terms', 'item' ),
			'regular_price'    => array( $p, __( 'Product regular price', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'range', 'item' ),
			'on_sale'          => array( $p, __( 'Product is on sale', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'bool', 'item' ),
			'stock_qty'        => array( $p, __( 'Product stock quantity', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'range', 'item' ),
			'product_meta'     => array( $p, __( 'Product metadata', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'meta', 'item' ),
			'cart_subtotal'    => array( $c, __( 'Cart subtotal', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'range', 'gate' ),
			'cart_quantity'    => array( $c, __( 'Cart total quantity', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'range', 'gate' ),
			'cart_lines'       => array( $c, __( 'Cart item count (lines)', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'range', 'gate' ),
			'cart_weight'      => array( $c, __( 'Cart total weight', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'range', 'gate' ),
			'coupons'          => array( $c, __( 'Coupons applied', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'coupons', 'gate' ),
			'cart_has'         => array( $ci, __( 'Cart contains', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'target', 'gate' ),
			'cart_qty'         => array( $ci, __( 'Quantity in cart of', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'target_range', 'gate' ),
			'cart_value'       => array( $ci, __( 'Value in cart of', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'target_range', 'gate' ),
			'logged_in'        => array( $u, __( 'Is logged in', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'bool', 'gate' ),
			'customer'         => array( $u, __( 'Customer', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'users', 'gate' ),
			'role'             => array( $u, __( 'User role', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'list', 'gate' ),
			'capability'       => array( $u, __( 'User capability', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'text_list', 'gate' ),
			'user_meta'        => array( $u, __( 'User metadata', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'meta', 'gate' ),
			'total_spent'      => array( $v, __( 'Total spent', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'range', 'gate' ),
			'order_count'      => array( $v, __( 'Order count', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'range', 'gate' ),
			'avg_order'        => array( $v, __( 'Average order value', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'range', 'gate' ),
			'last_order_value' => array( $v, __( 'Last order value', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'range', 'gate' ),
			'last_order_days'  => array( $v, __( 'Days since last order', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'range', 'gate' ),
			'review_count'     => array( $v, __( 'Review count', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'range', 'gate' ),
			'history'          => array( $h, __( 'Has bought', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'target', 'gate' ),
			'history_qty'      => array( $h, __( 'Quantity bought of', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'target_range', 'gate' ),
			'history_value'    => array( $h, __( 'Amount spent on', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'target_range', 'gate' ),
			'payment_method'   => array( $k, __( 'Payment method', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'list', 'gate' ),
			'shipping_method'  => array( $k, __( 'Shipping method', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'list', 'gate' ),
			'country'          => array( $k, __( 'Shipping country', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'list', 'gate' ),
			'state'            => array( $k, __( 'Shipping state', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'list', 'gate' ),
			'postcode'         => array( $k, __( 'Shipping postcode', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'text_list', 'gate' ),
			'zone'             => array( $k, __( 'Shipping zone', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'list', 'gate' ),
			'date'             => array( $d, __( 'Date and time range', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'datetime', 'gate' ),
			'time'             => array( $d, __( 'Time of day', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'time', 'gate' ),
			'weekdays'         => array( $d, __( 'Days of week', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'days', 'gate' ),
			'monthdays'        => array( $d, __( 'Days of month', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'days', 'gate' ),
			'months'           => array( $d, __( 'Months', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'days', 'gate' ),
			'pricing_applied'  => array( $o, __( 'Any pricing rule applied', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ), 'bool', 'gate' ),
		);
	}

	/**
	 * Condition types allowed in a section.
	 *
	 * @param string $section pricing, discount or fee.
	 * @return array
	 */
	public static function conditions_for( $section ) {
		$all = self::conditions();
		if ( 'pricing' === $section ) {
			unset( $all['pricing_applied'] );
		} else {
			foreach ( $all as $key => $def ) {
				if ( 'item' === $def[3] ) {
					unset( $all[ $key ] );
				}
			}
		}
		return $all;
	}

	/**
	 * Range of allowed numbers for the "days" kind.
	 *
	 * @param string $type Condition type.
	 * @return array
	 */
	public static function day_range( $type ) {
		if ( 'weekdays' === $type ) {
			return range( 1, 7 );
		}
		return 'months' === $type ? range( 1, 12 ) : range( 1, 31 );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'pricing_selection'   => 'all',
			'discount_selection'  => 'all',
			'fee_selection'       => 'all',
			'conditions_tax'      => 'no',
			'display_prices'      => 'no',
			'sale_base'           => 'sale',
			'auto_add'            => 'no',
			'show_regular'        => 'yes',
			'discount_combine'    => 'no',
			'discount_individual' => 'no',
			'discount_coupons'    => 'yes',
			'fee_combine'         => 'no',
			'fee_tax_class'       => 'none',
			'taxonomies'          => array(),
			'your_price'          => 'no',
			'your_price_label'    => __( 'Your price:', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'banners'             => 'no',
			'countdown'           => 'no',
			'countdown_label'     => __( 'Offer ends in', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'countdown_hours'     => '48',
			'table'               => 'no',
			'table_title'         => __( 'Volume pricing', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'table_position'      => 'before_cart',
			'table_layout'        => 'vertical',
			'table_display'       => 'inline',
			'item_descriptions'   => 'yes',
			'notifications'       => 'yes',
			'saved'               => 'no',
			'saved_label'         => __( 'You saved', 'codiffy-pricing-rules-and-promotions-for-woocommerce' ),
			'saved_discounts'     => 'yes',
			'saved_tax'           => 'no',
			'saved_threshold'     => '0',
			'delete_data'         => 'no',
		);
	}

	/**
	 * Allowed values of select settings.
	 *
	 * @return array
	 */
	public static function setting_choices() {
		return array(
			'pricing_selection'  => array_keys( self::selections() ),
			'discount_selection' => array_keys( self::selections() ),
			'fee_selection'      => array_keys( self::selections() ),
			'display_prices'     => array( 'no', 'simple', 'all' ),
			'sale_base'          => array( 'sale', 'regular', 'skip' ),
			'table_position'     => array( 'before_cart', 'after_cart' ),
			'table_layout'       => array( 'vertical', 'horizontal' ),
			'table_display'      => array( 'inline', 'modal' ),
		);
	}

	/**
	 * Sanitise the settings array.
	 *
	 * @param mixed $raw Raw settings.
	 * @return array
	 */
	public static function sanitize_settings( $raw ) {
		$raw      = is_array( $raw ) ? $raw : array();
		$defaults = self::default_settings();
		$choices  = self::setting_choices();
		$clean    = array();
		foreach ( $defaults as $key => $default ) {
			$value = isset( $raw[ $key ] ) ? $raw[ $key ] : null;
			if ( isset( $choices[ $key ] ) ) {
				$clean[ $key ] = is_string( $value ) && in_array( $value, $choices[ $key ], true ) ? $value : $default;
			} elseif ( 'taxonomies' === $key ) {
				$clean[ $key ] = array_values( array_filter( array_map( 'sanitize_key', is_array( $value ) ? $value : array() ), 'taxonomy_exists' ) );
			} elseif ( 'fee_tax_class' === $key ) {
				$classes       = array_merge( array( 'none', 'standard' ), class_exists( 'WC_Tax' ) ? WC_Tax::get_tax_class_slugs() : array() );
				$clean[ $key ] = is_string( $value ) && in_array( $value, $classes, true ) ? $value : 'none';
			} elseif ( in_array( $key, array( 'countdown_hours', 'saved_threshold' ), true ) ) {
				$number        = self::decimal( $value );
				$clean[ $key ] = '' === $number || (float) $number < 0 ? $default : $number;
			} elseif ( 'yes' === $default || 'no' === $default ) {
				if ( null === $value ) {
					$clean[ $key ] = isset( $raw['__form'] ) ? 'no' : $default; // An unticked checkbox is not posted.
				} else {
					$clean[ $key ] = 'yes' === $value || '1' === $value ? 'yes' : 'no';
				}
			} else {
				$clean[ $key ] = null === $value ? $default : sanitize_text_field( (string) $value );
			}
		}
		return $clean;
	}

	/**
	 * Sanitise a list of rules for a section.
	 *
	 * @param mixed  $raw     Raw rules.
	 * @param string $section pricing, discount or fee.
	 * @return array
	 */
	public static function sanitize_rules( $raw, $section ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		unset( $raw['__js'] );
		$rules = array();
		$ids   = array();
		foreach ( array_slice( array_values( $raw ), 0, self::MAX_RULES ) as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$rule = self::sanitize_rule( $r, $section );
			while ( isset( $ids[ $rule['id'] ] ) ) {
				$rule['id'] = self::new_id();
			}
			$ids[ $rule['id'] ] = true;
			$rules[]            = $rule;
		}
		return $rules;
	}

	/**
	 * A random rule ID.
	 *
	 * @return string
	 */
	public static function new_id() {
		return strtolower( wp_generate_password( 8, false, false ) );
	}

	/**
	 * Sanitise one rule.
	 *
	 * @param array  $r       Raw rule.
	 * @param string $section Section.
	 * @return array
	 */
	private static function sanitize_rule( array $r, $section ) {
		$id   = isset( $r['id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $r['id'] ) ) : '';
		$excl = isset( $r['exclusivity'] ) ? (string) $r['exclusivity'] : 'with';
		$rule = array(
			'id'          => '' !== $id ? substr( $id, 0, 16 ) : self::new_id(),
			'enabled'     => ! empty( $r['enabled'] ),
			'note'        => isset( $r['note'] ) ? sanitize_text_field( (string) $r['note'] ) : '',
			'title'       => isset( $r['title'] ) ? sanitize_text_field( (string) $r['title'] ) : '',
			'description' => isset( $r['description'] ) ? sanitize_text_field( (string) $r['description'] ) : '',
			'notify'      => isset( $r['notify'] ) ? sanitize_text_field( (string) $r['notify'] ) : '',
			'exclusivity' => array_key_exists( $excl, self::exclusivity() ) ? $excl : 'with',
			'limit'       => self::positive( isset( $r['limit'] ) ? $r['limit'] : '' ),
			'conditions'  => array(),
		);
		$allowed = self::conditions_for( $section );
		$conds   = isset( $r['conditions'] ) && is_array( $r['conditions'] ) ? array_slice( array_values( $r['conditions'] ), 0, self::MAX_PARTS ) : array();
		foreach ( $conds as $c ) {
			$clean = is_array( $c ) ? self::sanitize_condition( $c, $allowed ) : null;
			if ( $clean ) {
				$rule['conditions'][] = $clean;
			}
		}

		if ( 'pricing' === $section ) {
			$method          = isset( $r['method'] ) ? (string) $r['method'] : 'simple';
			$rule['method']  = array_key_exists( $method, self::methods() ) ? $method : 'simple';
			$rule['adjust']  = self::sanitize_adjust( isset( $r['adjust'] ) ? $r['adjust'] : array(), in_array( $rule['method'], array( 'group', 'group_r' ), true ) ? 'group' : ( 'simple' === $rule['method'] ? 'simple' : 'range' ) );
			$basis           = isset( $r['qty_basis'] ) ? (string) $r['qty_basis'] : 'product';
			$rule['qty_basis'] = array_key_exists( $basis, self::quantity_bases() ) ? $basis : 'product';
			$rule['ranges']  = array();
			$ranges          = isset( $r['ranges'] ) && is_array( $r['ranges'] ) ? array_slice( array_values( $r['ranges'] ), 0, self::MAX_PARTS ) : array();
			foreach ( $ranges as $range ) {
				if ( ! is_array( $range ) ) {
					continue;
				}
				$from   = max( 1, absint( isset( $range['from'] ) ? $range['from'] : 1 ) );
				$to     = isset( $range['to'] ) && '' !== trim( (string) $range['to'] ) ? absint( $range['to'] ) : 0;
				$adjust = self::sanitize_adjust( $range, 'range' );
				if ( '' === $adjust['value'] || ( $to && $to < $from ) ) {
					continue;
				}
				$rule['ranges'][] = array(
					'from'  => $from,
					'to'    => $to,
					'type'  => $adjust['type'],
					'value' => $adjust['value'],
				);
			}
			usort(
				$rule['ranges'],
				function ( $a, $b ) {
					return $a['from'] - $b['from'];
				}
			);
			// An open-ended range ("6 or more") ends where the next range starts.
			foreach ( $rule['ranges'] as $i => $range ) {
				$next = isset( $rule['ranges'][ $i + 1 ] ) ? $rule['ranges'][ $i + 1 ]['from'] - 1 : 0;
				if ( $next >= $range['from'] && ( ! $range['to'] || $range['to'] > $next ) ) {
					$rule['ranges'][ $i ]['to'] = $next;
				}
			}
			$rule['buy_qty'] = max( 1, absint( isset( $r['buy_qty'] ) ? $r['buy_qty'] : 1 ) );
			$rule['get_qty'] = max( 1, absint( isset( $r['get_qty'] ) ? $r['get_qty'] : 1 ) );
			$rule['get']     = self::sanitize_selector( isset( $r['get'] ) ? $r['get'] : array() );
			$rule['group']   = array();
			$group           = isset( $r['group'] ) && is_array( $r['group'] ) ? array_slice( array_values( $r['group'] ), 0, self::MAX_PARTS ) : array();
			foreach ( $group as $g ) {
				$selector = is_array( $g ) ? self::sanitize_selector( $g ) : null;
				if ( $selector && $selector['ids'] ) {
					$selector['qty'] = max( 1, absint( isset( $g['qty'] ) ? $g['qty'] : 1 ) );
					$rule['group'][] = $selector;
				}
			}
		} else {
			$type          = isset( $r['type'] ) ? (string) $r['type'] : 'percent';
			$scope         = isset( $r['scope'] ) ? (string) $r['scope'] : 'cart';
			$rule['type']  = in_array( $type, array( 'percent', 'amount' ), true ) ? $type : 'percent';
			$rule['value'] = self::positive( isset( $r['value'] ) ? $r['value'] : '' );
			$rule['scope'] = in_array( $scope, array( 'cart', 'items' ), true ) ? $scope : 'cart';
			$rule['items'] = self::sanitize_selector( isset( $r['items'] ) ? $r['items'] : array() );
		}
		return $rule;
	}

	/**
	 * Sanitise an adjustment (type and value).
	 *
	 * @param mixed  $a       Raw adjustment.
	 * @param string $context simple, range or group.
	 * @return array
	 */
	private static function sanitize_adjust( $a, $context ) {
		$a     = is_array( $a ) ? $a : array();
		$types = self::adjustments( $context );
		$type  = isset( $a['type'] ) ? (string) $a['type'] : '';
		$type  = array_key_exists( $type, $types ) ? $type : key( $types );
		$value = self::positive( isset( $a['value'] ) ? $a['value'] : '' );
		if ( '' !== $value && 'percent' === $type && (float) $value > 100 ) {
			$value = '100';
		}
		return array(
			'type'  => $type,
			'value' => $value,
		);
	}

	/**
	 * Sanitise a product selector (kind and IDs).
	 *
	 * @param mixed $s Raw selector.
	 * @return array
	 */
	private static function sanitize_selector( $s ) {
		$s    = is_array( $s ) ? $s : array();
		$kind = isset( $s['kind'] ) ? (string) $s['kind'] : 'product';
		$kind = array_key_exists( $kind, self::targets() ) ? $kind : 'product';
		$ids  = self::ids( isset( $s[ 'product' === $kind ? 'products' : 'terms' ] ) ? $s[ 'product' === $kind ? 'products' : 'terms' ] : array(), 'shipping_class' === $kind );
		return array(
			'kind' => $kind,
			'ids'  => $ids,
		);
	}

	/**
	 * Sanitise one condition against the allowed types.
	 *
	 * @param array $c       Raw condition.
	 * @param array $allowed Allowed condition definitions.
	 * @return array|null
	 */
	private static function sanitize_condition( array $c, array $allowed ) {
		$type = isset( $c['type'] ) ? (string) $c['type'] : '';
		if ( ! isset( $allowed[ $type ] ) ) {
			return null;
		}
		$kind  = $allowed[ $type ][2];
		$clean = array( 'type' => $type );
		$op    = isset( $c['op'] ) ? (string) $c['op'] : '';

		switch ( $kind ) {
			case 'products':
			case 'terms':
			case 'users':
				$clean['op']     = 'not_in' === $op ? 'not_in' : 'in';
				$field           = 'products' === $kind ? 'products' : ( 'users' === $kind ? 'users' : 'terms' );
				$clean['values'] = self::ids( isset( $c[ $field ] ) ? $c[ $field ] : array(), 'shipping_class' === $type );
				return $clean['values'] ? $clean : null;
			case 'range':
				$clean['min'] = self::decimal( isset( $c['min'] ) ? $c['min'] : '' );
				$clean['max'] = self::decimal( isset( $c['max'] ) ? $c['max'] : '' );
				return '' === $clean['min'] && '' === $clean['max'] ? null : $clean;
			case 'bool':
				$clean['value'] = isset( $c['bool'] ) && 'no' === $c['bool'] ? 'no' : 'yes';
				return $clean;
			case 'meta':
				$compare          = isset( $c['compare'] ) ? (string) $c['compare'] : 'equals';
				$clean['key']     = isset( $c['key'] ) ? sanitize_text_field( (string) $c['key'] ) : '';
				$clean['compare'] = in_array( $compare, array( 'equals', 'not_equals', 'contains', 'exists', 'not_exists' ), true ) ? $compare : 'equals';
				$clean['text']    = isset( $c['text'] ) ? sanitize_text_field( (string) $c['text'] ) : '';
				return '' === $clean['key'] ? null : $clean;
			case 'list':
				$clean['op']     = 'not_in' === $op ? 'not_in' : 'in';
				$values          = isset( $c['list'] ) ? (array) $c['list'] : array();
				$clean['values'] = array_slice( array_values( array_unique( array_filter( array_map( array( __CLASS__, 'token' ), $values ), 'strlen' ) ) ), 0, self::MAX_VALUES );
				return $clean['values'] ? $clean : null;
			case 'text_list':
				$clean['op']     = 'not_in' === $op ? 'not_in' : 'in';
				$text            = isset( $c['text'] ) && is_scalar( $c['text'] ) ? (string) $c['text'] : '';
				$parts           = preg_split( '/[\r\n,]+/', $text );
				$clean['values'] = array_slice( array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $parts ), 'strlen' ) ) ), 0, self::MAX_VALUES );
				return $clean['values'] ? $clean : null;
			case 'coupons':
				$clean['op']     = in_array( $op, array( 'any', 'none', 'in', 'not_in' ), true ) ? $op : 'any';
				$text            = isset( $c['text'] ) && is_scalar( $c['text'] ) ? (string) $c['text'] : '';
				$clean['values'] = array_values( array_unique( array_filter( array_map( 'wc_format_coupon_code', preg_split( '/[\r\n,]+/', $text ) ), 'strlen' ) ) );
				return in_array( $clean['op'], array( 'in', 'not_in' ), true ) && ! $clean['values'] ? null : $clean;
			case 'target':
			case 'target_range':
				$selector        = self::sanitize_selector( $c );
				$clean['target'] = $selector['kind'];
				$clean['values'] = $selector['ids'];
				$clean['days']   = absint( isset( $c['days'] ) ? $c['days'] : 0 );
				if ( ! $clean['values'] ) {
					return null;
				}
				if ( 'target' === $kind ) {
					$clean['op'] = in_array( $op, array( 'any', 'all', 'none' ), true ) ? $op : 'any';
					return $clean;
				}
				$clean['min'] = self::decimal( isset( $c['min'] ) ? $c['min'] : '' );
				$clean['max'] = self::decimal( isset( $c['max'] ) ? $c['max'] : '' );
				return '' === $clean['min'] && '' === $clean['max'] ? null : $clean;
			case 'datetime':
				$clean['from'] = self::datetime( isset( $c['from'] ) ? $c['from'] : '' );
				$clean['to']   = self::datetime( isset( $c['to'] ) ? $c['to'] : '' );
				return '' === $clean['from'] && '' === $clean['to'] ? null : $clean;
			case 'time':
				$clean['from'] = self::time( isset( $c['from'] ) ? $c['from'] : '' );
				$clean['to']   = self::time( isset( $c['to'] ) ? $c['to'] : '' );
				return '' === $clean['from'] || '' === $clean['to'] ? null : $clean;
			case 'days':
				$values          = isset( $c['days_list'] ) ? array_map( 'absint', (array) $c['days_list'] ) : array();
				$clean['values'] = array_values( array_intersect( self::day_range( $type ), $values ) );
				return $clean['values'] ? $clean : null;
		}
		return null;
	}

	/**
	 * A list of positive integer IDs (0 allowed for "no shipping class").
	 *
	 * @param mixed $raw        Raw values.
	 * @param bool  $allow_zero Keep 0.
	 * @return array
	 */
	private static function ids( $raw, $allow_zero = false ) {
		$ids = array_map( 'absint', is_array( $raw ) ? $raw : array( $raw ) );
		if ( ! $allow_zero ) {
			$ids = array_filter( $ids );
		}
		return array_slice( array_values( array_unique( $ids ) ), 0, self::MAX_VALUES );
	}

	/**
	 * A short identifier (role, gateway ID, method ID, country, "US:CA", zone ID).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function token( $value ) {
		return is_scalar( $value ) ? substr( preg_replace( '/[^A-Za-z0-9_:\-]/', '', (string) $value ), 0, 64 ) : '';
	}

	/**
	 * A decimal number as a string, or ''. Negative numbers allowed.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function decimal( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = trim( str_replace( ',', '.', (string) $value ) );
		return is_numeric( $value ) && is_finite( (float) $value ) ? (string) ( 0 + $value ) : '';
	}

	/**
	 * A non-negative decimal as a string, or ''.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function positive( $value ) {
		$number = self::decimal( $value );
		return '' === $number || (float) $number < 0 ? '' : $number;
	}

	/**
	 * "Y-m-d H:i" (from datetime-local input) or ''.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function datetime( $value ) {
		$value = is_scalar( $value ) ? str_replace( 'T', ' ', trim( (string) $value ) ) : '';
		$date  = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $value );
		return $date && $date->format( 'Y-m-d H:i' ) === $value ? $value : '';
	}

	/**
	 * "H:i" or ''.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function time( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : '';
	}
}
