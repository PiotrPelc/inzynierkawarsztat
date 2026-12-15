<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
require __DIR__ . '/site.php';

const ALLOWED_NEXT = ['account.php', 'booking.php', 'index.php'];
$next = $_POST['next'] ?? $_GET['next'] ?? 'account.php';
if (!is_string($next) || !in_array($next, ALLOWED_NEXT, true)) {
    $next = 'account.php';
}
if (currentCustomer($pdo)) {
    redirect($next);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $email = mb_strtolower(postString('email'));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $stmt = $pdo->prepare('SELECT id, password_hash, failed_logins, locked_until FROM customers WHERE email = ?');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    $now = new DateTimeImmutable();
    if ($row && $row['locked_until'] !== null && new DateTimeImmutable($row['locked_until']) > $now) {
        flash('error', 'Konto jest tymczasowo zablokowane po zbyt wielu błędnych próbach logowania. Spróbuj później.');
    } elseif ($row && password_verify($password, $row['password_hash'])) {
        $pdo->prepare('UPDATE customers SET failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$row['id']]);
        startCustomerSession((int)$row['id']);
        redirect($next);
    } else {
        usleep(400000);
        if ($row) {
            $failed = (int)$row['failed_logins'] + 1;
            if ($failed >= MAX_FAILED_LOGINS) {
                $pdo->prepare('UPDATE customers SET failed_logins = 0, locked_until = ? WHERE id = ?')
                    ->execute([$now->modify('+' . LOCK_MINUTES . ' minutes')->format('Y-m-d H:i:s'), $row['id']]);
            } else {
                $pdo->prepare('UPDATE customers SET failed_logins = ? WHERE id = ?')->execute([$failed, $row['id']]);
            }
        }
        flash('error', 'Nieprawidłowy e-mail lub hasło.');
    }
    redirect('login.php?next=' . urlencode($next));
}
siteHeader($pdo, 'Logowanie', 'login');
?>
<section class="panel narrow">
    <h1>Logowanie</h1>
    <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <label for="email">Adres e-mail</label>
        <input id="email" name="email" type="email" maxlength="254" autocomplete="email" required autofocus>
        <label for="password">Hasło</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button type="submit" class="btn btn-primary btn-block">Zaloguj się</button>
    </form>
    <p class="muted">Nie masz konta? <a href="register.php">Załóż konto</a> albo <a href="booking.php">zarezerwuj wizytę bez logowania</a>.</p>
</section>
<?php siteFooter();
