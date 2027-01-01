<?php
/**
 * Run: php tests/wordpress-rentals.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
/**
 * Encode the fixture value without loading WordPress.
 *
 * @param mixed $value Value passed to the fixture.
 * @param mixed $flags JSON encoding flags.
 * @param mixed $depth JSON encoding depth.
 * @return string|false Result of the fixture operation.
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Serialize deterministic fixture data without loading WordPress.
	return json_encode( $value, $flags, $depth );
}
require_once __DIR__ . '/fixtures/wordpress-rentals/class-rentaltesterror.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $message Message associated with the operation.
 * @param mixed $status  Response status.
 * @return RentalTestError Result of the fixture operation.
 */
function ideal_fail( $message, $status = 400 ) {
	return new RentalTestError( $status );}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $value Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $value ) {
	return $value instanceof RentalTestError;}
/**
 * Provide the text sanitizer used by this isolated contract.
 *
 * @param mixed $value Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function sanitize_text_field( $value ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Standalone sanitizer double runs without WordPress APIs.
	return trim( strip_tags( $value ) );}
require __DIR__ . '/../wordpress/ideal-core/cash.php';
require __DIR__ . '/../wordpress/ideal-core/rentals.php';
require __DIR__ . '/../wordpress/ideal-core/charges.php';
/**
 * Assert a contract condition.
 *
 * @param mixed $condition Condition under test.
 * @param mixed $label     Assertion description.
 * @return void No return value.
 * @throws RuntimeException If the contract assertion fails.
 */
function check( $condition, $label ) {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only assertion/redirect exception; it is never rendered as HTML.
		throw new RuntimeException( $label );
	}}
$building = array(
	'units' => array(
		array(
			'id'   => 'a',
			'area' => 80,
		),
		array(
			'id'   => 'b',
			'area' => 100,
		),
		array(
			'id'   => 'c',
			'area' => 120,
		),
	),
);
$history  = array();
$add      = function ( $p, $manager = true, $roles = array(), $actor = 'manager' ) use ( &$history, $building ) {
	$entry = ideal_rental_entry( $p, $building, $history, $actor, $manager, $roles );
	if ( ! is_wp_error( $entry ) ) {
		$history[] = $entry;
	}
	return $entry;
};
$asset    = array(
	'id'    => 'parking',
	'type'  => 'rental_asset',
	'kind'  => 'parking',
	'unit'  => 'a',
	'title' => 'P1',
);
check( is_wp_error( $add( $asset, false ) ), 'manager-only asset' );
check( ! is_wp_error( $add( $asset ) ), 'asset creation' );
$request = array(
	'id'     => 'r',
	'type'   => 'rental_request',
	'target' => 'parking',
	'unit'   => 'b',
	'role'   => 'resident',
	'start'  => '2026-12-16',
	'end'    => '2027-01-31',
	'amount' => 310000,
);
check( is_wp_error( $add( $request, false, array( 'c' => array( 'resident' ) ), 'user' ) ), 'foreign unit rejected' );
check( ! is_wp_error( $add( $request, false, array( 'b' => array( 'resident' ) ), 'user' ) ), 'own unit request' );
check(
	is_wp_error(
		$add(
			array(
				'id'     => 'x',
				'type'   => 'rental_approve',
				'target' => 'r',
			),
			false
		)
	),
	'resident cannot approve'
);
check(
	! is_wp_error(
		$add(
			array(
				'id'     => 'ok',
				'type'   => 'rental_approve',
				'target' => 'r',
			)
		)
	),
	'manager approves'
);
$request['id']   = 'r2';
$request['unit'] = 'c';
check( ! is_wp_error( $add( $request ) ), 'competing request pending' );
check(
	is_wp_error(
		$add(
			array(
				'id'     => 'bad',
				'type'   => 'rental_approve',
				'target' => 'r2',
			)
		)
	),
	'overlapping approval rejected'
);
$q = ideal_rental_quote( $building, $history, '2026-12', 'resident' );
check( 160000 === $q['rows'][0]['credit'] && 160000 === $q['rows'][1]['debit'], 'prorated balanced adjustment' );
$base = ideal_charge_calculate(
	$building,
	array(
		'charge_method' => 'fixed',
		'rates'         => array( 'fixed' => 100000 ),
	)
);
$rows = ideal_charge_confirm( $base, $base['rows'], true );
$net  = ideal_rental_net( $q, $rows );
check( 0 === $net[0]['amount'] && 60000 === $net[0]['carry'], 'carry credit' );
check( 260000 === $net[1]['amount'], 'renter invoice' );
check( 100000 === $net[2]['amount'], 'unrelated unit unchanged' );
check( array_sum( array_column( $net, 'credit' ) ) === array_sum( array_column( $net, 'debit' ) ), 'paired adjustment' );
$history[] = array(
	'type'   => 'rental_cycle',
	'id'     => 'cycle',
	'role'   => 'resident',
	'period' => '2026-12',
	'rows'   => $net,
);
check( is_wp_error( ideal_rental_quote( $building, $history, '2026-12', 'resident' ) ), 'duplicate period' );
$next = ideal_rental_quote( $building, $history, '2027-01', 'resident' );
check( 60000 === $next['rows'][0]['prior_credit'] && 310000 === $next['rows'][0]['credit'], 'carry and next month' );
$owner = ideal_rental_quote( $building, $history, '2026-12', 'owner' );
check( 0 === $owner['rows'][0]['credit'], 'separate role' );
$view = ideal_rental_view( $history, array( 'c' => array( 'resident' ) ), 'outsider' );
check( count( $view['requests'] ) === 0, 'other unit privacy' );
$view = ideal_rental_view( $history, array( 'b' => array( 'resident' ) ), 'user' );
check( count( $view['requests'] ) === 1, 'requester view' );
$view = ideal_rental_view( $history, array( 'a' => array( 'resident' ) ), 'lessor' );
check( count( $view['requests'] ) === 1 && ! isset( $view['requests'][0]['unit'] ), 'lessor privacy' );
check( 0 === ideal_fund_state( $history )['default']['balance'], 'no cash movement' );
echo "Rental contract tests passed.\n";

check(
	ideal_rental_period_bounds( '2024-02' ) === array(
		'start' => '2024-02-01',
		'end'   => '2024-02-29',
	),
	'legacy leap month retains exact endpoints'
);
check(
	ideal_rental_period_bounds( 'j-1403-12' ) === array(
		'start' => '2025-02-19',
		'end'   => '2025-03-20',
	),
	'Solar Hijri leap Esfand'
);
check(
	ideal_rental_period_bounds( 'j-1404-01' ) === array(
		'start' => '2025-03-21',
		'end'   => '2025-04-20',
	),
	'Farvardin follows leap Esfand'
);
check( null === ideal_rental_period_bounds( '0000-01' ) && null === ideal_rental_period_bounds( 'j-1404-13' ), 'invalid periods' );
$mixed = array(
	array(
		'type'   => 'rental_cycle',
		'period' => 'j-1403-12',
		'role'   => 'resident',
		'rows'   => array(),
	),
);
check( ideal_rental_cycle_closed( $mixed, 'resident', '2025-03-20' ), 'inclusive period close across calendars' );
check( ! ideal_rental_cycle_closed( $mixed, 'resident', '2025-03-21' ), 'next date stays open' );
check( is_wp_error( ideal_rental_quote( $building, $mixed, '2025-03', 'resident' ) ), 'partially overlapping legacy cycle is blocked' );
check( ! is_wp_error( ideal_rental_quote( $building, $mixed, '2025-04', 'resident' ) ), 'later Gregorian month stays open' );
check( ! is_wp_error( ideal_rental_quote( $building, $mixed, '2025-03', 'owner' ) ), 'closed date is scoped to the role' );
check( is_wp_error( ideal_rental_quote( $building, array(), 'j-1404-01', 'resident' ) ), 'new Solar Hijri issuance is not yet enabled' );
echo "Rental period boundary and mixed calendar guard tests passed.\n";

$leap_history = array(
	$asset,
	array_replace(
		$request,
		array(
			'id'         => 'leap-rental',
			'unit'       => 'b',
			'owner_unit' => 'a',
			'asset'      => 'parking',
			'start'      => '2025-03-19',
			'end'        => '2025-03-22',
			'amount'     => 300000,
		)
	),
	array(
		'type'   => 'rental_approve',
		'target' => 'leap-rental',
	),
);
$leap         = ideal_rental_quote( $building, $leap_history, 'j-1403-12', 'resident', true );
check( true === $leap['preview_only'] && '2025-03-20' === $leap['bounds']['end'], 'Jalali preview exposes exact dates and remains read-only' );
check( 20000 === $leap['rows'][0]['credit'] && 20000 === $leap['rows'][1]['debit'], 'two days in leap Esfand use denominator 30' );
$farvardin = ideal_rental_quote( $building, $leap_history, 'j-1404-01', 'resident', true );
check( '2025-03-21' === $farvardin['bounds']['start'] && 19355 === $farvardin['rows'][0]['credit'] && 19355 === $farvardin['rows'][1]['debit'], 'two days in Farvardin use denominator 31 and balanced rounding' );
$prior_gregorian = array(
	array(
		'type'   => 'rental_cycle',
		'period' => '2025-02',
		'role'   => 'resident',
		'rows'   => array(),
	),
);
check( is_wp_error( ideal_rental_quote( $building, $prior_gregorian, 'j-1403-12', 'resident', true ) ), 'Persian preview cannot overlap a closed Gregorian period' );
check( ! is_wp_error( ideal_rental_quote( $building, $prior_gregorian, 'j-1404-01', 'resident', true ) ), 'later Persian month allowed for preview' );
check( ! isset( $next['bounds'], $next['preview_only'] ), 'legacy quote response remains unchanged' );
echo "Read-only Persian rental preview, leap day proration and legacy isolation passed.\n";

$history_transition = array(
	array(
		'type'   => 'rental_cycle',
		'period' => '2025-02',
		'role'   => 'resident',
	),
	array(
		'type'   => 'rental_cycle',
		'period' => '2025-01',
		'role'   => 'resident',
	),
	array(
		'type'   => 'rental_cycle',
		'period' => '2025-07',
		'role'   => 'owner',
	),
);
$handover           = ideal_rental_persian_transition( $history_transition, 'resident' );
check(
	array(
		'period'         => 'j-1403-12',
		'closed_through' => '2025-02-28',
		'start'          => '2025-03-01',
		'end'            => '2025-03-20',
		'covered_days'   => 20,
		'month_days'     => 30,
	) === $handover,
	'only remaining leap Esfand days are proposed; newest close is by date and role'
);
$normal = ideal_rental_persian_transition(
	array(
		array(
			'type'   => 'rental_cycle',
			'period' => '2026-02',
			'role'   => 'resident',
		),
	),
	'resident'
);
check( '2026-03-01' === $normal['start'] && '2026-03-20' === $normal['end'] && 20 === $normal['covered_days'] && 29 === $normal['month_days'], 'ordinary Esfand keeps its 29-day denominator' );
$farvardin_plan = ideal_rental_persian_transition(
	array(
		array(
			'type'   => 'rental_cycle',
			'period' => '2025-03',
			'role'   => 'resident',
		),
	),
	'resident'
);
check( 'j-1404-01' === $farvardin_plan['period'] && '2025-04-01' === $farvardin_plan['start'] && '2025-04-20' === $farvardin_plan['end'], 'new year does not skip or rebill covered days' );
check( null === ideal_rental_persian_transition( array(), 'resident' ), 'new buildings need no transition' );
check( null === ideal_rental_persian_transition( $mixed, 'resident' ), 'existing Persian billing needs no transition' );
check(
	is_wp_error(
		ideal_rental_persian_transition(
			array(
				array(
					'type'   => 'rental_cycle',
					'period' => 'invalid',
					'role'   => 'resident',
				),
			),
			'resident'
		)
	),
	'invalid stored period blocks the transition'
);
check(
	is_wp_error(
		ideal_rental_persian_transition(
			array(
				array(
					'type'   => 'rental_cycle',
					'period' => '9999-12',
					'role'   => 'resident',
				),
			),
			'resident'
		)
	),
	'out-of-range transition is not issued'
);
echo "Rental calendar transition planning tests passed (no issuance).\n";

$transition_history             = array_merge( $leap_history, $prior_gregorian );
$transition_history[1]['start'] = '2025-02-19';
$transition_quote               = ideal_rental_quote( $building, $transition_history, 'j-1403-12', 'resident', true, true );
check( true === $transition_quote['preview_only'] && $handover === $transition_quote['transition'], 'transition quote discloses the clipped and full month lengths' );
check(
	array(
		'start' => '2025-03-01',
		'end'   => '2025-03-20',
	) === $transition_quote['bounds'],
	'transition quote does not cover already billed days'
);
check( 200000 === $transition_quote['rows'][0]['credit'] && 200000 === $transition_quote['rows'][1]['debit'], 'twenty eligible days of thirty form a balanced quote' );
check( is_wp_error( ideal_rental_quote( $building, $transition_history, 'j-1404-01', 'resident', true, true ) ), 'explicit transition must match the next unbilled month' );
check( is_wp_error( ideal_rental_quote( $building, $transition_history, 'j-1403-12', 'resident', false, true ) ), 'transition cannot issue a rental cycle' );
check( is_wp_error( ideal_rental_quote( $building, $transition_history, '2025-03', 'resident', true, true ) ), 'legacy month cannot use Solar Hijri transition' );
check( is_wp_error( ideal_rental_quote( $building, $leap_history, 'j-1403-12', 'resident', true, true ) ), 'no transition is offered without legacy history' );
echo "Read-only rental transition quote tests passed.\n";

$recorded = array(
	'type'   => 'rental_cycle',
	'period' => 'j-1403-12',
	'role'   => 'resident',
	'bounds' => array(
		'start' => '2025-03-01',
		'end'   => '2025-03-20',
	),
);
check( ideal_rental_recorded_bounds( $recorded ) === $recorded['bounds'], 'effective clipped interval is retained exactly' );
check( ideal_rental_cycle_closed( array( $recorded ), 'resident', '2025-03-20' ), 'recorded interval closes through Esfand end' );
check( ! ideal_rental_cycle_closed( array( $recorded ), 'resident', '2025-03-21' ), 'new year remains open' );
foreach ( array(
	null,
	array(
		'start' => '2025-02-18',
		'end'   => '2025-03-20',
	),
	array(
		'start' => '2025-03-01',
		'end'   => '2025-03-19',
	),
	array(
		'start' => '2025-03-21',
		'end'   => '2025-03-20',
	),
	array(
		'start' => '2025-02-30',
		'end'   => '2025-03-20',
	),
) as $bad_bounds ) {
	$invalid = array_replace( $recorded, array( 'bounds' => $bad_bounds ) );
	check( null === ideal_rental_recorded_bounds( $invalid ), 'invalid stored snapshot is not trusted' );
	check( is_wp_error( ideal_rental_persian_transition( array( $invalid ), 'resident' ) ), 'invalid stored snapshot blocks calendar transition' );
}
check(
	array(
		'start' => '2024-02-01',
		'end'   => '2024-02-29',
	) === ideal_rental_recorded_bounds( array( 'period' => '2024-02' ) ),
	'legacy cycles do not require a snapshot'
);
check(
	null === ideal_rental_recorded_bounds(
		array(
			'period' => '2024-02',
			'bounds' => array(
				'start' => '2024-02-02',
				'end'   => '2024-02-29',
			),
		)
	),
	'legacy Gregorian coverage may not be clipped'
);
echo 'Stored rental cycle boundary validation tests passed.
';

$solar_preview = ideal_rental_quote( $building, array(), 'j-1404-01', 'resident', true );
$bound         = array(
	'calendar' => 'persian',
	'bounds'   => array(
		'start' => '2025-03-21',
		'end'   => '2025-04-20',
	),
);
$seed          = array( $solar_preview['period'], $solar_preview['role'], $solar_preview['rows'] );
check( hash( 'sha256', wp_json_encode( array_merge( $seed, array( $bound ) ) ) ) === $solar_preview['token'], 'Solar token includes exact dates even with zero rental offsets' );
$changed                    = $bound;
$changed['bounds']['start'] = '2025-03-22';
check( hash( 'sha256', wp_json_encode( array_merge( $seed, array( $changed ) ) ) ) !== $solar_preview['token'], 'same amounts with changed dates cannot match the preview token' );
$transition_seed = array(
	$transition_quote['period'],
	$transition_quote['role'],
	$transition_quote['rows'],
	array(
		'calendar' => 'persian',
		'bounds'   => $transition_quote['bounds'],
	),
	$transition_quote['transition'],
);
check( hash( 'sha256', wp_json_encode( $transition_seed ) ) === $transition_quote['token'], 'transition commits to effective dates and the proration plan' );
check( hash( 'sha256', wp_json_encode( array( $next['period'], $next['role'], $next['rows'] ) ) ) === $next['token'], 'legacy confirmation token remains stable' );
echo 'Rental preview binds exact Persian dates and preserves legacy tokens.
';
