<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

function smtp_read(mixed $sock): string
{
    $data = '';
    while ($line = fgets($sock, 512)) {
        $data .= $line;
        if (strlen($line) >= 4 && $line[3] === ' ') {
            break;
        }
    }
    return $data;
}

function smtp_write(mixed $sock, string $cmd): void
{
    fwrite($sock, $cmd . "\r\n");
}

function send_otp_email(string $to, string $toName, string $otp): bool
{
    $user     = MAIL_USER;
    $pass     = MAIL_PASS;
    $fromName = MAIL_FROM_NAME;

    $subject = 'Your Spoiled Pets verification code';
    $body    = "Hi {$toName},\r\n\r\n"
             . "Your one-time verification code is:\r\n\r\n"
             . "    {$otp}\r\n\r\n"
             . "This code expires in 5 minutes. Do not share it with anyone.\r\n\r\n"
             . "— " . MAIL_FROM_NAME;

    // Try STARTTLS on port 587, fall back to SSL on port 465
    $configs = [
        ['tcp://smtp.gmail.com:587', false],
        ['ssl://smtp.gmail.com:465', true],
    ];

    foreach ($configs as [$address, $isSsl]) {
        $ctx  = stream_context_create([
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
            ],
        ]);
        $sock = @stream_socket_client($address, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            continue;
        }

        stream_set_timeout($sock, 15);

        smtp_read($sock); // greeting

        smtp_write($sock, "EHLO localhost");
        smtp_read($sock);

        if (!$isSsl) {
            smtp_write($sock, "STARTTLS");
            smtp_read($sock);
            stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT);
            smtp_write($sock, "EHLO localhost");
            smtp_read($sock);
        }

        smtp_write($sock, "AUTH LOGIN");
        smtp_read($sock);

        smtp_write($sock, base64_encode($user));
        smtp_read($sock);

        smtp_write($sock, base64_encode($pass));
        $authResp = smtp_read($sock);

        if (strpos($authResp, '235') === false) {
            fclose($sock);
            continue;
        }

        smtp_write($sock, "MAIL FROM:<{$user}>");
        smtp_read($sock);

        smtp_write($sock, "RCPT TO:<{$to}>");
        smtp_read($sock);

        smtp_write($sock, "DATA");
        smtp_read($sock);

        $date    = date('r');
        $message = "Date: {$date}\r\n"
                 . "From: {$fromName} <{$user}>\r\n"
                 . "To: {$toName} <{$to}>\r\n"
                 . "Subject: {$subject}\r\n"
                 . "MIME-Version: 1.0\r\n"
                 . "Content-Type: text/plain; charset=UTF-8\r\n"
                 . "\r\n"
                 . $body
                 . "\r\n.";

        smtp_write($sock, $message);
        $sendResp = smtp_read($sock);

        smtp_write($sock, "QUIT");
        fclose($sock);

        if (strpos($sendResp, '250') !== false) {
            return true;
        }
    }

    return false;
}

function send_reset_email(string $to, string $toName, string $resetLink): bool
{
    $user     = MAIL_USER;
    $pass     = MAIL_PASS;
    $fromName = MAIL_FROM_NAME;

    $subject = 'Reset your Spoiled Pets password';
    $body    = "Hi {$toName},\r\n\r\n"
             . "We received a request to reset the password for your account.\r\n\r\n"
             . "Click the link below to reset your password (expires in 1 hour):\r\n\r\n"
             . "    {$resetLink}\r\n\r\n"
             . "If you did not request this, you can ignore this email.\r\n\r\n"
             . "— " . MAIL_FROM_NAME;

    $configs = [
        ['tcp://smtp.gmail.com:587', false],
        ['ssl://smtp.gmail.com:465', true],
    ];

    foreach ($configs as [$address, $isSsl]) {
        $ctx  = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        $sock = @stream_socket_client($address, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) continue;

        stream_set_timeout($sock, 15);
        smtp_read($sock);

        smtp_write($sock, "EHLO localhost");
        smtp_read($sock);

        if (!$isSsl) {
            smtp_write($sock, "STARTTLS");
            smtp_read($sock);
            stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT);
            smtp_write($sock, "EHLO localhost");
            smtp_read($sock);
        }

        smtp_write($sock, "AUTH LOGIN");
        smtp_read($sock);
        smtp_write($sock, base64_encode($user));
        smtp_read($sock);
        smtp_write($sock, base64_encode($pass));
        $authResp = smtp_read($sock);

        if (strpos($authResp, '235') === false) { fclose($sock); continue; }

        smtp_write($sock, "MAIL FROM:<{$user}>");
        smtp_read($sock);
        smtp_write($sock, "RCPT TO:<{$to}>");
        smtp_read($sock);
        smtp_write($sock, "DATA");
        smtp_read($sock);

        $message = "Date: " . date('r') . "\r\n"
                 . "From: {$fromName} <{$user}>\r\n"
                 . "To: {$toName} <{$to}>\r\n"
                 . "Subject: {$subject}\r\n"
                 . "MIME-Version: 1.0\r\n"
                 . "Content-Type: text/plain; charset=UTF-8\r\n"
                 . "\r\n"
                 . $body
                 . "\r\n.";

        smtp_write($sock, $message);
        $sendResp = smtp_read($sock);
        smtp_write($sock, "QUIT");
        fclose($sock);

        if (strpos($sendResp, '250') !== false) return true;
    }

    return false;
}

function send_appointment_status_email(
    string $to,
    string $toName,
    string $status,
    string $serviceName,
    string $appointmentDate,
    string $appointmentTime,
    string $rejectionReason = '',
    string $veterinarianName = ''
): bool {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !in_array($status, ['Approved', 'Rejected'], true)) {
        return false;
    }

    $user = MAIL_USER;
    $pass = MAIL_PASS;
    $fromName = str_replace(["\r", "\n"], '', MAIL_FROM_NAME);
    $safeName = preg_replace('/[\r\n]+/', ' ', $toName) ?: 'there';
    $safeService = preg_replace('/[\r\n]+/', ' ', $serviceName) ?: 'appointment';
    $dateLabel = date('F j, Y', strtotime($appointmentDate));
    $timeLabel = date('g:i A', strtotime($appointmentTime));
    $subject = $status === 'Approved' ? 'Your appointment is approved' : 'Your appointment was rejected';
    $statusMessage = $status === 'Approved' ? 'has been approved' : 'was rejected';
    $body = "Hi {$safeName},\r\n\r\n"
          . "Your {$safeService} appointment for {$dateLabel} at {$timeLabel} {$statusMessage}.\r\n";
    if (trim($veterinarianName) !== '') {
        $body .= "Veterinarian: " . trim($veterinarianName) . "\r\n";
    }
    if ($status === 'Rejected' && trim($rejectionReason) !== '') {
        $body .= "\r\nReason: " . trim($rejectionReason) . "\r\n";
    }
    $body .= "\r\nIf you have questions, please contact the clinic.\r\n\r\n"
           . "Regards,\r\n" . MAIL_FROM_NAME;

    foreach ([['tcp://smtp.gmail.com:587', false], ['ssl://smtp.gmail.com:465', true]] as [$address, $isSsl]) {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        $sock = @stream_socket_client($address, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) continue;

        stream_set_timeout($sock, 15);
        smtp_read($sock);
        smtp_write($sock, 'EHLO localhost');
        smtp_read($sock);
        if (!$isSsl) {
            smtp_write($sock, 'STARTTLS');
            smtp_read($sock);
            stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT);
            smtp_write($sock, 'EHLO localhost');
            smtp_read($sock);
        }

        smtp_write($sock, 'AUTH LOGIN');
        smtp_read($sock);
        smtp_write($sock, base64_encode($user));
        smtp_read($sock);
        smtp_write($sock, base64_encode($pass));
        if (strpos(smtp_read($sock), '235') === false) { fclose($sock); continue; }

        smtp_write($sock, "MAIL FROM:<{$user}>");
        smtp_read($sock);
        smtp_write($sock, "RCPT TO:<{$to}>");
        smtp_read($sock);
        smtp_write($sock, 'DATA');
        smtp_read($sock);
        $message = "Date: " . date('r') . "\r\n"
                 . "From: {$fromName} <{$user}>\r\n"
                 . "To: {$safeName} <{$to}>\r\n"
                 . "Subject: {$subject}\r\n"
                 . "MIME-Version: 1.0\r\n"
                 . "Content-Type: text/plain; charset=UTF-8\r\n\r\n"
                 . preg_replace('/(?m)^\./', '..', $body) . "\r\n.";
        smtp_write($sock, $message);
        $sent = strpos(smtp_read($sock), '250') !== false;
        smtp_write($sock, 'QUIT');
        fclose($sock);
        if ($sent) return true;
    }

    return false;
}

function send_walkin_credentials_email(string $to, string $toName, string $password): bool
{
    $user = MAIL_USER;
    $pass = MAIL_PASS;
    $fromName = MAIL_FROM_NAME;
    $subject = 'Your Spoiled Pets account details';
    $body = "Hi {$toName},\r\n\r\n"
          . "A client account was created for you during your walk-in appointment.\r\n\r\n"
          . "Email: {$to}\r\n"
          . "Temporary password: {$password}\r\n\r\n"
          . "Please sign in and change your password from your profile. If you did not expect this account, contact the clinic.\r\n\r\n"
          . "— " . MAIL_FROM_NAME;

    foreach ([['tcp://smtp.gmail.com:587', false], ['ssl://smtp.gmail.com:465', true]] as [$address, $isSsl]) {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        $sock = @stream_socket_client($address, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) continue;
        stream_set_timeout($sock, 15);
        smtp_read($sock);
        smtp_write($sock, 'EHLO localhost');
        smtp_read($sock);
        if (!$isSsl) {
            smtp_write($sock, 'STARTTLS');
            smtp_read($sock);
            stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT);
            smtp_write($sock, 'EHLO localhost');
            smtp_read($sock);
        }
        smtp_write($sock, 'AUTH LOGIN');
        smtp_read($sock);
        smtp_write($sock, base64_encode($user));
        smtp_read($sock);
        smtp_write($sock, base64_encode($pass));
        if (strpos(smtp_read($sock), '235') === false) { fclose($sock); continue; }
        smtp_write($sock, "MAIL FROM:<{$user}>");
        smtp_read($sock);
        smtp_write($sock, "RCPT TO:<{$to}>");
        smtp_read($sock);
        smtp_write($sock, 'DATA');
        smtp_read($sock);
        $message = "Date: " . date('r') . "\r\n"
                 . "From: {$fromName} <{$user}>\r\n"
                 . "To: {$toName} <{$to}>\r\n"
                 . "Subject: {$subject}\r\n"
                 . "MIME-Version: 1.0\r\n"
                 . "Content-Type: text/plain; charset=UTF-8\r\n\r\n"
                 . $body . "\r\n.";
        smtp_write($sock, $message);
        $sent = strpos(smtp_read($sock), '250') !== false;
        smtp_write($sock, 'QUIT');
        fclose($sock);
        if ($sent) return true;
    }
    return false;
}
