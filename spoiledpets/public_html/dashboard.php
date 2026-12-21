<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_login();

// ================= CHATBOT HANDLER =================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['action'] ?? '') === 'chatbot') {
    // Clear any previous output buffer and return clean JSON
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    ini_set('display_errors', '0');
    error_reporting(E_ALL);

    $input   = json_decode(file_get_contents('php://input'), true);
    $rawMessage = trim((string) ($input['message'] ?? ''));

    if ($rawMessage === '') {
        echo json_encode(['reply' => 'Please type a message.']);
        exit;
    }

    $message = strtolower($rawMessage);
    $message = preg_replace('/[^\p{L}\p{N}\s]/u', '', $message); 

    $services = [
        'grooming' => [
            'keywords' => ['groom', 'bath', 'paligo', 'gupit', 'trim', 'haircut', 'buhok'],
            'reply' => "✂️ Grooming Services:\n• Basic Grooming: PHP 350.00 – 550.00\n• Full Grooming: PHP 700.00 – 1,000.00\n\nRates vary based on pet size and coat condition. Would you like to book an appointment? 🐾"
        ],
        'kapon' => [
            'keywords' => ['kapon', 'castrat', 'neuter', 'spay', 'pipon'],
            'reply' => "🐾 Low-Cost Kapon: PHP 1,500.00\nIncludes the standard procedure. Please contact your nearest branch to schedule pre-op preparation for your pet!"
        ],
        'vaccine' => [
            'keywords' => ['vaccin', 'bakuna', 'shot', 'turok', 'immuniz', 'anti rabies'],
            'reply' => "💉 Vaccination Services:\n• Puppy Vaccination: PHP 650.00\nOur vets will recommend the proper vaccine schedule tailored to your pet's age and health history."
        ],
        'deworming' => [
            'keywords' => ['deworm', 'purga', 'worm', 'bulate'],
            'reply' => "💊 Deworming Rate: PHP 250.00\nRecommended every 3 to 6 months to keep your pet entirely parasite-free! 🐾"
        ],
        'consultation' => [
            'keywords' => ['consult', 'checkup', 'check up', 'tingin', 'exam', 'vet', 'doktor', 'sakit'],
            'reply' => "🩺 Consultation Fee: PHP 300.00\nBring your pet to any of our 3 branches for a thorough physical examination and wellness check-up!"
        ],
        'delivery' => [
            'keywords' => ['delivery', 'cesarean', 'cs', 'anak', 'manganak', 'labor', 'buntis', 'pregnant'],
            'reply' => "🍼 Delivery Procedures:\n• Cesarean / Normal Delivery: PHP 3,500.00\nPlease contact our clinic right away if your pet is currently in labor!"
        ],
        'ultrasound' => [
            'keywords' => ['ultrasound', 'scan', 'imaging'],
            'reply' => "🔬 Ultrasound Rate: PHP 800.00"
        ],
        'dental' => [
            'keywords' => ['dental', 'oral', 'teeth', 'cleaning', 'prophylaxis', 'ngipin', 'baho hininga'],
            'reply' => "🦷 Oral Prophylaxis (Dental Cleaning): PHP 600.00"
        ],
        'supplies' => [
            'keywords' => [
                'supplies', 'supply', 'product', 'products', 'item', 'items', 'food', 'accessories', 'vitamins', 
                'pet supplies', 'pagkain', 'gamit', 'appemed', 'atheimix', 'butaphan', 'calcitone', 'carbon pet training fee pads', 
                'cyclovet', 'dectoprid', 'derm care', 'doxicure', 'enerpro', 'forgrow', 'garden fresh', 'hermafervit', 
                'ketohex', 'maropiject', 'meloral', 'milk delight', 'neolin', 'oraldox', 'pet diaper', 'primal tab', 
                'dog leash', 'latex pet ball', 'pet bed', 'pet brush', 'pet cloth', 'poop bag', 'stainless pet bowl', 
                'tender cleansing', 'absorbent pads'
            ],
            'reply' => "🛍️ Pet Products & Supplies Available:\n"
                     . "• Medicines & Supplements: Appemed, Atheimix, Butaphan, Calcitone, Cyclovet, Dectoprid (Cats/Dogs), Derm Care, Doxicure, Enerpro, Forgrow Forte, Hermafervit, Ketohex (Shampoo/Soap), Maropiject, Meloral, Milk Delight, Neolin, Oraldox, Primal Tab\n"
                     . "• Care & Training: Carbon Training Pee Pads, Ultra Absorbent Pads, Pet Diapers (Male/Female), Poop Bag Dispenser, Garden Fresh & Clean Moisturizing, Tender Cleansing Conditioning\n"
                     . "• Accessories & Toys: SD Dog Leash, Latex Pet Balls (Blue/Orange), Rattan Pet Beds, Standard Pet Beds, Pet Brushes (Blue/Pink), SD Pet Cloth, Stainless Steel Pet Bowls 🐾"
        ],
        'lab' => [
            'keywords' => ['blood', 'cbc', 'fecal', 'poop', 'tae', 'dumi', 'skin', 'galis', 'scraping', 'progesterone', 'smear', 'test', 'laboratory'],
            'reply' => "🔬 Diagnostics & Laboratory Tests:\n• Blood Testing / CBC: PHP 500.00\n• Ultrasound / Progesterone Test: PHP 800.00 each\n• Skin Scraping / Smear Testing: PHP 350.00 each\n• Direct Fecal Smear: PHP 300.00"
        ]
    ];

    $branchesInfo = "We have 3 branches ready to serve you:\n"
                  . "📍 Vista Verde: 15 Residencia De Madrid St., Cainta Rizal | 📞 09493562101\n"
                  . "📍 Angono: 27 Manila East Road, Angono Rizal | 📞 09568997522\n"
                  . "📍 Taytay: 32 Rizal Ave San Isidro, Taytay Rizal | 📞 09218412552";

    $hasKeyword = function(array $words) use ($message) {
        foreach ($words as $w) {
            if (mb_strpos($message, $w) !== false) {
                return true;
            }
        }
        return false;
    };

    $isEmergencyIntent = $hasKeyword(['emergency', 'urgent', 'sick', 'dying', 'agad', 'lala', 'dumudugo']);
    $isBookingIntent   = $hasKeyword(['book', 'appointment', 'reserve', 'paano mag book', 'saan mag book']);
    $isHoursIntent     = $hasKeyword(['hour', 'open', 'close', 'schedule', 'time', 'when', 'oras', 'bukas']);
    $isPriceIntent     = $hasKeyword(['how much', 'magkano', 'price', 'pricing', 'cost', 'fee', 'rate', 'kano', 'hm']);
    $isLocationIntent  = $hasKeyword(['location', 'address', 'where', 'find', 'branch', 'saan']);
    $isGreetingIntent  = $hasKeyword(['hi', 'hello', 'hey', 'kamusta', 'kumusta', 'good morning', 'good afternoon', 'good evening']);

    $reply = null;

    if ($isEmergencyIntent) {
        $reply = "🚨 EMERGENCY ASSISTANCE:\nIf your pet is in critical condition, please rush them or call your nearest branch immediately:\n📞 Vista Verde: 09493562101\n📞 Angono: 09568997522\n📞 Taytay: 09218412552";
    } elseif ($isBookingIntent) {
        $reply = "📅 To book an appointment, simply click the 'Book now' button on your dashboard or head over to the 'Appointments' tab in the sidebar!";
    } elseif ($isHoursIntent) {
        $reply = "🕘 We are open Monday to Sunday, 8:00 AM – 5:00 PM across all our branches!";
    } elseif ($isLocationIntent) {
        $reply = $branchesInfo;
    } elseif ($isGreetingIntent && strlen($message) < 15) {
        $reply = "Hello! Welcome to Spoiled Pets! 🐾 How can I help you and your fur baby today? You can ask about our services, products, prices, clinic hours, or branches! 😊";
    } else {
        $matchedServiceReply = null;
        $matchedAnyService = false;

        foreach ($services as $data) {
            foreach ($data['keywords'] as $kw) {
                if (mb_strpos($message, $kw) !== false) {
                    $matchedAnyService = true;
                    $matchedServiceReply = $data['reply'];
                    break 2;
                }
            }
        }

        if ($matchedAnyService) {
            $reply = $matchedServiceReply;
        } elseif ($isPriceIntent || mb_strpos($message, 'price list') !== false || mb_strpos($message, 'listahan') !== false) {
            $reply = "💰 Spoiled Pets Official Price List:\n\n"
                   . "• Consultation: PHP 300.00\n"
                   . "• Basic Grooming: PHP 350.00 – 550.00\n"
                   . "• Full Grooming: PHP 700.00 – 1,000.00\n"
                   . "• Puppy Vaccination: PHP 650.00\n"
                   . "• Deworming: PHP 250.00\n"
                   . "• Oral Prophylaxis: PHP 600.00\n"
                   . "• Low-Cost Kapon: PHP 1,500.00\n"
                   . "• Cesarean / Delivery: PHP 3,500.00\n"
                   . "• Lab Tests & Diagnostics: PHP 300.00 – 800.00";
        }
    }

    if ($reply === null) {
        $reply = "I'd love to help you with that! Try asking about our services, product supplies (medicines, pet food, accessories), prices, branch locations, or clinic hours. 🐾\n\n" . $branchesInfo;
    }

    echo json_encode(['reply' => $reply]);
    exit;
}
// ================= END CHATBOT HANDLER =================

$user = current_user();
if ($user['role'] === 'veterinarian') {
    ensure_veterinarian_availability_column();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_veterinarian_availability'])) {
        $isAvailable = isset($_POST['is_available_for_booking']) ? 1 : 0;
        db()->prepare('UPDATE users SET is_available_for_booking = ? WHERE id = ? AND role = "veterinarian"')
            ->execute([$isAvailable, (int) $user['id']]);
        flash('success', $isAvailable ? 'You are now available for online bookings.' : 'You are now marked out and will not appear as bookable.');
        redirect('dashboard.php');
    }
    $availabilityStmt = db()->prepare('SELECT is_available_for_booking FROM users WHERE id = ?');
    $availabilityStmt->execute([(int) $user['id']]);
    $veterinarianAvailable = (bool) $availabilityStmt->fetchColumn();
}
$customerNumber = null;
if ($user['role'] === 'client') {
    $customerNumberStmt = db()->prepare('SELECT ' . customer_number_sql('u') . ' AS customer_number FROM users u WHERE u.id = ? AND u.role = "client"');
    $customerNumberStmt->execute([(int) $user['id']]);
    $customerNumber = (int) $customerNumberStmt->fetchColumn();
}
$dashboardRoleLabel = match ($user['role']) {
    'client' => 'Customer',
    'staff' => 'Staff',
    'owner' => 'Owner',
    'veterinarian' => 'Veterinarian',
    'admin' => 'Admin',
    default => 'User',
};

// Ensure age_unit column exists
try { db()->exec("ALTER TABLE pets ADD COLUMN age_unit VARCHAR(10) NOT NULL DEFAULT 'years'"); } catch (\PDOException) {}
try { db()->exec("ALTER TABLE pets ADD COLUMN weight_kg DECIMAL(7,2) DEFAULT NULL"); } catch (\PDOException) {}
try { db()->exec("ALTER TABLE pets ADD COLUMN size VARCHAR(10) DEFAULT NULL"); } catch (\PDOException) {}

function pet_size_from_weight(string $type, float $weight): string
{
    $limits = match (strtolower($type)) {
        'dog' => [10, 25], 'cat' => [4, 8], 'rabbit' => [2, 5],
        'bird' => [0.5, 2], 'hamster' => [0.1, 0.25], 'guinea pig' => [0.7, 1.2],
        default => [5, 20],
    };
    return $weight < $limits[0] ? 'Small' : ($weight < $limits[1] ? 'Medium' : 'Large');
}

function normalize_pet_age(int $age, string $unit): array
{
    if ($unit === 'months' && $age > 0 && $age % 12 === 0) {
        return [(int) ($age / 12), 'years'];
    }
    if ($unit === 'weeks' && $age > 0 && $age % 52 === 0) {
        return [(int) ($age / 52), 'years'];
    }
    if ($unit === 'weeks' && $age > 0 && $age % 4 === 0) {
        return [(int) ($age / 4), 'months'];
    }
    return [$age, $unit];
}

function pet_age_within_limit(int $age, string $unit): bool
{
    $maxAge = ['weeks' => 1560, 'months' => 360, 'years' => 30];
    return $age >= 0 && $age <= ($maxAge[$unit] ?? -1);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_pet'])) {
    require_role(['client']);
    $petId   = (int) ($_POST['pet_id'] ?? 0);
    $name    = trim($_POST['pet_name'] ?? '');
    $type    = trim($_POST['pet_type'] ?? '');
    $breed   = trim($_POST['breed'] ?? '');
    $age     = trim($_POST['age'] ?? '');
    $ageUnit = in_array($_POST['age_unit'] ?? '', ['weeks', 'months', 'years'], true) ? $_POST['age_unit'] : 'years';
    $weightRaw = trim($_POST['weight_kg'] ?? '');
    $weight = $weightRaw === '' ? null : filter_var($weightRaw, FILTER_VALIDATE_FLOAT);

    if ($name === '' || mb_strlen($name) > 30 || $type === '' || ($age !== '' && (!ctype_digit($age) || !pet_age_within_limit((int) $age, $ageUnit))) || ($weightRaw !== '' && ($weight === false || $weight <= 0 || $weight > 150))) {
        flash('error', 'Enter a pet name with no more than 30 characters, a type, an age up to 30 years, and a weight from 0.01 to 150 kg when supplied.');
    } else {
        if ($age !== '') {
            [$age, $ageUnit] = normalize_pet_age((int) $age, $ageUnit);
        }
        $size = $weight === null ? null : pet_size_from_weight($type, (float) $weight);
        $stmt = db()->prepare('UPDATE pets SET name=?, pet_type=?, breed=?, age=?, age_unit=?, weight_kg=?, size=? WHERE id=? AND user_id=?');
        $stmt->execute([$name, $type, $breed, $age !== '' ? (int) $age : null, $ageUnit, $weight, $size, $petId, (int) $user['id']]);
        create_notification((int) $user['id'], 'pet_updated', 'Pet profile updated', sprintf('You updated %s’s pet profile.', $name));
        flash('success', 'Pet updated.');
        redirect('dashboard.php');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_pet'])) {
    require_role(['client']);
    $petId = (int) ($_POST['pet_id'] ?? 0);
    $petStmt = db()->prepare('SELECT name FROM pets WHERE id = ? AND user_id = ? LIMIT 1');
    $petStmt->execute([$petId, (int) $user['id']]);
    $petName = (string) ($petStmt->fetchColumn() ?: 'a pet');
    db()->prepare('DELETE FROM pets WHERE id=? AND user_id=?')->execute([$petId, (int) $user['id']]);
    create_notification((int) $user['id'], 'pet_removed', 'Pet profile removed', sprintf('You removed %s from your pet profiles.', $petName));
    flash('success', 'Pet removed.');
    redirect('dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_pet'])) {
    require_role(['client']);
    $name     = trim($_POST['pet_name'] ?? '');
    $type     = trim($_POST['pet_type'] ?? '');
    $breed    = trim($_POST['breed'] ?? '');
    $age      = trim($_POST['age'] ?? '');
    $ageUnit  = $_POST['age_unit'] ?? '';
    $weightRaw = trim($_POST['weight_kg'] ?? '');
    $weight = filter_var($weightRaw, FILTER_VALIDATE_FLOAT);

    if ($name === '' || mb_strlen($name) > 30 || $type === '' || $breed === '' || $age === '' || !ctype_digit($age) || !in_array($ageUnit, ['weeks', 'months', 'years'], true) || !pet_age_within_limit((int) $age, $ageUnit) || $weight === false || $weight <= 0 || $weight > 150) {
        flash('error', 'Please enter a pet name with no more than 30 characters and complete the other pet details correctly.');
    } else {
        [$age, $ageUnit] = normalize_pet_age((int) $age, $ageUnit);
        $size = pet_size_from_weight($type, (float) $weight);
        $stmt = db()->prepare('INSERT INTO pets (user_id, name, pet_type, breed, age, age_unit, weight_kg, size) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([(int) $user['id'], $name, $type, $breed, (int) $age, $ageUnit, $weight, $size]);
        create_notification(
            (int) $user['id'],
            'pet_added',
            'Pet added',
            sprintf('You added %s to your pet profiles.', $name)
        );
        flash('success', 'Pet profile added.');
        redirect('dashboard.php');
    }
}

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
$pets = $user['role'] === 'client' ? user_pets((int) $user['id']) : [];
$appointments = appointment_list($user['role'], (int) $user['id']);
$items = inventory_items();
$kpiSummary = null;
if (in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)) {
    $todayStmt = db()->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status <> 'Cancelled'");
    $todayStmt->execute([date('Y-m-d')]);
    $pendingCount = (int) db()->query("SELECT COUNT(*) FROM appointments WHERE status = 'Pending'")->fetchColumn();
    $lowStockCount = 0;
    $outOfStockCount = 0;
    foreach ($items as $item) {
        $stockStatus = inventory_status_from_quantity((int) $item['quantity']);
        if ($stockStatus === 'Low Stock') $lowStockCount++;
        if ($stockStatus === 'Out of Stock') $outOfStockCount++;
    }
    $kpiSummary = [
        'appointments_today' => (int) $todayStmt->fetchColumn(),
        'pending' => $pendingCount,
        'low_stock' => $lowStockCount + $outOfStockCount,
        'out_of_stock' => $outOfStockCount,
    ];
}
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="dashboard-main">
        <section class="dashboard-banner">
            <div>
                <p class="eyebrow">Welcome back, <?= sanitize($user['name']) ?></p>
                <h1><?= sanitize($dashboardRoleLabel) ?> Dashboard</h1>
                <?php if ($customerNumber): ?><p class="pill-muted" style="display:inline-flex;margin:8px 0 0;">Customer ID <?= customer_identifier($customerNumber) ?></p><?php endif; ?>
            </div>
            <?php if ($user['role'] === 'veterinarian'): ?>
                <form method="post" style="display:flex;align-items:center;gap:12px;padding:14px 18px;background:#fff;border:1px solid #ead9c2;border-radius:14px;">
                    <input type="hidden" name="toggle_veterinarian_availability" value="1">
                    <span style="font-weight:700;color:<?= $veterinarianAvailable ? '#16803c' : '#777' ?>;" aria-live="polite"><?= $veterinarianAvailable ? 'In — available for bookings' : 'Out — unavailable for bookings' ?></span>
                    <label style="position:relative;display:inline-flex;width:52px;height:30px;cursor:pointer;">
                        <input type="checkbox" name="is_available_for_booking" value="1" aria-label="Available for online bookings" onchange="this.form.submit()" <?= $veterinarianAvailable ? 'checked' : '' ?> style="position:absolute;opacity:0;width:1px;height:1px;">
                        <span aria-hidden="true" style="position:absolute;inset:0;border-radius:20px;background:<?= $veterinarianAvailable ? '#22a447' : '#a7a7a7' ?>;transition:.2s;"></span>
                        <span aria-hidden="true" style="position:absolute;top:4px;left:<?= $veterinarianAvailable ? '26px' : '4px' ?>;width:22px;height:22px;border-radius:50%;background:#fff;transition:.2s;pointer-events:none;"></span>
                    </label>
                </form>
            <?php endif; ?>
        </section>

        <?php if ($user['role'] === 'client'): ?>
            <section class="card-grid">
                <article class="panel">
                    <div class="panel-header">
                        <h3>My pets</h3>
                        <a class="button button-small" href="services.php">Book now</a>
                    </div>
                    <?php if (!$pets): ?>
                        <p class="empty-state">No pets added yet.</p>
                    <?php else: ?>
                        <?php $showAllPets = ($_GET['all_pets'] ?? '') === '1'; $petLimit = 4; ?>
                        <div class="mini-list">
                            <?php foreach (($showAllPets ? $pets : array_slice($pets, 0, $petLimit)) as $pet): ?>
                                <div class="mini-card dashboard-pet-card">
                                    <div class="dashboard-pet-copy">
                                        <strong><?= sanitize($pet['name']) ?></strong>
                                        <span><?= sanitize($pet['pet_type']) ?><?= $pet['breed'] ? ' • ' . sanitize($pet['breed']) : '' ?><?= $pet['age'] ? ' • ' . (int)$pet['age'] . ' ' . sanitize($pet['age_unit'] ?? 'years') : '' ?></span>
                                    </div>
                                    <button class="table-action" onclick="openPetEdit(<?= htmlspecialchars(json_encode([
                                        'id'      => (int) $pet['id'],
                                        'name'    => $pet['name'],
                                        'type'    => $pet['pet_type'],
                                        'breed'   => $pet['breed'] ?? '',
                                        'age'     => $pet['age'] ?? '',
                                        'ageUnit' => $pet['age_unit'] ?? 'years',
                                        'weight'  => $pet['weight_kg'] ?? '',
                                    ]), ENT_QUOTES) ?>)">Edit</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if (!$showAllPets && count($pets) > $petLimit): ?>
                            <a class="view-all-link" href="dashboard.php?all_pets=1">View all <?= count($pets) ?> pets →</a>
                        <?php elseif ($showAllPets && count($pets) > $petLimit): ?>
                            <a class="view-all-link" href="dashboard.php">Show less ↑</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </article>

                <article class="panel">
                    <h3>Add pet</h3>
                    <form class="stack-form" method="post">
                        <input type="hidden" name="add_pet" value="1">
                        <input type="text" name="pet_name" placeholder="Pet name" required maxlength="30" pattern="[^0-9]+" title="Pet name must be 30 characters or fewer and must not contain numbers" oninput="this.value=this.value.replace(/[0-9]/g,'')">
                        <select id="addPetTypeChoice" required aria-label="Animal type">
                            <option value="">Select animal</option>
                            <option>Dog</option><option>Cat</option><option>Rabbit</option><option>Bird</option>
                            <option>Hamster</option><option>Guinea Pig</option><option>Other</option>
                        </select>
                        <input type="hidden" name="pet_type" id="addPetType">
                        <input type="text" id="addPetTypeOther" placeholder="Enter animal type" aria-label="Other animal type" hidden>
                        <select id="addPetBreedChoice" aria-label="Breed" required>
                            <option value="Unknown">Unknown</option>
                            <option value="Other">Other</option>
                        </select>
                        <input type="hidden" name="breed" id="addPetBreed">
                        <input type="text" id="addPetBreedOther" placeholder="Enter breed" aria-label="Other breed" hidden>
                        <div class="form-row">
                            <input type="text" id="addPetSize" placeholder="Size" aria-label="Size" readonly>
                            <input class="weight-input" type="number" name="weight_kg" id="addPetWeight" placeholder="Weight (kg)" aria-label="Weight in kilograms" min="0.01" max="150" step="0.01" required>
                        </div>
                        <div class="form-row">
                            <input class="age-input" type="number" name="age" id="addPetAge" placeholder="Age" min="0" max="30" step="1" required>
                            <select name="age_unit" id="addPetAgeUnit" required>
                                <option value="weeks">Weeks</option>
                                <option value="months">Months</option>
                                <option value="years" selected>Years</option>
                            </select>
                        </div>
                        <button class="button" type="submit">Save Pet</button>
                    </form>
                </article>
            </section>
        <?php else: ?>
            <section class="kpi-summary-section" aria-label="Dashboard KPI summary">
                <div class="kpi-grid" aria-label="Key performance indicators">
                    <a class="kpi-card kpi-card-appointments" href="appointments.php">
                        <span class="kpi-label">Total appointments today</span>
                        <strong class="kpi-value"><?= $kpiSummary['appointments_today'] ?></strong>
                        <span class="kpi-note">Scheduled for <?= date('M j') ?></span>
                    </a>
                    <a class="kpi-card kpi-card-pending" href="appointments.php">
                        <span class="kpi-label">Pending approvals</span>
                        <strong class="kpi-value"><?= $kpiSummary['pending'] ?></strong>
                        <span class="kpi-note">Awaiting review</span>
                    </a>
                    <a class="kpi-card kpi-card-stock" href="inventory.php">
                        <span class="kpi-label">Low stock alerts</span>
                        <strong class="kpi-value"><?= $kpiSummary['low_stock'] ?></strong>
                        <span class="kpi-note"><?= $kpiSummary['out_of_stock'] ?> out of stock</span>
                    </a>
                </div>
            </section>
        <?php endif; ?>

        <section class="panel">
            <div class="panel-header">
                <h3><?= $user['role'] === 'client' ? 'My bookings' : 'Recent bookings' ?></h3>
                <a class="button button-small" href="appointments.php">View all</a>
            </div>
            <?php if (!$appointments): ?>
                <p class="empty-state">No appointments found.</p>
            <?php else: ?>
                <div class="table-wrap dashboard-bookings-wrap">
                    <table class="dashboard-bookings-table <?= $user['role'] === 'client' ? 'dashboard-bookings-client' : 'dashboard-bookings-staff' ?>">
                        <thead>
                            <tr>
                                <th>Customer ID</th>
                                <th>Booking ID</th>
                                <th>Pet ID</th>
                                <?php if ($user['role'] !== 'client'): ?><th>Client</th><?php endif; ?>
                                <th>Pet</th>
                                <th>Service</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($appointments, 0, 5) as $appointment): ?>
                                <tr>
                                    <td data-label="Customer ID"><?= customer_identifier((int) $appointment['customer_number']) ?></td>
                                    <td data-label="Booking ID"><?= sprintf('%04d', (int) $appointment['id']) ?></td>
                                    <td data-label="Pet ID">PET<?= sprintf('%04d', (int) $appointment['pet_id']) ?></td>
                                <?php if ($user['role'] !== 'client'): ?>
                                    <?php $clientName = (string) $appointment['client_name']; ?>
                                    <td data-label="Client" title="<?= sanitize($clientName) ?>"><?= sanitize(mb_strlen($clientName) > 20 ? mb_substr($clientName, 0, 20) . '...' : $clientName) ?></td>
                                <?php endif; ?>
                                    <?php $petName = (string) $appointment['pet_name']; ?>
                                    <td data-label="Pet" title="<?= sanitize($petName) ?>"><?= sanitize(mb_strlen($petName) > 20 ? mb_substr($petName, 0, 20) . '...' : $petName) ?></td>
                                    <td data-label="Service"><?= sanitize($appointment['service_name']) ?></td>
                                    <td data-label="Date"><?= sanitize($appointment['appointment_date']) ?></td>
                                    <td data-label="Time"><?= sanitize(substr((string) $appointment['appointment_time'], 0, 5)) ?></td>
                                    <td data-label="Status"><span class="status-pill <?= status_pill_class($appointment['status']) ?>"><?= sanitize($appointment['status']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

    </div>
</section>

<!-- Pet Edit Modal -->
<style>
#petEditOverlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(30,20,10,0.55);
    z-index: 1200;
    align-items: center;
    justify-content: center;
    padding: 20px;
    backdrop-filter: blur(3px);
}
#petEditOverlay.modal-open { display: flex; }

.pec {
    background: #fff;
    border-radius: 24px;
    box-shadow: 0 32px 80px rgba(46,36,29,0.28);
    width: min(460px, 100%);
    max-height: 92vh;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}
.pec-top {
    background: linear-gradient(135deg, #fff8ee 0%, #ffefd4 100%);
    padding: 24px 24px 20px;
    display: flex;
    align-items: center;
    gap: 14px;
    border-bottom: 1px solid #f0e0c8;
}
.pec-icon {
    width: 54px;
    height: 54px;
    background: rgba(217,127,0,0.15);
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
    flex-shrink: 0;
}
.pec-titles { flex: 1; }
.pec-eyebrow {
    font-size: 0.7rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.12em;
    color: #d97f00;
    margin: 0 0 3px;
}
.pec-h2 {
    font-size: 1.35rem;
    font-weight: 700;
    color: #2e241d;
    margin: 0;
}
.pec-close {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    border: none;
    background: rgba(46,36,29,0.08);
    color: #756150;
    font-size: 1.2rem;
    line-height: 1;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    transition: background 0.15s, color 0.15s;
}
.pec-close:hover { background: rgba(46,36,29,0.16); color: #2e241d; }

.pec-body {
    padding: 24px;
    overflow-y: auto;
}
.pec-field {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.pec-label {
    font-size: 0.73rem;
    font-weight: 700;
    color: #8a6f58;
    text-transform: uppercase;
    letter-spacing: 0.08em;
}
.pec-input {
    width: 100% !important;
    box-sizing: border-box !important;
    border: 1.5px solid #e8d9c4 !important;
    border-radius: 12px !important;
    padding: 11px 14px !important;
    font-size: 0.97rem !important;
    font-family: inherit !important;
    background: #fffcf8 !important;
    color: #2e241d !important;
    outline: none !important;
    transition: border-color 0.18s, box-shadow 0.18s !important;
}
.pec-input:focus {
    border-color: #d97f00 !important;
    box-shadow: 0 0 0 3px rgba(217,127,0,0.12) !important;
}
.weight-input::-webkit-inner-spin-button,
.weight-input::-webkit-outer-spin-button,
.pec-input.weight-input::-webkit-inner-spin-button,
.pec-input.weight-input::-webkit-outer-spin-button,
.age-input::-webkit-inner-spin-button,
.age-input::-webkit-outer-spin-button,
.pec-input.age-input::-webkit-inner-spin-button,
.pec-input.age-input::-webkit-outer-spin-button {
    -webkit-appearance: none;
    margin: 0;
}
.weight-input,
.pec-input.weight-input,
.age-input,
.pec-input.age-input {
    -moz-appearance: textfield;
    appearance: textfield;
}
.pec-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}
.pec-save {
    width: 100%;
    background: #d97f00;
    color: #fff;
    border: none;
    border-radius: 14px;
    padding: 13px;
    font-size: 1rem;
    font-weight: 700;
    font-family: inherit;
    cursor: pointer;
    transition: background 0.18s;
    margin-top: 4px;
}
.pec-save:hover { background: #b86800; }

.pec-footer {
    padding: 0 24px 20px;
    border-top: 1px solid #f0e8dc;
    padding-top: 16px;
}
.pec-remove {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: transparent;
    border: 1.5px solid rgba(192,57,43,0.3);
    color: #c0392b;
    border-radius: 12px;
    padding: 11px 16px;
    font-size: 0.9rem;
    font-weight: 600;
    font-family: inherit;
    cursor: pointer;
    transition: background 0.18s, border-color 0.18s, color 0.18s;
}
.pec-remove:hover {
    background: #c0392b;
    border-color: #c0392b;
    color: #fff;
}
</style>

<div id="petEditOverlay" onclick="closePetEdit(event)">
    <div class="pec">
        <div class="pec-top">
            <div class="pec-icon">🐾</div>
            <div class="pec-titles">
                <p class="pec-eyebrow">Pet Profile</p>
                <h2 class="pec-h2">Edit Pet</h2>
            </div>
            <button class="pec-close" onclick="closePetEdit()">&times;</button>
        </div>

        <div class="pec-body">
            <form method="post" id="editPetForm" style="display:flex;flex-direction:column;gap:16px;">
                <input type="hidden" name="edit_pet" value="1">
                <input type="hidden" name="pet_id" id="editPetId">

                <div class="pec-field">
                    <label class="pec-label">Pet Name</label>
                    <input class="pec-input" type="text" name="pet_name" id="editPetName" placeholder="e.g. Buddy" required maxlength="30" pattern="[^0-9]+" title="Pet name must be 30 characters or fewer and must not contain numbers" oninput="this.value=this.value.replace(/[0-9]/g,'')">
                </div>

                <div class="pec-row">
                    <div class="pec-field">
                        <label class="pec-label">Type</label>
                        <input class="pec-input" type="text" name="pet_type" id="editPetType" placeholder="Dog, Cat…" required pattern="[^0-9]+" title="Animal type must not contain numbers" oninput="this.value=this.value.replace(/[0-9]/g,'')">
                    </div>
                    <div class="pec-field">
                        <label class="pec-label">Breed</label>
                        <input class="pec-input" type="text" name="breed" id="editPetBreed" placeholder="Optional" pattern="[^0-9]+" title="Breed must not contain numbers" oninput="this.value=this.value.replace(/[0-9]/g,'')">
                    </div>
                </div>

                <div class="pec-row">
                    <div class="pec-field">
                        <label class="pec-label" for="editPetSize">Size</label>
                        <input class="pec-input" type="text" id="editPetSize" placeholder="Calculated automatically" readonly aria-readonly="true">
                    </div>
                    <div class="pec-field">
                        <label class="pec-label" for="editPetWeight">Weight (kg)</label>
                        <input class="pec-input weight-input" type="number" name="weight_kg" id="editPetWeight" placeholder="Weight in kg" min="0.01" max="150" step="0.01">
                    </div>
                </div>

                <div class="pec-row">
                    <div class="pec-field">
                        <label class="pec-label">Age</label>
                        <input class="pec-input age-input" type="number" name="age" id="editPetAge" placeholder="0" min="0" max="30" step="1">
                    </div>
                    <div class="pec-field">
                        <label class="pec-label">Unit</label>
                        <select class="pec-input" name="age_unit" id="editPetAgeUnit">
                            <option value="weeks">Weeks</option>
                            <option value="months">Months</option>
                            <option value="years">Years</option>
                        </select>
                    </div>
                </div>

                <button class="pec-save" type="submit">Save Changes</button>
            </form>
        </div>

        <div class="pec-footer">
            <form method="post" id="deletePetForm">
                <input type="hidden" name="delete_pet" value="1">
                <input type="hidden" name="pet_id" id="deletePetId">
                <button type="button" class="pec-remove" onclick="confirmRemovePet()">
                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                    Remove this pet
                </button>
            </form>
        </div>
    </div>
</div>

<?php if ($user['role'] === 'client'): ?>
<!-- ================= CUSTOMER CHATBOT WIDGET ================= -->
<style>
.dashboard-chat-trigger {
    position: fixed;
    bottom: 24px;
    right: 24px;
    background: linear-gradient(135deg, #d97f00, #b86800);
    color: #fff;
    border: none;
    border-radius: 999px;
    padding: 13px 20px;
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 0.95rem;
    font-weight: 700;
    box-shadow: 0 10px 25px rgba(217, 127, 0, 0.35);
    cursor: pointer;
    z-index: 1000;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.dashboard-chat-trigger:hover {
    transform: translateY(-2px);
    box-shadow: 0 14px 30px rgba(217, 127, 0, 0.45);
}
.dashboard-chat-window {
    display: none;
    position: fixed;
    bottom: 90px;
    right: 24px;
    width: min(380px, calc(100vw - 32px));
    height: 520px;
    max-height: calc(100vh - 120px);
    background: #ffffff;
    border-radius: 20px;
    box-shadow: 0 20px 50px rgba(46, 36, 29, 0.25);
    border: 1px solid #ebd9c2;
    z-index: 1000;
    flex-direction: column;
    overflow: hidden;
}
.dashboard-chat-window.chat-active {
    display: flex;
}
.dc-header {
    background: linear-gradient(135deg, #fff7ee 0%, #ffeed2 100%);
    padding: 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid #edd9be;
}
.dc-header-brand {
    display: flex;
    align-items: center;
    gap: 10px;
}
.dc-avatar {
    width: 38px;
    height: 38px;
    border-radius: 12px;
    background: #d97f00;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
}
.dc-title {
    margin: 0;
    font-size: 0.95rem;
    font-weight: 700;
    color: #2e241d;
}
.dc-status {
    font-size: 0.72rem;
    color: #27ae60;
    font-weight: 600;
}
.dc-close-btn {
    border: none;
    background: rgba(46, 36, 29, 0.08);
    color: #555;
    border-radius: 50%;
    width: 30px;
    height: 30px;
    font-size: 1.2rem;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}
.dc-messages {
    flex: 1;
    overflow-y: auto;
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 12px;
    background: #fdfaf6;
}
.dc-msg {
    max-width: 82%;
    padding: 10px 14px;
    font-size: 0.9rem;
    line-height: 1.4;
    border-radius: 16px;
    white-space: pre-wrap;
    word-break: break-word;
}
.dc-msg-bot {
    align-self: flex-start;
    background: #ffffff;
    color: #2e241d;
    border: 1px solid #ebd9c2;
    border-bottom-left-radius: 4px;
}
.dc-msg-user {
    align-self: flex-end;
    background: #d97f00;
    color: #ffffff;
    border-bottom-right-radius: 4px;
}
.dc-form {
    display: flex;
    padding: 12px;
    background: #ffffff;
    border-top: 1px solid #ebd9c2;
    gap: 8px;
}
.dc-input {
    flex: 1;
    border: 1.5px solid #e0d0be;
    border-radius: 12px;
    padding: 9px 12px;
    font-size: 0.88rem;
    outline: none;
    font-family: inherit;
}
.dc-input:focus {
    border-color: #d97f00;
}
.dc-send {
    background: #d97f00;
    border: none;
    color: #fff;
    border-radius: 12px;
    padding: 0 16px;
    font-weight: 700;
    cursor: pointer;
    font-size: 0.9rem;
}
.dc-send:hover {
    background: #b86800;
}
</style>

<!-- Floating launcher button -->
<button class="dashboard-chat-trigger" id="openChatbotBtn" type="button" aria-label="Open Pet Assistant">
    <span>🐾</span> Chat with Us
</button>

<!-- Chat window dialog -->
<div class="dashboard-chat-window" id="dashboardChatWindow" role="dialog" aria-label="Spoiled Pets Assistant">
    <div class="dc-header">
        <div class="dc-header-brand">
            <div class="dc-avatar">🐾</div>
            <div>
                <h4 class="dc-title">Spoiled Pets Assistant</h4>
                <span class="dc-status">● Online</span>
            </div>
        </div>
        <button class="dc-close-btn" id="closeChatbotBtn" type="button" aria-label="Close Chat">&times;</button>
    </div>

    <div class="dc-messages" id="dcMessages">
        <div class="dc-msg dc-msg-bot">Hi <?= sanitize($user['name']) ?>! 🐶🐱 How can I assist you with your fur babies today?</div>
    </div>

    <form class="dc-form" id="dcForm" onsubmit="handleChatSubmit(event)">
        <input class="dc-input" type="text" id="dcInput" placeholder="Ask a question..." autocomplete="off">
        <button class="dc-send" type="submit">Send</button>
    </form>
</div>
<?php endif; ?>

<script>
const petBreedOptions = {
    Dog: ['Aspin', 'Labrador Retriever', 'Golden Retriever', 'Shih Tzu', 'Poodle', 'Chihuahua', 'German Shepherd', 'Beagle', 'Pomeranian', 'Mixed Breed'],
    Cat: ['Puspin', 'Persian', 'Siamese', 'British Shorthair', 'Maine Coon', 'Ragdoll', 'Mixed Breed'],
    Rabbit: ['Holland Lop', 'Lionhead', 'Netherland Dwarf', 'Mini Rex', 'Mixed Breed'],
    Bird: ['Lovebird', 'Parakeet', 'Cockatiel', 'African Grey', 'Mixed Breed'],
    Hamster: ['Syrian', 'Dwarf', 'Roborovski', 'Chinese'],
    'Guinea Pig': ['American', 'Abyssinian', 'Peruvian', 'Silkie']
};
function setupPetChoices(typeChoice, typeValue, typeOther, breedChoice, breedValue, breedOther) {
    if (!typeChoice) return;
    const syncType = () => {
        const other = typeChoice.value === 'Other';
        typeOther.hidden = !other;
        typeOther.required = other;
        typeValue.value = other ? typeOther.value.trim() : typeChoice.value;
        const breeds = typeChoice.value === 'Other'
            ? ['Unknown', 'Other']
            : [...(petBreedOptions[typeChoice.value] || []), 'Unknown', 'Other'];
        breedChoice.replaceChildren(new Option('Breed', '', true, true), ...breeds.map(b => new Option(b, b)));
        breedChoice.options[0].disabled = true;
        breedChoice.options[0].hidden = true;
        breedChoice.value = '';
        syncBreed();
    };
    const syncBreed = () => {
        const other = breedChoice.value === 'Other';
        breedOther.hidden = !other;
        breedOther.required = other;
        breedValue.value = other ? breedOther.value.trim() : breedChoice.value;
    };
    typeChoice.addEventListener('change', syncType);
    typeOther.addEventListener('input', () => { typeValue.value = typeOther.value.trim(); });
    breedChoice.addEventListener('change', syncBreed);
    breedOther.addEventListener('input', () => { breedValue.value = breedOther.value.trim(); });
    typeChoice.closest('form').addEventListener('submit', () => {
        typeValue.value = typeChoice.value === 'Other' ? typeOther.value.trim() : typeChoice.value;
        breedValue.value = breedChoice.value === 'Other' ? breedOther.value.trim() : breedChoice.value;
    });
    syncType();
}
setupPetChoices(document.getElementById('addPetTypeChoice'), document.getElementById('addPetType'), document.getElementById('addPetTypeOther'), document.getElementById('addPetBreedChoice'), document.getElementById('addPetBreed'), document.getElementById('addPetBreedOther'));

const addPetWeight = document.getElementById('addPetWeight');
const addPetSize = document.getElementById('addPetSize');
const sizeLimits = { dog: [10, 25], cat: [4, 8], rabbit: [2, 5], bird: [0.5, 2], hamster: [0.1, 0.25], 'guinea pig': [0.7, 1.2] };
function updatePetSize() {
    if (!addPetWeight || !addPetSize) return;
    const weight = Number(addPetWeight.value);
    const type = document.getElementById('addPetType').value.trim().toLowerCase();
    if (!weight || weight <= 0 || !type) { addPetSize.value = ''; return; }
    const [small, medium] = sizeLimits[type] || [5, 20];
    addPetSize.value = weight < small ? 'Small' : (weight < medium ? 'Medium' : 'Large');
}
if (addPetWeight) {
    addPetWeight.addEventListener('input', updatePetSize);
    document.getElementById('addPetTypeChoice')?.addEventListener('change', updatePetSize);
    document.getElementById('addPetTypeOther')?.addEventListener('input', updatePetSize);
}

function openPetEdit(pet) {
    document.getElementById('editPetId').value      = pet.id;
    document.getElementById('deletePetId').value    = pet.id;
    document.getElementById('editPetName').value    = pet.name;
    document.getElementById('editPetType').value    = pet.type;
    document.getElementById('editPetBreed').value   = pet.breed;
    document.getElementById('editPetAge').value     = pet.age;
    document.getElementById('editPetAgeUnit').value = pet.ageUnit;
    setAgeInputLimit(editAgeInput, editAgeUnit);
    document.getElementById('editPetWeight').value = pet.weight;
    updateEditPetSize();
    document.getElementById('petEditOverlay').classList.add('modal-open');
}
function updateEditPetSize() {
    const weight = Number(document.getElementById('editPetWeight').value);
    const type = document.getElementById('editPetType').value.trim().toLowerCase();
    const sizeField = document.getElementById('editPetSize');
    if (!weight || weight <= 0 || !type) { sizeField.value = ''; return; }
    const [small, medium] = sizeLimits[type] || [5, 20];
    sizeField.value = weight < small ? 'Small' : (weight < medium ? 'Medium' : 'Large');
}
document.getElementById('editPetWeight')?.addEventListener('input', updateEditPetSize);
document.getElementById('editPetType')?.addEventListener('input', updateEditPetSize);
document.querySelectorAll('.weight-input, .age-input').forEach(input => {
    input.addEventListener('wheel', event => {
        if (document.activeElement === input) {
            event.preventDefault();
            input.blur();
        }
    }, { passive: false });
});
function setAgeInputLimit(input, unitSelect) {
    if (!input || !unitSelect) return;
    input.max = unitSelect.value === 'weeks' ? '1560' : (unitSelect.value === 'months' ? '360' : '30');
}
const addAgeInput = document.getElementById('addPetAge');
const addAgeUnit = document.getElementById('addPetAgeUnit');
const editAgeInput = document.getElementById('editPetAge');
const editAgeUnit = document.getElementById('editPetAgeUnit');
addAgeUnit?.addEventListener('change', () => setAgeInputLimit(addAgeInput, addAgeUnit));
editAgeUnit?.addEventListener('change', () => setAgeInputLimit(editAgeInput, editAgeUnit));
setAgeInputLimit(addAgeInput, addAgeUnit);

function confirmRemovePet() {
    const name = document.getElementById('editPetName').value || 'this pet';
    openActionConfirm('Remove ' + name + '? This cannot be undone.', () => {
        document.getElementById('deletePetForm').submit();
    }, 'Remove Pet');
}
function closePetEdit(e) {
    if (!e || e.target === document.getElementById('petEditOverlay')) {
        document.getElementById('petEditOverlay').classList.remove('modal-open');
    }
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') { closePetEdit(); } });

// ================= CUSTOMER CHATBOT LOGIC =================
const chatWindow = document.getElementById('dashboardChatWindow');
const openChatBtn = document.getElementById('openChatbotBtn');
const closeChatBtn = document.getElementById('closeChatbotBtn');
const dcMessages = document.getElementById('dcMessages');
const dcInput = document.getElementById('dcInput');

if (openChatBtn && chatWindow) {
    openChatBtn.addEventListener('click', () => {
        chatWindow.classList.toggle('chat-active');
        if (chatWindow.classList.contains('chat-active')) {
            dcInput?.focus();
        }
    });
    closeChatBtn?.addEventListener('click', () => {
        chatWindow.classList.remove('chat-active');
    });
}

function appendChatMessage(content, sender = 'bot') {
    if (!dcMessages) return;
    const msgDiv = document.createElement('div');
    msgDiv.className = `dc-msg dc-msg-${sender}`;
    msgDiv.textContent = content;
    dcMessages.appendChild(msgDiv);
    dcMessages.scrollTop = dcMessages.scrollHeight;
}

async function requestBotReply(userText) {
    appendChatMessage(userText, 'user');
    try {
        // Points to dashboard.php directly - no missing files or 404 errors!
        const res = await fetch('dashboard.php?action=chatbot', {
            method: 'POST',
            headers: { 
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify({ message: userText })
        });

        if (!res.ok) {
            throw new Error('Server returned HTTP ' + res.status);
        }

        const data = await res.json();
        appendChatMessage(data.reply || "Sorry, I couldn't process that right now.", 'bot');
    } catch (err) {
        console.error('Chatbot error:', err);
        appendChatMessage("Sorry, couldn't connect to assistant. Please try again later.", 'bot');
    }
}

function handleChatSubmit(e) {
    e.preventDefault();
    const query = dcInput.value.trim();
    if (!query) return;
    dcInput.value = '';
    requestBotReply(query);
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
