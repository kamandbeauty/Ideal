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
		);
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
					return array( 'result' => array( 'resourceTemplates' => array() ) );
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
