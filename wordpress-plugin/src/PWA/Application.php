<?php
declare(strict_types=1);

namespace MedBooking\PWA;

final class Application
{
    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'serve'], 0);
        add_action('wp_head', [self::class, 'head']);
    }

    private static function url(): ?string
    {
        if (!is_ssl() || !is_page()) {
            return null;
        }
        $page = get_queried_object();
        if (!$page instanceof \WP_Post || $page->post_status !== 'publish'
            || !has_shortcode($page->post_content, 'medbooking_app')) {
            return null;
        }
        $url = get_permalink($page);
        $path = $url ? wp_parse_url($url, PHP_URL_PATH) : null;
        if (!$path || !str_ends_with($path, '/') || wp_parse_url($url, PHP_URL_QUERY) !== null
            || $path === wp_parse_url(home_url('/'), PHP_URL_PATH)) {
            return null;
        }
        return $url;
    }

    public static function worker(): string
    {
        $url = self::url();
        return $url ? add_query_arg('medbooking_pwa', 'worker', $url) : '';
    }

    public static function head(): void
    {
        $url = self::url();
        if ($url) {
            echo '<link rel="manifest" href="' . esc_url(add_query_arg('medbooking_pwa', 'manifest', $url)) . '">';
            echo '<link rel="apple-touch-icon" href="' . esc_url(self::icon(192)) . '">';
        }
    }

    private static function icon(int $size): string
    {
        return plugins_url('assets/icons/icon-' . $size . '.png', dirname(__DIR__, 2) . '/medbooking.php');
    }

    public static function serve(): void
    {
        $url = self::url();
        if (!$url) {
            return;
        }
        nocache_headers();
        $kind = $_GET['medbooking_pwa'] ?? '';
        if ($kind === 'manifest') {
            header('Content-Type: application/manifest+json; charset=UTF-8');
            echo wp_json_encode([
                'id' => $url, 'name' => 'مدبوکینگ', 'short_name' => 'مدبوکینگ', 'lang' => 'fa', 'dir' => 'rtl',
                'start_url' => $url, 'scope' => $url, 'display' => 'standalone',
                'background_color' => '#f3fbfa', 'theme_color' => '#105a5c',
                'icons' => array_map(static fn (int $size): array => [
                    'src' => self::icon($size), 'sizes' => "$size" . "x$size", 'type' => 'image/png',
                    'purpose' => 'any maskable',
                ], [192, 512]),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        if ($kind === 'worker') {
            header('Content-Type: application/javascript; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
            readfile(dirname(__DIR__, 2) . '/assets/worker.js');
            exit;
        }
    }
}
