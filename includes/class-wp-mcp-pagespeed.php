<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Optional Google PageSpeed Insights integration; never sends private page URLs. */
final class WP_MCP_PageSpeed {
	public static function definitions() {
		return array(
			array(
				'wp_pagespeed_audit',
				'Run actual Lighthouse lab audit through Google PageSpeed Insights for a published public page. Sends its public URL to Google. Requires administrator-configured API key.',
				array(
					'type'       => 'object',
					'properties' => array(
						'id'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'strategy' => array(
							'type' => 'string',
							'enum' => array( 'mobile', 'desktop' ),
						),
						'category' => array(
							'type' => 'string',
							'enum' => array( 'performance', 'accessibility', 'best-practices', 'seo' ),
						),
					),
					'required'   => array( 'id', 'strategy', 'category' ),
				),
				true,
			),
		);
	}
	public static function find( $n ) {
		return $n === 'wp_pagespeed_audit' ? self::definitions()[0] : null;}
	public static function dispatch( $n, $a ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Permission denied.' );
		}
		if ( ! defined( 'WP_MCP_PAGESPEED_KEY' ) || ! is_string( WP_MCP_PAGESPEED_KEY ) || WP_MCP_PAGESPEED_KEY === '' ) {
			throw new Exception( 'Configure WP_MCP_PAGESPEED_KEY in wp-config.php.' );
		}
		$p = get_post( $a['id'] );
		if ( ! $p || $p->post_status !== 'publish' || $p->post_password !== '' || ! is_post_publicly_viewable( $p ) ) {
			throw new Exception( 'Public published page required.' );
		}
		$url = get_permalink( $p );
		if ( strcasecmp( (string) wp_parse_url( $url, PHP_URL_HOST ), (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) !== 0 || wp_parse_url( $url, PHP_URL_SCHEME ) !== 'https' ) {
			throw new Exception( 'Only public same-site HTTPS pages are supported.' );
		}
		$cache = 'mcp_psi_' . hash( 'sha256', $url . '|' . $a['strategy'] . '|' . $a['category'] );
		$old   = get_transient( $cache );
		if ( is_array( $old ) ) {
			return array_merge( $old, array( 'cached' => true ) );
		}
		$lock = 'mcp_psi_lock_' . get_current_user_id();
		if ( get_transient( $lock ) ) {
			throw new Exception( 'An audit was requested recently. Retry later.' );
		}
		set_transient( $lock, 1, MINUTE_IN_SECONDS );
		$endpoint = add_query_arg(
			array(
				'url'      => $url,
				'strategy' => $a['strategy'],
				'category' => $a['category'],
				'key'      => WP_MCP_PAGESPEED_KEY,
			),
			'https://www.googleapis.com/pagespeedonline/v5/runPagespeed'
		);
		$res      = wp_safe_remote_get(
			$endpoint,
			array(
				'timeout'             => 45,
				'redirection'         => 0,
				'limit_response_size' => 6000000,
			)
		);
		if ( is_wp_error( $res ) || wp_remote_retrieve_response_code( $res ) !== 200 ) {
			throw new Exception( 'PageSpeed API unavailable or quota exceeded.' );
		}
		$j = json_decode( wp_remote_retrieve_body( $res ), true );
		$l = $j['lighthouseResult'] ?? null;
		if ( ! is_array( $l ) || ! isset( $l['categories'][ $a['category'] ]['score'] ) ) {
			throw new Exception( 'No valid Lighthouse result.' );
		}
		$out = array(
			'url'           => $url,
			'strategy'      => $a['strategy'],
			'category'      => $a['category'],
			'score'         => round( $l['categories'][ $a['category'] ]['score'] * 100 ),
			'version'       => $l['lighthouseVersion'] ?? null,
			'fetch_time'    => $l['fetchTime'] ?? null,
			'lab_metrics'   => array(),
			'opportunities' => array(),
			'cached'        => false,
		);
		foreach ( array( 'first-contentful-paint', 'largest-contentful-paint', 'total-blocking-time', 'cumulative-layout-shift', 'speed-index' ) as $id ) {
			$v = $l['audits'][ $id ] ?? null;if ( is_array( $v ) ) {
				$out['lab_metrics'][ $id ] = array(
					'value'   => $v['numericValue'] ?? null,
					'unit'    => $v['numericUnit'] ?? null,
					'display' => $v['displayValue'] ?? null,
				);
			}
		}
		foreach ( $l['categories'][ $a['category'] ]['auditRefs'] ?? array() as $ref ) {
			$id = $ref['id'] ?? '';
			$v  = $l['audits'][ $id ] ?? null;
			if ( ! is_array( $v ) || ! is_numeric( $v['score'] ?? null ) || $v['score'] >= 0.9 || ( $ref['weight'] ?? 0 ) <= 0 ) {
				continue;
			}
			$out['opportunities'][] = array(
				'id'      => $id,
				'title'   => wp_strip_all_tags( $v['title'] ?? '' ),
				'score'   => $v['score'],
				'display' => wp_strip_all_tags( $v['displayValue'] ?? '' ),
			);
		}
		$out['opportunities'] = array_slice( $out['opportunities'], 0, 20 );
		set_transient( $cache, $out, 15 * MINUTE_IN_SECONDS );
		return $out;
	}
}
