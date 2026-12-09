<?php
/**
 * Fixed, public MCP prompt templates and guidance resources.
 *
 * @package WordPress_MCP_Bridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Supplies static guidance without reading site data or invoking tools. */
final class WP_MCP_Guidance {
	/**
	 * Return prewritten prompt descriptions and user messages.
	 *
	 * @return array
	 */
	private static function prompts() {
		return array(
			'audit_public_page'  => array(
				'title'       => 'Audit a public page',
				'description' => 'Review the published page, including its SEO and structured data, without changes.',
				'text'        => 'Audit a public WordPress page in read-only mode. If no page is identified, ask which one. Check available tools, inspect the published output, and separate verified findings from checks that need an external service. Do not edit the site.',
			),
			'plan_editable_page' => array(
				'title'       => 'Plan an editable WordPress page',
				'description' => 'Plan a page using native editable elements of an available builder.',
				'text'        => 'Plan an editable WordPress page. Inspect the active builder and its available native elements. Propose a responsive layout and an unpublished preview. Do not silently substitute a single HTML block, publish a page, or change global settings.',
			),
			'plan_safe_update'   => array(
				'title'       => 'Plan a safe site update',
				'description' => 'Identify backup, compatibility and verification steps before an update.',
				'text'        => 'Prepare a read-only update plan for this WordPress site. Identify the target, review its current version and dependencies, and distinguish a reported backup from a verified restore. Explain the rollback boundary. Do not perform the update.',
			),
		);
	}

	/**
	 * Return fixed reference content; identifiers never become paths or URLs.
	 *
	 * @return array
	 */
	private static function resources() {
		return array(
			'wordpress-mcp://guides/verified-workflow' => array(
				'name'        => 'verified-workflow',
				'title'       => 'Verifying site work',
				'description' => 'A short guide to discovery, permission checks, previews and readback.',
				'mimeType'    => 'text/plain',
				'text'        => 'Discover available tools before acting. Read the current site state, use exact identifiers, and plan an unpublished preview where possible. Use the existing approval flow for sensitive operations. Read back the saved result and verify the frontend when relevant. Report unverified steps; a tool response alone does not prove that the rendered page changed.',
			),
			'wordpress-mcp://guides/media-transfer' => array( 'name' => 'media-transfer', 'title' => 'Media transfer', 'description' => 'Native media uploads, checksums and transfer recovery.', 'mimeType' => 'text/plain', 'text' => 'Use the host file reference tool for supported images or opted-in PDF/MP4 imports. Check limits and expected SHA-256. For chunked uploads, retain the upload ID, read progress before resuming, and never retry an uncertain commit blindly. Verify native attachment readback.' ),
			'wordpress-mcp://guides/batch-operations' => array( 'name' => 'batch-operations', 'title' => 'Batch operations', 'description' => 'Safe queue controls and recovery.', 'mimeType' => 'text/plain', 'text' => 'Read the job status before requesting pause, resume or cancellation. Preserve completed items. Resume only with original valid authority; an uncertain item needs human reconciliation. Do not retry a potentially completed mutation.' ),
			'wordpress-mcp://guides/seo-schema' => array( 'name' => 'seo-schema', 'title' => 'SEO and Schema', 'description' => 'Provider discovery and validation boundaries.', 'mimeType' => 'text/plain', 'text' => 'Discover the active SEO provider and use its supported native fields. Do not write to multiple providers. Preserve intentional indexability and existing URLs. Separate stored metadata and local schema diagnostics from an official search-engine rich-results verdict.' ),
			'wordpress-mcp://guides/oauth-connections' => array( 'name' => 'oauth-connections', 'title' => 'OAuth connections', 'description' => 'Independent client permissions and approvals.', 'mimeType' => 'text/plain', 'text' => 'Use the least required permission. Connection inventory exposes opaque review references, not bearer credentials. Revocation of one selected connection requires separate administrator approval. Registration alone does not grant access.' ),
		);
	}

	/**
	 * Fixed URI templates mapped to the existing scoped read-only tools.
	 * @return array
	 */
	public static function resource_templates() {
		return array(
			array( 'uriTemplate' => 'wordpress-mcp://content/{id}', 'name' => 'wordpress-content', 'title' => 'Post or page', 'description' => 'Authorized native post/page record by numeric ID. Uses wp_get_content permissions.', 'mimeType' => 'application/json' ),
			array( 'uriTemplate' => 'wordpress-mcp://media/{id}', 'name' => 'wordpress-media', 'title' => 'Media attachment', 'description' => 'Authorized media metadata by numeric ID. Uses wp_get_media permissions.', 'mimeType' => 'application/json' ),
		);
	}

	/** Resolve only strict numeric local identifiers, never arbitrary URLs. */
	public static function resource_tool( $uri ) {
		if ( ! is_string( $uri ) || ! preg_match( '~^wordpress-mcp://(content|media)/([1-9][0-9]{0,9})$~D', $uri, $m ) || (float) $m[2] > PHP_INT_MAX ) {
			return null;
		}
		return array( 'name' => 'content' === $m[1] ? 'wp_get_content' : 'wp_get_media', 'arguments' => array( 'id' => (int) $m[2] ) );
	}

	/**
	 * Resolve a supported protocol request into a result or a fixed error.
	 *
	 * @param string      $method MCP method.
	 * @param object|null $params Raw JSON object passed to the request.
	 * @return array
	 */
	public static function dispatch( $method, $params ) {
		$input = (array) $params;
		switch ( $method ) {
			case 'prompts/list':
			case 'resources/list':
			case 'resources/templates/list':
				if ( array_key_exists( 'cursor', $input ) ) {
					return array(
						'code'    => -32602,
						'message' => 'This catalog has no further pages.',
					);
				}
				if ( 'prompts/list' === $method ) {
					$items = array();
					foreach ( self::prompts() as $name => $item ) {
						unset( $item['text'] );
						$items[] = array( 'name' => $name ) + $item;
					}
					return array( 'result' => array( 'prompts' => $items ) );
				}
				if ( 'resources/templates/list' === $method ) {
					return array( 'result' => array( 'resourceTemplates' => self::resource_templates() ) );
				}
				$items = array();
				foreach ( self::resources() as $uri => $item ) {
					unset( $item['text'] );
					$items[] = array( 'uri' => $uri ) + $item;
				}
				return array( 'result' => array( 'resources' => $items ) );
			case 'prompts/get':
				$name    = $input['name'] ?? null;
				$prompts = self::prompts();
				if (
					! is_string( $name )
					|| ! isset( $prompts[ $name ] )
					|| ( array_key_exists( 'arguments', $input ) && ( ! is_object( $input['arguments'] ) || array() !== (array) $input['arguments'] ) )
				) {
					return array(
						'code'    => -32602,
						'message' => 'Unknown prompt or unsupported arguments.',
					);
				}
				return array(
					'result' => array(
						'description' => $prompts[ $name ]['description'],
						'messages'    => array(
							array(
								'role'    => 'user',
								'content' => array(
									'type' => 'text',
									'text' => $prompts[ $name ]['text'],
								),
							),
						),
					),
				);
			case 'resources/read':
				$uri       = $input['uri'] ?? null;
				$resources = self::resources();
				if ( ! is_string( $uri ) || '' === $uri ) {
					return array(
						'code'    => -32602,
						'message' => 'A resource URI is required.',
					);
				}
				if ( ! isset( $resources[ $uri ] ) ) {
					return array(
						'code'    => -32002,
						'message' => 'Resource not found.',
					);
				}
				return array(
					'result' => array(
						'contents' => array(
							array(
								'uri'      => $uri,
								'mimeType' => $resources[ $uri ]['mimeType'],
								'text'     => $resources[ $uri ]['text'],
							),
						),
					),
				);
		}
		return array(
			'code'    => -32601,
			'message' => 'Method not found.',
		);
	}
}
