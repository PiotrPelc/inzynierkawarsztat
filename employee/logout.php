<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

requirePost();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'httponly' => true, 'samesite' => 'Strict', 'secure' => $p['secure']]);
}
session_destroy();
redirect('login.php');
