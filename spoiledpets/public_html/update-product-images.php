<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/data.php';

ensure_inventory_image_column();

$imageMap = [
    // Hygienics
    'Ketohex Shampoo'                             => 'assets/images/products/ketohex shampoo.png',
    'Ketohex Soap'                                => 'assets/images/products/ketohex soap.png',
    'Enerpro (Oral Paste)'                        => 'assets/images/products/enerpro.png',
    "Milk Delight Goat's Milk Powder"             => 'assets/images/products/milk delight.png',
    'Calcitone (Calcium Gluconate)'               => 'assets/images/products/calcitone.png',
    'Appemed Multivitamins'                       => 'assets/images/products/appemed.png',
    'Forgrow-Forte Multivitamins'                 => 'assets/images/products/forgrow forte.png',
    'Hemafervit Iron Supplement'                  => 'assets/images/products/hermafervit.png',
    'Neolin Antidiarrheal'                        => 'assets/images/products/neolin.png',

    // Medicine
    'Doxicure Doxycycline 100mL'                  => 'assets/images/products/doxicure.png',
    'ORALDOX Doxycycline Oral Paste'              => 'assets/images/products/ORALDOX.png',
    'MAROPIJECT Injection Solution'               => 'assets/images/products/maropiject.png',
    'CYCLOVET Oral Solution'                      => 'assets/images/products/cyclovet.png',
    'DERM-CARE Oral Solution'                     => 'assets/images/products/derm care.png',
    'Dectiprid For Dogs'                          => 'assets/images/products/dectiprid for dogs.png',
    'Dectiprid For Cats'                          => 'assets/images/products/dectiprid for cats.png',
    'Anthelmix Dewormer'                          => 'assets/images/products/atheimix.png',
    'Primal-Tab Enalapril'                        => 'assets/images/products/primal tab.png',
    'Meloral Oral Suspension'                     => 'assets/images/products/meloral.png',
    'Butaphan Injection'                          => 'assets/images/products/BUTAPHAN.png',

    // Pet Accessories
    'Pet Diaper Female Dog (Small)'               => 'assets/images/products/pet diaper female dog small and medium.png',
    'Pet Diaper Female Dog (Medium)'              => 'assets/images/products/pet diaper female dog small and medium.png',
    'Pet Diaper Male Dog (Small)'                 => 'assets/images/products/pet diaper male dog small and medium.png',
    'Pet Diaper Male Dog (Medium)'                => 'assets/images/products/pet diaper male dog small and medium.png',
    'Ultra Absorbent Pee Pads (50s)'              => 'assets/images/products/ultra absorbent pads.png',
    'Carbon Pet Training Pee Pads (50s)'          => 'assets/images/products/carbon pet training fee pads.png',
    'Garden-Fresh Moisturizing Shampoo 500mL'     => 'assets/images/products/garden fresh and clean moisturizing.png',
    'Tender Cleansing Conditioning Shampoo 500mL' => 'assets/images/products/tender cleansing cnditioning.png',
    'SD Pet Bed - Round Small'                    => 'assets/images/products/sd pet bed.png',
    'SD Pet Bed - Round Medium'                   => 'assets/images/products/sd pet bed.png',
    'SD Pet Bed - Round Large'                    => 'assets/images/products/sd pet bed.png',
    'SD Pet Bed - Rattan Sling Green Medium'      => 'assets/images/products/sd pet bed rattan.png',
    'SD Pet Bed - Rattan Sling White Medium'      => 'assets/images/products/sd pet bed rattan.png',
    'SD Pet Brush (Blue)'                         => 'assets/images/products/sd pet brush(blue).png',
    'SD Pet Brush (Pink)'                         => 'assets/images/products/sd pet brush(pink).png',
    'SD Latex Pet Ball Toy (Orange)'              => 'assets/images/products/sd latex pet ball toy(orange).png',
    'SD Latex Pet Ball Toy (Blue)'                => 'assets/images/products/sd latex pet ball toy(blue).png',
    'SD Stainless Pet Bowl 16cm'                  => 'assets/images/products/sd stainless pet bowl.png',
    'SD Stainless Pet Bowl 18cm'                  => 'assets/images/products/sd stainless pet bowl.png',
    'SD Stainless Pet Bowl 22cm'                  => 'assets/images/products/sd stainless pet bowl.png',
    'SD Pet Poop Bag Dispenser'                   => 'assets/images/products/sd poop bag dispenser.png',
    'SD Dog Leash (Small)'                        => 'assets/images/products/sd dog leash.png',
    'SD Dog Leash (Medium)'                       => 'assets/images/products/sd dog leash.png',
    'SD Dog Leash (Large)'                        => 'assets/images/products/sd dog leash.png',
    'SD Pet Cloth XSmall'                         => 'assets/images/products/sd pet cloth.png',
    'SD Pet Cloth Small'                          => 'assets/images/products/sd pet cloth.png',
    'SD Pet Cloth Medium'                         => 'assets/images/products/sd pet cloth.png',
    'SD Pet Cloth Large'                          => 'assets/images/products/sd pet cloth.png',
    'SD Pet Cloth XLarge'                         => 'assets/images/products/sd pet cloth.png',
];

$stmt    = db()->prepare('UPDATE inventory_items SET image_path = ? WHERE item_name = ?');
$results = [];

foreach ($imageMap as $name => $path) {
    $stmt->execute([$path, $name]);
    $results[] = ['name' => $name, 'path' => $path, 'updated' => $stmt->rowCount() > 0];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Update Product Images</title>
    <style>
        body { font-family: Segoe UI, Arial, sans-serif; background: #fffaf4; color: #2e241d; padding: 32px; max-width: 900px; margin: 0 auto; }
        h1   { font-size: 1.5rem; margin-bottom: 4px; }
        p.sub { color: #756150; margin: 4px 0 24px; }
        table { width: 100%; border-collapse: collapse; background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 2px 8px #d1c4b820; }
        th, td { text-align: left; padding: 10px 14px; font-size: 0.88rem; border-bottom: 1px solid #f0e8d8; }
        th { background: #fdf4e7; color: #d97f00; font-weight: 700; font-size: 0.78rem; letter-spacing: 0.5px; text-transform: uppercase; }
        tr:last-child td { border-bottom: none; }
        .ok   { color: #15803d; font-weight: 600; }
        .miss { color: #b45309; font-weight: 600; }
        .path { color: #64748b; font-size: 0.8rem; }
        .back { display:inline-block; margin-top:24px; padding:10px 20px; background:#2e241d; color:white; border-radius:8px; text-decoration:none; font-weight:600; font-size:0.9rem; }
        .back:hover { background:#45352a; }
        .summary { display:flex; gap:12px; margin-bottom:20px; }
        .pill { padding:5px 14px; border-radius:999px; font-size:0.82rem; font-weight:600; }
        .pill-green { background:#f0fff4; color:#15803d; border:1px solid #86efac; }
        .pill-yellow { background:#fffbeb; color:#b45309; border:1px solid #fcd34d; }
    </style>
</head>
<body>
    <h1>Product Image Updater</h1>
    <p class="sub">Sets the correct image path for each inventory item. Safe to run again.</p>

    <?php
    $updated = count(array_filter($results, fn($r) => $r['updated']));
    $skipped = count($results) - $updated;
    ?>
    <div class="summary">
        <span class="pill pill-green"><?= $updated ?> updated</span>
        <span class="pill pill-yellow"><?= $skipped ?> not found in DB (item may not exist yet)</span>
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Item Name</th>
                <th>Image File</th>
                <th>Result</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($results as $i => $r): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td><?= htmlspecialchars($r['name'], ENT_QUOTES) ?></td>
                    <td class="path"><?= htmlspecialchars(basename($r['path']), ENT_QUOTES) ?></td>
                    <td><?= $r['updated']
                        ? '<span class="ok">&#10003; Updated</span>'
                        : '<span class="miss">&#8212; Not found</span>' ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <a class="back" href="dashboard.php">&#8592; Go to Dashboard</a>
</body>
</html>
