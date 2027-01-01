<?php
/**
 * Recurring monthly cycle contract tests.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/fixtures/shared/class-wp-error.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $message Message associated with the operation.
 * @param mixed $status  Response status.
 * @return WP_Error Result of the fixture operation.
 */
function ideal_fail( $message, $status = 400 ) {
	return new WP_Error( 'ideal_error', $message, array( 'status' => $status ) );
}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $value Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}
/**
 * Provide the text sanitizer used by this isolated contract.
 *
 * @param mixed $value Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function sanitize_text_field( $value ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Standalone sanitizer double runs without WordPress APIs.
	return trim( strip_tags( $value ) );
}
/**
 * Provide the textarea sanitizer used by this isolated contract.
 *
 * @param mixed $value Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function sanitize_textarea_field( $value ) {
	return sanitize_text_field( $value );
}
/**
 * Generate a deterministic fixture identifier.
 *
 * @return string Result of the fixture operation.
 */
function wp_generate_uuid4() {
	static $count = 0;
	return 'doc-' . ( ++$count );
}
/**
 * Construct a test accounting document.
 *
 * @param mixed $draft    Proposed accounting document.
 * @param mixed $building Building data.
 * @param mixed $history  Recorded accounting documents.
 * @param mixed $actor    Account performing the operation.
 * @return array Result of the fixture operation.
 */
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
/**
 * Assert a contract condition.
 *
 * @param mixed $condition Condition under test.
 * @param mixed $message   Message associated with the operation.
 * @return void No return value.
 * @throws RuntimeException If the contract assertion fails.
 */
function verify( $condition, $message ) {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only assertion/redirect exception; it is never rendered as HTML.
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
verify( 100 === $result['documents'][0]['amount'], 'exact charge' );
verify( 3 === $result['entry']['number'], 'sequential document numbers' );
$history = array_merge( $history, $result['documents'], array( $result['entry'] ) );
verify( is_wp_error( ideal_recurring_prepare( $run, $building, $history, 1, '2026-12-31' ) ), 'same month duplicate' );
$run['id'] = 'run2';
$stale_run = ideal_recurring_prepare( $run + array( 'period' => '2027-01' ), $building, $history, 1, '2027-02-28' );
verify( $stale_run instanceof WP_Error && 'ideal_error' === $stale_run->get_error_code() && '' !== $stale_run->get_error_message() && 409 === $stale_run->get_error_data()['status'], 'old confirmation rejected after month rollover' );
$result = ideal_recurring_prepare( $run, $building, $history, 1, '2027-02-28' );
verify( '2027-02-28' === $result['entry']['due'], 'clamp to last day of shorter month' );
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
verify( array() === $result['documents'], 'rule does not create expense' );
$run    = array(
	'type'   => 'recurring_run',
	'id'     => 'run3',
	'target' => 'r2',
);
$result = ideal_recurring_prepare( $run, $building, array( $result['entry'] ), 1, '2026-12-14' );
verify( 'expense' === $result['documents'][0]['type'], 'confirmed expense' );
verify( 'default' === $result['documents'][0]['fund'], 'fund retained' );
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
verify( 'Inspect' === $result['documents'][0]['body'], 'repair body sanitized' );
echo "13 recurring cycle checks passed.\n";
