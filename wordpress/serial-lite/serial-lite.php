<?php
/**
 * Plugin Name: Serial Lite | مدیریت اپ سریالی
 * Description: پنل مرکزی سریال‌های تک‌عنوانی با لینک خارجی و پایش سلامت.
 * Version: 0.8.3
 * Requires at least: 6.2
 * Requires PHP: 7.4
 *
 * @package SerialLite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/includes/input.php';
require_once __DIR__ . '/includes/class-serial-lite.php';
require_once __DIR__ . '/includes/class-serial-lite-stats.php';
require_once __DIR__ . '/includes/class-serial-lite-admin-tools.php';
Serial_Lite_Admin_Tools::boot();
Serial_Lite_Stats::boot();
Serial_Lite::boot();
register_activation_hook( __FILE__, array( Serial_Lite::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Serial_Lite::class, 'deactivate' ) );
