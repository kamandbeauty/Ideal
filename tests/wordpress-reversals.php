<?php
// Run: php tests/wordpress-reversals.php
define( 'ABSPATH', __DIR__ );
class ReversalError {
	public $message;
	public $status;
	function __construct( $m, $s ) {
		$this->message = $m;
		$this->status  = $s;}
}
function ideal_fail( $m, $s = 400 ) {
	return new ReversalError( $m, $s );}
function is_wp_error( $v ) {
	return $v instanceof ReversalError;}
function sanitize_text_field( $v ) {
	return trim( strip_tags( (string) $v ) );}
require __DIR__ . '/../wordpress/ideal-core/cash.php';
require __DIR__ . '/../wordpress/ideal-core/adjustments.php';
require __DIR__ . '/../wordpress/ideal-core/reversals.php';
require __DIR__ . '/../wordpress/ideal-core/finance.php';
function verify( $condition, $label ) {
	if ( ! $condition ) {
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
verify( ideal_invoice_balance( $h, $i )['due'] === 350, 'initial balance' );
verify( ideal_fund_state( $h )['default']['balance'] === 600, 'initial cash' );
verify( is_wp_error( $reverse( 'ad', 'refund-ad' ) ), 'consumed advance cannot be refunded' );
verify( ! is_wp_error( $reverse( 'ap' ) ), 'release applied advance' );
verify( ideal_invoice_balance( $h, $i )['due'] === 500, 'advance release restores debt' );
verify( ideal_advance_balance( $h, 'a', 'resident' ) === 200, 'advance released' );
verify( ! is_wp_error( $reverse( 'ad', 'refund-ad' ) ), 'refund unused advance' );
verify( ideal_fund_state( $h )['default']['balance'] === 400, 'advance refund changes cash' );
verify( is_wp_error( $reverse( 'p', 'refund-p' ) ), 'insufficient fund' );
verify( ! is_wp_error( $reverse( 'ex', 'refund-ex' ) ), 'reverse expense' );
verify( ideal_fund_state( $h )['default']['balance'] === 500, 'expense refund increases cash' );
verify( ! is_wp_error( $reverse( 'p', 'refund-p' ) ), 'reverse payment' );
verify( ideal_invoice_balance( $h, $i )['due'] === 1000, 'original debt restored' );
verify( ideal_fund_state( $h )['default']['balance'] === 0, 'cash reconciled' );
verify( is_wp_error( $reverse( 'p', 'again' ) ), 'duplicate blocked' );
verify( ideal_finance_report( $h, gmdate( 'Y-m' ) )['net'] === 0, 'net cash reconciled' );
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
verify( ! is_wp_error( $reconcile ) && $reconcile['difference'] === -80, 'reconciliation discrepancy' );
$h[] = $reconcile;
verify( ideal_fund_state( $h )['default']['balance'] === 100, 'reconciliation does not mutate cash' );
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
