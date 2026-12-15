<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/employee_lib.php';
requireAdmin();

$workstations = $pdo->query('SELECT id, name, active FROM workstations ORDER BY id')->fetchAll();
$old = ['username' => '', 'first_name' => '', 'last_name' => '', 'address' => '', 'phone' => '', 'email' => '', 'workstation_id' => null];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    $action = postString('action');
    if ($action === 'create') {
        [$errors, $clean] = validateEmployeeInput($pdo, true);
        if (!$errors) {
            $errors = employeeConflicts($pdo, $clean['username'], $clean['email'], 0);
        }
        if (!$errors) {
            try {
                $pdo->prepare('INSERT INTO employees (username, first_name, last_name, address, phone, email, password_hash, workstation_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$clean['username'], $clean['first_name'], $clean['last_name'], $clean['address'], $clean['phone'], $clean['email'], password_hash($clean['password'], PASSWORD_DEFAULT), $clean['workstation_id']]);
                flash('ok', 'Konto pracownika zostało utworzone.');
                redirect('employees.php');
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
        flash('error', 'Konto nie zostało utworzone.');
        $old = [
            'username' => postString('username'), 'first_name' => postString('first_name'), 'last_name' => postString('last_name'),
            'address' => postString('address'), 'phone' => postString('phone'), 'email' => postString('email'),
            'workstation_id' => postInt('workstation_id'),
        ];
    } elseif ($action === 'delete') {
        $id = postInt('id');
        $stmt = $pdo->prepare('DELETE FROM employees WHERE id = ?');
        $stmt->execute([$id ?? 0]);
        flash($stmt->rowCount() ? 'ok' : 'error', $stmt->rowCount() ? 'Konto pracownika zostało usunięte.' : 'Nie znaleziono pracownika.');
        redirect('employees.php');
    }
}
$employees = $pdo->query(
    'SELECT e.id, e.username, e.first_name, e.last_name, e.phone, e.email, e.active, w.name AS workstation_name
     FROM employees e LEFT JOIN workstations w ON w.id = e.workstation_id
     ORDER BY e.last_name, e.first_name'
)->fetchAll();
adminHeader('Pracownicy', 'employees');
?>
<section class="panel">
    <h2>Konta pracowników</h2>
    <?php if (!$employees): ?>
        <p class="muted">Brak kont pracowników.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Nazwa (login)</th><th>Imię i nazwisko</th><th>Stanowisko</th><th>Telefon</th><th>E-mail</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($employees as $emp): ?>
                    <tr class="<?= $emp['active'] ? '' : 'cancelled' ?>">
                        <td><?= e($emp['username']) ?></td>
                        <td><?= e($emp['first_name'] . ' ' . $emp['last_name']) ?></td>
                        <td><?= $emp['workstation_name'] !== null ? e($emp['workstation_name']) : '<span class="badge-warn">brak</span>' ?></td>
                        <td><?= e($emp['phone']) ?></td>
                        <td><?= e($emp['email']) ?></td>
                        <td><?= $emp['active'] ? 'aktywne' : 'wyłączone' ?></td>
                        <td class="actions">
                            <a class="button" href="employee_edit.php?id=<?= (int)$emp['id'] ?>">Edytuj</a>
                            <form method="post" data-confirm="Usunąć konto pracownika „<?= e($emp['username']) ?>”?">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$emp['id'] ?>">
                                <button type="submit" class="danger">Usuń</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <p class="muted">Pracownicy logują się w panelu pod adresem <code>/employee/</code>.</p>
</section>
<section class="panel">
    <h2>Dodaj pracownika</h2>
    <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create">
        <?php renderEmployeeFields($old, true, $workstations); ?>
        <button type="submit" class="primary">Utwórz konto</button>
    </form>
</section>
<?php adminFooter();
