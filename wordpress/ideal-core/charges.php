<?php
/**
 * Apartano charges module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Normalize the one charge formula saved for a building.
 *
 * @param array $input Input to validate.
 * @return array|WP_Error Charge settings or a validation error.
 */
function ideal_charge_settings( $input ) {
	$method = $input['charge_method'] ?? '';
	$modes  = array(
		'fixed'             => array( 'fixed' ),
		'area'              => array( 'area' ),
		'people'            => array( 'people' ),
		'people_area'       => array( 'people', 'area' ),
		'fixed_people'      => array( 'fixed', 'people' ),
		'fixed_area'        => array( 'fixed', 'area' ),
		'fixed_people_area' => array( 'fixed', 'people', 'area' ),
		'people_times_area' => array( 'product' ),
	);
	if ( ! is_string( $method ) || ! isset( $modes[ $method ] ) ) {
		return ideal_fail( 'روش محاسبه نامعتبر است.' );
	}
	$vacancy = $input['vacancy'] ?? 'include';
	if ( ! in_array( $vacancy, array( 'include', 'exclude' ), true ) ) {
		return ideal_fail( 'سیاست واحد خالی نامعتبر است.' );
	}
	$rates = array();
	foreach ( $modes[ $method ] as $key ) {
		$value = $input['rates'][ $key ] ?? null;
		if ( ! is_int( $value ) || $value < 0 || $value > 1000000000 ) {
			return ideal_fail( 'نرخ شارژ نامعتبر است.' );
		}
		$rates[ $key ] = $value;
	}
	return array(
		'charge_method' => $method,
		'rates'         => $rates,
		'vacancy'       => $vacancy,
	);
}

/**
 * Calculate the charge allocation for eligible units.
 *
 * @param array $building Building snapshot.
 * @param array $input Formula and rates.
 * @return array|WP_Error Quote or validation error.
 */
function ideal_charge_calculate( $building, $input ) {
	$settings = ideal_charge_settings( $input );
	if ( is_wp_error( $settings ) ) {
		return $settings;
	}
	$rates   = $settings['rates'];
	$vacancy = $settings['vacancy'];
	$units   = $building['units'] ?? array();
	if ( ! $units || count( $units ) > 500 ) {
		return ideal_fail( 'حداکثر ۵۰۰ واحد در هر صدور پشتیبانی می‌شود.' );
	}
	$rows         = array();
	$needs_people = isset( $rates['people'] ) || isset( $rates['product'] ) || 'exclude' === $vacancy;
	foreach ( $units as $unit ) {
		$area   = $unit['area'] ?? null;
		$people = $unit['occupants'] ?? null;
		if ( $needs_people && ( ! is_int( $people ) || $people < 0 || $people > 1000 ) ) {
			return ideal_fail( 'تعداد ساکنان همه واحدها را تکمیل کنید.' );
		}
		if ( ( isset( $rates['area'] ) || isset( $rates['product'] ) ) && ( ! is_int( $area ) || $area < 1 || $area > 1000000 ) ) {
			return ideal_fail( 'متراژ واحد نامعتبر است.' );
		}
		if ( 'exclude' === $vacancy && 0 === $people ) {
			$amount = 0;
		} else {
			$amount = ( $rates['fixed'] ?? 0 ) + ( $rates['area'] ?? 0 ) * (int) $area + ( $rates['people'] ?? 0 ) * (int) $people;
			if ( isset( $rates['product'] ) ) {
				$amount = $rates['product'] * $people * $area;
			}
		}
		if ( $amount < 0 || $amount > 1000000000000 ) {
			return ideal_fail( 'مبلغ محاسبه‌شده خارج از محدوده است.' );
		}
		$rows[] = array(
			'unit'       => $unit['id'],
			'calculated' => $amount,
			'amount'     => $amount,
		);
	}
	return array(
		'settings' => $settings,
		'rows'     => $rows,
	);
}

/**
 * Validate edited allocation rows against the server quote.
 *
 * @param array $quote Calculated quote.
 * @param mixed $submitted Submitted allocation rows.
 * @param bool  $allow_zero Whether zero-valued allocation rows are accepted.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_charge_confirm( $quote, $submitted, $allow_zero = false ) {
	if ( ! is_array( $submitted ) || count( $submitted ) !== count( $quote['rows'] ) ) {
		return ideal_fail( 'پیش‌نمایش تغییر کرده است؛ دوباره محاسبه کنید.', 409 );
	}
	$indexed = array();
	foreach ( $submitted as $row ) {
		if ( ! is_array( $row ) || ! is_string( $row['unit'] ?? null ) || isset( $indexed[ $row['unit'] ] ) ) {
			return ideal_fail( 'واحد تکراری یا نامعتبر است.' );
		}
		$indexed[ $row['unit'] ] = $row;
	}
	$rows = array();
	foreach ( $quote['rows'] as $expected ) {
		$row = $indexed[ $expected['unit'] ] ?? array();
		if ( ( $row['calculated'] ?? null ) !== $expected['calculated'] ) {
			return ideal_fail( 'پیش‌نمایش قدیمی است؛ دوباره محاسبه کنید.', 409 );
		}
		$amount = $row['amount'] ?? null;
		if ( ! is_int( $amount ) || $amount < 0 || $amount > 1000000000000 ) {
			return ideal_fail( 'مبلغ نهایی واحد نامعتبر است.' );
		}
		if ( $amount > 0 || $allow_zero ) {
			$rows[] = array(
				'unit'       => $expected['unit'],
				'calculated' => $expected['calculated'],
				'amount'     => $amount,
			);
		}
	}
	if ( ! $rows ) {
		return ideal_fail( 'حداقل یک مبلغ مثبت لازم است.' );
	}
	return $rows;
}
