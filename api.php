<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/session.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Niedozwolona metoda.']);
}
if (isset($_GET['days'])) {
    respond(200, getBookableDays($pdo));
}
$date = $_GET['date'] ?? '';
$serviceId = filter_var($_GET['service_id'] ?? null, FILTER_VALIDATE_INT);
$rescheduleId = filter_var($_GET['reschedule_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || (!$rescheduleId && (!$serviceId || $serviceId < 1))) {
    respond(400, ['error' => 'Nieprawidłowe parametry.']);
}
$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
$errors = DateTimeImmutable::getLastErrors();
if (!$parsed || ($errors && ($errors['warning_count'] || $errors['error_count'])) || $parsed->format('Y-m-d') !== $date) {
    respond(400, ['error' => 'Nieprawidłowa data.']);
}
if (!in_array($date, getBookableDays($pdo), true)) {
    respond(422, ['error' => 'Ten dzień jest niedostępny do rezerwacji.']);
}
$excludeId = null;
if ($rescheduleId) {
    $customerId = (int)($_SESSION['customer_id'] ?? 0);
    if ($customerId < 1) {
        respond(401, ['error' => 'Zaloguj się, aby zmienić termin wizyty.']);
    }
    $own = $pdo->prepare("SELECT id, starts_at, ends_at FROM appointments WHERE id = ? AND customer_id = ? AND status IN ('pending', 'confirmed') AND starts_at > ?");
    $own->execute([$rescheduleId, $customerId, (new DateTimeImmutable())->format('Y-m-d H:i:s')]);
    $ownAppointment = $own->fetch();
    if (!$ownAppointment) {
        respond(404, ['error' => 'Nie znaleziono wizyty do zmiany.']);
    }
    $excludeId = (int)$ownAppointment['id'];
    $duration = intdiv((new DateTimeImmutable($ownAppointment['ends_at']))->getTimestamp() - (new DateTimeImmutable($ownAppointment['starts_at']))->getTimestamp(), 60);
} else {
    $carTypeId = filter_var($_GET['car_type_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
    $wheelSizeId = filter_var($_GET['wheel_size_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
    $resolved = resolveServiceDuration($pdo, $serviceId, $carTypeId, $wheelSizeId);
    if (isset($resolved['error'])) {
        respond($resolved['status'], ['error' => $resolved['error']]);
    }
    $duration = $resolved['duration'];
}
$minDuration = (int)$pdo->query(
    'SELECT MIN(d) FROM (
         SELECT s.duration_minutes AS d FROM services s
         WHERE s.active = 1 AND s.depends_on_car_type = 0 AND s.depends_on_wheel_size = 0
         UNION ALL SELECT v.duration_minutes FROM service_variants v
         JOIN services s ON s.id = v.service_id
         WHERE s.active = 1 AND (s.depends_on_car_type = 1 OR s.depends_on_wheel_size = 1)) t'
)->fetchColumn();
if ($minDuration <= 0) {
    respond(500, ['error' => 'Nie skonfigurowano czasu usług.']);
}
$stepMinutes = max(20, $minDuration);
$weekday = (int)$parsed->format('N');
$hoursStmt = $pdo->prepare(
    'SELECT h.workstation_id, w.name, h.start_time, h.end_time
     FROM workstation_hours h JOIN workstations w ON w.id = h.workstation_id
     WHERE h.weekday = ? AND w.active = 1 ORDER BY w.id, h.start_time'
);
$hoursStmt->execute([$weekday]);
$hours = $hoursStmt->fetchAll();
$nextDay = $parsed->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
$appointmentsStmt = $pdo->prepare(
    "SELECT id, workstation_id, starts_at, ends_at FROM appointments
     WHERE status IN ('pending', 'confirmed') AND starts_at < ? AND ends_at > ?"
);
$appointmentsStmt->execute([$nextDay, $date . ' 00:00:00']);
$appointments = $appointmentsStmt->fetchAll();
if ($excludeId !== null) {
    $appointments = array_values(array_filter($appointments, fn($a) => (int)$a['id'] !== $excludeId));
}
$now = new DateTimeImmutable();
$stations = [];
foreach ($hours as $hour) {
    $workstationId = (int)$hour['workstation_id'];
    $stations[$workstationId] ??= ['workstation_id' => $workstationId, 'name' => $hour['name'], 'starts' => []];
    $open = new DateTimeImmutable($date . ' ' . $hour['start_time']);
    $close = new DateTimeImmutable($date . ' ' . $hour['end_time']);
    $busyRanges = [];
    foreach ($appointments as $appointment) {
        if ((int)$appointment['workstation_id'] !== $workstationId) {
            continue;
        }
        $existingStart = new DateTimeImmutable($appointment['starts_at']);
        $existingEnd = new DateTimeImmutable($appointment['ends_at']);
        if ($existingEnd <= $open || $existingStart >= $close) {
            continue;
        }
        $busyRanges[] = [$existingStart, $existingEnd];
    }
    usort($busyRanges, fn($x, $y) => $x[0] <=> $y[0]);
    $gaps = [];
    $cursor = $open;
    foreach ($busyRanges as [$busyStart, $busyEnd]) {
        if ($busyStart > $cursor) {
            $gaps[] = [$cursor, $busyStart];
        }
        if ($busyEnd > $cursor) {
            $cursor = $busyEnd;
        }
    }
    if ($cursor < $close) {
        $gaps[] = [$cursor, $close];
    }
    foreach ($gaps as [$gapStart, $gapEnd]) {
        for ($start = $gapStart; $start->modify("+$duration minutes") <= $gapEnd; $start = $start->modify("+$stepMinutes minutes")) {
            $minuteOfDay = ((int)$start->format('H')) * 60 + (int)$start->format('i');
            if ($minuteOfDay % 10 !== 0 || $start <= $now) {
                continue;
            }
            $stations[$workstationId]['starts'][$start->format('H:i')] = true;
        }
    }
}
$result = [];
foreach ($stations as $station) {
    $times = array_keys($station['starts']);
    sort($times, SORT_STRING);
    $slots = [];
    foreach ($times as $time) {
        $start = new DateTimeImmutable($date . ' ' . $time);
        $slots[] = ['start' => $time, 'end' => $start->modify("+$duration minutes")->format('H:i'), 'duration' => $duration, 'step' => $stepMinutes];
    }
    $result[] = ['workstation_id' => $station['workstation_id'], 'name' => $station['name'], 'slots' => $slots];
}
respond(200, $result);
