<?php
/**
 * Per-request protocol metadata for the MCP 2026-07-28 HTTP revision.
 *
 * @package WordPress_MCP_Bridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Validates the modern transport without changing tool authorization. */
final class WP_MCP_Sessionless {
	const VERSION      = '2026-07-28';
	const VERSION_KEY  = 'io.modelcontextprotocol/protocolVersion';
	const CAPS_KEY     = 'io.modelcontextprotocol/clientCapabilities';
	const IDENTITY_KEY = 'io.modelcontextprotocol/serverInfo';

	/**
	 * Determine whether a version header selects the modern transport.
	 *
	 * @param string $version Header value.
	 * @return bool
	 */
	public static function modern_header( $version ) {
		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $version ) && strcmp( $version, self::VERSION ) >= 0;
	}

	/**
	 * Identify modern metadata even if a required header is absent.
	 *
	 * @param object $message Decoded JSON-RPC envelope.
	 * @return bool
	 */
	public static function modern_body( $message ) {
		$meta = (array) ( $message->params->_meta ?? null );
		return 'server/discover' === $message->method
			|| array_key_exists( self::VERSION_KEY, $meta )
			|| array_key_exists( self::CAPS_KEY, $meta );
	}

	/**
	 * Decode and compare the mirrored MCP name.
	 *
	 * @param string $header HTTP header.
	 * @param string $value Name or URI from the body.
	 * @return bool
	 */
	private static function matches_name( $header, $value ) {
		if ( '' === $value || '' === $header || strlen( $header ) > 8192 ) {
			return false;
		}
		if ( preg_match( '/^=\?base64\?([A-Za-z0-9+\/=]+)\?=$/D', $header, $parts ) ) {
			$decoded = base64_decode( $parts[1], true );
			return false !== $decoded && base64_encode( $decoded ) === $parts[1] && $value === $decoded;
		}
		return 1 === preg_match( '/^[\x21-\x7e](?:[\x09\x20-\x7e]*[\x21-\x7e])?$/D', $header )
			&& ! ( 0 === strpos( $header, '=?base64?' ) && '?=' === substr( $header, -2 ) )
			&& $value === $header;
	}

	/**
	 * Validate routing metadata before any RPC is dispatched.
	 *
	 * @param WP_REST_Request $request Incoming HTTP request.
	 * @param object          $message Decoded RPC envelope.
	 * @param string          $version Version header.
	 * @param array           $legacy Legacy versions supported by the endpoint.
	 * @return WP_REST_Response|null A validation error, or null on success.
	 */
	public static function validate( WP_REST_Request $request, $message, $version, $legacy ) {
		$id = $message->id ?? null;
		if ( null === $id ) {
			return self::error( null, -32600, 'Client notifications are not supported for this HTTP revision.', 400 );
		}
		if ( '' === $version || $message->method !== $request->get_header( 'mcp-method' ) ) {
			return self::error( $id, -32020, 'Missing or mismatched MCP request header.', 400 );
		}
		$meta = $message->params->_meta ?? null;
		if ( ! is_object( $meta ) ) {
			return self::error( $id, -32602, 'Required MCP request metadata is missing.', 400 );
		}
		$body_version = $meta->{self::VERSION_KEY} ?? null;
		if ( ! is_string( $body_version ) || '' === $body_version ) {
			return self::error( $id, -32602, 'Required MCP protocol version is missing.', 400 );
		}
		if ( $version !== $body_version ) {
			return self::error( $id, -32020, 'MCP protocol version header disagrees with the request.', 400 );
		}
		if ( self::VERSION !== $version ) {
			return self::error(
				$id,
				-32022,
				'Unsupported protocol version.',
				400,
				array(
					'supported' => array_merge( array( self::VERSION ), $legacy ),
					'requested' => $version,
				)
			);
		}
		if ( ! is_object( $meta->{self::CAPS_KEY} ?? null ) ) {
			return self::error( $id, -32602, 'Required MCP client capabilities are missing.', 400 );
		}
		$name_field = array(
			'tools/call'     => 'name',
			'prompts/get'    => 'name',
			'resources/read' => 'uri',
		);
		if ( isset( $name_field[ $message->method ] ) ) {
			$name = $message->params->{$name_field[ $message->method ]} ?? null;
			if ( ! is_string( $name ) || ! self::matches_name( (string) $request->get_header( 'mcp-name' ), $name ) ) {
				return self::error( $id, -32020, 'MCP name header disagrees with the request.', 400 );
			}
		} elseif ( null !== $request->get_header( 'mcp-name' ) ) {
			return self::error( $id, -32020, 'Unexpected MCP name header.', 400 );
		}
		if ( 'server/discover' === $message->method && array_diff( array_keys( (array) $message->params ), array( '_meta' ) ) ) {
			return self::error( $id, -32602, 'Unexpected discovery parameters.', 400 );
		}
		return null;
	}

	/**
	 * Add the modern result envelope and translate legacy protocol errors.
	 *
	 * @param WP_REST_Response|WP_Error $response Shared dispatcher response.
	 * @param array                     $identity Server identity.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function response( $response, $identity ) {
		if ( ! $response instanceof WP_REST_Response ) {
			return $response;
		}
		$data = $response->get_data();
		if ( isset( $data['result'] ) ) {
			$result                     = (array) $data['result'];
			$meta                       = (array) ( $result['_meta'] ?? array() );
			$meta[ self::IDENTITY_KEY ] = $identity;
			$data['result']             = array( 'resultType' => 'complete' ) + $result;
			$data['result']['_meta']    = $meta;
		} elseif ( isset( $data['error']['code'] ) ) {
			$code = $data['error']['code'];
			if ( -32002 === $code ) {
				$data['error']['code'] = -32602;
				$code                  = -32602;
			}
			if ( -32601 === $code ) {
				$response->set_status( 404 );
			} elseif ( -32602 === $code ) {
				$response->set_status( 400 );
			}
		}
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Build a modern transport error with no request data except the RPC ID and version diagnostics.
	 *
	 * @param string|int|null $id RPC identifier, omitted if unavailable.
	 * @param int             $code JSON-RPC error code.
	 * @param string          $message Fixed error message.
	 * @param int             $status HTTP status.
	 * @param array|null      $details Optional error data.
	 * @return WP_REST_Response
	 */
	public static function error( $id, $code, $message, $status, $details = null ) {
		$error = array(
			'code'    => $code,
			'message' => $message,
		);
		if ( null !== $details ) {
			$error['data'] = $details;
		}
		$result = array(
			'jsonrpc' => '2.0',
			'error'   => $error,
		);
		if ( null !== $id ) {
			$result['id'] = $id;
		}
		return new WP_REST_Response( $result, $status, array( 'Cache-Control' => 'no-store' ) );
	}
}
