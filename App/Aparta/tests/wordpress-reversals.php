<?php
/**
 * Run: php tests/wordpress-reversals.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/fixtures/wordpress-reversals/class-reversalerror.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $m Fixture error message.
 * @param mixed $s Fixture error status.
 * @return ReversalError Result of the fixture operation.
 */
function ideal_fail( $m, $s = 400 ) {
	return new ReversalError( $m, $s );}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $v Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $v ) {
	return $v instanceof ReversalError;}
/**
 * Provide the text sanitizer used by this isolated contract.
 *
 * @param mixed $v Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function sanitize_text_field( $v ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Standalone sanitizer double runs without WordPress APIs.
	return trim( strip_tags( (string) $v ) );}
require __DIR__ . '/../wordpress/ideal-core/cash.php';
require __DIR__ . '/../wordpress/ideal-core/adjustments.php';
require __DIR__ . '/../wordpress/ideal-core/reversals.php';
require __DIR__ . '/../wordpress/ideal-core/finance.php';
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
$b       = array( 'units' => array( array( 'id' => 'a' ) ) );
$i       = array(
	'id'     => 'i',
	'type'   => 'invoice',
	'unit'   => 'a',
	'role'   => 'resident',
	'amount' => 1000,
);
$at      = gmdate( 'c' );
$h       = array(
	$i,
	array(
		'id'     => 'p',
		'type'   => 'payment',
		'target' => 'i',
		'amount' => 500,
		'at'     => $at,
	),
	array(
		'id'       => 'ex',
		'type'     => 'expense',
		'amount'   => 100,
		'category' => 'maintenance',
		'at'       => $at,
	),
	array(
		'id'     => 'ad',
		'type'   => 'advance_deposit',
		'unit'   => 'a',
		'role'   => 'resident',
		'amount' => 200,
		'at'     => $at,
	),
	array(
		'id'     => 'ap',
		'type'   => 'advance_apply',
		'target' => 'i',
		'unit'   => 'a',
		'role'   => 'resident',
		'amount' => 150,
		'at'     => $at,
	),
);
$reverse = function ( $target, $ref = '' ) use ( &$h, $b ) {
	$e = ideal_reversal_entry(
		array(
			'id'        => 'rev-' . $target,
			'target'    => $target,
			'reason'    => 'اصلاح',
			'reference' => $ref,
		),
		$b,
		$h,
		1
	);
	if ( ! is_wp_error( $e ) ) {
		$h[] = $e;
	}
	return $e;
};
verify( 350 === ideal_invoice_balance( $h, $i )['due'], 'initial balance' );
verify( 600 === ideal_fund_state( $h )['default']['balance'], 'initial cash' );
verify( is_wp_error( $reverse( 'ad', 'refund-ad' ) ), 'consumed advance cannot be refunded' );
verify( ! is_wp_error( $reverse( 'ap' ) ), 'release applied advance' );
verify( 500 === ideal_invoice_balance( $h, $i )['due'], 'advance release restores debt' );
verify( ideal_advance_balance( $h, 'a', 'resident' ) === 200, 'advance released' );
verify( ! is_wp_error( $reverse( 'ad', 'refund-ad' ) ), 'refund unused advance' );
verify( 400 === ideal_fund_state( $h )['default']['balance'], 'advance refund changes cash' );
verify( is_wp_error( $reverse( 'p', 'refund-p' ) ), 'insufficient fund' );
verify( ! is_wp_error( $reverse( 'ex', 'refund-ex' ) ), 'reverse expense' );
verify( 500 === ideal_fund_state( $h )['default']['balance'], 'expense refund increases cash' );
verify( ! is_wp_error( $reverse( 'p', 'refund-p' ) ), 'reverse payment' );
verify( 1000 === ideal_invoice_balance( $h, $i )['due'], 'original debt restored' );
verify( 0 === ideal_fund_state( $h )['default']['balance'], 'cash reconciled' );
verify( is_wp_error( $reverse( 'p', 'again' ) ), 'duplicate blocked' );
verify( 0 === ideal_finance_report( $h, gmdate( 'Y-m' ) )['net'], 'net cash reconciled' );
$h[] = array(
	'id'              => 'gateway',
	'type'            => 'payment',
	'target'          => 'i',
	'amount'          => 100,
	'reference'       => 'AQ-123',
	'settlement_iban' => 'IR123',
);
verify( is_wp_error( $reverse( 'gateway', 'refund-gateway' ) ), 'gateway restricted' );
$reconcile = ideal_reconciliation_entry(
	array(
		'id'     => 'rec',
		'fund'   => 'default',
		'actual' => 20,
		'reason' => 'اختلاف شمارش',
	),
	$h,
	1
);
verify( ! is_wp_error( $reconcile ) && -80 === $reconcile['difference'], 'reconciliation discrepancy' );
$h[] = $reconcile;
verify( 100 === ideal_fund_state( $h )['default']['balance'], 'reconciliation does not mutate cash' );
verify(
	is_wp_error(
		ideal_reconciliation_entry(
			array(
				'id'     => 'rec2',
				'fund'   => 'default',
				'actual' => 20,
				'reason' => '',
			),
			$h,
			1
		)
	),
	'reason required for discrepancy'
);
echo "Reversal contract tests passed.\n";
