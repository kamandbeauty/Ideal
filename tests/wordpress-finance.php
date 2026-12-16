<?php
// Run: php tests/wordpress-finance.php
define( 'ABSPATH', __DIR__ );
class FinanceTestError {
	public $message;
	public $status;
	function __construct( $message, $status ) {
		$this->message = $message;
		$this->status  = $status;}
}
function ideal_fail( $message, $status = 400 ) {
	return new FinanceTestError( $message, $status );}
function is_wp_error( $v ) {
	return $v instanceof FinanceTestError;}
function sanitize_text_field( $v ) {
	return trim( strip_tags( (string) $v ) );}
require __DIR__ . '/../wordpress/ideal-core/cash.php';
require __DIR__ . '/../wordpress/ideal-core/finance.php';
function verify( $condition, $label ) {
	if ( ! $condition ) {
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
verify( $p['amount'] === 350, 'line totals' );
verify( ideal_fund_state( $history )['cash']['balance'] === 650, 'purchase fund debit' );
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
verify( $append( $sale )['amount'] === 150, 'sale total' );
verify( ideal_fund_state( $history )['cash']['balance'] === 800, 'sale fund credit' );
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
verify( $rows['supplies']['budget'] === 600, 'latest revision' );
verify( $rows['supplies']['actual'] === 350 && $rows['supplies']['remaining'] === 250, 'budget variance' );
verify( $r['income'] === 250 && $r['expense'] === 400 && $r['net'] === -150, 'actual cash performance' );
verify( array_sum( array_column( ideal_fund_state( $history ), 'balance' ) ) === 850, 'opening plus net reconciles' );
verify( ideal_finance_report( $history, '2026' )['expense'] === 400, 'annual report' );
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
