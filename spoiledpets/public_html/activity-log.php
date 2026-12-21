<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_login();

$user = current_user();
require_role(['client', 'admin', 'staff', 'owner', 'veterinarian']);

$pageTitle = 'Activity Log';
$activePage = 'activity-log';
$activities = user_notifications((int) $user['id']);
$showAll = ($_GET['view'] ?? '') === 'all';
$visibleActivities = $showAll ? $activities : array_slice($activities, 0, 6);

$activityTargets = [
    'appointment_booked' => ['appointments.php', 'View appointments'],
    'appointment_cancelled' => ['appointments.php?view=history', 'View booking history'],
    'appointment_status_changed' => ['appointments.php', 'View appointments'],
    'status_updated' => ['appointments.php', 'View appointments'],
    'walkin_created' => ['appointments.php?view=history', 'View booking history'],
    'appointment_archived' => ['appointments.php?view=history', 'View booking history'],
    'inventory_batch_added' => ['inventory.php', 'View inventory'],
    'inventory_batch_removed' => ['inventory.php', 'View inventory'],
    'inventory_archived' => ['inventory.php', 'View inventory'],
    'inventory_restored' => ['inventory.php', 'View inventory'],
    'inventory_updated' => ['inventory.php', 'View inventory'],
    'inventory_added' => ['inventory.php', 'View inventory'],
    'account_archived' => ['manage-users.php', 'View accounts'],
    'account_restored' => ['manage-users.php', 'View accounts'],
    'account_updated' => ['manage-users.php', 'View accounts'],
    'account_created' => ['manage-users.php', 'View accounts'],
    'client_archived' => ['records.php', 'View client records'],
    'client_restored' => ['records.php', 'View client records'],
    'pet_updated' => ['dashboard.php', 'View dashboard'],
    'pet_removed' => ['dashboard.php', 'View dashboard'],
    'profile_updated' => ['profile.php', 'View profile'],
    'service_supply_linked' => ['service-supplies.php', 'View service supplies'],
    'service_supply_archived' => ['service-supplies.php', 'View service supplies'],
    'service_supply_restored' => ['service-supplies.php', 'View service supplies'],
];

require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div>
        <section class="panel">
            <div class="panel-header">
                <h1>Activity Log</h1>
                <span class="pill-muted" id="activityLogCount" data-total="<?= count($activities) ?>"><?= count($activities) ?> recent item(s)</span>
            </div>
            <p class="muted">Recent updates and events related to your account.</p>
            
                <div class="notification-list" id="activityLogList" data-show-all="<?= $showAll ? 'true' : 'false' ?>">
                    <?php foreach ($visibleActivities as $activity): ?>
                    <?php $activityTarget = $activityTargets[$activity['type']] ?? null; ?>
                        <?php if ($activityTarget): ?>
                        <a class="notification-card notification-info notification-link" href="<?= sanitize($activityTarget[0]) ?>" data-live-notification-id="<?= (int) $activity['id'] ?>">
                            <strong><?= sanitize($activity['title']) ?></strong>
                            <p><?= sanitize($activity['message']) ?></p>
                            <span class="notification-time"><?= sanitize($activity['created_at']) ?></span>
                            <span class="notification-go"><?= sanitize($activityTarget[1]) ?> →</span>
                        </a>
                        <?php else: ?>
                        <article class="notification-card notification-info" data-live-notification-id="<?= (int) $activity['id'] ?>">
                            <strong><?= sanitize($activity['title']) ?></strong>
                            <p><?= sanitize($activity['message']) ?></p>
                            <span class="notification-time"><?= sanitize($activity['created_at']) ?></span>
                        </article>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <p class="empty-state" id="activityLogEmpty"<?= $activities ? ' hidden' : '' ?>>No activity to show yet.</p>
            <div id="activityLogMore" style="text-align:center;margin-top:16px;">
                <?php if (count($activities) > 6): ?>
                    <?php if ($showAll): ?>
                        <a id="activityLogMoreLink" class="button button-secondary button-small" href="activity-log.php">Show less</a>
                    <?php else: ?>
                        <a id="activityLogMoreLink" class="button button-secondary button-small" href="activity-log.php?view=all">Show all <?= count($activities) ?> activities</a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
