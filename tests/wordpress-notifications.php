<?php
// Run: php tests/wordpress-notifications.php
define( 'ABSPATH', __DIR__ );
class NoticeTestError {
	public $message;
	public $status;
	function __construct( $m, $s ) {
		$this->message = $m;
		$this->status  = $s;}
}
function ideal_fail( $m, $s = 400 ) {
	return new NoticeTestError( $m, $s );}
function is_wp_error( $v ) {
	return $v instanceof NoticeTestError;}
function ideal_active_roles( $b, $a ) {
	return $b['members'][ $a ] ?? array();}
require __DIR__ . '/../wordpress/ideal-core/notifications.php';
function verify( $condition, $label ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}}
$a        = 'app:09120000001';
$b        = 'app:09120000002';
$c        = 'app:09120000003';
$building = array(
	'members' => array(
		$a => array( 'u' => array( 'resident' ) ),
		$b => array( 'u' => array( 'owner' ) ),
		$c => array( 'v' => array( 'resident' ) ),
	),
);
$history  = array(
	array(
		'id'     => 'i',
		'type'   => 'invoice',
		'unit'   => 'u',
		'role'   => 'resident',
		'title'  => 'شارژ',
		'amount' => 500,
		'at'     => '2026-12-01T10:00:00Z',
	),
	array(
		'id'     => 'p',
		'type'   => 'payment',
		'target' => 'i',
		'amount' => 100,
		'at'     => '2026-12-02T10:00:00Z',
	),
	array(
		'id'    => 'a',
		'type'  => 'announcement',
		'title' => 'اطلاعیه',
		'at'    => '2026-12-03T10:00:00Z',
	),
);
$append   = function ( $draft, $actor, $manager = false ) use ( &$history, $building ) {
	$entry = ideal_notice_entry( $draft, $building, $history, $actor, $manager );
	if ( ! is_wp_error( $entry ) ) {
		$history[] = $entry;
	}
	return $entry;
};
verify( count( ideal_notice_view( $building, $history, $a, false ) ) === 3, 'resident invoice/payment/announcement' );
verify( count( ideal_notice_view( $building, $history, $b, false ) ) === 1, 'owner privacy' );
verify( count( ideal_notice_view( $building, $history, $c, false ) ) === 1, 'unit isolation' );
$read = array(
	'id'     => 'read',
	'type'   => 'notice_read',
	'target' => 'i',
);
verify( is_wp_error( $append( $read, $b ) ), 'cannot mark other notice' );
verify( ! is_wp_error( $append( $read, $a ) ), 'read own' );
verify( is_wp_error( $append( $read, $a ) ), 'duplicate read rejected' );
verify( array_column( ideal_notice_view( $building, $history, $a, false ), null, 'id' )['i']['read'], 'read state persisted' );
verify( ! ideal_notice_sms_consent( $history, $a ), 'consent off by default' );
verify(
	! is_wp_error(
		$append(
			array(
				'id'   => 'pref',
				'type' => 'notice_preference',
				'sms'  => true,
			),
			$a
		)
	),
	'opt in'
);
verify(
	! is_wp_error(
		$append(
			array(
				'id'   => 'pref2',
				'type' => 'notice_preference',
				'sms'  => true,
			),
			$b
		)
	),
	'owner opt in'
);
$draft = array(
	'id'     => 'r',
	'type'   => 'debt_reminder',
	'target' => 'i',
	'sms'    => true,
);
verify( is_wp_error( $append( $draft, $a ) ), 'member cannot issue reminder' );
$r = $append( $draft, 1, true );
verify( $r['amount'] === 400, 'remaining amount calculated server side' );
verify( $r['sms_outbox']['recipients'] === array( '09120000001' ), 'only consenting matching role' );
verify( is_wp_error( $append( $draft, 1, true ) ), 'daily duplicate rejected' );
verify( ideal_notice_outbox( $history )[0]['count'] === 1, 'outbox count' );
verify( ! isset( ideal_notice_outbox( $history )[0]['recipients'] ), 'phone omitted from display' );
verify( isset( array_column( ideal_notice_view( $building, $history, $a, false ), null, 'id' )['r'] ), 'recipient sees reminder' );
verify( ! isset( array_column( ideal_notice_view( $building, $history, $b, false ), null, 'id' )['r'] ), 'owner excluded' );
echo "Notification contract tests passed.\n";
