<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_name('warsztat_klient');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

const MIN_PASSWORD_LENGTH = 8;
const MAX_PASSWORD_BYTES = 72;
const MAX_FAILED_LOGINS = 5;
const LOCK_MINUTES = 15;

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

function csrfHeaderValid(): bool {
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($sent) && $sent !== '' && hash_equals(csrfToken(), $sent);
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

function normalizePhone(string $raw): ?string {
    $s = preg_replace('/[\s().\-]+/', '', $raw);
    if ($s === null) {
        return null;
    }
    if (preg_match('/^\d{9}$/', $s)) {
        $s = '+48' . $s;
    }
    elseif (preg_match('/^48\d{9}$/', $s)) $s = '+' . $s;
    return preg_match('/^\+\d{9,15}$/', $s) ? $s : null;
}

function currentCustomer(PDO $pdo): ?array {
    static $loaded = false;
    static $customer = null;
    if ($loaded) {
        return $customer;
    }
    $loaded = true;
    $id = $_SESSION['customer_id'] ?? null;
    if ($id) {
        $stmt = $pdo->prepare('SELECT id, first_name, last_name, email, phone FROM customers WHERE id = ?');
        $stmt->execute([(int)$id]);
        $customer = $stmt->fetch() ?: null;
        if (!$customer) {
            unset($_SESSION['customer_id']);
        }
    }
    return $customer;
}

function requireCustomer(PDO $pdo, string $next): array {
    $customer = currentCustomer($pdo);
    if (!$customer) {
        flash('warn', 'Zaloguj się, aby kontynuować.');
        redirect('login.php?next=' . urlencode($next));
    }
    return $customer;
}

function startCustomerSession(int $customerId): void {
    session_regenerate_id(true);
    $_SESSION['customer_id'] = $customerId;
}

function validateCustomerInput(): array {
    $first = postString('first_name');
    $last = postString('last_name');
    $email = mb_strtolower(postString('email'));
    $phone = normalizePhone(postString('phone'));
    $errors = [];
    if ($first === '' || mb_strlen($first) > 70) {
        $errors[] = 'Podaj imię (do 70 znaków).';
    }
    if ($last === '' || mb_strlen($last) > 70) {
        $errors[] = 'Podaj nazwisko (do 70 znaków).';
    }
    if ($email === '' || mb_strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Podaj poprawny adres e-mail.';
    }
    if ($phone === null) {
        $errors[] = 'Podaj poprawny numer telefonu (9 cyfr albo format międzynarodowy, np. +48 600 123 456).';
    }
    return [$errors, ['first_name' => $first, 'last_name' => $last, 'email' => $email, 'phone' => $phone]];
}

function customerConflicts(PDO $pdo, string $email, string $phone, ?int $excludeId): array {
    $stmt = $pdo->prepare('SELECT email, phone FROM customers WHERE (email = ? OR phone = ?) AND id <> ?');
    $stmt->execute([$email, $phone, $excludeId ?? 0]);
    $errors = [];
    foreach ($stmt->fetchAll() as $row) {
        if (strcasecmp($row['email'], $email) === 0) {
            $errors['email'] = 'Konto z tym adresem e-mail już istnieje.';
        }
        if ($row['phone'] === $phone) {
            $errors['phone'] = 'Konto z tym numerem telefonu już istnieje.';
        }
    }
    return array_values($errors);
}

function passwordError(string $password, string $confirm): ?string {
    if (strlen($password) < MIN_PASSWORD_LENGTH) {
        return 'Hasło musi mieć co najmniej ' . MIN_PASSWORD_LENGTH . ' znaków.';
    }
    if (strlen($password) > MAX_PASSWORD_BYTES) {
        return 'Hasło może mieć maksymalnie ' . MAX_PASSWORD_BYTES . ' znaków.';
    }
    if ($password !== $confirm) {
        return 'Hasła nie są takie same.';
    }
    return null;
}
