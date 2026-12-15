<?php
declare(strict_types=1);

require __DIR__ . '/../db.php';

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

ini_set('session.use_strict_mode', '1');
session_name('warsztat_pracownik');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\') . '/',
    'httponly' => true,
    'samesite' => 'Strict',
    'secure' => !empty($_SERVER['HTTPS']),
]);
session_start();
const EMPLOYEE_IDLE_TIMEOUT = 7200;

function e(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

function csrfToken(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '">';
}

function requirePost(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        exit('Niedozwolona metoda.');
    }
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrfToken(), $sent)) {
        http_response_code(400);
        exit('Nieprawidłowy token formularza. Odśwież stronę i spróbuj ponownie.');
    }
}

function flash(string $type, string $message): void {
    $_SESSION['flash'][] = [$type, $message];
}

function postString(string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function postInt(string $key): ?int {
    $value = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT);
    return $value === false ? null : $value;
}

function weekdayName(DateTimeInterface $date): string {
    return ['poniedziałek', 'wtorek', 'środa', 'czwartek', 'piątek', 'sobota', 'niedziela'][(int)$date->format('N') - 1];
}

function requireEmployee(PDO $pdo): array {
    if (empty($_SESSION['employee_id'])) {
        redirect('login.php');
    }
    if (time() - (int)($_SESSION['last_activity'] ?? 0) > EMPLOYEE_IDLE_TIMEOUT) {
        $_SESSION = [];
        redirect('login.php');
    }
    $stmt = $pdo->prepare(
        'SELECT e.id, e.username, e.first_name, e.last_name, e.workstation_id, w.name AS workstation_name
         FROM employees e LEFT JOIN workstations w ON w.id = e.workstation_id
         WHERE e.id = ? AND e.active = 1'
    );
    $stmt->execute([(int)$_SESSION['employee_id']]);
    $employee = $stmt->fetch();
    if (!$employee) {
        $_SESSION = [];
        redirect('login.php');
    }
    $_SESSION['last_activity'] = time();
    return $employee;
}

function employeeHeader(string $title, ?string $active = null, ?array $employee = null): void {
    echo '<!DOCTYPE html><html lang="pl"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">'
        . '<title>' . e($title) . ' — panel pracownika</title>'
        . '<link rel="stylesheet" href="employee.css"><script src="employee.js" defer></script></head><body>';
    if ($active !== null && $employee !== null) {
        $items = ['schedule' => ['schedule.php', 'Harmonogram'], 'account' => ['account.php', 'Zmiana hasła']];
        echo '<nav class="topnav"><span class="brand">Panel pracownika</span><div class="links">';
        foreach ($items as $key => [$href, $label]) {
            echo '<a href="' . e($href) . '"' . ($key === $active ? ' class="current"' : '') . '>' . e($label) . '</a>';
        }
        echo '</div><form method="post" action="logout.php">' . csrfField() . '<button type="submit" class="link-button">Wyloguj (' . e($employee['first_name']) . ')</button></form></nav>';
    }
    echo '<main class="container"><h1>' . e($title) . '</h1>';
    foreach ($_SESSION['flash'] ?? [] as [$type, $message]) {
        echo '<div class="alert alert-' . e($type) . '" role="status">' . e($message) . '</div>';
    }
    unset($_SESSION['flash']);
}

function employeeFooter(): void {
    echo '</main></body></html>';
}
