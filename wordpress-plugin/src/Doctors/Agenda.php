<?php
declare(strict_types=1);

namespace MedBooking\Doctors;

use DateTimeImmutable;
use DateTimeZone;
use MedBooking\Appointments\Bookings;
use DomainException;
use MedBooking\Scheduling\Closures;
use MedBooking\Scheduling\Slots;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class Agenda
{
    public static function canManage(): bool
    {
        $user = get_current_user_id();
        if (!$user) {
            return false;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'med_doctors';
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE user_id = %d AND verified = 1", $user
        ));
    }

    public static function canView(): bool
    {
        if (self::canManage()) {
            return true;
        }
        $user = get_current_user_id();
        if (!$user) {
            return false;
        }
        global $wpdb;
        $prefix = $wpdb->prefix . 'med_';
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT a.user_id FROM {$prefix}secretary_access a
             JOIN {$prefix}clinics c ON c.id = a.clinic_id
             JOIN {$prefix}doctors d ON d.id = c.doctor_id AND d.verified = 1
             WHERE a.user_id = %d LIMIT 1", $user
        ));
    }

    public static function register(): void
    {
        register_rest_route('medbooking/v1', '/doctor/agenda', [
            'methods' => 'GET',
            'callback' => [self::class, 'list'],
            'permission_callback' => [self::class, 'canView'],
            'args' => ['date' => ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$', 'required' => true]],
        ]);
        register_rest_route('medbooking/v1', '/doctor/clinics', [
            'methods' => 'GET', 'callback' => [self::class, 'clinics'],
            'permission_callback' => [self::class, 'canManage'],
        ]);
        register_rest_route('medbooking/v1', '/doctor/slots', [
            'methods' => 'POST', 'callback' => [self::class, 'createSlot'],
            'permission_callback' => [self::class, 'canManage'],
            'args' => [
                'clinic_id' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
                'capacity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'required' => true],
                'start' => ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$', 'required' => true],
                'end' => ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$', 'required' => true],
                'weeks' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12, 'default' => 1],
                'excluded_dates' => ['type' => 'array', 'maxItems' => 12, 'default' => [],
                    'items' => ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$']],
            ],
        ]);
        register_rest_route('medbooking/v1', '/doctor/slots/(?P<id>[1-9][0-9]*)/capacity', [
            'methods' => 'POST', 'callback' => [self::class, 'resizeSlot'],
            'permission_callback' => [self::class, 'canManage'],
            'args' => ['capacity' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100, 'required' => true]],
        ]);
        register_rest_route('medbooking/v1', '/doctor/slots/(?P<id>[1-9][0-9]*)/book', [
            'methods' => 'POST', 'callback' => [self::class, 'bookFor'],
            'permission_callback' => [self::class, 'canView'],
            'args' => [
                'patient_id' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
                'channel' => ['type' => 'string', 'enum' => ['phone', 'walk_in'], 'required' => true],
            ],
        ]);
        $localTime = ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$', 'required' => true];
        register_rest_route('medbooking/v1', '/doctor/slots/(?P<id>[1-9][0-9]*)/time', [
            'methods' => 'POST', 'callback' => [self::class, 'moveSlot'],
            'permission_callback' => [self::class, 'canManage'],
            'args' => ['start' => $localTime, 'end' => $localTime],
        ]);
        $guest = '/doctor/slots/(?P<id>[1-9][0-9]*)/guests';
        register_rest_route('medbooking/v1', $guest, [
            'methods' => 'POST', 'callback' => [self::class, 'bookGuest'],
            'permission_callback' => [self::class, 'canView'],
            'args' => [
                'name' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 120, 'required' => true],
                'key' => ['type' => 'string', 'pattern' => '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$', 'required' => true],
                'channel' => ['type' => 'string', 'enum' => ['phone', 'walk_in'], 'required' => true],
            ],
        ]);
        register_rest_route('medbooking/v1', $guest . '/(?P<appointment>[1-9][0-9]*)/cancel', [
            'methods' => 'POST', 'callback' => [self::class, 'cancelGuest'],
            'permission_callback' => [self::class, 'canView'],
        ]);
        register_rest_route('medbooking/v1', '/doctor/slots/(?P<id>[1-9][0-9]*)/proposal', [
            'methods' => 'POST', 'callback' => [self::class, 'proposeMove'],
            'permission_callback' => [self::class, 'canView'],
            'args' => [
                'appointment_id' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
                'slot_id' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
            ],
        ]);
        register_rest_route('medbooking/v1', '/doctor/closures', [
            'methods' => 'GET', 'callback' => [self::class, 'closures'],
            'permission_callback' => [self::class, 'canManage'],
        ]);
        register_rest_route('medbooking/v1', '/doctor/closures', [
            'methods' => 'POST', 'callback' => [self::class, 'setClosure'],
            'permission_callback' => [self::class, 'canManage'],
            'args' => [
                'date' => ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$', 'required' => true],
                'until' => ['type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'],
                'closed' => ['type' => 'boolean', 'required' => true],
            ],
        ]);
        $attendance = '/doctor/slots/(?P<id>[1-9][0-9]*)/attendance';
        register_rest_route('medbooking/v1', $attendance, [
            'methods' => 'GET', 'callback' => [self::class, 'attendance'],
            'permission_callback' => [self::class, 'canView'],
        ]);
        register_rest_route('medbooking/v1', $attendance, [
            'methods' => 'POST', 'callback' => [self::class, 'recordAttendance'],
            'permission_callback' => [self::class, 'canView'],
            'args' => [
                'appointment_id' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
                'status' => ['type' => 'string', 'enum' => ['checked_in', 'in_progress', 'completed', 'no_show'], 'required' => true],
            ],
        ]);
    }

    public static function list(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $input = (string) $request['date'];
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $input, new DateTimeZone('Asia/Tehran'));
        if (!$day || $day->format('Y-m-d') !== $input || $day->format('Y') < '1001' || $day->format('Y') > '9998') {
            return new WP_Error('invalid_date', 'تاریخ معتبر نیست.', ['status' => 400]);
        }

        global $wpdb;
        $prefix = $wpdb->prefix . 'med_';
        $holiday = Closures::overlaps($prefix, 's');
        $utc = new DateTimeZone('UTC');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT s.id, s.doctor_id, s.clinic_id, s.starts_at, s.ends_at, s.capacity, c.name AS clinic_name, EXISTS ($holiday) AS closed,
                    (d.user_id = %d) AS can_edit,
                    EXISTS (SELECT 1 FROM {$prefix}appointments h WHERE h.slot_id = s.id) AS has_history,
                    (c.id IS NOT NULL AND (d.user_id = %d OR EXISTS
                        (SELECT 1 FROM {$prefix}secretary_access b
                         WHERE b.clinic_id = c.id AND b.user_id = %d AND b.can_book = 1))) AS can_book,
                    (d.user_id = %d OR EXISTS (SELECT 1 FROM {$prefix}secretary_access v
                        WHERE v.clinic_id = c.id AND v.user_id = %d AND v.can_attend = 1)) AS can_attend,
                    (SELECT COUNT(*) FROM {$prefix}appointments a
                     WHERE a.slot_id = s.id AND a.status = 'confirmed') AS booked
             FROM {$prefix}slots s JOIN {$prefix}doctors d ON d.id = s.doctor_id
             LEFT JOIN {$prefix}clinics c ON c.id = s.clinic_id AND c.doctor_id = s.doctor_id
             WHERE d.verified = 1 AND
                   (d.user_id = %d OR EXISTS (SELECT 1 FROM {$prefix}secretary_access a
                    WHERE a.clinic_id = c.id AND a.user_id = %d))
                   AND s.starts_at >= %s AND s.starts_at < %s
             ORDER BY s.starts_at, s.id",
            get_current_user_id(),
            get_current_user_id(),
            get_current_user_id(),
            get_current_user_id(),
            get_current_user_id(),
            get_current_user_id(),
            get_current_user_id(),
            $day->setTimezone($utc)->format('Y-m-d H:i:s'),
            $day->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s')
        ), ARRAY_A);
        return self::response($rows);
    }

    public static function clinics(): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $prefix = $wpdb->prefix . 'med_';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT c.id, c.name FROM {$prefix}clinics c
             JOIN {$prefix}doctors d ON d.id = c.doctor_id AND d.verified = 1
             WHERE d.user_id = %d ORDER BY c.name, c.id", get_current_user_id()
        ), ARRAY_A);
        return self::response($rows);
    }

    public static function createSlot(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        try {
            $intervals = self::weeklyIntervals($request['start'], $request['end'], (int) $request['weeks'], $request['excluded_dates']);
            $ids = (new Slots($wpdb))->createSeries(
                (int) $request['clinic_id'], $intervals, (int) $request['capacity'], get_current_user_id()
            );
            return new WP_REST_Response(['id' => $ids[0], 'count' => count($ids)], 201, ['Cache-Control' => 'private, no-store']);
        } catch (DomainException $error) {
            return match ($error->getMessage()) {
                'invalid_clinic' => new WP_Error('missing_clinic', 'مطب پیدا نشد.', ['status' => 404]),
                'overlap' => new WP_Error('overlap', 'این بازه با برنامه فعلی پزشک تداخل دارد.', ['status' => 409]),
                default => new WP_Error('invalid_slot', 'زمان و ظرفیت را بررسی کنید.', ['status' => 400]),
            };
        } catch (RuntimeException) {
            return new WP_Error('agenda_unavailable', 'ذخیره انجام نشد. دوباره تلاش کنید.', ['status' => 503]);
        }
    }

    public static function resizeSlot(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::change(static function () use ($wpdb, $request): array {
            $capacity = (int) $request['capacity'];
            (new Slots($wpdb))->resize((int) $request['id'], get_current_user_id(), $capacity);
            return ['capacity' => $capacity];
        });
    }

    public static function bookFor(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::change(static fn (): array => [
            'id' => (new Bookings($wpdb))->bookFor(
                (int) $request['id'], (int) $request['patient_id'], get_current_user_id(), $request['channel']
            ),
        ]);
    }

    public static function moveSlot(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::change(static function () use ($request, $wpdb): array {
            (new Slots($wpdb))->moveEmpty(
                (int) $request['id'], get_current_user_id(),
                self::localToUtc($request['start']), self::localToUtc($request['end'])
            );
            return ['updated' => true];
        });
    }

    public static function bookGuest(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::change(static fn (): array => [
            'id' => (new Bookings($wpdb))->bookGuest(
                (int) $request['id'], get_current_user_id(), sanitize_text_field($request['name']),
                $request['key'], $request['channel']
            ),
        ]);
    }

    public static function cancelGuest(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::change(static function () use ($request, $wpdb): array {
            (new Bookings($wpdb))->cancelGuest((int) $request['id'], (int) $request['appointment'], get_current_user_id());
            return ['cancelled' => true];
        });
    }

    public static function proposeMove(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::change(static function () use ($wpdb, $request): array {
            (new Bookings($wpdb))->proposeMove(
                (int) $request['id'], (int) $request['appointment_id'], get_current_user_id(), (int) $request['slot_id']
            );
            return ['proposed' => true];
        });
    }

    public static function closures(): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::change(static fn (): array => (new Closures($wpdb))->list(get_current_user_id()));
    }

    public static function setClosure(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::change(static function () use ($wpdb, $request): array {
            (new Closures($wpdb))->set(get_current_user_id(), $request['date'], (bool) $request['closed'], $request['until']);
            return ['saved' => true];
        });
    }

    public static function attendance(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::change(static fn (): array => (new Bookings($wpdb))->attendanceFor(
            (int) $request['id'], get_current_user_id()
        ));
    }

    public static function recordAttendance(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        return self::change(static function () use ($wpdb, $request): array {
            (new Bookings($wpdb))->recordAttendance(
                (int) $request['id'], (int) $request['appointment_id'], get_current_user_id(), $request['status']
            );
            return ['status' => $request['status']];
        });
    }

    private static function change(callable $operation): WP_REST_Response|WP_Error
    {
        try {
            return new WP_REST_Response($operation(), 200, ['Cache-Control' => 'private, no-store']);
        } catch (DomainException $error) {
            return match ($error->getMessage()) {
                'missing' => new WP_Error('missing_slot', 'این بازه در دسترس نیست.', ['status' => 404]),
                'slot_has_history' => new WP_Error('slot_has_history', 'این بازه سابقه نوبت دارد و زمان آن قابل تغییر نیست.', ['status' => 409]),
                'overlap' => new WP_Error('overlap', 'این بازه با برنامه فعلی پزشک تداخل دارد.', ['status' => 409]),
                'invalid_closure' => new WP_Error('invalid_closure', 'تاریخ‌های تعطیلی باید معتبر، آینده یا امروز، و حداکثر ۳۱ روز باشند.', ['status' => 400]),
                'attendance_day' => new WP_Error('attendance_day', 'ثبت حضور فقط در روز مراجعه امکان‌پذیر است.', ['status' => 409]),
                'attendance_transition' => new WP_Error('attendance_transition', 'این تغییر وضعیت مجاز نیست.', ['status' => 409]),
                'invalid_guest' => new WP_Error('invalid_guest', 'نام مراجعه‌کننده را بررسی کنید.', ['status' => 400]),
                'missing_patient' => new WP_Error('missing_patient', 'حساب بیمار پیدا نشد.', ['status' => 404]),
                'capacity_below_bookings' => new WP_Error('capacity_below_bookings', 'ظرفیت جدید از تعداد نوبت‌های تأییدشده کمتر است.', ['status' => 409]),
                default => new WP_Error('unavailable', 'زمان، ظرفیت یا وضعیت بازه را بررسی کنید.', ['status' => 409]),
            };
        } catch (RuntimeException) {
            return new WP_Error('agenda_unavailable', 'ذخیره انجام نشد. دوباره تلاش کنید.', ['status' => 503]);
        }
    }

    private static function weeklyIntervals(string $start, string $end, int $weeks, array $excluded): array
    {
        $first = self::localDateTime($start);
        $last = self::localDateTime($end);
        if ($first >= $last || ($weeks > 1 && $first->format('Y-m-d') !== $last->format('Y-m-d'))) {
            throw new DomainException('invalid_slot');
        }

        $utc = new DateTimeZone('UTC');
        $intervals = [];
        $matched = [];
        for ($week = 0; $week < $weeks; $week++) {
            $day = $first->modify("+$week weeks");
            $date = $day->format('Y-m-d');
            if (in_array($date, $excluded, true)) {
                $matched[] = $date;
                continue;
            }
            if ((int) $day->format('Y') > 9998) {
                throw new DomainException('invalid_slot');
            }
            $intervals[] = [
                $day->setTimezone($utc)->format('Y-m-d H:i:s'),
                $last->modify("+$week weeks")->setTimezone($utc)->format('Y-m-d H:i:s'),
            ];
        }
        if (array_diff($excluded, $matched)) {
            throw new DomainException('invalid_slot');
        }
        return $intervals;
    }

    private static function localToUtc(string $value): string
    {
        return self::localDateTime($value)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private static function localDateTime(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('Asia/Tehran'));
        if (!$date || $date->format('Y-m-d\TH:i') !== $value || (int) $date->format('Y') > 9998) {
            throw new DomainException('invalid_slot');
        }
        return $date;
    }

    private static function response(?array $rows): WP_REST_Response|WP_Error
    {
        global $wpdb;
        if ($wpdb->last_error || $rows === null) {
            return new WP_Error('agenda_unavailable', 'برنامه در دسترس نیست. دوباره تلاش کنید.', ['status' => 503]);
        }

        return new WP_REST_Response($rows, 200, ['Cache-Control' => 'private, no-store']);
    }
}
