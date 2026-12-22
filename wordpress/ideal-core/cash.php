<?php
/**
 * Apartano cash module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reconstruct fund balances from ledger events.
 *
 * @param array $history Building ledger events in sequence.
 *
 * @return mixed Operation result or error, as applicable.
 */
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
		if ( 'fund_create' === $type ) {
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
		} elseif ( 'financial_reverse' === $type && isset( $entry['cash_delta'] ) ) {
			$id = $entry['fund'];
			if ( ! isset( $funds[ $id ] ) ) {
				return ideal_fail( 'صندوق سند برگشتی پیدا نشد.', 500 );
			}
			$funds[ $id ]['balance'] += $entry['cash_delta'];
		} elseif ( 'fund_transfer' === $type ) {
			if ( ! isset( $funds[ $entry['from'] ], $funds[ $entry['to'] ] ) ) {
				return ideal_fail( 'صندوق انتقال پیدا نشد.', 500 );
			}
			$funds[ $entry['from'] ]['balance'] -= $entry['amount'];
			$funds[ $entry['to'] ]['balance']   += $entry['amount'];
		}
	}
	return $funds;
}

/**
 * Reconstruct check status from recorded events.
 *
 * @param array $history Building ledger events in sequence.
 *
 * @return mixed Operation result or error, as applicable.
 */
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
			if ( 'check_return' === $entry['type'] ) {
				$checks[ $entry['check_id'] ]['status'] = 'returned';
			}
		}
	}
	return $checks;
}

/**
 * Validate a canonical Gregorian date.
 *
 * @param mixed $date Date to validate.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_check_date( $date ) {
	if ( ! is_string( $date ) || ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date ) ) {
		return false;
	}
	[$y, $m, $d] = array_map( 'intval', explode( '-', $date ) );
	return $y >= 1900 && $y <= 2200 && checkdate( $m, $d, $y );
}

/**
 * Validate fund operations and check lifecycle events.
 *
 * @param array $p Validated operation payload.
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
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
		&& ( ! is_int( $amount ) || $amount < ( 'fund_create' === $type ? 0 : 1 ) || $amount > 1000000000000 ) ) {
		return ideal_fail( 'مبلغ نامعتبر است.' );
	}
	if ( 'fund_create' === $type ) {
		$name = sanitize_text_field( $p['title'] ?? '' );
		$kind = $p['kind'] ?? '';
		if ( '' === $name || ! in_array( $kind, array( 'cash', 'bank' ), true ) || count( $funds ) >= 100 ) {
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
	if ( 'fund_transfer' === $type ) {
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
	if ( 'check_create' === $type ) {
		$direction = $p['direction'] ?? '';
		$serial    = sanitize_text_field( $p['reference'] ?? '' );
		$bank      = sanitize_text_field( $p['bank'] ?? '' );
		$party     = sanitize_text_field( $p['party'] ?? '' );
		$fund      = $p['fund'] ?? null;
		$due       = $p['due'] ?? null;
		if ( ! in_array( $direction, array( 'received', 'issued' ), true ) || '' === $serial || '' === $bank || ! is_string( $fund ) || ! isset( $funds[ $fund ] ) || ! ideal_check_date( $due ) ) {
			return ideal_fail( 'اطلاعات چک نامعتبر است.' );
		}
		foreach ( $checks as $check ) {
			if ( $check['direction'] === $direction && $check['bank'] === $bank && $check['reference'] === $serial ) {
				return ideal_fail( 'چک تکراری است.', 409 );
			}
		}
		$target = '';
		if ( 'received' === $direction ) {
			$target = $p['target'] ?? '';
			if ( ! is_string( $target ) ) {
				return ideal_fail( 'صورتحساب مرتبط نامعتبر است.' );
			}
			// A received check may be a general building receipt without an invoice.
			if ( '' !== $target ) {
				$invoice = null;
				foreach ( $history as $event ) {
					if ( ( $event['id'] ?? '' ) === $target && ( $event['type'] ?? '' ) === 'invoice' ) {
						$invoice = $event;
					}
				}
				if ( ! $invoice ) {
					return ideal_fail( 'صورتحساب مرتبط نامعتبر است.' );
				}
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
	if ( 'pending' !== $check['status'] ) {
		return ideal_fail( 'وضعیت چک قبلاً نهایی شده است.', 409 );
	}
	if ( 'check_return' === $type ) {
		return $base + array( 'check_id' => $id );
	}
	if ( 'check_clear' !== $type ) {
		return ideal_fail( 'نوع عملیات نامعتبر است.' );
	}
	// An independent check becomes a fund receipt only at clearance. It has
	// no invoice, unit, tenancy or debt allocation. The check is the source.
	if ( 'received' === $check['direction'] && '' === ( $check['target'] ?? '' ) ) {
		$reference = 'CHECK-' . $id;
		foreach ( $history as $event ) {
			if ( $reference === ( $event['reference'] ?? '' ) ) {
				return ideal_fail( 'رهگیری تکراری', 409 );
			}
		}
		if ( ! isset( $funds[ $check['fund'] ] ) ) {
			return ideal_fail( 'صندوق نامعتبر است.' );
		}
		return array(
			'id'                => $p['id'],
			'type'              => 'payment',
			'number'            => count( $history ) + 1,
			'at'                => gmdate( 'c' ),
			'actor'             => $actor,
			'check_id'          => $id,
			'check_independent' => true,
			'target'            => '',
			'fund'              => $check['fund'],
			'amount'            => $check['amount'],
			'method'            => 'bank',
			'reference'         => $reference,
			'title'             => 'وصول چک مستقل ' . $check['reference'],
			'party'             => $check['party'] ?? '',
		);
	}
	$draft = array(
		'id'     => $p['id'],
		'type'   => 'received' === $check['direction'] ? 'payment' : 'expense',
		'amount' => $check['amount'],
		'fund'   => $check['fund'],
		'title'  => 'وصول / پرداخت چک ' . $check['reference'],
	);
	if ( 'received' === $check['direction'] ) {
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

/**
 * Record an already completed manual payment to a current unit account.
 *
 * This is an expense, not a charge settlement or advance-credit refund.
 * Validation runs within the locked building transaction.
 *
 * @param array $p Operation payload.
 * @param array $building Locked building snapshot.
 * @param array $history Ordered ledger.
 * @param mixed $actor Authenticated actor.
 * @return mixed Ledger entry or WP_Error.
 */
function ideal_unit_payout_entry( $p, $building, $history, $actor ) {
	$unit      = $p['unit'] ?? null;
	$role      = $p['role'] ?? null;
	$tenancy   = $p['tenancy'] ?? null;
	$fund      = $p['fund'] ?? null;
	$amount    = $p['amount'] ?? null;
	$kind      = $p['payout_kind'] ?? null;
	$method    = $p['method'] ?? null;
	$on        = $p['on'] ?? null;
	$party     = $p['party'] ?? null;
	$title     = $p['title'] ?? null;
	$reference = $p['reference'] ?? null;
	$category  = $p['category'] ?? null;
	if ( true !== ( $p['confirmed'] ?? false ) || ! is_string( $unit ) || ! in_array( $unit, array_column( $building['units'], 'id' ), true )
		|| ! in_array( $role, array( 'owner', 'resident' ), true ) || ! is_string( $tenancy ) || ! is_string( $fund )
		|| ! is_int( $amount ) || $amount < 1 || $amount > 1000000000000
		|| ! in_array( $kind, array( 'reimbursement', 'other' ), true ) || ! in_array( $method, array( 'cash', 'bank' ), true )
		|| ! in_array( $category, ideal_finance_categories(), true )
		|| ! is_string( $party ) || strlen( $party ) > 640 || ! is_string( $title ) || strlen( $title ) > 640
		|| ! is_string( $reference ) || strlen( $reference ) > 400 || ! ideal_check_date( $on ) ) {
		return ideal_fail( 'اطلاعات پرداخت مستقل نامعتبر است.' );
	}
	$current = ideal_tenancy_current( $building, $unit, $role );
	$today   = ( new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) ) )->format( 'Y-m-d' );
	if ( ( $current['id'] ?? '' ) !== $tenancy || ( ! $current && ideal_tenancy_managed( $building, $unit, $role ) )
		|| $on > $today || ( $current && $on < $current['start'] ) ) {
		return ideal_fail( 'تاریخ یا دوره حساب تغییر کرده یا معتبر نیست؛ اطلاعات ساختمان را بازخوانی کنید.', 409 );
	}
	$party     = sanitize_text_field( $party );
	$title     = sanitize_text_field( $title );
	$digits    = array_combine( preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ), str_split( '01234567890123456789' ) );
	$reference = strtr( sanitize_text_field( $reference ), $digits );
	if ( '' === $party || '' === $title || '' === $reference || str_starts_with( $reference, 'AQ-' ) || str_starts_with( $reference, 'CHECK-' ) ) {
		return ideal_fail( 'نام دریافت‌کننده، شرح و شناسه یکتای سند دستی لازم است.' );
	}
	foreach ( $history as $event ) {
		if ( $event['id'] === $p['id'] || strtr( (string) ( $event['reference'] ?? '' ), $digits ) === $reference ) {
			return ideal_fail( 'شناسه پرداخت تکراری است.', 409 );
		}
	}
	$funds = ideal_fund_state( $history );
	if ( is_wp_error( $funds ) ) {
		return $funds;
	}
	if ( ! isset( $funds[ $fund ] ) || $funds[ $fund ]['balance'] < $amount ) {
		return ideal_fail( 'موجودی صندوق انتخابی برای پرداخت کافی نیست.', 409 );
	}
	$entry = ideal_entry(
		array(
			'id'       => $p['id'],
			'type'     => 'expense',
			'amount'   => $amount,
			'fund'     => $fund,
			'title'    => $title,
			'category' => $category,
		),
		$building,
		$history,
		$actor
	);
	if ( is_wp_error( $entry ) ) {
		return $entry;
	}
	return $entry + array(
		'payout_kind' => $kind,
		'unit'        => $unit,
		'role'        => $role,
		'tenancy'     => $tenancy,
		'party'       => $party,
		'method'      => $method,
		'reference'   => $reference,
		'on'          => $on,
	);
}
