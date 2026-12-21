<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mailer.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

if (empty($_SESSION['reg_otp']) || empty($_SESSION['reg_pending'])) {
    flash('error', 'No registration in progress. Please fill in the form first.');
    redirect('register.php');
}

$email   = $_SESSION['reg_pending']['email'] ?? '';
$name    = $_SESSION['reg_pending']['name']  ?? '';
$expired = time() > (int) ($_SESSION['reg_otp_expires'] ?? 0);

// Resend OTP
if (isset($_GET['resend'])) {
    $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $_SESSION['reg_otp']          = $otp;
    $_SESSION['reg_otp_expires']  = time() + 300;
    $_SESSION['reg_otp_attempts'] = 0;
    if (!send_otp_email($email, $name, $otp)) {
        unset($_SESSION['reg_pending'], $_SESSION['reg_otp'], $_SESSION['reg_otp_expires'],
              $_SESSION['reg_otp_attempts'], $_SESSION['reg_email_sent']);
        flash('error', 'We could not send a verification email. Please register again.');
        redirect('register.php');
    }
    $_SESSION['reg_email_sent'] = true;
    redirect('verify-register.php');
}

if ($expired) {
    unset($_SESSION['reg_pending'], $_SESSION['reg_otp'], $_SESSION['reg_otp_expires'],
          $_SESSION['reg_otp_attempts'], $_SESSION['reg_email_sent']);
    flash('error', 'Your verification code has expired. Please register again.');
    redirect('register.php');
}

$otpError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $entered = trim($_POST['otp'] ?? '');
    $_SESSION['reg_otp_attempts'] = (int) ($_SESSION['reg_otp_attempts'] ?? 0) + 1;

    if ($_SESSION['reg_otp_attempts'] > 5) {
        unset($_SESSION['reg_pending'], $_SESSION['reg_otp'], $_SESSION['reg_otp_expires'],
              $_SESSION['reg_otp_attempts'], $_SESSION['reg_email_sent']);
        flash('error', 'Too many failed attempts. Please register again.');
        redirect('register.php');
    }

    if (!hash_equals((string) $_SESSION['reg_otp'], $entered)) {
        $otpError = 'Incorrect code. ' . (5 - $_SESSION['reg_otp_attempts']) . ' attempt(s) remaining.';
    } else {
        $pending = $_SESSION['reg_pending'];
        unset($_SESSION['reg_pending'], $_SESSION['reg_otp'], $_SESSION['reg_otp_expires'],
              $_SESSION['reg_otp_attempts'], $_SESSION['reg_email_sent']);

        $stmt = db()->prepare('INSERT INTO users (name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, "client")');
        $stmt->execute([$pending['name'], $pending['email'], $pending['phone'], $pending['password_hash']]);

        $user = find_user_by_email($pending['email']);
        login_user($user);
        flash('success', 'Welcome, ' . $user['name'] . '! Your account has been created.');
        redirect('dashboard.php');
    }
}

$pageTitle  = 'Verify Email';
$activePage = 'verify-register';
require_once __DIR__ . '/includes/header.php';
?>
<style>
.vr-wrap {
    min-height: calc(100vh - 120px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 16px;
    background: var(--bg, #fffaf4);
}
.vr-card {
    width: 100%;
    max-width: 400px;
    display: flex;
    flex-direction: column;
    align-items: center;
}
.vr-alert {
    width: 100%;
    background: rgba(200,50,50,0.07);
    border: 1px solid rgba(200,50,50,0.25);
    color: #b94040;
    border-radius: 12px;
    padding: 11px 16px;
    font-size: 0.87rem;
    text-align: center;
    margin-bottom: 20px;
}
.vr-title {
    color: var(--text, #2e241d);
    font-size: 2rem;
    font-weight: 700;
    margin: 0 0 14px;
    text-align: center;
    font-family: inherit;
}
.vr-sub {
    color: var(--muted, #756150);
    font-size: 0.93rem;
    text-align: center;
    margin: 0 0 32px;
    line-height: 1.65;
}
.vr-sub strong {
    color: var(--text, #2e241d);
    font-weight: 600;
}
.vr-form {
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: 14px;
    margin-bottom: 18px;
}
.vr-field {
    position: relative;
    width: 100%;
}
.vr-label {
    position: absolute;
    top: -9px;
    left: 18px;
    background: var(--bg, #fffaf4);
    padding: 0 5px;
    font-size: 0.77rem;
    color: var(--accent, #d97f00);
    font-weight: 600;
    letter-spacing: 0.01em;
}
.vr-input {
    width: 100%;
    box-sizing: border-box;
    background: #fff;
    border: 1.5px solid var(--accent, #d97f00);
    border-radius: 50px;
    color: var(--text, #2e241d);
    font-size: 1rem;
    padding: 15px 22px;
    outline: none;
    transition: border-color 0.2s, box-shadow 0.2s;
    font-family: inherit;
}
.vr-input:focus {
    border-color: #b86800;
    box-shadow: 0 0 0 3px rgba(217,127,0,0.12);
}
.vr-btn-continue {
    width: 100%;
    background: var(--accent, #d97f00);
    color: #fff;
    border: none;
    border-radius: 50px;
    font-size: 1rem;
    font-weight: 700;
    padding: 15px;
    cursor: pointer;
    transition: background 0.2s;
    font-family: inherit;
}
.vr-btn-continue:hover {
    background: #b86800;
}
.vr-resend {
    color: var(--accent, #d97f00);
    font-size: 0.92rem;
    text-decoration: none;
    margin-bottom: 22px;
    display: block;
    text-align: center;
    font-weight: 600;
}
.vr-resend:hover {
    text-decoration: underline;
    color: #b86800;
}
.vr-divider {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 14px;
    color: var(--muted, #756150);
    font-size: 0.8rem;
    font-weight: 600;
    letter-spacing: 0.08em;
    margin-bottom: 22px;
}
.vr-divider::before,
.vr-divider::after {
    content: '';
    flex: 1;
    height: 1px;
    background: #e8d9c4;
}
.vr-btn-password {
    display: block;
    width: 100%;
    box-sizing: border-box;
    text-align: center;
    background: transparent;
    color: var(--text, #2e241d);
    border: 1.5px solid #c5b09a;
    border-radius: 50px;
    font-size: 1rem;
    font-weight: 500;
    padding: 14px;
    text-decoration: none;
    margin-bottom: 32px;
    transition: border-color 0.2s, background 0.2s;
    font-family: inherit;
}
.vr-btn-password:hover {
    border-color: var(--accent, #d97f00);
    background: rgba(217,127,0,0.05);
    color: var(--accent, #d97f00);
}
.vr-legal {
    color: var(--muted, #756150);
    font-size: 0.8rem;
    text-align: center;
}
.vr-legal a {
    color: var(--muted, #756150);
    text-decoration: underline;
}
.vr-legal a:hover {
    color: var(--accent, #d97f00);
}
</style>

<section class="vr-wrap">
    <div class="vr-card">

        <?php if ($otpError): ?>
            <div class="vr-alert"><?= sanitize($otpError) ?></div>
        <?php endif; ?>

        <h1 class="vr-title">Check your inbox</h1>
        <p class="vr-sub">
            Enter the verification code we just sent to<br>
            <strong><?= sanitize($email) ?></strong>
        </p>

        <form method="post" class="vr-form">
            <div class="vr-field">
                <span class="vr-label">Code</span>
                <input
                    class="vr-input"
                    type="text"
                    name="otp"
                    maxlength="6"
                    pattern="\d{6}"
                    required
                    autofocus
                    autocomplete="one-time-code"
                    inputmode="numeric">
            </div>
            <button class="vr-btn-continue" type="submit">Continue</button>
        </form>

        <a class="vr-resend" href="verify-register.php?resend=1">Resend email</a>

        <div class="vr-divider"><span>OR</span></div>

        <a class="vr-btn-password" href="register.php">Continue with password</a>

        <p class="vr-legal">
            <a href="#">Terms of Use</a> &nbsp;|&nbsp; <a href="#">Privacy Policy</a>
        </p>

    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
