<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
$pageTitle  = 'About Us';
$activePage = 'about';
require_once __DIR__ . '/includes/header.php';
?>

<div class="about-page" style="display:flex;flex-direction:column;gap:40px;padding:40px 0;">

    <!-- Section 1: Who We Are -->
    <section class="about-section about-section-light" style="display:grid;grid-template-columns:1fr 1fr;grid-template-areas:'img txt';align-items:stretch;min-height:420px;">
        <div class="about-img-side" style="grid-area:img;overflow:hidden;min-height:420px;">
            <img src="assets/images/about1.jpg" alt="Our team" style="width:100%;height:100%;object-fit:cover;display:block;">
        </div>
        <div class="about-text-side" style="grid-area:txt;padding:52px 48px;display:flex;flex-direction:column;justify-content:center;">
            <h2 class="about-sec-heading">🐾 Who We Are 🐾</h2>
            <p>At Spoiled Pets Veterinary Clinic, we believe that your pet is an important part of your family and therefore deserves the opportunity to live the happiest and healthiest life possible.</p>
            <p>To provide them the finest in health care, we have carefully selected a diverse staff of exceptionally trained veterinarians, veterinary nurses and technicians, each with special interests and continuing education in companion animal medicine and surgery.</p>
            <p>Teamwork combined with state-of-the-art facilities allows us to provide excellent preventive pet care as well as handle even the most complicated cases, which makes us singularly unique in our profession.</p>
            <p>And since we are all pet owners ourselves, when you bring your pets to Spoiled Pets, you can be sure that they are getting the highest level of care, dedication and compassion — the same that we give our own.</p>
        </div>
    </section>

    <!-- Section 2: Mission and Vision -->
    <section class="about-section about-section-light" style="display:grid;grid-template-columns:1fr 1fr;grid-template-areas:'txt img';align-items:stretch;min-height:420px;">
        <div class="about-text-side" style="grid-area:txt;padding:52px 48px;display:flex;flex-direction:column;justify-content:center;">
            <h2 class="about-sec-heading">🐾 Mission and Vision 🐾</h2>
            <p>We at Spoiled Pets envision ourselves as the country's top veterinary health institution, a center of excellence in veterinary medicine, and commit ourselves to the mission of achieving the highest standards of quality in veterinary care by delivering exceptional patient treatment and customer service with the highest levels of compassion, ethics and professionalism at all times.</p>
        </div>
        <div class="about-img-side" style="grid-area:img;overflow:hidden;min-height:420px;">
            <img src="assets/images/about2.jpg" alt="Our mission" style="width:100%;height:100%;object-fit:cover;display:block;">
        </div>
    </section>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
