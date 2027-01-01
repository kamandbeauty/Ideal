<?php
/**
 * Run: php tests/wordpress-tenancies.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
require_once __DIR__ . '/fixtures/wordpress-tenancies/class-tenancyerror.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $m Fixture error message.
 * @param mixed $s Fixture error status.
 * @return TenancyError Result of the fixture operation.
 */
function ideal_fail( $m, $s = 400 ) {
	return new TenancyError( $m, $s );}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $v Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $v ) {
	return $v instanceof TenancyError;}
/**
 * Normalize the fixture phone number.
 *
 * @param mixed $v Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function ideal_phone( $v ) {
	return is_string( $v ) && preg_match( '/^09[0-9]{9}$/D', $v ) ? $v : '';}
/**
 * Build the fixture site URL.
 *
 * @param mixed $path Relative URL path.
 * @return string Result of the fixture operation.
 */
function home_url( $path ) {
	return 'https://example.test' . $path;}
/**
 * Provide the text sanitizer used by this isolated contract.
 *
 * @param mixed $v Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function sanitize_text_field( $v ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Standalone sanitizer double runs without WordPress APIs.
	return trim( strip_tags( (string) $v ) );}
require __DIR__ . '/../wordpress/ideal-core/cash.php';
require __DIR__ . '/../wordpress/ideal-core/rentals.php';
require __DIR__ . '/../wordpress/ideal-core/spaces.php';
require __DIR__ . '/../wordpress/ideal-core/adjustments.php';
require_once __DIR__ . '/../wordpress/ideal-core/tenancies.php';
/**
 * Assert a contract condition.
 *
 * @param mixed $condition Condition under test.
 * @param mixed $label     Assertion description.
 * @return void No return value.
 * @throws RuntimeException If the contract assertion fails.
 */
function verify( $condition, $label ) {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only assertion/redirect exception; it is never rendered as HTML.
		throw new RuntimeException( $label );
	}}
$a        = 'app:09120000001';
$b        = 'app:09120000002';
$owner    = 'app:09120000003';
$building = array(
	'id'      => 'building',
	'units'   => array( array( 'id' => 'u' ) ),
	'members' => array(
		$a     => array( 'u' => array( 'resident' ) ),
		$owner => array( 'u' => array( 'owner' ) ),
	),
);
$old      = array(
	'id'     => 'old',
	'type'   => 'invoice',
	'unit'   => 'u',
	'role'   => 'resident',
	'amount' => 1000,
);
$history  = array(
	$old,
	array(
		'id'     => 'deposit',
		'type'   => 'advance_deposit',
		'unit'   => 'u',
		'role'   => 'resident',
		'amount' => 300,
	),
);
verify( ideal_tenancy_owns( $building, $old, $a, array( 'u' => array( 'resident' ) ) ), 'legacy resident' );
$change = ideal_tenancy_change(
	array(
		'id'     => 'period1',
		'unit'   => 'u',
		'role'   => 'resident',
		'member' => '09120000002',
	),
	$building,
	$history,
	'2026-12-14'
);
verify( ! is_wp_error( $change ), 'first managed period' );
$building = $change['building'];
verify( ! isset( $building['members'][ $a ] ), 'old membership removed' );
verify( isset( $building['members'][ $owner ] ), 'owner retained' );
verify( isset( $building['invites'][ $b ]['u']['resident'] ), 'explicit pending invitation' );
verify( ! ideal_tenancy_owns( $building, $old, $b, array( 'u' => array( 'resident' ) ) ), 'legacy invoice hidden from replacement' );
$new = array(
	'id'      => 'new',
	'type'    => 'invoice',
	'unit'    => 'u',
	'role'    => 'resident',
	'tenancy' => 'period1',
	'amount'  => 500,
);
verify( ideal_tenancy_owns( $building, $new, $b, array( 'u' => array( 'resident' ) ) ), 'new period access after acceptance' );
verify( ! ideal_tenancy_owns( $building, $new, $a, array( 'u' => array( 'resident' ) ) ), 'wrong person blocked' );
verify( ideal_advance_balance( $history, 'u', 'resident', 'period1' ) === 0, 'new advance balance zero' );
verify( ideal_advance_balance( $history, 'u', 'resident', '' ) === 300, 'legacy balance retained' );
$history[] = $new;
$apply     = ideal_adjustment_entry(
	array(
		'id'     => 'apply',
		'type'   => 'advance_apply',
		'target' => 'new',
		'amount' => 1,
	),
	$building,
	$history,
	1
);
verify( is_wp_error( $apply ), 'legacy credit cannot settle new invoice' );
$end = ideal_tenancy_change(
	array(
		'id'     => 'end',
		'unit'   => 'u',
		'role'   => 'resident',
		'member' => '',
	),
	$building,
	$history,
	'2026-12-15'
);
verify( ! is_wp_error( $end ), 'close period' );
verify( ideal_tenancy_current( $end['building'], 'u', 'resident' ) === null, 'no active period' );
verify( ! isset( $end['building']['members'][ $b ] ), 'access revoked' );
verify( ideal_tenancy_view( $end['building'], $b, false ) === array(), 'former member view empty' );
verify( '2026-12-15' === ideal_tenancy_view( $end['building'], 1, true )[0]['end'], 'manager archive' );
$next = ideal_tenancy_change(
	array(
		'id'     => 'period2',
		'unit'   => 'u',
		'role'   => 'resident',
		'member' => '09120000002',
	),
	$end['building'],
	$history,
	'2026-12-16'
);
verify( ! is_wp_error( $next ), 'returning member new period' );
verify( ! ideal_tenancy_owns( $next['building'], $new, $b, array( 'u' => array( 'resident' ) ) ), 'returning member cannot see prior period' );
echo "Tenancy contract tests passed.\n";

$rent         = array(
	'type'       => 'rental_request',
	'id'         => 'parking-rent',
	'unit'       => 'u',
	'owner_unit' => 'v',
	'role'       => 'resident',
	'start'      => '2025-03-19',
	'end'        => '2025-03-22',
);
$rent_history = array(
	$rent,
	array(
		'type'   => 'rental_approve',
		'target' => 'parking-rent',
	),
);
$cycle        = static function ( $month, $role = 'resident', $rows = array() ) {
	return array(
		'type'   => 'rental_cycle',
		'period' => $month,
		'role'   => $role,
		'rows'   => $rows,
	);
};
$can_replace  = static function ( $event, $today = '2025-04-25' ) use ( $rent_history ) {
	return ideal_tenancy_transition_allowed( array_merge( $rent_history, array( $event ) ), 'u', 'resident', $today );
};
verify( ! $can_replace( $cycle( 'j-1403-12' ) ), 'rental end after Esfand is still unsettled despite the Persian key sorting after Gregorian' );
verify( $can_replace( $cycle( 'j-1404-01' ) ), 'Farvardin closes the earlier rental' );
verify( ! $can_replace( $cycle( 'j-1404-01', 'owner' ) ), 'a different role cannot settle resident rental' );
verify( ! $can_replace( $cycle( 'j-1404-13' ) ), 'malformed cycle does not bypass the settlement gate' );
verify( ! $can_replace( $cycle( 'j-1404-01' ), '2025-03-22' ), 'last rental day itself still blocks replacement' );
verify( $can_replace( $cycle( '2025-03' ) ) && ! $can_replace( $cycle( '2025-02' ) ), 'legacy cycle behavior is preserved' );
verify(
	! $can_replace(
		$cycle(
			'j-1404-01',
			'resident',
			array(
				array(
					'unit'  => 'u',
					'carry' => 200,
				),
			)
		)
	),
	'outstanding carry still blocks replacement'
);
echo "Rental calendar boundary regression checks for tenancy replacement passed.\n";

$valid_close        = $cycle( 'j-1404-01' );
$inconsistent_close = $cycle( 'j-1404-02' ) + array(
	'bounds' => array(
		'start' => '2025-04-21',
		'end'   => '2025-05-20',
	),
);
$end_events         = static function ( $events ) use ( $rent_history ) {
	return ideal_tenancy_transition_allowed( array_merge( $rent_history, $events ), 'u', 'resident', '2025-04-25' );
};
verify( ! $end_events( array( $valid_close, $inconsistent_close ) ), 'valid close cannot hide inconsistent later history' );
verify( ! $end_events( array( $inconsistent_close, $valid_close ) ), 'inconsistent same-role history blocks independently of order' );
verify( $end_events( array( array_replace( $inconsistent_close, array( 'role' => 'owner' ) ), $valid_close ) ), 'other role does not affect a settled resident' );
verify( ideal_tenancy_transition_allowed( array( $inconsistent_close ), 'u', 'resident', '2025-04-25' ), 'no rental to settle does not inspect unrelated cycle dates' );
echo 'Rental settlement history ambiguity checks passed.
';
