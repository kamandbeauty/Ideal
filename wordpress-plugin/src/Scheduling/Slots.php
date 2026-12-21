<?php
declare(strict_types=1);

namespace MedBooking\Scheduling;

use DomainException;
use MedBooking\Database\Transaction;
use wpdb;

final class Slots
{
    public function __construct(private wpdb $db)
    {
    }

    public function resize(int $slotId, int $owner, int $capacity): void
    {
        if ($capacity < 0 || $capacity > 100) {
            throw new DomainException('invalid_slot');
        }
        $prefix = $this->db->prefix . 'med_';
        $transaction = new Transaction($this->db);
        $transaction->run(function () use ($transaction, $prefix, $slotId, $owner, $capacity): void {
            $this->lockOwned($transaction, $prefix, $slotId, $owner);
            $usage = $transaction->read($this->db->prepare(
                "SELECT COUNT(*) AS booked FROM {$prefix}appointments WHERE slot_id = %d AND status = 'confirmed'", $slotId
            ));
            if ($capacity > 0 && $capacity < (int) $usage['booked']) {
                throw new DomainException('capacity_below_bookings');
            }
            if ($this->db->update($prefix . 'slots', ['capacity' => $capacity], ['id' => $slotId]) === false) {
                throw new \RuntimeException('database_error');
            }
        });
    }

    public function moveEmpty(int $slotId, int $owner, string $start, string $end): void
    {
        if ($start >= $end || $start <= gmdate('Y-m-d H:i:s')) {
            throw new DomainException('invalid_slot');
        }
        $prefix = $this->db->prefix . 'med_';
        $transaction = new Transaction($this->db);
        $transaction->run(function () use ($transaction, $prefix, $slotId, $owner, $start, $end): void {
            $slot = $this->lockOwned($transaction, $prefix, $slotId, $owner);
            if ($slot['starts_at'] === $start && $slot['ends_at'] === $end) {
                return;
            }
            // Keeping the original time on historical appointments preserves their receipts.
            $history = $transaction->read($this->db->prepare(
                "SELECT id FROM {$prefix}appointments WHERE slot_id = %d LIMIT 1", $slotId
            ));
            if ($history) {
                throw new DomainException('slot_has_history');
            }
            $overlap = $transaction->read($this->db->prepare(
                "SELECT id FROM {$prefix}slots WHERE doctor_id = %d AND id <> %d
                 AND starts_at < %s AND ends_at > %s LIMIT 1",
                $slot['doctor_id'], $slotId, $end, $start
            ));
            if ($overlap) {
                throw new DomainException('overlap');
            }
            if ($this->db->update($prefix . 'slots', ['starts_at' => $start, 'ends_at' => $end], ['id' => $slotId]) === false) {
                throw new \RuntimeException('database_error');
            }
        });
    }

    private function lockOwned(Transaction $transaction, string $prefix, int $slotId, int $owner): array
    {
        $slot = $transaction->read($this->db->prepare(
            "SELECT s.starts_at, s.ends_at, s.doctor_id FROM {$prefix}slots s
             JOIN {$prefix}doctors d ON d.id = s.doctor_id
             WHERE s.id = %d AND d.user_id = %d AND d.verified = 1 FOR UPDATE", $slotId, $owner
        ));
        if (!$slot) {
            throw new DomainException('missing');
        }
        if ($slot['starts_at'] <= gmdate('Y-m-d H:i:s')) {
            throw new DomainException('unavailable');
        }
        return $slot;
    }

    public function create(int $clinic, string $start, string $end, int $capacity, ?int $owner = null): int
    {
        return $this->createSeries($clinic, [[$start, $end]], $capacity, $owner)[0];
    }

    public function createSeries(int $clinic, array $intervals, int $capacity, ?int $owner = null, ?int $ruleId = null): array
    {
        if ($clinic < 1 || $capacity < 1 || $capacity > 100 || !$intervals || count($intervals) > 12) {
            throw new DomainException('invalid_slot');
        }
        $now = gmdate('Y-m-d H:i:s');
        foreach ($intervals as [$start, $end]) {
            if ($start >= $end || $start <= $now) {
                throw new DomainException('invalid_slot');
            }
        }
        $prefix = $this->db->prefix . 'med_';
        $transaction = new Transaction($this->db);

        return $transaction->run(function () use ($transaction, $prefix, $clinic, $intervals, $capacity, $owner, $ruleId): array {
            $doctor = $transaction->read($this->db->prepare(
                "SELECT d.id, d.user_id FROM {$prefix}doctors d
                 JOIN {$prefix}clinics c ON c.doctor_id = d.id
                 WHERE c.id = %d AND d.verified = 1 FOR UPDATE",
                $clinic
            ));
            if (!$doctor || ($owner !== null && (int) $doctor['user_id'] !== $owner)) {
                throw new DomainException('invalid_clinic');
            }
            if ($ruleId !== null && !$transaction->read($this->db->prepare(
                "SELECT id FROM {$prefix}weekly_rules WHERE id = %d AND clinic_id = %d FOR UPDATE", $ruleId, $clinic
            ))) {
                return [];
            }
            $ids = [];
            foreach ($intervals as [$start, $end]) {
                $overlap = $transaction->read($this->db->prepare(
                    "SELECT id FROM {$prefix}slots WHERE doctor_id = %d AND starts_at < %s AND ends_at > %s LIMIT 1",
                    $doctor['id'], $end, $start
                ));
                if ($overlap && $ruleId !== null) {
                    continue;
                }
                if ($overlap) {
                    throw new DomainException('overlap');
                }
                $ids[] = $transaction->insert($prefix . 'slots', [
                    'doctor_id' => (int) $doctor['id'], 'clinic_id' => $clinic, 'starts_at' => $start,
                    'ends_at' => $end, 'capacity' => $capacity,
                ]);
            }
            return $ids;
        });
    }
}
