<?php
declare(strict_types=1);

namespace MedBooking\Scheduling;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use MedBooking\Database\Transaction;
use RuntimeException;
use wpdb;

final class Closures
{
    private string $prefix;
    private Transaction $transaction;

    public function __construct(private wpdb $db)
    {
        $this->prefix = $db->prefix . 'med_';
        $this->transaction = new Transaction($db);
    }

    public function list(int $owner): array
    {
        $table = $this->prefix;
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT h.day
             FROM {$table}closures h JOIN {$table}doctors d ON d.id = h.doctor_id
             WHERE d.user_id = %d AND d.verified = 1 AND h.ends_at > UTC_TIMESTAMP()
             ORDER BY h.day", $owner
        ), ARRAY_A);
        if ($this->db->last_error || $rows === null) {
            throw new RuntimeException('database_error');
        }
        return array_column($rows, 'day');
    }

    public function set(int $owner, string $date, bool $closed, ?string $until = null): void
    {
        $tehran = new DateTimeZone('Asia/Tehran');
        $until ??= $date;
        $first = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tehran);
        $last = DateTimeImmutable::createFromFormat('!Y-m-d', $until, $tehran);
        if (!$first || !$last || $first->format('Y-m-d') !== $date || $last->format('Y-m-d') !== $until
            || $date < (new DateTimeImmutable('today', $tehran))->format('Y-m-d')
            || $first > $last || $last > $first->modify('+30 days') || $until > '9998-12-31') {
            throw new DomainException('invalid_closure');
        }

        $prefix = $this->prefix;
        $utc = new DateTimeZone('UTC');
        $this->transaction->run(function () use ($prefix, $owner, $first, $last, $utc, $closed): void {
            $doctor = $this->transaction->read($this->db->prepare(
                "SELECT id FROM {$prefix}doctors WHERE user_id = %d AND verified = 1 FOR UPDATE", $owner
            ));
            if (!$doctor) {
                throw new DomainException('missing');
            }
            $table = $prefix . 'closures';
            if (!$closed) {
                $result = $this->db->query($this->db->prepare(
                    "DELETE FROM $table WHERE doctor_id = %d AND day BETWEEN %s AND %s",
                    $doctor['id'], $first->format('Y-m-d'), $last->format('Y-m-d')
                ));
                if ($result === false) {
                    throw new RuntimeException('database_error');
                }
                return;
            }
            for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
                $result = $this->db->query($this->db->prepare(
                    "INSERT INTO $table (doctor_id, day, starts_at, ends_at) VALUES (%d, %s, %s, %s)
                     ON DUPLICATE KEY UPDATE starts_at = VALUES(starts_at), ends_at = VALUES(ends_at)",
                    $doctor['id'], $day->format('Y-m-d'),
                    $day->setTimezone($utc)->format('Y-m-d H:i:s'),
                    $day->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s')
                ));
                if ($result === false) {
                    throw new RuntimeException('database_error');
                }
            }
        });
    }

    public static function overlaps(string $prefix, string $slotAlias): string
    {
        return "SELECT 1 FROM {$prefix}closures holiday WHERE holiday.doctor_id = $slotAlias.doctor_id
                AND holiday.starts_at < $slotAlias.ends_at AND holiday.ends_at > $slotAlias.starts_at";
    }
}
