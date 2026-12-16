<?php
// Run: php tests/wordpress-unit-details.php
define( 'ABSPATH', __DIR__ );
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	return json_encode( $value, $flags, $depth );
}
class UnitTestError {}
function add_action( ...$args ) {}
function ideal_fail( $m, $s = 400 ) {
	return new UnitTestError();}
function is_wp_error( $v ) {
	return $v instanceof UnitTestError;}
function sanitize_text_field( $v ) {
	return trim( strip_tags( (string) $v ) );}
function ideal_phone( $v ) {
	return is_string( $v ) && preg_match( '/^09[0-9]{9}$/D', $v ) ? $v : '';}
function wp_generate_uuid4() {
	static $n = 0;
	return 'unit-' . ( ++$n );}
require __DIR__ . '/../wordpress/ideal-core/community.php';
function verify( $condition, $label ) {
	if ( ! $condition ) {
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
verify( $units[1]['occupants'] === 0 && $units[1]['parking'] === 1 && $units[1]['storage'] === 2, 'extended details retained' );
verify( $units[1]['owner_phone'] === '09120000000', 'contact stored' );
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
