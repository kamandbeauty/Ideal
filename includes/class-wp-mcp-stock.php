<?php
/**
 * Guarded native WooCommerce stock adjustments.
 *
 * @package WordPress_MCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Internal classification for explicit pre-write checks only. */
final class WP_MCP_Stock_Preflight_Error extends Exception {}
/** Native stock adjustment with explicit live/offline semantics. Caller holds family mutex. */
final class WP_MCP_Stock {
	/**
	 * Validate the requested stock mode and bounded integer quantities.
	 *
	 * @param array $a Stock adjustment arguments.
	 * @return string Validated adjustment mode.
	 * @throws WP_MCP_Stock_Preflight_Error If the request is unsafe or invalid.
	 */
	public static function validate( $a ) {
		$mode = $a['mode'] ?? '';
		if ( ! isset( $a['expected_quantity'], $a['quantity'] ) || ! is_int( $a['expected_quantity'] ) || ! is_int( $a['quantity'] ) || $a['expected_quantity'] < 0 || $a['expected_quantity'] > 1000000000 || $a['quantity'] < 0 || $a['quantity'] > 1000000000 ) {
			throw new WP_MCP_Stock_Preflight_Error( 'Fresh expected quantity and target quantity required.' );
		}
		if ( 'relative_increase' === $mode ) {
			if ( $a['quantity'] < $a['expected_quantity'] ) {
				throw new WP_MCP_Stock_Preflight_Error( 'Live relative mode only permits stock increases.' );
			}
		} elseif ( 'absolute_quiesced' === $mode ) {
			if ( ! defined( 'WP_MCP_STOCK_WRITERS_QUIESCED' ) || true !== WP_MCP_STOCK_WRITERS_QUIESCED ) {
				throw new WP_MCP_Stock_Preflight_Error( 'Absolute stock requires host-confirmed checkout and stock writer maintenance.' );
			}
		} else {
			throw new WP_MCP_Stock_Preflight_Error( 'Choose relative_increase or absolute_quiesced stock mode.' );
		}
		return $mode;
	}
	/**
	 * Read authoritative stock without a potentially stale object cache.
	 *
	 * @param int  $id        Stock-owning product ID.
	 * @param bool $preflight Whether no native mutation has started.
	 * @return int Observed integer stock quantity.
	 * @throws Exception If the authoritative quantity cannot be verified.
	 */
	private static function quantity( $id, $preflight = false ) {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_stock' LIMIT 2", $id ) );
		if ( '' !== $wpdb->last_error || 1 !== count( $rows ) || ! is_numeric( $rows[0] ) || ! is_finite( (float) $rows[0] ) || (float) $rows[0] !== floor( (float) $rows[0] ) || abs( (float) $rows[0] ) > 1000000000 ) {
			if ( $preflight ) {
				throw new WP_MCP_Stock_Preflight_Error( 'Stock changed or not an integer.' );
			}
			throw new Exception( 'Stock adjustment outcome uncertain; inspect before retrying.' );
		}
		return (int) $rows[0];
	}
	/**
	 * Apply a native stock adjustment under the caller's product-family lock.
	 *
	 * @param WC_Product $p Stock-owning product.
	 * @param array      $a Validated adjustment arguments.
	 * @return array Observed stock and reconciliation status.
	 * @throws Exception If preflight fails or the outcome is uncertain.
	 */
	public static function adjust( $p, $a ) {
		$mode = self::validate( $a );
		$id   = $p->get_id();
		if ( ! $p->managing_stock() || (int) $p->get_stock_managed_by_id() !== $id ) {
			throw new WP_MCP_Stock_Preflight_Error( 'Independent stock tracking required.' );
		}
		$before = self::quantity( $id, true );
		if ( $before !== $a['expected_quantity'] ) {
			throw new WP_MCP_Stock_Preflight_Error( 'Stock changed or not an integer.' );
		}
		$delta = $a['quantity'] - $before;
		if ( 0 === $delta ) {
			return array(
				'stock_quantity'     => $before,
				'requested_quantity' => $a['quantity'],
				'adjustment'         => 0,
				'needs_review'       => false,
				'mode'               => $mode,
				'outcome'            => 'no_change',
			);
		}
		// Positive relative changes preserve concurrent native checkout decrements;
		// never perform a blind absolute SET on an active store.
		try {
			$result = 'relative_increase' === $mode ? wc_update_product_stock( $p, $delta, 'increase' ) : wc_update_product_stock( $p, $a['quantity'], 'set' );
		} catch ( Throwable $e ) {
			throw new Exception( 'Stock adjustment outcome uncertain; inspect before retrying.' );
		}
		if ( is_wp_error( $result ) || false === $result || null === $result || ! is_numeric( $result ) ) {
			throw new Exception( 'Stock adjustment outcome uncertain; inspect before retrying.' );
		}
		clean_post_cache( $id );
		$actual = self::quantity( $id );
		$drift  = $actual !== $a['quantity'] || (float) $result !== (float) $actual;
		return array(
			'stock_quantity'     => $actual,
			'requested_quantity' => $a['quantity'],
			'adjustment'         => $delta,
			'needs_review'       => $drift,
			'mode'               => $mode,
			'outcome'            => $drift ? 'observed_drift' : 'verified_target',
		);
	}
}
