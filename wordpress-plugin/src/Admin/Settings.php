<?php
declare(strict_types=1);

namespace MedBooking\Admin;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use MedBooking\Database\Transaction;
use RuntimeException;
use MedBooking\Scheduling\Slots;

final class Settings
{
    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            add_menu_page('مدبوکینگ', 'مدبوکینگ', 'manage_options', 'medbooking', [self::class, 'render']);
        });
        add_action('admin_post_medbooking_setup', [self::class, 'save']);
        add_shortcode('medbooking_app', [self::class, 'app']);
    }

    public static function app(): string
    {
        $folder = dirname(__DIR__, 2);
        $manifestPath = $folder . '/assets/app/.vite/manifest.json';
        $manifest = is_readable($manifestPath) ? json_decode(file_get_contents($manifestPath), true) : [];
        $entry = $manifest['index.html'] ?? null;
        if (!$entry) {
            return '<p>فایل‌های وب‌اپ در بسته نصب موجود نیستند.</p>';
        }
        if (is_user_logged_in()) {
            nocache_headers();
        }
        $base = plugins_url('assets/app/', $folder . '/medbooking.php');
        foreach ($entry['css'] ?? [] as $index => $file) {
            wp_enqueue_style('medbooking-' . $index, $base . $file, [], null);
        }
        wp_enqueue_script_module('medbooking-app', $base . $entry['file'], [], null);
        $config = [
            'root' => rest_url('medbooking/v1/'),
            'nonce' => is_user_logged_in() ? wp_create_nonce('wp_rest') : '',
            'login' => wp_login_url(get_permalink()),
            'doctorAgenda' => \MedBooking\Doctors\Agenda::canView(),
            'doctorManage' => \MedBooking\Doctors\Agenda::canManage(),
            'worker' => \MedBooking\PWA\Application::worker(),
        ];
        return '<div id="medbooking-app" dir="rtl" lang="fa" data-config="' .
            esc_attr(wp_json_encode($config)) . '"></div>';
    }

    public static function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $result = sanitize_key($_GET['med_result'] ?? '');
        ?>
        <div class="wrap" dir="rtl">
            <h1>راه‌اندازی مدبوکینگ</h1>
            <p>کد کوتاه <code>[medbooking_app]</code> را در برگه قرار دهید و کش تمام‌صفحه آن برگه را غیرفعال کنید.</p>
            <?php if ($result === 'saved') : ?><p>ذخیره شد.</p><?php endif; ?>
            <?php if ($result === 'error') : ?><p>ذخیره ناموفق بود. اطلاعات یا تداخل زمانی را بررسی کنید.</p><?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('medbooking_setup'); ?>
                <input type="hidden" name="action" value="medbooking_setup">
                <input type="hidden" name="operation" value="doctor">
                <h2>افزودن پزشک تأییدشده</h2>
                <p><label>شناسه کاربر وردپرس <input name="user_id" type="number" min="1" required></label></p>
                <p><label>نام نمایشی <input name="display_name" maxlength="180" required></label></p>
                <?php submit_button('افزودن پزشک'); ?>
            </form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('medbooking_setup'); ?>
                <input type="hidden" name="action" value="medbooking_setup">
                <input type="hidden" name="operation" value="clinic">
                <h2>افزودن مطب</h2>
                <p><label>پزشک <?php self::doctorSelect(); ?></label></p>
                <p><label>نام مطب <input name="clinic_name" maxlength="180" required></label></p>
                <p><label>نشانی عمومی <input name="clinic_address" maxlength="300"></label></p>
                <?php submit_button('افزودن مطب'); ?>
            </form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('medbooking_setup'); ?>
                <input type="hidden" name="action" value="medbooking_setup">
                <input type="hidden" name="operation" value="slot">
                <h2>افزودن ظرفیت مراجعه</h2>
                <p><label>مطب <?php self::clinicSelect(); ?></label></p>
                <p><label>شروع به وقت تهران <input name="starts_at" type="datetime-local" required></label></p>
                <p><label>پایان به وقت تهران <input name="ends_at" type="datetime-local" required></label></p>
                <p><label>ظرفیت <input name="capacity" type="number" min="1" max="100" value="1" required></label></p>
                <?php submit_button('افزودن ظرفیت'); ?>
            </form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('medbooking_setup'); ?>
                <input type="hidden" name="action" value="medbooking_setup">
                <h2>دسترسی منشی به برنامه مطب</h2>
                <p><label>مطب <?php self::clinicSelect(); ?></label></p>
                <p><label>شناسه حساب وردپرس منشی <input name="user_id" type="number" min="1" required></label></p>
                <p>
                    <button class="button button-primary" name="operation" value="grant_agenda">اعطای دسترسی مشاهده</button>
                    <button class="button" name="operation" value="grant_booking">اعطای ثبت نوبت و حضور</button>
                    <button class="button" name="operation" value="grant_book_only">اعطای ثبت نوبت</button>
                    <button class="button" name="operation" value="grant_attendance">اعطای ثبت حضور</button>
                    <button class="button" name="operation" value="revoke_agenda">لغو دسترسی</button>
                </p>
            </form>
        </div>
        <?php
    }

    private static function doctorSelect(): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'med_doctors';
        $rows = $wpdb->get_results("SELECT id, display_name FROM $table WHERE verified = 1 ORDER BY display_name");
        echo '<select name="doctor_id" required><option value="">انتخاب پزشک</option>';
        foreach ($rows ?? [] as $row) {
            echo '<option value="' . (int) $row->id . '">' . esc_html($row->display_name) . '</option>';
        }
        echo '</select>';
    }

    private static function clinicSelect(): void
    {
        global $wpdb;
        $prefix = $wpdb->prefix . 'med_';
        $clinics = $wpdb->get_results(
            "SELECT c.id, c.name, d.display_name FROM {$prefix}clinics c
             JOIN {$prefix}doctors d ON d.id = c.doctor_id WHERE d.verified = 1 ORDER BY d.display_name, c.name"
        );
        echo '<select name="clinic_id" required><option value="">انتخاب مطب</option>';
        foreach ($clinics ?? [] as $clinic) {
            echo '<option value="' . (int) $clinic->id . '">' .
                esc_html($clinic->display_name . ' · ' . $clinic->name) . '</option>';
        }
        echo '</select>';
    }

    private static function field(string $name): string
    {
        $value = $_POST[$name] ?? '';
        return is_string($value) ? wp_unslash($value) : '';
    }

    private static function parseDate(string $value): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('Asia/Tehran'));
        if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
            throw new DomainException('invalid_time');
        }
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function save(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('دسترسی ندارید.', '', ['response' => 403]);
        }
        check_admin_referer('medbooking_setup');
        global $wpdb;
        $prefix = $wpdb->prefix . 'med_';
        $transaction = new Transaction($wpdb);
        $result = 'saved';
        try {
            switch (self::field('operation')) {
                case 'doctor':
                    $user = (int) self::field('user_id');
                    $name = sanitize_text_field(self::field('display_name'));
                    if ($user < 1 || !get_userdata($user) || $name === '') {
                        throw new DomainException('invalid_doctor');
                    }
                    $transaction->insert($prefix . 'doctors', [
                        'user_id' => $user, 'display_name' => $name, 'verified' => 1,
                    ]);
                    break;
                case 'clinic':
                    $doctor = (int) self::field('doctor_id');
                    $name = sanitize_text_field(self::field('clinic_name'));
                    $address = sanitize_text_field(self::field('clinic_address'));
                    $verified = $transaction->read($wpdb->prepare(
                        "SELECT id FROM {$prefix}doctors WHERE id = %d AND verified = 1", $doctor
                    ));
                    if (!$verified || $name === '') {
                        throw new DomainException('invalid_clinic');
                    }
                    $transaction->insert($prefix . 'clinics', [
                        'doctor_id' => $doctor, 'name' => $name, 'address' => $address,
                    ]);
                    break;
                case 'grant_booking':
                case 'grant_book_only':
                case 'grant_attendance':
                case 'grant_agenda':
                case 'revoke_agenda':
                    $clinic = (int) self::field('clinic_id');
                    $user = (int) self::field('user_id');
                    if ($clinic < 1 || $user < 1) {
                        throw new DomainException('invalid_assignment');
                    }
                    $transaction->run(static function () use ($transaction, $wpdb, $prefix, $clinic, $user): void {
                        $validClinic = $transaction->read($wpdb->prepare(
                            "SELECT id FROM {$prefix}clinics WHERE id = %d FOR UPDATE", $clinic
                        ));
                        if (!$validClinic) {
                            throw new DomainException('invalid_assignment');
                        }
                        $table = $prefix . 'secretary_access';
                        if (self::field('operation') === 'revoke_agenda') {
                            $saved = $wpdb->delete($table, ['clinic_id' => $clinic, 'user_id' => $user]);
                        } else {
                            if (!get_userdata($user)) {
                                throw new DomainException('invalid_assignment');
                            }
                            $operation = self::field('operation');
                            $canBook = (int) in_array($operation, ['grant_booking', 'grant_book_only'], true);
                            $canAttend = (int) in_array($operation, ['grant_booking', 'grant_attendance'], true);
                            $saved = $wpdb->query($wpdb->prepare(
                                "INSERT INTO $table (clinic_id, user_id, can_book, can_attend) VALUES (%d, %d, %d, %d)
                                 ON DUPLICATE KEY UPDATE can_book = %d, can_attend = %d", $clinic, $user, $canBook, $canAttend, $canBook, $canAttend
                            ));
                        }
                        if ($saved === false || $wpdb->delete($prefix . 'secretary_invites', ['clinic_id' => $clinic, 'user_id' => $user]) === false) {
                            throw new RuntimeException('database_error');
                        }
                    });
                    break;
                case 'slot':
                    (new Slots($wpdb))->create(
                        (int) self::field('clinic_id'),
                        self::parseDate(self::field('starts_at')),
                        self::parseDate(self::field('ends_at')),
                        (int) self::field('capacity')
                    );
                    break;
                default:
                    throw new DomainException('invalid_operation');
            }
        } catch (DomainException|RuntimeException) {
            $result = 'error';
        }
        wp_safe_redirect(add_query_arg(['page' => 'medbooking', 'med_result' => $result], admin_url('admin.php')));
        exit;
    }
}
