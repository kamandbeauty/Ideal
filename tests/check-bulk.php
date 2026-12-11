<?php
/**
 * Standalone hostname replacement regression tests.
 *
 * @package SerialLite
 */

define( 'ABSPATH', __DIR__ );
/**
 * Mimic WordPress URL parsing for standalone tests.
 *
 * @param string $u URL.
 * @param int    $component URL component.
 * @return array<string, int|string>|string|int|false|null
 */
function wp_parse_url( string $u, int $component = -1 ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Standalone test stub for wp_parse_url().
	return parse_url( $u, $component );
}
require __DIR__ . '/../wordpress/serial-lite/includes/class-serial-lite-admin-tools.php';
$cases = array(
	array( 'https://old.example.com/a.mp4?token=abc#t', 'https://new.example.com/a.mp4?token=abc#t' ),
	array( 'https://OLD.EXAMPLE.COM:443/a.m3u8', 'https://new.example.com:443/a.m3u8' ),
	array( 'https://old.example.com.evil.example/a.mp4', 'https://old.example.com.evil.example/a.mp4' ),
	array( 'https://another.example.com/old.example.com', 'https://another.example.com/old.example.com' ),
	array( 'https://user@old.example.com/a.mp4', 'https://user@old.example.com/a.mp4' ),
	array( 'http://old.example.com/a.mp4', 'http://old.example.com/a.mp4' ),
);
foreach ( $cases as [$url, $expected] ) {
	if ( Serial_Lite_Admin_Tools::host_replace( $url, 'old.example.com', 'new.example.com' ) !== $expected ) {
		echo "Host replacement assertion failed\n";
		exit( 1 );}
}
foreach ( array( 'old.example.com', 'sub.new-example.com' ) as $host ) {
	if ( ! Serial_Lite_Admin_Tools::valid_host( $host ) ) {
		exit( 1 );
	}
}
foreach ( array( 'localhost', '127.0.0.1', 'https://example.com', 'example.com/path', '-bad.example.com' ) as $host ) {
	if ( Serial_Lite_Admin_Tools::valid_host( $host ) ) {
		exit( 1 );
	}
}
echo "13 bulk host tests passed\n";

require __DIR__ . '/../wordpress/serial-lite/includes/class-serial-lite.php';
$quality_input = "480|https://example.com/480.mp4\n720|https://example.com/720.mp4\n1080|https://example.com/1080.mp4\n1080HQ|https://example.com/hq.mp4\nBluRay|https://example.com/bluray.mp4\nunknown|https://example.com/unknown.mp4\n2160|http://example.com/invalid.mp4";
$quality_expected = array(
	480        => 'https://example.com/480.mp4',
	720        => 'https://example.com/720.mp4',
	1080       => 'https://example.com/1080.mp4',
	'1080hq'   => 'https://example.com/hq.mp4',
	'bluray'   => 'https://example.com/bluray.mp4',
);
if ( Serial_Lite::quality_no_dns( $quality_input ) !== $quality_expected || '1080p HQ' !== Serial_Lite::label( 'q1080hq' ) || 'BluRay' !== Serial_Lite::label( 'qbluray' ) || '720p' !== Serial_Lite::label( 'q720' ) ) {
	echo "Extended quality regression failed\n";
	exit( 1 );
}
echo "Extended quality regression passed\n";
