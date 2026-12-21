<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_role(['admin', 'owner', 'veterinarian', 'staff']);

try {
    db()->exec('ALTER TABLE users ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0');
} catch (PDOException) {}

$clientId = (int) ($_GET['client_id'] ?? 0);
if ($clientId < 1) {
    flash('error', 'Invalid client record.');
    redirect('records.php');
}

$clientStmt = db()->prepare(
    'SELECT u.id, u.name, u.email, u.phone, u.created_at, COALESCE(u.is_archived, 0) AS is_archived,
            ' . customer_number_sql('u') . ' AS customer_number
     FROM users u
     WHERE u.id = ? AND u.role = "client"
     LIMIT 1'
);
$clientStmt->execute([$clientId]);
$client = $clientStmt->fetch();
if (!$client) {
    flash('error', 'Client record not found.');
    redirect('records.php');
}

ensure_pet_breed_column();
ensure_appointment_veterinarian_column();
try { db()->exec("ALTER TABLE pets ADD COLUMN age_unit VARCHAR(10) NOT NULL DEFAULT 'years'"); } catch (PDOException) {}
try { db()->exec('ALTER TABLE pets ADD COLUMN weight_kg DECIMAL(7,2) DEFAULT NULL'); } catch (PDOException) {}
$petsStmt = db()->prepare('SELECT * FROM pets WHERE user_id = ? ORDER BY created_at ASC, id ASC');
$petsStmt->execute([$clientId]);
$pets = $petsStmt->fetchAll();

$visitsStmt = db()->prepare(
    'SELECT a.id, a.pet_id, a.service_name, a.appointment_date, a.appointment_time, a.status,
            p.name AS pet_name, v.name AS veterinarian_name
     FROM appointments a
     JOIN pets p ON p.id = a.pet_id
     LEFT JOIN users v ON v.id = a.veterinarian_id
     WHERE a.user_id = ?
     ORDER BY a.appointment_date DESC, a.appointment_time DESC, a.id DESC'
);
$visitsStmt->execute([$clientId]);
$visits = $visitsStmt->fetchAll();

$pageTitle = 'Client Record';
$activePage = 'records';
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid client-record-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div class="client-record-main">
        <section class="panel client-record-panel" id="clientRecordPanel">
            <div class="client-record-header client-record-no-print">
                <div>
                    <p class="eyebrow">Record</p>
                    <h1>Client Record</h1>
                </div>
                <div class="quick-actions">
                    <a class="button button-small button-secondary" href="records.php">← Back</a>
                </div>
            </div>

            <div class="client-record-identity">
                <span class="eyebrow">Customer ID <?= customer_identifier((int) $client['customer_number']) ?></span>
                <span class="status-pill <?= !empty($client['is_archived']) ? 'pill-muted' : 'status-pill-approved' ?>"><?= !empty($client['is_archived']) ? 'Archived' : 'Active' ?></span>
            </div>

            <div class="client-record-grid">
                <section class="client-record-card">
                    <h2>Customer Information</h2>
                    <div class="client-record-row"><span>Name</span><strong><?= sanitize($client['name']) ?></strong></div>
                    <div class="client-record-row"><span>Email</span><strong><?= sanitize($client['email']) ?></strong></div>
                    <div class="client-record-row"><span>Phone</span><strong><?= sanitize(trim((string) ($client['phone'] ?? '')) !== '' ? $client['phone'] : '—') ?></strong></div>
                    <div class="client-record-row"><span>Registered</span><strong><?= sanitize(date('Y-m-d', strtotime((string) $client['created_at']))) ?></strong></div>
                </section>

                <section class="client-record-card">
                    <h2>Pets <span><?= count($pets) ?></span></h2>
                    <?php if (!$pets): ?>
                        <p class="client-record-empty">No pets registered.</p>
                    <?php else: ?>
                        <?php foreach ($pets as $petIndex => $pet): ?>
                            <details class="client-record-pet">
                                <summary>
                                    <span class="client-record-pet-title">
                                        <strong>Pet <?= $petIndex + 1 ?> — <?= sanitize($pet['name']) ?></strong>
                                        <small>PET<?= sprintf('%04d', (int) $pet['id']) ?></small>
                                    </span>
                                    <span class="client-record-pet-toggle">
                                        <span class="client-pet-view-label">View details</span>
                                        <span class="client-pet-hide-label">Hide details</span>
                                    </span>
                                </summary>
                                <div class="client-record-pet-details">
                                    <div class="client-record-row"><span>Pet ID</span><strong>PET<?= sprintf('%04d', (int) $pet['id']) ?></strong></div>
                                    <div class="client-record-row"><span>Name</span><strong><?= sanitize($pet['name']) ?></strong></div>
                                    <div class="client-record-row"><span>Species</span><strong><?= sanitize($pet['pet_type']) ?></strong></div>
                                    <?php if (!empty($pet['breed'])): ?><div class="client-record-row"><span>Breed</span><strong><?= sanitize($pet['breed']) ?></strong></div><?php endif; ?>
                                    <?php if (!empty($pet['age'])): ?><div class="client-record-row"><span>Age</span><strong><?= (int) $pet['age'] ?> <?= sanitize($pet['age_unit'] ?? 'years') ?></strong></div><?php endif; ?>
                                </div>
                            </details>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>

                <section class="client-record-card client-record-visits">
                    <h2>Appointment History <span><?= count($visits) ?></span></h2>
                    <?php if (!$visits): ?>
                        <p class="client-record-empty">No appointments found for this client.</p>
                    <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr><th>Booking ID</th><th>Pet</th><th>Service</th><th>Date</th><th>Time</th><th>Veterinarian</th><th>Status</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($visits as $visit): ?>
                                <tr>
                                    <td><?= sprintf('%04d', (int) $visit['id']) ?></td>
                                    <td>PET<?= sprintf('%04d', (int) $visit['pet_id']) ?> · <?= sanitize($visit['pet_name']) ?></td>
                                    <td><?= sanitize($visit['service_name']) ?></td>
                                    <td><?= sanitize($visit['appointment_date']) ?></td>
                                    <td><?= sanitize(substr((string) $visit['appointment_time'], 0, 5)) ?></td>
                                    <td><?= sanitize($visit['veterinarian_name'] ?: 'Not assigned') ?></td>
                                    <td><span class="status-pill <?= status_pill_class($visit['status']) ?>"><?= sanitize($visit['status']) ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </section>
            </div>
        </section>
    </div>
</section>

<style>
.client-record-main { min-width: 0; }
.client-record-panel { width: 100%; max-width: none; }
.client-record-header { display:flex; justify-content:space-between; align-items:center; gap:18px; margin-bottom:18px; }
.client-record-header h1 { margin:0; font-family:"DM Serif Display",serif; font-size:clamp(2.1rem,4vw,3rem); }
.client-record-identity { display:flex; align-items:center; gap:12px; padding-bottom:16px; }
.client-record-grid { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
.client-record-card { min-width:0; padding:18px 20px; border:1px solid var(--line); border-radius:14px; background:#faf6f0; }
.client-record-card h2 { display:flex; justify-content:space-between; align-items:center; margin:0 0 12px; padding-bottom:9px; border-bottom:1px solid var(--line); color:var(--accent-deep); font-size:.75rem; letter-spacing:.07em; text-transform:uppercase; }
.client-record-card h2 span { padding:3px 9px; border-radius:999px; background:var(--panel-soft); letter-spacing:0; }
.client-record-row { display:flex; justify-content:space-between; align-items:flex-start; gap:14px; padding:8px 0; border-bottom:1px solid #f0e8d8; font-size:.86rem; }
.client-record-row:last-child { border-bottom:0; }
.client-record-row span { color:var(--muted); }
.client-record-row strong { text-align:right; overflow-wrap:anywhere; }
.client-record-pet { border-bottom:1px solid #f0e8d8; }
.client-record-pet:last-child { border-bottom:0; }
.client-record-pet summary { display:flex; justify-content:space-between; align-items:center; gap:12px; padding:11px 0; cursor:pointer; list-style:none; }
.client-record-pet summary::-webkit-details-marker { display:none; }
.client-record-pet-title { display:grid; gap:3px; min-width:0; }
.client-record-pet-title strong { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.client-record-pet-title small { color:var(--muted); font-size:.75rem; }
.client-record-pet-toggle { color:var(--accent-deep); font-size:.8rem; font-weight:700; white-space:nowrap; }
.client-pet-hide-label,.client-record-pet[open] .client-pet-view-label { display:none; }
.client-record-pet[open] .client-pet-hide-label { display:inline; }
.client-record-pet-details { padding:0 0 8px; }
.client-record-visits { grid-column:1 / -1; }
.client-record-visits .table-wrap { overflow-x:auto; }
.client-record-visits table { width:100%; border-collapse:collapse; }
.client-record-visits th,.client-record-visits td { padding:10px 9px; border-bottom:1px solid var(--line); text-align:left; font-size:.82rem; }
.client-record-visits th { color:var(--muted); font-size:.68rem; letter-spacing:.06em; text-transform:uppercase; }
.client-record-empty { margin:0; color:var(--muted); }
@media(max-width:760px) { .client-record-grid { grid-template-columns:1fr; } .client-record-visits { grid-column:auto; } }
@media print {
    body { background:#fff !important; }
    .client-record-no-print,.sidebar,.topbar,footer { display:none !important; }
    .dashboard-grid { display:block !important; }
    .client-record-panel { border:0 !important; box-shadow:none !important; }
    .client-record-card { break-inside:avoid; }
}
</style>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
