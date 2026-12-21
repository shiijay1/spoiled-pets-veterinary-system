<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_login();

$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword     = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($name === '' || $email === '') {
        flash('error', 'Name and email are required.');
    } elseif ($phone !== '' && !is_valid_mobile_phone($phone)) {
        flash('error', 'Phone number must start with 09 and contain exactly 11 digits.');
    } else {
        $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $user['id']]);
        $dbUser = $stmt->fetch();

        $passwordError = '';
        if ($newPassword !== '') {
            if (!password_verify($currentPassword, $dbUser['password_hash'])) {
                $passwordError = 'Current password is incorrect.';
            } elseif (strlen($newPassword) < 6) {
                $passwordError = 'New password must be at least 6 characters.';
            } elseif ($newPassword !== $confirmPassword) {
                $passwordError = 'New passwords do not match.';
            }
        }

        if ($passwordError) {
            flash('error', $passwordError);
        } else {
            ensure_user_phone_column();
            // Save the phone number independently from other profile fields.
            db()->prepare('UPDATE users SET phone = ? WHERE id = ?')
                ->execute([$phone, (int) $user['id']]);

            if ($name !== $user['name'] || $email !== $user['email']) {
                db()->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')
                    ->execute([$name, $email, (int) $user['id']]);
            }

            if ($newPassword !== '') {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int) $user['id']]);
            }

            $user['phone'] = $phone;
            $user['name'] = $name;
            $user['email'] = $email;
            login_user($user);
            flash('success', 'Profile updated successfully.');
            redirect('profile.php');
        }
    }
}

$pageTitle  = 'Edit Profile';
$activePage = 'profile';
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div>
    <section class="panel">
        <div class="panel-header">
            <div>
                <p class="eyebrow">Account</p>
                <h1>Edit Profile</h1>
            </div>
        </div>

        <form class="stack-form" method="post" style="max-width:480px;">
            <label style="font-weight:700;font-size:0.85rem;color:var(--muted);text-transform:uppercase;letter-spacing:0.05em;">Personal Info</label>
            <input type="text" name="name" placeholder="Full name" value="<?= sanitize($user['name']) ?>" required>
            <input type="email" name="email" placeholder="Email address" value="<?= sanitize($user['email']) ?>" required>
            <input type="tel" name="phone" inputmode="numeric" pattern="09[0-9]{9}" minlength="11" maxlength="11" title="Enter 11 digits starting with 09" oninput="constrainPhoneNumber(this)" placeholder="Phone number (09XXXXXXXXX)" value="<?= sanitize($user['phone'] ?? '') ?>">

            <label style="font-weight:700;font-size:0.85rem;color:var(--muted);text-transform:uppercase;letter-spacing:0.05em;margin-top:8px;">Change Password <span style="font-weight:400;text-transform:none;letter-spacing:0;">(leave blank to keep current)</span></label>
            <input type="password" name="current_password" placeholder="Current password">
            <input type="password" name="new_password" placeholder="New password">
            <input type="password" name="confirm_password" placeholder="Confirm new password">

            <button class="button" type="submit">Save Changes</button>
        </form>
    </section>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
