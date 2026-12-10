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
				'wc_sales_quantity_page',
				'Aggregate gross ordered units, recorded refunded units and net units by product and variation for one bounded page of currently paid orders. Monetary-only refunds do not imply returned units. Pages are not a transactional snapshot or a complete ranking. No customer data returned.',
				self::schema(
					array(
						'from' => $date,
						'to' => $date,
						'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
						'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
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
	/**
	 * Bounded, read-only quantities for one page. No full-catalog hydration.
	 * A changing order set can move records between offset-based pages.
	 */
	/**
	 * Index recorded refund quantities once per order, using native WooCommerce
	 * refund objects. Amount-only refunds must not be interpreted as units.
	 */
	private static function refund_quantity_map( $order, $items, &$refund_lines, &$refund_records ) {
		$map = array();
		$seen = array();
		$refunds = $order->get_refunds();
		if ( ! is_array( $refunds ) || count( $refunds ) > 100 ) {
			throw new WP_MCP_Public_Error( 'Refund record limit exceeded; use a smaller page.' );
		}
		foreach ( $refunds as $refund ) {
			if ( ++$refund_records > 500 || ! $refund instanceof WC_Order_Refund || $refund->get_parent_id() !== $order->get_id() || isset( $seen[ $refund->get_id() ] ) ) {
				throw new WP_MCP_Public_Error( 'Invalid or excessive refund records.' );
			}
			$seen[ $refund->get_id() ] = true;
			foreach ( $refund->get_items( 'line_item' ) as $line ) {
				if ( ++$refund_lines > 3000 || ! $line instanceof WC_Order_Item_Product ) {
					throw new WP_MCP_Public_Error( 'Refund line limit or type exceeded.' );
				}
				$qty = (float) $line->get_quantity();
				$original_id = absint( $line->get_meta( '_refunded_item_id', true ) );
				if ( ! is_finite( $qty ) || $qty > 0 ) {
					throw new WP_MCP_Public_Error( 'Invalid native refund quantity.' );
				}
				if ( 0.0 === $qty ) {
					continue;
				}
				if ( ! isset( $items[ $original_id ] ) || ! $items[ $original_id ] instanceof WC_Order_Item_Product || $items[ $original_id ]->get_product_id() !== $line->get_product_id() || $items[ $original_id ]->get_variation_id() !== $line->get_variation_id() ) {
					throw new WP_MCP_Public_Error( 'Refund quantity cannot be mapped to its original order line.' );
				}
				$map[ $original_id ] = ( $map[ $original_id ] ?? 0.0 ) - $qty;
			}
		}
		return $map;
	}
	private static function sales_quantity_page( $a ) {
		$from = self::date( $a['from'] );
		$to = self::date( $a['to'] );
		$page = $a['page'] ?? 1;
		$limit = $a['limit'] ?? 25;
		if ( $to < $from || $from->diff( $to )->days > 30 || ! is_int( $page ) || $page < 1 || $page > 1000 || ! is_int( $limit ) || $limit < 1 || $limit > 50 ) {
			throw new WP_MCP_Public_Error( 'Invalid date window or page.' );
		}
		$result = wc_get_orders(
			array(
				'status' => wc_get_is_paid_statuses(),
				'type' => 'shop_order',
				'date_created' => $from->getTimestamp() . '...' . ( $to->modify( '+1 day' )->getTimestamp() - 1 ),
				'limit' => $limit,
				'paged' => $page,
				'paginate' => true,
				'orderby' => 'ID',
				'order' => 'ASC',
				'return' => 'ids',
			)
		);
		if ( ! is_object( $result ) || ! is_array( $result->orders ?? null ) || count( $result->orders ) > $limit || ! is_numeric( $result->total ?? null ) || ! is_numeric( $result->max_num_pages ?? null ) ) {
			throw new WP_MCP_Public_Error( 'Order page unavailable.' );
		}
		$seen = array();
		$rows = array();
		$lines = 0;
		$counted = 0;
		$refunds = 0;
		$unmapped = 0.0;
		$unmapped_refunded = 0.0;
		$refund_lines = 0;
		$refund_records = 0;
		foreach ( $result->orders as $id ) {
			if ( ! is_int( $id ) && ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]{0,18}$/D', $id ) || (string) (int) $id !== $id ) ) {
				throw new WP_MCP_Public_Error( 'Unexpected order identifier.' );
			}
			$id = (int) $id;
			if ( $id < 1 || isset( $seen[ $id ] ) ) {
				throw new WP_MCP_Public_Error( 'Invalid or duplicate order identifier.' );
			}
			$seen[ $id ] = true;
			if ( ! current_user_can( 'edit_shop_order', $id ) ) {
				continue;
			}
			$order = wc_get_order( $id );
			if ( ! $order instanceof WC_Order || ! $order->is_paid() || ! $order->get_date_created() || $order->get_date_created()->getTimestamp() < $from->getTimestamp() || $order->get_date_created()->getTimestamp() >= $to->modify( '+1 day' )->getTimestamp() ) {
				throw new WP_MCP_Public_Error( 'Order set changed during page read; retry.' );
			}
			++$counted;
			$items = $order->get_items( 'line_item' );
			$previous_refund_count = $refund_records;
			$refunded_by_line = self::refund_quantity_map( $order, $items, $refund_lines, $refund_records );
			if ( $refund_records > $previous_refund_count || $order->get_total_refunded() > 0 ) {
				++$refunds;
			}
			foreach ( $items as $item ) {
				if ( ++$lines > 3000 || ! $item instanceof WC_Order_Item_Product ) {
					throw new WP_MCP_Public_Error( 'Order line limit or type exceeded; use a smaller page.' );
				}
				$pid = (int) $item->get_product_id();
				$vid = (int) $item->get_variation_id();
				$qty = (float) $item->get_quantity();
				$returned = $refunded_by_line[ $item->get_id() ] ?? 0.0;
				if ( ! is_finite( $qty ) || $qty < 0 || ! is_finite( $returned ) || $returned < 0 || $returned > $qty ) {
					throw new WP_MCP_Public_Error( 'Invalid or excessive refunded order line quantity.' );
				}
				if ( $pid < 1 || ! current_user_can( 'edit_post', $pid ) || ( $vid > 0 && ! current_user_can( 'edit_post', $vid ) ) ) {
					$unmapped += $qty;
					$unmapped_refunded += $returned;
					continue;
				}
				$key = $pid . ':' . $vid;
				if ( ! isset( $rows[ $key ] ) ) {
					if ( count( $rows ) >= 500 ) {
						throw new WP_MCP_Public_Error( 'Distinct merchandise limit exceeded; use a smaller page.' );
					}
					$rows[ $key ] = array( 'product_id' => $pid, 'variation_id' => $vid, 'gross_units' => 0.0, 'refunded_units' => 0.0, 'net_units' => 0.0 );
				}
				$rows[ $key ]['gross_units'] += $qty;
				$rows[ $key ]['refunded_units'] += $returned;
				$rows[ $key ]['net_units'] += $qty - $returned;
			}
		}
		return array(
			'from' => $a['from'],
			'to' => $a['to'],
			'timezone' => wp_timezone_string(),
			'page' => $page,
			'limit' => $limit,
			'total_matching_orders' => (int) $result->total,
			'total_pages' => (int) $result->max_num_pages,
			'has_more' => $page < (int) $result->max_num_pages,
			'orders_counted' => $counted,
			'orders_with_refunds' => $refunds,
			'line_items_examined' => $lines,
			'unmapped_gross_units' => $unmapped,
			'unmapped_refunded_units' => $unmapped_refunded,
			'unmapped_net_units' => $unmapped - $unmapped_refunded,
			'refund_records_examined' => $refund_records,
			'refund_line_items_examined' => $refund_lines,
			'rows' => array_values( $rows ),
			'consistent_snapshot' => false,
			'complete_store_ranking' => false,
			'scope' => 'Page totals only. Aggregate by product_id and variation_id across a stable order set; changing orders can shift pages. No zero-sales rows. Net units deduct recorded item quantities, including later refunds on the selected orders; amount-only refunds do not imply returned units. Fully refunded orders outside currently paid statuses remain excluded. Not a monetary revenue or inventory movement report.',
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
		if ( $n === 'wc_sales_quantity_page' ) {
			return self::sales_quantity_page( $a );
		}
		if ( $n === 'wc_low_stock_report' ) {
			return self::low_stock( $a );
		}
		throw new Exception( 'Unknown report.' );
	}
}
