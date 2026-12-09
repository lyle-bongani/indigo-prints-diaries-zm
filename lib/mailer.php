<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

function mailer_clean_header(string $value): string
{
    return trim(str_replace(["\r", "\n", "\0"], '', $value));
}

function mailer_append_log(string $storageDir, array $entry): void
{
    if (!is_dir($storageDir)) {
        mkdir($storageDir, 0755, true);
    }
    $logPath = $storageDir . DIRECTORY_SEPARATOR . 'mail_log.json';
    $lockPath = $storageDir . DIRECTORY_SEPARATOR . 'mail_log.lock';
    $lock = fopen($lockPath, 'c+');
    if ($lock === false) {
        return;
    }
    if (flock($lock, LOCK_EX)) {
        try {
            $existing = [];
            if (is_file($logPath)) {
                $decoded = json_decode((string) file_get_contents($logPath), true);
                if (is_array($decoded)) {
                    $existing = $decoded;
                }
            }
            $existing[] = $entry;
            if (count($existing) > 300) {
                $existing = array_slice($existing, -300);
            }
            $tmp = $logPath . '.tmp.' . getmypid();
            file_put_contents($tmp, json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
            rename($tmp, $logPath);
        } finally {
            flock($lock, LOCK_UN);
        }
    }
    fclose($lock);
}

function mailer_smtp_read($socket): string
{
    $response = '';
    while (!feof($socket)) {
        $line = fgets($socket, 515);
        if ($line === false) {
            break;
        }
        $response .= $line;
        if (strlen($line) >= 4 && $line[3] === ' ') {
            break;
        }
    }
    return $response;
}

function mailer_smtp_cmd($socket, string $cmd, array $expectedCodes): array
{
    fwrite($socket, $cmd . "\r\n");
    $resp = mailer_smtp_read($socket);
    $code = (int) substr($resp, 0, 3);
    $ok = in_array($code, $expectedCodes, true);
    return ['ok' => $ok, 'code' => $code, 'response' => trim($resp)];
}

function mailer_send_via_smtp(
    array $env,
    string $fromEmail,
    string $fromName,
    string $toEmail,
    string $replyTo,
    string $subject,
    string $rawMimeBody,
    string $mimeHeaders
): array {
    $host = env_str($env, 'SMTP_HOST');
    $port = env_int($env, 'SMTP_PORT', 587);
    $user = env_str($env, 'SMTP_USER');
    $pass = env_str($env, 'SMTP_PASS');
    $enc = strtolower(env_str($env, 'SMTP_ENCRYPTION', 'tls'));

    $target = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($target, $errno, $errstr, 12);
    if ($socket === false) {
        return ['ok' => false, 'error' => "SMTP connect failed: {$errstr} ({$errno})"];
    }

    stream_set_timeout($socket, 12);
    try {
        $greet = mailer_smtp_read($socket);
        if ((int) substr($greet, 0, 3) !== 220) {
            return ['ok' => false, 'error' => 'SMTP greeting failed: ' . trim($greet)];
        }

        $ehlo = mailer_smtp_cmd($socket, 'EHLO localhost', [250]);
        if (!$ehlo['ok']) {
            return ['ok' => false, 'error' => 'SMTP EHLO failed: ' . $ehlo['response']];
        }

        if ($enc === 'tls') {
            $starttls = mailer_smtp_cmd($socket, 'STARTTLS', [220]);
            if (!$starttls['ok']) {
                return ['ok' => false, 'error' => 'SMTP STARTTLS failed: ' . $starttls['response']];
            }
            if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                return ['ok' => false, 'error' => 'SMTP TLS handshake failed'];
            }
            $ehlo2 = mailer_smtp_cmd($socket, 'EHLO localhost', [250]);
            if (!$ehlo2['ok']) {
                return ['ok' => false, 'error' => 'SMTP post-TLS EHLO failed: ' . $ehlo2['response']];
            }
        }

        if ($user !== '' && $pass !== '') {
            $auth = mailer_smtp_cmd($socket, 'AUTH LOGIN', [334]);
            if (!$auth['ok']) {
                return ['ok' => false, 'error' => 'SMTP AUTH LOGIN failed: ' . $auth['response']];
            }
            $uRes = mailer_smtp_cmd($socket, base64_encode($user), [334]);
            if (!$uRes['ok']) {
                return ['ok' => false, 'error' => 'SMTP username rejected: ' . $uRes['response']];
            }
            $pRes = mailer_smtp_cmd($socket, base64_encode($pass), [235]);
            if (!$pRes['ok']) {
                return ['ok' => false, 'error' => 'SMTP password rejected: ' . $pRes['response']];
            }
        }

        $mailFrom = mailer_smtp_cmd($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        if (!$mailFrom['ok']) {
            return ['ok' => false, 'error' => 'SMTP MAIL FROM failed: ' . $mailFrom['response']];
        }

        $rcptTo = mailer_smtp_cmd($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
        if (!$rcptTo['ok']) {
            return ['ok' => false, 'error' => 'SMTP RCPT TO failed: ' . $rcptTo['response']];
        }

        $dataCmd = mailer_smtp_cmd($socket, 'DATA', [354]);
        if (!$dataCmd['ok']) {
            return ['ok' => false, 'error' => 'SMTP DATA failed: ' . $dataCmd['response']];
        }

        $dateHdr = gmdate('D, d M Y H:i:s +0000');
        $fullMessage = "Date: {$dateHdr}\r\n"
            . "From: {$fromName} <{$fromEmail}>\r\n"
            . "To: <{$toEmail}>\r\n"
            . ($replyTo !== '' ? "Reply-To: <{$replyTo}>\r\n" : '')
            . "Subject: {$subject}\r\n"
            . $mimeHeaders
            . "\r\n"
            . $rawMimeBody;

        // Dot-stuff lines beginning with '.'
        $dotStuffed = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $fullMessage));
        $wireMsg = str_replace("\n", "\r\n", (string) $dotStuffed);

        fwrite($socket, $wireMsg . "\r\n.\r\n");
        $endResp = mailer_smtp_read($socket);
        $endCode = (int) substr($endResp, 0, 3);
        mailer_smtp_cmd($socket, 'QUIT', [221]);

        if ($endCode !== 250) {
            return ['ok' => false, 'error' => 'SMTP message rejected: ' . trim($endResp)];
        }

        return ['ok' => true, 'error' => ''];
    } finally {
        fclose($socket);
    }
}

/**
 * Send multipart MIME email via SMTP (when configured) or PHP mail(),
 * logging every attempt atomically to storage/mail_log.json.
 */
function send_site_email(
    string $rootDir,
    string $to,
    string $subject,
    string $htmlBody,
    string $textBody,
    string $replyTo = ''
): array {
    $env = load_env($rootDir . DIRECTORY_SEPARATOR . '.env');
    $storageDir = $rootDir . DIRECTORY_SEPARATOR . 'storage';

    $cleanTo = mailer_clean_header($to);
    $cleanSubject = mailer_clean_header($subject);
    $cleanReplyTo = mailer_clean_header($replyTo);
    $fromEmail = mailer_clean_header(env_str($env, 'MAIL_FROM_EMAIL', 'orders@indigoprints.co.zw'));
    $fromName = mailer_clean_header(env_str($env, 'MAIL_FROM_NAME', 'Indigo Prints Orders'));

    if (!filter_var($cleanTo, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'transport' => 'invalid_recipient', 'error' => 'Invalid recipient email.'];
    }

    $boundary = '=_IndigoPrints_' . bin2hex(random_bytes(8));
    $mimeHeaders = "MIME-Version: 1.0\r\n"
        . "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";

    $rawMimeBody = "--{$boundary}\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n\r\n"
        . $textBody . "\r\n\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n\r\n"
        . $htmlBody . "\r\n\r\n"
        . "--{$boundary}--\r\n";

    $smtpHost = env_str($env, 'SMTP_HOST');
    $transport = 'queued_local';
    $errorMsg = '';
    $sent = false;

    if ($smtpHost !== '') {
        $smtpRes = mailer_send_via_smtp(
            $env,
            $fromEmail,
            $fromName,
            $cleanTo,
            $cleanReplyTo,
            $cleanSubject,
            $rawMimeBody,
            $mimeHeaders
        );
        if ($smtpRes['ok']) {
            $sent = true;
            $transport = 'sent_smtp';
        } else {
            $errorMsg = $smtpRes['error'];
        }
    } else {
        $mailHeaders = "From: {$fromName} <{$fromEmail}>\r\n"
            . ($cleanReplyTo !== '' ? "Reply-To: {$cleanReplyTo}\r\n" : '')
            . $mimeHeaders;
        $ok = @mail($cleanTo, $cleanSubject, $rawMimeBody, $mailHeaders);
        if ($ok) {
            $sent = true;
            $transport = 'sent_mail';
        } else {
            $transport = 'queued_local';
            $errorMsg = 'Local PHP mail() unavailable (saved locally; configure SMTP_* in .env for local delivery or deploy to cPanel).';
        }
    }

    mailer_append_log($storageDir, [
        'timestamp' => gmdate('c'),
        'to' => $cleanTo,
        'reply_to' => $cleanReplyTo,
        'subject' => $cleanSubject,
        'transport' => $transport,
        'error' => $errorMsg,
    ]);

    return [
        'ok' => $sent,
        'transport' => $transport,
        'error' => $errorMsg,
    ];
}
