<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_role(['admin', 'owner', 'veterinarian', 'staff']);

$user = current_user();
ensure_inventory_batches_table();
notify_expiring_batches();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';

    if ($action === 'add_batch') {
        $itemId     = (int) ($_POST['item_id'] ?? 0);
        $batchQty   = (int) ($_POST['batch_qty'] ?? 0);
        $expiryDate = trim($_POST['expiry_date'] ?? '');
        $clinicToday = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
        $minimumExpiryDate = $clinicToday->modify('+2 months')->format('Y-m-d');
        $parsedExpiryDate = DateTimeImmutable::createFromFormat('!Y-m-d', $expiryDate);
        $validExpiryDate = $parsedExpiryDate !== false
            && $parsedExpiryDate->format('Y-m-d') === $expiryDate
            && $expiryDate >= $minimumExpiryDate;
        if ($itemId > 0 && $batchQty > 0 && $validExpiryDate) {
            try {
                db()->beginTransaction();
                db()->prepare('INSERT INTO inventory_batches (item_id, batch_qty, expiry_date) VALUES (?, ?, ?)')
                    ->execute([$itemId, $batchQty, $expiryDate]);
                adjust_inventory_item_quantity($itemId, $batchQty);
                db()->commit();

                $batchItemStmt = db()->prepare('SELECT item_name FROM inventory_items WHERE id = ?');
                $batchItemStmt->execute([$itemId]);
                $batchItemName = (string) ($batchItemStmt->fetchColumn() ?: 'an item');
                create_notification((int) $user['id'], 'inventory_batch_added', 'Inventory batch added', sprintf('You added %d units to %s.', $batchQty, $batchItemName));
                flash('success', 'Batch added and inventory quantity updated.');
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                flash('error', 'The batch could not be added. Please check the item and try again.');
            }
        } else {
            flash('error', 'Enter a valid expiry date at least 2 months from today and a batch quantity greater than zero.');
        }
        redirect('inventory.php');
    }

    if ($action === 'delete_batch') {
        $batchId = (int) ($_POST['batch_id'] ?? 0);
        if ($batchId > 0) {
            try {
                db()->beginTransaction();
                $batchItemStmt = db()->prepare('SELECT b.item_id, b.batch_qty, i.item_name FROM inventory_batches b JOIN inventory_items i ON i.id = b.item_id WHERE b.id = ? FOR UPDATE');
                $batchItemStmt->execute([$batchId]);
                $batch = $batchItemStmt->fetch();
                if ($batch) {
                    db()->prepare('DELETE FROM inventory_batches WHERE id = ?')->execute([$batchId]);
                    adjust_inventory_item_quantity((int) $batch['item_id'], -(int) $batch['batch_qty']);
                }
                db()->commit();
                if ($batch) {
                    create_notification((int) $user['id'], 'inventory_batch_removed', 'Inventory batch removed', sprintf('You removed %d units from %s.', (int) $batch['batch_qty'], $batch['item_name']));
                    flash('success', 'Batch removed and inventory quantity updated.');
                } else {
                    flash('error', 'The batch could not be found.');
                }
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                flash('error', 'The batch could not be removed. Please try again.');
            }
        }
        redirect('inventory.php');
    }

    if ($action === 'archive') {
        $itemId = (int) ($_POST['item_id'] ?? 0);
        if ($itemId > 0) {
            $itemNameStmt = db()->prepare('SELECT item_name FROM inventory_items WHERE id = ?');
            $itemNameStmt->execute([$itemId]);
            $itemName = (string) ($itemNameStmt->fetchColumn() ?: 'an item');
            db()->prepare('UPDATE inventory_items SET is_archived = 1 WHERE id = ?')->execute([$itemId]);
            create_notification((int) $user['id'], 'inventory_archived', 'Inventory item archived', 'You archived ' . $itemName . '.');
            flash('success', 'Item archived.');
        }
        redirect('inventory.php');
    }

    if ($action === 'restore') {
        $itemId = (int) ($_POST['item_id'] ?? 0);
        if ($itemId > 0) {
            $itemNameStmt = db()->prepare('SELECT item_name FROM inventory_items WHERE id = ?');
            $itemNameStmt->execute([$itemId]);
            $itemName = (string) ($itemNameStmt->fetchColumn() ?: 'an item');
            db()->prepare('UPDATE inventory_items SET is_archived = 0 WHERE id = ?')->execute([$itemId]);
            create_notification((int) $user['id'], 'inventory_restored', 'Inventory item restored', 'You restored ' . $itemName . '.');
            flash('success', 'Item restored.');
        }
        redirect('inventory.php?view=archived');
    }

    $itemId     = (int) ($_POST['item_id'] ?? 0);
    $itemName   = trim($_POST['item_name'] ?? '');
    $category   = trim($_POST['category'] ?? '');
    $quantity   = (int) ($_POST['quantity'] ?? 0);
    $unit       = trim($_POST['unit'] ?? '');
    $unitDetail = trim($_POST['unit_detail'] ?? '');
    $description= trim($_POST['description'] ?? '');
    $status     = inventory_status_from_quantity($quantity);

    if ($itemName === '' || $category === '' || $quantity < 0 || $unit === '') {
        flash('error', 'Please complete the inventory form.');
    } elseif (mb_strlen($itemName) > 20 || mb_strlen($category) > 20 || mb_strlen($unit) > 20 || mb_strlen($unitDetail) > 20 || mb_strlen($description) > 20) {
        flash('error', 'Item name, category, unit, unit specification, and description must each be 20 characters or fewer.');
    } elseif ($itemId > 0) {
        $stmt = db()->prepare('UPDATE inventory_items SET item_name = ?, category = ?, quantity = ?, unit = ?, status = ?, description = ?, unit_detail = ? WHERE id = ?');
        $stmt->execute([$itemName, $category, $quantity, $unit, $status, $description ?: null, $unitDetail ?: null, $itemId]);
        create_notification((int) $user['id'], 'inventory_updated', 'Inventory item updated', 'You updated ' . $itemName . '.');
        flash('success', 'Inventory item updated.');
        redirect('inventory.php');
    } else {
        $stmt = db()->prepare('INSERT INTO inventory_items (item_name, category, quantity, unit, status, description, unit_detail) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$itemName, $category, $quantity, $unit, $status, $description ?: null, $unitDetail ?: null]);
        create_notification((int) $user['id'], 'inventory_added', 'Inventory item added', 'You added ' . $itemName . '.');
        flash('success', 'Inventory item added.');
        redirect('inventory.php');
    }
}

seed_unit_details();
$viewArchived  = ($_GET['view'] ?? '') === 'archived';
$allItems      = $viewArchived ? archived_inventory_items() : inventory_items();
$notifications = $viewArchived ? [] : inventory_notifications();

if (!$viewArchived) {
    $stockPriority = ['Out of Stock' => 0, 'Low Stock' => 1, 'In Stock' => 2];
    usort($allItems, static function (array $a, array $b) use ($stockPriority): int {
        $aPriority = $stockPriority[inventory_status_from_quantity((int) $a['quantity'])] ?? 3;
        $bPriority = $stockPriority[inventory_status_from_quantity((int) $b['quantity'])] ?? 3;

        return ($aPriority <=> $bPriority)
            ?: strcasecmp((string) $a['item_name'], (string) $b['item_name']);
    });
}

// Category filter
$categories = array_unique(array_column($allItems, 'category'));
sort($categories);
$filterCat  = $_GET['category'] ?? '';
$items      = $filterCat !== '' && $filterCat !== 'all'
    ? array_values(array_filter($allItems, fn($i) => $i['category'] === $filterCat))
    : $allItems;
$totalItems = count($items);

// Load all batches grouped by item_id for JS
$allBatchRows = db()->query('SELECT * FROM inventory_batches ORDER BY expiry_date ASC')->fetchAll();
$batchesByItem = [];
foreach ($allBatchRows as $b) {
    $batchesByItem[(int)$b['item_id']][] = $b;
}

$pageTitle  = 'Inventory';
$activePage = 'inventory';
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div>
        <div class="inventory-panels-layout<?= $notifications ? ' has-alerts' : '' ?>">
        <section class="panel">
            <div class="panel-header">
                <div>
                    <p class="eyebrow">Stock</p>
                    <h1><?= $viewArchived ? 'Archived Items' : 'Inventory' ?></h1>
                </div>
                <div class="quick-actions">
                    <span class="pill-muted"><?= $totalItems ?> item(s)</span>
                    <?php if ($viewArchived): ?>
                        <a class="button button-small button-secondary" href="inventory.php">← Back to Inventory</a>
                    <?php else: ?>
                        <a class="button button-small button-secondary" href="inventory.php?view=archived">Archived</a>
                        <button class="button button-small" onclick="openModal()">+ Add Item</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="inv-search-bar">
                <input type="search" id="invSearch" placeholder="Search items…" oninput="searchInventory(this.value)" autocomplete="off">
            </div>

            <?php if (!$viewArchived && $categories): ?>
            <div class="inv-filter-bar">
                <?php
                $activeCat  = $filterCat === '' || $filterCat === 'all' ? 'all' : $filterCat;
                $filterBase = $viewArchived ? 'inventory.php?view=archived&' : 'inventory.php?';
                ?>
                <a href="<?= "{$filterBase}category=all" ?>" class="inv-filter-pill <?= $activeCat === 'all' ? 'inv-filter-active' : '' ?>">All</a>
                <?php foreach ($categories as $cat): ?>
                    <a href="<?= $filterBase ?>category=<?= urlencode($cat) ?>" class="inv-filter-pill <?= $activeCat === $cat ? 'inv-filter-active' : '' ?>">
                        <?= sanitize($cat) ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if (!$items): ?>
                <p class="empty-state"><?= $viewArchived ? 'No archived items.' : ($filterCat ? 'No items in this category.' : 'No inventory items yet.') ?></p>
            <?php else: ?>
            <div class="table-wrap" style="max-height:520px;overflow-y:auto;">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Category</th>
                            <th>Stock</th>
                            <?php if (!$viewArchived): ?><th>Status</th><?php endif; ?>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <?php
                            $itemStatus = inventory_status_from_quantity((int) $item['quantity']);
                            $stockPillClass = match($itemStatus) {
                                'In Stock'     => 'status-pill-completed',
                                'Low Stock'    => 'status-pill-low-stock',
                                'Out of Stock' => 'status-pill-cancelled',
                                default        => '',
                            };
                            $detailData = htmlspecialchars(json_encode([
                                'name'       => $item['item_name'],
                                'category'   => $item['category'],
                                'quantity'   => (int) $item['quantity'],
                                'unit'       => $item['unit'],
                                'unitDetail' => $item['unit_detail'] ?? '',
                                'description'=> $item['description'] ?? '',
                                'status'     => $itemStatus,
                                'statusClass'=> $stockPillClass,
                                'batches'    => $batchesByItem[(int)$item['id']] ?? [],
                            ]), ENT_QUOTES);
                            ?>
                            <tr>
                                <td><?= sanitize($item['item_name']) ?></td>
                                <td><?= sanitize($item['category']) ?></td>
                                <td>
                                    <span class="inv-stock-badge">
                                        <?= (int) $item['quantity'] ?> <span class="inv-stock-unit"><?= sanitize($item['unit']) ?></span>
                                    </span>
                                </td>
                                <?php if (!$viewArchived): ?>
                                    <td><span class="status-pill <?= $stockPillClass ?>"><?= sanitize($itemStatus) ?></span></td>
                                <?php endif; ?>
                                <td class="inventory-action-cell">
                                    <?php if ($viewArchived): ?>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="action" value="restore">
                                            <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>">
                                            <button class="table-action">Restore</button>
                                        </form>
                                    <?php else: ?>
                                        <button class="table-action" onclick="openDetailModal(<?= $detailData ?>)">View Details</button>
                                        <?php $itemBatches = $batchesByItem[(int)$item['id']] ?? []; ?>
                                        <button class="table-action" onclick="openModal(<?= (int) $item['id'] ?>,<?= htmlspecialchars(json_encode($item['item_name']), ENT_QUOTES) ?>,<?= htmlspecialchars(json_encode($item['category']), ENT_QUOTES) ?>,<?= (int) $item['quantity'] ?>,<?= htmlspecialchars(json_encode($item['unit']), ENT_QUOTES) ?>,<?= htmlspecialchars(json_encode($item['description'] ?? ''), ENT_QUOTES) ?>,<?= htmlspecialchars(json_encode($item['unit_detail'] ?? ''), ENT_QUOTES) ?>,<?= htmlspecialchars(json_encode($itemBatches), ENT_QUOTES) ?>)">Edit</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php endif; ?>
        </section>

        <?php if ($notifications): ?>
        <section class="panel">
            <div class="panel-header">
                <h3>Stock Alerts</h3>
                <span class="pill-muted"><?= count($notifications) ?> alert(s)</span>
            </div>
            <div class="notification-list">
                <?php foreach ($notifications as $index => $notification): ?>
                    <article class="notification-card notification-<?= sanitize($notification['type']) ?>"<?= $index >= 5 ? ' hidden data-extra-stock-alert' : '' ?>>
                        <strong><?= sanitize($notification['title']) ?></strong>
                        <p><?= sanitize($notification['message']) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php if (count($notifications) > 5): ?>
                <div style="margin-top:12px;text-align:center;">
                    <button class="table-action" type="button" id="stockAlertsToggle" aria-expanded="false" onclick="toggleStockAlerts()">View all (<?= count($notifications) - 5 ?> more)</button>
                </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>
        </div>
    </div>
</section>

<script>
function toggleStockAlerts() {
    const extras = document.querySelectorAll('[data-extra-stock-alert]');
    const button = document.getElementById('stockAlertsToggle');
    const expanded = button.getAttribute('aria-expanded') === 'true';
    extras.forEach(alert => { alert.hidden = expanded; });
    button.setAttribute('aria-expanded', String(!expanded));
    button.textContent = expanded ? `View all (${extras.length} more)` : 'Show less';
}
</script>

<!-- Modal -->
<div class="modal-overlay" id="modalOverlay" onclick="closeModal(event)">
    <div class="modal-card">
        <div class="modal-header">
            <h2 id="modalTitle">Add Item</h2>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        <form class="stack-form" method="post" id="modalForm">
            <input type="hidden" name="action" id="modalAction" value="save">
            <input type="hidden" name="item_id" id="modalItemId" value="0">
            <label>Item name <input type="text" name="item_name" id="modalItemName" placeholder="Item name" maxlength="20" required></label>
            <label>Category <input type="text" name="category" id="modalCategory" placeholder="Category" maxlength="20" required></label>
            <div class="form-row">
                <label>Quantity <input type="number" name="quantity" id="modalQuantity" placeholder="Quantity" min="0" required></label>
                <label>Unit <input type="text" name="unit" id="modalUnit" placeholder="e.g. pcs, ml" maxlength="20" required></label>
            </div>
            <label>Unit Specification <input type="text" name="unit_detail" id="modalUnitDetail" placeholder="e.g. 1 bottle = 500mL, 1 box = 50 tablets" maxlength="20"></label>
            <div id="batchSection" style="display:none;">
                <p class="batch-section-title">Expiration Batches</p>
                <div id="batchList"></div>
                <div class="batch-add-form">
                    <input type="hidden" id="batchItemId" value="0">
                    <input type="number" id="batchQtyInput" placeholder="Qty" min="1">
                    <input type="date" id="batchDateInput" min="<?= (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->modify('+2 months')->format('Y-m-d') ?>">
                    <button type="button" class="button button-small" onclick="submitBatchAdd()">+ Add Batch</button>
                </div>
            </div>
            <label>Description <textarea name="description" id="modalDescription" placeholder="Brief description of this item" rows="2" maxlength="20" style="resize:vertical;"></textarea></label>
            <p class="form-note">Status updates automatically. 5 or fewer units triggers a stock alert.</p>
            <div class="quick-actions">
                <button class="button" type="submit" id="modalSubmit">Add Item</button>
                <button class="button button-secondary" type="button" onclick="closeModal()">Cancel</button>
                <button class="button table-action-muted" type="button" id="modalArchiveBtn" style="display:none;" onclick="archiveItem()">Archive</button>
            </div>
        </form>
    </div>
</div>

<!-- Hidden form for batch add/delete (avoids nested-form invalid HTML) -->
<form method="post" id="batchActionForm" style="display:none;">
    <input type="hidden" name="action"      id="bafAction">
    <input type="hidden" name="batch_id"    id="bafBatchId">
    <input type="hidden" name="item_id"     id="bafItemId">
    <input type="hidden" name="batch_qty"   id="bafQty">
    <input type="hidden" name="expiry_date" id="bafDate">
</form>

<script>
function openModal(id, name, category, quantity, unit, description, unitDetail, batches) {
    const isEdit = id !== undefined;
    document.getElementById('modalTitle').textContent        = isEdit ? 'Edit Item' : 'Add Item';
    document.getElementById('modalSubmit').textContent       = isEdit ? 'Update Item' : 'Add Item';
    document.getElementById('modalAction').value             = 'save';
    document.getElementById('modalItemId').value             = isEdit ? id : 0;
    document.getElementById('modalItemName').value           = isEdit ? name : '';
    document.getElementById('modalCategory').value           = isEdit ? category : '';
    document.getElementById('modalQuantity').value           = isEdit ? quantity : '';
    document.getElementById('modalUnit').value               = isEdit ? unit : '';
    document.getElementById('modalUnitDetail').value         = isEdit ? (unitDetail || '') : '';
    document.getElementById('modalDescription').value        = isEdit ? (description || '') : '';
    document.getElementById('modalArchiveBtn').style.display = isEdit ? 'inline-flex' : 'none';
    const batchSection = document.getElementById('batchSection');
    if (isEdit) {
        document.getElementById('batchItemId').value = id;
        renderBatches(batches || []);
        batchSection.style.display = '';
    } else {
        batchSection.style.display = 'none';
    }
    document.getElementById('modalOverlay').classList.add('modal-open');
}

function renderBatches(batches) {
    const list = document.getElementById('batchList');
    if (!batches || !batches.length) {
        list.innerHTML = '<p class="batch-empty">No expiration batches recorded yet.</p>';
        return;
    }
    const today = new Date().toISOString().split('T')[0];
    list.innerHTML = batches.map(b => {
        const expiry = b.expiry_date;
        const daysLeft = Math.ceil((new Date(expiry) - new Date(today)) / 86400000);
        const isExpired = expiry < today;
        const expClass  = isExpired ? 'batch-expired' : (daysLeft <= 30 ? 'batch-expiring' : 'batch-ok');
        const tag       = isExpired ? 'EXPIRED' : (daysLeft <= 30 ? daysLeft + 'd left' : '');
        return `<div class="batch-item ${expClass}">
            <span class="batch-qty">${b.batch_qty} units</span>
            <span class="batch-date">Exp: ${expiry}${tag ? ' <span class="batch-tag">'+tag+'</span>' : ''}</span>
            <button type="button" class="batch-delete-btn" onclick="submitBatchDelete(${b.id})">&times;</button>
        </div>`;
    }).join('');
}

function submitBatchDelete(batchId) {
    document.getElementById('bafAction').value  = 'delete_batch';
    document.getElementById('bafBatchId').value = batchId;
    openActionConfirm('Remove this batch?', () => document.getElementById('batchActionForm').submit(), 'Remove Batch');
}

function submitBatchAdd() {
    const qty    = document.getElementById('batchQtyInput').value;
    const date   = document.getElementById('batchDateInput').value;
    const itemId = document.getElementById('batchItemId').value;
    const dateInput = document.getElementById('batchDateInput');
    if (!qty || !date) { showAppNotice('Please enter quantity and expiry date.'); return; }
    if (date < dateInput.min) {
        showAppNotice('Choose an expiry date at least 2 months from today.');
        return;
    }
    document.getElementById('bafAction').value  = 'add_batch';
    document.getElementById('bafItemId').value  = itemId;
    document.getElementById('bafQty').value     = qty;
    document.getElementById('bafDate').value    = date;
    document.getElementById('batchActionForm').submit();
}

function archiveItem() {
    document.getElementById('modalAction').value = 'archive';
    openActionConfirm('Archive this item?', () => document.getElementById('modalForm').submit(), 'Archive');
}

function closeModal(e) {
    if (!e || e.target === document.getElementById('modalOverlay')) {
        document.getElementById('modalOverlay').classList.remove('modal-open');
    }
}

document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeModal(); closeDetailModal(); } });

function openDetailModal(d) {
    document.getElementById('detailModalName').textContent     = d.name;
    document.getElementById('detailModalCategory').textContent = d.category;
    document.getElementById('detailModalDesc').textContent     = d.description || 'No description available.';

    const qtyEl = document.getElementById('detailModalQty');
    qtyEl.innerHTML = `<span class="inv-detail-qty-num">${d.quantity}</span> <span class="inv-detail-qty-unit">${d.unit}</span>`;

    const specEl  = document.getElementById('detailModalSpec');
    const specRow = document.getElementById('detailModalSpecRow');
    if (d.unitDetail) {
        specEl.textContent    = d.unitDetail;
        specRow.style.display = '';
    } else {
        specRow.style.display = 'none';
    }

    const statusEl = document.getElementById('detailModalStatus');
    statusEl.innerHTML = `<span class="status-pill ${d.statusClass}">${d.status}</span>`;

    const batchSection = document.getElementById('detailModalBatchSection');
    const batchList    = document.getElementById('detailModalBatchList');
    if (d.batches && d.batches.length) {
        const today = new Date().toISOString().split('T')[0];
        batchList.innerHTML = d.batches.map(b => {
            const expiry   = b.expiry_date;
            const daysLeft = Math.ceil((new Date(expiry) - new Date(today)) / 86400000);
            const isExpired = expiry < today;
            const expClass  = isExpired ? 'batch-expired' : (daysLeft <= 30 ? 'batch-expiring' : 'batch-ok');
            const tag       = isExpired ? 'EXPIRED' : (daysLeft <= 30 ? daysLeft + 'd left' : '');
            return `<div class="batch-item ${expClass}" style="padding:6px 0;border-bottom:1px solid #f3ebe0;">
                <span class="batch-qty">${b.batch_qty} units</span>
                <span class="batch-date" style="flex:1;text-align:right;">Exp: ${expiry}${tag ? ' <span class="batch-tag">'+tag+'</span>' : ''}</span>
            </div>`;
        }).join('');
        batchSection.style.display = '';
    } else {
        batchSection.style.display = 'none';
    }

    document.getElementById('detailModalOverlay').classList.add('modal-open');
}

function closeDetailModal(e) {
    if (!e || e.target === document.getElementById('detailModalOverlay')) {
        document.getElementById('detailModalOverlay').classList.remove('modal-open');
    }
}

function searchInventory(q) {
    const query = q.trim().toLowerCase();
    const rows = document.querySelectorAll('tbody tr');
    rows.forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(query) ? '' : 'none';
    });
}
</script>
<!-- Item Detail Modal -->
<div class="modal-overlay" id="detailModalOverlay" onclick="closeDetailModal(event)">
    <div class="modal-card inv-detail-card">
        <div class="modal-header">
            <div>
                <p class="eyebrow" style="margin:0 0 2px;">Inventory Item</p>
                <h2 id="detailModalName" style="margin:0;"></h2>
            </div>
            <button class="modal-close" onclick="closeDetailModal()">&times;</button>
        </div>
        <div class="inv-detail-body">
            <div class="inv-detail-row">
                <span class="inv-detail-label">Category</span>
                <span class="inv-detail-value" id="detailModalCategory"></span>
            </div>
            <div class="inv-detail-row inv-detail-stock-row">
                <span class="inv-detail-label">Stock Quantity</span>
                <span class="inv-detail-value" id="detailModalQty"></span>
            </div>
            <div class="inv-detail-row" id="detailModalSpecRow">
                <span class="inv-detail-label">Unit Specification</span>
                <span class="inv-detail-value inv-detail-spec" id="detailModalSpec"></span>
            </div>
            <div class="inv-detail-row">
                <span class="inv-detail-label">Status</span>
                <span class="inv-detail-value" id="detailModalStatus"></span>
            </div>
            <div class="inv-detail-row inv-detail-batch-row" id="detailModalBatchSection" style="display:none; flex-direction:column; align-items:stretch;">
                <span class="inv-detail-label" style="margin-bottom:6px;">Expiration Batches</span>
                <div id="detailModalBatchList"></div>
            </div>
            <div class="inv-detail-row inv-detail-desc-row">
                <span class="inv-detail-label">Description</span>
                <span class="inv-detail-value" id="detailModalDesc"></span>
            </div>
        </div>
    </div>
</div>

<style>
.inv-detail-card { max-width: 420px; width: 100%; }
.inv-detail-body { padding: 8px 24px 24px; display: flex; flex-direction: column; gap: 0; }
.inv-detail-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 0;
    border-bottom: 1px solid #f3ebe0;
    gap: 12px;
}
.inv-detail-row:last-child { border-bottom: none; }
.inv-detail-desc-row { align-items: flex-start; }
.inv-detail-label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--text-muted);
    white-space: nowrap;
}
.inv-detail-value { font-size: 0.92rem; color: var(--text); font-weight: 500; text-align: right; }
.inv-detail-stock-row .inv-detail-value { font-size: 1rem; }
.inv-detail-qty-num {
    font-size: 1.5rem;
    font-weight: 800;
    color: var(--accent-deep);
}
.inv-detail-qty-unit {
    font-size: 0.88rem;
    font-weight: 600;
    color: #a07020;
    margin-left: 4px;
}
.inv-detail-spec {
    background: #fff8ee;
    border: 1px solid #f0d898;
    border-radius: 8px;
    padding: 4px 10px;
    font-size: 0.83rem;
    font-weight: 600;
    color: #7a5200;
    text-align: right;
}

.inv-stock-badge {
    font-size: 0.88rem;
    font-weight: 700;
    color: #4a3200;
}
.inv-stock-unit {
    font-size: 0.78rem;
    color: #a07020;
    font-weight: 500;
}

/* Batch expiry section */
.batch-section-title {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--text-muted);
    margin: 0 0 10px;
}
.batch-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 0;
    border-bottom: 1px solid #f3ebe0;
    font-size: 0.85rem;
}
.batch-item:last-child { border-bottom: none; }
.batch-qty { font-weight: 700; color: var(--text); min-width: 64px; }
.batch-date { flex: 1; color: var(--text-muted); }
.batch-tag {
    display: inline-block;
    font-size: 0.7rem;
    font-weight: 700;
    padding: 1px 7px;
    border-radius: 999px;
    margin-left: 4px;
    vertical-align: middle;
}
.batch-expired  .batch-tag { background: #fee2e2; color: #b91c1c; }
.batch-expiring .batch-tag { background: #fef9c3; color: #854d0e; }
.batch-expired  .batch-date { color: #b91c1c; }
.batch-expiring .batch-date { color: #854d0e; }
.batch-delete-btn {
    background: none;
    border: 1px solid #ddd;
    border-radius: 6px;
    width: 26px;
    height: 26px;
    cursor: pointer;
    font-size: 1rem;
    line-height: 1;
    color: var(--text-muted);
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.batch-delete-btn:hover { border-color: #e33; color: #e33; }
.batch-add-form {
    display: flex;
    gap: 8px;
    align-items: center;
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px dashed #e8d8b0;
    flex-wrap: wrap;
}
.batch-add-form input[type="number"],
.batch-add-form input[type="date"] {
    flex: 1;
    min-width: 90px;
    padding: 6px 10px;
    border: 1px solid #ddd;
    border-radius: 8px;
    font-size: 0.85rem;
    background: #fafafa;
}
.batch-empty {
    font-size: 0.82rem;
    color: var(--text-muted);
    margin: 4px 0 8px;
    font-style: italic;
}
</style>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
