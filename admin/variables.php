<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAdmin();

const KINDS = [
    'car' => ['table' => 'car_types', 'column' => 'name', 'fk' => 'car_type_id'],
    'wheel' => ['table' => 'wheel_sizes', 'column' => 'size_inch', 'fk' => 'wheel_size_id'],
];

function parseValue(string $kind, string $raw): int|string|null {
    if ($kind === 'car') {
        return ($raw !== '' && mb_strlen($raw) <= 100) ? $raw : null;
    }
    return (preg_match('/^\d{1,2}$/', $raw) && (int)$raw >= 10 && (int)$raw <= 30) ? (int)$raw : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $kind = postString('kind');
    $action = postString('action');
    if (!isset(KINDS[$kind])) {
        redirect('variables.php');
    }
    ['table' => $table, 'column' => $column, 'fk' => $fk] = KINDS[$kind];
    $invalid = $kind === 'car' ? 'Nazwa rodzaju auta nie może być pusta ani dłuższa niż 100 znaków.' : 'Rozmiar kół musi być liczbą od 10 do 30.';
    if ($action === 'delete') {
        $id = postInt('id');
        if ($id === null) {
            flash('error', 'Nieprawidłowa pozycja.');
            redirect('variables.php');
        }
        $used = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE $fk = ?");
        $used->execute([$id]);
        if ((int)$used->fetchColumn() > 0) {
            $pdo->prepare("UPDATE $table SET active = 0 WHERE id = ?")->execute([$id]);
            flash('warn', 'Ta pozycja występuje w rezerwacjach, więc nie można jej usunąć. Została dezaktywowana (klienci jej nie widzą).');
        } else {
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM service_variants WHERE $fk = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM $table WHERE id = ?")->execute([$id]);
            $pdo->commit();
            flash('ok', 'Pozycja została usunięta razem z powiązanymi czasami usług.');
        }
        redirect('variables.php');
    }
    if ($action === 'save') {
        $items = is_array($_POST['items'] ?? null) ? $_POST['items'] : [];
        $newRaw = is_array($_POST['new'] ?? null) ? $_POST['new'] : [];
        $existingIds = array_map('intval', $pdo->query("SELECT id FROM $table")->fetchAll(PDO::FETCH_COLUMN));
        $updates = $inserts = [];
        $seen = [];
        $error = null;
        foreach ($existingIds as $id) {
            $row = $items[$id] ?? null;
            if (!is_array($row)) {
                continue;
            }
            $value = parseValue($kind, is_string($row['value'] ?? null) ? trim($row['value']) : '');
            if ($value === null) {
                $error = $invalid;
                break;
            }
            $key = mb_strtolower((string)$value);
            if (isset($seen[$key])) {
                $error = 'Wartość „' . $value . '” występuje więcej niż raz.';
                break;
            }
            $seen[$key] = true;
            $updates[] = [$id, $value, isset($row['active']) ? 1 : 0];
        }
        if ($error === null) {
            foreach ($newRaw as $raw) {
                $raw = is_string($raw) ? trim($raw) : '';
                if ($raw === '') {
                    continue;
                }
                $value = parseValue($kind, $raw);
                if ($value === null) {
                    $error = $invalid;
                    break;
                }
                $key = mb_strtolower((string)$value);
                if (isset($seen[$key])) {
                    $error = 'Wartość „' . $value . '” występuje więcej niż raz.';
                    break;
                }
                $seen[$key] = true;
                $inserts[] = $value;
            }
        }
        if ($error !== null) {
            flash('error', $error . ' Nic nie zostało zapisane.');
            redirect('variables.php');
        }
        try {
            $pdo->beginTransaction();
            $upd = $pdo->prepare("UPDATE $table SET $column = ?, active = ? WHERE id = ?");
            foreach ($updates as [$id, $value, $active]) {
                $upd->execute([$value, $active, $id]);
            }
            $ins = $pdo->prepare("INSERT INTO $table ($column) VALUES (?)");
            foreach ($inserts as $value) {
                $ins->execute([$value]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ((string)$e->getCode() === '23000') {
                flash('error', 'Taka wartość już istnieje. Nic nie zostało zapisane.');
                redirect('variables.php');
            }
            throw $e;
        }
        flash('ok', 'Zapisano zmiany.' . ($inserts ? ' Dodano: ' . count($inserts) . '.' : ''));
    }
    redirect('variables.php');
}
$cars = $pdo->query('SELECT id, name, active FROM car_types ORDER BY id')->fetchAll();
$wheels = $pdo->query('SELECT id, size_inch, active FROM wheel_sizes ORDER BY size_inch')->fetchAll();

function renderSection(string $kind, string $title, array $items, string $valueKey, string $inputAttrs, string $unit, string $newPlaceholder): void {
    ?>
    <section class="panel">
        <h2><?= e($title) ?></h2>
        <?php foreach ($items as $item): ?>
            <form id="delete-<?= e($kind) ?>-<?= (int)$item['id'] ?>" method="post" data-confirm="Usunąć tę pozycję? Zostaną usunięte także powiązane czasy usług (jeśli pozycja ma rezerwacje, zostanie tylko dezaktywowana). Niezapisane zmiany na liście zostaną utracone.">
                <?= csrfField() ?>
                <input type="hidden" name="kind" value="<?= e($kind) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
            </form>
        <?php endforeach; ?>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="kind" value="<?= e($kind) ?>">
            <input type="hidden" name="action" value="save">
            <?php foreach ($items as $item): ?>
                <div class="row">
                    <div class="inline-form">
                        <input name="items[<?= (int)$item['id'] ?>][value]" value="<?= e($item[$valueKey]) ?>" <?= $inputAttrs ?> required aria-label="<?= e($title) ?>">
                        <?php if ($unit !== ''): ?><span class="unit"><?= e($unit) ?></span><?php endif; ?>
                        <label class="check"><input type="checkbox" name="items[<?= (int)$item['id'] ?>][active]" value="1"<?= $item['active'] ? ' checked' : '' ?>> aktywny</label>
                    </div>
                    <button type="submit" class="danger" form="delete-<?= e($kind) ?>-<?= (int)$item['id'] ?>">Usuń</button>
                </div>
            <?php endforeach; ?>
            <div class="inline-form add-row">
                <input name="new[]" <?= $inputAttrs ?> placeholder="<?= e($newPlaceholder) ?>" aria-label="Nowa pozycja">
                <?php if ($unit !== ''): ?><span class="unit"><?= e($unit) ?></span><?php endif; ?>
            </div>
            <button type="submit" class="primary">Zapisz</button>
        </form>
    </section>
    <?php
}

adminHeader('Rodzaje aut i rozmiary kół', 'variables');
echo '<p class="muted">To zmienne, od których można uzależnić czas usługi (czasy ustawiasz w edycji usługi). Zmiany na liście zapisujesz jednym przyciskiem na dole, a usuwanie działa osobno przy każdej pozycji. Nową pozycję wpisz w pustym polu pod listą.</p>';
renderSection('car', 'Rodzaje aut', $cars, 'name', 'type="text" maxlength="100"', '', 'Nowy rodzaj auta, np. Coupe');
renderSection('wheel', 'Rozmiary kół', $wheels, 'size_inch', 'type="number" min="10" max="30" step="1"', '″', 'Nowy rozmiar, np. 22');
adminFooter();
