<?php
declare(strict_types=1);

namespace MedBooking\Scheduling;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use MedBooking\Database\Transaction;
use MedBooking\Doctors\Agenda;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class Weekly
{
    private const HOOK = 'medbooking_generate_weekly_slots';

    public static function register(): void
    {
        add_action(self::HOOK, [self::class, 'generate']);
        add_action('admin_init', static function (): void {
            if (!wp_next_scheduled(self::HOOK)) {
                wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', self::HOOK);
            }
        });
        add_action('rest_api_init', [self::class, 'routes']);
    }

    public static function routes(): void
    {
        $base = '/doctor/weekly-rules';
        $permission = [Agenda::class, 'canManage'];
        $integer = ['type' => 'integer', 'minimum' => 1, 'required' => true];
        $clock = ['type' => 'string', 'pattern' => '^(?:[01][0-9]|2[0-3]):[0-5][0-9]$', 'required' => true];
        register_rest_route('medbooking/v1', $base, [
            'methods' => 'GET', 'callback' => [self::class, 'list'], 'permission_callback' => $permission,
        ]);
        register_rest_route('medbooking/v1', $base, [
            'methods' => 'POST', 'callback' => [self::class, 'create'], 'permission_callback' => $permission,
            'args' => [
                'clinic_id' => $integer,
                'weekday' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 7, 'required' => true],
                'capacity' => array_merge($integer, ['maximum' => 100]),
                'start' => $clock, 'end' => $clock,
            ],
        ]);
        register_rest_route('medbooking/v1', $base . '/(?P<id>[1-9][0-9]*)/stop', [
            'methods' => 'POST', 'callback' => [self::class, 'stop'], 'permission_callback' => $permission,
        ]);
    }

    public static function list(): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $p = $wpdb->prefix . 'med_';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT r.*, c.name FROM {$p}weekly_rules r JOIN {$p}clinics c ON c.id = r.clinic_id
             JOIN {$p}doctors d ON d.id = c.doctor_id WHERE d.user_id = %d AND d.verified = 1 ORDER BY r.weekday, r.start_time",
            get_current_user_id()
        ), ARRAY_A);
        return $wpdb->last_error || $rows === null ? self::failure() : self::response($rows);
    }

    public static function create(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $p = $wpdb->prefix . 'med_';
        $clinic = (int) $request['clinic_id'];
        $owner = get_current_user_id();
        $start = $request['start'] . ':00';
        $end = $request['end'] . ':00';
        $weekday = (int) $request['weekday'];
        $capacity = (int) $request['capacity'];
        if ($start >= $end) {
            return new WP_Error('invalid_weekly_time', 'پایان بازه باید بعد از شروع باشد.', ['status' => 400]);
        }

        $db = new Transaction($wpdb);
        try {
            $id = $db->run(static function () use ($wpdb, $db, $p, $clinic, $owner, $weekday, $start, $end, $capacity): int {
                $doctor = self::lockClinic($db, $clinic, $owner);
                $collision = $db->read($wpdb->prepare(
                    "SELECT r.id FROM {$p}weekly_rules r JOIN {$p}clinics c ON c.id = r.clinic_id
                     WHERE c.doctor_id = %d AND r.weekday = %d AND r.start_time < %s AND r.end_time > %s LIMIT 1",
                    $doctor, $weekday, $end, $start
                ));
                if ($collision) {
                    throw new DomainException('overlap');
                }
                return $db->insert($p . 'weekly_rules', [
                    'clinic_id' => $clinic, 'weekday' => $weekday, 'start_time' => $start,
                    'end_time' => $end, 'capacity' => $capacity,
                ]);
            });
        } catch (DomainException $error) {
            return $error->getMessage() === 'overlap'
                ? new WP_Error('weekly_overlap', 'این ساعت با برنامه هفتگی یکی از مطب‌ها تداخل دارد.', ['status' => 409])
                : self::missing();
        } catch (RuntimeException) {
            return self::failure();
        }

        $generated = self::generateRule([
            'id' => $id, 'clinic_id' => $clinic, 'weekday' => $weekday, 'start_time' => $start,
            'end_time' => $end, 'capacity' => $capacity, 'owner' => $owner,
        ]);
        return self::response(['id' => $id, 'generated' => $generated], 201);
    }

    public static function stop(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $p = $wpdb->prefix . 'med_';
        $id = (int) $request['id'];
        $database = new Transaction($wpdb);
        try {
            $database->run(static function () use ($wpdb, $p, $id, $database): void {
                $rule = $database->read($wpdb->prepare("SELECT clinic_id FROM {$p}weekly_rules WHERE id = %d", $id));
                if (!$rule) {
                    throw new DomainException('missing_rule');
                }
                self::lockClinic($database, (int) $rule['clinic_id'], get_current_user_id());
                if ($wpdb->delete($p . 'weekly_rules', ['id' => $id]) === false) {
                    throw new RuntimeException('database_error');
                }
            });
            return self::response(['stopped' => true]);
        } catch (DomainException) {
            return self::missing();
        } catch (RuntimeException) {
            return self::failure();
        }
    }

    private static function lockClinic(Transaction $db, int $clinic, int $owner): int
    {
        global $wpdb;
        $p = $wpdb->prefix . 'med_';
        $doctor = $db->read($wpdb->prepare(
            "SELECT d.id FROM {$p}clinics c JOIN {$p}doctors d ON d.id = c.doctor_id
             WHERE c.id = %d AND d.user_id = %d AND d.verified = 1 FOR UPDATE", $clinic, $owner
        ));
        if (!$doctor) {
            throw new DomainException('missing_clinic');
        }
        return (int) $doctor['id'];
    }

    public static function generate(): void
    {
        global $wpdb;
        $p = $wpdb->prefix . 'med_';
        $after = 0;
        do {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT r.*, d.user_id AS owner FROM {$p}weekly_rules r JOIN {$p}clinics c ON c.id = r.clinic_id
                 JOIN {$p}doctors d ON d.id = c.doctor_id WHERE d.verified = 1 AND r.id > %d ORDER BY r.id LIMIT 100", $after
            ), ARRAY_A);
            foreach ($rows ?? [] as $row) {
                self::generateRule($row);
                $after = (int) $row['id'];
            }
        } while (count($rows ?? []) === 100);
    }

    private static function generateRule(array $rule): ?int
    {
        global $wpdb;
        $tehran = new DateTimeZone('Asia/Tehran');
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $tehran);
        $dates = [];
        for ($offset = 0; $offset < 28; $offset++) {
            $day = $now->modify("+$offset days")->format('Y-m-d');
            $start = new DateTimeImmutable($day . ' ' . $rule['start_time'], $tehran);
            if ((int) $start->format('N') !== (int) $rule['weekday'] || $start <= $now) {
                continue;
            }
            $end = new DateTimeImmutable($day . ' ' . $rule['end_time'], $tehran);
            $dates[] = [$start->setTimezone($utc)->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s')];
        }
        if (!$dates) {
            return 0;
        }
        try {
            return count((new Slots($wpdb))->createSeries((int) $rule['clinic_id'], $dates, (int) $rule['capacity'],
                (int) $rule['owner'], (int) $rule['id']));
        } catch (DomainException|RuntimeException) {
            return null;
        }
    }

    private static function response(array $data, int $status = 200): WP_REST_Response
    {
        return new WP_REST_Response($data, $status, ['Cache-Control' => 'private, no-store']);
    }

    private static function missing(): WP_Error
    {
        return new WP_Error('weekly_missing', 'برنامه یا مطب پیدا نشد.', ['status' => 404]);
    }

    private static function failure(): WP_Error
    {
        return new WP_Error('weekly_unavailable', 'ذخیره یا دریافت برنامه انجام نشد.', ['status' => 503]);
    }
}
