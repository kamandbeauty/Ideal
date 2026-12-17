<?php
/**
 * Apartano reversals module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Validate a compensating financial event without deleting history.
 *
 * @param array $p Operation payload.
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_reversal_entry( $p, $building, $history, $actor ) {
	$target = $p['target'] ?? '';
	$source = array_column( $history, null, 'id' )[ $target ] ?? array();
	$type   = $source['type'] ?? '';
	if ( ! in_array( $type, array( 'payment', 'expense', 'purchase_doc', 'sale_doc', 'advance_deposit', 'advance_apply', 'invoice_adjust' ), true ) ) {
		return ideal_fail( 'سند قابل برگشت پیدا نشد.', 404 );
	}
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'financial_reverse' && $e['reverses'] === $target ) {
			return ideal_fail( 'این سند قبلاً برگشت خورده است.', 409 );
		}
	}
	// Gateway settlement and cleared checks require their own reconciliation workflows.
	if ( ! empty( $source['settlement_iban'] ) || ! empty( $source['check_id'] ) || str_starts_with( $source['reference'] ?? '', 'AQ-' ) ) {
		return ideal_fail( 'سند درگاه یا چک باید در فرآیند تسویه اختصاصی اصلاح شود.', 409 );
	}
	$reason = $p['reason'] ?? '';
	if ( ! is_string( $reason ) || strlen( $reason ) > 2000 || trim( sanitize_text_field( $reason ) ) === '' ) {
		return ideal_fail( 'دلیل برگشت الزامی است.' );
	}
	$amount = $source['amount'];
	$entry  = array(
		'id'          => $p['id'],
		'type'        => 'financial_reverse',
		'reverses'    => $target,
		'source_type' => $type,
		'amount'      => $amount,
		'reason'      => sanitize_text_field( $reason ),
		'actor'       => $actor,
		'at'          => gmdate( 'c' ),
		'number'      => count( $history ) + 1,
	);
	if ( in_array( $type, array( 'payment', 'advance_apply', 'invoice_adjust' ), true ) ) {
		$invoice = array_column( $history, null, 'id' )[ $source['target'] ] ?? array();
		if ( ( $invoice['type'] ?? '' ) !== 'invoice' ) {
			return ideal_fail( 'صورتحساب مرتبط پیدا نشد.', 409 );
		}
		$entry += array(
			'target'  => $invoice['id'],
			'unit'    => $invoice['unit'],
			'role'    => $invoice['role'],
			'tenancy' => $invoice['tenancy'] ?? '',
		);
		if ( 'invoice_adjust' === $type ) {
			$entry['kind'] = $source['kind'];
			if ( 'late_fee' === $source['kind'] && $amount > ideal_invoice_balance( $history, $invoice )['due'] ) {
				return ideal_fail( 'برگشت جریمه باعث اضافه پرداخت می‌شود.', 409 );
			}
			if ( 'late_fee' !== $source['kind'] && $amount > 1000000000000 - ideal_invoice_balance( $history, $invoice )['gross'] ) {
				return ideal_fail( 'مبلغ اصلاح‌شده بیش از سقف مجاز است.', 409 );
			}
		}
	}
	if ( 'advance_deposit' === $type ) {
		if ( $amount > ideal_advance_balance( $history, $source['unit'], $source['role'], $source['tenancy'] ?? '' ) ) {
			return ideal_fail( 'ابتدا پیش‌پرداخت مصرف‌شده را آزاد کنید.', 409 );
		}
		$entry += array(
			'unit'    => $source['unit'],
			'role'    => $source['role'],
			'tenancy' => $source['tenancy'] ?? '',
		);
	}
	if ( in_array( $type, array( 'payment', 'expense', 'purchase_doc', 'sale_doc', 'advance_deposit' ), true ) ) {
		$fund  = $source['fund'] ?? 'default';
		$funds = ideal_fund_state( $history );
		if ( is_wp_error( $funds ) ) {
			return $funds;
		}
		if ( ! isset( $funds[ $fund ] ) ) {
			return ideal_fail( 'صندوق سند پیدا نشد.', 409 );
		}
		$entry['fund']       = $fund;
		$entry['cash_delta'] = in_array( $type, array( 'payment', 'sale_doc', 'advance_deposit' ), true ) ? -$amount : $amount;
		if ( $entry['cash_delta'] < 0 && $funds[ $fund ]['balance'] < $amount ) {
			return ideal_fail( 'موجودی صندوق برای ثبت استرداد کافی نیست.', 409 );
		}
		$reference = $p['reference'] ?? '';
		if ( ! is_string( $reference ) || trim( sanitize_text_field( $reference ) ) === '' ) {
			return ideal_fail( 'شناسه سند اصلاحی یا استرداد لازم است.' );
		}
		$reference = strtr( sanitize_text_field( $reference ), array_combine( preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ), str_split( '01234567890123456789' ) ) );
		foreach ( $history as $e ) {
			if ( ( $e['reference'] ?? '' ) === $reference ) {
				return ideal_fail( 'شناسه اصلاح تکراری است.', 409 );
			}
		}
		$entry['reference'] = $reference;
		if ( 'expense' === $type && isset( $source['payout_kind'] ) ) {
			$entry += array_intersect_key( $source, array_flip( array( 'payout_kind', 'unit', 'role', 'tenancy', 'party' ) ) );
		}
		if ( in_array( $type, array( 'expense', 'purchase_doc' ), true ) ) {
			$entry['category'] = $source['category'] ?? 'other';
		}
	}
	return $entry;
}

/**
 * Record observed and expected fund balances without changing cash.
 *
 * @param array $p Operation payload.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_reconciliation_entry( $p, $history, $actor ) {
	$fund   = $p['fund'] ?? null;
	$actual = $p['actual'] ?? null;
	$reason = $p['reason'] ?? '';
	$funds  = ideal_fund_state( $history );
	if ( is_wp_error( $funds ) ) {
		return $funds;
	}
	if ( ! is_string( $fund ) || ! isset( $funds[ $fund ] ) || ! is_int( $actual ) || abs( $actual ) > 1000000000000 || ! is_string( $reason ) || strlen( $reason ) > 2000 ) {
		return ideal_fail( 'صندوق یا موجودی واقعی نامعتبر است.' );
	}
	$expected = $funds[ $fund ]['balance'];
	$reason   = sanitize_text_field( $reason );
	if ( $actual !== $expected && trim( $reason ) === '' ) {
		return ideal_fail( 'برای مغایرت توضیح وارد کنید.' );
	}
	return array(
		'id'         => $p['id'],
		'type'       => 'fund_reconcile',
		'fund'       => $fund,
		'expected'   => $expected,
		'actual'     => $actual,
		'difference' => $actual - $expected,
		'reason'     => $reason,
		'actor'      => $actor,
		'at'         => gmdate( 'c' ),
		'number'     => count( $history ) + 1,
	);
}
