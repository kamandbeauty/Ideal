<?php
declare(strict_types=1);

namespace MedBooking\REST;

use DomainException;
use MedBooking\Appointments\Bookings;
use MedBooking\Scheduling\Closures;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class Waiting
{
    public static function register(): void
    {
        foreach (['list' => 'GET', 'join' => 'POST', 'leave' => 'POST'] as $action => $method) {
            register_rest_route('medbooking/v1', '/waiting' . ($action === 'list' ? '' : '/' . $action), [
                'methods' => $method,
                'callback' => [self::class, $action],
                'permission_callback' => 'is_user_logged_in',
                'args' => $action === 'list' ? [] : ['slot_id' => ['type' => 'integer', 'minimum' => 1, 'required' => true]],
            ]);
        }
    }

    public static function list(): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $p = $wpdb->prefix . 'med_';
        $user = get_current_user_id();
        $holiday = Closures::overlaps($p, 's');
        $count = "(SELECT COUNT(*) FROM {$p}appointments a WHERE a.slot_id = s.id AND a.status = 'confirmed')";
        $fields = 's.id AS slot_id, s.starts_at, d.display_name, c.name AS clinic_name';
        $slots = "FROM {$p}slots s JOIN {$p}doctors d ON d.id = s.doctor_id
                  LEFT JOIN {$p}clinics c ON c.id = s.clinic_id AND c.doctor_id = s.doctor_id";
        $mine = $wpdb->get_results($wpdb->prepare(
            "SELECT $fields, CASE WHEN d.verified <> 1 OR s.capacity = 0 OR EXISTS ($holiday) THEN 'closed'
              WHEN $count < s.capacity THEN 'available' ELSE 'full' END AS state
             $slots JOIN {$p}waiting_list w ON w.slot_id = s.id
             WHERE w.user_id = %d AND s.starts_at > UTC_TIMESTAMP() ORDER BY s.starts_at, s.id LIMIT 50", $user
        ), ARRAY_A);
        if ($wpdb->last_error || $mine === null) {
            return self::failure();
        }
        $full = $wpdb->get_results($wpdb->prepare(
            "SELECT $fields $slots
             WHERE s.starts_at > UTC_TIMESTAMP() AND d.verified = 1 AND s.capacity > 0
               AND NOT EXISTS ($holiday) AND $count >= s.capacity
               AND NOT EXISTS (SELECT 1 FROM {$p}waiting_list w WHERE w.slot_id = s.id AND w.user_id = %d)
               AND NOT EXISTS (SELECT 1 FROM {$p}appointments a WHERE a.slot_id = s.id AND a.user_id = %d AND a.status = 'confirmed')
             ORDER BY s.starts_at, s.id LIMIT 50", $user, $user
        ), ARRAY_A);
        return $wpdb->last_error || $full === null ? self::failure() : self::response(['mine' => $mine, 'full' => $full]);
    }

    public static function join(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        try {
            (new Bookings($wpdb))->joinWaiting((int) $request['slot_id'], get_current_user_id());
            return self::response(['joined' => true]);
        } catch (DomainException) {
            return new WP_Error('waiting_unavailable', 'این بازه دیگر برای لیست انتظار در دسترس نیست.', ['status' => 409]);
        } catch (RuntimeException) {
            return self::failure();
        }
    }

    public static function leave(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $result = $wpdb->delete($wpdb->prefix . 'med_waiting_list', [
            'slot_id' => (int) $request['slot_id'], 'user_id' => get_current_user_id(),
        ]);
        return $result === false ? self::failure() : self::response(['removed' => true]);
    }

    private static function response(array $payload): WP_REST_Response
    {
        return new WP_REST_Response($payload, 200, ['Cache-Control' => 'private, no-store']);
    }

    private static function failure(): WP_Error
    {
        return new WP_Error('waiting_failed', 'لیست انتظار در دسترس نیست.', ['status' => 503]);
    }
}
