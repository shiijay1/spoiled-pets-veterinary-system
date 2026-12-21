<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/data.php';

// Ensure columns exist before seeding
ensure_inventory_archived_column();
ensure_inventory_image_column();
ensure_inventory_description_column();

$products = [
    // Category: Hygienics
    ['category' => 'Hygienics', 'item_name' => 'Ketohex Shampoo',                 'unit' => 'bottle', 'quantity' => 10, 'description' => 'Antifungal and antibacterial medicated shampoo for dogs and cats. Effective against skin infections caused by fungi and bacteria.'],
    ['category' => 'Hygienics', 'item_name' => 'Ketohex Soap',                    'unit' => 'bar',    'quantity' => 10, 'description' => 'Medicated soap with ketoconazole for treatment of fungal and bacterial skin infections in pets.'],
    ['category' => 'Hygienics', 'item_name' => 'Ecto-Guard Pet Soap',             'unit' => 'bar',    'quantity' => 10, 'description' => 'Antiparasitic soap formulated to control and eliminate ectoparasites such as fleas and ticks.'],
    ['category' => 'Hygienics', 'item_name' => 'Enerpro (Oral Paste)',            'unit' => 'tube',   'quantity' => 10, 'description' => 'Energy-boosting oral paste supplement that supports recovery and overall vitality in pets.'],
    ['category' => 'Hygienics', 'item_name' => "Milk Delight Goat's Milk Powder", 'unit' => 'pack',   'quantity' => 10, 'description' => "Nutritional goat's milk powder supplement ideal for puppies, kittens, and pets needing extra nourishment."],
    ['category' => 'Hygienics', 'item_name' => 'Calcitone (Calcium Gluconate)',   'unit' => 'bottle', 'quantity' => 10, 'description' => 'Calcium gluconate supplement that supports healthy bones, teeth, and muscle function in growing and adult pets.'],
    ['category' => 'Hygienics', 'item_name' => 'Appemed Multivitamins',           'unit' => 'bottle', 'quantity' => 10, 'description' => 'Complete daily multivitamin formula providing essential vitamins and minerals to support overall pet health.'],
    ['category' => 'Hygienics', 'item_name' => 'Forgrow-Forte Multivitamins',    'unit' => 'bottle', 'quantity' => 10, 'description' => 'Fortified multivitamin supplement formulated to support growth, development, and immune function in pets.'],
    ['category' => 'Hygienics', 'item_name' => 'Hemafervit Iron Supplement',     'unit' => 'bottle', 'quantity' => 10, 'description' => 'Iron supplement for pets to help prevent and treat anemia, supporting healthy red blood cell production.'],
    ['category' => 'Hygienics', 'item_name' => 'Neolin Antidiarrheal',           'unit' => 'bottle', 'quantity' => 10, 'description' => 'Antidiarrheal solution that provides fast relief from diarrhea and supports digestive health in pets.'],

    // Category: Medicine
    ['category' => 'Medicine', 'item_name' => 'Tetra-Tab Doxycycline 50mg',      'unit' => 'tablet', 'quantity' => 50, 'description' => 'Broad-spectrum antibiotic tablet used to treat bacterial infections including respiratory, urinary tract, and tick-borne diseases.'],
    ['category' => 'Medicine', 'item_name' => 'Doxicure Doxycycline 100mL',      'unit' => 'bottle', 'quantity' => 10, 'description' => 'Liquid doxycycline antibiotic solution for easy oral administration in pets with bacterial infections.'],
    ['category' => 'Medicine', 'item_name' => 'ORALDOX Doxycycline Oral Paste',  'unit' => 'tube',   'quantity' => 10, 'description' => 'Doxycycline antibiotic in convenient oral paste form for precise dosing and easy administration to pets.'],
    ['category' => 'Medicine', 'item_name' => 'MAROPIJECT Injection Solution',   'unit' => 'vial',   'quantity' => 10, 'description' => 'Injectable antiemetic solution used to control nausea and vomiting in dogs and cats.'],
    ['category' => 'Medicine', 'item_name' => 'CYCLOVET Oral Solution',          'unit' => 'bottle', 'quantity' => 10, 'description' => 'Antifungal oral solution for veterinary use, effective against systemic and superficial fungal infections.'],
    ['category' => 'Medicine', 'item_name' => 'DERM-CARE Oral Solution',         'unit' => 'bottle', 'quantity' => 10, 'description' => 'Oral dermatological solution that supports skin health from the inside, helping manage chronic skin conditions.'],
    ['category' => 'Medicine', 'item_name' => 'Dectiprid For Dogs',              'unit' => 'vial',   'quantity' => 10, 'description' => 'Antiparasitic treatment specifically formulated for dogs to eliminate fleas, ticks, and other external parasites.'],
    ['category' => 'Medicine', 'item_name' => 'Dectiprid For Cats',              'unit' => 'vial',   'quantity' => 10, 'description' => 'Antiparasitic treatment specifically formulated for cats to safely eliminate external parasites.'],
    ['category' => 'Medicine', 'item_name' => 'Anthelmix Dewormer',              'unit' => 'tablet', 'quantity' => 50, 'description' => 'Broad-spectrum deworming tablet effective against roundworms, hookworms, whipworms, and tapeworms in pets.', 'image' => 'assets/images/anthelmix-dewormer.jpg'],
    ['category' => 'Medicine', 'item_name' => 'Primal-Tab Enalapril',            'unit' => 'tablet', 'quantity' => 50, 'description' => 'ACE inhibitor tablet used to manage heart disease and high blood pressure in dogs and cats.'],
    ['category' => 'Medicine', 'item_name' => 'Meloral Oral Suspension',         'unit' => 'bottle', 'quantity' => 10, 'description' => 'Anti-inflammatory oral suspension that helps relieve pain, inflammation, and fever in pets.'],
    ['category' => 'Medicine', 'item_name' => 'Butaphan Injection',              'unit' => 'bottle', 'quantity' => 10, 'description' => 'Antispasmodic injectable solution used to relieve abdominal pain and smooth muscle spasms in pets.'],

    // Category: Pet Accessories
    ['category' => 'Pet Accessories', 'item_name' => 'Pet Diaper Female Dog (Small)',               'unit' => 'pack',   'quantity' => 10, 'description' => 'Disposable diapers designed for female dogs in heat or with incontinence issues. Small size fits dogs up to 5 kg.'],
    ['category' => 'Pet Accessories', 'item_name' => 'Pet Diaper Female Dog (Medium)',              'unit' => 'pack',   'quantity' => 10, 'description' => 'Disposable diapers designed for female dogs in heat or with incontinence issues. Medium size fits dogs 5–10 kg.'],
    ['category' => 'Pet Accessories', 'item_name' => 'Pet Diaper Male Dog (Small)',                 'unit' => 'pack',   'quantity' => 10, 'description' => 'Wrap-style disposable diapers for male dogs with incontinence or marking behavior. Small size.'],
    ['category' => 'Pet Accessories', 'item_name' => 'Pet Diaper Male Dog (Medium)',                'unit' => 'pack',   'quantity' => 10, 'description' => 'Wrap-style disposable diapers for male dogs with incontinence or marking behavior. Medium size.'],
    ['category' => 'Pet Accessories', 'item_name' => 'Ultra Absorbent Pee Pads (50s)',              'unit' => 'pack',   'quantity' => 10, 'description' => 'Highly absorbent training pads with leak-proof backing. Ideal for puppy potty training. 50 pads per pack.'],
    ['category' => 'Pet Accessories', 'item_name' => 'Carbon Pet Training Pee Pads (50s)',          'unit' => 'pack',   'quantity' => 10, 'description' => 'Activated carbon pee pads that neutralize odors while absorbing moisture. 50 pads per pack.'],
    ['category' => 'Pet Accessories', 'item_name' => 'Garden-Fresh Moisturizing Shampoo 500mL',    'unit' => 'bottle', 'quantity' => 10, 'description' => 'Moisturizing pet shampoo with a fresh garden fragrance. Gentle formula suitable for regular bathing.'],
    ['category' => 'Pet Accessories', 'item_name' => 'Tender Cleansing Conditioning Shampoo 500mL','unit' => 'bottle', 'quantity' => 10, 'description' => 'Gentle 2-in-1 cleansing and conditioning shampoo that leaves the coat soft, clean, and manageable.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Bed - Round Small',                   'unit' => 'pcs',    'quantity' => 5,  'description' => 'Soft, plush round pet bed providing a cozy resting spot. Small size ideal for cats and small dog breeds.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Bed - Round Medium',                  'unit' => 'pcs',    'quantity' => 5,  'description' => 'Soft, plush round pet bed with cushioned walls for comfort. Medium size fits most small to medium breeds.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Bed - Round Large',                   'unit' => 'pcs',    'quantity' => 5,  'description' => 'Spacious soft round pet bed for large dog breeds. Durable and machine-washable for easy care.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Bed - Rattan Sling Green Medium',     'unit' => 'pcs',    'quantity' => 5,  'description' => 'Stylish rattan sling pet bed in green. Elevated design promotes airflow and comfort for medium-sized pets.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Bed - Rattan Sling White Medium',     'unit' => 'pcs',    'quantity' => 5,  'description' => 'Stylish rattan sling pet bed in white. Elevated design promotes airflow and comfort for medium-sized pets.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Brush (Blue)',                        'unit' => 'pcs',    'quantity' => 10, 'description' => 'Ergonomic grooming brush in blue for detangling and smoothing pet fur. Suitable for short and long coats.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Brush (Pink)',                        'unit' => 'pcs',    'quantity' => 10, 'description' => 'Ergonomic grooming brush in pink for detangling and smoothing pet fur. Suitable for short and long coats.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Latex Pet Ball Toy (Orange)',             'unit' => 'pcs',    'quantity' => 10, 'description' => 'Durable natural latex ball toy in orange. Squeaky and bouncy design keeps pets engaged during play.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Latex Pet Ball Toy (Blue)',               'unit' => 'pcs',    'quantity' => 10, 'description' => 'Durable natural latex ball toy in blue. Squeaky and bouncy design keeps pets engaged during play.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Stainless Pet Bowl 16cm',                 'unit' => 'pcs',    'quantity' => 10, 'description' => 'Stainless steel feeding bowl with non-slip base. 16 cm diameter, ideal for cats and small dog breeds.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Stainless Pet Bowl 18cm',                 'unit' => 'pcs',    'quantity' => 10, 'description' => 'Stainless steel feeding bowl with non-slip base. 18 cm diameter, suitable for medium-sized pets.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Stainless Pet Bowl 22cm',                 'unit' => 'pcs',    'quantity' => 10, 'description' => 'Stainless steel feeding bowl with non-slip base. 22 cm diameter, ideal for large dog breeds.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Poop Bag Dispenser',                  'unit' => 'pcs',    'quantity' => 10, 'description' => 'Compact clip-on poop bag dispenser for easy attachment to leashes. Includes starter roll of bags.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Dog Leash (Small)',                       'unit' => 'pcs',    'quantity' => 10, 'description' => 'Durable nylon dog leash for small breeds. Comfortable grip handle with secure metal clip.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Dog Leash (Medium)',                      'unit' => 'pcs',    'quantity' => 10, 'description' => 'Durable nylon dog leash for medium breeds. Comfortable grip handle with secure metal clip.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Dog Leash (Large)',                       'unit' => 'pcs',    'quantity' => 10, 'description' => 'Heavy-duty nylon dog leash for large breeds. Reinforced handle and heavy-gauge metal clip for strength.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Cloth XSmall',                        'unit' => 'pcs',    'quantity' => 10, 'description' => 'Comfortable and cute pet clothing for extra small breeds. Soft fabric for easy wear and all-day comfort.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Cloth Small',                         'unit' => 'pcs',    'quantity' => 10, 'description' => 'Comfortable and cute pet clothing for small breeds. Soft fabric for easy wear and all-day comfort.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Cloth Medium',                        'unit' => 'pcs',    'quantity' => 10, 'description' => 'Comfortable and cute pet clothing for medium breeds. Soft fabric for easy wear and all-day comfort.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Cloth Large',                         'unit' => 'pcs',    'quantity' => 10, 'description' => 'Comfortable and cute pet clothing for large breeds. Soft fabric for easy wear and all-day comfort.'],
    ['category' => 'Pet Accessories', 'item_name' => 'SD Pet Cloth XLarge',                        'unit' => 'pcs',    'quantity' => 10, 'description' => 'Comfortable and cute pet clothing for extra large breeds. Soft fabric for easy wear and all-day comfort.'],
];

$checkStmt  = db()->prepare('SELECT COUNT(*) FROM inventory_items WHERE item_name = ?');
$insertStmt = db()->prepare(
    'INSERT INTO inventory_items (category, item_name, unit, quantity, description, image_path, is_archived)
     VALUES (?, ?, ?, ?, ?, ?, 0)'
);
$updateDescStmt = db()->prepare(
    'UPDATE inventory_items SET description = ? WHERE item_name = ? AND (description IS NULL OR description = "")'
);
$updateImageStmt = db()->prepare(
    'UPDATE inventory_items SET image_path = ? WHERE item_name = ? AND (image_path IS NULL OR image_path = "")'
);

$inserted = 0;
$updated  = 0;
$skipped  = 0;
$results  = [];

foreach ($products as $product) {
    $checkStmt->execute([$product['item_name']]);
    $exists = (int) $checkStmt->fetchColumn();

    if ($exists > 0) {
        $descUpdated  = false;
        $imageUpdated = false;
        $updateDescStmt->execute([$product['description'], $product['item_name']]);
        if ($updateDescStmt->rowCount() > 0) {
            $descUpdated = true;
        }
        if (!empty($product['image'])) {
            $updateImageStmt->execute([$product['image'], $product['item_name']]);
            if ($updateImageStmt->rowCount() > 0) {
                $imageUpdated = true;
            }
        }
        if ($descUpdated || $imageUpdated) {
            $updated++;
            $results[] = ['status' => 'updated', 'name' => $product['item_name'], 'category' => $product['category']];
        } else {
            $skipped++;
            $results[] = ['status' => 'skipped', 'name' => $product['item_name'], 'category' => $product['category']];
        }
        continue;
    }

    $insertStmt->execute([
        $product['category'],
        $product['item_name'],
        $product['unit'],
        $product['quantity'],
        $product['description'],
        $product['image'] ?? null,
    ]);
    $inserted++;
    $results[] = ['status' => 'inserted', 'name' => $product['item_name'], 'category' => $product['category']];
}

// Compute status for display
function stockStatus(int $qty): string
{
    if ($qty <= 0)  return 'Out of Stock';
    if ($qty <= 5)  return 'Low Stock';
    return 'In Stock';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Seed Inventory</title>
    <style>
        body { font-family: Segoe UI, Arial, sans-serif; background: #fffaf4; color: #2e241d; padding: 32px; max-width: 860px; margin: 0 auto; }
        h1   { font-size: 1.5rem; margin-bottom: 4px; }
        .summary { display: flex; gap: 16px; margin: 16px 0 24px; }
        .pill { padding: 6px 16px; border-radius: 999px; font-size: 0.85rem; font-weight: 600; }
        .pill-green  { background: #f0fff4; color: #15803d; border: 1px solid #86efac; }
        .pill-blue   { background: #eff6ff; color: #1d4ed8; border: 1px solid #93c5fd; }
        .pill-muted  { background: #f3ede6; color: #756150; border: 1px solid #ead9c2; }
        table { width: 100%; border-collapse: collapse; background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 2px 8px #d1c4b820; }
        th, td { text-align: left; padding: 10px 14px; font-size: 0.9rem; border-bottom: 1px solid #f0e8d8; }
        th { background: #fdf4e7; color: #d97f00; font-weight: 700; font-size: 0.8rem; letter-spacing: 0.5px; text-transform: uppercase; }
        tr:last-child td { border-bottom: none; }
        .badge-ok     { color: #15803d; font-weight: 600; }
        .badge-update { color: #1d4ed8; font-weight: 600; }
        .badge-skip   { color: #a16207; font-weight: 600; }
        .back-link { display: inline-block; margin-top: 24px; padding: 10px 20px; background: #2e241d; color: white; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 0.9rem; }
        .back-link:hover { background: #45352a; }
    </style>
</head>
<body>
    <h1>Inventory Seeder — Special Delight Products</h1>
    <p style="color:#756150; margin-top:4px;">Safe to run multiple times. Existing items get their description filled in if missing.</p>

    <div class="summary">
        <span class="pill pill-green"><?= $inserted ?> inserted</span>
        <span class="pill pill-blue"><?= $updated ?> descriptions updated</span>
        <span class="pill pill-muted"><?= $skipped ?> skipped (already have description)</span>
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Item Name</th>
                <th>Category</th>
                <th>Result</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($results as $i => $row): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td><?= htmlspecialchars($row['name'], ENT_QUOTES) ?></td>
                    <td><?= htmlspecialchars($row['category'], ENT_QUOTES) ?></td>
                    <td>
                        <?php if ($row['status'] === 'inserted'): ?>
                            <span class="badge-ok">&#10003; Inserted</span>
                        <?php elseif ($row['status'] === 'updated'): ?>
                            <span class="badge-update">&#8635; Description added</span>
                        <?php else: ?>
                            <span class="badge-skip">&#8212; Skipped</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <a class="back-link" href="inventory.php">&larr; Back to Inventory</a>
</body>
</html>
