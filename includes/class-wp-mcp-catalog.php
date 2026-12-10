<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Native WooCommerce catalog operations. No arbitrary metadata or taxonomy writes. */
final class WP_MCP_Catalog {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return array();
		}
		$id     = array(
			'type'    => 'integer',
			'minimum' => 1,
		);$txt  = array(
			'type'      => 'string',
			'minLength' => 1,
			'maxLength' => 180,
		);
		$ids    = array(
			'type'        => 'array',
			'items'       => $id,
			'minItems'    => 1,
			'maxItems'    => 50,
			'uniqueItems' => true,
		);
		$price  = array(
			'type'    => 'string',
			'pattern' => '^[0-9]{1,14}(\.[0-9]{1,6})?$',
		);
		$attr   = self::schema(
			array(
				'attribute_id' => $id,
				'term_ids'     => $ids,
			),
			array( 'attribute_id', 'term_ids' )
		);
		$choice = self::schema(
			array(
				'attribute_id' => $id,
				'term_id'      => $id,
				'local_name'   => $txt,
				'local_value'  => $txt,
			)
		);
		$local  = self::schema(
			array(
				'name'   => $txt,
				'values' => array(
					'type'        => 'array',
					'items'       => $txt,
					'minItems'    => 1,
					'maxItems'    => 50,
					'uniqueItems' => true,
				),
			),
			array( 'name', 'values' )
		);
		$v      = self::schema(
			array(
				'attributes'    => array(
					'type'     => 'array',
					'items'    => $choice,
					'minItems' => 1,
					'maxItems' => 8,
				),
				'sku'           => $txt,
				'regular_price' => $price,
				'sale_price'    => $price,
				'quantity'      => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 1000000000,
				),
			),
			array( 'attributes', 'regular_price' )
		);
		return array(
			array(
				'wc_extend_local_variable_options',
				'Extend existing local variation attributes, preserving exact stored names and values. New dimensions only on a parent without variations.',
				self::schema(
					array(
						'id'              => $id,
						'expected_sha256' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}$',
						),
						'attributes'      => array(
							'type'     => 'array',
							'items'    => $local,
							'minItems' => 1,
							'maxItems' => 8,
						),
					),
					array( 'id', 'expected_sha256', 'attributes' )
				),
				false,
			),
			array( 'wc_list_attributes', 'List global attributes and taxonomy names.', self::schema( array() ), true ),
			array(
				'wc_list_attribute_terms',
				'List terms of a global product attribute.',
				self::schema(
					array(
						'attribute_id' => $id,
						'page'         => $id,
					),
					array( 'attribute_id' )
				),
				true,
			),
			array(
				'wc_create_attribute',
				'Create a global product attribute; taxonomy becomes available on next request.',
				self::schema(
					array(
						'name' => $txt,
						'slug' => array(
							'type'    => 'string',
							'pattern' => '^[a-z0-9][a-z0-9-]{0,26}$',
						),
					),
					array( 'name', 'slug' )
				),
				false,
			),
			array(
				'wc_update_attribute_label',
				'Rename an existing global attribute without changing its taxonomy slug.',
				self::schema(
					array(
						'attribute_id' => $id,
						'name'         => $txt,
					),
					array( 'attribute_id', 'name' )
				),
				false,
			),
			array(
				'wc_create_attribute_term',
				'Create a color, size or other term of a registered global attribute.',
				self::schema(
					array(
						'attribute_id' => $id,
						'name'         => $txt,
						'slug'         => array(
							'type'    => 'string',
							'pattern' => '^[a-z0-9][a-z0-9-]{0,80}$',
						),
					),
					array( 'attribute_id', 'name' )
				),
				false,
			),
			array(
				'wc_update_attribute_term_label',
				'Rename a term without changing its slug or variation identity.',
				self::schema(
					array(
						'attribute_id' => $id,
						'term_id'      => $id,
						'name'         => $txt,
					),
					array( 'attribute_id', 'term_id', 'name' )
				),
				false,
			),
			array(
				'wc_create_product_category',
				'Create a product category with an optional existing parent.',
				self::schema(
					array(
						'name'        => $txt,
						'parent_id'   => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'description' => array(
							'type'      => 'string',
							'maxLength' => 4000,
						),
					),
					array( 'name' )
				),
				false,
			),
			array(
				'wc_update_product_category',
				'Update name, description or thumbnail of an existing product category; no slug changes or moves.',
				self::schema(
					array(
						'id'          => $id,
						'name'        => $txt,
						'description' => array(
							'type'      => 'string',
							'maxLength' => 4000,
						),
						'image_id'    => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
					),
					array( 'id' )
				),
				false,
			),
			array(
				'wc_create_variable_product',
				'Create a draft variable product using global attributes, local attributes, or both.',
				self::schema(
					array(
						'name'             => $txt,
						'sku'              => $txt,
						'category_ids'     => $ids,
						'attributes'       => array(
							'type'     => 'array',
							'items'    => $attr,
							'minItems' => 1,
							'maxItems' => 8,
						),
						'local_attributes' => array(
							'type'     => 'array',
							'items'    => $local,
							'minItems' => 1,
							'maxItems' => 8,
						),
					),
					array( 'name' )
				),
				false,
			),
			array( 'wc_get_variable_options', 'Read parent attributes, variation usage and hash; global and local attributes are distinguished.', self::schema( array( 'id' => $id ), array( 'id' ) ), true ),
			array(
				'wc_extend_variable_options',
				'Add existing global color/size terms without removing existing values or variations. Requires expected layout hash.',
				self::schema(
					array(
						'id'              => $id,
						'expected_sha256' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}$',
						),
						'attributes'      => array(
							'type'     => 'array',
							'items'    => $attr,
							'minItems' => 1,
							'maxItems' => 8,
						),
					),
					array( 'id', 'expected_sha256', 'attributes' )
				),
				false,
			),
			array(
				'wc_create_variations',
				'Create explicit unique combinations, up to 30. Never overwrite an existing variation. Independent stock only if parent does not manage stock.',
				self::schema(
					array(
						'id'              => $id,
						'expected_sha256' => array(
							'type'    => 'string',
							'pattern' => '^[a-f0-9]{64}$',
						),
						'variations'      => array(
							'type'     => 'array',
							'items'    => $v,
							'minItems' => 1,
							'maxItems' => 30,
						),
					),
					array( 'id', 'expected_sha256', 'variations' )
				),
				false,
			),
			array( 'wc_duplicate_product', 'Duplicate simple or variable catalog product into a new draft using WooCommerce native duplication. Does not publish.', self::schema( array( 'id' => $id ), array( 'id' ) ), false ),
		);
	}
	public static function find( $n ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $n ) {
				return $d;
			}
		}return null;}
	private static function cap( $c, $id = null ) {
		if ( ! ( $id === null ? current_user_can( $c ) : current_user_can( $c, $id ) ) ) {
			throw new Exception( 'Permission denied.' );
		}}
	private static function checked( $r ) {
		if ( is_wp_error( $r ) ) {
			throw new Exception( 'Catalog provider operation failed.' );
		}return $r;}
	private static function label( $s ) {
		$v = trim( sanitize_text_field( $s ) );
		if ( $v === '' ) {
			throw new Exception( 'Empty name.' );
		}return $v;}
	private static function taxonomy( $id ) {
		$a = wc_get_attribute( $id );
		if ( ! $a || ! taxonomy_exists( $a->slug ) ) {
			throw new Exception( 'Attribute unavailable; after creating an attribute start a new request.' );
		}
		return $a->slug;
	}
	private static function term( $id, $tax ) {
		$t = get_term( $id, $tax );
		if ( ! $t || is_wp_error( $t ) ) {
			throw new Exception( 'Invalid global term.' );
		}return $t;}
	private static function term_data( $t ) {
		return array(
			'id'     => (int) $t->term_id,
			'name'   => $t->name,
			'slug'   => $t->slug,
			'parent' => (int) $t->parent,
		);}
	private static function parent( $id ) {
		$p = wc_get_product( $id );
		if ( ! $p || ! $p->is_type( 'variable' ) || ! in_array( $p->get_status(), array( 'draft', 'publish', 'pending', 'private' ), true ) ) {
			throw new Exception( 'Variable parent required.' );
		}self::cap( 'edit_post', $id );
		return $p;}
	private static function options( $p ) {
		$attrs = array();
		foreach ( $p->get_attributes() as $a ) {
			$attrs[] = array(
				'id'        => $a->get_id(),
				'name'      => $a->get_name(),
				'options'   => $a->get_options(),
				'variation' => $a->get_variation(),
				'taxonomy'  => $a->is_taxonomy(),
			);
		}
		$children = $p->get_children();
		sort( $children );
		// Include actual child combinations (not merely IDs) in stale-state fingerprint.
		if ( count( $children ) > 1000 ) {
			throw new Exception( 'Parent exceeds 1000 variation safety limit.' );
		}
		$combinations = array();
		$seen = array();
		foreach ( $children as $id ) {
			$id = (int) $id;
			if ( $id < 1 || isset( $seen[ $id ] ) ) {
				throw new WP_MCP_Public_Error( 'Invalid or duplicate variation identity.' );
			}
			$seen[ $id ] = true;
			self::cap( 'edit_post', $id );
			$v = wc_get_product( $id );
			if ( ! $v instanceof WC_Product_Variation || $v->get_parent_id() !== $p->get_id() ) {
				throw new WP_MCP_Public_Error( 'Variation set changed; read again.' );
			}
			$a = $v->get_attributes();
			ksort( $a );
			$combinations[] = array( 'id' => $id, 'attributes' => $a );
		}
		$r           = array(
			'id'              => $p->get_id(),
			'status'          => $p->get_status(),
			'manage_stock'    => $p->get_manage_stock(),
			'attributes'      => $attrs,
			'variation_count' => count( $children ),
			'variations'      => $combinations,
		);
		$r['sha256'] = hash( 'sha256', wp_json_encode( $r ) );
		return $r;
	}
	private static function attrs( $spec, $existing = array() ) {
		$seen = array();
		foreach ( $spec as $row ) {
			$id  = (int) $row['attribute_id'];
			$tax = self::taxonomy( $id );
			if ( isset( $seen[ $tax ] ) ) {
				throw new Exception( 'Duplicate attribute.' );
			}
			$seen[ $tax ] = true;
			$terms        = array();
			foreach ( $row['term_ids'] as $tid ) {
				$terms[] = (int) self::term( $tid, $tax )->term_id;
			}
			if ( isset( $existing[ $tax ] ) ) {
				$a = $existing[ $tax ];
				if ( ! $a->is_taxonomy() || ! $a->get_variation() ) {
					throw new Exception( 'Existing non-variation attribute cannot be converted automatically.' );
				}
				$a = clone $a;
				$a->set_options( array_values( array_unique( array_merge( $a->get_options(), $terms ) ) ) );
			} else {
				$a = new WC_Product_Attribute();
				$a->set_id( $id );
				$a->set_name( $tax );
				$a->set_options( $terms );
				$a->set_position( count( $existing ) );
				$a->set_visible( true );
				$a->set_variation( true );
			}
			$existing[ $tax ] = $a;
		}
		return $existing;
	}
	private static function local_attrs( $specs, $existing = array(), $variation_count = 0 ) {
		$seen = array();
		foreach ( $specs as $spec ) {
			$name = self::label( $spec['name'] );
			$key  = sanitize_title( $name );
			if ( ! $key || strpos( $key, 'pa_' ) === 0 || isset( $seen[ $key ] ) ) {
				throw new Exception( 'Invalid or duplicate local attribute name.' );
			}
			$seen[ $key ] = true;
			$values       = array();
			foreach ( $spec['values'] as $value ) {
				$v = self::label( $value );
				if ( strpos( $v, '|' ) !== false || strpbrk( $v, "\r\n" ) !== false ) {
					throw new Exception( 'Local option cannot contain a separator.' );
				}$values[] = $v;}
			if ( isset( $existing[ $key ] ) ) {
				$attr = clone $existing[ $key ];
				if ( $attr->is_taxonomy() || ! $attr->get_variation() || $attr->get_name() !== $name ) {
					throw new Exception( 'Existing attribute identity must be preserved.' );
				}
				$values = array_values( array_unique( array_merge( $attr->get_options(), $values ) ) );
			} else {
				if ( $variation_count ) {
					throw new Exception( 'New dimensions require manual migration of existing variations.' );
				}
				$attr = new WC_Product_Attribute();
				$attr->set_id( 0 );
				$attr->set_name( $name );
				$attr->set_position( count( $existing ) );
				$attr->set_visible( true );
				$attr->set_variation( true );
			}
			// Do not create two values that WooCommerce may normalize to
			// the same slug, especially on legacy stores.
			$slugs = array_map( 'sanitize_title', $values );
			if ( count( $slugs ) !== count( array_unique( $slugs ) ) ) {
				throw new Exception( 'Ambiguous local option values.' );
			}
			$attr->set_options( $values );
			$existing[ $key ] = $attr;
		}
		if ( count( $existing ) > 8 ) {
			throw new Exception( 'Maximum eight attribute dimensions.' );
		}
		return $existing;
	}
	private static function locked( $id, $callback ) {
		return WP_MCP_Lock::product( $id, $callback );
	}
	private static function variations( $p, $rows, $old ) {
		$active = array();foreach ( $p->get_attributes() as $a ) {
			if ( $a->get_variation() ) {
				$key = $a->is_taxonomy() ? 'global:' . $a->get_id() : 'local:' . sanitize_title( $a->get_name() );
				if ( isset( $active[ $key ] ) ) {
					throw new Exception( 'Duplicate variation dimension.' );
				}$active[ $key ] = $a;
			}
		}
		if ( ! $active ) {
			throw new Exception( 'No variation attributes.' );
		}
		// The caller already obtained the complete fingerprint under the
		// product-family lock. Avoid hydrating every child a second time.
		if ( $old['variation_count'] + count( $rows ) > 1000 ) {
			throw new WP_MCP_Public_Error( 'Resulting parent would exceed the 1000 variation safety limit.' );
		}
		$plans = array();
		$keys  = array();
		$skus  = array();
		foreach ( $rows as $r ) {
			$map  = array();
			$seen = array();
			foreach ( $r['attributes'] as $c ) {
				if ( isset( $c['attribute_id'], $c['term_id'] ) && ! isset( $c['local_name'] ) && ! isset( $c['local_value'] ) ) {
					$key = 'global:' . $c['attribute_id'];
					$a   = $active[ $key ] ?? null;
					if ( ! $a || ! in_array( (int) $c['term_id'], array_map( 'intval', $a->get_options() ), true ) ) {
						throw new Exception( 'Invalid global term.' );
					}
					$value = self::term( $c['term_id'], $a->get_name() )->slug;
				} elseif ( isset( $c['local_name'], $c['local_value'] ) && ! isset( $c['attribute_id'] ) && ! isset( $c['term_id'] ) ) {
					$key = 'local:' . sanitize_title( $c['local_name'] );
					$a   = $active[ $key ] ?? null;
					if ( ! $a || $a->get_name() !== $c['local_name'] || ! in_array( $c['local_value'], $a->get_options(), true ) ) {
						throw new Exception( 'Use the exact existing local attribute name and value.' );
					}
					$value = $c['local_value'];
				} else {
					throw new Exception( 'Supply either global attribute_id and term_id or local_name and local_value.' );
				}
				if ( isset( $seen[ $key ] ) ) {
					throw new Exception( 'Duplicate variation dimension.' );
				}
				$seen[ $key ]                            = true;
				$dimension = sanitize_title( $a->get_name() );
				if ( array_key_exists( $dimension, $map ) ) {
					throw new WP_MCP_Public_Error( 'Variation dimension key collision.' );
				}
				$map[ $dimension ] = $value;
			}
			if ( count( $map ) !== count( $active ) ) {
				throw new Exception( 'Specify every variation attribute.' );
			}
			ksort( $map );
			$key = wp_json_encode( $map );
			if ( isset( $keys[ $key ] ) ) {
				throw new Exception( 'Duplicate combination in request.' );
			}$keys[ $key ] = true;
			foreach ( $old['variations'] as $v ) {
				$match = true;foreach ( $map as $tax => $slug ) {
					$existing = $v['attributes'][ $tax ] ?? '';if ( $existing !== '' && $existing !== $slug ) {
						$match = false;
						break;}
				}
				if ( $match ) {
					throw new Exception( 'Existing variation overlaps requested combination.' );
				}
			}
			if ( isset( $r['quantity'] ) && $p->get_manage_stock() ) {
				throw new Exception( 'Parent-managed stock; independent quantity forbidden.' );
			}
			if ( isset( $r['sku'] ) ) {
				$sku = self::label( $r['sku'] );
				if ( wc_get_product_id_by_sku( $sku ) || isset( $skus[ strtolower( $sku ) ] ) ) {
					throw new Exception( 'Duplicate SKU.' );
				}$skus[ strtolower( $sku ) ] = true;}
			$reg  = wc_format_decimal( $r['regular_price'], wc_get_price_decimals() );
			$sale = isset( $r['sale_price'] ) ? wc_format_decimal( $r['sale_price'], wc_get_price_decimals() ) : '';
			if ( $sale !== '' && (float) $sale >= (float) $reg ) {
				throw new Exception( 'Sale price must be below regular.' );
			}
			$plans[] = array( $r, $map, $reg, $sale );
		}
		$created = array();
		$out = array();
		try {
			foreach ( $plans as $plan ) {
				list($r, $map, $reg, $sale) = $plan;
				$v                          = new WC_Product_Variation();
				$v->set_parent_id( $p->get_id() );
				$v->set_status( 'publish' );
				$v->set_attributes( $map );
				$v->set_regular_price( $reg );
				$v->set_sale_price( $sale );
				$v->set_price( $sale !== '' ? $sale : $reg );
				if ( isset( $r['sku'] ) ) {
					$v->set_sku( self::label( $r['sku'] ) );
				}
				if ( isset( $r['quantity'] ) ) {
					$v->set_manage_stock( true );
					$v->set_stock_quantity( $r['quantity'] );
					$v->set_stock_status( $r['quantity'] > 0 ? 'instock' : 'outofstock' );}
				$id = $v->save();
				if ( ! $id ) {
					throw new Exception( 'Variation save failed.' );
				}
				$created[] = $id;
				clean_post_cache( $id );
				$stored = wc_get_product( $id );
				if ( ! $stored instanceof WC_Product_Variation || $stored->get_parent_id() !== $p->get_id() || 'publish' !== $stored->get_status() ) {
					throw new WP_MCP_Public_Error( 'New variation identity could not be verified; inspect before retrying.' );
				}
				$actual = $stored->get_attributes( 'edit' );
				ksort( $actual );
				if ( $actual !== $map || (float) $stored->get_regular_price( 'edit' ) !== (float) $reg || ( '' === $sale ? '' !== $stored->get_sale_price( 'edit' ) : (float) $stored->get_sale_price( 'edit' ) !== (float) $sale ) || ( isset( $r['sku'] ) && self::label( $r['sku'] ) !== $stored->get_sku( 'edit' ) ) ) {
					throw new WP_MCP_Public_Error( 'New variation fields differ from the requested fields; inspect before retrying.' );
				}
				$observed_quantity = $stored->get_stock_quantity( 'edit' );
				$out[] = array(
					'id' => $id,
					'attributes' => $actual,
					'regular_price' => $stored->get_regular_price( 'edit' ),
					'sale_price' => $stored->get_sale_price( 'edit' ),
					'quantity' => $observed_quantity,
					'requested_quantity' => $r['quantity'] ?? null,
					'quantity_matches_requested' => isset( $r['quantity'] ) ? $stored->get_manage_stock( 'edit' ) && null !== $observed_quantity && (float) $observed_quantity === (float) $r['quantity'] : null,
				);
				if ( isset( $r['quantity'] ) && ! $out[ count( $out ) - 1 ]['quantity_matches_requested'] ) {
					throw new WP_MCP_Public_Error( 'Initial stock differs from requested stock; concurrent sale or provider change possible. Inspect before retrying.' );
				}
			}
		} catch ( Throwable $e ) {
			// Do not delete saved variations on a live shop: a concurrent order
			// could already reference them. Report exact partial progress instead.
			WC_Product_Variable::sync( $p->get_id() );
			wc_delete_product_transients( $p->get_id() );
			return array(
				'state'       => 'partial_failure',
				'created_ids' => $created,
				'verified_rows' => $out,
				'error'       => WP_MCP_Public_Error::message( $e ),
				'parent_id'   => $p->get_id(),
			);
		}
		WC_Product_Variable::sync( $p->get_id() );
		wc_delete_product_transients( $p->get_id() );
		return array(
			'state'     => 'completed',
			'parent_id' => $p->get_id(),
			'created'   => $out,
			'currency'  => get_woocommerce_currency(),
		);
	}
	public static function dispatch( $n, $a ) {
		self::cap( 'edit_products' );
		if ( $n === 'wc_list_attributes' ) {
			return array_map(
				function ( $v ) {
					return array(
						'id'       => (int) $v->attribute_id,
						'name'     => $v->attribute_label,
						'taxonomy' => wc_attribute_taxonomy_name( $v->attribute_name ),
					);},
				array_values( wc_get_attribute_taxonomies() )
			);
		}
		if ( $n === 'wc_list_attribute_terms' ) {
			$tax = self::taxonomy( $a['attribute_id'] );$terms = self::checked(
				get_terms(
					array(
						'taxonomy'   => $tax,
						'hide_empty' => false,
						'number'     => 50,
						'offset'     => 50 * ( min( 10000, $a['page'] ?? 1 ) - 1 ),
					)
				)
			);
			return array_map( array( __CLASS__, 'term_data' ), $terms );
		}
		if ( in_array( $n, array( 'wc_create_attribute', 'wc_update_attribute_label' ), true ) ) {
			self::cap( 'manage_woocommerce' );
			self::cap( 'manage_product_terms' );
			if ( $n === 'wc_create_attribute' ) {
				$id = self::checked(
					wc_create_attribute(
						array(
							'name'         => self::label( $a['name'] ),
							'slug'         => $a['slug'],
							'type'         => 'select',
							'order_by'     => 'menu_order',
							'has_archives' => false,
						)
					)
				);
				return array(
					'id'                 => $id,
					'taxonomy'           => wc_attribute_taxonomy_name( $a['slug'] ),
					'ready_next_request' => true,
				);
			}
			$old = wc_get_attribute( $a['attribute_id'] );
			if ( ! $old ) {
				throw new Exception( 'Attribute not found.' );
			}
			$id = self::checked(
				wc_update_attribute(
					$a['attribute_id'],
					array(
						'name'         => self::label( $a['name'] ),
						'slug'         => substr( $old->slug, 3 ),
						'type'         => $old->type,
						'order_by'     => $old->order_by,
						'has_archives' => $old->has_archives,
					)
				)
			);
			return array(
				'id'   => $id,
				'name' => wc_get_attribute( $id )->name,
			);
		}
		if ( in_array( $n, array( 'wc_create_attribute_term', 'wc_update_attribute_term_label', 'wc_create_product_category', 'wc_update_product_category' ), true ) ) {
			self::cap( 'manage_product_terms' );
			self::cap( 'edit_product_terms' );
			$category = strpos( $n, 'product_category' ) !== false;
			$tax      = $category ? 'product_cat' : self::taxonomy( $a['attribute_id'] );
			if ( strpos( $n, 'create' ) !== false ) {
				$args = array();
				if ( isset( $a['slug'] ) ) {
					$args['slug'] = $a['slug'];
				}
				if ( $category ) {
					$args['parent'] = (int) ( $a['parent_id'] ?? 0 );
					if ( $args['parent'] ) {
						self::term( $args['parent'], $tax );
					}$args['description'] = sanitize_textarea_field( $a['description'] ?? '' );}
				$r = self::checked( wp_insert_term( self::label( $a['name'] ), $tax, $args ) );
				return self::term_data( self::term( $r['term_id'], $tax ) );
			}
			$id = $category ? $a['id'] : $a['term_id'];
			self::term( $id, $tax );
			$args = array();
			if ( isset( $a['name'] ) ) {
				$args['name'] = self::label( $a['name'] );
			}
			if ( $category && isset( $a['description'] ) ) {
				$args['description'] = sanitize_textarea_field( $a['description'] );
			}
			if ( $category && ! empty( $a['image_id'] ) ) {
				if ( ! wp_attachment_is_image( $a['image_id'] ) || ! current_user_can( 'read_post', $a['image_id'] ) ) {
					throw new Exception( 'Invalid image.' );
				}
				$parent = (int) wp_get_post_parent_id( $a['image_id'] );
				if ( $parent && get_post_status( $parent ) !== 'publish' ) {
					throw new Exception( 'Category image must be public.' );
				}
			}
			if ( $args ) {
				self::checked( wp_update_term( $id, $tax, $args ) );
			}
			if ( $category && isset( $a['image_id'] ) ) {
				update_term_meta( $id, 'thumbnail_id', (int) $a['image_id'] );
			}
			return array_merge( self::term_data( self::term( $id, $tax ) ), $category ? array( 'image_id' => (int) get_term_meta( $id, 'thumbnail_id', true ) ) : array() );
		}
		if ( $n === 'wc_create_variable_product' ) {
			self::cap( 'assign_product_terms' );
			$p = new WC_Product_Variable();
			$p->set_name( self::label( $a['name'] ) );
			$p->set_status( 'draft' );
			if ( isset( $a['sku'] ) ) {
				$p->set_sku( self::label( $a['sku'] ) );
			}
			if ( isset( $a['category_ids'] ) ) {
				foreach ( $a['category_ids'] as $id ) {
					self::term( $id, 'product_cat' );
				}$p->set_category_ids( $a['category_ids'] );}
			$attributes = self::attrs( $a['attributes'] ?? array() );
			$attributes = self::local_attrs( $a['local_attributes'] ?? array(), $attributes, 0 );
			if ( ! $attributes ) {
				throw new Exception( 'At least one global or local attribute is required.' );
			}
			$p->set_attributes( $attributes );
			$id = $p->save();
			return self::options( self::parent( $id ) );
		}
		if ( $n === 'wc_duplicate_product' ) {
			$p = wc_get_product( $a['id'] );
			if ( ! $p || ! in_array( $p->get_type(), array( 'simple', 'variable' ), true ) ) {
				throw new Exception( 'Simple or variable parent required.' );
			}
			self::cap( 'edit_post', $p->get_id() );
			self::cap( 'assign_product_terms' );
			self::cap( apply_filters( 'woocommerce_duplicate_product_capability', 'manage_woocommerce' ) );
			if ( $p->is_type( 'variable' ) && count( $p->get_children() ) > 100 ) {
				throw new Exception( 'Duplication limited to 100 variations.' );
			}
			if ( ! class_exists( 'WC_Admin_Duplicate_Product' ) ) {
				if ( ! defined( 'WC_ABSPATH' ) ) {
					throw new Exception( 'Native product duplication unavailable.' );
				}
				$file = WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php';
				if ( ! is_file( $file ) || ! is_readable( $file ) ) {
					throw new Exception( 'Native product duplication unavailable.' );
				}
				require_once $file;
			}
			if ( ! class_exists( 'WC_Admin_Duplicate_Product' ) ) {
				throw new Exception( 'Native product duplication unavailable.' );
			}
			$duplicator = new WC_Admin_Duplicate_Product();
			if ( ! is_callable( array( $duplicator, 'product_duplicate' ) ) ) {
				throw new Exception( 'Native product duplication unavailable.' );
			}
			$copy = $duplicator->product_duplicate( $p );
			if ( ! $copy || $copy->get_status() !== 'draft' ) {
				throw new Exception( 'Draft duplication verification failed.' );
			}
			return array(
				'id'              => $copy->get_id(),
				'source_id'       => $p->get_id(),
				'status'          => $copy->get_status(),
				'type'            => $copy->get_type(),
				'variation_count' => count( $copy->get_children() ),
			);
		}
		$p = self::parent( $a['id'] );
		if ( $n === 'wc_get_variable_options' ) {
			return self::options( $p );
		}
		self::cap( 'assign_product_terms' );
		if ( $p->get_status() === 'publish' ) {
			self::cap( 'publish_products' );
		}
		return self::locked(
			$p->get_id(),
			function () use ( $n, $a ) {
				$p = self::parent( $a['id'] );
				self::cap( 'assign_product_terms' );
				if ( 'publish' === $p->get_status() ) {
					self::cap( 'publish_products' );
				}
				$old = self::options( $p );
				if ( ! hash_equals( $old['sha256'], $a['expected_sha256'] ) ) {
					throw new Exception( 'Parent options changed; read again.' );
				}
				if ( $n === 'wc_extend_variable_options' ) {
					// New variation dimensions on an existing variable product can
					// create wildcard matches. Permit extension of existing dimensions only.
					$existing = $p->get_attributes();
					foreach ( $a['attributes'] as $spec ) {
						if ( ! isset( $existing[ self::taxonomy( $spec['attribute_id'] ) ] ) && $old['variation_count'] ) {
							throw new Exception( 'Adding a new variation dimension to existing combinations requires manual migration.' );
						}
					}
					$p->set_attributes( self::attrs( $a['attributes'], $existing ) );
					$p->save();
					return self::options( self::parent( $p->get_id() ) );
				}
				if ( $n === 'wc_extend_local_variable_options' ) {
					$existing = self::local_attrs( $a['attributes'], $p->get_attributes(), $old['variation_count'] );
					$p->set_attributes( $existing );
					$p->save();
					return self::options( self::parent( $p->get_id() ) );
				}
				if ( $n === 'wc_create_variations' ) {
					return self::variations( $p, $a['variations'], $old );
				}
				throw new Exception( 'Unknown catalog operation.' );
			}
		);
	}
}
