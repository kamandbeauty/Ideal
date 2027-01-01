<?php
/**
 * Test-only Bale transport for disposable, local WordPress HTTP integration.
 *
 * Never install this fixture on a real site or include it in the plugin ZIP.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

if ( 'local' !== wp_get_environment_type()
	|| ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true )
	|| ! getenv( 'APARTANO_QA_OTP_FILE' ) ) {
	return;
}
add_filter(
	'pre_option_ideal_bale_settings',
	static function () {
		return array(
			'key' => 'local-test-only',
			'bot' => 1,
		);
	}
);
add_filter(
	'pre_http_request',
	static function ( $preempt, $args, $url ) {
		if ( 'https://safir.bale.ai/api/v3/send_message' !== $url ) {
			return new WP_Error( 'qa_network_blocked', 'External transport disabled in local OTP fixture.' );
		}
		$body  = json_decode( $args['body'] ?? '', true );
		$phone = $body['phone_number'] ?? '';
		$code  = $body['message_data']['otp_message']['otp'] ?? '';
		if ( ! is_string( $phone ) || ! preg_match( '/^98[0-9]{10}$/D', $phone ) || ! is_string( $code ) || ! preg_match( '/^[0-9]{6}$/D', $code ) ) {
			return new WP_Error( 'qa_invalid_send', 'Invalid fixture delivery.' );
		}
		// The privately created file is outside the WordPress document root.
		// No code, phone, cookie or provider payload is printed in CI logs.
		$path    = getenv( 'APARTANO_QA_OTP_FILE' );
		$payload = wp_json_encode(
			array(
				'phone' => '0' . substr( $phone, 2 ),
				'code'  => $code,
			)
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write the synthetic OTP into a private disposable CI fixture only.
		if ( ! is_string( $path ) || ! is_string( $payload ) || false === file_put_contents( $path, $payload, LOCK_EX ) ) {
			return new WP_Error( 'qa_capture_failed', 'Local fixture delivery failed.' );
		}
		return array(
			'headers'  => array(),
			'body'     => '{"message_id":"local-fixture"}',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);
