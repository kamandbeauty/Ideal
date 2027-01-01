<?php
/**
 * Contract test for the privacy request queue. No network or WordPress database.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
$session    = null;
$options    = array();
$actions    = array();
$can_manage = false;
/**
 * Provide the hook registration used by this isolated contract.
 *
 * @param mixed $hook          Hook name.
 * @param mixed $callback      Callback to invoke.
 * @param mixed $priority      Hook priority.
 * @param mixed $accepted_args Number of accepted arguments.
 * @return bool Result of the fixture operation.
 */
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
	$GLOBALS['actions'][ $hook ] = $callback;
	return true; }
/**
 * Check the capability configured in the fixture.
 *
 * @param mixed $capability Capability to check.
 * @return bool Result of the fixture operation.
 */
function current_user_can( $capability ) {
	return 'manage_options' === $capability && $GLOBALS['can_manage']; }
/**
 * Return a fixture translation without loading WordPress.
 *
 * @param mixed $text Input text.
 * @return string Result of the fixture operation.
 */
function esc_html__( $text ) {
	return $text; }
/**
 * Stop the isolated request with an exception.
 *
 * @param mixed $message Message associated with the operation.
 * @param mixed $title   Error title.
 * @param mixed $args    Additional arguments accepted by the interface.
 * @return void No return value.
 * @throws RuntimeException To stop the isolated request.
 */
function wp_die( $message = '', $title = '', $args = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
	// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only assertion/redirect exception; it is never rendered as HTML.
	throw new RuntimeException( $message ); }
/**
 * Normalize an integer in the fixture.
 *
 * @param mixed $value Value passed to the fixture.
 * @return int Result of the fixture operation.
 */
function absint( $value ) {
	return abs( (int) $value ); }
/**
 * Remove slashes in the fixture.
 *
 * @param mixed $value Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function wp_unslash( $value ) {
	return stripslashes( $value ); }
/**
 * Provide the text sanitizer used by this isolated contract.
 *
 * @param mixed $value Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function sanitize_text_field( $value ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Standalone sanitizer double runs without WordPress APIs.
	return trim( strip_tags( $value ) ); }
/**
 * Verify the synthetic request token in the fixture.
 *
 * @param mixed $action    Expected request token.
 * @param mixed $query_arg Name of the token field.
 * @return void No return value.
 */
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- This is the isolated nonce-verification double; the fixture itself supplies the synthetic POST token. Compare the synthetic POST token exactly in the isolated nonce-verification double.
	if ( ( $_POST[ $query_arg ] ?? '' ) !== $action ) {
		wp_die( 'invalid nonce' ); }
}
/**
 * Build the fixture administrator URL.
 *
 * @param mixed $path   Relative URL path.
 * @param mixed $scheme Requested URL scheme.
 * @return string Result of the fixture operation.
 */
function admin_url( $path = '', $scheme = 'admin' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
	return '/wp-admin/' . $path; }
/**
 * Intercept a redirect in the isolated contract.
 *
 * @param mixed $url           Redirect destination.
 * @param mixed $status        Response status.
 * @param mixed $x_redirect_by Redirect source.
 * @return void No return value.
 * @throws RuntimeException To stop the isolated request.
 */
function wp_safe_redirect( $url, $status = 302, $x_redirect_by = 'WordPress' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
	// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only assertion/redirect exception; it is never rendered as HTML.
	throw new RuntimeException( 'redirect: ' . $url ); }
/**
 * Return the current synthetic session.
 *
 * @return mixed Result of the fixture operation.
 */
function ideal_app_session() {
	return $GLOBALS['session']; }
/**
 * Normalize the fixture phone number.
 *
 * @param mixed $value Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function ideal_phone( $value ) {
	return preg_match( '/^09[0-9]{9}$/D', $value ) ? $value : ''; }
// Match the real REST response shapes rather than using arrays for both branches.
require_once __DIR__ . '/fixtures/shared/class-wp-error.php';
require_once __DIR__ . '/fixtures/wordpress-privacy/class-wp-rest-response.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $message Message associated with the operation.
 * @param mixed $status  Response status.
 * @return WP_Error Result of the fixture operation.
 */
function ideal_fail( $message, $status ) {
	return new WP_Error( 'ideal_error', $message, array( 'status' => $status ) );
}
/**
 * Create the REST response used by this fixture.
 *
 * @param mixed $value Value passed to the fixture.
 * @return WP_REST_Response Result of the fixture operation.
 */
function rest_ensure_response( $value ) {
	return new WP_REST_Response( $value );
}
/**
 * Add an option to the test-only store.
 *
 * @param mixed $key     Fixture storage key.
 * @param mixed $value   Value passed to the fixture.
 * @param mixed ...$args Additional arguments accepted by the interface.
 * @return bool Result of the fixture operation.
 */
function add_option( $key, $value, ...$args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
	if ( isset( $GLOBALS['options'][ $key ] ) ) {
		return false; }
	$GLOBALS['options'][ $key ] = $value;
	return true;
}
/**
 * Retrieve an option from the test double.
 *
 * @param mixed $key Fixture storage key.
 * @return mixed Result of the fixture operation.
 */
function get_option( $key ) {
	return $GLOBALS['options'][ $key ] ?? false; }
/**
 * Update an option in the test-only store.
 *
 * @param mixed $key     Fixture storage key.
 * @param mixed $value   Value passed to the fixture.
 * @param mixed ...$args Additional arguments accepted by the interface.
 * @return bool Result of the fixture operation.
 */
function update_option( $key, $value, ...$args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
	$GLOBALS['options'][ $key ] = $value;
	return true; }
/**
 * Return the current option fixture state.
 *
 * @return array Result of the fixture operation.
 */
function privacy_test_options() {
	return $GLOBALS['options']; }
/**
 * Retrieve a registered fixture callback.
 *
 * @param mixed $name Option name or assertion description.
 * @return mixed Result of the fixture operation.
 */
function privacy_test_hook( $name ) {
	return $GLOBALS['actions'][ $name ]; }
/**
 * Assert a contract condition.
 *
 * @param mixed $condition Condition under test.
 * @param mixed $label     Assertion description.
 * @return void No return value.
 * @throws RuntimeException If the contract assertion fails.
 */
function check( $condition, $label ) {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only assertion/redirect exception; it is never rendered as HTML.
		throw new RuntimeException( $label ); } }
require_once __DIR__ . '/fixtures/wordpress-privacy/class-wp-rest-request.php';
require __DIR__ . '/../wordpress/ideal-core/privacy.php';
/**
 * Return the status of the privacy route response.
 *
 * @param mixed $request Synthetic REST request.
 * @return int Result of the fixture operation.
 */
function privacy_test_status( $request ) {
	$response = ideal_app_privacy_request( $request );
	if ( $response instanceof WP_Error ) {
		check( 'ideal_error' === $response->get_error_code() && '' !== $response->get_error_message(), 'error response includes identifier and message' );
		return $response->get_error_data()['status'];
	}
	return 200;
}
/**
 * Check whether the privacy route saved the request.
 *
 * @param mixed $request Synthetic REST request.
 * @return bool Result of the fixture operation.
 */
function privacy_test_saved( $request ) {
	$response = ideal_app_privacy_request( $request );
	return $response instanceof WP_REST_Response && true === ( $response->get_data()['saved'] ?? false );
}
$request = new WP_REST_Request();
check( 401 === privacy_test_status( $request ), 'anonymous rejected' );
$session                   = array( 'phone' => '09000000001' );
$request->payload['phone'] = '09000000002';
check( 400 === privacy_test_status( $request ) && ! privacy_test_options(), 'cannot submit for someone else' );
unset( $request->payload['phone'] );
check( privacy_test_saved( $request ), 'authenticated request accepted' );
check( privacy_test_saved( $request ) && 1 === count( privacy_test_options() ), 'repeat deduped' );
$first = array_key_first( privacy_test_options() );
check( '09000000001' === privacy_test_options()[ $first ]['phone'], 'verified account identity' );
$session['phone'] = '09000000002';
check( privacy_test_saved( $request ) && 2 === count( privacy_test_options() ), 'distinct accounts separated' );
$GLOBALS['options'][ $first ]['status'] = 'reviewed';
$session['phone']                       = '09000000001';
check( privacy_test_saved( $request ) && 'pending' === privacy_test_options()[ $first ]['status'] && 2 === count( privacy_test_options() ), 'reviewed account can submit again' );
// The list page is read-only and requires administrator capability.
$_GET = array();
check( 1 === ideal_privacy_page_number(), 'default page' );
$_GET['paged'] = '2';
check( 2 === ideal_privacy_page_number(), 'valid page' );
$_GET['paged'] = array( '2' );
check( 1 === ideal_privacy_page_number(), 'array input rejected' );
$_GET['paged'] = str_repeat( '9', 40 );
check( ideal_privacy_page_number() <= intdiv( PHP_INT_MAX, 50 ), 'offset cannot overflow' );

/**
 * Assert that the administrative request stops with the expected message.
 *
 * @param mixed $callback Callback to invoke.
 * @param mixed $message  Message associated with the operation.
 * @return void No return value.
 * @throws RuntimeException If the contract assertion fails.
 */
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
$review        = privacy_test_hook( 'admin_post_ideal_review_privacy' );
$prior_options = privacy_test_options();
$_POST         = array(
	'request_key' => $first,
	'_wpnonce'    => 'ideal_review_privacy_' . $first,
);
expect_admin_stop( $review, 'Access denied.' );
check( privacy_test_options() === $prior_options, 'non-admin cannot change request' );
$can_manage           = true;
$_POST['request_key'] = 'unrelated_option';
expect_admin_stop( $review, 'درخواست نامعتبر است.' );
check( privacy_test_options() === $prior_options, 'malformed key cannot change options' );
$_POST['request_key'] = $first;
unset( $_POST['_wpnonce'] );
expect_admin_stop( $review, 'invalid nonce' );
check( privacy_test_options() === $prior_options, 'missing nonce cannot change request' );
$second            = array_keys( privacy_test_options() )[1];
$_POST['_wpnonce'] = 'ideal_review_privacy_' . $second;
expect_admin_stop( $review, 'invalid nonce' );
check( privacy_test_options() === $prior_options, 'nonce for different request cannot change request' );
$_POST['_wpnonce'] = 'ideal_review_privacy_' . $first;
expect_admin_stop( $review, 'redirect: /wp-admin/tools.php?page=ideal-privacy-requests' );
check( 'reviewed' === privacy_test_options()[ $first ]['status'] && privacy_test_options()[ $second ] === $prior_options[ $second ] && 2 === count( privacy_test_options() ), 'authorized review updates only selected request' );
$reviewed_options = privacy_test_options();
expect_admin_stop( $review, 'redirect: /wp-admin/tools.php?page=ideal-privacy-requests' );
check( privacy_test_options() === $reviewed_options, 'duplicate review is harmless' );
echo "Privacy request and administrator review checks passed.\n";
