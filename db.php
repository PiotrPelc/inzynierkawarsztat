<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Warsaw');

$host = '127.0.0.1';
$dbname = 'warsztat';
$username = 'root';
$password = '';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Nie można połączyć się z bazą danych.');
}

function getBookableDays(PDO $pdo): array {
    $today = new DateTimeImmutable('today');
    return getOpenDays($pdo, $today->modify('+1 day'), $today->modify('+14 days'));
}

function getOpenDays(PDO $pdo, DateTimeImmutable $from, DateTimeImmutable $to): array {
    $workingWeekdays = array_fill_keys(array_map('intval', $pdo->query(
        'SELECT DISTINCT h.weekday FROM workstation_hours h
         JOIN workstations w ON w.id = h.workstation_id WHERE w.active = 1'
    )->fetchAll(PDO::FETCH_COLUMN)), true);
    $daysOffStmt = $pdo->prepare('SELECT day_date FROM days_off WHERE day_date BETWEEN ? AND ?');
    $daysOffStmt->execute([$from->format('Y-m-d'), $to->format('Y-m-d')]);
    $daysOff = array_fill_keys($daysOffStmt->fetchAll(PDO::FETCH_COLUMN), true);
    $days = [];
    for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
        $key = $day->format('Y-m-d');
        if (isset($workingWeekdays[(int)$day->format('N')]) && !isset($daysOff[$key])) {
            $days[] = $key;
        }
    }
    return $days;
}

function getScheduleDays(PDO $pdo, DateTimeImmutable $from, DateTimeImmutable $to, ?int $workstationId = null): array {
    $days = array_fill_keys(getOpenDays($pdo, $from, $to), true);
    $sql = 'SELECT DISTINCT DATE(starts_at) FROM appointments WHERE starts_at >= ? AND starts_at < ?';
    $params = [$from->format('Y-m-d') . ' 00:00:00', $to->modify('+1 day')->format('Y-m-d') . ' 00:00:00'];
    if ($workstationId !== null) {
        $sql .= ' AND workstation_id = ?';
        $params[] = $workstationId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $date) {
        $days[(string)$date] = true;
    }
    ksort($days);
    return array_keys($days);
}

function resolveServiceDuration(PDO $pdo, int $serviceId, ?int $carTypeId, ?int $wheelSizeId): array {
    $stmt = $pdo->prepare(
        'SELECT duration_minutes, depends_on_car_type, depends_on_wheel_size
         FROM services WHERE id = ? AND active = 1'
    );
    $stmt->execute([$serviceId]);
    $service = $stmt->fetch();
    if (!$service) {
        return ['status' => 404, 'error' => 'Nie znaleziono usługi.'];
    }
    $needCar = (int)$service['depends_on_car_type'] === 1;
    $needWheel = (int)$service['depends_on_wheel_size'] === 1;
    if (!$needCar && !$needWheel) {
        return ['duration' => (int)$service['duration_minutes'], 'car_type_id' => null, 'wheel_size_id' => null];
    }
    if ($needCar && !$carTypeId) {
        return ['status' => 400, 'error' => 'Wybierz rodzaj auta.'];
    }
    if ($needWheel && !$wheelSizeId) {
        return ['status' => 400, 'error' => 'Wybierz rozmiar kół.'];
    }
    $carTypeId = $needCar ? $carTypeId : null;
    $wheelSizeId = $needWheel ? $wheelSizeId : null;
    $stmt = $pdo->prepare(
        'SELECT v.duration_minutes
         FROM service_variants v
         LEFT JOIN car_types c ON c.id = v.car_type_id
         LEFT JOIN wheel_sizes w ON w.id = v.wheel_size_id
         WHERE v.service_id = ? AND v.car_type_id <=> ? AND v.wheel_size_id <=> ? AND (v.car_type_id IS NULL OR c.active = 1) AND (v.wheel_size_id IS NULL OR w.active = 1)'
    );
    $stmt->execute([$serviceId, $carTypeId, $wheelSizeId]);
    $duration = $stmt->fetchColumn();
    if ($duration === false) {
        return ['status' => 422, 'error' => 'Ta usługa nie jest dostępna dla wybranego auta lub rozmiaru kół.'];
    }
    return ['duration' => (int)$duration, 'car_type_id' => $carTypeId, 'wheel_size_id' => $wheelSizeId];
}
