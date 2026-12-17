<?php
// Run: php tests/wordpress-adjustments.php
define( 'ABSPATH', __DIR__ );
class AdjustmentError {
	public $message;
	public $status;
	function __construct( $m, $s ) {
		$this->message = $m;
		$this->status  = $s;}
}
function ideal_fail( $m, $s = 400 ) {
	return new AdjustmentError( $m, $s );}
function is_wp_error( $v ) {
	return $v instanceof AdjustmentError;}
function sanitize_text_field( $v ) {
	return trim( strip_tags( (string) $v ) );}
require __DIR__ . '/../wordpress/ideal-core/cash.php';
require __DIR__ . '/../wordpress/ideal-core/adjustments.php';
require __DIR__ . '/../wordpress/ideal-core/finance.php';
function verify( $condition, $label ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}}
$b       = array( 'units' => array( array( 'id' => 'a' ), array( 'id' => 'b' ) ) );
$i       = array(
	'id'     => 'i',
	'type'   => 'invoice',
	'unit'   => 'a',
	'role'   => 'resident',
	'amount' => 1000,
);
$j       = array(
	'id'     => 'j',
	'type'   => 'invoice',
	'unit'   => 'a',
	'role'   => 'owner',
	'amount' => 1000,
);
$k       = array(
	'id'     => 'k',
	'type'   => 'invoice',
	'unit'   => 'b',
	'role'   => 'resident',
	'amount' => 1000,
);
$history = array( $i, $j, $k );
$append  = function ( $draft ) use ( &$history, $b ) {
	$e = ideal_adjustment_entry( $draft, $b, $history, 1 );
	if ( ! is_wp_error( $e ) ) {
		$history[] = $e;
	}
	return $e;
};
verify( ideal_invoice_balance( $history, $i )['due'] === 1000, 'initial due' );
$discount = array(
	'id'     => 'd',
	'type'   => 'invoice_adjust',
	'target' => 'i',
	'kind'   => 'discount',
	'amount' => 100,
	'reason' => 'تخفیف',
);
verify( ! is_wp_error( $append( $discount ) ), 'discount' );
verify( ideal_invoice_balance( $history, $i )['due'] === 900, 'discounted due' );
$fee           = $discount;
$fee['id']     = 'f';
$fee['kind']   = 'late_fee';
$fee['amount'] = 50;
verify( ! is_wp_error( $append( $fee ) ), 'late fee' );
verify( ideal_invoice_balance( $history, $i )['gross'] === 950, 'adjusted gross' );
$history[]          = array(
	'id'     => 'p',
	'type'   => 'payment',
	'target' => 'i',
	'amount' => 200,
	'at'     => gmdate( 'c' ),
);
$discount['id']     = 'too';
$discount['amount'] = 751;
verify( is_wp_error( $append( $discount ) ), 'cannot reduce below paid' );
$deposit = array(
	'id'        => 'ad',
	'type'      => 'advance_deposit',
	'unit'      => 'a',
	'role'      => 'resident',
	'fund'      => 'default',
	'amount'    => 400,
	'reference' => '۱۲۳',
);
verify( ! is_wp_error( $append( $deposit ) ), 'advance receipt' );
$deposit['id']        = 'dup';
$deposit['reference'] = '123';
verify( is_wp_error( $append( $deposit ) ), 'duplicate normalized reference' );
verify( ideal_fund_state( $history )['default']['balance'] === 600, 'deposit cash counted once' );
$apply = array(
	'id'     => 'ap',
	'type'   => 'advance_apply',
	'target' => 'i',
	'amount' => 300,
);
verify( ! is_wp_error( $append( $apply ) ), 'advance applied' );
verify( ideal_advance_balance( $history, 'a', 'resident' ) === 100, 'remaining advance' );
verify( ideal_invoice_balance( $history, $i )['due'] === 450, 'reduced due' );
verify( ideal_fund_state( $history )['default']['balance'] === 600, 'apply is not new cash' );
$apply['id']     = 'cross';
$apply['target'] = 'j';
$apply['amount'] = 1;
verify( is_wp_error( $append( $apply ) ), 'owner cannot use resident advance' );
$apply['target'] = 'k';
verify( is_wp_error( $append( $apply ) ), 'foreign unit cannot use advance' );
$apply['target'] = 'i';
$apply['amount'] = 101;
verify( is_wp_error( $append( $apply ) ), 'cannot exceed available advance' );
$plan = array(
	'id'     => 'plan',
	'type'   => 'installment_save',
	'target' => 'i',
	'rows'   => array(
		array(
			'on'     => '2027-01-01',
			'amount' => 200,
		),
		array(
			'on'     => '2027-02-01',
			'amount' => 250,
		),
	),
);
verify( ! is_wp_error( $append( $plan ) ), 'installment plan exact due' );
verify( count( ideal_installment_plan( $history, 'i' ) ) === 2, 'stored rows' );
$plan['id']                = 'bad';
$plan['rows'][1]['amount'] = 251;
verify( is_wp_error( $append( $plan ) ), 'wrong total rejected' );
$plan['rows'][1]['amount'] = 250;
$plan['rows'][1]['on']     = '2027-01-01';
verify( is_wp_error( $append( $plan ) ), 'duplicate date rejected' );
verify( ideal_finance_report( $history, gmdate( 'Y-m' ) )['income'] === 600, 'cash receipts include advance once' );
$direct = array(
	'id'        => 'direct-description',
	'type'      => 'advance_deposit',
	'unit'      => 'a',
	'role'      => 'resident',
	'fund'      => 'default',
	'amount'    => 100,
	'method'    => 'cash',
	'reference' => '',
	'title'     => '<b>بابت شارژ آذرماه</b>',
);
$with_description = ideal_adjustment_entry( $direct, $b, $history, 1 );
verify( ! is_wp_error( $with_description ) && $with_description['title'] === 'بابت شارژ آذرماه'
	&& $with_description['amount'] === 100 && ! isset( $with_description['target'] ), 'direct receipt optional sanitized description, no invoice allocation' );
$direct['title'] = '';
$without_description = ideal_adjustment_entry( $direct, $b, $history, 1 );
verify( ! is_wp_error( $without_description ) && ! isset( $without_description['title'] ), 'empty description remains optional' );
$direct['title'] = str_repeat( 'x', 641 );
verify( is_wp_error( ideal_adjustment_entry( $direct, $b, $history, 1 ) ), 'description length limit' );
echo "Adjustment contract tests passed.\n";
