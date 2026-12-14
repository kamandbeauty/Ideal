<?php
defined( 'ABSPATH' ) || exit;

/** Event-sourced accounts. Historical receipts/expenses stay in the default account. */
function ideal_fund_state( $history ) {
	$funds = array(
		'default' => array(
			'id'      => 'default',
			'title'   => 'صندوق اصلی',
			'kind'    => 'cash',
			'opening' => 0,
			'balance' => 0,
		),
	);
	foreach ( $history as $entry ) {
		$type = $entry['type'] ?? '';
		if ( $type === 'fund_create' ) {
			$funds[ $entry['id'] ] = array(
				'id'      => $entry['id'],
				'title'   => $entry['title'],
				'kind'    => $entry['kind'],
				'opening' => $entry['amount'],
				'balance' => $entry['amount'],
			);
		} elseif ( in_array( $type, array( 'payment', 'expense', 'purchase_doc', 'sale_doc', 'advance_deposit' ), true ) ) {
			$id = $entry['fund'] ?? 'default';
			if ( ! isset( $funds[ $id ] ) ) {
				return ideal_fail( 'صندوق سند مالی پیدا نشد.', 500 );
			}
			$funds[ $id ]['balance'] += ( in_array( $type, array( 'payment', 'sale_doc', 'advance_deposit' ), true ) ? 1 : -1 ) * $entry['amount'];
		} elseif ( $type === 'financial_reverse' && isset( $entry['cash_delta'] ) ) {
			$id = $entry['fund'];
			if ( ! isset( $funds[ $id ] ) ) {
				return ideal_fail( 'صندوق سند برگشتی پیدا نشد.', 500 );
			}
			$funds[ $id ]['balance'] += $entry['cash_delta'];
		} elseif ( $type === 'fund_transfer' ) {
			if ( ! isset( $funds[ $entry['from'] ], $funds[ $entry['to'] ] ) ) {
				return ideal_fail( 'صندوق انتقال پیدا نشد.', 500 );
			}
			$funds[ $entry['from'] ]['balance'] -= $entry['amount'];
			$funds[ $entry['to'] ]['balance']   += $entry['amount'];
		}
	}
	return $funds;
}

function ideal_check_state( $history ) {
	$checks = array();
	foreach ( $history as $entry ) {
		if ( ( $entry['type'] ?? '' ) === 'check_create' ) {
			$checks[ $entry['id'] ] = $entry + array( 'status' => 'pending' );
		}
		if ( isset( $entry['check_id'], $checks[ $entry['check_id'] ] ) ) {
			if ( in_array( $entry['type'], array( 'payment', 'expense' ), true ) ) {
				$checks[ $entry['check_id'] ]['status'] = 'cleared';
			}
			if ( $entry['type'] === 'check_return' ) {
				$checks[ $entry['check_id'] ]['status'] = 'returned';
			}
		}
	}
	return $checks;
}

function ideal_check_date( $date ) {
	if ( ! is_string( $date ) || ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date ) ) {
		return false;
	}
	[$y, $m, $d] = array_map( 'intval', explode( '-', $date ) );
	return $y >= 1900 && $y <= 2200 && checkdate( $m, $d, $y );
}

function ideal_cash_entry( $p, $building, $history, $actor ) {
	$type  = $p['type'] ?? '';
	$funds = ideal_fund_state( $history );
	if ( is_wp_error( $funds ) ) {
		return $funds;
	}
	foreach ( $history as $old ) {
		if ( ( $old['id'] ?? null ) === $p['id'] ) {
			return ideal_fail( 'درخواست قبلاً ثبت شده است.', 409 );
		}
	}
	$base   = array(
		'id'     => $p['id'],
		'type'   => $type,
		'number' => count( $history ) + 1,
		'at'     => gmdate( 'c' ),
		'actor'  => $actor,
	);
	$amount = $p['amount'] ?? null;
	if ( in_array( $type, array( 'fund_create', 'fund_transfer', 'check_create' ), true )
		&& ( ! is_int( $amount ) || $amount < ( $type === 'fund_create' ? 0 : 1 ) || $amount > 1000000000000 ) ) {
		return ideal_fail( 'مبلغ نامعتبر است.' );
	}
	if ( $type === 'fund_create' ) {
		$name = sanitize_text_field( $p['title'] ?? '' );
		$kind = $p['kind'] ?? '';
		if ( $name === '' || ! in_array( $kind, array( 'cash', 'bank' ), true ) || count( $funds ) >= 100 ) {
			return ideal_fail( 'نام یا نوع صندوق نامعتبر است.' );
		}
		foreach ( $funds as $fund ) {
			if ( $fund['title'] === $name ) {
				return ideal_fail( 'نام صندوق تکراری است.', 409 );
			}
		}
		return $base + array(
			'title'  => $name,
			'kind'   => $kind,
			'amount' => $amount,
		);
	}
	if ( $type === 'fund_transfer' ) {
		$from = $p['from'] ?? null;
		$to   = $p['to'] ?? null;
		if ( ! is_string( $from ) || ! is_string( $to ) || $from === $to || ! isset( $funds[ $from ], $funds[ $to ] ) ) {
			return ideal_fail( 'صندوق مبدا یا مقصد نامعتبر است.' );
		}
		return $base + array(
			'from'   => $from,
			'to'     => $to,
			'amount' => $amount,
			'title'  => sanitize_text_field( $p['title'] ?? '' ),
		);
	}
	$checks = ideal_check_state( $history );
	if ( $type === 'check_create' ) {
		$direction = $p['direction'] ?? '';
		$serial    = sanitize_text_field( $p['reference'] ?? '' );
		$bank      = sanitize_text_field( $p['bank'] ?? '' );
		$party     = sanitize_text_field( $p['party'] ?? '' );
		$fund      = $p['fund'] ?? null;
		$due       = $p['due'] ?? null;
		if ( ! in_array( $direction, array( 'received', 'issued' ), true ) || $serial === '' || $bank === '' || ! is_string( $fund ) || ! isset( $funds[ $fund ] ) || ! ideal_check_date( $due ) ) {
			return ideal_fail( 'اطلاعات چک نامعتبر است.' );
		}
		foreach ( $checks as $check ) {
			if ( $check['direction'] === $direction && $check['bank'] === $bank && $check['reference'] === $serial ) {
				return ideal_fail( 'چک تکراری است.', 409 );
			}
		}
		$target = '';
		if ( $direction === 'received' ) {
			$target  = $p['target'] ?? '';
			$invoice = null;
			foreach ( $history as $event ) {
				if ( ( $event['id'] ?? '' ) === $target && ( $event['type'] ?? '' ) === 'invoice' ) {
					$invoice = $event;
				}
			}
			if ( ! $invoice ) {
				return ideal_fail( 'صورتحساب مرتبط لازم است.' );
			}
		}
		return $base + array(
			'direction' => $direction,
			'reference' => $serial,
			'bank'      => $bank,
			'party'     => $party,
			'fund'      => $fund,
			'due'       => $due,
			'amount'    => $amount,
			'target'    => $target,
			'title'     => sanitize_text_field( $p['title'] ?? '' ),
		);
	}
	$id = $p['target'] ?? '';
	if ( ! is_string( $id ) || ! isset( $checks[ $id ] ) ) {
		return ideal_fail( 'چک پیدا نشد.', 404 );
	}
	$check = $checks[ $id ];
	if ( $check['status'] !== 'pending' ) {
		return ideal_fail( 'وضعیت چک قبلاً نهایی شده است.', 409 );
	}
	if ( $type === 'check_return' ) {
		return $base + array( 'check_id' => $id );
	}
	if ( $type !== 'check_clear' ) {
		return ideal_fail( 'نوع عملیات نامعتبر است.' );
	}
	$draft = array(
		'id'     => $p['id'],
		'type'   => $check['direction'] === 'received' ? 'payment' : 'expense',
		'amount' => $check['amount'],
		'fund'   => $check['fund'],
		'title'  => 'وصول / پرداخت چک ' . $check['reference'],
	);
	if ( $check['direction'] === 'received' ) {
		$draft['target'] = $check['target'];
		$draft['method'] = 'bank';
		// Stable distinct reference, tied to the stored check, not submitted by the client.
		$draft['reference'] = 'CHECK-' . $id;
	}
	$entry = ideal_entry( $draft, $building, $history, $actor );
	if ( is_wp_error( $entry ) ) {
		return $entry;
	}
	$entry['check_id'] = $id;
	return $entry;
}
