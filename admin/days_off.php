<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
requireAdmin();

const MIN_DAYS_AHEAD = 8;
$today = new DateTimeImmutable('today');
$minDate = $today->modify('+' . MIN_DAYS_AHEAD . ' days');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $action = postString('action');
    $raw = postString('day_date');
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
    $errors = DateTimeImmutable::getLastErrors();
    $valid = $day && (!$errors || (!$errors['warning_count'] && !$errors['error_count'])) && $day->format('Y-m-d') === $raw;
    if (!$valid) {
        flash('error', 'Nieprawidłowa data.');
    } elseif ($action === 'add') {
        if ($day < $minDate) {
            flash('error', 'Dzień wolny można zaznaczyć najpóźniej ' . MIN_DAYS_AHEAD . ' dni wcześniej (najwcześniej na ' . $minDate->format('d.m.Y') . ').');
        } else {
            $busy = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE status IN ('pending', 'confirmed') AND starts_at >= ? AND starts_at < ?");
            $busy->execute([$raw . ' 00:00:00', $day->modify('+1 day')->format('Y-m-d') . ' 00:00:00']);
            $note = mb_substr(postString('note'), 0, 255);
            if ((int)$busy->fetchColumn() > 0) {
                flash('error', 'Na ten dzień są już rezerwacje — nie można go oznaczyć jako wolny.');
            } else {
                $ins = $pdo->prepare('INSERT IGNORE INTO days_off (day_date, note) VALUES (?, ?)');
                $ins->execute([$raw, $note === '' ? null : $note]);
                flash($ins->rowCount() ? 'ok' : 'warn', $ins->rowCount() ? 'Dzień został oznaczony jako wolny.' : 'Ten dzień jest już oznaczony jako wolny.');
            }
        }
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM days_off WHERE day_date = ?')->execute([$raw]);
        flash('ok', 'Dzień ponownie jest dostępny (jeśli warsztat w ten dzień tygodnia pracuje).');
    }
    redirect('days_off.php');
}
$stmt = $pdo->prepare('SELECT day_date, note FROM days_off WHERE day_date >= ? ORDER BY day_date');
$stmt->execute([$today->format('Y-m-d')]);
$daysOff = $stmt->fetchAll();
adminHeader('Dni wolne od pracy', 'days_off');
?>
<section class="panel">
    <h2>Zaznacz dzień wolny</h2>
    <p class="muted">Dzień wolny trzeba zaznaczyć minimum <?= MIN_DAYS_AHEAD ?> dni wcześniej (najwcześniej na <?= e($minDate->format('d.m.Y')) ?>). Klienci nie zobaczą takiego dnia w kalendarzu.</p>
    <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="add">
        <label for="day_date">Data</label>
        <input id="day_date" name="day_date" type="date" min="<?= e($minDate->format('Y-m-d')) ?>" required>
        <label for="note">Powód (opcjonalnie)</label>
        <input id="note" name="note" type="text" maxlength="255" placeholder="np. urlop, święto">
        <button type="submit" class="primary">Zaznacz jako wolny</button>
    </form>
</section>
<section class="panel">
    <h2>Zaplanowane dni wolne</h2>
    <?php if (!$daysOff): ?>
        <p class="muted">Brak zaplanowanych dni wolnych.</p>
    <?php else: ?>
        <?php foreach ($daysOff as $d): ?>
            <?php $date = new DateTimeImmutable($d['day_date']); ?>
            <div class="row">
                <span><strong><?= e($date->format('d.m.Y')) ?></strong> (<?= e(weekdayName($date)) ?>)<?= $d['note'] ? ' — ' . e($d['note']) : '' ?></span>
                <form method="post" data-confirm="Przywrócić ten dzień do rezerwacji?">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="day_date" value="<?= e($d['day_date']) ?>">
                    <button type="submit" class="danger">Usuń</button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php adminFooter();
