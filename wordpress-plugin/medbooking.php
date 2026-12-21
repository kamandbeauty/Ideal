<?php
/**
 * Plugin Name: MedBooking
 * Description: زیرساخت سامانه نوبت‌دهی پزشکان
 * Version: 0.16.0-alpha
 * Requires PHP: 8.1
 * Requires at least: 6.5
 * Text Domain: medbooking
 */
declare(strict_types=1);

defined('ABSPATH') || exit;

spl_autoload_register(static function (string $class): void {
    $prefix = 'MedBooking\\';
    if (str_starts_with($class, $prefix)) {
        $path = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($path)) {
            require $path;
        }
    }
});

register_activation_hook(__FILE__, [MedBooking\Database\Schema::class, 'install']);
register_deactivation_hook(__FILE__, static function (): void {
    wp_clear_scheduled_hook('medbooking_generate_weekly_slots');
});
add_action('plugins_loaded', static function (): void {
    if (in_array(get_option('medbooking_schema'), ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10'], true) && is_admin() && current_user_can('manage_options')) {
        MedBooking\Database\Schema::migrate();
    }
    if (get_option('medbooking_schema') !== MedBooking\Database\Schema::VERSION) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>ساختار دیتابیس مدبوکینگ آماده نیست. افزونه را دوباره فعال کنید.</p></div>';
        });
        return;
    }
    add_action('rest_api_init', [MedBooking\REST\Routes::class, 'register']);
    add_action('rest_api_init', [MedBooking\Doctors\Agenda::class, 'register']);
    add_action('rest_api_init', [MedBooking\Doctors\Delegation::class, 'register']);
    add_action('rest_api_init', [MedBooking\REST\Waiting::class, 'register']);
    MedBooking\Scheduling\Weekly::register();
    MedBooking\Admin\Settings::register();
    MedBooking\PWA\Application::register();
});
