<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json');

$email = trim($_GET['email'] ?? '');
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['exists' => false, 'valid_domain' => false]);
    exit;
}

$domain    = substr($email, strrpos($email, '@') + 1);
$validDomain = checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A');

echo json_encode([
    'exists'       => (bool) find_user_by_email($email),
    'valid_domain' => $validDomain,
]);
