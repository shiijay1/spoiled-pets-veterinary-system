<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_role(['client']);

$user = current_user();
ensure_appointment_veterinarian_column();
$pets = user_pets((int) $user['id']);
$serviceOptions = services();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $petId = (int) ($_POST['pet_id'] ?? 0);
    $serviceKey = $_POST['service_key'] ?? '';
    $date = $_POST['appointment_date'] ?? '';
    $time = $_POST['appointment_time'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    $veterinarianId = null;
    $phone = trim($_POST['phone'] ?? (string) ($user['phone'] ?? ''));

    if (!is_valid_mobile_phone($phone)) {
        flash('error', 'Enter a valid mobile number starting with 09 and containing 11 digits before booking.');
    } elseif (!$petId || !isset($serviceOptions[$serviceKey]) || $date === '' || $time === '') {
        flash('error', 'Please complete the grooming booking form.');
    } elseif (date('w', strtotime($date)) === '0') {
        flash('error', 'The clinic is closed on Sundays. Please choose another date.');
    } elseif (appointment_time_unavailable($date, $time, $serviceKey)) {
        flash('error', 'Please choose a time between 8:00 AM and 5:00 PM that has not passed.');
    } elseif (appointment_time_conflicts($date, $time, $serviceKey, 1, $veterinarianId)) {
        flash('error', 'That veterinarian or service is already booked at that time. Please choose another time or veterinarian.');
    } else {
        
        $service = $serviceOptions[$serviceKey];
        save_booking_phone((int) $user['id'], $phone);
        $stmt = db()->prepare('INSERT INTO appointments (user_id, pet_id, service_key, service_name, appointment_date, appointment_time, notes, status, veterinarian_id) VALUES (?, ?, ?, ?, ?, ?, ?, "Pending", ?)');
        $stmt->execute([(int) $user['id'], $petId, $serviceKey, $service['label'], $date, $time, $notes, $veterinarianId]);
        create_notification((int) $user['id'], 'appointment_booked', 'Appointment booked', sprintf('You booked %s for %s at %s.', $service['label'], $date, substr($time, 0, 5)));
        notify_staff(
            'appointment_booked',
            'New grooming appointment',
            $user['name'] . ' booked ' . $service['label'] . ' on ' . $date . ' at ' . substr($time, 0, 5) . '.'
        );
        flash('success', 'Grooming appointment booked successfully.');
        redirect('appointments.php');
    }
}

$pageTitle = 'Book Grooming';
$activePage = 'services';
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div>
    <div class="panel">
        <div class="panel-header">
            <h1>Book Grooming</h1>
        </div>
        <?php if (!$pets): ?>
            <p class="empty-state">Add a pet from your dashboard before booking a service.</p>
        <?php else: ?>
            <form class="stack-form booking-form" method="post">
                <label>
                    Pet
                    <select name="pet_id" required>
                        <option value="">Select a pet</option>
                        <?php foreach ($pets as $pet): ?>
                            <option value="<?= (int) $pet['id'] ?>"><?= sanitize($pet['name']) ?> — <?= sanitize($pet['pet_type']) ?><?= $pet['age'] ? ' • ' . (int)$pet['age'] . ' ' . sanitize($pet['age_unit'] ?? 'years') : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    Grooming package
                    <select name="service_key" required>
                        <option value="basic_grooming">Basic Grooming - PHP 450</option>
                        <option value="full_grooming">Full Grooming - PHP 850</option>
                    </select>
                </label>
                <div class="form-row">
                    <label>
                        Date
                        <input type="date" name="appointment_date" min="<?= date('Y-m-d') ?>" required>
                    </label>
                    <label>
                        Time
                        <input type="time" name="appointment_time" max="17:00" required>
                    </label>
                </div>
                <?php if (trim((string) ($user['phone'] ?? '')) === ''): ?>
                <label>
                        Phone number
                        <input type="tel" name="phone" inputmode="numeric" pattern="09[0-9]{9}" minlength="11" maxlength="11" title="Enter 11 digits starting with 09" oninput="constrainPhoneNumber(this)" placeholder="09XXXXXXXXX" required>
                    </label>
                <?php endif; ?>
                <label>
                    Notes
                    <textarea name="notes" rows="4" placeholder="Special instructions"></textarea>
                </label>
                <button class="button" type="submit">Confirm Booking</button>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
