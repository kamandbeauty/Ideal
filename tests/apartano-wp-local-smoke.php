<?php
/**
 * Run only with WP-CLI against a fresh, disposable local WordPress database.
 *
 * @package Apartano
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type()
	|| ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) {
	throw new RuntimeException( 'Refusing to run outside disposable localhost WordPress.' );
}
global $wpdb;
/**
 * Assert a disposable WordPress integration condition.
 *
 * @param mixed $condition Condition under test.
 * @param mixed $name      Option name or assertion description.
 * @return void No return value.
 * @throws RuntimeException If the contract assertion fails.
 */
function check_qa( $condition, $name ) {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only assertion/redirect exception; it is never rendered as HTML.
		throw new RuntimeException( $name );
	}}
/**
 * Authenticate a synthetic manager in disposable WordPress.
 *
 * @param mixed $i Synthetic account index.
 * @return mixed Result of the fixture operation.
 */
function as_manager_qa( $i ) {
	wp_set_current_user( 0 );
	$phone = '0900000000' . $i;
	ideal_account_create( $phone, 'QA manager ' . $i );
	$token = bin2hex( random_bytes( 32 ) );
	set_transient( 'ideal_s_' . hash( 'sha256', $token ), $phone, 300 );
	$_COOKIE['ideal_session'] = $token;
}
/**
 * Dispatch a REST request against disposable WordPress.
 *
 * @param mixed $method HTTP method.
 * @param mixed $body   Request payload.
 * @param array $query  Optional query parameters.
 * @return WP_REST_Response Result of the fixture operation.
 */
function rest_qa( $method, $body = null, $query = array() ) {
	$req = new WP_REST_Request( $method, '/ideal/v1/workspace' );
	$req->set_header( 'X-Ideal-App', '1' );
	$req->set_header( 'Origin', rtrim( home_url( '/' ), '/' ) );
	$req->set_header( 'Content-Type', 'application/json' );
	$req->set_query_params( $query );
	if ( null !== $body ) {
		$req->set_body( wp_json_encode( $body ) );
	}
	return rest_do_request( $req );
}
/**
 * Dispatch a successful workspace mutation and assert its response.
 *
 * @param mixed $body Request payload.
 * @return mixed Result of the fixture operation.
 */
function ok_qa( $body ) {
	$r = rest_qa( 'POST', $body );
	check_qa( $r->get_status() === 200, $body['type'] . ': ' . wp_json_encode( $r->get_data(), JSON_UNESCAPED_UNICODE ) );
}
$fixture_path = getenv( 'APARTANO_QA_RECEIPT_FIXTURE' );
if ( '1' === getenv( 'APARTANO_QA_VERIFY_RECEIPT' ) ) {
	check_qa( $fixture_path && is_readable( $fixture_path ), 'receipt fixture is available' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read a local disposable CI fixture file, not a remote URL.
	$fixture = json_decode( file_get_contents( $fixture_path ), true, 512, JSON_THROW_ON_ERROR );
	$request = array(
		'type'     => 'attachment_read',
		'id'       => wp_generate_uuid4(),
		'building' => $fixture['building'],
		'target'   => $fixture['target'],
	);
	foreach ( array( 3, 1 ) as $actor ) {
		as_manager_qa( $actor );
		$response = rest_qa( 'POST', $request );
		$image    = $response->get_data()['image'] ?? '';
		check_qa( 200 === $response->get_status() && hash( 'sha256', $image ) === $fixture['sha256'], 'authorized owner and manager get the original receipt image' );
	}
	as_manager_qa( 2 );
	check_qa( in_array( rest_qa( 'POST', $request )->get_status(), array( 403, 404 ), true ), 'foreign manager cannot read the restored receipt image' );
	echo 'Receipt REST preview preserves image bytes and building access.', PHP_EOL;
	if ( '1' === getenv( 'APARTANO_QA_POPULATED_RESTORE' ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify the active connection before any replay probes.
		$restore_database = $wpdb->get_var( 'SELECT DATABASE()' );
		check_qa( 1 === preg_match( '/^apartano_archive_ci_[a-f0-9]{16}$/D', (string) $restore_database ), 'requires an isolated archive restore' );
		$probe = get_option( 'apartano_qa_archive_probe' );
		check_qa( is_array( $probe ) && $fixture['building'] === $probe['building'], 'restored probe belongs to the expected building' );
		check_qa( null !== ideal_archived_receipt( $probe['building'], $probe['id'] ), 'old request survived in the archive' );
		as_manager_qa( 1 );
		$before_restore = rest_qa( 'GET' )->get_data()[0];
		check_qa( 'QA private issuer 178' === $before_restore['print_profile']['issuer'], 'latest issuer survived restore' );
		check_qa( 128 === count( $before_restore['structure_receipts'] ) && ! in_array( $probe['id'], array_column( $before_restore['structure_receipts'], 'id' ), true ), 'probe is outside the restored working window' );
		ok_qa( $probe );
		$probe['issuer'] = 'QA conflicting restored edit';
		check_qa( 409 === rest_qa( 'POST', $probe )->get_status(), 'restored archive rejects conflicting edits' );
		$after_restore = rest_qa( 'GET' )->get_data()[0];
		check_qa( $before_restore['print_profile'] === $after_restore['print_profile'] && $before_restore['structure_receipts'] === $after_restore['structure_receipts'], 'replay leaves profile and receipts unchanged' );
		wp_set_current_user( 1 );
		ob_start();
		ideal_directory_archive( $probe['building'], 0 );
		$first_page = ob_get_clean();
		check_qa( 1 === preg_match( '/archive=([0-9]+)/', $first_page, $cursor ), 'restored archive has multiple pages' );
		ob_start();
		ideal_directory_archive( $probe['building'], (int) $cursor[1] );
		$second_page = ob_get_clean();
		check_qa( str_contains( $second_page, $probe['id'] ) && ! str_contains( $first_page, $probe['id'] ), 'restored archive preserves the request at the page boundary' );
		echo 'Populated archive restore: exact replay, conflict, private image access and pagination passed.', PHP_EOL;
		return;
	}
	// The candidate must honor the exact building key while retaining role
	// authorization on the upgraded and independently restored database.
	$scope = array(
		'view_building' => $fixture['building'],
		'view_role'     => 'manager',
	);
	as_manager_qa( 1 );
	$scoped = rest_qa( 'GET', null, $scope );
	$data   = $scoped->get_data();
	check_qa( 200 === $scoped->get_status() && 1 === count( $data ) && $fixture['building'] === $data[0]['id'] && true === $data[0]['canManage'] && 5 === count( $data[0]['units'] ), 'scoped manager receives exactly the authorized building' );
	as_manager_qa( 2 );
	check_qa( 403 === rest_qa( 'GET', null, $scope )->get_status(), 'foreign manager cannot read the selected building' );
	as_manager_qa( 3 );
	check_qa( 403 === rest_qa( 'GET', null, $scope )->get_status(), 'owner cannot select manager view' );
	$scope['view_role'] = 'owner';

	$scoped = rest_qa( 'GET', null, $scope );
	$data   = $scoped->get_data();
	check_qa( 200 === $scoped->get_status() && 1 === count( $data ) && $fixture['building'] === $data[0]['id'] && false === $data[0]['canManage'] && 1 === count( $data[0]['units'] ), 'scoped owner receives only the assigned unit' );
	$owner_unit_id  = $data[0]['units'][0]['id'];
	$owner_invoices = array_filter( $data[0]['events'], static fn( $event ) => 'invoice' === $event['type'] );
	check_qa( ! empty( $owner_invoices ) && array( 'owner' ) === array_values( array_unique( array_column( $owner_invoices, 'role' ) ) ), 'owner sees only owner invoices in scoped view' );
	as_manager_qa( 4 );
	$scope['view_role'] = 'resident';
	check_qa( 403 === rest_qa( 'GET', null, $scope )->get_status(), 'revoked resident cannot read a scoped workspace' );
	as_manager_qa( 1 );
	$scope = array(
		'view_building' => wp_generate_uuid4(),
		'view_role'     => 'manager',
	);
	check_qa( 403 === rest_qa( 'GET', null, $scope )->get_status(), 'unknown building does not expose a workspace' );
	echo 'Scoped reads preserve manager/owner isolation, revoked access and missing-building denial.', PHP_EOL;
	// Exercise the candidate-only metadata mutation after each upgrade/restore.
	as_manager_qa( 1 );
	$scope = array(
		'view_building' => $fixture['building'],
		'view_role'     => 'manager',
	);

	$before_rename = rest_qa( 'GET', null, $scope )->get_data()[0];
	$rename        = array(
		'type'           => 'building_save',
		'building'       => $fixture['building'],
		'target'         => $fixture['building'],
		'id'             => wp_generate_uuid4(),
		'view_role'      => 'manager',
		'title'          => 'QA renamed building',
		'previous_title' => $before_rename['name'],
	);
	as_manager_qa( 2 );
	check_qa( 403 === rest_qa( 'POST', $rename )->get_status(), 'foreign manager rename denied' );
	as_manager_qa( 3 );
	$owner_rename              = $rename;
	$owner_rename['view_role'] = 'owner';
	check_qa( 403 === rest_qa( 'POST', $owner_rename )->get_status(), 'owner rename denied' );
	as_manager_qa( 1 );
	ok_qa( $rename );
	ok_qa( $rename );
	$after_rename = rest_qa( 'GET', null, $scope )->get_data()[0];
	check_qa( 'QA renamed building' === $after_rename['name'], 'building rename persists' );
	check_qa( $before_rename['units'] === $after_rename['units'] && $before_rename['events'] === $after_rename['events'] && $before_rename['floors'] === $after_rename['floors'], 'metadata rename preserves units, floors and ledger' );
	$stale          = $rename;
	$stale['title'] = 'QA stale edit';
	check_qa( 409 === rest_qa( 'POST', $stale )->get_status(), 'stale rename rejected' );
	$rename['id']             = wp_generate_uuid4();
	$rename['title']          = $before_rename['name'];
	$rename['previous_title'] = $after_rename['name'];
	ok_qa( $rename );
	echo 'Building rename, stale version rejection, role and building isolation, stable units and ledger passed.', PHP_EOL;

	$unit_before = array_column( $before_rename['units'], null, 'id' )[ $owner_unit_id ];
	$unit_edit   = array(
		'type'           => 'unit_save',
		'building'       => $fixture['building'],
		'target'         => $owner_unit_id,
		'id'             => wp_generate_uuid4(),
		'view_role'      => 'manager',
		'title'          => (string) $unit_before['number'],
		'floor'          => $unit_before['floor'],
		'area'           => $unit_before['area'],
		'owner_name'     => 'QA first contact',
		'default_charge' => 175000,
	);
	as_manager_qa( 2 );
	check_qa( 403 === rest_qa( 'POST', $unit_edit )->get_status(), 'foreign manager unit edit denied' );
	as_manager_qa( 3 );
	$owner_edit              = $unit_edit;
	$owner_edit['view_role'] = 'owner';
	check_qa( 403 === rest_qa( 'POST', $owner_edit )->get_status(), 'owner unit edit denied' );
	as_manager_qa( 1 );
	ok_qa( $unit_edit );
	$first_edit              = $unit_edit;
	$unit_edit['owner_name'] = 'QA second contact';
	$unit_edit['id']         = wp_generate_uuid4();
	ok_qa( $unit_edit );
	ok_qa( $unit_edit );
	// A delayed retry of the first request must not overwrite the second edit.
	ok_qa( $first_edit );
	$conflict               = $first_edit;
	$conflict['owner_name'] = 'QA conflicting contact';
	check_qa( 409 === rest_qa( 'POST', $conflict )->get_status(), 'same request ID with changed payload rejected' );
	$unit_workspace = rest_qa( 'GET', null, $scope )->get_data()[0];
	$receipts       = array_column( $unit_workspace['structure_receipts'], null, 'id' );
	check_qa(
		array(
			'id'     => $first_edit['id'],
			'type'   => 'unit_save',
			'target' => $owner_unit_id,
		) === $receipts[ $first_edit['id'] ],
		'first edit acknowledgment survives later edit and is actor-scoped'
	);
	check_qa( isset( $receipts[ $unit_edit['id'] ] ) && ! isset( $unit_workspace['_structure_receipts'] ), 'manager sees both acknowledgments without private signatures' );
	$stored_unit  = array_column( $unit_workspace['units'], null, 'id' )[ $owner_unit_id ];
	$unit_history = $stored_unit['contact_history'];
	check_qa( 'QA second contact' === $stored_unit['owner_name'] && 175000 === $stored_unit['default_charge'], 'unit metadata persisted' );
	check_qa( 2 === count( $unit_history ) && 'QA first contact' === $unit_history[1]['changes']['owner_name']['before'] && 'QA second contact' === $unit_history[1]['changes']['owner_name']['after'], 'contact change preserved without retry duplication' );
	check_qa( $unit_workspace['events'] === $before_rename['events'] && $unit_workspace['tenancy_periods'] === $before_rename['tenancy_periods'], 'contact and suggestion do not mutate finances or occupancy periods' );
	as_manager_qa( 3 );
	$scope['view_role'] = 'owner';
	$owner_workspace    = rest_qa( 'GET', null, $scope )->get_data()[0];
	$owner_unit         = $owner_workspace['units'][0];
	check_qa( ! isset( $owner_workspace['structure_receipts'] ) && ! isset( $owner_workspace['_structure_receipts'] ), 'owner receives no structure acknowledgments' );
	check_qa( ! array_key_exists( 'contact_history', $owner_unit ) && ! array_key_exists( 'default_charge', $owner_unit ) && ! array_key_exists( 'owner_name', $owner_unit ), 'owner view excludes manager-only unit details' );
	echo 'Unit contact history, retry, suggested charge, ledger preservation and role isolation passed.', PHP_EOL;
	// Test candidate-only operation acknowledgments on the upgraded or restored database.
	$batch_id = $fixture['group_invoice'];

	as_manager_qa( 3 );
	$group_claim = wp_generate_uuid4();
	ok_qa(
		array(
			'type'      => 'receipt_submit',
			'building'  => $fixture['building'],
			'id'        => $group_claim,
			'target'    => $batch_id,
			'amount'    => 30000,
			'reference' => 'QA-CANDIDATE-REPLAY',
			'image'     => $image,
		)
	);
	as_manager_qa( 1 );
	$before      = rest_qa( 'GET' )->get_data()[0]['events'];
	$fund_before = ideal_fund_state( $before )['default']['balance'];

	$approval_id = wp_generate_uuid4();
	$approval    = array(
		'type'     => 'receipt_approve',
		'building' => $fixture['building'],
		'id'       => $approval_id,
		'target'   => $group_claim,
		'fund'     => 'default',
	);
	ok_qa( $approval );
	ok_qa( $approval ); // An identical request is acknowledged, not executed again.
	$changed_approval         = $approval;
	$changed_approval['fund'] = 'another-fund';
	check_qa( 409 === rest_qa( 'POST', $changed_approval )->get_status(), 'a retained approval ID cannot be rebound to another fund' );
	$approval_receipts = array_column( rest_qa( 'GET' )->get_data()[0]['structure_receipts'], null, 'id' );
	check_qa(
		array(
			'id'     => $approval_id,
			'type'   => 'receipt_approve',
			'target' => $group_claim,
		) === $approval_receipts[ $approval_id ],
		'manager receives only approval acknowledgment fields'
	);
	as_manager_qa( 2 );
	check_qa( 403 === rest_qa( 'POST', $approval )->get_status(), 'foreign manager cannot replay approval' );
	as_manager_qa( 3 );
	check_qa( 403 === rest_qa( 'POST', $approval )->get_status(), 'owner cannot replay approval' );
	check_qa( ! isset( rest_qa( 'GET' )->get_data()[0]['structure_receipts'] ), 'owner cannot read manager approval acknowledgments' );
	as_manager_qa( 1 );
	$approval['id'] = wp_generate_uuid4();
	check_qa( 409 === rest_qa( 'POST', $approval )->get_status(), 'receipt cannot be posted twice' );
	$after    = rest_qa( 'GET' )->get_data()[0]['events'];
	$payments = array_values( array_filter( $after, static fn( $event ) => ( $event['receipt_id'] ?? '' ) === $group_claim ) );
	check_qa( 1 === count( $payments ) && $batch_id === $payments[0]['target'] && 30000 === $payments[0]['amount'], 'one linked payment reaches the ledger' );
	check_qa( ideal_fund_state( $after )['default']['balance'] === $fund_before + 30000, 'fund balance rises by the approved receipt only' );

	as_manager_qa( 3 );
	$statement = rest_qa( 'GET' )->get_data()[0]['events'];
	$visible   = array_column( $statement, null, 'id' );
	check_qa( isset( $visible[ $approval_id ] ) && 60000 === ideal_notice_debt( $statement, $visible[ $batch_id ] ), 'owner statement shows the linked payment and 60000 remaining' );

	// A separate claim proves that rejection replay never creates a ledger receipt.
	as_manager_qa( 3 );
	$reject_claim = wp_generate_uuid4();
	ok_qa(
		array(
			'type'      => 'receipt_submit',
			'building'  => $fixture['building'],
			'id'        => $reject_claim,
			'target'    => $batch_id,
			'amount'    => 10000,
			'reference' => 'QA-REJECT-REPLAY',
			'image'     => $image,
		)
	);
	as_manager_qa( 1 );
	$rejection = array(
		'type'     => 'receipt_reject',
		'building' => $fixture['building'],
		'id'       => wp_generate_uuid4(),
		'target'   => $reject_claim,
	);
	ok_qa( $rejection );
	ok_qa( $rejection );
	$rejected_workspace = rest_qa( 'GET' )->get_data()[0];
	$rejected_receipts  = array_column( $rejected_workspace['payment_receipts'], null, 'id' );
	check_qa( 'rejected' === $rejected_receipts[ $reject_claim ]['status'], 'rejected receipt is finalized once' );
	check_qa( ideal_fund_state( $rejected_workspace['events'] )['default']['balance'] === $fund_before + 30000, 'rejection never moves money' );
	$replayed_events = array_filter( $rejected_workspace['events'], static fn( $event ) => $rejection['id'] === $event['id'] );
	check_qa( 1 === count( $replayed_events ), 'a rejection replay creates one event only' );

	// A read-only balance comparison stores its exact outcome alongside the event.
	$reconcile = array(
		'type'     => 'fund_reconcile',
		'building' => $fixture['building'],
		'id'       => wp_generate_uuid4(),
		'fund'     => 'default',
		'actual'   => $fund_before + 30000,
		'reason'   => 'QA balance review',
	);
	ok_qa( $reconcile );
	ok_qa( $reconcile );
	$changed_reconcile            = $reconcile;
	$changed_reconcile['actual'] += 100;
	check_qa( 409 === rest_qa( 'POST', $changed_reconcile )->get_status(), 'reconciliation replay with changed balance is denied' );
	$reconciled_workspace = rest_qa( 'GET' )->get_data()[0];
	check_qa( 1 === count( array_filter( $reconciled_workspace['events'], static fn( $event ) => $reconcile['id'] === $event['id'] ) ), 'balance review saves only one document' );
	check_qa( ideal_fund_state( $reconciled_workspace['events'] )['default']['balance'] === $fund_before + 30000, 'balance review does not modify funds' );

	// A delayed exact retry must not overwrite newer building settings.
	$profile = array(
		'type'     => 'print_profile_save',
		'id'       => wp_generate_uuid4(),
		'building' => $fixture['building'],
		'issuer'   => 'QA initial issuer',
	);
	ok_qa( $profile );
	$new_profile           = $profile;
	$new_profile['id']     = wp_generate_uuid4();
	$new_profile['issuer'] = 'QA latest issuer';
	ok_qa( $new_profile );
	ok_qa( $profile );
	check_qa( 'QA latest issuer' === rest_qa( 'GET' )->get_data()[0]['print_profile']['issuer'], 'old print profile replay does not overwrite new settings' );
	$settings = array(
		'type'          => 'charge_settings_save',
		'id'            => wp_generate_uuid4(),
		'building'      => $fixture['building'],
		'charge_method' => 'fixed',
		'rates'         => array( 'fixed' => 100000 ),
		'vacancy'       => 'include',
	);
	ok_qa( $settings );
	$new_settings          = $settings;
	$new_settings['id']    = wp_generate_uuid4();
	$new_settings['rates'] = array( 'fixed' => 110000 );
	ok_qa( $new_settings );
	ok_qa( $settings );
	check_qa( 110000 === rest_qa( 'GET' )->get_data()[0]['charge_settings']['rates']['fixed'], 'old charge formula replay does not overwrite new settings' );
	echo 'Manager operation acknowledgments: exact replay, changed payload rejection, isolated receipt visibility, no duplicate ledger effects, and newer settings preserved.', PHP_EOL;
	/* Access mutations are acknowledged without ever returning a previously issued invite. */
	as_manager_qa( 1 );
	$access_before  = rest_qa( 'GET' )->get_data()[0];
	$access_units   = array_column( $access_before['units'], 'id' );
	$grant          = array(
		'type'     => 'membership',
		'building' => $fixture['building'],
		'id'       => wp_generate_uuid4(),
		'member'   => '09000000009',
		'unit'     => $access_units[1],
		'role'     => 'owner',
		'grant'    => true,
	);
	$grant_response = rest_qa( 'POST', $grant );
	check_qa( 200 === $grant_response->get_status() && ! empty( $grant_response->get_data()['invite'] ), 'fresh access grant issues a private invite once' );
	$private_invite = $grant_response->get_data()['invite'];
	$grant_replay   = rest_qa( 'POST', $grant );
	check_qa( 200 === $grant_replay->get_status() && empty( $grant_replay->get_data()['invite'] ), 'exact grant replay acknowledged without issuing the private token again' );
	$grant_conflict          = $grant;
	$grant_conflict['grant'] = false;
	check_qa( 409 === rest_qa( 'POST', $grant_conflict )->get_status(), 'changed grant with same request ID denied' );
	$revoke       = $grant_conflict;
	$revoke['id'] = wp_generate_uuid4();
	ok_qa( $revoke );
	ok_qa( $grant );
	ok_qa( $revoke );
	list( $access_table ) = ideal_tables();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Disposable integration test of the actual locked snapshot; never expose this data via REST.
	$revoked_snapshot = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM %i WHERE id=%s', $access_table, $fixture['building'] ) ), true );
	check_qa( ! isset( $revoked_snapshot['members']['app:09000000009'][ $access_units[1] ] ) && ! isset( $revoked_snapshot['invites']['app:09000000009'][ $access_units[1] ]['owner'] ), 'delayed grant replay does not restore revoked access or invitation' );
	check_qa( ! empty( $revoked_snapshot['_structure_receipts'][ $unit_edit['id'] ]['at'] ) && ! isset( $receipts[ $unit_edit['id'] ]['at'] ), 'timestamp retained privately after unit edit replay' );
	$tenancy          = array(
		'type'     => 'tenancy_change',
		'building' => $fixture['building'],
		'id'       => wp_generate_uuid4(),
		'member'   => '09000000008',
		'unit'     => $access_units[2],
		'role'     => 'resident',
	);
	$tenancy_response = rest_qa( 'POST', $tenancy );
	check_qa( 200 === $tenancy_response->get_status() && ! empty( $tenancy_response->get_data()['invite'] ), 'new occupancy period produces a private invite' );
	$tenancy_invite = $tenancy_response->get_data()['invite'];
	$tenancy_replay = rest_qa( 'POST', $tenancy );
	check_qa( 200 === $tenancy_replay->get_status() && empty( $tenancy_replay->get_data()['invite'] ), 'exact tenancy replay does not issue another invite or period' );
	$tenancy_conflict           = $tenancy;
	$tenancy_conflict['member'] = '09000000007';
	check_qa( 409 === rest_qa( 'POST', $tenancy_conflict )->get_status(), 'changed tenancy payload with same request ID denied' );
	$access_after = rest_qa( 'GET' )->get_data()[0];
	$access_acks  = array_column( $access_after['structure_receipts'], null, 'id' );
	foreach ( array( $grant, $revoke, $tenancy ) as $access_request ) {
		check_qa(
			array(
				'id'     => $access_request['id'],
				'type'   => $access_request['type'],
				'target' => $access_request['id'],
			) === $access_acks[ $access_request['id'] ],
			'manager gets only non-secret exact access acknowledgment'
		);
	}
	$periods_created = array_values( array_filter( $access_after['tenancy_periods'], static fn( $period ) => $period['id'] === $tenancy['id'] ) );
	check_qa( 1 === count( $periods_created ) && $access_after['events'] === $access_before['events'], 'one occupancy period and unchanged financial history' );
	check_qa( ! str_contains( wp_json_encode( $access_after ), substr( $private_invite, -64 ) ) && ! str_contains( wp_json_encode( $access_after ), substr( $tenancy_invite, -64 ) ) && ! isset( $access_after['members'] ) && ! isset( $access_after['invites'] ), 'manager workspace does not return private invite tokens or membership maps' );
	as_manager_qa( 2 );
	check_qa( in_array( rest_qa( 'POST', $tenancy )->get_status(), array( 403, 404 ), true ), 'foreign manager cannot replay occupancy change' );
	as_manager_qa( 3 );
	check_qa( 403 === rest_qa( 'POST', $grant )->get_status(), 'owner cannot grant access' );
	check_qa( ! isset( rest_qa( 'GET' )->get_data()[0]['structure_receipts'] ), 'owner sees no access receipts' );
	echo 'Access and occupancy acknowledgments, private invite non-replay and manager scope passed.', PHP_EOL;

	// Keep fund writes in the candidate-only upgrade/restore checks.
	as_manager_qa( 1 );
	$fund_scope    = array(
		'view_building' => $fixture['building'],
		'view_role'     => 'manager',
	);
	$fund_initial  = rest_qa( 'GET', null, $fund_scope )->get_data()[0];
	$initial_funds = ideal_fund_state( $fund_initial['events'] );
	$fund_create   = array(
		'type'     => 'fund_create',
		'building' => $fixture['building'],
		'id'       => wp_generate_uuid4(),
		'title'    => 'QA new bank fund',
		'kind'     => 'bank',
		'amount'   => 75000,
	);
	ok_qa( $fund_create );
	ok_qa( $fund_create );
	$fund_transfer = array(
		'type'     => 'fund_transfer',
		'building' => $fixture['building'],
		'id'       => wp_generate_uuid4(),
		'from'     => $fund_create['id'],
		'to'       => 'default',
		'amount'   => 25000,
		'title'    => 'QA internal transfer',
	);
	ok_qa( $fund_transfer );
	ok_qa( $fund_transfer );
	$changed_transfer           = $fund_transfer;
	$changed_transfer['amount'] = 30000;
	check_qa( 409 === rest_qa( 'POST', $changed_transfer )->get_status(), 'changed fund transfer replay rejected' );
	$changed_create          = $fund_create;
	$changed_create['title'] = 'QA wrong fund';
	check_qa( 409 === rest_qa( 'POST', $changed_create )->get_status(), 'changed fund creation replay rejected' );
	$invalid_transfer       = $fund_transfer;
	$invalid_transfer['id'] = wp_generate_uuid4();
	$invalid_transfer['to'] = $invalid_transfer['from'];
	check_qa( 400 === rest_qa( 'POST', $invalid_transfer )->get_status(), 'same-fund transfer rejected' );
	$final_fund_workspace = rest_qa( 'GET', null, $fund_scope )->get_data()[0];
	$final_funds          = ideal_fund_state( $final_fund_workspace['events'] );
	$fund_receipts        = array_column( $final_fund_workspace['structure_receipts'], null, 'id' );
	foreach ( array( $fund_create, $fund_transfer ) as $fund_request ) {
		$fund_id     = $fund_request['id'];
		$fund_events = array_filter( $final_fund_workspace['events'], static fn( $event ) => $fund_id === $event['id'] );
		check_qa( 1 === count( $fund_events ), 'fund operation persisted exactly once' );
		check_qa(
			array(
				'id'     => $fund_id,
				'type'   => $fund_request['type'],
				'target' => $fund_id,
			) === $fund_receipts[ $fund_id ],
			'exact actor-scoped fund acknowledgment'
		);
	}
	check_qa( 50000 === $final_funds[ $fund_create['id'] ]['balance'] && $initial_funds['default']['balance'] + 25000 === $final_funds['default']['balance'], 'transfer changes both balances once' );
	check_qa( array_sum( array_column( $initial_funds, 'balance' ) ) + 75000 === array_sum( array_column( $final_funds, 'balance' ) ), 'transfer preserves total; opening balance added once' );
	as_manager_qa( 2 );
	check_qa( in_array( rest_qa( 'POST', $fund_transfer )->get_status(), array( 403, 404 ), true ), 'foreign manager cannot replay transfer' );
	as_manager_qa( 3 );
	check_qa( 403 === rest_qa( 'POST', $fund_create )->get_status(), 'owner cannot create fund' );
	check_qa( ! isset( rest_qa( 'GET' )->get_data()[0]['structure_receipts'] ), 'owner sees no fund receipts' );
	echo 'Fund creation and transfer acknowledgments, exact replay, ledger balances and manager access passed.', PHP_EOL;

	// Independent and allocated received checks share the same clearance lifecycle.
	as_manager_qa( 1 );
	$check_before    = rest_qa( 'GET', null, $fund_scope )->get_data()[0];
	$check_funds     = ideal_fund_state( $check_before['events'] );
	$check_workspace = array_column( $check_before['events'], null, 'id' );
	$original_due    = ideal_invoice_balance( $check_before['events'], $check_workspace[ $batch_id ] )['due'];
	$check_create    = array(
		'type'      => 'check_create',
		'building'  => $fixture['building'],
		'id'        => wp_generate_uuid4(),
		'direction' => 'received',
		'reference' => 'QA-INDEPENDENT-CHECK',
		'bank'      => 'QA bank',
		'party'     => 'QA independent party',
		'due'       => '2026-12-22',
		'fund'      => 'default',
		'amount'    => 20000,
	);
	ok_qa( $check_create );
	ok_qa( $check_create );
	$allocated_check              = $check_create;
	$allocated_check['id']        = wp_generate_uuid4();
	$allocated_check['reference'] = 'QA-ALLOCATED-CHECK';
	$allocated_check['amount']    = 10000;
	$allocated_check['target']    = $batch_id;
	ok_qa( $allocated_check );
	ok_qa( $allocated_check );
	$return_check              = $check_create;
	$return_check['id']        = wp_generate_uuid4();
	$return_check['reference'] = 'QA-RETURN-CHECK';
	ok_qa( $return_check );
	$issued_check              = $check_create;
	$issued_check['id']        = wp_generate_uuid4();
	$issued_check['direction'] = 'issued';
	$issued_check['reference'] = 'QA-ISSUED-CHECK';
	$issued_check['amount']    = 5000;
	ok_qa( $issued_check );
	$pending_workspace = rest_qa( 'GET', null, $fund_scope )->get_data()[0];
	check_qa( ideal_fund_state( $pending_workspace['events'] ) === $check_funds, 'registering pending checks does not change fund balances' );
	$clear_request = array(
		'type'     => 'check_clear',
		'building' => $fixture['building'],
		'id'       => wp_generate_uuid4(),
		'target'   => $check_create['id'],
	);
	ok_qa( $clear_request );
	ok_qa( $clear_request );
	$allocated_clear           = $clear_request;
	$allocated_clear['id']     = wp_generate_uuid4();
	$allocated_clear['target'] = $allocated_check['id'];
	ok_qa( $allocated_clear );
	ok_qa( $allocated_clear );
	$issued_clear           = $clear_request;
	$issued_clear['id']     = wp_generate_uuid4();
	$issued_clear['target'] = $issued_check['id'];
	ok_qa( $issued_clear );
	ok_qa( $issued_clear );
	$return_request           = $clear_request;
	$return_request['type']   = 'check_return';
	$return_request['id']     = wp_generate_uuid4();
	$return_request['target'] = $return_check['id'];
	ok_qa( $return_request );
	ok_qa( $return_request );
	$changed_clear           = $clear_request;
	$changed_clear['target'] = $return_check['id'];
	check_qa( 409 === rest_qa( 'POST', $changed_clear )->get_status(), 'changed check replay rejected' );
	$duplicate_clear       = $clear_request;
	$duplicate_clear['id'] = wp_generate_uuid4();
	check_qa( 409 === rest_qa( 'POST', $duplicate_clear )->get_status(), 'different request cannot clear a finalized check' );
	$check_after    = rest_qa( 'GET', null, $fund_scope )->get_data()[0];
	$check_events   = array_column( $check_after['events'], null, 'id' );
	$check_receipts = array_column( $check_after['structure_receipts'], null, 'id' );
	$check_status   = ideal_check_state( $check_after['events'] );
	foreach ( array( $check_create, $allocated_check, $issued_check, $return_check, $clear_request, $allocated_clear, $issued_clear, $return_request ) as $check_request ) {
		$check_id = $check_request['id'];
		check_qa( 1 === count( array_filter( $check_after['events'], static fn( $event ) => $check_id === $event['id'] ) ), 'check operation persisted exactly once' );
		check_qa( $check_request['type'] === $check_receipts[ $check_id ]['type'] && ( $check_request['target'] ?? $check_id ) === $check_receipts[ $check_id ]['target'], 'exact check acknowledgment' );
	}
	$independent_payment = $check_events[ $clear_request['id'] ];
	check_qa( 'payment' === $independent_payment['type'] && true === $independent_payment['check_independent'] && '' === $independent_payment['target'] && ! isset( $independent_payment['unit'] ) && ! isset( $independent_payment['tenancy'] ) && 20000 === $independent_payment['amount'], 'independent clearance has no invoice or unit allocation' );
	check_qa( 'payment' === $check_events[ $allocated_clear['id'] ]['type'] && $batch_id === $check_events[ $allocated_clear['id'] ]['target'], 'allocated clearance retains invoice' );
	check_qa( 'expense' === $check_events[ $issued_clear['id'] ]['type'] && 'check_return' === $check_events[ $return_request['id'] ]['type'], 'issued and returned check events retain their types' );
	check_qa( 'cleared' === $check_status[ $check_create['id'] ]['status'] && 'returned' === $check_status[ $return_check['id'] ]['status'], 'check status is finalized' );
	check_qa( ideal_invoice_balance( $check_after['events'], $check_events[ $batch_id ] )['due'] === $original_due - 10000, 'only the allocated receipt reduces invoice debt' );
	check_qa( ideal_fund_state( $check_after['events'] )['default']['balance'] === $check_funds['default']['balance'] + 25000, 'independent and allocated receipts and issued check change funds exactly once; return has no cash effect' );
	check_qa( count( array_filter( $check_before['events'], static fn( $event ) => 'invoice' === $event['type'] ) ) === count( array_filter( $check_after['events'], static fn( $event ) => 'invoice' === $event['type'] ) ), 'no artificial invoice created' );
	as_manager_qa( 2 );
	check_qa( in_array( rest_qa( 'POST', $clear_request )->get_status(), array( 403, 404 ), true ), 'foreign manager cannot replay clearance' );
	as_manager_qa( 3 );
	check_qa( 403 === rest_qa( 'POST', $clear_request )->get_status(), 'owner cannot clear building check' );
	$member_events = array_column( rest_qa( 'GET' )->get_data()[0]['events'], null, 'id' );
	check_qa( ! isset( $member_events[ $clear_request['id'] ] ), 'independent building receipt is not exposed to a resident account' );
	echo 'Independent and allocated check receipts, clearance, return, replay, fund balances and scope passed.', PHP_EOL;
	// Equipment was introduced after the baseline; exercise it on the candidate only.
	as_manager_qa( 1 );
	$asset_id = wp_generate_uuid4();
	ok_qa(
		array(
			'type'         => 'equipment_create',
			'building'     => $fixture['building'],
			'id'           => $asset_id,
			'title'        => 'QA elevator',
			'location'     => 'QA lobby',
			'next_service' => '2025-01-01',
		)
	);
	$service_id = wp_generate_uuid4();
	$service    = array(
		'type'         => 'equipment_service',
		'building'     => $fixture['building'],
		'id'           => $service_id,
		'target'       => $asset_id,
		'title'        => 'QA maintenance',
		'on'           => '2025-01-01',
		'next_service' => '2025-03-01',
	);
	ok_qa( $service );
	$service['id']           = wp_generate_uuid4();
	$service['next_service'] = $service['on'];
	check_qa( 400 === rest_qa( 'POST', $service )->get_status(), 'service requires later next appointment' );
	$service['next_service'] = '2025-03-01';
	as_manager_qa( 3 );
	check_qa( 403 === rest_qa( 'POST', $service )->get_status(), 'resident cannot record service' );
	check_qa( ! in_array( $asset_id, array_column( rest_qa( 'GET' )->get_data()[0]['events'], 'id' ), true ), 'resident cannot see equipment register' );
	as_manager_qa( 2 );
	$foreign_building    = rest_qa( 'GET' )->get_data()[0]['id'];
	$service['building'] = $foreign_building;
	check_qa( 400 === rest_qa( 'POST', $service )->get_status(), 'other building cannot service foreign equipment' );
	$foreign_cost = array(
		'type'         => 'expense',
		'building'     => $foreign_building,
		'id'           => wp_generate_uuid4(),
		'equipment_id' => $asset_id,
		'amount'       => 4500,
		'title'        => 'QA foreign cost',
	);
	check_qa( 400 === rest_qa( 'POST', $foreign_cost )->get_status(), 'foreign equipment cannot receive an expense' );
	as_manager_qa( 1 );
	$expense_id                  = wp_generate_uuid4();
	$new_expense                 = array(
		'type'     => 'expense',
		'building' => $fixture['building'],
		'id'       => $expense_id,
		'amount'   => 4500,
		'title'    => 'QA elevator expense',
		'category' => 'maintenance',
	);
	$new_expense['equipment_id'] = $asset_id;
	ok_qa( $new_expense );
	check_qa( 409 === rest_qa( 'POST', $new_expense )->get_status(), 'a retry with the same request ID cannot insert a duplicate expense' );
	$workspace = rest_qa( 'GET' )->get_data()[0];
	$matching  = array_values( array_filter( $workspace['events'], static fn( $event ) => $event['id'] === $expense_id ) );
	check_qa( 1 === count( $matching ) && 4500 === $matching[0]['amount'], 'the workspace confirms exactly one expense after retry' );
	check_qa( $asset_id === $matching[0]['equipment_id'], 'equipment link persisted' );
	$reverse_id = wp_generate_uuid4();
	ok_qa(
		array(
			'type'      => 'financial_reverse',
			'id'        => $reverse_id,
			'building'  => $fixture['building'],
			'target'    => $expense_id,
			'reference' => 'QA-EQUIPMENT-REV',
			'reason'    => 'QA reverse equipment cost',
		)
	);
	$records = array_column( rest_qa( 'GET' )->get_data()[0]['events'], null, 'id' );
	check_qa( $asset_id === $records[ $service_id ]['target'] && $expense_id === $records[ $reverse_id ]['reverses'] && 4500 === $records[ $reverse_id ]['amount'], 'service and reversal remain traceable' );
	echo 'Equipment registration, service chronology, role isolation, cost linkage, retry and reversal passed.', PHP_EOL;

	// Membership enforcement is opt-in. Test with disposable pricing only.
	$previous_plans                 = get_option( 'ideal_plans', false );
	$qa_plans                       = ideal_default_plans();
	$qa_plans['tiers'][1]['rate']   = 15000;
	$qa_plans['require_membership'] = true;
	$poll_id                        = wp_generate_uuid4();
	ok_qa(
		array(
			'type'     => 'poll_create',
			'building' => $fixture['building'],
			'id'       => $poll_id,
			'title'    => 'QA membership poll',
			'body'     => "Yes\nNo",
		)
	);
	try {
		update_option( 'ideal_plans', $qa_plans, false );
		$manager_workspace = rest_qa( 'GET' )->get_data()[0];
		check_qa( true === $manager_workspace['plan']['read_only'], 'paid building without active membership is read-only' );
		$blocked_expense       = $new_expense;
		$blocked_expense['id'] = wp_generate_uuid4();
		check_qa( 403 === rest_qa( 'POST', $blocked_expense )->get_status(), 'expired manager cannot post expense' );
		as_manager_qa( 3 );
		$owner_workspace = rest_qa( 'GET' )->get_data()[0];
		check_qa( array( 'read_only' => true ) === $owner_workspace['plan'], 'member sees restriction flag but no billing data' );
		$claim = array(
			'type'      => 'receipt_submit',
			'building'  => $fixture['building'],
			'id'        => wp_generate_uuid4(),
			'target'    => $batch_id,
			'amount'    => 1000,
			'reference' => 'QA-EXPIRED-CLAIM',
			'image'     => $image,
		);
		ok_qa( $claim );
		$foreign_claim           = $claim;
		$foreign_claim['id']     = wp_generate_uuid4();
		$foreign_claim['target'] = wp_generate_uuid4();
		check_qa( 403 === rest_qa( 'POST', $foreign_claim )->get_status(), 'expiry exception does not bypass invoice scope' );
		ok_qa(
			array(
				'type'     => 'poll_vote',
				'building' => $fixture['building'],
				'id'       => wp_generate_uuid4(),
				'target'   => $poll_id,
				'unit'     => $owner_unit_id,
				'choice'   => 0,
			)
		);
		as_manager_qa( 1 );
		$review = array(
			'type'     => 'receipt_approve',
			'building' => $fixture['building'],
			'id'       => wp_generate_uuid4(),
			'target'   => $claim['id'],
			'fund'     => 'default',
		);
		check_qa( 403 === rest_qa( 'POST', $review )->get_status(), 'expired manager cannot approve the claim' );
		$pending_workspace = rest_qa( 'GET' )->get_data()[0];
		$pending_claims    = array_column( $pending_workspace['payment_receipts'], null, 'id' );
		check_qa( 'pending' === $pending_claims[ $claim['id'] ]['status'], 'owner claim remains pending until authorized approval' );
		wp_set_current_user( 1 );
		ideal_membership_record(
			array(
				'building'  => $fixture['building'],
				'days'      => '30',
				'paid'      => '75000',
				'reference' => 'QA-MEMBERSHIP-RENEWAL',
			)
		);
		as_manager_qa( 1 );
		$renewed_workspace = rest_qa( 'GET' )->get_data()[0];
		check_qa( false === $renewed_workspace['plan']['read_only'] && 'active' === $renewed_workspace['plan']['status'], 'renewal restores manager writes' );
		check_qa( ideal_fund_state( $pending_workspace['events'] ) === ideal_fund_state( $renewed_workspace['events'] ), 'subscription revenue does not change building funds' );
		ok_qa( $review );
	} finally {
		if ( false === $previous_plans ) {
			delete_option( 'ideal_plans' );
		} else {
			update_option( 'ideal_plans', $previous_plans, false );
		}
	}
	$directory            = array(
		'id'                  => $fixture['building'],
		'name'                => 'QA <script>directory</script>',
		'app_manager'         => '09000000001',
		'additional_managers' => array( '09000000002', '09000000001' ),
		'blocks'              => array(
			array(
				'name'    => 'شمال',
				'manager' => '09000000003',
			),
		),
		'manager_history'     => array(
			array(
				'previous' => '09000000006',
				'next'     => '09000000001',
				'at'       => '2025-03-21T00:00:00Z',
				'actor'    => 1,
			),
		),
	);
	$directory['units'][] = array(
		'id'     => 'unit-a',
		'number' => '101',
	);
	$directory['members']['app:09000000004']['unit-a']               = array( 'owner', 'resident' );
	$directory['members']['app:09000000005'][ $fixture['building'] ] = array( 'guard' );
	$directory['invites']['app:09000000004']['unit-a']['owner']      = array(
		'expires' => time() + 3600,
		'token'   => 'QA-SECRET',
	);
	$directory['invites']['app:09000000004']['unit-a']['resident']   = array( 'expires' => 1 );
	as_manager_qa( 1 );
	ob_start();
	ideal_directory_page();
	ideal_directory_accounts( 1 );
	ideal_directory_activity( $fixture['building'], 0 );
	ideal_plans_page();
	ideal_directory_building( $directory );
	check_qa( '' === ob_get_clean(), 'app manager cannot read the WordPress directory' );
	wp_set_current_user( 1 );
	ob_start();
	ideal_directory_page();
	$page_html = ob_get_clean();
	check_qa( str_contains( $page_html, substr( $fixture['building'], 0, 8 ) ), 'administrator sees the persisted building' );
	check_qa( str_contains( $page_html, 'activity=' . $fixture['building'] ), 'directory links to selected building history' );
	ob_start();
	ideal_directory_activity( $fixture['building'], 0 );
	$activity = ob_get_clean();
	check_qa( str_contains( $activity, $unit_edit['id'] ) && str_contains( $activity, 'تنظیم واحد' ), 'history includes acknowledged edits' );
	check_qa( str_contains( $activity, 'تأیید پرداخت' ) && str_contains( $activity, 'دفتر رویدادها' ), 'payment approval and ledger sections visible' );
	check_qa( ! str_contains( $activity, '0900000000' ) && ! str_contains( $activity, 'QA second contact' ) && ! str_contains( $activity, $revoked_snapshot['_structure_receipts'][ $unit_edit['id'] ]['signature'] ), 'activity excludes phone, unit details and signatures' );
	ob_start();
	ideal_directory_activity( $fixture['building'], 1 );
	$old_activity = ob_get_clean();
	check_qa( str_contains( $old_activity, 'رویدادی در این بخش ثبت نشده' ) && ! str_contains( $old_activity, $unit_edit['id'] ), 'exclusive cursor excludes newer events and acknowledgments' );
	ob_start();
	ideal_directory_activity( wp_generate_uuid4(), 0 );
	$absent_activity = ob_get_clean();
	check_qa( str_contains( $absent_activity, 'ساختمان در دسترس نیست' ) && ! str_contains( $absent_activity, $unit_edit['id'] ), 'missing building does not fall back to another ledger' );
	$qa_event = array(
		'id'           => wp_generate_uuid4(),
		'type'         => 'payment',
		'block_action' => 'block_payment',
		'actor'        => 'app:09000000001',
		'body'         => 'QA-PRIVATE-BODY',
		'attachment'   => 'QA-PRIVATE-IMAGE',
	);
	ob_start();
	ideal_activity_row( $qa_event, $fixture['building'], false );
	$qa_row = ob_get_clean();
	check_qa( str_contains( $qa_row, 'دریافت شارژ بلوک' ) && str_contains( $qa_row, 'زمان ثبت نشده' ) && ! str_contains( $qa_row, 'QA-PRIVATE' ) && ! str_contains( $qa_row, '09000000001' ), 'block payment label and private projection' );
	ob_start();
	ideal_activity_row( $qa_event, wp_generate_uuid4(), false );
	check_qa( ob_get_clean() !== $qa_row, 'same actor gets distinct aliases across buildings' );
	$qa_event['actor'] = wp_hash( 'apartano-structure-actor:app:09000000001' );
	$qa_event['type']  = 'block_payment';
	ob_start();
	ideal_activity_row( $qa_event, $fixture['building'], true );
	check_qa( ob_get_clean() === $qa_row, 'same actor can be compared across event and receipt projections' );
	echo 'Building activity history, private timestamps, access and cursor boundaries passed.', PHP_EOL;
	require_once ABSPATH . 'wp-admin/includes/template.php';
	ob_start();
	ideal_plans_page();
	$plans_html = ob_get_clean();
	check_qa( str_contains( $plans_html, 'QA-MEMBERSHIP-RENEWAL' ), 'administrator sees the persisted renewal reference' );
	check_qa( str_contains( $plans_html, '<tfoot><tr><th>جمع</th><td>1</td><td>' . esc_html( ideal_price_label( 75000 ) ) . '</td>' ), 'administrator report reconciles only the recorded subscription' );
	$qa_keys = array();
	try {
		for ( $i = 0; $i < 51; ++$i ) {
			$qa_key = 'ideal_account_' . sprintf( '0999900%04d', $i );
			check_qa(
				add_option(
					$qa_key,
					array(
						'name'    => 'QA-unassigned-' . $i . '<b>fixture</b>',
						'private' => 'QA-OTHER-FIELDS',
					),
					'',
					false
				),
				'create isolated registration'
			);
			$qa_keys[] = $qa_key;
		}
		ob_start();
		ideal_directory_accounts( 1 );
		$first_accounts = ob_get_clean();
		ob_start();
		ideal_directory_accounts( 2 );
		$next_accounts = ob_get_clean();
		check_qa( str_contains( $first_accounts, 'QA-unassigned-50&lt;b&gt;' ) && ! str_contains( $first_accounts, 'QA-OTHER-FIELDS' ), 'only escaped public account fields are displayed' );
		check_qa( ! str_contains( $first_accounts, 'QA-unassigned-0&lt;' ) && str_contains( $next_accounts, 'QA-unassigned-0&lt;' ), 'registration page boundary preserves unassigned users' );
	} finally {
		foreach ( $qa_keys as $qa_key ) {
			delete_option( $qa_key );
		}
	}
	ob_start();
	ideal_directory_building( $directory );
	$directory_html = ob_get_clean();
	foreach ( array( 'مدیر همکار', 'مدیر بلوک', 'شمال', 'نگهبان', 'واحد 101', 'در انتظار پذیرش', 'دعوت منقضی شده', '09000000006', '۱۴۰۴/۰۱/۰۱ ۰۳:۳۰' ) as $expected ) {
		check_qa( str_contains( $directory_html, $expected ), 'directory displays ' . $expected );
	}
	check_qa( 1 === substr_count( $directory_html, '>مدیر اصلی<' ), 'primary manager is not duplicated' );
	check_qa( ! str_contains( $directory_html, 'QA-SECRET' ) && ! str_contains( $directory_html, '<script>' ), 'directory hides tokens and escapes labels' );
	as_manager_qa( 1 );
	$rollback_id = wp_generate_uuid4();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Disposable local database only, simulate an interrupted building mutation.
	check_qa( false !== $wpdb->query( 'START TRANSACTION' ), 'start disposable archive transaction' );
	try {
		ideal_archive_receipts(
			$fixture['building'],
			array(
				array(
					'id'        => $rollback_id,
					'type'      => 'unit_save',
					'actor'     => 'test-actor',
					'signature' => 'test-signature',
				),
			)
		);
		check_qa( null !== ideal_archived_receipt( $fixture['building'], $rollback_id ), 'new archive row visible inside transaction' );
	} finally {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Roll back the isolated test insert even on assertion failure.
		$wpdb->query( 'ROLLBACK' );
	}
	check_qa( null === ideal_archived_receipt( $fixture['building'], $rollback_id ), 'archive insert rolls back with transaction' );
	// Use a synthetic future clock to test age and cooldown without sleeping.
	$reminder_policy = array(
		'type'     => 'reminder_settings',
		'building' => $fixture['building'],
		'id'       => wp_generate_uuid4(),
		'days'     => '7',
	);
	$reminder_now    = new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) );
	$reminder_future = $reminder_now->modify( '+8 days' );
	check_qa( 0 === ideal_reminder_run_building( $fixture['building'], $reminder_future ), 'automatic reminders off by default' );
	as_manager_qa( 3 );
	check_qa( 403 === rest_qa( 'POST', $reminder_policy )->get_status(), 'owner cannot enable automation' );
	as_manager_qa( 1 );
	$invalid_policy         = $reminder_policy;
	$invalid_policy['days'] = '8';
	check_qa( 400 === rest_qa( 'POST', $invalid_policy )->get_status(), 'invalid reminder period rejected' );
	ok_qa( $reminder_policy );
	$reminder_invoice = array(
		'type'     => 'invoice',
		'building' => $fixture['building'],
		'id'       => wp_generate_uuid4(),
		'unit'     => $owner_unit_id,
		'role'     => 'owner',
		'amount'   => 45678,
		'title'    => 'QA automatic reminder',
	);
	ok_qa( $reminder_invoice );
	check_qa( 0 === ideal_reminder_run_building( $fixture['building'], $reminder_now ), 'new invoice is not old enough for a reminder' );
	$balance_before = ideal_fund_state( rest_qa( 'GET' )->get_data()[0]['events'] );
	check_qa( ideal_reminder_run_building( $fixture['building'], $reminder_future ) > 0, 'eligible overdue invoice generates internal reminder' );
	check_qa( 0 === ideal_reminder_run_building( $fixture['building'], $reminder_future ), 'same date retry creates no duplicate' );
	check_qa( 0 === ideal_reminder_run_building( $fixture['building'], $reminder_future->modify( '+6 days' ) ), 'weekly cooldown prevents early repetition' );
	$manager_reminders = rest_qa( 'GET' )->get_data()[0];
	check_qa( ideal_fund_state( $manager_reminders['events'] ) === $balance_before, 'automatic reminders do not move funds' );
	$reminder_outbox = $manager_reminders['sms_outbox'];
	as_manager_qa( 3 );
	$visible_notices = array_column( rest_qa( 'GET' )->get_data()[0]['notifications'], 'title' );
	check_qa( in_array( 'یادآوری بدهی شارژ؛ مانده در زمان ارسال: 45,678 تومان', $visible_notices, true ), 'owner sees only their eligible reminder' );
	as_manager_qa( 1 );
	ok_qa(
		array(
			'type'     => 'payment',
			'building' => $fixture['building'],
			'id'       => wp_generate_uuid4(),
			'target'   => $reminder_invoice['id'],
			'amount'   => 45678,
			'method'   => 'cash',
		)
	);
	ideal_reminder_run_building( $fixture['building'], $reminder_future->modify( '+7 days' ) );
	as_manager_qa( 3 );
	$paid_notices = array_column( rest_qa( 'GET' )->get_data()[0]['notifications'], 'title' );
	check_qa( 1 === count( array_keys( $paid_notices, 'یادآوری بدهی شارژ؛ مانده در زمان ارسال: 45,678 تومان', true ) ), 'settled invoice receives no new reminder' );
	as_manager_qa( 1 );
	check_qa( rest_qa( 'GET' )->get_data()[0]['sms_outbox'] === $reminder_outbox, 'automation never prepares or sends SMS' );
	$reminder_policy['id']   = wp_generate_uuid4();
	$reminder_policy['days'] = '0';
	ok_qa( $reminder_policy );
	check_qa( 0 === ideal_reminder_run_building( $fixture['building'], $reminder_future->modify( '+30 days' ) ), 'disable stops scheduled notices' );
	echo 'Automatic in-app reminders: scope, timing, repeat, settlement and no SMS passed.', PHP_EOL;
	// Evict 51 known edits plus any existing acknowledgments from the working window.
	$archive_edits = array();
	for ( $i = 0; $i < 179; ++$i ) {
		$edit = array(
			'type'     => 'print_profile_save',
			'id'       => wp_generate_uuid4(),
			'building' => $fixture['building'],
			'issuer'   => 'QA private issuer ' . $i,
		);
		ok_qa( $edit );
		$archive_edits[] = $edit;
	}
	update_option( 'apartano_qa_archive_probe', $archive_edits[0], false );
	ok_qa( $archive_edits[0] );
	$changed_archive           = $archive_edits[0];
	$changed_archive['issuer'] = 'QA conflicting archive edit';
	check_qa( 409 === rest_qa( 'POST', $changed_archive )->get_status(), 'archived request conflict rejected' );
	$current_archive = rest_qa( 'GET' )->get_data()[0];
	check_qa( 'QA private issuer 178' === $current_archive['print_profile']['issuer'], 'old archived edit cannot replace the last profile' );
	check_qa( 128 === count( $current_archive['structure_receipts'] ) && ! in_array( $archive_edits[0]['id'], array_column( $current_archive['structure_receipts'], 'id' ), true ), 'REST working set remains bounded' );
	ob_start();
	ideal_directory_archive( $fixture['building'], 0 );
	check_qa( '' === ob_get_clean(), 'app manager denied archive access' );
	wp_set_current_user( 1 );
	ob_start();
	ideal_directory_activity( $fixture['building'], 0, 0 );
	$archive_html = ob_get_clean();
	check_qa( str_contains( $archive_html, $archive_edits[50]['id'] ) && str_contains( $archive_html, $archive_edits[1]['id'] ) && ! str_contains( $archive_html, $archive_edits[0]['id'] ), 'first archive page contains the latest fifty evicted requests' );
	check_qa( ! str_contains( $archive_html, 'QA private issuer' ) && ! str_contains( $archive_html, '09000000001' ), 'archive excludes form body and phone' );
	check_qa( 1 === preg_match( '/archive=([0-9]+)/', $archive_html, $archive_match ), 'archive exposes a next cursor' );
	ob_start();
	ideal_directory_activity( $fixture['building'], 0, (int) $archive_match[1] );
	$archive_next = ob_get_clean();
	check_qa( str_contains( $archive_next, $archive_edits[0]['id'] ) && ! str_contains( $archive_next, $archive_edits[1]['id'] ), 'archive cursor has neither overlap nor gap' );
	check_qa( null === ideal_archived_receipt( wp_generate_uuid4(), $archive_edits[0]['id'] ), 'archived replay key scoped to building' );
	as_manager_qa( 1 );
	echo 'Archive eviction, two pages, delayed replay and scoped privacy passed.', PHP_EOL;
	echo 'WordPress directory permissions, manager history and scoped assignments passed.', PHP_EOL;
	echo 'Membership expiry, personal receipt and vote scope, renewal and separate subscription revenue passed.', PHP_EOL;
	return;
}
list( $apartano_smoke_buildings ) = ideal_tables();
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect the actual disposable custom table in the integration test. Inspect persisted fixture rows directly; cached reads would invalidate the upgrade/restore assertion.
$apartano_smoke_count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $apartano_smoke_buildings ) );
if ( '0' !== (string) $apartano_smoke_count ) {
	throw new RuntimeException( 'Test requires the installed plugin and an empty buildings table.' );
}
unset( $_COOKIE['ideal_session'] );
check_qa( rest_qa( 'GET' )->get_status() === 401, 'anonymous must not receive buildings' );
$ids   = array();
$units = array();
foreach ( array( 1, 2 ) as $i ) {
	as_manager_qa( $i );
	$fixture_id = wp_generate_uuid4();
	$ids[ $i ]  = $fixture_id;
	$floor      = wp_generate_uuid4();
	ok_qa(
		array(
			'type'  => 'building_create',
			'title' => 'QA building ' . $i,
			'id'    => $fixture_id,
		)
	);
	ok_qa(
		array(
			'type'     => 'floor_save',
			'building' => $fixture_id,
			'title'    => 'QA floor',
			'id'       => $floor,
		)
	);
	for ( $j = 1;$j <= 5;$j++ ) {
		$uid           = wp_generate_uuid4();
		$units[ $i ][] = $uid;
		ok_qa(
			array(
				'type'     => 'unit_save',
				'building' => $fixture_id,
				'title'    => (string) $j,
				'id'       => $uid,
				'floor'    => $floor,
				'area'     => 80,
			)
		);
	}
}
foreach ( array( 1, 2 ) as $i ) {
	as_manager_qa( $i );
	$r = rest_qa( 'GET' );
	check_qa( $r->get_status() === 200, 'manager GET' );
	$data = $r->get_data();
	check_qa( count( $data ) === 1 && $data[0]['id'] === $ids[ $i ] && count( $data[0]['units'] ) === 5, 'manager sees only own five units' );
	$r = rest_qa(
		'POST',
		array(
			'type'     => 'floor_save',
			'building' => $ids[ 3 - $i ],
			'title'    => 'Denied',
			'id'       => wp_generate_uuid4(),
		)
	);
	check_qa( in_array( $r->get_status(), array( 403, 404 ), true ), 'foreign edit rejected ' . wp_json_encode( $r->get_data() ) );
}
echo 'WordPress REST and SQLite: anonymous blocked; two building writes; five persisted units per building; cross-building manager read and write isolation passed. No provider contacted.', PHP_EOL;

$invoices = array();
for ( $i = 1; $i <= 2; $i++ ) {
	as_manager_qa( $i );
	foreach ( array( 'owner', 'resident' ) as $member_role ) {
		$invoice_id                     = wp_generate_uuid4();
		$invoices[ $i ][ $member_role ] = $invoice_id;
		ok_qa(
			array(
				'type'     => 'invoice',
				'building' => $ids[ $i ],
				'id'       => $invoice_id,
				'unit'     => $units[ $i ][0],
				'role'     => $member_role,
				'amount'   => 125000,
				'title'    => 'QA invoice ' . $member_role,
			)
		);
	}
}
as_manager_qa( 1 );
$members = array(
	3 => 'owner',
	4 => 'resident',
);
foreach ( $members as $i => $member_role ) {
	$phone = '0900000000' . $i;
	check_qa( ideal_account_create( $phone, 'QA ' . $member_role ), 'create fixture account' );
	ok_qa(
		array(
			'type'     => 'membership',
			'building' => $ids[1],
			'id'       => wp_generate_uuid4(),
			'member'   => $phone,
			'unit'     => $units[1][0],
			'role'     => $member_role,
			'grant'    => true,
		)
	);
}
$payment = wp_generate_uuid4();
$receipt = array(
	'type'     => 'payment',
	'building' => $ids[1],
	'id'       => $payment,
	'target'   => $invoices[1]['resident'],
	'amount'   => 35000,
	'method'   => 'cash',
);
ok_qa( $receipt );
foreach ( $members as $i => $member_role ) {
	as_manager_qa( $i ); // Establish a disposable app session; actual role comes from membership, not this helper.
	$workspace = rest_qa( 'GET' )->get_data();
	check_qa( count( $workspace ) === 1 && $workspace[0]['id'] === $ids[1] && ! ( $workspace[0]['canManage'] ?? false ), 'member sees only assigned building and cannot manage it' );
	check_qa( count( $workspace[0]['units'] ) === 1 && $workspace[0]['units'][0]['id'] === $units[1][0], 'member sees only assigned unit' );
	$visible = array_column( $workspace[0]['events'], null, 'id' );
	check_qa( isset( $visible[ $invoices[1][ $member_role ] ] ) && 125000 === $visible[ $invoices[1][ $member_role ] ]['amount'], 'member sees the matching role invoice' );
	foreach ( $invoices as $building_index => $by_role ) {
		foreach ( $by_role as $invoice_role => $invoice_id ) {
			if ( 1 !== $building_index || $member_role !== $invoice_role ) {
				check_qa( ! isset( $visible[ $invoice_id ] ), 'unassigned invoice must not enter client workspace' );
			}
		}
	}
	check_qa( 'resident' === $member_role ? ( $visible[ $payment ]['amount'] ?? null ) === 35000 : ! isset( $visible[ $payment ] ), 'only the resident can see their receipt' );
	$write = rest_qa( 'POST', array_merge( $receipt, array( 'id' => wp_generate_uuid4() ) ) );
	check_qa( in_array( $write->get_status(), array( 403, 404 ), true ), 'member cannot post a ledger payment' );
}
as_manager_qa( 1 );
ok_qa(
	array(
		'type'     => 'membership',
		'building' => $ids[1],
		'id'       => wp_generate_uuid4(),
		'member'   => '09000000004',
		'unit'     => $units[1][0],
		'role'     => 'resident',
		'grant'    => false,
	)
);
as_manager_qa( 4 );
check_qa( rest_qa( 'GET' )->get_data() === array(), 'revoked resident no longer receives any invoices' );
echo 'Owner/resident scope, foreign invoice exclusion, partial receipt visibility and membership revocation passed.', PHP_EOL;

// A document keeps the unit labels that were valid when it was issued.
as_manager_qa( 1 );
$workspace = rest_qa( 'GET' )->get_data()[0];
$old_unit  = $workspace['units'][0];
$floor_id  = $old_unit['floor'];
$old_docs  = array_column( $workspace['events'], null, 'id' );
$issued    = $old_docs[ $invoices[1]['owner'] ];
check_qa(
	array(
		'number' => '1',
		'block'  => '',
		'floor'  => 'QA floor',
	) === $issued['print_unit'],
	'old document records only unit labels'
);
ok_qa(
	array(
		'type'     => 'floor_save',
		'building' => $ids[1],
		'id'       => wp_generate_uuid4(),
		'target'   => $floor_id,
		'title'    => 'QA renamed floor',
	)
);
ok_qa(
	array(
		'type'     => 'unit_save',
		'building' => $ids[1],
		'id'       => wp_generate_uuid4(),
		'target'   => $old_unit['id'],
		'title'    => '10',
		'block'    => 'B',
		'floor'    => $floor_id,
		'area'     => 80,
	)
);
$new_doc = wp_generate_uuid4();
ok_qa(
	array(
		'type'     => 'invoice',
		'building' => $ids[1],
		'id'       => $new_doc,
		'unit'     => $old_unit['id'],
		'role'     => 'owner',
		'amount'   => 75000,
		'title'    => 'QA second invoice',
	)
);
as_manager_qa( 3 );
$member_events = array_column( rest_qa( 'GET' )->get_data()[0]['events'], null, 'id' );
check_qa( $member_events[ $issued['id'] ]['print_unit'] === $issued['print_unit'], 'existing invoice does not change after unit edit' );
check_qa(
	array(
		'number' => '10',
		'block'  => 'B',
		'floor'  => 'QA renamed floor',
	) === $member_events[ $new_doc ]['print_unit'],
	'new invoice uses edited unit labels'
);
echo 'Invoice unit labels stay unchanged after unit and floor edits; newly issued documents use the updated labels.', PHP_EOL;

as_manager_qa( 3 );
$claim_id = wp_generate_uuid4();
$bitmap   = imagecreatetruecolor( 4, 4 );
ob_start();
imagepng( $bitmap );
// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode a synthetic image fixture for the attachment REST contract.
$png = base64_encode( ob_get_clean() );
ok_qa(
	array(
		'type'      => 'receipt_submit',
		'building'  => $ids[1],
		'id'        => $claim_id,
		'target'    => $new_doc,
		'amount'    => 15000,
		'reference' => 'QA-PRIVATE-RECEIPT',
		'image'     => $png,
	)
);
$read_image = array(
	'type'     => 'attachment_read',
	'id'       => wp_generate_uuid4(),
	'building' => $ids[1],
	'target'   => $claim_id,
);
check_qa( 200 === rest_qa( 'POST', $read_image )->get_status(), 'receipt submitter can preview the attachment' );
as_manager_qa( 2 );
check_qa( in_array( rest_qa( 'POST', $read_image )->get_status(), array( 403, 404 ), true ), 'foreign manager cannot preview the attachment' );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect the actual disposable custom table in the integration test. Inspect persisted fixture rows directly; cached reads would invalidate the upgrade/restore assertion.
$stored_image = $wpdb->get_var( $wpdb->prepare( 'SELECT image FROM %i WHERE building=%s AND id=%s', ideal_attachment_table(), $ids[1], $claim_id ) );
// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode the synthetic image bytes to verify attachment storage.
check_qa( is_string( $stored_image ) && 'WEBP' === substr( base64_decode( $stored_image ), 8, 4 ), 'linked receipt image is persisted as WebP' );
echo 'Private receipt image was linked, converted to WebP and scoped to the authorized building.', PHP_EOL;


as_manager_qa( 1 );
$batch_id       = wp_generate_uuid4();
$batch          = array(
	'id'            => $batch_id,
	'building'      => $ids[1],
	'title'         => 'QA group charge',
	'role'          => 'owner',
	'charge_method' => 'fixed',
	'rates'         => array( 'fixed' => 100000 ),
);
$charge_preview = rest_qa( 'POST', array_merge( $batch, array( 'type' => 'charge_preview' ) ) );
check_qa( 200 === $charge_preview->get_status(), 'manager can preview group charge' );
$rows = $charge_preview->get_data()['rows'];
check_qa( 5 === count( $rows ), 'group preview covers five units' );
foreach ( $rows as &$row ) {
	check_qa( 100000 === $row['calculated'], 'preview has the fixed rate' );
	$row['amount'] = $units[1][0] === $row['unit'] ? 120000 : 0;
}
unset( $row );
$issue = array_merge(
	$batch,
	array(
		'type' => 'charge_issue',
		'rows' => $rows,
	)
);
ok_qa( $issue );
check_qa( 409 === rest_qa( 'POST', $issue )->get_status(), 'duplicate issuance is rejected' );

as_manager_qa( 3 );
$statement = array_column( rest_qa( 'GET' )->get_data()[0]['events'], null, 'id' );
check_qa( 120000 === ( $statement[ $batch_id ]['amount'] ?? null ), 'owner sees the edited group charge' );
$group_claim = wp_generate_uuid4();
ok_qa(
	array(
		'type'      => 'receipt_submit',
		'building'  => $ids[1],
		'id'        => $group_claim,
		'target'    => $batch_id,
		'amount'    => 30000,
		'reference' => 'QA-GROUP-RECEIPT',
		'image'     => $png,
	)
);

as_manager_qa( 1 );
$before      = rest_qa( 'GET' )->get_data()[0]['events'];
$fund_before = ideal_fund_state( $before )['default']['balance'];
check_qa( 120000 === ideal_notice_debt( $before, $statement[ $batch_id ] ), 'pending receipt does not settle the charge' );
$approval_id = wp_generate_uuid4();
$approval    = array(
	'type'     => 'receipt_approve',
	'building' => $ids[1],
	'id'       => $approval_id,
	'target'   => $group_claim,
	'fund'     => 'default',
);
ok_qa( $approval );
$approval['id'] = wp_generate_uuid4();
check_qa( 409 === rest_qa( 'POST', $approval )->get_status(), 'receipt cannot be posted twice' );
$after    = rest_qa( 'GET' )->get_data()[0]['events'];
$payments = array_values( array_filter( $after, static fn( $event ) => ( $event['receipt_id'] ?? '' ) === $group_claim ) );
check_qa( 1 === count( $payments ) && $batch_id === $payments[0]['target'] && 30000 === $payments[0]['amount'], 'one linked payment reaches the ledger' );
check_qa( ideal_fund_state( $after )['default']['balance'] === $fund_before + 30000, 'fund balance rises by the approved receipt only' );

as_manager_qa( 3 );
$statement = rest_qa( 'GET' )->get_data()[0]['events'];
$visible   = array_column( $statement, null, 'id' );
check_qa( isset( $visible[ $approval_id ] ) && 90000 === ideal_notice_debt( $statement, $visible[ $batch_id ] ), 'owner statement shows the linked payment and 90000 remaining' );
echo 'Group charge, receipt approval, fund balance and owner statement reconcile.', PHP_EOL;

if ( $fixture_path ) {
	$fixture = array(
		'building'      => $ids[1],
		'target'        => $claim_id,
		'sha256'        => hash( 'sha256', $stored_image ),
		'group_invoice' => $batch_id,
	);
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write a local disposable CI receipt fixture for the upgrade/restore comparison.
	check_qa( false !== file_put_contents( $fixture_path, wp_json_encode( $fixture ) ), 'receipt fixture was saved' );
}
