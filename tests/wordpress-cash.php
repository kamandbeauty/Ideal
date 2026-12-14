<?php
// Run: php tests/wordpress-cash.php
define( 'ABSPATH', __DIR__ );
class CashTestError {
	public $message;
	public $status;
	function __construct( $message, $status ) {
		$this->message = $message;
		$this->status  = $status;}
}
function ideal_fail( $message, $status = 400 ) {
	return new CashTestError( $message, $status );}
function is_wp_error( $value ) {
	return $value instanceof CashTestError;}
function sanitize_text_field( $value ) {
	return trim( strip_tags( $value ) );}
// Contract stub for the existing invoice pipeline; real WordPress transaction tests remain required.
function ideal_entry( $p, $building, $history, $actor ) {
	if ( $p['type'] === 'payment' ) {
		$invoice = null;
		$paid    = 0;
		foreach ( $history as $e ) {
			if ( $e['id'] === $p['target'] && $e['type'] === 'invoice' ) {
				$invoice = $e;
			}
			if ( ( $e['target'] ?? '' ) === $p['target'] && $e['type'] === 'payment' ) {
				$paid += $e['amount'];
			}
		}
		if ( ! $invoice || $p['amount'] > $invoice['amount'] - $paid ) {
			return ideal_fail( 'overpayment', 409 );
		}
	}
	return $p + array( 'actor' => $actor );
}
require __DIR__ . '/../wordpress/ideal-core/cash.php';
function verify( $condition, $label ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}}
$building = array( 'units' => array( array( 'id' => 'u' ) ) );
$history  = array(
	array(
		'id'     => 'i',
		'type'   => 'invoice',
		'unit'   => 'u',
		'role'   => 'owner',
		'amount' => 300000,
	),
	array(
		'id'     => 'old',
		'type'   => 'payment',
		'target' => 'i',
		'amount' => 50000,
	),
);
$append   = function ( $draft ) use ( &$history, $building ) {
	$entry = ideal_cash_entry( $draft, $building, $history, 'manager' );
	if ( ! is_wp_error( $entry ) ) {
		$history[] = $entry;
	}
	return $entry;
};
verify( ideal_fund_state( $history )['default']['balance'] === 50000, 'legacy balance' );
$append(
	array(
		'id'     => 'bank',
		'type'   => 'fund_create',
		'title'  => 'Bank',
		'kind'   => 'bank',
		'amount' => 100000,
	)
);
$transfer = array(
	'id'     => 't',
	'type'   => 'fund_transfer',
	'from'   => 'default',
	'to'     => 'bank',
	'amount' => 20000,
);
verify( ! is_wp_error( $append( $transfer ) ), 'transfer accepted' );
$funds = ideal_fund_state( $history );
verify( $funds['default']['balance'] === 30000 && $funds['bank']['balance'] === 120000, 'paired transfer' );
verify( array_sum( array_column( $funds, 'balance' ) ) === 150000, 'net cash unchanged' );
verify( is_wp_error( $append( $transfer ) ), 'duplicate request' );
verify(
	is_wp_error(
		$append(
			array(
				'id'     => 'bad',
				'type'   => 'fund_transfer',
				'from'   => 'bank',
				'to'     => 'bank',
				'amount' => 100,
			)
		)
	),
	'same account rejected'
);
verify(
	is_wp_error(
		$append(
			array(
				'id'     => 'outside',
				'type'   => 'fund_transfer',
				'from'   => 'bank',
				'to'     => 'foreign',
				'amount' => 100,
			)
		)
	),
	'foreign account rejected'
);
$check = array(
	'id'        => 'c',
	'type'      => 'check_create',
	'direction' => 'received',
	'target'    => 'i',
	'reference' => 'A1',
	'bank'      => 'Mellat',
	'fund'      => 'bank',
	'amount'    => 125000,
	'due'       => '2026-12-31',
);
verify( ! is_wp_error( $append( $check ) ), 'received check created' );
verify( ideal_fund_state( $history )['bank']['balance'] === 120000, 'pending no cash effect' );
verify( ideal_check_state( $history )['c']['status'] === 'pending', 'pending state' );
$cleared = $append(
	array(
		'id'     => 'clear',
		'type'   => 'check_clear',
		'target' => 'c',
	)
);
verify( $cleared['type'] === 'payment' && $cleared['target'] === 'i' && $cleared['amount'] === 125000, 'received check posts linked receipt' );
verify( ideal_fund_state( $history )['bank']['balance'] === 245000, 'receipt credits bank' );
verify( ideal_check_state( $history )['c']['status'] === 'cleared', 'cleared state' );
verify(
	is_wp_error(
		$append(
			array(
				'id'     => 'again',
				'type'   => 'check_clear',
				'target' => 'c',
			)
		)
	),
	'second clearance rejected'
);
$issued = array(
	'id'        => 'out',
	'type'      => 'check_create',
	'direction' => 'issued',
	'reference' => 'B2',
	'bank'      => 'Mellat',
	'fund'      => 'bank',
	'amount'    => 25000,
	'due'       => '2026-12-31',
);
verify( ! is_wp_error( $append( $issued ) ), 'issued check' );
verify(
	$append(
		array(
			'id'     => 'pay',
			'type'   => 'check_clear',
			'target' => 'out',
		)
	)['type'] === 'expense',
	'issued check posts expense'
);
verify( ideal_fund_state( $history )['bank']['balance'] === 220000, 'expense debits bank' );
$check['id']        = 'return';
$check['reference'] = 'A2';
verify( ! is_wp_error( $append( $check ) ), 'second received check' );
verify(
	! is_wp_error(
		$append(
			array(
				'id'     => 'ret',
				'type'   => 'check_return',
				'target' => 'return',
			)
		)
	),
	'return accepted'
);
verify( ideal_check_state( $history )['return']['status'] === 'returned', 'returned state' );
verify( ideal_fund_state( $history )['bank']['balance'] === 220000, 'return no cash effect' );
verify(
	is_wp_error(
		$append(
			array(
				'id'     => 'late',
				'type'   => 'check_clear',
				'target' => 'return',
			)
		)
	),
	'returned check cannot clear'
);
$check['id']        = 'too-big';
$check['reference'] = 'A3';
$check['amount']    = 200000;
$append( $check );
verify(
	is_wp_error(
		$append(
			array(
				'id'     => 'over',
				'type'   => 'check_clear',
				'target' => 'too-big',
			)
		)
	),
	'overpayment rejected'
);
verify( ideal_check_state( $history )['too-big']['status'] === 'pending', 'overpayment remains pending' );
verify( ! ideal_check_date( '2026-02-30' ), 'invalid date' );
echo "Cash contract tests passed.\n";
