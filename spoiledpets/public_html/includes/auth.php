<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

function current_user(): ?array
{
    $user = $_SESSION['user'] ?? null;
    $sessionToken = $_SESSION['user_session_token'] ?? '';

    if (!$user || $sessionToken === '') {
        return null;
    }

    ensure_user_session_token_column();
    $stmt = db()->prepare('SELECT active_session_token FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $user['id']]);
    $activeToken = $stmt->fetchColumn();

    if (!is_string($activeToken) || !hash_equals($activeToken, $sessionToken)) {
        unset($_SESSION['user'], $_SESSION['user_session_token']);
        return null;
    }

    return $user;
}

function ensure_user_session_token_column(): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $column = db()->query("SHOW COLUMNS FROM users LIKE 'active_session_token'")->fetch();
    if (!$column) {
        db()->exec('ALTER TABLE users ADD COLUMN active_session_token CHAR(64) NULL DEFAULT NULL');
    }

    $done = true;
}

function is_valid_mobile_phone(string $phone): bool
{
    return preg_match('/^09[0-9]{9}$/', $phone) === 1;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function save_booking_phone(int $userId, string $phone): bool
{
    if (!is_valid_mobile_phone($phone)) {
        return false;
    }

    db()->prepare('UPDATE users SET phone = ? WHERE id = ?')->execute([$phone, $userId]);
    if (isset($_SESSION['user']) && (int) $_SESSION['user']['id'] === $userId) {
        $_SESSION['user']['phone'] = $phone;
    }
    return true;
}

function require_login(): void
{
    if (!is_logged_in()) {
        flash('error', 'Please log in first.');
        redirect('login.php');
    }
}

function require_role(array $roles): void
{
    require_login();
    $user = current_user();

    if (!in_array($user['role'], $roles, true)) {
        flash('error', 'You do not have permission to access that page.');
        redirect('dashboard.php');
    }
}

function login_user(array $user): void
{
    ensure_user_session_token_column();
    $token = bin2hex(random_bytes(32));
    db()->prepare('UPDATE users SET active_session_token = ? WHERE id = ?')->execute([$token, (int) $user['id']]);
    session_regenerate_id(true);
    $_SESSION['user'] = $user;
    $_SESSION['user_session_token'] = $token;
}

function logout_user(): void
{
    $user = $_SESSION['user'] ?? null;
    $token = $_SESSION['user_session_token'] ?? '';
    if ($user && $token !== '') {
        ensure_user_session_token_column();
        db()->prepare('UPDATE users SET active_session_token = NULL WHERE id = ? AND active_session_token = ?')
            ->execute([(int) $user['id'], $token]);
    }
    unset($_SESSION['user']);
    unset($_SESSION['user_session_token']);
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flash_messages(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function find_user_by_email(string $email): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function google_oauth_is_configured(): bool
{
    return GOOGLE_CLIENT_ID !== ''
        && GOOGLE_CLIENT_SECRET !== ''
        && GOOGLE_REDIRECT_URI !== '';
}

function random_password_hash(): string
{
    return password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
}

function find_or_create_google_user(array $googleUser): array
{
    $email = trim((string) ($googleUser['email'] ?? ''));
    $name = trim((string) ($googleUser['name'] ?? 'Google User'));

    if ($email === '') {
        throw new RuntimeException('Google account did not provide an email address.');
    }

    $existingUser = find_user_by_email($email);

    if ($existingUser) {
        return $existingUser;
    }

    $stmt = db()->prepare('INSERT INTO users (name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, "client")');
    $stmt->execute([$name, $email, '', random_password_hash()]);

    $createdUser = find_user_by_email($email);

    if (!$createdUser) {
        throw new RuntimeException('Unable to create a new account from Google login.');
    }

    return $createdUser;
}

function sanitize(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
