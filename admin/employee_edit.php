<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/employee_lib.php';
requireAdmin();

$id = filter_var($_GET['id'] ?? ($_POST['id'] ?? null), FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    redirect('employees.php');
}
$stmt = $pdo->prepare('SELECT * FROM employees WHERE id = ?');
$stmt->execute([$id]);
$employee = $stmt->fetch();
if (!$employee) {
    flash('error', 'Nie znaleziono pracownika.');
    redirect('employees.php');
}
$workstations = $pdo->query('SELECT id, name, active FROM workstations ORDER BY id')->fetchAll();
$values = $employee;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    [$errors, $clean] = validateEmployeeInput($pdo, false);
    if (!$errors) {
        $errors = employeeConflicts($pdo, $clean['username'], $clean['email'], (int)$id);
    }
    if (!$errors) {
        try {
            $sql = 'UPDATE employees SET username = ?, first_name = ?, last_name = ?, address = ?, phone = ?, email = ?, workstation_id = ?, active = ?, failed_logins = 0, locked_until = NULL';
            $params = [$clean['username'], $clean['first_name'], $clean['last_name'], $clean['address'], $clean['phone'], $clean['email'], $clean['workstation_id'], $clean['active']];
            if ($clean['password'] !== '') {
                $sql .= ', password_hash = ?';
                $params[] = password_hash($clean['password'], PASSWORD_DEFAULT);
            }
            $pdo->prepare($sql . ' WHERE id = ?')->execute([...$params, $id]);
            flash('ok', 'Zapisano dane pracownika.');
            redirect('employee_edit.php?id=' . $id);
        } catch (PDOException $e) {
            if ((string)$e->getCode() !== '23000') {
                throw $e;
            }
            $errors = ['Pracownik o takiej nazwie (loginie) lub adresie e-mail już istnieje.'];
        }
    }
    foreach ($errors as $error) {
        flash('error', $error);
    }
    flash('error', 'Nic nie zostało zapisane.');
    $values = [
        'username' => postString('username'), 'first_name' => postString('first_name'), 'last_name' => postString('last_name'),
        'address' => postString('address'), 'phone' => postString('phone'), 'email' => postString('email'),
        'workstation_id' => postInt('workstation_id'), 'active' => isset($_POST['active']) ? 1 : 0,
    ];
}
adminHeader('Edycja pracownika', 'employees');
?>
<p><a href="employees.php">&larr; Wróć do listy pracowników</a></p>
<section class="panel">
    <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= (int)$id ?>">
        <?php renderEmployeeFields($values, false, $workstations); ?>
        <p class="muted">Zapis resetuje także blokadę konta po błędnych próbach logowania.</p>
        <button type="submit" class="primary">Zapisz</button>
    </form>
</section>
<?php adminFooter();
