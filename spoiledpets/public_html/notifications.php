<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_login();

$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_notification'])) {
    ensure_notifications_table();
    $notificationId = (int) $_POST['delete_notification'];
    if ($notificationId > 0) {
        $deleteStmt = db()->prepare('DELETE FROM notifications WHERE id = ? AND user_id = ?');
        $deleteStmt->execute([$notificationId, (int) $user['id']]);
        flash($deleteStmt->rowCount() ? 'success' : 'error', $deleteStmt->rowCount() ? 'Notification deleted.' : 'Notification could not be deleted.');
    }
    redirect(($_POST['view'] ?? '') === 'all' ? 'notifications.php?view=all' : 'notifications.php');
}

$pageTitle = 'Notifications';
$activePage = 'notifications';

$showAll           = ($_GET['view'] ?? '') === 'all';
$dbNotifications   = user_notifications((int) $user['id']);
$inventoryAlerts   = in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)
    ? inventory_notifications()
    : [];

$limit             = 5;
$totalCount        = count($dbNotifications) + count($inventoryAlerts);
$visibleAlerts     = $showAll ? $inventoryAlerts : array_slice($inventoryAlerts, 0, $limit);
$remaining         = $limit - count($visibleAlerts);
$visibleNotes      = $showAll ? $dbNotifications : array_slice($dbNotifications, 0, max(0, $remaining));
$hasMore           = !$showAll && $totalCount > $limit;

mark_all_notifications_read((int) $user['id']);
// Record which inventory alerts the user has now seen so the badge clears
$_SESSION['inv_alerts_seen_hash'] = md5(serialize($inventoryAlerts));

require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div>
<section class="panel">
    <div class="panel-header">
        <h1>Notifications</h1>
        <span class="pill-muted"><?= count($dbNotifications) + count($inventoryAlerts) ?> alert(s)</span>
    </div>

    <?php if ($visibleAlerts): ?>
        <h2 class="section-label">Inventory Alerts</h2>
        <div class="notification-list">
            <?php foreach ($visibleAlerts as $alert): ?>
                <?php $invUrl = 'inventory.php?category=' . urlencode($alert['category'] ?? ''); ?>
                <a href="<?= $invUrl ?>" class="notification-card notification-<?= sanitize($alert['type']) ?> notification-link">
                    <strong><?= sanitize($alert['title']) ?></strong>
                    <p><?= sanitize($alert['message']) ?></p>
                    <span class="notification-go">View in Inventory →</span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($visibleNotes): ?>
        <?php if ($visibleAlerts): ?>
            <h2 class="section-label">Activity</h2>
        <?php endif; ?>
        <div class="notification-list">
            <?php foreach ($visibleNotes as $note): ?>
                <?php
                $noteType = (string) $note['type'];
                if (str_contains($noteType, 'appointment') || $noteType === 'status_updated' || str_starts_with($noteType, 'walkin_')) {
                    $noteUrl = 'appointments.php';
                } elseif (str_starts_with($noteType, 'account_')) {
                    $noteUrl = in_array($user['role'], ['owner', 'veterinarian'], true) ? 'manage-users.php' : 'profile.php';
                } elseif (str_starts_with($noteType, 'service_supply_')) {
                    $noteUrl = 'service-supplies.php';
                } elseif (str_starts_with($noteType, 'inventory_')) {
                    $noteUrl = 'inventory.php';
                } elseif (str_starts_with($noteType, 'medical_')) {
                    $noteUrl = 'medical-records.php';
                } else {
                    $noteUrl = 'dashboard.php';
                }
                ?>
                <?php if ($noteUrl): ?>
                <div class="notification-card-wrap">
                    <a href="<?= $noteUrl ?>" class="notification-card notification-info notification-link <?= (int) $note['is_read'] === 0 ? 'notification-unread' : '' ?>">
                        <strong><?= sanitize($note['title']) ?></strong>
                        <p><?= sanitize($note['message']) ?></p>
                        <span class="notification-time"><?= sanitize($note['created_at']) ?></span>
                        <span class="notification-go">Open notification →</span>
                    </a>
                    <form method="post" class="notification-delete-form">
                        <input type="hidden" name="delete_notification" value="<?= (int) $note['id'] ?>">
                        <?php if ($showAll): ?><input type="hidden" name="view" value="all"><?php endif; ?>
                        <button type="submit" class="notification-delete" aria-label="Delete notification" title="Delete notification">&times;</button>
                    </form>
                </div>
                <?php else: ?>
                <div class="notification-card-wrap">
                    <article class="notification-card notification-info <?= (int) $note['is_read'] === 0 ? 'notification-unread' : '' ?>">
                        <strong><?= sanitize($note['title']) ?></strong>
                        <p><?= sanitize($note['message']) ?></p>
                        <span class="notification-time"><?= sanitize($note['created_at']) ?></span>
                    </article>
                    <form method="post" class="notification-delete-form">
                        <input type="hidden" name="delete_notification" value="<?= (int) $note['id'] ?>">
                        <?php if ($showAll): ?><input type="hidden" name="view" value="all"><?php endif; ?>
                        <button type="submit" class="notification-delete" aria-label="Delete notification" title="Delete notification">&times;</button>
                    </form>
                </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!$visibleNotes && !$visibleAlerts): ?>
        <p class="empty-state">No notifications yet.</p>
    <?php endif; ?>

    <?php if ($hasMore): ?>
        <div style="text-align:center;margin-top:16px;">
            <a class="button button-secondary button-small" href="notifications.php?view=all">
                View all <?= $totalCount ?> notifications
            </a>
        </div>
    <?php elseif ($showAll && $totalCount > $limit): ?>
        <div style="text-align:center;margin-top:16px;">
            <a class="button button-secondary button-small" href="notifications.php">Show less</a>
        </div>
    <?php endif; ?>
</section>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
