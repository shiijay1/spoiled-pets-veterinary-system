<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_role(['admin', 'owner', 'veterinarian', 'staff']);

try {
    db()->exec('ALTER TABLE users ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0');
} catch (PDOException) {
    // The column is already present.
}

$showArchived = ($_GET['view'] ?? '') === 'archived';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['client_archive_action'])) {
    $clientId = filter_var($_POST['client_id'] ?? null, FILTER_VALIDATE_INT);
    $archiveValue = $_POST['client_archive_action'] === 'archive' ? 1 : 0;
    if ($clientId && $clientId > 0) {
        $stmt = db()->prepare('UPDATE users SET is_archived = ? WHERE id = ? AND role = "client"');
        $stmt->execute([$archiveValue, $clientId]);
        flash('success', $archiveValue ? 'Client record archived.' : 'Client record restored.');
    }
    redirect('records.php' . ($showArchived ? '?view=archived' : ''));
}

$clients = all_clients($showArchived);
$pageTitle = 'Client Records';
$activePage = 'records';
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid client-records-page">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div class="client-records-main">
        <section class="panel client-records-panel">
            <div class="panel-header medical-records-header client-records-heading">
                <div>
                    <p class="eyebrow">Client Directory</p>
                    <h1>Client Records</h1>
                </div>
                <div class="client-records-heading-tools">
                    <a class="client-records-view-link" href="records.php">← Active</a>
                    <a class="client-records-view-link" href="records.php?view=archived">Archived</a>
                </div>
            </div>
            <div class="client-records-toolbar">
                <label class="client-records-search">
                    <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"></circle><path d="m16 16 4 4"></path></svg>
                    <input type="search" id="clientRecordSearch" aria-label="Search client records" placeholder="Search by client, pet, email or phone" autocomplete="off">
                </label>
                <span class="medical-records-count"><?= count($clients) ?> record(s)</span>
            </div>
            <?php if (!$clients): ?>
                <p class="empty-state">There are no <?= $showArchived ? 'archived' : 'active' ?> client records to show.</p>
            <?php else: ?>
                <div class="table-wrap client-records-table-wrap">
                    <table class="client-records-table">
                        <thead><tr><th>Customer ID</th><th>Client</th><th>Email</th><th>Phone</th><th>Pets</th><th>Last Visit</th><th>Details</th><th>Action</th></tr></thead>
                        <tbody id="clientRecordRows">
                            <?php foreach ($clients as $client): ?>
                                <tr data-client-search="<?= sanitize(strtolower(implode(' ', [$client['name'], $client['email'], $client['phone'] ?? '', $client['pet_names'] ?? '']))) ?>">
                                    <td data-label="Customer ID"><?= customer_identifier((int) $client['customer_number']) ?></td>
                                    <td data-label="Client"><?= sanitize($client['name']) ?></td>
                                    <td data-label="Email"><?= sanitize($client['email']) ?></td>
                                    <td data-label="Phone"><?= sanitize(trim((string) ($client['phone'] ?? '')) ?: '—') ?></td>
                                    <td data-label="Pets"><?= !empty($client['pet_names']) ? sanitize($client['pet_names']) : 'No pets' ?></td>
                                    <td data-label="Last Visit"><?= $client['last_visit'] ? sanitize(date('M j, Y', strtotime((string) $client['last_visit']))) : 'No visits yet' ?></td>
                                    <td data-label="Details"><a class="client-record-action" href="client-record.php?client_id=<?= (int) $client['id'] ?>">View Details</a></td>
                                    <td data-label="Action" class="client-records-actions">
                                        <form method="post" onsubmit="return confirm('<?= $showArchived ? 'Restore' : 'Archive' ?> this client record?')">
                                            <input type="hidden" name="client_id" value="<?= (int) $client['id'] ?>">
                                            <input type="hidden" name="client_archive_action" value="<?= $showArchived ? 'restore' : 'archive' ?>">
                                            <button class="client-record-action secondary" type="submit"><?= $showArchived ? 'Restore' : 'Archive' ?></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="empty-state" id="clientRecordNoMatches" hidden>No clients match your search.</p>
            <?php endif; ?>
        </section>
    </div>
</section>
<style>
.client-records-main { min-width:0; }
.client-records-panel { padding:26px 28px 18px; border-radius:22px; }
.client-records-heading { align-items:flex-start; }
.client-records-heading .eyebrow { margin:0 0 4px; }
.client-records-heading h1 { margin:0; font-family:"DM Serif Display",serif; font-size:clamp(2.2rem,4vw,3rem); line-height:1; }
.client-records-heading-tools { display:flex; align-items:center; gap:10px; padding-top:16px; }
.client-records-view-link { display:inline-flex; align-items:center; justify-content:center; min-height:36px; padding:0 15px; border:1px solid #ead9c2; border-radius:999px; background:#fff; color:#b96800; font-size:.8rem; font-weight:700; text-decoration:none; white-space:nowrap; }
.client-records-view-link:hover { background:#fff6e9; }
.client-records-toolbar { display:flex; align-items:center; justify-content:space-between; gap:12px; margin:20px 0 12px; }
.client-records-search { width:min(340px,100%); display:flex; align-items:center; gap:9px; padding:0 12px; border:1px solid #ead9c2; border-radius:999px; background:#fff; color:#a78669; }
.client-records-search svg { width:15px; height:15px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; }
.client-records-search input { width:100%; min-height:36px; padding:6px 0; border:0; outline:0; background:transparent; font:inherit; font-size:.78rem; }
.client-records-hint { color:#978675; font-size:.74rem; }
.client-records-table-wrap { min-width:0; overflow-x:auto; }
.client-records-table { min-width:900px; width:100%; border-collapse:collapse; }
.client-records-table th { padding:14px 9px; color:var(--accent-deep); font-family:"Manrope",sans-serif; font-size:.78rem; font-weight:800; letter-spacing:.07em; text-transform:uppercase; white-space:nowrap; }
.client-records-table td { padding:17px 9px; border-bottom:1px solid #f0e3d1; font-family:"Manrope",sans-serif; font-size:.95rem; }
.client-records-table tbody tr:hover { background:#fffaf2; }
.client-records-table td small { display:block; margin-top:3px; color:#9a8775; font-size:.68rem; }
.client-records-actions { white-space:nowrap; }
.client-records-actions form { display:inline; }
.client-record-action { display:inline-flex; align-items:center; justify-content:center; min-height:32px; padding:0 15px; border:0; border-radius:999px; background:#fff2df; color:#c16d00; font:inherit; font-size:.76rem; font-weight:800; text-decoration:none; cursor:pointer; white-space:nowrap; }
.client-record-action.secondary { margin-left:4px; background:#f4f2f0; color:#75685c; }
@media(max-width:700px) {
    .client-records-panel { padding:18px 14px; }
    .client-records-heading { align-items:flex-start; flex-direction:column; }
    .client-records-heading-tools { width:100%; padding-top:0; }
    .client-records-toolbar { align-items:flex-start; flex-direction:column; }
    .client-records-table { min-width:0; }
    .client-records-table thead { display:none; }
    .client-records-table tbody { display:grid; gap:10px; }
    .client-records-table tbody tr { display:grid; grid-template-columns:1fr 1fr; padding:8px 10px; border:1px solid #f0e3d1; border-radius:12px; }
    .client-records-table tbody td { display:flex; flex-direction:column; gap:4px; padding:8px 5px; border:0; overflow-wrap:anywhere; }
    .client-records-table tbody td::before { content:attr(data-label); color:#d07800; font-size:.62rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; }
    .client-records-table tbody td[data-label="Client"],.client-records-table tbody td[data-label="Email"],.client-records-table tbody td[data-label="Details"],.client-records-table tbody td[data-label="Action"] { grid-column:1/-1; }
}
</style>
<script>
document.getElementById('clientRecordSearch')?.addEventListener('input', function () {
    const query = this.value.trim().toLowerCase();
    let visible = 0;
    document.querySelectorAll('#clientRecordRows tr').forEach(row => {
        const matches = row.dataset.clientSearch.includes(query);
        row.hidden = !matches;
        if (matches) visible++;
    });
    const noMatches = document.getElementById('clientRecordNoMatches');
    if (noMatches) noMatches.hidden = visible > 0;
});
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
