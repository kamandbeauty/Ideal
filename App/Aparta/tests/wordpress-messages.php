<?php
/**
 * Run: php tests/wordpress-messages.php.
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
require_once __DIR__ . '/fixtures/wordpress-messages/class-messagetesterror.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $m Fixture error message.
 * @param mixed $s Fixture error status.
 * @return MessageTestError Result of the fixture operation.
 */
function ideal_fail( $m, $s = 400 ) {
	return new MessageTestError( $m, $s );}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $v Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $v ) {
	return $v instanceof MessageTestError;}
/**
 * Provide the textarea sanitizer used by this isolated contract.
 *
 * @param mixed $v Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function sanitize_textarea_field( $v ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Standalone sanitizer double runs without WordPress APIs.
	return trim( strip_tags( $v ) );}
/**
 * Determine the member roles for the fixture building.
 *
 * @param mixed $building Building data.
 * @param mixed $user     Account identifier.
 * @return array Result of the fixture operation.
 */
function ideal_active_roles( $building, $user ) {
	$roles = $building['members'][ $user ] ?? array();
	foreach ( $roles as $unit => $unit_roles ) {
		$roles[ $unit ] = array_values( array_diff( $unit_roles, array_keys( $building['invites'][ $user ][ $unit ] ?? array() ) ) );
		if ( ! $roles[ $unit ] ) {
			unset( $roles[ $unit ] );
		}
	}
	return $roles;
}
require __DIR__ . '/../wordpress/ideal-core/messages.php';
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
$d        = 'app:09120000004';
$building = array(
	'units'   => array(
		array(
			'id'     => 'u',
			'number' => '1',
		),
		array(
			'id'     => 'v',
			'number' => '2',
		),
	),
	'members' => array(
		$a => array( 'u' => array( 'resident' ) ),
		$b => array( 'u' => array( 'owner' ) ),
		$c => array( 'u' => array( 'resident' ) ),
		$d => array( 'v' => array( 'resident' ) ),
	),
	'invites' => array( $d => array( 'v' => array( 'resident' => array( 'expires' => 9999999999 ) ) ) ),
);
$history  = array();
$ta       = ideal_message_key( 'u', 'resident', $a );
$tb       = ideal_message_key( 'u', 'owner', $b );
$tc       = ideal_message_key( 'u', 'resident', $c );
$td       = ideal_message_key( 'v', 'resident', $d );
$append   = function ( $draft, $actor, $manager = false ) use ( &$history, &$building ) {
	$entry = ideal_message_entry( $draft, $building, $history, $actor, $manager );
	if ( ! is_wp_error( $entry ) ) {
		$history[] = $entry;
	}
	return $entry;
};
verify( count( ideal_message_contacts( $building, 'manager', true ) ) === 3, 'active contacts only' );
verify( array_keys( ideal_message_contacts( $building, $a, false ) ) === array( $ta ), 'own thread only' );
$send = array(
	'type'   => 'message_send',
	'id'     => 'm1',
	'target' => $ta,
	'body'   => '<b>سلام</b>',
);
verify( 'سلام' === $append( $send, $a )['body'], 'sanitize body' );
verify( is_wp_error( $append( $send, $b ) ), 'owner cannot send to tenant thread' );
verify( is_wp_error( $append( $send, $c ) ), 'same role other member blocked' );
verify( is_wp_error( $append( $send, 'app:unknown' ) ), 'outsider blocked' );
$x           = $send;
$x['target'] = $td;
verify( is_wp_error( $append( $x, 'manager', true ) ), 'pending invitation excluded' );
$x         = $send;
$x['body'] = ' ';
verify( is_wp_error( $append( $x, $a ) ), 'empty rejected' );
$x['body'] = str_repeat( 'a', 12001 );
verify( is_wp_error( $append( $x, $a ) ), 'oversized rejected' );
$manager = array_column( ideal_message_view( $building, $history, 'manager', true ), null, 'id' );
verify( 1 === $manager[ $ta ]['unread'], 'manager unread' );
$read = array(
	'type'   => 'message_read',
	'id'     => 'read1',
	'target' => $ta,
);
verify( ! is_wp_error( $append( $read, 'manager', true ) ), 'manager reads' );
verify( is_wp_error( $append( $read, 'manager', true ) ), 'no duplicate read marker' );
$send['id']   = 'm2';
$send['body'] = 'پاسخ مدیر';
verify( ! is_wp_error( $append( $send, 'manager', true ) ), 'manager replies' );
$view = ideal_message_view( $building, $history, $a, false );
verify( count( $view ) === 1 && count( $view[0]['messages'] ) === 2 && 1 === $view[0]['unread'], 'member history and unread' );
verify( ! isset( $view[0]['member'], $view[0]['messages'][0]['actor'] ), 'no raw member identifiers in resident response' );
verify( count( ideal_message_view( $building, $history, $b, false )[0]['messages'] ) === 0, 'owner history isolated' );
verify( count( ideal_message_view( $building, $history, $c, false )[0]['messages'] ) === 0, 'co-resident history isolated' );
$read['id'] = 'read2';
verify( ! is_wp_error( $append( $read, $a ) ), 'member read' );
verify( 0 === ideal_message_view( $building, $history, $a, false )[0]['unread'], 'unread cleared' );
unset( $building['members'][ $a ] );
verify( ideal_message_view( $building, $history, $a, false ) === array(), 'revoked member no history' );
verify( is_wp_error( $append( $send, $a ) ), 'revoked cannot send' );
verify( is_wp_error( $append( $send, 'manager', true ) ), 'manager cannot message inactive account' );
$manager = array_column( ideal_message_view( $building, $history, 'manager', true ), null, 'id' );
verify( ! $manager[ $ta ]['active'] && count( $manager[ $ta ]['messages'] ) === 2, 'manager audit preserved' );
$other = array(
	'units'   => array(
		array(
			'id'     => 'v',
			'number' => '2',
		),
	),
	'members' => array( $a => array( 'v' => array( 'resident' ) ) ),
);
verify( is_wp_error( ideal_message_entry( $send, $other, array(), $a, false ) ), 'other building blocked' );
echo "Private message contract tests passed.\n";
