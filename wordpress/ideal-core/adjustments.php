<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/tenancies.php';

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
				$gross += ( $e['kind'] === 'late_fee' ? 1 : -1 ) * $e['amount'];
				break;
			case 'payment':
				$paid += $e['amount'];
				break;
			case 'advance_apply':
				$credit += $e['amount'];
				break;
			case 'financial_reverse':
				if ( $e['source_type'] === 'payment' ) {
					$paid -= $e['amount'];
				}
				if ( $e['source_type'] === 'advance_apply' ) {
					$credit -= $e['amount'];
				}
				if ( $e['source_type'] === 'invoice_adjust' ) {
					$gross += ( $e['kind'] === 'late_fee' ? -1 : 1 ) * $e['amount'];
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

function ideal_advance_balance( $history, $unit, $role, $tenancy = '' ) {
	$balance = 0;
	foreach ( $history as $e ) {
		if ( ( $e['unit'] ?? null ) !== $unit || ( $e['role'] ?? null ) !== $role || ( $e['tenancy'] ?? '' ) !== $tenancy ) {
			continue;
		}
		if ( $e['type'] === 'advance_deposit' ) {
			$balance += $e['amount'];
		}
		if ( $e['type'] === 'advance_apply' ) {
			$balance -= $e['amount'];
		}
		if ( $e['type'] === 'financial_reverse' && $e['source_type'] === 'advance_deposit' ) {
			$balance -= $e['amount'];
		}
		if ( $e['type'] === 'financial_reverse' && $e['source_type'] === 'advance_apply' ) {
			$balance += $e['amount'];
		}
	}
	return $balance;
}

function ideal_installment_plan( $history, $id ) {
	$plan = array();
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'installment_save' && $e['target'] === $id ) {
			$plan = $e['rows'];
		}
	}
	return $plan;
}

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
	if ( $type === 'advance_deposit' ) {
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
		$reference = $p['reference'] ?? '';
		if ( ! is_string( $reference ) || trim( $reference ) === '' ) {
			return ideal_fail( 'شناسه یکتای دریافت لازم است.' );
		}
		$reference = strtr( sanitize_text_field( $reference ), array_combine( preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ), str_split( '01234567890123456789' ) ) );
		foreach ( $history as $e ) {
			if ( ( $e['reference'] ?? '' ) === $reference ) {
				return ideal_fail( 'شناسه دریافت تکراری است.', 409 );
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
		);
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
	if ( $type === 'installment_save' ) {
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
	if ( $type === 'advance_apply' ) {
		if ( $amount > $balance['due'] || $amount > ideal_advance_balance( $history, $invoice['unit'], $invoice['role'], $invoice['tenancy'] ?? '' ) ) {
			return ideal_fail( 'مانده بدهی یا پیش‌پرداخت کافی نیست.', 409 );
		}
		return $base + array( 'amount' => $amount );
	}
	if ( $type !== 'invoice_adjust' ) {
		return ideal_fail( 'نوع عملیات نامعتبر است.' );
	}
	$kind   = $p['kind'] ?? '';
	$reason = $p['reason'] ?? '';
	if ( ! in_array( $kind, array( 'discount', 'late_fee', 'correction' ), true ) || ! is_string( $reason ) || strlen( $reason ) > 2000 || trim( sanitize_text_field( $reason ) ) === '' ) {
		return ideal_fail( 'نوع و دلیل اصلاح لازم است.' );
	}
	if ( ( $kind === 'late_fee' && $amount > 1000000000000 - $balance['gross'] ) || ( $kind !== 'late_fee' && $amount > $balance['due'] ) ) {
		return ideal_fail( 'اصلاح خارج از مانده مجاز است.', 409 );
	}
	return $base + array(
		'kind'   => $kind,
		'amount' => $amount,
		'reason' => sanitize_text_field( $reason ),
	);
}
