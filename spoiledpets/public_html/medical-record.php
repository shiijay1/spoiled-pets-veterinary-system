<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_login();

$user = current_user();
ensure_appointment_veterinarian_column();
ensure_appointment_medical_history_column();
ensure_appointment_clinical_notes_table();
ensure_walkin_column();
if (!in_array($user['role'], ['client', 'staff', 'admin', 'owner', 'veterinarian'], true)) {
    flash('error', 'You do not have permission to access medical records.');
    redirect('dashboard.php');
}
$appointmentId = (int) ($_GET['appointment_id'] ?? 0);
if ($appointmentId === 0) {
    flash('error', 'Invalid appointment.');
    redirect('appointments.php');
}

$stmt = db()->prepare('
    SELECT a.*, ' . customer_number_sql('u') . ' AS customer_number,
           u.name  AS client_name,
           u.email AS client_email,
           u.phone AS client_phone,
           p.name  AS pet_name,
           p.pet_type,
           p.breed,
           p.age,
           p.age_unit,
           p.weight_kg,
           v.name AS veterinarian_name,
           cn.diagnosis AS clinical_diagnosis,
           cn.prescription AS clinical_prescription,
           cn.medical_info AS clinical_medical_info,
           clinician.name AS clinical_veterinarian_name
    FROM appointments a
    JOIN users u ON a.user_id = u.id
    JOIN pets  p ON a.pet_id  = p.id
    LEFT JOIN users v ON v.id = a.veterinarian_id
    LEFT JOIN appointment_clinical_notes cn ON cn.appointment_id = a.id
    LEFT JOIN users clinician ON clinician.id = cn.veterinarian_id
    WHERE a.id = ?
    LIMIT 1
');
$stmt->execute([$appointmentId]);
$record = $stmt->fetch();

if (!$record) {
    flash('error', 'Medical record not found.');
    redirect('medical-records.php');
}

// Clients can only view their own records
if ($user['role'] === 'client' && (int) $record['user_id'] !== (int) $user['id']) {
    flash('error', 'You do not have permission to view this record.');
    redirect('medical-records.php');
}

if ($record['veterinarian_id'] !== null
    && !is_veterinarian_role($user['role'])
    && $user['role'] !== 'client') {
    flash('error', 'You do not have permission to view this record.');
    redirect('medical-records.php');
}

// Supplies used for this appointment
$suppliesUsed = service_supplies_for($record['service_key']);
$additionalProductsUsed = additional_products_for_appointment($appointmentId);

if (isset($_GET['download'])) {
    $escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $bookingId = sprintf('%04d', (int) $record['id']);
    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: attachment; filename="medical-record-' . $bookingId . '.html"');
    header('X-Content-Type-Options: nosniff');
    $ageLabel = $record['age'] ? (int) $record['age'] . ' ' . ($record['age_unit'] ?? 'years') : '—';
    $weightLabel = $record['weight_kg'] !== null && $record['weight_kg'] !== '' ? number_format((float) $record['weight_kg'], 2) . ' kg' : '—';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Medical Record ' . $bookingId . '</title><style>
        *{box-sizing:border-box}body{margin:0;background:#fff;color:#111;font:12px "Courier New",monospace}.report-sheet{max-width:980px;margin:28px auto;padding:30px 36px;background:#fff}.report-head{display:flex;justify-content:space-between;align-items:flex-start;gap:24px;margin-bottom:20px}.clinic-name{font-size:12px;font-weight:bold;letter-spacing:.12em;text-transform:uppercase}.report-title{font-size:17px;font-weight:bold;margin-top:8px}.report-status{min-width:210px;border:1px solid #333;padding:8px;font-weight:bold}.report-status span{display:block;margin-top:6px;font-weight:normal}.report-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:24px;margin:12px 0 18px}.report-grid h2,.section-title{font-size:11px;text-transform:uppercase;margin:0 0 10px}.field{display:grid;grid-template-columns:minmax(100px,auto) 1fr;gap:8px;margin:5px 0}.field b{text-transform:uppercase}.report-rule{border:0;border-top:1px solid #111;margin:16px 0}.report-table{width:100%;border-collapse:collapse;font:12px "Courier New",monospace}.report-table th,.report-table td{text-align:left;padding:7px 5px;border-bottom:1px solid #999}.report-table thead th{border-bottom:2px solid #333}.notes{white-space:pre-wrap;line-height:1.5}.report-footer{border-top:1px solid #111;margin-top:20px;padding-top:8px;font-size:10px}@media(max-width:700px){.report-sheet{padding:18px}.report-grid{grid-template-columns:1fr}.report-head{flex-direction:column}}
        </style></head><body><main class="report-sheet"><header class="report-head"><div><div class="clinic-name">' . $escape(APP_NAME) . ' · Veterinary Clinic</div><div class="report-title">MEDICAL SERVICE RECORD</div></div><div class="report-status">REPORT STATUS: ' . strtoupper($escape($record['status'])) . '<span>BOOKING ID: ' . $bookingId . '</span></div></header>';
    echo '<div class="report-grid"><section><h2>VISIT INFORMATION</h2>';
    foreach (['SERVICE' => $record['service_name'], 'DATE' => $record['appointment_date'], 'TIME' => substr((string) $record['appointment_time'], 0, 5), 'TYPE' => !empty($record['is_walkin']) ? 'Walk-In' : 'Online', 'VETERINARIAN' => $record['veterinarian_name'] ?: 'Not assigned'] as $label => $value) {
        echo '<div class="field"><b>' . $escape($label) . ':</b><span>' . $escape($value) . '</span></div>';
    }
    echo '</section><section><h2>PATIENT INFORMATION</h2>';
    foreach (['PET ID' => 'PET' . sprintf('%04d', (int) $record['pet_id']), 'NAME' => $record['pet_name'], 'SPECIES' => $record['pet_type'], 'BREED' => $record['breed'] ?: '—', 'AGE' => $ageLabel, 'WEIGHT' => $weightLabel] as $label => $value) {
        echo '<div class="field"><b>' . $escape($label) . ':</b><span>' . $escape($value) . '</span></div>';
    }
    echo '</section><section><h2>CLIENT INFORMATION</h2>';
    foreach (['CUSTOMER ID' => customer_identifier((int) $record['customer_number']), 'NAME' => $record['client_name'], 'EMAIL' => $record['client_email'], 'PHONE' => $record['client_phone'] ?: '—'] as $label => $value) {
        echo '<div class="field"><b>' . $escape($label) . ':</b><span>' . $escape($value) . '</span></div>';
    }
    echo '</section></div><hr class="report-rule"><h2 class="section-title">TREATMENT &amp; SUPPLY INFORMATION</h2><table class="report-table"><thead><tr><th>Test / Item Name</th><th>Result / Qty</th><th>Flag</th><th>Reference / Notes</th><th>Unit</th></tr></thead><tbody>';
    echo '<tr><td>' . $escape($record['service_name']) . '</td><td>1</td><td>—</td><td>Service completed</td><td>visit</td></tr>';
    foreach ($suppliesUsed as $supply) {
        echo '<tr><td>' . $escape($supply['item_name']) . '</td><td>' . (int) $supply['qty_per_appointment'] . '</td><td>—</td><td>Recorded for this service</td><td>' . $escape($supply['unit'] ?? '—') . '</td></tr>';
    }
    foreach ($additionalProductsUsed as $product) {
        echo '<tr><td>' . $escape($product['item_name']) . ' (Additional)</td><td>' . (int) $product['quantity'] . '</td><td>—</td><td>Additional product used during visit</td><td>' . $escape($product['unit'] ?? '—') . '</td></tr>';
    }
    echo '</tbody></table><hr class="report-rule"><h2 class="section-title">CLINICAL INFORMATION</h2>';
    if (!empty($record['clinical_veterinarian_name'])) echo '<p><b>RECORDED BY:</b> ' . $escape($record['clinical_veterinarian_name']) . '</p>';
    foreach (['DIAGNOSIS' => $record['clinical_diagnosis'], 'PRESCRIPTION' => $record['clinical_prescription'], 'OTHER MEDICAL INFORMATION' => $record['clinical_medical_info'], 'VISIT NOTES' => $record['notes']] as $label => $value) {
        if (trim((string) $value) !== '') echo '<div><b>' . $escape($label) . ':</b><div class="notes">' . nl2br($escape($value)) . '</div></div>';
    }
    if (empty($record['clinical_diagnosis']) && empty($record['clinical_prescription']) && empty($record['clinical_medical_info']) && empty($record['notes'])) echo '<div class="notes">No notes recorded.</div>';
    if (!empty($record['medical_history_path'])) echo '<p><b>ATTACHED MEDICAL HISTORY:</b> <a href="' . $escape($record['medical_history_path']) . '">Open attachment</a></p>';
    echo '<footer class="report-footer">Generated by ' . $escape(APP_NAME) . ' · ' . date('Y-m-d H:i') . '</footer></main></body></html>';
    exit;
}

$pageTitle  = 'Medical Record';
$activePage = 'medical-records';
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div class="medrec-main">
    <section class="panel medrec-panel" id="medRecPanel">
        <div class="panel-header medrec-no-print">
            <div>
                <p class="eyebrow">Record</p>
                <h1>Medical Record</h1>
            </div>
            <div class="quick-actions">
                <a class="button button-small button-secondary" href="medical-records.php">← Back</a>
                <button class="button button-small" onclick="window.print()">Print / Save PDF</button>
            </div>
        </div>
        <article class="medrec-paper">
            <header class="medrec-report-header">
                <div>
                    <p class="medrec-clinic-name"><?= sanitize(APP_NAME) ?> · Veterinary Clinic</p>
                    <h2>Medical Service Record</h2>
                </div>
                <div class="medrec-report-status">
                    <strong>REPORT STATUS: <?= strtoupper(sanitize($record['status'])) ?></strong>
                    <span>BOOKING ID: <?= sprintf('%04d', (int) $record['id']) ?></span>
                </div>
            </header>

            <div class="medrec-report-grid">
                <section>
                    <h3>Visit Information</h3>
                    <div class="medrec-report-field"><b>Service:</b><span><?= sanitize($record['service_name']) ?></span></div>
                    <div class="medrec-report-field"><b>Date:</b><span><?= sanitize($record['appointment_date']) ?></span></div>
                    <div class="medrec-report-field"><b>Time:</b><span><?= sanitize(substr((string) $record['appointment_time'], 0, 5)) ?></span></div>
                    <div class="medrec-report-field"><b>Type:</b><span><?= !empty($record['is_walkin']) ? 'Walk-In' : 'Online' ?></span></div>
                    <div class="medrec-report-field"><b>Veterinarian:</b><span><?= sanitize($record['veterinarian_name'] ?: 'Not assigned') ?></span></div>
                </section>
                <section>
                    <h3>Patient Information</h3>
                    <div class="medrec-report-field"><b>Pet ID:</b><span>PET<?= sprintf('%04d', (int) $record['pet_id']) ?></span></div>
                    <div class="medrec-report-field"><b>Name:</b><span><?= sanitize($record['pet_name']) ?></span></div>
                    <div class="medrec-report-field"><b>Species:</b><span><?= sanitize($record['pet_type']) ?></span></div>
                    <div class="medrec-report-field"><b>Breed:</b><span><?= sanitize($record['breed'] ?: '—') ?></span></div>
                    <div class="medrec-report-field"><b>Age:</b><span><?= $record['age'] ? (int) $record['age'] . ' ' . sanitize($record['age_unit'] ?? 'years') : '—' ?></span></div>
                    <div class="medrec-report-field"><b>Weight:</b><span><?= $record['weight_kg'] !== null && $record['weight_kg'] !== '' ? number_format((float) $record['weight_kg'], 2) . ' kg' : '—' ?></span></div>
                </section>
                <section>
                    <h3>Client Information</h3>
                    <div class="medrec-report-field"><b>Customer ID:</b><span><?= customer_identifier((int) $record['customer_number']) ?></span></div>
                    <div class="medrec-report-field"><b>Name:</b><span><?= sanitize($record['client_name']) ?></span></div>
                    <div class="medrec-report-field"><b>Email:</b><span><?= sanitize($record['client_email']) ?></span></div>
                    <div class="medrec-report-field"><b>Phone:</b><span><?= sanitize(trim((string) ($record['client_phone'] ?? '')) !== '' ? $record['client_phone'] : '—') ?></span></div>
                </section>
            </div>

            <hr class="medrec-report-rule">
            <h3 class="medrec-section-title">Treatment &amp; Supply Information</h3>
            <div class="medrec-table-wrap">
                <table class="medrec-table">
                    <thead><tr><th>Test / Item Name</th><th>Result / Qty</th><th>Flag</th><th>Reference / Notes</th><th>Unit</th></tr></thead>
                    <tbody>
                        <tr><td><?= sanitize($record['service_name']) ?></td><td>1</td><td>—</td><td>Service completed</td><td>visit</td></tr>
                        <?php foreach ($suppliesUsed as $sup): ?>
                        <tr><td><?= sanitize($sup['item_name']) ?></td><td><?= (int) $sup['qty_per_appointment'] ?></td><td>—</td><td>Recorded for this service</td><td><?= sanitize($sup['unit'] ?? '—') ?></td></tr>
                        <?php endforeach; ?>
                        <?php foreach ($additionalProductsUsed as $product): ?>
                        <tr><td><?= sanitize($product['item_name']) ?> (Additional)</td><td><?= (int) $product['quantity'] ?></td><td>—</td><td>Additional product used during visit</td><td><?= sanitize($product['unit'] ?? '—') ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <hr class="medrec-report-rule">
            <h3 class="medrec-section-title">Clinical Information</h3>
            <?php if (!empty($record['clinical_veterinarian_name'])): ?><p class="medrec-clinical-meta"><strong>Recorded by:</strong> <?= sanitize($record['clinical_veterinarian_name']) ?></p><?php endif; ?>
            <?php foreach (['Diagnosis' => $record['clinical_diagnosis'], 'Prescription' => $record['clinical_prescription'], 'Other medical information' => $record['clinical_medical_info'], 'Visit notes' => $record['notes']] as $clinicalLabel => $clinicalValue): ?>
                <?php if (trim((string) $clinicalValue) !== ''): ?><div class="medrec-clinical-item"><strong><?= sanitize($clinicalLabel) ?></strong><p class="medrec-clinical-notes"><?= nl2br(sanitize($clinicalValue)) ?></p></div><?php endif; ?>
            <?php endforeach; ?>
            <?php if (empty($record['clinical_diagnosis']) && empty($record['clinical_prescription']) && empty($record['clinical_medical_info']) && empty($record['notes'])): ?><p class="medrec-clinical-notes">No notes recorded.</p><?php endif; ?>
            <?php if (!empty($record['medical_history_path'])): ?>
            <p class="medrec-attachment"><strong>Attached medical history:</strong> <a href="<?= sanitize($record['medical_history_path']) ?>" target="_blank" rel="noopener">Open attachment</a></p>
            <?php endif; ?>
            <footer class="medrec-report-footer">Generated by <?= sanitize(APP_NAME) ?> · <?= date('Y-m-d H:i') ?></footer>
        </article>
    </section>
    </div>
</section>

<style>
.medrec-main { min-width: 0; }
.medrec-panel { width: 100%; max-width: none; }
.medrec-paper { max-width: 1100px; margin: 0 auto; padding: 28px 30px; color: #171717; background: #fff; border: 1px solid #ded8ce; font: 12px/1.45 "Courier New", monospace; }
.medrec-report-header { display:flex; justify-content:space-between; align-items:flex-start; gap:24px; margin-bottom:18px; }
.medrec-clinic-name { margin:0 0 7px; font-size:11px; font-weight:bold; letter-spacing:.12em; text-transform:uppercase; }
.medrec-report-header h2 { margin:0; font: bold 18px "Courier New", monospace; text-transform:uppercase; }
.medrec-report-status { min-width:220px; padding:8px 10px; border:1px solid #222; }
.medrec-report-status strong,.medrec-report-status span { display:block; }
.medrec-report-status span { margin-top:5px; }
.medrec-report-grid { display:grid; grid-template-columns:1fr 1fr 1fr; gap:22px; margin:10px 0 18px; }
.medrec-report-grid h3,.medrec-section-title { margin:0 0 9px; font:bold 11px "Courier New",monospace; text-transform:uppercase; }
.medrec-report-field { display:grid; grid-template-columns:minmax(95px,auto) minmax(0,1fr); gap:8px; margin:4px 0; }
.medrec-report-field b { text-transform:uppercase; }
.medrec-report-field span { overflow-wrap:anywhere; }
.medrec-report-rule { height:0; border:0; border-top:1px solid #222; margin:15px 0; }
.medrec-table-wrap { width:100%; overflow-x:auto; }
.medrec-table { width:100%; border-collapse:collapse; font:12px "Courier New",monospace; }
.medrec-table th,.medrec-table td { padding:7px 6px; border-bottom:1px solid #999; text-align:left; vertical-align:top; }
.medrec-table thead th { border-bottom:2px solid #222; }
.medrec-clinical-notes { min-height:32px; margin:0; white-space:pre-wrap; overflow-wrap:anywhere; }
.medrec-clinical-item { margin:0 0 10px; }
.medrec-clinical-item > strong { display:block; margin-bottom:3px; text-transform:uppercase; font-size:10px; }
.medrec-clinical-meta { margin:0 0 10px; }
.medrec-attachment { margin:12px 0 0; }
.medrec-attachment a { color:#111; text-decoration:underline; }
.medrec-report-footer { margin-top:20px; padding-top:8px; border-top:1px solid #222; font-size:10px; }

@media (max-width: 800px) {
    .medrec-report-grid { grid-template-columns:1fr 1fr; }
    .medrec-report-grid section:last-child { grid-column:1 / -1; }
}
@media (max-width: 600px) {
    .medrec-panel { padding:17px 15px; }
    .medrec-panel > .panel-header { align-items:flex-start; flex-direction:column; gap:12px; }
    .medrec-panel > .panel-header .quick-actions { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); width:100%; gap:8px; }
    .medrec-panel > .panel-header .quick-actions > * { min-width:0; padding-right:10px; padding-left:10px; text-align:center; }
    .medrec-paper { padding:18px 14px; }
    .medrec-report-header { flex-direction:column; }
    .medrec-report-status { width:100%; }
    .medrec-report-grid { grid-template-columns:1fr; gap:14px; }
    .medrec-report-grid section:last-child { grid-column:auto; }
    .medrec-table { min-width:610px; }
}

@media print {
    @page { margin: 0; size: portrait; }
    html,body { width:100% !important; min-width:0 !important; margin:0 !important; padding:0 !important; overflow:visible !important; }
    body { padding:12mm !important; }
    .site-shell,.page-content,.dashboard-grid,.medrec-main,.medrec-panel { display:block !important; width:100% !important; max-width:none !important; min-width:0 !important; margin:0 !important; padding:0 !important; overflow:visible !important; box-sizing:border-box !important; gap:0 !important; }
    .medrec-no-print,.topbar,.sidebar,.sidebar-card,.mobile-app-nav { display:none !important; }
    .medrec-paper { width:100% !important; max-width:none !important; min-width:0 !important; margin:0 !important; padding:0 !important; border:0 !important; font-size:10px !important; overflow:visible !important; }
    .medrec-report-grid { grid-template-columns:1fr 1fr 1fr !important; gap:12px !important; }
    .medrec-report-grid section:last-child { grid-column:auto !important; }
    .medrec-table-wrap { width:100% !important; overflow:visible !important; }
    .medrec-table { width:100% !important; min-width:0 !important; table-layout:fixed !important; }
    .medrec-table th,.medrec-table td { overflow-wrap:anywhere !important; }
    .medrec-report-header,.medrec-report-grid,.medrec-table-wrap,.medrec-attachment { break-inside:avoid; }
    body { background:#fff !important; }
}
</style>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php if (isset($_GET['print'])): ?><script>window.addEventListener('load', () => window.print());</script><?php endif; ?>
