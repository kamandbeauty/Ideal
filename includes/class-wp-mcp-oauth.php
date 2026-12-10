<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Self-hosted OAuth authorization-code/PKCE prototype for a preconfigured public client.
 * Preconfigured client, rotating refresh tokens, HTTPS root-domain WP install.
 */
final class WP_MCP_OAuth {
	const READ             = 'wp:read';
	const WRITE            = 'wp:write';
	const CHATGPT_CLIENT   = 'https://chatgpt.com/oauth/client.json';
	const CHATGPT_REDIRECT = 'https://chatgpt.com/connector_platform_oauth_redirect';

	public static function boot() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'template_redirect', array( __CLASS__, 'discovery' ), 0 );
		add_action( 'admin_post_wp_mcp_authorize', array( __CLASS__, 'authorize' ) );
		add_action( 'admin_post_nopriv_wp_mcp_authorize', array( __CLASS__, 'authorize' ) );
		add_action( 'admin_init', array( __CLASS__, 'install' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wp_mcp_revoke', array( __CLASS__, 'revoke' ) );
		add_action( 'admin_post_wp_mcp_connection_settings', array( __CLASS__, 'connection_settings' ) );
		add_action( 'admin_post_wp_mcp_revoke_family', array( __CLASS__, 'revoke_one' ) );
		add_action( 'admin_post_wp_mcp_client_settings', array( __CLASS__, 'save_client_settings' ) );
		add_action( 'wp_mcp_oauth_cleanup', array( __CLASS__, 'cleanup' ) );
	}
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'mcp_oauth_grants'; }
	public static function install() {
		if ( ! wp_next_scheduled( 'wp_mcp_oauth_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wp_mcp_oauth_cleanup' );
		}
		if ( get_option( 'wp_mcp_oauth_db_version' ) === '1' ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$collate = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $table (
            token_hash char(64) NOT NULL,
            kind varchar(12) NOT NULL,
            user_id bigint unsigned NOT NULL,
            expires bigint unsigned NOT NULL,
            payload text NOT NULL,
            PRIMARY KEY  (token_hash),
            KEY expires (expires),
            KEY user_id (user_id)
        ) $collate;"
		);
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			update_option( 'wp_mcp_oauth_db_version', '1', false );
		}
	}
	public static function cleanup() {
		global $wpdb;
		// Expired grants are already rejected by lookup. Bound maintenance
		// work so a backlog cannot produce one unbounded DELETE transaction.
		$cutoff = time();
		for ( $batch = 0; $batch < 5; $batch++ ) {
			$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires <= %d ORDER BY expires ASC LIMIT 1000', self::table(), $cutoff ) );
			if ( false === $deleted || '' !== $wpdb->last_error || $deleted < 1000 ) {
				break;
			}
		}
		// Only remove expired client counters, using the same fixed minute window.
		$prefix = $wpdb->esc_like( 'wp_mcp_rate_mcp_client_' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE option_name LIKE %s AND CAST(SUBSTRING_INDEX(option_value,':',1) AS UNSIGNED) < %d LIMIT 500", $wpdb->options, $prefix, (int) floor( time() / 60 ) - 1440 ) );
	}
	public static function deactivate() {
		wp_clear_scheduled_hook( 'wp_mcp_oauth_cleanup' ); }
    /** Database-backed, fixed-window counters. Only trusted REMOTE_ADDR is used.
     * Fixed hashed buckets bound storage; collisions may conservatively throttle.
     */
    public static function throttle( $kind, $identity, $limit, $window = 60 ) {
		global $wpdb;
		if ( ! in_array( $kind, array( 'mcp', 'mcp_global', 'mcp_user', 'mcp_client', 'token', 'register', 'consent', 'image', 'stepup', 'stepup_enroll' ), true ) ) {
			return false;
		}
		$window = max( 60, min( 3600, (int) $window ) );
		$epoch  = (int) floor( time() / $window );
		// Client IDs reaching this branch have already been authenticated.
		// Exact hashed keys isolate clients; cleanup below bounds retired entries.
		$bucket = 'mcp_client' === $kind ? hash_hmac( 'sha256', (string) $identity, wp_salt( 'auth' ) ) : hexdec( substr( hash_hmac( 'sha256', (string) $identity, wp_salt( 'auth' ) ), 0, 3 ) ) % 256;
		$key    = 'wp_mcp_rate_' . $kind . '_' . $bucket;
		$prefix = $epoch . ':';
		// All counters live in the non-autoloaded options table. Atomic increment
		// under the unique option_name index; no proxy headers are trusted.
		$sql = $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no') ON DUPLICATE KEY UPDATE option_value=IF(SUBSTRING_INDEX(option_value,':',1)=%s,CONCAT(%s,LEAST(100000,CAST(SUBSTRING_INDEX(option_value,':',-1) AS UNSIGNED)+1)),%s)", $key, $prefix . '1', (string) $epoch, $prefix, $prefix . '1' );
		if ( $wpdb->query( $sql ) === false ) {
			return false;
		}
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $key ) );
		return '' === $wpdb->last_error && is_string( $value ) && 0 === strpos( $value, $prefix ) && preg_match( '/^[1-9][0-9]{0,5}$/D', substr( $value, strlen( $prefix ) ) ) && (int) substr( $value, strlen( $prefix ) ) <= $limit;
	}
	/**
	 * Apply a separate minute quota to an authenticated OAuth client.
	 *
	 * @param array $identity Verified access grant.
	 * @return bool Whether the client remains within its quota.
	 */
	public static function admit_client( $identity ) {
		if ( ! self::valid_grant_binding( $identity ) ) {
			return false;
		}
		$id = $identity['client_id'] ?? self::cfg()['client_id'];
		$client = self::client_config( $id );
		$limit = $client['requests_per_minute'] ?? 120;
		return self::throttle( 'mcp_client', $id, $limit, 60 );
	}

	public static function remote_address() {
		$address = $_SERVER['REMOTE_ADDR'] ?? null;
		return is_string( $address ) && strlen( $address ) <= 45 && false !== filter_var( $address, FILTER_VALIDATE_IP ) ? $address : 'unknown';
	}
	private static function chatgpt_mode() {
		return ! defined( 'WP_MCP_OAUTH_CLIENT_ID' ) && ! defined( 'WP_MCP_OAUTH_REDIRECT_URI' ) && get_option( 'wp_mcp_chatgpt_cimd', 'no' ) === 'yes';
	}
	/**
	 * Additional public clients are explicitly configured by the site owner.
	 * No caller-supplied metadata URL is fetched.
	 *
	 * @return array Validated client map.
	 */
	private static function raw_clients() {
		$manual = defined( 'WP_MCP_OAUTH_CLIENTS' ) ? WP_MCP_OAUTH_CLIENTS : array();
		$saved = get_option( 'wp_mcp_oauth_clients', array() );
		if ( ! is_array( $manual ) || ! is_array( $saved ) ) {
			return array();
		}
		return $manual + $saved;
	}

	private static function additional_clients() {
		$raw = self::raw_clients();
		if ( ! is_array( $raw ) || count( $raw ) > 30 ) {
			return array();
		}
		$out = array();
		$primary = self::cfg();
		foreach ( $raw as $id => $config ) {
			if ( ! is_string( $id ) || ! preg_match( '~^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$~D', $id ) || $id === $primary['client_id'] || ! is_array( $config ) || true !== ( $config['enabled'] ?? false ) ) {
				continue;
			}
			$url = $config['redirect_uri'] ?? null;
			$scopes = $config['scopes'] ?? null;
			if ( ! is_string( $url ) || strlen( $url ) > 2048 || preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) || ! is_array( $scopes ) || ! $scopes || count( $scopes ) > 250 ) {
				continue;
			}
			$parts = wp_parse_url( $url );
			if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? null ) || empty( $parts['host'] ) || isset( $parts['user'], $parts['pass'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) || isset( $parts['query'] ) ) {
				continue;
			}
			$valid = true;
			foreach ( $scopes as $scope ) {
				if ( ! is_string( $scope ) || ! preg_match( '~^wp:(?:read|write|tool:[a-zA-Z0-9_-]+)$~D', $scope ) ) {
					$valid = false;
					break;
				}
			}
			if ( ! $valid ) {
				continue;
			}
			$scopes = array_values( array_unique( $scopes ) );
			sort( $scopes, SORT_STRING );
			$out[ $id ] = array( 'client_id' => $id, 'redirect_uri' => $url, 'scopes' => $scopes );
			if ( isset( $config['requests_per_minute'] ) ) {
				if ( ! is_int( $config['requests_per_minute'] ) || $config['requests_per_minute'] < 1 || $config['requests_per_minute'] > 180 ) {
					unset( $out[ $id ] );
					continue;
				}
				$out[ $id ]['requests_per_minute'] = $config['requests_per_minute'];
			}
			foreach ( array( 'access_minutes' => 60, 'connection_days' => 7 ) as $field => $maximum ) {
				if ( isset( $config[ $field ] ) ) {
					if ( ! is_int( $config[ $field ] ) || $config[ $field ] < 1 || $config[ $field ] > $maximum ) {
						unset( $out[ $id ] );
						continue 2;
					}
					$out[ $id ][ $field ] = $config[ $field ];
				}
			}
			if ( isset( $config['revision'] ) && is_string( $config['revision'] ) ) {
				$out[ $id ]['revision'] = $config['revision'];
			}
		}
		return $out;
	}

	/**
	 * Resolve only an exact owner-configured identifier.
	 *
	 * @param string $id Client identifier.
	 * @return array|null Client configuration.
	 */
	public static function client_config( $id ) {
		if ( ! is_string( $id ) || '' === $id || strlen( $id ) > 256 ) {
			return null;
		}
		$primary = self::cfg();
		if ( hash_equals( $primary['client_id'], $id ) ) {
			return $primary;
		}
		$clients = self::additional_clients();
		return $clients[ $id ] ?? null;
	}

	private static function cfg() {
		if ( self::chatgpt_mode() ) {
			return array(
				'client_id'    => self::CHATGPT_CLIENT,
				'redirect_uri' => self::CHATGPT_REDIRECT,
);
		}
		return array(
			'client_id'    => defined( 'WP_MCP_OAUTH_CLIENT_ID' ) ? (string) WP_MCP_OAUTH_CLIENT_ID : '',
			'redirect_uri' => defined( 'WP_MCP_OAUTH_REDIRECT_URI' ) ? (string) WP_MCP_OAUTH_REDIRECT_URI : '',
		);
	}
    /** Restricted CIMD support: never fetch a caller-supplied URL.
     * Public-client PKCE only; the fixed HTTPS origin is administrator opt-in.
     */
    public static function valid_chatgpt_metadata( $doc ) {
		if ( ! is_array( $doc ) || ( $doc['client_id'] ?? null ) !== self::CHATGPT_CLIENT || ! is_array( $doc['redirect_uris'] ?? null ) || ! in_array( self::CHATGPT_REDIRECT, $doc['redirect_uris'], true ) ) {
			return false;
		}
		$methods = $doc['token_endpoint_auth_methods_supported'] ?? array( $doc['token_endpoint_auth_method'] ?? 'client_secret_basic' );
		return is_array( $methods ) && in_array( 'none', $methods, true );
	}
	private static function client_metadata_ready( $client_id = null ) {
		if ( ! self::chatgpt_mode() || ( null !== $client_id && self::CHATGPT_CLIENT !== $client_id ) ) {
			return true;
		}
		if ( get_transient( 'wp_mcp_chatgpt_metadata_ok' ) === 'yes' ) {
			return true;
		}
		$r = wp_safe_remote_get(
			self::CHATGPT_CLIENT,
			array(
				'timeout'             => 8,
				'redirection'         => 0,
				'sslverify'           => true,
				'limit_response_size' => 32768,
				'headers'             => array( 'Accept' => 'application/json' ),
)
		);
		if ( is_wp_error( $r ) || wp_remote_retrieve_response_code( $r ) !== 200 ) {
			return false;
		}
		$doc = json_decode( wp_remote_retrieve_body( $r ), true, 16 );
		if ( ! self::valid_chatgpt_metadata( $doc ) ) {
			return false;
		}
		set_transient( 'wp_mcp_chatgpt_metadata_ok', 'yes', 300 );
		return true;
	}
	public static function issuer() {
		return untrailingslashit( home_url( '/' ) ); }
	public static function resource() {
		return rest_url( 'wp-mcp/v1/mcp' ); }
	public static function metadata_url() {
		return rest_url( 'wp-mcp/v1/oauth-resource' ); }
	public static function enabled() {
		$c     = self::cfg();
		$parts = wp_parse_url( $c['redirect_uri'] );
		return ( ( $c['client_id'] !== '' && strlen( $c['client_id'] ) <= 256
			&& is_array( $parts ) && isset( $parts['scheme'], $parts['host'] ) && $parts['scheme'] === 'https'
			&& ! isset( $parts['fragment'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) ) || self::additional_clients() )
			&& wp_parse_url( self::issuer(), PHP_URL_SCHEME ) === 'https'
			&& in_array( wp_parse_url( self::issuer(), PHP_URL_PATH ), array( null, '', '/' ), true )
			&& wp_parse_url( self::resource(), PHP_URL_SCHEME ) === 'https'
			&& strpos( self::resource(), '?' ) === false
			&& get_option( 'wp_mcp_oauth_db_version' ) === '1';
	}
	public static function granular() {
		return defined( 'WP_MCP_GRANULAR_OAUTH' ) && WP_MCP_GRANULAR_OAUTH === true;}
	public static function tool_scope( $name, $read_only ) {
		return self::granular() ? 'wp:tool:' . $name : ( $read_only ? self::READ : self::WRITE );
	}
	public static function supported_scopes() {
		if ( ! self::granular() ) {
			return array( self::READ, self::WRITE );
		}
		$scopes = array();
		foreach ( WordPress_MCP_Bridge::registered_tools() as $tool ) {
			$scopes[] = self::tool_scope( $tool['name'], $tool['annotations']['readOnlyHint'] );
		}
		sort( $scopes, SORT_STRING );
		return array_values( array_unique( $scopes ) );
	}
	private static function binding( $client_id = null ) {
		$client = null === $client_id ? self::cfg() : self::client_config( $client_id );
		if ( null === $client ) {
			return '';
		}
		$parts = array( $client, self::issuer(), self::resource() );
		// Preserve existing grants in legacy mode; strict mode never inherits
		// a broad token or previously queued broad authority.
		if ( self::granular() ) {
			$parts[] = 'exact-tool-scopes-v1';
		}
		if ( defined( 'WP_MCP_OAUTH_POLICY_EPOCH' ) ) {
			$parts[] = (string) WP_MCP_OAUTH_POLICY_EPOCH;
		}
		return hash( 'sha256', wp_json_encode( $parts ) );
	}
	/**
	 * Dynamic registration is explicitly enabled by the owner.
	 *
	 * @return bool
	 */
	private static function registration_enabled() {
		return defined( 'WP_MCP_OAUTH_DCR' ) && true === WP_MCP_OAUTH_DCR;
	}

	/**
	 * Register a restricted public client pending administrator approval.
	 * Registration does not confer any WordPress privileges.
	 *
	 * @param WP_REST_Request $request Incoming registration.
	 * @return WP_REST_Response
	 */
	public static function register_client( WP_REST_Request $request ) {
		if ( ! self::registration_enabled() || ! self::enabled() || ! is_ssl() || WP_MCP_Security_Policy::stopped() ) {
			return self::response( array( 'error' => 'temporarily_unavailable' ), 503 );
		}
		if ( strlen( $request->get_body() ) > 8192 || ! $request->is_json_content_type() ) {
			return self::response( array( 'error' => 'invalid_client_metadata' ), 400 );
		}
		if ( ! self::throttle( 'register', self::remote_address(), 5 ) || ! self::throttle( 'register', 'site-registration', 20 ) ) {
			return new WP_REST_Response( array( 'error' => 'temporarily_unavailable' ), 429, array( 'Retry-After' => '60', 'Cache-Control' => 'no-store' ) );
		}
		$p = $request->get_json_params();
		if ( ! is_array( $p ) || array_diff( array_keys( $p ), array( 'redirect_uris', 'client_name', 'token_endpoint_auth_method', 'grant_types', 'response_types', 'scope', 'application_type', 'software_id', 'software_version' ) ) ) {
			return self::response( array( 'error' => 'invalid_client_metadata' ), 400 );
		}
		$redirects = $p['redirect_uris'] ?? null;
		$url = is_array( $redirects ) && count( $redirects ) === 1 ? reset( $redirects ) : null;
		$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
		if ( ! is_string( $url ) || strlen( $url ) > 2048 || preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) || ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? null ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) || isset( $parts['query'] ) ) {
			return self::response( array( 'error' => 'invalid_redirect_uri' ), 400 );
		}
		$grants = $p['grant_types'] ?? array( 'authorization_code' );
		if ( 'none' !== ( $p['token_endpoint_auth_method'] ?? 'none' ) || ! is_array( $grants ) || ! in_array( 'authorization_code', $grants, true ) || array_diff( $grants, array( 'authorization_code', 'refresh_token' ) ) || array( 'code' ) !== ( $p['response_types'] ?? array( 'code' ) ) ) {
			return self::response( array( 'error' => 'invalid_client_metadata' ), 400 );
		}
		$scopes = self::scopes( $p['scope'] ?? ( self::granular() ? '' : self::READ ) );
		if ( ! $scopes ) {
			return self::response( array( 'error' => 'invalid_client_metadata' ), 400 );
		}
		$name = $p['client_name'] ?? 'MCP client';
		if ( ! is_string( $name ) || strlen( $name ) > 128 || '' === trim( $name ) || sanitize_text_field( $name ) !== $name ) {
			return self::response( array( 'error' => 'invalid_client_metadata' ), 400 );
		}
		$key = 'wp_mcp_oauth_clients_lock';
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			return self::response( array( 'error' => 'temporarily_unavailable' ), 503 );
		}
		try {
			$saved = WP_MCP_Lock::fresh_option( 'wp_mcp_oauth_clients', array() );
			$manual = defined( 'WP_MCP_OAUTH_CLIENTS' ) ? WP_MCP_OAUTH_CLIENTS : array();
			if ( ! is_array( $saved ) || ! is_array( $manual ) ) {
				return self::response( array( 'error' => 'server_error' ), 500 );
			}
			foreach ( $saved as $existing_id => $config ) {
				if ( is_array( $config ) && ! empty( $config['pending_registration'] ) && false === ( $config['enabled'] ?? null ) && (int) ( $config['registered_at'] ?? 0 ) < time() - DAY_IN_SECONDS ) {
					unset( $saved[ $existing_id ] );
				}
			}
			if ( count( $manual + $saved ) >= 30 ) {
				return self::response( array( 'error' => 'temporarily_unavailable' ), 503 );
			}
			$id = 'mcp-' . bin2hex( random_bytes( 20 ) );
			if ( isset( $manual[ $id ] ) || isset( $saved[ $id ] ) || $id === self::cfg()['client_id'] ) {
				return self::response( array( 'error' => 'server_error' ), 500 );
			}
			$now = time();
			$saved[ $id ] = array( 'redirect_uri' => $url, 'scopes' => $scopes, 'enabled' => false, 'pending_registration' => true, 'registered_at' => $now, 'client_name' => $name, 'revision' => bin2hex( random_bytes( 16 ) ), 'requests_per_minute' => 120 );
			if ( ! update_option( 'wp_mcp_oauth_clients', $saved, false ) ) {
				return self::response( array( 'error' => 'server_error' ), 500 );
			}
			return self::response( array( 'client_id' => $id, 'client_id_issued_at' => $now, 'client_name' => $name, 'redirect_uris' => array( $url ), 'token_endpoint_auth_method' => 'none', 'grant_types' => array( 'authorization_code', 'refresh_token' ), 'response_types' => array( 'code' ), 'scope' => implode( ' ', $scopes ), 'registration_status' => 'pending_administrator_approval' ), 201 );
		} finally {
			WP_MCP_Lock::release( $key );
		}
	}

	public static function routes() {
		if ( self::registration_enabled() ) {
			register_rest_route( 'wp-mcp/v1', '/oauth-register', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => array( __CLASS__, 'register_client' ) ) );
		}
		register_rest_route(
			'wp-mcp/v1',
			'/oauth-resource',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'resource_metadata' ),
)
		);
		register_rest_route(
			'wp-mcp/v1',
			'/oauth-token',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'token' ),
)
		);
	}
	public static function resource_metadata() {
		if ( ! self::enabled() || ! is_ssl() ) {
			return new WP_REST_Response( null, 404 );
		}
		return new WP_REST_Response(
			array(
				'resource'                 => self::resource(),
				'authorization_servers'    => array( self::issuer() ),
				'scopes_supported'         => self::supported_scopes(),
				'bearer_methods_supported' => array( 'header' ),
)
		);
	}
	public static function discovery() {
		$uri = $_SERVER['REQUEST_URI'] ?? '';
		if ( ! is_string( $uri ) || strlen( $uri ) > 16384 || preg_match( '/[\x00-\x20\x7f]/', $uri ) ) {
			return;
		}
		$path            = wp_parse_url( $uri, PHP_URL_PATH );
		$resource_path   = wp_parse_url( self::resource(), PHP_URL_PATH );
		$protected_paths = array( '/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource' . $resource_path );
		if ( in_array( $path, $protected_paths, true ) ) {
			if ( ! self::enabled() || ! is_ssl() ) {
				status_header( 404 );
				exit; }
			if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'GET' ) {
				status_header( 405 );
				exit; }
			wp_send_json(
				array(
					'resource'                 => self::resource(),
					'authorization_servers'    => array( self::issuer() ),
					'scopes_supported'         => self::supported_scopes(),
					'bearer_methods_supported' => array( 'header' ),
)
			);
		}
		if ( $path !== '/.well-known/oauth-authorization-server' ) {
			return;
		}
		if ( ! self::enabled() || ! is_ssl() ) {
			status_header( 404 );
			exit; }
		if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'GET' ) {
			status_header( 405 );
			exit; }
		wp_send_json(
			array(
				'issuer'                                => self::issuer(),
				'authorization_endpoint'                => admin_url( 'admin-post.php?action=wp_mcp_authorize', 'https' ),
				'token_endpoint'                        => rest_url( 'wp-mcp/v1/oauth-token' ),
				'response_types_supported'              => array( 'code' ),
				'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
				'code_challenge_methods_supported'      => array( 'S256' ),
				'token_endpoint_auth_methods_supported' => array( 'none' ),
				'scopes_supported'                      => self::supported_scopes(),
				'authorization_response_iss_parameter_supported' => true,
				'client_id_metadata_document_supported' => self::chatgpt_mode(),
			) + ( self::registration_enabled() ? array( 'registration_endpoint' => rest_url( 'wp-mcp/v1/oauth-register' ) ) : array() )
		);
	}
	private static function scopes( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 8192 ) {
			return false;
		}
		$scopes = array_values( array_unique( preg_split( '/ +/', trim( $value ), -1, PREG_SPLIT_NO_EMPTY ) ) );
		if ( ! $scopes || count( $scopes ) > 250 || array_diff( $scopes, self::supported_scopes() ) ) {
			return false;
		}
		sort( $scopes );
		return $scopes;
	}
	private static function str( $input, $key ) {
		return isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? $input[ $key ] : '';
	}
	private static function random() {
		return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); }
	/**
	 * Verify that a stored grant belongs to an enabled client and its current policy.
	 *
	 * @param array $data Grant metadata.
	 * @return bool
	 */
	private static function valid_grant_binding( $data ) {
		if ( ! is_array( $data ) || ! is_string( $data['binding'] ?? null ) ) {
			return false;
		}
		$id = $data['client_id'] ?? self::cfg()['client_id'];
		$client = self::client_config( $id );
		if ( null === $client ) {
			return false;
		}
		$binding = self::binding( $id );
		if ( '' === $binding || ! hash_equals( $binding, $data['binding'] ) ) {
			return false;
		}
		if ( isset( $client['scopes'] ) && ( ! is_array( $data['scopes'] ?? null ) || array_diff( $data['scopes'], $client['scopes'] ) ) ) {
			return false;
		}
		return true;
	}

	private static function store( $kind, $uid, $payload, $ttl ) {
		global $wpdb;
		$value              = self::random();
		$client_id = $payload['client_id'] ?? self::cfg()['client_id'];
		$payload['binding'] = self::binding( $client_id );
		if ( '' === $payload['binding'] ) {
			return false;
		}
		$ok                 = $wpdb->insert(
			self::table(),
			array(
				'token_hash' => hash( 'sha256', $value ),
				'kind'       => $kind,
				'user_id'    => $uid,
				'expires'    => time() + $ttl,
				'payload'    => wp_json_encode( $payload ),
)
		);
		return $ok === 1 ? $value : false;
	}
	private static function lookup( $kind, $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $value ) ) {
			return false;
		}
		global $wpdb;
		$hash = hash( 'sha256', $value );
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s AND kind = %s AND expires > %d', self::table(), $hash, $kind, time() ), ARRAY_A );
		if ( ! $row ) {
			return false;
		}
		$data = json_decode( $row['payload'], true );
		if ( ! self::valid_grant_binding( $data ) ) {
			return false;
		}
		$data['uid'] = (int) $row['user_id'];
		if ( ! get_user_by( 'id', $data['uid'] ) || ! user_can( $data['uid'], 'read' ) ) {
			return false;
		}
		return $data;
	}
	private static function consume( $value, $kind = 'code' ) {
		global $wpdb;
		return $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE token_hash = %s AND kind = %s AND expires > %d', self::table(), hash( 'sha256', $value ), $kind, time() ) ) === 1;
	}
	private static function family_active( $d ) {
		if ( ! is_array( $d ) || empty( $d['family'] ) || ! is_string( $d['family'] ) ) {
			return false;
		}
		$f = self::lookup( 'family', $d['family'] );
		return $f && $f['uid'] === $d['uid'] && ( $f['client_id'] ?? null ) === ( $d['client_id'] ?? null ) && ( $f['family_exp'] ?? 0 ) > time() && ( ! isset( $f['scopes'] ) || ! array_diff( $d['scopes'] ?? array(), $f['scopes'] ) );
	}
	private static function revoke_family( $d ) {
		if ( ! is_array( $d ) || empty( $d['family'] ) || ! is_string( $d['family'] ) ) {
			return;
		}
		global $wpdb;
		$wpdb->delete(
			self::table(),
			array(
				'token_hash' => hash( 'sha256', $d['family'] ),
				'kind'       => 'family',
)
		);
	}
	private static function rotate( $value ) {
		global $wpdb;
		return $wpdb->query( $wpdb->prepare( 'UPDATE %i SET kind = %s WHERE token_hash = %s AND kind = %s AND expires > %d', self::table(), 'spent', hash( 'sha256', $value ), 'refresh', time() ) ) === 1;
	}
	public static function authorize() {
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Frame-Options: DENY' );
		if ( WP_MCP_Security_Policy::stopped() || ! self::enabled() || ! is_ssl() ) {
			wp_die( 'OAuth unavailable.', '', array( 'response' => 503 ) );
		}
		$method = $_SERVER['REQUEST_METHOD'] ?? '';
		$post   = $method === 'POST';
		if ( ! $post && $method !== 'GET' ) {
			wp_die( 'Method not allowed.', '', array( 'response' => 405 ) );
		}
		if ( ! self::throttle( 'consent', self::remote_address(), 60 ) ) {
			wp_die( 'Too many requests. Try again later.', '', array( 'response' => 429 ) );
		}
		$source = $post ? $_POST : $_GET;
		$input = array();
		foreach ( array( 'client_id', 'redirect_uri', 'response_type', 'state', 'scope', 'resource', 'code_challenge', 'code_challenge_method', 'decision', '_wpnonce' ) as $key ) {
			if ( isset( $source[ $key ] ) ) {
				if ( ! is_string( $source[ $key ] ) || strlen( $source[ $key ] ) > 8192 ) {
					wp_die( 'Invalid OAuth parameter.', '', array( 'response' => 400 ) );
				}
				$input[ $key ] = wp_unslash( $source[ $key ] );
			}
		}
		$p     = array();
		foreach ( array( 'client_id', 'redirect_uri', 'response_type', 'state', 'scope', 'resource', 'code_challenge', 'code_challenge_method' ) as $key ) {
			$p[ $key ] = self::str( $input, $key );
		}
		$c = self::client_config( $p['client_id'] );
		if ( null === $c || ! hash_equals( $c['redirect_uri'], $p['redirect_uri'] ) ) {
			wp_die( 'Invalid OAuth client or redirect.', '', array( 'response' => 400 ) );
		}
		if ( ! self::client_metadata_ready( $c['client_id'] ) ) {
			wp_die( 'Client metadata verification unavailable.', '', array( 'response' => 503 ) );
		}
		$scopes = self::scopes( $p['scope'] );
		if ( $scopes && isset( $c['scopes'] ) && array_diff( $scopes, $c['scopes'] ) ) {
			$scopes = false;
		}
		if ( $p['response_type'] !== 'code' || $p['resource'] !== self::resource() || ! $scopes || $p['code_challenge_method'] !== 'S256' || ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $p['code_challenge'] ) || $p['state'] === '' || strlen( $p['state'] ) > 1024 ) {
			wp_die( 'Invalid OAuth authorization request.', '', array( 'response' => 400 ) );
		}
		$self_url = add_query_arg( array_map( 'rawurlencode', $p ), admin_url( 'admin-post.php?action=wp_mcp_authorize', 'https' ) );
		if ( ! is_user_logged_in() ) {
			if ( $post ) {
				wp_die( 'Sign in again.', '', array( 'response' => 401 ) );
			}
			wp_safe_redirect( wp_login_url( $self_url ) );
			exit;
		}
		if ( ! current_user_can( 'read' ) ) {
			wp_die( 'Access denied.', '', array( 'response' => 403 ) );
		}
		$nonce_action = 'wp_mcp_consent_' . hash( 'sha256', wp_json_encode( $p ) );
		if ( $post ) {
			check_admin_referer( $nonce_action );
			$result = array(
				'state' => $p['state'],
				'iss'   => self::issuer(),
);
			if ( self::str( $input, 'decision' ) !== 'allow' ) {
				$result['error'] = 'access_denied';
			} else {
				$code = self::store(
					'code',
					get_current_user_id(),
					array(
						'challenge'    => $p['code_challenge'],
						'scopes'       => $scopes,
						'resource'     => $p['resource'],
						'client_id'    => $p['client_id'],
						'redirect_uri' => $p['redirect_uri'],
),
					300
				);
				if ( ! $code ) {
					wp_die( 'Unable to issue code.', '', array( 'response' => 503 ) );
				}
				$result['code'] = $code;
			}
			// Redirect only to the exact administrator-configured HTTPS callback.
			wp_redirect( add_query_arg( array_map( 'rawurlencode', $result ), $c['redirect_uri'] ), 303 );
			exit;
		}
		echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>اتصال وردپرس</title><body><main style="max-width:560px;margin:60px auto;padding:24px;font-family:sans-serif">';
		echo '<h1>اتصال به وردپرس</h1><p>سایت: ' . esc_html( get_bloginfo( 'name' ) ) . '</p><p>حساب: ' . esc_html( wp_get_current_user()->display_name ) . '</p>';
		echo '<p>درخواست دسترسی: ' . esc_html( implode( '، ', $scopes ) ) . '</p><p>دسترسی نوشتن امکان تغییر محتوای سایت یا محصولات را در حدود مجوزهای این حساب فراهم می‌کند.</p><p>برنامه: ' . esc_html( $p['client_id'] ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php?action=wp_mcp_authorize', 'https' ) ) . '">';
		foreach ( $p as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		wp_nonce_field( $nonce_action );
		echo '<button name="decision" value="allow">تأیید اتصال</button> <button name="decision" value="deny">رد درخواست</button></form></main></body></html>';
		exit;
	}
	private static function response( $body, $status = 200 ) {
		return new WP_REST_Response(
			$body,
			$status,
			array(
				'Cache-Control' => 'no-store',
				'Pragma'        => 'no-cache',
)
		); }
	public static function token( WP_REST_Request $r ) {
		if ( WP_MCP_Security_Policy::stopped() || ! self::enabled() || ! is_ssl() ) {
			return self::response( array( 'error' => 'temporarily_unavailable' ), 503 );
		}
		if ( strlen( $r->get_body() ) > 16384 ) {
			return self::response( array( 'error' => 'invalid_request' ), 400 );
		}
		if ( ! self::throttle( 'token', self::remote_address(), 60 ) ) {
			return new WP_REST_Response(
				array( 'error' => 'temporarily_unavailable' ),
				429,
				array(
					'Retry-After'   => '60',
					'Cache-Control' => 'no-store',
)
			);
		}
		$p     = $r->get_body_params();
		$c     = self::client_config( self::str( $p, 'client_id' ) );
		$grant = self::str( $p, 'grant_type' );
		if ( ! in_array( $grant, array( 'authorization_code', 'refresh_token' ), true ) ) {
			return self::response( array( 'error' => 'unsupported_grant_type' ), 400 );
		}
		if ( null === $c || isset( $p['client_secret'] ) || isset( $p['client_assertion'] ) ) {
			return self::response( array( 'error' => 'invalid_client' ), 401 );
		}
		if ( ! self::client_metadata_ready( $c['client_id'] ) ) {
			return self::response( array( 'error' => 'temporarily_unavailable' ), 503 );
		}
		if ( $grant === 'refresh_token' ) {
			$refresh = self::str( $p, 'refresh_token' );
			$d       = self::lookup( 'refresh', $refresh );
			if ( ! $d ) {
				$spent = self::lookup( 'spent', $refresh );
				if ( $spent && $spent['client_id'] === $c['client_id'] ) {
					self::revoke_family( $spent );
				}
				return self::response( array( 'error' => 'invalid_grant' ), 400 );
			}
			if ( $d['client_id'] !== $c['client_id'] || ( $d['family_exp'] ?? 0 ) <= time() || ! self::family_active( $d ) ) {
				return self::response( array( 'error' => 'invalid_grant' ), 400 );
			}
			$resource = self::str( $p, 'resource' );
			if ( $resource !== '' && $resource !== $d['resource'] ) {
				return self::response( array( 'error' => 'invalid_target' ), 400 );
			}
			$requested = self::str( $p, 'scope' );
			if ( $requested !== '' ) {
				$scopes = self::scopes( $requested );
				if ( ! $scopes || array_diff( $scopes, $d['scopes'] ) ) {
					return self::response( array( 'error' => 'invalid_scope' ), 400 );
				}$d['scopes'] = $scopes;}
			if ( ! self::rotate( $refresh ) ) {
				$spent = self::lookup( 'spent', $refresh );
				if ( $spent && $spent['client_id'] === $c['client_id'] ) {
					self::revoke_family( $spent );
				}
				return self::response( array( 'error' => 'invalid_grant' ), 400 );
			}
			// Persist scope reduction on the family so previous access tokens
			// and queued writes cannot retain permissions removed on refresh.
			$family = self::lookup( 'family', $d['family'] );
			if ( ! $family ) {
				return self::response( array( 'error' => 'invalid_grant' ), 400 );
			}
			if ( isset( $family['scopes'] ) && array_diff( $d['scopes'], $family['scopes'] ) ) {
				return self::response( array( 'error' => 'invalid_scope' ), 400 );
			}
			if ( $requested !== '' && ( $family['scopes'] ?? null ) !== $d['scopes'] ) {
				global $wpdb;
				unset( $family['uid'] );
				$family['scopes'] = $d['scopes'];
				if ( $wpdb->update(
					self::table(),
					array( 'payload' => wp_json_encode( $family ) ),
					array(
						'token_hash' => hash( 'sha256', $d['family'] ),
						'kind'       => 'family',
)
				) !== 1 ) {
					self::revoke_family( $d );
					return self::response( array( 'error' => 'server_error' ), 500 );}
			}
			return self::issue_tokens( $d );
		}
		$code = self::str( $p, 'code' );
		$v    = self::str( $p, 'code_verifier' );
		$d    = self::lookup( 'code', $code );
		if ( ! $d || ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/D', $v )
			|| $d['client_id'] !== $c['client_id'] || $d['redirect_uri'] !== self::str( $p, 'redirect_uri' )
			|| $d['resource'] !== self::str( $p, 'resource' )
			|| ! hash_equals( $d['challenge'], rtrim( strtr( base64_encode( hash( 'sha256', $v, true ) ), '+/', '-_' ), '=' ) ) ) {
			return self::response( array( 'error' => 'invalid_grant' ), 400 );
		}
		if ( ! self::consume( $code ) ) {
			return self::response( array( 'error' => 'invalid_grant' ), 400 );
		}
		$family_ttl = ( $c['connection_days'] ?? 7 ) * DAY_IN_SECONDS;
		$d['family_exp'] = time() + $family_ttl;
		$d['family']     = self::store(
			'family',
			$d['uid'],
			array(
				'family_exp' => $d['family_exp'],
				'client_id'  => $d['client_id'],
				'scopes'     => $d['scopes'],
				'created'    => time(),
),
			$family_ttl
		);
		if ( ! $d['family'] ) {
			return self::response( array( 'error' => 'server_error' ), 500 );
		}
		return self::issue_tokens( $d );
	}
	private static function issue_tokens( $d ) {
		$client = self::client_config( $d['client_id'] ?? '' );
		if ( null === $client ) {
			return self::response( array( 'error' => 'invalid_grant' ), 400 );
		}
		$ttl = min( ( $client['access_minutes'] ?? 60 ) * MINUTE_IN_SECONDS, $d['family_exp'] - time() );
		if ( $ttl < 1 || ! self::family_active( $d ) || ! self::scopes( implode( ' ', $d['scopes'] ?? array() ) ) ) {
			return self::response( array( 'error' => 'invalid_grant' ), 400 );
		}
		$payload = array(
			'scopes'     => $d['scopes'],
			'resource'   => $d['resource'],
			'client_id'  => $d['client_id'],
			'family_exp' => $d['family_exp'],
			'family'     => $d['family'],
);
		$token   = self::store( 'access', $d['uid'], $payload, $ttl );
		if ( ! $token ) {
			return self::response( array( 'error' => 'server_error' ), 500 );
		}
		$refresh = self::store( 'refresh', $d['uid'], $payload, $d['family_exp'] - time() );
		if ( ! $refresh ) {
			global $wpdb;
			$wpdb->delete( self::table(), array( 'token_hash' => hash( 'sha256', $token ) ) );
			return self::response( array( 'error' => 'server_error' ), 500 );}
		return self::response(
			array(
				'access_token'  => $token,
				'refresh_token' => $refresh,
				'token_type'    => 'Bearer',
				'expires_in'    => $ttl,
				'scope'         => implode( ' ', $d['scopes'] ),
)
		);
	}
	public static function identity( $header ) {
		if ( WP_MCP_Security_Policy::stopped() || ! self::enabled() || ! is_ssl() || ! preg_match( '/^Bearer ([A-Za-z0-9_-]{43})$/Di', $header, $m ) ) {
			return false;
		}
		$d = self::lookup( 'access', $m[1] );
		return $d && $d['resource'] === self::resource() && self::family_active( $d ) ? $d : false;
	}
	/** Persist only a one-way family identifier, never the bearer or refresh token. */
	public static function job_authority( $d, $tool = null ) {
		if ( self::granular() && ! in_array( $tool, array( 'wp_queue_article_schedule', 'wc_queue_stock_batch', 'wc_queue_price_batch' ), true ) ) {
			return null;
		}
		$scope = self::granular() ? self::tool_scope( $tool, false ) : self::WRITE;
		if ( ! self::family_active( $d ) || ! in_array( $scope, $d['scopes'], true ) ) {
			return null;
		}
		return array(
			'family_hash' => hash( 'sha256', $d['family'] ),
			'binding'     => self::binding( $d['client_id'] ),
			'client_id'   => $d['client_id'],
			'uid'         => (int) $d['uid'],
			'expires'     => (int) $d['family_exp'],
			'scope'       => $scope,
);
	}
	public static function job_active( $a, $uid, $tool = null ) {
		if ( self::granular() && ! in_array( $tool, array( 'wp_queue_article_schedule', 'wc_queue_stock_batch', 'wc_queue_price_batch' ), true ) ) {
			return false;
		}
		$scope = self::granular() ? self::tool_scope( $tool, false ) : self::WRITE;
		if ( self::granular() && ( $a['scope'] ?? null ) !== $scope ) {
			return false;
		}
		if ( WP_MCP_Security_Policy::stopped() || ! self::enabled() || ! is_array( $a ) || ( $a['uid'] ?? 0 ) !== (int) $uid || ( $a['expires'] ?? 0 ) <= time() || ! is_string( $a['binding'] ?? null ) || ! hash_equals( self::binding( $a['client_id'] ?? null ), $a['binding'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $a['family_hash'] ?? '' ) ) {
			return false;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id,payload FROM %i WHERE token_hash=%s AND kind=%s AND expires>%d', self::table(), $a['family_hash'], 'family', time() ), ARRAY_A );
		if ( ! $row || (int) $row['user_id'] !== (int) $uid || ! user_can( $uid, 'read' ) ) {
			return false;
		}
		$p = json_decode( $row['payload'], true );
		return self::valid_grant_binding( $p ) && hash_equals( $a['binding'], $p['binding'] ) && ( $p['family_exp'] ?? 0 ) > time() && isset( $p['scopes'] ) && in_array( $scope, $p['scopes'], true );
	}
	public static function challenge( $scope, $error = 'invalid_token' ) {
		return 'Bearer resource_metadata="' . self::metadata_url() . '", scope="' . $scope . '", error="' . $error . '"';
	}
	public static function menu() {
		add_options_page( 'WordPress MCP', 'WordPress MCP', 'manage_options', 'wp-mcp-oauth', array( __CLASS__, 'settings' ) ); }
	public static function settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$enabled = self::enabled();
		$https   = wp_parse_url( self::resource(), PHP_URL_SCHEME ) === 'https' && is_ssl();
		$woo     = function_exists( 'wc_get_product' );
		echo '<div class="wrap" dir="rtl" style="max-width:1100px;margin:24px auto;text-align:right"><h1 style="font-size:28px">مرکز مدیریت WordPress MCP</h1><p>اتصال امن ابزارهای هوش مصنوعی به وردپرس و ووکامرس</p>';
		echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:16px;margin:24px 0">';
		foreach ( array( array( 'وضعیت OAuth', $enabled ? 'فعال' : 'نیازمند تنظیمات' ), array( 'ارتباط HTTPS', $https ? 'فعال' : 'غیرفعال' ), array( 'ووکامرس', $woo ? 'در دسترس' : 'نصب یا فعال نشده' ), array( 'نسخه افزونه', WordPress_MCP_Bridge::VERSION ) ) as $card ) {
			echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:20px"><p>' . esc_html( $card[0] ) . '</p><h2 style="margin:0">' . esc_html( $card[1] ) . '</h2></div>';
		}
		echo '</div><div style="background:white;border:1px solid #dcdcde;border-radius:12px;padding:24px;margin-bottom:16px"><h2>آدرس اتصال</h2><p>آدرس MCP را در تنظیمات برنامه متصل‌شونده وارد کنید.</p><input aria-label="MCP URL" readonly dir="ltr" style="width:100%;font-family:monospace" value="' . esc_attr( self::resource() ) . '" onclick="this.select()"><p>برای فعال کردن OAuth، مقادیر WP_MCP_OAUTH_CLIENT_ID و WP_MCP_OAUTH_REDIRECT_URI را مطابق مستندات در wp-config.php تنظیم کنید.</p><p>اتصال مستقیم ChatGPT هنوز نیازمند تست عملی است.</p></div>';
		echo '<div style="background:white;border:1px solid #dcdcde;border-radius:12px;padding:24px;margin-bottom:16px"><h2>اتصال ساده ChatGPT</h2>';
		if ( defined( 'WP_MCP_OAUTH_CLIENT_ID' ) || defined( 'WP_MCP_OAUTH_REDIRECT_URI' ) ) {
			echo '<p>تنظیمات wp-config.php اولویت دارند. برای استفاده از حالت خودکار ابتدا تنظیمات دستی را بررسی کنید.</p>';
		} else {
			echo '<p>حالت محدود CIMD فقط سند رسمی ChatGPT و callback ثابت آن را می‌پذیرد. فعال‌سازی یا غیرفعال‌سازی حالت اتصال، مجوزهای قبلی OAuth را باطل می‌کند.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_connection_settings">';
			wp_nonce_field( 'wp_mcp_connection_settings' );
			echo '<label><input type="checkbox" name="chatgpt_cimd" value="yes" ' . checked( self::chatgpt_mode(), true, false ) . '> فعال‌سازی اتصال ChatGPT</label>';
			submit_button( 'ذخیره تنظیمات اتصال' );
			echo '</form>';
		}
		echo '<p dir="ltr">' . esc_html( self::CHATGPT_CLIENT ) . '</p><p dir="ltr">' . esc_html( self::CHATGPT_REDIRECT ) . '</p></div>';
		self::client_settings_panel();
		self::connection_list();
		global $wpdb;
		$count = get_option( 'wp_mcp_oauth_db_version' ) === '1' ? $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE kind = %s AND expires > %d', self::table(), 'access', time() ) ) : null;
		echo '<div style="background:white;border:1px solid #dcdcde;border-radius:12px;padding:24px;margin-bottom:16px"><h2>دسترسی و امنیت</h2><p>توکن‌های فعال: ' . esc_html( $count === null ? 'نامشخص' : $count ) . '</p><p>توکن دسترسی حداکثر یک ساعت اعتبار دارد. تمدید چرخشی حداکثر تا هفت روز پس از ورود اولیه ممکن است. لغو دسترسی، تمام توکن‌ها و کدهای ورود OAuth این سایت را باطل می‌کند؛ رمزهای کاربردی وردپرس جداگانه مدیریت می‌شوند.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_revoke">';
		wp_nonce_field( 'wp_mcp_revoke' );
		submit_button( 'لغو تمام دسترسی‌های OAuth', 'delete' );
		echo '</form></div>';
		echo '<div style="background:white;border:1px solid #dcdcde;border-radius:12px;padding:24px"><h2>امکانات مدیریت</h2><p>محتوا و صفحات، کتابخانه تصاویر، محصولات و موجودی، قیمت‌گذاری، سفارش‌ها و مشتریان.</p><p>هر ابزار بر اساس نقش و مجوزهای حساب وردپرس محدود می‌شود. از یک حساب اختصاصی با حداقل سطح دسترسی استفاده کنید.</p></div></div>';
	}
	/**
	 * Render local client administration. Configuration constants are read-only.
	 */
	private static function render_client_activity( $id ) {
		try {
			$report = WP_MCP_Audit_Log::client_activity( $id, 0, 1 );
			$event = $report['events'][0] ?? null;
			$label = null === $event ? 'هنوز فعالیتی ثبت نشده' : ( $event['integrity_verified'] ? $event['time_utc'] : 'نیازمند بررسی صحت گزارش' );
		} catch ( Throwable $e ) {
			$label = 'گزارش در دسترس نیست';
		}
		echo '<p>آخرین فعالیت ثبت‌شده (' . esc_html( $id ) . '): <span dir="ltr">' . esc_html( $label ) . '</span></p>';
	}

	private static function client_settings_panel() {
		echo '<div style="background:white;border:1px solid #dcdcde;border-radius:12px;padding:24px;margin-bottom:16px"><h2>مدیریت کلاینت‌های مستقل MCP</h2><p>کلاینت عمومی با PKCE و آدرس بازگشت دقیق HTTPS. تغییر تنظیمات اتصال‌های همان کلاینت را نامعتبر می‌کند.</p>';
		$manual = defined( 'WP_MCP_OAUTH_CLIENTS' ) && is_array( WP_MCP_OAUTH_CLIENTS ) ? WP_MCP_OAUTH_CLIENTS : array();
		$saved = get_option( 'wp_mcp_oauth_clients', array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$primary_id = self::cfg()['client_id'];
		if ( '' !== $primary_id ) {
			self::render_client_activity( $primary_id );
		}
		foreach ( array_slice( self::raw_clients(), 0, 30, true ) as $id => $config ) {
			if ( ! is_array( $config ) ) {
				continue;
			}
			echo '<p dir="ltr"><strong>' . esc_html( $id ) . '</strong> — ' . esc_html( isset( self::additional_clients()[ $id ] ) ? 'enabled' : ( ! empty( $config['pending_registration'] ) ? 'pending approval' : 'disabled/invalid' ) ) . ' — ' . esc_html( is_string( $config['redirect_uri'] ?? null ) ? $config['redirect_uri'] : '' ) . '</p>';
			self::render_client_activity( (string) $id );
			echo '<p>اعتبار توکن: ' . esc_html( (string) ( $config['access_minutes'] ?? 60 ) ) . ' دقیقه؛ اعتبار اتصال: ' . esc_html( (string) ( $config['connection_days'] ?? 7 ) ) . ' روز</p>';
			if ( ! array_key_exists( $id, $manual ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_client_settings"><input type="hidden" name="client_id" value="' . esc_attr( $id ) . '"><input type="hidden" name="operation" value="disable">';
				wp_nonce_field( 'wp_mcp_client_settings' );
				WP_MCP_Step_Up::field();
				echo '<button class="button">غیرفعال‌سازی</button></form>';
			}
		}
		echo '<p>ثبت پویای کلاینت: ' . esc_html( self::registration_enabled() ? 'فعال؛ نیازمند تأیید مدیر' : 'غیرفعال (WP_MCP_OAUTH_DCR)' ) . '</p><p>برای تأیید درخواست در انتظار، شناسه و callback ثبت‌شده را در فرم زیر وارد و مجوزها را انتخاب کنید.</p>';
		echo '<h3>افزودن یا جایگزینی تنظیمات کلاینت</h3><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_client_settings"><input type="hidden" name="operation" value="save">';
		wp_nonce_field( 'wp_mcp_client_settings' );
		echo '<p><label>شناسه کلاینت <input required name="client_id" maxlength="128" dir="ltr"></label></p><p><label>آدرس بازگشت <input required type="url" name="redirect_uri" maxlength="2048" dir="ltr" class="regular-text"></label></p><p><label>حد درخواست ابزار در دقیقه <input type="number" name="requests_per_minute" min="1" max="180" value="120" required></label></p><p><label>اعتبار توکن (دقیقه) <input type="number" name="access_minutes" min="1" max="60" value="60" required></label></p><p><label>اعتبار اتصال (روز) <input type="number" name="connection_days" min="1" max="7" value="7" required></label></p><p>مجوزها:</p>';
		foreach ( self::supported_scopes() as $scope ) {
			echo '<label style="display:block" dir="ltr"><input type="checkbox" name="scopes[]" value="' . esc_attr( $scope ) . '"> ' . esc_html( $scope ) . '</label>';
		}
		WP_MCP_Step_Up::field();
		submit_button( 'ذخیره و فعال‌سازی کلاینت' );
		echo '</form></div>';
	}

	/**
	 * Save a reviewed local public client without changing the primary client.
	 */
	public static function save_client_settings() {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Access denied.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wp_mcp_client_settings' );
		WP_MCP_Step_Up::require_code();
		$input = wp_unslash( $_POST );
		$id = self::str( $input, 'client_id' );
		$operation = self::str( $input, 'operation' );
		$manual = defined( 'WP_MCP_OAUTH_CLIENTS' ) ? WP_MCP_OAUTH_CLIENTS : array();
		if ( ! is_array( $manual ) || ! preg_match( '~^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$~D', $id ) || $id === self::cfg()['client_id'] || array_key_exists( $id, $manual ) || ! in_array( $operation, array( 'save', 'disable' ), true ) ) {
			wp_die( 'Invalid or protected client.', '', array( 'response' => 400 ) );
		}
		$key = 'wp_mcp_oauth_clients_lock';
		if ( ! WP_MCP_Lock::acquire( $key ) ) {
			wp_die( 'Client registry busy.', '', array( 'response' => 409 ) );
		}
		try {
			$stored = WP_MCP_Lock::fresh_option( 'wp_mcp_oauth_clients', null );
			$saved = null === $stored ? array() : $stored;
			if ( ! is_array( $saved ) ) {
				throw new Exception( 'Invalid client registry.' );
			}
			if ( 'disable' === $operation ) {
				if ( ! isset( $saved[ $id ] ) ) {
					throw new Exception( 'Unknown client.' );
				}
				$saved[ $id ]['enabled'] = false;
				$saved[ $id ]['revision'] = bin2hex( random_bytes( 16 ) );
			} else {
				$url = self::str( $input, 'redirect_uri' );
				$parts = wp_parse_url( $url );
				$scopes = $input['scopes'] ?? null;
				if ( strlen( $url ) > 2048 || preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) || ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? null ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) || isset( $parts['query'] ) || ! is_array( $scopes ) || ! $scopes || count( $scopes ) > 250 ) {
					throw new Exception( 'Invalid client redirect or scopes.' );
				}
				foreach ( $scopes as $scope ) {
					if ( ! is_string( $scope ) || ! in_array( $scope, self::supported_scopes(), true ) ) {
						throw new Exception( 'Invalid client scope.' );
					}
				}
				$quota = self::str( $input, 'requests_per_minute' );
				if ( ! preg_match( '/^[0-9]{1,3}$/D', $quota ) || (int) $quota < 1 || (int) $quota > 180 ) {
					throw new Exception( 'Invalid client request quota.' );
				}
				$access_minutes = self::str( $input, 'access_minutes' );
				$connection_days = self::str( $input, 'connection_days' );
				if ( ! preg_match( '/^[0-9]{1,2}$/D', $access_minutes ) || (int) $access_minutes < 1 || (int) $access_minutes > 60 || ! preg_match( '/^[1-7]$/D', $connection_days ) ) {
					throw new Exception( 'Invalid client lifetime.' );
				}
				$saved[ $id ] = array( 'redirect_uri' => $url, 'scopes' => array_values( array_unique( $scopes ) ), 'enabled' => true, 'revision' => bin2hex( random_bytes( 16 ) ), 'requests_per_minute' => (int) $quota, 'access_minutes' => (int) $access_minutes, 'connection_days' => (int) $connection_days );
			}
			if ( count( $manual + $saved ) > 30 ) {
				throw new Exception( 'Client registry capacity reached.' );
			}
			if ( null === $stored ) {
				if ( ! add_option( 'wp_mcp_oauth_clients', $saved, '', false ) || WP_MCP_Lock::fresh_option( 'wp_mcp_oauth_clients', null ) !== $saved ) {
					throw new Exception( 'Unable to verify new client registry.' );
				}
			} else {
				WP_MCP_Lock::transition( 'wp_mcp_oauth_clients', $stored, $saved );
			}
			WP_MCP_Admin_Tools::log( 'oauth_client_settings', true );
		} catch ( Throwable $e ) {
			WP_MCP_Lock::release( $key );
			wp_die( 'Client settings rejected.', '', array( 'response' => 409 ) );
		}
		WP_MCP_Lock::release( $key );
		wp_safe_redirect( admin_url( 'options-general.php?page=wp-mcp-oauth' ) );
		exit;
	}

	public static function connection_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Access denied.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wp_mcp_connection_settings' );
		if ( defined( 'WP_MCP_OAUTH_CLIENT_ID' ) || defined( 'WP_MCP_OAUTH_REDIRECT_URI' ) ) {
			wp_die( 'Manual configuration takes precedence.' );
		}
		$mode = isset( $_POST['chatgpt_cimd'] ) && $_POST['chatgpt_cimd'] === 'yes' ? 'yes' : 'no';
		if ( get_option( 'wp_mcp_chatgpt_cimd', 'no' ) !== $mode ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) );
			update_option( 'wp_mcp_chatgpt_cimd', $mode, false );
			delete_transient( 'wp_mcp_chatgpt_metadata_ok' );
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=wp-mcp-oauth' ) );
		exit;
	}
	/**
	 * Return active connection metadata without exposing token hashes or secrets.
	 *
	 * @param int $page Page number.
	 * @param int $limit Maximum rows per page.
	 * @return array Bounded administrative inventory.
	 */
	public static function connection_inventory( $page = 1, $limit = 20 ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}
		$page = max( 1, min( 1000, (int) $page ) );
		$limit = max( 1, min( 50, (int) $limit ) );
		if ( '1' !== get_option( 'wp_mcp_oauth_db_version' ) ) {
			return array( 'available' => false, 'connections' => array(), 'page' => $page, 'limit' => $limit );
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT token_hash,user_id,expires,payload FROM %i WHERE kind=%s AND expires>%d ORDER BY expires DESC, token_hash ASC LIMIT %d OFFSET %d', self::table(), 'family', time(), $limit + 1, ( $page - 1 ) * $limit ), ARRAY_A );
		if ( ! is_array( $rows ) ) {
			throw new Exception( 'Connection inventory unavailable.' );
		}
		$items = array();
		foreach ( array_slice( $rows, 0, $limit ) as $row ) {
			$data = json_decode( $row['payload'], true );
			if ( ! self::valid_grant_binding( $data ) || ! get_user_by( 'id', (int) $row['user_id'] ) ) {
				continue;
			}
			$items[] = array( 'connection_ref' => self::connection_ref( $row ), 'user_id' => (int) $row['user_id'], 'client_id' => is_string( $data['client_id'] ?? null ) ? substr( $data['client_id'], 0, 256 ) : 'legacy', 'scopes' => array_values( array_intersect( self::supported_scopes(), is_array( $data['scopes'] ?? null ) ? $data['scopes'] : array() ) ), 'expires_utc' => gmdate( 'c', (int) $row['expires'] ) );
		}
		return array( 'available' => self::enabled(), 'connections' => $items, 'page' => $page, 'limit' => $limit, 'has_more' => count( $rows ) > $limit, 'scope' => 'Current-binding unexpired grants; opaque review references, no token hashes or credentials.' );
	}

	/**
	 * Derive a noncredential reference bound to this exact stored family state.
	 *
	 * @param array $row Stored grant row.
	 * @return string
	 */
	private static function connection_ref( $row ) {
		return hash_hmac( 'sha256', wp_json_encode( array( $row['token_hash'], (int) $row['user_id'], (int) $row['expires'], $row['payload'] ) ), wp_salt( 'auth' ) . '|wp-mcp-connection-review-v1' );
	}

	/**
	 * Validate or execute a separately approved revocation of one exact family.
	 *
	 * @param array $args Reviewed connection selector.
	 * @param bool $write Whether browser approval has been completed.
	 * @return array|null
	 */
	public static function review_connection_revocation( $args, $write ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}
		$ref = $args['connection_ref'] ?? null;
		$uid = $args['user_id'] ?? null;
		$client = $args['client_id'] ?? null;
		$expiry = $args['expires_utc'] ?? null;
		if ( ! is_string( $ref ) || ! preg_match( '/^[a-f0-9]{64}$/D', $ref ) || ! is_int( $uid ) || $uid < 1 || ! is_string( $client ) || '' === $client || strlen( $client ) > 256 || ! is_string( $expiry ) || strlen( $expiry ) !== 25 ) {
			throw new Exception( 'Invalid connection selector.' );
		}
		$timestamp = strtotime( $expiry );
		if ( false === $timestamp || gmdate( 'c', $timestamp ) !== $expiry || $timestamp <= time() ) {
			throw new Exception( 'Connection expired or changed.' );
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT token_hash,user_id,expires,payload FROM %i WHERE kind=%s AND user_id=%d AND expires=%d LIMIT 101', self::table(), 'family', $uid, $timestamp ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== $wpdb->last_error || count( $rows ) > 100 ) {
			throw new Exception( 'Connection lookup unavailable.' );
		}
		$target = null;
		foreach ( $rows as $row ) {
			$data = json_decode( $row['payload'], true );
			if ( self::valid_grant_binding( $data ) && $client === ( $data['client_id'] ?? 'legacy' ) && hash_equals( self::connection_ref( $row ), $ref ) ) {
				$target = $row;
				break;
			}
		}
		if ( null === $target ) {
			throw new Exception( 'Connection expired or changed.' );
		}
		if ( ! $write ) {
			return null;
		}
		// Compare the exact reviewed row in the DELETE itself. A concurrent
		// scope change or revocation invalidates the proposal instead of
		// silently applying it to changed state.
		$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE token_hash=%s AND kind=%s AND user_id=%d AND expires=%d AND payload=%s AND expires>%d', self::table(), $target['token_hash'], 'family', $uid, $timestamp, $target['payload'], time() ) );
		if ( 1 !== $deleted ) {
			throw new Exception( 'Connection expired or changed.' );
		}
		$remaining = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE token_hash=%s AND kind=%s', self::table(), $target['token_hash'], 'family' ) );
		if ( null === $remaining || '' !== $wpdb->last_error || 0 !== (int) $remaining ) {
			throw new Exception( 'Connection revocation verification failed.' );
		}
		return array( 'client_id' => $client, 'user_id' => $uid, 'revoked' => true, 'verified' => true );
	}

	private static function connection_list() {
		global $wpdb;
		if ( get_option( 'wp_mcp_oauth_db_version' ) !== '1' ) {
			return;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT token_hash,user_id,expires,payload FROM %i WHERE kind=%s AND expires>%d ORDER BY expires DESC LIMIT 100', self::table(), 'family', time() ), ARRAY_A );
		echo '<div style="background:white;border:1px solid #dcdcde;border-radius:12px;padding:24px;margin-bottom:16px"><h2>اتصال‌های فعال (حداکثر ۱۰۰ مورد)</h2><table class="widefat striped"><thead><tr><th>حساب</th><th>کلاینت</th><th>مجوز</th><th>انقضا</th><th>عملیات</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$p = json_decode( $row['payload'], true );
			if ( ! self::valid_grant_binding( $p ) ) {
				continue;
			}
			$u = get_user_by( 'id', (int) $row['user_id'] );
			echo '<tr><td>' . esc_html( $u ? $u->display_name : 'حساب حذف‌شده' ) . '</td><td dir="ltr">' . esc_html( $p['client_id'] ?? 'legacy' ) . '</td><td>' . esc_html( implode( ', ', $p['scopes'] ?? array() ) ) . '</td><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $row['expires'] ) ) . '</td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_revoke_family"><input type="hidden" name="family_hash" value="' . esc_attr( $row['token_hash'] ) . '">';
			wp_nonce_field( 'wp_mcp_revoke_family_' . $row['token_hash'] );
			echo '<button class="button">لغو اتصال</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}
	public static function revoke_one() {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Access denied.', '', array( 'response' => 403 ) );
		}
		$hash = isset( $_POST['family_hash'] ) && is_string( $_POST['family_hash'] ) ? wp_unslash( $_POST['family_hash'] ) : '';
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $hash ) ) {
			wp_die( 'Invalid connection.' );
		}
		check_admin_referer( 'wp_mcp_revoke_family_' . $hash );
		global $wpdb;
		$deleted = $wpdb->delete(
			self::table(),
			array(
				'token_hash' => $hash,
				'kind'       => 'family',
)
		);
		if ( false === $deleted || '' !== $wpdb->last_error ) {
			wp_die( 'Connection revocation could not be verified.', '', array( 'response' => 503 ) );
		}
		$remaining = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE token_hash=%s AND kind=%s', self::table(), $hash, 'family' ) );
		if ( null === $remaining || '' !== $wpdb->last_error || 0 !== (int) $remaining ) {
			wp_die( 'Connection revocation could not be verified.', '', array( 'response' => 503 ) );
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=wp-mcp-oauth' ) );
		exit;
	}
	public static function revoke() {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Access denied.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wp_mcp_revoke' );
		global $wpdb;
		if ( false === $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) ) || '' !== $wpdb->last_error ) {
			wp_die( 'Bulk revocation could not be verified.', '', array( 'response' => 503 ) );
		}
		$remaining = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) );
		if ( null === $remaining || '' !== $wpdb->last_error || 0 !== (int) $remaining ) {
			wp_die( 'Bulk revocation incomplete; inspect concurrent connections.', '', array( 'response' => 409 ) );
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=wp-mcp-oauth' ) );
		exit;
	}
}
