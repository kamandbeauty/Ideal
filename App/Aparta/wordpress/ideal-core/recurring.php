<?php
/**
 * Manager-confirmed recurring billing and service schedules.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/persian-calendar.php';

/**
 * Reconstruct recurring rules and completed cycles.
 *
 * @param array $history Building ledger.
 * @return array
 */
function ideal_recurring_state( $history ) {
	$rules  = array();
	$cycles = array();
	foreach ( $history as $e ) {
		if ( 'recurring_save' === $e['type'] ) {
			$rules[ $e['id'] ] = $e + array( 'active' => true );
		} elseif ( 'recurring_stop' === $e['type'] && isset( $rules[ $e['target'] ] ) ) {
			$rules[ $e['target'] ]['active'] = false;
		} elseif ( 'recurring_run' === $e['type'] ) {
			$cycles[ $e['target'] ][ $e['period'] ] = true;
		}
	}
	return array(
		'rules'  => $rules,
		'cycles' => $cycles,
	);
}

/**
 * Prepare an authorized rule or an atomic set of due documents.
 *
 * @param array       $p Operation payload.
 * @param array       $building Locked building snapshot.
 * @param array       $history Building ledger.
 * @param mixed       $actor Authenticated manager.
 * @param string|null $today Optional canonical date for testing.
 * @return array|WP_Error
 */
function ideal_recurring_prepare( $p, $building, $history, $actor, $today = null ) {
	$today = $today ?? ( new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) ) )->format( 'Y-m-d' );
	$state = ideal_recurring_state( $history );
	$type  = $p['type'];
	$base  = array(
		'id'     => $p['id'],
		'type'   => $type,
		'actor'  => $actor,
		'at'     => gmdate( 'c' ),
		'number' => count( $history ) + 1,
	);
	if ( 'recurring_save' === $type ) {
		$title    = sanitize_text_field( $p['title'] ?? '' );
		$kind     = $p['kind'] ?? '';
		$start    = $p['on'] ?? '';
		$calendar = $p['calendar'] ?? 'gregorian';
		if ( ! in_array( $calendar, array( 'gregorian', 'persian' ), true ) || ( 'persian' === $calendar && null === ideal_persian_date_parts( $start ) ) ) {
			return ideal_fail( 'تقویم یا تاریخ شروع معتبر نیست.' );
		}
		if ( '' === $title || strlen( $title ) > 400 || ! ideal_check_date( $start ) || $start < $today || count( $state['rules'] ) >= 100 ) {
			return ideal_fail( 'عنوان و تاریخ شروع معتبر لازم است؛ حداکثر ۱۰۰ برنامه.' );
		}
		$rule = $base + array(
			'title' => $title,
			'kind'  => $kind,
			'on'    => $start,
		);
		if ( 'persian' === $calendar ) {
			$rule['calendar'] = $calendar;
		}
		if ( 'charge' === $kind ) {
			$role = $p['role'] ?? '';
			if ( ! in_array( $role, array( 'owner', 'resident' ), true ) ) {
				return ideal_fail( 'حساب شارژ نامعتبر است.' );
			}
			$quote = ideal_charge_calculate( $building, $p );
			if ( is_wp_error( $quote ) ) {
				return $quote;
			}
			$rule += $quote['settings'] + array( 'role' => $role );
		} elseif ( 'expense' === $kind ) {
			$funds = ideal_fund_state( $history );
			if ( is_wp_error( $funds ) ) {
				return $funds;
			}
			$amount   = $p['amount'] ?? null;
			$fund     = $p['fund'] ?? '';
			$category = $p['category'] ?? '';
			if ( ! is_int( $amount ) || $amount < 1 || $amount > 1000000000000 || ! isset( $funds[ $fund ] ) || ! in_array( $category, ideal_finance_categories(), true ) ) {
				return ideal_fail( 'مبلغ، صندوق یا دسته هزینه نامعتبر است.' );
			}
			$rule += array(
				'amount'   => $amount,
				'fund'     => $fund,
				'category' => $category,
			);
		} elseif ( 'repair' === $kind ) {
			$unit = $p['unit'] ?? '';
			if ( ! in_array( $unit, array_column( $building['units'], 'id' ), true ) ) {
				return ideal_fail( 'واحد مرتبط با سرویس را انتخاب کنید.' );
			}
			$rule += array(
				'unit' => $unit,
				'body' => sanitize_textarea_field( $p['body'] ?? '' ),
			);
		} else {
			return ideal_fail( 'نوع برنامه نامعتبر است.' );
		}
		return array(
			'entry'     => $rule,
			'documents' => array(),
		);
	}
	$target = $p['target'] ?? '';
	$rule   = $state['rules'][ $target ] ?? null;
	if ( ! $rule || ! $rule['active'] ) {
		return ideal_fail( 'برنامه فعال یافت نشد.', 404 );
	}
	if ( 'recurring_stop' === $type ) {
		return array(
			'entry'     => $base + array( 'target' => $target ),
			'documents' => array(),
		);
	}
	$persian = 'persian' === ( $rule['calendar'] ?? '' );
	if ( $persian ) {
		$cycle = ideal_persian_recurring_cycle( $rule['on'], $today );
		if ( null === $cycle ) {
			return ideal_fail( 'تاریخ برنامه خارج از بازه تقویم شمسی است.', 409 );
		}
		$period = $cycle['period'];
		$due    = $cycle['due'];
	} else {
		$period = substr( $today, 0, 7 );
		$month  = new DateTimeImmutable( $period . '-01', new DateTimeZone( 'UTC' ) );
		$due    = $period . '-' . sprintf( '%02d', min( (int) substr( $rule['on'], 8, 2 ), (int) $month->format( 't' ) ) );
	}
	if ( ( $persian || isset( $p['period'] ) ) && ( $p['period'] ?? null ) !== $period ) {
		return ideal_fail( 'دوره عوض شده است. برنامه را دوباره باز کنید و دورهٔ جاری را تأیید کنید.', 409 );
	}
	if ( 'recurring_run' !== $type || $today < $rule['on'] || $today < $due || isset( $state['cycles'][ $target ][ $period ] ) ) {
		return ideal_fail( 'این دوره هنوز سررسید نشده یا قبلاً ثبت شده است.', 409 );
	}
	$drafts = array();
	if ( 'charge' === $rule['kind'] ) {
		$quote = ideal_charge_calculate( $building, $rule );
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}
		foreach ( $quote['rows'] as $row ) {
			if ( $row['amount'] > 0 ) {
				$drafts[] = array(
					'type'   => 'invoice',
					'unit'   => $row['unit'],
					'role'   => $rule['role'],
					'amount' => $row['amount'],
				);
			}
		}
	} elseif ( 'expense' === $rule['kind'] ) {
		$drafts[] = array(
			'type'     => 'expense',
			'amount'   => $rule['amount'],
			'fund'     => $rule['fund'],
			'category' => $rule['category'],
		);
	} else {
		$drafts[] = array(
			'type' => 'repair',
			'unit' => $rule['unit'],
			'body' => $rule['body'],
		);
	}
	if ( ! $drafts ) {
		return ideal_fail( 'هیچ مبلغ مثبت قابل صدور نیست.' );
	}
	$documents = array();
	foreach ( $drafts as $draft ) {
		$draft += array(
			'id'    => wp_generate_uuid4(),
			'title' => $rule['title'],
		);
		$entry  = ideal_entry( $draft, $building, $history, $actor );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$entry['recurring_id']     = $target;
		$entry['recurring_period'] = $period;
		$entry['recurring_due']    = $due;
		$documents[]               = $entry;
		$history[]                 = $entry;
	}
	$base['number'] = count( $history ) + 1;
	return array(
		'entry'     => $base + array(
			'target'    => $target,
			'period'    => $period,
			'due'       => $due,
			'documents' => array_column( $documents, 'id' ),
		),
		'documents' => $documents,
	);
}
