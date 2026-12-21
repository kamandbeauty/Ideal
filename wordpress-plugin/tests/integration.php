<?php
declare(strict_types=1);

use MedBooking\Appointments\Bookings;
use MedBooking\Database\Schema;
use MedBooking\Scheduling\Slots;

if (PHP_SAPI !== 'cli' || !getenv('MEDBOOKING_TEST_WP')) {
    exit(2);
}
require rtrim(getenv('MEDBOOKING_TEST_WP'), '/') . '/wp-load.php';
if (wp_get_environment_type() !== 'local') {
    throw new RuntimeException('Run against a disposable local WordPress site.');
}

function verify(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
}

global $wpdb;
$prefix = $wpdb->prefix . 'med_';
$booking = new Bookings($wpdb);
if (($argv[1] ?? '') === 'book') {
    try {
        echo $booking->book((int) $argv[2], (int) $argv[3]), "\n";
    } catch (DomainException) {
        echo "unavailable\n";
    }
    exit;
}
verify(get_option('medbooking_schema') === Schema::VERSION, 'Plugin activated with the active WordPress table prefix');
$token = bin2hex(random_bytes(6));
$newUser = static fn (string $suffix): int => (int) wp_insert_user([
    'user_login' => $token . $suffix,
    'user_pass' => wp_generate_password(24),
    'role' => 'subscriber',
]);
$doctorUser = $newUser('doctor');
$first = $newUser('patient1');
$second = $newUser('patient2');
verify(min($doctorUser, $first, $second) > 0, 'WordPress creates isolated fixture users');
$wpdb->insert($prefix . 'doctors', ['user_id' => $doctorUser, 'display_name' => 'پزشک آزمایشی', 'verified' => 1]);
$doctor = (int) $wpdb->insert_id;
$wpdb->insert($prefix . 'slots', [
    'doctor_id' => $doctor,
    'starts_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
    'ends_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS + 1800),
    'capacity' => 1,
]);
$slot = (int) $wpdb->insert_id;
verify($slot > 0, 'InnoDB stores future capacity');
$api = rest_get_server();
$route = '/medbooking/v1/appointments';
verify($api->dispatch(new WP_REST_Request('GET', $route))->get_status() === 401, 'Guest cannot read appointments');
$children = [];
foreach ([$first, $second] as $user) {
    $cmd = array_merge(
        [getenv('MEDBOOKING_TEST_PHP') ?: PHP_BINARY],
        [__FILE__, 'book', (string) $slot, (string) $user]
    );
    $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not launch competing booking.');
    }
    $children[] = [$user, $process, $pipes[1]];
}
$winner = $id = 0;
foreach ($children as [$user, $process, $stdout]) {
    $result = trim(stream_get_contents($stdout));
    fclose($stdout);
    $code = proc_close($process);
    if ($code !== 0 || ($result !== 'unavailable' && !ctype_digit($result))) {
        throw new RuntimeException('A booking process failed.');
    }
    if ($result !== 'unavailable') {
        verify($winner === 0, 'Concurrent request produced one winner');
        $winner = $user;
        $id = (int) $result;
    }
}
verify($id > 0, 'One request acquires the available capacity');
$loser = $winner === $first ? $second : $first;
verify($booking->book($slot, $winner) === $id, 'Repeated booking resolves to the same appointment');
wp_set_current_user($loser);
verify($api->dispatch(new WP_REST_Request('GET', $route))->get_data() === [], 'Another patient sees only their own appointments');
$cancel = new WP_REST_Request('POST', $route . '/' . $id . '/cancel');
verify($api->dispatch($cancel)->get_status() === 404, 'Another patient cannot cancel the appointment');
wp_set_current_user($winner);
verify($api->dispatch($cancel)->get_status() === 200, 'Owner can cancel a future appointment');
verify($booking->book($slot, $loser) !== $id, 'Cancellation releases capacity to another patient');
$eventCount = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}appointment_events WHERE appointment_id = %d",
    $id
));
verify((int) $eventCount === 2, 'Booking and cancellation each record one event');

foreach (['مطب اول', 'مطب دوم'] as $name) {
    $wpdb->insert($prefix . 'clinics', ['doctor_id' => $doctor, 'name' => $name, 'address' => 'اصفهان']);
    $clinics[] = (int) $wpdb->insert_id;
}
$schedule = new Slots($wpdb);
$next = (new DateTimeImmutable('+2 days', new DateTimeZone('Asia/Tehran')))->setTime(12, 0)->getTimestamp();
$newSlot = $schedule->create($clinics[0], gmdate('Y-m-d H:i:s', $next), gmdate('Y-m-d H:i:s', $next + 1800), 1);
try {
    $schedule->create($clinics[1], gmdate('Y-m-d H:i:s', $next + 900), gmdate('Y-m-d H:i:s', $next + 2700), 1);
    throw new RuntimeException('An overlapping clinic slot was accepted.');
} catch (DomainException $error) {
    verify($error->getMessage() === 'overlap', 'A doctor cannot have overlapping slots in two clinics');
}
$adjacent = $schedule->create($clinics[1], gmdate('Y-m-d H:i:s', $next + 1800), gmdate('Y-m-d H:i:s', $next + 2700), 1);
verify($adjacent > 0, 'Adjacent slots at different clinics are accepted');

$publicSlots = $api->dispatch(new WP_REST_Request('GET', '/medbooking/v1/doctors'))->get_data();
$locations = array_column($publicSlots, 'clinic_name', 'slot_id');
verify(($locations[$newSlot] ?? null) === 'مطب اول', 'Open slot shows the correct clinic');
$booking->book($newSlot, $winner);
$items = $api->dispatch(new WP_REST_Request('GET', $route))->get_data();
verify($items[0]['clinic_address'] === 'اصفهان', 'Booking keeps the clinic address');
verify($items[1]['clinic_name'] === null, 'Existing bookings without a clinic still work');

$origin = (int) $items[0]['id'];
$move = new WP_REST_Request('POST', $route . '/' . $origin . '/reschedule');
$move->set_body_params(['slot_id' => $adjacent]);
wp_set_current_user($loser);
verify($api->dispatch($move)->get_status() === 404, 'Another patient cannot reschedule the appointment');
$booking->book($adjacent, $loser);
wp_set_current_user($winner);
verify($api->dispatch($move)->get_status() === 409, 'Rescheduling to a full slot is rejected');
$items = $api->dispatch(new WP_REST_Request('GET', $route))->get_data();
verify($items[0]['status'] === 'confirmed', 'A failed reschedule preserves the original booking');
$booking->cancel($booking->book($adjacent, $loser), $loser);
$response = $api->dispatch($move);
verify($response->get_status() === 200 && (int) $response->get_data()['id'] !== $origin, 'Owner can reschedule to a slot with the same doctor');
$items = $api->dispatch(new WP_REST_Request('GET', $route))->get_data();
verify(in_array('rescheduled', array_column($items, 'status'), true), 'Original appointment keeps its rescheduled status');
verify($booking->book($newSlot, $loser) !== $origin, 'Successful rescheduling releases the original capacity');
verify($api->dispatch($move)->get_status() === 409, 'Repeated reschedule does not create another booking');

$tehran = new DateTimeZone('Asia/Tehran');
$agenda = new WP_REST_Request('GET', '/medbooking/v1/doctor/agenda');
$agenda->set_query_params(['date' => (new DateTimeImmutable('@' . $next))->setTimezone($tehran)->format('Y-m-d')]);
verify($api->dispatch($agenda)->get_status() === 403, 'Patient cannot read a doctor agenda');
wp_set_current_user($doctorUser);
$agendaResponse = $api->dispatch($agenda);
$rows = array_column($agendaResponse->get_data(), null, 'id');
verify($agendaResponse->get_status() === 200 && count($rows) === 2, 'Doctor sees both of their slots for the Tehran day');
verify((int) $rows[$adjacent]['booked'] === 1 && $rows[$adjacent]['clinic_name'] === 'مطب دوم', 'Agenda shows confirmed count and clinic');
verify(!isset($rows[$adjacent]['user_id']), 'Agenda omits patient account IDs');
$wpdb->insert($prefix . 'doctors', ['user_id' => $first, 'display_name' => 'پزشک مستقل', 'verified' => 1]);
wp_set_current_user($first);
verify($api->dispatch($agenda)->get_data() === [], 'Separate doctor cannot read another doctor schedule');
$agenda->set_query_params(['date' => '2026-02-31']);
verify($api->dispatch($agenda)->get_status() === 400, 'Agenda rejects an invalid calendar date');
$wpUser = get_current_user_id();
$wpdb->update($prefix . 'doctors', ['verified' => 0], ['user_id' => $wpUser]);
verify($api->dispatch($agenda)->get_status() === 403, 'Revoked verification removes agenda access');

$agenda->set_query_params(['date' => (new DateTimeImmutable('@' . $next))->setTimezone($tehran)->format('Y-m-d')]);
$wpdb->insert($prefix . 'secretary_access', ['clinic_id' => $clinics[1], 'user_id' => $second]);
wp_set_current_user($second);
$delegated = $api->dispatch($agenda);
verify($delegated->get_status() === 200 && count($delegated->get_data()) === 1
    && (int) $delegated->get_data()[0]['id'] === $adjacent, 'Secretary sees only their assigned clinic');
$create = new WP_REST_Request('POST', '/medbooking/v1/doctor/slots');
$future = (new DateTimeImmutable('+3 days', $tehran))->format('Y-m-d');
$fields = ['clinic_id' => $clinics[0], 'start' => $future . 'T12:00', 'end' => $future . 'T12:30', 'capacity' => 3];
$create->set_body_params($fields);
verify($api->dispatch($create)->get_status() === 403, 'Secretary cannot create capacity');
$wpdb->delete($prefix . 'secretary_access', ['clinic_id' => $clinics[1], 'user_id' => $second]);
verify($api->dispatch($agenda)->get_status() === 403, 'Agenda assignment revocation takes effect immediately');

wp_set_current_user($doctorUser);
$mine = $api->dispatch(new WP_REST_Request('GET', '/medbooking/v1/doctor/clinics'));
verify(count($mine->get_data()) === 2, 'Doctor may list their two clinics');
verify($api->dispatch($create)->get_status() === 201, 'Doctor can create capacity at their own clinic');
verify($api->dispatch($create)->get_status() === 409, 'Duplicate or overlapping physician capacity is rejected');
$otherUser = $newUser('foreign');
$wpdb->insert($prefix . 'doctors', ['user_id' => $otherUser, 'display_name' => 'پزشک غیرمرتبط', 'verified' => 1]);
$otherDoctor = (int) $wpdb->insert_id;
$wpdb->insert($prefix . 'clinics', ['doctor_id' => $otherDoctor, 'name' => 'مطب غیرمرتبط', 'address' => 'تهران']);
$foreignClinic = (int) $wpdb->insert_id;
$create->set_body_params(['clinic_id' => $foreignClinic] + $fields);
verify($api->dispatch($create)->get_status() === 404, 'Doctor cannot create capacity for another doctor clinic');

$slotId = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT id FROM {$prefix}slots WHERE clinic_id = %d AND starts_at > %s ORDER BY id DESC LIMIT 1",
    $clinics[0], gmdate('Y-m-d H:i:s')
));
verify($slotId > 0, 'Manual booking fixture has a future slot');
$manual = new WP_REST_Request('POST', "/medbooking/v1/doctor/slots/$slotId/book");
$manual->set_body_params(['patient_id' => $winner, 'channel' => 'phone']);
$wpdb->insert($prefix . 'secretary_access', ['clinic_id' => $clinics[0], 'user_id' => $second]);
wp_set_current_user($second);
verify($api->dispatch($manual)->get_status() === 404, 'View-only secretary cannot register a booking');
$wpdb->update($prefix . 'secretary_access', ['can_book' => 1, 'can_attend' => 1], ['clinic_id' => $clinics[0], 'user_id' => $second]);
$foreignManual = new WP_REST_Request('POST', "/medbooking/v1/doctor/slots/$adjacent/book");
$foreignManual->set_body_params(['patient_id' => $winner, 'channel' => 'walk_in']);
verify($api->dispatch($foreignManual)->get_status() === 404, 'Booking permission does not extend to another clinic');
$made = $api->dispatch($manual);
verify($made->get_status() === 200, 'Authorized secretary can register a telephone booking');
$madeId = (int) $made->get_data()['id'];
$history = $wpdb->get_row($wpdb->prepare(
    "SELECT actor_id, status FROM {$prefix}appointment_events WHERE appointment_id = %d", $madeId
), ARRAY_A);
verify($history['status'] === 'booked_phone' && (int) $history['actor_id'] === $second, 'Booking history records secretary and phone channel');
$manual->set_body_params(['patient_id' => $otherUser, 'channel' => 'walk_in']);
verify($api->dispatch($manual)->get_status() === 200, 'Authorized secretary can register an in-person booking');
$resize = new WP_REST_Request('POST', "/medbooking/v1/doctor/slots/$slotId/capacity");
$resize->set_body_params(['capacity' => 0]);
verify($api->dispatch($resize)->get_status() === 403, 'Secretary cannot close a doctor slot');
wp_set_current_user($doctorUser);
$resize->set_body_params(['capacity' => 1]);
verify($api->dispatch($resize)->get_status() === 409, 'Nonzero capacity cannot be lower than confirmed bookings');
$resize->set_body_params(['capacity' => 0]);
verify($api->dispatch($resize)->get_status() === 200, 'Doctor can close the slot');
wp_set_current_user($winner);
$confirmed = $api->dispatch(new WP_REST_Request('GET', $route))->get_data();
verify((int) $confirmed[0]['id'] === $madeId && $confirmed[0]['status'] === 'confirmed', 'Closing preserves patient bookings');
try {
    $booking->book($slotId, $doctorUser);
    throw new RuntimeException('Closed slot allowed a public booking.');
} catch (DomainException $error) {
    verify($error->getMessage() === 'unavailable', 'Closed slot rejects new public bookings');
}
wp_set_current_user($doctorUser);
$resize->set_body_params(['capacity' => 3]);
verify($api->dispatch($resize)->get_status() === 200, 'Doctor can reopen the slot');

$today = (new DateTimeImmutable('now', $tehran))->setTime(12, 0)->setTimezone(new DateTimeZone('UTC'));
$wpdb->insert($prefix . 'slots', [
    'doctor_id' => $doctor, 'clinic_id' => $clinics[0], 'starts_at' => $today->format('Y-m-d H:i:s'),
    'ends_at' => $today->modify('+30 minutes')->format('Y-m-d H:i:s'), 'capacity' => 2,
]);
$todaySlot = (int) $wpdb->insert_id;
$wpdb->insert($prefix . 'appointments', [
    'slot_id' => $todaySlot, 'user_id' => $winner, 'status' => 'confirmed', 'created_at' => gmdate('Y-m-d H:i:s'),
]);
$visit = (int) $wpdb->insert_id;
$attendanceRoute = "/medbooking/v1/doctor/slots/$todaySlot/attendance";
$readVisit = new WP_REST_Request('GET', $attendanceRoute);
$writeVisit = new WP_REST_Request('POST', $attendanceRoute);
wp_set_current_user($otherUser);
verify($api->dispatch($readVisit)->get_status() === 404, 'Other doctor cannot read visitors');
wp_set_current_user($second);
verify($api->dispatch($readVisit)->get_data()[0]['attendance'] === 'pending', 'Assigned secretary can read attendance');
$writeVisit->set_body_params(['appointment_id' => $visit, 'status' => 'completed']);
verify($api->dispatch($writeVisit)->get_status() === 409, 'Skipping attendance states is rejected');
foreach (['checked_in', 'in_progress', 'completed'] as $status) {
    $writeVisit->set_body_params(['appointment_id' => $visit, 'status' => $status]);
    verify($api->dispatch($writeVisit)->get_status() === 200, "Secretary records $status");
}
verify($api->dispatch($writeVisit)->get_status() === 200, 'Repeating attendance confirmation is safe');
verify($api->dispatch($readVisit)->get_data()[0]['attendance'] === 'completed', 'Attendance list shows final state');
$wpdb->delete($prefix . 'secretary_access', ['clinic_id' => $clinics[0], 'user_id' => $second]);
verify($api->dispatch($readVisit)->get_status() === 403, 'Revoked secretary cannot read visitors');

$moveTime = new WP_REST_Request('POST', "/medbooking/v1/doctor/slots/$slotId/time");
$moveTime->set_body_params(['start' => $future . 'T13:00', 'end' => $future . 'T13:30']);
wp_set_current_user($doctorUser);
verify($api->dispatch($moveTime)->get_status() === 409, 'A booked slot keeps its original time');
$empty = $schedule->create($clinics[0], $today->modify('+5 days')->format('Y-m-d H:i:s'),
    $today->modify('+5 days +30 minutes')->format('Y-m-d H:i:s'), 1);
$moveEmpty = new WP_REST_Request('POST', "/medbooking/v1/doctor/slots/$empty/time");
$moveEmpty->set_body_params(['start' => $future . 'T12:15', 'end' => $future . 'T12:45']);
verify($api->dispatch($moveEmpty)->get_status() === 409, 'Overlapping edit is rejected');
$moveEmpty->set_body_params(['start' => $future . 'T13:00', 'end' => $future . 'T13:30']);
verify($api->dispatch($moveEmpty)->get_status() === 200, 'Doctor can edit an unused slot time');

$delegate = new WP_REST_Request('POST', "/medbooking/v1/doctor/clinics/{$clinics[0]}/secretaries");
$delegate->set_body_params(['user_id' => $second, 'access' => 'booking']);
verify($api->dispatch($delegate)->get_status() === 200, 'Doctor can assign a secretary to their own clinic');
$delegationList = new WP_REST_Request('GET', "/medbooking/v1/doctor/clinics/{$clinics[0]}/secretaries");
$pending = $api->dispatch($delegationList)->get_data();
verify(count($pending) === 1 && $pending[0]['state'] === 'pending', 'Doctor sees the pending invitation');
$inbox = new WP_REST_Request('GET', '/medbooking/v1/secretary/invites');
wp_set_current_user($second);
verify($api->dispatch($agenda)->get_status() === 403, 'Invitation does not grant access before consent');
$id = $api->dispatch($inbox)->get_data()[0]['invite_id'];
$reply = new WP_REST_Request('POST', "/medbooking/v1/secretary/invites/$id");
$reply->set_body_params(['decision' => 'accept']);
wp_set_current_user($first);
verify($api->dispatch($inbox)->get_data() === [], 'Another account cannot see the invitation');
verify($api->dispatch($reply)->get_status() === 404, 'Another account cannot accept the invitation');
wp_set_current_user($second);
verify($api->dispatch($reply)->get_status() === 200, 'Recipient accepts the invitation');
verify($api->dispatch($reply)->get_status() === 404, 'Invitation cannot be reused');
verify($api->dispatch($agenda)->get_status() === 200, 'Acceptance activates clinic access');
wp_set_current_user($doctorUser);
verify(count($api->dispatch($delegationList)->get_data()) === 1, 'Doctor can list clinic permissions');
$foreignDelegation = new WP_REST_Request('POST', "/medbooking/v1/doctor/clinics/$foreignClinic/secretaries");
$foreignDelegation->set_body_params(['user_id' => $second, 'access' => 'booking']);
verify($api->dispatch($foreignDelegation)->get_status() === 404, 'Doctor cannot manage another clinic delegation');
wp_set_current_user($second);
verify($api->dispatch($delegate)->get_status() === 403, 'Secretary cannot delegate access');
wp_set_current_user($doctorUser);
$delegate->set_body_params(['user_id' => $second, 'access' => 'revoke']);
verify($api->dispatch($delegate)->get_status() === 200, 'Doctor can revoke their own clinic delegation');
verify($api->dispatch($delegationList)->get_data() === [], 'Revoked delegation disappears from the clinic list');

$delegate->set_body_params(['user_id' => $second, 'access' => 'view']);
verify($api->dispatch($delegate)->get_status() === 200, 'Doctor may send a new invitation');
wp_set_current_user($second);
$invite = $api->dispatch($inbox)->get_data()[0]['invite_id'];
$decline = new WP_REST_Request('POST', "/medbooking/v1/secretary/invites/$invite");
$decline->set_body_params(['decision' => 'decline']);
verify($api->dispatch($decline)->get_status() === 200, 'Recipient can decline');
verify($api->dispatch($agenda)->get_status() === 403, 'Declining leaves access disabled');
wp_set_current_user($doctorUser);

verify($api->dispatch($delegate)->get_status() === 200, 'Doctor may send an invitation after a decline');
wp_set_current_user($second);
$expiring = $api->dispatch($inbox)->get_data()[0]['invite_id'];
$wpdb->update($prefix . 'secretary_invites', ['expires_at' => gmdate('Y-m-d H:i:s', time() - 60)], ['invite_id' => $expiring]);
$expiredRequest = new WP_REST_Request('POST', "/medbooking/v1/secretary/invites/$expiring");
$expiredRequest->set_body_params(['decision' => 'accept']);
verify($api->dispatch($inbox)->get_data() === [], 'Expired invite is absent from the recipient inbox');
verify($api->dispatch($expiredRequest)->get_status() === 404, 'Expired invite cannot grant access');
wp_set_current_user($doctorUser);
$delegate->set_body_params(['user_id' => $second, 'access' => 'cancel_invite']);
verify($api->dispatch($delegate)->get_status() === 200, 'Doctor can remove the pending invitation');

$series = new WP_REST_Request('POST', '/medbooking/v1/doctor/slots');
$base = (new DateTimeImmutable('+16 days', $tehran))->setTime(10, 0);
$seriesFields = [
    'clinic_id' => $clinics[0], 'capacity' => 2, 'weeks' => 3,
    'start' => $base->format('Y-m-d\TH:i'), 'end' => $base->modify('+20 minutes')->format('Y-m-d\TH:i'),
];
$utc = new DateTimeZone('UTC');
$conflict = $base->modify('+1 week')->setTimezone($utc);
$schedule->create($clinics[1], $conflict->format('Y-m-d H:i:s'), $conflict->modify('+20 minutes')->format('Y-m-d H:i:s'), 1);
$series->set_body_params($seriesFields);
verify($api->dispatch($series)->get_status() === 409, 'Conflict in a future week rejects the entire series');
$before = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$prefix}slots WHERE clinic_id = %d AND starts_at = %s",
    $clinics[0], $base->setTimezone($utc)->format('Y-m-d H:i:s')
));
verify((int) $before === 0, 'Conflict rolls back earlier occurrences');
$series->set_body_params($seriesFields + ['excluded_dates' => [$base->modify('+1 week')->format('Y-m-d')]]);
$seriesResponse = $api->dispatch($series);
verify($seriesResponse->get_status() === 201 && $seriesResponse->get_data()['count'] === 2, 'Holiday exclusion skips the selected week');
$bookedOccurrences = $wpdb->get_results($wpdb->prepare(
    "SELECT starts_at FROM {$prefix}slots WHERE clinic_id = %d AND starts_at BETWEEN %s AND %s ORDER BY starts_at",
    $clinics[0], $base->setTimezone($utc)->format('Y-m-d H:i:s'), $base->modify('+2 weeks')->setTimezone($utc)->format('Y-m-d H:i:s')
), ARRAY_A);
verify(array_column($bookedOccurrences, 'starts_at') === [
    $base->setTimezone($utc)->format('Y-m-d H:i:s'), $base->modify('+2 weeks')->setTimezone($utc)->format('Y-m-d H:i:s'),
], 'Weekly series preserves Tehran local start time and excludes the holiday');

$guestBooking = new WP_REST_Request('POST', "/medbooking/v1/doctor/slots/$empty/guests");
$guestFields = ['name' => 'مراجعه‌کننده آزمایشی', 'key' => wp_generate_uuid4(), 'channel' => 'walk_in'];
$guestBooking->set_body_params($guestFields);
wp_set_current_user($otherUser);
verify($api->dispatch($guestBooking)->get_status() === 404, 'Other doctor cannot book a guest for this clinic');
wp_set_current_user($doctorUser);
$guestResult = $api->dispatch($guestBooking);
verify($guestResult->get_status() === 200, 'Doctor can register a guest without a WordPress account');
$guestId = (int) $guestResult->get_data()['id'];
verify((int) $api->dispatch($guestBooking)->get_data()['id'] === $guestId, 'Retry reuses the guest booking');
$guestBooking->set_body_params(['key' => wp_generate_uuid4()] + $guestFields);
verify($api->dispatch($guestBooking)->get_status() === 409, 'Guest and account bookings share capacity');
$guestList = new WP_REST_Request('GET', "/medbooking/v1/doctor/slots/$empty/attendance");
$guest = $api->dispatch($guestList)->get_data()[0];
verify($guest['guest'] && $guest['name'] === $guestFields['name'] && !isset($guest['guest_key']), 'Private staff list shows name without the retry key');
$cancelGuest = new WP_REST_Request('POST', "/medbooking/v1/doctor/slots/$empty/guests/$guestId/cancel");
verify($api->dispatch($cancelGuest)->get_status() === 200, 'Authorized doctor can cancel a guest booking');
verify($booking->book($empty, $first) !== $guestId, 'Guest cancellation makes capacity available to a signed-in patient');

$proposalTarget = (int) $seriesResponse->get_data()['id'];
$sourceBooking = $booking->book($empty, $first);
$propose = new WP_REST_Request('POST', "/medbooking/v1/doctor/slots/$empty/proposal");
$propose->set_body_params(['appointment_id' => $sourceBooking, 'slot_id' => $proposalTarget]);
wp_set_current_user($otherUser);
verify($api->dispatch($propose)->get_status() === 404, 'Another doctor cannot propose a change');
wp_set_current_user($doctorUser);
verify($api->dispatch($propose)->get_status() === 200, 'Doctor can propose another time');
wp_set_current_user($first);
$patientList = $api->dispatch(new WP_REST_Request('GET', $route))->get_data();
$offer = array_column($patientList, null, 'id')[$sourceBooking];
verify($offer['status'] === 'confirmed' && (int) $offer['proposed_slot_id'] === $proposalTarget, 'Patient sees the offer and retains the confirmed booking');
$reply = new WP_REST_Request('POST', "/medbooking/v1/appointments/$sourceBooking/proposal");
$offerFields = ['slot_id' => $proposalTarget, 'start' => $offer['proposed_start']];
$reply->set_body_params($offerFields + ['decision' => 'decline']);
wp_set_current_user($otherUser);
verify($api->dispatch($reply)->get_status() === 409, 'Another patient cannot reply to the offer');
wp_set_current_user($first);
verify($api->dispatch($reply)->get_status() === 200, 'Patient can decline without rescheduling');
verify($booking->book($empty, $first) === $sourceBooking, 'Decline leaves the original reservation in place');
wp_set_current_user($doctorUser);
verify($api->dispatch($propose)->get_status() === 200, 'Doctor can create a new proposal');
wp_set_current_user($first);
$reply->set_body_params(['start' => '2099-01-01 12:00:00'] + $offerFields + ['decision' => 'accept']);
verify($api->dispatch($reply)->get_status() === 409, 'Consent for a different time cannot move the booking');
$reply->set_body_params($offerFields + ['decision' => 'accept']);
$moved = $api->dispatch($reply);
verify($moved->get_status() === 200 && (int) $moved->get_data()['id'] !== $sourceBooking, 'Patient acceptance atomically moves the booking');
verify($booking->book($empty, $second) !== $sourceBooking, 'Acceptance releases the original slot');

wp_set_current_user($doctorUser);
$closure = new WP_REST_Request('POST', '/medbooking/v1/doctor/closures');
$closedDay = $base->format('Y-m-d');
$closure->set_body_params(['date' => $closedDay, 'closed' => true]);
verify($api->dispatch($closure)->get_status() === 200, 'Doctor stores a persistent closure');
$listClosures = new WP_REST_Request('GET', '/medbooking/v1/doctor/closures');
verify(in_array($closedDay, $api->dispatch($listClosures)->get_data(), true), 'Closure is listed for its owner');
wp_set_current_user($otherUser);
verify($api->dispatch($listClosures)->get_data() === [], 'Other doctor cannot read this closure');
$available = $api->dispatch(new WP_REST_Request('GET', '/medbooking/v1/doctors'));
verify(!in_array($proposalTarget, array_map('intval', array_column($available->get_data(), 'slot_id')), true),
    'Closed day is removed from public availability');
try {
    $booking->book($proposalTarget, $second);
    throw new RuntimeException('Closed day accepted a new reservation.');
} catch (DomainException $error) {
    verify($error->getMessage() === 'unavailable', 'Closed day rejects new bookings');
}
verify($booking->book($proposalTarget, $first) === (int) $moved->get_data()['id'], 'Closure preserves existing booking');
wp_set_current_user($doctorUser);
$closure->set_body_params(['date' => $closedDay, 'closed' => false]);
verify($api->dispatch($closure)->get_status() === 200, 'Doctor can reopen the day');
verify($booking->book($proposalTarget, $second) > 0, 'Original slot capacity is restored by reopening');

$staleBooking = new WP_REST_Request('POST', $route);
$staleBooking->set_body_params(['slot_id' => (int) $adjacent, 'start' => '2099-01-01 12:00:00']);
wp_set_current_user($second);
verify($api->dispatch($staleBooking)->get_status() === 409, 'Stale public booking time is rejected');

$held = $booking->book($empty, $second);
$staleMove = new WP_REST_Request('POST', "/medbooking/v1/appointments/$held/reschedule");
$staleMove->set_body_params(['slot_id' => $proposalTarget, 'start' => '2099-01-01 12:00:00']);
verify($api->dispatch($staleMove)->get_status() === 409, 'Stale patient reschedule time is rejected');
verify($booking->book($empty, $second) === $held, 'Stale selection leaves existing appointment intact');

wp_set_current_user($doctorUser);
foreach (['book_only', 'attendance'] as $permission) {
    $delegate->set_body_params(['user_id' => $second, 'access' => $permission]);
    verify($api->dispatch($delegate)->get_status() === 200, "Doctor invites with $permission permission");
    wp_set_current_user($second);
    $invite = $api->dispatch($inbox)->get_data()[0];
    $accept = new WP_REST_Request('POST', '/medbooking/v1/secretary/invites/' . $invite['invite_id']);
    $accept->set_body_params(['decision' => 'accept']);
    verify($api->dispatch($accept)->get_status() === 200, "Secretary accepts $permission permission");
    $writeVisit->set_body_params(['appointment_id' => $visit, 'status' => 'completed']);
    if ($permission === 'book_only') {
        verify($api->dispatch($writeVisit)->get_status() === 404, 'Booking-only secretary cannot change attendance');
        verify($api->dispatch($readVisit)->get_data() === [], 'Booking-only secretary cannot read account-holder attendance');
    } else {
        verify($api->dispatch($writeVisit)->get_status() === 200, 'Attendance-only secretary can record attendance');
        verify($api->dispatch($manual)->get_status() === 404, 'Attendance-only secretary cannot book for patients');
    }
    wp_set_current_user($doctorUser);
}

$proposalDay = (new DateTimeImmutable('+40 days', $tehran))->setTime(12, 0)->setTimezone($utc);
$proposalOrigin = $schedule->create($clinics[0], $proposalDay->format('Y-m-d H:i:s'), $proposalDay->modify('+20 minutes')->format('Y-m-d H:i:s'), 1);
$sameClinic = $schedule->create($clinics[0], $proposalDay->modify('+1 hour')->format('Y-m-d H:i:s'), $proposalDay->modify('+80 minutes')->format('Y-m-d H:i:s'), 1);
$otherClinic = $schedule->create($clinics[1], $proposalDay->modify('+2 hours')->format('Y-m-d H:i:s'), $proposalDay->modify('+140 minutes')->format('Y-m-d H:i:s'), 1);
$original = $booking->book($proposalOrigin, $first);
$moveBySecretary = new WP_REST_Request('POST', "/medbooking/v1/doctor/slots/$proposalOrigin/proposal");
$moveBySecretary->set_body_params(['appointment_id' => $original, 'slot_id' => $sameClinic]);
wp_set_current_user($second);
verify($api->dispatch($moveBySecretary)->get_status() === 404, 'Attendance-only secretary cannot propose a move');
$wpdb->update($prefix . 'secretary_access', ['can_book' => 1, 'can_attend' => 0], ['clinic_id' => $clinics[0], 'user_id' => $second]);
$visitors = $api->dispatch(new WP_REST_Request('GET', "/medbooking/v1/doctor/slots/$proposalOrigin/attendance"))->get_data();
verify(count($visitors) === 1 && (int) $visitors[0]['id'] === $original && $visitors[0]['name'] === null,
    'Booking-only secretary can identify a pending reservation by code without the patient name');
$moveBySecretary->set_body_params(['appointment_id' => $original, 'slot_id' => $otherClinic]);
verify($api->dispatch($moveBySecretary)->get_status() === 404, 'Secretary cannot propose a move to a different clinic');
$moveBySecretary->set_body_params(['appointment_id' => $original, 'slot_id' => $sameClinic]);
verify($api->dispatch($moveBySecretary)->get_status() === 200, 'Booking secretary can propose a time in the assigned clinic');
wp_set_current_user($first);
$originalRow = array_column($api->dispatch(new WP_REST_Request('GET', $route))->get_data(), null, 'id')[$original];
verify($originalRow['status'] === 'confirmed' && (int) $originalRow['proposed_slot_id'] === $sameClinic,
    'Secretary proposal is shown to the patient while the original booking remains confirmed');

$weeklyRoute = '/medbooking/v1/doctor/weekly-rules';
$weekly = new WP_REST_Request('POST', $weeklyRoute);
$weeklyInput = ['clinic_id' => $clinics[0], 'weekday' => 1, 'start' => '06:20', 'end' => '06:40', 'capacity' => 2];
$weekly->set_body_params($weeklyInput);
wp_set_current_user($second);
verify($api->dispatch($weekly)->get_status() === 403, 'Secretary cannot create weekly rule');
wp_set_current_user($doctorUser);
$rule = $api->dispatch($weekly);
verify($rule->get_status() === 201 && $rule->get_data()['generated'] > 0, 'Weekly rule generates slots immediately');
$ruleID = $rule->get_data()['id'];
verify(count($api->dispatch(new WP_REST_Request('GET', $weeklyRoute))->get_data()) === 1, 'Doctor lists own rules');
$weekly->set_body_params(['clinic_id' => $clinics[1]] + $weeklyInput);
verify($api->dispatch($weekly)->get_status() === 409, 'Weekly rules reject overlaps between clinics');
$slotCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}slots WHERE doctor_id = " . (int) $doctor);
do_action('medbooking_generate_weekly_slots');
verify($slotCount === (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}slots WHERE doctor_id = " . (int) $doctor),
    'Repeated weekly generation does not duplicate slots');
$stopRule = new WP_REST_Request('POST', "$weeklyRoute/$ruleID/stop");
wp_set_current_user($otherUser);
verify($api->dispatch($stopRule)->get_status() === 404, 'Other doctor cannot stop rule');
wp_set_current_user($doctorUser);
verify($api->dispatch($stopRule)->get_status() === 200, 'Doctor can stop weekly generation');
verify($slotCount === (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}slots WHERE doctor_id = " . (int) $doctor),
    'Stopping preserves generated slots');

$queuePatients = [$newUser('queue1'), $newUser('queue2')];
$queueIds = [];
foreach ($queuePatients as $patient) {
    $wpdb->insert($prefix . 'appointments', [
        'slot_id' => $todaySlot, 'user_id' => $patient, 'status' => 'confirmed', 'created_at' => gmdate('Y-m-d H:i:s'),
    ]);
    $queueIds[] = (int) $wpdb->insert_id;
}
$queue = new WP_REST_Request('GET', "$route/{$queueIds[1]}/queue");
wp_set_current_user($queuePatients[0]);
verify($api->dispatch($queue)->get_status() === 404, 'Patient cannot read another appointment queue');
wp_set_current_user($queuePatients[1]);
verify($api->dispatch($queue)->get_data() === ['state' => 'pending'], 'Unchecked patient sees pending state');
foreach ($queueIds as $queueId) {
    $booking->recordAttendance($todaySlot, $queueId, $doctorUser, 'checked_in');
}
verify($api->dispatch($queue)->get_data() === ['state' => 'checked_in', 'ahead' => 1], 'Queue discloses only count ahead');
$booking->recordAttendance($todaySlot, $queueIds[0], $doctorUser, 'in_progress');
verify($api->dispatch($queue)->get_data()['ahead'] === 1, 'Visit in progress is still ahead');
$booking->recordAttendance($todaySlot, $queueIds[0], $doctorUser, 'completed');
verify($api->dispatch($queue)->get_data()['ahead'] === 0, 'Completed visitor is removed from queue');

wp_set_current_user($doctorUser);
$rangeStart = (new DateTimeImmutable('+55 days', $tehran))->format('Y-m-d');
$rangeEnd = (new DateTimeImmutable('+57 days', $tehran))->format('Y-m-d');
$closure->set_body_params(['date' => $rangeStart, 'until' => $rangeEnd, 'closed' => true]);
verify($api->dispatch($closure)->get_status() === 200, 'Doctor can close a date range');
$days = $api->dispatch($listClosures)->get_data();
verify(count(array_filter($days, static fn (string $d): bool => $d >= $rangeStart && $d <= $rangeEnd)) === 3,
    'Every date in the range is closed');
$closure->set_body_params(['date' => $rangeStart, 'until' => $rangeEnd, 'closed' => false]);
verify($api->dispatch($closure)->get_status() === 200, 'Doctor can reopen a date range');
$closure->set_body_params(['date' => $rangeEnd, 'until' => $rangeStart, 'closed' => true]);
verify($api->dispatch($closure)->get_status() === 400, 'Reversed closure range is rejected');

$waitingDay = (new DateTimeImmutable('+1 day', $tehran))->setTime(8, 41)->setTimezone($utc);
$waitingSlot = $schedule->create($clinics[0], $waitingDay->format('Y-m-d H:i:s'), $waitingDay->modify('+3 minutes')->format('Y-m-d H:i:s'), 1);
$waitingRoute = '/medbooking/v1/waiting';
$waiting = new WP_REST_Request('GET', $waitingRoute);
$join = new WP_REST_Request('POST', "$waitingRoute/join");
$join->set_body_params(['slot_id' => $waitingSlot]);
$leave = new WP_REST_Request('POST', "$waitingRoute/leave");
$leave->set_body_params(['slot_id' => $waitingSlot]);
wp_set_current_user($first);
verify($api->dispatch($join)->get_status() === 409, 'Waitlist rejects available slots');
$blocking = $booking->book($waitingSlot, $first);
verify($api->dispatch($join)->get_status() === 409, 'Existing patient cannot wait for the same reservation');
wp_set_current_user($second);
verify($api->dispatch($join)->get_status() === 200, 'Another patient can join a full slot');
verify($api->dispatch($join)->get_status() === 200, 'Duplicate waitlist request is safe');
$mine = array_column($api->dispatch($waiting)->get_data()['mine'], null, 'slot_id');
verify(count($mine) === 1 && $mine[$waitingSlot]['state'] === 'full', 'Waitlist shows one pending request');
wp_set_current_user($first);
verify($api->dispatch($waiting)->get_data()['mine'] === [], 'Another account cannot see the waitlist membership');
$api->dispatch($leave);
wp_set_current_user($second);
verify(count($api->dispatch($waiting)->get_data()['mine']) === 1, 'Another account cannot remove a request');
$booking->cancel($blocking, $first);
$mine = array_column($api->dispatch($waiting)->get_data()['mine'], null, 'slot_id');
verify($mine[$waitingSlot]['state'] === 'available', 'Cancellation reveals availability to the waiting patient');
$booking->book($waitingSlot, $second);
verify($api->dispatch($waiting)->get_data()['mine'] === [], 'Successful booking removes the waitlist request');
wp_set_current_user($first);
verify($api->dispatch($join)->get_status() === 200 && $api->dispatch($leave)->get_status() === 200,
    'Waitlist request may be withdrawn');
verify($api->dispatch($waiting)->get_data()['mine'] === [], 'Withdrawn request is hidden');
