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
