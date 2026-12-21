<?php
declare(strict_types=1);

namespace MedBooking\REST;

use DomainException;
use MedBooking\Scheduling\Closures;
use MedBooking\Appointments\Bookings;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class Routes
{
    public static function register(): void
    {
        $namespace = 'medbooking/v1';
        $signedIn = static fn (): bool => is_user_logged_in();
        foreach ([
            ['/doctors', 'GET', 'doctors', '__return_true'],
            ['/appointments', 'GET', 'appointments', $signedIn],
            ['/appointments', 'POST', 'book', $signedIn],
            ['/appointments/(?P<id>[1-9][0-9]*)/queue', 'GET', 'queue', $signedIn],
            ['/appointments/(?P<id>[1-9][0-9]*)/reschedule', 'POST', 'reschedule', $signedIn],
            ['/appointments/(?P<id>[1-9][0-9]*)/proposal', 'POST', 'respondProposal', $signedIn],
            ['/appointments/(?P<id>[1-9][0-9]*)/cancel', 'POST', 'cancel', $signedIn],
        ] as [$path, $method, $action, $permission]) {
            $endpoint = [
                'methods' => $method,
                'permission_callback' => $permission,
                'callback' => [self::class, $action],
            ];
            if (in_array($action, ['book', 'reschedule'], true)) {
                $endpoint['args'] = [
                    'slot_id' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
                    'start' => ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$'],
                ];
            }
            if ($action === 'doctors') {
                $endpoint['args'] = ['doctor_id' => ['type' => 'integer', 'minimum' => 1], 'clinic_id' => ['type' => 'integer', 'minimum' => 1]];
            }
            if ($action === 'respondProposal') {
                $endpoint['args'] = [
                    'slot_id' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
                    'start' => ['type' => 'string', 'pattern' => '^[0-9-]{10} [0-9:]{8}$', 'required' => true],
                    'decision' => ['type' => 'string', 'enum' => ['accept', 'decline'], 'required' => true],
                ];
            }
            register_rest_route($namespace, $path, $endpoint);
        }
    }

    public static function doctors(?WP_REST_Request $request = null): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $prefix = $wpdb->prefix . 'med_';
        $holiday = Closures::overlaps($prefix, 's');
        $filter = $request && $request['doctor_id'] ? $wpdb->prepare(' AND d.id = %d', $request['doctor_id']) : '';
        if ($request && $request['clinic_id']) {
            $filter .= $wpdb->prepare(' AND s.clinic_id = %d', $request['clinic_id']);
        }
        $rows = $wpdb->get_results(
            "SELECT d.display_name, s.id AS slot_id, s.starts_at, s.doctor_id, c.name AS clinic_name, c.address AS clinic_address
             FROM {$prefix}slots s JOIN {$prefix}doctors d ON d.id = s.doctor_id
             LEFT JOIN {$prefix}clinics c ON c.id = s.clinic_id AND c.doctor_id = s.doctor_id
             WHERE d.verified = 1 AND s.starts_at > UTC_TIMESTAMP() AND NOT EXISTS ($holiday) AND
               (SELECT COUNT(*) FROM {$prefix}appointments a WHERE a.slot_id = s.id
                AND a.status = 'confirmed') < s.capacity
             $filter ORDER BY s.starts_at, s.id LIMIT 50", ARRAY_A
        );
        return self::rows($rows);
    }

    public static function appointments(): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $prefix = $wpdb->prefix . 'med_';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT a.id, a.status, a.proposed_slot_id, a.proposed_start, pc.name AS proposed_clinic,
                    (SELECT e.status FROM {$prefix}appointment_events e WHERE e.appointment_id = a.id ORDER BY e.id DESC LIMIT 1) AS latest_event,
                    s.starts_at, s.doctor_id, d.display_name, c.name AS clinic_name, c.address AS clinic_address
             FROM {$prefix}appointments a JOIN {$prefix}slots s ON s.id = a.slot_id
             JOIN {$prefix}doctors d ON d.id = s.doctor_id
             LEFT JOIN {$prefix}clinics c ON c.id = s.clinic_id AND c.doctor_id = s.doctor_id
             LEFT JOIN {$prefix}slots ps ON ps.id = a.proposed_slot_id AND ps.doctor_id = s.doctor_id
             LEFT JOIN {$prefix}clinics pc ON pc.id = ps.clinic_id AND pc.doctor_id = s.doctor_id
             WHERE a.user_id = %d ORDER BY a.id DESC LIMIT 50", get_current_user_id()
        ), ARRAY_A);
        return self::rows($rows);
    }

    public static function queue(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $prefix = $wpdb->prefix . 'med_';
        $id = (int) $request['id'];
        $appointment = $wpdb->get_row($wpdb->prepare(
            "SELECT a.status, s.starts_at, s.doctor_id, s.clinic_id
             FROM {$prefix}appointments a JOIN {$prefix}slots s ON s.id = a.slot_id
             WHERE a.id = %d AND a.user_id = %d",
            $id, get_current_user_id()
        ), ARRAY_A);
        if ($wpdb->last_error) {
            return self::databaseError();
        }
        if (!$appointment) {
            return new WP_Error('missing', 'نوبت پیدا نشد.', ['status' => 404]);
        }
        $utc = new \DateTimeZone('UTC');
        $tehran = new \DateTimeZone('Asia/Tehran');
        $day = (new \DateTimeImmutable('today', $tehran));
        $start = $day->setTimezone($utc)->format('Y-m-d H:i:s');
        $end = $day->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
        if ($appointment['status'] !== 'confirmed' || $appointment['starts_at'] < $start || $appointment['starts_at'] >= $end) {
            return self::response(['state' => 'unavailable']);
        }

        $event = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status FROM {$prefix}appointment_events WHERE appointment_id = %d ORDER BY id DESC LIMIT 1", $id
        ), ARRAY_A);
        if ($wpdb->last_error) {
            return self::databaseError();
        }
        $state = $event['status'] ?? '';
        if ($state !== 'checked_in') {
            return self::response(['state' => in_array($state, ['in_progress', 'completed', 'no_show'], true) ? $state : 'pending']);
        }

        $ahead = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$prefix}appointments a JOIN {$prefix}slots s ON s.id = a.slot_id
             JOIN {$prefix}appointment_events e ON e.id = (
               SELECT latest.id FROM {$prefix}appointment_events latest WHERE latest.appointment_id = a.id ORDER BY latest.id DESC LIMIT 1
             )
             WHERE s.doctor_id = %d AND COALESCE(s.clinic_id, 0) = %d AND s.starts_at >= %s AND s.starts_at < %s
               AND a.status = 'confirmed' AND a.id <> %d
               AND (e.status = 'in_progress' OR (e.status = 'checked_in' AND e.id < %d))",
            $appointment['doctor_id'], (int) $appointment['clinic_id'], $start, $end, $id, $event['id']
        ));
        return $wpdb->last_error ? self::databaseError() : self::response(['state' => 'checked_in', 'ahead' => (int) $ahead]);
    }

    public static function book(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::mutate(static fn (): array => [
            'id' => (new Bookings($wpdb))->book((int) $request['slot_id'], get_current_user_id(), $request['start']),
        ]);
    }

    public static function reschedule(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::mutate(static fn (): array => [
            'id' => (new Bookings($wpdb))->reschedule(
                (int) $request['id'], get_current_user_id(), (int) $request['slot_id'], $request['start']
            ),
        ]);
    }

    public static function respondProposal(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::mutate(static function () use ($wpdb, $request): array {
            $booking = new Bookings($wpdb);
            $id = (int) $request['id'];
            $destination = (int) $request['slot_id'];
            $patient = get_current_user_id();
            if ($request['decision'] === 'accept') {
                return ['id' => $booking->reschedule($id, $patient, $destination, $request['start'], true)];
            }
            $booking->declineMove($id, $patient, $destination, $request['start']);
            return ['declined' => true];
        });
    }

    public static function cancel(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::mutate(static function () use ($wpdb, $request): array {
            (new Bookings($wpdb))->cancel((int) $request['id'], get_current_user_id());
            return ['status' => 'cancelled_by_patient'];
        });
    }

    private static function mutate(callable $operation): WP_REST_Response|WP_Error
    {
        try {
            return self::response($operation());
        } catch (DomainException $error) {
            if ($error->getMessage() === 'missing') {
                return new WP_Error('missing', 'نوبت پیدا نشد.', ['status' => 404]);
            }
            return new WP_Error('unavailable', 'این نوبت دیگر قابل رزرو یا تغییر نیست.', ['status' => 409]);
        } catch (RuntimeException) {
            return self::databaseError();
        }
    }

    private static function rows(?array $rows): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return $wpdb->last_error === '' && $rows !== null ? self::response($rows) : self::databaseError();
    }

    private static function response(array $data): WP_REST_Response
    {
        return new WP_REST_Response($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    private static function databaseError(): WP_Error
    {
        return new WP_Error('database_error', 'خطایی رخ داد. دوباره تلاش کنید.', ['status' => 503]);
    }
}
