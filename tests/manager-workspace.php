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

	public function get_results( $query ) {
		return array( (object) array(
			'id' => 'building-1',
			'snapshot' => '{"app_manager":"manager","units":[],"settlement_iban":"private"}',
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
