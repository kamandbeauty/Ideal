<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Additional tools. All calls still pass through the bridge's authentication and schema validation. */
final class WP_MCP_Store_Tools {
	private static function schema( $properties, $required = array() ) {
		$s = array(
			'type'                 => 'object',
			'properties'           => $properties,
			'additionalProperties' => false,
		);
		if ( $required ) {
			$s['required'] = $required;
		}
		return $s;
	}
	public static function definitions() {
		$id    = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$page  = array(
			'type'    => 'integer',
			'minimum' => 1,
			'maximum' => 10000,
		);
		$limit = array(
			'type'    => 'integer',
			'minimum' => 1,
			'maximum' => 50,
		);
		$txt   = array(
			'type'      => 'string',
			'maxLength' => 200,
		);
		$html  = array(
			'type'      => 'string',
			'maxLength' => 100000,
		);
		$ids   = array(
			'type'        => 'array',
			'items'       => $id,
			'maxItems'    => 30,
			'uniqueItems' => true,
		);
		$price = array(
			'type'    => 'string',
			'pattern' => '^[0-9]{1,14}(\.[0-9]{1,6})?$',
		);
		$defs  = array(
			array(
				'wp_upload_image',
				'Upload a JPEG, PNG or WebP image from base64 data (maximum 5 MiB). No remote URL fetching.',
				self::schema(
					array(
						'filename'    => $txt,
						'base64'      => array(
							'type'      => 'string',
							'maxLength' => 6990512,
						),
						'alt'         => $txt,
						'title'       => $txt,
						'caption'     => $txt,
						'description' => $html,
					),
					array( 'filename', 'base64' )
				),
				false,
			),
			array(
				'wp_update_image',
				'Edit image title and alt text.',
				self::schema(
					array(
						'id'          => $id,
						'title'       => $txt,
						'alt'         => $txt,
						'caption'     => $txt,
						'description' => $html,
					),
					array( 'id' )
				),
				false,
			),
			array(
				'wp_set_featured_image',
				'Assign an existing image to a post or page. Use image_id zero to remove.',
				self::schema(
					array(
						'id'       => $id,
						'image_id' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
					),
					array( 'id', 'image_id' )
				),
				false,
			),
		);
		if ( ! function_exists( 'wc_get_product' ) ) {
			return $defs;
		}
		$fields = array(
			'name'              => $txt,
			'sku'               => $txt,
			'description'       => $html,
			'short_description' => $html,
			'category_ids'      => $ids,
			'image_id'          => array(
				'type'    => 'integer',
				'minimum' => 0,
			),
			'gallery_ids'       => $ids,
			'status'            => array(
				'type' => 'string',
				'enum' => array( 'draft', 'publish', 'pending', 'private' ),
			),
		);
		$defs[] = array(
			'wc_search_products',
			'Search product titles and descriptions; use wc_list_products for variations.',
			self::schema(
				array(
					'search' => $txt,
					'page'   => $page,
					'limit'  => $limit,
				),
				array( 'search' )
			),
			true,
		);
		$defs[] = array(
			'wc_list_product_categories',
			'List WooCommerce product categories.',
			self::schema(
				array(
					'page'  => $page,
					'limit' => $limit,
				)
			),
			true,
		);
		$defs[] = array( 'wc_create_simple_product', 'Create a simple product, always initially as draft.', self::schema( array_merge( array_diff_key( $fields, array( 'status' => true ) ), array( 'regular_price' => $price ) ), array( 'name' ) ), false );
		$defs[] = array( 'wc_update_product_details', 'Edit a simple or variable parent product, including images and categories.', self::schema( array_merge( array( 'id' => $id ), $fields ), array( 'id' ) ), false );
		$defs[] = array(
			'wc_list_orders',
			'List order summaries without personal contact or address information.',
			self::schema(
				array(
					'page'   => $page,
					'limit'  => $limit,
					'status' => $txt,
				)
			),
			true,
		);
		$defs[] = array( 'wc_get_order', 'Read order summary and line items; excludes contact and address data.', self::schema( array( 'id' => $id ), array( 'id' ) ), true );
		$defs[] = array(
			'wc_update_order_status',
			'Change order status after matching expected_status. May trigger WooCommerce notifications and stock changes. No refund or payment capture.',
			self::schema(
				array(
					'id'              => $id,
					'expected_status' => $txt,
					'status'          => array(
						'type' => 'string',
						'enum' => array( 'pending', 'on-hold', 'processing', 'completed', 'cancelled' ),
					),
				),
				array( 'id', 'expected_status', 'status' )
			),
			false,
		);
		$defs[] = array(
			'wc_list_customers',
			'List registered WooCommerce customer IDs and display names only; excludes emails and addresses.',
			self::schema(
				array(
					'page'  => $page,
					'limit' => $limit,
				)
			),
			true,
		);
		return $defs;
	}
	public static function read_only_names() {
		$names = array();
		foreach ( self::definitions() as $d ) {
			if ( $d[3] ) {
				$names[] = $d[0];
			}
		}
		return $names;
	}
	public static function supports( $name ) {
		foreach ( self::definitions() as $d ) {
			if ( $d[0] === $name ) {
				return true;
			}
		}
		return false;
	}
	private static function require_cap( $cap, $id = null ) {
		if ( ! ( $id === null ? current_user_can( $cap ) : current_user_can( $cap, $id ) ) ) {
			throw new Exception( 'Permission denied.' );
		}
	}
	private static function limit( $a ) {
		return max( 1, min( 50, (int) ( $a['limit'] ?? 20 ) ) ); }
	private static function page( $a ) {
		return max( 1, min( 10000, (int) ( $a['page'] ?? 1 ) ) ); }
	private static function image( $id ) {
		$p = get_post( (int) $id );
		if ( ! $p || $p->post_type !== 'attachment' || ! wp_attachment_is_image( $p->ID ) ) {
			throw new Exception( 'Image attachment not found.' );
		}
		self::require_cap( 'read_post', $p->ID );
		if ( $p->post_parent ) {
			self::require_cap( 'read_post', $p->post_parent );
		}
		return $p;
	}
	private static function upload( $a ) {
		self::require_cap( 'upload_files' );
		$bytes = base64_decode( $a['base64'], true );
		if ( ! $bytes || strlen( $bytes ) > 5 * 1024 * 1024 ) {
			throw new Exception( 'Invalid image or size exceeds 5 MiB.' );
		}
		$info  = @getimagesizefromstring( $bytes );
		$mimes = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		);
		if ( ! $info || ! isset( $mimes[ $info['mime'] ] ) || $info[0] < 1 || $info[1] < 1 || $info[0] > 6000 || $info[1] > 6000 || $info[0] * $info[1] > 16000000 ) {
			throw new Exception( 'Unsupported image or dimensions.' );
		}
		$filename = sanitize_file_name( pathinfo( $a['filename'], PATHINFO_FILENAME ) ) . '.' . $mimes[ $info['mime'] ];
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$tmp = WP_MCP_Temp::create();
		if ( ! $tmp ) {
			throw new Exception( 'Cannot allocate temporary file.' );
		}
		try {
			if ( file_put_contents( $tmp, $bytes ) !== strlen( $bytes ) ) {
				throw new Exception( 'Cannot write temporary image.' );
			}
			unset( $bytes );
			$file = array(
				'name'     => $filename,
				'tmp_name' => $tmp,
				'error'    => 0,
				'size'     => filesize( $tmp ),
				'type'     => $info['mime'],
			);
			$id   = media_handle_sideload(
				$file,
				0,
				null,
				array(
					'post_title'   => sanitize_text_field( $a['title'] ?? pathinfo( $filename, PATHINFO_FILENAME ) ),
					'post_excerpt' => sanitize_textarea_field( $a['caption'] ?? '' ),
					'post_content' => sanitize_textarea_field( $a['description'] ?? '' ),
				)
			);
			if ( is_wp_error( $id ) ) {
				throw new Exception( $id->get_error_message() );
			}
			if ( isset( $a['alt'] ) ) {
				update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $a['alt'] ) );
			}
			return WordPress_MCP_Bridge::media_data( get_post( $id ) );
		} finally {
			WP_MCP_Temp::release( $tmp ); }
	}
	private static function product_summary( $p ) {
		return array(
			'id'           => $p->get_id(),
			'name'         => $p->get_name(),
			'type'         => $p->get_type(),
			'sku'          => $p->get_sku(),
			'status'       => $p->get_status(),
			'price'        => $p->get_price(),
			'currency'     => get_woocommerce_currency(),
			'category_ids' => $p->get_category_ids(),
			'image_id'     => $p->get_image_id(),
			'gallery_ids'  => $p->get_gallery_image_ids(),
			'stock_status' => $p->get_stock_status(),
		);
	}
	private static function product_fields( $p, $a ) {
		if ( isset( $a['status'] ) && in_array( $a['status'], array( 'publish', 'private' ), true ) ) {
			self::require_cap( 'publish_products' );
		}
		if ( isset( $a['name'] ) && trim( sanitize_text_field( $a['name'] ) ) === '' ) {
			throw new Exception( 'Product name cannot be empty.' );
		}
		if ( isset( $a['category_ids'] ) ) {
			foreach ( $a['category_ids'] as $id ) {
				if ( ! term_exists( (int) $id, 'product_cat' ) ) {
					throw new Exception( 'Invalid product category.' );
				}
			}
		}
		if ( isset( $a['image_id'] ) && $a['image_id'] ) {
			self::image( $a['image_id'] );
		}
		if ( isset( $a['gallery_ids'] ) ) {
			foreach ( $a['gallery_ids'] as $id ) {
				self::image( $id );
			}
		}
		foreach ( array( 'name', 'sku' ) as $f ) {
			if ( isset( $a[ $f ] ) ) {
				$p->{'set_' . $f}( sanitize_text_field( $a[ $f ] ) );
			}
		}
		foreach ( array( 'description', 'short_description' ) as $f ) {
			if ( isset( $a[ $f ] ) ) {
				$p->{'set_' . $f}( wp_kses_post( $a[ $f ] ) );
			}
		}
		if ( isset( $a['category_ids'] ) ) {
			self::require_cap( 'assign_product_terms' );
			$p->set_category_ids( array_map( 'intval', $a['category_ids'] ) ); }
		if ( isset( $a['image_id'] ) ) {
			$p->set_image_id( (int) $a['image_id'] );
		}
		if ( isset( $a['gallery_ids'] ) ) {
			$p->set_gallery_image_ids( array_map( 'intval', $a['gallery_ids'] ) );
		}
		if ( isset( $a['status'] ) ) {
			$p->set_status( $a['status'] );
		}
	}
	private static function order_summary( $o, $detail = false ) {
		$date = $o->get_date_created();
		$row  = array(
			'id'         => $o->get_id(),
			'number'     => $o->get_order_number(),
			'status'     => $o->get_status(),
			'date'       => $date ? $date->date( DATE_ATOM ) : null,
			'currency'   => $o->get_currency(),
			'total'      => $o->get_total(),
			'item_count' => $o->get_item_count(),
		);
		if ( $detail ) {
			$row['items'] = array();
			foreach ( $o->get_items() as $item ) {
				$row['items'][] = array(
					'product_id'   => $item->get_product_id(),
					'variation_id' => $item->get_variation_id(),
					'name'         => $item->get_name(),
					'quantity'     => $item->get_quantity(),
					'total'        => $item->get_total(),
				);
			}
		}
		return $row;
	}
	public static function dispatch( $name, $a ) {
		if ( $name === 'wp_upload_image' ) {
			return self::upload( $a );
		}
		if ( $name === 'wp_update_image' ) {
			self::require_cap( 'upload_files' );
			$p = self::image( $a['id'] );
			self::require_cap( 'edit_post', $p->ID );
			if ( isset( $a['title'] ) || isset( $a['caption'] ) || isset( $a['description'] ) ) {
				$fields = array( 'ID' => $p->ID ); foreach ( array(
					'title'       => 'post_title',
					'caption'     => 'post_excerpt',
					'description' => 'post_content',
				) as $key => $field ) {
					if ( isset( $a[ $key ] ) ) {
						$fields[ $field ] = sanitize_textarea_field( $a[ $key ] );
					}
				}
				$r = wp_update_post( wp_slash( $fields ), true );
				if ( is_wp_error( $r ) ) {
					throw new Exception( $r->get_error_message() );
				}
			}
			if ( isset( $a['alt'] ) ) {
				update_post_meta( $p->ID, '_wp_attachment_image_alt', sanitize_text_field( $a['alt'] ) );
			}
			return WordPress_MCP_Bridge::media_data( get_post( $p->ID ) );
		}
		if ( $name === 'wp_set_featured_image' ) {
			$p = get_post( $a['id'] );
			if ( ! $p || ! in_array( $p->post_type, array( 'post', 'page' ), true ) ) {
				throw new Exception( 'Post or page not found.' );
			}
			self::require_cap( 'edit_post', $p->ID );
			$lock = 'wp_mcp_builder_lock_' . (int) $p->ID;
			if ( ! WP_MCP_Lock::acquire( $lock ) ) {
				throw new Exception( 'Content edit busy.' );
			}
			try {
				clean_post_cache( $p->ID );
				$p = get_post( $a['id'] );
				if ( ! $p || ! in_array( $p->post_type, array( 'post', 'page' ), true ) ) {
					throw new Exception( 'Post or page not found.' );
				}
				self::require_cap( 'edit_post', $p->ID );
				$image_id = (int) $a['image_id'];
				if ( $image_id ) {
					self::image( $image_id );
				}
				$checkpoint = WP_MCP_Content_Recovery::capture( $p->ID, 'before_featured_image' );
				if ( $image_id ) {
					self::image( $image_id );
					if ( (int) get_post_thumbnail_id( $p->ID ) !== $image_id && ! set_post_thumbnail( $p->ID, $image_id ) ) {
						throw new Exception( 'Unable to set featured image.' );
					}
				} else {
					delete_post_thumbnail( $p->ID );
				}
					return array(
						'id'              => $p->ID,
						'image_id'        => (int) get_post_thumbnail_id( $p->ID ),
						'undo_checkpoint' => $checkpoint['checkpoint_id'],
					);
			} finally {
				WP_MCP_Lock::release( $lock );}
		}
		if ( ! function_exists( 'wc_get_product' ) ) {
			throw new Exception( 'WooCommerce unavailable.' );
		}
		if ( $name === 'wc_list_customers' ) {
			self::require_cap( 'manage_woocommerce' );
			self::require_cap( 'list_users' );
			$users = get_users(
				array(
					'role'    => 'customer',
					'number'  => self::limit( $a ),
					'paged'   => self::page( $a ),
					'fields'  => array( 'ID', 'display_name' ),
					'orderby' => 'ID',
					'order'   => 'ASC',
				)
			);
			return array_map(
				function ( $u ) {
					return array(
						'id'   => (int) $u->ID,
						'name' => $u->display_name,
					);},
				$users
			);
		}
		if ( in_array( $name, array( 'wc_list_orders', 'wc_get_order', 'wc_update_order_status' ), true ) ) {
			self::require_cap( 'manage_woocommerce' );
			self::require_cap( 'edit_shop_orders' );
			if ( $name === 'wc_list_orders' ) {
				self::require_cap( 'edit_others_shop_orders' );
				$query = array(
					'limit'   => self::limit( $a ),
					'page'    => self::page( $a ),
					'type'    => 'shop_order',
					'orderby' => 'date',
					'order'   => 'DESC',
				);
				if ( isset( $a['status'] ) ) {
					$status = 'wc-' . preg_replace( '/^wc-/', '', $a['status'] );
					if ( ! array_key_exists( $status, wc_get_order_statuses() ) ) {
						throw new Exception( 'Invalid order status.' );
					}
					$query['status'] = $status;
				}
				$rows = array();
				foreach ( wc_get_orders( $query ) as $o ) {
					$rows[] = self::order_summary( $o );
				}
				return $rows;
			}
			self::require_cap( 'edit_others_shop_orders' );
			$o = wc_get_order( $a['id'] );
			if ( ! $o || $o->get_type() !== 'shop_order' ) {
				throw new Exception( 'Order not found.' );
			}
			if ( $name === 'wc_get_order' ) {
				return self::order_summary( $o, true );
			}
			// Share the refund guard: order status hooks can change stock or payment state.
			$guard = 'wp_mcp_refund_order_' . (int) $a['id'];
			if ( ! WP_MCP_Lock::acquire( $guard ) ) {
				throw new Exception( 'Another refund is executing or needs reconciliation.' );
			}
			$attempted = false;
			$verified  = false;
			try {
				$o = wc_get_order( $a['id'] );
				if ( ! $o || $o->get_type() !== 'shop_order' ) {
					throw new Exception( 'Order not found.' );
				}
				if ( $o->get_status() !== $a['expected_status'] ) {
					throw new Exception( 'Order status has changed; read it again before updating.' );
				}
				if ( in_array( $o->get_status(), array( 'refunded', 'failed', 'checkout-draft', 'trash' ), true ) ) {
					throw new Exception( 'This order state requires manual review.' );
				}
				if ( $o->get_status() !== $a['status'] ) {
					$attempted = true;
					if ( ! $o->update_status( $a['status'], 'MCP authenticated status update.', true ) ) {
						throw new Exception( 'Order update failed.' );
					}
				}
				$fresh = wc_get_order( $o->get_id() );
				if ( ! $fresh || $fresh->get_status() !== $a['status'] ) {
					throw new Exception( 'Order update failed.' );
				}
				$verified = true;
				return self::order_summary( $fresh, true );
			} finally {
				if ( ! $attempted || $verified ) {
					WP_MCP_Lock::release( $guard );
				}
			}
		}
		self::require_cap( 'edit_products' );
		if ( $name === 'wc_search_products' ) {
			$q    = new WP_Query(
				array(
					'post_type'      => 'product',
					'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
					's'              => sanitize_text_field( $a['search'] ),
					'posts_per_page' => self::limit( $a ),
					'paged'          => self::page( $a ),
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$rows = array();
			foreach ( $q->posts as $id ) {
				if ( current_user_can( 'edit_post', $id ) && ( $p = wc_get_product( $id ) ) ) {
					$rows[] = self::product_summary( $p );
				}
			}
			return $rows;
		}
		if ( $name === 'wc_list_product_categories' ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
					'number'     => self::limit( $a ),
					'offset'     => ( self::page( $a ) - 1 ) * self::limit( $a ),
				)
			);
			if ( is_wp_error( $terms ) ) {
				throw new Exception( $terms->get_error_message() );
			}
			return array_map(
				function ( $t ) {
					return array(
						'id'     => $t->term_id,
						'name'   => $t->name,
						'parent' => $t->parent,
						'count'  => $t->count,
					);},
				$terms
			);
		}
		if ( $name === 'wc_create_simple_product' ) {
			$p = new WC_Product_Simple();
			$p->set_status( 'draft' );
			self::product_fields( $p, $a );
			if ( isset( $a['regular_price'] ) ) {
				$p->set_regular_price( wc_format_decimal( $a['regular_price'], wc_get_price_decimals() ) );
			}
			$p->save();
			return self::product_summary( $p );
		}
		if ( $name === 'wc_update_product_details' ) {
			self::require_cap( 'edit_post', $a['id'] );
			return WP_MCP_Lock::product(
				$a['id'],
				function () use ( $a ) {
					$p = wc_get_product( $a['id'] );
					if ( ! $p || ! in_array( $p->get_type(), array( 'simple', 'variable' ), true ) ) {
						throw new Exception( 'Simple or variable parent product required.' );
					}
					self::require_cap( 'edit_post', $p->get_id() );
					self::product_fields( $p, $a );
					$p->save();
					return self::product_summary( $p );
				}
			);
		}
		throw new Exception( 'Unknown tool.' );
	}
}
