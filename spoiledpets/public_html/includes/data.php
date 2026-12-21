<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function services(): array
{
    return [
        'basic_grooming' => [
            'label'       => 'Basic Grooming',
            'price'       => 450.00,
            'size_prices' => ['Small' => 350.00, 'Medium' => 450.00, 'Large' => 550.00],
            'duration'    => '40–50 mins',
            'description' => 'Quick grooming care for regular hygiene and coat maintenance.',
            'book_link'   => 'book-service.php?service=basic_grooming',
            'book_label'  => 'Book Now',
        ],
        'full_grooming' => [
            'label'       => 'Full Grooming',
            'price'       => 850.00,
            'size_prices' => ['Small' => 700.00, 'Medium' => 850.00, 'Large' => 1000.00],
            'duration'    => '60–90 mins',
            'description' => 'Complete grooming package for a cleaner coat and fresher finish.',
            'book_link'   => 'book-service.php?service=full_grooming',
            'book_label'  => 'Book Now',
        ],
        'vaccination' => [
            'label'       => 'Puppy Vaccination',
            'price'       => 650.00,
            'duration'    => '20–30 mins',
            'description' => 'Vaccination support to help keep your pet protected and on schedule.',
            'book_link'   => 'book-service.php?service=vaccination',
            'book_label'  => 'Book Now',
        ],
        'consultation' => [
            'label'       => 'Consultation',
            'price'       => 300.00,
            'duration'    => '30–45 mins',
            'description' => 'General veterinary consultation and health assessment for your pet.',
            'book_link'   => 'book-service.php?service=consultation',
            'book_label'  => 'Book Now',
        ],
        'deworming' => [
            'label'       => 'Deworming',
            'price'       => 250.00,
            'duration'    => '15–20 mins',
            'description' => 'Deworming treatment to keep your pet free from intestinal parasites.',
            'book_link'   => 'book-service.php?service=deworming',
            'book_label'  => 'Book Now',
        ],
        'ultrasound' => [
            'label'       => 'Ultrasound',
            'price'       => 800.00,
            'duration'    => '30–45 mins',
            'description' => 'Diagnostic ultrasound imaging for accurate internal health assessment.',
            'book_link'   => 'book-service.php?service=ultrasound',
            'book_label'  => 'Book Now',
        ],
        'delivery' => [
            'label'       => 'Cesarean / Normal Delivery',
            'price'       => 3500.00,
            'duration'    => '2–4 hrs',
            'description' => 'Professional delivery assistance ensuring a safe birthing experience.',
            'book_link'   => 'book-service.php?service=delivery',
            'book_label'  => 'Book Now',
        ],
        'fecal_smear' => [
            'label'       => 'Direct Fecal Smear',
            'price'       => 300.00,
            'duration'    => '15–25 mins',
            'description' => 'Fecal examination to detect parasites and digestive health issues.',
            'book_link'   => 'book-service.php?service=fecal_smear',
            'book_label'  => 'Book Now',
        ],
        'kapon' => [
            'label'       => 'Low-Cost Kapon',
            'price'       => 1500.00,
            'duration'    => '1–2 hrs',
            'description' => 'Affordable neutering procedure to support your pet\'s long-term health.',
            'book_link'   => 'book-service.php?service=kapon',
            'book_label'  => 'Book Now',
        ],
        'skin_scraping' => [
            'label'       => 'Skin Scraping',
            'price'       => 350.00,
            'duration'    => '20–30 mins',
            'description' => 'Skin test to diagnose mange, mites, and other skin infections.',
            'book_link'   => 'book-service.php?service=skin_scraping',
            'book_label'  => 'Book Now',
        ],
        'blood_testing' => [
            'label'       => 'Blood Testing',
            'price'       => 500.00,
            'duration'    => '30–45 mins',
            'description' => 'Complete blood count and diagnostic panel for your pet\'s health.',
            'book_link'   => 'book-service.php?service=blood_testing',
            'book_label'  => 'Book Now',
        ],
        'smear_testing' => [
            'label'       => 'Smear Testing',
            'price'       => 350.00,
            'duration'    => '15–25 mins',
            'description' => 'Microscopic smear examination for fast and accurate diagnosis.',
            'book_link'   => 'book-service.php?service=smear_testing',
            'book_label'  => 'Book Now',
        ],
        'oral_prophylaxis' => [
            'label'       => 'Oral Prophylaxis',
            'price'       => 600.00,
            'duration'    => '45–60 mins',
            'description' => 'Professional dental cleaning to maintain your pet\'s oral health.',
            'book_link'   => 'book-service.php?service=oral_prophylaxis',
            'book_label'  => 'Book Now',
        ],
        'progesterone_test' => [
            'label'       => 'Progesterone Test',
            'price'       => 800.00,
            'duration'    => '15–25 mins',
            'description' => 'Hormone testing to determine the optimal time for breeding.',
            'book_link'   => 'book-service.php?service=progesterone_test',
            'book_label'  => 'Book Now',
        ],
    ];
}

function is_grooming_service(string $serviceKey): bool
{
    return in_array($serviceKey, ['basic_grooming', 'full_grooming'], true);
}

function is_veterinarian_role(string $role): bool
{
    return in_array($role, ['veterinarian', 'owner'], true);
}

function customer_number_sql(string $alias = 'u'): string
{
    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $alias)) {
        throw new InvalidArgumentException('Invalid SQL table alias.');
    }

    return "(SELECT COUNT(*) FROM users customer_rank
            WHERE customer_rank.role = 'client'
              AND (customer_rank.created_at < {$alias}.created_at
                   OR (customer_rank.created_at = {$alias}.created_at AND customer_rank.id <= {$alias}.id)))";
}

function customer_identifier(int $customerNumber): string
{
    return 'CUST' . sprintf('%04d', $customerNumber);
}

function user_pets(int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM pets WHERE user_id = ? ORDER BY created_at DESC');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function all_clients(bool $archived = false, bool $completedOnly = false): array
{
    $sql  = 'SELECT u.id, u.name, u.email, u.phone, ' . customer_number_sql('u') . ' AS customer_number,
                    COUNT(DISTINCT p.id) AS pets,
                    GROUP_CONCAT(DISTINCT p.name ORDER BY p.name SEPARATOR ", ") AS pet_names,
                    (SELECT MAX(a.appointment_date)
                     FROM appointments a
                     WHERE a.user_id = u.id AND a.status = "Completed") AS last_visit
             FROM users u
             LEFT JOIN pets p ON p.user_id = u.id
             WHERE u.role = "client" AND COALESCE(u.is_archived, 0) = ?';
    if ($completedOnly) {
        $sql .= ' AND EXISTS (SELECT 1 FROM appointments completed_appt WHERE completed_appt.user_id = u.id AND completed_appt.status = "Completed")';
    }
    $sql .= ' GROUP BY u.id, u.created_at ORDER BY u.created_at DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute([$archived ? 1 : 0]);
    return $stmt->fetchAll();
}


function ensure_appointment_pets_table(): void
{
    static $done = false;
    if ($done) return;
    db()->exec('CREATE TABLE IF NOT EXISTS appointment_pets (
        appointment_id INT NOT NULL,
        pet_id INT NOT NULL,
        PRIMARY KEY (appointment_id, pet_id),
        CONSTRAINT fk_appointment_pets_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
        CONSTRAINT fk_appointment_pets_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE
    )');
    $done = true;
}

function ensure_appointment_clinical_notes_table(): void
{
    static $done = false;
    if ($done) return;
    db()->exec('CREATE TABLE IF NOT EXISTS appointment_clinical_notes (
        appointment_id INT NOT NULL PRIMARY KEY,
        veterinarian_id INT NOT NULL,
        diagnosis TEXT NULL,
        prescription TEXT NULL,
        medical_info TEXT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_clinical_notes_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
        CONSTRAINT fk_clinical_notes_veterinarian FOREIGN KEY (veterinarian_id) REFERENCES users(id) ON DELETE RESTRICT
    )');
    $done = true;
}

function appointment_clinical_notes_for(array $appointmentIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $appointmentIds), static fn(int $id): bool => $id > 0)));
    if (!$ids) return [];
    ensure_appointment_clinical_notes_table();
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare(
        'SELECT n.appointment_id, n.veterinarian_id, n.diagnosis, n.prescription, n.medical_info,
                n.updated_at, v.name AS clinical_veterinarian_name
         FROM appointment_clinical_notes n
         JOIN users v ON v.id = n.veterinarian_id
         WHERE n.appointment_id IN (' . $placeholders . ')'
    );
    $stmt->execute($ids);
    $notes = [];
    foreach ($stmt->fetchAll() as $row) {
        $notes[(int) $row['appointment_id']] = $row;
    }
    return $notes;
}

function ensure_appointment_additional_products_table(): void
{
    static $done = false;
    if ($done) return;
    db()->exec('CREATE TABLE IF NOT EXISTS appointment_additional_products (
        id INT AUTO_INCREMENT PRIMARY KEY,
        appointment_id INT NOT NULL,
        item_id INT NOT NULL,
        quantity INT NOT NULL,
        veterinarian_id INT NOT NULL,
        is_deducted TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_additional_products_appointment (appointment_id),
        CONSTRAINT fk_additional_product_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
        CONSTRAINT fk_additional_product_item FOREIGN KEY (item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT,
        CONSTRAINT fk_additional_product_veterinarian FOREIGN KEY (veterinarian_id) REFERENCES users(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    try {
        db()->exec('ALTER TABLE appointment_additional_products ADD COLUMN is_deducted TINYINT(1) NOT NULL DEFAULT 1');
    } catch (\PDOException) {
        // The column already exists.
    }
    $done = true;
}

function appointment_additional_products_for(array $appointmentIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $appointmentIds), static fn(int $id): bool => $id > 0)));
    if (!$ids) return [];
    ensure_appointment_additional_products_table();
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare(
        'SELECT ap.id, ap.appointment_id, ap.item_id, ap.quantity, ap.veterinarian_id, ap.is_deducted, ap.created_at,
                i.item_name, i.unit, u.name AS veterinarian_name
         FROM appointment_additional_products ap
         JOIN inventory_items i ON i.id = ap.item_id
         JOIN users u ON u.id = ap.veterinarian_id
         WHERE ap.appointment_id IN (' . $placeholders . ')
         ORDER BY ap.created_at, ap.id'
    );
    $stmt->execute($ids);
    $products = [];
    foreach ($stmt->fetchAll() as $row) {
        $products[(int) $row['appointment_id']][] = $row;
    }
    return $products;
}

function additional_products_for_appointment(int $appointmentId): array
{
    $products = appointment_additional_products_for([$appointmentId]);
    return $products[$appointmentId] ?? [];
}

function deduct_appointment_additional_products(int $appointmentId): void
{
    ensure_appointment_additional_products_table();
    $stmt = db()->prepare('SELECT id, item_id, quantity FROM appointment_additional_products WHERE appointment_id = ? AND is_deducted = 0 ORDER BY item_id, id FOR UPDATE');
    $stmt->execute([$appointmentId]);
    $rows = $stmt->fetchAll();
    $quantitiesByItem = [];
    foreach ($rows as $row) {
        $itemId = (int) $row['item_id'];
        $quantitiesByItem[$itemId] = ($quantitiesByItem[$itemId] ?? 0) + (int) $row['quantity'];
    }
    ksort($quantitiesByItem, SORT_NUMERIC);

    foreach ($quantitiesByItem as $itemId => $needed) {
        $itemStmt = db()->prepare('SELECT item_name, quantity, unit FROM inventory_items WHERE id = ? FOR UPDATE');
        $itemStmt->execute([(int) $itemId]);
        $item = $itemStmt->fetch();
        if (!$item || (int) $item['quantity'] < $needed) {
            $available = $item ? (int) $item['quantity'] : 0;
            $name = $item['item_name'] ?? 'Selected product';
            $unit = $item['unit'] ?? 'unit(s)';
            throw new \RuntimeException(sprintf('Cannot complete appointment: %s needs %d %s, but only %d are in stock. Restock inventory or adjust the product quantity.', $name, $needed, $unit, $available));
        }
        $remaining = (int) $item['quantity'] - $needed;
        db()->prepare('UPDATE inventory_items SET quantity = ?, status = ? WHERE id = ?')
            ->execute([$remaining, inventory_status_from_quantity($remaining), (int) $itemId]);
    }

    if ($rows) {
        db()->prepare('UPDATE appointment_additional_products SET is_deducted = 1 WHERE appointment_id = ? AND is_deducted = 0')
            ->execute([$appointmentId]);
    }
}

function ensure_appointment_veterinarian_column(): void
{
    static $done = false;
    if ($done) return;

    $column = db()->query("SHOW COLUMNS FROM appointments LIKE 'veterinarian_id'")->fetch();
    if (!$column) {
        db()->exec('ALTER TABLE appointments ADD COLUMN veterinarian_id INT NULL DEFAULT NULL');
    }
    $done = true;
}

function ensure_veterinarian_availability_column(): void
{
    static $done = false;
    if ($done) return;

    $column = db()->query("SHOW COLUMNS FROM users LIKE 'is_available_for_booking'")->fetch();
    if (!$column) {
        db()->exec('ALTER TABLE users ADD COLUMN is_available_for_booking TINYINT(1) NOT NULL DEFAULT 1');
    }
    $done = true;
}

function appointment_pet_names_sql(): string
{
    return "COALESCE((SELECT GROUP_CONCAT(p2.name ORDER BY p2.name SEPARATOR ', ')\n"
        . "                    FROM appointment_pets ap2 JOIN pets p2 ON p2.id = ap2.pet_id\n"
        . "                    WHERE ap2.appointment_id = a.id), p.name)";
}

function save_appointment_pets(int $appointmentId, array $petIds): void
{
    ensure_appointment_pets_table();
    $insert = db()->prepare('INSERT IGNORE INTO appointment_pets (appointment_id, pet_id) VALUES (?, ?)');
    foreach (array_unique(array_map('intval', $petIds)) as $petId) {
        $insert->execute([$appointmentId, $petId]);
    }
}

function appointment_list(?string $role = null, ?int $userId = null): array
{
    ensure_appointment_pets_table();
    ensure_appointment_veterinarian_column();
    $params = [];
    $where  = [];

    if ($role === 'client' && $userId !== null) {
        $where[]  = 'a.user_id = ?';
        $params[] = $userId;
    } elseif (in_array($role, ['veterinarian', 'owner'], true) && $userId !== null) {
        $where[] = '(a.veterinarian_id = ? OR a.veterinarian_id IS NULL)';
        $params[] = $userId;
    } elseif ($role !== null) {
        $where[] = 'a.veterinarian_id IS NULL';
    }

    $sql = 'SELECT a.*, ' . customer_number_sql('u') . ' AS customer_number, ' . appointment_pet_names_sql() . ' AS pet_name, u.name AS client_name, v.name AS veterinarian_name
            FROM appointments a
            JOIN pets p ON p.id = a.pet_id
            JOIN users u ON u.id = a.user_id
            LEFT JOIN users v ON v.id = a.veterinarian_id';

    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY a.id DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function upcoming_appointments(?string $role = null, ?int $userId = null): array
{
    ensure_appointment_pets_table();
    ensure_appointment_veterinarian_column();
    ensure_walkin_column();
    ensure_appointment_archived_column();
    ensure_rejection_reason_column();
    $today  = date('Y-m-d');
    $params = [];
    $where  = ["(a.appointment_date >= ? OR a.status IN ('Pending','Approved','Checked In'))"];
    $params[] = $today;

    // Never show completed or cancelled in the upcoming panel
    $where[] = "a.status NOT IN ('Completed', 'Cancelled', 'Rejected')";
    $where[] = 'a.is_archived = 0';

    if ($role === 'client' && $userId !== null) {
        $where[]  = 'a.user_id = ?';
        $params[] = $userId;
    } elseif (in_array($role, ['veterinarian', 'owner'], true) && $userId !== null) {
        $where[] = '(a.veterinarian_id = ? OR a.veterinarian_id IS NULL)';
        $params[] = $userId;
    } elseif ($role !== null) {
        $where[] = 'a.veterinarian_id IS NULL';
    }

    // For staff/admin walk-ins have their own panel — exclude them from upcoming
    if ($role !== 'client') {
        $where[] = 'COALESCE(a.is_walkin, 0) = 0';
    }

    $sql = 'SELECT a.*, ' . customer_number_sql('u') . ' AS customer_number, ' . appointment_pet_names_sql() . ' AS pet_name, u.name AS client_name, v.name AS veterinarian_name
            FROM appointments a
            JOIN pets p ON p.id = a.pet_id
            JOIN users u ON u.id = a.user_id
            LEFT JOIN users v ON v.id = a.veterinarian_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY a.appointment_date ASC, a.appointment_time ASC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function history_appointments(?string $role = null, ?int $userId = null): array
{
    ensure_appointment_pets_table();
    ensure_appointment_veterinarian_column();
    ensure_walkin_column();
    ensure_cancellation_reason_column();
    ensure_appointment_archived_column();
    ensure_rejection_reason_column();
    $today  = date('Y-m-d');
    $params = [];
    $where  = ["((a.appointment_date < ? AND a.status NOT IN ('Pending','Approved','Checked In')) OR a.status IN ('Completed','Cancelled','Rejected'))"];
    $where[] = 'a.is_archived = 0';
    $params[] = $today;

    if ($role === 'client' && $userId !== null) {
        $where[]  = 'a.user_id = ?';
        $params[] = $userId;
    } elseif (in_array($role, ['veterinarian', 'owner'], true) && $userId !== null) {
        $where[] = '(a.veterinarian_id = ? OR a.veterinarian_id IS NULL)';
        $params[] = $userId;
    } elseif ($role !== null) {
        $where[] = 'a.veterinarian_id IS NULL';
    }

    $sql = 'SELECT a.*, ' . customer_number_sql('u') . ' AS customer_number, ' . appointment_pet_names_sql() . ' AS pet_name, u.name AS client_name, v.name AS veterinarian_name
            FROM appointments a
            JOIN pets p ON p.id = a.pet_id
            JOIN users u ON u.id = a.user_id
            LEFT JOIN users v ON v.id = a.veterinarian_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY a.appointment_date DESC, a.appointment_time DESC, a.id DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function archived_appointments(?string $role = null, ?int $userId = null): array
{
    ensure_appointment_pets_table();
    ensure_appointment_veterinarian_column();
    ensure_walkin_column();
    ensure_appointment_archived_column();
    $where = ['a.is_archived = 1'];
    $params = [];

    if ($role === 'client' && $userId !== null) {
        $where[] = 'a.user_id = ?';
        $params[] = $userId;
    } elseif (in_array($role, ['veterinarian', 'owner'], true) && $userId !== null) {
        $where[] = '(a.veterinarian_id = ? OR a.veterinarian_id IS NULL)';
        $params[] = $userId;
    } elseif ($role !== null) {
        $where[] = 'a.veterinarian_id IS NULL';
    }

    $sql = 'SELECT a.*, ' . customer_number_sql('u') . ' AS customer_number, ' . appointment_pet_names_sql() . ' AS pet_name, u.name AS client_name, v.name AS veterinarian_name
            FROM appointments a
            JOIN pets p ON p.id = a.pet_id
            JOIN users u ON u.id = a.user_id
            LEFT JOIN users v ON v.id = a.veterinarian_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY a.appointment_date DESC, a.appointment_time DESC, a.id DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function ensure_user_phone_column(): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $column = db()->query("SHOW COLUMNS FROM users LIKE 'phone'")->fetch();
    if (!$column) {
        db()->exec("ALTER TABLE users ADD COLUMN phone VARCHAR(40) NOT NULL DEFAULT ''");
    } else {
        $type = strtolower((string) ($column['Type'] ?? ''));
        if (!preg_match('/^varchar\((\d+)\)$/', $type, $matches) || (int) $matches[1] < 40) {
            db()->exec("ALTER TABLE users MODIFY phone VARCHAR(40) NOT NULL DEFAULT ''");
        }
    }

    $done = true;
}

function ensure_inventory_archived_column(): void
{
    static $done = false;
    if ($done) return;
    try {
        db()->exec('ALTER TABLE inventory_items ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0');
    } catch (\PDOException $e) {
        // Column already exists
    }
    $done = true;
}

function ensure_inventory_image_column(): void
{
    static $done = false;
    if ($done) return;
    try {
        db()->exec("ALTER TABLE inventory_items ADD COLUMN image_path VARCHAR(255) DEFAULT NULL");
    } catch (\PDOException) {}
    $done = true;
}

function ensure_inventory_description_column(): void
{
    static $done = false;
    if ($done) return;
    try {
        db()->exec("ALTER TABLE inventory_items ADD COLUMN description TEXT DEFAULT NULL");
    } catch (\PDOException) {}
    $done = true;
}

function ensure_inventory_unit_detail_column(): void
{
    static $done = false;
    if ($done) return;
    try {
        db()->exec("ALTER TABLE inventory_items ADD COLUMN unit_detail VARCHAR(120) DEFAULT NULL");
    } catch (\PDOException) {}
    $done = true;
}

function seed_unit_details(): void
{
    static $done = false;
    if ($done) return;
    ensure_inventory_unit_detail_column();

    $specs = [
        'Anthelmix Dewormer'                          => '1 tablet = 1 dose (chewable)',
        'Appemed Multivitamins'                       => '1 bottle = 60 tablets',
        'Butaphan Injection'                          => '1 bottle = 100 mL',
        'Calcitone (Calcium Gluconate)'               => '1 bottle = 100 mL',
        'Carbon Pet Training Pee Pads (50s)'          => '1 pack = 50 pads',
        'CYCLOVET Oral Solution'                      => '1 bottle = 100 mL',
        'Dectiprid For Cats'                          => '1 vial = 3 mL',
        'Dectiprid For Dogs'                          => '1 vial = 4 mL',
        'DERM-CARE Oral Solution'                     => '1 bottle = 100 mL',
        'Doxicure Doxycycline 100mL'                  => '1 bottle = 100 mL',
        'Ecto-Guard Pet Soap'                         => '1 bar = 90 g',
        'Enerpro (Oral Paste)'                        => '1 tube = 30 g',
        'Forgrow-Forte Multivitamins'                 => '1 bottle = 60 tablets',
        'Garden-Fresh Moisturizing Shampoo 500mL'     => '1 bottle = 500 mL',
        'Hemafervit Iron Supplement'                  => '1 bottle = 100 mL',
        'Ketohex Shampoo'                             => '1 bottle = 200 mL',
        'Ketohex Soap'                                => '1 bar = 75 g',
        'MAROPIJECT Injection Solution'               => '1 vial = 10 mL',
        'Meloral Oral Suspension'                     => '1 bottle = 100 mL',
        "Milk Delight Goat's Milk Powder"             => '1 bottle = 200 g',
        'Neolin Antidiarrheal'                        => '1 bottle = 60 mL',
        'ORALDOX Doxycycline Oral Paste'              => '1 tube = 15 g',
        'Pet Diaper Female Dog (Small)'               => '1 pack = 12 pcs',
        'Pet Diaper Female Dog (Medium)'              => '1 pack = 12 pcs',
        'Pet Diaper Male Dog (Small)'                 => '1 pack = 12 pcs',
        'Pet Diaper Male Dog (Medium)'                => '1 pack = 12 pcs',
        'Primal-Tab Enalapril'                        => '1 tablet = 10 mg',
        'Puppy Vaccine (5-in-1)'                      => '1 vial = 1 dose (1 mL)',
        'Rabies Vaccine'                              => '1 vial = 1 dose (1 mL)',
        'SD Dog Leash (Small)'                        => '1 pc = 120 cm',
        'SD Dog Leash (Medium)'                       => '1 pc = 150 cm',
        'SD Dog Leash (Large)'                        => '1 pc = 180 cm',
        'SD Latex Pet Ball Toy (Orange)'              => '1 pc = 6 cm diameter',
        'SD Latex Pet Ball Toy (Blue)'                => '1 pc = 6 cm diameter',
        'SD Pet Bed - Round Small'                    => '1 pc = 40 cm diameter',
        'SD Pet Bed - Round Medium'                   => '1 pc = 55 cm diameter',
        'SD Pet Bed - Round Large'                    => '1 pc = 70 cm diameter',
        'SD Pet Bed - Rattan Sling Green Medium'      => '1 pc = 50 cm',
        'SD Pet Bed - Rattan Sling White Medium'      => '1 pc = 50 cm',
        'SD Pet Brush (Blue)'                         => '1 pc',
        'SD Pet Brush (Pink)'                         => '1 pc',
        'SD Pet Cloth XSmall'                         => '1 pc',
        'SD Pet Cloth Small'                          => '1 pc',
        'SD Pet Cloth Medium'                         => '1 pc',
        'SD Pet Cloth Large'                          => '1 pc',
        'SD Pet Cloth XLarge'                         => '1 pc',
        'SD Pet Poop Bag Dispenser'                   => '1 pc = includes 15 bags',
        'SD Stainless Pet Bowl 16cm'                  => '1 pc = 16 cm diameter',
        'SD Stainless Pet Bowl 18cm'                  => '1 pc = 18 cm diameter',
        'SD Stainless Pet Bowl 22cm'                  => '1 pc = 22 cm diameter',
        'Tender Cleansing Conditioning Shampoo 500mL' => '1 bottle = 500 mL',
        'Tetra-Tab Doxycycline 50mg'                  => '1 tablet = 50 mg',
        'Ultra Absorbent Pee Pads (50s)'              => '1 pack = 50 pads',
    ];

    $stmt = db()->prepare('UPDATE inventory_items SET unit_detail = ? WHERE item_name = ? AND (unit_detail IS NULL OR unit_detail = "")');
    foreach ($specs as $name => $detail) {
        $stmt->execute([$detail, $name]);
    }
    $done = true;
}

function inventory_items(): array
{
    ensure_inventory_archived_column();
    ensure_inventory_image_column();
    ensure_inventory_description_column();
    ensure_inventory_unit_detail_column();
    return db()->query('SELECT * FROM inventory_items WHERE is_archived = 0 ORDER BY item_name ASC')->fetchAll();
}

function archived_inventory_items(): array
{
    ensure_inventory_archived_column();
    return db()->query('SELECT * FROM inventory_items WHERE is_archived = 1 ORDER BY item_name ASC')->fetchAll();
}

function status_pill_class(string $status): string
{
    return match ($status) {
        'Pending'    => 'status-pill-pending',
        'Approved'   => 'status-pill-approved',
        'Scheduled'  => 'status-pill-approved',
        'Checked In' => 'status-pill-checked-in',
        'Completed'  => 'status-pill-completed',
        'Cancelled'  => 'status-pill-cancelled',
        'Rejected'   => 'status-pill-rejected',
        default      => '',
    };
}

function inventory_status_from_quantity(int $quantity): string
{
    if ($quantity <= 0) {
        return 'Out of Stock';
    }

    if ($quantity <= 5) {
        return 'Low Stock';
    }

    return 'In Stock';
}

function ensure_notifications_table(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    db()->exec('CREATE TABLE IF NOT EXISTS notifications (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        user_id     INT NOT NULL,
        type        VARCHAR(50) NOT NULL,
        title       VARCHAR(255) NOT NULL,
        message     TEXT NOT NULL,
        is_read     TINYINT(1) NOT NULL DEFAULT 0,
        created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $done = true;
}

function create_notification(int $userId, string $type, string $title, string $message): void
{
    ensure_notifications_table();
    $stmt = db()->prepare('INSERT INTO notifications (user_id, type, title, message) VALUES (?, ?, ?, ?)');
    $stmt->execute([$userId, $type, $title, $message]);
}

function notify_staff(string $type, string $title, string $message): void
{
    ensure_notifications_table();
    $staff = db()->query("SELECT id FROM users WHERE role IN ('admin', 'owner', 'veterinarian', 'staff')")->fetchAll();
    $stmt  = db()->prepare('INSERT INTO notifications (user_id, type, title, message) VALUES (?, ?, ?, ?)');
    foreach ($staff as $member) {
        $stmt->execute([(int) $member['id'], $type, $title, $message]);
    }
}

function user_notifications(int $userId): array
{
    ensure_notifications_table();
    $stmt = db()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function unread_notification_count(int $userId): int
{
    ensure_notifications_table();
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function latest_notification_id(int $userId): int
{
    ensure_notifications_table();
    $stmt = db()->prepare('SELECT COALESCE(MAX(id), 0) FROM notifications WHERE user_id = ?');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function mark_all_notifications_read(int $userId): void
{
    ensure_notifications_table();
    $stmt = db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?');
    $stmt->execute([$userId]);
}

function inventory_notifications(): array
{
    $notifications = [];

    foreach (inventory_items() as $item) {
        $quantity = (int) $item['quantity'];
        $status = inventory_status_from_quantity($quantity);

        if ($status === 'Out of Stock') {
            $notifications[] = [
                'type'     => 'error',
                'title'    => 'Out of stock',
                'message'  => sprintf('%s is out of stock and needs replenishment.', $item['item_name']),
                'item_id'  => (int) $item['id'],
                'category' => $item['category'],
            ];
            continue;
        }

        if ($status === 'Low Stock') {
            $notifications[] = [
                'type'     => 'warning',
                'title'    => 'Low stock',
                'message'  => sprintf(
                    '%s is running low with only %d %s left.',
                    $item['item_name'],
                    $quantity,
                    $item['unit']
                ),
                'item_id'  => (int) $item['id'],
                'category' => $item['category'],
            ];
        }
    }

    foreach (all_expiring_batches(30) as $batch) {
        $days = (int) floor((strtotime($batch['expiry_date']) - time()) / 86400);
        $notifications[] = [
            'type'     => $days < 0 ? 'error' : ($days <= 7 ? 'error' : 'warning'),
            'title'    => $days < 0 ? 'Product expired' : 'Expiring soon',
            'message'  => $days < 0
                ? sprintf('%s (batch of %d %s) expired on %s.', $batch['item_name'], $batch['batch_qty'], $batch['unit'], $batch['expiry_date'])
                : sprintf('%s (batch of %d %s) expires in %d day(s) — %s.', $batch['item_name'], $batch['batch_qty'], $batch['unit'], $days, $batch['expiry_date']),
            'item_id'  => (int) $batch['item_id'],
            'category' => '',
        ];
    }

    return $notifications;
}

function ensure_inventory_batches_table(): void
{
    static $done = false;
    if ($done) return;
    db()->exec('CREATE TABLE IF NOT EXISTS inventory_batches (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        item_id     INT NOT NULL,
        batch_qty   INT NOT NULL DEFAULT 1,
        expiry_date DATE NOT NULL,
        created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_batch_item FOREIGN KEY (item_id) REFERENCES inventory_items(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $done = true;
}

function adjust_inventory_item_quantity(int $itemId, int $adjustment): int
{
    $quantityStmt = db()->prepare('SELECT quantity FROM inventory_items WHERE id = ? FOR UPDATE');
    $quantityStmt->execute([$itemId]);
    $currentQuantity = $quantityStmt->fetchColumn();
    if ($currentQuantity === false) {
        throw new \RuntimeException('Inventory item not found.');
    }

    $newQuantity = max(0, (int) $currentQuantity + $adjustment);
    db()->prepare('UPDATE inventory_items SET quantity = ?, status = ? WHERE id = ?')
        ->execute([$newQuantity, inventory_status_from_quantity($newQuantity), $itemId]);
    return $newQuantity;
}

function inventory_batches_for(int $itemId): array
{
    ensure_inventory_batches_table();
    $stmt = db()->prepare('SELECT * FROM inventory_batches WHERE item_id = ? ORDER BY expiry_date ASC');
    $stmt->execute([$itemId]);
    return $stmt->fetchAll();
}

function all_expiring_batches(int $daysAhead = 30): array
{
    ensure_inventory_batches_table();
    $cutoff = date('Y-m-d', strtotime("+{$daysAhead} days"));
    $stmt   = db()->prepare(
        'SELECT b.*, i.item_name, i.unit
         FROM inventory_batches b
         JOIN inventory_items i ON i.id = b.item_id
         WHERE b.expiry_date <= ? AND i.is_archived = 0
         ORDER BY b.expiry_date ASC'
    );
    $stmt->execute([$cutoff]);
    return $stmt->fetchAll();
}

function notify_expiring_batches(): void
{
    ensure_inventory_batches_table();
    ensure_notifications_table();

    $cutoff = date('Y-m-d', strtotime('+30 days'));
    $stmt   = db()->prepare(
        'SELECT b.*, i.item_name FROM inventory_batches b
         JOIN inventory_items i ON i.id = b.item_id
         WHERE b.expiry_date <= ? AND i.is_archived = 0
         ORDER BY b.expiry_date ASC'
    );
    $stmt->execute([$cutoff]);
    $batches = $stmt->fetchAll();

    $staff = db()->query("SELECT id FROM users WHERE role IN ('admin','owner','veterinarian','staff')")->fetchAll();
    $today = date('Y-m-d');
    $nsStmt = db()->prepare('INSERT INTO notifications (user_id, type, title, message) VALUES (?, ?, ?, ?)');
    $dupCheck = db()->prepare("SELECT COUNT(*) FROM notifications WHERE title = ? AND message = ? AND DATE(created_at) = ?");

    foreach ($batches as $batch) {
        $days  = (int) floor((strtotime($batch['expiry_date']) - time()) / 86400);
        $type  = $days < 0 ? 'error' : ($days <= 7 ? 'error' : 'warning');
        $title = $days < 0 ? 'Product Expired' : 'Expiring Soon';
        $msg   = $days < 0
            ? sprintf('%s (batch of %d) expired on %s.', $batch['item_name'], $batch['batch_qty'], $batch['expiry_date'])
            : sprintf('%s (batch of %d) expires in %d day(s) on %s.', $batch['item_name'], $batch['batch_qty'], $days, $batch['expiry_date']);

        $dupCheck->execute([$title, $msg, $today]);
        if ((int) $dupCheck->fetchColumn() > 0) continue;

        foreach ($staff as $member) {
            $nsStmt->execute([(int) $member['id'], $type, $title, $msg]);
        }
    }
}

function ensure_service_supplies_table(): void
{
    static $done = false;
    if ($done) return;
    db()->exec('CREATE TABLE IF NOT EXISTS service_supplies (
        id                  INT AUTO_INCREMENT PRIMARY KEY,
        service_key         VARCHAR(60) NOT NULL,
        item_id             INT NOT NULL,
        qty_per_appointment INT NOT NULL DEFAULT 1,
        is_archived         TINYINT(1) NOT NULL DEFAULT 0,
        UNIQUE KEY uq_service_item (service_key, item_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    try {
        db()->exec('ALTER TABLE service_supplies ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0');
    } catch (\PDOException) {
        // Column already exists.
    }
    $done = true;
}

function migrate_vaccination_supply(): void
{
    static $done = false;
    if ($done) return;
    ensure_service_supplies_table();
    ensure_inventory_description_column();

    $vaccineItems = [
        ['Puppy Vaccine (5-in-1)', 'Medical', 'vial', 'Core puppy vaccine covering distemper, hepatitis, parvovirus, parainfluenza, and leptospirosis.'],
        ['Rabies Vaccine',         'Medical', 'vial', 'Rabies vaccination for dogs and cats as required by law.'],
    ];

    $checkStmt  = db()->prepare('SELECT id FROM inventory_items WHERE item_name = ? LIMIT 1');
    $insertItem = db()->prepare('INSERT INTO inventory_items (item_name, category, quantity, unit, status, description) VALUES (?, ?, 10, ?, "In Stock", ?)');
    $linkStmt   = db()->prepare('INSERT IGNORE INTO service_supplies (service_key, item_id, qty_per_appointment) VALUES ("vaccination", ?, 1)');

    foreach ($vaccineItems as [$name, $cat, $unit, $desc]) {
        $checkStmt->execute([$name]);
        $itemId = $checkStmt->fetchColumn();
        if ($itemId === false) {
            $insertItem->execute([$name, $cat, $unit, $desc]);
            $itemId = (int) db()->lastInsertId();
        }
        $linkStmt->execute([(int) $itemId]);
    }

    $done = true;
}

function seed_service_supplies(): void
{
    static $done = false;
    if ($done) return;
    ensure_service_supplies_table();

    $count = (int) db()->query('SELECT COUNT(*) FROM service_supplies')->fetchColumn();
    if ($count > 0) {
        $done = true;
        return;
    }

    $mappings = [
        'basic_grooming'  => [['Ketohex Shampoo', 1], ['Ketohex Soap', 1]],
        'full_grooming'   => [['Ketohex Shampoo', 1], ['Ketohex Soap', 1], ['Tender Cleansing Conditioning Shampoo 500mL', 1]],
        'consultation'    => [['Enerpro (Oral Paste)', 1]],
        'deworming'       => [['Anthelmix Dewormer', 1]],
        'delivery'        => [['Butaphan Injection', 1], ['MAROPIJECT Injection Solution', 1], ['Calcitone (Calcium Gluconate)', 1]],
        'kapon'           => [['Butaphan Injection', 1], ['Meloral Oral Suspension', 1]],
        'skin_scraping'   => [['DERM-CARE Oral Solution', 1]],
        'oral_prophylaxis'=> [['Ketohex Soap', 1]],
    ];

    $lookup = db()->prepare('SELECT id FROM inventory_items WHERE item_name = ? LIMIT 1');
    $insert = db()->prepare('INSERT IGNORE INTO service_supplies (service_key, item_id, qty_per_appointment) VALUES (?, ?, ?)');

    foreach ($mappings as $serviceKey => $items) {
        foreach ($items as [$itemName, $qty]) {
            $lookup->execute([$itemName]);
            $itemId = $lookup->fetchColumn();
            if ($itemId !== false) {
                $insert->execute([$serviceKey, (int) $itemId, $qty]);
            }
        }
    }

    $done = true;
}

function ensure_cancellation_reason_column(): void
{
    static $done = false;
    if ($done) return;
    try {
        db()->exec("ALTER TABLE appointments ADD COLUMN cancellation_reason VARCHAR(500) DEFAULT NULL");
    } catch (\PDOException) {}
    $done = true;
}

function ensure_walkin_column(): void
{
    static $done = false;
    if ($done) return;
    try {
        db()->exec('ALTER TABLE appointments ADD COLUMN is_walkin TINYINT(1) NOT NULL DEFAULT 0');
    } catch (\PDOException) {}
    $done = true;
}

function ensure_appointment_archived_column(): void
{
    static $done = false;
    if ($done) return;
    try {
        db()->exec('ALTER TABLE appointments ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0');
    } catch (\PDOException) {}
    $done = true;
}

function ensure_rejection_reason_column(): void
{
    static $done = false;
    if ($done) return;
    try {
        db()->exec('ALTER TABLE appointments ADD COLUMN rejection_reason VARCHAR(500) DEFAULT NULL');
    } catch (\PDOException) {}
    $done = true;
}

function appointments_by_date(bool $includeAllAppointments = false, ?string $role = null, ?int $userId = null): array
{
    ensure_walkin_column();
    ensure_appointment_pets_table();
    ensure_appointment_veterinarian_column();
    $today = date('Y-m-d');
    $sql = "SELECT appointment_date, appointment_time, service_key, veterinarian_id, status,
                   COALESCE(NULLIF((SELECT COUNT(*) FROM appointment_pets ap WHERE ap.appointment_id = appointments.id), 0), 1) AS pet_count
            FROM appointments
            WHERE appointment_date >= ? AND status = 'Approved'";
    $params = [$today];
    if (in_array($role, ['veterinarian', 'owner'], true) && $userId !== null) {
        $sql .= ' AND (veterinarian_id = ? OR veterinarian_id IS NULL)';
        $params[] = $userId;
    } elseif ($role !== null && $role !== 'client') {
        $sql .= ' AND veterinarian_id IS NULL';
    }
    $sql .= ' ORDER BY appointment_date, appointment_time';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $map = [];
    foreach ($stmt->fetchAll() as $r) {
        $d = $r['appointment_date'];
        $t = substr((string) $r['appointment_time'], 0, 5);
        if (!isset($map[$d])) $map[$d] = [];
        $map[$d][] = [
            'time'       => $t,
            'serviceKey' => (string) $r['service_key'],
            'veterinarianId' => $r['veterinarian_id'] !== null ? (int) $r['veterinarian_id'] : null,
            'duration'   => service_duration_minutes((string) $r['service_key'], (int) $r['pet_count']),
            'status'     => $r['status'],
        ];
    }
    return $map;
}

function service_duration_minutes(string $serviceKey, int $petCount = 1): int
{
    $service = services()[$serviceKey] ?? null;
    if (!$service) return 60;

    $duration = str_replace(['–', '—'], '-', strtolower((string) $service['duration']));
    preg_match_all('/\d+(?:\.\d+)?/', $duration, $matches);
    if (empty($matches[0])) return 60;

    // Reserve the upper end of a displayed range to prevent overbooking.
    $amount = (float) end($matches[0]);
    if (str_contains($duration, 'hr')) $minutes = (int) ceil($amount * 60);
    else $minutes = (int) ceil($amount);
    return $minutes * max(1, min(3, $petCount));
}

function appointment_time_conflicts(string $date, string $time, string $serviceKey, int $petCount = 1, ?int $veterinarianId = null): bool
{
    ensure_appointment_pets_table();
    ensure_appointment_veterinarian_column();
    $start = strtotime($date . ' ' . $time);
    if ($start === false) return true;
    $end = $start + service_duration_minutes($serviceKey, $petCount) * 60;

    $stmt = db()->prepare(
        "SELECT appointment_time, service_key, veterinarian_id,
                COALESCE(NULLIF((SELECT COUNT(*) FROM appointment_pets ap WHERE ap.appointment_id = appointments.id), 0), 1) AS pet_count
         FROM appointments
         WHERE appointment_date = ? AND status = 'Approved'"
    );
    $stmt->execute([$date]);
    foreach ($stmt->fetchAll() as $appointment) {
        $bookedVeterinarianId = $appointment['veterinarian_id'] !== null ? (int) $appointment['veterinarian_id'] : null;
        if ($veterinarianId !== null) {
            if ($bookedVeterinarianId !== $veterinarianId
                && !($bookedVeterinarianId === null && $appointment['service_key'] === $serviceKey)) {
                continue;
            }
        } elseif ($appointment['service_key'] !== $serviceKey) {
            continue;
        }
        $bookedStart = strtotime($date . ' ' . $appointment['appointment_time']);
        if ($bookedStart === false) continue;
        $bookedEnd = $bookedStart + service_duration_minutes((string) $appointment['service_key'], (int) $appointment['pet_count']) * 60;
        if ($start < $bookedEnd && $bookedStart < $end) return true;
    }
    return false;
}

function appointment_time_unavailable(string $date, string $time, string $serviceKey = '', int $petCount = 1): bool
{
    if (!preg_match('/^\d{2}:\d{2}$/', $time) || $time < '08:00' || $time > '16:00' || $date < date('Y-m-d')) {
        return true;
    }

    if ($serviceKey !== '' && strtotime($date . ' ' . $time) + service_duration_minutes($serviceKey, $petCount) * 60 > strtotime($date . ' 18:00')) {
        return true;
    }

    return $date === date('Y-m-d') && strtotime($date . ' ' . $time) < time();
}

function appointment_time_is_approved(string $date, string $time): bool
{
    $stmt = db()->prepare(
        "SELECT 1
         FROM appointments
         WHERE appointment_date = ?
           AND TIME(appointment_time) = ?
           AND status = 'Approved'
         LIMIT 1"
    );
    $stmt->execute([$date, $time]);
    return (bool) $stmt->fetchColumn();
}

function ensure_pet_breed_column(): void
{
    static $done = false;
    if ($done) return;
    try {
        db()->exec("ALTER TABLE pets ADD COLUMN breed VARCHAR(120) DEFAULT NULL");
    } catch (\PDOException) {}
    $done = true;
}

function walkin_appointments(): array
{
    ensure_walkin_column();
    $sql = "SELECT a.*, " . customer_number_sql('u') . " AS customer_number, p.name AS pet_name, u.name AS client_name
            FROM appointments a
            JOIN pets p ON p.id = a.pet_id
            JOIN users u ON u.id = a.user_id
            WHERE a.is_walkin = 1 AND a.status NOT IN ('Completed', 'Cancelled')
            ORDER BY a.appointment_date DESC, a.appointment_time DESC";
    return db()->query($sql)->fetchAll();
}

function ensure_appointment_medical_history_column(): void
{
    static $done = false;
    if ($done) return;
    try {
        db()->exec("ALTER TABLE appointments ADD COLUMN medical_history_path VARCHAR(255) DEFAULT NULL");
    } catch (\PDOException) {}
    $done = true;
}

function ensure_appointment_deducted_column(): void
{
    static $done = false;
    if ($done) return;
    try {
        db()->exec('ALTER TABLE appointments ADD COLUMN supplies_deducted TINYINT(1) NOT NULL DEFAULT 0');
    } catch (\PDOException) {}
    $done = true;
}

function service_supplies_for(string $serviceKey): array
{
    ensure_service_supplies_table();
    $stmt = db()->prepare(
        'SELECT ss.id, ss.service_key, ss.item_id, ss.qty_per_appointment,
                i.item_name, i.unit, i.quantity AS stock
         FROM service_supplies ss
         JOIN inventory_items i ON i.id = ss.item_id
         WHERE ss.service_key = ? AND ss.is_archived = 0
         ORDER BY i.item_name ASC'
    );
    $stmt->execute([$serviceKey]);
    return $stmt->fetchAll();
}

function all_service_supplies(bool $archived = false): array
{
    ensure_service_supplies_table();
    $stmt = db()->prepare(
        'SELECT ss.*, i.item_name, i.unit, i.unit_detail, i.quantity AS stock
         FROM service_supplies ss
         JOIN inventory_items i ON i.id = ss.item_id
         WHERE ss.is_archived = ?
         ORDER BY ss.service_key ASC, i.item_name ASC'
    );
    $stmt->execute([$archived ? 1 : 0]);
    return $stmt->fetchAll();
}

function deduct_service_supplies(int $appointmentId, string $serviceKey): void
{
    ensure_service_supplies_table();
    ensure_appointment_deducted_column();

    $stmt = db()->prepare('SELECT supplies_deducted FROM appointments WHERE id = ?');
    $stmt->execute([$appointmentId]);
    $row = $stmt->fetch();
    if (!$row || (int) $row['supplies_deducted'] === 1) return;

    foreach (service_supplies_for($serviceKey) as $supply) {
        $itemId = (int) $supply['item_id'];
        $deduct = (int) $supply['qty_per_appointment'];
        $qStmt  = db()->prepare('SELECT quantity FROM inventory_items WHERE id = ?');
        $qStmt->execute([$itemId]);
        $newQty = max(0, (int) $qStmt->fetchColumn() - $deduct);
        db()->prepare('UPDATE inventory_items SET quantity = ?, status = ? WHERE id = ?')
             ->execute([$newQty, inventory_status_from_quantity($newQty), $itemId]);
    }

    db()->prepare('UPDATE appointments SET supplies_deducted = 1 WHERE id = ?')->execute([$appointmentId]);
}

function restore_service_supplies(int $appointmentId, string $serviceKey): void
{
    ensure_service_supplies_table();
    ensure_appointment_deducted_column();

    $stmt = db()->prepare('SELECT supplies_deducted FROM appointments WHERE id = ?');
    $stmt->execute([$appointmentId]);
    $row = $stmt->fetch();
    if (!$row || (int) $row['supplies_deducted'] === 0) return;

    foreach (service_supplies_for($serviceKey) as $supply) {
        $itemId  = (int) $supply['item_id'];
        $restore = (int) $supply['qty_per_appointment'];
        $qStmt   = db()->prepare('SELECT quantity FROM inventory_items WHERE id = ?');
        $qStmt->execute([$itemId]);
        $newQty  = (int) $qStmt->fetchColumn() + $restore;
        db()->prepare('UPDATE inventory_items SET quantity = ?, status = ? WHERE id = ?')
             ->execute([$newQty, inventory_status_from_quantity($newQty), $itemId]);
    }

    db()->prepare('UPDATE appointments SET supplies_deducted = 0 WHERE id = ?')->execute([$appointmentId]);
}

function dashboard_stats(): array
{
    $today = date('Y-m-d');

    return [
        'clients' => (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'client'")->fetchColumn(),
        'pets' => (int) db()->query('SELECT COUNT(*) FROM pets')->fetchColumn(),
        'appointments_today' => (int) db()->query("SELECT COUNT(*) FROM appointments WHERE appointment_date = '$today'")->fetchColumn(),
        'inventory_items' => (int) db()->query('SELECT COUNT(*) FROM inventory_items')->fetchColumn(),
    ];
}
