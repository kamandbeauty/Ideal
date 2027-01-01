<?php
/**
 * Regression test for manager workspace history and settlement privacy.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ . '/' );

/**
 * Provide the hook registration used by this isolated contract.
 *
 * @param mixed ...$args Additional arguments accepted by the interface.
 * @return void No return value.
 */
function add_action( ...$args ) {}
/**
 * Provide the filter registration used by this isolated contract.
 *
 * @param mixed ...$args Additional arguments accepted by the interface.
 * @return void No return value.
 */
function add_filter( ...$args ) {}
/**
 * Provide the activation hook used by this isolated contract.
 *
 * @param mixed ...$args Additional arguments accepted by the interface.
 * @return void No return value.
 */
function register_activation_hook( ...$args ) {}
/**
 * Create the REST response used by this fixture.
 *
 * @param mixed $value Value passed to the fixture.
 * @return mixed Result of the fixture operation.
 */
function rest_ensure_response( $value ) {
	return $value; }
/**
 * Retrieve an option from the test double.
 *
 * @param mixed $name    Option name or assertion description.
 * @param mixed $fallback Fallback option value.
 * @return mixed Result of the fixture operation.
 */
function get_option( $name, $fallback = false ) {
	return $fallback; }
require_once __DIR__ . '/fixtures/shared/class-wp-error.php';
/**
 * Recognize the fixture error response.
 *
 * @param mixed $value Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }

/**
 * Provide a deterministic, isolated equivalent of the WordPress hash helper.
 *
 * @param string $data Value to namespace in the fixture.
 * @return string Deterministic opaque hash.
 */
function wp_hash( $data ) {
	return hash( 'sha256', 'apartano-fixture-only:' . $data );
}

require __DIR__ . '/../wordpress/ideal-core/ideal-core.php';

// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Install the isolated database double expected by the tested WordPress functions.
$wpdb = new class() {
	/**
	 * Fixture database prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';
	/**
	 * Fixture database error state.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Synthetic accounting rows.
	 *
	 * @var array
	 */
	public $events = array();

	/**
	 * Additional manager identifiers.
	 *
	 * @var array
	 */
	public $additional = array( 'co-manager' );

	/**
	 * Return the synthetic building rows.
	 *
	 * @param mixed $query Database query.
	 * @return array Result of the fixture operation.
	 */
	public function get_results( $query ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
		return array(
			(object) array(
				'id'       => 'building-1',
				// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Serialize deterministic fixture data without loading WordPress.
				'snapshot' => json_encode(
					array(
						'id'                  => 'building-1',
						'app_manager'         => 'manager',
						'additional_managers' => $this->additional,
						'units'               => array(),
						'settlement_iban'     => 'private',
					)
				),
			),
			(object) array(
				'id'       => 'building-2',
				'snapshot' => '{"id":"building-2","app_manager":"other","units":[]}',
			),
		);
	}

	/**
	 * Provide the prepared query interface for the test double.
	 *
	 * @param mixed $query   Database query.
	 * @param mixed ...$args Additional arguments accepted by the interface.
	 * @return string Result of the fixture operation.
	 */
	public function prepare( $query, ...$args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
		return $query;
	}

	/**
	 * Return the synthetic document rows.
	 *
	 * @param mixed $query Database query.
	 * @return array Result of the fixture operation.
	 */
	public function get_col( $query ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Keep the WordPress-compatible or production-compatible signature; this isolated double does not need the argument.
		return $this->events;
	}
};

$invoice = array(
	'type'   => 'invoice',
	'id'     => 'invoice-1',
	'unit'   => 'unit-1',
	'role'   => 'resident',
	'amount' => 1000,
	'title'  => 'Charge',
	'at'     => '2026-12-14T10:00:00Z',
);
$payment = array(
	'type'   => 'payment',
	'id'     => 'payment-1',
	'target' => 'invoice-1',
	'amount' => 500,
	'at'     => '2026-12-14T11:00:00Z',
);
foreach ( array(
	array( array(), array() ),
	array( array( $invoice ), array( $invoice ) ),
	array(
		array(
			$invoice,
			$payment + array( 'settlement_iban' => 'private' ),
			array(
				'type'   => 'settlement',
				'id'     => 'settlement-1',
				'target' => 'payment-1',
				'amount' => 500,
			),
		),
		array( $invoice, $payment ),
	),
) as list( $history, $expected ) ) {
	$wpdb->events = array_map( 'json_encode', $history );
	$workspace    = ideal_member_workspace( 'app:manager' );
	if ( $workspace[0]['events'] !== $expected || isset( $workspace[0]['settlement_iban'] ) ) {
		throw new RuntimeException( 'Unexpected manager history or settlement details exposed.' );
	}
}

echo "PASS manager workspace history and settlement privacy\n";

$manager_reminder_key = ideal_member_workspace( 'app:manager' )[0]['check_reminder_key'];
$workspace            = ideal_member_workspace( 'app:co-manager' );
$again                = ideal_member_workspace( 'app:manager' )[0]['check_reminder_key'];
if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $manager_reminder_key )
	|| $manager_reminder_key === $workspace[0]['check_reminder_key']
	|| $manager_reminder_key !== $again ) {
	throw new RuntimeException( 'Check reminder namespaces must be stable and manager-specific.' );
}

if ( count( $workspace ) !== 1 || 'building-1' !== $workspace[0]['id']
	|| empty( $workspace[0]['canManage'] ) || isset( $workspace[0]['additional_managers'] ) ) {
	throw new RuntimeException( 'Co-manager scope or privacy regression.' );
}

$wpdb->additional = array();
if ( ideal_member_workspace( 'app:co-manager' ) !== array()
	|| count( ideal_member_workspace( 'app:manager' ) ) !== 1 ) {
	throw new RuntimeException( 'Revocation did not preserve the primary manager only.' );
}

echo "PASS co-manager scope, privacy and revocation\n";

$wpdb->events = array( '{broken' );
if ( ! is_wp_error( ideal_member_workspace( 'app:manager' ) ) ) {
	throw new RuntimeException( 'Corrupt ledger must fail closed.' );
}
echo "PASS manager workspace rejects corrupted ledger\n";
