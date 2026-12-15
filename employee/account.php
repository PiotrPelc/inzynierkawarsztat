<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$employee = requireEmployee($pdo);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
    $new = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
    $confirm = is_string($_POST['new_password2'] ?? null) ? $_POST['new_password2'] : '';
    $stmt = $pdo->prepare('SELECT password_hash FROM employees WHERE id = ?');
    $stmt->execute([$employee['id']]);
    if (!password_verify($current, (string)$stmt->fetchColumn())) {
        flash('error', 'Obecne hasło jest nieprawidłowe.');
    } elseif (strlen($new) < 10 || strlen($new) > 72) {
        flash('error', 'Nowe hasło musi mieć od 10 do 72 znaków.');
    } elseif ($new !== $confirm) {
        flash('error', 'Nowe hasła nie są takie same.');
    } else {
        $pdo->prepare('UPDATE employees SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $employee['id']]);
        session_regenerate_id(true);
        flash('ok', 'Hasło zostało zmienione.');
    }
    redirect('account.php');
}
employeeHeader('Zmiana hasła', 'account', $employee);
?>
<section class="panel narrow">
    <form method="post">
        <?= csrfField() ?>
        <label for="current_password">Obecne hasło</label>
        <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
        <label for="new_password">Nowe hasło (min. 10 znaków)</label>
        <input id="new_password" name="new_password" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
        <label for="new_password2">Powtórz nowe hasło</label>
        <input id="new_password2" name="new_password2" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
        <button type="submit" class="primary">Zmień hasło</button>
    </form>
</section>
<?php employeeFooter();
