<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Bounded operational reports using WooCommerce CRUD, not direct order SQL. */
final class WP_MCP_Store_Reports {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$date = array(
			'type'    => 'string',
			'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$',
		);
		return array(
			array(
				'wc_product_sales_ranking',
				'Rank merchandise by gross ordered quantity in currently paid orders created in an explicit site-local date range (max 31 days, 1000 orders). Slow-selling rows include published catalog products with zero matching units. Refunds are not subtracted; reported separately.',
				self::schema(
					array(
						'from'  => $date,
						'to'    => $date,
						'limit' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
						),
					),
					array( 'from', 'to' )
				),
				true,
			),
			array(
				'wc_low_stock_report',
				'Inspect a page of published simple/variable/variation stock records, using native stock ownership and low-stock threshold. Does not double-count shared parent stock.',
				self::schema(
					array(
						'page'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 1000,
						),
						'limit' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
						),
					)
				),
				true,
			),
		);
	}
	public static function find( $n ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $n ) {
				return $d;
			}
		}
		return null;}
	private static function cap() {
		if ( ! function_exists( 'wc_get_orders' ) || ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_products' ) || ! current_user_can( 'edit_others_products' ) || ! current_user_can( 'edit_shop_orders' ) || ! current_user_can( 'edit_others_shop_orders' ) ) {
			throw new Exception( 'Store manager permissions required.' );
		}
	}
	private static function date( $v ) {
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $v, wp_timezone() );
		if ( ! $d || $d->format( 'Y-m-d' ) !== $v ) {
			throw new Exception( 'Invalid local date.' );
		}
		return $d;
	}
	private static function row( $p ) {
		return array(
			'product_id' => $p->get_id(),
			'name'       => $p->get_name(),
			'sku'        => $p->get_sku(),
			'type'       => $p->get_type(),
			'units'      => 0,
		);
	}
	private static function ranking( $a ) {
		$from = self::date( $a['from'] );
		$to   = self::date( $a['to'] );
		if ( $to < $from || $from->diff( $to )->days > 30 ) {
			throw new Exception( 'Date window must be 1–31 calendar days.' );
		}
		$orders = wc_get_orders(
			array(
				'status'       => wc_get_is_paid_statuses(),
				'type'         => 'shop_order',
				'date_created' => $from->getTimestamp() . '...' . ( $to->modify( '+1 day' )->getTimestamp() - 1 ),
				'limit'        => 1001,
				'orderby'      => 'ID',
				'order'        => 'ASC',
				'return'       => 'ids',
			)
		);
		if ( ! is_array( $orders ) ) {
			throw new WP_MCP_Public_Error( 'Order query did not return a bounded ID list.' );
		}
		if ( count( $orders ) > 1000 ) {
			throw new Exception( 'More than 1000 paid orders; use a shorter window.' );
		}
		$catalog = wc_get_products(
			array(
				'status'  => 'publish',
				'type'    => array( 'simple', 'variable', 'external', 'grouped' ),
				'limit'   => 1001,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'return'  => 'ids',
			)
		);
		if ( ! is_array( $catalog ) ) {
			throw new WP_MCP_Public_Error( 'Catalog query did not return a bounded ID list.' );
		}
		if ( count( $catalog ) > 1000 ) {
			throw new Exception( 'More than 1000 published products; complete zero-sales ranking is unavailable.' );
		}
		$rows = array();
		// Reject oversized catalogs before constructing any WC_Product objects.
		// Load only the authorized IDs in the bounded result.
		$seen_products = array();
		foreach ( $catalog as $product_id ) {
			if ( ! is_int( $product_id ) && ( ! is_string( $product_id ) || ! preg_match( '/^[1-9][0-9]{0,18}$/D', $product_id ) || (string) (int) $product_id !== $product_id ) ) {
				throw new WP_MCP_Public_Error( 'Unexpected catalog identifier.' );
			}
			$product_id = (int) $product_id;
			if ( $product_id < 1 || isset( $seen_products[ $product_id ] ) ) {
				throw new WP_MCP_Public_Error( 'Duplicate or invalid catalog identifier.' );
			}
			$seen_products[ $product_id ] = true;
			if ( ! current_user_can( 'edit_post', $product_id ) ) {
				continue;
			}
			$p = wc_get_product( $product_id );
			if ( ! $p instanceof WC_Product || $p->get_id() !== $product_id || 'publish' !== $p->get_status() || ! in_array( $p->get_type(), array( 'simple', 'variable', 'external', 'grouped' ), true ) ) {
				throw new WP_MCP_Public_Error( 'Catalog changed during report; retry with a fresh query.' );
			}
			$rows[ $product_id ] = self::row( $p );
		}
		$refunds     = 0;
		$unmapped    = 0;
		$order_count = 0;
		$line_count  = 0;
		$variants    = array();
		$seen_orders = array();
		foreach ( $orders as $id ) {
			if ( ! is_int( $id ) && ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]{0,18}$/D', $id ) || (string) (int) $id !== $id ) ) {
				throw new WP_MCP_Public_Error( 'Unexpected order identifier.' );
			}
			$id = (int) $id;
			if ( $id < 1 || isset( $seen_orders[ $id ] ) ) {
				throw new WP_MCP_Public_Error( 'Duplicate or invalid order identifier.' );
			}
			$seen_orders[ $id ] = true;
			$o = wc_get_order( $id );
			if ( ! $o || ! $o->is_paid() || ! current_user_can( 'edit_shop_order', $id ) ) {
				continue;
			}
			++$order_count;
			if ( $o->get_total_refunded() > 0 ) {
				++$refunds;
			}
			foreach ( $o->get_items( 'line_item' ) as $item ) {
				if ( ++$line_count > 15000 ) {
					throw new Exception( 'Order line limit exceeded; shorten date window.' );
				}
				// A provider can filter order items. Refuse an inconsistent
				// report instead of silently omitting unexpected line types.
				if ( ! ( $item instanceof WC_Order_Item_Product ) ) {
					throw new WP_MCP_Public_Error( 'Unexpected order line type; complete sales ranking unavailable.' );
				}
				$pid = $item->get_product_id();
				$qty = (float) $item->get_quantity();
				if ( ! isset( $rows[ $pid ] ) ) {
					$unmapped += $qty;
					continue;}
				$rows[ $pid ]['units'] += $qty;
				$vid                    = $item->get_variation_id();
				if ( $vid && current_user_can( 'edit_post', $vid ) ) {
					if ( ! isset( $variants[ $vid ] ) ) {
						$variants[ $vid ] = array(
							'variation_id' => $vid,
							'product_id'   => $pid,
							'units'        => 0,
						);
					}
					$variants[ $vid ]['units'] += $qty;
				}
			}
		}
		$sort = function ( $x, $y ) {
			$c = $y['units'] <=> $x['units'];
			return $c ?: ( $x['product_id'] <=> $y['product_id'] );
		};
		$top  = array_values( $rows );
		usort( $top, $sort );
		$slow = $top;
		usort(
			$slow,
			function ( $x, $y ) {
				$c = $x['units'] <=> $y['units'];
				return $c ?: ( $x['product_id'] <=> $y['product_id'] );
			}
		);
		$v = array_values( $variants );
		usort(
			$v,
			function ( $x, $y ) {
				return ( $y['units'] <=> $x['units'] ) ?: ( $x['variation_id'] <=> $y['variation_id'] );
			}
		);
		$limit = $a['limit'] ?? 20;
		return array(
			'from'                                      => $a['from'],
			'to'                                        => $a['to'],
			'timezone'                                  => wp_timezone_string(),
			'orders_counted'                            => $order_count,
			'orders_with_refunds'                       => $refunds,
			'catalog_products'                          => count( $rows ),
			'gross_units_not_mapped_to_current_catalog' => $unmapped,
			'best_selling'                              => array_slice( $top, 0, $limit ),
			'lowest_selling_including_zero'             => array_slice( $slow, 0, $limit ),
			'top_variations'                            => array_slice( $v, 0, $limit ),
			'scope'                                     => 'Gross quantity on currently paid orders created in the window, not net sales or all historical paid orders. Fully refunded or cancelled orders excluded; partial refunds not subtracted. Zero units are not proof a product was available throughout the period.',
		);
	}
	private static function low_stock( $a ) {
		$page      = $a['page'] ?? 1;
		$limit     = $a['limit'] ?? 50;
		$results   = wc_get_products(
			array(
				'status'   => 'publish',
				'type'     => array( 'simple', 'variable', 'variation' ),
				'limit'    => $limit,
				'page'     => $page,
				'paginate' => true,
				'orderby'  => 'ID',
				'order'    => 'ASC',
			)
		);
		$rows      = array();
		$shared    = 0;
		$untracked = 0;
		$checked   = 0;
		foreach ( $results->products as $p ) {
			if ( ! current_user_can( 'edit_post', $p->get_id() ) || ( $p->is_type( 'variation' ) && ! current_user_can( 'edit_post', $p->get_parent_id() ) ) ) {
				continue;
			}
			if ( $p->get_stock_managed_by_id() !== $p->get_id() ) {
				++$shared;
				continue;}
			if ( ! $p->managing_stock() || $p->get_stock_quantity() === null ) {
				++$untracked;
				continue;}
			++$checked;
			$threshold = wc_get_low_stock_amount( $p );
			if ( $p->get_stock_quantity() <= $threshold ) {
				$rows[] = array(
					'id'           => $p->get_id(),
					'parent_id'    => $p->get_parent_id(),
					'name'         => $p->get_name(),
					'sku'          => $p->get_sku(),
					'quantity'     => $p->get_stock_quantity(),
					'threshold'    => $threshold,
					'stock_status' => $p->get_stock_status(),
					'backorders'   => $p->get_backorders(),
				);
			}
		}
		return array(
			'page'                        => $page,
			'total_catalog_records'       => $results->total,
			'total_pages'                 => $results->max_num_pages,
			'checked_stock_owners'        => $checked,
			'shared_parent_stock_skipped' => $shared,
			'untracked_skipped'           => $untracked,
			'low_stock'                   => $rows,
			'scope'                       => 'Only this catalog page; read all pages before treating this as a store-wide report. Stock owners are counted once; untracked stock is not inferred.',
		);
	}
	public static function dispatch( $n, $a ) {
		self::cap();
		if ( $n === 'wc_product_sales_ranking' ) {
			return self::ranking( $a );
		}
		if ( $n === 'wc_low_stock_report' ) {
			return self::low_stock( $a );
		}
		throw new Exception( 'Unknown report.' );
	}
}
