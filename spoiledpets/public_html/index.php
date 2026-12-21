<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pageTitle = 'Home';
$activePage = 'home';

$user = current_user();
$isClient = $user && ($user['role'] ?? '') === 'client';
$isStaff = $user && in_array($user['role'] ?? '', ['admin', 'owner', 'staff'], true);

$bookNowLink = $user ? 'appointments.php' : 'login.php';
$servicesLink = 'services.php';

require_once __DIR__ . '/includes/header.php';
?>
<section class="home-showcase">
    <div class="home-showcase-top">
        <div class="home-branding">
            <img
                class="home-logo-image"
                src="assets/images/logo.jpg"
                alt="Spoiled Pets Veterinary Clinic"
            >
            <p class="home-tagline">WE CATER TO YOUR PET NEEDS</p>
            <a class="button home-book-button" href="<?= sanitize($bookNowLink) ?>">Book Now</a>
        </div>
    </div>

    <div class="home-showcase-bottom">
        <h2 class="home-services-heading">Services we Provide</h2>
        <div class="home-service-grid">
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🪮</span>
                <span>Grooming</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">💉</span>
                <span>Vaccination</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🏥</span>
                <span>Check Up</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🦟</span>
                <span>Deworming</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🩺</span>
                <span>Ultrasound</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🐾</span>
                <span>Cesarean / Normal Delivery</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🩺</span>
                <span>Direct Fecal Smear</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🩺</span>
                <span>Low-Cost Kapon</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🐾</span>
                <span>Pet Supplies</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🩺</span>
                <span>Skin Scraping</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🩸</span>
                <span>Blood Testing</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🩺</span>
                <span>Smear Testing</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🫥</span>
                <span>Oral Prophylaxis</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🩺</span>
                <span>Consultation</span>
            </a>
            <a class="home-service-card" href="<?= sanitize($servicesLink) ?>">
                <span class="home-service-icon" aria-hidden="true">🧪</span>
                <span>Progesterone Test</span>
            </a>
        </div>

        <!-- About Us Section -->
        <div style="padding:64px 40px;max-width:1100px;margin:0 auto;">
            <h2 class="home-services-heading" style="margin-bottom:48px;">About Us</h2>

            <div class="home-about-card" style="display:grid;grid-template-columns:1fr 1fr;gap:0;align-items:stretch;min-height:380px;border-radius:20px;overflow:hidden;box-shadow:0 4px 32px rgba(46,36,29,0.08);">
                <div style="overflow:hidden;">
                    <img src="assets/images/about1.jpg" alt="Our team" style="width:100%;height:100%;object-fit:cover;display:block;">
                </div>
                <div style="background:#fff;padding:48px 44px;display:flex;flex-direction:column;justify-content:center;">
                    <h3 style="font-family:'DM Serif Display',serif;font-size:1.5rem;color:#4a2c8a;margin:0 0 16px;">🐾 Who We Are 🐾</h3>
                    <p style="font-size:0.92rem;line-height:1.8;color:#444;margin:0 0 12px;">At Spoiled Pets Veterinary Clinic, we believe that your pet is an important part of your family and deserves the opportunity to live the happiest and healthiest life possible.</p>
                    <p style="font-size:0.92rem;line-height:1.8;color:#444;margin:0 0 12px;">We have carefully selected a diverse staff of exceptionally trained veterinarians, veterinary nurses and technicians with special interests in companion animal medicine and surgery.</p>
                    <a href="about.php" class="button button-small" style="align-self:flex-start;margin-top:8px;">Learn More</a>
                </div>
            </div>

            <div class="home-about-card" style="display:grid;grid-template-columns:1fr 1fr;gap:0;align-items:stretch;min-height:340px;border-radius:20px;overflow:hidden;box-shadow:0 4px 32px rgba(46,36,29,0.08);margin-top:32px;">
                <div style="background:#fff;padding:48px 44px;display:flex;flex-direction:column;justify-content:center;">
                    <h3 style="font-family:'DM Serif Display',serif;font-size:1.5rem;color:#4a2c8a;margin:0 0 16px;">🐾 Mission and Vision 🐾</h3>
                    <p style="font-size:0.92rem;line-height:1.8;color:#444;margin:0;">We envision ourselves as the country's top veterinary health institution, a center of excellence in veterinary medicine, committed to achieving the highest standards of quality in veterinary care with the highest levels of compassion, ethics and professionalism at all times.</p>
                </div>
                <div style="overflow:hidden;">
                    <img src="assets/images/about2.jpg" alt="Our mission" style="width:100%;height:100%;object-fit:cover;display:block;">
                </div>
            </div>
        </div>

        <div class="home-branches-section" style="background:#f9f5f0;padding:48px 40px;text-align:center;">
            <h2 class="home-services-heading" style="margin-bottom:32px;">Find Us</h2>
            <div style="display:flex;justify-content:center;gap:40px;max-width:960px;margin:0 auto;">

                <a href="https://www.google.com/maps/search/?api=1&query=15+Residencia+De+Madrid+St+Phase+1+Vista+Verde+Executive+Village+Cainta+Rizal" target="_blank" rel="noopener noreferrer" style="flex:1;text-align:center;text-decoration:none;transition:opacity 0.2s;" onmouseover="this.style.opacity='.75'" onmouseout="this.style.opacity='1'">
                    <div style="font-family:'DM Serif Display',serif;font-size:1.8rem;font-style:italic;color:#2e2d2d;margin-bottom:6px;">Spoiled Pets</div>
                    <div style="font-size:0.9rem;font-weight:700;color:#2e2d2d;margin-bottom:12px;">Veterinary Clinic Vista Verde</div>
                    <div style="font-size:0.85rem;color:#3a3a3a;line-height:1.6;margin-bottom:8px;">📍 15 Residencia De Madrid Madrid St., Phase 1 Vista Verde Executive Village, Cainta Rizal</div>
                    <div style="font-size:0.85rem;color:#3a3a3a;">📞 09493562101</div>
                </a>

                <a href="https://www.google.com/maps/search/?api=1&query=27+Manila+East+Road+cor+San+Francisco+St+Angono+Rizal" target="_blank" rel="noopener noreferrer" style="flex:1;text-align:center;text-decoration:none;transition:opacity 0.2s;" onmouseover="this.style.opacity='.75'" onmouseout="this.style.opacity='1'">
                    <div style="font-family:'DM Serif Display',serif;font-size:1.8rem;font-style:italic;color:#2e2d2d;margin-bottom:6px;">Spoiled Pets</div>
                    <div style="font-size:0.9rem;font-weight:700;color:#2e2d2d;margin-bottom:12px;">Veterinary Clinic Angono</div>
                    <div style="font-size:0.85rem;color:#3a3a3a;line-height:1.6;margin-bottom:8px;">📍 27 Manila East Road, cor San Francisco St, Angono, Rizal</div>
                    <div style="font-size:0.85rem;color:#3a3a3a;">📞 09568997522</div>
                </a>

                <a href="https://www.google.com/maps/search/?api=1&query=32+Rizal+Ave+San+Isidro+Taytay+Rizal" target="_blank" rel="noopener noreferrer" style="flex:1;text-align:center;text-decoration:none;transition:opacity 0.2s;" onmouseover="this.style.opacity='.75'" onmouseout="this.style.opacity='1'">
                    <div style="font-family:'DM Serif Display',serif;font-size:1.8rem;font-style:italic;color:#2e2d2d;margin-bottom:6px;">Spoiled Pets</div>
                    <div style="font-size:0.9rem;font-weight:700;color:#2e2d2d;margin-bottom:12px;">Veterinary Clinic Taytay</div>
                    <div style="font-size:0.85rem;color:#3a3a3a;line-height:1.6;margin-bottom:8px;">📍 32 Rizal Ave San Isidro Taytay Rizal</div>
                    <div style="font-size:0.85rem;color:#3a3a3a;">📞 09218412552</div>
                </a>

            </div>
        </div>

        <footer class="home-footer">
            <div class="footer-grid">

                <!-- Brand -->
                <div class="footer-brand-col">
                    <p class="footer-brand-name">🐾 Spoiled Pets</p>
                    <p class="footer-brand-sub">Veterinary Clinic</p>
                    <p class="footer-tagline">We cater to your pet needs — trusted veterinary care across Rizal.</p>
                    <a class="footer-fb-btn" href="https://www.facebook.com/SpoiledPetsVet" target="_blank" rel="noopener noreferrer">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M24 12.073C24 5.405 18.627 0 12 0S0 5.405 0 12.073C0 18.1 4.388 23.094 10.125 24v-8.437H7.078v-3.49h3.047V9.41c0-3.025 1.791-4.697 4.533-4.697 1.312 0 2.686.236 2.686.236v2.97h-1.513c-1.491 0-1.956.93-1.956 1.884v2.27h3.328l-.532 3.49h-2.796V24C19.612 23.094 24 18.1 24 12.073z"/></svg>
                        Follow us on Facebook
                    </a>
                </div>

                <!-- Branches -->
                <div class="footer-col">
                    <h4 class="footer-col-title">Our Branches</h4>

                    <div class="footer-branch">
                        <strong>Vista Verde · Cainta</strong>
                        <p>15 Residencia De Madrid St., Phase 1 Vista Verde Executive Village, Cainta, Rizal</p>
                        <a href="tel:09493562101">📞 09493562101</a>
                    </div>

                    <div class="footer-branch">
                        <strong>Angono · Rizal</strong>
                        <p>27 Manila East Road, cor San Francisco St., Angono, Rizal</p>
                        <a href="tel:09568997522">📞 09568997522</a>
                    </div>

                    <div class="footer-branch">
                        <strong>Taytay · Rizal</strong>
                        <p>32 Rizal Ave., San Isidro, Taytay, Rizal</p>
                        <a href="tel:09218412552">📞 09218412552</a>
                    </div>
                </div>

                <!-- Services -->
                <div class="footer-col">
                    <h4 class="footer-col-title">Services</h4>
                    <ul class="footer-links-list">
                        <li>Grooming</li>
                        <li>Vaccination</li>
                        <li>Consultation</li>
                        <li>Deworming</li>
                        <li>Ultrasound</li>
                        <li>Cesarean / Delivery</li>
                        <li>Blood Testing</li>
                        <li>Oral Prophylaxis</li>
                        <li>Skin Scraping</li>
                        <li>Low-Cost Kapon</li>
                    </ul>
                </div>

                <!-- Quick Links -->
                <div class="footer-col">
                    <h4 class="footer-col-title">Quick Links</h4>
                    <ul class="footer-links-list">
                        <li><a href="index.php">Home</a></li>
                        <li><a href="about.php">About</a></li>
                        <li><a href="<?= sanitize($bookNowLink) ?>">Book Now</a></li>
                        <?php if ($user): ?>
                            <li><a href="dashboard.php">Dashboard</a></li>
                            <li><a href="appointments.php">Appointments</a></li>
                            <li><a href="notifications.php">Notifications</a></li>
                            <li><a href="profile.php">My Account</a></li>
                            <li><a href="logout.php">Log Out</a></li>
                        <?php else: ?>
                            <li><a href="login.php">Log In</a></li>
                            <li><a href="register.php">Sign Up</a></li>
                        <?php endif; ?>
                    </ul>
                </div>

            </div>

            <div class="footer-bottom">
                <p>&copy; <?= date('Y') ?> Spoiled Pets Veterinary Clinic. All rights reserved.</p>
                <a href="https://www.facebook.com/SpoiledPetsVet" target="_blank" rel="noopener noreferrer">facebook.com/SpoiledPetsVet</a>
            </div>
        </footer>
    </div>
</section>

<!-- AI Chat Widget -->
<button class="chat-fab" id="chatFab" title="Chat with us">🐾</button>

<div class="chat-window" id="chatWindow">
    <div class="chat-header">
        <div class="chat-header-avatar">🐾</div>
        <div class="chat-header-info">
            <strong>Spoiled Pets Assistant</strong>
            <span>Ask me anything!</span>
        </div>
        <button class="chat-close" id="chatClose">&times;</button>
    </div>
    <div class="chat-messages" id="chatMessages">
        <div class="chat-msg chat-msg-bot">Hi there! 👋 I'm the Spoiled Pets virtual assistant. Ask me about our services, location, booking, or clinic hours!</div>
    </div>
    <div class="chat-input-row">
        <input class="chat-input" id="chatInput" type="text" placeholder="Type a message…" autocomplete="off">
        <button class="chat-send" id="chatSend"></button>
    </div>
</div>

<script>
const fab      = document.getElementById('chatFab');
const win      = document.getElementById('chatWindow');
const closeBtn = document.getElementById('chatClose');
const messages = document.getElementById('chatMessages');
const input    = document.getElementById('chatInput');
const send     = document.getElementById('chatSend');

fab.addEventListener('click', () => win.classList.toggle('chat-open'));
closeBtn.addEventListener('click', () => win.classList.remove('chat-open'));

function addMsg(text, type) {
    const div = document.createElement('div');
    div.className = 'chat-msg chat-msg-' + type;
    div.textContent = text;
    messages.appendChild(div);
    messages.scrollTop = messages.scrollHeight;
}

function showTyping() {
    const t = document.createElement('div');
    t.className = 'chat-typing';
    t.id = 'chatTyping';
    t.innerHTML = '<span></span><span></span><span></span>';
    messages.appendChild(t);
    messages.scrollTop = messages.scrollHeight;
}

function hideTyping() {
    const t = document.getElementById('chatTyping');
    if (t) t.remove();
}

async function sendMessage() {
    const text = input.value.trim();
    if (!text) return;
    input.value = '';
    addMsg(text, 'user');
    showTyping();
    try {
        const res  = await fetch('chat.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({message: text}),
        });
        const data = await res.json();
        hideTyping();
        addMsg(data.reply, 'bot');
    } catch {
        hideTyping();
        addMsg('Sorry, something went wrong. Please try again.', 'bot');
    }
}

send.addEventListener('click', sendMessage);
input.addEventListener('keydown', e => { if (e.key === 'Enter') sendMessage(); });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
