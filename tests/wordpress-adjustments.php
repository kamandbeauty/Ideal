<?php
/**
 * Run: php tests/wordpress-adjustments.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/fixtures/wordpress-adjustments/class-adjustmenterror.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $m Fixture error message.
 * @param mixed $s Fixture error status.
 * @return AdjustmentError Result of the fixture operation.
 */
function ideal_fail( $m, $s = 400 ) {
	return new AdjustmentError( $m, $s );}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $v Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $v ) {
	return $v instanceof AdjustmentError;}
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
verify( 1000 === ideal_invoice_balance( $history, $i )['due'], 'initial due' );
$discount = array(
	'id'     => 'd',
	'type'   => 'invoice_adjust',
	'target' => 'i',
	'kind'   => 'discount',
	'amount' => 100,
	'reason' => 'تخفیف',
);
verify( ! is_wp_error( $append( $discount ) ), 'discount' );
verify( 900 === ideal_invoice_balance( $history, $i )['due'], 'discounted due' );
$fee           = $discount;
$fee['id']     = 'f';
$fee['kind']   = 'late_fee';
$fee['amount'] = 50;
verify( ! is_wp_error( $append( $fee ) ), 'late fee' );
verify( 950 === ideal_invoice_balance( $history, $i )['gross'], 'adjusted gross' );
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
verify( 600 === ideal_fund_state( $history )['default']['balance'], 'deposit cash counted once' );
$apply = array(
	'id'     => 'ap',
	'type'   => 'advance_apply',
	'target' => 'i',
	'amount' => 300,
);
verify( ! is_wp_error( $append( $apply ) ), 'advance applied' );
verify( ideal_advance_balance( $history, 'a', 'resident' ) === 100, 'remaining advance' );
verify( 450 === ideal_invoice_balance( $history, $i )['due'], 'reduced due' );
verify( 600 === ideal_fund_state( $history )['default']['balance'], 'apply is not new cash' );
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
verify( 600 === ideal_finance_report( $history, gmdate( 'Y-m' ) )['income'], 'cash receipts include advance once' );
$direct = array(
	'id'        => 'direct',
	'type'      => 'advance_deposit',
	'unit'      => 'a',
	'role'      => 'resident',
	'fund'      => 'default',
	'amount'    => 100,
	'method'    => 'cash',
	'reference' => '',
	'title'     => '<b>بابت شارژ آذرماه</b>',
);
$received = $append( $direct );
verify( ! is_wp_error( $received ) && 'بابت شارژ آذرماه' === $received['title'] && 100 === $received['amount'] && ! isset( $received['target'] ), 'direct receipt optional sanitized description, no invoice allocation' );
verify( 700 === ideal_fund_state( $history )['default']['balance'], 'direct receipt increases cash once' );
verify( 200 === ideal_advance_balance( $history, 'a', 'resident' ), 'direct receipt increases the matching account credit' );
verify( 450 === ideal_invoice_balance( $history, $i )['due'], 'direct receipt never automatically settles invoice' );
verify( is_wp_error( $append( $direct ) ), 'duplicate request ID even with blank reference' );
$direct['id']        = 'another';
$direct['title']     = '';
$direct['method']    = 'pos';
$without_description = ideal_adjustment_entry( $direct, $b, $history, 1 );
verify( ! is_wp_error( $without_description ) && ! isset( $without_description['title'] ), 'empty description remains optional' );
$direct['title'] = str_repeat( 'x', 641 );
verify( is_wp_error( ideal_adjustment_entry( $direct, $b, $history, 1 ) ), 'description length limit' );
$direct['title']  = '';
$direct['target'] = 'i';
verify( is_wp_error( ideal_adjustment_entry( $direct, $b, $history, 1 ) ), 'direct receipt must not point at invoice' );
unset( $direct['target'], $direct['method'] );
verify( is_wp_error( ideal_adjustment_entry( $direct, $b, $history, 1 ) ), 'legacy advance still requires reference' );
echo "Adjustment contract tests passed.\n";
