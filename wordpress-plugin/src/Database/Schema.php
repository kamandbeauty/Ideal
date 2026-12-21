<?php
declare(strict_types=1);

namespace MedBooking\Database;

final class Schema
{
    public const VERSION = '11';

    public static function install(bool $networkWide = false): void
    {
        if ($networkWide) {
            wp_die('فعال‌سازی شبکه‌ای در این نسخه پشتیبانی نمی‌شود.');
        }
        if (!self::migrate()) {
            wp_die('راه‌اندازی جداول تراکنشی مدبوکینگ ناموفق بود.');
        }
    }

    public static function migrate(): bool
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $prefix = $wpdb->prefix . 'med_';
        $charset = $wpdb->get_charset_collate();
        $tables = [
            'doctors' => "id bigint unsigned NOT NULL AUTO_INCREMENT,
                user_id bigint unsigned NOT NULL,
                display_name varchar(180) NOT NULL,
                verified tinyint unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY  (id),
                UNIQUE KEY user_id (user_id)",
            'clinics' => "id bigint unsigned NOT NULL AUTO_INCREMENT,
                doctor_id bigint unsigned NOT NULL,
                name varchar(180) NOT NULL,
                address varchar(300) NOT NULL DEFAULT '',
                PRIMARY KEY  (id),
                KEY doctor_id (doctor_id)",
            'secretary_access' => "clinic_id bigint unsigned NOT NULL,
                user_id bigint unsigned NOT NULL,
                can_book tinyint unsigned NOT NULL DEFAULT 0,
                can_attend tinyint unsigned DEFAULT NULL,
                PRIMARY KEY  (clinic_id,user_id),
                KEY user_id (user_id)",
            'secretary_invites' => "clinic_id bigint unsigned NOT NULL,
                user_id bigint unsigned NOT NULL,
                invite_id char(36) NOT NULL,
                can_book tinyint unsigned NOT NULL DEFAULT 0,
                can_attend tinyint unsigned DEFAULT NULL,
                expires_at datetime NOT NULL,
                PRIMARY KEY  (clinic_id,user_id),
                UNIQUE KEY invite_id (invite_id),
                KEY user_expiry (user_id,expires_at)",
            'weekly_rules' => "id bigint unsigned NOT NULL AUTO_INCREMENT,
                clinic_id bigint unsigned NOT NULL,
                weekday tinyint unsigned NOT NULL,
                start_time time NOT NULL,
                end_time time NOT NULL,
                capacity smallint unsigned NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY clinic_week_start (clinic_id,weekday,start_time),
                KEY clinic_id (clinic_id)",
            'closures' => "doctor_id bigint unsigned NOT NULL,
                day date NOT NULL,
                starts_at datetime NOT NULL,
                ends_at datetime NOT NULL,
                PRIMARY KEY  (doctor_id,day),
                KEY doctor_start (doctor_id,starts_at)",
            'slots' => "id bigint unsigned NOT NULL AUTO_INCREMENT,
                doctor_id bigint unsigned NOT NULL,
                clinic_id bigint unsigned DEFAULT NULL,
                starts_at datetime NOT NULL,
                ends_at datetime NOT NULL,
                capacity smallint unsigned NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY doctor_start (doctor_id,starts_at)",
            'waiting_list' => "slot_id bigint unsigned NOT NULL,
                user_id bigint unsigned NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (slot_id,user_id),
                KEY user_id (user_id)",
            'appointments' => "id bigint unsigned NOT NULL AUTO_INCREMENT,
                slot_id bigint unsigned NOT NULL,
                user_id bigint unsigned DEFAULT NULL,
                guest_name varchar(120) DEFAULT NULL,
                guest_key char(36) DEFAULT NULL,
                proposed_slot_id bigint unsigned DEFAULT NULL,
                proposed_start datetime DEFAULT NULL,
                status varchar(32) NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY slot_patient (slot_id,user_id),
                UNIQUE KEY slot_guest (slot_id,guest_key),
                KEY user_appointments (user_id,id)",
            'appointment_events' => "id bigint unsigned NOT NULL AUTO_INCREMENT,
                appointment_id bigint unsigned NOT NULL,
                actor_id bigint unsigned NOT NULL,
                status varchar(32) NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY appointment_history (appointment_id,id)",
        ];
        foreach ($tables as $name => $columns) {
            $table = $prefix . $name;
            dbDelta("CREATE TABLE `$table` (
                $columns
            ) ENGINE=InnoDB $charset;");
            $engine = $wpdb->get_var($wpdb->prepare(
                'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
                $table
            ));
            if ($wpdb->last_error || strcasecmp((string) $engine, 'InnoDB') !== 0) {
                return false;
            }
        }
        $column = $wpdb->get_var("SHOW COLUMNS FROM `{$prefix}slots` LIKE 'clinic_id'");
        if ($column !== 'clinic_id') {
            return false;
        }
        $permission = $wpdb->get_var("SHOW COLUMNS FROM `{$prefix}secretary_access` WHERE Field = 'can_book'");
        if ($permission !== 'can_book') {
            return false;
        }
        $guest = $wpdb->get_row("SHOW COLUMNS FROM `{$prefix}appointments` WHERE Field = 'user_id'", ARRAY_A);
        if (($guest['Null'] ?? '') === 'NO') {
            if ($wpdb->query("ALTER TABLE `{$prefix}appointments` MODIFY user_id bigint unsigned DEFAULT NULL") === false) {
                return false;
            }
            $guest = $wpdb->get_row("SHOW COLUMNS FROM `{$prefix}appointments` WHERE Field = 'user_id'", ARRAY_A);
        }
        $guestIndex = $wpdb->get_results("SHOW INDEX FROM `{$prefix}appointments` WHERE Key_name = 'slot_guest'", ARRAY_A);
        $guestName = $wpdb->get_var("SHOW COLUMNS FROM `{$prefix}appointments` WHERE Field = 'guest_name'");
        if (($guest['Null'] ?? '') !== 'YES' || $guestName !== 'guest_name'
            || array_column($guestIndex ?? [], 'Column_name') !== ['slot_id', 'guest_key']
            || (int) ($guestIndex[0]['Non_unique'] ?? 1) !== 0) {
            return false;
        }
        foreach (['proposed_slot_id', 'proposed_start'] as $name) {
            $column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$prefix}appointments` WHERE Field = %s", $name));
            if ($column !== $name) {
                return false;
            }
        }
        foreach (['secretary_access', 'secretary_invites'] as $name) {
            $table = $prefix . $name;
            $column = $wpdb->get_var("SHOW COLUMNS FROM `$table` WHERE Field = 'can_attend'");
            if ($column !== 'can_attend' || $wpdb->query("UPDATE $table SET can_attend = can_book WHERE can_attend IS NULL") === false) {
                return false;
            }
        }
        update_option('medbooking_schema', self::VERSION, false);
        return true;
    }
}
