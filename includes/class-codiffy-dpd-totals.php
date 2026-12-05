<?php
/**
 * Cart discounts and checkout fees: which rules apply and for how much. Pure logic on normalised items.
 *
 * @package Codiffy_Dynamic_Pricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Works out cart discount and fee amounts.
 */
class Codiffy_DPD_Totals {

	/**
	 * Applicable rules with their amounts.
	 *
	 * @param array               $rules     Discount or fee rules.
	 * @param string              $selection all, first, biggest or smallest.
	 * @param array               $items     Items with key, qty, value (after product pricing).
	 * @param Codiffy_DPD_Context $ctx       Context.
	 * @param bool                $discount  True for discounts (capped at the matched value).
	 * @return array List of array( rule, amount, keys ).
	 */
	public static function calculate( array $rules, $selection, array $items, Codiffy_DPD_Context $ctx, $discount ) {
		$found = array();
		foreach ( $rules as $rule ) {
			if ( empty( $rule['enabled'] ) || '' === $rule['value'] || ! Codiffy_DPD_Conditions::gates_match( $rule, $ctx ) ) {
				continue;
			}
			$keys  = array();
			$value = 0.0;
			$qty   = 0;
			foreach ( $items as $item ) {
				if ( 'cart' === $rule['scope'] || ! $rule['items']['ids'] || Codiffy_DPD_Conditions::in_selector( $item, $rule['items']['kind'], $rule['items']['ids'] ) ) {
					$keys[] = $item['key'];
					$value += (float) $item['value'];
					$qty   += (int) $item['qty'];
				}
			}
			if ( ! $keys ) {
				continue;
			}
			if ( 'percent' === $rule['type'] ) {
				$amount = $value * (float) $rule['value'] / 100;
			} else {
				$amount = 'items' === $rule['scope'] ? (float) $rule['value'] * $qty : (float) $rule['value'];
			}
			if ( '' !== $rule['limit'] ) {
				$amount = min( $amount, (float) $rule['limit'] );
			}
			if ( $discount ) {
				$amount = min( $amount, $value );
			}
			$amount = round( $amount, wc_get_price_decimals() );
			if ( $amount > 0 ) {
				$found[] = array(
					'rule'   => $rule,
					'amount' => $amount,
					'keys'   => $keys,
				);
			}
		}
		return self::select( $found, $selection );
	}

	/**
	 * Apply the selection method and exclusivity.
	 *
	 * @param array  $found     Applicable rules in table order.
	 * @param string $selection Selection method.
	 * @return array
	 */
	public static function select( array $found, $selection ) {
		foreach ( $found as $f ) {
			if ( 'exclusive' === $f['rule']['exclusivity'] ) {
				return array( $f );
			}
		}
		$with    = array();
		$if_none = array();
		foreach ( $found as $f ) {
			if ( 'if_none' === $f['rule']['exclusivity'] ) {
				$if_none[] = $f;
			} else {
				$with[] = $f;
			}
		}
		if ( ! $with ) {
			return array_slice( $if_none, 0, 'all' === $selection ? count( $if_none ) : 1 );
		}
		if ( 'first' === $selection ) {
			return array( $with[0] );
		}
		if ( 'biggest' === $selection || 'smallest' === $selection ) {
			usort(
				$with,
				function ( $a, $b ) use ( $selection ) {
					if ( $a['amount'] === $b['amount'] ) {
						return 0;
					}
					return ( 'biggest' === $selection ) === ( $a['amount'] > $b['amount'] ) ? -1 : 1;
				}
			);
			return array( $with[0] );
		}
		return $with;
	}
}
