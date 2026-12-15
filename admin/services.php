<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $action = postString('action');
    if ($action === 'create') {
        $name = postString('name');
        $duration = parseDuration(postString('duration'));
        $car = isset($_POST['depends_on_car_type']) ? 1 : 0;
        $wheel = isset($_POST['depends_on_wheel_size']) ? 1 : 0;
        if ($name === '' || mb_strlen($name) > 100) {
            flash('error', 'Podaj nazwę usługi (do 100 znaków).');
        } elseif ($duration === null) {
            flash('error', DURATION_ERROR);
        } else {
            $pdo->prepare('INSERT INTO services (name, duration_minutes, depends_on_car_type, depends_on_wheel_size) VALUES (?, ?, ?, ?)')
                ->execute([$name, $duration, $car, $wheel]);
            $newId = (int)$pdo->lastInsertId();
            if ($car || $wheel) {
                flash('warn', 'Usługa dodana. Uzupełnij teraz czasy dla poszczególnych kombinacji.');
                redirect('service_edit.php?id=' . $newId);
            }
            flash('ok', 'Usługa została dodana.');
        }
    } elseif ($action === 'delete') {
        $id = postInt('id');
        if ($id === null) {
            flash('error', 'Nieprawidłowa usługa.');
        } else {
            $used = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE service_id = ?');
            $used->execute([$id]);
            if ((int)$used->fetchColumn() > 0) {
                $pdo->prepare('UPDATE services SET active = 0 WHERE id = ?')->execute([$id]);
                flash('warn', 'Usługa ma rezerwacje, więc nie można jej usunąć. Została dezaktywowana (klienci jej nie widzą).');
            } else {
                $pdo->beginTransaction();
                $pdo->prepare('DELETE FROM service_variants WHERE service_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM services WHERE id = ?')->execute([$id]);
                $pdo->commit();
                flash('ok', 'Usługa została usunięta.');
            }
        }
    }
    redirect('services.php');
}
$services = $pdo->query(
    'SELECT s.*,
            (SELECT COUNT(*) FROM service_variants v WHERE v.service_id = s.id) AS variants_count,
            (SELECT MIN(v.duration_minutes) FROM service_variants v WHERE v.service_id = s.id) AS min_variant
     FROM services s ORDER BY s.name'
)->fetchAll();
adminHeader('Usługi', 'services');
?>
<section class="panel">
    <h2>Lista usług</h2>
    <?php if (!$services): ?>
        <p class="muted">Brak usług.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Nazwa</th><th>Czas</th><th>Zależna od</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($services as $s): ?>
                    <?php
                    $dep = [];
                    if ($s['depends_on_car_type']) $dep[] = 'rodzaj auta';
                    if ($s['depends_on_wheel_size']) $dep[] = 'rozmiar kół';
                    $dependent = (bool)$dep;
                    ?>
                    <tr class="<?= $s['active'] ? '' : 'cancelled' ?>">
                        <td><?= e($s['name']) ?></td>
                        <td>
                            <?php if (!$dependent): ?>
                                <?= (int)$s['duration_minutes'] ?> min
                            <?php elseif ((int)$s['variants_count'] === 0): ?>
                                <span class="badge-warn">brak czasów — usługa niedostępna</span>
                            <?php else: ?>
                                od <?= (int)$s['min_variant'] ?> min (<?= (int)$s['variants_count'] ?> wariantów)
                            <?php endif; ?>
                        </td>
                        <td><?= $dependent ? e(implode(', ', $dep)) : '—' ?></td>
                        <td><?= $s['active'] ? 'aktywna' : 'nieaktywna' ?></td>
                        <td class="actions">
                            <a class="button" href="service_edit.php?id=<?= (int)$s['id'] ?>">Edytuj</a>
                            <form method="post" data-confirm="Usunąć usługę „<?= e($s['name']) ?>”? Jeśli ma rezerwacje, zostanie tylko dezaktywowana.">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                <button type="submit" class="danger">Usuń</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<section class="panel">
    <h2>Dodaj usługę</h2>
    <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create">
        <label for="name">Nazwa</label>
        <input id="name" name="name" type="text" maxlength="100" required>
        <label for="duration">Czas trwania (min) — dla usługi zależnej to wartość domyślna</label>
        <input id="duration" name="duration" type="number" min="10" max="600" step="10" value="30" required>
        <label class="check"><input type="checkbox" name="depends_on_car_type" value="1"> Czas zależy od rodzaju auta</label>
        <label class="check"><input type="checkbox" name="depends_on_wheel_size" value="1"> Czas zależy od rozmiaru kół</label>
        <button type="submit" class="primary">Dodaj usługę</button>
    </form>
</section>
<?php adminFooter();
