<?php
/** Seed and verify synthetic records for a disposable MenuMa upgrade rehearsal. */
if (PHP_SAPI !== 'cli' || $argc !== 4 || getenv('MENOMA_DISPOSABLE_WP') !== '1' || !in_array($argv[2],array('seed','before','after'),true)) {
    fwrite(STDERR,"Use MENOMA_DISPOSABLE_WP=1 php check-upgrade.php LOCAL_WP seed|before|after MANIFEST\n");
    exit(2);
}
require rtrim($argv[1],'/').'/wp-load.php';
function upgrade_check($condition,$message) {
    if (!$condition) { throw new RuntimeException($message); }
}
upgrade_check(wp_get_environment_type()==='local' && in_array(wp_parse_url(home_url(),PHP_URL_HOST),array('127.0.0.1','localhost','::1'),true) && function_exists('srm_order_query'),'Disposable local WordPress with MenuMa active is required.');
function upgrade_digest($fixtures) {
    $snapshot=array();
    foreach($fixtures as $ids) {
        [$manager,$restaurant,$food,$order]=$ids;
        foreach(array('srm_restaurant'=>$restaurant,'srm_food'=>$food,'srm_order'=>$order) as $type=>$id) {
            $post=get_post($id);
            upgrade_check($post instanceof WP_Post && $post->post_type===$type,'Missing or changed record type.');
            $meta=get_post_meta($id);
            ksort($meta);
            $snapshot[]=array($post->ID,$post->post_title,$post->post_author,$post->post_status,$meta);
        }
        upgrade_check((int)get_post_field('post_author',$restaurant)===$manager,'Restaurant owner changed.');
        upgrade_check(srm_owns_item($manager,$restaurant,$food,'srm_food'),'Own food no longer accessible.');
        upgrade_check(srm_owns_item($manager,$restaurant,$order,'srm_order'),'Own order no longer accessible.');
        $orders=srm_order_query($restaurant);
        upgrade_check(in_array($order,array_map('intval',wp_list_pluck($orders,'ID')),true),'Old order is missing from restaurant order list.');
        foreach($fixtures as $other) {
            if ($other[1]===$restaurant) { continue; }
            upgrade_check(!srm_owns_item($manager,$restaurant,$other[2],'srm_food'),'Other restaurant food was exposed.');
            upgrade_check(!srm_owns_item($manager,$restaurant,$other[3],'srm_order'),'Other restaurant order was exposed.');
        }
    }
    return hash('sha256',serialize($snapshot));
}
if ($argv[2]==='seed') {
    upgrade_check(!function_exists('srm_food_video_url'),'Seed with the original 0.13.0 package before upgrading.');
    upgrade_check(!file_exists($argv[3]),'Refusing to overwrite an existing manifest.');
    $fixtures=array();
    foreach(array('الف','ب') as $index=>$label) {
        $login='menoma-upgrade-'.bin2hex(random_bytes(6));
        $manager=wp_insert_user(array('user_login'=>$login,'user_pass'=>wp_generate_password(24),'user_email'=>$login.'@example.invalid','role'=>'srm_manager'));
        upgrade_check(is_int($manager),'Failed to seed a synthetic manager.');
        $restaurant=wp_insert_post(array('post_type'=>'srm_restaurant','post_status'=>'publish','post_title'=>'رستوران آزمایشی '.$label,'post_author'=>$manager),true);
        upgrade_check(is_int($restaurant)&&$restaurant>0,'Failed to seed a synthetic restaurant.');
        $price=45000+$index*1000;
        $food=wp_insert_post(array('post_type'=>'srm_food','post_status'=>'publish','post_title'=>'غذای آزمایشی '.$label,'meta_input'=>array('_srm_restaurant'=>$restaurant,'_srm_price'=>$price,'_srm_available'=>'1')),true);
        upgrade_check(is_int($food)&&$food>0,'Failed to seed a synthetic food.');
        $data=array('restaurant'=>$restaurant,'name'=>'مهمان نمونه','table'=>'۱۲','items'=>array(array('id'=>$food,'title'=>'غذای آزمایشی '.$label,'qty'=>2,'price'=>$price)),'subtotal'=>$price*2,'discount'=>0,'coupon'=>'','club_consent'=>false,'club_phone'=>'','total'=>$price*2);
        $order=wp_insert_post(array('post_type'=>'srm_order','post_status'=>'private','post_title'=>'سفارش آزمایشی '.$label,'meta_input'=>array('_srm_restaurant'=>$restaurant,'_srm_order_state'=>'ready','_srm_data'=>$data)),true);
        upgrade_check(is_int($order)&&$order>0,'Failed to seed a synthetic order.');
        $fixtures[]=array($manager,$restaurant,$food,$order);
    }
    $manifest=array('fixtures'=>$fixtures,'digest'=>upgrade_digest($fixtures));
    upgrade_check(file_put_contents($argv[3],wp_json_encode($manifest),LOCK_EX)!==false,'Manifest write failed.');
    echo "Two synthetic restaurant snapshots recorded.\n";
} else {
    $manifest=json_decode(file_get_contents($argv[3]),true);
    upgrade_check(is_array($manifest)&&count($manifest['fixtures']??array())===2,'Invalid fixture manifest.');
    $current=function_exists('srm_food_video_url');
    upgrade_check($current===($argv[2]==='after'),'Unexpected plugin generation.');
    upgrade_check(hash_equals($manifest['digest'],upgrade_digest($manifest['fixtures'])),'Stored posts or metadata changed.');
    echo "Stored menu, order metadata and restaurant isolation verified.\n";
}
