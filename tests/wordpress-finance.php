<?php
/**
 * Run: php tests/wordpress-finance.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/fixtures/wordpress-finance/class-financetesterror.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $message Message associated with the operation.
 * @param mixed $status  Response status.
 * @return FinanceTestError Result of the fixture operation.
 */
function ideal_fail( $message, $status = 400 ) {
	return new FinanceTestError( $message, $status );}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $v Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $v ) {
	return $v instanceof FinanceTestError;}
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
$history = array(
	array(
		'id'     => 'cash',
		'type'   => 'fund_create',
		'title'  => 'نقد',
		'kind'   => 'cash',
		'amount' => 1000,
		'at'     => '2026-01-01T10:00:00Z',
	),
);
$append  = function ( $draft ) use ( &$history ) {
	$entry = ideal_finance_entry( $draft, $history, 'manager' );
	if ( ! is_wp_error( $entry ) ) {
		$history[] = $entry;
	}
	return $entry;
};
$budget  = array(
	'id'       => 'b1',
	'type'     => 'budget_save',
	'period'   => '2026-12',
	'category' => 'supplies',
	'amount'   => 500,
);
verify( ! is_wp_error( $append( $budget ) ), 'budget created' );
$budget['id']     = 'b2';
$budget['amount'] = 600;
verify( ! is_wp_error( $append( $budget ) ), 'revision' );
$purchase = array(
	'id'        => 'p1',
	'type'      => 'purchase_doc',
	'title'     => 'خرید',
	'party'     => 'فروشگاه',
	'reference' => 'P1',
	'on'        => '2026-12-10',
	'category'  => 'supplies',
	'fund'      => 'cash',
	'lines'     => array(
		array(
			'title' => 'لامپ',
			'qty'   => 2,
			'price' => 100,
		),
		array(
			'title' => 'سیم',
			'qty'   => 3,
			'price' => 50,
		),
	),
);
$p        = $append( $purchase );
verify( 350 === $p['amount'], 'line totals' );
verify( 650 === ideal_fund_state( $history )['cash']['balance'], 'purchase fund debit' );
verify( is_wp_error( $append( $purchase ) ), 'duplicate document rejected' );
$sale              = $purchase;
$sale['id']        = 's1';
$sale['type']      = 'sale_doc';
$sale['reference'] = 'S1';
$sale['lines']     = array(
	array(
		'title' => 'ضایعات',
		'qty'   => 1,
		'price' => 150,
	),
);
verify( 150 === $append( $sale )['amount'], 'sale total' );
verify( 800 === ideal_fund_state( $history )['cash']['balance'], 'sale fund credit' );
$history[] = array(
	'type'     => 'expense',
	'amount'   => 50,
	'category' => 'cleaning',
	'fund'     => 'cash',
	'at'       => '2026-12-11T00:00:00Z',
);
$history[] = array(
	'type'   => 'fund_transfer',
	'from'   => 'cash',
	'to'     => 'default',
	'amount' => 20,
	'at'     => '2026-12-12T00:00:00Z',
);
$history[] = array(
	'type'   => 'payment',
	'amount' => 100,
	'fund'   => 'cash',
	'at'     => '2026-12-13T00:00:00Z',
);
$r         = ideal_finance_report( $history, '2026-12' );
$rows      = array_column( $r['rows'], null, 'category' );
verify( 600 === $rows['supplies']['budget'], 'latest revision' );
verify( 350 === $rows['supplies']['actual'] && 250 === $rows['supplies']['remaining'], 'budget variance' );
verify( 250 === $r['income'] && 400 === $r['expense'] && -150 === $r['net'], 'actual cash performance' );
verify( array_sum( array_column( ideal_fund_state( $history ), 'balance' ) ) === 850, 'opening plus net reconciles' );
verify( 400 === ideal_finance_report( $history, '2026' )['expense'], 'annual report' );
$bad              = $purchase;
$bad['reference'] = 'P2';
$bad['fund']      = 'foreign';
verify( is_wp_error( $append( $bad ) ), 'unknown fund rejected' );
$bad['fund']            = 'cash';
$bad['lines'][0]['qty'] = -1;
verify( is_wp_error( $append( $bad ) ), 'negative quantity rejected' );
$bad['lines'][0]['qty']   = 1000000;
$bad['lines'][0]['price'] = 1000000000000;
verify( is_wp_error( $append( $bad ) ), 'overflow rejected' );
$budget['period'] = '2026-13';
verify( is_wp_error( $append( $budget ) ), 'invalid period rejected' );
$budget['period'] = 'j-1405-09';
$budget['amount'] = 0;
verify( $append( $budget )['period'] === 'j-1405-09', 'Persian month accepted as a separate key' );
verify( ideal_finance_report( $history, '2026-12' )['rows'][5]['budget'] === 600, 'legacy budget unchanged' );
foreach ( array( 'j-1405-00', 'j-1405-13', 'j-1405', 'j-1299-12', 'j-1579-01', 'j-1405-9' ) as $invalid_period ) {
 $budget['period'] = $invalid_period;
 verify( is_wp_error( $append( $budget ) ), 'invalid Solar Hijri month rejected: ' . $invalid_period );
}
echo "Finance contract tests passed.\n";
