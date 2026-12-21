<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mailer.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

if (!google_oauth_is_configured()) {
    flash('error', 'Google login is not configured. Add the Google OAuth credentials to the local .env file.');
    redirect('login.php');
}

$state = $_GET['state'] ?? '';
$expectedState = $_SESSION['google_oauth_state'] ?? '';
$oauthIntent = $_SESSION['google_oauth_intent'] ?? 'login';

unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_intent']);

if ($state === '' || $expectedState === '' || !hash_equals($expectedState, $state)) {
    flash('error', 'Google login could not be verified. Please try again.');
    redirect('login.php');
}

$code = $_GET['code'] ?? '';

if ($code === '') {
    flash('error', 'Google login was cancelled or did not return an authorization code.');
    redirect('login.php');
}

$tokenResponse = fetch_google_token($code);

if (!isset($tokenResponse['access_token'])) {
    flash('error', 'Unable to complete Google login. Please check your Google app settings.');
    redirect('login.php');
}

$googleUser = fetch_google_user($tokenResponse['access_token']);

if (!isset($googleUser['email'])) {
    flash('error', 'Google login did not return a usable profile.');
    redirect('login.php');
}

$existingUser = find_user_by_email($googleUser['email']);

if ($existingUser) {
    if ($oauthIntent === 'register') {
        flash('error', 'This Google account is already registered. Please log in instead.');
        redirect('register.php');
    }
    // Existing account — log in directly, no OTP needed
    login_user($existingUser);
    flash('success', 'Welcome back, ' . $existingUser['name'] . '!');
    redirect('dashboard.php');
}

// New account — send OTP before registering
$otp     = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
$expires = time() + 300;

$_SESSION['otp_code']        = $otp;
$_SESSION['otp_expires']     = $expires;
$_SESSION['otp_google_user'] = $googleUser;
$_SESSION['otp_attempts']    = 0;

$toEmail = $googleUser['email'];
$toName  = $googleUser['name'] ?? 'there';

$sent = send_otp_email($toEmail, $toName, $otp);

if (!$sent) {
    unset($_SESSION['otp_code'], $_SESSION['otp_expires'], $_SESSION['otp_google_user'], $_SESSION['otp_attempts']);
    flash('error', 'Could not send verification email. Check your Gmail App Password in config.php.');
    redirect('login.php');
}

flash('info', 'A 6-digit verification code was sent to ' . $toEmail . '. Please enter it below.');
redirect('verify-otp.php');

function fetch_google_token(string $code): array
{
    $payload = http_build_query([
        'code' => $code,
        'client_id' => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri' => GOOGLE_REDIRECT_URI,
        'grant_type' => 'authorization_code',
    ]);

    return google_http_request(
        'https://oauth2.googleapis.com/token',
        [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $payload,
        ]
    );
}

function fetch_google_user(string $accessToken): array
{
    return google_http_request(
        'https://openidconnect.googleapis.com/v1/userinfo',
        [
            'method' => 'GET',
            'header' => "Authorization: Bearer {$accessToken}\r\n",
        ]
    );
}

function google_http_request(string $url, array $options): array
{
    $context = stream_context_create([
        'http' => [
            'ignore_errors' => true,
            'timeout' => 15,
            'method' => $options['method'],
            'header' => $options['header'],
            'content' => $options['content'] ?? null,
        ],
    ]);

    $response = file_get_contents($url, false, $context);

    if ($response === false) {
        return [];
    }

    $decoded = json_decode($response, true);
    return is_array($decoded) ? $decoded : [];
}
