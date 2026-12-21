<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mailer.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    $domain      = $email !== '' ? substr($email, strrpos($email, '@') + 1) : '';
    $validDomain = $domain !== '' && (checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A'));

    if ($name === '' || $email === '' || $phone === '' || $password === '' || $confirmPassword === '') {
        flash('error', 'Please fill in all required fields.');
    } elseif (mb_strlen($name) > 30) {
        flash('error', 'Your name must be 30 characters or fewer.');
    } elseif (!is_valid_mobile_phone($phone)) {
        flash('error', 'Phone number must start with 09 and contain exactly 11 digits.');
    } elseif (strlen($password) < 8) {
        flash('error', 'Password must be at least 8 characters.');
    } elseif ($password !== $confirmPassword) {
        flash('error', 'Passwords do not match.');
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || !$validDomain) {
        flash('error', 'That email address does not exist. Please use a real email.');
    } elseif (find_user_by_email($email)) {
        flash('error', 'That email address is already registered.');
    } else {
        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $_SESSION['reg_pending']      = [
            'name'          => $name,
            'email'         => $email,
            'phone'         => $phone,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ];
        $_SESSION['reg_otp']          = $otp;
        $_SESSION['reg_otp_expires']  = time() + 300;
        $_SESSION['reg_otp_attempts'] = 0;
        if (!send_otp_email($email, $name, $otp)) {
            unset($_SESSION['reg_pending'], $_SESSION['reg_otp'], $_SESSION['reg_otp_expires'],
                  $_SESSION['reg_otp_attempts'], $_SESSION['reg_email_sent']);
            flash('error', 'We could not send a verification email. Please check the email address and try again.');
            redirect('register.php');
        }
        $_SESSION['reg_email_sent'] = true;
        redirect('verify-register.php');
    }
}

$pageTitle = 'Register';
$activePage = 'register';
require_once __DIR__ . '/includes/header.php';
?>
<section class="auth-wrap">
    <form class="auth-card auth-card-register" method="post">
        <div class="auth-intro">
            <h1 class="auth-title-center">Create your account</h1>
            <p>Book trusted care for your pet and keep every visit in one place.</p>
        </div>
        <a class="button button-google" href="google-login.php?intent=register" style="display:flex;align-items:center;justify-content:center;" title="Sign up with Google">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 48 48"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/><path fill="none" d="M0 0h48v48H0z"/></svg>
        </a>
        <div class="auth-divider"><span>or create an account</span></div>
        <label>
            Full Name
            <input type="text" name="name" required maxlength="30" autocomplete="name" placeholder="e.g. Jamie Reyes">
        </label>
        <label>
            Email
            <input type="email" name="email" id="regEmail" required autocomplete="email" placeholder="e.g. jamie@example.com">
            <span class="field-error" id="emailError"></span>
        </label>
        <label>
            Phone
            <input type="tel" name="phone" required autocomplete="tel" inputmode="numeric" pattern="09[0-9]{9}" minlength="11" maxlength="11" title="Enter 11 digits starting with 09" oninput="constrainPhoneNumber(this)" placeholder="09XX XXX XXXX">
        </label>
        <label>
            Password
            <input type="password" name="password" id="regPassword" required minlength="8" autocomplete="new-password" placeholder="At least 8 characters">
            <span class="password-strength" id="passwordStrength">Use 8 or more characters.</span>
        </label>
        <label>
            Confirm Password
            <input type="password" name="confirm_password" id="regConfirmPassword" required minlength="8" autocomplete="new-password" placeholder="Re-enter your password">
            <span class="field-error" id="passwordMatchError"></span>
        </label>
        <div class="auth-register-actions">
            <button class="button" type="submit">Register</button>
        </div>
    </form>
</section>

<script>
(function () {
    const input  = document.getElementById('regEmail');
    const errEl  = document.getElementById('emailError');
    const btn    = document.querySelector('.auth-card-register button[type="submit"]');
    const password = document.getElementById('regPassword');
    const confirmPassword = document.getElementById('regConfirmPassword');
    const strength = document.getElementById('passwordStrength');
    const matchError = document.getElementById('passwordMatchError');
    let timer;

    function setError(msg) {
        errEl.textContent = msg;
        input.classList.toggle('input-error', !!msg);
        btn.disabled = !!msg;
    }

    input.addEventListener('input', () => {
        clearTimeout(timer);
        setError('');
        const val = input.value.trim();
        if (!val || !val.includes('@')) return;

        timer = setTimeout(async () => {
            try {
                const res  = await fetch('check-email.php?email=' + encodeURIComponent(val));
                const data = await res.json();
                if (!data.valid_domain) {
                    setError('This email address does not exist. Please use a real email.');
                } else if (data.exists) {
                    setError('This email is already registered. Try logging in instead.');
                }
            } catch {}
        }, 500);
    });

    input.addEventListener('blur', () => input.dispatchEvent(new Event('input')));

    function updatePasswordState() {
        const value = password.value;
        const score = [value.length >= 8, /[A-Z]/.test(value), /\d/.test(value), /[^A-Za-z0-9]/.test(value)].filter(Boolean).length;
        strength.textContent = !value ? 'Use 8 or more characters.' : score >= 4 ? 'Strong password' : score >= 2 ? 'Good start — add a number or symbol.' : 'Use 8 or more characters.';
        strength.className = 'password-strength ' + (score >= 4 ? 'is-strong' : score >= 2 ? 'is-medium' : '');
        const mismatch = confirmPassword.value && password.value !== confirmPassword.value;
        matchError.textContent = mismatch ? 'Passwords do not match.' : '';
        confirmPassword.classList.toggle('input-error', !!mismatch);
        btn.disabled = !!input.classList.contains('input-error') || !!mismatch;
    }

    password.addEventListener('input', updatePasswordState);
    confirmPassword.addEventListener('input', updatePasswordState);
    document.querySelector('.auth-card-register').addEventListener('submit', event => {
        updatePasswordState();
        if (password.value.length < 8 || password.value !== confirmPassword.value) event.preventDefault();
    });
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
