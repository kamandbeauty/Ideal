<?php
/**
 * Apartano adjustments module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/tenancies.php';

/**
 * Calculate invoice gross amount, payments, credits and due balance.
 *
 * @param array $history Building ledger events in sequence.
 * @param array $invoice Invoice record.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_invoice_balance( $history, $invoice ) {
	$gross  = $invoice['amount'];
	$paid   = 0;
	$credit = 0;
	foreach ( $history as $e ) {
		if ( ( $e['target'] ?? null ) !== $invoice['id'] ) {
			continue;
		}
		switch ( $e['type'] ?? '' ) {
			case 'invoice_adjust':
				$gross += ( 'late_fee' === $e['kind'] ? 1 : -1 ) * $e['amount'];
				break;
			case 'payment':
				$paid += $e['amount'];
				break;
			case 'advance_apply':
				$credit += $e['amount'];
				break;
			case 'financial_reverse':
				if ( 'payment' === $e['source_type'] ) {
					$paid -= $e['amount'];
				}
				if ( 'advance_apply' === $e['source_type'] ) {
					$credit -= $e['amount'];
				}
				if ( 'invoice_adjust' === $e['source_type'] ) {
					$gross += ( 'late_fee' === $e['kind'] ? -1 : 1 ) * $e['amount'];
				}
				break;
		}
	}
	return array(
		'gross'  => $gross,
		'paid'   => $paid,
		'credit' => $credit,
		'due'    => max( 0, $gross - $paid - $credit ),
	);
}

/**
 * Calculate unused credit for a unit, role and tenancy.
 *
 * @param array  $history Building ledger events in sequence.
 * @param string $unit Unit identifier.
 * @param string $role Account role.
 * @param string $tenancy Occupancy period identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_advance_balance( $history, $unit, $role, $tenancy = '' ) {
	$balance = 0;
	foreach ( $history as $e ) {
		if ( ( $e['unit'] ?? null ) !== $unit || ( $e['role'] ?? null ) !== $role || ( $e['tenancy'] ?? '' ) !== $tenancy ) {
			continue;
		}
		if ( 'advance_deposit' === $e['type'] ) {
			$balance += $e['amount'];
		}
		if ( 'advance_apply' === $e['type'] ) {
			$balance -= $e['amount'];
		}
		if ( 'financial_reverse' === $e['type'] && 'advance_deposit' === $e['source_type'] ) {
			$balance -= $e['amount'];
		}
		if ( 'financial_reverse' === $e['type'] && 'advance_apply' === $e['source_type'] ) {
			$balance += $e['amount'];
		}
	}
	return $balance;
}

/**
 * Return the most recent installment schedule.
 *
 * @param array  $history Building ledger events in sequence.
 * @param string $id Record identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_installment_plan( $history, $id ) {
	$plan = array();
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'installment_save' && $e['target'] === $id ) {
			$plan = $e['rows'];
		}
	}
	return $plan;
}

/**
 * Validate an append-only invoice adjustment or advance event.
 *
 * @param array $p Validated operation payload.
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_adjustment_entry( $p, $building, $history, $actor ) {
	$type   = $p['type'] ?? '';
	$target = $p['target'] ?? '';
	$base   = array(
		'id'     => $p['id'],
		'type'   => $type,
		'number' => count( $history ) + 1,
		'at'     => gmdate( 'c' ),
		'actor'  => $actor,
	);
	$amount = $p['amount'] ?? null;
	if ( 'advance_deposit' === $type ) {
		$unit  = $p['unit'] ?? '';
		$role  = $p['role'] ?? '';
		$fund  = $p['fund'] ?? '';
		$funds = ideal_fund_state( $history );
		if ( is_wp_error( $funds ) ) {
			return $funds;
		}
		if ( ! in_array( $unit, array_column( $building['units'], 'id' ), true ) || ! in_array( $role, array( 'owner', 'resident' ), true ) || ! is_string( $fund ) || ! isset( $funds[ $fund ] ) || ! is_int( $amount ) || $amount < 1 || $amount > 1000000000000 ) {
			return ideal_fail( 'اطلاعات پیش‌پرداخت نامعتبر است.' );
		}
		$has_method = array_key_exists( 'method', $p );
		$method     = $p['method'] ?? '';
		if ( $has_method && ( ! in_array( $method, array( 'bank', 'cash', 'pos' ), true ) || ! empty( $p['target'] ) ) ) {
			return ideal_fail( 'روش دریافت نامعتبر است؛ این دریافت نباید به صورتحساب متصل باشد.' );
		}
		$reference = $p['reference'] ?? '';
		if ( ! is_string( $reference ) || strlen( $reference ) > 400 ) {
			return ideal_fail( 'کد رهگیری نامعتبر است.' );
		}
		$reference = strtr( sanitize_text_field( $reference ), array_combine( preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ), str_split( '01234567890123456789' ) ) );
		if ( ! $has_method && '' === $reference ) {
			return ideal_fail( 'شناسه یکتای دریافت لازم است.' );
		}
		foreach ( $history as $e ) {
			if ( ( $e['id'] ?? '' ) === $p['id'] || ( '' !== $reference && ( $e['reference'] ?? '' ) === $reference ) ) {
				return ideal_fail( 'شناسه دریافت تکراری است.', 409 );
			}
		}

		if ( $has_method ) {
			$description = $p['title'] ?? '';
			if ( ! is_string( $description ) || strlen( $description ) > 640 ) {
				return ideal_fail( 'توضیحات دریافت نامعتبر است.' );
			}
			$description = sanitize_text_field( $description );
			if ( '' !== $description ) {
				$base['title'] = $description;
			}
		}

		$tenancy = ideal_tenancy_id( $building, $unit, $role );
		if ( ! $tenancy && ideal_tenancy_managed( $building, $unit, $role ) ) {
			return ideal_fail( 'حساب دوره فعال ندارد.', 409 );
		}
		return $base + array(
			'unit'      => $unit,
			'role'      => $role,
			'tenancy'   => $tenancy,
			'fund'      => $fund,
			'amount'    => $amount,
			'reference' => $reference,
		) + ( $has_method ? array( 'method' => $method ) : array() );
	}
	$invoice = array_column( $history, null, 'id' )[ $target ] ?? array();
	if ( ( $invoice['type'] ?? '' ) !== 'invoice' ) {
		return ideal_fail( 'صورتحساب پیدا نشد.', 404 );
	}
	$balance = ideal_invoice_balance( $history, $invoice );
	$base   += array(
		'target'  => $target,
		'unit'    => $invoice['unit'],
		'role'    => $invoice['role'],
		'tenancy' => $invoice['tenancy'] ?? '',
	);
	if ( 'installment_save' === $type ) {
		$rows = $p['rows'] ?? null;
		if ( ! is_array( $rows ) || ! $rows || count( $rows ) > 24 || ! $balance['due'] ) {
			return ideal_fail( 'اقساط نامعتبر است.' );
		}
		$sum      = 0;
		$previous = '';
		$result   = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! ideal_check_date( $row['on'] ?? null ) || $row['on'] <= $previous || ! is_int( $row['amount'] ?? null ) || $row['amount'] < 1 || $row['amount'] > $balance['due'] - $sum ) {
				return ideal_fail( 'تاریخ‌ها باید صعودی و مبلغ هر قسط معتبر باشد.' );
			}
			$sum     += $row['amount'];
			$previous = $row['on'];
			$result[] = array(
				'on'     => $row['on'],
				'amount' => $row['amount'],
			);
		}
		if ( $sum !== $balance['due'] ) {
			return ideal_fail( 'جمع اقساط باید برابر مانده فعلی باشد.' );
		}
		return $base + array(
			'rows'         => $result,
			'opening_due'  => $balance['due'],
			'opening_paid' => $balance['paid'] + $balance['credit'],
		);
	}
	if ( ! is_int( $amount ) || $amount < 1 || $amount > 1000000000000 ) {
		return ideal_fail( 'مبلغ نامعتبر است.' );
	}
	if ( 'advance_apply' === $type ) {
		if ( $amount > $balance['due'] || $amount > ideal_advance_balance( $history, $invoice['unit'], $invoice['role'], $invoice['tenancy'] ?? '' ) ) {
			return ideal_fail( 'مانده بدهی یا پیش‌پرداخت کافی نیست.', 409 );
		}
		return $base + array( 'amount' => $amount );
	}
	if ( 'invoice_adjust' !== $type ) {
		return ideal_fail( 'نوع عملیات نامعتبر است.' );
	}
	$kind   = $p['kind'] ?? '';
	$reason = $p['reason'] ?? '';
	if ( ! in_array( $kind, array( 'discount', 'late_fee', 'correction' ), true ) || ! is_string( $reason ) || strlen( $reason ) > 2000 || trim( sanitize_text_field( $reason ) ) === '' ) {
		return ideal_fail( 'نوع و دلیل اصلاح لازم است.' );
	}
	if ( ( 'late_fee' === $kind && $amount > 1000000000000 - $balance['gross'] ) || ( 'late_fee' !== $kind && $amount > $balance['due'] ) ) {
		return ideal_fail( 'اصلاح خارج از مانده مجاز است.', 409 );
	}
	return $base + array(
		'kind'   => $kind,
		'amount' => $amount,
		'reason' => sanitize_text_field( $reason ),
	);
}
