<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_role(['client']);

$user        = current_user();
ensure_veterinarian_availability_column();
ensure_appointment_veterinarian_column();
$veterinarians = db()->query("SELECT id, name, is_available_for_booking FROM users WHERE role IN ('veterinarian', 'owner') ORDER BY name ASC")->fetchAll();
$pets        = user_pets((int) $user['id']);
$allServices = services();

$serviceKey = trim($_GET['service'] ?? $_POST['service_key'] ?? '');

if (!isset($allServices[$serviceKey])) {
    flash('error', 'Invalid service selected.');
    redirect('services.php');
}

$service = $allServices[$serviceKey];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ensure_appointment_medical_history_column();
    $petId = (int) ($_POST['pet_id'] ?? 0);
    $date  = $_POST['appointment_date'] ?? '';
    $time  = $_POST['appointment_time'] ?? '';
    $veterinarianIdRaw = trim((string) ($_POST['veterinarian_id'] ?? ''));
    $veterinarianId = null;
    $invalidVeterinarian = false;
    $unavailableVeterinarian = false;
    if ($veterinarianIdRaw !== '' && !is_grooming_service($serviceKey)) {
        $parsedVeterinarianId = filter_var($veterinarianIdRaw, FILTER_VALIDATE_INT);
        if ($parsedVeterinarianId === false || $parsedVeterinarianId < 1) {
            $invalidVeterinarian = true;
        } else {
            $vetStmt = db()->prepare("SELECT id, is_available_for_booking FROM users WHERE id = ? AND role IN ('veterinarian', 'owner') LIMIT 1");
            $vetStmt->execute([(int) $parsedVeterinarianId]);
            $selectedVet = $vetStmt->fetch();
            $veterinarianId = $selectedVet ? (int) $parsedVeterinarianId : null;
            $invalidVeterinarian = $veterinarianId === null;
            $unavailableVeterinarian = $selectedVet && !(bool) $selectedVet['is_available_for_booking'];
        }
    }
    $notes = trim($_POST['notes'] ?? '');
    $phone = trim($_POST['phone'] ?? (string) ($user['phone'] ?? ''));


    if (!is_valid_mobile_phone($phone)) {
        flash('error', 'Enter a valid mobile number starting with 09 and containing 11 digits before booking.');
    } elseif (!$petId || $date === '' || $time === '') {
        flash('error', 'Please fill in all required fields.');
    } elseif ($invalidVeterinarian) {
        flash('error', 'Please select a valid veterinarian.');
    } elseif ($unavailableVeterinarian) {
        flash('error', 'That veterinarian is currently out. Please choose someone else or select no preference.');
    } elseif (date('w', strtotime($date)) === '0') {
        flash('error', 'The clinic is closed on Sundays. Please choose another date.');
    } elseif (appointment_time_unavailable($date, $time, $serviceKey)) {
        flash('error', 'Please choose a time between 8:00 AM and 5:00 PM that has not passed.');
    } elseif (appointment_time_conflicts($date, $time, $serviceKey, 1, $veterinarianId)) {
        flash('error', 'That veterinarian or service is already booked at that time. Please choose another time or veterinarian.');
    } else {
        $medHistoryPath = null;
        $file = $_FILES['medical_history'] ?? null;
        if ($file && $file['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true) || $file['size'] > 5 * 1024 * 1024) {
                flash('error', 'Medical history must be a PDF, JPG, or PNG under 5MB.');
                redirect('book-service.php?service=' . urlencode($serviceKey));
            }
            $filename = uniqid('mh_', true) . '.' . $ext;
            $dest     = __DIR__ . '/uploads/medical-history/' . $filename;
            if (move_uploaded_file($file['tmp_name'], $dest)) {
                $medHistoryPath = 'uploads/medical-history/' . $filename;
            }
        }
        
        save_booking_phone((int) $user['id'], $phone);
        $stmt = db()->prepare('INSERT INTO appointments (user_id, pet_id, service_key, service_name, appointment_date, appointment_time, notes, status, medical_history_path, veterinarian_id) VALUES (?, ?, ?, ?, ?, ?, ?, "Pending", ?, ?)');
        $stmt->execute([(int) $user['id'], $petId, $serviceKey, $service['label'], $date, $time, $notes, $medHistoryPath, $veterinarianId]);
        create_notification((int) $user['id'], 'appointment_booked', 'Appointment booked', sprintf('You booked %s for %s at %s.', $service['label'], $date, substr($time, 0, 5)));
        $staffMessage = $user['name'] . ' booked ' . $service['label'] . ' on ' . $date . ' at ' . substr($time, 0, 5) . '.';
        if ($veterinarianId !== null) {
            create_notification($veterinarianId, 'appointment_booked', 'Appointment assigned to you', $staffMessage);
        } else {
            notify_staff('appointment_booked', 'New appointment booked', $staffMessage);
        }
        flash('success', $service['label'] . ' appointment booked successfully.');
        redirect('appointments.php');
    }
}

$pageTitle  = 'Book ' . $service['label'];
$activePage = 'services';
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div>
<section>
    <div class="panel">
        <div class="panel-header">
            <h1>Book <?= sanitize($service['label']) ?></h1>
            <a class="button button-small button-secondary" href="services.php">← Back</a>
        </div>
       <?php if (!$pets): ?>
            <p class="empty-state">Add a pet from your dashboard before booking a service.</p>
        <?php else: ?>
            <form class="stack-form booking-form" method="post" enctype="multipart/form-data">
                <input type="hidden" name="service_key" value="<?= sanitize($serviceKey) ?>">
                <label>
                    Pet
                    <select name="pet_id" required>
                        <option value="">Select a pet</option>
                        <?php foreach ($pets as $pet): ?>
                            <option value="<?= (int) $pet['id'] ?>">
                                <?= sanitize($pet['name']) ?> — <?= sanitize($pet['pet_type']) ?><?= $pet['age'] ? ' • ' . (int)$pet['age'] . ' ' . sanitize($pet['age_unit'] ?? 'years') : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <?php if (!is_grooming_service($serviceKey)): ?>
                <label>
                    Preferred Veterinarian
                    <select name="veterinarian_id">
                        <option value="">No preference</option>
                        <?php foreach ($veterinarians as $veterinarian): ?>
                            <option value="<?= (int) $veterinarian['id'] ?>" <?= !(bool) $veterinarian['is_available_for_booking'] ? 'disabled' : '' ?>><?= sanitize($veterinarian['name']) ?><?= !(bool) $veterinarian['is_available_for_booking'] ? ' (Out)' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <?php endif; ?>
                <div class="form-row">
                    <label>
                        Date
                        <input type="date" name="appointment_date" id="bookDate"
                               min="<?= date('Y-m-d') ?>" max="<?= date('Y') ?>-12-31"
                               required onchange="enforceTimeMin('bookDate','bookTime')">
                    </label>
                    <label>
                        Time
                        <input type="time" name="appointment_time" id="bookTime" max="17:00" required>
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
                    <textarea name="notes" rows="4" placeholder="Special instructions or concerns"></textarea>
                </label>
                <label>
                    Pet Medical History <span class="pill-muted" style="font-size:0.75rem;font-weight:400;">Optional — PDF, JPG, PNG (max 5MB)</span>
                    <input type="file" name="medical_history" accept=".pdf,.jpg,.jpeg,.png">
                </label>

                <?php
                $agreements = [
                    'basic_grooming'    => 'I understand that my pet will be handled with care during the grooming session. I consent to the Basic Grooming procedure and acknowledge that Special Pets Clinic is not liable for any pre-existing skin or coat conditions discovered during the service.',
                    'full_grooming'     => 'I consent to the Full Grooming package, which includes bathing, trimming, and coat treatment. I acknowledge that Special Pets Clinic is not liable for any pre-existing skin, coat, or health conditions discovered during the session.',
                    'vaccination'       => 'I consent to the vaccination of my pet. I understand that mild side effects such as lethargy or swelling at the injection site may occur. I confirm that my pet\'s prior vaccination history has been fully disclosed to the clinic.',
                    'consultation'      => 'I consent to a veterinary consultation for my pet. I understand that the veterinarian\'s assessment is advisory, and I take responsibility for following any prescribed treatment or recommendations.',
                    'deworming'         => 'I consent to the deworming procedure for my pet. I confirm that my pet has not previously shown adverse reactions to deworming medication. I understand that mild digestive side effects may occur after treatment.',
                    'ultrasound'        => 'I consent to the ultrasound diagnostic procedure for my pet. I understand that ultrasound is a non-invasive diagnostic tool, and the results will be interpreted by the veterinarian.',
                    'delivery'          => 'I consent to the delivery procedure (Cesarean or Normal) for my pet. I acknowledge the surgical risks involved and authorize the veterinary team to perform all necessary procedures to ensure the safety of my pet and offspring.',
                    'fecal_smear'       => 'I consent to a Direct Fecal Smear examination for my pet. I understand that the collected sample will be used for diagnostic purposes only and results will be provided by the veterinarian.',
                    'kapon'             => 'I consent to the neutering/spaying (Kapon) procedure for my pet. I understand the surgical risks and post-operative care requirements, and I confirm that my pet is in suitable health for anesthesia.',
                    'skin_scraping'     => 'I consent to the skin scraping diagnostic procedure. I understand it may cause minor discomfort to my pet and that the sample will be used solely for diagnostic analysis.',
                    'blood_testing'     => 'I consent to blood collection from my pet for diagnostic testing. I understand that the results will be reviewed and interpreted by the veterinarian.',
                    'smear_testing'     => 'I consent to the smear test procedure for my pet. I understand that the collected sample will be used for microscopic examination and diagnostic purposes.',
                    'oral_prophylaxis'  => 'I consent to the dental cleaning (Oral Prophylaxis) procedure for my pet. I understand that sedation or anesthesia may be required for a thorough and safe cleaning.',
                    'progesterone_test' => 'I consent to the progesterone hormone test for my pet for breeding assessment purposes. I understand the procedure involves blood collection and results will be provided by the veterinarian.',
                ];
                $agreementText = $agreements[$serviceKey] ?? null;
                ?>
                <?php if ($agreementText): ?>
                <div class="service-agreement-wrapper">
                    <div class="service-agreement-box">
                        <p class="service-agreement-title">Service Agreement</p>
                        <p class="service-agreement-text"><?= sanitize($agreementText) ?></p>
                    </div>
                    <div class="service-agreement-check">
                        <input type="checkbox" id="agreeCheckbox" onchange="toggleBookBtn()">
                        <span>I have read and agree to the terms above</span>
                    </div>
                </div>
                <?php endif; ?>

                <button class="button" type="submit" id="bookConfirmBtn" <?= $agreementText ? 'disabled' : '' ?>>Confirm Booking</button>
            </form>
        <?php endif; ?>
    </div>
</section>
    </div>
</section>
<script>
function toggleBookBtn() {
    const cb  = document.getElementById('agreeCheckbox');
    const btn = document.getElementById('bookConfirmBtn');
    if (cb && btn) btn.disabled = !cb.checked;
}

function enforceTimeMin(dateId, timeId) {
    const dateEl = document.getElementById(dateId);
    const timeEl = document.getElementById(timeId);
    const now    = new Date();
    const today  = [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-');
    timeEl.max = '17:00';
    if (dateEl.value === today) {
        const currentTime = String(now.getHours()).padStart(2,'0') + ':' + String(now.getMinutes()).padStart(2,'0');
        timeEl.min = currentTime > '08:00' ? currentTime : '08:00';
    } else {
        timeEl.min = '08:00';
    }
}
document.addEventListener('DOMContentLoaded', () => enforceTimeMin('bookDate', 'bookTime'));
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
