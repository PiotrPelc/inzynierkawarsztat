<?php
declare(strict_types=1);
require __DIR__ . '/session.php';

function weekdayName(DateTimeInterface $date): string {
    return ['poniedziałek', 'wtorek', 'środa', 'czwartek', 'piątek', 'sobota', 'niedziela'][(int)$date->format('N') - 1];
}

function statusLabel(string $status): string {
    return ['pending' => 'Oczekująca', 'confirmed' => 'Potwierdzona', 'cancelled' => 'Anulowana', 'completed' => 'Zrealizowana'][$status] ?? $status;
}

function siteHeader(PDO $pdo, string $title, string $active = '', array $scripts = []): void {
    $customer = currentCustomer($pdo);
    $links = [['home', 'index.php', 'Strona główna'], ['booking', 'booking.php', 'Rezerwacja wizyty']];
    echo '<!DOCTYPE html><html lang="pl"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($title) . ' — warsztat samochodowy</title>'
        . '<link rel="stylesheet" href="style.css"><script src="site.js" defer></script>';
    foreach ($scripts as $script) {
        echo '<script src="' . e($script) . '" defer></script>';
    }
    echo '</head><body><nav class="sitenav"><a class="brand" href="index.php">Warsztat samochodowy</a><div class="links">';
    foreach ($links as [$key, $href, $label]) {
        echo '<a href="' . $href . '"' . ($key === $active ? ' class="current"' : '') . '>' . e($label) . '</a>';
    }
    if ($customer) {
        echo '<a href="account.php"' . ($active === 'account' ? ' class="current"' : '') . '>Moje konto</a></div>'
            . '<form method="post" action="logout.php">' . csrfField()
            . '<button type="submit" class="link-button">Wyloguj (' . e($customer['first_name']) . ')</button></form>';
    } else {
        echo '</div><div class="nav-right">'
            . '<a href="login.php"' . ($active === 'login' ? ' class="current"' : '') . '>Zaloguj się</a>'
            . '<a href="register.php"' . ($active === 'register' ? ' class="current"' : '') . '>Załóż konto</a></div>';
    }
    echo '</nav><main class="container">';
    foreach ($_SESSION['flash'] ?? [] as [$type, $message]) {
        echo '<div class="alert alert-' . e($type) . '" role="status">' . e($message) . '</div>';
    }
    unset($_SESSION['flash']);
}

function siteFooter(): void
{
    echo '</main></body></html>';
}
