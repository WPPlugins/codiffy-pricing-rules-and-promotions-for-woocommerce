<?php
/**
 * Product pricing engine. Pure logic on normalised items, so it can be tested without a cart.
 *
 * Each cart line is held as "runs": lists of array( unit price, unit count ). Rules that change only some
 * units of a line (tiered, buy x get y, groups) split a run, so memory never grows with the quantity.
 *
 * @package Codiffy_Dynamic_Pricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Applies product pricing rules.
 */
class Codiffy_DPD_Engine {

	/**
	 * Items by key.
	 *
	 * @var array
	 */
	private $items = array();

	/**
	 * Context.
	 *
	 * @var Codiffy_DPD_Context
	 */
	private $ctx;

	/**
	 * Constructor.
	 *
	 * @param array               $items Normalised items (key, qty, price, ...).
	 * @param Codiffy_DPD_Context $ctx   Context.
	 */
	public function __construct( array $items, Codiffy_DPD_Context $ctx ) {
		foreach ( $items as $item ) {
			$this->items[ $item['key'] ] = $item;
		}
		$this->ctx = $ctx;
	}

	/**
	 * Run the rules.
	 *
	 * @param array  $rules     Pricing rules (enabled ones are used).
	 * @param string $selection all, first, biggest or smallest.
	 * @return array array( lines => key => array( price, base, rules ), applied => ids, restricted => key => message ).
	 */
	public function run( array $rules, $selection ) {
		$state   = array();
		$touched = array();
		foreach ( $this->items as $key => $item ) {
			$state[ $key ]   = array( array( (float) $item['price'], (int) $item['qty'] ) );
			$touched[ $key ] = array();
		}
		$result = array(
			'lines'      => array(),
			'applied'    => array(),
			'restricted' => array(),
		);

		$active = array();
		foreach ( $rules as $rule ) {
			if ( ! empty( $rule['enabled'] ) && Codiffy_DPD_Conditions::gates_match( $rule, $this->ctx ) ) {
				$active[] = $rule;
			}
		}

		// Restrictions and exclusions come first: they are not price changes.
		$locked = array();
		foreach ( $this->items as $key => $item ) {
			if ( ! empty( $item['skip'] ) ) {
				$locked[ $key ] = true; // "Exclude products already on sale".
			}
		}
		foreach ( $active as $i => $rule ) {
			if ( 'restrict' === $rule['method'] || 'exclusion' === $rule['method'] ) {
				foreach ( $this->items as $key => $item ) {
					if ( Codiffy_DPD_Conditions::item_matches( $rule, $item ) ) {
						if ( 'restrict' === $rule['method'] ) {
							$result['restricted'][ $key ] = $rule['description'];
						} else {
							$locked[ $key ] = true;
						}
						$result['applied'][ $rule['id'] ] = true;
					}
				}
				unset( $active[ $i ] );
			}
		}
		$active = array_values( $active );

		// An exclusive rule that applies replaces all the others.
		foreach ( $active as $rule ) {
			if ( 'exclusive' === $rule['exclusivity'] ) {
				$effect = $this->effect( $rule, $state, $locked );
				if ( $effect ) {
					return $this->finish( $this->merge( $state, $touched, $effect, $rule['id'] ), $result, $rule['id'] );
				}
			}
		}

		$with    = array();
		$if_none = array();
		foreach ( $active as $rule ) {
			if ( 'with' === $rule['exclusivity'] ) {
				$with[] = $rule;
			} elseif ( 'if_none' === $rule['exclusivity'] ) {
				$if_none[] = $rule;
			}
		}

		if ( 'biggest' === $selection || 'smallest' === $selection ) {
			$best = array();
			foreach ( $with as $rule ) {
				foreach ( $this->effect( $rule, $state, $locked ) as $key => $runs ) {
					$total = self::total( $runs );
					if ( ! isset( $best[ $key ] ) || ( 'biggest' === $selection ? $total < $best[ $key ]['total'] : $total > $best[ $key ]['total'] ) ) {
						$best[ $key ] = array(
							'total' => $total,
							'runs'  => $runs,
							'id'    => $rule['id'],
						);
					}
				}
			}
			foreach ( $best as $key => $pick ) {
				$state[ $key ]     = $pick['runs'];
				$touched[ $key ][] = $pick['id'];
			}
		} else {
			foreach ( $with as $rule ) {
				$skip = $locked;
				if ( 'first' === $selection ) {
					foreach ( $touched as $key => $ids ) {
						if ( $ids ) {
							$skip[ $key ] = true;
						}
					}
				}
				$effect = $this->effect( $rule, $state, $skip );
				foreach ( $effect as $key => $runs ) {
					$state[ $key ]     = $runs;
					$touched[ $key ][] = $rule['id'];
				}
			}
		}

		foreach ( $if_none as $rule ) {
			$skip = $locked;
			foreach ( $touched as $key => $ids ) {
				if ( $ids ) {
					$skip[ $key ] = true;
				}
			}
			foreach ( $this->effect( $rule, $state, $skip ) as $key => $runs ) {
				$state[ $key ]     = $runs;
				$touched[ $key ][] = $rule['id'];
			}
		}

		return $this->finish( array( $state, $touched ), $result, null );
	}

	/**
	 * Apply one rule's effect to a copy of the state.
	 *
	 * @param array  $state   State.
	 * @param array  $touched Rule IDs per line.
	 * @param array  $effect  New runs per line.
	 * @param string $id      Rule ID.
	 * @return array array( state, touched ).
	 */
	private function merge( array $state, array $touched, array $effect, $id ) {
		foreach ( $effect as $key => $runs ) {
			$state[ $key ]     = $runs;
			$touched[ $key ][] = $id;
		}
		return array( $state, $touched );
	}

	/**
	 * Build the result.
	 *
	 * @param array       $pair      array( state, touched ).
	 * @param array       $result    Result so far.
	 * @param string|null $exclusive ID of the exclusive rule that won, if any.
	 * @return array
	 */
	private function finish( array $pair, array $result, $exclusive ) {
		list( $state, $touched ) = $pair;
		foreach ( $state as $key => $runs ) {
			$qty                    = max( 1, (int) $this->items[ $key ]['qty'] );
			$result['lines'][ $key ] = array(
				'price' => self::total( $runs ) / $qty,
				'base'  => (float) $this->items[ $key ]['price'],
				'rules' => array_values( array_unique( $touched[ $key ] ) ),
			);
			foreach ( $touched[ $key ] as $id ) {
				$result['applied'][ $id ] = true;
			}
		}
		$result['applied']   = array_map( 'strval', array_keys( $result['applied'] ) ); // Digit-only IDs become integer keys.
		$result['exclusive'] = $exclusive;
		return $result;
	}

	/**
	 * What one rule does: new runs for the lines it changes (empty when it does not apply).
	 *
	 * @param array $rule  Rule.
	 * @param array $state Current runs per line.
	 * @param array $skip  Lines this rule may not change.
	 * @return array
	 */
	public function effect( array $rule, array $state, array $skip ) {
		$matched = array();
		foreach ( $this->items as $key => $item ) {
			if ( empty( $skip[ $key ] ) && Codiffy_DPD_Conditions::item_matches( $rule, $item ) ) {
				$matched[] = $key;
			}
		}
		$new = array();

		switch ( $rule['method'] ) {
			case 'simple':
				if ( '' === $rule['adjust']['value'] ) {
					return array();
				}
				foreach ( $matched as $key ) {
					$new[ $key ] = self::map_runs( $state[ $key ], $rule['adjust'] );
				}
				break;
			case 'bulk':
			case 'tiered':
				$new = $this->quantity_pricing( $rule, $state, $matched );
				break;
			case 'bxgy':
			case 'bxgy_r':
			case 'bxgx':
			case 'bxgx_r':
				$new = $this->buy_get( $rule, $state, $matched, $skip );
				break;
			case 'group':
			case 'group_r':
				$new = $this->group( $rule, $state, $skip );
				break;
		}

		foreach ( $new as $key => $runs ) {
			if ( abs( self::total( $runs ) - self::total( $state[ $key ] ) ) < 0.000001 ) {
				unset( $new[ $key ] );
			}
		}
		return $this->limit( $rule, $state, $new );
	}

	/**
	 * Bulk and tiered pricing.
	 *
	 * @param array $rule    Rule.
	 * @param array $state   State.
	 * @param array $matched Matched line keys.
	 * @return array
	 */
	private function quantity_pricing( array $rule, array $state, array $matched ) {
		$groups = array();
		foreach ( $matched as $key ) {
			$item = $this->items[ $key ];
			switch ( $rule['qty_basis'] ) {
				case 'variation':
					$group = $item['variation_id'] ? $item['variation_id'] : $item['product_id'];
					break;
				case 'line':
					$group = $key;
					break;
				case 'all':
					$group = 'all';
					break;
				default:
					$group = $item['parent_id'] ? $item['parent_id'] : $item['product_id'];
			}
			$groups[ $group ][] = $key;
		}

		$new = array();
		foreach ( $groups as $keys ) {
			$qty = 0;
			foreach ( $keys as $key ) {
				$qty += (int) $this->items[ $key ]['qty'];
			}
			if ( 'bulk' === $rule['method'] ) {
				$range = self::range_for( $rule['ranges'], $qty );
				if ( $range ) {
					foreach ( $keys as $key ) {
						$new[ $key ] = self::map_runs( $state[ $key ], $range );
					}
				}
				continue;
			}
			// Tiered: unit number n (counted across the group's lines in cart order) gets the range containing n.
			$position = 0;
			foreach ( $keys as $key ) {
				$runs  = $state[ $key ];
				$count = (int) $this->items[ $key ]['qty'];
				foreach ( $rule['ranges'] as $range ) {
					$from  = max( $range['from'], $position + 1 );
					$to    = $range['to'] ? min( $range['to'], $position + $count ) : $position + $count;
					$units = $to - $from + 1;
					if ( $units > 0 ) {
						$runs = self::adjust_slice( $runs, $from - $position - 1, $units, $range );
					}
				}
				$position   += $count;
				$new[ $key ] = $runs;
			}
		}
		return $new;
	}

	/**
	 * Buy x get y / buy x get x.
	 *
	 * @param array $rule    Rule.
	 * @param array $state   State.
	 * @param array $matched Matched line keys (the "buy" items).
	 * @param array $skip    Lines that may not change.
	 * @return array
	 */
	private function buy_get( array $rule, array $state, array $matched, array $skip ) {
		$x      = max( 1, (int) $rule['buy_qty'] );
		$y      = max( 1, (int) $rule['get_qty'] );
		$repeat = in_array( $rule['method'], array( 'bxgy_r', 'bxgx_r' ), true );
		$same   = in_array( $rule['method'], array( 'bxgx', 'bxgx_r' ), true );
		if ( '' === $rule['adjust']['value'] ) {
			return array();
		}

		// Pools of lines: for "buy x get x" each product is its own pool.
		$pools = array();
		if ( $same ) {
			foreach ( $matched as $key ) {
				$item                     = $this->items[ $key ];
				$product                  = $item['parent_id'] ? $item['parent_id'] : $item['product_id'];
				$pools[ $product ]['buy'][] = $key;
				$pools[ $product ]['get'][] = $key;
			}
		} else {
			$get = array();
			foreach ( $this->items as $key => $item ) {
				if ( empty( $skip[ $key ] ) && ( $rule['get']['ids'] ? Codiffy_DPD_Conditions::in_selector( $item, $rule['get']['kind'], $rule['get']['ids'] ) : in_array( $key, $matched, true ) ) ) {
					$get[] = $key;
				}
			}
			$pools[] = array(
				'buy' => $matched,
				'get' => $get,
			);
		}

		$new = array();
		foreach ( $pools as $pool ) {
			$buy_only = 0;
			$get_only = 0;
			$both     = 0;
			foreach ( array_unique( array_merge( $pool['buy'], $pool['get'] ) ) as $key ) {
				$qty = (int) $this->items[ $key ]['qty'];
				$in_buy = in_array( $key, $pool['buy'], true );
				$in_get = in_array( $key, $pool['get'], true );
				if ( $in_buy && $in_get ) {
					$both += $qty;
				} elseif ( $in_buy ) {
					$buy_only += $qty;
				} else {
					$get_only += $qty;
				}
			}
			// Largest number of deals k: X*k buy units and Y*k get units, sharing the "both" units.
			$k = (int) floor( ( $buy_only + $get_only + $both ) / ( $x + $y ) );
			$k = $repeat ? $k : min( 1, $k );
			while ( $k > 0 && ( max( 0, $x * $k - $buy_only ) + max( 0, $y * $k - $get_only ) > $both || $x * $k > $buy_only + $both || $y * $k > $get_only + $both ) ) {
				--$k;
			}
			if ( $k < 1 ) {
				continue;
			}
			// Discount the cheapest Y*k get units, keeping enough shared units for the buys.
			$shared_cap = $both - max( 0, $x * $k - $buy_only );
			$picked     = $this->pick_cheapest( $pool['get'], $state, $y * $k, $pool['buy'], $shared_cap );
			foreach ( $picked as $key => $prices ) {
				$runs = isset( $new[ $key ] ) ? $new[ $key ] : $state[ $key ];
				foreach ( $prices as $pick ) {
					$runs = self::adjust_units_at( $runs, $pick[0], $pick[1], $rule['adjust'] );
				}
				$new[ $key ] = $runs;
			}
		}
		return $new;
	}

	/**
	 * Pick the n cheapest units from some lines.
	 *
	 * @param array $keys       Lines to pick from.
	 * @param array $state      State.
	 * @param int   $n          Units to pick.
	 * @param array $shared     Lines whose units count against $shared_cap.
	 * @param int   $shared_cap Most units to pick from $shared lines (-1 = no cap).
	 * @return array key => list of array( price, count ).
	 */
	private function pick_cheapest( array $keys, array $state, $n, array $shared = array(), $shared_cap = -1 ) {
		$units = array();
		foreach ( $keys as $key ) {
			foreach ( $state[ $key ] as $run ) {
				$units[] = array( $key, $run[0], $run[1] );
			}
		}
		usort(
			$units,
			function ( $a, $b ) {
				return $a[1] === $b[1] ? 0 : ( $a[1] < $b[1] ? -1 : 1 );
			}
		);
		$picked = array();
		foreach ( $units as $unit ) {
			if ( $n <= 0 ) {
				break;
			}
			$take = min( $n, $unit[2] );
			if ( $shared_cap >= 0 && in_array( $unit[0], $shared, true ) ) {
				$take       = min( $take, $shared_cap );
				$shared_cap -= $take;
			}
			if ( $take > 0 ) {
				$picked[ $unit[0] ][] = array( $unit[1], $take );
				$n                   -= $take;
			}
		}
		return $n > 0 ? array() : $picked;
	}

	/**
	 * Group of products: the selected quantities of each product together get the adjustment.
	 *
	 * @param array $rule  Rule.
	 * @param array $state State.
	 * @param array $skip  Lines that may not change.
	 * @return array
	 */
	private function group( array $rule, array $state, array $skip ) {
		if ( empty( $rule['group'] ) || '' === $rule['adjust']['value'] ) {
			return array();
		}
		$work  = $state;
		$deals = array(); // List of array( deal, times ).
		$limit = 'group_r' === $rule['method'] ? 10000 : 1;
		while ( $limit > 0 ) {
			$deal = array();
			$left = $work;
			foreach ( $rule['group'] as $part ) {
				$keys = array();
				foreach ( $this->items as $key => $item ) {
					if ( empty( $skip[ $key ] ) && Codiffy_DPD_Conditions::in_selector( $item, $part['kind'], $part['ids'] ) && self::count_units( $left[ $key ] ) > 0 ) {
						$keys[] = $key;
					}
				}
				$picked = $this->pick_cheapest( $keys, $left, $part['qty'] );
				if ( ! $picked ) {
					break 2;
				}
				foreach ( $picked as $key => $prices ) {
					foreach ( $prices as $pick ) {
						$left[ $key ]   = self::remove_units( $left[ $key ], $pick[0], $pick[1] );
						$deal[]         = array( $key, $pick[0], $pick[1] );
					}
				}
			}
			// The next deals pick the same units while every unit price used still has enough units: take them at once,
			// so the work grows with the number of different deals, not with the cart quantity.
			$times = $limit;
			foreach ( $deal as $unit ) {
				$need = 0;
				foreach ( $deal as $other ) {
					$need += $other[0] === $unit[0] && abs( $other[1] - $unit[1] ) < 0.0000001 ? $other[2] : 0;
				}
				$have = 0;
				foreach ( $work[ $unit[0] ] as $run ) {
					$have += abs( $run[0] - $unit[1] ) < 0.0000001 ? $run[1] : 0;
				}
				$times = min( $times, intdiv( $have, $need ) );
			}
			foreach ( $deal as $unit ) {
				$left[ $unit[0] ] = self::remove_units( $left[ $unit[0] ], $unit[1], $unit[2] * ( $times - 1 ) );
			}
			$deals[] = array( $deal, $times );
			$work    = $left;
			$limit  -= $times;
		}
		if ( ! $deals ) {
			return array();
		}

		$new = array();
		foreach ( $deals as $pair ) {
			list( $deal, $times ) = $pair;
			$sum = 0.0;
			foreach ( $deal as $unit ) {
				$sum += $unit[1] * $unit[2];
			}
			$type  = $rule['adjust']['type'];
			$value = (float) $rule['adjust']['value'];
			foreach ( $deal as $unit ) {
				list( $key, $price, $count ) = $unit;
				$count                      *= $times; // The same deal made $times times.
				$runs = isset( $new[ $key ] ) ? $new[ $key ] : $state[ $key ];
				if ( 'group_price' === $type || 'group_discount' === $type ) {
					$target = 'group_price' === $type ? $value : max( 0, $sum - $value );
					$factor = $sum > 0 ? $target / $sum : 0;
					$runs   = self::adjust_units_at(
						$runs,
						$price,
						$count,
						array(
							'type'  => 'fixed',
							'value' => $sum > 0 ? $price * $factor : $target / max( 1, count( $deal ) ),
						)
					);
				} else {
					$runs = self::adjust_units_at( $runs, $price, $count, $rule['adjust'] );
				}
				$new[ $key ] = $runs;
			}
		}
		return $new;
	}

	/**
	 * Cap a rule's total discount at its limit.
	 *
	 * @param array $rule  Rule.
	 * @param array $state State before the rule.
	 * @param array $new   New runs.
	 * @return array
	 */
	private function limit( array $rule, array $state, array $new ) {
		if ( '' === $rule['limit'] || ! $new ) {
			return $new;
		}
		$discount = 0.0;
		foreach ( $new as $key => $runs ) {
			$discount += self::total( $state[ $key ] ) - self::total( $runs );
		}
		$cap = (float) $rule['limit'];
		if ( $discount <= $cap || $discount <= 0 ) {
			return $new;
		}
		$ratio = $cap / $discount;
		foreach ( $new as $key => $runs ) {
			$before = self::total( $state[ $key ] );
			$after  = self::total( $runs );
			$target = $before - ( $before - $after ) * $ratio;
			if ( $after > 0 ) {
				$factor = $target / $after;
				foreach ( $runs as $i => $run ) {
					$runs[ $i ][0] = $run[0] * $factor;
				}
				$new[ $key ] = $runs;
			} else {
				$count       = self::count_units( $runs );
				$new[ $key ] = array( array( $count ? $target / $count : 0, $count ) );
			}
		}
		return $new;
	}

	/**
	 * The range a quantity falls in.
	 *
	 * @param array $ranges Ranges.
	 * @param int   $qty    Quantity.
	 * @return array|null
	 */
	public static function range_for( array $ranges, $qty ) {
		$found = null;
		foreach ( $ranges as $range ) {
			if ( $qty >= $range['from'] && ( ! $range['to'] || $qty <= $range['to'] ) ) {
				$found = $range; // Ranges are sorted by "from": the last match is the most specific one.
			}
		}
		return $found;
	}

	/**
	 * Adjust one price.
	 *
	 * @param float $price  Price.
	 * @param array $adjust array( type, value ).
	 * @return float
	 */
	public static function adjust( $price, array $adjust ) {
		$value = (float) $adjust['value'];
		switch ( $adjust['type'] ) {
			case 'percent':
				$price = $price * ( 1 - min( 100, $value ) / 100 );
				break;
			case 'amount':
				$price = $price - $value;
				break;
			case 'fixed':
				$price = $value;
				break;
			case 'fee_percent':
				$price = $price * ( 1 + $value / 100 );
				break;
			case 'fee_amount':
				$price = $price + $value;
				break;
		}
		return max( 0.0, $price );
	}

	/**
	 * Adjust every unit.
	 *
	 * @param array $runs   Runs.
	 * @param array $adjust Adjustment.
	 * @return array
	 */
	private static function map_runs( array $runs, array $adjust ) {
		foreach ( $runs as $i => $run ) {
			$runs[ $i ][0] = self::adjust( $run[0], $adjust );
		}
		return $runs;
	}

	/**
	 * Adjust units number offset+1 .. offset+n of a line (runs in order).
	 *
	 * @param array $runs   Runs.
	 * @param int   $offset Units to skip.
	 * @param int   $n      Units to adjust.
	 * @param array $adjust Adjustment.
	 * @return array
	 */
	private static function adjust_slice( array $runs, $offset, $n, array $adjust ) {
		$out = array();
		$pos = 0; // Units before the current run.
		$end = $offset + $n;
		foreach ( $runs as $run ) {
			list( $price, $count ) = $run;
			$start  = max( $pos, $offset );
			$stop   = min( $pos + $count, $end );
			$inside = max( 0, $stop - $start );
			$before = $inside ? $start - $pos : min( $count, max( 0, $offset - $pos ) );
			if ( $before ) {
				$out[] = array( $price, $before );
			}
			if ( $inside ) {
				$out[] = array( self::adjust( $price, $adjust ), $inside );
			}
			if ( $count - $before - $inside ) {
				$out[] = array( $price, $count - $before - $inside );
			}
			$pos += $count;
		}
		return self::compact( $out );
	}

	/**
	 * Merge neighbouring runs with the same unit price so repeated deals never fragment a line.
	 * Only neighbours are merged: tiered pricing relies on the order of the units.
	 *
	 * @param array $runs Runs.
	 * @return array
	 */
	private static function compact( array $runs ) {
		$out = array();
		foreach ( $runs as $run ) {
			$last = count( $out ) - 1;
			if ( $last >= 0 && abs( $out[ $last ][0] - $run[0] ) < 0.0000001 ) {
				$out[ $last ][1] += $run[1];
			} elseif ( $run[1] > 0 ) {
				$out[] = $run;
			}
		}
		return $out;
	}

	/**
	 * Adjust n units that currently cost $price.
	 *
	 * @param array $runs   Runs.
	 * @param float $price  Unit price to look for.
	 * @param int   $n      Units.
	 * @param array $adjust Adjustment.
	 * @return array
	 */
	private static function adjust_units_at( array $runs, $price, $n, array $adjust ) {
		$out = array();
		foreach ( $runs as $run ) {
			if ( $n > 0 && abs( $run[0] - $price ) < 0.0000001 ) {
				$take = min( $n, $run[1] );
				$out[] = array( self::adjust( $run[0], $adjust ), $take );
				if ( $run[1] > $take ) {
					$out[] = array( $run[0], $run[1] - $take );
				}
				$n -= $take;
			} else {
				$out[] = $run;
			}
		}
		return self::compact( $out );
	}

	/**
	 * Remove n units of a price (for counting what is left).
	 *
	 * @param array $runs  Runs.
	 * @param float $price Price.
	 * @param int   $n     Units.
	 * @return array
	 */
	private static function remove_units( array $runs, $price, $n ) {
		foreach ( $runs as $i => $run ) {
			if ( $n > 0 && abs( $run[0] - $price ) < 0.0000001 ) {
				$take           = min( $n, $run[1] );
				$runs[ $i ][1] -= $take;
				$n             -= $take;
			}
		}
		return array_values(
			array_filter(
				$runs,
				function ( $run ) {
					return $run[1] > 0;
				}
			)
		);
	}

	/**
	 * Total price of runs.
	 *
	 * @param array $runs Runs.
	 * @return float
	 */
	public static function total( array $runs ) {
		$total = 0.0;
		foreach ( $runs as $run ) {
			$total += $run[0] * $run[1];
		}
		return $total;
	}

	/**
	 * Units in runs.
	 *
	 * @param array $runs Runs.
	 * @return int
	 */
	private static function count_units( array $runs ) {
		$count = 0;
		foreach ( $runs as $run ) {
			$count += $run[1];
		}
		return $count;
	}
}
