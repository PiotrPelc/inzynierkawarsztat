<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
require __DIR__ . '/session.php';

requirePost();
unset($_SESSION['customer_id']);
session_regenerate_id(true);
flash('ok', 'Wylogowano.');
redirect('index.php');
