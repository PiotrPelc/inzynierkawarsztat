<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$employee = requireEmployee($pdo);
$workstationId = $employee['workstation_id'] !== null ? (int)$employee['workstation_id'] : null;
$today = new DateTimeImmutable('today');
$todayKey = $today->format('Y-m-d');
$nowStr = (new DateTimeImmutable())->format('Y-m-d H:i:s');
$keys = getScheduleDays($pdo, $today->modify('-1 day'), $today->modify('+14 days'), $workstationId);
$days = array_map(fn(string $key) => new DateTimeImmutable($key), $keys);
$defaultDate = in_array($todayKey, $keys, true) ? $todayKey : null;
if ($defaultDate === null) {
    foreach ($keys as $k) {
        if ($k > $todayKey) {
            $defaultDate = $k;
            break;
        }
    }
}
$defaultDate ??= $keys[0] ?? null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $id = postInt('id');
    $result = postString('result');
    $backDate = postString('date');
    if (!in_array($backDate, $keys, true)) {
        $backDate = $defaultDate ?? '';
    }
    if ($workstationId === null) {
        flash('error', 'Nie masz przypisanego stanowiska.');
    } elseif ($id === null || !in_array($result, ['completed', 'cancelled'], true)) {
        flash('error', 'Nieprawidłowe dane.');
    } else {
        $upd = $pdo->prepare("UPDATE appointments SET status = ? WHERE id = ? AND workstation_id = ? AND status IN ('pending', 'confirmed') AND ends_at <= ?");
        $upd->execute([$result, $id, $workstationId, $nowStr]);
        if ($upd->rowCount() > 0) {
            flash('ok', $result === 'completed' ? 'Wizyta oznaczona jako odbyta.' : 'Wizyta oznaczona jako odwołana (klient nie przyjechał).');
        } else {
            flash('error', 'Tej wizyty nie można oznaczyć: nie należy do Twojego stanowiska, jeszcze się nie zakończyła albo ma już ustawiony status.');
        }
    }
    redirect('schedule.php' . ($backDate !== '' ? '?date=' . $backDate : ''));
}
if ($defaultDate === null) {
    employeeHeader('Harmonogram stanowiska', 'schedule', $employee);
    echo '<div class="alert alert-warn">W najbliższych dniach warsztat nie pracuje (sprawdź godziny stanowisk i dni wolne).</div>';
    employeeFooter();
    exit;
}
$date = $_GET['date'] ?? $defaultDate;
if (!is_string($date) || !in_array($date, $keys, true)) {
    $date = $defaultDate;
}
$to = (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
$rows = [];
if ($workstationId !== null) {
    $stmt = $pdo->prepare(
        'SELECT a.id, a.starts_at, a.ends_at, a.status, a.customer_name, a.customer_email, s.name AS service_name, c.name AS car_name, wh.size_inch
         FROM appointments a
         JOIN services s ON s.id = a.service_id
         LEFT JOIN car_types c ON c.id = a.car_type_id
         LEFT JOIN wheel_sizes wh ON wh.id = a.wheel_size_id
         WHERE a.workstation_id = ? AND a.starts_at >= ? AND a.starts_at < ?
         ORDER BY a.starts_at, a.id'
    );
    $stmt->execute([$workstationId, $date . ' 00:00:00', $to]);
    $rows = $stmt->fetchAll();
}
$statusLabels = ['pending' => 'Oczekująca', 'confirmed' => 'Potwierdzona', 'cancelled' => 'Odwołana', 'completed' => 'Odbyta'];
$isAwaiting = fn(array $r): bool => in_array($r['status'], ['pending', 'confirmed'], true) && $r['ends_at'] <= $nowStr;
$awaiting = count(array_filter($rows, $isAwaiting));
employeeHeader('Harmonogram stanowiska', 'schedule', $employee);
if ($workstationId === null): ?>
    <div class="alert alert-warn">Nie masz przypisanego stanowiska. Skontaktuj się z administratorem.</div>
<?php else: ?>
    <div class="slots" role="group" aria-label="Wybór dnia">
        <?php foreach ($days as $day): ?>
            <a class="day<?= $day->format('Y-m-d') === $date ? ' selected' : '' ?>" href="schedule.php?date=<?= e($day->format('Y-m-d')) ?>">
                <span class="dow"><?= $day->format('Y-m-d') === $todayKey ? 'Dziś' : ($day < $today ? 'Wczoraj' : e(weekdayName($day))) ?></span>
                <span><?= e($day->format('d.m')) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
    <?php if ($awaiting > 0): ?>
        <div class="alert alert-warn">Zakończone wizyty czekające na potwierdzenie przyjazdu klienta: <?= (int)$awaiting ?>. Oznacz je jako „Odbyta” albo „Odwołana” (klient nie przyjechał).</div>
    <?php endif; ?>
    <p class="muted"><?= e(weekdayName(new DateTimeImmutable($date))) ?>, <?= e((new DateTimeImmutable($date))->format('d.m.Y')) ?> — <?= e($employee['workstation_name']) ?> — liczba rezerwacji: <?= count($rows) ?></p>
    <section class="panel">
        <h2><?= e($employee['workstation_name']) ?></h2>
        <?php if (!$rows): ?>
            <p class="muted">Brak rezerwacji.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Godzina</th><th>Usługa</th><th>Auto</th><th>Koła</th><th>Klient</th><th>E-mail</th><th>Status</th><th>Przyjazd klienta</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr class="<?= $r['status'] === 'cancelled' ? 'cancelled' : '' ?>">
                            <td><?= e(substr($r['starts_at'], 11, 5)) ?>–<?= e(substr($r['ends_at'], 11, 5)) ?></td>
                            <td><?= e($r['service_name']) ?></td>
                            <td><?= $r['car_name'] !== null ? e($r['car_name']) : '—' ?></td>
                            <td><?= $r['size_inch'] !== null ? e($r['size_inch']) . '″' : '—' ?></td>
                            <td><?= e($r['customer_name']) ?></td>
                            <td><?= e($r['customer_email']) ?></td>
                            <td><?= e($statusLabels[$r['status']] ?? $r['status']) ?></td>
                            <td class="actions">
                                <?php if ($isAwaiting($r)): ?>
                                    <form method="post" data-confirm="Klient przyjechał — oznaczyć wizytę jako odbytą?">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="result" value="completed">
                                        <input type="hidden" name="date" value="<?= e($date) ?>">
                                        <button type="submit">Odbyta</button>
                                    </form>
                                    <form method="post" data-confirm="Klient nie przyjechał — oznaczyć wizytę jako odwołaną?">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="result" value="cancelled">
                                        <input type="hidden" name="date" value="<?= e($date) ?>">
                                        <button type="submit" class="danger">Odwołana</button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif;
employeeFooter();
