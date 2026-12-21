<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_role(['owner', 'veterinarian']);
ensure_appointment_pets_table();
ensure_appointment_veterinarian_column();
ensure_appointment_medical_history_column();
ensure_walkin_column();
ensure_cancellation_reason_column();
ensure_rejection_reason_column();

$parseDate = static function (?string $value): ?string {
    if (!$value) return null;
    foreach (['!Y-m-d', '!m/d/Y', '!n/j/Y'] as $format) {
        $date = DateTime::createFromFormat($format, $value);
        if ($date && $date->format($format === '!Y-m-d' ? 'Y-m-d' : ($format === '!m/d/Y' ? 'm/d/Y' : 'n/j/Y')) === $value) {
            return $date->format('Y-m-d');
        }
    }
    return null;
};

$today = date('Y-m-d');
$startDate = $parseDate($_GET['start_date'] ?? null) ?? date('Y-m-d', strtotime('-29 days', strtotime($today)));
$endDate = $parseDate($_GET['end_date'] ?? null) ?? $today;
if ($startDate > $endDate) [$startDate, $endDate] = [$endDate, $startDate];

$appointmentStmt = db()->prepare(
    'SELECT a.*, u.name AS client_name, u.email AS client_email, u.phone AS client_phone,
            ' . customer_number_sql('u') . ' AS customer_number,
            p.name AS primary_pet_name, p.pet_type, p.breed, p.age, p.weight_kg,
            v.name AS veterinarian_name,
            COALESCE((SELECT GROUP_CONCAT(CONCAT(p2.name, " (PET", LPAD(p2.id, 4, "0"), ")") ORDER BY p2.name SEPARATOR ", ")
                      FROM appointment_pets ap2 JOIN pets p2 ON p2.id = ap2.pet_id
                      WHERE ap2.appointment_id = a.id), CONCAT(p.name, " (PET", LPAD(p.id, 4, "0"), ")")) AS pets
     FROM appointments a
     JOIN users u ON u.id = a.user_id
     JOIN pets p ON p.id = a.pet_id
     LEFT JOIN users v ON v.id = a.veterinarian_id
     WHERE a.appointment_date BETWEEN ? AND ?
     ORDER BY a.appointment_date, a.appointment_time, a.id'
);
$appointmentStmt->execute([$startDate, $endDate]);
$appointments = $appointmentStmt->fetchAll(PDO::FETCH_ASSOC);

$statusStmt = db()->prepare('SELECT status, COUNT(*) AS total FROM appointments WHERE appointment_date BETWEEN ? AND ? GROUP BY status ORDER BY total DESC, status');
$statusStmt->execute([$startDate, $endDate]);
$statusRows = $statusStmt->fetchAll(PDO::FETCH_ASSOC);

$dailyStmt = db()->prepare('SELECT appointment_date, COUNT(*) AS total FROM appointments WHERE appointment_date BETWEEN ? AND ? GROUP BY appointment_date ORDER BY appointment_date');
$dailyStmt->execute([$startDate, $endDate]);
$dailyCounts = [];
foreach ($dailyStmt->fetchAll(PDO::FETCH_ASSOC) as $row) $dailyCounts[$row['appointment_date']] = (int) $row['total'];
$dailyRows = [];
$period = new DatePeriod(new DateTimeImmutable($startDate), new DateInterval('P1D'), (new DateTimeImmutable($endDate))->modify('+1 day'));
foreach ($period as $day) {
    $date = $day->format('Y-m-d');
    $dailyRows[] = [$date, (int) ($dailyCounts[$date] ?? 0)];
}

$clients = count(all_clients());
$petsCount = (int) db()->query('SELECT COUNT(*) FROM pets')->fetchColumn();
$todayStmt = db()->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status <> 'Cancelled'");
$todayStmt->execute([$today]);
$todayAppointments = (int) $todayStmt->fetchColumn();
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$tomorrowStmt = db()->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status NOT IN ('Cancelled', 'Rejected')");
$tomorrowStmt->execute([$tomorrow]);
$tomorrowAppointments = (int) $tomorrowStmt->fetchColumn();

$items = inventory_items();
$batches = all_expiring_batches(30);
$serviceStmt = db()->prepare('SELECT service_name, COUNT(*) AS total FROM appointments WHERE appointment_date BETWEEN ? AND ? GROUP BY service_name ORDER BY total DESC, service_name ASC');
$serviceStmt->execute([$startDate, $endDate]);
$services = $serviceStmt->fetchAll(PDO::FETCH_ASSOC);

$sheets = [
    'Overview' => [
        ['Report', 'Value'],
        ['Clients & appointments', ''],
        ['Period start', $startDate], ['Period end', $endDate],
        ['Active clients', $clients], ['Registered pets', $petsCount],
        ["Today's appointments", $todayAppointments], ['Upcoming appointments', $tomorrowAppointments],
        ['Appointments in selected period', count($appointments)],
        ['Low stock items', count(array_filter($items, static fn(array $item): bool => (int) ($item['quantity'] ?? 0) <= 5))],
        ['Out of stock items', count(array_filter($items, static fn(array $item): bool => (int) ($item['quantity'] ?? 0) <= 0))],
        ['Expired batches', count(array_filter($batches, static fn(array $batch): bool => $batch['expiry_date'] < $today))],
        ['Batches expiring in next 30 days', count(array_filter($batches, static fn(array $batch): bool => $batch['expiry_date'] >= $today))],
    ],
    'Daily Visits' => [array_merge(['Date', 'Appointment count']), ...$dailyRows],
    'Appointment Status' => [array_merge(['Status', 'Appointment count']), ...array_map(static fn(array $row): array => [$row['status'], (int) $row['total']], $statusRows)],
    'Appointments' => [[
        'Booking ID', 'Date', 'Time', 'Status', 'Service', 'Veterinarian', 'Customer ID', 'Customer name', 'Customer email', 'Customer phone', 'Pets', 'Notes', 'Medical history file', 'Walk-in', 'Cancellation reason', 'Rejection reason', 'Created at'
    ], ...array_map(static fn(array $a): array => [
        sprintf('%04d', (int) $a['id']), $a['appointment_date'], $a['appointment_time'], $a['status'], $a['service_name'],
        $a['veterinarian_name'] ?? 'Not assigned', customer_identifier((int) $a['customer_number']), $a['client_name'],
        $a['client_email'], $a['client_phone'], $a['pets'], $a['notes'] ?? '', $a['medical_history_path'] ?? '',
        !empty($a['is_walkin']) ? 'Yes' : 'No', $a['cancellation_reason'] ?? '', $a['rejection_reason'] ?? '', $a['created_at'] ?? ''
    ], $appointments)],
    'Inventory' => [
        ['Item ID', 'Item', 'Category', 'Quantity', 'Unit', 'Status', 'Unit specification', 'Description', 'Created at'],
        ...array_map(static fn(array $item): array => [
            $item['id'] ?? '', $item['item_name'] ?? '', $item['category'] ?? '', (int) ($item['quantity'] ?? 0),
            $item['unit'] ?? '', $item['status'] ?? '', $item['unit_detail'] ?? '', $item['description'] ?? '', $item['created_at'] ?? ''
        ], $items)
    ],
    'Expiry Batches' => [
        ['Batch ID', 'Item', 'Quantity', 'Unit', 'Expiration date', 'Days until expiration'],
        ...array_map(static fn(array $batch): array => [
            $batch['id'] ?? '', $batch['item_name'] ?? '', (int) ($batch['batch_qty'] ?? 0), $batch['unit'] ?? '',
            $batch['expiry_date'] ?? '', isset($batch['expiry_date']) ? (int) floor((strtotime($batch['expiry_date']) - strtotime($today)) / 86400) : ''
        ], $batches)
    ],
    'Services' => [
        ['Service', 'Appointment count'],
        ...array_map(static fn(array $row): array => [$row['service_name'], (int) $row['total']], $services)
    ],
];

$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
    . '<?mso-application progid="Excel.Sheet"?>' . "\n"
    . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
foreach ($sheets as $sheetName => $rows) {
    $xml .= '<Worksheet ss:Name="' . htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '"><Table>';
    foreach ($rows as $row) {
        $xml .= '<Row>';
        foreach ($row as $value) {
            $numeric = is_int($value) || is_float($value);
            $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml .= '<Cell><Data ss:Type="' . ($numeric ? 'Number' : 'String') . '">' . $text . '</Data></Cell>';
        }
        $xml .= '</Row>';
    }
    $xml .= '</Table></Worksheet>';
}
$xml .= '</Workbook>';

header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="clinic-report-' . $startDate . '-to-' . $endDate . '.xls"');
header('Cache-Control: no-store, no-cache, must-revalidate');
echo $xml;
exit;
