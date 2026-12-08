<?php
defined('ABSPATH') || exit;

function filmaro_register_rest_routes() {
    $public = '__return_true';
    register_rest_route('filmaro/v1', '/catalog', array(
        'methods'=>'GET', 'callback'=>'filmaro_rest_catalog', 'permission_callback'=>$public,
        'args'=>array(
            'type'=>array('default'=>'all', 'type'=>'string', 'enum'=>array('all','movie','series')),
            'q'=>array('type'=>'string','default'=>'','sanitize_callback'=>'sanitize_text_field','maxLength'=>150),
            'genre'=>array('type'=>'integer','minimum'=>1),
            'collection'=>array('type'=>'integer','minimum'=>1),
            'page'=>array('type'=>'integer','minimum'=>1,'default'=>1),
            'per_page'=>array('type'=>'integer','minimum'=>1,'maximum'=>50,'default'=>20),
        ),
    ));
    register_rest_route('filmaro/v1', '/catalog/(?P<id>[1-9][0-9]*)', array(
        'methods'=>'GET', 'callback'=>'filmaro_rest_detail', 'permission_callback'=>$public,
    ));
    register_rest_route('filmaro/v1', '/catalog/(?P<id>[1-9][0-9]*)/children', array(
        'methods'=>'GET', 'callback'=>'filmaro_rest_children', 'permission_callback'=>$public,
        'args'=>array('page'=>array('type'=>'integer','minimum'=>1,'default'=>1),
            'per_page'=>array('type'=>'integer','minimum'=>1,'maximum'=>50,'default'=>20)),
    ));
    filmaro_register_follow_routes();
}

function filmaro_rest_catalog($request) {
    $types = array('movie'=>'filmaro_movie','series'=>'filmaro_series');
    $type = $request->get_param('type');
    $args = array(
        'post_type'=>isset($types[$type]) ? $types[$type] : array_values($types),
        'post_status'=>'publish','has_password'=>false,
        'posts_per_page'=>(int)$request['per_page'],'paged'=>(int)$request['page'],
        'orderby'=>array('date'=>'DESC','ID'=>'DESC'),
        's'=>$request['q'],
    );
    $tax = array();
    foreach (array('genre'=>'filmaro_genre','collection'=>'filmaro_collection') as $param=>$taxonomy) {
        if ($request->get_param($param)) $tax[] = array('taxonomy'=>$taxonomy,'field'=>'term_id','terms'=>array((int)$request[$param]));
    }
    if ($tax) $args['tax_query'] = $tax;
    return filmaro_catalog_response(new WP_Query($args));
}

function filmaro_catalog_response($query) {
    $items = array();
    foreach ($query->posts as $post) if (filmaro_is_public_title($post)) $items[] = filmaro_public_metadata($post);
    $response = rest_ensure_response(array('items'=>$items,'total'=>(int)$query->found_posts,'pages'=>(int)$query->max_num_pages));
    $response->header('X-WP-Total', (int)$query->found_posts);
    $response->header('X-WP-TotalPages', (int)$query->max_num_pages);
    return $response;
}

function filmaro_rest_detail($request) {
    $post = get_post((int)$request['id']);
    if (!filmaro_is_public_title($post)) return new WP_Error('filmaro_not_found', 'محتوا یافت نشد.', array('status'=>404));
    return rest_ensure_response(filmaro_public_metadata($post));
}

function filmaro_rest_children($request) {
    $post = get_post((int)$request['id']);
    if (!filmaro_is_public_title($post)) return new WP_Error('filmaro_not_found', 'محتوا یافت نشد.', array('status'=>404));
    $types = array('filmaro_series'=>'filmaro_season','filmaro_season'=>'filmaro_episode');
    if (!isset($types[$post->post_type])) return rest_ensure_response(array('items'=>array(),'total'=>0,'pages'=>0));
    return filmaro_catalog_response(new WP_Query(array(
        'post_type'=>$types[$post->post_type], 'post_status'=>'publish', 'has_password'=>false,
        'posts_per_page'=>(int)$request['per_page'], 'paged'=>(int)$request['page'],
        'meta_query'=>array('parent'=>array('key'=>'_filmaro_parent_id','value'=>$post->ID,'type'=>'NUMERIC'),
            'sequence'=>array('key'=>'_filmaro_number','compare'=>'EXISTS','type'=>'NUMERIC')),
        'orderby'=>array('sequence'=>'ASC','ID'=>'ASC'),
    )));
}
