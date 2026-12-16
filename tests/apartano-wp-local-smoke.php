<?php
// Run only with WP-CLI against a fresh, disposable local WordPress database.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type()
     || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) {
    throw new RuntimeException( 'Refusing to run outside disposable localhost WordPress.' );
}
global $wpdb;
list( $apartano_smoke_buildings ) = ideal_tables();
$apartano_smoke_count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $apartano_smoke_buildings ) );
if ( '0' !== (string) $apartano_smoke_count ) {
    throw new RuntimeException( 'Test requires the installed plugin and an empty buildings table.' );
}
function check_qa($condition,$name){if(!$condition)throw new RuntimeException($name);}
function as_manager_qa($i){
 wp_set_current_user(0);
 $phone='0900000000'.$i;
 ideal_account_create($phone,'QA manager '.$i);
 $token=bin2hex(random_bytes(32));
 set_transient('ideal_s_'.hash('sha256',$token),$phone,300);
 $_COOKIE['ideal_session']=$token;
}
function rest_qa($method,$body=null){
 $req=new WP_REST_Request($method,'/ideal/v1/workspace');
 $req->set_header('X-Ideal-App','1');
 $req->set_header('Origin',rtrim(home_url('/'),'/'));
 $req->set_header('Content-Type','application/json');
 if($body!==null)$req->set_body(wp_json_encode($body));
 return rest_do_request($req);
}
function ok_qa($body){
 $r=rest_qa('POST',$body);
 check_qa($r->get_status()===200,$body['type'].': '.wp_json_encode($r->get_data(),JSON_UNESCAPED_UNICODE));
}
unset($_COOKIE['ideal_session']);
check_qa(rest_qa('GET')->get_status()===401,'anonymous must not receive buildings');
$ids=[];$units=[];
foreach([1,2] as $i){
 as_manager_qa($i);
 $id=wp_generate_uuid4();$ids[$i]=$id;$floor=wp_generate_uuid4();
 ok_qa(['type'=>'building_create','title'=>'QA building '.$i,'id'=>$id]);
 ok_qa(['type'=>'floor_save','building'=>$id,'title'=>'QA floor','id'=>$floor]);
 for($j=1;$j<=5;$j++){
  $uid=wp_generate_uuid4();$units[$i][]=$uid;
  ok_qa(['type'=>'unit_save','building'=>$id,'title'=>(string)$j,'id'=>$uid,'floor'=>$floor,'area'=>80]);
 }
}
foreach([1,2] as $i){
 as_manager_qa($i);
 $r=rest_qa('GET');
 check_qa($r->get_status()===200,'manager GET');
 $data=$r->get_data();
 check_qa(count($data)===1&&$data[0]['id']===$ids[$i]&&count($data[0]['units'])===5,'manager sees only own five units');
 $r=rest_qa('POST',['type'=>'floor_save','building'=>$ids[3-$i],'title'=>'Denied','id'=>wp_generate_uuid4()]);
 check_qa(in_array($r->get_status(),[403,404],true),'foreign edit rejected '.wp_json_encode($r->get_data()));
}
echo "WordPress REST and SQLite: anonymous blocked; two building writes; five persisted units per building; cross-building manager read and write isolation passed. No provider contacted.",PHP_EOL;

$invoices = array();
for ( $i = 1; $i <= 2; $i++ ) {
 as_manager_qa( $i );
 foreach ( array( 'owner', 'resident' ) as $role ) {
  $invoice_id = wp_generate_uuid4();
  $invoices[$i][$role] = $invoice_id;
  ok_qa( array( 'type'=>'invoice', 'building'=>$ids[$i], 'id'=>$invoice_id, 'unit'=>$units[$i][0], 'role'=>$role, 'amount'=>125000, 'title'=>'QA invoice '.$role ) );
 }
}
as_manager_qa( 1 );
$members = array( 3=>'owner', 4=>'resident' );
foreach ( $members as $i=>$role ) {
 $phone = '0900000000'.$i;
 check_qa( ideal_account_create( $phone, 'QA '.$role ), 'create fixture account' );
 ok_qa( array( 'type'=>'membership', 'building'=>$ids[1], 'id'=>wp_generate_uuid4(), 'member'=>$phone, 'unit'=>$units[1][0], 'role'=>$role, 'grant'=>true ) );
}
$payment = wp_generate_uuid4();
$receipt = array( 'type'=>'payment', 'building'=>$ids[1], 'id'=>$payment, 'target'=>$invoices[1]['resident'], 'amount'=>35000, 'method'=>'cash' );
ok_qa( $receipt );
foreach ( $members as $i=>$role ) {
 as_manager_qa( $i ); // Establish a disposable app session; actual role comes from membership, not this helper.
 $workspace = rest_qa( 'GET' )->get_data();
 check_qa( count($workspace)===1 && $workspace[0]['id']===$ids[1] && ! ($workspace[0]['canManage'] ?? false), 'member sees only assigned building and cannot manage it' );
 check_qa( count($workspace[0]['units'])===1 && $workspace[0]['units'][0]['id']===$units[1][0], 'member sees only assigned unit' );
 $visible = array_column( $workspace[0]['events'], null, 'id' );
 check_qa( isset($visible[$invoices[1][$role]]) && $visible[$invoices[1][$role]]['amount']===125000, 'member sees the matching role invoice' );
 foreach ( $invoices as $building_index=>$by_role ) {
  foreach ( $by_role as $invoice_role=>$invoice_id ) {
   if ( 1 !== $building_index || $role !== $invoice_role ) check_qa( ! isset($visible[$invoice_id]), 'unassigned invoice must not enter client workspace' );
  }
 }
 check_qa( 'resident' === $role ? ($visible[$payment]['amount'] ?? null)===35000 : !isset($visible[$payment]), 'only the resident can see their receipt' );
 $write = rest_qa( 'POST', array_merge($receipt,array('id'=>wp_generate_uuid4())) );
 check_qa( in_array($write->get_status(),array(403,404),true), 'member cannot post a ledger payment' );
}
as_manager_qa( 1 );
ok_qa( array( 'type'=>'membership','building'=>$ids[1],'id'=>wp_generate_uuid4(),'member'=>'09000000004','unit'=>$units[1][0],'role'=>'resident','grant'=>false ) );
as_manager_qa( 4 );
check_qa( rest_qa('GET')->get_data()===array(), 'revoked resident no longer receives any invoices' );
echo "Owner/resident scope, foreign invoice exclusion, partial receipt visibility and membership revocation passed.",PHP_EOL;

// A document keeps the unit labels that were valid when it was issued.
as_manager_qa( 1 );
$workspace = rest_qa( 'GET' )->get_data()[0];
$old_unit  = $workspace['units'][0];
$floor_id  = $old_unit['floor'];
$old_docs  = array_column( $workspace['events'], null, 'id' );
$issued    = $old_docs[ $invoices[1]['owner'] ];
check_qa( $issued['print_unit'] === array( 'number'=>'1', 'block'=>'', 'floor'=>'QA floor' ), 'old document records only unit labels' );
ok_qa( array( 'type'=>'floor_save', 'building'=>$ids[1], 'id'=>wp_generate_uuid4(), 'target'=>$floor_id, 'title'=>'QA renamed floor' ) );
ok_qa( array( 'type'=>'unit_save', 'building'=>$ids[1], 'id'=>wp_generate_uuid4(), 'target'=>$old_unit['id'], 'title'=>'10', 'block'=>'B', 'floor'=>$floor_id, 'area'=>80 ) );
$new_doc = wp_generate_uuid4();
ok_qa( array( 'type'=>'invoice', 'building'=>$ids[1], 'id'=>$new_doc, 'unit'=>$old_unit['id'], 'role'=>'owner', 'amount'=>75000, 'title'=>'QA second invoice' ) );
as_manager_qa( 3 );
$member_events = array_column( rest_qa( 'GET' )->get_data()[0]['events'], null, 'id' );
check_qa( $member_events[ $issued['id'] ]['print_unit'] === $issued['print_unit'], 'existing invoice does not change after unit edit' );
check_qa( $member_events[ $new_doc ]['print_unit'] === array( 'number'=>'10', 'block'=>'B', 'floor'=>'QA renamed floor' ), 'new invoice uses edited unit labels' );
echo "Invoice unit labels stay unchanged after unit and floor edits; newly issued documents use the updated labels.", PHP_EOL;

as_manager_qa( 1 );
$expense_id = wp_generate_uuid4();
$new_expense = array( 'type'=>'expense', 'building'=>$ids[1], 'id'=>$expense_id, 'amount'=>4500, 'title'=>'QA elevator expense', 'category'=>'maintenance' );
ok_qa( $new_expense );
check_qa( 409 === rest_qa( 'POST', $new_expense )->get_status(), 'a retry with the same request ID cannot insert a duplicate expense' );
$workspace = rest_qa( 'GET' )->get_data()[0];
$matching = array_values( array_filter( $workspace['events'], static fn( $event ) => $event['id'] === $expense_id ) );
check_qa( 1 === count( $matching ) && 4500 === $matching[0]['amount'], 'the workspace confirms exactly one expense after retry' );
echo "Expense retry keeps exactly one persisted document and the workspace confirms its amount.", PHP_EOL;

// Exercise both calendar modes through the workspace route and persisted ledger.
$today = ( new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) ) )->format( 'Y-m-d' );
$parts = ideal_persian_date_parts( $today );
check_qa( null !== $parts, 'today is in the supported Solar Hijri range' );
$periods = array( 'persian'=>sprintf( 'j-%04d-%02d', $parts['year'], $parts['month'] ), 'legacy'=>substr( $today, 0, 7 ) );
foreach ( $periods as $mode=>$period ) {
 $rule = array(
  'type'=>'recurring_save', 'building'=>$ids[1], 'id'=>wp_generate_uuid4(),
  'kind'=>'expense', 'title'=>'QA recurring '.$mode, 'on'=>$today,
  'amount'=>20700, 'fund'=>'default', 'category'=>'maintenance',
 );
 if ( 'persian' === $mode ) {
  $rule['calendar'] = 'persian';
 }
 ok_qa( $rule );
 $events = array_column( rest_qa( 'GET' )->get_data()[0]['events'], null, 'id' );
 check_qa( isset( $events[$rule['id']] ) && ( $events[$rule['id']]['calendar'] ?? 'legacy' ) === $mode, 'calendar persisted on the saved rule' );
 check_qa( ! in_array( $rule['id'], array_column( $events, 'recurring_id' ), true ), 'saving a rule creates no expense' );
 $run = array( 'type'=>'recurring_run', 'building'=>$ids[1], 'id'=>wp_generate_uuid4(), 'target'=>$rule['id'] );
 if ( 'persian' === $mode ) {
  check_qa( 409 === rest_qa( 'POST', $run )->get_status(), 'Solar Hijri confirmation needs an explicit period' );
  check_qa( 409 === rest_qa( 'POST', $run + array( 'period'=>'j-1300-01' ) )->get_status(), 'stale Solar Hijri confirmation rejected' );
  $run['period'] = $period;
 }
 ok_qa( $run );
 $retry = array_replace( $run, array( 'id'=>wp_generate_uuid4() ) );
 check_qa( 409 === rest_qa( 'POST', $retry )->get_status(), 'a different request ID cannot issue the same monthly expense twice' );
 $events = array_column( rest_qa( 'GET' )->get_data()[0]['events'], null, 'id' );
 $posted = array_values( array_filter( $events, static fn( $event ) => ( $event['recurring_id'] ?? null ) === $rule['id'] ) );
 check_qa( 1 === count( $posted ) && 'expense' === $posted[0]['type'] && 20700 === $posted[0]['amount'], 'one expense with the correct amount persisted' );
 check_qa( $period === $posted[0]['recurring_period'] && $today === $posted[0]['recurring_due'], 'document retains its exact cycle and due date' );
 check_qa( $period === $events[$run['id']]['period'] && array( $posted[0]['id'] ) === $events[$run['id']]['documents'], 'execution history links the same document and period' );
}
echo "Solar Hijri and legacy recurring expenses passed through WordPress REST and persisted exactly once per calendar period.", PHP_EOL;

$before = rest_qa( 'GET' )->get_data()[0]['events'];
$preview_input = array(
	'type'=>'charge_preview', 'building'=>$ids[1], 'id'=>wp_generate_uuid4(),
	'charge_method'=>'fixed', 'rates'=>array( 'fixed'=>25000 ),
	'title'=>'QA Solar Hijri rental preview', 'role'=>'resident', 'rental_period'=>'j-1403-12',
);
check_qa( 409 === rest_qa( 'POST', $preview_input )->get_status(), 'a new building must set its formula first' );
$settings_payload = array_replace( $preview_input, array( 'type'=>'charge_settings_save', 'id'=>wp_generate_uuid4() ) );
as_manager_qa( 2 );
check_qa( 403 === rest_qa( 'POST', $settings_payload )->get_status(), 'another building manager cannot modify the formula' );
check_qa( empty( rest_qa( 'GET' )->get_data()[0]['charge_settings'] ), 'other building still has no formula' );
as_manager_qa( 1 );
ok_qa( $settings_payload );
check_qa( array( 'charge_method'=>'fixed', 'rates'=>array( 'fixed'=>25000 ), 'vacancy'=>'include' ) === rest_qa( 'GET' )->get_data()[0]['charge_settings'], 'formula saved separately from issuance' );
check_qa( $before === rest_qa( 'GET' )->get_data()[0]['events'], 'settings alone never write an invoice' );
$disagree = array_replace( $preview_input, array( 'charge_method'=>'area', 'rates'=>array( 'area'=>12345 ), 'rental_period'=>'' ) );
$stored_quote = rest_qa( 'POST', $disagree );
check_qa( 25000 === ( $stored_quote->get_data()['rows'][0]['amount'] ?? null ), 'preview uses only the saved formula' );
check_qa( 409 === rest_qa( 'POST', array_replace( $disagree, array( 'type'=>'charge_issue', 'rows'=>$stored_quote->get_data()['rows'] ) ) )->get_status(), 'issue is rejected when quoted formula no longer matches' );
$response = rest_qa( 'POST', $preview_input );
$rental = $response->get_data()['rental'] ?? array();
check_qa( 200 === $response->get_status() && true === ( $rental['preview_only'] ?? false ), 'Solar Hijri rental quote is available in manager preview' );
check_qa( array( 'start'=>'2025-02-19', 'end'=>'2025-03-20' ) === $rental['bounds'], 'preview has the exact Solar Hijri period boundary' );
$repeat = rest_qa( 'POST', array_replace( $preview_input, array( 'id'=>wp_generate_uuid4() ) ) );
check_qa( 200 === $repeat->get_status() && $rental === $repeat->get_data()['rental'], 'unchanged preview is stable across request IDs' );
foreach ( array( array( 'role'=>'owner' ), array( 'rental_period'=>'j-1404-01' ) ) as $different ) {
 $other = rest_qa( 'POST', array_replace( $preview_input, $different ) );
 check_qa( 200 === $other->get_status() && $rental['token'] !== $other->get_data()['rental']['token'], 'another role or period cannot reuse the same preview confirmation' );
}
$issue = rest_qa( 'POST', array_replace( $preview_input, array( 'type'=>'charge_issue', 'rows'=>$response->get_data()['rows'], 'rental_token'=>$rental['token'] ) ) );
check_qa( 400 === $issue->get_status(), 'a preview token cannot issue a Solar Hijri rental cycle yet' );
check_qa( $before === rest_qa( 'GET' )->get_data()[0]['events'], 'preview and rejected issuance do not alter any ledger entries' );
echo "Solar Hijri rental preview is read-only through WordPress REST; issuance remains disabled.", PHP_EOL;

$legacy_input = array_replace( $preview_input, array( 'id'=>wp_generate_uuid4(), 'rental_period'=>'2025-02' ) );
$legacy = rest_qa( 'POST', $legacy_input );
check_qa( 200 === $legacy->get_status(), 'legacy preview is available' );
$wrong_confirmation = rest_qa( 'POST', array_replace( $legacy_input, array(
 'type'=>'charge_issue', 'rows'=>$legacy->get_data()['rows'], 'rental_token'=>$rental['token'],
) ) );
check_qa( 409 === $wrong_confirmation->get_status(), 'a Persian preview token cannot confirm a Gregorian issue request' );
check_qa( $before === rest_qa( 'GET' )->get_data()[0]['events'], 'cross-calendar confirmation leaves the ledger unchanged' );
ok_qa( array_replace( $legacy_input, array(
 'type'=>'charge_issue', 'rows'=>$legacy->get_data()['rows'], 'rental_token'=>$legacy->get_data()['rental']['token'],
) ) );
$before = rest_qa( 'GET' )->get_data()[0]['events'];
check_qa( 409 === rest_qa( 'POST', $preview_input )->get_status(), 'regular Persian quote cannot overlap issued Gregorian days' );
$transition_input = $preview_input + array( 'rental_transition_preview'=>true );
$transition = rest_qa( 'POST', $transition_input );
$quote = $transition->get_data()['rental'] ?? array();
check_qa( 200 === $transition->get_status() && true === ( $quote['preview_only'] ?? false ), 'explicit transition is available only as a preview' );
check_qa( array( 'start'=>'2025-03-01', 'end'=>'2025-03-20' ) === $quote['bounds'], 'the transition begins after the closed cycle' );
check_qa( $rental['token'] !== $quote['token'], 'the transition does not reuse the full-month preview confirmation' );
check_qa( 20 === $quote['transition']['covered_days'] && 30 === $quote['transition']['month_days'], 'effective and denominator lengths are separately exposed' );
check_qa( 409 === rest_qa( 'POST', array_replace( $transition_input, array( 'rental_period'=>'j-1404-01' ) ) )->get_status(), 'stale transition month is rejected' );
check_qa( 400 === rest_qa( 'POST', array_replace( $transition_input, array( 'type'=>'charge_issue', 'rows'=>$transition->get_data()['rows'], 'rental_token'=>$quote['token'] ) ) )->get_status(), 'the transition quote cannot issue an invoice' );
check_qa( $before === rest_qa( 'GET' )->get_data()[0]['events'], 'the ledger is untouched by transition preview and rejected issuance' );
echo "The rental calendar transition passed WordPress REST coverage without ledger changes.", PHP_EOL;


as_manager_qa( 1 );
$workspace_1 = rest_qa( 'GET' )->get_data()[0];
$original_invoice_balance = ideal_invoice_balance( $workspace_1['events'], array_column( $workspace_1['events'], null, 'id' )[ $invoices[1]['resident'] ] );
$deposit_base = array( 'type'=>'advance_deposit', 'building'=>$ids[1], 'unit'=>$units[1][0], 'role'=>'resident', 'fund'=>'default', 'amount'=>22000, 'reference'=>'' );
$receipts = array();
foreach ( array( 'bank', 'cash', 'pos' ) as $method ) {
 $id = wp_generate_uuid4();
 ok_qa( $deposit_base + array( 'id'=>$id, 'method'=>$method ) );
 $receipts[ $method ] = $id;
}
$after = rest_qa( 'GET' )->get_data()[0];
$indexed_deposits = array_column( $after['events'], null, 'id' );
foreach ( $receipts as $method=>$id ) {
 $event = $indexed_deposits[ $id ];
 check_qa( $method === $event['method'] && '' === $event['reference'] && ! isset( $event['target'] ) && ! isset( $event['has_image'] ), 'receipt stores method but does not require invoice, reference or photo' );
}
check_qa( ideal_fund_state( $after['events'] )['default']['balance'] - ideal_fund_state( $workspace_1['events'] )['default']['balance'] === 66000, 'each method adds to selected fund exactly once' );
check_qa( $original_invoice_balance === ideal_invoice_balance( $after['events'], $indexed_deposits[ $invoices[1]['resident'] ] ), 'invoice remains unchanged' );
check_qa( 409 === rest_qa( 'POST', $deposit_base + array( 'id'=>$receipts['pos'], 'method'=>'pos' ) )->get_status(), 'same request cannot record twice' );
check_qa( 400 === rest_qa( 'POST', $deposit_base + array( 'id'=>wp_generate_uuid4(), 'method'=>'unknown' ) )->get_status(), 'invalid payment method denied' );
check_qa( 400 === rest_qa( 'POST', array_replace( $deposit_base, array( 'unit'=>$units[2][0], 'id'=>wp_generate_uuid4(), 'method'=>'cash' ) ) )->get_status(), 'unit from another building rejected' );
$photo_data = imagecreatetruecolor( 2, 2 );
imagefilledrectangle( $photo_data, 0, 0, 1, 1, imagecolorallocate( $photo_data, 30, 240, 150 ) );
ob_start();
imagepng( $photo_data );
$png = base64_encode( ob_get_clean() );
$with_photo = wp_generate_uuid4();
$with_reference = array_replace( $deposit_base, array( 'method'=>'pos', 'reference'=>'آزمایش ۹۸۱' ) );
ok_qa( $with_reference + array( 'id'=>$with_photo, 'image'=>$png ) );
check_qa( 409 === rest_qa( 'POST', array_replace( $with_reference, array( 'reference'=>'آزمایش 981', 'id'=>wp_generate_uuid4() ) ) )->get_status(), 'non-empty normalized reference cannot be reused' );
$lookup = array( 'type'=>'attachment_read', 'building'=>$ids[1], 'target'=>$with_photo, 'id'=>wp_generate_uuid4() );
check_qa( 'image/webp' === ( rest_qa( 'POST', $lookup )->get_data()['mime'] ?? '' ), 'manager can open private receipt image' );
as_manager_qa( 3 );
check_qa( 404 === rest_qa( 'POST', $lookup )->get_status(), 'unit member cannot access manager receipt attachment' );
echo "Unit receipts: bank, cash, POS, optional reference and image, duplicate prevention, privacy and unaffected invoice balance passed.", PHP_EOL;
