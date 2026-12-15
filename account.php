<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
require __DIR__ . '/site.php';

$customer = requireCustomer($pdo, 'account.php');
$customerId = (int)$customer['id'];
$now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
$tab = $_GET['tab'] ?? 'upcoming';
if (!is_string($tab) || !in_array($tab, ['upcoming', 'history', 'data'], true)) {
    $tab = 'upcoming';
}
$profileErrors = [];
$passwordErrors = [];
$old = [
    'first_name' => $customer['first_name'],
    'last_name' => $customer['last_name'],
    'email' => $customer['email'],
    'phone' => $customer['phone'],
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $action = postString('action');
    if ($action === 'cancel') {
        $id = postInt('id');
        if ($id === null) {
            flash('error', 'Nieprawidłowa wizyta.');
        } else {
            $stmt = $pdo->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = ? AND customer_id = ? AND status IN ('pending', 'confirmed') AND starts_at > ?");
            $stmt->execute([$id, $customerId, $now]);
            if ($stmt->rowCount() > 0) {
                flash('ok', 'Wizyta została anulowana.');
            }
            else {
                flash('error', 'Tej wizyty nie można już anulować.');
            }
        }
        redirect('account.php?tab=upcoming');
    }
    if ($action === 'update_profile') {
        $tab = 'data';
        $old = [
            'first_name' => postString('first_name'),
            'last_name' => postString('last_name'),
            'email' => postString('email'),
            'phone' => postString('phone'),
        ];
        [$profileErrors, $clean] = validateCustomerInput();
        if (!$profileErrors) {
            $profileErrors = customerConflicts($pdo, $clean['email'], $clean['phone'], $customerId);
        }
        if (!$profileErrors) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE customers SET first_name = ?, last_name = ?, email = ?, phone = ? WHERE id = ?')
                    ->execute([$clean['first_name'], $clean['last_name'], $clean['email'], $clean['phone'], $customerId]);
                $pdo->prepare("UPDATE appointments SET customer_name = ?, customer_email = ? WHERE customer_id = ? AND status IN ('pending', 'confirmed') AND starts_at > ?")
                    ->execute([$clean['first_name'] . ' ' . $clean['last_name'], $clean['email'], $customerId, $now]);
                $pdo->commit();
                flash('ok', 'Dane konta zostały zapisane.');
                redirect('account.php?tab=data');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ((string)$e->getCode() !== '23000') {
                    throw $e;
                }
                $profileErrors = ['Konto z takim adresem e-mail lub numerem telefonu już istnieje.'];
            }
        }
    }
    if ($action === 'change_password') {
        $tab = 'data';
        $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $new = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirm = is_string($_POST['new_password2'] ?? null) ? $_POST['new_password2'] : '';
        $hashStmt = $pdo->prepare('SELECT password_hash FROM customers WHERE id = ?');
        $hashStmt->execute([$customerId]);
        if (!password_verify($current, (string)$hashStmt->fetchColumn())) {
            $passwordErrors[] = 'Obecne hasło jest nieprawidłowe.';
        } elseif ($error = passwordError($new, $confirm)) {
            $passwordErrors[] = $error;
        } else {
            $pdo->prepare('UPDATE customers SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $customerId]);
            session_regenerate_id(true);
            flash('ok', 'Hasło zostało zmienione.');
            redirect('account.php?tab=data');
        }
    }
}
$select = 'SELECT a.id, a.starts_at, a.ends_at, a.status, s.name AS service_name, w.name AS workstation_name, c.name AS car_name, wh.size_inch
           FROM appointments a
           JOIN services s ON s.id = a.service_id
           JOIN workstations w ON w.id = a.workstation_id
           LEFT JOIN car_types c ON c.id = a.car_type_id
           LEFT JOIN wheel_sizes wh ON wh.id = a.wheel_size_id
           WHERE a.customer_id = ? AND ';
$upcoming = $history = [];
if ($tab === 'upcoming') {
    $stmt = $pdo->prepare($select . "a.status IN ('pending', 'confirmed') AND a.starts_at > ? ORDER BY a.starts_at");
    $stmt->execute([$customerId, $now]);
    $upcoming = $stmt->fetchAll();
} elseif ($tab === 'history') {
    $stmt = $pdo->prepare($select . "NOT (a.status IN ('pending', 'confirmed') AND a.starts_at > ?) ORDER BY a.starts_at DESC");
    $stmt->execute([$customerId, $now]);
    $history = $stmt->fetchAll();
}

function renderVisit(array $v, bool $upcoming): void {
    $start = new DateTimeImmutable($v['starts_at']);
    $end = new DateTimeImmutable($v['ends_at']);
    $car = [];
    if ($v['car_name'] !== null) {
        $car[] = $v['car_name'];
    }
    if ($v['size_inch'] !== null) {
        $car[] = $v['size_inch'] . '″';
    }
    ?>
    <article class="visit<?= $v['status'] === 'cancelled' ? ' is-cancelled' : '' ?>">
        <div class="visit-main">
            <strong><?= e(weekdayName($start)) ?>, <?= e($start->format('d.m.Y')) ?>, <?= e($start->format('H:i')) ?>–<?= e($end->format('H:i')) ?></strong>
            <span><?= e($v['service_name']) ?> · <?= e($v['workstation_name']) ?></span>
            <?php if ($car): ?><span class="muted"><?= e(implode(', ', $car)) ?></span><?php endif; ?>
        </div>
        <div class="visit-actions">
            <span class="status status-<?= e($v['status']) ?>"><?= e(statusLabel($v['status'])) ?></span>
            <?php if ($upcoming): ?>
                <a class="btn" href="reschedule.php?id=<?= (int)$v['id'] ?>">Zmień termin</a>
                <form method="post" data-confirm="Na pewno anulować tę wizytę?">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                    <button type="submit" class="btn btn-danger">Anuluj</button>
                </form>
            <?php endif; ?>
        </div>
    </article>
    <?php
}

siteHeader($pdo, 'Moje konto', 'account');
?>
<h1>Moje konto</h1>
<nav class="tabs" aria-label="Sekcje konta">
    <a href="account.php?tab=upcoming"<?= $tab === 'upcoming' ? ' class="current"' : '' ?>>Nadchodzące wizyty</a>
    <a href="account.php?tab=history"<?= $tab === 'history' ? ' class="current"' : '' ?>>Historia wizyt</a>
    <a href="account.php?tab=data"<?= $tab === 'data' ? ' class="current"' : '' ?>>Moje dane</a>
</nav>
<?php if ($tab === 'upcoming'): ?>
    <section class="panel">
        <h2>Nadchodzące wizyty</h2>
        <?php if (!$upcoming): ?>
            <p class="muted">Nie masz zaplanowanych wizyt.</p>
            <a class="btn btn-primary" href="booking.php">Zarezerwuj wizytę</a>
        <?php else: ?>
            <?php foreach ($upcoming as $v) renderVisit($v, true); ?>
            <div class="btn-row"><a class="btn btn-primary" href="booking.php">Zarezerwuj kolejną wizytę</a></div>
        <?php endif; ?>
    </section>
<?php elseif ($tab === 'history'): ?>
    <section class="panel">
        <h2>Historia wizyt</h2>
        <?php if (!$history): ?>
            <p class="muted">Brak wcześniejszych wizyt.</p>
        <?php else: ?>
            <?php foreach ($history as $v) renderVisit($v, false); ?>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="panel">
        <h2>Dane konta</h2>
        <?php if ($profileErrors): ?>
            <div class="alert alert-error" role="alert"><ul><?php foreach ($profileErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update_profile">
            <label for="first_name">Imię</label>
            <input id="first_name" name="first_name" type="text" maxlength="70" autocomplete="given-name" value="<?= e($old['first_name']) ?>" required>
            <label for="last_name">Nazwisko</label>
            <input id="last_name" name="last_name" type="text" maxlength="70" autocomplete="family-name" value="<?= e($old['last_name']) ?>" required>
            <label for="email">Adres e-mail (służy do logowania)</label>
            <input id="email" name="email" type="email" maxlength="254" autocomplete="email" value="<?= e($old['email']) ?>" required>
            <label for="phone">Numer telefonu</label>
            <input id="phone" name="phone" type="tel" maxlength="25" autocomplete="tel" value="<?= e($old['phone']) ?>" required>
            <p class="muted">Zmiana imienia, nazwiska lub e-maila zaktualizuje też dane w Twoich nadchodzących wizytach.</p>
            <button type="submit" class="btn btn-primary">Zapisz dane</button>
        </form>
    </section>
    <section class="panel">
        <h2>Zmiana hasła</h2>
        <?php if ($passwordErrors): ?>
            <div class="alert alert-error" role="alert"><ul><?php foreach ($passwordErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="change_password">
            <label for="current_password">Obecne hasło</label>
            <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
            <label for="new_password">Nowe hasło (min. <?= MIN_PASSWORD_LENGTH ?> znaków)</label>
            <input id="new_password" name="new_password" type="password" minlength="<?= MIN_PASSWORD_LENGTH ?>" maxlength="<?= MAX_PASSWORD_BYTES ?>" autocomplete="new-password" required>
            <label for="new_password2">Powtórz nowe hasło</label>
            <input id="new_password2" name="new_password2" type="password" minlength="<?= MIN_PASSWORD_LENGTH ?>" maxlength="<?= MAX_PASSWORD_BYTES ?>" autocomplete="new-password" required>
            <button type="submit" class="btn btn-primary btn-block">Zmień hasło</button>
        </form>
    </section>
<?php endif; ?>
<?php siteFooter();
