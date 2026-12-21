<?php
declare(strict_types=1);

namespace MedBooking\Appointments;

use DomainException;
use MedBooking\Database\Transaction;
use RuntimeException;
use wpdb;

final class Bookings
{
    private string $prefix;
    private Transaction $transaction;

    public function __construct(private wpdb $db)
    {
        $this->prefix = $db->prefix . 'med_';
        $this->transaction = new Transaction($db);
    }

    public function book(int $slotId, int $userId, ?string $expectedStart = null): int
    {
        return $this->transaction->run(function () use ($slotId, $userId, $expectedStart): int {
            $slot = $this->lockSlot($slotId);
            if (!$slot || ($expectedStart !== null && $slot['starts_at'] !== $expectedStart)) {
                throw new DomainException('unavailable');
            }
            return $this->claim($slotId, $userId, $slot, true);
        });
    }

    public function joinWaiting(int $slotId, int $userId): void
    {
        $this->transaction->run(function () use ($slotId, $userId): void {
            $slot = $this->lockSlot($slotId);
            if (!$slot || (int) $slot['verified'] !== 1 || $slot['starts_at'] <= gmdate('Y-m-d H:i:s')
                || $slot['closed'] || (int) $slot['capacity'] < 1) {
                throw new DomainException('unavailable');
            }
            $booked = $this->transaction->read($this->db->prepare(
                "SELECT COUNT(*) AS used, COUNT(CASE WHEN user_id = %d THEN 1 END) AS mine
                 FROM {$this->prefix}appointments WHERE slot_id = %d AND status = 'confirmed'",
                $userId, $slotId
            ));
            if ((int) $booked['mine'] !== 0 || (int) $booked['used'] < (int) $slot['capacity']) {
                throw new DomainException('unavailable');
            }
            $result = $this->db->query($this->db->prepare(
                "INSERT INTO {$this->prefix}waiting_list (slot_id, user_id, created_at) VALUES (%d, %d, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE user_id = %d", $slotId, $userId, $userId
            ));
            if ($result === false) {
                throw new RuntimeException('database_error');
            }
        });
    }

    public function bookFor(int $slotId, int $patientId, int $actorId, string $channel): int
    {
        if (!in_array($channel, ['phone', 'walk_in'], true)) {
            throw new DomainException('unavailable');
        }
        return $this->transaction->run(function () use ($slotId, $patientId, $actorId, $channel): int {
            $slot = $this->lockStaffSlot($slotId, $actorId, 'book');
            if (!$slot['clinic_id']) {
                throw new DomainException('missing');
            }
            if (!get_userdata($patientId)) {
                throw new DomainException('missing_patient');
            }

            return $this->claim($slotId, $patientId, $slot, true, $actorId, 'booked_' . $channel);
        });
    }

    public function bookGuest(int $slotId, int $actorId, string $name, string $key, string $channel): int
    {
        if (!in_array($channel, ['phone', 'walk_in'], true) || $name === '') {
            throw new DomainException('invalid_guest');
        }
        return $this->transaction->run(function () use ($slotId, $actorId, $name, $key, $channel): int {
            $slot = $this->lockStaffSlot($slotId, $actorId, 'book');
            $table = $this->prefix . 'appointments';
            $existing = $this->transaction->read($this->db->prepare(
                "SELECT id, status FROM $table WHERE slot_id = %d AND guest_key = %s", $slotId, $key
            ));
            if ($existing) {
                if ($existing['status'] !== 'confirmed') {
                    throw new DomainException('unavailable');
                }
                return (int) $existing['id'];
            }
            $this->requireAvailability($slotId, $slot);
            $id = $this->transaction->insert($table, [
                'slot_id' => $slotId, 'guest_name' => $name, 'guest_key' => $key,
                'status' => 'confirmed', 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->event($id, $actorId, 'booked_' . $channel);
            return $id;
        });
    }

    public function cancelGuest(int $slotId, int $appointmentId, int $actorId): void
    {
        $this->transaction->run(function () use ($slotId, $appointmentId, $actorId): void {
            $slot = $this->lockStaffSlot($slotId, $actorId, 'book');
            $item = $this->transaction->read($this->db->prepare(
                "SELECT status FROM {$this->prefix}appointments
                 WHERE id = %d AND slot_id = %d AND user_id IS NULL AND guest_key IS NOT NULL FOR UPDATE",
                $appointmentId, $slotId
            ));
            if (!$item) {
                throw new DomainException('missing');
            }
            if ($item['status'] === 'cancelled_by_staff') {
                return;
            }
            if ($item['status'] !== 'confirmed' || $slot['starts_at'] <= gmdate('Y-m-d H:i:s')) {
                throw new DomainException('unavailable');
            }
            $this->requirePendingAttendance($appointmentId);
            $this->setStatus($appointmentId, 'cancelled_by_staff');
            $this->event($appointmentId, $actorId, 'cancelled_by_staff');
        });
    }

    public function attendanceFor(int $slotId, int $actorId): array
    {
        return $this->transaction->run(function () use ($slotId, $actorId): array {
            $slot = $this->lockStaffSlot($slotId, $actorId, 'list');
            $canAttend = $slot['staff_can_attend'];
            $rows = $this->db->get_results($this->db->prepare(
                "SELECT a.id, COALESCE(a.guest_name, u.display_name) AS display_name, (a.guest_key IS NOT NULL) AS is_guest, (SELECT e.status FROM {$this->prefix}appointment_events e
                 WHERE e.appointment_id = a.id ORDER BY e.id DESC LIMIT 1) AS event
                 FROM {$this->prefix}appointments a LEFT JOIN {$this->db->users} u ON u.ID = a.user_id
                 WHERE a.slot_id = %d AND a.status = 'confirmed' ORDER BY a.id", $slotId
            ), ARRAY_A);
            if ($this->db->last_error || $rows === null) {
                throw new RuntimeException('database_error');
            }
            $visitors = [];
            foreach ($rows as $row) {
                $guest = (bool) $row['is_guest'];
                $attendance = self::attendanceStatus($row['event']);
                if (!$canAttend && $attendance !== 'pending') {
                    continue;
                }
                $visitors[] = [
                    'id' => $row['id'], 'name' => ($canAttend || $guest) ? $row['display_name'] : null,
                    'guest' => $guest, 'attendance' => $attendance,
                ];
            }
            return $visitors;
        });
    }

    public function recordAttendance(int $slotId, int $appointmentId, int $actorId, string $status): void
    {
        $this->transaction->run(function () use ($slotId, $appointmentId, $actorId, $status): void {
            $slot = $this->lockStaffSlot($slotId, $actorId, 'attend');
            $tehran = new \DateTimeZone('Asia/Tehran');
            $start = new \DateTimeImmutable($slot['starts_at'], new \DateTimeZone('UTC'));
            if ($start->setTimezone($tehran)->format('Y-m-d') !== (new \DateTimeImmutable('now', $tehran))->format('Y-m-d')) {
                throw new DomainException('attendance_day');
            }
            $appointment = $this->transaction->read($this->db->prepare(
                "SELECT id FROM {$this->prefix}appointments
                 WHERE id = %d AND slot_id = %d AND status = 'confirmed' FOR UPDATE",
                $appointmentId, $slotId
            ));
            if (!$appointment) {
                throw new DomainException('missing');
            }
            $last = $this->transaction->read($this->db->prepare(
                "SELECT status FROM {$this->prefix}appointment_events
                 WHERE appointment_id = %d ORDER BY id DESC LIMIT 1", $appointmentId
            ));
            $current = self::attendanceStatus($last['status'] ?? null);
            if ($current === $status) {
                return;
            }
            $allowed = match ($current) {
                'pending' => ['checked_in', 'no_show'],
                'checked_in' => ['in_progress'],
                'in_progress' => ['completed'],
                default => [],
            };
            if (!in_array($status, $allowed, true)) {
                throw new DomainException('attendance_transition');
            }
            $this->event($appointmentId, $actorId, $status);
        });
    }

    private static function attendanceStatus(?string $event): string
    {
        return in_array($event, ['checked_in', 'in_progress', 'completed', 'no_show'], true)
            ? $event : 'pending';
    }

    private function lockStaffSlot(int $slotId, int $actorId, string $action): array
    {
        $slot = $this->lockSlot($slotId);
        if (!$slot || (int) $slot['verified'] !== 1) {
            throw new DomainException('missing');
        }
        if ((int) $slot['owner_id'] === $actorId) {
            return $slot + ['staff_can_attend' => true];
        }
        $access = $this->transaction->read($this->db->prepare(
            "SELECT can_book, can_attend FROM {$this->prefix}secretary_access
             WHERE clinic_id = %d AND user_id = %d FOR UPDATE",
            $slot['clinic_id'], $actorId
        ));
        $canBook = (int) ($access['can_book'] ?? 0) === 1;
        $canAttend = (int) ($access['can_attend'] ?? 0) === 1;
        $allowed = match ($action) {
            'book' => $canBook,
            'attend' => $canAttend,
            'list' => $canBook || $canAttend,
        };
        if (!$allowed) {
            throw new DomainException('missing');
        }
        return $slot + ['staff_can_attend' => $canAttend];
    }

    public function cancel(int $appointmentId, int $userId): void
    {
        $table = $this->prefix . 'appointments';
        $query = $this->db->prepare(
            "SELECT id, slot_id, status FROM $table WHERE id = %d AND user_id = %d",
            $appointmentId, $userId
        );
        $appointment = $this->transaction->read($query);
        if (!$appointment) {
            throw new DomainException('missing');
        }
        $this->transaction->run(function () use ($query, $appointment, $userId, $appointmentId): void {
            $slot = $this->lockSlot((int) $appointment['slot_id']);
            $current = $this->transaction->read($query);
            if ($current && $current['status'] === 'cancelled_by_patient') {
                return;
            }
            if (!$slot || !$current || $current['status'] !== 'confirmed'
                || $slot['starts_at'] <= gmdate('Y-m-d H:i:s')) {
                throw new DomainException('unavailable');
            }
            $this->requirePendingAttendance($appointmentId);
            $this->setStatus($appointmentId, 'cancelled_by_patient');
            $this->event($appointmentId, $userId, 'cancelled_by_patient');
        });
    }

    public function proposeMove(int $originId, int $appointmentId, int $actorId, int $destinationId): void
    {
        if ($originId === $destinationId) {
            throw new DomainException('unavailable');
        }
        $this->transaction->run(function () use ($originId, $appointmentId, $actorId, $destinationId): void {
            $first = $this->lockSlot(min($originId, $destinationId));
            $second = $this->lockSlot(max($originId, $destinationId));
            [$origin, $destination] = $originId < $destinationId ? [$first, $second] : [$second, $first];
            if (!$origin || (int) $origin['verified'] !== 1) {
                throw new DomainException('missing');
            }
            if (!$destination || $origin['doctor_id'] !== $destination['doctor_id'] || $origin['starts_at'] <= gmdate('Y-m-d H:i:s')) {
                throw new DomainException('unavailable');
            }
            if ((int) $origin['owner_id'] !== $actorId) {
                if (!$origin['clinic_id'] || $origin['clinic_id'] !== $destination['clinic_id']) {
                    throw new DomainException('missing');
                }
                $access = $this->transaction->read($this->db->prepare(
                    "SELECT can_book FROM {$this->prefix}secretary_access
                     WHERE clinic_id = %d AND user_id = %d AND can_book = 1 FOR UPDATE",
                    $origin['clinic_id'], $actorId
                ));
                if (!$access) {
                    throw new DomainException('missing');
                }
            }
            $table = $this->prefix . 'appointments';
            $item = $this->transaction->read($this->db->prepare(
                "SELECT id FROM $table WHERE id = %d AND slot_id = %d AND status = 'confirmed' AND user_id IS NOT NULL FOR UPDATE",
                $appointmentId, $originId
            ));
            if (!$item) {
                throw new DomainException('missing');
            }
            $this->requirePendingAttendance($appointmentId);
            $this->requireAvailability($destinationId, $destination);
            $this->saveProposal($appointmentId, $destinationId, $destination['starts_at']);
        });
    }

    public function declineMove(int $appointmentId, int $patient, int $destination, string $start): void
    {
        $table = $this->prefix . 'appointments';
        $result = $this->db->update($table, ['proposed_slot_id' => null, 'proposed_start' => null], [
            'id' => $appointmentId, 'user_id' => $patient, 'status' => 'confirmed',
            'proposed_slot_id' => $destination, 'proposed_start' => $start,
        ]);
        if ($result === false) {
            throw new RuntimeException('database_error');
        }
        if ($result !== 1) {
            throw new DomainException('unavailable');
        }
    }

    private function saveProposal(int $id, int $slotId, string $start): void
    {
        if ($this->db->update($this->prefix . 'appointments', [
            'proposed_slot_id' => $slotId, 'proposed_start' => $start,
        ], ['id' => $id]) === false) {
            throw new RuntimeException('database_error');
        }
    }

    public function reschedule(int $appointmentId, int $userId, int $destinationId, ?string $expectedStart = null, bool $requireProposal = false): int
    {
        $table = $this->prefix . 'appointments';
        $query = $this->db->prepare(
            "SELECT slot_id, status, proposed_slot_id, proposed_start FROM $table WHERE id = %d AND user_id = %d",
            $appointmentId, $userId
        );
        $appointment = $this->transaction->read($query);
        if (!$appointment) {
            throw new DomainException('missing');
        }
        $originId = (int) $appointment['slot_id'];
        if ($originId === $destinationId) {
            throw new DomainException('unavailable');
        }

        return $this->transaction->run(function () use ($query, $appointmentId, $userId, $originId, $destinationId, $expectedStart, $requireProposal): int {
            // Reserve locks in a consistent order when two requests compete for the same pair.
            $first = $this->lockSlot(min($originId, $destinationId));
            $second = $this->lockSlot(max($originId, $destinationId));
            [$origin, $destination] = $originId < $destinationId ? [$first, $second] : [$second, $first];
            $current = $this->transaction->read($query . ' FOR UPDATE');
            if (!$origin || !$destination || !$current || $current['status'] !== 'confirmed'
                || $origin['starts_at'] <= gmdate('Y-m-d H:i:s') || $origin['doctor_id'] !== $destination['doctor_id']) {
                throw new DomainException('unavailable');
            }
            if (($expectedStart !== null && $destination['starts_at'] !== $expectedStart)
                || ($requireProposal && ((int) $current['proposed_slot_id'] !== $destinationId || $current['proposed_start'] !== $expectedStart))) {
                throw new DomainException('unavailable');
            }
            $this->requirePendingAttendance($appointmentId);
            $newId = $this->claim($destinationId, $userId, $destination, false);
            $this->setStatus($appointmentId, 'rescheduled');
            $this->event($appointmentId, $userId, 'rescheduled');
            return $newId;
        });
    }

    private function requirePendingAttendance(int $appointmentId): void
    {
        $event = $this->transaction->read($this->db->prepare(
            "SELECT status FROM {$this->prefix}appointment_events
             WHERE appointment_id = %d ORDER BY id DESC LIMIT 1", $appointmentId
        ));
        if (self::attendanceStatus($event['status'] ?? null) !== 'pending') {
            throw new DomainException('unavailable');
        }
    }

    private function claim(int $slotId, int $userId, array $slot, bool $allowExisting, ?int $actorId = null, string $event = 'confirmed'): int
    {
        $table = $this->prefix . 'appointments';
        $existing = $this->transaction->read($this->db->prepare(
            "SELECT id, status FROM $table WHERE slot_id = %d AND user_id = %d",
            $slotId, $userId
        ));
        if ($existing && $existing['status'] === 'confirmed') {
            if (!$allowExisting) {
                throw new DomainException('unavailable');
            }
            return (int) $existing['id'];
        }
        $this->requireAvailability($slotId, $slot);
        if ($existing) {
            $id = (int) $existing['id'];
            $this->setStatus($id, 'confirmed');
        } else {
            $id = $this->transaction->insert($table, [
                'slot_id' => $slotId,
                'user_id' => $userId,
                'status' => 'confirmed',
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }
        $this->event($id, $actorId ?? $userId, $event);
        if ($this->db->delete($this->prefix . 'waiting_list', ['slot_id' => $slotId, 'user_id' => $userId]) === false) {
            throw new RuntimeException('database_error');
        }
        return $id;
    }

    private function requireAvailability(int $slotId, array $slot): void
    {
        $table = $this->prefix . 'appointments';
        if ((int) $slot['closed'] === 1 || (int) $slot['verified'] !== 1 || $slot['starts_at'] <= gmdate('Y-m-d H:i:s')) {
            throw new DomainException('unavailable');
        }
        $count = $this->transaction->read($this->db->prepare(
            "SELECT COUNT(*) AS used FROM $table WHERE slot_id = %d AND status = 'confirmed'",
            $slotId
        ));
        if ((int) $count['used'] >= (int) $slot['capacity']) {
            throw new DomainException('unavailable');
        }
    }

    private function lockSlot(int $slotId): ?array
    {
        $slot = $this->transaction->read($this->db->prepare(
            "SELECT s.capacity, s.starts_at, s.ends_at, s.doctor_id, s.clinic_id, d.user_id AS owner_id, d.verified
             FROM {$this->prefix}slots s JOIN {$this->prefix}doctors d ON d.id = s.doctor_id WHERE s.id = %d FOR UPDATE",
            $slotId
        ));
        if ($slot) {
            $slot['closed'] = (bool) $this->transaction->read($this->db->prepare(
                "SELECT day FROM {$this->prefix}closures WHERE doctor_id = %d AND starts_at < %s AND ends_at > %s
                 LIMIT 1 FOR UPDATE", $slot['doctor_id'], $slot['ends_at'], $slot['starts_at']
            ));
        }
        return $slot;
    }

    private function setStatus(int $appointmentId, string $status): void
    {
        if ($this->db->update($this->prefix . 'appointments', ['status' => $status, 'proposed_slot_id' => null, 'proposed_start' => null], ['id' => $appointmentId]) !== 1) {
            throw new RuntimeException('database_error');
        }
    }

    private function event(int $appointmentId, int $actorId, string $status): void
    {
        $this->transaction->insert($this->prefix . 'appointment_events', [
            'appointment_id' => $appointmentId,
            'actor_id' => $actorId,
            'status' => $status,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }
}
