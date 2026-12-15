<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
require __DIR__ . '/site.php';

if (currentCustomer($pdo)) {
    redirect('account.php');
}
$errors = [];
$old = ['first_name' => '', 'last_name' => '', 'email' => '', 'phone' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $old = [
        'first_name' => postString('first_name'),
        'last_name' => postString('last_name'),
        'email' => postString('email'),
        'phone' => postString('phone'),
    ];
    [$errors, $clean] = validateCustomerInput();
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';
    if ($error = passwordError($password, $confirm)) {
        $errors[] = $error;
    }
    if (!$errors) {
        $errors = customerConflicts($pdo, $clean['email'], $clean['phone'], null);
    }
    if (!$errors) {
        try {
            $pdo->prepare('INSERT INTO customers (first_name, last_name, email, phone, password_hash) VALUES (?, ?, ?, ?, ?)')
                ->execute([$clean['first_name'], $clean['last_name'], $clean['email'], $clean['phone'], password_hash($password, PASSWORD_DEFAULT)]);
            startCustomerSession((int)$pdo->lastInsertId());
            flash('ok', 'Konto zostało utworzone. Witamy!');
            redirect('account.php');
        } catch (PDOException $e) {
            if ((string)$e->getCode() !== '23000') {
                throw $e;
            }
            $errors = customerConflicts($pdo, $clean['email'], $clean['phone'], null) ?: ['Konto z takim adresem e-mail lub numerem telefonu już istnieje.'];
        }
    }
}
siteHeader($pdo, 'Rejestracja', 'register');
?>
<section class="panel narrow">
    <h1>Załóż konto</h1>
    <?php if ($errors): ?>
        <div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <form method="post">
        <?= csrfField() ?>
        <label for="first_name">Imię</label>
        <input id="first_name" name="first_name" type="text" maxlength="70" autocomplete="given-name" value="<?= e($old['first_name']) ?>" required>
        <label for="last_name">Nazwisko</label>
        <input id="last_name" name="last_name" type="text" maxlength="70" autocomplete="family-name" value="<?= e($old['last_name']) ?>" required>
        <label for="email">Adres e-mail</label>
        <input id="email" name="email" type="email" maxlength="254" autocomplete="email" value="<?= e($old['email']) ?>" required>
        <label for="phone">Numer telefonu</label>
        <input id="phone" name="phone" type="tel" pattern="(\+?48)?[0-9]{9}" minlength="9" maxlength="12" placeholder="500033070" value="<?= e($old['phone']) ?>" required>
        <label for="password">Hasło (min. <?= MIN_PASSWORD_LENGTH ?> znaków)</label>
        <input id="password" name="password" type="password" minlength="<?= MIN_PASSWORD_LENGTH ?>" maxlength="<?= MAX_PASSWORD_BYTES ?>" autocomplete="new-password" required>
        <label for="password2">Powtórz hasło</label>
        <input id="password2" name="password2" type="password" minlength="<?= MIN_PASSWORD_LENGTH ?>" maxlength="<?= MAX_PASSWORD_BYTES ?>" autocomplete="new-password" required>
        <button type="submit" class="btn btn-primary btn-block">Utwórz konto</button>
    </form>
    <p class="muted">Masz już konto? <a href="login.php">Zaloguj się</a>.</p>
</section>
<?php siteFooter();
