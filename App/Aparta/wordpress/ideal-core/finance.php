<?php
/**
 * Apartano finance module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return supported budget categories.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_finance_categories() {
	return array( 'utilities', 'maintenance', 'cleaning', 'staff', 'insurance', 'supplies', 'other' );
}

/**
 * Validate a budget revision or settled purchase or sale.
 *
 * @param array $p Validated operation payload.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_finance_entry( $p, $history, $actor ) {
	$type     = $p['type'] ?? '';
	$base     = array(
		'id'     => $p['id'],
		'type'   => $type,
		'number' => count( $history ) + 1,
		'actor'  => $actor,
		'at'     => gmdate( 'c' ),
	);
	$category = $p['category'] ?? 'other';
	if ( ! in_array( $category, ideal_finance_categories(), true ) ) {
		return ideal_fail( 'دسته مالی نامعتبر است.' );
	}
	if ( 'budget_save' === $type ) {
		$period = $p['period'] ?? '';
		$amount = $p['amount'] ?? null;
		// Calendar-qualified month keys keep new budgets separate from historical Gregorian revisions.
		$valid_period = is_string( $period ) && (
			preg_match( '/^j-(?:13[0-9]{2}|14[0-9]{2}|15[0-6][0-9]|157[0-8])-(0[1-9]|1[0-2])$/D', $period )
			|| ( preg_match( '/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $period ) && ideal_check_date( $period . '-01' ) )
		);
		if ( ! $valid_period || ! is_int( $amount ) || $amount < 0 || $amount > 1000000000000 ) {
			return ideal_fail( 'ماه یا مبلغ بودجه نامعتبر است.' );
		}
		return $base + array(
			'period'   => $period,
			'category' => $category,
			'amount'   => $amount,
		);
	}
	if ( ! in_array( $type, array( 'purchase_doc', 'sale_doc' ), true ) ) {
		return ideal_fail( 'نوع سند نامعتبر است.' );
	}
	$title     = sanitize_text_field( $p['title'] ?? '' );
	$party     = sanitize_text_field( $p['party'] ?? '' );
	$reference = sanitize_text_field( $p['reference'] ?? '' );
	$on        = $p['on'] ?? '';
	$fund      = $p['fund'] ?? null;
	$funds     = ideal_fund_state( $history );
	if ( is_wp_error( $funds ) ) {
		return $funds;
	}
	if ( '' === $title || '' === $party || '' === $reference || ! ideal_check_date( $on ) || ! is_string( $fund ) || ! isset( $funds[ $fund ] ) ) {
		return ideal_fail( 'عنوان، طرف حساب، شماره سند، تاریخ و صندوق معتبر لازم است.' );
	}
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === $type && ( $e['reference'] ?? '' ) === $reference ) {
			return ideal_fail( 'شماره سند تکراری است.', 409 );
		}
	}
	$lines = $p['lines'] ?? null;
	if ( ! is_array( $lines ) || ! $lines || count( $lines ) > 100 ) {
		return ideal_fail( 'حداقل یک و حداکثر ۱۰۰ قلم لازم است.' );
	}
	$items = array();
	$total = 0;
	foreach ( $lines as $line ) {
		if ( ! is_array( $line ) ) {
			return ideal_fail( 'قلم نامعتبر است.' );
		}
		$name  = sanitize_text_field( $line['title'] ?? '' );
		$qty   = $line['qty'] ?? null;
		$price = $line['price'] ?? null;
		if ( '' === $name || ! is_int( $qty ) || $qty < 1 || $qty > 1000000 || ! is_int( $price ) || $price < 1 || $price > 1000000000000 ) {
			return ideal_fail( 'عنوان، تعداد یا قیمت قلم نامعتبر است.' );
		}
		$subtotal = $qty * $price;
		if ( $subtotal > 1000000000000 - $total ) {
			return ideal_fail( 'جمع سند خارج از محدوده است.' );
		}
		$total  += $subtotal;
		$items[] = array(
			'title'  => $name,
			'qty'    => $qty,
			'price'  => $price,
			'amount' => $subtotal,
		);
	}
	return $base + array(
		'title'     => $title,
		'party'     => $party,
		'reference' => $reference,
		'on'        => $on,
		'fund'      => $fund,
		'category'  => $category,
		'amount'    => $total,
		'lines'     => $items,
	);
}

/**
 * Aggregate legacy Gregorian budget and cash-flow totals.
 *
 * @param array  $history Building ledger events in sequence.
 * @param string $period Accounting period.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_finance_report( $history, $period ) {
	$budget   = array();
	$expenses = array();
	$income   = 0;
	foreach ( $history as $e ) {
		$type = $e['type'] ?? '';
		if ( 'budget_save' === $type ) {
			if ( str_starts_with( $e['period'], $period ) ) {
				$budget[ $e['period'] ][ $e['category'] ] = $e['amount'];
			}
			continue;
		}
		$date = $e['on'] ?? substr( $e['at'] ?? '', 0, 10 );
		if ( ! str_starts_with( $date, $period ) ) {
			continue;
		}
		if ( in_array( $type, array( 'expense', 'purchase_doc' ), true ) ) {
			$category              = $e['category'] ?? 'other';
			$expenses[ $category ] = ( $expenses[ $category ] ?? 0 ) + $e['amount'];
		}
		if ( in_array( $type, array( 'payment', 'sale_doc', 'advance_deposit' ), true ) ) {
			$income += $e['amount'];
		}
		if ( 'financial_reverse' === $type && isset( $e['cash_delta'] ) ) {
			if ( $e['cash_delta'] < 0 ) {
				$income += $e['cash_delta'];
			} else {
				$category              = $e['category'] ?? 'other';
				$expenses[ $category ] = ( $expenses[ $category ] ?? 0 ) - $e['cash_delta'];}
		}
	}
	$rows = array();
	foreach ( ideal_finance_categories() as $c ) {
		$planned = 0;
		foreach ( $budget as $month ) {
			$planned += $month[ $c ] ?? 0;
		}
		$actual = $expenses[ $c ] ?? 0;
		$rows[] = array(
			'category'  => $c,
			'budget'    => $planned,
			'actual'    => $actual,
			'remaining' => $planned - $actual,
		);
	}
	$out = array_sum( array_column( $rows, 'actual' ) );
	return array(
		'rows'    => $rows,
		'income'  => $income,
		'expense' => $out,
		'net'     => $income - $out,
	);
}
