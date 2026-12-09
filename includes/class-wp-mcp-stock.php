<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Internal classification for explicit pre-write checks only. */
final class WP_MCP_Stock_Preflight_Error extends Exception {}
/** Native stock adjustment with explicit live/offline semantics. Caller holds family mutex. */
final class WP_MCP_Stock {
	public static function validate( $a ) {
		$mode = $a['mode'] ?? '';
		if ( ! isset( $a['expected_quantity'], $a['quantity'] ) || ! is_int( $a['expected_quantity'] ) || ! is_int( $a['quantity'] ) || $a['expected_quantity'] < 0 || $a['expected_quantity'] > 1000000000 || $a['quantity'] < 0 || $a['quantity'] > 1000000000 ) {
			throw new WP_MCP_Stock_Preflight_Error( 'Fresh expected quantity and target quantity required.' );
		}
		if ( $mode === 'relative_increase' ) {
			if ( $a['quantity'] < $a['expected_quantity'] ) {
				throw new WP_MCP_Stock_Preflight_Error( 'Live relative mode only permits stock increases.' );
			}
		} elseif ( $mode === 'absolute_quiesced' ) {
			if ( ! defined( 'WP_MCP_STOCK_WRITERS_QUIESCED' ) || WP_MCP_STOCK_WRITERS_QUIESCED !== true ) {
				throw new WP_MCP_Stock_Preflight_Error( 'Absolute stock requires host-confirmed checkout and stock writer maintenance.' );
			}
		} else {
			throw new WP_MCP_Stock_Preflight_Error( 'Choose relative_increase or absolute_quiesced stock mode.' );
		}
		return $mode;
	}
	private static function quantity( $id, $preflight = false ) {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_stock' LIMIT 2", $id ) );
		if ( $wpdb->last_error !== '' || count( $rows ) !== 1 || ! is_numeric( $rows[0] ) || ! is_finite( (float) $rows[0] ) || (float) $rows[0] !== floor( (float) $rows[0] ) || abs( (float) $rows[0] ) > 1000000000 ) {
			if ( $preflight ) {
				throw new WP_MCP_Stock_Preflight_Error( 'Stock changed or not an integer.' );
			}
			throw new Exception( 'Stock adjustment outcome uncertain; inspect before retrying.' );}
		return (int) $rows[0];
	}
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
		if ( $delta === 0 ) {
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
			$result = $mode === 'relative_increase' ? wc_update_product_stock( $p, $delta, 'increase' ) : wc_update_product_stock( $p, $a['quantity'], 'set' );} catch ( Throwable $e ) {
			throw new Exception( 'Stock adjustment outcome uncertain; inspect before retrying.' );}
			if ( is_wp_error( $result ) || $result === false || $result === null || ! is_numeric( $result ) ) {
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
