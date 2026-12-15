<?php
// Contract test for the privacy request queue. No network or WordPress database.
define( 'ABSPATH', __DIR__ );
$session = null;
$options = array();
function add_action( ...$args ) {}
function ideal_app_session() { return $GLOBALS['session']; }
function ideal_phone( $value ) { return preg_match( '/^09[0-9]{9}$/D', $value ) ? $value : ''; }
function ideal_fail( $message, $status ) { return array( 'status' => $status ); }
function rest_ensure_response( $value ) { return $value; }
function add_option( $key, $value, ...$args ) {
	if ( isset( $GLOBALS['options'][ $key ] ) ) { return false; }
	$GLOBALS['options'][ $key ] = $value;
	return true;
}
function get_option( $key ) { return $GLOBALS['options'][ $key ] ?? false; }
function update_option( $key, $value, ...$args ) { $GLOBALS['options'][ $key ] = $value; return true; }
function check( $condition, $label ) { if ( ! $condition ) { throw new RuntimeException( $label ); } }
class Request {
	public $payload = array( 'kind' => 'erasure' );
	public function get_json_params() { return $this->payload; }
}
require __DIR__ . '/../wordpress/ideal-core/privacy.php';
$request = new Request();
check( 401 === ideal_app_privacy_request( $request )['status'], 'anonymous rejected' );
$session = array( 'phone' => '09000000001' );
$request->payload['phone'] = '09000000002';
check( 400 === ideal_app_privacy_request( $request )['status'] && ! $options, 'cannot submit for someone else' );
unset( $request->payload['phone'] );
check( ideal_app_privacy_request( $request )['saved'], 'authenticated request accepted' );
check( ideal_app_privacy_request( $request )['saved'] && 1 === count( $options ), 'repeat deduped' );
$first = array_key_first( $options );
check( '09000000001' === $options[$first]['phone'], 'verified account identity' );
$session['phone'] = '09000000002';
check( ideal_app_privacy_request( $request )['saved'] && 2 === count( $options ), 'distinct accounts separated' );
$options[$first]['status'] = 'reviewed';
$session['phone'] = '09000000001';
check( ideal_app_privacy_request( $request )['saved'] && 'pending' === $options[$first]['status'] && 2 === count( $options ), 'reviewed account can submit again' );
echo "7 privacy-request checks passed.\n";
