<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    try {
        $user = find_user_by_email($email);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            flash('error', 'Invalid email or password.');
        } else {
            login_user($user);
            flash('success', 'Welcome back, ' . $user['name'] . '.');
            redirect('dashboard.php');
        }
    } catch (PDOException $e) {
        error_log('Login database error: ' . $e->getMessage());
        flash('error', 'Login is temporarily unavailable. Please check the site database setup.');
    }
}

$pageTitle = 'Login';
$activePage = 'login';
require_once __DIR__ . '/includes/header.php';
?>
<section class="auth-wrap">
    <form class="auth-card auth-card-login" method="post">
        <h1 class="auth-title-center">Login</h1>
        <a class="button button-google" href="google-login.php" style="display:flex;align-items:center;justify-content:center;" title="Continue with Google">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 48 48"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/><path fill="none" d="M0 0h48v48H0z"/></svg>
        </a>
        <div class="auth-divider"><span>or use your email</span></div>
        <label>
            Email
            <input type="email" name="email" required>
        </label>
        <label>
            Password
            <input type="password" name="password" required>
        </label>
        <a class="forgot-link" href="forgot-password.php">Forgot Password?</a>
        <div class="inline-actions">
            <button class="button" type="submit">Login</button>
            <a class="button button-secondary" href="register.php">Register</a>
        </div>
    </form>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
