<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

if (!google_oauth_is_configured()) {
    flash('error', 'Google login is not configured. Add the Google OAuth credentials to the local .env file.');
    redirect('login.php');
}

$state = bin2hex(random_bytes(16));
$_SESSION['google_oauth_state'] = $state;
// Keep track of whether Google was opened from sign-in or registration.
$_SESSION['google_oauth_intent'] = ($_GET['intent'] ?? '') === 'register' ? 'register' : 'login';

$params = [
    'client_id' => GOOGLE_CLIENT_ID,
    'redirect_uri' => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope' => 'openid email profile',
    'state' => $state,
    'prompt' => 'select_account',
];

redirect('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
