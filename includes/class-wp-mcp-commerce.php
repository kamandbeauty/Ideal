<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Bounded commerce administration; financial and checkout changes require browser approval. */
final class WP_MCP_Commerce {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return array();
		}
		$id     = array(
			'type'    => 'integer',
			'minimum' => 1,
		);$txt  = array(
			'type'      => 'string',
			'maxLength' => 180,
		);
		$money  = array(
			'type'    => 'string',
			'pattern' => '^[0-9]{1,14}(\.[0-9]{1,6})?$',
		);$hash = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{64}$',
		);
		$date   = array(
			'type'    => 'string',
			'pattern' => '^\d{4}-\d{2}-\d{2}$',
		);
		$bool   = array( 'type' => 'boolean' );$ids = array(
			'type'        => 'array',
			'items'       => $id,
			'maxItems'    => 50,
			'uniqueItems' => true,
		);
		$location     = self::schema(
			array(
				'type' => array(
					'type' => 'string',
					'enum' => array( 'country', 'state', 'postcode' ),
				),
				'code' => array(
					'type'      => 'string',
					'minLength' => 1,
					'maxLength' => 40,
				),
			),
			array( 'type', 'code' )
		);
		$coupon       = array(
			'code'                        => array(
				'type'    => 'string',
				'pattern' => '^[a-zA-Z0-9_-]{1,60}$',
			),
			'discount_type'               => array(
				'type' => 'string',
				'enum' => array( 'percent', 'fixed_cart', 'fixed_product' ),
			),
			'amount'                      => $money,
			'usage_limit'                 => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 1000000,
			),
			'individual_use'              => $bool,
			'minimum_amount'              => $money,
			'product_ids'                 => $ids,
			'exclude_sale_items'          => $bool,
			'expires_on'                  => $date,
			'maximum_amount'              => $money,
			'usage_limit_per_user'        => array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => 100000,
			),
			'product_categories'          => $ids,
			'excluded_product_categories' => $ids,
			'excluded_product_ids'        => $ids,
			'free_shipping'               => $bool,
		);
		$return_items = array(
			'type'     => 'array',
			'items'    => self::schema(
				array(
					'item_id'  => $id,
					'quantity' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 10000,
					),
				),
				array( 'item_id', 'quantity' )
			),
			'minItems' => 1,
			'maxItems' => 30,
		);
		return array(
			array( 'wc_list_coupons', 'List coupons without customer email restrictions or personal usage data.', self::schema( array( 'page' => $id ) ), true ),
			array( 'wc_get_coupon', 'Read a coupon and its current fingerprint.', self::schema( array( 'id' => $id ), array( 'id' ) ), true ),
			array( 'wc_request_coupon_create', 'Stage a new coupon for manager approval; coupon is not created until approval.', self::schema( $coupon, array( 'code', 'discount_type', 'amount', 'usage_limit' ) ), false ),
			array(
				'wc_request_coupon_update',
				'Stage selected changes to a coupon for approval.',
				self::schema(
					array_merge(
						array(
							'id'              => $id,
							'expected_sha256' => $hash,
						),
						array_diff_key( $coupon, array( 'code' => true ) )
					),
					array( 'id', 'expected_sha256' )
				),
				false,
			),
			array(
				'wc_request_coupon_expire',
				'Stage expiry of a published coupon without deleting its usage history.',
				self::schema(
					array(
						'id'              => $id,
						'expected_sha256' => $hash,
					),
					array( 'id', 'expected_sha256' )
				),
				false,
			),
			array(
				'wc_request_shipping_zone',
				'Stage creation or update of a named shipping zone with explicit country/state/postcode locations. Existing zone requires fingerprint.',
				self::schema(
					array(
						'id'              => $id,
						'expected_sha256' => $hash,
						'name'            => $txt,
						'locations'       => array(
							'type'     => 'array',
							'items'    => $location,
							'minItems' => 1,
							'maxItems' => 80,
						),
					),
					array( 'name', 'locations' )
				),
				false,
			),
			array( 'wc_get_product_cost', 'Read native WooCommerce cost of goods for a product or variation; no cost estimate.', self::schema( array( 'id' => $id ), array( 'id' ) ), true ),
			array(
				'wc_request_product_cost',
				'Stage positive per-unit native WooCommerce cost for an existing product or variation. Requires native COGS feature and separate approval.',
				self::schema(
					array(
						'id'              => $id,
						'cost'            => $money,
						'expected_sha256' => $hash,
					),
					array( 'id', 'cost', 'expected_sha256' )
				),
				false,
			),
			array(
				'wc_list_expenses',
				'Read recorded operating expenses and voided history in a bounded date range. No customer data.',
				self::schema(
					array(
						'from' => $date,
						'to'   => $date,
					),
					array( 'from', 'to' )
				),
				true,
			),
			array(
				'wc_request_expense_record',
				'Stage a manually documented operating expense; no actual payment or bank action.',
				self::schema(
					array(
						'date'      => $date,
						'currency'  => array(
							'type'    => 'string',
							'pattern' => '^[A-Z]{3}$',
						),
						'amount'    => $money,
						'category'  => array(
							'type' => 'string',
							'enum' => array( 'shipping', 'payment_fees', 'advertising', 'packaging', 'rent', 'salary', 'utilities', 'software', 'other' ),
						),
						'label'     => $txt,
						'reference' => array(
							'type'    => 'string',
							'pattern' => '^[a-zA-Z0-9_-]{1,60}$',
						),
					),
					array( 'date', 'currency', 'amount', 'category', 'label', 'reference' )
				),
				false,
			),
			array(
				'wc_request_expense_void',
				'Stage a non-destructive correction of a recorded expense, preserving its original record.',
				self::schema(
					array(
						'date'            => $date,
						'expense_id'      => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{32}$',
						),
						'expected_sha256' => $hash,
						'reason'          => $txt,
					),
					array( 'date', 'expense_id', 'expected_sha256', 'reason' )
				),
				false,
			),
			array(
				'wc_financial_overview',
				'Combine recorded expenses and sales cohort; estimate operating result only with complete positive historical merchandise costs and no refunds. Not statutory accounts.',
				self::schema(
					array(
						'from'              => $date,
						'to'                => $date,
						'expenses_complete' => $bool,
					),
					array( 'from', 'to', 'expenses_complete' )
				),
				true,
			),
			array(
				'wc_sales_report',
				'Report bounded paid-order cohort totals by currency, refunds and recorded merchandise costs when available. Not net accounting profit.',
				self::schema(
					array(
						'from' => $date,
						'to'   => $date,
					),
					array( 'from', 'to' )
				),
				true,
			),
			array( 'wc_list_shipping_zones', 'Read shipping zones and method instances, enabled state and simple flat-rate cost; no credentials.', self::schema( array() ), true ),
			array(
				'wc_request_shipping_method',
				'Stage addition of a built-in flat-rate or local-pickup method, or changes to a known method instance. No arbitrary extension settings.',
				self::schema(
					array(
						'zone_id'               => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'instance_id'           => $id,
						'method'                => array(
							'type' => 'string',
							'enum' => array( 'flat_rate', 'local_pickup', 'free_shipping' ),
						),
						'title'                 => $txt,
						'cost'                  => $money,
						'free_shipping_minimum' => $money,
						'enabled'               => $bool,
						'expected_sha256'       => $hash,
					),
					array( 'zone_id', 'method', 'enabled' )
				),
				false,
			),
			array( 'wc_get_gateway_public_settings', 'Read allowlisted customer-facing payment title and description. Never returns credentials or arbitrary settings.', self::schema( array( 'gateway_id' => $txt ), array( 'gateway_id' ) ), true ),
			array(
				'wc_request_gateway_public_settings',
				'Stage title and description changes on an installed payment gateway, with separate browser approval.',
				self::schema(
					array(
						'gateway_id'      => $txt,
						'expected_sha256' => $hash,
						'title'           => $txt,
						'description'     => array(
							'type'      => 'string',
							'maxLength' => 1000,
						),
					),
					array( 'gateway_id', 'expected_sha256' )
				),
				false,
			),
			array(
				'wc_request_existing_shipping_toggle',
				'Stage enabling or disabling an existing registered shipping method, including third-party carriers. No carrier credentials or rates changed.',
				self::schema(
					array(
						'zone_id'         => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'instance_id'     => $id,
						'enabled'         => $bool,
						'expected_sha256' => $hash,
					),
					array( 'zone_id', 'instance_id', 'enabled', 'expected_sha256' )
				),
				false,
			),
			array( 'wc_list_payment_gateways', 'List payment gateway IDs, enablement and declared refund capability; never expose keys.', self::schema( array() ), true ),
			array(
				'wc_request_gateway_toggle',
				'Stage enabling or disabling an already-installed payment gateway, without changing credentials or gateway-specific settings.',
				self::schema(
					array(
						'gateway_id'      => $txt,
						'enabled'         => $bool,
						'expected_sha256' => $hash,
					),
					array( 'gateway_id', 'enabled', 'expected_sha256' )
				),
				false,
			),
			array(
				'wc_quote_item_refund',
				'Quote a merchandise return using original order line values and taxes, not current product prices. Read-only.',
				self::schema(
					array(
						'id'      => $id,
						'items'   => $return_items,
						'restock' => $bool,
					),
					array( 'id', 'items', 'restock' )
				),
				true,
			),
			array(
				'wc_request_item_refund',
				'Stage quoted merchandise refund; manual means already paid externally, gateway means not refunded externally and site opt-in. Restock only physically returned goods. Requires manager approval.',
				self::schema(
					array(
						'id'                        => $id,
						'items'                     => $return_items,
						'restock'                   => $bool,
						'items_physically_returned' => $bool,
						'mode'                      => array(
							'type' => 'string',
							'enum' => array( 'manual', 'gateway' ),
						),
						'confirmed'                 => array(
							'type' => 'boolean',
							'enum' => array( true ),
						),
						'amount'                    => $money,
						'expected_sha256'           => $hash,
						'reason'                    => $txt,
					),
					array( 'id', 'items', 'restock', 'items_physically_returned', 'mode', 'confirmed', 'amount', 'expected_sha256', 'reason' )
				),
				false,
			),
			array( 'wc_refund_status', 'Read paid-order totals and remaining recorded refundable amount.', self::schema( array( 'id' => $id ), array( 'id' ) ), true ),
			array(
				'wc_request_manual_refund',
				'Stage recording a manual refund already paid externally. Does NOT transfer money or call a gateway, does not restock.',
				self::schema(
					array(
						'id'                        => $id,
						'amount'                    => $money,
						'expected_sha256'           => $hash,
						'reason'                    => $txt,
						'external_refund_confirmed' => array(
							'type' => 'boolean',
							'enum' => array( true ),
						),
					),
					array( 'id', 'amount', 'expected_sha256', 'reason', 'external_refund_confirmed' )
				),
				false,
			),
			array(
				'wc_request_gateway_refund',
				'Stage a real gateway refund; requires site opt-in, a supported gateway and separate browser approval. No automatic retry or restocking.',
				self::schema(
					array(
						'id'                              => $id,
						'amount'                          => $money,
						'expected_sha256'                 => $hash,
						'reason'                          => $txt,
						'confirm_not_refunded_externally' => array(
							'type' => 'boolean',
							'enum' => array( true ),
						),
					),
					array( 'id', 'amount', 'expected_sha256', 'reason', 'confirm_not_refunded_externally' )
				),
				false,
			),
			array(
				'wc_get_commerce_proposal',
				'Read your commerce proposal and browser approval link.',
				self::schema(
					array(
						'proposal_id' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{32}$',
						),
					),
					array( 'proposal_id' )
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
		}return null;}
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wp_mcp_commerce_review', array( __CLASS__, 'review' ) );
		add_action( 'wp_mcp_maintenance', array( __CLASS__, 'cleanup' ) );}
	private static function cap( $c ) {
		if ( ! current_user_can( $c ) ) {
			throw new Exception( 'Permission denied.' );
		}}
	private static function hash( $data ) {
		return hash( 'sha256', wp_json_encode( $data ) );}
	private static function money( $v ) {
		return wc_format_decimal( $v, wc_get_price_decimals() );}
	private static function date( $v ) {
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $v, wp_timezone() );
		if ( ! $d || $d->format( 'Y-m-d' ) !== $v ) {
			throw new Exception( 'Invalid date.' );
		}return $d;}
	private static function coupon( $id ) {
		$c = new WC_Coupon( $id );
		if ( ! $c->get_id() || get_post_status( $id ) === 'trash' ) {
			throw new Exception( 'Coupon not found.' );
		}return $c;
	}
	private static function coupon_data( $c ) {
		$e           = $c->get_date_expires();
		$r           = array(
			'id'                          => $c->get_id(),
			'code'                        => $c->get_code(),
			'discount_type'               => $c->get_discount_type(),
			'amount'                      => $c->get_amount(),
			'usage_limit'                 => $c->get_usage_limit(),
			'usage_count'                 => $c->get_usage_count(),
			'individual_use'              => $c->get_individual_use(),
			'minimum_amount'              => $c->get_minimum_amount(),
			'product_ids'                 => $c->get_product_ids(),
			'exclude_sale_items'          => $c->get_exclude_sale_items(),
			'maximum_amount'              => $c->get_maximum_amount(),
			'usage_limit_per_user'        => $c->get_usage_limit_per_user(),
			'product_categories'          => $c->get_product_categories(),
			'excluded_product_categories' => $c->get_excluded_product_categories(),
			'excluded_product_ids'        => $c->get_excluded_product_ids(),
			'free_shipping'               => $c->get_free_shipping(),
			'expires_on'                  => $e ? $e->date( 'Y-m-d' ) : null,
		);
		$r['sha256'] = self::hash( $r );
		return $r;
	}
	private static function coupon_patch( $c, $a ) {
		foreach ( array( 'discount_type', 'individual_use', 'exclude_sale_items', 'usage_limit', 'usage_limit_per_user', 'free_shipping' ) as $k ) {
			if ( array_key_exists( $k, $a ) ) {
				$c->{'set_' . $k}( $a[ $k ] );
			}
		}
		foreach ( array( 'amount', 'minimum_amount', 'maximum_amount' ) as $k ) {
			if ( isset( $a[ $k ] ) ) {
				$c->{'set_' . $k}( self::money( $a[ $k ] ) );
			}
		}
		if ( isset( $a['product_ids'] ) ) {
			foreach ( $a['product_ids'] as $id ) {
				$p = wc_get_product( $id );
				if ( ! $p || $p->get_status() !== 'publish' ) {
					throw new Exception( 'Coupon product must be published.' );
				}
			}$c->set_product_ids( $a['product_ids'] );}
		if ( isset( $a['excluded_product_ids'] ) ) {
			foreach ( $a['excluded_product_ids'] as $id ) {
				if ( ! wc_get_product( $id ) ) {
					throw new Exception( 'Excluded product does not exist.' );
				}
			}
			$c->set_excluded_product_ids( $a['excluded_product_ids'] );
		}
		foreach ( array( 'product_categories', 'excluded_product_categories' ) as $key ) {
			if ( isset( $a[ $key ] ) ) {
				foreach ( $a[ $key ] as $id ) {
					if ( ! term_exists( $id, 'product_cat' ) ) {
						throw new Exception( 'Invalid coupon category.' );
					}
				}
				$c->{'set_' . $key}( $a[ $key ] );
			}
		}
		if ( (float) $c->get_maximum_amount() > 0 && (float) $c->get_maximum_amount() < (float) $c->get_minimum_amount() ) {
			throw new Exception( 'Maximum spend below minimum.' );
		}
		if ( array_intersect( $c->get_product_ids(), $c->get_excluded_product_ids() ) || array_intersect( $c->get_product_categories(), $c->get_excluded_product_categories() ) ) {
			throw new Exception( 'Conflicting included and excluded products/categories.' );
		}
		if ( isset( $a['expires_on'] ) ) {
			$d = self::date( $a['expires_on'] )->setTime( 23, 59, 59 );
			if ( $d->getTimestamp() <= time() ) {
				throw new Exception( 'Expiry must be future.' );
			}$c->set_date_expires( $d->getTimestamp() );}
		if ( (float) $c->get_amount() <= 0 || ( $c->get_discount_type() === 'percent' && (float) $c->get_amount() > 100 ) ) {
			throw new Exception( 'Invalid discount amount.' );
		}
		if ( $c->get_usage_limit() && $c->get_usage_limit() < $c->get_usage_count() ) {
			throw new Exception( 'Usage limit below recorded usage.' );
		}
		return $c;
	}
	private static function zone_data( $zone ) {
		$loc = array();foreach ( $zone->get_zone_locations() as $l ) {
			$loc[] = array(
				'type' => $l->type,
				'code' => $l->code,
			);
		}
		usort(
			$loc,
			function ( $a, $b ) {
				return strcmp( $a['type'] . ':' . $a['code'], $b['type'] . ':' . $b['code'] );
			}
		);
		$r           = array(
			'id'        => $zone->get_id(),
			'name'      => $zone->get_zone_name(),
			'order'     => $zone->get_zone_order(),
			'locations' => $loc,
		);
		$r['sha256'] = self::hash( $r );
		return $r;
	}
	private static function location_plan( $locations ) {
		$countries = WC()->countries->get_countries();
		$out       = array();
		$has_area  = false;
		foreach ( $locations as $l ) {
			$type = $l['type'];
			$code = strtoupper( trim( $l['code'] ) );
			if ( $type === 'country' ) {
				if ( ! isset( $countries[ $code ] ) ) {
					throw new Exception( 'Unknown country code.' );
				}$has_area = true;
			} elseif ( $type === 'state' ) {
				$parts = explode( ':', $code, 2 );
				if ( count( $parts ) !== 2 || ! isset( $countries[ $parts[0] ] ) ) {
					throw new Exception( 'Use COUNTRY:STATE.' );
				}
				$states = WC()->countries->get_states( $parts[0] );
				if ( ! is_array( $states ) || ! array_key_exists( $parts[1], $states ) ) {
					throw new Exception( 'Unknown state code.' );
				}$has_area = true;
			} elseif ( $type === 'postcode' ) {
				if ( ! preg_match( '/^[A-Z0-9][A-Z0-9 *-]{0,39}$/D', $code ) ) {
					throw new Exception( 'Unsupported postcode pattern.' );
				}
			} else {
				throw new Exception( 'Unsupported location type.' );
			}
			$out[ $type . ':' . $code ] = array(
				'type' => $type,
				'code' => $code,
			);
		}
		if ( ! $has_area ) {
			throw new Exception( 'Specify at least a country or state; a postcode alone is ambiguous.' );
		}
		return array_values( $out );
	}
	private static function zones() {
		$out     = array();
		$zones   = WC_Shipping_Zones::get_zones();
		$zones[] = array( 'zone_id' => 0 );
		foreach ( $zones as $z ) {
			$zone    = new WC_Shipping_Zone( (int) $z['zone_id'] );
			$methods = array();
			foreach ( $zone->get_shipping_methods( false ) as $m ) {
				$methods[] = self::method_data( $m );
			}
			$out[] = array_merge( self::zone_data( $zone ), array( 'methods' => $methods ) );
		}return $out;
	}
	private static function method_data( $m ) {
		$r = array(
			'instance_id' => (int) $m->instance_id,
			'method'      => $m->id,
			'title'       => wp_strip_all_tags( $m->get_title() ),
			'enabled'     => $m->enabled === 'yes',
		);
		if ( in_array( $m->id, array( 'flat_rate', 'local_pickup' ), true ) ) {
			$r['cost'] = $m->get_option( 'cost', '' );
		}
		if ( $m->id === 'free_shipping' ) {
			$r['requires'] = $m->get_option( 'requires', '' );
			$r['minimum']  = $m->get_option( 'min_amount', '' );}
		$r['sha256'] = self::hash( $r );
		return $r;
	}
	private static function zone( $id ) {
		$z = new WC_Shipping_Zone( $id );
		if ( (int) $z->get_id() !== (int) $id ) {
			throw new Exception( 'Shipping zone not found.' );
		}return $z;}
	private static function method( $z, $id ) {
		foreach ( $z->get_shipping_methods( false ) as $m ) {
			if ( (int) $m->instance_id === (int) $id ) {
				return $m;
			}
		}throw new Exception( 'Shipping method not found in zone.' );}
	private static function gateways() {
		return WC()->payment_gateways()->payment_gateways();}
	private static function gateway_data( $g ) {
		$r           = array(
			'id'               => $g->id,
			'title'            => wp_strip_all_tags( $g->get_title() ),
			'enabled'          => $g->enabled === 'yes',
			'supports_refunds' => $g->supports( 'refunds' ),
		);
		$r['sha256'] = self::hash( $r );
		return $r;
	}
	private static function public_gateway( $id ) {
		$gs = self::gateways();
		$g  = $gs[ $id ] ?? null;
		if ( ! is_object( $g ) || ! is_callable( array( $g, 'get_form_fields' ) ) || ! is_callable( array( $g, 'get_option' ) ) || ! is_callable( array( $g, 'get_option_key' ) ) ) {
			throw new Exception( 'Gateway unavailable.' );
		}
		$fields = $g->get_form_fields();
		if ( ! is_array( $fields ) ) {
			throw new Exception( 'Gateway unavailable.' );
		}$allowed = array();
		foreach ( array( 'title', 'description' ) as $key ) {
			$field = $fields[ $key ] ?? null;
			if ( is_array( $field ) && in_array( $field['type'] ?? 'text', array( 'text', 'safe_text', 'textarea' ), true ) ) {
				$allowed[ $key ] = sanitize_textarea_field( (string) $g->get_option( $key, '' ) );
			}
		}
		$r = array(
			'id'      => $g->id,
			'enabled' => $g->enabled === 'yes',
			'fields'  => $allowed,
		);
		// Include the option fingerprint without exposing secret values.
		$r['sha256'] = self::hash( array( $r, get_option( $g->get_option_key(), array() ) ) );
		return array( $g, $r );
	}
	private static function order( $id ) {
		self::cap( 'edit_shop_orders' );
		self::cap( 'edit_others_shop_orders' );
		$o = wc_get_order( $id );
		if ( ! $o || $o->get_type() !== 'shop_order' ) {
			throw new Exception( 'Order unavailable.' );
		}return $o;
	}
	private static function refund_data( $o ) {
		$r           = array(
			'id'             => $o->get_id(),
			'currency'       => $o->get_currency(),
			'status'         => $o->get_status(),
			'paid'           => $o->get_date_paid() !== null,
			'payment_method' => $o->get_payment_method(),
			'total'          => $o->get_total(),
			'refunded'       => $o->get_total_refunded(),
			'remaining'      => $o->get_remaining_refund_amount(),
		);
		$r['sha256'] = self::hash( array( $r, $o->get_transaction_id() ) );
		return $r;
	}
	private static function item_quote( $a ) {
		$o     = self::order( $a['id'] );
		$state = self::refund_data( $o );
		if ( ! $state['paid'] || ! in_array( $state['status'], array( 'processing', 'completed', 'on-hold' ), true ) ) {
			throw new Exception( 'Paid eligible order required.' );
		}
		// Prior amount-only refunds cannot be safely allocated to line items.
		foreach ( $o->get_refunds() as $refund ) {
			$allocated = 0.0;
			foreach ( $refund->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
				$allocated += abs( (float) $item->get_total() ) + abs( (float) $item->get_total_tax() );
			}
			if ( self::money( $allocated ) !== self::money( $refund->get_amount() ) ) {
				throw new Exception( 'Previous unallocated refund requires manual reconciliation.' );
			}
		}
		$items  = $o->get_items( 'line_item' );
		$seen   = array();
		$lines  = array();
		$before = array();
		$total  = 0.0;
		foreach ( $a['items'] as $selection ) {
			$id   = (int) $selection['item_id'];
			$qty  = (int) $selection['quantity'];
			$item = $items[ $id ] ?? null;
			if ( ! $item || isset( $seen[ $id ] ) || $qty < 1 ) {
				throw new Exception( 'Invalid or duplicate order item.' );
			}$seen[ $id ] = true;
			$original     = (float) $item->get_quantity();
			$remaining    = $original + (float) $o->get_qty_refunded_for_item( $id );
			if ( $original !== floor( $original ) || $remaining !== floor( $remaining ) || $qty > $remaining || $remaining <= 0 ) {
				throw new Exception( 'Invalid return quantity.' );
			}
			$amount_left = max( 0, (float) $item->get_total() - (float) $o->get_total_refunded_for_item( $id ) );
			$ratio       = $qty / $remaining;
			$line_amount = self::money( $amount_left * $ratio );
			$taxes       = array();
			$t           = $item->get_taxes();
			foreach ( $t['total'] ?? array() as $rate => $value ) {
				$left           = max( 0, (float) $value - (float) $o->get_tax_refunded_for_item( $id, (int) $rate ) );
				$taxes[ $rate ] = self::money( $left * $ratio );
			}
			$product = $item->get_product();
			$reduced = (float) $item->get_meta( '_reduced_stock', true );
			if ( $a['restock'] && ( ! $product || ! $product->managing_stock() || $reduced < $qty || $product->is_virtual() || $product->is_downloadable() ) ) {
				throw new Exception( 'Selected item is not eligible for physical restock.' );
			}
			$before[ $id ] = array(
				'reduced'    => $reduced,
				'restocked'  => (float) $item->get_meta( '_restock_refunded_items', true ),
				'product_id' => $product ? $product->get_id() : null,
			);
			$lines[ $id ]  = array(
				'qty'          => $qty,
				'refund_total' => $line_amount,
				'refund_tax'   => $taxes,
			);
			$total        += (float) $line_amount + array_sum( array_map( 'floatval', $taxes ) );
		}
		ksort( $lines );
		ksort( $before );
		$amount = self::money( $total );
		if ( (float) $amount <= 0 || (float) $amount > (float) $state['remaining'] ) {
			throw new Exception( 'Quoted refund exceeds balance or is zero.' );
		}
		return array(
			'id'           => $o->get_id(),
			'currency'     => $state['currency'],
			'amount'       => $amount,
			'line_items'   => $lines,
			'restock'      => $a['restock'],
			'sha256'       => self::hash( array( $state, $lines, $before, $a['restock'] ) ),
			'order_sha256' => $state['sha256'],
			'stock_before' => $before,
		);
	}
	private static function item_refund_plan( $a ) {
		$q = self::item_quote( $a );
		if ( ! hash_equals( $q['sha256'], $a['expected_sha256'] ) || $q['amount'] !== self::money( $a['amount'] ) ) {
			throw new Exception( 'Refund quote changed; quote again.' );
		}
		if ( ( $a['confirmed'] ?? false ) !== true || ( $a['restock'] && ! $a['items_physically_returned'] ) ) {
			throw new Exception( 'Refund confirmation and physical return confirmation required.' );
		}
		$gateway = $a['mode'] === 'gateway';
		$base    = array_merge(
			$a,
			array(
				'expected_sha256'                 => $q['order_sha256'],
				'external_refund_confirmed'       => ! $gateway,
				'confirm_not_refunded_externally' => $gateway,
			)
		);
		self::validate_refund( $base, $gateway );
		return $q;
	}
	private static function validate_refund( $a, $gateway = false ) {
		$o = self::order( $a['id'] );
		$r = self::refund_data( $o );
		if ( ! hash_equals( $r['sha256'], $a['expected_sha256'] ) || ! $r['paid'] || ! in_array( $r['status'], array( 'processing', 'completed', 'on-hold' ), true ) ) {
			throw new Exception( 'Order changed or not eligible for refund.' );
		}
		if ( $gateway ) {
			if ( ! defined( 'WP_MCP_GATEWAY_REFUNDS_ENABLED' ) || WP_MCP_GATEWAY_REFUNDS_ENABLED !== true ) {
				throw new Exception( 'Automatic gateway refunds are disabled on this site.' );
			}
			if ( ( $a['confirm_not_refunded_externally'] ?? false ) !== true ) {
				throw new Exception( 'Confirm this amount has not already been refunded outside WooCommerce.' );
			}
			$gs = self::gateways();
			$g  = $gs[ $o->get_payment_method() ] ?? null;
			if ( ! $g || ! $g->supports( 'refunds' ) || trim( (string) $o->get_transaction_id() ) === '' ) {
				throw new Exception( 'Supported original gateway and transaction ID required.' );
			}
		} elseif ( ( $a['external_refund_confirmed'] ?? false ) !== true ) {
			throw new Exception( 'Confirm money was already returned outside WooCommerce.' );
		}
		$amount = self::money( $a['amount'] );
		if ( (float) $amount <= 0 || (float) $amount > (float) $r['remaining'] ) {
			throw new Exception( 'Refund exceeds remaining amount.' );
		}
		return array( $o, $amount );
	}
	private static function cost_product( $id ) {
		self::cap( 'edit_products' );
		$p = wc_get_product( $id );
		if ( ! $p || ! in_array( $p->get_type(), array( 'simple', 'variable', 'variation' ), true ) || ! current_user_can( 'edit_post', $id ) || ( $p->is_type( 'variation' ) && ! current_user_can( 'edit_post', $p->get_parent_id() ) ) ) {
			throw new Exception( 'Product unavailable.' );
		}
		$controller = '\Automattic\WooCommerce\Internal\CostOfGoodsSold\CostOfGoodsSoldController';
		if ( ! class_exists( $controller ) || ! function_exists( 'wc_get_container' ) || ! wc_get_container()->get( $controller )->feature_is_enabled() || ! is_callable( array( $p, 'get_cogs_value' ) ) || ! is_callable( array( $p, 'set_cogs_value' ) ) ) {
			throw new Exception( 'Enable the native WooCommerce Cost of Goods Sold feature first.' );
		}
		return $p;
	}
	private static function cost_data( $p ) {
		$r           = array(
			'id'                  => $p->get_id(),
			'type'                => $p->get_type(),
			'currency'            => get_woocommerce_currency(),
			'unit_cost'           => $p->get_cogs_value(),
			'effective_unit_cost' => $p->get_cogs_effective_value(),
		);
		$r['sha256'] = self::hash( $r );
		return $r;
	}
	private static function expense_key( $date ) {
		return 'wp_mcp_expenses_' . self::date( $date )->format( 'Ym' );}
	private static function expense_rows( $key ) {
		$r = WP_MCP_Lock::fresh_option( $key, array() );
		if ( ! is_array( $r ) || count( $r ) > 500 ) {
			throw new Exception( 'Expense ledger requires manual review.' );
		}
		return $r;
	}
	private static function expense_row( $r ) {
		$r['sha256'] = self::hash( $r );
		return $r;
	}
	private static function expense_read( $a ) {
		self::cap( 'view_woocommerce_reports' );
		$start = self::date( $a['from'] );
		$end   = self::date( $a['to'] );
		if ( $end < $start || $start->diff( $end )->days > 30 ) {
			throw new Exception( 'Maximum report period is 31 calendar days.' );
		}
		$month  = $start->modify( 'first day of this month' );
		$out    = array();
		$totals = array();
		while ( $month <= $end ) {
			foreach ( self::expense_rows( 'wp_mcp_expenses_' . $month->format( 'Ym' ) ) as $r ) {
				if ( $r['date'] < $a['from'] || $r['date'] > $a['to'] ) {
					continue;
				}
				$out[] = self::expense_row( $r );
				if ( $r['state'] === 'recorded' ) {
					$cur            = $r['currency'];
					$totals[ $cur ] = ( $totals[ $cur ] ?? 0 ) + (float) $r['amount'];
				}
			}
			$month = $month->modify( 'first day of next month' );
		}
		foreach ( $totals as &$v ) {
			$v = number_format( $v, 6, '.', '' );
		}unset( $v );
		return array(
			'from'          => $a['from'],
			'to'            => $a['to'],
			'entries'       => $out,
			'active_totals' => $totals,
			'basis'         => 'Manually entered operating expenses only; void entries retained; no bank or payment integration.',
		);
	}
	private static function expense_change( $n, $a, $write ) {
		self::cap( 'view_woocommerce_reports' );
		$key  = self::expense_key( $a['date'] );
		$rows = self::expense_rows( $key );
		$lock = $key . '_lock';
		if ( $write && ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Expense ledger busy.' );
		}
		try {
			if ( $write ) {
				$rows = self::expense_rows( $key );
			}
			if ( $n === 'wc_request_expense_record' ) {
				if ( self::date( $a['date'] ) > self::date( wp_date( 'Y-m-d' ) ) ) {
					throw new Exception( 'Expense date cannot be future.' );
				}
				if ( ! array_key_exists( $a['currency'], get_woocommerce_currencies() ) ) {
					throw new Exception( 'Unsupported currency.' );
				}
				$amount = wc_format_decimal( $a['amount'], 6 );
				if ( (float) $amount <= 0 ) {
					throw new Exception( 'Positive amount required.' );
				}
				$label = trim( sanitize_text_field( $a['label'] ) );
				if ( ! $label ) {
					throw new Exception( 'Label required.' );
				}
				foreach ( $rows as $r ) {
					if ( $r['state'] === 'recorded' && $r['reference'] === $a['reference'] ) {
						throw new Exception( 'Duplicate active expense reference in this month.' );
					}
				}
				if ( count( $rows ) >= 500 ) {
					throw new Exception( 'Monthly expense ledger capacity reached.' );
				}
				if ( ! $write ) {
					return;
				}
				$id = bin2hex( random_bytes( 16 ) );$r = array(
					'id'          => $id,
					'date'        => $a['date'],
					'currency'    => $a['currency'],
					'amount'      => $amount,
					'category'    => $a['category'],
					'label'       => $label,
					'reference'   => $a['reference'],
					'state'       => 'recorded',
					'recorded_by' => get_current_user_id(),
					'recorded_at' => gmdate( 'c' ),
				);
			} else {
				$id = $a['expense_id'];
				$r  = $rows[ $id ] ?? null;
				if ( ! $r || $r['date'] !== $a['date'] || $r['state'] !== 'recorded' || ! hash_equals( self::expense_row( $r )['sha256'], $a['expected_sha256'] ) ) {
					throw new Exception( 'Expense unavailable or changed.' );
				}
				$reason = trim( sanitize_text_field( $a['reason'] ) );
				if ( ! $reason ) {
					throw new Exception( 'Correction reason required.' );
				}
				if ( ! $write ) {
					return;
				}
				$r['state']       = 'voided';
				$r['void_reason'] = $reason;
				$r['voided_by']   = get_current_user_id();
				$r['voided_at']   = gmdate( 'c' );
			}
			$rows[ $id ] = $r;
			if ( ! update_option( $key, $rows, false ) ) {
				throw new Exception( 'Expense write failed.' );
			}
			$saved = self::expense_rows( $key );
			if ( ! isset( $saved[ $id ] ) || self::hash( $saved[ $id ] ) !== self::hash( $r ) ) {
				throw new Exception( 'Expense readback differs.' );
			}
			return self::expense_row( $saved[ $id ] );
		} finally {
			if ( $write ) {
				WP_MCP_Lock::release( $lock );
			}
		}
	}
	private static function financial_overview( $a ) {
		$sales      = self::report( $a );
		$expenses   = self::expense_read( $a );
		$out        = array();
		$currencies = array_unique( array_merge( array_keys( $sales['currencies'] ), array_keys( $expenses['active_totals'] ) ) );
		foreach ( $currencies as $cur ) {
			$g           = $sales['currencies'][ $cur ] ?? null;
			$expense     = (float) ( $expenses['active_totals'][ $cur ] ?? 0 );
			$complete    = $a['expenses_complete'] === true && $g && $g['paid_orders'] > 0 && $g['paid_orders'] === $g['cogs_covered_orders'] && (float) $g['refund_total'] === 0.0;
			$estimate    = $complete ? (float) $g['order_total'] - (float) $g['tax'] - (float) $g['recorded_cogs'] - $expense : null;
			$out[ $cur ] = array(
				'recorded_operating_expenses'      => number_format( $expense, 6, '.', '' ),
				'paid_orders'                      => $g['paid_orders'] ?? 0,
				'cost_covered_orders'              => $g['cogs_covered_orders'] ?? 0,
				'cohort_operating_result_estimate' => $estimate === null ? null : number_format( $estimate, 6, '.', '' ),
				'complete_input_declared'          => $a['expenses_complete'],
				'reason'                           => $complete ? 'Estimate: order totals excluding tax, less historical merchandise costs and declared recorded expenses.' : 'Unavailable: complete expenses must be declared and every paid order must have complete historical costs and no refunds.',
			);
		}
		return array(
			'sales'          => $sales,
			'expense_totals' => $expenses['active_totals'],
			'currencies'     => $out,
			'warning'        => 'Not net accounting profit or cashflow. Uses paid orders created in range, expenses dated in range and no refund adjustments for the estimate. Excludes unrecorded costs and other income, assets, liabilities, taxes on profit and settlement timing. No currency conversion.',
		);
	}
	private static function report( $a ) {
		self::cap( 'view_woocommerce_reports' );
		$from = self::date( $a['from'] );
		$to   = self::date( $a['to'] );
		if ( $to < $from || $from->diff( $to )->days > 30 ) {
			throw new Exception( 'Report range maximum 31 calendar days.' );
		}
		// Created-in-range paid-order cohort. Refunds recorded through today,
		// not cashflow by refund date. Never mix currencies.
		$q     = array(
			'type'         => 'shop_order',
			'date_created' => $from->getTimestamp() . '...' . $to->setTime( 23, 59, 59 )->getTimestamp(),
			'limit'        => 100,
			'page'         => 1,
			'paginate'     => true,
			'status'       => array_keys( wc_get_order_statuses() ),
		);
		$first = wc_get_orders( $q );
		if ( $first->total > 2000 ) {
			throw new Exception( 'More than 2000 orders; use shorter ranges.' );
		}
		$groups = array();
		$unpaid = 0;
		for ( $page = 1;$page <= max( 1, $first->max_num_pages );$page++ ) {
			$q['page'] = $page;
			$set       = $page === 1 ? $first : wc_get_orders( $q );
			foreach ( $set->orders as $o ) {
				if ( ! $o->get_date_paid() ) {
					$unpaid++;
					continue;}
				$cur = $o->get_currency();
				if ( ! isset( $groups[ $cur ] ) ) {
					$groups[ $cur ] = array(
						'paid_orders'                => 0,
						'order_total'                => 0.0,
						'refund_total'               => 0.0,
						'merchandise_after_discount' => 0.0,
						'shipping'                   => 0.0,
						'tax'                        => 0.0,
						'cogs_covered_orders'        => 0,
						'covered_merchandise'        => 0.0,
						'recorded_cogs'              => 0.0,
					);
				}
				$g =&$groups[ $cur ];
				$g['paid_orders']++;
				$g['order_total']  += (float) $o->get_total();
				$g['refund_total'] += (float) $o->get_total_refunded();
				$g['shipping']     += (float) $o->get_shipping_total();
				$g['tax']          += (float) $o->get_total_tax();
				$merch              = 0.0;
				$cost               = 0.0;
				$items              = $o->get_items( 'line_item' );
				$covered            = count( $items ) > 0 && (float) $o->get_total_refunded() === 0.0;
				foreach ( $items as $item ) {
					$merch    += (float) $item->get_total();
					$line_cost = is_callable( array( $item, 'get_cogs_value' ) ) ? (float) $item->get_cogs_value() : 0.0;
					if ( $line_cost <= 0 || $item->get_quantity() <= 0 ) {
						$covered = false;
					}
					$cost += $line_cost;
				}
				$g['merchandise_after_discount'] += $merch;
				// Require positive historical cost on EVERY merchandise line.
				// Do not assume missing or zero costs mean free inventory.
				if ( $covered ) {
					$g['cogs_covered_orders']++;
					$g['covered_merchandise'] += $merch;
					$g['recorded_cogs']       += $cost;}
				unset( $g );
			}
		}
		foreach ( $groups as &$g ) {
			$g['net_order_total_after_refunds'] = $g['order_total'] - $g['refund_total'];
			$g['covered_merchandise_margin']    = $g['cogs_covered_orders'] ? $g['covered_merchandise'] - $g['recorded_cogs'] : null;
			foreach ( $g as $k => $v ) {
				if ( is_float( $v ) ) {
					$g[ $k ] = number_format( $v, 6, '.', '' );
				}
			}
		}unset( $g );
		return array(
			'from'            => $a['from'],
			'to'              => $a['to'],
			'timezone'        => wp_timezone_string(),
			'basis'           => 'paid orders created in range; all recorded refunds as of report time; per currency',
			'unpaid_excluded' => $unpaid,
			'currencies'      => $groups,
			'profit_limit'    => 'Partial merchandise margin only for unrefunded orders with positive recorded native COGS on every merchandise line; zero or missing costs are excluded. Taxes, fees, shipping, overhead and payouts are not net profit.',
		);
	}
	private static function key( $id ) {
		return 'wp_mcp_commerce_' . $id;}
	private static function load( $id ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			throw new Exception( 'Invalid proposal.' );
		}
		$r = WP_MCP_Lock::fresh_option( self::key( $id ) );
		if ( ! is_array( $r ) || $r['uid'] !== get_current_user_id() ) {
			throw new Exception( 'Proposal unavailable.' );
		}return $r;
	}
	private static function summary( $r ) {
		$result = $r['result'] ?? null;
		if ( is_array( $result ) && isset( $result['error'] ) ) {
			$result['error'] = WP_MCP_Public_Error::text( $result['error'] );
		}
		return array(
			'proposal_id' => $r['id'],
			'kind'        => $r['kind'],
			'state'       => $r['state'] === 'pending' && $r['expires'] < time() ? 'expired' : $r['state'],
			'review_url'  => admin_url( 'options-general.php?page=wp-mcp-commerce&proposal_id=' . $r['id'] ),
			'result'      => $result,
		);
	}
	private static function stage( $n, $a ) {
		self::cap( 'manage_options' );
		// Validate on staging and again at approval; never perform a write here.
		self::apply( $n, $a, false );
		$id = bin2hex( random_bytes( 16 ) );$r = array(
			'id'      => $id,
			'uid'     => get_current_user_id(),
			'kind'    => $n,
			'args'    => $a,
			'expires' => time() + 1800,
			'state'   => 'pending',
		);
		if ( ! add_option( self::key( $id ), $r, '', false ) ) {
			throw new Exception( 'Cannot save proposal.' );
		}return self::summary( $r );
	}
	private static function apply( $n, $a, $write ) {
		self::cap( 'manage_woocommerce' );
		self::cap( 'manage_options' );
		if ( in_array( $n, array( 'wc_request_coupon_create', 'wc_request_coupon_update' ), true ) ) {
			self::cap( 'edit_shop_coupons' );
			self::cap( 'publish_shop_coupons' );
			if ( $n === 'wc_request_coupon_create' ) {
				if ( wc_get_coupon_id_by_code( $a['code'] ) ) {
					throw new Exception( 'Coupon code already exists.' );
				}$c = new WC_Coupon();
				$c->set_code( $a['code'] );
			} else {
				$c = self::coupon( $a['id'] );
				if ( ! current_user_can( 'edit_post', $c->get_id() ) || ! hash_equals( self::coupon_data( $c )['sha256'], $a['expected_sha256'] ) ) {
					throw new Exception( 'Coupon changed or access denied.' );
				}
			}
			self::coupon_patch( $c, $a );
			if ( ! $write ) {
				return;
			}
			$id = $c->save();
			return self::coupon_data( self::coupon( $id ) );
		}
		if ( $n === 'wc_request_coupon_expire' ) {
			self::cap( 'edit_shop_coupons' );
			self::cap( 'publish_shop_coupons' );
			$c = self::coupon( $a['id'] );
			if ( ! current_user_can( 'edit_post', $c->get_id() ) || ! hash_equals( self::coupon_data( $c )['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Coupon changed or access denied.' );
			}
			if ( ! $write ) {
				return;
			}
			$c->set_date_expires( time() - DAY_IN_SECONDS );
			$c->save();
			return self::coupon_data( self::coupon( $c->get_id() ) );
		}
		if ( in_array( $n, array( 'wc_request_expense_record', 'wc_request_expense_void' ), true ) ) {
			return self::expense_change( $n, $a, $write );
		}
		if ( $n === 'wc_request_product_cost' ) {
			$fn = function () use ( $a, $write ) {
				$p   = self::cost_product( $a['id'] );
				$old = self::cost_data( $p );
				if ( ! hash_equals( $old['sha256'], $a['expected_sha256'] ) ) {
					throw new Exception( 'Product cost or currency changed.' );
				}
				$amount = self::money( $a['cost'] );
				if ( (float) $amount <= 0 ) {
					throw new Exception( 'Positive cost required; zero or unknown cost needs manual review.' );
				}
				if ( ! $write ) {
					return;
				}
				$p->set_cogs_value( (float) $amount );
				$p->save();
				$r = self::cost_data( self::cost_product( $p->get_id() ) );
				if ( (float) $r['unit_cost'] !== (float) $amount ) {
					throw new Exception( 'Cost readback differs.' );
				}
				return $r;
			};
			return $write ? WP_MCP_Lock::product( $a['id'], $fn ) : $fn();
		}
		if ( $n === 'wc_request_shipping_zone' ) {
			$locations = self::location_plan( $a['locations'] );
			$name      = trim( sanitize_text_field( $a['name'] ) );
			if ( $name === '' ) {
				throw new Exception( 'Zone name required.' );
			}
			$z = isset( $a['id'] ) ? self::zone( $a['id'] ) : new WC_Shipping_Zone();
			if ( isset( $a['id'] ) && ( ! isset( $a['expected_sha256'] ) || ! hash_equals( self::zone_data( $z )['sha256'], $a['expected_sha256'] ) ) ) {
				throw new Exception( 'Zone changed.' );
			}
			if ( ! isset( $a['id'] ) ) {
				foreach ( WC_Shipping_Zones::get_zones() as $row ) {
					if ( $row['zone_name'] === $name ) {
						throw new Exception( 'Zone name already exists.' );
					}
				}
			}
			if ( ! $write ) {
				return;
			}
			if ( ! isset( $a['id'] ) ) {
				$max = 0;
				foreach ( WC_Shipping_Zones::get_zones() as $row ) {
					$max = max( $max, (int) $row['zone_order'] );
				}
				$z->set_zone_order( $max + 1 );
			}
			$z->set_zone_name( $name );
			$z->clear_locations();
			foreach ( $locations as $l ) {
				$z->add_location( $l['code'], $l['type'] );
			}
			$z->save();
			WC_Cache_Helper::get_transient_version( 'shipping', true );
			return self::zone_data( self::zone( $z->get_id() ) );
		}
		if ( $n === 'wc_request_shipping_method' ) {
			$z = self::zone( $a['zone_id'] );
			$m = null;
			if ( isset( $a['instance_id'] ) ) {
				$m = self::method( $z, $a['instance_id'] );
				if ( $m->id !== $a['method'] || empty( $a['expected_sha256'] ) || ! hash_equals( self::method_data( $m )['sha256'], $a['expected_sha256'] ) ) {
					throw new Exception( 'Shipping method changed.' );
				}
			} elseif ( ! isset( $a['title'] ) || ( $a['method'] !== 'free_shipping' && ! isset( $a['cost'] ) ) ) {
				throw new Exception( 'New method requires title and applicable cost.' );
			}
			if ( $a['method'] === 'free_shipping' && isset( $a['cost'] ) ) {
				throw new Exception( 'Free shipping has no flat cost.' );
			}
			if ( $a['method'] !== 'free_shipping' && isset( $a['free_shipping_minimum'] ) ) {
				throw new Exception( 'Minimum applies to free shipping only.' );
			}
			if ( $a['method'] === 'free_shipping' && ! $m && ! isset( $a['free_shipping_minimum'] ) ) {
				throw new Exception( 'Specify a minimum amount for free shipping, including zero for unconditional free shipping.' );
			}
			if ( ! $write ) {
				return;
			}
			// Use WooCommerce's own REST controller, scoped to this exact
			// shipping method and the two allowlisted settings.
			$route = '/wc/v3/shipping/zones/' . (int) $a['zone_id'] . '/methods' . ( $m ? '/' . (int) $m->instance_id : '' );
			$req   = new WP_REST_Request( $m ? 'PUT' : 'POST', $route );
			$body  = array( 'enabled' => $a['enabled'] );
			if ( ! $m ) {
				$body['method_id'] = $a['method'];
			}
			$settings = array();
			if ( isset( $a['cost'] ) ) {
				$settings['cost'] = self::money( $a['cost'] );
			}if ( isset( $a['title'] ) ) {
				$settings['title'] = sanitize_text_field( $a['title'] );
			}
			if ( isset( $a['free_shipping_minimum'] ) ) {
				$min                    = self::money( $a['free_shipping_minimum'] );
				$settings['requires']   = (float) $min > 0 ? 'min_amount' : '';
				$settings['min_amount'] = $min;}
			if ( $settings ) {
				$body['settings'] = $settings;
			}
			$req->set_body_params( $body );
			$res = rest_do_request( $req );
			if ( $res->is_error() ) {
				throw new Exception( 'Native commerce request failed; inspect before retrying.' );
			}
			$data = $res->get_data();
			$iid  = (int) ( $data['instance_id'] ?? $data['id'] ?? 0 );
			WC_Cache_Helper::get_transient_version( 'shipping', true );
			$result = self::method_data( self::method( self::zone( $a['zone_id'] ), $iid ) );
			if ( $result['enabled'] !== $a['enabled'] || ( isset( $a['cost'] ) && (float) $result['cost'] !== (float) self::money( $a['cost'] ) ) || ( isset( $a['title'] ) && $result['title'] !== sanitize_text_field( $a['title'] ) ) ) {
				throw new Exception( 'Shipping readback differs; inspect WooCommerce settings.' );
			}
			if ( isset( $a['free_shipping_minimum'] ) && ( (float) $result['minimum'] !== (float) self::money( $a['free_shipping_minimum'] ) || $result['requires'] !== ( (float) self::money( $a['free_shipping_minimum'] ) > 0 ? 'min_amount' : '' ) ) ) {
				throw new Exception( 'Free shipping readback differs.' );
			}
			return $result;
		}
		if ( $n === 'wc_request_gateway_public_settings' ) {
			list($g, $old) = self::public_gateway( $a['gateway_id'] );
			if ( ! hash_equals( $old['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Gateway settings changed.' );
			}
			$patch = array();foreach ( array( 'title', 'description' ) as $key ) {
				if ( isset( $a[ $key ] ) ) {
					if ( ! array_key_exists( $key, $old['fields'] ) ) {
						throw new Exception( 'Gateway field unavailable.' );
					}
					$patch[ $key ] = $key === 'title' ? trim( sanitize_text_field( $a[ $key ] ) ) : sanitize_textarea_field( $a[ $key ] );
					if ( $key === 'title' && $patch[ $key ] === '' ) {
						throw new Exception( 'Title must not be empty.' );
					}
				}
			}
			if ( ! $patch ) {
				throw new Exception( 'No changes requested.' );
			}
			if ( ! $write ) {
				return;
			}
			foreach ( $patch as $key => $value ) {
				if ( ! $g->update_option( $key, $value ) && $g->get_option( $key ) !== $value ) {
					throw new Exception( 'Gateway setting update failed.' );
				}
			}
			list($g, $result) = self::public_gateway( $a['gateway_id'] );
			foreach ( $patch as $key => $value ) {
				if ( ( $result['fields'][ $key ] ?? null ) !== $value ) {
					throw new Exception( 'Gateway readback differs.' );
				}
			}
			return $result;
		}
		if ( $n === 'wc_request_existing_shipping_toggle' ) {
			$z   = self::zone( $a['zone_id'] );
			$m   = self::method( $z, $a['instance_id'] );
			$old = self::method_data( $m );
			if ( ! hash_equals( $old['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Shipping method changed.' );
			}
			if ( ! $write ) {
				return;
			}
			$req = new WP_REST_Request( 'PUT', '/wc/v3/shipping/zones/' . (int) $a['zone_id'] . '/methods/' . (int) $m->instance_id );
			$req->set_body_params( array( 'enabled' => $a['enabled'] ) );
			$res = rest_do_request( $req );
			if ( $res->is_error() ) {
				throw new Exception( 'Native commerce request failed; inspect before retrying.' );
			}
			WC_Cache_Helper::get_transient_version( 'shipping', true );
			$result = self::method_data( self::method( self::zone( $a['zone_id'] ), $m->instance_id ) );
			if ( $result['enabled'] !== $a['enabled'] ) {
				throw new Exception( 'Shipping readback differs.' );
			}
			return $result;
		}
		if ( $n === 'wc_request_gateway_toggle' ) {
			$gs = self::gateways();
			$g  = $gs[ $a['gateway_id'] ] ?? null;
			if ( ! $g || ! hash_equals( self::gateway_data( $g )['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Gateway changed.' );
			}
			if ( ! $write ) {
				return;
			}
			$g->update_option( 'enabled', $a['enabled'] ? 'yes' : 'no' );
			$actual = $g->get_option( 'enabled' ) === 'yes';
			if ( $actual !== $a['enabled'] ) {
				throw new Exception( 'Gateway update verification failed.' );
			}
			return array(
				'id'      => $g->id,
				'enabled' => $actual,
				'note'    => 'Credentials not changed; checkout must be tested separately.',
			);
		}
		if ( in_array( $n, array( 'wc_request_manual_refund', 'wc_request_gateway_refund', 'wc_request_item_refund' ), true ) ) {
			$itemized = $n === 'wc_request_item_refund';
			$gateway  = $n === 'wc_request_gateway_refund' || ( $itemized && $a['mode'] === 'gateway' );
			$guard    = 'wp_mcp_refund_order_' . $a['id'];
			if ( ! $write ) {
				if ( WP_MCP_Lock::fresh_option( $guard, false ) !== false ) {
					throw new Exception( 'Previous refund requires reconciliation; review in WooCommerce.' );
				}if ( $itemized ) {
					self::item_refund_plan( $a );
				} else {
					self::validate_refund( $a, $gateway );
				}return;}
			if ( ! WP_MCP_Lock::acquire( $guard ) ) {
				throw new Exception( 'Another refund is executing or needs reconciliation.' );
			}
			$attempted = false;
			$success   = false;
			try {
				$quote = $itemized ? self::item_refund_plan( $a ) : null;
				if ( $itemized ) {
					$o      = self::order( $a['id'] );
					$amount = $quote['amount'];
				} else {
					list($o, $amount) = self::validate_refund( $a, $gateway );
				}
					$attempted = true;
					$refund    = wc_create_refund(
						array(
							'order_id'       => $o->get_id(),
							'amount'         => $amount,
							'reason'         => sanitize_text_field( $a['reason'] ),
							'refund_payment' => $gateway,
							'restock_items'  => $itemized && $a['restock'],
							'line_items'     => $itemized ? $quote['line_items'] : array(),
						)
					);
				if ( is_wp_error( $refund ) ) {
					throw new Exception( 'Refund operation failed; reconcile before retrying.' );
				}
				if ( ! $refund || ! $refund->get_id() ) {
					throw new Exception( 'Refund record missing.' );
				}
				if ( $gateway && ! $refund->get_refunded_payment() ) {
					throw new Exception( 'Gateway refund not confirmed.' );
				}
				$restock_verified = null;
				if ( $itemized && $a['restock'] ) {
					$fresh            = wc_get_order( $o->get_id() );
					$fresh_items      = $fresh->get_items( 'line_item' );
					$restock_verified = true;
					foreach ( $quote['line_items'] as $id => $line ) {
						$item = $fresh_items[ $id ] ?? null;
						if ( ! $item || (float) $item->get_meta( '_restock_refunded_items', true ) !== $quote['stock_before'][ $id ]['restocked'] + (float) $line['qty'] ) {
							$restock_verified = false;
						}
					}
					if ( ! $restock_verified ) {
						throw new Exception( 'Refund recorded but stock restoration could not be verified; reconcile manually.' );
					}
				}
				$success = true;
				return array(
					'refund_id'                       => $refund->get_id(),
					'recorded_amount'                 => $refund->get_amount(),
					'money_transferred'               => $gateway,
					'stock_changed_by_refund_request' => $restock_verified === true,
					'restock_verified'                => $restock_verified,
					'order'                           => self::refund_data( wc_get_order( $o->get_id() ) ),
					'note'                            => $gateway ? 'Gateway reported success; verify processor settlement separately.' : 'Recorded external refund only.',
				);
			} finally {
				// Keep guard on uncertain failure. No automated retry; reconcile
				// gateway and WooCommerce records before a human clears the guard.
				if ( ! $attempted || $success ) {
					WP_MCP_Lock::release( $guard );
				}
			}
		}
		throw new Exception( 'Unknown commerce proposal.' );
	}
	public static function dispatch( $n, $a ) {
		self::cap( 'manage_woocommerce' );
		switch ( $n ) {
			case 'wc_list_coupons':
				self::cap( 'edit_shop_coupons' );$q = get_posts(
					array(
						'post_type'      => 'shop_coupon',
						'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
						'posts_per_page' => 50,
						'paged'          => min( 10000, $a['page'] ?? 1 ),
						'fields'         => 'ids',
					)
				);
				$out                                = array();
				foreach ( $q as $id ) {
					if ( current_user_can( 'edit_post', $id ) ) {
						$out[] = self::coupon_data( self::coupon( $id ) );
					}
				}return $out;
			case 'wc_get_coupon':
				self::cap( 'edit_shop_coupons' );
				if ( ! current_user_can( 'edit_post', $a['id'] ) ) {
					throw new Exception( 'Permission denied.' );
				}return self::coupon_data( self::coupon( $a['id'] ) );
			case 'wc_get_product_cost':
				return self::cost_data( self::cost_product( $a['id'] ) );
			case 'wc_list_expenses':
				return self::expense_read( $a );
			case 'wc_financial_overview':
				return self::financial_overview( $a );
			case 'wc_sales_report':
				return self::report( $a );
			case 'wc_list_shipping_zones':
				return self::zones();
			case 'wc_get_gateway_public_settings':
				return self::public_gateway( $a['gateway_id'] )[1];
			case 'wc_list_payment_gateways':
				return array_values( array_map( array( __CLASS__, 'gateway_data' ), self::gateways() ) );
			case 'wc_quote_item_refund':
				return self::item_quote( $a );
			case 'wc_refund_status':
				return self::refund_data( self::order( $a['id'] ) );
			case 'wc_get_commerce_proposal':
				return self::summary( self::load( $a['proposal_id'] ) );
			default:
				if ( strpos( $n, 'wc_request_' ) === 0 ) {
					return self::stage( $n, $a );
				}throw new Exception( 'Unknown operation.' );
		}
	}
	public static function menu() {
		add_options_page( 'MCP Commerce', 'MCP عملیات فروشگاه', 'manage_options', 'wp-mcp-commerce', array( __CLASS__, 'page' ) );}
	public static function page() {
		try {
			$r = self::load( isset( $_GET['proposal_id'] ) && is_string( $_GET['proposal_id'] ) ? wp_unslash( $_GET['proposal_id'] ) : '' );
			$s = self::summary( $r );} catch ( Throwable $e ) {
			echo '<div class="wrap">Open the proposal review link.</div>';
			return;}
			echo '<div class="wrap" dir="rtl"><h1>تأیید عملیات فروشگاه</h1><p>وضعیت: ' . esc_html( $s['state'] ) . '</p><pre dir="ltr">' . esc_html(
				wp_json_encode(
					array(
						'operation' => $r['kind'],
						'arguments' => $r['args'],
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
				)
			) . '</pre>';
		if ( $r['kind'] === 'wc_request_manual_refund' ) {
			echo '<p>این عملیات فقط ثبت بازپرداختی است که قبلاً خارج از ووکامرس انجام شده. هیچ مبلغی انتقال داده نمی‌شود.</p>';
		}
		if ( $r['kind'] === 'wc_request_item_refund' ) {
			echo '<p>مرجوعی اقلام: مبلغ محاسبه‌شده، وضعیت بازپرداخت قبلی و تحویل فیزیکی کالا را بررسی کنید. حالت gateway درخواست واقعی به درگاه می‌فرستد؛ حالت manual فقط ثبت مبلغی است که قبلاً برگشته است.</p>';
		}
		if ( $r['kind'] === 'wc_request_gateway_refund' ) {
			echo '<p>توجه: این عملیات درخواست واقعی بازپرداخت وجه به درگاه پرداخت ارسال می‌کند. ابتدا مبلغ، تراکنش و بازپرداخت‌های قبلی را بررسی کنید. در صورت خطای نامشخص تکرار نکنید.</p>';
		}
		if ( $s['state'] === 'pending' ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_commerce_review"><input type="hidden" name="id" value="' . esc_attr( $r['id'] ) . '">';
			wp_nonce_field( 'mcp_commerce_' . $r['id'] );
			WP_MCP_Step_Up::field();
			echo '<button class="button button-primary" name="decision" value="approve">تأیید</button> <button class="button" name="decision" value="deny">رد</button></form>';}
		echo '</div>';
	}
	private static function decide( $id, $decision ) {
		self::cap( 'manage_options' );
		self::cap( 'manage_woocommerce' );
		$r    = self::load( $id );
		$lock = self::key( $id ) . '_lock';
		if ( ! WP_MCP_Lock::acquire( $lock ) ) {
			throw new Exception( 'Proposal busy or already attempted.' );
		}
		try {
			$r      = self::load( $id );
			$before = $r;
			if ( $r['state'] !== 'pending' || $r['expires'] < time() ) {
				throw new Exception( 'Proposal expired or handled.' );
			}
			if ( $decision === 'deny' ) {
				$r['state'] = 'denied';
				WP_MCP_Lock::transition( self::key( $id ), $before, $r );
				return self::summary( $r );}
			if ( $decision !== 'approve' ) {
				throw new Exception( 'Invalid decision.' );
			}
			// Revalidate all provider inputs before entering the write phase.
			// Failure here means no MCP write method was invoked. The write
			// phase revalidates again; any later exception stays uncertain.
			try {
				self::apply( $r['kind'], $r['args'], false );} catch ( Throwable $e ) {
				$r['state'] = 'failed';$r['result'] = array(
					'error'             => WP_MCP_Public_Error::message( $e ),
					'write_not_started' => true,
					'failure_stage'     => 'preflight',
				);
				WP_MCP_Lock::transition( self::key( $id ), $before, $r );
				WP_MCP_Admin_Tools::log( 'review_' . $r['kind'], false );
				return self::summary( $r );
				}
				// Persist executing before effects. No automatic replay after crash.
				$r['state'] = 'executing';
				WP_MCP_Lock::transition( self::key( $id ), $before, $r );
				$executing = $r;
				try {
					$r['result'] = self::apply( $r['kind'], $r['args'], true );
					$r['state']  = 'applied';} catch ( Throwable $e ) {
								$r['state'] = 'needs_review';$r['result'] = array(
									'error' => WP_MCP_Public_Error::message( $e ),
									'note'  => 'An effect may have occurred; inspect before retry.',
								);}
					WP_MCP_Lock::transition( self::key( $id ), $executing, $r );
					WP_MCP_Admin_Tools::log( 'review_' . $r['kind'], $r['state'] === 'applied' );
					return self::summary( $r );
		} finally {
			WP_MCP_Lock::release( $lock );}
	}
	public static function review() {
		try {
			$id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? wp_unslash( $_POST['id'] ) : '';
			check_admin_referer( 'mcp_commerce_' . $id );
			$decision = isset( $_POST['decision'] ) && is_string( $_POST['decision'] ) ? wp_unslash( $_POST['decision'] ) : '';
			if ( ! in_array( $decision, array( 'approve', 'deny' ), true ) ) {
				throw new Exception( 'Invalid decision.' );
			}
			if ( 'approve' === $decision ) {
				WP_MCP_Step_Up::require_code();
			}
			self::decide( $id, $decision );
			wp_safe_redirect( admin_url( 'options-general.php?page=wp-mcp-commerce&proposal_id=' . $id ) );
			exit;} catch ( Throwable $e ) {
			wp_die( esc_html( WP_MCP_Public_Error::message( $e ) ), '', array( 'response' => 409 ) );}
	}
	public static function cleanup() {
		WP_MCP_Lock::maintenance(
			'commerce_cleanup',
			function () {
				global $wpdb;
				$cursor = max( 0, (int) WP_MCP_Lock::fresh_option( 'wp_mcp_commerce_cleanup_cursor', 0 ) );
				$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT option_id,option_name FROM {$wpdb->options} WHERE option_id>%d AND option_name LIKE %s ORDER BY option_id ASC LIMIT 500", $cursor, $wpdb->esc_like( 'wp_mcp_commerce_' ) . '%' ), ARRAY_A );
				if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
					return;
				}
				foreach ( $rows as $row ) {
					$cursor = (int) $row['option_id'];
					$k      = $row['option_name'];
					if ( ! preg_match( '/^wp_mcp_commerce_[a-f0-9]{32}$/D', $k ) || ! WP_MCP_Lock::acquire( $k . '_lock' ) ) {
						continue;
					}
					try {
						$r = WP_MCP_Lock::fresh_option( $k );
						if ( is_array( $r ) && max( (int) ( $r['expires'] ?? 0 ), (int) ( $r['reconciled_at'] ?? 0 ) ) < time() - 30 * DAY_IN_SECONDS && in_array( $r['state'] ?? '', array( 'pending', 'denied', 'applied', 'reconciled', 'failed' ), true ) ) {
							delete_option( $k );
						}
					} finally {
						WP_MCP_Lock::release( $k . '_lock' );}
				}
				update_option( 'wp_mcp_commerce_cleanup_cursor', count( $rows ) < 500 ? 0 : $cursor, false );
			}
		);
	}
}
