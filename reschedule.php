<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
require __DIR__ . '/site.php';

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$customer = currentCustomer($pdo);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!$customer) {
        respond(401, ['error' => 'Zaloguj się, aby zmienić termin wizyty.']);
    }
    if (!csrfHeaderValid()) {
        respond(403, ['error' => 'Nieprawidłowy token. Odśwież stronę i spróbuj ponownie.']);
    }
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        respond(400, ['error' => 'Nieprawidłowe dane.']);
    }
    $appointmentId = filter_var($data['appointment_id'] ?? null, FILTER_VALIDATE_INT);
    $workstationId = filter_var($data['workstation_id'] ?? null, FILTER_VALIDATE_INT);
    $date = $data['date'] ?? null;
    $time = $data['time'] ?? null;
    if (!$appointmentId || $appointmentId < 1 || !$workstationId || $workstationId < 1
        || !is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
        || !is_string($time) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time) || (int)substr($time, 3, 2) % 10 !== 0) {
        respond(400, ['error' => 'Nieprawidłowe dane.']);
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
        $apStmt = $pdo->prepare("SELECT id, starts_at, ends_at FROM appointments WHERE id = ? AND customer_id = ? AND status IN ('pending', 'confirmed') AND starts_at > ? FOR UPDATE");
        $apStmt->execute([$appointmentId, $customer['id'], (new DateTimeImmutable())->format('Y-m-d H:i:s')]);
        $appointment = $apStmt->fetch();
        if (!$appointment) {
            $pdo->rollBack();
            respond(404, ['error' => 'Tej wizyty nie można już zmienić.']);
        }
        $duration = intdiv((new DateTimeImmutable($appointment['ends_at']))->getTimestamp() - (new DateTimeImmutable($appointment['starts_at']))->getTimestamp(), 60);
        $end = $start->modify("+$duration minutes");
        $weekday = (int)$start->format('N');
        $wsStmt = $pdo->prepare('SELECT id, name FROM workstations WHERE id = ? AND active = 1 FOR UPDATE');
        $wsStmt->execute([$workstationId]);
        $workstation = $wsStmt->fetch();
        if (!$workstation) {
            $pdo->rollBack();
            respond(422, ['error' => 'Stanowisko jest niedostępne.']);
        }
        $hoursStmt = $pdo->prepare('SELECT 1 FROM workstation_hours WHERE workstation_id = ? AND weekday = ? AND start_time <= ? AND end_time >= ? LIMIT 1');
        $hoursStmt->execute([$workstationId, $weekday, $start->format('H:i:s'), $end->format('H:i:s')]);
        $free = (bool)$hoursStmt->fetch();
        if ($free) {
            $busyStmt = $pdo->prepare("SELECT id FROM appointments WHERE workstation_id = ? AND id <> ? AND status IN ('pending', 'confirmed') AND starts_at < ? AND ends_at > ? LIMIT 1");
            $busyStmt->execute([$workstationId, $appointmentId, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]);
            $free = !$busyStmt->fetch();
        }
        if (!$free) {
            $pdo->rollBack();
            respond(409, ['error' => 'Ten termin nie jest już dostępny. Wybierz inną godzinę.']);
        }
        $pdo->prepare('UPDATE appointments SET workstation_id = ?, starts_at = ?, ends_at = ? WHERE id = ?')
            ->execute([$workstationId, $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $appointmentId]);
        $pdo->commit();
        flash('ok', 'Termin wizyty został zmieniony na ' . $start->format('d.m.Y') . ', ' . $start->format('H:i') . '–' . $end->format('H:i') . ' (' . $workstation['name'] . ').');
        respond(200, ['success' => true]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log((string)$e);
        respond(500, ['error' => 'Wystąpił błąd serwera.']);
    }
}

$customer = requireCustomer($pdo, 'account.php');
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$stmt = $pdo->prepare(
    "SELECT a.id, a.starts_at, a.ends_at, s.name AS service_name, w.name AS workstation_name, c.name AS car_name, wh.size_inch
     FROM appointments a
     JOIN services s ON s.id = a.service_id
     JOIN workstations w ON w.id = a.workstation_id
     LEFT JOIN car_types c ON c.id = a.car_type_id
     LEFT JOIN wheel_sizes wh ON wh.id = a.wheel_size_id
     WHERE a.id = ? AND a.customer_id = ? AND a.status IN ('pending', 'confirmed') AND a.starts_at > ?"
);
$stmt->execute([$id ?: 0, $customer['id'], (new DateTimeImmutable())->format('Y-m-d H:i:s')]);
$visit = $stmt->fetch();
if (!$visit) {
    flash('error', 'Nie znaleziono wizyty, której termin można zmienić.');
    redirect('account.php');
}
$start = new DateTimeImmutable($visit['starts_at']);
$end = new DateTimeImmutable($visit['ends_at']);
$car = [];
if ($visit['car_name'] !== null) {
    $car[] = $visit['car_name'];
}
if ($visit['size_inch'] !== null) {
    $car[] = $visit['size_inch'] . '″';
}
siteHeader($pdo, 'Zmiana terminu', 'account', ['reschedule.js?v=1']);
?>
<h1>Zmiana terminu wizyty</h1>
<section class="panel">
    <h2>Obecny termin</h2>
    <p><strong><?= e(weekdayName($start)) ?>, <?= e($start->format('d.m.Y')) ?>, <?= e($start->format('H:i')) ?>–<?= e($end->format('H:i')) ?></strong></p>
    <p><?= e($visit['service_name']) ?> · <?= e($visit['workstation_name']) ?><?= $car ? ' · ' . e(implode(', ', $car)) : '' ?></p>
</section>
<section class="panel" id="reschedule" data-id="<?= (int)$visit['id'] ?>" data-csrf="<?= e(csrfToken()) ?>">
    <p class="label" id="daysLabel">Nowy dzień</p>
    <div id="days" class="slots days" role="group" aria-labelledby="daysLabel"></div>
    <p id="daysMessage" role="status" aria-live="polite"></p>
    <p class="label">Nowa godzina</p>
    <p id="message" role="status" aria-live="polite">Wybierz dzień wizyty.</p>
    <div id="slots"></div>
    <p id="selectedTime">Nie wybrano terminu.</p>
    <div class="btn-row">
        <button id="submitButton" type="button" class="btn btn-primary">Zmień termin</button>
        <a class="btn" href="account.php">Wróć do wizyt</a>
    </div>
    <p id="resultMessage" role="status" aria-live="polite"></p>
</section>
<?php siteFooter();
