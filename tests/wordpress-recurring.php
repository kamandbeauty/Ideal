<?php
/**
 * Recurring monthly cycle contract tests.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
function ideal_fail( $message, $status = 400 ) {
	return new RuntimeException( $message, $status );
}
function is_wp_error( $value ) {
	return $value instanceof RuntimeException;
}
function sanitize_text_field( $value ) {
	return trim( strip_tags( $value ) );
}
function sanitize_textarea_field( $value ) {
	return sanitize_text_field( $value );
}
function wp_generate_uuid4() {
	static $count = 0;
	return 'doc-' . ++$count;
}
function ideal_entry( $draft, $building, $history, $actor ) {
	return $draft + array(
		'actor'  => $actor,
		'number' => count( $history ) + 1,
	);
}
require __DIR__ . '/../wordpress/ideal-core/charges.php';
require __DIR__ . '/../wordpress/ideal-core/cash.php';
require __DIR__ . '/../wordpress/ideal-core/finance.php';
require __DIR__ . '/../wordpress/ideal-core/recurring.php';
function verify( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}
$building = array(
	'units' => array(
		array(
			'id'        => 'u1',
			'area'      => 80,
			'occupants' => 2,
		),
		array(
			'id'        => 'u2',
			'area'      => 100,
			'occupants' => 0,
		),
	),
);
$input    = array(
	'type'          => 'recurring_save',
	'id'            => 'r1',
	'kind'          => 'charge',
	'title'         => 'Monthly',
	'on'            => '2026-12-31',
	'role'          => 'resident',
	'charge_method' => 'fixed',
	'rates'         => array( 'fixed' => 100 ),
	'vacancy'       => 'exclude',
);
$result   = ideal_recurring_prepare( $input, $building, array(), 1, '2026-12-14' );
verify( ! is_wp_error( $result ), 'valid schedule' );
$history = array( $result['entry'] );
$run     = array(
	'type'   => 'recurring_run',
	'id'     => 'run1',
	'target' => 'r1',
);
verify( is_wp_error( ideal_recurring_prepare( $run, $building, $history, 1, '2026-12-30' ) ), 'before due date' );
$result = ideal_recurring_prepare( $run, $building, $history, 1, '2026-12-31' );
verify( count( $result['documents'] ) === 1, 'vacancy excluded' );
verify( $result['documents'][0]['amount'] === 100, 'exact charge' );
verify( $result['entry']['number'] === 3, 'sequential document numbers' );
$history = array_merge( $history, $result['documents'], array( $result['entry'] ) );
verify( is_wp_error( ideal_recurring_prepare( $run, $building, $history, 1, '2026-12-31' ) ), 'same month duplicate' );
$run['id'] = 'run2';
$stale_run = ideal_recurring_prepare( $run + array( 'period' => '2027-01' ), $building, $history, 1, '2027-02-28' );
verify( is_wp_error( $stale_run ) && 409 === $stale_run->getCode(), 'old confirmation rejected after month rollover' );
$result    = ideal_recurring_prepare( $run, $building, $history, 1, '2027-02-28' );
verify( $result['entry']['due'] === '2027-02-28', 'clamp to last day of shorter month' );
$stop      = ideal_recurring_prepare(
	array(
		'type'   => 'recurring_stop',
		'id'     => 'stop1',
		'target' => 'r1',
	),
	$building,
	$history,
	1,
	'2027-02-28'
);
$history[] = $stop['entry'];
verify( is_wp_error( ideal_recurring_prepare( $run, $building, $history, 1, '2027-03-31' ) ), 'stopped rule blocked' );
$expense = array(
	'type'     => 'recurring_save',
	'id'       => 'r2',
	'kind'     => 'expense',
	'title'    => 'Cleaning',
	'on'       => '2026-12-14',
	'amount'   => 50,
	'fund'     => 'default',
	'category' => 'cleaning',
);
$result  = ideal_recurring_prepare( $expense, $building, array(), 1, '2026-12-14' );
verify( $result['documents'] === array(), 'rule does not create expense' );
$run    = array(
	'type'   => 'recurring_run',
	'id'     => 'run3',
	'target' => 'r2',
);
$result = ideal_recurring_prepare( $run, $building, array( $result['entry'] ), 1, '2026-12-14' );
verify( $result['documents'][0]['type'] === 'expense', 'confirmed expense' );
verify( $result['documents'][0]['fund'] === 'default', 'fund retained' );
$expense['fund'] = 'foreign';
verify( is_wp_error( ideal_recurring_prepare( $expense, $building, array(), 1, '2026-12-14' ) ), 'unknown fund blocked' );
$repair = array(
	'type'  => 'recurring_save',
	'id'    => 'r3',
	'kind'  => 'repair',
	'title' => 'Service',
	'on'    => '2026-12-14',
	'unit'  => 'u1',
	'body'  => '<b>Inspect</b>',
);
$result = ideal_recurring_prepare( $repair, $building, array(), 1, '2026-12-14' );
$result = ideal_recurring_prepare(
	array(
		'type'   => 'recurring_run',
		'id'     => 'run4',
		'target' => 'r3',
	),
	$building,
	array( $result['entry'] ),
	1,
	'2026-12-14'
);
verify( $result['documents'][0]['body'] === 'Inspect', 'repair body sanitized' );
$solar_rule = ideal_recurring_prepare(
 array_replace( $repair, array( 'id' => 'solar', 'on' => '2024-04-19', 'calendar' => 'persian' ) ),
 $building,
 array(),
 1,
 '2024-04-19'
);
verify( $solar_rule['entry']['calendar'] === 'persian' && count( $solar_rule['documents'] ) === 0, 'Solar Hijri schedule only saves a rule' );
$solar_history = array( $solar_rule['entry'] );
$solar_run     = array( 'id' => 'solar-run', 'type' => 'recurring_run', 'target' => 'solar', 'period' => 'j-1403-12' );
verify( is_wp_error( ideal_recurring_prepare( $solar_run, $building, $solar_history, 1, '2025-03-19' ) ), 'before leap Esfand due date' );
$confirmed = ideal_recurring_prepare( $solar_run, $building, $solar_history, 1, '2025-03-20' );
verify( $confirmed['documents'][0]['recurring_period'] === 'j-1403-12' && $confirmed['entry']['due'] === '2025-03-20', 'leap Esfand cycle has exact period and due date' );
$solar_history[] = $confirmed['entry'];
verify( is_wp_error( ideal_recurring_prepare( $solar_run, $building, $solar_history, 1, '2025-03-20' ) ), 'same month cannot issue twice' );
verify( is_wp_error( ideal_recurring_prepare( $solar_run, $building, $solar_history, 1, '2025-04-20' ) ), 'stale confirmation rejected after Nowruz' );
unset( $solar_run['period'] );
verify( is_wp_error( ideal_recurring_prepare( $solar_run, $building, $solar_history, 1, '2025-04-20' ) ), 'explicit Solar Hijri period required' );
$solar_run['period'] = 'j-1404-12';
verify( is_wp_error( ideal_recurring_prepare( $solar_run, $building, $solar_history, 1, '2026-03-19' ) ), 'before ordinary Esfand close' );
$ordinary = ideal_recurring_prepare( $solar_run, $building, $solar_history, 1, '2026-03-20' );
verify( $ordinary['entry']['due'] === '2026-03-20', 'short month clamps to its last day' );
echo "Legacy and Persian recurring cycle checks passed.\n";
