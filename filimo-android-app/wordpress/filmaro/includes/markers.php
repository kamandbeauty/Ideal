<?php
defined('ABSPATH') || exit;

function filmaro_playback_markers($post) {
    if (!$post || !in_array($post->post_type, array('filmaro_movie','filmaro_episode'), true)) return array();
    $markers = array();
    foreach (array('intro','recap') as $kind) {
        $start = (int) get_post_meta($post->ID, '_filmaro_' . $kind . '_start', true);
        $end = (int) get_post_meta($post->ID, '_filmaro_' . $kind . '_end', true);
        // A marker is optional; reject implausible or reversed ranges.
        if ($start < 0 || $end <= $start || $end > 86400 || $end - $start > 600) continue;
        $markers[] = array('kind'=>$kind, 'start_ms'=>$start*1000, 'end_ms'=>$end*1000);
    }
    usort($markers, function($a,$b) { return $a['start_ms'] <=> $b['start_ms']; });
    if (count($markers) === 2 && $markers[0]['end_ms'] > $markers[1]['start_ms']) return array();
    return $markers;
}

function filmaro_register_marker_routes() {
    register_rest_route('filmaro/v1', '/playback-markers/(?P<kind>movie|episode)/(?P<id>[1-9][0-9]*)', array(
        'methods'=>'GET', 'permission_callback'=>'__return_true', 'callback'=>'filmaro_rest_legacy_markers',
    ));
}

function filmaro_rest_legacy_markers($request) {
    $type = $request['kind'] === 'episode' ? 'filmaro_episode' : 'filmaro_movie';
    $query = new WP_Query(array(
        'post_type'=>$type,'post_status'=>'publish','has_password'=>false,
        'posts_per_page'=>2,'no_found_rows'=>true,
        'meta_query'=>array(array('key'=>'_filmaro_legacy_id','value'=>(int)$request['id'],'type'=>'NUMERIC')),
    ));
    // Never assume that IDs from the legacy system match WordPress post IDs.
    $markers = count($query->posts) === 1 && filmaro_is_public_title($query->posts[0])
        ? filmaro_playback_markers($query->posts[0]) : array();
    $response = rest_ensure_response(array('items'=>$markers));
    $response->header('Cache-Control','no-store');
    return $response;
}
