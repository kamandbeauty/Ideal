<?php
// Contract test for the privacy request queue. No network or WordPress database.
define( 'ABSPATH', __DIR__ );
$session = null;
$options = array();
$actions = array();
$can_manage = false;
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) { $GLOBALS['actions'][ $hook ] = $callback; return true; }
function current_user_can( $capability ) { return 'manage_options' === $capability && $GLOBALS['can_manage']; }
function esc_html__( $text ) { return $text; }
function wp_die( $message = '', $title = '', $args = array() ) { throw new RuntimeException( $message ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_unslash( $value ) { return stripslashes( $value ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
	if ( $action !== ( $_POST[$query_arg] ?? '' ) ) { wp_die( 'invalid nonce' ); }
}
function admin_url( $path = '', $scheme = 'admin' ) { return '/wp-admin/' . $path; }
function wp_safe_redirect( $url, $status = 302, $x_redirect_by = 'WordPress' ) { throw new RuntimeException( 'redirect: ' . $url ); }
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
function privacy_test_options() { return $GLOBALS['options']; }
function privacy_test_hook( $name ) { return $GLOBALS['actions'][ $name ]; }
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
check( 400 === ideal_app_privacy_request( $request )['status'] && ! privacy_test_options(), 'cannot submit for someone else' );
unset( $request->payload['phone'] );
check( ideal_app_privacy_request( $request )['saved'], 'authenticated request accepted' );
check( ideal_app_privacy_request( $request )['saved'] && 1 === count( privacy_test_options() ), 'repeat deduped' );
$first = array_key_first( privacy_test_options() );
check( '09000000001' === privacy_test_options()[$first]['phone'], 'verified account identity' );
$session['phone'] = '09000000002';
check( ideal_app_privacy_request( $request )['saved'] && 2 === count( privacy_test_options() ), 'distinct accounts separated' );
$GLOBALS['options'][$first]['status'] = 'reviewed';
$session['phone'] = '09000000001';
check( ideal_app_privacy_request( $request )['saved'] && 'pending' === privacy_test_options()[$first]['status'] && 2 === count( privacy_test_options() ), 'reviewed account can submit again' );
// The list page is read-only and requires administrator capability.
$_GET = array();
check( 1 === ideal_privacy_page_number(), 'default page' );
$_GET['paged'] = '2';
check( 2 === ideal_privacy_page_number(), 'valid page' );
$_GET['paged'] = array( '2' );
check( 1 === ideal_privacy_page_number(), 'array input rejected' );
$_GET['paged'] = str_repeat( '9', 40 );
check( ideal_privacy_page_number() <= intdiv( PHP_INT_MAX, 50 ), 'offset cannot overflow' );

function expect_admin_stop( $callback, $message ) {
	try {
		$callback();
	} catch ( RuntimeException $error ) {
		check( $message === $error->getMessage(), 'expected stop: ' . $message );
		return;
	}
	throw new RuntimeException( 'administrator guard did not stop request' );
}
expect_admin_stop( 'ideal_privacy_admin_page', 'Access denied.' );
$review = privacy_test_hook( 'admin_post_ideal_review_privacy' );
$prior_options = privacy_test_options();
$_POST = array( 'request_key' => $first, '_wpnonce' => 'ideal_review_privacy_' . $first );
expect_admin_stop( $review, 'Access denied.' );
check( $prior_options === privacy_test_options(), 'non-admin cannot change request' );
$can_manage = true;
$_POST['request_key'] = 'unrelated_option';
expect_admin_stop( $review, 'درخواست نامعتبر است.' );
check( $prior_options === privacy_test_options(), 'malformed key cannot change options' );
$_POST['request_key'] = $first;
unset( $_POST['_wpnonce'] );
expect_admin_stop( $review, 'invalid nonce' );
check( $prior_options === privacy_test_options(), 'missing nonce cannot change request' );
$second = array_keys( privacy_test_options() )[1];
$_POST['_wpnonce'] = 'ideal_review_privacy_' . $second;
expect_admin_stop( $review, 'invalid nonce' );
check( $prior_options === privacy_test_options(), 'nonce for different request cannot change request' );
$_POST['_wpnonce'] = 'ideal_review_privacy_' . $first;
expect_admin_stop( $review, 'redirect: /wp-admin/tools.php?page=ideal-privacy-requests' );
check( 'reviewed' === privacy_test_options()[$first]['status'] && $prior_options[$second] === privacy_test_options()[$second] && 2 === count( privacy_test_options() ), 'authorized review updates only selected request' );
$reviewed_options = privacy_test_options();
expect_admin_stop( $review, 'redirect: /wp-admin/tools.php?page=ideal-privacy-requests' );
check( $reviewed_options === privacy_test_options(), 'duplicate review is harmless' );
echo "Privacy request and administrator review checks passed.\n";
