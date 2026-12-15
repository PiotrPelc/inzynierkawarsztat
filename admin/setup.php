<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

// Jednorazowe utworzenie pierwszego administratora. Działa tylko, gdy tabela admins jest pusta.
if ((int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0) {
    http_response_code(403);
    adminHeader('Konfiguracja');
    echo '<section class="panel narrow"><p>Administrator już istnieje. Usuń plik <code>setup.php</code> z serwera.</p>'
        . '<p><a href="login.php">Przejdź do logowania</a></p></section>';
    adminFooter();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $username = postString('username');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';

    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        flash('error', 'Login: 3–50 znaków (litery, cyfry, kropka, myślnik, podkreślenie).');
    } elseif (strlen($password) < 10 || strlen($password) > 72) {
        flash('error', 'Hasło musi mieć od 10 do 72 znaków.');
    } elseif ($password !== $confirm) {
        flash('error', 'Hasła nie są takie same.');
    } else {
        $pdo->beginTransaction();
        $exists = (int)$pdo->query('SELECT COUNT(*) FROM admins FOR UPDATE')->fetchColumn();
        if ($exists === 0) {
            $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)')
                ->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
            $pdo->commit();
            $removed = @unlink(__FILE__);
            flash('ok', 'Administrator został utworzony. ' . ($removed ? 'Plik setup.php został usunięty.' : 'Usuń teraz ręcznie plik setup.php z serwera.'));
            redirect('login.php');
        }
        $pdo->rollBack();
    }
    redirect('setup.php');
}

adminHeader('Utwórz administratora');
?>
<section class="panel narrow">
    <form method="post">
        <?= csrfField() ?>
        <label for="username">Login</label>
        <input id="username" name="username" type="text" maxlength="50" autocomplete="username" required autofocus>
        <label for="password">Hasło (min. 10 znaków)</label>
        <input id="password" name="password" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
        <label for="password2">Powtórz hasło</label>
        <input id="password2" name="password2" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
        <button type="submit" class="primary">Utwórz administratora</button>
    </form>
</section>
<?php adminFooter();
