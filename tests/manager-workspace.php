<?php
/**
 * Regression test for manager workspace history and settlement privacy.
 */

define( 'ABSPATH', __DIR__ . '/' );

function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function register_activation_hook( ...$args ) {}
function rest_ensure_response( $value ) { return $value; }
function get_option( $name, $default = false ) { return $default; }

require __DIR__ . '/../wordpress/ideal-core/ideal-core.php';

$wpdb = new class() {
	public $prefix = 'wp_';
	public $last_error = '';
	public $events = array();

	public $additional = array( 'co-manager' );

	public function get_results( $query ) {
		return array( (object) array(
			'id' => 'building-1',
			'snapshot' => json_encode( array(
				'id' => 'building-1',
				'app_manager' => 'manager',
				'additional_managers' => $this->additional,
				'units' => array(),
				'settlement_iban' => 'private',
			) ),
		), (object) array(
			'id' => 'building-2',
			'snapshot' => '{"id":"building-2","app_manager":"other","units":[]}',
		) );
	}

	public function prepare( $query, $id ) {
		return $query;
	}

	public function get_col( $query ) {
		return $this->events;
	}
};

$invoice = array( 'type' => 'invoice', 'id' => 'invoice-1' );
$payment = array( 'type' => 'payment', 'id' => 'payment-1' );
foreach ( array(
	array( array(), array() ),
	array( array( $invoice ), array( $invoice ) ),
	array(
		array( $invoice, $payment + array( 'settlement_iban' => 'private' ), array( 'type' => 'settlement' ) ),
		array( $invoice, $payment ),
	),
) as list( $history, $expected ) ) {
	$wpdb->events = array_map( 'json_encode', $history );
	$workspace = ideal_member_workspace( 'app:manager' );
	if ( $workspace[0]['events'] !== $expected || isset( $workspace[0]['settlement_iban'] ) ) {
		throw new RuntimeException( 'Unexpected manager history or settlement details exposed.' );
	}
}

echo "PASS manager workspace history and settlement privacy\n";

$workspace = ideal_member_workspace( 'app:co-manager' );
if ( count( $workspace ) !== 1 || $workspace[0]['id'] !== 'building-1'
	|| empty( $workspace[0]['canManage'] ) || isset( $workspace[0]['additional_managers'] ) ) {
	throw new RuntimeException( 'Co-manager scope or privacy regression.' );
}

$wpdb->additional = array();
if ( ideal_member_workspace( 'app:co-manager' ) !== array()
	|| count( ideal_member_workspace( 'app:manager' ) ) !== 1 ) {
	throw new RuntimeException( 'Revocation did not preserve the primary manager only.' );
}

echo "PASS co-manager scope, privacy and revocation\n";
