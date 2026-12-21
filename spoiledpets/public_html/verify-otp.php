<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

if (empty($_SESSION['otp_code']) || empty($_SESSION['otp_google_user'])) {
    flash('error', 'No verification in progress. Please try again.');
    redirect('login.php');
}

$email   = $_SESSION['otp_google_user']['email'] ?? '';
$expired = time() > (int) ($_SESSION['otp_expires'] ?? 0);

if ($expired) {
    unset($_SESSION['otp_code'], $_SESSION['otp_expires'], $_SESSION['otp_google_user'], $_SESSION['otp_attempts']);
    flash('error', 'Your verification code has expired. Please try again.');
    redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $entered = trim($_POST['otp'] ?? '');

    $_SESSION['otp_attempts'] = (int) ($_SESSION['otp_attempts'] ?? 0) + 1;

    if ($_SESSION['otp_attempts'] > 5) {
        unset($_SESSION['otp_code'], $_SESSION['otp_expires'], $_SESSION['otp_google_user'], $_SESSION['otp_attempts']);
        flash('error', 'Too many failed attempts. Please try again.');
        redirect('login.php');
    }

    if (!hash_equals((string) $_SESSION['otp_code'], $entered)) {
        flash('error', 'Incorrect verification code. Please try again.');
        redirect('verify-otp.php');
    }

    $googleUser = $_SESSION['otp_google_user'];
    unset($_SESSION['otp_code'], $_SESSION['otp_expires'], $_SESSION['otp_google_user'], $_SESSION['otp_attempts']);

    try {
        $user = find_or_create_google_user($googleUser);
        login_user($user);
        flash('success', 'Welcome, ' . $user['name'] . '!');
        redirect('dashboard.php');
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect('login.php');
    }
}

$pageTitle  = 'Verify Email';
$activePage = 'login';
require_once __DIR__ . '/includes/header.php';
?>
<section class="auth-wrap">
    <div class="auth-card" style="max-width:420px;width:100%;">
        <div style="text-align:center;margin-bottom:24px;">
            <div style="font-size:2.4rem;margin-bottom:8px;">📧</div>
            <h1 class="auth-title-center" style="margin:0 0 8px;">Check your email</h1>
            <p style="color:var(--muted);font-size:0.92rem;margin:0;">
                We sent a 6-digit code to<br>
                <strong style="color:var(--text);"><?= sanitize($email) ?></strong>
            </p>
        </div>

        <form method="post" style="display:flex;flex-direction:column;gap:20px;">
            <label>
                Verification Code
                <input
                    type="text"
                    name="otp"
                    maxlength="6"
                    pattern="\d{6}"
                    placeholder="000000"
                    required
                    autofocus
                    autocomplete="one-time-code"
                    style="text-align:center;font-size:1.6rem;letter-spacing:0.3em;font-weight:700;">
            </label>
            <button class="button" type="submit">Verify &amp; Continue</button>
        </form>

        <p style="text-align:center;font-size:0.85rem;color:var(--muted);margin-top:20px;">
            Code expires in 5 minutes.<br>
            <a href="login.php" style="color:var(--accent-deep);">← Back to login</a>
        </p>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
