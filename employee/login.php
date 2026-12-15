<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

if (!empty($_SESSION['employee_id'])) {
    redirect('schedule.php');
}
const MAX_FAILED_LOGINS = 5;
const LOCK_MINUTES = 15;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $username = postString('username');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    $stmt = $pdo->prepare('SELECT id, username, password_hash, active, failed_logins, locked_until FROM employees WHERE username = ?');
    $stmt->execute([$username]);
    $employee = $stmt->fetch();
    $now = new DateTimeImmutable();

    if ($employee && $employee['locked_until'] !== null && new DateTimeImmutable($employee['locked_until']) > $now) {
        flash('error', 'Konto jest tymczasowo zablokowane po zbyt wielu błędnych próbach. Spróbuj później.');
    } elseif ($employee && password_verify($password, $employee['password_hash'])) {
        if (!(int)$employee['active']) {
            flash('error', 'Konto jest wyłączone. Skontaktuj się z administratorem.');
        } else {
            session_regenerate_id(true);
            $pdo->prepare('UPDATE employees SET failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$employee['id']]);
            $_SESSION['employee_id'] = (int)$employee['id'];
            $_SESSION['last_activity'] = time();
            unset($_SESSION['csrf']);
            redirect('schedule.php');
        }
    } else {
        usleep(400000);
        if ($employee) {
            $failed = (int)$employee['failed_logins'] + 1;
            if ($failed >= MAX_FAILED_LOGINS) {
                $pdo->prepare('UPDATE employees SET failed_logins = 0, locked_until = ? WHERE id = ?')
                    ->execute([$now->modify('+' . LOCK_MINUTES . ' minutes')->format('Y-m-d H:i:s'), $employee['id']]);
            } else {
                $pdo->prepare('UPDATE employees SET failed_logins = ? WHERE id = ?')->execute([$failed, $employee['id']]);
            }
        }
        flash('error', 'Nieprawidłowy login lub hasło.');
    }
    redirect('login.php');
}
employeeHeader('Logowanie pracownika');
?>
<section class="panel narrow">
    <form method="post">
        <?= csrfField() ?>
        <label for="username">Nazwa (login)</label>
        <input id="username" name="username" type="text" maxlength="50" autocomplete="username" required autofocus>
        <label for="password">Hasło</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button type="submit" class="primary">Zaloguj</button>
    </form>
</section>
<?php employeeFooter();
