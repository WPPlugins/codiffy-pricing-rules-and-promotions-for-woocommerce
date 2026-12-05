<?php
/**
 * Condition evaluation. Works on plain arrays (normalised items and a context), so it can be tested without a cart.
 *
 * @package Codiffy_Dynamic_Pricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Condition matching.
 */
class Codiffy_DPD_Conditions {

	/**
	 * Do all item-scope conditions of a rule match an item?
	 *
	 * @param array $rule Rule.
	 * @param array $item Normalised item.
	 * @return bool
	 */
	public static function item_matches( array $rule, array $item ) {
		$defs = Codiffy_DPD_Schema::conditions();
		foreach ( $rule['conditions'] as $c ) {
			if ( isset( $defs[ $c['type'] ] ) && 'item' === $defs[ $c['type'] ][3] && ! self::item_condition( $c, $item ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Do all gate conditions of a rule match?
	 *
	 * @param array               $rule Rule.
	 * @param Codiffy_DPD_Context $ctx  Context.
	 * @return bool
	 */
	public static function gates_match( array $rule, Codiffy_DPD_Context $ctx ) {
		$defs = Codiffy_DPD_Schema::conditions();
		foreach ( $rule['conditions'] as $c ) {
			if ( isset( $defs[ $c['type'] ] ) && 'gate' === $defs[ $c['type'] ][3] && ! self::gate_condition( $c, $ctx ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Is an item in a selector (product IDs or term IDs of a kind)?
	 *
	 * @param array  $item Item.
	 * @param string $kind product, category, tag, attribute, shipping_class or taxonomy.
	 * @param array  $ids  IDs.
	 * @return bool
	 */
	public static function in_selector( array $item, $kind, array $ids ) {
		switch ( $kind ) {
			case 'product':
				$have = array( (int) $item['product_id'], (int) $item['variation_id'], (int) $item['parent_id'] );
				break;
			case 'category':
				$have = $item['categories'];
				break;
			case 'tag':
				$have = $item['tags'];
				break;
			case 'attribute':
				$have = $item['attributes'];
				break;
			case 'taxonomy':
				$have = isset( $item['taxonomies'] ) ? $item['taxonomies'] : array();
				break;
			default:
				$have = array( (int) $item['shipping_class'] );
		}
		return (bool) array_intersect( array_map( 'intval', $have ), array_map( 'intval', $ids ) );
	}

	/**
	 * Is a number inside a min/max range (either end may be '')?
	 *
	 * @param float $value Value.
	 * @param array $c     Condition with min and max.
	 * @return bool
	 */
	public static function in_range( $value, array $c ) {
		$value = round( (float) $value, 6 );
		if ( '' !== $c['min'] && $value < round( (float) $c['min'], 6 ) ) {
			return false;
		}
		return '' === $c['max'] || $value <= round( (float) $c['max'], 6 );
	}

	/**
	 * Evaluate an item-scope condition.
	 *
	 * @param array $c    Condition.
	 * @param array $item Item.
	 * @return bool
	 */
	private static function item_condition( array $c, array $item ) {
		switch ( $c['type'] ) {
			case 'product':
			case 'category':
			case 'tag':
			case 'attribute':
			case 'taxonomy':
			case 'shipping_class':
				$hit = self::in_selector( $item, $c['type'], $c['values'] );
				return 'in' === $c['op'] ? $hit : ! $hit;
			case 'regular_price':
				return self::in_range( $item['regular_price'], $c );
			case 'stock_qty':
				return null !== $item['stock'] && self::in_range( $item['stock'], $c );
			case 'on_sale':
				return ( 'yes' === $c['value'] ) === (bool) $item['on_sale'];
			case 'product_meta':
				$meta = $item['meta'];
				return self::meta_compare( is_callable( $meta ) ? call_user_func( $meta, $c['key'] ) : ( isset( $meta[ $c['key'] ] ) ? $meta[ $c['key'] ] : null ), $c );
		}
		return false;
	}

	/**
	 * Compare a meta value.
	 *
	 * @param mixed $value Stored value (null when missing).
	 * @param array $c     Condition.
	 * @return bool
	 */
	private static function meta_compare( $value, array $c ) {
		$exists = null !== $value && '' !== $value && array() !== $value;
		$value  = is_scalar( $value ) ? (string) $value : '';
		switch ( $c['compare'] ) {
			case 'exists':
				return $exists;
			case 'not_exists':
				return ! $exists;
			case 'not_equals':
				return $value !== $c['text'];
			case 'contains':
				return '' !== $c['text'] && false !== stripos( $value, $c['text'] );
		}
		return $value === $c['text'];
	}

	/**
	 * Evaluate a gate condition.
	 *
	 * @param array               $c   Condition.
	 * @param Codiffy_DPD_Context $ctx Context.
	 * @return bool
	 */
	private static function gate_condition( array $c, Codiffy_DPD_Context $ctx ) {
		$type = $c['type'];
		switch ( $type ) {
			case 'cart_subtotal':
			case 'cart_quantity':
			case 'cart_lines':
			case 'cart_weight':
			case 'total_spent':
			case 'order_count':
			case 'last_order_value':
			case 'review_count':
				return self::in_range( $ctx->get( $type, 0 ), $c );
			case 'avg_order':
				$count = (int) $ctx->get( 'order_count', 0 );
				return self::in_range( $count ? (float) $ctx->get( 'total_spent', 0 ) / $count : 0, $c );
			case 'last_order_days':
				$last = (int) $ctx->get( 'last_order_time', 0 );
				return $last > 0 && self::in_range( floor( ( $ctx->now->getTimestamp() - $last ) / DAY_IN_SECONDS ), $c );
			case 'coupons':
				$applied = (array) $ctx->get( 'coupons', array() );
				if ( 'any' === $c['op'] ) {
					return (bool) $applied;
				}
				if ( 'none' === $c['op'] ) {
					return ! $applied;
				}
				$hit = (bool) array_intersect( $applied, $c['values'] );
				return 'in' === $c['op'] ? $hit : ! $hit;
			case 'cart_has':
			case 'cart_qty':
			case 'cart_value':
				return self::items_condition( $c, (array) $ctx->get( 'cart_items', array() ), $ctx );
			case 'history':
			case 'history_qty':
			case 'history_value':
				return self::items_condition( $c, (array) $ctx->get( 'history', array() ), $ctx );
			case 'logged_in':
			case 'pricing_applied':
				return ( 'yes' === $c['value'] ) === (bool) $ctx->get( $type, false );
			case 'customer':
				$hit = in_array( (int) $ctx->get( 'user_id', 0 ), $c['values'], true );
				return 'in' === $c['op'] ? $hit : ! $hit;
			case 'role':
				$hit = (bool) array_intersect( (array) $ctx->get( 'roles', array() ), $c['values'] );
				return 'in' === $c['op'] ? $hit : ! $hit;
			case 'capability':
				$can = $ctx->get( 'user_can' );
				$hit = false;
				foreach ( $c['values'] as $cap ) {
					$hit = $hit || ( is_callable( $can ) && call_user_func( $can, $cap ) );
				}
				return 'in' === $c['op'] ? $hit : ! $hit;
			case 'user_meta':
				$meta = $ctx->get( 'user_meta' );
				return self::meta_compare( is_callable( $meta ) ? call_user_func( $meta, $c['key'] ) : null, $c );
			case 'payment_method':
			case 'country':
			case 'state':
			case 'zone':
				$map  = array(
					'payment_method' => 'payment_method',
					'country'        => 'country',
					'state'          => 'state',
					'zone'           => 'zone_id',
				);
				$have = (string) $ctx->get( $map[ $type ], '' );
				$hit  = '' !== $have && in_array( $have, $c['values'], true );
				return 'in' === $c['op'] ? $hit : ! $hit;
			case 'shipping_method':
				$hit = (bool) array_intersect( (array) $ctx->get( 'shipping_methods', array() ), $c['values'] );
				return 'in' === $c['op'] ? $hit : ! $hit;
			case 'postcode':
				$hit = self::postcode_matches( (string) $ctx->get( 'postcode', '' ), $c['values'] );
				return 'in' === $c['op'] ? $hit : ! $hit;
			case 'date':
				$now = $ctx->now->format( 'Y-m-d H:i' );
				return ( '' === $c['from'] || $now >= $c['from'] ) && ( '' === $c['to'] || $now <= $c['to'] );
			case 'time':
				$now = $ctx->now->format( 'H:i' );
				return $c['from'] <= $c['to'] ? ( $now >= $c['from'] && $now < $c['to'] ) : ( $now >= $c['from'] || $now < $c['to'] );
			case 'weekdays':
				return in_array( (int) $ctx->now->format( 'N' ), $c['values'], true );
			case 'monthdays':
				return in_array( (int) $ctx->now->format( 'j' ), $c['values'], true );
			case 'months':
				return in_array( (int) $ctx->now->format( 'n' ), $c['values'], true );
		}
		return false;
	}

	/**
	 * Cart and purchase history conditions: contains (any/all/none), quantity of, value of.
	 *
	 * @param array               $c     Condition.
	 * @param array               $items Items (cart lines or past order lines with qty, value and time).
	 * @param Codiffy_DPD_Context $ctx   Context.
	 * @return bool
	 */
	private static function items_condition( array $c, array $items, Codiffy_DPD_Context $ctx ) {
		$since   = ! empty( $c['days'] ) ? $ctx->now->getTimestamp() - (int) $c['days'] * DAY_IN_SECONDS : 0;
		$matched = 0;
		$total   = 0;
		$qty     = 0.0;
		$value   = 0.0;
		foreach ( $items as $item ) {
			if ( $since && isset( $item['time'] ) && $item['time'] < $since ) {
				continue;
			}
			++$total;
			if ( self::in_selector( $item, $c['target'], $c['values'] ) ) {
				++$matched;
				$qty   += (float) $item['qty'];
				$value += (float) $item['value'];
			}
		}
		if ( in_array( $c['type'], array( 'cart_has', 'history' ), true ) ) {
			if ( 'all' === $c['op'] ) {
				return $total > 0 && $matched === $total;
			}
			return 'none' === $c['op'] ? 0 === $matched : $matched > 0;
		}
		return self::in_range( in_array( $c['type'], array( 'cart_qty', 'history_qty' ), true ) ? $qty : $value, $c );
	}

	/**
	 * Match a postcode against patterns: exact, with * wildcards, or numeric ranges like 1000...2000.
	 *
	 * @param string $postcode Postcode.
	 * @param array  $patterns Patterns.
	 * @return bool
	 */
	public static function postcode_matches( $postcode, array $patterns ) {
		$postcode = strtoupper( str_replace( ' ', '', $postcode ) );
		if ( '' === $postcode ) {
			return false;
		}
		foreach ( $patterns as $pattern ) {
			$pattern = strtoupper( str_replace( ' ', '', $pattern ) );
			if ( false !== strpos( $pattern, '...' ) ) {
				list( $from, $to ) = explode( '...', $pattern, 2 );
				if ( is_numeric( $postcode ) && is_numeric( $from ) && is_numeric( $to ) && $postcode >= $from && $postcode <= $to ) {
					return true;
				}
				continue;
			}
			$regex = '/^' . str_replace( '\*', '.*', preg_quote( $pattern, '/' ) ) . '$/';
			if ( preg_match( $regex, $postcode ) ) {
				return true;
			}
		}
		return false;
	}
}
