<?php
// Run only in a disposable WordPress install: wp eval-file tests/smoke.php
defined('ABSPATH') || exit;
function filmaro_assert($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
function filmaro_test_request($method, $route, $params = array()) {
    $request = new WP_REST_Request($method, '/filmaro/v1' . $route);
    foreach ($params as $key => $value) $request->set_param($key, $value);
    return rest_do_request($request);
}
function filmaro_test_post($type, $title, $status = 'publish', $meta = array(), $password = '') {
    $id = wp_insert_post(array('post_type'=>$type,'post_title'=>$title,'post_status'=>$status,'post_password'=>$password), true);
    filmaro_assert(!is_wp_error($id) && $id > 0, 'Fixture insert failed');
    foreach ($meta as $key=>$value) update_post_meta($id,'_filmaro_'.$key,$value);
    return $id;
}
$series = filmaro_test_post('filmaro_series','Sample series','publish',array('age_rating'=>'16+','jellyfin_id'=>'secret-media-ref'));
$season = filmaro_test_post('filmaro_season','Season one','publish',array('parent_id'=>$series,'number'=>1));
$episode2 = filmaro_test_post('filmaro_episode','Episode two','publish',array('parent_id'=>$season,'number'=>2));
$episode1 = filmaro_test_post('filmaro_episode','Episode one','publish',array('parent_id'=>$season,'number'=>1));
$draft = filmaro_test_post('filmaro_movie','Unpublished movie','draft');
$protected = filmaro_test_post('filmaro_movie','Password title','publish',array(),'private');
$orphan = filmaro_test_post('filmaro_episode','Orphan episode','publish',array('number'=>3));
$privateSeason = filmaro_test_post('filmaro_season','Draft season','draft',array('parent_id'=>$series,'number'=>2));
$hiddenEpisode = filmaro_test_post('filmaro_episode','Hidden episode','publish',array('parent_id'=>$privateSeason,'number'=>1));

wp_set_current_user(0);
unset($_SERVER['FILMARO_COUNTRY_CODE']);
$_SERVER['HTTP_CF_IPCOUNTRY'] = 'IR';
$_SERVER['HTTP_X_COUNTRY_CODE'] = 'IR';
filmaro_assert(filmaro_test_request('GET','/playback-region')->get_status()===503,'Untrusted country header accepted');
$_SERVER['FILMARO_COUNTRY_CODE'] = 'NL';
filmaro_assert(filmaro_test_request('GET','/playback-region')->get_status()===403,'Foreign IP allowed');
$_SERVER['FILMARO_COUNTRY_CODE'] = 'IR';
filmaro_assert(filmaro_test_request('GET','/playback-region')->get_status()===200,'Iran IP rejected');
unset($_SERVER['FILMARO_COUNTRY_CODE'], $_SERVER['HTTP_CF_IPCOUNTRY'], $_SERVER['HTTP_X_COUNTRY_CODE']);
update_post_meta($episode1,'_filmaro_legacy_id',987654);
update_post_meta($episode1,'_filmaro_intro_start',10);
update_post_meta($episode1,'_filmaro_intro_end',40);
update_post_meta($episode1,'_filmaro_recap_start',0);
update_post_meta($episode1,'_filmaro_recap_end',8);
$markers = filmaro_test_request('GET','/playback-markers/episode/987654')->get_data()['items'];
filmaro_assert(count($markers)===2 && $markers[0]['kind']==='recap' && $markers[1]['end_ms']===40000,'Playback marker mapping failed');
filmaro_assert(filmaro_test_request('GET','/playback-markers/movie/987654')->get_data()['items']===array(),'Cross-kind marker leak');
update_post_meta($episode2,'_filmaro_legacy_id',987654);
filmaro_assert(filmaro_test_request('GET','/playback-markers/episode/987654')->get_data()['items']===array(),'Duplicate mapping accepted');
delete_post_meta($episode2,'_filmaro_legacy_id');
update_post_meta($episode1,'_filmaro_recap_end',20);
filmaro_assert(filmaro_test_request('GET','/playback-markers/episode/987654')->get_data()['items']===array(),'Overlapping markers accepted');
update_post_meta($episode1,'_filmaro_recap_end',8);
$list = filmaro_test_request('GET','/catalog',array('type'=>'series'));
filmaro_assert($list->get_status()===200,'Catalog failed');
$detail = filmaro_test_request('GET','/catalog/'.$series);
filmaro_assert($detail->get_status()===200 && $detail->get_data()['age_rating']==='16+','Metadata failed');
filmaro_assert(strpos(wp_json_encode($detail->get_data()),'secret-media-ref')===false,'Private ID leaked');
foreach (array($draft,$protected,$orphan,$hiddenEpisode) as $id) {
    filmaro_assert(filmaro_test_request('GET','/catalog/'.$id)->get_status()===404,'Nonpublic title leaked');
}
$children = filmaro_test_request('GET','/catalog/'.$season.'/children')->get_data()['items'];
filmaro_assert(array_column($children,'id')===array($episode1,$episode2),'Episode sorting failed');
filmaro_assert(filmaro_test_request('PUT','/me/follows/'.$series)->get_status()===401,'Anonymous follow accepted');
$a = wp_create_user('filmaro_test_a', wp_generate_password(24), 'a@example.test');
$b = wp_create_user('filmaro_test_b', wp_generate_password(24), 'b@example.test');
filmaro_assert(!is_wp_error($a) && !is_wp_error($b),'User setup failed');
wp_set_current_user($a);
for ($i=0;$i<2;$i++) filmaro_assert(filmaro_test_request('PUT','/me/follows/'.$series)->get_status()===200,'Follow failed');
filmaro_assert(count(filmaro_test_request('GET','/me/follows')->get_data()['items'])===1,'Follow not idempotent');
wp_set_current_user($b);
filmaro_assert(count(filmaro_test_request('GET','/me/follows')->get_data()['items'])===0,'Cross-account leak');
wp_set_current_user($a);
filmaro_assert(filmaro_test_request('DELETE','/me/follows/'.$series)->get_status()===200,'Unfollow failed');
filmaro_assert(count(filmaro_test_request('GET','/me/follows')->get_data()['items'])===0,'Unfollow did not persist');
echo "Filmaro integration smoke tests passed.\n";
