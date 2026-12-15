<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
redirect(empty($_SESSION['employee_id']) ? 'login.php' : 'schedule.php');
