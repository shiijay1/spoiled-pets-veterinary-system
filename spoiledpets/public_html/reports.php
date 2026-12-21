<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_role(['owner', 'veterinarian']);

$user = current_user();
$today = date('Y-m-d');
$defaultStartDate = date('Y-m-d', strtotime('-29 days', strtotime($today)));

// Helper to normalize various date formats (Y-m-d or m/d/Y) into Y-m-d
$parseDate = static function (?string $value): ?string {
    if (!$value) {
        return null;
    }
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    if ($date !== false && $date->format('Y-m-d') === $value) {
        return $value;
    }
    $date = DateTime::createFromFormat('!m/d/Y', $value);
    if ($date !== false) {
        return $date->format('Y-m-d');
    }
    $date = DateTime::createFromFormat('!n/j/Y', $value);
    if ($date !== false) {
        return $date->format('Y-m-d');
    }
    return null;
};

$startDate = $parseDate($_GET['start_date'] ?? null) ?? $defaultStartDate;
$endDate = $parseDate($_GET['end_date'] ?? null) ?? $today;

if ($startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}

$tomorrow = date('Y-m-d', strtotime('+1 day'));
$clients = count(all_clients());
$pets = (int) db()->query('SELECT COUNT(*) FROM pets')->fetchColumn();

$todayStmt = db()->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status <> 'Cancelled'");
$todayStmt->execute([$today]);
$todayAppointments = (int) $todayStmt->fetchColumn();

$tomorrowStmt = db()->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status NOT IN ('Cancelled', 'Rejected')");
$tomorrowStmt->execute([$tomorrow]);
$tomorrowAppointments = (int) $tomorrowStmt->fetchColumn();

$appointmentsByStatusStmt = db()->prepare('SELECT status, COUNT(*) AS total FROM appointments WHERE appointment_date BETWEEN ? AND ? GROUP BY status ORDER BY total DESC, status ASC');
$appointmentsByStatusStmt->execute([$startDate, $endDate]);
$appointmentsByStatus = $appointmentsByStatusStmt->fetchAll(PDO::FETCH_ASSOC);
$maxStatusTotal = max(1, ...array_map(static fn(array $status): int => (int) $status['total'], $appointmentsByStatus ?: [['total' => 1]]));

$dailyStmt = db()->prepare('SELECT appointment_date, COUNT(*) AS total FROM appointments WHERE appointment_date BETWEEN ? AND ? GROUP BY appointment_date ORDER BY appointment_date');
$dailyStmt->execute([$startDate, $endDate]);
$dailyRows = $dailyStmt->fetchAll(PDO::FETCH_ASSOC);
$dailyCounts = [];
foreach ($dailyRows as $row) {
    $dailyCounts[$row['appointment_date']] = (int) $row['total'];
}

$dailyVisits = [];
try {
    $startDt = new DateTimeImmutable($startDate);
    $endDt = (new DateTimeImmutable($endDate))->modify('+1 day');
    $period = new DatePeriod($startDt, new DateInterval('P1D'), $endDt);
    foreach ($period as $dateValue) {
        $date = $dateValue->format('Y-m-d');
        $dailyVisits[] = ['date' => $date, 'label' => $dateValue->format('M j'), 'total' => $dailyCounts[$date] ?? 0];
    }
} catch (Exception $e) {
    $dailyVisits[] = ['date' => $startDate, 'label' => date('M j', strtotime($startDate)), 'total' => $dailyCounts[$startDate] ?? 0];
}
$maxDaily = max(1, ...array_column($dailyVisits, 'total'));
$periodAppointmentCount = array_sum(array_map(static fn(array $day): int => (int) $day['total'], $dailyVisits));
$averageDailyAppointments = count($dailyVisits) > 0 ? round($periodAppointmentCount / count($dailyVisits), 1) : 0;
$busiestDay = null;
foreach ($dailyVisits as $day) {
    if ($busiestDay === null || (int) $day['total'] > (int) $busiestDay['total']) {
        $busiestDay = $day;
    }
}

$items = inventory_items();
$lowStockItems = array_values(array_filter($items, static fn(array $item): bool => (int) $item['quantity'] <= 5));
$outOfStock = count(array_filter($items, static fn(array $item): bool => (int) $item['quantity'] <= 0));
$stockChartItems = $items;
usort($stockChartItems, static fn(array $a, array $b): int => (int) $a['quantity'] <=> (int) $b['quantity']);
$stockChartItems = array_slice($stockChartItems, 0, 6);
$stockChartMax = 5;
foreach ($stockChartItems as $item) {
    $stockChartMax = max($stockChartMax, (int) $item['quantity']);
}
$expiringBatches = all_expiring_batches(30);
$expiredBatches = array_values(array_filter($expiringBatches, static fn(array $batch): bool => $batch['expiry_date'] < $today));
$upcomingBatches = array_values(array_filter($expiringBatches, static fn(array $batch): bool => $batch['expiry_date'] >= $today));

$topServicesStmt = db()->prepare('SELECT service_name, COUNT(*) AS total FROM appointments WHERE appointment_date BETWEEN ? AND ? GROUP BY service_name ORDER BY total DESC, service_name ASC LIMIT 5');
$topServicesStmt->execute([$startDate, $endDate]);
$topServices = $topServicesStmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Reports';
$activePage = 'reports';
require_once __DIR__ . '/includes/header.php';
?>

<style>
/* Header Action Buttons */
.reports-header-actions {
    display: flex;
    align-items: center;
    gap: 10px;
}

.btn-print-pdf {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: #ea920c;
    color: #ffffff;
    font-weight: 700;
    font-size: 0.85rem;
    padding: 8px 18px;
    border-radius: 9999px;
    border: none;
    cursor: pointer;
    text-decoration: none;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    transition: background-color 0.15s ease, transform 0.1s ease;
}

.btn-print-pdf:hover {
    background-color: #d48004;
}

.btn-print-pdf:active {
    transform: scale(0.98);
}

.reports-print-period {
    display: none;
}

.reports-print-document { display:none; }

@media print {
    @page { margin:0; size:landscape; }
    *,*::before,*::after { box-sizing:border-box !important; -webkit-print-color-adjust:exact !important; print-color-adjust:exact !important; }
    html,body { width:100% !important; min-width:0 !important; margin:0 !important; padding:0 !important; background:#fff !important; overflow:visible !important; }
    body { padding:6mm !important; }
    .topbar,.sidebar,.sidebar-card,.mobile-app-nav,.reports-grid,.reports-header-actions,.reports-date-control { display:none !important; }
    .site-shell,.page-content,.dashboard-grid,.dashboard-main,.reports-main { display:block !important; width:100% !important; max-width:none !important; min-width:0 !important; margin:0 !important; padding:0 !important; overflow:visible !important; }
    .reports-print-document { display:flex !important; flex-direction:column; min-height:195mm; color:#222; font:11px Arial,sans-serif; }
    .reports-print-header { display:flex; justify-content:space-between; align-items:flex-start; gap:20px; padding-bottom:8px; border-bottom:2px solid #454545; }
    .reports-print-header h1 { margin:0 0 4px; font:700 21px Arial,sans-serif; color:#343434; text-transform:uppercase; }
    .reports-print-header p { margin:3px 0; color:#555; font-size:10px; }
    .reports-print-generated { text-align:right; white-space:nowrap; }
    .reports-print-summary { display:grid; grid-template-columns:repeat(8,minmax(0,1fr)); gap:6px; margin:10px 0; break-inside:avoid; }
    .reports-print-summary div { border:1px solid #c7cbd0; background:#f3f5f7; padding:7px 8px; min-height:46px; }
    .reports-print-summary span { display:block; color:#555; font-size:9px; text-transform:uppercase; }
    .reports-print-summary strong { display:block; margin-top:4px; font-size:16px; }
    .reports-print-overview { display:grid; flex:1; min-height:140mm; grid-template-columns:1.1fr 1fr 1fr; gap:10px; align-items:stretch; }
    .reports-print-section { display:flex; flex-direction:column; min-height:140mm; margin:0; break-inside:avoid; }
    .reports-print-section h2 { margin:0; padding:9px 10px; color:#333; background:#e8ebef; border:1px solid #c7cbd0; border-bottom:0; font-size:12px; text-transform:uppercase; }
    .reports-print-table { flex:1; height:100%; width:100% !important; min-width:0 !important; border-collapse:collapse; table-layout:fixed; font-size:11px; }
    .reports-print-table th,.reports-print-table td { padding:8px 9px; text-align:left; vertical-align:middle; border:1px solid #c7cbd0; overflow-wrap:anywhere; }
    .reports-print-table th { background:#f0f2f5; color:#333; font-weight:700; }
    .reports-print-table tr { break-inside:avoid; }
    .reports-print-table thead { display:table-header-group; }
    .reports-print-tables-grid { display:grid; grid-template-columns:1fr 1fr; gap:8px; }
}
</style>

<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div class="dashboard-main reports-main">
        <div class="reports-grid">
            <section class="panel reports-panel">
                <div class="panel-header reports-client-header">
                    <div>
                        <p class="eyebrow">Client care</p>
                        <h2>Clients &amp; appointments</h2>
                        <p class="reports-print-period">Period: <?= sanitize(date('M j, Y', strtotime($startDate))) ?> – <?= sanitize(date('M j, Y', strtotime($endDate))) ?></p>
                    </div>

                    <!-- Report actions and date filter -->
                    <div class="reports-header-actions">
                        <button type="button" class="btn-print-pdf" onclick="window.print()">Print / Save PDF</button>
                        <details class="reports-date-control">
                            <summary>Date</summary>
                            <form class="reports-date-filter" method="get" action="reports.php">
                                <label>From <input type="date" name="start_date" value="<?= sanitize($startDate) ?>" required></label>
                                <label>To <input type="date" name="end_date" value="<?= sanitize($endDate) ?>" required></label>
                                <button class="button button-small" type="submit">Apply dates</button>
                                <a class="reports-date-reset" href="reports.php">Reset dates</a>
                            </form>
                        </details>
                    </div>
                </div>

                <div class="reports-metrics">
                    <article class="report-metric"><span>Active clients</span><strong><?= $clients ?></strong></article>
                    <article class="report-metric"><span>Registered pets</span><strong><?= $pets ?></strong></article>
                    <article class="report-metric report-metric-soft"><span>Today’s appointments</span><strong><?= $todayAppointments ?></strong></article>
                    <article class="report-metric report-metric-soft"><span>Upcoming appointments</span><strong><?= $tomorrowAppointments ?></strong></article>
                </div>

                <h3 class="reports-subheading">Daily visits</h3>
                <div class="reports-bars-scroll">
                    <div class="report-bars reports-bars-filtered" style="min-width:<?= max(280, count($dailyVisits) * 46) ?>px" role="img" aria-label="Daily appointment counts from <?= sanitize($startDate) ?> through <?= sanitize($endDate) ?>">
                    <?php foreach ($dailyVisits as $day): ?>
                        <div class="report-bar-column" title="<?= sanitize(date('M j, Y', strtotime($day['date']))) ?>: <?= $day['total'] ?> appointments">
                            <span><?= $day['total'] ?></span>
                            <div class="report-bar-track"><i style="height:<?= $day['total'] > 0 ? max(8, (int) round($day['total'] / $maxDaily * 100)) : 3 ?>%"></i></div>
                            <small><?= sanitize($day['label']) ?></small>
                        </div>
                    <?php endforeach; ?>
                    </div>
                </div>

                <div class="reports-status-panel">
                    <div class="panel-header"><div><h2>Appointment status</h2></div></div>
                    <?php if (!$appointmentsByStatus): ?>
                        <p class="reports-empty">No appointment activity to summarize.</p>
                    <?php else: ?>
                        <div class="reports-status-list">
                            <?php foreach ($appointmentsByStatus as $status): ?>
                                <div><span><?= sanitize($status['status']) ?></span><strong><?= (int) $status['total'] ?></strong></div>
                            <?php endforeach; ?>
                        </div>
                        <div class="reports-status-chart" role="img" aria-label="Appointment counts by status for the selected dates">
                            <?php foreach ($appointmentsByStatus as $status): ?>
                                <?php $statusTotal = (int) $status['total']; ?>
                                <div class="reports-status-row">
                                    <span><?= sanitize($status['status']) ?></span>
                                    <div class="reports-status-track"><i style="width:<?= max(3, (int) round($statusTotal / $maxStatusTotal * 100)) ?>%"></i></div>
                                    <strong><?= $statusTotal ?></strong>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="panel reports-panel">
                <div class="panel-header">
                    <div>
                        <p class="eyebrow">Stock snapshot</p>
                        <h2>Inventory &amp; usage</h2>
                    </div>
                </div>

                <div class="reports-metrics reports-metrics-three">
                    <article class="report-metric"><span>Tracked items</span><strong><?= count($items) ?></strong></article>
                    <article class="report-metric report-metric-warn"><span>Low stock</span><strong><?= count($lowStockItems) ?></strong></article>
                    <article class="report-metric report-metric-alert"><span>Out of stock</span><strong><?= $outOfStock ?></strong></article>
                </div>

                <h3 class="reports-subheading">Current stock levels</h3>
                <p class="reports-chart-note">Six lowest items. The marker shows the 5-unit low-stock threshold.</p>
                <?php if (!$stockChartItems): ?>
                    <p class="reports-empty">No inventory items to chart.</p>
                <?php else: ?>
                    <div class="reports-stock-chart" role="img" aria-label="Current stock levels for the six lowest inventory items. The marker indicates the five-unit low-stock threshold.">
                        <?php foreach ($stockChartItems as $item): ?>
                            <?php $stockQuantity = (int) $item['quantity']; ?>
                            <div class="reports-stock-row">
                                <span class="reports-stock-name" title="<?= sanitize($item['item_name']) ?>"><?= sanitize($item['item_name']) ?></span>
                                <div class="reports-stock-track">
                                    <i class="<?= $stockQuantity <= 5 ? 'is-low' : '' ?>" style="width:<?= min(100, max(1, $stockQuantity / $stockChartMax * 100)) ?>%"></i>
                                    <b style="left:<?= min(100, 5 / $stockChartMax * 100) ?>%"></b>
                                </div>
                                <strong><?= $stockQuantity ?></strong>
                            </div>
                        <?php endforeach; ?>
                        <div class="reports-stock-legend"><i></i><span>5-unit threshold</span></div>
                    </div>
                <?php endif; ?>

                <h3 class="reports-subheading">Restock attention</h3>
                <?php if (!$lowStockItems): ?>
                    <p class="reports-empty">No low stock items right now.</p>
                <?php else: ?>
                    <div class="table-wrap reports-table-wrap"><table class="reports-table">
                        <thead><tr><th>Item</th><th>Category</th><th>On hand</th></tr></thead>
                        <tbody><?php foreach (array_slice($lowStockItems, 0, 6) as $item): ?>
                            <tr><td><?= sanitize($item['item_name']) ?></td><td><?= sanitize($item['category']) ?></td><td><?= (int) $item['quantity'] ?> <?= sanitize($item['unit']) ?></td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                <?php endif; ?>

                <div class="reports-expiry-row">
                    <div><span>Expired batches</span><strong><?= count($expiredBatches) ?></strong></div>
                    <div><span>Expiring in 30 days</span><strong><?= count($upcomingBatches) ?></strong></div>
                </div>
                <?php if ($upcomingBatches): ?>
                    <h3 class="reports-subheading">Next expirations</h3>
                    <ul class="reports-expiry-list">
                        <?php foreach (array_slice($upcomingBatches, 0, 4) as $batch): ?>
                            <li><span><?= sanitize($batch['item_name']) ?> · <?= (int) $batch['batch_qty'] ?> <?= sanitize($batch['unit']) ?></span><time><?= sanitize(date('M j', strtotime($batch['expiry_date']))) ?></time></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <h3 class="reports-subheading">Most requested services</h3>
                <?php if (!$topServices): ?>
                    <p class="reports-empty">No service activity in the selected dates.</p>
                <?php else: ?>
                    <ul class="reports-service-list">
                        <?php foreach ($topServices as $service): ?>
                            <li><span><?= sanitize($service['service_name']) ?></span><strong><?= (int) $service['total'] ?></strong></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

            </section>
        </div>
        <article class="reports-print-document">
            <header class="reports-print-header">
                <div>
                    <h1>Clinic Operations Report</h1>
            <p>Key clinic activity and stock summary</p>
                    <p><strong>Reporting period:</strong> <?= sanitize(date('M j, Y', strtotime($startDate))) ?> – <?= sanitize(date('M j, Y', strtotime($endDate))) ?></p>
                </div>
                <div class="reports-print-generated">
                    <strong><?= sanitize(APP_NAME) ?></strong><br>
                    Generated <?= sanitize(date('M j, Y g:i A')) ?>
                </div>
            </header>

            <section class="reports-print-summary" aria-label="Report summary">
                <div><span>Active clients</span><strong><?= $clients ?></strong></div>
                <div><span>Registered pets</span><strong><?= $pets ?></strong></div>
                <div><span>Appointments in period</span><strong><?= $periodAppointmentCount ?></strong></div>
                <div><span>Today's appointments</span><strong><?= $todayAppointments ?></strong></div>
                <div><span>Tomorrow</span><strong><?= $tomorrowAppointments ?></strong></div>
                <div><span>Inventory items</span><strong><?= count($items) ?></strong></div>
                <div><span>Low stock</span><strong><?= count($lowStockItems) ?></strong></div>
                <div><span>Out of stock</span><strong><?= $outOfStock ?></strong></div>
            </section>

            <div class="reports-print-overview">
                <section class="reports-print-section">
                    <h2>Appointment summary</h2>
                    <table class="reports-print-table"><tbody>
                        <tr><th>Daily average</th><td><?= $averageDailyAppointments ?></td></tr>
                        <tr><th>Busiest day</th><td><?= $busiestDay ? sanitize(date('M j, Y', strtotime($busiestDay['date'])) . ' (' . (int) $busiestDay['total'] . ')') : '—' ?></td></tr>
                        <?php if ($appointmentsByStatus): foreach ($appointmentsByStatus as $status): ?><tr><th><?= sanitize($status['status']) ?></th><td><?= (int) $status['total'] ?></td></tr><?php endforeach; else: ?><tr><th>Appointment status</th><td>No appointments</td></tr><?php endif; ?>
                    </tbody></table>
                </section>
                <section class="reports-print-section">
                    <h2>Top services</h2>
                    <table class="reports-print-table"><thead><tr><th>Service</th><th>Bookings</th></tr></thead><tbody>
                        <?php if ($topServices): foreach ($topServices as $service): ?><tr><td><?= sanitize($service['service_name']) ?></td><td><?= (int) $service['total'] ?></td></tr><?php endforeach; else: ?><tr><td colspan="2">No service activity</td></tr><?php endif; ?>
                    </tbody></table>
                </section>
                <section class="reports-print-section">
                    <h2>Stock &amp; expiry</h2>
                    <table class="reports-print-table"><tbody>
                        <tr><th>Expired batches</th><td><?= count($expiredBatches) ?></td></tr>
                        <tr><th>Expiring in 30 days</th><td><?= count($upcomingBatches) ?></td></tr>
                        <?php foreach (array_slice($lowStockItems, 0, 4) as $item): ?><tr><th><?= sanitize($item['item_name']) ?></th><td><?= (int) $item['quantity'] ?> <?= sanitize($item['unit']) ?></td></tr><?php endforeach; ?>
                    </tbody></table>
                </section>
            </div>
        </article>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
