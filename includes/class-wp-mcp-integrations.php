<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Explicit owner allowlists. No arbitrary REST proxy or arbitrary PHP execution. */
final class WP_MCP_Integrations {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	public static function definitions() {
		$name = array(
			'type'      => 'string',
			'maxLength' => 180,
		);
		$json = array(
			'type'      => 'string',
			'maxLength' => 30000,
		);
		return array(
			array( 'wp_list_native_content_types', 'Discover native WordPress post types and associated taxonomies with supported fields and current user capabilities. Administrator only; no custom field values.', self::schema( array() ), true ),
			array( 'wp_list_custom_content', 'List bounded metadata of a custom post type explicitly allowlisted by the site owner. Enforces per-record read permissions; does not expose raw private custom fields.', self::schema( array(
				'type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,20}$' ),
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			), array( 'type' ) ), true ),
			array( 'wp_request_mcp_connection_revocation', 'Request revocation of one exact connection from wp_list_mcp_connections. Requires separate browser approval by the administrator; never submit tokens or token hashes.', self::schema( array(
				'connection_ref' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'user_id' => array( 'type' => 'integer', 'minimum' => 1 ),
				'client_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 256 ),
				'expires_utc' => array( 'type' => 'string', 'minLength' => 25, 'maxLength' => 25 ),
			), array( 'connection_ref', 'user_id', 'client_id', 'expires_utc' ) ), false ),
			array( 'wp_get_mcp_client_activity', 'Read signed, paginated authenticated tool outcomes for one public OAuth client ID. Administrator only; no request payloads or credentials.', self::schema( array(
				'client_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 256 ),
				'before' => array( 'type' => 'integer', 'minimum' => 0 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			), array( 'client_id' ) ), true ),
			array( 'wp_list_mcp_connections', 'List current active OAuth connection metadata for administrators. Returns opaque review references, not credentials or token hashes; revocation requires separate browser approval.', self::schema( array(
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			) ), true ),
			array( 'wp_discover_rest_routes', 'Inventory registered REST route patterns and supported HTTP methods, without invoking handlers. Administrator only; does not grant execution.', self::schema( array(
				'namespace' => array( 'type' => 'string', 'maxLength' => 100, 'pattern' => '^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$' ),
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			) ), true ),
			array( 'wp_discover_native_abilities', 'Discover registered public REST abilities and their read/write annotations; discovery does not grant execution access.', self::schema( array(
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
				'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
			) ), true ),
			array( 'wp_list_allowed_integrations', 'Discover the exact owner-allowlisted REST read routes and native read abilities.', self::schema( array() ), true ),
			array(
				'wp_integration_rest_read',
				'Invoke an exact owner-allowlisted GET route using native REST permissions; bounded response.',
				self::schema(
					array(
						'route'      => $name,
						'query_json' => $json,
					),
					array( 'route' )
				),
				true,
			),
			array( 'wp_integration_ability_info', 'Get a registered and owner-allowlisted read ability schema.', self::schema( array( 'name' => $name ), array( 'name' ) ), true ),
			array(
				'wp_integration_run_read_ability',
				'Execute a specifically owner-reviewed read-only WordPress ability with native input validation and permission callback.',
				self::schema(
					array(
						'name'       => $name,
						'input_json' => $json,
					),
					array( 'name' )
				),
				true,
			),
			array(
				'wp_request_rest_write',
				'Stage an exact owner-allowlisted REST mutation for separate administrator browser approval.',
				self::schema(
					array(
						'route'     => $name,
						'method'    => array(
							'type' => 'string',
							'enum' => array( 'POST', 'PUT', 'PATCH', 'DELETE' ),
						),
						'body_json' => $json,
					),
					array( 'route', 'method', 'body_json' )
				),
				false,
			),
			array(
				'wp_request_ability_write',
				'Stage an explicitly owner-allowlisted native write ability for separate administrator browser approval.',
				self::schema(
					array(
						'name'       => $name,
						'input_json' => $json,
					),
					array( 'name' )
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
	private static function cap() {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}}
	private static function config( $constant, $pattern ) {
		if ( ! defined( $constant ) ) {
			return array();
		}
		$raw = constant( $constant );
		if ( ! is_array( $raw ) || count( $raw ) > 100 ) {
			throw new Exception( 'Invalid integration allowlist.' );
		}
		$out = array();
		foreach ( $raw as $v ) {
			if ( is_string( $v ) && preg_match( $pattern, $v ) ) {
				$out[] = $v;
			}
		}
		return array_values( array_unique( $out ) );
	}
	private static function routes() {
		// Exact literal paths only. No wildcards, URLs, query strings, encoded
		// paths, or access to the MCP endpoints themselves.
		$routes = self::config( 'WP_MCP_ALLOWED_REST_READS', '~^/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+){1,9}$~D' );
		return array_values(
			array_filter(
				$routes,
				function ( $r ) {
					return stripos( $r, '/wp-mcp/' ) !== 0;
				}
			)
		);
	}
	private static function abilities() {
		return self::config( 'WP_MCP_ALLOWED_READ_ABILITIES', '~^[a-z0-9-]+/[a-z0-9-]+$~D' );}
	private static function decode( $json, $object = false ) {
		if ( ! is_string( $json ) || strlen( $json ) > 30000 ) {
			throw new Exception( 'Invalid JSON input.' );
		}
		$value = json_decode( $json, false, 24 );
		if ( json_last_error() !== JSON_ERROR_NONE || ( $object && ! is_object( $value ) ) ) {
			throw new Exception( 'Invalid JSON object.' );
		}
		return json_decode( $json, true, 24 );
	}
	private static function bounded( $data ) {
		if ( is_wp_error( $data ) ) {
			throw new Exception( 'Native operation failed: ' . $data->get_error_code() );
		}
		$json = wp_json_encode( $data );
		if ( ! is_string( $json ) || strlen( $json ) > 300000 ) {
			throw new Exception( 'Response exceeds 300 KB.' );
		}
		return $data;
	}
	private static function ability( $name ) {
		if ( ! in_array( $name, self::abilities(), true ) || ! function_exists( 'wp_get_ability' ) || ! ( $a = wp_get_ability( $name ) ) ) {
			throw new Exception( 'Ability not installed or not explicitly allowlisted.' );
		}
		// Require native read-only annotation as well as operator review.
		$meta = $a->get_meta();
		if ( ( $meta['show_in_rest'] ?? false ) !== true || ( $meta['annotations']['readonly'] ?? null ) !== true ) {
			throw new Exception( 'Ability lacks a native read-only annotation.' );
		}
		return $a;
	}
	private static function write_routes() {
		$r = self::config( 'WP_MCP_ALLOWED_REST_WRITES', '~^(POST|PUT|PATCH|DELETE) /[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+){1,9}$~D' );
		return array_values(
			array_filter(
				$r,
				function ( $x ) {
					return stripos( explode( ' ', $x, 2 )[1], '/wp-mcp/' ) !== 0;
				}
			)
		);
	}
	private static function write_abilities() {
		return self::config( 'WP_MCP_ALLOWED_WRITE_ABILITIES', '~^[a-z0-9-]+/[a-z0-9-]+$~D' );}
	private static function safe_payload( $v, $depth = 0 ) {
		if ( $depth > 16 ) {
			throw new Exception( 'Payload too deeply nested.' );
		}
		if ( is_array( $v ) ) {
			foreach ( $v as $k => $x ) {
				if ( is_string( $k ) && ( preg_match( '/^_|(?:password|passwd|secret|token|api[_-]?key|authorization|credential)/i', $k ) || in_array( strtolower( $k ), array( 'rest_route', 'method_override' ), true ) ) ) {
					throw new Exception( 'Transport and secret-bearing fields are prohibited.' );
				}
				self::safe_payload( $x, $depth + 1 );
			}
		}
	}
	public static function review_operation( $kind, $a, $write ) {
		self::cap();
		if ( $kind === 'rest_write' ) {
			if ( ! in_array( $a['method'] . ' ' . $a['route'], self::write_routes(), true ) ) {
				throw new Exception( 'Exact REST method and route not allowlisted.' );
			}
			$body = self::decode( $a['body_json'], true );
			self::safe_payload( $body );
			$found = false;
			foreach ( rest_get_server()->get_routes() as $pattern => $handlers ) {
				if ( ! preg_match( '@^' . $pattern . '$@i', $a['route'] ) ) {
					continue;
				}
				foreach ( $handlers as $h ) {
					if ( ! empty( $h['methods'][ $a['method'] ] ) && isset( $h['permission_callback'] ) && is_callable( $h['permission_callback'] ) ) {
						$found = true;
						break 2;}
				}
			}
			if ( ! $found ) {
				throw new Exception( 'Native write route not registered.' );
			}
			if ( ! $write ) {
				return;
			}
			$req = new WP_REST_Request( $a['method'], $a['route'] );
			$req->set_body_params( $body );
			$res = rest_do_request( $req );
			if ( $res->is_error() || $res->get_status() < 200 || $res->get_status() >= 300 ) {
				throw new Exception( 'Native REST operation rejected.' );
			}
			// Do not store or relay arbitrary potentially sensitive response bodies.
			return array(
				'method'            => $a['method'],
				'route'             => $a['route'],
				'http_status'       => $res->get_status(),
				'readback_required' => true,
			);
		}
		if ( $kind === 'ability_write' ) {
			if ( ! in_array( $a['name'], self::write_abilities(), true ) || ! function_exists( 'wp_get_ability' ) || ! ( $ab = wp_get_ability( $a['name'] ) ) ) {
				throw new Exception( 'Write ability not installed or allowlisted.' );
			}
			$meta = $ab->get_meta();
			if ( ( $meta['show_in_rest'] ?? false ) !== true || ( $meta['annotations']['readonly'] ?? null ) !== false ) {
				throw new Exception( 'Explicit native write annotation required.' );
			}
			$input = isset( $a['input_json'] ) ? self::decode( $a['input_json'] ) : null;
			self::safe_payload( $input );
			$schema = $ab->get_input_schema();
			if ( $schema ) {
				$valid = rest_validate_value_from_schema( $input, $schema, 'input' );
				if ( is_wp_error( $valid ) ) {
					throw new Exception( 'Invalid ability input.' );
				}
			}
			if ( ! $write ) {
				return;
			}
			$result = $ab->execute( $input );
			if ( is_wp_error( $result ) ) {
				throw new Exception( 'Native ability rejected the operation.' );
			}
			return array(
				'ability'                   => $a['name'],
				'native_execution_returned' => true,
				'readback_required'         => true,
			);
		}
		throw new Exception( 'Unknown integration operation.' );
	}
	/**
	 * Inventory publicly registered ability descriptions without executing them.
	 *
	 * @param array $args Pagination.
	 * @return array Bounded discovery report.
	 */
	private static function discover_abilities( $args ) {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return array( 'available' => false, 'abilities' => array(), 'total' => 0 );
		}
		$registered = wp_get_abilities();
		$read = self::abilities();
		$write = self::write_abilities();
		$rows = array();
		foreach ( $registered as $name => $ability ) {
			$meta = $ability->get_meta();
			if ( true !== ( $meta['show_in_rest'] ?? false ) || ! is_string( $name ) ) {
				continue;
			}
			$readonly = $meta['annotations']['readonly'] ?? null;
			$rows[ $name ] = array(
				'name' => $name,
				'description' => wp_check_invalid_utf8( substr( wp_strip_all_tags( $ability->get_description() ), 0, 1000 ), true ),
				'read_only' => is_bool( $readonly ) ? $readonly : null,
				'owner_allowlisted_read' => true === $readonly && in_array( $name, $read, true ),
				'owner_allowlisted_write' => false === $readonly && in_array( $name, $write, true ),
			);
		}
		ksort( $rows, SORT_STRING );
		$page = max( 1, min( 1000, (int) ( $args['page'] ?? 1 ) ) );
		$limit = max( 1, min( 50, (int) ( $args['limit'] ?? 20 ) ) );
		return array( 'available' => true, 'total' => count( $rows ), 'page' => $page, 'limit' => $limit, 'abilities' => array_values( array_slice( $rows, ( $page - 1 ) * $limit, $limit ) ), 'scope' => 'Discovery only. Native permissions and owner allowlists still apply; writes require separate approval.' );
	}

	/**
	 * List registered native route patterns and methods, never call a handler.
	 *
	 * @param array $args Optional namespace and pagination.
	 * @return array Bounded route inventory.
	 */
	private static function discover_rest_routes( $args ) {
		$namespace = $args['namespace'] ?? '';
		if ( ! is_string( $namespace ) || strlen( $namespace ) > 100 || ( '' !== $namespace && ! preg_match( '~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$~D', $namespace ) ) ) {
			throw new Exception( 'Invalid REST namespace.' );
		}
		$server = rest_get_server();
		$namespaces = $server->get_namespaces();
		sort( $namespaces, SORT_STRING );
		$routes = $server->get_routes( $namespace );
		$reads = self::routes();
		$writes = self::write_routes();
		$rows = array();
		foreach ( $routes as $pattern => $handlers ) {
			if ( ! is_string( $pattern ) || strlen( $pattern ) > 500 || 0 === stripos( $pattern, '/wp-mcp/' ) ) {
				continue;
			}
			$methods = array();
			$reviewed = array();
			foreach ( $handlers as $handler ) {
				if ( ! is_array( $handler ) || ! is_callable( $handler['permission_callback'] ?? null ) ) {
					continue;
				}
				foreach ( array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ) as $method ) {
					if ( empty( $handler['methods'][ $method ] ) ) {
						continue;
					}
					$methods[ $method ] = true;
					if ( ( 'GET' === $method && in_array( $pattern, $reads, true ) ) || ( 'GET' !== $method && in_array( $method . ' ' . $pattern, $writes, true ) ) ) {
						$reviewed[ $method ] = true;
					}
				}
			}
			if ( $methods ) {
				$rows[ $pattern ] = array( 'route_pattern' => $pattern, 'methods' => array_keys( $methods ), 'exact_allowlisted_methods' => array_keys( $reviewed ) );
			}
		}
		ksort( $rows, SORT_STRING );
		$page = max( 1, min( 1000, (int) ( $args['page'] ?? 1 ) ) );
		$limit = max( 1, min( 50, (int) ( $args['limit'] ?? 20 ) ) );
		return array(
			'namespace' => $namespace,
			'namespaces' => array_slice( $namespaces, 0, 100 ),
			'namespaces_total' => count( $namespaces ),
			'total' => count( $rows ),
			'page' => $page,
			'limit' => $limit,
			'routes' => array_values( array_slice( $rows, ( $page - 1 ) * $limit, $limit ) ),
			'scope' => 'Registration metadata only; patterns are not executable URLs. Native permission checks and exact owner allowlists remain mandatory.',
		);
	}

	/**
	 * Discover native content types without invoking provider handlers.
	 *
	 * @return array
	 */
	private static function native_content_types() {
		$types = get_post_types( array( 'show_ui' => true ), 'objects' );
		ksort( $types, SORT_STRING );
		$rows = array();
		foreach ( array_slice( $types, 0, 100, true ) as $type => $object ) {
			$taxonomies = array();
			foreach ( get_object_taxonomies( $type, 'objects' ) as $taxonomy ) {
				if ( ! $taxonomy->show_ui ) {
					continue;
				}
				$taxonomies[] = array( 'name' => $taxonomy->name, 'label' => sanitize_text_field( $taxonomy->label ), 'hierarchical' => (bool) $taxonomy->hierarchical, 'can_assign' => current_user_can( $taxonomy->cap->assign_terms ) );
				if ( count( $taxonomies ) >= 50 ) {
					break;
				}
			}
			$rows[] = array( 'type' => $type, 'label' => sanitize_text_field( $object->label ), 'builtin' => (bool) $object->_builtin, 'public' => (bool) $object->public, 'rest_visible' => (bool) $object->show_in_rest, 'supports' => array_slice( array_keys( get_all_post_type_supports( $type ) ), 0, 50 ), 'can_edit' => current_user_can( $object->cap->edit_posts ), 'can_publish' => current_user_can( $object->cap->publish_posts ), 'taxonomies' => $taxonomies, 'custom_read_allowlisted' => self::custom_type_allowed( $type ) );
		}
		return array( 'types' => $rows, 'truncated' => count( $types ) > 100, 'scope' => 'Native UI-visible registered types; discovery never grants access.' );
	}

	/** Explicit opt-in; exclude WordPress core and commerce internal records. */
	private static function custom_type_allowed( $type ) {
		$allowed = defined( 'WP_MCP_ALLOWED_CONTENT_TYPES' ) ? WP_MCP_ALLOWED_CONTENT_TYPES : array();
		$object = is_string( $type ) ? get_post_type_object( $type ) : null;
		return is_array( $allowed ) && count( $allowed ) <= 50 && in_array( $type, $allowed, true ) && $object && ! $object->_builtin && $object->show_ui && ! in_array( $type, array( 'product', 'product_variation', 'shop_order', 'shop_order_refund', 'shop_subscription', 'shop_coupon' ), true );
	}

	/** Read scoped native custom content metadata; never run shortcodes. */
	private static function list_custom_content( $a ) {
		$type = $a['type'] ?? null;
		if ( ! self::custom_type_allowed( $type ) ) {
			throw new Exception( 'Custom content type not allowlisted.' );
		}
		$object = get_post_type_object( $type );
		if ( ! current_user_can( $object->cap->edit_posts ) ) {
			throw new Exception( 'Permission denied.' );
		}
		$page = max( 1, min( 1000, (int) ( $a['page'] ?? 1 ) ) );
		$limit = max( 1, min( 50, (int) ( $a['limit'] ?? 20 ) ) );
		$query = new WP_Query( array( 'post_type' => $type, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'posts_per_page' => $limit + 1, 'offset' => ( $page - 1 ) * $limit, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true, 'ignore_sticky_posts' => true, 'update_post_meta_cache' => false, 'update_post_term_cache' => false ) );
		$rows = array();
		foreach ( array_slice( $query->posts, 0, $limit ) as $post ) {
			if ( ! $post instanceof WP_Post || $type !== $post->post_type || ! WordPress_MCP_Bridge::can_read_content( $post ) ) {
				continue;
			}
			$rows[] = array( 'id' => (int) $post->ID, 'type' => $type, 'title' => sanitize_text_field( $post->post_title ), 'status' => $post->post_status, 'modified_utc' => $post->post_modified_gmt, 'can_edit' => current_user_can( 'edit_post', $post->ID ) );
		}
		return array( 'type' => $type, 'items' => $rows, 'page' => $page, 'limit' => $limit, 'has_more' => count( $query->posts ) > $limit, 'scope' => 'Authorized metadata only; no protected meta or raw content.' );
	}

	public static function dispatch( $n, $a ) {
		self::cap();
		if ( 'wp_list_native_content_types' === $n ) {
			return self::native_content_types();
		}
		if ( 'wp_list_custom_content' === $n ) {
			return self::list_custom_content( $a );
		}
		if ( 'wp_request_mcp_connection_revocation' === $n ) {
			return WP_MCP_Operation_Review::stage( 'oauth_connection_revoke', $a );
		}
		if ( 'wp_get_mcp_client_activity' === $n ) {
			$report = WP_MCP_Audit_Log::client_activity( $a['client_id'], $a['before'] ?? 0, $a['limit'] ?? 20 );
			if ( empty( $a['before'] ) ) {
				$report['latest_recorded_activity_utc'] = $report['events'][0]['time_utc'] ?? null;
			}
			return $report;
		}
		if ( 'wp_list_mcp_connections' === $n ) {
			return WP_MCP_OAuth::connection_inventory( $a['page'] ?? 1, $a['limit'] ?? 20 );
		}
		if ( 'wp_discover_rest_routes' === $n ) {
			return self::discover_rest_routes( $a );
		}
		if ( 'wp_discover_native_abilities' === $n ) {
			return self::discover_abilities( $a );
		}
		if ( $n === 'wp_request_rest_write' ) {
			return WP_MCP_Operation_Review::stage( 'rest_write', $a );
		}
		if ( $n === 'wp_request_ability_write' ) {
			return WP_MCP_Operation_Review::stage( 'ability_write', $a );
		}
		if ( $n === 'wp_list_allowed_integrations' ) {
			return array(
				'rest_write_routes'   => self::write_routes(),
				'write_abilities'     => self::write_abilities(),
				'rest_get_routes'     => self::routes(),
				'read_abilities'      => self::abilities(),
				'abilities_available' => function_exists( 'wp_get_ability' ),
				'policy'              => 'Owner-reviewed exact allowlists; writes require separate browser approval.',
			);
		}
		if ( $n === 'wp_integration_rest_read' ) {
			$route = $a['route'];
			if ( ! in_array( $route, self::routes(), true ) ) {
				throw new Exception( 'REST route not allowlisted.' );
			}
			$q = self::decode( $a['query_json'] ?? '{}', true );
			// Block transport/control parameters which can change routing or
			// impersonate another request. Limit pagination and response scope.
			foreach ( $q as $k => $v ) {
				if ( ! is_string( $k ) || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $k ) || in_array( strtolower( $k ), array( 'rest_route', 'context', '_method', '_wpnonce', '_jsonp', 'password', 'token', 'authorization' ), true ) || ( ! is_scalar( $v ) && $v !== null ) ) {
					throw new Exception( 'Unsupported query parameter.' );
				}
			}
			if ( isset( $q['per_page'] ) && ( ! is_numeric( $q['per_page'] ) || (int) $q['per_page'] < 1 || (int) $q['per_page'] > 50 ) ) {
				throw new Exception( 'per_page must be 1..50.' );
			}
			$q['context'] = 'view';
			$req          = new WP_REST_Request( 'GET', $route );
			$req->set_query_params( $q );
			$res = rest_do_request( $req );
			if ( $res->is_error() ) {
				throw new Exception( 'Native REST operation rejected: ' . $res->get_status() );
			}
			return self::bounded( $res->get_data() );
		}
		$ab = self::ability( $a['name'] );
		if ( $n === 'wp_integration_ability_info' ) {
			return self::bounded(
				array(
					'name'          => $a['name'],
					'description'   => $ab->get_description(),
					'input_schema'  => $ab->get_input_schema(),
					'output_schema' => $ab->get_output_schema(),
					'read_only'     => true,
				)
			);
		}
		if ( $n === 'wp_integration_run_read_ability' ) {
			// execute() checks native permissions, input and output schemas.
			$input = isset( $a['input_json'] ) ? self::decode( $a['input_json'] ) : null;
			return self::bounded( $ab->execute( $input ) );
		}
		throw new Exception( 'Unknown integration operation.' );
	}
}
