<?php
/**
 * Run: php tests/wordpress-cash.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/fixtures/wordpress-cash/class-cashtesterror.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $message Message associated with the operation.
 * @param mixed $status  Response status.
 * @return CashTestError Result of the fixture operation.
 */
function ideal_fail( $message, $status = 400 ) {
	return new CashTestError( $message, $status );}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $value Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $value ) {
	return $value instanceof CashTestError;}
/**
 * Provide the text sanitizer used by this isolated contract.
 *
 * @param mixed $value Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function sanitize_text_field( $value ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Standalone sanitizer double runs without WordPress APIs.
	return trim( strip_tags( $value ) );}
// Contract stub for the existing invoice pipeline; real WordPress transaction tests remain required.
/**
 * Construct a test accounting document.
 *
 * @param mixed $p        Proposed accounting document.
 * @param mixed $building Building data.
 * @param mixed $history  Recorded accounting documents.
 * @param mixed $actor    Account performing the operation.
 * @return mixed Result of the fixture operation.
 */
function ideal_entry( $p, $building, $history, $actor ) {
	if ( 'payment' === $p['type'] ) {
		$invoice = null;
		$paid    = 0;
		foreach ( $history as $e ) {
			if ( $e['id'] === $p['target'] && 'invoice' === $e['type'] ) {
				$invoice = $e;
			}
			if ( ( $e['target'] ?? '' ) === $p['target'] && 'payment' === $e['type'] ) {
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
verify( 50000 === ideal_fund_state( $history )['default']['balance'], 'legacy balance' );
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
verify( 30000 === $funds['default']['balance'] && 120000 === $funds['bank']['balance'], 'paired transfer' );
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
verify( 120000 === ideal_fund_state( $history )['bank']['balance'], 'pending no cash effect' );
verify( 'pending' === ideal_check_state( $history )['c']['status'], 'pending state' );
$cleared = $append(
	array(
		'id'     => 'clear',
		'type'   => 'check_clear',
		'target' => 'c',
	)
);
verify( 'payment' === $cleared['type'] && 'i' === $cleared['target'] && 125000 === $cleared['amount'], 'received check posts linked receipt' );
verify( 245000 === ideal_fund_state( $history )['bank']['balance'], 'receipt credits bank' );
verify( 'cleared' === ideal_check_state( $history )['c']['status'], 'cleared state' );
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
	'expense' === $append(
		array(
			'id'     => 'pay',
			'type'   => 'check_clear',
			'target' => 'out',
		)
	)['type'],
	'issued check posts expense'
);
verify( 220000 === ideal_fund_state( $history )['bank']['balance'], 'expense debits bank' );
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
verify( 'returned' === ideal_check_state( $history )['return']['status'], 'returned state' );
verify( 220000 === ideal_fund_state( $history )['bank']['balance'], 'return no cash effect' );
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
verify( 'pending' === ideal_check_state( $history )['too-big']['status'], 'overpayment remains pending' );
verify( ! ideal_check_date( '2026-02-30' ), 'invalid date' );
$independent              = $check;
$independent['id']        = 'independent';
$independent['reference'] = 'QA-INDEPENDENT';
$independent['amount']    = 25000;
unset( $independent['target'] );
verify( ! is_wp_error( $append( $independent ) ), 'received check without an invoice accepted' );
verify( 220000 === ideal_fund_state( $history )['bank']['balance'], 'independent check has no cash effect before clearance' );
$independent_payment = $append(
	array(
		'id'     => 'independent-clear',
		'type'   => 'check_clear',
		'target' => 'independent',
	)
);
verify( 'payment' === $independent_payment['type'] && true === $independent_payment['check_independent'] && '' === $independent_payment['target'] && ! isset( $independent_payment['unit'] ), 'independent check posts unallocated receipt' );
verify( 245000 === ideal_fund_state( $history )['bank']['balance'], 'independent clearance credits bank exactly once' );
verify( 'cleared' === ideal_check_state( $history )['independent']['status'], 'independent check cleared' );
$bad_link              = $independent;
$bad_link['id']        = 'unknown-invoice';
$bad_link['reference'] = 'QA-BAD-LINK';
$bad_link['target']    = 'not-an-invoice';
verify( is_wp_error( $append( $bad_link ) ), 'unknown nonempty invoice is rejected, not silently treated as independent' );
echo "Cash contract tests passed.\n";
