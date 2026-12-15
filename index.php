<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
require __DIR__ . '/site.php';

$customer = currentCustomer($pdo);
$services = $pdo->query(
    'SELECT s.name, s.duration_minutes, s.depends_on_car_type, s.depends_on_wheel_size,
     (SELECT MIN(v.duration_minutes) FROM service_variants v WHERE v.service_id = s.id) AS min_variant
     FROM services s WHERE s.active = 1 ORDER BY s.name'
)->fetchAll();
siteHeader($pdo, 'Strona główna', 'home');
?>
<section class="panel hero">
    <h1>Warsztat samochodowy</h1>
    <?php if ($customer): ?>
        <p class="lead">Witaj, <?= e($customer['first_name']) ?>! Umów kolejną wizytę albo sprawdź swoje rezerwacje.</p>
        <div class="btn-row">
            <a class="btn btn-primary" href="booking.php">Zarezerwuj wizytę</a>
            <a class="btn" href="account.php">Moje wizyty</a>
        </div>
    <?php else: ?>
        <p class="lead">Zarezerwuj termin online. Możesz to zrobić bez zakładania konta, a po zalogowaniu zobaczysz historię i nadchodzące wizyty oraz zmienisz termin lub anulujesz rezerwację.</p>
        <div class="btn-row">
            <a class="btn btn-primary" href="booking.php">Zarezerwuj wizytę</a>
            <a class="btn" href="login.php">Zaloguj się</a>
            <a class="btn" href="register.php">Załóż konto</a>
        </div>
    <?php endif; ?>
</section>
<?php if ($services): ?>
<section class="panel">
    <h2>Nasze usługi</h2>
    <ul class="service-list">
        <?php foreach ($services as $s): ?>
            <?php
            $dependent = $s['depends_on_car_type'] || $s['depends_on_wheel_size'];
            $minutes = $dependent && $s['min_variant'] !== null ? (int)$s['min_variant'] : (int)$s['duration_minutes'];
            ?>
            <li>
                <span><?= e($s['name']) ?></span>
                <span class="muted"><?= $dependent ? 'od ' : '' ?><?= $minutes ?> min</span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
<?php siteFooter();
