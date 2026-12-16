<?php
/**
 * Run with WP-CLI against a disposable localhost WordPress only.
 *
 * @package Apartano
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type()
	|| ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) {
	throw new RuntimeException( 'Refusing to run outside disposable localhost WordPress.' );
}
/**
 * Assert a privacy route integration condition.
 *
 * @param mixed $result  Result under test.
 * @param mixed $message Message associated with the operation.
 * @return void No return value.
 * @throws RuntimeException If the contract assertion fails.
 */
function privacy_assert( $result, $message ) {
	if ( ! $result ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only assertion/redirect exception; it is never rendered as HTML.
		throw new RuntimeException( $message ); }
}
/**
 * Dispatch the privacy route against disposable WordPress.
 *
 * @param mixed $origin Request origin.
 * @param mixed $body   Request payload.
 * @return WP_REST_Response Result of the fixture operation.
 */
function privacy_rest( $origin, $body ) {
	$request = new WP_REST_Request( 'POST', '/ideal/v1/privacy_request' );
	$request->set_header( 'Origin', $origin );
	$request->set_header( 'X-Ideal-App', '1' );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
}
$site  = home_url();
$phone = '09000000019';
$key   = 'ideal_privacy_request_' . hash( 'sha256', $phone );
$body  = array( 'kind' => 'erasure' );
privacy_assert( false === get_option( $key ), 'requires unused fixture account' );
wp_set_current_user( 0 );
unset( $_COOKIE['ideal_session'] );
privacy_assert( 401 === privacy_rest( $site, $body )->get_status(), 'anonymous request denied' );
ideal_account_create( $phone, 'Local QA only' );
$token = bin2hex( random_bytes( 32 ) );
set_transient( 'ideal_s_' . hash( 'sha256', $token ), $phone, 300 );
$_COOKIE['ideal_session'] = $token;
privacy_assert( privacy_rest( 'https://other.invalid', $body )->is_error(), 'cross-site request denied' );
privacy_assert( 400 === privacy_rest( $site, $body + array( 'phone' => '09000000020' ) )->get_status(), 'rejects foreign account input' );
privacy_assert( 200 === privacy_rest( $site, $body )->get_status(), 'intake accepted' );
$saved = get_option( $key );
privacy_assert( array_keys( $saved ) === array( 'phone', 'requested', 'status' ) && 'pending' === $saved['status'] && $phone === $saved['phone'], 'minimal private payload' );
privacy_assert( 200 === privacy_rest( $site, $body )->get_status() && get_option( $key ) === $saved, 'idempotent repeat' );
privacy_assert( (bool) ideal_app_session(), 'request did not delete the account or session' );
echo '7 localhost WordPress privacy route checks passed.', PHP_EOL;
