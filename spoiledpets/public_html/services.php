<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_login();

$user = current_user();
$serviceList = services();
$serviceImages = [
    'basic_grooming'    => 'gromming.png',
    'full_grooming'     => 'gromming.png',
    'vaccination'       => 'vaccination.jpg',
    'consultation'      => 'consultation.png',
    'deworming'         => 'deworming.png',
    'ultrasound'        => 'ultrasound.png',
    'delivery'          => 'cesarean.png',
    'fecal_smear'       => 'direct_fecal_smear.png',
    'kapon'             => 'kapon.png',
    'skin_scraping'     => 'skin_scraping.png',
    'blood_testing'     => 'blood_testing.png',
    'smear_testing'     => 'smear_testing.png',
    'oral_prophylaxis'  => 'oral_prophylaxis.png',
    'progesterone_test' => 'progesterone.png',
];
seed_service_supplies();
migrate_vaccination_supply();
$allSupplies = all_service_supplies();
$suppliesByService = [];
foreach ($allSupplies as $s) {
    $suppliesByService[$s['service_key']][] = $s;
}

$pageTitle  = 'Services';
$activePage = 'services';
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="dashboard-main">
        <section class="dashboard-banner">
            <div>
                <p class="eyebrow">Services</p>
                <h1>Available pet care services</h1>
                <p class="hero-text">Browse the clinic services below and check the current prices before booking.</p>
            </div>
        </section>

        <section class="services-page-grid">
            <?php foreach ($serviceList as $key => $service): ?>
                <?php $supplies = $suppliesByService[$key] ?? []; ?>
                <?php $serviceImage = $serviceImages[$key] ?? null; ?>
                <?php $modalData = htmlspecialchars(json_encode([
                    'label'       => $service['label'],
                    'duration'    => $service['duration'],
                    'price'       => $service['price'] > 0 ? 'PHP ' . number_format((float) $service['price'], 2) : 'Price varies',
                    'size_prices' => $service['size_prices'] ?? null,
                    'description' => $service['description'],
                    'book_link'   => 'appointments.php?service=' . urlencode((string) $key),
                    'book_label'  => $service['book_label'],
                    'supplies'    => array_map(fn($s) => [
                        'name'   => $s['item_name'],
                        'qty'    => (int) $s['qty_per_appointment'],
                        'unit'   => $s['unit'],
                        'detail' => $s['unit_detail'] ?? '',
                    ], $supplies),
                ]), ENT_QUOTES); ?>
                <article class="service-price-card svc-clickable-card" onclick="openServiceModal(<?= $modalData ?>)">
                    <?php if ($serviceImage && is_file(__DIR__ . '/assets/images/services/' . $serviceImage)): ?>
                        <img
                            class="service-card-image"
                            src="assets/images/services/<?= sanitize($serviceImage) ?>"
                            alt="<?= sanitize($service['label']) ?>"
                            loading="lazy">
                    <?php endif; ?>
                    <span class="pill-muted"><?= sanitize($service['duration']) ?></span>
                    <h3><?= sanitize($service['label']) ?></h3>
                    <?php if (!empty($service['size_prices'])): ?>
                        <?php $tierAmounts = array_map('floatval', array_values($service['size_prices'])); ?>
                        <p class="service-price">PHP <?= number_format(min($tierAmounts), 2) ?> – <?= number_format(max($tierAmounts), 2) ?></p>
                    <?php elseif ($service['price'] > 0): ?>
                        <p class="service-price">PHP <?= number_format((float) $service['price'], 2) ?></p>
                    <?php else: ?>
                        <p class="service-price">Price varies</p>
                    <?php endif; ?>
                    <p class="svc-card-desc"><?= sanitize($service['description']) ?></p>
                    <div class="svc-card-actions">
                        <a class="button button-small" href="appointments.php?service=<?= urlencode((string) $key) ?>" onclick="event.stopPropagation()">
                            <?= sanitize($service['book_label']) ?>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    </div>
</section>

<!-- Service Detail Modal -->
<div class="modal-overlay" id="serviceModalOverlay" onclick="closeServiceModal(event)">
    <div class="modal-card svc-detail-card">
        <div class="modal-header">
            <div>
                <p class="eyebrow" id="svcModalDuration" style="margin:0 0 2px;"></p>
                <h2 id="svcModalName" style="margin:0;"></h2>
            </div>
            <button class="modal-close" onclick="closeServiceModal()">&times;</button>
        </div>
        <div class="svc-detail-body">
            <p class="service-price" id="svcModalPrice"></p>
            <ul class="service-size-prices svc-modal-size-prices" id="svcModalSizePrices" aria-label="Prices by pet size" hidden></ul>
            <p id="svcModalDesc" class="svc-detail-desc"></p>
            <div id="svcModalSupplies" style="display:none;">
                <p class="svc-detail-section-label">Medicines / Supplies Used</p>
                <ul class="svc-supply-items" id="svcModalSupplyRows"></ul>
            </div>
        </div>
        <div class="svc-detail-footer">
            <a class="button" id="svcModalBookBtn" href="#" style="width:100%;text-align:center;justify-content:center;">Book Now</a>
        </div>
    </div>
</div>

<style>
.svc-clickable-card {
    cursor: pointer;
    transition: box-shadow 0.18s, transform 0.18s;
}
.svc-clickable-card:hover {
    box-shadow: 0 8px 32px rgba(46,36,29,0.13);
    transform: translateY(-2px);
}

.svc-detail-card {
    max-width: 420px;
    width: calc(100% - 32px);
    overflow: visible;
}
.svc-detail-body {
    padding: 0 24px 4px;
}
.service-size-prices {
    list-style: none;
    margin: 8px 0 12px;
    padding: 0;
    display: grid;
    gap: 6px;
    color: var(--text-main, #2e241d);
    font-size: 0.88rem;
}
.service-size-prices li {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 7px 10px;
    border: 1px solid #f0ddb8;
    border-radius: 9px;
    background: #fffcf8;
}
.service-size-prices strong { color: #a96300; white-space: nowrap; }
.service-size-prices[hidden] { display: none; }
.svc-modal-size-prices { margin: -10px 0 12px; }
.svc-detail-desc {
    color: var(--text-muted);
    margin: 0 0 16px;
    font-size: 0.92rem;
    line-height: 1.55;
}
.svc-detail-section-label {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #a07020;
    margin: 0 0 8px;
}
.svc-supply-items {
    list-style: none;
    margin: 0;
    padding: 0;
    border: 1px solid #f0ddb8;
    border-radius: 10px;
    overflow: hidden;
}
.svc-supply-items li {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 14px;
    font-size: 0.88rem;
    color: #3a2800;
    border-bottom: 1px solid #f8f0e0;
    background: #fff;
}
.svc-supply-items li:nth-child(odd) { background: #fffcf8; }
.svc-supply-items li:last-child { border-bottom: none; }
.svc-supply-qty {
    font-weight: 600;
    color: #7a5200;
    white-space: nowrap;
    margin-left: 12px;
}
.svc-detail-footer {
    padding: 16px 24px 24px;
}
</style>

<script>
function openServiceModal(d) {
    document.getElementById('svcModalDuration').textContent = d.duration;
    document.getElementById('svcModalName').textContent     = d.label;
    document.getElementById('svcModalPrice').textContent    = d.price;
    const tierPrices = document.getElementById('svcModalSizePrices');
    tierPrices.replaceChildren();
    if (d.size_prices) {
        document.getElementById('svcModalPrice').hidden = true;
        tierPrices.hidden = false;
        Object.entries(d.size_prices).forEach(([size, price]) => {
            const row = document.createElement('li');
            const sizeLabel = document.createElement('span');
            const priceLabel = document.createElement('strong');
            sizeLabel.textContent = size;
            priceLabel.textContent = `PHP ${Number(price).toFixed(2)}`;
            row.append(sizeLabel, priceLabel);
            tierPrices.appendChild(row);
        });
    } else {
        document.getElementById('svcModalPrice').hidden = false;
        tierPrices.hidden = true;
    }
    document.getElementById('svcModalDesc').textContent     = d.description;
    document.getElementById('svcModalBookBtn').href         = d.book_link;
    document.getElementById('svcModalBookBtn').textContent  = d.book_label;

    const list     = document.getElementById('svcModalSupplyRows');
    const supBlock = document.getElementById('svcModalSupplies');
    list.innerHTML = '';

    if (d.supplies && d.supplies.length > 0) {
        d.supplies.forEach(s => {
            const li = document.createElement('li');
            const qtyLabel = s.detail ? s.detail : `${s.qty} ${s.unit}`;
            li.innerHTML = `<span>${s.name}</span><span class="svc-supply-qty">${qtyLabel}</span>`;
            list.appendChild(li);
        });
        supBlock.style.display = '';
    } else {
        supBlock.style.display = 'none';
    }

    document.getElementById('serviceModalOverlay').classList.add('modal-open');
}

function closeServiceModal(e) {
    if (!e || e.target === document.getElementById('serviceModalOverlay')) {
        document.getElementById('serviceModalOverlay').classList.remove('modal-open');
    }
}

document.addEventListener('keydown', e => { if (e.key === 'Escape') closeServiceModal(); });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
