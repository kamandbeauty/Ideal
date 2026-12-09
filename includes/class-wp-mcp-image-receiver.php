<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Receive actual file bytes from a client using HTTPS multipart/form-data. */
final class WP_MCP_Image_Receiver {
	public static function boot() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );}
	public static function routes() {
		register_rest_route(
			'wp-mcp/v1',
			'/images',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( __CLASS__, 'authorize' ),
				'callback'            => array( __CLASS__, 'receive' ),
			)
		);
	}
	private static function principal( WP_REST_Request $r ) {
		if ( WP_MCP_Security_Policy::stopped() ) {
			return WP_MCP_Security_Policy::stop_error();
		}
		if ( ! is_ssl() ) {
			return new WP_Error( 'mcp_https_required', 'HTTPS required.', array( 'status' => 403 ) );
		}
		$origin = (string) $r->get_header( 'origin' );
		if ( $origin !== '' && $origin !== WP_MCP_OAuth::issuer() ) {
			return new WP_Error( 'mcp_origin', 'Origin denied.', array( 'status' => 403 ) );
		}
		$h = (string) $r->get_header( 'authorization' );
		if ( stripos( $h, 'Bearer' ) === 0 ) {
			$identity = WP_MCP_OAuth::identity( $h );
			if ( ! $identity || ! in_array( WP_MCP_OAuth::tool_scope( 'wp_upload_image', false ), $identity['scopes'], true ) ) {
				return new WP_Error( 'mcp_auth', 'Valid write token required.', array( 'status' => 401 ) );
			}
			$uid = (int) $identity['uid'];
		} elseif ( ! WP_MCP_OAuth::granular() && stripos( $h, 'Basic ' ) === 0 && is_user_logged_in() ) {
			$uid = get_current_user_id();
		} else {
			return new WP_Error( 'mcp_auth', 'Authenticated write client required.', array( 'status' => 401 ) );
		}
		if ( ! $uid || ! user_can( $uid, 'upload_files' ) ) {
			return new WP_Error( 'mcp_permission', 'Upload permission required.', array( 'status' => 403 ) );
		}
		if ( ! WP_MCP_Security_Policy::allows( $uid, 'wp_upload_image' ) ) {
			return new WP_Error( 'mcp_policy', 'Tool denied by owner policy.', array( 'status' => 403 ) );
		}
		return $uid;
	}
	public static function authorize( WP_REST_Request $r ) {
		// Permission checks must never mutate the global WordPress identity.
		$uid = self::principal( $r );
		return is_wp_error( $uid ) ? $uid : true;
	}
	public static function receive( WP_REST_Request $r ) {
		// Recheck authority before effects, including direct internal invocation.
		$uid = self::principal( $r );
		if ( is_wp_error( $uid ) ) {
			return $uid;
		}
		if ( ! WP_MCP_OAuth::throttle( 'image', 'user:' . $uid, 30 ) ) {
			return new WP_REST_Response(
				array( 'error' => 'rate_limit' ),
				429,
				array(
					'Retry-After'   => '60',
					'Cache-Control' => 'no-store',
				)
			);
		}
		$prior = get_current_user_id();
		try {
			wp_set_current_user( $uid );
			return self::receive_image( $r );
		} finally {
			wp_set_current_user( $prior );}
	}
	private static function receive_image( WP_REST_Request $r ) {
		$files = $r->get_file_params();
		$f     = $files['image'] ?? null;
		if ( ! is_array( $f ) || ( $f['error'] ?? 1 ) !== UPLOAD_ERR_OK || ! is_string( $f['tmp_name'] ?? null ) || ! is_string( $f['name'] ?? null ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
			return new WP_Error( 'mcp_image', 'Send a multipart image file.', array( 'status' => 400 ) );
		}
		$size = filesize( $f['tmp_name'] );
		if ( ! $size || $size > 5 * 1024 * 1024 ) {
			return new WP_Error( 'mcp_size', 'Maximum 5 MiB.', array( 'status' => 413 ) );
		}
		$bytes = file_get_contents( $f['tmp_name'], false, null, 0, 5 * 1024 * 1024 + 1 );
		if ( ! is_string( $bytes ) || strlen( $bytes ) !== $size ) {
			return new WP_Error( 'mcp_image', 'Image could not be read.', array( 'status' => 400 ) );
		}
		$data = array(
			'filename' => sanitize_file_name( $f['name'] ),
			'base64'   => base64_encode( $bytes ),
		);
		$digest = hash( 'sha256', $bytes );
		unset( $bytes );
		$p = $r->get_body_params();
		if ( isset( $p['expected_sha256'] ) && ( ! is_string( $p['expected_sha256'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $p['expected_sha256'] ) || ! hash_equals( $digest, $p['expected_sha256'] ) ) ) {
			return new WP_Error( 'mcp_digest', 'Uploaded image SHA-256 mismatch.', array( 'status' => 400 ) );
		}
		foreach ( array( 'alt', 'title', 'caption', 'description' ) as $k ) {
			if ( isset( $p[ $k ] ) ) {
				if ( ! is_string( $p[ $k ] ) || strlen( $p[ $k ] ) > 20000 ) {
					return new WP_Error( 'mcp_metadata', 'Invalid image metadata.', array( 'status' => 400 ) );
				}
				$data[ $k ] = sanitize_textarea_field( $p[ $k ] );
			}
		}
		if ( trim( $data['alt'] ?? '' ) === '' ) {
			return new WP_Error( 'mcp_alt', 'Provide meaningful image ALT text.', array( 'status' => 400 ) );
		}
		$ticket = null;
		try {
			$ticket = WP_MCP_Receipt::begin( 'wp_upload_image', $data, $r->get_header( 'idempotency-key' ) ?: null );
			if ( $ticket && ! $ticket['new'] ) {
				return new WP_REST_Response( WP_MCP_Receipt::replay( $ticket ), 409, array( 'Cache-Control' => 'no-store' ) );
			}
			$result = WP_MCP_Store_Tools::dispatch( 'wp_upload_image', $data );
			// Native WordPress may retain an unscaled original or use offloaded
			// storage. Report unavailable/mismatched readback, not a false match.
			$result['transfer'] = 'multipart_image_bytes';
			$result['source_sha256'] = $digest;
			try {
				$result['local_verification'] = WP_MCP_File_Transfer::dispatch( 'wp_verify_media_file', array( 'id' => (int) $result['id'], 'expected_sha256' => $digest ) );
			} catch ( Throwable $verification_error ) {
				$result['local_verification'] = array( 'verified_local_bytes' => false, 'matches_expected' => null, 'reason' => 'readback_unavailable' );
			}
			WP_MCP_Receipt::finish( $ticket, $result );
			return new WP_REST_Response( $result, 201, array( 'Cache-Control' => 'no-store' ) );
		} catch ( Throwable $e ) {
			WP_MCP_Receipt::uncertain( $ticket );
			return new WP_Error( 'mcp_upload_failed', 'Native image import or request receipt failed; inspect before retrying.', array( 'status' => 400 ) );}
	}
}
