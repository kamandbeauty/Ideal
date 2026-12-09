<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Narrow adapter around the installed Rank Math editor's native bulk-meta route. */
final class WP_MCP_Rank_Math {
	private static function schema( $p, $r = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $p,
			'required'             => $r,
			'additionalProperties' => false,
		);}
	private static function available() {
		return defined( 'RANK_MATH_VERSION' ) && is_callable( array( '\\RankMath\\Helper', 'has_cap' ) );}
	public static function definitions() {
		if ( ! self::available() ) {
			return array();
		}
		$target = array(
			'id'          => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'object_type' => array(
				'type' => 'string',
				'enum' => array( 'post', 'term' ),
			),
		);
		$fields = self::schema(
			array(
				'title'                 => array(
					'type'      => 'string',
					'maxLength' => 500,
				),
				'description'           => array(
					'type'      => 'string',
					'maxLength' => 500,
				),
				'primary_focus_keyword' => array(
					'type'      => 'string',
					'maxLength' => 120,
				),
			)
		);
		$page = self::schema( array(
			'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
			'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
		) );
		return array(
			array( 'rank_math_list_404', 'Read native 404 monitor records by hit count, without query strings, referrers or user agents.', $page, true ),
			array( 'rank_math_edit_redirect', 'Edit the destination of an inactive exact native redirect to a public post on this site; preserves the inactive status.', self::schema( array(
				'id' => $target['id'],
				'destination_id' => $target['id'],
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			), array( 'id', 'destination_id', 'expected_sha256' ) ), false ),
			array( 'rank_math_trash_redirect', 'Move a reviewed inactive exact redirect to the native trash, or restore a trashed rule as inactive.', self::schema( array(
				'id' => $target['id'],
				'action' => array( 'type' => 'string', 'enum' => array( 'trash', 'restore' ) ),
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			), array( 'id', 'action', 'expected_sha256' ) ), false ),
			array( 'rank_math_get_redirect', 'Read an exact native redirect state and fingerprint for review.', self::schema( array( 'id' => $target['id'] ), array( 'id' ) ), true ),
			array( 'rank_math_deactivate_redirect', 'Disable a reviewed exact native redirect without deleting it. Requires current fingerprint.', self::schema( array(
				'id' => $target['id'],
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			), array( 'id', 'expected_sha256' ) ), false ),
			array( 'rank_math_activate_404_redirect', 'Activate an existing inactive exact 301 rule matching a freshly reviewed 404 proposal. Requires native permissions and host opt-in. Checks conflicts again and verifies stored status.', self::schema( array(
				'id' => $target['id'],
				'log_id' => $target['id'],
				'destination_id' => $target['id'],
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			), array( 'id', 'log_id', 'destination_id', 'expected_sha256' ) ), false ),
			array( 'rank_math_stage_404_redirect', 'Save an inactive native Rank Math exact redirect from a reviewed 404 proposal. Does not activate the redirect.', self::schema( array(
				'log_id' => $target['id'],
				'destination_id' => $target['id'],
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			), array( 'log_id', 'destination_id', 'expected_sha256' ) ), false ),
			array( 'rank_math_prepare_404_redirect', 'Prepare a same-site exact redirect from an existing native 404 record to a published editable post. Read-only; no redirect is saved.', self::schema( array(
				'log_id' => $target['id'],
				'destination_id' => $target['id'],
			), array( 'log_id', 'destination_id' ) ), true ),
			array( 'rank_math_list_redirects', 'Read native Rank Math redirect inventory with bounded pagination.', $page, true ),
			array( 'rank_math_save_native_schema', 'Create or edit one draft article Schema through the native editor with readback.', self::schema( array(
				'id' => $target['id'],
				'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
				'node_id' => array( 'type' => 'string', 'pattern' => '^(new|schema-[1-9][0-9]*)$' ),
				'schema_json' => array( 'type' => 'string', 'maxLength' => 16000 ),
			), array( 'id', 'expected_sha256', 'node_id', 'schema_json' ) ), false ),
			array( 'rank_math_get_native_schema', 'Read stored native Schema for an editable post; no changes.', self::schema( array( 'id' => $target['id'] ), array( 'id' ) ), true ),
			array( 'rank_math_status', 'Discover installed Rank Math compatibility and conflicting active SEO providers.', self::schema( array() ), true ),
			array( 'rank_math_get_seo', 'Read Rank Math SEO fields, bounded advanced metadata for review, and a current ordinary-edit state hash for one editable post or term.', self::schema( $target, array( 'id', 'object_type' ) ), true ),
			array(
				'rank_math_apply_seo',
				'Update ordinary in-scope SEO through native Rank Math REST editor, exact target and current hash. Preserves omitted fields and indexability. Does not modify Schema settings.',
				self::schema(
					array_merge(
						$target,
						array(
							'expected_sha256' => array(
								'type'    => 'string',
								'pattern' => '^[a-f0-9]{64}$',
							),
							'fields'          => $fields,
							'audit_published' => array( 'type' => 'boolean' ),
						)
					),
					array( 'id', 'object_type', 'expected_sha256', 'fields' )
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
	private static function route() {
		// Match only the two known native editor routes, case-insensitively
		// because installed REST registrations can differ in casing.
		$routes = rest_get_server()->get_routes();
		foreach ( array( 'updatemetabulk', 'updatemeta' ) as $suffix ) {
			foreach ( $routes as $path => $handlers ) {
				if ( strtolower( $path ) !== '/rankmath/v1/' . $suffix ) {
					continue;
				}
				foreach ( $handlers as $h ) {
					if ( ! is_array( $h ) || empty( $h['methods']['POST'] ) || ! is_callable( $h['callback'] ?? null ) || ! is_callable( $h['permission_callback'] ?? null ) ) {
						continue;
					}
					// Do not invoke a custom callback registered at that path.
					$cb     = $h['callback'];
					$class  = $suffix === 'updatemetabulk' ? 'RankMath\Rest\Post' : 'RankMath\Rest\Shared';
					$method = $suffix === 'updatemetabulk' ? 'update_bulk_meta' : 'update_metadata';
					if ( ! is_array( $cb ) || ! is_object( $cb[0] ) || get_class( $cb[0] ) !== $class || $cb[1] !== $method ) {
						continue;
					}
					return array(
						'path' => $path,
						'mode' => $suffix === 'updatemetabulk' ? 'bulk' : 'single',
					);
				}
			}
		}
		return null;
	}
	private static function native_write( $route, $a, $patch, $expected ) {
		$req = new WP_REST_Request( 'POST', $route['path'] );
		if ( $route['mode'] === 'bulk' ) {
			$req->set_body_params(
				array(
					'rows'       => array( (int) $a['id'] => $patch ),
					'objectType' => $a['object_type'],
				)
			);
			return rest_do_request( $req );
		}
		$meta = array();
		foreach ( $expected as $k => $v ) {
			$meta[ 'rank_math_' . $k ] = $v;
		}
		$req->set_body_params(
			array(
				'objectID'   => (int) $a['id'],
				'objectType' => $a['object_type'],
				'meta'       => $meta,
			)
		);
		// Rank Math's single editor endpoint replaces this filter inside its
		// callback. Restore the request's original hook stack on exit.
		global $wp_filter;
		$saved = isset( $wp_filter['is_protected_meta'] ) ? clone $wp_filter['is_protected_meta'] : null;
		try {
			return rest_do_request( $req );} finally {
			if ( $saved ) {
				$wp_filter['is_protected_meta'] = $saved;
			} else {
				unset( $wp_filter['is_protected_meta'] );
			}
			}
	}
	private static function cap() {
		if ( ! self::available() || ! current_user_can( 'manage_options' ) || ! call_user_func( array( '\\RankMath\\Helper', 'has_cap' ), 'onpage_general' ) ) {
			throw new Exception( 'Rank Math administrator permission required.' );
		}
	}
	private static function target( $a ) {
		$id = (int) $a['id'];
		if ( $a['object_type'] === 'post' ) {
			$p = get_post( $id );
			if ( ! $p || ! in_array( $p->post_type, array( 'post', 'page', 'product' ), true ) || ! current_user_can( 'edit_post', $id ) || $p->post_password !== '' || in_array( $p->post_status, array( 'trash', 'auto-draft' ), true ) ) {
				throw new Exception( 'Editable supported post required.' );
			}
			return $p;
		}
		if ( $a['object_type'] === 'term' ) {
			$t   = get_term( $id );
			$tax = $t && ! is_wp_error( $t ) ? get_taxonomy( $t->taxonomy ) : null;
			if ( ! $tax || ! in_array( $t->taxonomy, array( 'category', 'post_tag', 'product_cat', 'product_tag' ), true ) || ! $tax->public || ! current_user_can( 'edit_term', $id ) || ! current_user_can( $tax->cap->edit_terms ) ) {
				throw new Exception( 'Editable public category/tag required.' );
			}
			return $t;
		}
		throw new Exception( 'Invalid target type.' );
	}
	/**
	 * Read bounded advanced metadata for review without permitting writes.
	 *
	 * @param int  $id   Target identifier.
	 * @param bool $post Whether the target is a post.
	 * @return array Stored metadata, not effective rendered SEO settings.
	 */
	private static function advanced( $id, $post ) {
		$fn = $post ? 'get_post_meta' : 'get_term_meta';
		$fields = array();
		foreach ( array( 'canonical_url', 'robots', 'advanced_robots', 'facebook_title', 'facebook_description', 'facebook_image', 'twitter_title', 'twitter_description', 'twitter_image', 'twitter_use_facebook', 'twitter_card_type', 'seo_score' ) as $key ) {
			$value = $fn( $id, 'rank_math_' . $key, true );
			$encoded = wp_json_encode( $value );
			$fields[ $key ] = is_string( $encoded ) && strlen( $encoded ) <= 8192 ? $value : null;
		}
		return $fields;
	}

	private static function state( $a ) {
		$obj    = self::target( $a );
		$id     = (int) $a['id'];
		$post   = $a['object_type'] === 'post';
		$fn     = $post ? 'get_post_meta' : 'get_term_meta';
		$fields = array();
		foreach ( array( 'title', 'description', 'focus_keyword' ) as $k ) {
			$fields[ $k ] = (string) $fn( $id, 'rank_math_' . $k, true );
		}
		$context   = $post ? array( $obj->post_title, $obj->post_content, $obj->post_status, $obj->post_name, $obj->post_modified_gmt ) : array( $obj->name, $obj->description, $obj->slug, $obj->parent );
		$sensitive = array( $fn( $id, 'rank_math_canonical_url', true ), $fn( $id, 'rank_math_robots', true ) );
		return array(
			'id'                              => $id,
			'object_type'                     => $a['object_type'],
			'fields'                          => $fields,
			'primary_focus_keyword_supported' => $post,
			'advanced_read_only'              => self::advanced( $id, $post ),
			'advanced_scope'                  => 'Stored metadata only; empty values may inherit provider defaults. Inspect rendered HTML for effective settings.',
			'sha256'                          => hash( 'sha256', serialize( array( $context, $fields, $sensitive ) ) ),
			'indexability_hash'               => hash( 'sha256', serialize( $sensitive ) ),
		);
	}
	/**
	 * Read a bounded page using the installed provider's own data API.
	 *
	 * @param string $name Tool name.
	 * @param array $a Validated arguments.
	 * @return array Filtered provider records.
	 */
	private static function native_inventory( $name, $a ) {
		$is_404 = 'rank_math_list_404' === $name;
		$module = $is_404 ? '404-monitor' : 'redirections';
		$cap = $is_404 ? '404_monitor' : 'redirections';
		$class = $is_404 ? '\\RankMath\\Monitor\\DB' : '\\RankMath\\Redirections\\DB';
		$method = $is_404 ? 'get_logs' : 'get_redirections';
		if ( ! call_user_func( array( '\\RankMath\\Helper', 'has_cap' ), $cap ) || ! is_callable( array( '\\RankMath\\Helper', 'is_module_active' ) ) || ! call_user_func( array( '\\RankMath\\Helper', 'is_module_active' ), $module ) || ! is_callable( array( $class, $method ) ) ) {
			throw new Exception( 'Rank Math module or permission unavailable.' );
		}
		$page = max( 1, min( 1000, (int) ( $a['page'] ?? 1 ) ) );
		$limit = max( 1, min( 50, (int) ( $a['limit'] ?? 20 ) ) );
		$data = call_user_func( array( $class, $method ), array( 'paged' => $page, 'limit' => $limit, 'orderby' => $is_404 ? 'times_accessed' : 'id', 'order' => 'DESC' ) );
		$rows = array();
		foreach ( array_slice( $data[ $is_404 ? 'logs' : 'redirections' ] ?? array(), 0, $limit ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$item = array();
			$keys = $is_404 ? array( 'id', 'uri', 'times_accessed', 'accessed' ) : array( 'id', 'sources', 'url_to', 'header_code', 'status', 'hits', 'last_accessed' );
			foreach ( $keys as $key ) {
				$value = $row[ $key ] ?? null;
				if ( 'uri' === $key || 'url_to' === $key ) {
					$value = is_string( $value ) ? substr( preg_split( '/[?#]/', $value, 2 )[0], 0, 2048 ) : null;
				}
				if ( 'sources' === $key ) {
					// Source rules may contain sensitive query parameters; omit raw patterns.
					$value = null;
				}
				$item[ $key ] = is_scalar( $value ) ? $value : null;
			}
			$rows[] = $item;
		}
		return array( 'page' => $page, 'limit' => $limit, 'count' => (int) ( $data['count'] ?? 0 ), 'records' => $rows, 'scope' => 'Read-only; sensitive request details and raw redirect sources omitted.' );
	}

	private static function save_schema( $a ) {
		$id = (int) $a['id'];
		$post = self::target( array( 'id' => $id, 'object_type' => 'post' ) );
		if ( 'draft' !== $post->post_status || defined( 'WPSEO_VERSION' ) || ! call_user_func( array( '\\RankMath\\Helper', 'has_cap' ), 'onpage_snippet' ) ) {
			throw new Exception( 'Editable draft and nonconflicting Schema provider required.' );
		}
		$route = null;
		foreach ( rest_get_server()->get_routes() as $path => $handlers ) {
			if ( '/rankmath/v1/updateschemas' !== strtolower( $path ) ) {
				continue;
			}
			foreach ( $handlers as $h ) {
				$cb = $h['callback'] ?? null;
				if ( ! empty( $h['methods']['POST'] ) && is_array( $cb ) && is_object( $cb[0] ) && 'RankMath\\Rest\\Shared' === get_class( $cb[0] ) && 'update_schemas' === $cb[1] && is_callable( $h['permission_callback'] ?? null ) ) {
					$route = $path;
				}
			}
		}
		if ( null === $route ) {
			throw new Exception( 'Native Schema writer unavailable.' );
		}
		$node = json_decode( $a['schema_json'], true, 12 );
		// Limit first writable adapter to plain, factual fields of article nodes.
		$allowed = array( '@type', 'headline', 'description' );
		if ( ! is_array( $node ) || array_diff( array_keys( $node ), $allowed ) || ! in_array( $node['@type'] ?? null, array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) || ! is_string( $node['headline'] ?? null ) || '' === trim( $node['headline'] ) ) {
			throw new Exception( 'Unsupported Schema fields or type.' );
		}
		foreach ( $node as $field => $value ) {
			if ( ! is_string( $value ) || strlen( $value ) > 1000 || sanitize_text_field( $value ) !== $value ) {
				throw new Exception( 'Unsupported Schema fields or type.' );
			}
		}
		$key = 'wp_mcp_rank_math_lock_post_' . $id;
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'SEO operation busy.' );
		}
		try {
			$before = self::dispatch( 'rank_math_get_native_schema', array( 'id' => $id ) );
			if ( ! hash_equals( $before['sha256'], $a['expected_sha256'] ) || 'draft' !== self::target( array( 'id' => $id, 'object_type' => 'post' ) )->post_status ) {
				throw new Exception( 'SEO or content changed; read again.' );
			}
			$node_id = $a['node_id'];
			$previous = null;
			if ( 'new' === $node_id ) {
				if ( ! empty( $before['schemas'] ) ) {
					throw new Exception( 'Existing Schema requires review before adding another node.' );
				}
				$node_id = 'new-' . wp_generate_uuid4();
			} else {
				$previous = $before['schemas'][ $node_id ] ?? null;
				if ( ! is_array( $previous ) || ( $previous['@type'] ?? null ) !== $node['@type'] || isset( $previous['metadata']['shortcode'] ) ) {
					throw new Exception( 'Unsupported Schema fields or type.' );
				}
				$node = array_merge( $previous, $node );
			}
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_body_params( array( 'objectID' => $id, 'objectType' => 'post', 'schemas' => array( $node_id => $node ) ) );
			$response = rest_do_request( $request );
			$after = self::dispatch( 'rank_math_get_native_schema', array( 'id' => $id ) );
			$stored_id = $node_id;
			if ( 'new' === $a['node_id'] ) {
				$ids = array_diff( array_keys( $after['schemas'] ), array_keys( $before['schemas'] ) );
				$stored_id = count( $ids ) === 1 ? reset( $ids ) : '';
			}
			$actual = $after['schemas'][ $stored_id ] ?? null;
			$others_before = $before['schemas'];
			$others_after = $after['schemas'];
			unset( $others_before[ $stored_id ], $others_after[ $stored_id ] );
			$verified = ! $response->is_error() && is_array( $actual ) && $actual === $node && $others_before === $others_after;
			return array( 'verified' => $verified, 'node_id' => $stored_id, 'previous_node' => $previous, 'stored' => $after, 'scope' => 'Draft article Schema only; uncertain writes must be reviewed before retrying.' );
		} finally {
			WP_MCP_Lock::release( $key );
		}
	}

	/**
	 * Prepare a bounded exact redirect proposal without mutating provider state.
	 *
	 * @param array $a Validated identifiers.
	 * @return array Proposal for administrator review.
	 */
	private static function prepare_404_redirect( $a ) {
		$monitor = '\\RankMath\\Monitor\\DB';
		$redirects = '\\RankMath\\Redirections\\DB';
		foreach ( array( '404-monitor' => '404_monitor', 'redirections' => 'redirections' ) as $module => $cap ) {
			if ( ! call_user_func( array( '\\RankMath\\Helper', 'has_cap' ), $cap ) || ! call_user_func( array( '\\RankMath\\Helper', 'is_module_active' ), $module ) ) {
				throw new Exception( 'Rank Math module or permission unavailable.' );
			}
		}
		if ( ! is_callable( array( $monitor, 'get_logs' ) ) || ! is_callable( array( $redirects, 'match_redirections' ) ) ) {
			throw new Exception( 'Rank Math module or permission unavailable.' );
		}
		$id = (int) $a['log_id'];
		$result = call_user_func( array( $monitor, 'get_logs' ), array( 'ids' => array( $id ), 'limit' => 1 ) );
		$row = $result['logs'][0] ?? null;
		$raw = is_array( $row ) ? ( $row['uri'] ?? null ) : null;
		if ( ! is_string( $raw ) || (int) ( $row['id'] ?? 0 ) !== $id || strlen( $raw ) > 512 || ! preg_match( '~^/?[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*/?$~D', $raw ) ) {
			throw new Exception( 'Unsupported 404 source path.' );
		}
		$source = trim( $raw, '/' );
		$post = self::target( array( 'id' => (int) $a['destination_id'], 'object_type' => 'post' ) );
		if ( 'publish' !== $post->post_status || ! is_post_publicly_viewable( $post ) ) {
			throw new Exception( 'Published public destination required.' );
		}
		$url = get_permalink( $post );
		$home = trailingslashit( home_url( '/' ) );
		if ( ! is_string( $url ) || 0 !== strpos( $url, $home ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || wp_parse_url( $url, PHP_URL_QUERY ) !== null || wp_parse_url( $url, PHP_URL_FRAGMENT ) !== null ) {
			throw new Exception( 'Same-site HTTPS permalink required.' );
		}
		$destination = trim( substr( $url, strlen( $home ) ), '/' );
		self::assert_redirect_graph( $source, $url );
		if ( '' === $destination || $destination === $source || url_to_postid( $home . $source . '/' ) || call_user_func( array( $redirects, 'match_redirections' ), $source ) || call_user_func( array( $redirects, 'match_redirections' ), $destination ) ) {
			throw new Exception( 'Redirect conflict or existing source requires review.' );
		}
		return array(
			'log_id' => $id,
			'source' => $source,
			'destination' => $url,
			'header_code' => 301,
			'status' => 'proposal_only',
			'sha256' => hash( 'sha256', serialize( array( $id, $source, (int) $post->ID, $url, 301 ) ) ),
			'scope' => 'Existing native redirects checked; verify live source and destination and other redirect providers before applying.',
		);
	}

	/**
	 * Save an inactive native rule after validating the reviewed proposal again.
	 *
	 * @param array $a Validated identifiers and proposal fingerprint.
	 * @return array Native rule identifier and verification status.
	 */
	private static function stage_404_redirect( $a ) {
		$class = '\\RankMath\\Redirections\\DB';
		if ( defined( 'WPSEO_VERSION' ) || ! is_callable( array( $class, 'add' ) ) || ! is_callable( array( $class, 'get_redirection_by_id' ) ) || ! is_callable( array( $class, 'get_redirections' ) ) ) {
			throw new Exception( 'Native redirect writer unavailable.' );
		}
		$key = 'wp_mcp_rank_math_redirect_lock';
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'SEO operation busy.' );
		}
		try {
			$proposal = self::prepare_404_redirect( $a );
			if ( ! hash_equals( $proposal['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'SEO or content changed; read again.' );
			}
			$sources = array( array( 'pattern' => $proposal['source'], 'comparison' => 'exact' ) );
			// Include inactive rules in duplicate checks; refuse incomplete inventories.
			$data = call_user_func( array( $class, 'get_redirections' ), array( 'status' => 'any', 'limit' => 100, 'paged' => 1 ) );
			if ( ! is_array( $data['redirections'] ?? null ) || ! isset( $data['count'] ) || (int) $data['count'] > 100 || count( $data['redirections'] ) !== (int) $data['count'] ) {
				throw new Exception( 'Redirect inventory requires manual review.' );
			}
			foreach ( $data['redirections'] as $row ) {
				$existing = call_user_func( array( $class, 'get_redirection_by_id' ), (int) $row['id'] );
				if ( ! is_array( $existing ) || ! is_array( $existing['sources'] ?? null ) ) {
					throw new Exception( 'Redirect inventory requires manual review.' );
				}
				foreach ( $existing['sources'] as $source ) {
					if ( 'exact' !== ( $source['comparison'] ?? '' ) || ! is_string( $source['pattern'] ?? null ) || 0 === strcasecmp( trim( $source['pattern'], '/' ), $proposal['source'] ) ) {
						throw new Exception( 'Redirect conflict or existing source requires review.' );
					}
				}
			}
			$id = call_user_func( array( $class, 'add' ), array(
				'sources' => $sources,
				'url_to' => $proposal['destination'],
				'header_code' => 301,
				'status' => 'inactive',
			) );
			$row = is_numeric( $id ) && (int) $id > 0 ? call_user_func( array( $class, 'get_redirection_by_id' ), (int) $id ) : null;
			$verified = is_array( $row ) && 'inactive' === ( $row['status'] ?? null ) && $proposal['destination'] === ( $row['url_to'] ?? null ) && 301 === (int) ( $row['header_code'] ?? 0 ) && $sources === ( $row['sources'] ?? null );
			return array( 'id' => is_numeric( $id ) ? (int) $id : null, 'verified' => $verified, 'status' => $verified ? 'inactive' : 'uncertain', 'scope' => 'Review in Rank Math before activation; do not retry an uncertain write.' );
		} finally {
			WP_MCP_Lock::release( $key );
		}
	}

	/**
	 * Activate a matching inactive rule via native Rank Math update.
	 *
	 * @param array $a Reviewed proposal identity and rule ID.
	 * @return array Stored-state verification; not live HTTP verification.
	 */
	private static function activate_404_redirect( $a ) {
		if ( ! defined( 'WP_MCP_RANK_MATH_REDIRECT_ACTIVATION' ) || true !== WP_MCP_RANK_MATH_REDIRECT_ACTIVATION || defined( 'WPSEO_VERSION' ) ) {
			throw new Exception( 'Native redirect activation requires host opt-in.' );
		}
		$class = '\\RankMath\\Redirections\\DB';
		foreach ( array( 'get_redirection_by_id', 'get_redirections', 'update' ) as $method ) {
			if ( ! is_callable( array( $class, $method ) ) ) {
				throw new Exception( 'Native redirect writer unavailable.' );
			}
		}
		$key = 'wp_mcp_rank_math_redirect_lock';
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'SEO operation busy.' );
		}
		try {
			$proposal = self::prepare_404_redirect( $a );
			if ( ! hash_equals( $proposal['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'SEO or content changed; read again.' );
			}
			$id = (int) $a['id'];
			$sources = array( array( 'pattern' => $proposal['source'], 'comparison' => 'exact' ) );
			$before = call_user_func( array( $class, 'get_redirection_by_id' ), $id );
			if ( ! is_array( $before ) || 'inactive' !== ( $before['status'] ?? null ) || $sources !== ( $before['sources'] ?? null ) || $proposal['destination'] !== ( $before['url_to'] ?? null ) || 301 !== (int) ( $before['header_code'] ?? 0 ) ) {
				throw new Exception( 'Redirect changed or does not match the proposal.' );
			}
			$data = call_user_func( array( $class, 'get_redirections' ), array( 'status' => 'any', 'limit' => 100, 'paged' => 1 ) );
			if ( ! is_array( $data['redirections'] ?? null ) || ! isset( $data['count'] ) || (int) $data['count'] > 100 || count( $data['redirections'] ) !== (int) $data['count'] ) {
				throw new Exception( 'Redirect inventory requires manual review.' );
			}
			foreach ( $data['redirections'] as $entry ) {
				if ( $id === (int) $entry['id'] ) {
					continue;
				}
				$other = call_user_func( array( $class, 'get_redirection_by_id' ), (int) $entry['id'] );
				if ( ! is_array( $other ) || ! is_array( $other['sources'] ?? null ) ) {
					throw new Exception( 'Redirect inventory requires manual review.' );
				}
				foreach ( $other['sources'] as $source ) {
					if ( 'exact' !== ( $source['comparison'] ?? '' ) || ! is_string( $source['pattern'] ?? null ) || 0 === strcasecmp( trim( $source['pattern'], '/' ), $proposal['source'] ) ) {
						throw new Exception( 'Redirect conflict or existing source requires review.' );
					}
				}
			}
			$result = call_user_func( array( $class, 'update' ), array( 'id' => $id, 'sources' => $sources, 'url_to' => $proposal['destination'], 'header_code' => 301, 'status' => 'active' ) );
			$after = call_user_func( array( $class, 'get_redirection_by_id' ), $id );
			$verified = false !== $result && is_array( $after ) && 'active' === ( $after['status'] ?? null ) && $sources === ( $after['sources'] ?? null ) && $proposal['destination'] === ( $after['url_to'] ?? null ) && 301 === (int) ( $after['header_code'] ?? 0 );
			return array( 'id' => $id, 'verified' => $verified, 'status' => $verified ? 'active' : 'uncertain', 'live_http_verified' => false, 'scope' => 'Native stored status only; verify live HTTP behavior and reconcile uncertain writes before retrying.' );
		} finally {
			WP_MCP_Lock::release( $key );
		}
	}

	/**
	 * Read a narrowly supported exact redirect, excluding private URL parameters.
	 *
	 * @param int $id Native rule ID.
	 * @return array Reviewed state.
	 */
	private static function redirect_state( $id ) {
		$class = '\\RankMath\\Redirections\\DB';
		if ( ! call_user_func( array( '\\RankMath\\Helper', 'has_cap' ), 'redirections' ) || ! call_user_func( array( '\\RankMath\\Helper', 'is_module_active' ), 'redirections' ) || ! is_callable( array( $class, 'get_redirection_by_id' ) ) ) {
			throw new Exception( 'Rank Math module or permission unavailable.' );
		}
		$row = call_user_func( array( $class, 'get_redirection_by_id' ), $id );
		if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) !== $id || ! is_array( $row['sources'] ?? null ) || 1 !== count( $row['sources'] ) ) {
			throw new Exception( 'Unsupported redirect rule.' );
		}
		$source = reset( $row['sources'] );
		$url = $row['url_to'] ?? null;
		$home = trailingslashit( home_url( '/' ) );
		if ( ! is_array( $source ) || 'exact' !== ( $source['comparison'] ?? null ) || ! is_string( $source['pattern'] ?? null ) || strlen( $source['pattern'] ) > 512 || ! preg_match( '~^/?[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*/?$~D', $source['pattern'] ) || ! is_string( $url ) || 0 !== strpos( $url, $home ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || wp_parse_url( $url, PHP_URL_QUERY ) !== null || wp_parse_url( $url, PHP_URL_FRAGMENT ) !== null || 301 !== (int) ( $row['header_code'] ?? 0 ) || ! in_array( $row['status'] ?? null, array( 'active', 'inactive', 'trashed' ), true ) ) {
			throw new Exception( 'Unsupported redirect rule.' );
		}
		$state = array( 'id' => $id, 'sources' => $row['sources'], 'url_to' => $url, 'header_code' => 301, 'status' => $row['status'] );
		$state['sha256'] = hash( 'sha256', serialize( $state ) );
		return $state;
	}

	/**
	 * Disable the reviewed rule using the native cache-invalidating writer.
	 *
	 * @param array $a Validated rule ID and fingerprint.
	 * @return array Stored-state verification.
	 */
	private static function deactivate_redirect( $a ) {
		$class = '\\RankMath\\Redirections\\DB';
		if ( ! is_callable( array( $class, 'update' ) ) ) {
			throw new Exception( 'Native redirect writer unavailable.' );
		}
		$key = 'wp_mcp_rank_math_redirect_lock';
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'SEO operation busy.' );
		}
		try {
			$before = self::redirect_state( (int) $a['id'] );
			if ( ! hash_equals( $before['sha256'], $a['expected_sha256'] ) || 'active' !== $before['status'] ) {
				throw new Exception( 'Redirect changed or does not match the proposal.' );
			}
			$patch = $before;
			unset( $patch['sha256'] );
			$patch['status'] = 'inactive';
			$result = call_user_func( array( $class, 'update' ), $patch );
			$after = self::redirect_state( (int) $a['id'] );
			$actual = $after;
			unset( $actual['sha256'] );
			return array( 'verified' => false !== $result && $patch === $actual, 'stored' => $after, 'previous' => $before, 'live_http_verified' => false );
		} finally {
			WP_MCP_Lock::release( $key );
		}
	}

	/**
	 * Mutate an inactive or trashed exact rule, preserving its source.
	 *
	 * @param string $name Tool name.
	 * @param array  $a Reviewed rule identity and parameters.
	 * @return array Verified stored state and prior state.
	 */
	private static function edit_inactive_redirect( $name, $a ) {
		$class = '\\RankMath\\Redirections\\DB';
		if ( ! is_callable( array( $class, 'update' ) ) || ! is_callable( array( $class, 'match_redirections' ) ) ) {
			throw new Exception( 'Native redirect writer unavailable.' );
		}
		$key = 'wp_mcp_rank_math_redirect_lock';
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'SEO operation busy.' );
		}
		try {
			$before = self::redirect_state( (int) $a['id'] );
			if ( ! hash_equals( $before['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'Redirect changed or does not match the proposal.' );
			}
			$patch = $before;
			unset( $patch['sha256'] );
			if ( 'rank_math_trash_redirect' === $name ) {
				if ( 'trash' === $a['action'] && 'inactive' === $before['status'] ) {
					$patch['status'] = 'trashed';
				} elseif ( 'restore' === $a['action'] && 'trashed' === $before['status'] ) {
					$patch['status'] = 'inactive';
				} else {
					throw new Exception( 'Redirect changed or does not match the proposal.' );
				}
			} else {
				if ( 'inactive' !== $before['status'] || defined( 'WPSEO_VERSION' ) ) {
					throw new Exception( 'Inactive redirect and nonconflicting provider required.' );
				}
				$post = self::target( array( 'id' => (int) $a['destination_id'], 'object_type' => 'post' ) );
				if ( 'publish' !== $post->post_status || ! is_post_publicly_viewable( $post ) ) {
					throw new Exception( 'Published public destination required.' );
				}
				$url = get_permalink( $post );
				$home = trailingslashit( home_url( '/' ) );
				if ( ! is_string( $url ) || 0 !== strpos( $url, $home ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || null !== wp_parse_url( $url, PHP_URL_QUERY ) || null !== wp_parse_url( $url, PHP_URL_FRAGMENT ) ) {
					throw new Exception( 'Same-site HTTPS permalink required.' );
				}
				$destination = trim( substr( $url, strlen( $home ) ), '/' );
				$source = reset( $before['sources'] );
				if ( '' === $destination || 0 === strcasecmp( $destination, trim( $source['pattern'], '/' ) ) || call_user_func( array( $class, 'match_redirections' ), $destination ) ) {
					throw new Exception( 'Redirect conflict or existing source requires review.' );
				}
				self::assert_redirect_graph( $source['pattern'], $url, (int) $a['id'] );
				$patch['url_to'] = $url;
			}
			$result = call_user_func( array( $class, 'update' ), $patch );
			$after = self::redirect_state( (int) $a['id'] );
			$actual = $after;
			unset( $actual['sha256'] );
			return array( 'verified' => false !== $result && $patch === $actual, 'stored' => $after, 'previous' => $before, 'scope' => 'No activation. Native trash retention applies; review before restoring or activating.' );
		} finally {
			WP_MCP_Lock::release( $key );
		}
	}

	/**
	 * Normalize a supported local path conservatively for cycle detection.
	 *
	 * @param string $path Relative path.
	 * @return string|null Normalized path or unsupported.
	 */
	private static function redirect_graph_path( $path ) {
		if ( ! is_string( $path ) || strlen( $path ) > 2048 || ! preg_match( '~^/?[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*/?$~D', $path ) ) {
			return null;
		}
		return strtolower( trim( $path, '/' ) );
	}

	/**
	 * Walk a bounded graph including the proposed edge. Reject ambiguous paths.
	 *
	 * @param array  $edges Normalized source-to-destination mapping.
	 * @param string $source Proposed source.
	 * @param string $destination Proposed destination.
	 * @return string Graph outcome.
	 */
	public static function redirect_graph_result( $edges, $source, $destination ) {
		$visited = array( $source => true );
		$current = $destination;
		for ( $i = 0; $i <= 100; ++$i ) {
			if ( isset( $visited[ $current ] ) ) {
				return 'cycle';
			}
			$visited[ $current ] = true;
			if ( ! array_key_exists( $current, $edges ) ) {
				return 'terminal';
			}
			if ( ! is_string( $edges[ $current ] ) || '' === $edges[ $current ] ) {
				return 'ambiguous';
			}
			$current = $edges[ $current ];
		}
		return 'limit';
	}

	/**
	 * Check the complete bounded native active-rule graph before writing.
	 * Non-exact or unsupported active rules require manual review.
	 *
	 * @param string $source Proposed source.
	 * @param string $url Proposed same-site destination.
	 * @param int    $exclude Rule being edited, or zero.
	 * @return void
	 */
	private static function assert_redirect_graph( $source, $url, $exclude = 0 ) {
		$class = '\\RankMath\\Redirections\\DB';
		$home = trailingslashit( home_url( '/' ) );
		$source = self::redirect_graph_path( $source );
		$destination = is_string( $url ) && 0 === strpos( $url, $home ) ? self::redirect_graph_path( substr( $url, strlen( $home ) ) ) : null;
		if ( null === $source || null === $destination || ! is_callable( array( $class, 'get_redirections' ) ) || ! is_callable( array( $class, 'get_redirection_by_id' ) ) ) {
			throw new Exception( 'Redirect graph requires manual review.' );
		}
		$data = call_user_func( array( $class, 'get_redirections' ), array( 'status' => 'active', 'limit' => 100, 'paged' => 1 ) );
		if ( ! is_array( $data['redirections'] ?? null ) || ! isset( $data['count'] ) || (int) $data['count'] > 100 || count( $data['redirections'] ) !== (int) $data['count'] ) {
			throw new Exception( 'Redirect graph requires manual review.' );
		}
		$edges = array();
		foreach ( $data['redirections'] as $entry ) {
			$id = (int) ( $entry['id'] ?? 0 );
			if ( $exclude === $id && $id > 0 ) {
				continue;
			}
			$row = call_user_func( array( $class, 'get_redirection_by_id' ), $id );
			if ( ! is_array( $row ) || 'active' !== ( $row['status'] ?? null ) || ! is_array( $row['sources'] ?? null ) || ! $row['sources'] ) {
				throw new Exception( 'Redirect graph requires manual review.' );
			}
			$target = $row['url_to'] ?? null;
			$next = is_string( $target ) && 0 === strpos( $target, $home ) ? self::redirect_graph_path( substr( $target, strlen( $home ) ) ) : null;
			foreach ( $row['sources'] as $rule ) {
				$from = 'exact' === ( $rule['comparison'] ?? null ) ? self::redirect_graph_path( $rule['pattern'] ?? null ) : null;
				if ( null === $from || count( $edges ) >= 100 || array_key_exists( $from, $edges ) || $from === $source ) {
					throw new Exception( 'Redirect graph requires manual review.' );
				}
				$edges[ $from ] = $next;
			}
		}
		$outcome = self::redirect_graph_result( $edges, $source, $destination );
		if ( 'cycle' === $outcome ) {
			throw new Exception( 'Redirect loop detected.' );
		}
		if ( 'terminal' !== $outcome ) {
			throw new Exception( 'Redirect graph requires manual review.' );
		}
	}

	public static function dispatch( $n, $a ) {
		self::cap();
		if ( in_array( $n, array( 'rank_math_edit_redirect', 'rank_math_trash_redirect' ), true ) ) {
			return self::edit_inactive_redirect( $n, $a );
		}
		if ( 'rank_math_get_redirect' === $n ) {
			return self::redirect_state( (int) $a['id'] );
		}
		if ( 'rank_math_deactivate_redirect' === $n ) {
			return self::deactivate_redirect( $a );
		}
		if ( 'rank_math_activate_404_redirect' === $n ) {
			return self::activate_404_redirect( $a );
		}
		if ( 'rank_math_stage_404_redirect' === $n ) {
			return self::stage_404_redirect( $a );
		}
		if ( 'rank_math_prepare_404_redirect' === $n ) {
			return self::prepare_404_redirect( $a );
		}
		if ( 'rank_math_save_native_schema' === $n ) {
			return self::save_schema( $a );
		}
		if ( in_array( $n, array( 'rank_math_list_404', 'rank_math_list_redirects' ), true ) ) {
			return self::native_inventory( $n, $a );
		}
		if ( 'rank_math_get_native_schema' === $n ) {
			$id = (int) $a['id'];
			self::target( array( 'id' => $id, 'object_type' => 'post' ) );
			if ( ! call_user_func( array( '\\RankMath\\Helper', 'has_cap' ), 'onpage_snippet' ) || ! is_callable( array( '\\RankMath\\Schema\\DB', 'get_schemas' ) ) ) {
				throw new Exception( 'Rank Math module or permission unavailable.' );
			}
			$schemas = call_user_func( array( '\\RankMath\\Schema\\DB', 'get_schemas' ), $id, 'postmeta', true );
			$json = wp_json_encode( $schemas );
			if ( ! is_array( $schemas ) || ! is_string( $json ) || strlen( $json ) > 65536 ) {
				throw new Exception( 'Response too large; request fewer items.' );
			}
			return array( 'id' => $id, 'schemas' => $schemas, 'sha256' => hash( 'sha256', serialize( $schemas ) ), 'scope' => 'Stored native Schema; not rendered Google validation.' );
		}
		if ( $n === 'rank_math_status' ) {
			return array(
				'version'                     => defined( 'RANK_MATH_VERSION' ) ? RANK_MATH_VERSION : null,
				'native_write_route'          => self::route() !== null,
				'native_write_mode'           => self::route()['mode'] ?? null,
				'registration_setup_required' => is_callable( array( '\\RankMath\\Helper', 'is_invalid_registration' ) ) ? call_user_func( array( '\\RankMath\\Helper', 'is_invalid_registration' ) ) : null,
				'yoast_conflict'              => defined( 'WPSEO_VERSION' ),
				'supported_scope'             => 'title, description, primary post keyword; public category/tag title and description',
				'advanced_metadata_read_only' => true,
				'schema_write_supported'      => 'draft_article_fields_only',
			);
		}
		if ( $n === 'rank_math_get_seo' ) {
			return self::state( $a );
		}
		if ( $n !== 'rank_math_apply_seo' || defined( 'WPSEO_VERSION' ) || ! ( $route = self::route() ) ) {
			throw new Exception( 'Rank Math writer unavailable or conflicting SEO provider active.' );
		}
		$key = 'wp_mcp_rank_math_lock_' . ( $a['object_type'] === 'post' ? 'post' : 'term' ) . '_' . $a['id'];
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			throw new Exception( 'SEO operation busy.' );
		}
		try {
			$before = self::state( $a );
			if ( ! hash_equals( $before['sha256'], $a['expected_sha256'] ) ) {
				throw new Exception( 'SEO or content changed; read again.' );
			}
			$patch    = array();
			$expected = array();
			foreach ( $a['fields'] as $k => $v ) {
				if ( ! is_string( $v ) || strlen( $v ) > 2000 ) {
					throw new Exception( 'Invalid SEO field.' );
				}
				$v = sanitize_text_field( $v );
				if ( $k === 'primary_focus_keyword' ) {
					if ( $a['object_type'] !== 'post' || strpos( $v, ',' ) !== false ) {
						throw new Exception( 'Single primary post keyword required; category keywords unsupported by this adapter.' );
					}
					$keywords                  = explode( ',', $before['fields']['focus_keyword'] );
					$keywords[0]               = $v;
					$patch['focus_keyword']    = $v;
					$expected['focus_keyword'] = implode( ',', $keywords );
				} elseif ( in_array( $k, array( 'title', 'description' ), true ) ) {
					$patch[ $k ]    = $v;
					$expected[ $k ] = $v;
				} else {
					throw new Exception( 'Unsupported field.' );
				}
			}
			if ( ! $patch ) {
				throw new Exception( 'No SEO fields supplied.' );
			}
			$response = self::native_write( $route, $a, $patch, $expected );
			$after    = self::state( $a );
			$status   = array();
			$undo     = array();
			foreach ( $expected as $k => $v ) {
				$status[ $k ] = $after['fields'][ $k ] === $v ? 'verified' : 'readback_differs';
				if ( $before['fields'][ $k ] !== $after['fields'][ $k ] ) {
					$undo[ $k === 'focus_keyword' ? 'primary_focus_keyword' : $k ] = $k === 'focus_keyword' ? explode( ',', $before['fields'][ $k ] )[0] : $before['fields'][ $k ];
				}
			}
			$r = array(
				'stored'                    => $after,
				'field_status'              => $status,
				'undo_fields'               => $undo,
				'undo_expected_sha256'      => $after['sha256'],
				'native_error_or_uncertain' => $response->is_error() || $before['indexability_hash'] !== $after['indexability_hash'],
				'audit'                     => array( 'inspection' => 'not_requested' ),
			);
			if ( ! empty( $a['audit_published'] ) ) {
				try {
					if ( $a['object_type'] === 'post' ) {
						$r['audit'] = WP_MCP_SEO_Audit::dispatch( 'wp_seo_output_audit', array( 'id' => $a['id'] ) );
					} else {
						$t = self::target( $a );$r['audit'] = WP_MCP_SEO_Audit::dispatch(
							'wp_seo_term_output_audit',
							array(
								'term_id'  => $t->term_id,
								'taxonomy' => $t->taxonomy,
							)
						);}
				} catch ( Throwable $e ) {
					$r['audit'] = array( 'inspection' => 'unavailable_or_unpublished' );}
			}
			return $r;
		} finally {
			WP_MCP_Lock::release( $key );}
	}
}
