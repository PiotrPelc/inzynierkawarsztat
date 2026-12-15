<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAdmin();

const DAY_NAMES = [1 => 'Poniedziałek', 2 => 'Wtorek', 3 => 'Środa', 4 => 'Czwartek', 5 => 'Piątek', 6 => 'Sobota', 7 => 'Niedziela'];
const DEFAULT_FROM = '08:00';
const DEFAULT_TO = '16:00';

function normalizeTime(string $time): ?string {
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::00)?$/', $time, $m)) {
        return null;
    }
    return ((int)$m[2] % 10 === 0) ? $m[1] . ':' . $m[2] : null;
}

function parseSchedule(mixed $posted, array $lockedDays): array {
    $posted = is_array($posted) ? $posted : [];
    $errors = [];
    $schedule = [];
    foreach (DAY_NAMES as $day => $label) {
        if (in_array($day, $lockedDays, true)) {
            continue;
        }
        $row = $posted[$day] ?? null;
        if (!is_array($row) || empty($row['on'])) {
            continue;
        }
        $from = normalizeTime(is_string($row['from'] ?? null) ? trim($row['from']) : '');
        $to = normalizeTime(is_string($row['to'] ?? null) ? trim($row['to']) : '');
        if ($from === null || $to === null) {
            $errors[] = $label . ': podaj godziny pracy z dokładnością do 10 minut (np. 08:00).';
        } elseif ($from >= $to) {
            $errors[] = $label . ': godzina zakończenia musi być późniejsza niż rozpoczęcia.';
        } else {
            $schedule[$day] = [$from, $to];
        }
    }
    return [$errors, $schedule];
}

function loadHours(PDO $pdo): array {
    $hours = [];
    $rows = $pdo->query('SELECT workstation_id, weekday, start_time, end_time FROM workstation_hours ORDER BY workstation_id, weekday, start_time')->fetchAll();
    foreach ($rows as $r) {
        $hours[(int)$r['workstation_id']][(int)$r['weekday']][] = [substr($r['start_time'], 0, 5), substr($r['end_time'], 0, 5)];
    }
    return $hours;
}

function lockedDays(array $stationHours): array {
    return array_keys(array_filter($stationHours, fn($ranges) => count($ranges) > 1));
}

function nameTaken(PDO $pdo, string $name, int $excludeId): bool {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM workstations WHERE name = ? AND id <> ?');
    $stmt->execute([$name, $excludeId]);
    return (int)$stmt->fetchColumn() > 0;
}

function saveSchedule(PDO $pdo, int $workstationId, array $schedule, array $lockedDays): void {
    $del = $pdo->prepare('DELETE FROM workstation_hours WHERE workstation_id = ? AND weekday = ?');
    $ins = $pdo->prepare('INSERT INTO workstation_hours (workstation_id, weekday, start_time, end_time) VALUES (?, ?, ?, ?)');
    foreach (DAY_NAMES as $day => $label) {
        if (in_array($day, $lockedDays, true)) {
            continue;
        }
        $del->execute([$workstationId, $day]);
        if (isset($schedule[$day])) {
            $ins->execute([$workstationId, $day, $schedule[$day][0] . ':00', $schedule[$day][1] . ':00']);
        }
    }
}

function stationWarnings(PDO $pdo, int $workstationId, bool $active): array {
    $stmt = $pdo->prepare("SELECT starts_at, ends_at FROM appointments WHERE workstation_id = ? AND status IN ('pending', 'confirmed') AND starts_at > ? ORDER BY starts_at");
    $stmt->execute([$workstationId, (new DateTimeImmutable())->format('Y-m-d H:i:s')]);
    $upcoming = $stmt->fetchAll();
    if (!$upcoming) {
        return [];
    }
    if (!$active) {
        return ['Stanowisko jest wyłączone, a ma ' . count($upcoming) . ' nadchodzących rezerwacji. Pozostają w harmonogramie, ale nowych rezerwacji klienci już nie zrobią.'];
    }
    $hours = loadHours($pdo)[$workstationId] ?? [];
    $outside = [];
    foreach ($upcoming as $row) {
        $start = new DateTimeImmutable($row['starts_at']);
        $end = new DateTimeImmutable($row['ends_at']);
        $fits = false;
        if ($start->format('Y-m-d') === $end->format('Y-m-d')) {
            foreach ($hours[(int)$start->format('N')] ?? [] as [$from, $to]) {
                if ($from <= $start->format('H:i') && $to >= $end->format('H:i')) {
                    $fits = true;
                    break;
                }
            }
        }
        if (!$fits) {
            $outside[] = $start->format('d.m H:i');
        }
    }
    if (!$outside) {
        return [];
    }
    return ['Uwaga: ' . count($outside) . ' nadchodzących rezerwacji wypada poza nowymi godzinami pracy (' . implode(', ', array_slice($outside, 0, 8)) . (count($outside) > 8 ? ', …' : '') . '). Trzeba je obsłużyć ręcznie.'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $action = postString('action');
    $name = postString('name');
    $nameError = ($name === '' || mb_strlen($name) > 100) ? 'Podaj nazwę stanowiska (do 100 znaków).' : null;
    if ($action === 'create') {
        [$errors, $schedule] = parseSchedule($_POST['days'] ?? [], []);
        if ($nameError) {
            array_unshift($errors, $nameError);
        } elseif (nameTaken($pdo, $name, 0)) {
            array_unshift($errors, 'Stanowisko o takiej nazwie już istnieje.');
        }
        if ($errors) {
            foreach ($errors as $error) {
                flash('error', $error);
            }
            flash('error', 'Nic nie zostało zapisane.');
        } else {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO workstations (name, active) VALUES (?, 1)')->execute([$name]);
            $newId = (int)$pdo->lastInsertId();
            saveSchedule($pdo, $newId, $schedule, []);
            $pdo->commit();
            flash('ok', 'Dodano stanowisko „' . $name . '”.');
        }
    } elseif ($action === 'update') {
        $id = postInt('id');
        $exists = $id !== null && (int)$pdo->query('SELECT COUNT(*) FROM workstations WHERE id = ' . (int)$id)->fetchColumn() > 0;
        if (!$exists) {
            flash('error', 'Nie znaleziono stanowiska.');
        } else {
            $locked = lockedDays(loadHours($pdo)[$id] ?? []);
            [$errors, $schedule] = parseSchedule($_POST['days'] ?? [], $locked);
            if ($nameError) {
                array_unshift($errors, $nameError);
            } elseif (nameTaken($pdo, $name, $id)) {
                array_unshift($errors, 'Stanowisko o takiej nazwie już istnieje.');
            }
            if ($errors) {
                foreach ($errors as $error) {
                    flash('error', $error);
                }
                flash('error', 'Nic nie zostało zapisane.');
            } else {
                $active = isset($_POST['active']) ? 1 : 0;
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE workstations SET name = ?, active = ? WHERE id = ?')->execute([$name, $active, $id]);
                saveSchedule($pdo, $id, $schedule, $locked);
                $pdo->commit();
                flash('ok', 'Zapisano stanowisko „' . $name . '”.');
                foreach (stationWarnings($pdo, $id, (bool)$active) as $warning) {
                    flash('warn', $warning);
                }
            }
        }
    }
    redirect('workstations.php');
}
$stations = $pdo->query('SELECT id, name, active FROM workstations ORDER BY id')->fetchAll();
$hoursByStation = loadHours($pdo);

function renderStationForm(?array $station, array $hours): void {
    $isNew = $station === null;
    $key = $isNew ? 'new' : (string)(int)$station['id'];
    ?>
    <section class="panel">
        <h2><?= $isNew ? 'Dodaj stanowisko' : e($station['name']) . ($station['active'] ? '' : ' (wyłączone)') ?></h2>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="<?= $isNew ? 'create' : 'update' ?>">
            <?php if (!$isNew): ?><input type="hidden" name="id" value="<?= (int)$station['id'] ?>"><?php endif; ?>
            <label for="name-<?= e($key) ?>">Nazwa</label>
            <input id="name-<?= e($key) ?>" name="name" type="text" maxlength="100" value="<?= $isNew ? '' : e($station['name']) ?>" required>
            <?php if (!$isNew): ?>
                <label class="check"><input type="checkbox" name="active" value="1"<?= $station['active'] ? ' checked' : '' ?>> Stanowisko aktywne (przyjmuje rezerwacje)</label>
            <?php endif; ?>
            <div class="table-wrap">
                <table class="schedule">
                    <thead><tr><th>Dzień</th><th>Pracuje</th><th>Od</th><th>Do</th></tr></thead>
                    <tbody>
                    <?php foreach (DAY_NAMES as $day => $label): ?>
                        <?php $ranges = $hours[$day] ?? []; ?>
                        <?php if (count($ranges) > 1): ?>
                            <tr>
                                <td><?= e($label) ?></td>
                                <td colspan="3" class="muted">Kilka przedziałów: <?= e(implode(', ', array_map(fn($r) => $r[0] . '–' . $r[1], $ranges))) ?> (zmiana tylko w bazie danych)</td>
                            </tr>
                        <?php else: ?>
                            <?php
                            $on = $isNew ? $day <= 5 : count($ranges) === 1;
                            $from = $ranges[0][0] ?? DEFAULT_FROM;
                            $to = $ranges[0][1] ?? DEFAULT_TO;
                            ?>
                            <tr>
                                <td><?= e($label) ?></td>
                                <td><input type="checkbox" name="days[<?= $day ?>][on]" value="1"<?= $on ? ' checked' : '' ?> aria-label="Pracuje: <?= e($label) ?>"></td>
                                <td><input type="time" step="600" name="days[<?= $day ?>][from]" value="<?= e($from) ?>" aria-label="Od, <?= e($label) ?>"></td>
                                <td><input type="time" step="600" name="days[<?= $day ?>][to]" value="<?= e($to) ?>" aria-label="Do, <?= e($label) ?>"></td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <button type="submit" class="primary"><?= $isNew ? 'Dodaj stanowisko' : 'Zapisz' ?></button>
        </form>
    </section>
    <?php
}

adminHeader('Stanowiska', 'workstations');
echo '<p class="muted">Dla każdego stanowiska zaznacz dni pracy i ustaw godziny (z dokładnością do 10 minut). Wyłączone stanowisko nie przyjmuje nowych rezerwacji. Dzień tygodnia, w który nie pracuje żadne aktywne stanowisko, nie jest pokazywany klientom.</p>';
foreach ($stations as $station) renderStationForm($station, $hoursByStation[(int)$station['id']] ?? []);
renderStationForm(null, []);
adminFooter();
