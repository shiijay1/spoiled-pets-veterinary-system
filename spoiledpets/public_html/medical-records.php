<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_login();

$user = current_user();
if (!in_array($user['role'], ['client', 'staff', 'admin', 'owner', 'veterinarian'], true)) {
    flash('error', 'You do not have permission to access medical records.');
    redirect('dashboard.php');
}
$isClient = $user['role'] === 'client';
ensure_appointment_veterinarian_column();
ensure_walkin_column();

if ($isClient) {
    $stmt = db()->prepare('
        SELECT a.id, a.pet_id, a.service_name, a.appointment_date, a.appointment_time, a.notes, a.status, a.is_walkin,
               ' . customer_number_sql('u') . ' AS customer_number,
               u.name  AS client_name,
               p.name  AS pet_name,
               p.pet_type,
               v.name AS veterinarian_name
        FROM appointments a
        JOIN users u ON a.user_id = u.id
        JOIN pets  p ON a.pet_id  = p.id
        LEFT JOIN users v ON v.id = a.veterinarian_id
        WHERE a.status = "Completed" AND a.user_id = ?
        ORDER BY a.appointment_date DESC, a.appointment_time DESC
    ');
    $stmt->execute([(int) $user['id']]);
} else {
    $recordsSql = '
        SELECT a.id, a.pet_id, a.service_name, a.appointment_date, a.appointment_time, a.notes, a.status, a.is_walkin,
               ' . customer_number_sql('u') . ' AS customer_number,
               u.name  AS client_name,
               p.name  AS pet_name,
               p.pet_type,
               a.veterinarian_id,
               v.name AS veterinarian_name
        FROM appointments a
        JOIN users u ON a.user_id = u.id
        JOIN pets  p ON a.pet_id  = p.id
        LEFT JOIN users v ON v.id = a.veterinarian_id
        WHERE a.status = "Completed"';
    if (is_veterinarian_role($user['role'])) {
        $stmt = db()->query($recordsSql . ' ORDER BY a.appointment_date DESC, a.appointment_time DESC');
    } else {
        $recordsSql .= ' AND a.veterinarian_id IS NULL ORDER BY a.appointment_date DESC, a.appointment_time DESC';
        $stmt = db()->query($recordsSql);
    }
}
$records = $stmt->fetchAll();

$pageTitle  = 'Medical Records';
$activePage = 'medical-records';
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div>
    <section class="panel">
        <div class="panel-header medical-records-header">
            <div>
                <p class="eyebrow">Online &amp; Walk-In</p>
                <h1>Medical Records</h1>
            </div>
            <span class="medical-records-count"><?= count($records) ?> record(s)</span>
        </div>

        <?php if (!$records): ?>
            <p class="empty-state">No completed appointments yet.</p>
        <?php else: ?>
        <div class="inv-search-bar medical-records-search-bar">
            <input type="search" id="medSearch" aria-label="Search medical records" placeholder="Search by client, pet, service, date or status" oninput="searchRecords(this.value)" autocomplete="off">
        </div>
        <div class="table-wrap medical-records-wrap">
            <table class="medical-records-table">
                <thead>
                    <tr>
                        <th>Customer ID</th>
                        <th>Booking ID</th>
                        <th>Pet ID</th>
                        <?php if (!$isClient): ?><th>Client</th><?php endif; ?>
                        <th>Pet</th>
                        <th>Service</th>
                        <th>Type</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Status</th>
                        <th>Details</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $rec): ?>
                    <tr>
                        <td data-label="Customer ID"><?= customer_identifier((int) $rec['customer_number']) ?></td>
                        <td data-label="Booking ID"><?= sprintf('%04d', (int) $rec['id']) ?></td>
                        <td data-label="Pet ID">PET<?= sprintf('%04d', (int) $rec['pet_id']) ?></td>
                        <?php if (!$isClient): ?><td data-label="Client"><?= sanitize($rec['client_name']) ?></td><?php endif; ?>
                        <td data-label="Pet"><?= sanitize($rec['pet_name']) ?></td>
                        <td data-label="Service"><?= sanitize($rec['service_name']) ?></td>
                        <td data-label="Type"><span class="status-pill <?= !empty($rec['is_walkin']) ? 'status-pill-checked-in' : 'status-pill-approved' ?>"><?= !empty($rec['is_walkin']) ? 'Walk-In' : 'Online' ?></span></td>
                        <td data-label="Date"><?= sanitize($rec['appointment_date']) ?></td>
                        <td data-label="Time"><?= sanitize(substr((string) $rec['appointment_time'], 0, 5)) ?></td>
                        <td data-label="Status"><span class="status-pill <?= status_pill_class($rec['status']) ?>"><?= sanitize($rec['status']) ?></span></td>
                        <td data-label="Details"><a href="medical-record.php?appointment_id=<?= (int) $rec['id'] ?>" class="table-action">View Details</a></td>
                        <td data-label="Action" class="medical-record-actions">
                            <a href="medical-record.php?appointment_id=<?= (int) $rec['id'] ?>&amp;download=1" class="medical-record-icon-action" aria-label="Download record" title="Download record">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v4h14v-4"/></svg>
                            </a>
                            <a href="medical-record.php?appointment_id=<?= (int) $rec['id'] ?>&amp;print=1" class="medical-record-icon-action" aria-label="Print record" title="Print record">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 8V3h10v5M6 18H4a2 2 0 0 1-2-2v-5a3 3 0 0 1 3-3h14a3 3 0 0 1 3 3v5a2 2 0 0 1-2 2h-2"/><path d="M7 14h10v7H7zM18 11h.01"/></svg>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>
    </div>
</section>

<script>
function searchRecords(q) {
    const query = q.trim().toLowerCase();
    document.querySelectorAll('tbody tr').forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(query) ? '' : 'none';
    });
}
</script>
<style>
.medical-records-search-bar { margin-bottom:12px; }
.medical-records-wrap { min-width:0; }
.medical-records-table { min-width:1050px; width:100%; }
.medical-records-table th,.medical-records-table td { padding:14px 9px; }
.medical-records-table th { color:var(--accent-deep); white-space:nowrap; }
.medical-record-actions { white-space:nowrap; }
.medical-record-icon-action { display:inline-flex; width:32px; height:32px; margin:0 3px; align-items:center; justify-content:center; border-radius:999px; color:var(--accent-deep); background:rgba(247,168,27,.10); }
.medical-record-icon-action:hover { background:rgba(247,168,27,.22); color:var(--accent-deep); }
.medical-record-icon-action svg { width:16px; height:16px; fill:none; stroke:currentColor; stroke-width:1.7; stroke-linecap:round; stroke-linejoin:round; }
@media(max-width:600px) { .medical-records-table { min-width:1050px; } }
</style>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
