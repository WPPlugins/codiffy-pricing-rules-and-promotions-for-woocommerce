<?php
/**
 * Plugin core: stored rules and settings, item normalisation and the WooCommerce context.
 *
 * @package Codiffy_Dynamic_Pricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Core helpers.
 */
class Codiffy_DPD {

	const OPT_SETTINGS = 'codiffy_dpd_settings';
	const OPT_RULES    = 'codiffy_dpd_rules';

	/**
	 * Request cache.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		Codiffy_DPD_Cart::init();
		Codiffy_DPD_Product::init();
		if ( is_admin() ) {
			Codiffy_DPD_Admin::init();
		}
	}

	/**
	 * Settings (sanitised defaults merged in).
	 *
	 * @return array
	 */
	public static function settings() {
		if ( ! isset( self::$cache['settings'] ) ) {
			$saved                   = get_option( self::OPT_SETTINGS, array() );
			self::$cache['settings'] = array_merge( Codiffy_DPD_Schema::default_settings(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache['settings'];
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function setting( $key ) {
		$settings = self::settings();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Rules of a section.
	 *
	 * @param string $section pricing, discount or fee.
	 * @return array
	 */
	public static function rules( $section ) {
		$all = get_option( self::OPT_RULES, array() );
		return is_array( $all ) && isset( $all[ $section ] ) && is_array( $all[ $section ] ) ? $all[ $section ] : array();
	}

	/**
	 * Save the rules of a section (already sanitised).
	 *
	 * @param string $section Section.
	 * @param array  $rules   Rules.
	 */
	public static function save_rules( $section, array $rules ) {
		$all             = get_option( self::OPT_RULES, array() );
		$all             = is_array( $all ) ? $all : array();
		$all[ $section ] = $rules;
		update_option( self::OPT_RULES, $all, false );
	}

	/**
	 * Forget cached settings (after saving).
	 */
	public static function flush() {
		self::$cache = array();
	}

	/**
	 * Normalise a product for the conditions and the engine.
	 *
	 * @param WC_Product $product Product (or variation).
	 * @param int        $qty     Quantity.
	 * @param string     $key     Line key.
	 * @param float|null $price   Base unit price (null = work it out from the settings).
	 * @return array
	 */
	public static function item( WC_Product $product, $qty, $key, $price = null ) {
		$id      = $product->get_id();
		$parent  = $product->get_parent_id();
		$main    = $parent ? $parent : $id;
		$cache   = 'item_' . $id;
		$regular = (float) $product->get_regular_price( 'edit' );
		$on_sale = $product->is_on_sale( 'edit' );

		if ( ! isset( self::$cache[ $cache ] ) ) {
			$categories = array();
			foreach ( wc_get_product_cat_ids( $main ) as $cat ) {
				$categories[] = (int) $cat;
				foreach ( get_ancestors( $cat, 'product_cat', 'taxonomy' ) as $ancestor ) {
					$categories[] = (int) $ancestor;
				}
			}
			$attributes = array();
			foreach ( wc_get_attribute_taxonomy_names() as $taxonomy ) {
				foreach ( (array) wc_get_product_terms( $main, $taxonomy, array( 'fields' => 'ids' ) ) as $term ) {
					$attributes[] = (int) $term;
				}
			}
			if ( $parent ) {
				// A variation matches only its own value of a variation attribute.
				foreach ( $product->get_variation_attributes( false ) as $taxonomy => $slug ) {
					if ( taxonomy_exists( $taxonomy ) && '' !== $slug ) {
						$own  = get_term_by( 'slug', $slug, $taxonomy );
						$all  = (array) wc_get_product_terms( $main, $taxonomy, array( 'fields' => 'ids' ) );
						$attributes = array_diff( $attributes, array_map( 'intval', $all ) );
						if ( $own ) {
							$attributes[] = (int) $own->term_id;
						}
					}
				}
			}
			$taxonomies = array();
			foreach ( (array) self::setting( 'taxonomies' ) as $taxonomy ) {
				foreach ( (array) wp_get_post_terms( $main, $taxonomy, array( 'fields' => 'ids' ) ) as $term ) {
					$taxonomies[] = (int) $term;
				}
			}
			self::$cache[ $cache ] = array(
				'categories' => array_values( array_unique( $categories ) ),
				'tags'       => array_map( 'intval', wc_get_product_term_ids( $main, 'product_tag' ) ),
				'attributes' => array_values( array_unique( $attributes ) ),
				'taxonomies' => $taxonomies,
			);
		}

		$base = self::setting( 'sale_base' );
		if ( null === $price ) {
			$price = 'regular' === $base && $regular > 0 ? $regular : (float) $product->get_price( 'edit' );
		}
		return array_merge(
			self::$cache[ $cache ],
			array(
				'key'            => (string) $key,
				'product_id'     => $id,
				'variation_id'   => $parent ? $id : 0,
				'parent_id'      => $parent,
				'qty'            => max( 0, (int) $qty ),
				'price'          => (float) $price,
				'regular_price'  => $regular,
				'on_sale'        => $on_sale,
				'skip'           => 'skip' === $base && $on_sale,
				'shipping_class' => (int) $product->get_shipping_class_id(),
				'stock'          => $product->managing_stock() ? (float) $product->get_stock_quantity() : null,
				'weight'         => (float) $product->get_weight(),
				'value'          => (float) $price * (int) $qty,
				'value_tax'      => 'yes' === self::setting( 'conditions_tax' ) && $qty > 0 ? (float) wc_get_price_including_tax(
					$product,
					array(
						'qty'   => (int) $qty,
						'price' => (float) $price,
					)
				) : (float) $price * (int) $qty,
				'meta'           => function ( $meta_key ) use ( $product, $parent ) {
					$value = $product->get_meta( $meta_key, true );
					if ( ( '' === $value || null === $value ) && $parent ) {
						$main_product = wc_get_product( $parent );
						$value        = $main_product ? $main_product->get_meta( $meta_key, true ) : '';
					}
					return $value;
				},
			)
		);
	}

	/**
	 * Context for conditions, built from the live store. Expensive values load only when a rule needs them.
	 *
	 * @param array $items Normalised cart items (their value is used for cart amounts).
	 * @return Codiffy_DPD_Context
	 */
	public static function context( array $items ) {
		$user    = wp_get_current_user();
		$user_id = (int) $user->ID;
		$tax     = 'yes' === self::setting( 'conditions_tax' );

		$data = array(
			'user_id'    => $user_id,
			'logged_in'  => $user_id > 0,
			'roles'      => $user_id ? (array) $user->roles : array(),
			'cart_items' => $items,
		);

		$subtotal = 0.0;
		$qty      = 0;
		$weight   = 0.0;
		foreach ( $items as $i => $item ) {
			if ( $tax && isset( $item['value_tax'] ) ) {
				$items[ $i ]['value'] = $item['value_tax']; // "Amounts in conditions include tax".
			}
			$subtotal += (float) $items[ $i ]['value'];
			$qty      += (int) $item['qty'];
			$weight   += (float) $item['weight'] * (int) $item['qty'];
		}
		$data['cart_items'] = $items;
		$data['cart_subtotal'] = $subtotal;
		$data['cart_quantity'] = $qty;
		$data['cart_lines']    = count( $items );
		$data['cart_weight']   = $weight;

		$loaders = array(
			'user_can'         => function () use ( $user ) {
				return function ( $cap ) use ( $user ) {
					return $user->exists() && $user->has_cap( $cap );
				};
			},
			'user_meta'        => function () use ( $user_id ) {
				return function ( $key ) use ( $user_id ) {
					return $user_id ? get_user_meta( $user_id, $key, true ) : null;
				};
			},
			'coupons'          => function () {
				return WC()->cart ? array_values( array_diff( WC()->cart->get_applied_coupons(), Codiffy_DPD_Cart::virtual_codes() ) ) : array();
			},
			'total_spent'      => function () use ( $user_id ) {
				return $user_id ? (float) wc_get_customer_total_spent( $user_id ) : 0.0;
			},
			'order_count'      => function () use ( $user_id ) {
				return $user_id ? (int) wc_get_customer_order_count( $user_id ) : 0;
			},
			'last_order_value' => function () use ( $user_id ) {
				$order = $user_id ? wc_get_customer_last_order( $user_id ) : false;
				return $order ? (float) $order->get_total() : 0.0;
			},
			'last_order_time'  => function () use ( $user_id ) {
				$order = $user_id ? wc_get_customer_last_order( $user_id ) : false;
				return $order && $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0;
			},
			'review_count'     => function () use ( $user_id ) {
				return $user_id ? (int) get_comments(
					array(
						'user_id'   => $user_id,
						'post_type' => 'product',
						'status'    => 'approve',
						'count'     => true,
					)
				) : 0;
			},
			'history'          => function () use ( $user_id ) {
				return $user_id ? self::history( $user_id ) : array();
			},
			'payment_method'   => function () {
				return WC()->session ? (string) WC()->session->get( 'chosen_payment_method' ) : '';
			},
			'shipping_methods' => function () {
				$chosen = WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array();
				return array_map(
					function ( $rate ) {
						return current( explode( ':', (string) $rate ) );
					},
					$chosen
				);
			},
			'country'          => function () {
				return WC()->customer ? WC()->customer->get_shipping_country() : '';
			},
			'state'            => function () {
				return WC()->customer && WC()->customer->get_shipping_state() ? WC()->customer->get_shipping_country() . ':' . WC()->customer->get_shipping_state() : '';
			},
			'postcode'         => function () {
				return WC()->customer ? WC()->customer->get_shipping_postcode() : '';
			},
			'zone_id'          => function () {
				if ( ! WC()->customer ) {
					return '';
				}
				$zone = WC_Shipping_Zones::get_zone_matching_package(
					array(
						'destination' => array(
							'country'  => WC()->customer->get_shipping_country(),
							'state'    => WC()->customer->get_shipping_state(),
							'postcode' => WC()->customer->get_shipping_postcode(),
						),
					)
				);
				return (string) $zone->get_id();
			},
		);
		return new Codiffy_DPD_Context( $data, $loaders );
	}

	/**
	 * Lines of the customer's paid orders (newest 200 orders).
	 *
	 * @param int $user_id User ID.
	 * @return array
	 */
	private static function history( $user_id ) {
		$lines  = array();
		$orders = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'status'      => wc_get_is_paid_statuses(),
				'limit'       => 200,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
		foreach ( $orders as $order ) {
			$time = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0;
			foreach ( $order->get_items() as $line ) {
				$product = $line->get_product();
				if ( ! $product ) {
					continue;
				}
				$item          = self::item( $product, (int) $line->get_quantity(), 'h' . $line->get_id(), 0 );
				$item['value'] = (float) $line->get_total();
				$item['time']  = $time;
				$lines[]       = $item;
			}
		}
		return $lines;
	}
}
