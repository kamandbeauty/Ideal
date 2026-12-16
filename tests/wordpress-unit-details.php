<?php
/**
 * Run: php tests/wordpress-unit-details.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
/**
 * Encode the fixture value without loading WordPress.
 *
 * @param mixed $value Value passed to the fixture.
 * @param mixed $flags JSON encoding flags.
 * @param mixed $depth JSON encoding depth.
 * @return string|false Result of the fixture operation.
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Serialize deterministic fixture data without loading WordPress.
	return json_encode( $value, $flags, $depth );
}
require_once __DIR__ . '/fixtures/wordpress-unit-details/class-unittesterror.php';
/**
 * Provide the hook registration used by this isolated contract.
 *
 * @param mixed ...$args Additional arguments accepted by the interface.
 * @return void No return value.
 */
function add_action( ...$args ) {}
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $m Fixture error message.
 * @param mixed $s Fixture error status.
 * @return UnitTestError Result of the fixture operation.
 */
function ideal_fail( $m, $s = 400 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
	return new UnitTestError();}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $v Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $v ) {
	return $v instanceof UnitTestError;}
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
 * Normalize the fixture phone number.
 *
 * @param mixed $v Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function ideal_phone( $v ) {
	return is_string( $v ) && preg_match( '/^09[0-9]{9}$/D', $v ) ? $v : '';}
/**
 * Generate a deterministic fixture identifier.
 *
 * @return string Result of the fixture operation.
 */
function wp_generate_uuid4() {
	static $n = 0;
	return 'unit-' . ( ++$n );}
require __DIR__ . '/../wordpress/ideal-core/community.php';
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
$b = array(
	'floors' => array( array( 'id' => 'f' ) ),
	'units'  => array(
		array(
			'id'     => 'old',
			'floor'  => 'f',
			'number' => '1',
			'block'  => 'A',
			'area'   => 100,
		),
	),
);
/**
 * Assert the original building snapshot has not changed.
 *
 * @param mixed $before Original building snapshot.
 * @param mixed $after  Resulting building snapshot.
 * @return void No return value.
 */
function verify_same_building( $before, $after ) {
	verify( $before === $after, 'original snapshot unchanged' );
}
$original = $b;
verify( ideal_unit_number( '۰۰۱' ) === '1', 'normalized unit number' );
verify( ideal_unit_number( '0' ) === '', 'zero invalid' );
$rows  = array(
	array(
		'number'      => '01',
		'area'        => 95,
		'block'       => 'B',
		'occupants'   => 0,
		'parking'     => 1,
		'storage'     => 2,
		'owner_phone' => '09120000000',
	),
);
$units = ideal_bulk_units( $b, 'f', $rows );
verify( ! is_wp_error( $units ) && count( $units ) === 2, 'same number other block' );
verify( 0 === $units[1]['occupants'] && 1 === $units[1]['parking'] && 2 === $units[1]['storage'], 'extended details retained' );
verify( '09120000000' === $units[1]['owner_phone'], 'contact stored' );
$rows[0]['block'] = 'A';
verify( is_wp_error( ideal_bulk_units( $b, 'f', $rows ) ), 'duplicate normalized number blocked' );
$rows[0]['block']     = 'B';
$rows[0]['occupants'] = -1;
verify( is_wp_error( ideal_bulk_units( $b, 'f', $rows ) ), 'negative count blocked' );
$rows[0]['occupants']   = 0;
$rows[0]['owner_phone'] = '123';
verify( is_wp_error( ideal_bulk_units( $b, 'f', $rows ) ), 'invalid phone blocked' );
verify_same_building( $original, $b );
echo "Unit details contract tests passed.\n";
