<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mailer.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

function ensure_password_resets_table(): void
{
    static $done = false;
    if ($done) return;
    db()->exec('CREATE TABLE IF NOT EXISTS password_resets (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        email      VARCHAR(255) NOT NULL,
        token      VARCHAR(64) NOT NULL UNIQUE,
        expires_at DATETIME NOT NULL,
        INDEX idx_token (token),
        INDEX idx_email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $done = true;
}

$sent      = false;
$mailError = false;
$dbError   = false;
$dbMessage = 'We couldn’t process your request right now. Please try again in a moment.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    for ($attempt = 0; $attempt < 2; $attempt++) {
        try {
            ensure_password_resets_table();
            $user = find_user_by_email($email);

            if ($user) {
                $token   = bin2hex(random_bytes(32));
                $expires = gmdate('Y-m-d H:i:s', time() + 3600);

                db()->prepare('DELETE FROM password_resets WHERE email = ?')->execute([$email]);
                db()->prepare('INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)')->execute([$email, $token, $expires]);

                $resetLink = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']
                    . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/reset-password.php?token=' . $token;

                $sent = send_reset_email($user['email'], $user['name'], $resetLink);
                $mailError = !$sent;
            } else {
                // Always show sent to prevent email enumeration.
                $sent = true;
            }
            break;
        } catch (PDOException $e) {
            $mysqlError = (int) ($e->errorInfo[1] ?? 0);
            if ($attempt === 0 && in_array($mysqlError, [2006, 2013], true)) {
                db(true);
                continue;
            }
            error_log('Forgot password database error: ' . $e->getMessage());
            $dbError = true;
            if (in_array($mysqlError, [2002, 2003], true)) {
                $dbMessage = 'The database server is unavailable. Please start MySQL and try again.';
            }
            break;
        }
    }
}

$pageTitle  = 'Forgot Password';
$activePage = 'login';
require_once __DIR__ . '/includes/header.php';
?>
<section class="auth-wrap">
    <div class="auth-card">
        <h1 class="auth-title-center">Forgot Password?</h1>

        <?php if ($sent): ?>
            <p style="text-align:center;margin-bottom:1rem;">
                If that email is registered, a password reset link has been sent. Please check your inbox (and spam folder).
            </p>
            <div class="inline-actions" style="justify-content:center;">
                <a class="button button-secondary" href="login.php">Back to Login</a>
            </div>
        <?php elseif ($mailError): ?>
            <p style="text-align:center;color:#dc2626;margin-bottom:1rem;">
                Failed to send the email. Please try again or contact support.
            </p>
            <div class="inline-actions" style="justify-content:center;">
                <a class="button button-secondary" href="forgot-password.php">Try Again</a>
            </div>
        <?php elseif ($dbError): ?>
            <p style="text-align:center;color:#dc2626;margin-bottom:1rem;">
                <?= htmlspecialchars($dbMessage, ENT_QUOTES, 'UTF-8') ?>
            </p>
            <div class="inline-actions" style="justify-content:center;">
                <a class="button button-secondary" href="forgot-password.php">Try Again</a>
            </div>
        <?php else: ?>
            <p style="text-align:center;margin-bottom:1rem;">
                Enter your email to receive a password reset link.
            </p>
            <form class="stack-form" method="post">
                <label>
                    Email
                    <input type="email" name="email" required autofocus>
                </label>
                <button class="button" type="submit">Get Reset Link</button>
                <a class="forgot-link" style="text-align:center;" href="login.php">Back to Login</a>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
