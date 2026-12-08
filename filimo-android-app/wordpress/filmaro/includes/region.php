<?php
defined('ABSPATH') || exit;

/**
 * Country supplied by the trusted web server/GeoIP module, never HTTP headers
 * or query parameters supplied by the client. Unknown fails closed.
 */
function filmaro_playback_country() {
    $value = isset($_SERVER['FILMARO_COUNTRY_CODE']) ? $_SERVER['FILMARO_COUNTRY_CODE'] : '';
    if (!is_string($value)) return '';
    $value = strtoupper(trim($value));
    return preg_match('/^[A-Z]{2}$/D', $value) ? $value : '';
}

function filmaro_register_region_routes() {
    register_rest_route('filmaro/v1', '/playback-region', array(
        'methods' => 'GET', 'permission_callback' => '__return_true',
        'callback' => 'filmaro_rest_playback_region',
    ));
}

function filmaro_rest_playback_region() {
    $country = filmaro_playback_country();
    $state = $country === 'IR' ? 'allowed' : ($country === '' ? 'unknown' : 'blocked');
    $response = new WP_REST_Response(array('state'=>$state), $state === 'allowed' ? 200 : ($state === 'blocked' ? 403 : 503));
    $response->header('Cache-Control', 'private, no-store, max-age=0');
    return $response;
}
