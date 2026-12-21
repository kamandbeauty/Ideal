<?php
declare(strict_types=1);

namespace MedBooking\Doctors;

use DomainException;
use MedBooking\Database\Transaction;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class Delegation
{
    public static function register(): void
    {
        $path = '/doctor/clinics/(?P<id>[1-9][0-9]*)/secretaries';
        register_rest_route('medbooking/v1', $path, [
            'methods' => 'GET', 'callback' => [self::class, 'list'],
            'permission_callback' => [Agenda::class, 'canManage'],
        ]);
        register_rest_route('medbooking/v1', $path, [
            'methods' => 'POST', 'callback' => [self::class, 'save'],
            'permission_callback' => [Agenda::class, 'canManage'],
            'args' => [
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
                'access' => ['type' => 'string', 'enum' => ['view', 'book_only', 'attendance', 'booking', 'revoke', 'cancel_invite'], 'required' => true],
            ],
        ]);
        register_rest_route('medbooking/v1', '/secretary/invites', [
            'methods' => 'GET', 'callback' => [self::class, 'inbox'],
            'permission_callback' => 'is_user_logged_in',
        ]);
        register_rest_route('medbooking/v1', '/secretary/invites/(?P<invite>[0-9a-f-]{36})', [
            'methods' => 'POST', 'callback' => [self::class, 'respond'],
            'permission_callback' => 'is_user_logged_in',
            'args' => ['decision' => ['type' => 'string', 'enum' => ['accept', 'decline'], 'required' => true]],
        ]);
    }

    public static function list(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return self::withClinic((int) $request['id'], static function (string $prefix, int $clinic): array {
            global $wpdb;
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT a.user_id, a.can_book, a.can_attend, u.display_name, 'active' AS state FROM {$prefix}secretary_access a
                 LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE a.clinic_id = %d
                 UNION ALL
                 SELECT i.user_id, i.can_book, i.can_attend, u.display_name, 'pending' AS state FROM {$prefix}secretary_invites i
                 LEFT JOIN {$wpdb->users} u ON u.ID = i.user_id WHERE i.clinic_id = %d AND i.expires_at > UTC_TIMESTAMP()
                 ORDER BY user_id, state", $clinic, $clinic
            ), ARRAY_A);
            if ($wpdb->last_error || $rows === null) {
                throw new RuntimeException('database_error');
            }
            return $rows;
        });
    }

    public static function save(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return self::withClinic((int) $request['id'], static function (string $prefix, int $clinic) use ($request): array {
            global $wpdb;
            $user = (int) $request['user_id'];
            $access = $request['access'];
            $fields = ['clinic_id' => $clinic, 'user_id' => $user];
            $inviteTable = $prefix . 'secretary_invites';
            if ($access === 'revoke' || $access === 'cancel_invite') {
                self::check($wpdb->delete($inviteTable, $fields));
                if ($access === 'revoke') {
                    self::check($wpdb->delete($prefix . 'secretary_access', $fields));
                }
                return ['saved' => true];
            }

            if ($user === get_current_user_id() || !get_userdata($user)) {
                throw new DomainException('missing_user');
            }
            $invite = wp_generate_uuid4();
            $expiry = gmdate('Y-m-d H:i:s', time() + 7 * DAY_IN_SECONDS);
            $canBook = (int) in_array($access, ['booking', 'book_only'], true);
            $canAttend = (int) in_array($access, ['booking', 'attendance'], true);
            self::check($wpdb->query($wpdb->prepare(
                "INSERT INTO $inviteTable (clinic_id, user_id, invite_id, can_book, can_attend, expires_at) VALUES (%d, %d, %s, %d, %d, %s)
                 ON DUPLICATE KEY UPDATE invite_id = %s, can_book = %d, can_attend = %d, expires_at = %s",
                $clinic, $user, $invite, $canBook, $canAttend, $expiry, $invite, $canBook, $canAttend, $expiry
            )));
            return ['invited' => true];
        });
    }

    public static function inbox(): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $prefix = $wpdb->prefix . 'med_';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT i.invite_id, i.can_book, i.can_attend, i.expires_at, c.name AS clinic, d.display_name AS doctor
             FROM {$prefix}secretary_invites i JOIN {$prefix}clinics c ON c.id = i.clinic_id
             JOIN {$prefix}doctors d ON d.id = c.doctor_id
             WHERE i.user_id = %d AND i.expires_at > UTC_TIMESTAMP() AND d.verified = 1 ORDER BY i.expires_at",
            get_current_user_id()
        ), ARRAY_A);
        if ($wpdb->last_error || $rows === null) {
            return new WP_Error('delegation_unavailable', 'دعوت‌نامه‌ها دریافت نشدند.', ['status' => 503]);
        }
        return new WP_REST_Response($rows, 200, ['Cache-Control' => 'private, no-store']);
    }

    public static function respond(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $prefix = $wpdb->prefix . 'med_';
        $transaction = new Transaction($wpdb);
        $user = get_current_user_id();
        $invite = $request['invite'];
        try {
            $candidate = $transaction->read($wpdb->prepare(
                "SELECT clinic_id FROM {$prefix}secretary_invites WHERE invite_id = %s AND user_id = %d", $invite, $user
            ));
            if (!$candidate) {
                throw new DomainException('missing_invite');
            }
            $transaction->run(static function () use ($wpdb, $prefix, $transaction, $candidate, $user, $invite, $request): void {
                $clinic = (int) $candidate['clinic_id'];
                $owned = $transaction->read($wpdb->prepare(
                    "SELECT c.id FROM {$prefix}clinics c JOIN {$prefix}doctors d ON d.id = c.doctor_id
                     WHERE c.id = %d AND d.verified = 1 FOR UPDATE", $clinic
                ));
                $pending = $transaction->read($wpdb->prepare(
                    "SELECT can_book, can_attend FROM {$prefix}secretary_invites WHERE clinic_id = %d AND user_id = %d
                     AND invite_id = %s AND expires_at > UTC_TIMESTAMP() FOR UPDATE", $clinic, $user, $invite
                ));
                if (!$owned || !$pending) {
                    throw new DomainException('missing_invite');
                }
                if ($request['decision'] === 'accept') {
                    $canBook = (int) $pending['can_book'];
                    $canAttend = (int) $pending['can_attend'];
                    self::check($wpdb->query($wpdb->prepare(
                        "INSERT INTO {$prefix}secretary_access (clinic_id, user_id, can_book, can_attend) VALUES (%d, %d, %d, %d)
                         ON DUPLICATE KEY UPDATE can_book = %d, can_attend = %d", $clinic, $user, $canBook, $canAttend, $canBook, $canAttend
                    )));
                }
                self::check($wpdb->delete($prefix . 'secretary_invites', ['clinic_id' => $clinic, 'user_id' => $user]));
            });
            return new WP_REST_Response(['accepted' => $request['decision'] === 'accept'], 200, ['Cache-Control' => 'private, no-store']);
        } catch (DomainException) {
            return new WP_Error('missing_invite', 'این دعوت‌نامه دیگر در دسترس نیست.', ['status' => 404]);
        } catch (RuntimeException) {
            return new WP_Error('delegation_unavailable', 'پاسخ دعوت‌نامه ذخیره نشد.', ['status' => 503]);
        }
    }

    private static function check(int|false $result): void
    {
        if ($result === false) {
            throw new RuntimeException('database_error');
        }
    }

    private static function withClinic(int $clinic, callable $operation): WP_REST_Response|WP_Error
    {
        global $wpdb;
        $prefix = $wpdb->prefix . 'med_';
        $transaction = new Transaction($wpdb);
        try {
            $result = $transaction->run(static function () use ($transaction, $wpdb, $prefix, $clinic, $operation): array {
                $owned = $transaction->read($wpdb->prepare(
                    "SELECT c.id FROM {$prefix}clinics c JOIN {$prefix}doctors d ON d.id = c.doctor_id
                     WHERE c.id = %d AND d.user_id = %d AND d.verified = 1 FOR UPDATE", $clinic, get_current_user_id()
                ));
                if (!$owned) {
                    throw new DomainException('missing_clinic');
                }
                return $operation($prefix, $clinic);
            });
            return new WP_REST_Response($result, 200, ['Cache-Control' => 'private, no-store']);
        } catch (DomainException $error) {
            $message = $error->getMessage() === 'missing_user' ? 'حساب وردپرس پیدا نشد.' : 'مطب پیدا نشد.';
            return new WP_Error($error->getMessage(), $message, ['status' => 404]);
        } catch (RuntimeException) {
            return new WP_Error('delegation_unavailable', 'تغییر یا دریافت دسترسی انجام نشد.', ['status' => 503]);
        }
    }
}
