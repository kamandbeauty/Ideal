<?php
/**
 * Verify the actual WordPress HTTP response serialization, not REST dispatch alone.
 * Run via wp eval-file on a disposable local installation.
 */
if ( ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() ) {
	throw new RuntimeException( 'Local test environment required.' );
}
$admin = get_user_by( 'login', 'mcp-test-admin' );
if ( ! $admin ) {
	throw new RuntimeException( 'Test admin missing.' );
}
wp_set_current_user( $admin->ID );
$_SERVER['HTTPS']            = 'on';
$_SERVER['REQUEST_METHOD']   = 'POST';
$_SERVER['CONTENT_TYPE']     = 'application/json';
$_SERVER['HTTP_ACCEPT']      = 'application/json, text/event-stream';
$GLOBALS['HTTP_RAW_POST_DATA'] = '{"jsonrpc":"2.0","method":"notifications/initialized"}';
ob_start();
try {
	rest_get_server()->serve_request( '/wp-mcp/v1/mcp' );
} finally {
	$body = ob_get_clean();
}
if ( 202 !== http_response_code() || '' !== $body ) {
	throw new RuntimeException( 'Expected HTTP 202 and an empty notification body.' );
}
echo "OK: WordPress served HTTP 202 with a zero-byte notification body\n";
