<?php
declare(strict_types=1);
require __DIR__ . '/db.php';
require __DIR__ . '/site.php';

$customer = currentCustomer($pdo);
$services = $pdo->query(
    'SELECT s.id, s.name, s.duration_minutes, s.depends_on_car_type, s.depends_on_wheel_size,
     (SELECT MIN(v.duration_minutes) FROM service_variants v WHERE v.service_id = s.id) AS min_variant
     FROM services s
     WHERE s.active = 1
     ORDER BY s.name'
)->fetchAll();
$carTypes = $pdo->query('SELECT id, name FROM car_types WHERE active = 1 ORDER BY id')->fetchAll();
$wheelSizes = $pdo->query('SELECT id, size_inch FROM wheel_sizes WHERE active = 1 ORDER BY size_inch')->fetchAll();
$readonly = $customer ? ' readonly' : '';
siteHeader($pdo, 'Rezerwacja wizyty', 'booking', ['app.js']);
?>
    <header>
        <h1>Rezerwacja wizyty</h1>
        <p>Wybierz usługę, datę oraz wolny termin wizyty.</p>
    </header>
    <section class="panel">
        <label for="service">Rodzaj usługi</label>
        <select id="service" required>
            <?php foreach ($services as $service): ?>
                <?php
                $dependent = $service['depends_on_car_type'] || $service['depends_on_wheel_size'];
                $minutes = $dependent && $service['min_variant'] !== null ? (int)$service['min_variant'] : (int)$service['duration_minutes'];
                ?>
                <option
                    value="<?= (int)$service['id'] ?>"
                    data-car="<?= (int)$service['depends_on_car_type'] ?>"
                    data-wheel="<?= (int)$service['depends_on_wheel_size'] ?>">
                    <?= e($service['name']) ?> — <?= $dependent ? 'od ' : '' ?><?= $minutes ?> min
                </option>
            <?php endforeach; ?>
        </select>
        <div id="carTypeField" hidden>
            <label for="carType">Rodzaj auta</label>
            <select id="carType">
                <option value="">Wybierz rodzaj auta</option>
                <?php foreach ($carTypes as $carType): ?>
                    <option value="<?= (int)$carType['id'] ?>"><?= e($carType['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div id="wheelSizeField" hidden>
            <label for="wheelSize">Rozmiar kół</label>
            <select id="wheelSize">
                <option value="">Wybierz rozmiar kół</option>
                <?php foreach ($wheelSizes as $wheelSize): ?>
                    <option value="<?= (int)$wheelSize['id'] ?>"><?= (int)$wheelSize['size_inch'] ?>″</option>
                <?php endforeach; ?>
            </select>
        </div>
        <p class="label" id="daysLabel">Data wizyty</p>
        <input type="hidden" id="date">
        <div id="days" class="slots days" role="group" aria-labelledby="daysLabel"></div>
        <p id="daysMessage" role="status" aria-live="polite"></p>
        <p class="label">Godzina wizyty</p>
        <p id="message" role="status" aria-live="polite">
            Wybierz datę wizyty.
        </p>
        <div id="slots"></div>
    </section>
    <section class="panel">
        <h2>Dane klienta</h2>
        <?php if ($customer): ?>
            <p class="muted">Rezerwujesz jako zalogowany klient — dane pochodzą z Twojego konta (<a href="account.php?tab=data">zmień dane</a>).</p>
        <?php else: ?>
            <p class="muted">Możesz zarezerwować wizytę bez konta. <a href="login.php?next=booking.php">Zaloguj się</a> lub <a href="register.php">załóż konto</a>, aby widzieć historię wizyt i zmieniać terminy.</p>
        <?php endif; ?>
        <form id="bookingForm" data-csrf="<?= e(csrfToken()) ?>">
            <label for="firstName">Imię</label>
            <input id="firstName" name="first_name" type="text" maxlength="70" autocomplete="given-name" value="<?= $customer ? e($customer['first_name']) : '' ?>"<?= $readonly ?> required>
            <label for="lastName">Nazwisko</label>
            <input id="lastName" name="last_name" type="text" maxlength="70" autocomplete="family-name" value="<?= $customer ? e($customer['last_name']) : '' ?>"<?= $readonly ?> required>
            <label for="email">Adres e-mail</label>
            <input id="email" name="customer_email" type="email" maxlength="254" autocomplete="email" value="<?= $customer ? e($customer['email']) : '' ?>"<?= $readonly ?> required>
            <p id="selectedTime">Nie wybrano terminu.</p>
            <button id="submitButton" type="submit">
                Zarezerwuj wizytę
            </button>
            <p id="bookingMessage" role="status" aria-live="polite"></p>
        </form>
    </section>
<?php siteFooter();
