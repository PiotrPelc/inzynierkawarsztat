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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Dozwolona jest tylko metoda POST.']);
}
if (!csrfHeaderValid()) {
    respond(403, ['error' => 'Nieprawidłowy token. Odśwież stronę i spróbuj ponownie.']);
}
$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    respond(400, ['error' => 'Nieprawidłowe dane.']);
}
$serviceId = filter_var($data['service_id'] ?? null, FILTER_VALIDATE_INT);
$workstationId = filter_var($data['workstation_id'] ?? null, FILTER_VALIDATE_INT);
$carTypeId = filter_var($data['car_type_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
$wheelSizeId = filter_var($data['wheel_size_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
$date = $data['date'] ?? null;
$time = $data['time'] ?? null;
$customer = currentCustomer($pdo);
if ($customer) {
    $first = $customer['first_name']; 
    $last = $customer['last_name']; 
    $email = $customer['email'];
} else {
    $first = is_string($data['first_name'] ?? null) ? trim($data['first_name']) : '';
    $last = is_string($data['last_name'] ?? null) ? trim($data['last_name']) : '';
    $email = is_string($data['customer_email'] ?? null) ? trim($data['customer_email']) : '';
}
$name = $first . ' ' . $last;
if (!$serviceId || $serviceId < 1 || !$workstationId || $workstationId < 1 || !is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !is_string($time) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time) || (int)substr($time, 3, 2) % 10 !== 0 || $first === '' || $last === '' || mb_strlen($first) > 70 || mb_strlen($last) > 70 || $email === '' || mb_strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(400, ['error' => 'Sprawdź poprawność wprowadzonych danych.']);
}
$parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date); 
$dateErrors = DateTimeImmutable::getLastErrors();
if (!$parsedDate || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count'])) || $parsedDate->format('Y-m-d') !== $date) {
    respond(400, ['error' => 'Nieprawidłowa data.']);
}
if (!in_array($date, getBookableDays($pdo), true)) {
    respond(422, ['error' => 'Ten dzień jest niedostępny do rezerwacji.']);
}
$start = new DateTimeImmutable("$date $time");
if ($start <= new DateTimeImmutable()) {
    respond(422, ['error' => 'Termin musi być w przyszłości.']);
}
try {
    $pdo->beginTransaction();
    $wsStmt = $pdo->prepare('SELECT id, name FROM workstations WHERE id = ? AND active = 1 FOR UPDATE');
    $wsStmt->execute([$workstationId]);
    $workstation = $wsStmt->fetch();
    if (!$workstation) { 
        $pdo->rollBack(); 
        respond(422, ['error' => 'Stanowisko jest niedostępne.']); 
    }
    $resolved = resolveServiceDuration($pdo, $serviceId, $carTypeId, $wheelSizeId);
    if (isset($resolved['error'])) { 
        $pdo->rollBack(); 
        respond($resolved['status'] === 404 ? 422 : $resolved['status'], ['error' => $resolved['error']]); 
    }
    $duration = $resolved['duration']; 
    $end = $start->modify("+$duration minutes"); 
    $weekday = (int)$start->format('N');
    $chosenWorkstationId = null;
    $hoursStmt = $pdo->prepare('SELECT start_time, end_time FROM workstation_hours WHERE workstation_id = ? AND weekday = ? AND start_time <= ? AND end_time >= ? ORDER BY start_time');
    $busyStmt = $pdo->prepare("SELECT id FROM appointments WHERE workstation_id = ? AND status IN ('pending', 'confirmed') AND starts_at < ? AND ends_at > ? LIMIT 1");
    $hoursStmt->execute([$workstationId, $weekday, $start->format('H:i:s'), $end->format('H:i:s')]);
    if ($hoursStmt->fetch()) {
        $busyStmt->execute([$workstationId, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]);
        if (!$busyStmt->fetch()) {
            $chosenWorkstationId = $workstationId;
        }
    }
    if ($chosenWorkstationId === null) { 
        $pdo->rollBack(); 
        respond(409, ['error' => 'Ten termin nie jest już dostępny. Wybierz inną godzinę.']); 
    }
    $insert = $pdo->prepare("INSERT INTO appointments (service_id, workstation_id, customer_id, customer_name, customer_email, car_type_id, wheel_size_id, starts_at, ends_at, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'confirmed')");
    $insert->execute([$serviceId, $chosenWorkstationId, $customer ? (int)$customer['id'] : null, $name, $email, $resolved['car_type_id'], $resolved['wheel_size_id'], $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')]);
    $id = (int)$pdo->lastInsertId(); $pdo->commit();
    respond(201, ['success' => true, 'appointment_id' => $id, 'workstation' => $workstation['name'], 'start' => $start->format('Y-m-d H:i'), 'end' => $end->format('Y-m-d H:i')]);
} catch (Throwable $e) { 
    if ($pdo->inTransaction()) {
        $pdo->rollBack(); 
        error_log((string)$e); 
        respond(500, ['error' => 'Wystąpił błąd serwera.']); 
    }
}
