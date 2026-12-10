<?php
/**
 * Standalone link classification regression tests.
 *
 * @package SerialLite
 */

define( 'ABSPATH', __DIR__ );function add_action( ...$a ) {}function add_filter( ...$a ) {}function register_activation_hook( ...$a ) {}function register_deactivation_hook( ...$a ) {}
require __DIR__ . '/../wordpress/serial-lite/serial-lite.php';
$cases = array( array( 404, 'text/html', '', 'https://example.com/a.mp4', 'bad' ), array( 403, '', '', 'https://example.com/a.mp4', 'bad' ), array( 503, '', '', 'https://example.com/a.mp4', 'suspect' ), array( 206, 'video/mp4', 'xxx', 'https://example.com/a.mp4', 'ok' ), array( 200, 'text/html', '<html>', 'https://example.com/a.mp4', 'bad' ), array( 200, 'application/vnd.apple.mpegurl', '#EXTM3U', 'https://example.com/a.m3u8', 'ok' ), array( 200, 'application/vnd.apple.mpegurl', 'not a playlist', 'https://example.com/a.m3u8', 'bad' ), array( 429, '', '', 'https://example.com/a.mp4', 'suspect' ) );
foreach ( $cases as $c ) {
	$expected = array_pop( $c );
	$actual   = Serial_Lite::classify( ...$c );
	if ( $expected !== $actual ) {
		fwrite( STDERR, "Expected $expected, got $actual\n" );
		exit( 1 );
	}
}echo count( $cases ) . " classification tests passed\n";
