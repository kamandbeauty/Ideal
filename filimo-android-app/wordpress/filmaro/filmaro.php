<?php
/**
 * Plugin Name: Filmaro VOD
 * Description: Private editorial catalog and versioned public metadata API for Filmaro.
 * Version: 0.1.0
 * Requires PHP: 7.4
 * Requires at least: 6.4
 * Text Domain: filmaro
 */
defined('ABSPATH') || exit;

require_once __DIR__ . '/includes/catalog.php';
require_once __DIR__ . '/includes/rest.php';
require_once __DIR__ . '/includes/follows.php';
require_once __DIR__ . '/includes/region.php';
require_once __DIR__ . '/includes/markers.php';

add_action('init', 'filmaro_register_catalog');
add_action('add_meta_boxes', 'filmaro_add_catalog_boxes');
add_action('save_post', 'filmaro_save_catalog_meta', 10, 2);
add_action('rest_api_init', 'filmaro_register_rest_routes');
add_action('rest_api_init', 'filmaro_register_region_routes');
add_action('rest_api_init', 'filmaro_register_marker_routes');
register_activation_hook(__FILE__, 'filmaro_install_follows');
