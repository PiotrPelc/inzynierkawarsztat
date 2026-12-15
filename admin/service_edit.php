<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAdmin();

$id = filter_var($_GET['id'] ?? ($_POST['id'] ?? null), FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    redirect('services.php');
}
$stmt = $pdo->prepare('SELECT * FROM services WHERE id = ?');
$stmt->execute([$id]);
$service = $stmt->fetch();
if (!$service) {
    flash('error', 'Nie znaleziono usługi.');
    redirect('services.php');
}
$needCar = (int)$service['depends_on_car_type'] === 1;
$needWheel = (int)$service['depends_on_wheel_size'] === 1;

function variantAxes(PDO $pdo, bool $needCar, bool $needWheel): array {
    $cars = $needCar
        ? array_map(fn($r) => ['id' => (int)$r['id'], 'label' => $r['name']], $pdo->query('SELECT id, name FROM car_types WHERE active = 1 ORDER BY id')->fetchAll())
        : [['id' => 0, 'label' => 'Czas (min)']];
    $wheels = $needWheel
        ? array_map(fn($r) => ['id' => (int)$r['id'], 'label' => $r['size_inch'] . '″'], $pdo->query('SELECT id, size_inch FROM wheel_sizes WHERE active = 1 ORDER BY size_inch')->fetchAll())
        : [['id' => 0, 'label' => 'Czas (min)']];
    return [$cars, $wheels];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $action = postString('action');
    if ($action === 'update') {
        $name = postString('name');
        $duration = parseDuration(postString('duration'));
        $car = isset($_POST['depends_on_car_type']) ? 1 : 0;
        $wheel = isset($_POST['depends_on_wheel_size']) ? 1 : 0;
        $active = isset($_POST['active']) ? 1 : 0;
        if ($name === '' || mb_strlen($name) > 100) {
            flash('error', 'Podaj nazwę usługi (do 100 znaków).');
        } elseif ($duration === null) {
            flash('error', DURATION_ERROR);
        } else {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE services SET name = ?, duration_minutes = ?, depends_on_car_type = ?, depends_on_wheel_size = ?, active = ? WHERE id = ?')
                ->execute([$name, $duration, $car, $wheel, $active, $id]);
            $changed = $car !== (int)$service['depends_on_car_type'] || $wheel !== (int)$service['depends_on_wheel_size'];
            if ($changed) {
                $pdo->prepare('DELETE FROM service_variants WHERE service_id = ?')->execute([$id]);
            }
            $pdo->commit();
            flash('ok', 'Zapisano usługę.');
            if ($changed && ($car || $wheel)) {
                flash('warn', 'Zmieniono zależności, więc dotychczasowe czasy zostały usunięte. Uzupełnij je poniżej.');
            }
        }
    } elseif ($action === 'save_variants' && ($needCar || $needWheel)) {
        [$cars, $wheels] = variantAxes($pdo, $needCar, $needWheel);
        $fillRaw = postString('fill');
        $fill = $fillRaw === '' ? null : parseDuration($fillRaw);
        $posted = is_array($_POST['d'] ?? null) ? $_POST['d'] : [];
        $toSave = [];
        $toDelete = [];
        $error = null;
        if ($fillRaw !== '' && $fill === null) {
            $error = DURATION_ERROR;
        }
        foreach ($cars as $c) {
            foreach ($wheels as $w) {
                $raw = $posted[$c['id']][$w['id']] ?? '';
                $raw = is_string($raw) ? trim($raw) : '';
                if ($raw === '' && $fill !== null) {
                    $raw = (string)$fill;
                }
                $carId = $c['id'] === 0 ? null : $c['id'];
                $wheelId = $w['id'] === 0 ? null : $w['id'];
                if ($raw === '') {
                    $toDelete[] = [$carId, $wheelId];
                    continue;
                }
                $value = parseDuration($raw);
                if ($value === null) {
                    $error = DURATION_ERROR;
                    break 2;
                }
                $toSave[] = [$carId, $wheelId, $value];
            }
        }
        if ($error !== null) {
            flash('error', $error . ' Nic nie zostało zapisane.');
        } else {
            $pdo->beginTransaction();
            $del = $pdo->prepare('DELETE FROM service_variants WHERE service_id = ? AND car_type_id <=> ? AND wheel_size_id <=> ?');
            foreach ($toDelete as [$carId, $wheelId]) {
                $del->execute([$id, $carId, $wheelId]);
            }
            $ins = $pdo->prepare('INSERT INTO service_variants (service_id, car_type_id, wheel_size_id, duration_minutes) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE duration_minutes = VALUES(duration_minutes)');
            foreach ($toSave as [$carId, $wheelId, $value]) {
                $ins->execute([$id, $carId, $wheelId, $value]);
            }
            $pdo->commit();
            flash('ok', 'Zapisano czasy usługi.');
        }
    }
    redirect('service_edit.php?id=' . $id);
}
$existing = [];
if ($needCar || $needWheel) {
    $vs = $pdo->prepare('SELECT car_type_id, wheel_size_id, duration_minutes FROM service_variants WHERE service_id = ?');
    $vs->execute([$id]);
    foreach ($vs->fetchAll() as $v) {
        $existing[(int)($v['car_type_id'] ?? 0)][(int)($v['wheel_size_id'] ?? 0)] = (int)$v['duration_minutes'];
    }
    [$cars, $wheels] = variantAxes($pdo, $needCar, $needWheel);
}
adminHeader('Edycja usługi', 'services');
?>
<p><a href="services.php">&larr; Wróć do listy usług</a></p>
<section class="panel">
    <h2>Dane usługi</h2>
    <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id" value="<?= (int)$id ?>">
        <label for="name">Nazwa</label>
        <input id="name" name="name" type="text" maxlength="100" value="<?= e($service['name']) ?>" required>
        <label for="duration">Czas trwania (min) — dla usługi zależnej to wartość domyślna</label>
        <input id="duration" name="duration" type="number" min="10" max="600" step="10" value="<?= (int)$service['duration_minutes'] ?>" required>
        <label class="check"><input type="checkbox" name="depends_on_car_type" value="1"<?= $needCar ? ' checked' : '' ?>> Czas zależy od rodzaju auta</label>
        <label class="check"><input type="checkbox" name="depends_on_wheel_size" value="1"<?= $needWheel ? ' checked' : '' ?>> Czas zależy od rozmiaru kół</label>
        <label class="check"><input type="checkbox" name="active" value="1"<?= $service['active'] ? ' checked' : '' ?>> Usługa aktywna (widoczna dla klientów)</label>
        <p class="muted">Zmiana zależności usuwa zapisane czasy poszczególnych kombinacji.</p>
        <button type="submit" class="primary">Zapisz</button>
    </form>
</section>
<?php if ($needCar || $needWheel): ?>
<section class="panel">
    <h2>Czasy dla kombinacji</h2>
    <p class="muted">Puste pole = usługa niedostępna dla tej kombinacji. Czas w minutach, wielokrotność 10.</p>
    <?php if (($needCar && !$cars) || ($needWheel && !$wheels)): ?>
        <div class="alert alert-warn">Najpierw dodaj aktywne rodzaje aut / rozmiary kół w zakładce <a href="variables.php">Auto i koła</a>.</div>
    <?php else: ?>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_variants">
            <input type="hidden" name="id" value="<?= (int)$id ?>">
            <div class="table-wrap">
                <table class="matrix">
                    <thead>
                        <tr>
                            <th><?= $needCar && $needWheel ? 'Auto \\ Koła' : '' ?></th>
                            <?php foreach ($wheels as $w): ?><th><?= e($w['label']) ?></th><?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($cars as $c): ?>
                        <tr>
                            <th><?= $needCar ? e($c['label']) : 'Czas (min)' ?></th>
                            <?php foreach ($wheels as $w): ?>
                                <td>
                                    <input type="number" min="10" max="600" step="10"
                                           name="d[<?= (int)$c['id'] ?>][<?= (int)$w['id'] ?>]"
                                           value="<?= isset($existing[$c['id']][$w['id']]) ? (int)$existing[$c['id']][$w['id']] : '' ?>"
                                           aria-label="<?= e(($needCar ? $c['label'] . ' ' : '') . ($needWheel ? $w['label'] : '')) ?>">
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <label for="fill">Wypełnij puste pola wartością (opcjonalnie, min)</label>
            <input id="fill" name="fill" type="number" min="10" max="600" step="10" placeholder="np. 60">
            <button type="submit" class="primary">Zapisz czasy</button>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php adminFooter();
