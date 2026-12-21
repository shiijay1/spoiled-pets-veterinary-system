<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_role(['owner', 'veterinarian']);
$actor = current_user();

function ensure_users_archived_column(): void
{
    static $done = false;
    if ($done) return;
    try {
        db()->exec('ALTER TABLE users ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0');
    } catch (\PDOException) {
        // Column already exists
    }
    $done = true;
}

ensure_users_archived_column();

function notify_account_change(int $userId, string $type, string $title, string $message): void
{
    try {
        create_notification($userId, $type, $title, $message);
    } catch (Throwable $error) {
        // A notification failure must not turn a successful account change into an HTTP 500.
        error_log('Account notification failed: ' . $error->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';

    if ($action === 'archive') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        if ($userId > 0) {
            $targetStmt = db()->prepare('SELECT name FROM users WHERE id = ?');
            $targetStmt->execute([$userId]);
            $targetName = (string) ($targetStmt->fetchColumn() ?: 'an account');
            db()->prepare('UPDATE users SET is_archived = 1 WHERE id = ?')->execute([$userId]);
            create_notification((int) $actor['id'], 'account_archived', 'Account archived', 'You archived ' . $targetName . '’s account.');
            flash('success', 'Account archived.');
        }
        redirect('manage-users.php');
    }

    if ($action === 'restore') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        if ($userId > 0) {
            $targetStmt = db()->prepare('SELECT name FROM users WHERE id = ?');
            $targetStmt->execute([$userId]);
            $targetName = (string) ($targetStmt->fetchColumn() ?: 'an account');
            db()->prepare('UPDATE users SET is_archived = 0 WHERE id = ?')->execute([$userId]);
            create_notification((int) $actor['id'], 'account_restored', 'Account restored', 'You restored ' . $targetName . '’s account.');
            flash('success', 'Account restored.');
        }
        redirect('manage-users.php?view=archived');
    }

    $userId   = (int) ($_POST['user_id'] ?? 0);
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $role     = trim($_POST['role'] ?? 'staff');
    $password = $_POST['password'] ?? '';

    if ($name === '' || $email === '' || $phone === '') {
        flash('error', 'Please complete the staff account form.');
    } elseif (!is_valid_mobile_phone($phone)) {
        flash('error', 'Phone number must start with 09 and contain exactly 11 digits.');
    } elseif (!in_array($role, ['client', 'staff', 'admin', 'owner', 'veterinarian'], true)) {
        flash('error', 'Invalid role selected.');
    } elseif ($userId === 0 && $password === '') {
        flash('error', 'Temporary password is required for new accounts.');
    } elseif (($existingUser = find_user_by_email($email)) && (int) $existingUser['id'] !== $userId) {
        flash('error', 'Email already in use.');
    } elseif ($userId > 0) {
        try {
            if ($password !== '') {
                $stmt = db()->prepare('UPDATE users SET name = ?, email = ?, phone = ?, role = ?, password_hash = ? WHERE id = ?');
                $stmt->execute([$name, $email, $phone, $role, password_hash($password, PASSWORD_DEFAULT), $userId]);
            } else {
                $stmt = db()->prepare('UPDATE users SET name = ?, email = ?, phone = ?, role = ? WHERE id = ?');
                $stmt->execute([$name, $email, $phone, $role, $userId]);
            }
        } catch (PDOException $error) {
            error_log('Account update failed: ' . $error->getMessage());
            flash('error', 'Account could not be updated. Please check the account details and try again.');
            redirect('manage-users.php');
        }
        notify_account_change((int) $actor['id'], 'account_updated', 'Account updated', 'You updated ' . $name . '’s account.');
        flash('success', 'Account updated.');
        redirect('manage-users.php');
    } else {
        $stmt = db()->prepare('INSERT INTO users (name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT), $role]);
        create_notification((int) $actor['id'], 'account_created', 'Account created', 'You created an account for ' . $name . '.');
        flash('success', 'Account created.');
        redirect('manage-users.php');
    }
}

$viewArchived = ($_GET['view'] ?? '') === 'archived';
$user  = current_user();
$users = $viewArchived
    ? db()->query('SELECT u.id, u.name, u.email, u.phone, u.role, ' . customer_number_sql('u') . ' AS customer_number FROM users u WHERE u.is_archived = 1 ORDER BY u.name ASC')->fetchAll()
    : db()->query('SELECT u.id, u.name, u.email, u.phone, u.role, ' . customer_number_sql('u') . ' AS customer_number FROM users u WHERE u.is_archived = 0 ORDER BY u.created_at DESC')->fetchAll();

$pageTitle  = 'Manage Accounts';
$activePage = 'manage-users';
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div>
        <section class="panel">
            <div class="panel-header">
                <div>
                    <p class="eyebrow">Accounts</p>
                    <h1><?= $viewArchived ? 'Archived Accounts' : 'Manage Accounts' ?></h1>
                </div>
                <div class="quick-actions">
                    <span class="pill-muted"><?= count($users) ?> account(s)</span>
                    <?php if ($viewArchived): ?>
                        <a class="button button-small button-secondary" href="manage-users.php">← Back to Accounts</a>
                    <?php else: ?>
                        <a class="button button-small button-secondary" href="manage-users.php?view=archived">Archived</a>
                        <button class="button button-small" onclick="openModal()">+ Create Account</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="inv-search-bar">
                <input type="search" id="accountSearch" placeholder="Search accounts…" oninput="searchAccounts(this.value)" autocomplete="off">
            </div>
            <?php if (!$users): ?>
                <p class="empty-state"><?= $viewArchived ? 'No archived accounts.' : 'No accounts yet.' ?></p>
            <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Customer ID</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Phone</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $account): ?>
                            <tr>
                                <td><?= sanitize($account['name']) ?></td>
                                <td><?= $account['role'] === 'client' ? customer_identifier((int) $account['customer_number']) : '—' ?></td>
                                <td><?= sanitize($account['email']) ?></td>
                                <td><?= ucfirst(sanitize($account['role'])) ?></td>
                                <td><?= sanitize(trim((string) ($account['phone'] ?? '')) !== '' ? $account['phone'] : '-') ?></td>
                                <td class="table-actions-cell">
                                    <?php if ($viewArchived): ?>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="action" value="restore">
                                            <input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>">
                                            <button class="table-action">Restore</button>
                                        </form>
                                    <?php else: ?>
                                        <button class="table-action" onclick="openModal(<?= (int) $account['id'] ?>,<?= htmlspecialchars(json_encode($account['name']), ENT_QUOTES) ?>,<?= htmlspecialchars(json_encode($account['email']), ENT_QUOTES) ?>,<?= htmlspecialchars(json_encode($account['phone']), ENT_QUOTES) ?>,<?= htmlspecialchars(json_encode($account['role']), ENT_QUOTES) ?>)">Edit</button>
                                    <?php endif; ?>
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

<!-- Modal -->
<div class="modal-overlay" id="modalOverlay" onclick="closeModal(event)">
    <div class="modal-card">
        <div class="modal-header">
            <h2 id="modalTitle">Create Account</h2>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        <form class="stack-form" method="post" id="modalForm">
            <input type="hidden" name="action" id="modalAction" value="save">
            <input type="hidden" name="user_id" id="modalUserId" value="0">
            <label>Full name <input type="text" name="name" id="modalName" placeholder="Full name" required></label>
            <label>Email <input type="email" name="email" id="modalEmail" placeholder="Email" required></label>
            <label>Phone <input type="tel" name="phone" id="modalPhone" inputmode="numeric" pattern="09[0-9]{9}" minlength="11" maxlength="11" title="Enter 11 digits starting with 09" oninput="constrainPhoneNumber(this)" placeholder="09XXXXXXXXX" required></label>
            <label>Role
                <select name="role" id="modalRole">
                    <option value="client">Client</option>
                    <option value="staff">Staff</option>
                    <option value="admin">Admin</option>
                    <option value="owner">Owner</option>
                    <option value="veterinarian">Veterinarian</option>
                </select>
            </label>
            <label id="modalPasswordLabel">Password
                <input type="password" name="password" id="modalPassword" placeholder="Temporary password">
            </label>
            <div class="quick-actions">
                <button class="button" type="submit" id="modalSubmit">Create Account</button>
                <button class="button button-secondary" type="button" onclick="closeModal()">Cancel</button>
                <button class="button table-action-muted" type="button" id="modalArchiveBtn" style="display:none;" onclick="archiveAccount()">Archive</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(id, name, email, phone, role) {
    const isEdit = id !== undefined;
    document.getElementById('modalTitle').textContent  = isEdit ? 'Edit Account' : 'Create Account';
    document.getElementById('modalSubmit').textContent = isEdit ? 'Update Account' : 'Create Account';
    document.getElementById('modalAction').value       = 'save';
    document.getElementById('modalUserId').value       = isEdit ? id : 0;
    document.getElementById('modalName').value         = isEdit ? name : '';
    document.getElementById('modalEmail').value        = isEdit ? email : '';
    document.getElementById('modalPhone').value        = isEdit ? phone : '';
    document.getElementById('modalRole').value         = isEdit ? role : 'staff';
    document.getElementById('modalPassword').value     = '';
    document.getElementById('modalPassword').required  = !isEdit;
    document.getElementById('modalPasswordLabel').querySelector('input').placeholder = isEdit ? 'New password (optional)' : 'Temporary password';
    document.getElementById('modalArchiveBtn').style.display = isEdit ? 'inline-flex' : 'none';
    document.getElementById('modalOverlay').classList.add('modal-open');
}

function archiveAccount() {
    document.getElementById('modalAction').value = 'archive';
    openActionConfirm('Archive this account?', () => document.getElementById('modalForm').submit(), 'Archive');
}

function closeModal(e) {
    if (!e || e.target === document.getElementById('modalOverlay')) {
        document.getElementById('modalOverlay').classList.remove('modal-open');
    }
}

document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });

function searchAccounts(q) {
    const query = q.trim().toLowerCase();
    document.querySelectorAll('tbody tr').forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(query) ? '' : 'none';
    });
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
