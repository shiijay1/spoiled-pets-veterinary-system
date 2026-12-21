<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_role(['admin', 'owner', 'veterinarian', 'staff']);

$user         = current_user();
$allServices  = services();
$allItems     = inventory_items();
$viewArchived = ($_GET['view'] ?? '') === 'archived';

seed_service_supplies();
migrate_vaccination_supply();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $serviceKey = trim($_POST['service_key'] ?? '');
        $itemId     = (int) ($_POST['item_id'] ?? 0);
        $qty = filter_var($_POST['qty_per_appointment'] ?? null, FILTER_VALIDATE_INT);

        if ($qty === false || $qty < 1 || $qty > 50) {
            flash('error', 'Quantity per appointment must be between 1 and 50.');
            redirect('service-supplies.php');
        }

        if (isset($allServices[$serviceKey]) && $itemId > 0) {
            try {
                db()->prepare(
                    'INSERT INTO service_supplies
                        (service_key, item_id, qty_per_appointment, is_archived)
                     VALUES (?, ?, ?, 0)
                     ON DUPLICATE KEY UPDATE
                        qty_per_appointment = ?, is_archived = 0'
                )->execute([$serviceKey, $itemId, $qty, $qty]);

                create_notification((int) $user['id'], 'service_supply_linked', 'Supply linked to service', 'You linked an inventory supply to ' . ($allServices[$serviceKey]['label'] ?? 'a service') . '.');
                flash('success', 'Supply linked to service.');
            } catch (\PDOException) {
                flash('error', 'Could not save. The item may already be linked.');
            }
        } else {
            flash('error', 'Invalid service or item.');
        }

        redirect('service-supplies.php');
    }

    if ($action === 'archive' || $action === 'restore') {
        $supplyId = (int) ($_POST['supply_id'] ?? 0);

        if ($supplyId > 0) {
            $archived = $action === 'archive' ? 1 : 0;
            db()->prepare('UPDATE service_supplies SET is_archived = ? WHERE id = ?')
                ->execute([$archived, $supplyId]);
            
            create_notification((int) $user['id'], $action === 'archive' ? 'service_supply_archived' : 'service_supply_restored', $action === 'archive' ? 'Service supply archived' : 'Service supply restored', $action === 'archive' ? 'You archived a supply linked to a service.' : 'You restored a supply linked to a service.');
            flash('success', $action === 'archive' ? 'Supply archived.' : 'Supply restored.');
        }

        redirect($action === 'archive'
            ? 'service-supplies.php'
            : 'service-supplies.php?view=archived');
    }
}

$suppliesByService = [];
foreach (all_service_supplies($viewArchived) as $supply) {
    $suppliesByService[$supply['service_key']][] = $supply;
}

$pageTitle  = 'Service Supplies';
$activePage = 'service-supplies';
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="dashboard-main">
        <section class="panel">
            <div class="panel-header">
                <div>
                    <p class="eyebrow">Inventory</p>
                    <h1><?= $viewArchived ? 'Archived Supplies' : 'Service Supplies' ?></h1>
                </div>

                <div class="quick-actions">
                    <?php if ($viewArchived): ?>
                        <a class="button button-small button-secondary" href="service-supplies.php">
                            Back to Service Supplies
                        </a>
                    <?php else: ?>
                        <a class="button button-small button-secondary" href="service-supplies.php?view=archived">
                            Archived
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <p style="color:var(--text-muted);margin:0 0 20px;">
                Assign medicines and products to each service. When an appointment is marked
                <strong>Completed</strong>, linked items are automatically deducted from inventory.
            </p>

            <div class="svc-search-bar">
                <input
                    type="search"
                    id="supplySearch"
                    placeholder="Search service, item or stock..."
                    oninput="searchServiceSupplies(this.value)"
                    autocomplete="off"
                    aria-label="Search service supplies"
                >
                <?php if (!$viewArchived): ?>
                    <button class="button button-small" type="button" onclick="openAddSupplyModal()">
                        + Add Supply
                    </button>
                <?php endif; ?>
            </div>

            <div class="table-wrap svc-supply-table-wrap">
                <table class="svc-supply-table">
                    <colgroup>
                        <col class="svc-service-column">
                        <col>
                        <col class="svc-actions-column">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Service</th>
                            <th>Items, Stock &amp; Qty per Appointment</th>
                            <th class="svc-actions-heading">Actions</th>
                        </tr>
                    </thead>

                    <tbody id="serviceSuppliesTbody">
                        <?php foreach ($allServices as $key => $service): ?>
                            <?php $serviceSupplies = $suppliesByService[$key] ?? []; ?>

                            <?php if ($serviceSupplies): ?>
                                <tr class="svc-supply-row">
                                    <td>
                                        <?= sanitize($service['label']) ?>
                                        <span class="pill-muted svc-duration">
                                            <?= sanitize($service['duration']) ?>
                                        </span>
                                    </td>

                                    <td class="svc-products-cell" colspan="2">
                                        <div class="svc-products-list">
                                            <?php foreach ($serviceSupplies as $supply): ?>
                                                <?php
                                                $stockStatus = inventory_status_from_quantity(
                                                    (int) $supply['stock']
                                                );
                                                ?>
                                                <div class="svc-product-row">
                                                    <div class="svc-item-entry">
                                                        <span class="svc-item-name">
                                                            <?= sanitize($supply['item_name']) ?>
                                                            <span class="pill-muted svc-unit">
                                                                <?= sanitize($supply['unit']) ?>
                                                            </span>
                                                        </span>

                                                        <span class="svc-item-meta">
                                                            Stock: <?= (int) $supply['stock'] ?>
                                                            <?= sanitize($supply['unit']) ?>
                                                            <?php if ($stockStatus !== 'In Stock'): ?>
                                                                <span class="svc-stock-status">
                                                                    (<?= $stockStatus === 'Low Stock' ? 'Low' : 'Out of Stock' ?>)
                                                                </span>
                                                            <?php endif; ?>
                                                            &middot; Use:
                                                            <?= (int) $supply['qty_per_appointment'] ?>
                                                            per appointment
                                                        </span>
                                                    </div>

                                                    <form
                                                        class="svc-product-action"
                                                        method="post"
                                                        onsubmit="return openFormConfirm(this, '<?= $viewArchived ? 'Restore this supply?' : 'Archive this supply?' ?>', '<?= $viewArchived ? 'Restore' : 'Archive' ?>')"
                                                    >
                                                        <input type="hidden" name="action" value="<?= $viewArchived ? 'restore' : 'archive' ?>">
                                                        <input type="hidden" name="supply_id" value="<?= (int) $supply['id'] ?>">
                                                        <button class="button button-small button-secondary" type="submit">
                                                            <?= $viewArchived ? 'Restore' : 'Archive' ?>
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>

                        <?php if (!$suppliesByService): ?>
                            <tr>
                                <td colspan="3" class="empty-state">
                                    No supplies linked to services yet.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</section>

<?php if (!$viewArchived): ?>
    <div class="modal-overlay" id="addSupplyModal" onclick="closeAddSupplyModal(event)">
        <div class="modal-card svc-add-modal">
            <div class="modal-header">
                <h2>Add Supply</h2>
                <button
                    class="modal-close"
                    type="button"
                    onclick="closeAddSupplyModal()"
                    aria-label="Close"
                >&times;</button>
            </div>

            <form method="post" class="stack-form svc-add-modal-form">
                <input type="hidden" name="action" value="add">

                <label>
                    Service
                    <select name="service_key" required>
                        <option value="">Select service...</option>
                        <?php foreach ($allServices as $key => $service): ?>
                            <option value="<?= sanitize($key) ?>">
                                <?= sanitize($service['label']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>
                    Item
                    <select name="item_id" required>
                        <option value="">Select item...</option>
                        <?php foreach ($allItems as $item): ?>
                            <option value="<?= (int) $item['id'] ?>">
                                <?= sanitize($item['item_name']) ?> (<?= sanitize($item['unit']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>
                    Quantity per appointment
                    <input
                        type="number"
                        name="qty_per_appointment"
                        value="1"
                        min="1"
                        max="50"
                        step="1"
                        required
                    >
                </label>

                <button class="button" type="submit">Save Supply</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<style>
.svc-add-modal-form {
    display: grid;
    gap: 14px;
}

.svc-search-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    width: 100%;
    margin: 20px 0 6px;
}

.svc-search-bar input {
    width: min(340px, 100%);
    min-height: 40px;
    padding: 9px 14px 9px 38px;
    border: 1px solid var(--line);
    border-radius: 999px;
    background: #fff;
    font: inherit;
    font-size: 0.88rem;
}

.svc-supply-table-wrap {
    margin-top: 4px;
}

.svc-supply-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.88rem;
    min-width: 700px;
    table-layout: fixed;
}

.svc-service-column {
    width: 24%;
}

.svc-actions-column {
    width: 130px;
}

.svc-supply-table th {
    text-align: left;
    padding: 16px 10px;
    font-size: 0.75rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #765943;
    border-bottom: 1px solid var(--line);
}

.svc-supply-table td {
    padding: 18px 10px;
    border-bottom: 1px solid var(--line);
    vertical-align: middle;
}

.svc-duration {
    margin-left: 5px;
    font-size: 0.72rem;
}

.svc-unit {
    margin-left: 4px;
    font-size: 0.72rem;
}

.svc-stock-status {
    color: var(--muted);
    font-size: 0.82rem;
}

.svc-actions-heading {
    text-align: left;
}

.svc-products-cell {
    padding-top: 12px !important;
    padding-bottom: 12px !important;
}

.svc-products-list {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 110px;
}

.svc-product-row {
    display: grid;
    grid-column: 1 / -1;
    grid-template-columns: minmax(0, 1fr) 110px;
    align-items: center;
    column-gap: 10px;
    padding: 8px 0;
}

.svc-product-row + .svc-product-row {
    border-top: 1px solid var(--line);
}

.svc-item-entry {
    display: grid;
    gap: 2px;
    min-width: 0;
}

.svc-item-name {
    font-weight: 600;
}

.svc-item-meta {
    color: var(--text-muted);
    font-size: 0.82rem;
}

.svc-product-action {
    display: flex;
    align-items: center;
    justify-self: start;
    margin: 0;
    padding: 0;
}

@media (max-width: 760px) {
    .svc-search-bar {
        align-items: stretch;
        flex-direction: column;
    }

    .svc-search-bar input {
        width: 100%;
    }
}
</style>

<script>
function openAddSupplyModal() {
    document.getElementById('addSupplyModal')?.classList.add('modal-open');
}

function closeAddSupplyModal(event) {
    if (event && event.target !== event.currentTarget) return;
    document.getElementById('addSupplyModal')?.classList.remove('modal-open');
}

function searchServiceSupplies(value) {
    const query = value.trim().toLowerCase();

    document.querySelectorAll('.svc-supply-row').forEach(row => {
        row.hidden = !row.textContent.toLowerCase().includes(query);
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
