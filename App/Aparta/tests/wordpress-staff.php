<?php
/**
 * Run: php tests/wordpress-staff.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/fixtures/wordpress-staff/class-stafftesterror.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $m Fixture error message.
 * @param mixed $s Fixture error status.
 * @return StaffTestError Result of the fixture operation.
 */
function ideal_fail( $m, $s = 400 ) {
	return new StaffTestError( $m, $s );}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $v Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $v ) {
	return $v instanceof StaffTestError;}
/**
 * Normalize the fixture phone number.
 *
 * @param mixed $v Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function ideal_phone( $v ) {
	return is_string( $v ) && preg_match( '/^09[0-9]{9}$/D', $v ) ? $v : '';}
/**
 * Construct a test accounting document.
 *
 * @param mixed $p        Proposed accounting document.
 * @param mixed $building Building data.
 * @param mixed $history  Recorded accounting documents.
 * @param mixed $actor    Account performing the operation.
 * @return array|StaffTestError Result of the fixture operation.
 */
function ideal_entry( $p, $building, $history, $actor ) {
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'done' && $e['target'] === $p['target'] ) {
			return ideal_fail( 'completed', 409 );
		}
	}
	foreach ( $history as $e ) {
		if ( $e['id'] === $p['target'] && 'repair' === $e['type'] ) {
			return $p + array(
				'actor' => $actor,
				'at'    => gmdate( 'c' ),
			);
		}
	}
	return ideal_fail( 'invalid target', 404 );
}
require __DIR__ . '/../wordpress/ideal-core/cash.php';
require __DIR__ . '/../wordpress/ideal-core/spaces.php';
require __DIR__ . '/../wordpress/ideal-core/staff.php';
/**
 * Assert a contract condition.
 *
 * @param mixed $condition Condition under test.
 * @param mixed $label     Assertion description.
 * @return void No return value.
 * @throws RuntimeException If the contract assertion fails.
 */
function verify( $condition, $label ) {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only assertion/redirect exception; it is never rendered as HTML.
		throw new RuntimeException( $label );
	}}
$t       = 'app:09120000001';
$g       = 'app:09120000002';
$a       = 'app:09120000003';
$x       = 'app:09120000004';
$pending = 'app:09120000005';
$b       = array(
	'id'      => 'building',
	'units'   => array(
		array(
			'id'     => 'u',
			'number' => '1',
		),
	),
	'members' => array(
		$t       => array( 'building' => array( 'technician' ) ),
		$g       => array( 'building' => array( 'guard' ) ),
		$a       => array( 'building' => array( 'accountant' ) ),
		$x       => array( 'u' => array( 'resident' ) ),
		$pending => array( 'building' => array( 'technician' ) ),
	),
	'invites' => array( $pending => array( 'building' => array( 'technician' => array( 'hash' => 'pending' ) ) ) ),
);
$today   = ( new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) ) )->format( 'Y-m-d' );
$history = array(
	array(
		'id'        => 'r',
		'type'      => 'repair',
		'unit'      => 'u',
		'title'     => 'تعمیر',
		'body'      => 'شرح کار',
		'actor'     => $x,
		'has_image' => true,
		'at'        => gmdate( 'c' ),
	),
	array(
		'id'       => 's',
		'type'     => 'space_save',
		'space_id' => 's',
		'title'    => 'سالن',
		'active'   => true,
	),
	array(
		'id'     => 'booking',
		'type'   => 'space_book',
		'space'  => 's',
		'title'  => 'سالن',
		'unit'   => 'u',
		'role'   => 'resident',
		'actor'  => $x,
		'on'     => $today,
		'start'  => '10:00',
		'end'    => '12:00',
		'guests' => 2,
		'fee'    => 0,
	),
	array(
		'id'     => 'approved',
		'type'   => 'space_approve',
		'target' => 'booking',
	),
	array(
		'id'        => 'i',
		'type'      => 'invoice',
		'unit'      => 'u',
		'role'      => 'resident',
		'amount'    => 1000,
		'actor'     => $x,
		'reference' => 'private',
		'at'        => gmdate( 'c' ),
	),
	array(
		'id'    => 'msg',
		'type'  => 'message_send',
		'body'  => 'private',
		'actor' => $x,
	),
);
verify( ideal_staff_roles( $b, $t ) === array( 'technician' ), 'technician active' );
verify( ideal_staff_roles( $b, $pending ) === array(), 'pending excluded' );
verify( ideal_staff_roles( $b, $x ) === array(), 'resident not staff' );
verify( count( ideal_staff_directory( $b ) ) === 4, 'directory includes pending' );
verify( array() === ideal_staff_view( $b, $history, $t )['repairs'], 'unassigned repair hidden' );
$assign = array(
	'id'     => 'as',
	'type'   => 'repair_assign',
	'target' => 'r',
	'member' => '09120000001',
);
verify( is_wp_error( ideal_staff_entry( $assign, $b, $history, $t, false ) ), 'staff cannot assign' );
$assignment = ideal_staff_entry( $assign, $b, $history, 1, true );
verify( ! is_wp_error( $assignment ), 'manager assigns' );
$history[] = $assignment;
verify( ideal_staff_can_repair( $b, $history, $t, 'r' ), 'assigned access' );
verify( ! ideal_staff_can_repair( $b, $history, $g, 'r' ), 'guard no repair access' );
$tv = ideal_staff_view( $b, $history, $t );
verify( count( $tv['repairs'] ) === 1 && array() === $tv['finance'] && array() === $tv['bookings'], 'technician scoped view' );
verify( ! isset( $tv['repairs'][0]['actor'] ), 'repair submitter hidden' );
$done = array(
	'id'     => 'd',
	'type'   => 'staff_done',
	'target' => 'r',
);
verify( is_wp_error( ideal_staff_entry( $done, $b, $history, $a, false ) ), 'accountant cannot complete' );
$completion = ideal_staff_entry( $done, $b, $history, $t, false );
verify( 'done' === $completion['type'], 'real repair completion' );
$history[] = $completion;
verify( is_wp_error( ideal_staff_entry( $done, $b, $history, $t, false ) ), 'double completion denied' );
$gv = ideal_staff_view( $b, $history, $g );
verify( count( $gv['bookings'] ) === 1 && ! isset( $gv['bookings'][0]['actor'], $gv['bookings'][0]['fee'] ), 'guard privacy' );
$arrival = array(
	'id'     => 'ar',
	'type'   => 'guard_arrival',
	'target' => 'booking',
);
verify( is_wp_error( ideal_staff_entry( $arrival, $b, $history, $t, false ) ), 'technician cannot register arrival' );
$history[] = ideal_staff_entry( $arrival, $b, $history, $g, false );
verify( ideal_staff_view( $b, $history, $g )['bookings'][0]['arrived'], 'arrival recorded' );
verify( is_wp_error( ideal_staff_entry( $arrival, $b, $history, $g, false ) ), 'double arrival denied' );
$av = ideal_staff_view( $b, $history, $a );
verify( count( $av['finance']['events'] ) === 1 && ! isset( $av['finance']['events'][0]['reference'], $av['finance']['events'][0]['actor'] ), 'financial projection excludes private data' );
unset( $b['members'][ $t ] );
verify( ! ideal_staff_can_repair( $b, $history, $t, 'r' ), 'revocation immediate' );
echo "Staff role contract tests passed.\n";
