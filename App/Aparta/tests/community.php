<?php
/**
 * Standalone community regression contract.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
/**
 * Encode the fixture value without loading WordPress.
 *
 * @param mixed $value Value passed to the fixture.
 * @param mixed $flags JSON encoding flags.
 * @param mixed $depth JSON encoding depth.
 * @return string|false Result of the fixture operation.
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Serialize deterministic fixture data without loading WordPress.
	return json_encode( $value, $flags, $depth );
}
/**
 * Provide the hook registration used by this isolated contract.
 *
 * @param mixed ...$args Additional arguments accepted by the interface.
 * @return void No return value.
 */
function add_action( ...$args ) {}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $value Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $value ) {
	return $value instanceof RuntimeException; }
/**
 * Provide the text sanitizer used by this isolated contract.
 *
 * @param mixed $text Input text.
 * @return string Result of the fixture operation.
 */
function sanitize_text_field( $text ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Standalone sanitizer double runs without WordPress APIs.
	return trim( strip_tags( $text ) ); }
/**
 * Provide the textarea sanitizer used by this isolated contract.
 *
 * @param mixed $text Input text.
 * @return string Result of the fixture operation.
 */
function sanitize_textarea_field( $text ) {
	return sanitize_text_field( $text ); }
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $message Message associated with the operation.
 * @param mixed $status  Response status.
 * @return RuntimeException Result of the fixture operation.
 */
function ideal_fail( $message, $status = 400 ) {
	return new RuntimeException( $message, $status ); }
/**
 * Generate a deterministic fixture identifier.
 *
 * @return string Result of the fixture operation.
 */
function wp_generate_uuid4() {
	static $count = 0;
	return 'unit-' . ( ++$count ); }
require dirname( __DIR__ ) . '/wordpress/ideal-core/community.php';

$building = array(
	'units'  => array(
		array(
			'id'     => 'existing',
			'number' => '01',
			'floor'  => 'f',
		),
	),
	'floors' => array( array( 'id' => 'f' ) ),
);
$ok       = ideal_bulk_units(
	$building,
	'f',
	array(
		array(
			'number' => '02',
			'area'   => 70,
		),
		array(
			'number' => '3',
			'area'   => 90,
		),
	)
);
if ( count( $ok ) !== 3 || '2' !== $ok[1]['number'] || 'f' !== $ok[1]['floor'] ) {
	throw new Exception( 'bulk insert' );
}
foreach ( array(
	array(
		array(
			'number' => '2',
			'area'   => 70,
		),
		array(
			'number' => '001',
			'area'   => 90,
		),
	),
	array(
		array(
			'number' => '2',
			'area'   => 70,
		),
		array(
			'number' => '02',
			'area'   => 90,
		),
	),
	array(
		array(
			'number' => '2',
			'area'   => 0,
		),
	),
) as $rows ) {
	if ( ! ideal_bulk_units( $building, 'f', $rows ) instanceof RuntimeException ) {
		throw new Exception( 'bulk validation' );
	}
}
$entry = ideal_community_entry(
	array(
		'id'    => 'a',
		'type'  => 'rule',
		'title' => 'قانون',
		'body'  => '<b>متن</b>',
	),
	42
);
if ( 'متن' !== $entry['body'] || 42 !== $entry['actor'] ) {
	throw new Exception( 'community record' );
}
if ( ! ideal_community_entry(
	array(
		'type'  => 'announcement',
		'title' => 'عنوان',
		'body'  => array(),
	),
	42
) instanceof RuntimeException ) {
	throw new Exception( 'invalid body' );
}
echo "PASS community and bulk units\n";

$polls = ideal_poll_update(
	array(),
	array(
		'type'  => 'poll_create',
		'id'    => 'p',
		'title' => 'رنگ',
		'body'  => "آبی\nسبز",
	),
	true,
	array()
);
$polls = ideal_poll_update(
	$polls,
	array(
		'type'   => 'poll_vote',
		'target' => 'p',
		'unit'   => 'u1',
		'choice' => 0,
	),
	false,
	array( 'u1' => array( 'owner' ) )
);
$view  = ideal_poll_views(
	$polls,
	array(
		'u1' => array( 'resident' ),
		'u2' => array( 'resident' ),
	)
)[0];
if ( isset( $view['votes'] ) || isset( $view['counts'] ) || array( 'u2' ) !== $view['eligible'] ) {
	throw new Exception( 'hidden ballots' );
}
if ( ! ideal_poll_update(
	$polls,
	array(
		'type'   => 'poll_vote',
		'target' => 'p',
		'unit'   => 'u1',
		'choice' => 1,
	),
	false,
	array( 'u1' => array( 'resident' ) )
) instanceof RuntimeException ) {
	throw new Exception( 'duplicate vote' );
}
if ( ! ideal_poll_update(
	$polls,
	array(
		'type'   => 'poll_publish',
		'target' => 'p',
	),
	false,
	array()
) instanceof RuntimeException ) {
	throw new Exception( 'publish permission' );
}
$closed = ideal_poll_update(
	$polls,
	array(
		'type'   => 'poll_publish',
		'target' => 'p',
	),
	true,
	array()
);
if ( array( 1, 0 ) !== ideal_poll_views( $closed )[0]['counts'] ) {
	throw new Exception( 'poll counts' );
}
echo "PASS anonymous poll\n";
