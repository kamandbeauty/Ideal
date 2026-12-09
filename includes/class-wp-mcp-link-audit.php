<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Bounded internal link checks. No external targets, query actions or redirects. */
final class WP_MCP_Link_Audit {
	public static function definitions() {
		return array(
			array(
				'wp_audit_internal_links',
				'Inspect up to eight distinct safe same-site HTTPS links from an editable published page using HEAD. External, query/action, login, account, checkout and unsafe paths are skipped. No redirect following or URL rewriting.',
				array(
					'type'                 => 'object',
					'properties'           => array(
						'id'     => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'offset' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 500,
						),
						'limit'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 8,
						),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				true,
			),
		);
	}
	public static function find( $n ) {
		return $n === 'wp_audit_internal_links' ? self::definitions()[0] : null;}
	private static function origin( $u ) {
		if ( ! is_array( $u ) || ( $u['scheme'] ?? '' ) !== 'https' || empty( $u['host'] ) || isset( $u['user'] ) || isset( $u['pass'] ) || ( $u['port'] ?? 443 ) !== 443 ) {
			return null;
		}
		return 'https://' . strtolower( $u['host'] );
	}
	private static function excluded() {
		$paths = array( '/wp-admin', '/wp-login.php', '/wp-json', '/wp-content', '/wp-includes', '/xmlrpc.php', '/wp-cron.php', '/wp-signup.php', '/wp-activate.php', '/cart', '/checkout', '/my-account', '/wc-api' );
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $key ) {
				$url  = wc_get_page_permalink( $key );
				$path = wp_parse_url( $url, PHP_URL_PATH );
				if ( is_string( $path ) && $path !== '/' ) {
					$paths[] = rtrim( $path, '/' );
				}
			}
		}
		return $paths;
	}
	public static function candidate( $href, $base, $excluded ) {
		if ( ! is_string( $href ) || strlen( $href ) > 2048 || preg_match( '/[\x00-\x20\x7f\\\\]/', $href ) ) {
			return null;
		}
		if ( $href === '' || $href[0] === '#' || strpos( $href, '?' ) !== false || strpos( $href, '//' ) === 0 ) {
			return null;
		}
		$origin = self::origin( wp_parse_url( $base ) );
		if ( ! $origin ) {
			return null;
		}
		if ( $href[0] === '/' ) {
			$href = $origin . $href;
		}
		// Ambiguous relative paths are skipped rather than guessed.
		if ( strpos( $href, 'https://' ) !== 0 ) {
			return null;
		}
		$u = wp_parse_url( $href );
		if ( self::origin( $u ) !== $origin || isset( $u['query'] ) ) {
			return null;
		}
		$path    = $u['path'] ?? '/';
		$decoded = rawurldecode( $path );
		if ( strlen( $decoded ) > 1200 || preg_match( '/[\x00-\x20\x7f\\\\%?#;]/', $decoded ) || preg_match( '~(?:^|/)\.{1,2}(?:/|$)~', $decoded ) || strpos( $decoded, '//' ) !== false || strpos( $decoded, ':' ) !== false ) {
			return null;
		}
		// Exclude executable file paths and action-like names as a precaution.
		if ( preg_match( '~\.(php[0-9]?|phtml|cgi|pl|asp[x]?|jsp|sh)(?:/|$)~i', $decoded ) ) {
			return null;
		}
		foreach ( $excluded as $prefix ) {
			$prefix     = rtrim( $prefix, '/' );
			$normalized = rtrim( strtolower( $decoded ), '/' );
			$prefix     = strtolower( rawurldecode( $prefix ) );
			if ( $prefix !== '' && ( $normalized === $prefix || strpos( $normalized, $prefix . '/' ) === 0 ) ) {
				return null;
			}
		}
		return $origin . $path;
	}
	public static function dispatch( $n, $a ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}
		$p = get_post( $a['id'] );
		if ( ! $p || $p->post_status !== 'publish' || $p->post_password !== '' || ! is_post_publicly_viewable( $p ) || ! current_user_can( 'edit_post', $p->ID ) ) {
			throw new Exception( 'Editable published public content required.' );
		}
		$url      = get_permalink( $p );
		$origin   = self::origin( wp_parse_url( home_url( '/' ) ) );
		$excluded = self::excluded();
		if ( ! $origin || ! self::candidate( $url, $origin, $excluded ) ) {
			throw new Exception( 'Eligible public same-site HTTPS permalink required.' );
		}
		if ( ! class_exists( 'DOMDocument' ) ) {
			throw new Exception( 'DOM extension unavailable.' );
		}
		$r = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 6,
				'redirection'         => 0,
				'sslverify'           => true,
				'limit_response_size' => 1048577,
				'headers'             => array( 'Accept' => 'text/html' ),
			)
		);
		if ( is_wp_error( $r ) || wp_remote_retrieve_response_code( $r ) !== 200 || stripos( (string) wp_remote_retrieve_header( $r, 'content-type' ), 'text/html' ) === false || strlen( wp_remote_retrieve_body( $r ) ) > 1048576 ) {
			throw new Exception( 'Complete public HTML unavailable.' );
		}
		$dom   = new DOMDocument();
		$prior = libxml_use_internal_errors( true );
		try {
			$ok = $dom->loadHTML( '<?xml encoding="UTF-8">' . wp_remote_retrieve_body( $r ), LIBXML_NONET );} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $prior );}
			if ( ! $ok ) {
				throw new Exception( 'HTML parse failed.' );
			}
			$urls    = array();
			$skipped = 0;
			$bounded = false;
			foreach ( $dom->getElementsByTagName( 'a' ) as $node ) {
				$candidate = self::candidate( $node->getAttribute( 'href' ), $url, $excluded );
				if ( ! $candidate || $candidate === $url ) {
					$skipped++;
					continue;}
				if ( isset( $urls[ $candidate ] ) ) {
					continue;
				}
				if ( count( $urls ) >= 500 ) {
					$bounded = true;
					break;}
				$urls[ $candidate ] = true;
			}
			$offset = $a['offset'] ?? 0;
			$limit  = $a['limit'] ?? 5;
			if ( $limit < 1 || $limit > 8 || $offset < 0 || $offset > 500 ) {
				throw new Exception( 'Invalid pagination.' );
			}
			$rows = array();
			foreach ( array_slice( array_keys( $urls ), $offset, $limit ) as $target ) {
				$res = wp_safe_remote_head(
					$target,
					array(
						'timeout'             => 3,
						'redirection'         => 0,
						'sslverify'           => true,
						'limit_response_size' => 1024,
					)
				);
				if ( is_wp_error( $res ) ) {
					$rows[] = array(
						'url'         => $target,
						'state'       => 'network_or_policy_error',
						'http_status' => null,
					);
					continue;}
				$code   = (int) wp_remote_retrieve_response_code( $res );
				$state  = in_array( $code, array( 404, 410 ), true ) ? 'head_reports_missing' : ( $code >= 200 && $code < 300 ? 'head_success' : ( $code >= 300 && $code < 400 ? 'redirect_review' : 'inconclusive' ) );
				$rows[] = array(
					'url'         => $target,
					'state'       => $state,
					'http_status' => $code,
				);
			}
			return array(
				'source_id'      => $p->ID,
				'source_url'     => $url,
				'eligible_links' => count( $urls ),
				'skipped_links'  => $skipped,
				'bounded'        => $bounded,
				'offset'         => $offset,
				'results'        => $rows,
				'scope'          => 'Static HTML internal links only. HEAD 404/410 is a review signal; some servers treat HEAD differently. No redirects followed, external or ambiguous relative links skipped. No page changes.',
			);
	}
}
