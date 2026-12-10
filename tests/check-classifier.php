<?php
/**
 * Standalone link classification regression tests.
 *
 * @package SerialLite
 */

define( 'ABSPATH', __DIR__ );
/**
 * Register a hook in the test registry.
 *
 * @param string   $hook_name Hook name.
 * @param callable $callback Callback.
 * @param int      $priority Hook priority.
 * @param int      $accepted_args Accepted arguments.
 * @return bool
 */
function add_action( string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	$hooks = $GLOBALS['sl_test_hooks'] ?? array();
	if ( ! is_array( $hooks ) ) {
		$hooks = array();
	}
	$hooks[]                  = array( $hook_name, $callback, $priority, $accepted_args );
	$GLOBALS['sl_test_hooks'] = $hooks;
	return true;
}
/**
 * Register a filter in the test registry.
 *
 * @param string   $hook_name Hook name.
 * @param callable $callback Callback.
 * @param int      $priority Hook priority.
 * @param int      $accepted_args Accepted arguments.
 * @return bool
 */
function add_filter( string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	return add_action( $hook_name, $callback, $priority, $accepted_args );
}
/**
 * Register an activation hook in the test registry.
 *
 * @param string   $file Plugin file.
 * @param callable $callback Callback.
 * @return void
 */
function register_activation_hook( string $file, callable $callback ): void {
	add_action( 'activate_' . basename( $file ), $callback );
}
/**
 * Register a deactivation hook in the test registry.
 *
 * @param string   $file Plugin file.
 * @param callable $callback Callback.
 * @return void
 */
function register_deactivation_hook( string $file, callable $callback ): void {
	add_action( 'deactivate_' . basename( $file ), $callback );
}
require __DIR__ . '/../wordpress/serial-lite/serial-lite.php';
$cases = array( array( 404, 'text/html', '', 'https://example.com/a.mp4', 'bad' ), array( 403, '', '', 'https://example.com/a.mp4', 'bad' ), array( 503, '', '', 'https://example.com/a.mp4', 'suspect' ), array( 206, 'video/mp4', 'xxx', 'https://example.com/a.mp4', 'ok' ), array( 200, 'text/html', '<html>', 'https://example.com/a.mp4', 'bad' ), array( 200, 'application/vnd.apple.mpegurl', '#EXTM3U', 'https://example.com/a.m3u8', 'ok' ), array( 200, 'application/vnd.apple.mpegurl', 'not a playlist', 'https://example.com/a.m3u8', 'bad' ), array( 429, '', '', 'https://example.com/a.mp4', 'suspect' ) );
foreach ( $cases as $c ) {
	$expected = array_pop( $c );
	$actual   = Serial_Lite::classify( ...$c );
	if ( $expected !== $actual ) {
		echo "Link classification assertion failed.\n";
		exit( 1 );
	}
}echo count( $cases ) . " classification tests passed\n";

$payload_cases = array(
	array( 'https://example.com/a%20b.mp4?token=a%2Fb&x=1', true ),
	array( "1,2,https://example.com/a.mp4,\"عنوان, دوم\"\r\n", true ),
	array( "bad\x00input", false ),
	array( "bad\x01input", false ),
	array( "\xC3\x28", false ),
	array( str_repeat( 'a', 262145 ), false ),
	array( '', true ),
);
foreach ( $payload_cases as $payload_case ) {
	$value = serial_lite_validate_payload( $payload_case[0] );
	if ( $payload_case[1] ? $value !== $payload_case[0] : null !== $value ) {
		echo "Form payload validation failed.\n";
		exit( 1 );
	}
}
echo "7 structured input tests passed\n";


$csv_cases = array(
	array( "season,number,url\r\n1,2,https://example.com/a.mp4\r\n", array( array( '1', '2', 'https://example.com/a.mp4' ) ) ),
	array( '1,2,"https://example.com/a%20b.mp4?token=a,b","عنوان, دوم"', array( array( '1', '2', 'https://example.com/a%20b.mp4?token=a,b', 'عنوان, دوم' ) ) ),
	array( "1,2,\"title\ncontinued\",,\"a\"\"b\"\n", array( array( '1', '2', "title\ncontinued", '', 'a"b' ) ) ),
	array( "\xEF\xBB\xBFseason,number,url\n\n1,2,a\n", array( array( '1', '2', 'a' ) ) ),
	array( '1,2,"unterminated', null ),
	array( '1,2,"closed"unexpected', null ),
	array( "1,2,a\n2,3,b\n3,4,c", null ),
	array( " \n,,\r\n", array() ),
);
foreach ( $csv_cases as $csv_case ) {
	if ( serial_lite_parse_csv( $csv_case[0], 2 ) !== $csv_case[1] ) {
		echo "CSV parser assertion failed.\n";
		exit( 1 );
	}
}
echo "8 in-memory CSV tests passed\n";
