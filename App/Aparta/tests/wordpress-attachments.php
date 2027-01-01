<?php
/**
 * Run: php tests/wordpress-attachments.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/fixtures/wordpress-attachments/class-attachmenttesterror.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $m Fixture error message.
 * @param mixed $s Fixture error status.
 * @return AttachmentTestError Result of the fixture operation.
 */
function ideal_fail( $m, $s = 400 ) {
	return new AttachmentTestError( $m, $s );}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $v Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $v ) {
	return $v instanceof AttachmentTestError;}
/**
 * Provide the text sanitizer used by this isolated contract.
 *
 * @param mixed $v Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function sanitize_text_field( $v ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Standalone sanitizer double runs without WordPress APIs.
	return trim( strip_tags( (string) $v ) );}
/**
 * Calculate the outstanding amount used by the reminder fixture.
 *
 * @param mixed $history Recorded accounting documents.
 * @param mixed $invoice Invoice under test.
 * @return mixed Result of the fixture operation.
 */
function ideal_notice_debt( $history, $invoice ) {
	$paid = 0;
	foreach ( $history as $e ) {
		if ( ( $e['type'] ?? '' ) === 'payment' && ( $e['target'] ?? '' ) === $invoice['id'] ) {
			$paid += $e['amount'];
		}
	}return max( 0, $invoice['amount'] - $paid );}
/**
 * Construct a test accounting document.
 *
 * @param mixed $p        Proposed accounting document.
 * @param mixed $building Building data.
 * @param mixed $history  Recorded accounting documents.
 * @param mixed $actor    Account performing the operation.
 * @return array|AttachmentTestError Result of the fixture operation.
 */
function ideal_entry( $p, $building, $history, $actor ) {
	$i = array_column( $history, null, 'id' )[ $p['target'] ] ?? null;
	if ( ! $i || $p['amount'] > ideal_notice_debt( $history, $i ) ) {
		return ideal_fail( 'overpayment', 409 );
	}
	foreach ( $history as $e ) {
		if ( ( $e['reference'] ?? '' ) === $p['reference'] ) {
			return ideal_fail( 'duplicate reference', 409 );
		}
	}
	return $p + array(
		'actor' => $actor,
		'at'    => gmdate( 'c' ),
	);
}
require __DIR__ . '/../wordpress/ideal-core/attachments.php';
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
$a        = 'app:09120000001';
$b        = 'app:09120000002';
$roles    = array( 'u' => array( 'resident' ) );
$other    = array( 'u' => array( 'owner' ) );
$building = array();
$history  = array(
	array(
		'id'     => 'i',
		'type'   => 'invoice',
		'unit'   => 'u',
		'role'   => 'resident',
		'amount' => 500000,
	),
);
$draft    = array(
	'id'        => 'r',
	'type'      => 'receipt_submit',
	'target'    => 'i',
	'amount'    => 250000,
	'reference' => '۱۲۳۴',
	'image'     => 'sample',
);
$submit   = ideal_receipt_entry( $draft, $building, $history, $a, false, $roles );
verify( ! is_wp_error( $submit ) && '1234' === $submit['reference'], 'reference normalized' );
verify( ! isset( $submit['image'] ) && $submit['has_image'], 'metadata only' );
verify( is_wp_error( ideal_receipt_entry( $draft, $building, $history, $b, false, $other ) ), 'other role denied' );
verify( is_wp_error( ideal_receipt_entry( $draft, $building, $history, $b, false, array() ) ), 'outsider denied' );
$history[] = $submit;
verify( ideal_attachment_allowed( $submit, $roles, $a, false ), 'own image' );
verify( ! ideal_attachment_allowed( $submit, $roles, $b, false ), 'other member denied' );
verify( ! ideal_attachment_allowed( $submit, array(), $a, false ), 'revoked access denied' );
verify( ideal_attachment_allowed( $submit, array(), 'manager', true ), 'manager access' );
$draft['id']        = 'dup';
$draft['reference'] = '1234';
verify( is_wp_error( ideal_receipt_entry( $draft, $building, $history, $a, false, $roles ) ), 'duplicate normalized reference' );
$approval = array(
	'id'     => 'p',
	'type'   => 'receipt_approve',
	'target' => 'r',
	'fund'   => 'default',
);
verify( is_wp_error( ideal_receipt_entry( $approval, $building, $history, $a, false, $roles ) ), 'resident cannot approve' );
$p = ideal_receipt_entry( $approval, $building, $history, 'manager', true, array() );
verify( ! is_wp_error( $p ) && 'payment' === $p['type'] && 'r' === $p['receipt_id'], 'linked payment' );
$history[] = $p;
verify( is_wp_error( ideal_receipt_entry( $approval, $building, $history, 'manager', true, array() ) ), 'double approval denied' );
verify( 'approved' === ideal_receipt_view( $history, $roles, $a, false )[0]['status'], 'approved status' );
verify( ideal_receipt_view( $history, $roles, $b, false ) === array(), 'other receipt hidden' );
// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode a synthetic image fixture for the attachment REST contract.
verify( is_wp_error( ideal_attachment_webp( base64_encode( '<svg onload="alert(1)"/>' ) ) ), 'SVG rejected' );
verify( is_wp_error( ideal_attachment_webp( str_repeat( 'A', 2800001 ) ) ), 'oversized rejected' );
if ( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagewebp' ) ) {
	$img = imagecreatetruecolor( 20, 20 );
	ob_start();
	imagepng( $img );
	$png = ob_get_clean();
	imagedestroy( $img );
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode a synthetic image fixture for the attachment REST contract.
	$webp = ideal_attachment_webp( base64_encode( $png ) );
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode the synthetic image bytes to verify attachment storage.
	verify( is_string( $webp ) && substr( base64_decode( $webp ), 8, 4 ) === 'WEBP', 'actual WebP conversion' );
} else {
	echo "GD WebP conversion skipped: extension missing.\n";
}
foreach ( array( 'expense', 'purchase_doc', 'advance_deposit' ) as $kind ) {
	$evidence = array(
		'type'      => $kind,
		'id'        => 'proof',
		'actor'     => $a,
		'unit'      => 'u',
		'has_image' => true,
	);
	verify( ideal_attachment_allowed( $evidence, array(), 'manager', true ), 'manager can preview expense evidence' );
	verify( ! ideal_attachment_allowed( $evidence, $roles, $a, false ), 'resident cannot preview expense evidence' );
}
echo "Private attachment contract tests passed.\n";
