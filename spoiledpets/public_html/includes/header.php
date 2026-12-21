<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/data.php';

$user = current_user();
$pageTitle = $pageTitle ?? APP_NAME;
$activePage = $activePage ?? '';
$notificationCount = 0;
$latestNotificationId = 0;

if ($user) {
    $notificationCount = unread_notification_count((int) $user['id']);
    $latestNotificationId = latest_notification_id((int) $user['id']);
    if (in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)) {
        $invAlerts = inventory_notifications();
        $invHash   = md5(serialize($invAlerts));
        if (!isset($_SESSION['inv_alerts_seen_hash']) || $_SESSION['inv_alerts_seen_hash'] !== $invHash) {
            $notificationCount += count($invAlerts);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= sanitize($pageTitle) ?> | <?= sanitize(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/images/favicon.svg?v=3">
    <link rel="alternate icon" type="image/png" href="assets/images/image.png">
    <link rel="apple-touch-icon" href="assets/images/image.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body class="page-<?= sanitize($activePage) ?>">
    <div class="site-shell">
        <header class="topbar">
            <a class="brand" href="index.php" aria-label="Spoiled Pets home">
                <img src="assets/images/image.png" alt="<?= sanitize(APP_NAME) ?>" class="brand-logo">
            </a>
            <nav class="nav-links">
                <?php if ($activePage === 'home'): ?>
                    <a class="active" href="index.php">Home</a>
                    <a href="about.php">About</a>
                <?php endif; ?>
                <?php if ($user): ?>
                    <?php if ($activePage !== 'home'): ?>
                        <a class="nav-notification <?= $activePage === 'notifications' ? 'active' : '' ?>" href="notifications.php" aria-label="Notifications">
                            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                            <span class="nav-badge" id="liveNotificationBadge"<?= $notificationCount > 0 ? '' : ' hidden' ?>><?= $notificationCount > 99 ? '99+' : $notificationCount ?></span>
                        </a>
                    <?php endif; ?>
                    <div class="user-menu" id="userMenu" style="position:relative;">
                        <button class="umt-avatar" onclick="toggleUserMenu()" aria-label="Account menu" style="width:38px;height:38px;border-radius:50%;background:var(--accent);color:#fff;font-weight:800;font-size:0.9rem;font-family:inherit;display:flex;align-items:center;justify-content:center;border:none;cursor:pointer;">
                            <?= strtoupper(substr($user['name'], 0, 1)) ?>
                        </button>
                        <div class="user-dropdown" id="userDropdown" style="display:none;position:absolute;right:0;top:calc(100% + 8px);z-index:300;flex-direction:column;background:#fff;border:1px solid #ead9c2;border-radius:16px;box-shadow:0 12px 40px rgba(46,36,29,0.18);min-width:220px;overflow:hidden;">
                            <?php if (in_array($user['role'], ['client', 'staff', 'owner', 'veterinarian'], true)): ?>
                                <a class="udrop-item udrop-mobile-only" href="activity-log.php">
                                    <span class="udrop-icon" aria-hidden="true">&#128337;</span>
                                    <span>Activity Log</span>
                                </a>
                            <?php endif; ?>
                            <div class="udrop-divider udrop-mobile-only"></div>
                            <?php if ($activePage === 'home'): ?>
                                <a class="udrop-item" href="dashboard.php">Dashboard</a>
                                <?php if ($user['role'] === 'client'): ?>
                                    <a class="udrop-item" href="services.php">Services</a>
                                <?php endif; ?>
                                <a class="udrop-item" href="appointments.php">Appointments</a>
                                <a class="udrop-item" href="notifications.php">
                                    Notifications
                                    <span class="udrop-badge" id="liveDropdownNotificationBadge"<?= $notificationCount > 0 ? '' : ' hidden' ?>><?= $notificationCount > 99 ? '99+' : $notificationCount ?></span>
                                </a>
                                <div class="udrop-divider"></div>
                            <?php endif; ?>
                            <a class="udrop-item" href="profile.php">
                                <span class="udrop-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/></svg></span>
                                <span>Edit Profile</span>
                            </a>
                            <div class="udrop-divider"></div>
                            <a class="udrop-item udrop-logout" href="logout.php">
                                <span class="udrop-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg></span>
                                <span>Log out</span>
                            </a>
                        </div>
                    </div>
                    <script>
                    function toggleUserMenu() {
                        const d = document.getElementById('userDropdown');
                        d.style.display = d.style.display === 'flex' ? 'none' : 'flex';
                    }
                    document.addEventListener('click', function(e) {
                        const menu = document.getElementById('userMenu');
                        const d    = document.getElementById('userDropdown');
                        if (menu && d && !menu.contains(e.target)) d.style.display = 'none';
                    });
                    </script>
                <?php else: ?>
                    <?php if ($activePage !== 'home'): ?>
                        <a href="index.php">Home</a>
                    <?php endif; ?>
                    <a class="<?= $activePage === 'login' ? 'active' : '' ?>" href="login.php">Login</a>
                    <a class="button button-small" href="register.php">Sign Up</a>
                <?php endif; ?>
            </nav>
        </header>
        <main class="page-content">
            <div class="modal-overlay" id="actionConfirmOverlay" style="z-index:1300;" onclick="if(event.target===this)closeActionConfirm()">
                <div class="modal-card" style="max-width:420px;">
                    <div class="modal-header">
                        <div>
                            <p class="eyebrow" id="actionConfirmEyebrow" style="margin:0 0 2px;color:#b91c1c;">Confirmation</p>
                            <h2 id="actionConfirmHeading" style="margin:0;">Are you sure?</h2>
                        </div>
                        <button class="modal-close" type="button" onclick="closeActionConfirm()">&times;</button>
                    </div>
                    <div style="padding:0 24px 8px;">
                        <p id="actionConfirmMessage" style="color:var(--muted);margin:0 0 16px;font-size:0.93rem;"></p>
                    </div>
                    <div style="padding:12px 24px 24px;display:flex;gap:10px;">
                        <button class="button button-secondary" type="button" id="actionConfirmCancel" style="flex:1;" onclick="closeActionConfirm()">Cancel</button>
                        <button class="button" type="button" id="actionConfirmSubmit" style="flex:1;background:#b91c1c;border-color:#b91c1c;" onclick="submitActionConfirm()">Confirm</button>
                    </div>
                </div>
            </div>
            <script>
            let pendingActionConfirm = null;
            function openActionConfirm(message, callback, actionLabel = 'Confirm') {
                document.getElementById('actionConfirmEyebrow').textContent = 'Confirmation';
                document.getElementById('actionConfirmHeading').textContent = 'Are you sure?';
                document.getElementById('actionConfirmCancel').hidden = false;
                document.getElementById('actionConfirmMessage').textContent = message;
                document.getElementById('actionConfirmSubmit').textContent = actionLabel;
                pendingActionConfirm = callback;
                document.getElementById('actionConfirmOverlay').classList.add('modal-open');
            }
            function showAppNotice(message) {
                document.getElementById('actionConfirmEyebrow').textContent = 'Notice';
                document.getElementById('actionConfirmHeading').textContent = 'Please check';
                document.getElementById('actionConfirmCancel').hidden = true;
                document.getElementById('actionConfirmMessage').textContent = message;
                document.getElementById('actionConfirmSubmit').textContent = 'OK';
                pendingActionConfirm = null;
                document.getElementById('actionConfirmOverlay').classList.add('modal-open');
            }
            function openFormConfirm(form, message, actionLabel = 'Confirm') {
                openActionConfirm(message, () => form.submit(), actionLabel);
                return false;
            }
            function closeActionConfirm() {
                document.getElementById('actionConfirmOverlay').classList.remove('modal-open');
                pendingActionConfirm = null;
            }
            function submitActionConfirm() {
                const callback = pendingActionConfirm;
                closeActionConfirm();
                if (callback) callback();
            }
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape') closeActionConfirm();
            });
            </script>
            <?php if ($user): ?>
                <div id="liveNotificationToasts" class="live-notification-toasts" aria-live="polite" aria-atomic="false"></div>
                <script>
                    function constrainPhoneNumber(input) {
                    let digits = input.value.replace(/\D/g, '');
                    if (digits.length && digits[0] !== '0') digits = '';
                    if (digits.length > 1 && digits[1] !== '9') digits = digits.slice(0, 1);
                    input.value = digits.slice(0, 11);
                }
                (() => {
                    const serverLatestNotificationId = <?= (int) $latestNotificationId ?>;
                    const notificationStorageKey = 'liveNotificationsLastSeen_<?= (int) $user['id'] ?>';
                    let lastNotificationId = serverLatestNotificationId;
                    try {
                        const savedNotificationId = sessionStorage.getItem(notificationStorageKey);
                        if (savedNotificationId !== null && !['notifications', 'activity-log'].includes('<?= sanitize($activePage) ?>')) {
                            lastNotificationId = Math.max(0, Number(savedNotificationId) || 0);
                        } else {
                            sessionStorage.setItem(notificationStorageKey, String(serverLatestNotificationId));
                        }
                    } catch (error) {
                        // Live notification polling still works for this page session.
                    }
                    const pollUrl = 'notification-poll.php';
                    const updateBadge = (id, count) => {
                        const badge = document.getElementById(id);
                        if (!badge) return;
                        badge.textContent = count > 99 ? '99+' : String(count);
                        badge.hidden = count < 1;
                    };
                    const showToast = notification => {
                        const host = document.getElementById('liveNotificationToasts');
                        if (!host) return;
                        const toast = document.createElement('article');
                        toast.className = 'live-notification-toast';
                        const title = document.createElement('strong');
                        title.textContent = notification.title;
                        const message = document.createElement('p');
                        message.textContent = notification.message;
                        const close = document.createElement('button');
                        close.type = 'button';
                        close.className = 'live-notification-close';
                        close.setAttribute('aria-label', 'Dismiss notification');
                        close.textContent = '×';
                        close.onclick = () => toast.remove();
                        toast.append(close, title, message);
                        host.appendChild(toast);
                        window.setTimeout(() => toast.remove(), 8000);
                    };
                    const appendActivityEntry = notification => {
                        const list = document.getElementById('activityLogList');
                        if (!list || list.querySelector(`[data-live-notification-id="${Number(notification.id)}"]`)) return;
                        const entry = document.createElement('article');
                        entry.className = 'notification-card notification-info';
                        entry.dataset.liveNotificationId = String(notification.id);
                        const title = document.createElement('strong');
                        title.textContent = notification.title;
                        const message = document.createElement('p');
                        message.textContent = notification.message;
                        const time = document.createElement('span');
                        time.className = 'notification-time';
                        time.textContent = notification.created_at;
                        entry.append(title, message, time);
                        list.prepend(entry);
                        const count = document.getElementById('activityLogCount');
                        if (count) {
                            const total = Number(count.dataset.total || 0) + 1;
                            count.dataset.total = String(total);
                            count.textContent = `${total} recent item(s)`;
                            const more = document.getElementById('activityLogMore');
                            if (more && total > 6) {
                                let link = document.getElementById('activityLogMoreLink');
                                if (!link) {
                                    link = document.createElement('a');
                                    link.id = 'activityLogMoreLink';
                                    link.className = 'button button-secondary button-small';
                                    more.appendChild(link);
                                }
                                if (list.dataset.showAll === 'true') {
                                    link.href = 'activity-log.php';
                                    link.textContent = 'Show less';
                                } else {
                                    link.href = 'activity-log.php?view=all';
                                    link.textContent = `Show all ${total} activities`;
                                }
                            }
                        }
                        const empty = document.getElementById('activityLogEmpty');
                        if (empty) empty.hidden = true;
                        if (list.dataset.showAll !== 'true') {
                            while (list.children.length > 6) list.lastElementChild.remove();
                        }
                    };
                    const poll = async () => {
                        try {
                            const response = await fetch(`${pollUrl}?after=${lastNotificationId}`, {
                                headers: { 'Accept': 'application/json' },
                                cache: 'no-store',
                                credentials: 'same-origin'
                            });
                            if (!response.ok) return;
                            const data = await response.json();
                            updateBadge('liveNotificationBadge', data.count);
                            updateBadge('liveDropdownNotificationBadge', data.count);
                            for (const notification of data.notifications || []) {
                                lastNotificationId = Math.max(lastNotificationId, Number(notification.id) || 0);
                                showToast(notification);
                                appendActivityEntry(notification);
                            }
                            lastNotificationId = Math.max(lastNotificationId, Number(data.latestId) || 0);
                            try { sessionStorage.setItem(notificationStorageKey, String(lastNotificationId)); } catch (error) {}
                        } catch (error) {
                            // Retry on the next polling interval if the network is unavailable.
                        }
                    };
                    poll();
                    window.setInterval(poll, 8000);
                    window.addEventListener('focus', poll);
                })();
                </script>
            <?php endif; ?>
            <?php $flashMessages = get_flash_messages(); ?>
            <?php if ($flashMessages): ?>
                <div class="live-notification-toasts" aria-live="polite" aria-atomic="false">
                    <?php foreach ($flashMessages as $message): ?>
                        <article class="live-notification-toast">
                            <button type="button" class="live-notification-close" aria-label="Dismiss notification" onclick="this.closest('.live-notification-toast').remove()">&times;</button>
                            <?php if ($message['type'] !== 'error'): ?>
                                <strong><?= $activePage === 'profile' && $message['type'] === 'success' ? 'Profile saved' : ucfirst(sanitize($message['type'])) ?></strong>
                            <?php endif; ?>
                            <p><?= sanitize($message['message']) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
                <script>
                    document.querySelectorAll('.live-notification-toast').forEach(toast => {
                        window.setTimeout(() => toast.remove(), 8000);
                    });
                </script>
            <?php endif; ?>
