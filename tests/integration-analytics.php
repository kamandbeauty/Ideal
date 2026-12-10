<?php
/**
 * Analytics integration regression on an isolated WordPress installation.
 *
 * @package SerialLite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fail the integration run if a condition is false.
 *
 * @param bool   $condition Assertion.
 * @param string $message Error description.
 * @return void
 */
function serial_lite_integration_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$admin = get_user_by( 'login', 'ci_admin' );
if ( ! $admin instanceof WP_User ) {
	throw new RuntimeException( 'CI administrator missing.' );
}
wp_set_current_user( $admin->ID );
serial_lite_integration_assert( current_user_can( 'manage_options' ), 'CI administrator lacks permissions.' );
Serial_Lite_Stats::install();
serial_lite_integration_assert( '2' === get_option( 'sl_stats_schema' ), 'Daily archive schema was not installed.' );

/**
 * WordPress test database.
 *
 * @var wpdb $wpdb
 */
global $wpdb;
$app = wp_insert_post(
	array(
		'post_type'   => Serial_Lite::APP,
		'post_status' => 'publish',
		'post_title'  => 'Analytics test',
	),
	true
);
if ( is_wp_error( $app ) ) {
	throw new RuntimeException( 'Cannot create test application.' );
}
$ep = wp_insert_post(
	array(
		'post_type'   => Serial_Lite::EP,
		'post_status' => 'publish',
		'post_title'  => 'Episode one',
		'meta_input'  => array(
			'_sl_app'    => $app,
			'_sl_season' => 2,
			'_sl_number' => 1,
		),
	),
	true
);
if ( is_wp_error( $ep ) ) {
	throw new RuntimeException( 'Cannot create test episode.' );
}
$today = gmdate( 'Y-m-d' );
$old   = gmdate( 'Y-m-d', time() - 100 * DAY_IN_SECONDS );
$table = Serial_Lite_Stats::table();
foreach ( array( $old, $old, $today ) as $day ) {
	$result = $wpdb->insert(
		$table,
		array(
			'session_id' => wp_generate_uuid4(),
			'app_id'     => $app,
			'episode_id' => $ep,
			'day'        => $day,
			'started'    => time(),
			'last_seq'   => 1,
			'watch_ms'   => 60000,
			'errors'     => 1,
			'fallbacks'  => 0,
			'completed'  => 1,
		)
	);
	serial_lite_integration_assert( false !== $result, 'Cannot seed test session.' );
}
Serial_Lite_Stats::cleanup();
Serial_Lite_Stats::cleanup();
$raw_count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE app_id=%d', $table, $app ) );
serial_lite_integration_assert( is_numeric( $raw_count ) && 1 === (int) $raw_count, 'Expired sessions were not transferred exactly once.' );
$archive_count = $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(attempts) FROM %i WHERE app_id=%d', $wpdb->prefix . 'sl_play_daily', $app ) );
serial_lite_integration_assert( is_numeric( $archive_count ) && 2 === (int) $archive_count, 'Daily archive lost or duplicated sessions.' );
$method = new ReflectionMethod( Serial_Lite_Stats::class, 'report' );
$method->setAccessible( true );
$year = $method->invoke( null, gmdate( 'Y-m-d', time() - 364 * DAY_IN_SECONDS ), $today, $app, 2, $ep, 365 );
serial_lite_integration_assert( is_array( $year ) && isset( $year['summary'] ) && is_array( $year['summary'] ) && 3 === ( $year['summary']['attempts'] ?? null ) && 180000 === ( $year['summary']['watch_ms'] ?? null ), 'Annual report did not combine live and archived totals.' );
$week = $method->invoke( null, gmdate( 'Y-m-d', time() - 6 * DAY_IN_SECONDS ), $today, $app, 2, $ep, 7 );
serial_lite_integration_assert( is_array( $week ) && isset( $week['summary'] ) && is_array( $week['summary'] ) && 1 === ( $week['summary']['attempts'] ?? null ), 'Weekly report included expired dates.' );
$other = $method->invoke( null, gmdate( 'Y-m-d', time() - 364 * DAY_IN_SECONDS ), $today, $app, 3, $ep, 365 );
serial_lite_integration_assert( is_array( $other ) && isset( $other['summary'] ) && is_array( $other['summary'] ) && 0 === ( $other['summary']['attempts'] ?? null ), 'Season filter did not exclude other seasons.' );
echo "Annual archive, repeat cleanup, weekly totals and season filters passed.\n";
