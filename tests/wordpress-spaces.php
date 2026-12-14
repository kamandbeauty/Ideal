<?php
// Run: php tests/wordpress-spaces.php
define( 'ABSPATH', __DIR__ );
class SpaceTestError {
	public $message;
	public $status;
	function __construct( $m, $s ) {
		$this->message = $m;
		$this->status  = $s;}
}
function ideal_fail( $m, $s = 400 ) {
	return new SpaceTestError( $m, $s );}
function is_wp_error( $v ) {
	return $v instanceof SpaceTestError;}
function sanitize_text_field( $v ) {
	return trim( strip_tags( (string) $v ) );}
require __DIR__ . '/../wordpress/ideal-core/cash.php';
require __DIR__ . '/../wordpress/ideal-core/spaces.php';
function verify( $condition, $label ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}}
$building = array( 'units' => array( array( 'id' => 'a' ), array( 'id' => 'b' ) ) );
$now      = new DateTimeImmutable( '2026-12-14 08:00', new DateTimeZone( 'Asia/Tehran' ) );
$history  = array();
$roles    = array( 'a' => array( 'resident' ) );
$append   = function ( $draft, $actor = 'manager', $manager = true, $access = array() ) use ( &$history, $building, $now ) {
	$entry = ideal_space_entry( $draft, $building, $history, $actor, $manager, $access, $now );
	if ( ! is_wp_error( $entry ) ) {
		$history[] = $entry;
	}
	return $entry;
};
$s        = array(
	'id'       => 's',
	'type'     => 'space_save',
	'title'    => 'سالن',
	'opens'    => '08:00',
	'closes'   => '22:00',
	'days'     => array( 0, 1, 2, 3, 4, 5, 6 ),
	'fee'      => 100,
	'capacity' => 10,
	'limit'    => 2,
	'active'   => true,
);
verify( is_wp_error( $append( $s, 'a', false, $roles ) ), 'member cannot configure' );
verify( ! is_wp_error( $append( $s ) ), 'space created' );
$r = array(
	'id'     => 'r',
	'type'   => 'space_book',
	'target' => 's',
	'unit'   => 'a',
	'role'   => 'resident',
	'on'     => '2026-12-15',
	'start'  => '10:00',
	'end'    => '12:00',
	'guests' => 5,
);
verify( ! is_wp_error( $append( $r, 'resident-a', false, $roles ) ), 'resident request' );
$x         = $r;
$x['id']   = 'other';
$x['unit'] = 'b';
verify( is_wp_error( $append( $x, 'resident-a', false, $roles ) ), 'foreign unit rejected' );
$x['unit']  = 'a';
$x['start'] = '11:00';
$x['end']   = '13:00';
verify( is_wp_error( $append( $x ) ), 'overlap rejected' );
$x['start'] = '12:00';
$x['end']   = '13:00';
verify( ! is_wp_error( $append( $x ) ), 'adjacent booking allowed' );
$x['id']    = 'third';
$x['start'] = '14:00';
$x['end']   = '15:00';
verify( is_wp_error( $append( $x ) ), 'active limit' );
$x['unit']   = 'b';
$x['guests'] = 11;
verify( is_wp_error( $append( $x ) ), 'capacity' );
$x['guests'] = 1;
$x['start']  = '07:00';
$x['end']    = '08:00';
verify( is_wp_error( $append( $x ) ), 'hours' );
$x['start'] = '14:00';
$x['end']   = '15:00';
$x['on']    = '2026-12-13';
verify( is_wp_error( $append( $x ) ), 'past date' );
$approve = array(
	'id'     => 'ok',
	'type'   => 'space_approve',
	'target' => 'r',
);
verify( is_wp_error( $append( $approve, 'resident-a', false, $roles ) ), 'member cannot approve' );
$s['id']     = 'rev';
$s['target'] = 's';
$s['fee']    = 200;
verify( ! is_wp_error( $append( $s ) ), 'fee revision' );
verify( ideal_space_state( $history )['bookings']['r']['fee'] === 100, 'historical fee snapshot' );
verify( ! is_wp_error( $append( $approve ) ), 'manager approval' );
verify( is_wp_error( $append( $approve ) ), 'duplicate approval rejected' );
$cancel = array(
	'id'     => 'cancel',
	'type'   => 'space_cancel',
	'target' => 'r',
);
verify( is_wp_error( $append( $cancel, 'resident-a', false, $roles ) ), 'approved paid cancellation requires correction' );
$cancel['target'] = 'other';
verify( is_wp_error( $append( $cancel, 'resident-a', false, $roles ) ), 'cannot cancel others' );
verify( ! is_wp_error( $append( $cancel ) ), 'manager cancels pending' );
verify( ideal_space_state( $history )['bookings']['other']['status'] === 'cancelled', 'cancel state' );
$view = ideal_space_view( $history, array( 'b' => array( 'resident' ) ), 'resident-b' );
verify( count( $view['bookings'] ) === 0, 'other member private history' );
verify( count( $view['busy'] ) === 1 && ! isset( $view['busy'][0]['unit'], $view['busy'][0]['actor'] ), 'busy slot privacy' );
echo "Shared space contract tests passed.\n";
