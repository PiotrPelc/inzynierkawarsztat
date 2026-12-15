<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

if (!empty($_SESSION['admin_id'])) {
    redirect('schedule.php');
}
if ((int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 0 && is_file(__DIR__ . '/setup.php')) {
    redirect('setup.php');
}
const MAX_FAILED_LOGINS = 5;
const LOCK_MINUTES = 15;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $username = postString('username');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $stmt = $pdo->prepare('SELECT id, username, password_hash, failed_logins, locked_until FROM admins WHERE username = ?');
    $stmt->execute([$username]);
    $admin = $stmt->fetch();
    $now = new DateTimeImmutable();
    if ($admin && $admin['locked_until'] !== null && new DateTimeImmutable($admin['locked_until']) > $now) {
        flash('error', 'Konto jest tymczasowo zablokowane po zbyt wielu błędnych próbach. Spróbuj później.');
    } elseif ($admin && password_verify($password, $admin['password_hash'])) {
        session_regenerate_id(true);
        $pdo->prepare('UPDATE admins SET failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$admin['id']]);
        $_SESSION['admin_id'] = (int)$admin['id'];
        $_SESSION['admin_name'] = $admin['username'];
        $_SESSION['last_activity'] = time();
        unset($_SESSION['csrf']);
        redirect('schedule.php');
    } else {
        usleep(400000);
        if ($admin) {
            $failed = (int)$admin['failed_logins'] + 1;
            if ($failed >= MAX_FAILED_LOGINS) {
                $pdo->prepare('UPDATE admins SET failed_logins = 0, locked_until = ? WHERE id = ?')
                    ->execute([$now->modify('+' . LOCK_MINUTES . ' minutes')->format('Y-m-d H:i:s'), $admin['id']]);
            } else {
                $pdo->prepare('UPDATE admins SET failed_logins = ? WHERE id = ?')->execute([$failed, $admin['id']]);
            }
        }
        flash('error', 'Nieprawidłowy login lub hasło.');
    }
    redirect('login.php');
}
adminHeader('Logowanie');
?>
<section class="panel narrow">
    <form method="post">
        <?= csrfField() ?>
        <label for="username">Login</label>
        <input id="username" name="username" type="text" maxlength="50" autocomplete="username" required autofocus>
        <label for="password">Hasło</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button type="submit" class="primary">Zaloguj</button>
    </form>
</section>
<?php adminFooter();
