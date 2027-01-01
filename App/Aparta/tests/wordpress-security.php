<?php
/**
 * Run: php tests/wordpress-security.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/fixtures/wordpress-security/class-securitytesterror.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $m Fixture error message.
 * @param mixed $s Fixture error status.
 * @return SecurityTestError Result of the fixture operation.
 */
function ideal_fail( $m, $s = 400 ) {
	return new SecurityTestError( $s );}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $v Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $v ) {
	return $v instanceof SecurityTestError;}
/**
 * Provide a deterministic test-only salt.
 *
 * @param mixed $kind Type of salt.
 * @return string Result of the fixture operation.
 */
function wp_salt( $kind ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
	return 'test-secret';}
/**
 * Execute the callback using the fixture lock.
 *
 * @param mixed $key      Fixture storage key.
 * @param mixed $callback Callback to invoke.
 * @return mixed Result of the fixture operation.
 */
function ideal_otp_lock( $key, $callback ) {
	return $callback();}
/**
 * Retrieve a value from the fixture transient store.
 *
 * @param mixed $key Fixture storage key.
 * @return mixed Result of the fixture operation.
 */
function get_transient( $key ) {
	return $GLOBALS['store'][ $key ] ?? false;}
/**
 * Store a value in the fixture transient store.
 *
 * @param mixed $key   Fixture storage key.
 * @param mixed $value Value passed to the fixture.
 * @param mixed $ttl   Transient lifetime.
 * @return mixed Result of the fixture operation.
 */
function set_transient( $key, $value, $ttl ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
	$GLOBALS['store'][ $key ] = $value;
	return true;}
require __DIR__ . '/../wordpress/ideal-core/security.php';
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
verify(
	ideal_workspace_payload(
		array(
			'type'   => 'poll_vote',
			'choice' => 0,
			'target' => 'p',
		)
	) === true,
	'poll numeric choice'
);
verify(
	ideal_workspace_payload(
		array(
			'type'  => 'charge_issue',
			'rows'  => array(
				array(
					'unit'   => 'u',
					'amount' => 100,
				),
			),
			'rates' => array( 'fixed' => 100 ),
		)
	) === true,
	'charge payload'
);
verify(
	ideal_workspace_payload(
		array(
			'type'   => 'space_save',
			'days'   => array( 1, 2 ),
			'active' => true,
			'fee'    => 0,
		)
	) === true,
	'space settings'
);
verify(
	true === ideal_workspace_payload(
		array(
			'type' => 'reminder_settings',
			'days' => '14',
		)
	),
	'reminder interval string'
);
verify(
	true === ideal_workspace_payload(
		array(
			'type' => 'reminder_settings',
			'days' => 7,
		)
	),
	'reminder interval integer'
);
verify(
	is_wp_error(
		ideal_workspace_payload(
			array(
				'type' => 'reminder_settings',
				'days' => array( 7 ),
			)
		)
	),
	'reminder interval cannot be an array'
);
verify(
	is_wp_error(
		ideal_workspace_payload(
			array(
				'type' => 'space_save',
				'days' => '14',
			)
		)
	),
	'space weekdays must remain an array'
);
verify(
	ideal_workspace_payload(
		array(
			'type'  => 'repair',
			'image' => 'YWJj',
			'body'  => 'sample',
		)
	) === true,
	'image payload'
);
verify( is_wp_error( ideal_workspace_payload( array( 'type' => array( 'repair' ) ) ) ), 'array operation' );
verify(
	is_wp_error(
		ideal_workspace_payload(
			array(
				'type'  => 'repair',
				'title' => array( 'invalid' ),
			)
		)
	),
	'array title'
);
verify(
	is_wp_error(
		ideal_workspace_payload(
			array(
				'type'  => 'membership',
				'grant' => 'true',
			)
		)
	),
	'boolean strict'
);
verify(
	is_wp_error(
		ideal_workspace_payload(
			array(
				'type'   => 'invoice',
				'amount' => array(),
			)
		)
	),
	'array amount'
);
verify(
	is_wp_error(
		ideal_workspace_payload(
			array(
				'type'   => 'invoice',
				'amount' => str_repeat( '1', 101 ),
			)
		)
	),
	'numeric string limit'
);
verify(
	is_wp_error(
		ideal_workspace_payload(
			array(
				'type' => 'units_bulk',
				'rows' => array_fill( 0, 501, array() ),
			)
		)
	),
	'row limit'
);
verify(
	is_wp_error(
		ideal_workspace_payload(
			array(
				'type'  => 'repair',
				'image' => str_repeat( 'A', 2800001 ),
			)
		)
	),
	'image size'
);
verify( is_wp_error( ideal_decode_history( array( '{broken' ) ) ), 'corrupt JSON rejected' );
verify( is_wp_error( ideal_decode_history( array( '{"id":"one"}' ) ) ), 'missing type rejected' );
verify( count( ideal_decode_history( array( '{"id":"one","type":"invoice"}' ) ) ) === 1, 'valid ledger decoded' );
verify( ideal_decode_history( array() ) === array(), 'empty ledger valid' );
for ( $i = 0;$i < 30;$i++ ) {
	verify( ideal_otp_network_limit( 'send', '192.0.2.1' ) === true, 'within hourly limit' );
}
verify( ideal_otp_network_limit( 'send', '192.0.2.1' )->status === 429, 'network limit' );
verify( ideal_otp_network_limit( 'send', '192.0.2.2' ) === true, 'network isolation' );
verify( ideal_otp_network_limit( 'verify', '192.0.2.1' ) === true, 'separate verification budget' );
verify( is_wp_error( ideal_otp_network_limit( 'send', 'invalid' ) ), 'invalid address' );
echo "53 security contract assertions passed.\n";
