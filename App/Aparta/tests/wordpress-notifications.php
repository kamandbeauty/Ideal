<?php
/**
 * Run: php tests/wordpress-notifications.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/fixtures/wordpress-notifications/class-noticetesterror.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $m Fixture error message.
 * @param mixed $s Fixture error status.
 * @return NoticeTestError Result of the fixture operation.
 */
function ideal_fail( $m, $s = 400 ) {
	return new NoticeTestError( $m, $s );}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $v Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $v ) {
	return $v instanceof NoticeTestError;}
/**
 * Determine the member roles for the fixture building.
 *
 * @param mixed $b Building data.
 * @param mixed $a Account performing the operation.
 * @return array Result of the fixture operation.
 */
function ideal_active_roles( $b, $a ) {
	return $b['members'][ $a ] ?? array();}
require __DIR__ . '/../wordpress/ideal-core/notifications.php';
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
$a        = 'app:09120000001';
$b        = 'app:09120000002';
$c        = 'app:09120000003';
$building = array(
	'members' => array(
		$a => array( 'u' => array( 'resident' ) ),
		$b => array( 'u' => array( 'owner' ) ),
		$c => array( 'v' => array( 'resident' ) ),
	),
);
$history  = array(
	array(
		'id'     => 'i',
		'type'   => 'invoice',
		'unit'   => 'u',
		'role'   => 'resident',
		'title'  => 'شارژ',
		'amount' => 500,
		'at'     => '2026-12-01T10:00:00Z',
	),
	array(
		'id'     => 'p',
		'type'   => 'payment',
		'target' => 'i',
		'amount' => 100,
		'at'     => '2026-12-02T10:00:00Z',
	),
	array(
		'id'    => 'a',
		'type'  => 'announcement',
		'title' => 'اطلاعیه',
		'at'    => '2026-12-03T10:00:00Z',
	),
);
$append   = function ( $draft, $actor, $manager = false ) use ( &$history, $building ) {
	$entry = ideal_notice_entry( $draft, $building, $history, $actor, $manager );
	if ( ! is_wp_error( $entry ) ) {
		$history[] = $entry;
	}
	return $entry;
};
verify( count( ideal_notice_view( $building, $history, $a, false ) ) === 3, 'resident invoice/payment/announcement' );
verify( count( ideal_notice_view( $building, $history, $b, false ) ) === 1, 'owner privacy' );
verify( count( ideal_notice_view( $building, $history, $c, false ) ) === 1, 'unit isolation' );
$read = array(
	'id'     => 'read',
	'type'   => 'notice_read',
	'target' => 'i',
);
verify( is_wp_error( $append( $read, $b ) ), 'cannot mark other notice' );
verify( ! is_wp_error( $append( $read, $a ) ), 'read own' );
verify( is_wp_error( $append( $read, $a ) ), 'duplicate read rejected' );
verify( array_column( ideal_notice_view( $building, $history, $a, false ), null, 'id' )['i']['read'], 'read state persisted' );
verify( ! ideal_notice_sms_consent( $history, $a ), 'consent off by default' );
verify(
	! is_wp_error(
		$append(
			array(
				'id'   => 'pref',
				'type' => 'notice_preference',
				'sms'  => true,
			),
			$a
		)
	),
	'opt in'
);
verify(
	! is_wp_error(
		$append(
			array(
				'id'   => 'pref2',
				'type' => 'notice_preference',
				'sms'  => true,
			),
			$b
		)
	),
	'owner opt in'
);
$draft = array(
	'id'     => 'r',
	'type'   => 'debt_reminder',
	'target' => 'i',
	'sms'    => true,
);
verify( is_wp_error( $append( $draft, $a ) ), 'member cannot issue reminder' );
$r = $append( $draft, 1, true );
verify( 400 === $r['amount'], 'remaining amount calculated server side' );
verify( array( '09120000001' ) === $r['sms_outbox']['recipients'], 'only consenting matching role' );
verify( is_wp_error( $append( $draft, 1, true ) ), 'daily duplicate rejected' );
verify( 1 === ideal_notice_outbox( $history )[0]['count'], 'outbox count' );
verify( ! isset( ideal_notice_outbox( $history )[0]['recipients'] ), 'phone omitted from display' );
verify( isset( array_column( ideal_notice_view( $building, $history, $a, false ), null, 'id' )['r'] ), 'recipient sees reminder' );
verify( ! isset( array_column( ideal_notice_view( $building, $history, $b, false ), null, 'id' )['r'] ), 'owner excluded' );
echo "Notification contract tests passed.\n";
