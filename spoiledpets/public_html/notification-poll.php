<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_login();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$user = current_user();
$userId = (int) $user['id'];
$afterId = max(0, (int) ($_GET['after'] ?? 0));

ensure_notifications_table();
$stmt = db()->prepare(
    'SELECT id, title, message, type, created_at
     FROM notifications
     WHERE user_id = ? AND id > ?
     ORDER BY id ASC
     LIMIT 10'
);
$stmt->execute([$userId, $afterId]);
$notifications = $stmt->fetchAll();

$count = unread_notification_count($userId);
if (in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)) {
    $inventoryAlerts = inventory_notifications();
    $inventoryHash = md5(serialize($inventoryAlerts));
    if (!isset($_SESSION['inv_alerts_seen_hash']) || $_SESSION['inv_alerts_seen_hash'] !== $inventoryHash) {
        $count += count($inventoryAlerts);
    }
}

echo json_encode([
    'notifications' => $notifications,
    'count' => $count,
    'latestId' => $notifications ? (int) end($notifications)['id'] : latest_notification_id($userId),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
