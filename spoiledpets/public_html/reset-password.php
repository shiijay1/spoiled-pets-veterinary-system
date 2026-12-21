<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$token = trim($_GET['token'] ?? '');

if ($token === '') {
    flash('error', 'Invalid or missing reset token.');
    redirect('login.php');
}

$stmt = db()->prepare(
    'SELECT * FROM password_resets WHERE token = ? AND expires_at > UTC_TIMESTAMP() LIMIT 1'
);
$stmt->execute([$token]);
$reset = $stmt->fetch();

if (!$reset) {
    flash('error', 'This reset link is invalid or has expired.');
    redirect('forgot-password.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (strlen($password) < 8) {
        flash('error', 'Password must be at least 8 characters.');
    } elseif ($password !== $confirm) {
        flash('error', 'Passwords do not match.');
    } else {
        $stmt = db()->prepare('UPDATE users SET password_hash = ? WHERE email = ?');
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $reset['email']]);

        $stmt = db()->prepare('DELETE FROM password_resets WHERE token = ?');
        $stmt->execute([$token]);

        flash('success', 'Password updated. You can now log in.');
        redirect('login.php');
    }
}

$pageTitle  = 'Reset Password';
$activePage = 'login';
require_once __DIR__ . '/includes/header.php';
?>
<section class="auth-wrap">
    <form class="auth-card stack-form" method="post">
        <h1 class="auth-title-center">Reset Password</h1>
        <label>
            New Password
            <input type="password" name="password" minlength="8" required autofocus>
        </label>
        <label>
            Confirm Password
            <input type="password" name="confirm_password" minlength="8" required>
        </label>
        <button class="button" type="submit">Update Password</button>
        <a class="forgot-link" style="text-align:center;" href="login.php">Back to Login</a>
    </form>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
