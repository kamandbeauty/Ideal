<?php
/**
 * Standalone payments regression contract.
 *
 * @package Apartano
 */
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
/**
 * Provide the hook registration used by this isolated contract.
 *
 * @param mixed ...$arguments Additional arguments accepted by the interface.
 * @return void No return value.
 */
function add_action( ...$arguments ) {}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $value Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $value ) {
	return $value instanceof RuntimeException; }
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $message Message associated with the operation.
 * @param mixed $status  Response status.
 * @return RuntimeException Result of the fixture operation.
 */
function ideal_fail( $message, $status = 400 ) {
	return new RuntimeException( $message, $status ); }
/**
 * Construct a test accounting document.
 *
 * @param mixed $p        Proposed accounting document.
 * @param mixed $building Building data.
 * @param mixed $history  Recorded accounting documents.
 * @param mixed $actor    Account performing the operation.
 * @return array Result of the fixture operation.
 */
// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
function ideal_entry( $p, $building, $history, $actor ) {
	return $history ? new RuntimeException( 'already paid' ) : $p;
}
require dirname( __DIR__ ) . '/wordpress/ideal-core/plans.php';
require dirname( __DIR__ ) . '/wordpress/ideal-core/payments.php';
$payment_order              = array(
	'id'      => 'order1',
	'phone'   => '09121234567',
	'purpose' => 'sms',
	'title'   => 'پیامک',
	'amount'  => 1000,
	'transid' => 'T-1',
);
[$building, $entry] = ideal_gateway_apply( $payment_order, array( 'sms_balance' => 500 ), array(), 100 );
if ( 1500 !== $building['sms_balance'] || null !== $entry || count( $building['sms_log'] ) !== 1 ) {
	throw new Exception( 'sms credit' );
}
[$again] = ideal_gateway_apply( $payment_order, $building, array(), 101 );
if ( $again !== $building || ideal_gateway_receipts( $building, '09121111111' ) !== array() ) {
	throw new Exception( 'idempotence or privacy' );
}
$membership = array_replace(
	$payment_order,
	array(
		'id'      => 'order2',
		'purpose' => 'membership',
		'days'    => 30,
		'plan'    => array( 'name' => 'نمونه' ),
	)
);
[$building] = ideal_gateway_apply( $membership, $building, array(), 100 );
if ( 2592100 !== $building['membership_end'] || 1500 !== $building['sms_balance'] ) {
	throw new Exception( 'membership' );
}
$charge             = array_replace(
	$payment_order,
	array(
		'id'      => 'order3',
		'purpose' => 'charge',
		'target'  => 'invoice',
		'iban'    => 'test-iban',
	)
);
[$building, $entry] = ideal_gateway_apply( $charge, $building, array(), 100 );
if ( 'invoice' !== $entry['target'] || 'test-iban' !== $entry['settlement_iban'] ) {
	throw new Exception( 'charge' );
}
$charge['id']       = 'order4';
[$building, $entry] = ideal_gateway_apply( $charge, $building, array( array() ), 100 );
if ( null !== $entry || 'review' !== $building['online_receipts']['order4']['status'] ) {
	throw new Exception( 'reconciliation' );
}
$blocked = ideal_gateway_quote( array( 'app_manager' => $payment_order['phone'] ), array(), $payment_order['phone'], array( 'purpose' => 'membership' ) );
if ( ! is_wp_error( $blocked ) || $blocked->getCode() !== 409 ) {
	throw new Exception( 'membership gateway blocked' );
}
echo "PASS payment allocation, privacy and replay\n";
