<?php
/**
 * Apartano meters module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reconstruct meter readings and billing status.
 *
 * @param array $history Building ledger events in sequence.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_meter_state( $history ) {
	$meters   = array();
	$readings = array();
	$billed   = array();
	foreach ( $history as $e ) {
		$type = $e['type'] ?? '';
		if ( 'meter_create' === $type ) {
			$meters[ $e['id'] ] = $e + array(
				'current' => $e['reading'],
				'date'    => $e['on'],
			);
		}
		if ( in_array( $type, array( 'meter_read', 'meter_replace' ), true ) && isset( $meters[ $e['target'] ] ) ) {
			$meters[ $e['target'] ]['current'] = $e['reading'];
			$meters[ $e['target'] ]['date']    = $e['on'];
			if ( 'meter_read' === $type ) {
				$readings[ $e['id'] ] = $e;
			}
		}
		if ( 'meter_bill' === $type ) {
			$billed[ $e['target'] ] = true;
		}
	}
	return array(
		'meters'   => $meters,
		'readings' => $readings,
		'billed'   => $billed,
	);
}

/**
 * Validate meter creation, reading or replacement.
 *
 * @param array $p Validated operation payload.
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_meter_entry( $p, $building, $history, $actor ) {
	$type  = $p['type'] ?? '';
	$state = ideal_meter_state( $history );
	$base  = array(
		'id'     => $p['id'],
		'type'   => $type,
		'number' => count( $history ) + 1,
		'at'     => gmdate( 'c' ),
		'actor'  => $actor,
	);
	$value = $p['reading'] ?? null;
	$date  = $p['on'] ?? null;
	if ( ! is_int( $value ) || $value < 0 || $value > 1000000000 || ! ideal_check_date( $date ) ) {
		return ideal_fail( 'عدد کنتور یا تاریخ نامعتبر است.' );
	}
	if ( 'meter_create' === $type ) {
		$title = sanitize_text_field( $p['title'] ?? '' );
		$kind  = $p['kind'] ?? '';
		$scope = $p['scope'] ?? '';
		$unit  = $p['unit'] ?? '';
		if ( '' === $title || ! in_array( $kind, array( 'water', 'gas', 'electricity' ), true ) || ! in_array( $scope, array( 'shared', 'unit' ), true ) ) {
			return ideal_fail( 'مشخصات کنتور نامعتبر است.' );
		}
		if ( 'unit' === $scope && ! in_array( $unit, array_column( $building['units'] ?? array(), 'id' ), true ) ) {
			return ideal_fail( 'واحد نامعتبر است.' );
		}
		if ( count( $state['meters'] ) >= 500 ) {
			return ideal_fail( 'سقف تعداد کنتورها تکمیل شده است.' );
		}
		foreach ( $state['meters'] as $m ) {
			if ( $m['title'] === $title ) {
				return ideal_fail( 'نام کنتور تکراری است.', 409 );
			}
		}
		return $base + array(
			'title'   => $title,
			'kind'    => $kind,
			'scope'   => $scope,
			'unit'    => 'unit' === $scope ? $unit : '',
			'reading' => $value,
			'on'      => $date,
		);
	}
	$target = $p['target'] ?? '';
	$meter  = $state['meters'][ $target ] ?? null;
	if ( ! $meter || ! in_array( $type, array( 'meter_read', 'meter_replace' ), true ) ) {
		return ideal_fail( 'کنتور پیدا نشد.', 404 );
	}
	if ( $date <= $meter['date'] ) {
		return ideal_fail( 'تاریخ باید بعد از آخرین ثبت کنتور باشد.', 409 );
	}
	if ( 'meter_read' === $type && $value < $meter['current'] ) {
		return ideal_fail( 'عدد جدید کمتر از قبلی است؛ در صورت تعویض کنتور، عملیات تعویض را انتخاب کنید.', 409 );
	}
	$entry = $base + array(
		'target'      => $target,
		'reading'     => $value,
		'on'          => $date,
		'previous'    => $meter['current'],
		'previous_on' => $meter['date'],
	);
	if ( 'meter_read' === $type ) {
		$entry['consumption'] = $value - $meter['current'];
	} else {
		$reason = sanitize_text_field( $p['title'] ?? '' );
		if ( '' === $reason ) {
			return ideal_fail( 'علت تعویض کنتور لازم است.' );
		}
		$entry['title'] = $reason;
	}
	return $entry;
}

/**
 * Calculate and validate the meter billing allocation.
 *
 * @param array $p Validated operation payload.
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_meter_bill( $p, $building, $history, $actor ) {
	$state   = ideal_meter_state( $history );
	$target  = $p['target'] ?? '';
	$reading = $state['readings'][ $target ] ?? null;
	if ( ! $reading || isset( $state['billed'][ $target ] ) ) {
		return ideal_fail( 'قرائت قابل صدور قبض نیست یا قبلاً صادر شده است.', 409 );
	}
	$meter = $state['meters'][ $reading['target'] ] ?? null;
	if ( ! $meter ) {
		return ideal_fail( 'کنتور پیدا نشد.', 404 );
	}
	$role   = $p['role'] ?? '';
	$method = $p['billing_mode'] ?? '';
	$amount = $p['amount'] ?? null;
	if ( ! in_array( $role, array( 'owner', 'resident' ), true ) || ! in_array( $method, array( 'actual', 'rate' ), true ) || ! is_int( $amount ) || $amount < 1 || $amount > 1000000000000 ) {
		return ideal_fail( 'مبلغ یا روش صدور نامعتبر است.' );
	}
	$total = 'rate' === $method ? $reading['consumption'] * $amount : $amount;
	if ( ! is_int( $total ) || $total < 1 || $total > 1000000000000 ) {
		return ideal_fail( 'مبلغ قبض خارج از محدوده است.' );
	}
	$units = $building['units'] ?? array();
	if ( 'unit' === $meter['scope'] ) {
		$units = array_values(
			array_filter(
				$units,
				static function ( $u ) use ( $meter ) {
					return $u['id'] === $meter['unit'];
				}
			)
		);
	}
	if ( ! $units || count( $units ) > 500 ) {
		return ideal_fail( 'واحدهای قابل صدور قبض نامعتبرند.' );
	}
	usort(
		$units,
		static function ( $a, $b ) {
			return strcmp( $a['id'], $b['id'] );
		}
	);
	$base      = intdiv( $total, count( $units ) );
	$remainder = $total % count( $units );
	$rows      = array();
	foreach ( $units as $i => $unit ) {
		$rows[] = array(
			'unit'   => $unit['id'],
			'amount' => $base + ( $i < $remainder ? 1 : 0 ),
		);
	}
	return array(
		'id'           => $p['id'],
		'type'         => 'meter_bill',
		'target'       => $target,
		'meter'        => $meter['id'],
		'title'        => $meter['title'],
		'kind'         => $meter['kind'],
		'scope'        => $meter['scope'],
		'role'         => $role,
		'consumption'  => $reading['consumption'],
		'previous_on'  => $reading['previous_on'],
		'on'           => $reading['on'],
		'billing_mode' => $method,
		'input_amount' => $amount,
		'amount'       => $total,
		'rows'         => $rows,
		'actor'        => $actor,
		'at'           => gmdate( 'c' ),
	);
}
