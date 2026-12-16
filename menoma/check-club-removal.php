<?php
/** Test club contact removal only in a disposable local WordPress. */
if (PHP_SAPI!=='cli' || $argc!==2 || getenv('MENOMA_DISPOSABLE_WP')!=='1') {
    exit(2);
}
require rtrim($argv[1],'/').'/wp-load.php';
function club_check($condition,$message) {
    if (!$condition) { throw new RuntimeException($message); }
}
club_check(wp_get_environment_type()==='local'
    && in_array(wp_parse_url(home_url(),PHP_URL_HOST),array('localhost','127.0.0.1','::1'),true)
    && function_exists('srm_club_remove_order_contact'),'Disposable localhost WordPress with MenuMa required.');
$fixtures=array();
foreach (array('A','B') as $label) {
    $login='club-qa-'.bin2hex(random_bytes(6));
    $manager=wp_insert_user(array('user_login'=>$login,'user_pass'=>wp_generate_password(24),'user_email'=>$login.'@example.invalid','role'=>'srm_manager'));
    club_check(is_int($manager)&&$manager>0,'Synthetic manager');
    $rid=wp_insert_post(array('post_type'=>'srm_restaurant','post_status'=>'publish','post_title'=>'QA Restaurant '.$label,'post_author'=>$manager),true);
    club_check(is_int($rid)&&$rid>0,'Synthetic restaurant');
    $data=array('restaurant'=>$rid,'club_consent'=>true,'club_phone'=>'09000000001','name'=>'آزمایش','table'=>'۱۲','total'=>45000,'items'=>array(array('title'=>'نمونه \\ A','qty'=>1,'price'=>45000)));
    $order=wp_insert_post(array('post_type'=>'srm_order','post_status'=>'private','post_title'=>'QA Order '.$label,'meta_input'=>array('_srm_restaurant'=>$rid,'_srm_data'=>wp_slash($data),'_srm_order_state'=>'served')),true);
    club_check(is_int($order)&&$order>0,'Synthetic order');
    $fixtures[]=array($manager,$rid,$order,get_post_meta($order,'_srm_data',true));
}
[[$manager,$rid,$order,$original],[$other_manager,$other_rid,$other_order,$other_original]]=$fixtures;
wp_set_current_user(0);
club_check(srm_club_remove_order_contact($rid,$order,'09000000001')==='denied','Not signed in');
wp_set_current_user($manager);
club_check(srm_club_remove_order_contact($other_rid,$other_order,'09000000001')==='denied','Foreign restaurant denied');
club_check(srm_club_remove_order_contact($rid,$other_order,'09000000001')==='denied','Foreign order denied even with own restaurant');
club_check(srm_club_remove_order_contact($rid,$order,'09000000002')==='unchanged','Wrong phone cannot remove a contact');
club_check(get_post_meta($order,'_srm_data',true)===$original,'Wrong phone leaves order intact');
club_check(srm_club_remove_order_contact($rid,$order,'۰۹۰۰۰۰۰۰۰۰۱')==='removed','Own matching order scrubbed');
$original['club_phone']=''; $original['club_consent']=false;
club_check(get_post_meta($order,'_srm_data',true)===$original && get_post_meta($order,'_srm_order_state',true)==='served','Only contact fields changed');
club_check(srm_club_remove_order_contact($rid,$order,'09000000001')==='unchanged','Repeat is harmless');
club_check(get_post_meta($other_order,'_srm_data',true)===$other_original,'Matching phone in another restaurant left untouched');
echo "MenuMa local WordPress: scoped club removal, exact order preservation and repeat checks passed.\n";

// A preview includes accepted, pending and archived contacts, but never foreign or public records.
$archived=wp_insert_post(array('post_type'=>'srm_order','post_status'=>'private','post_title'=>'QA old order','post_date'=>'2024-01-02 12:00:00','meta_input'=>array('_srm_restaurant'=>$rid,'_srm_data'=>array_replace($original,array('club_phone'=>'۰۹۰۰۰۰۰۰۰۰۱','club_consent'=>true)),'_srm_order_state'=>'new')),true);
club_check(is_int($archived)&&$archived>0,'Older private order seeded');
$filler_ids=array();
for ($i=0;$i<200;$i++) {
    $fixture=wp_insert_post(array('post_type'=>'srm_order','post_status'=>'private','post_title'=>'QA later order','meta_input'=>array('_srm_restaurant'=>$rid,'_srm_data'=>$original)),true);
    club_check(is_int($fixture)&&$fixture>0,'New order fills first page');
    $filler_ids[]=$fixture;
}
foreach (array(array('publish',$rid),array('private',$other_rid)) as [$status,$payload_owner]) {
    $fixture=wp_insert_post(array('post_type'=>'srm_order','post_status'=>$status,'post_title'=>'QA excluded order','meta_input'=>array('_srm_restaurant'=>$rid,'_srm_data'=>array('restaurant'=>$payload_owner,'club_phone'=>'09000000001','club_consent'=>true))),true);
    club_check(is_int($fixture)&&$fixture>0,'Excluded order seeded');
}
$archive_before=get_post_meta($archived,'_srm_data',true);
$preview=srm_club_removal_preview($rid,'+98 900 000 0001');
club_check($preview['matches']===1 && $preview['complete']===true,'Only the matching second-page private order is counted');
club_check(preg_match('/^[a-f0-9]{64}$/D',$preview['fingerprint'])===1,'Only an opaque fingerprint is retained, no order IDs');
club_check(srm_club_removal_preview($rid,'۰۹۰۰۰۰۰۰۰۰۱')===$preview,'Normalized forms of the same phone produce the same preview');
$miss=srm_club_removal_preview($rid,'09000000002');
club_check($miss['matches']===0 && $miss['complete']===true,'Valid but nonmatching phone returns zero');
update_post_meta($archived,'_srm_data',wp_slash($original));
update_post_meta($order,'_srm_data',wp_slash($archive_before));
$replacement=srm_club_removal_preview($rid,'09000000001');
club_check($replacement['matches']===1 && $replacement['fingerprint']!==$preview['fingerprint'],'Same count with a replaced order changes the fingerprint');
update_post_meta($archived,'_srm_data',wp_slash($archive_before));
update_post_meta($order,'_srm_data',wp_slash($original));
club_check(srm_club_removal_preview($rid,'incorrect')===null,'Invalid number is not treated as an empty match');
club_check(srm_club_removal_preview($other_rid,'09000000001')===null,'Foreign restaurant preview denied');
wp_set_current_user(0);
club_check(srm_club_removal_preview($rid,'09000000001')===null,'Anonymous preview denied');
club_check(get_post_meta($archived,'_srm_data',true)===$archive_before && get_post_meta($other_order,'_srm_data',true)===$other_original,'Preview did not touch either ledger');
$issued=1760000000;
$proof=srm_club_preview_proof($preview,$issued);
club_check(is_string($proof)&&!str_contains($proof,'09000000001'),'Proof never contains the phone');
club_check(srm_club_preview_proof_matches($proof,$preview,$issued+599),'Unchanged preview can be checked within ten minutes');
club_check(!srm_club_preview_proof_matches($proof,$preview,$issued+600),'Proof expires at ten minutes');
club_check(!srm_club_preview_proof_matches($proof,$preview,$issued-1),'Future-dated proof rejected');
club_check(!srm_club_preview_proof_matches($proof,$replacement,$issued+10),'Same count cannot authorize a different matched set');
club_check(!srm_club_preview_proof_matches($proof, null,$issued+10),'No same-manager preview means no valid proof');
club_check(!srm_club_preview_proof_matches(substr($proof,0,-1).($proof[-1]==='0'?'1':'0'),$preview,$issued+10),'Modified proof rejected');
club_check(srm_club_preview_proof($miss,$issued)===null,'No proof for zero matches');
club_check(srm_club_preview_proof(array_replace($preview,array('complete'=>false)),$issued)===null,'No proof for a partial scan');
echo "MenuMa local WordPress: paginated contact count, same-restaurant scope, expiry and no-write checks passed.\n";

wp_set_current_user($manager);
club_check(!isset($preview['ids']),'The public-facing preview data never includes IDs');
club_check(srm_club_verified_removal_ids($rid,'۰۹۰۰۰۰۰۰۰۰۱',$proof,$issued+10)===array($archived),'Verified snapshot resolves only the exact old matching order');
club_check(srm_club_verified_removal_ids($rid,'09000000001',$proof,$issued+600)===null,'Expired proof never resolves IDs');
club_check(srm_club_verified_removal_ids($rid,'09000000002',$proof,$issued+10)===null,'Wrong phone never resolves IDs');
club_check(srm_club_verified_removal_ids($other_rid,'09000000001',$proof,$issued+10)===null,'Wrong restaurant never resolves IDs');
update_post_meta($archived,'_srm_data',wp_slash($original));
update_post_meta($order,'_srm_data',wp_slash($archive_before));
club_check(srm_club_verified_removal_ids($rid,'09000000001',$proof,$issued+10)===null,'Replacing one match at the same count is rejected');
club_check(get_post_meta($order,'_srm_data',true)===$archive_before,'Verification did not write the replacement order');
wp_set_current_user(0);
club_check(srm_club_verified_removal_ids($rid,'09000000001',$proof,$issued+10)===null,'Anonymous verified ID resolution is denied');
echo "MenuMa local WordPress: verified ID set is internal, exact, scoped and read-only.
";

wp_set_current_user($manager);
update_post_meta($archived,'_srm_data',wp_slash($archive_before));
$bulk_preview=srm_club_removal_preview($rid,'09000000001');
$bulk_proof=srm_club_preview_proof($bulk_preview,time());
$bulk_nonce=wp_create_nonce('srm_club_bulk_remove_'.$rid);
club_check($bulk_preview['matches']===2,'Two synthetic orders match');
club_check(srm_club_remove_verified_contacts($rid,'09000000001',$bulk_proof,$bulk_nonce,false)['status']==='denied','No write without explicit confirmation');
club_check(srm_club_remove_verified_contacts($rid,'09000000001',$bulk_proof,'wrong',true)['status']==='denied','No write with wrong nonce');
club_check(srm_club_remove_verified_contacts($other_rid,'09000000001',$bulk_proof,$bulk_nonce,true)['status']==='denied','No write to another restaurant');
club_check(get_post_meta($order,'_srm_data',true)===$archive_before && get_post_meta($archived,'_srm_data',true)===$archive_before,'Both orders intact after denied actions');
$expected_first=srm_club_scrub_order(get_post_meta($order,'_srm_data',true),$rid,$rid,'09000000001');
$expected_archive=srm_club_scrub_order($archive_before,$rid,$rid,'09000000001');
$reject_archive=static function($proceed,$post_id,$key) use ($archived) {
    return $post_id===$archived && $key==='_srm_data'?false:$proceed;
};
add_filter('update_post_metadata',$reject_archive,10,3);
$bulk=srm_club_remove_verified_contacts($rid,'09000000001',$bulk_proof,$bulk_nonce,true);
remove_filter('update_post_metadata',$reject_archive,10);
club_check($bulk===array('status'=>'partial','matched'=>2,'removed'=>1),'Partial write is reported, not called a complete success');
club_check(get_post_meta($order,'_srm_data',true)===$expected_first && get_post_meta($archived,'_srm_data',true)===$archive_before,'Only first order contact changed before a conflict');
club_check(srm_club_remove_verified_contacts($rid,'09000000001',$bulk_proof,$bulk_nonce,true)['status']==='stale','New preview required after partial write');
$fresh=srm_club_preview_proof(srm_club_removal_preview($rid,'09000000001'),time());
club_check(srm_club_remove_verified_contacts($rid,'09000000001',$fresh,$bulk_nonce,true)===array('status'=>'removed','matched'=>1,'removed'=>1),'Fresh confirmation clears only remaining contact');
club_check(get_post_meta($archived,'_srm_data',true)===$expected_archive && get_post_meta($archived,'_srm_order_state',true)==='new','Archived order contents and state preserved');
club_check(get_post_meta($other_order,'_srm_data',true)===$other_original,'Foreign restaurant order preserved');
echo "MenuMa local WordPress: guarded batch, partial reporting and fresh preview verified.
";

$limit_phone='09000000003';
$limit_data=array_replace($original,array('club_phone'=>$limit_phone,'club_consent'=>true));
$over_cap=array_slice($filler_ids,0,srm_club_bulk_limit()+1);
foreach ($over_cap as $id) { update_post_meta($id,'_srm_data',wp_slash($limit_data)); }
$limit_preview=srm_club_removal_preview($rid,$limit_phone);
club_check($limit_preview['matches']===31,'Preview reports the true count rather than truncating to the write limit');
$render_summary=static function ($snapshot) {
 ob_start();
 srm_render_club_preview_summary($snapshot);
 return ob_get_clean();
};
$summary=$render_summary($limit_preview);
club_check(strpos($summary,'data-srm-club-matches="31"')!==false && strpos($summary,'از سقف')!==false && strpos($summary,'تک‌سفارش')!==false,'Over-cap preview retains the full count and points to single-order removal');
foreach (array($limit_phone,$limit_preview['fingerprint'],'<form','<input') as $private) {
 club_check(strpos($summary,$private)===false,'Manager preview is read-only and carries no contact or proof fields');
}
$partial_summary=$render_summary(array_replace($limit_preview,array('complete'=>false)));
club_check(strpos($partial_summary,'بررسی کامل نبود')!==false && strpos($partial_summary,'از سقف')===false,'Incomplete count is never treated as a complete over-cap result');
club_check(strpos($render_summary($miss),'هیچ سفارشی با این شماره پیدا نشد')!==false,'A complete zero count explains the empty result');
club_check(strpos($render_summary($preview),'از سقف')===false,'A single match is not over the batch limit');
$limit_proof=srm_club_preview_proof($limit_preview,time());
$over=srm_club_remove_verified_contacts($rid,$limit_phone,$limit_proof,$bulk_nonce,true);
club_check($over===array('status'=>'limit','matched'=>31,'removed'=>0),'Over-limit bulk run rejects the whole batch');
foreach ($over_cap as $id) { club_check(get_post_meta($id,'_srm_data',true)===$limit_data,'No order is changed on over-limit rejection'); }
echo "MenuMa local WordPress: all 31 checked records retain contact data when the batch limit is exceeded.
";
