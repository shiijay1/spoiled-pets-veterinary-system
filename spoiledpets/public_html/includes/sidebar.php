<?php
/** @var array $user */
/** @var string $activePage */
?>
<aside class="sidebar-card">
    <p class="eyebrow">Signed in as</p>
    <h2><?= sanitize($user['name']) ?></h2>
    <p><?= ucfirst(sanitize($user['role'])) ?> account</p>
    <nav class="side-nav">
        <a class="<?= $activePage === 'dashboard' ? 'active' : '' ?>" href="dashboard.php">Dashboard</a>
        <?php if ($user['role'] === 'client'): ?>
            <a class="<?= $activePage === 'services' ? 'active' : '' ?>" href="services.php">Services</a>
        <?php endif; ?>
        <a class="<?= $activePage === 'appointments' ? 'active' : '' ?>" href="appointments.php">Appointments</a>
        <a class="<?= $activePage === 'booked' ? 'active' : '' ?>" href="appointments.php?view=history">Booked</a>
        <?php if (in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)): ?>
            <a class="<?= $activePage === 'inventory' ? 'active' : '' ?>" href="inventory.php">Inventory</a>
            <a class="<?= $activePage === 'service-supplies' ? 'active' : '' ?>" href="service-supplies.php">Service Supplies</a>
        <?php endif; ?>
        <?php if (in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)): ?>
            <a class="<?= $activePage === 'records' ? 'active' : '' ?>" href="records.php">Client Records</a>
        <?php endif; ?>
        <a class="<?= $activePage === 'medical-records' ? 'active' : '' ?>" href="medical-records.php">Medical Records</a>
        <?php if (in_array($user['role'], ['owner', 'veterinarian'], true)): ?>
            <a class="<?= $activePage === 'reports' ? 'active' : '' ?>" href="reports.php">Reports</a>
            <a class="<?= $activePage === 'manage-users' ? 'active' : '' ?>" href="manage-users.php">Manage Accounts</a>
        <?php endif; ?>
        <?php if (in_array($user['role'], ['client', 'admin', 'staff', 'owner', 'veterinarian'], true)): ?>
            <a class="<?= $activePage === 'activity-log' ? 'active' : '' ?>" href="activity-log.php">Activity Log</a>
        <?php endif; ?>
    </nav>
</aside>

<nav class="mobile-app-nav" aria-label="Main navigation">
    <a class="<?= $activePage === 'dashboard' ? 'active' : '' ?>" href="dashboard.php" <?= $activePage === 'dashboard' ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-6v-7h-4v7H4a1 1 0 0 1-1-1z"/></svg>
        <span>Home</span>
    </a>
    <a class="<?= $activePage === 'appointments' ? 'active' : '' ?>" href="<?= $user['role'] === 'client' ? 'appointments.php?book=1' : 'appointments.php' ?>" <?= $activePage === 'appointments' ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>
        <span><?= $user['role'] === 'client' ? 'Book' : 'Schedule' ?></span>
    </a>
    <a class="<?= $activePage === 'booked' ? 'active' : '' ?>" href="appointments.php?view=history" <?= $activePage === 'booked' ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16M4 10h16M4 15h10"/><path d="m16 18 2 2 4-4"/></svg>
        <span>Bookings</span>
    </a>
    <?php if (in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)): ?>
        <a class="<?= $activePage === 'inventory' ? 'active' : '' ?>" href="inventory.php" <?= $activePage === 'inventory' ? 'aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5zM3 8v9l9 5 9-5V8M12 13v9"/></svg>
            <span>Stock</span>
        </a>
    <?php else: ?>
        <a class="<?= $activePage === 'services' ? 'active' : '' ?>" href="services.php" <?= $activePage === 'services' ? 'aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18M3 12h18"/><circle cx="12" cy="12" r="9"/></svg>
            <span>Services</span>
        </a>
    <?php endif; ?>
    <a class="<?= $activePage === 'medical-records' ? 'active' : '' ?>" href="medical-records.php" <?= $activePage === 'medical-records' ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3h8l4 4v14H4V3h4z"/><path d="M9 12h6M12 9v6M16 3v5h5"/></svg>
        <span>Medical</span>
    </a>
    <?php if (in_array($user['role'], ['owner', 'veterinarian'], true)): ?>
        <a class="<?= $activePage === 'reports' ? 'active' : '' ?>" href="reports.php" <?= $activePage === 'reports' ? 'aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V5M4 19h17"/><path d="m7 15 4-4 3 2 5-6"/></svg>
            <span>Reports</span>
        </a>
    <?php endif; ?>
</nav>
