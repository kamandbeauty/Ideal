<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Narrow site settings and classic navigation mutations, reviewed in the browser. */
final class WP_MCP_Site_Settings {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$id     = array(
			'type'    => 'integer',
			'minimum' => 1,
		);$zero = array(
			'type'    => 'integer',
			'minimum' => 0,
		);
		$hash   = array(
			'type'    => 'string',
			'pattern' => '^[a-f0-9]{64}$',
		);$text = array(
			'type'      => 'string',
			'maxLength' => 200,
		);
		$row    = self::schema(
			array(
				'id'        => $id,
				'parent_id' => $zero,
				'title'     => $text,
			),
			array( 'id', 'parent_id' )
		);
		return array(
			array( 'wp_get_site_settings', 'Read safe general and reading settings, including the actual homepage and posts page, with state hash.', self::schema( array() ), true ),
			array(
				'wp_request_site_settings',
				'Stage selected title, tagline and reading settings for manager approval. No URL, registration or credential changes.',
				self::schema(
					array(
						'expected_sha256' => $hash,
						'title'           => $text,
						'tagline'         => $text,
						'show_on_front'   => array(
							'type' => 'string',
							'enum' => array( 'posts', 'page' ),
						),
						'front_page_id'   => $zero,
						'posts_page_id'   => $zero,
						'posts_per_page'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
						),
					),
					array( 'expected_sha256' )
				),
				false,
			),
			array( 'wp_get_menu_layout', 'Read a classic navigation menu with exact items, order, hierarchy and state hash.', self::schema( array( 'menu_id' => $id ), array( 'menu_id' ) ), true ),
			array(
				'wp_request_menu_layout',
				'Stage a complete order and parent layout of existing classic menu items, optionally updating their labels; all existing IDs must be included exactly once.',
				self::schema(
					array(
						'menu_id'         => $id,
						'expected_sha256' => $hash,
						'items'           => array(
							'type'     => 'array',
							'items'    => $row,
							'minItems' => 1,
							'maxItems' => 200,
						),
					),
					array( 'menu_id', 'expected_sha256', 'items' )
				),
				false,
			),
			array(
				'wp_request_menu_item_add',
				'Stage a published page, post, product, public category or explicit HTTP(S) link in a classic menu.',
				self::schema(
					array(
						'menu_id'         => $id,
						'expected_sha256' => $hash,
						'kind'            => array(
							'type' => 'string',
							'enum' => array( 'page', 'post', 'product', 'category', 'product_cat', 'custom' ),
						),
						'object_id'       => $id,
						'url'             => array(
							'type'      => 'string',
							'maxLength' => 2048,
						),
						'title'           => $text,
						'parent_id'       => $zero,
					),
					array( 'menu_id', 'expected_sha256', 'kind' )
				),
				false,
			),
			array(
				'wp_request_menu_item_remove',
				'Stage removal of one leaf menu item; never deletes its linked page or product.',
				self::schema(
					array(
						'menu_id'         => $id,
						'expected_sha256' => $hash,
						'item_id'         => $id,
					),
					array( 'menu_id', 'expected_sha256', 'item_id' )
				),
				false,
			),
			array(
				'wp_request_menu_rename',
				'Stage a classic menu name change.',
				self::schema(
					array(
						'menu_id'         => $id,
						'expected_sha256' => $hash,
						'name'            => $text,
					),
					array( 'menu_id', 'expected_sha256', 'name' )
				),
				false,
			),
			array( 'wp_get_menu_locations', 'Read registered classic theme menu locations and their assignment hash.', self::schema( array() ), true ),
			array(
				'wp_request_menu_assignment',
				'Stage assigning or unassigning a classic menu in one registered theme location.',
				self::schema(
					array(
						'location'        => $text,
						'menu_id'         => $zero,
						'expected_sha256' => $hash,
					),
					array( 'location', 'menu_id', 'expected_sha256' )
				),
				false,
			),
			array( 'wp_get_cache_status', 'Discover available cache integrations for this site, not a cache performance measurement.', self::schema( array() ), true ),
			array(
				'wp_request_cache_purge',
				'Stage a site-scoped purge using a known native cache adapter; no Redis-wide flush, shell or file deletion.',
				self::schema(
					array(
						'provider' => array(
							'type' => 'string',
							'enum' => array( 'wordpress_post', 'wp_rocket', 'litespeed', 'elementor', 'wp_super_cache' ),
						),
						'post_id'  => $id,
					),
					array( 'provider' )
				),
				false,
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
	private static function cap( $c = 'manage_options' ) {
		if ( ! current_user_can( $c ) || is_multisite() ) {
			throw new Exception( 'Single-site permission required.' );
		}
	}
	private static function stamp( $v ) {
		$v['sha256'] = hash( 'sha256', wp_json_encode( $v ) );
		return $v;}
	private static function match( $v, $a ) {
		if ( ! hash_equals( $v['sha256'], $a['expected_sha256'] ?? '' ) ) {
			throw new Exception( 'State changed; read again before requesting changes.' );
		}}
	private static function published( $id, $type ) {
		$p = get_post( $id );
		if ( ! $p || $p->post_type !== $type || $p->post_status !== 'publish' || $p->post_password !== '' || ! current_user_can( 'read_post', $id ) ) {
			throw new Exception( 'Published public target required.' );
		}
		return $p;
	}
	private static function settings() {
		return self::stamp(
			array(
				'title'          => (string) get_option( 'blogname' ),
				'tagline'        => (string) get_option( 'blogdescription' ),
				'show_on_front'  => (string) get_option( 'show_on_front' ),
				'front_page_id'  => (int) get_option( 'page_on_front' ),
				'posts_page_id'  => (int) get_option( 'page_for_posts' ),
				'posts_per_page' => (int) get_option( 'posts_per_page' ),
			)
		);
	}
	private static function menu( $id ) {
		$m = wp_get_nav_menu_object( $id );
		if ( ! $m ) {
			throw new Exception( 'Menu not found.' );
		}
		$items = wp_get_nav_menu_items( $m->term_id, array( 'post_status' => 'any' ) );
		if ( $items === false ) {
			$items = array();
		}
		if ( count( $items ) > 200 ) {
			throw new Exception( 'Menu exceeds 200-item safety limit.' );
		}
		$out = array();
		foreach ( $items as $i ) {
			$out[] = array(
				'id'           => (int) $i->ID,
				'parent_id'    => (int) $i->menu_item_parent,
				'order'        => (int) $i->menu_order,
				'title'        => (string) $i->title,
				'custom_title' => (string) $i->post_title,
				'type'         => (string) $i->type,
				'object'       => (string) $i->object,
				'object_id'    => (int) $i->object_id,
				'url'          => (string) $i->url,
				'status'       => (string) $i->post_status,
				'classes'      => array_values( (array) $i->classes ),
				'target'       => (string) $i->target,
				'description'  => (string) $i->description,
				'xfn'          => (string) $i->xfn,
				'attr_title'   => (string) $i->attr_title,
			);
		}
		return self::stamp(
			array(
				'id'        => (int) $m->term_id,
				'name'      => $m->name,
				'items'     => $out,
				'locations' => array_keys(
					array_filter(
						get_nav_menu_locations(),
						function ( $n ) use ( $m ) {
							return (int) $n === (int) $m->term_id;}
					)
				),
				'theme'     => get_stylesheet(),
			)
		);
	}
	private static function locations() {
		return self::stamp(
			array(
				'theme'      => get_stylesheet(),
				'registered' => get_registered_nav_menus(),
				'assigned'   => get_nav_menu_locations(),
				'scope'      => 'classic_navigation',
			)
		);
	}
	private static function caches() {
		return array(
			'wordpress_post' => true,
			'wp_rocket'      => function_exists( 'rocket_clean_domain' ),
			'wp_super_cache' => ! is_multisite() && function_exists( 'wp_cache_clear_cache' ),
			'litespeed'      => has_action( 'litespeed_purge_all' ) !== false,
			'elementor'      => did_action( 'elementor/loaded' ) && isset( \Elementor\Plugin::$instance->files_manager ) && is_callable( array( \Elementor\Plugin::$instance->files_manager, 'clear_cache' ) ),
		);
	}
	private static function locked( $name, $callback ) {
		$key = 'wp_mcp_site_setting_lock_' . hash( 'sha256', $name );
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'Another MCP edit is active.' );
		}
		try {
			return $callback();} finally {
			WP_MCP_Lock::release( $key );}
	}
	public static function dispatch( $n, $a ) {
		self::cap();
		if ( $n === 'wp_get_site_settings' ) {
			return self::settings();
		}
		if ( $n === 'wp_get_cache_status' ) {
			return array(
				'available'             => self::caches(),
				'external_object_cache' => wp_using_ext_object_cache(),
				'scope'                 => 'this_site_only',
				'note'                  => 'CDN, server and browser cache require separate checks.',
			);
		}
		self::cap( 'edit_theme_options' );
		if ( $n === 'wp_get_menu_layout' ) {
			return self::menu( $a['menu_id'] );
		}
		if ( $n === 'wp_get_menu_locations' ) {
			return self::locations();
		}
		$map = array(
			'wp_request_site_settings'    => 'site_settings',
			'wp_request_menu_layout'      => 'menu_layout',
			'wp_request_menu_item_add'    => 'menu_add',
			'wp_request_menu_item_remove' => 'menu_remove',
			'wp_request_menu_rename'      => 'menu_rename',
			'wp_request_menu_assignment'  => 'menu_assignment',
			'wp_request_cache_purge'      => 'cache_purge',
		);
		if ( ! isset( $map[ $n ] ) ) {
			throw new Exception( 'Unknown site operation.' );
		}
		return WP_MCP_Operation_Review::stage( $map[ $n ], $a );
	}
	public static function review_operation( $kind, $a, $write ) {
		self::cap();
		if ( $kind === 'site_settings' ) {
			$fn = function () use ( $a, $write ) {
				$old = self::settings();
				self::match( $old, $a );
				$next = $old;
				unset( $next['sha256'] );
				foreach ( array( 'title', 'tagline', 'show_on_front', 'front_page_id', 'posts_page_id', 'posts_per_page' ) as $k ) {
					if ( array_key_exists( $k, $a ) ) {
						$next[ $k ] = in_array( $k, array( 'title', 'tagline' ), true ) ? sanitize_text_field( $a[ $k ] ) : $a[ $k ];
					}
				}
				if ( trim( $next['title'] ) === '' || ! in_array( $next['show_on_front'], array( 'posts', 'page' ), true ) ) {
					throw new Exception( 'Invalid site title or reading mode.' );
				}
				foreach ( array( 'front_page_id', 'posts_page_id' ) as $k ) {
					if ( $next[ $k ] ) {
						self::published( $next[ $k ], 'page' );
					}
				}
				if ( $next['show_on_front'] === 'page' && ! $next['front_page_id'] ) {
					throw new Exception( 'Static front page requires a published page.' );
				}
				if ( $next['front_page_id'] && $next['front_page_id'] === $next['posts_page_id'] ) {
					throw new Exception( 'Homepage and posts page must differ.' );
				}
				if ( ! $write ) {
					return;
				}
				$keys = array(
					'title'          => 'blogname',
					'tagline'        => 'blogdescription',
					'front_page_id'  => 'page_on_front',
					'posts_page_id'  => 'page_for_posts',
					'posts_per_page' => 'posts_per_page',
					'show_on_front'  => 'show_on_front',
				);
				foreach ( $keys as $k => $opt ) {
					if ( $old[ $k ] !== $next[ $k ] ) {
						update_option( $opt, $next[ $k ] );
					}
				}
				$actual = self::settings();
				$check  = $actual;
				unset( $check['sha256'] );
				if ( $check !== $next ) {
					throw new Exception( 'Settings readback differs.' );
				}
				return array(
					'before'                  => $old,
					'after'                   => $actual,
					'previous_page_preserved' => true,
				);
			};
			return $write ? self::locked( 'reading', $fn ) : $fn();
		}
		if ( $kind === 'cache_purge' ) {
			$p         = $a['provider'];
			$available = self::caches();
			if ( empty( $available[ $p ] ) ) {
				throw new Exception( 'Cache adapter unavailable.' );
			}
			if ( $p === 'wordpress_post' ) {
				$id = $a['post_id'] ?? 0;
				if ( ! $id || ! get_post( $id ) || ! current_user_can( 'edit_post', $id ) ) {
					throw new Exception( 'An editable post ID is required.' );
				}
				if ( ! $write ) {
					return;
				}
				clean_post_cache( $id );
			} else {
				if ( isset( $a['post_id'] ) ) {
					throw new Exception( 'This adapter is a site-wide purge; omit post_id.' );
				}
				if ( ! $write ) {
					return;
				}
				if ( $p === 'wp_rocket' ) {
					$callback = 'rocket_clean_domain';
					if ( ! is_callable( $callback ) ) {
						throw new Exception( 'Cache adapter unavailable.' );
					}
					call_user_func( $callback );
				} elseif ( $p === 'litespeed' ) {
					do_action( 'litespeed_purge_all' );
				} elseif ( $p === 'wp_super_cache' ) {
					$callback = 'wp_cache_clear_cache';
					if ( ! is_callable( $callback ) ) {
						throw new Exception( 'Cache adapter unavailable.' );
					}
					call_user_func( $callback );
				} elseif ( $p === 'elementor' ) {
					\Elementor\Plugin::$instance->files_manager->clear_cache();
				} else {
					throw new Exception( 'Unknown cache adapter.' );
				}
			}
			return array(
				'provider'                => $p,
				'native_purge_invoked'    => true,
				'post_id'                 => $a['post_id'] ?? null,
				'external_cache_verified' => false,
				'note'                    => 'Check rendered pages and assets; native invocation is not proof of CDN eviction.',
			);
		}
		self::cap( 'edit_theme_options' );
		if ( $kind === 'menu_assignment' ) {
			$fn = function () use ( $a, $write ) {
				$old = self::locations();
				self::match( $old, $a );
				if ( ! array_key_exists( $a['location'], $old['registered'] ) ) {
					throw new Exception( 'Location not registered by active theme.' );
				}
				if ( $a['menu_id'] ) {
					self::menu( $a['menu_id'] );
				}
				if ( ! $write ) {
					return;
				}
				$locations = $old['assigned'];
				if ( $a['menu_id'] ) {
					$locations[ $a['location'] ] = $a['menu_id'];
				} else {
					unset( $locations[ $a['location'] ] );
				}
				set_theme_mod( 'nav_menu_locations', $locations );
				$actual = self::locations();
				if ( (int) ( $actual['assigned'][ $a['location'] ] ?? 0 ) !== (int) $a['menu_id'] ) {
					throw new Exception( 'Assignment readback differs.' );
				}
				return array(
					'before' => $old,
					'after'  => $actual,
				);
			};
			return $write ? self::locked( 'menu_locations', $fn ) : $fn();
		}
		$fn = function () use ( $kind, $a, $write ) {
			$old = self::menu( $a['menu_id'] );
			self::match( $old, $a );
			$by = array_column( $old['items'], null, 'id' );
			if ( $kind === 'menu_layout' ) {
				$rows      = $a['items'];
				$requested = array_column( $rows, null, 'id' );
				if ( count( $rows ) !== count( $by ) || count( $requested ) !== count( $by ) || array_diff_key( $requested, $by ) || array_diff_key( $by, $requested ) ) {
					throw new Exception( 'Every current item must be included exactly once.' );
				}
				foreach ( $requested as $id => $row ) {
					$seen = array( $id => true );
					$p    = (int) $row['parent_id'];
					while ( $p ) {
						if ( ! isset( $requested[ $p ] ) || isset( $seen[ $p ] ) ) {
							throw new Exception( 'Invalid or cyclic menu hierarchy.' );
						}
						$seen[ $p ] = true;
						$p          = (int) $requested[ $p ]['parent_id'];}
				}
				if ( ! $write ) {
					return;
				}
				foreach ( $rows as $pos => $row ) {
					$patch = array(
						'ID'         => $row['id'],
						'menu_order' => $pos + 1,
					);
					if ( isset( $row['title'] ) ) {
						$patch['post_title'] = sanitize_text_field( $row['title'] );
					}
					$r = wp_update_post( wp_slash( $patch ), true );
					if ( is_wp_error( $r ) || ! $r ) {
						throw new Exception( 'Menu item update failed.' );
					}
					update_post_meta( $row['id'], '_menu_item_menu_item_parent', (int) $row['parent_id'] );
				}
				$actual = self::menu( $a['menu_id'] );
				$new    = array_column( $actual['items'], null, 'id' );
				if ( array_column( $actual['items'], 'id' ) !== array_map( 'intval', array_column( $rows, 'id' ) ) ) {
					throw new Exception( 'Menu order readback differs.' );
				}
				foreach ( $rows as $row ) {
					$v = $new[ $row['id'] ] ?? null;
					if ( ! $v || $v['parent_id'] !== (int) $row['parent_id'] || ( isset( $row['title'] ) && $v['custom_title'] !== sanitize_text_field( $row['title'] ) ) ) {
						throw new Exception( 'Menu hierarchy or label readback differs.' );
					}
				}
				return array(
					'before' => $old,
					'after'  => $actual,
				);
			}
			if ( $kind === 'menu_add' ) {
				if ( count( $by ) >= 200 ) {
					throw new Exception( 'Menu item safety limit reached.' );
				}
				$parent = (int) ( $a['parent_id'] ?? 0 );
				if ( $parent && ! isset( $by[ $parent ] ) ) {
					throw new Exception( 'Parent item not in this menu.' );
				}
				$title = sanitize_text_field( $a['title'] ?? '' );$args = array(
					'menu-item-status'    => 'publish',
					'menu-item-parent-id' => $parent,
					'menu-item-title'     => $title,
				);
				$k = $a['kind'];
				if ( in_array( $k, array( 'page', 'post', 'product' ), true ) ) {
					$id = (int) ( $a['object_id'] ?? 0 );
					self::published( $id, $k );
					$args['menu-item-type']      = 'post_type';
					$args['menu-item-object']    = $k;
					$args['menu-item-object-id'] = $id;
				} elseif ( in_array( $k, array( 'category', 'product_cat' ), true ) ) {
					$tax  = get_taxonomy( $k );
					$id   = (int) ( $a['object_id'] ?? 0 );
					$term = get_term( $id, $k );
					if ( ! $tax || ! $tax->public || ! $term || is_wp_error( $term ) ) {
						throw new Exception( 'Public term required.' );
					}
					$args['menu-item-type']      = 'taxonomy';
					$args['menu-item-object']    = $k;
					$args['menu-item-object-id'] = $id;
				} elseif ( $k === 'custom' ) {
					$url = $a['url'] ?? '';
					$u   = wp_parse_url( $url );
					if ( ! $title || ! is_array( $u ) || ! in_array( $u['scheme'] ?? '', array( 'http', 'https' ), true ) || empty( $u['host'] ) || isset( $u['user'] ) || isset( $u['pass'] ) || preg_match( '/[\x00-\x20\x7f]/', $url ) ) {
						throw new Exception( 'Custom link requires title and HTTP(S) URL.' );
					}
					$args['menu-item-type'] = 'custom';
					$args['menu-item-url']  = esc_url_raw( $url, array( 'http', 'https' ) );
				} else {
					throw new Exception( 'Unsupported item kind.' );
				}
				if ( ! $write ) {
					return;
				}
				$r = wp_update_nav_menu_item( $a['menu_id'], 0, $args );
				if ( is_wp_error( $r ) || ! $r ) {
					throw new Exception( 'Menu item creation failed.' );
				}
				$actual = self::menu( $a['menu_id'] );
				if ( ! in_array( (int) $r, array_column( $actual['items'], 'id' ), true ) ) {
					throw new Exception( 'Menu item readback failed.' );
				}
				return array(
					'item_id' => (int) $r,
					'after'   => $actual,
				);
			}
			if ( $kind === 'menu_remove' ) {
				$id = $a['item_id'];
				if ( ! isset( $by[ $id ] ) ) {
					throw new Exception( 'Item not in this menu.' );
				}
				foreach ( $by as $item ) {
					if ( $item['parent_id'] === (int) $id ) {
						throw new Exception( 'Move child items before removing their parent.' );
					}
				}
				if ( ! $write ) {
					return;
				}
				if ( ! wp_delete_post( $id, true ) ) {
					throw new Exception( 'Menu item removal failed.' );
				}
				$actual = self::menu( $a['menu_id'] );
				if ( in_array( (int) $id, array_column( $actual['items'], 'id' ), true ) ) {
					throw new Exception( 'Removal readback failed.' );
				}
				return array(
					'removed_item_id'          => $id,
					'linked_content_preserved' => true,
					'after'                    => $actual,
				);
			}
			if ( $kind === 'menu_rename' ) {
				$name = trim( sanitize_text_field( $a['name'] ) );
				if ( $name === '' ) {
					throw new Exception( 'Menu name required.' );
				}
				if ( ! $write ) {
					return;
				}
				$r = wp_update_nav_menu_object( $a['menu_id'], array( 'menu-name' => $name ) );
				if ( is_wp_error( $r ) || ! $r ) {
					throw new Exception( 'Menu rename failed.' );
				}
				$actual = self::menu( $a['menu_id'] );
				if ( $actual['name'] !== $name ) {
					throw new Exception( 'Menu name readback differs.' );
				}
				return array(
					'before' => $old,
					'after'  => $actual,
				);
			}
			throw new Exception( 'Unknown menu operation.' );
		};
		return $write ? self::locked( 'menu_' . $a['menu_id'], $fn ) : $fn();
	}
}
