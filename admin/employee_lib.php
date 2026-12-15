<?php
declare(strict_types=1);

function validateEmployeeInput(PDO $pdo, bool $passwordRequired): array {
    $username = postString('username');
    $first = postString('first_name');
    $last = postString('last_name');
    $address = postString('address');
    $phone = normalizePhone(postString('phone'));
    $email = mb_strtolower(postString('email'));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $workstationId = postInt('workstation_id');
    if ($workstationId !== null && $workstationId < 1) {
        $workstationId = null;
    }
    $errors = [];
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        $errors[] = 'Nazwa (login): 3–50 znaków — litery, cyfry, kropka, myślnik, podkreślenie.';
    }
    if ($first === '' || mb_strlen($first) > 70) {
        $errors[] = 'Podaj imię (do 70 znaków).';
    }
    if ($last === '' || mb_strlen($last) > 70) {
        $errors[] = 'Podaj nazwisko (do 70 znaków).';
    }
    if ($address === '' || mb_strlen($address) > 255) {
        $errors[] = 'Podaj adres (do 255 znaków).';
    }
    if ($phone === null) {
        $errors[] = 'Podaj poprawny numer telefonu (9 cyfr albo format międzynarodowy).';
    }
    if ($email === '' || mb_strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Podaj poprawny adres e-mail.';
    }
    if ($passwordRequired || $password !== '') {
        if (strlen($password) < 10 || strlen($password) > 72) {
            $errors[] = 'Hasło musi mieć od 10 do 72 znaków.';
        }
    }
    if ($workstationId !== null) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM workstations WHERE id = ?');
        $stmt->execute([$workstationId]);
        if ((int)$stmt->fetchColumn() === 0) {
            $errors[] = 'Wybrane stanowisko nie istnieje.';
        }
    }
    return [$errors, [
        'username' => $username, 'first_name' => $first, 'last_name' => $last, 'address' => $address,
        'phone' => $phone, 'email' => $email, 'password' => $password, 'workstation_id' => $workstationId,
        'active' => isset($_POST['active']) ? 1 : 0,
    ]];
}

function employeeConflicts(PDO $pdo, string $username, string $email, int $excludeId): array {
    $stmt = $pdo->prepare('SELECT username, email FROM employees WHERE (username = ? OR email = ?) AND id <> ?');
    $stmt->execute([$username, $email, $excludeId]);
    $errors = [];
    foreach ($stmt->fetchAll() as $row) {
        if (strcasecmp($row['username'], $username) === 0) {
            $errors['username'] = 'Pracownik o takiej nazwie (loginie) już istnieje.';
        }
        if (strcasecmp($row['email'], $email) === 0) {
            $errors['email'] = 'Pracownik z takim adresem e-mail już istnieje.';
        }
    }
    return array_values($errors);
}

function renderEmployeeFields(array $v, bool $isNew, array $workstations): void {
    ?>
    <label for="username">Nazwa (login)</label>
    <input id="username" name="username" type="text" maxlength="50" autocomplete="off" value="<?= e($v['username']) ?>" required>
    <label for="first_name">Imię</label>
    <input id="first_name" name="first_name" type="text" maxlength="70" value="<?= e($v['first_name']) ?>" required>
    <label for="last_name">Nazwisko</label>
    <input id="last_name" name="last_name" type="text" maxlength="70" value="<?= e($v['last_name']) ?>" required>
    <label for="address">Adres</label>
    <input id="address" name="address" type="text" maxlength="255" autocomplete="off" value="<?= e($v['address']) ?>" required>
    <label for="phone">Numer telefonu</label>
    <input id="phone" name="phone" type="tel" maxlength="25" value="<?= e($v['phone']) ?>" required>
    <label for="email">Adres e-mail</label>
    <input id="email" name="email" type="email" maxlength="254" autocomplete="off" value="<?= e($v['email']) ?>" required>
    <label for="password"><?= $isNew ? 'Hasło (min. 10 znaków)' : 'Nowe hasło (zostaw puste, aby nie zmieniać)' ?></label>
    <input id="password" name="password" type="password" minlength="10" maxlength="72" autocomplete="new-password"<?= $isNew ? ' required' : '' ?>>
    <label for="workstation_id">Stanowisko</label>
    <select id="workstation_id" name="workstation_id">
        <option value="">— brak przypisania —</option>
        <?php foreach ($workstations as $w): ?>
            <option value="<?= (int)$w['id'] ?>"<?= (int)($v['workstation_id'] ?? 0) === (int)$w['id'] ? ' selected' : '' ?>>
                <?= e($w['name']) ?><?= $w['active'] ? '' : ' (wyłączone)' ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?php if (!$isNew): ?>
        <label class="check"><input type="checkbox" name="active" value="1"<?= !empty($v['active']) ? ' checked' : '' ?>> Konto aktywne (może się logować)</label>
    <?php endif; ?>
    <?php
}
