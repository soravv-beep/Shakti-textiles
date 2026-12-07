<?php
// ── YE FILE KYA HAI: Email bhejna — admin ko enquiry alert, customer ko
//    confirmation. PHP mail() ya SMTP dono chalta hai. ───────────────────
/**
 * Mail — PHP mail() by default, optional SMTP (AUTH LOGIN, TLS/SSL).
 * Mirrors server/src/services/mailer.js: enquiry alert to ENQUIRY_NOTIFY_EMAIL,
 * confirmation to the buyer, alert for contact-page messages.
 * Mail failures are logged, never surfaced to the visitor.
 */

declare(strict_types=1);

function mail_from(): string
{
    return (string) cfg('mail.from', 'Shakti Global Tex <info@shaktiglobaltex.com>');
}

/** Splits 'Name <mail@x>' into [email, name]. */
function mail_split_from(string $from): array
{
    if (preg_match('/^\s*(.*?)\s*<([^>]+)>\s*$/', $from, $m)) {
        $name = trim($m[1], " \"'");
        return [$m[2], $name !== '' ? $name : $m[2]];
    }
    $email = trim($from, " \"'");
    return [$email, $email];
}

/**
 * Sends one plain-text mail. `$replyTo` keeps replies going to the right
 * place: the enquirer for alerts, the export desk for confirmations.
 * Mail failure is logged, never surfaced — the record is already stored.
 */
function send_mail(string $to, string $subject, string $text, string $replyTo = ''): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    [$fromEmail, $fromName] = mail_split_from(mail_from());
    $transport = strtolower((string) cfg('mail.transport', 'mail'));

    try {
        if ($transport === 'smtp' && (string) cfg('mail.host', '') !== '') {
            return smtp_send($to, $subject, $text, $fromEmail, $fromName, $replyTo);
        }
        return php_mail_send($to, $subject, $text, $fromEmail, $fromName, $replyTo);
    } catch (Throwable $e) {
        error_log('[mail] send failed: ' . $e->getMessage());
        return false;
    }
}

function php_mail_send(string $to, string $subject, string $text, string $fromEmail, string $fromName, string $replyTo = ''): bool
{
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'From: ' . ($fromName !== $fromEmail ? '=?UTF-8?B?' . base64_encode($fromName) . '?= <' . $fromEmail . '>' : $fromEmail),
        'Reply-To: ' . (filter_var($replyTo, FILTER_VALIDATE_EMAIL) !== false ? $replyTo : $fromEmail),
        'X-Mailer: Shakti-Global-Tex-PHP',
    ];
    if (!function_exists('mail')) {
        error_log('[mail] mail() unavailable; message not sent to ' . $to);
        return false;
    }
    return @mail($to, $encodedSubject, $text, implode("\r\n", $headers));
}

/** Minimal SMTP client: EHLO → STARTTLS (optional) → AUTH LOGIN → DATA. */
function smtp_send(string $to, string $subject, string $text, string $fromEmail, string $fromName, string $replyTo = ''): bool
{
    $host = (string) cfg('mail.host', '');
    $port = (int) cfg('mail.port', 587);
    $secure = strtolower((string) cfg('mail.secure', ''));
    $user = (string) cfg('mail.user', '');
    $pass = (string) cfg('mail.pass', '');

    /* Short timeouts: a slow SMTP server must never leave the enquiry form
       spinning (the enquiry is already stored by then). */
    $timeout = 8;
    $useSsl = $secure === 'ssl' || $secure === 'smtps' || $port === 465;
    $target = ($useSsl ? 'ssl://' : '') . $host . ':' . $port;
    $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $socket = @stream_socket_client($target, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        throw new RuntimeException("SMTP connect failed: $errstr ($errno)");
    }
    stream_set_timeout($socket, $timeout);

    $read = static function ($socket): string {
        $data = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $expect = static function ($socket, $read, string $code, string $step): void {
        $response = $read($socket);
        if (strpos($response, $code) !== 0) {
            throw new RuntimeException("SMTP $step failed: " . trim($response));
        }
    };
    $write = static function ($socket, string $command): void {
        fwrite($socket, $command . "\r\n");
    };

    $expect($socket, $read, '220', 'greeting');
    $write($socket, 'EHLO ' . (parse_url(self_origin(), PHP_URL_HOST) ?: 'localhost'));
    $ehlo = $read($socket);
    if (strpos($ehlo, '250') !== 0) {
        throw new RuntimeException('SMTP EHLO failed: ' . trim($ehlo));
    }
    if (!$useSsl && ($secure === 'tls' || $port === 587)) {
        $write($socket, 'STARTTLS');
        $expect($socket, $read, '220', 'STARTTLS');
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new RuntimeException('SMTP STARTTLS negotiation failed.');
        }
        $write($socket, 'EHLO ' . (parse_url(self_origin(), PHP_URL_HOST) ?: 'localhost'));
        $read($socket);
    }
    if ($user !== '') {
        $write($socket, 'AUTH LOGIN');
        $expect($socket, $read, '334', 'AUTH');
        $write($socket, base64_encode($user));
        $expect($socket, $read, '334', 'AUTH user');
        $write($socket, base64_encode($pass));
        $expect($socket, $read, '235', 'AUTH password');
    }
    $write($socket, 'MAIL FROM:<' . $fromEmail . '>');
    $expect($socket, $read, '250', 'MAIL FROM');
    $write($socket, 'RCPT TO:<' . $to . '>');
    $expect($socket, $read, '250', 'RCPT TO');
    $write($socket, 'DATA');
    $expect($socket, $read, '354', 'DATA');

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $fromHeader = $fromName !== $fromEmail
        ? '=?UTF-8?B?' . base64_encode($fromName) . '?= <' . $fromEmail . '>'
        : $fromEmail;
    $body = "From: $fromHeader\r\n"
        . "To: $to\r\n"
        . 'Reply-To: ' . (filter_var($replyTo, FILTER_VALIDATE_EMAIL) !== false ? $replyTo : $fromEmail) . "\r\n"
        . "Subject: $encodedSubject\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n"
        . "Date: " . date('r') . "\r\n\r\n"
        . preg_replace('/^\./m', '..', $text);
    fwrite($socket, $body . "\r\n.\r\n");
    $expect($socket, $read, '250', 'message body');
    $write($socket, 'QUIT');
    fclose($socket);
    return true;
}

/* ── Message templates (same copy as the Node mailer) ───── */

function mail_enquiry_alert(array $enquiry): bool
{
    $status = $enquiry['status'] ?? 'NEW';
    $company = !empty($enquiry['company']) ? ' (' . $enquiry['company'] . ')' : '';
    $subject = "New $status enquiry — " . ($enquiry['name'] ?? '') . $company;
    $lines = [
        'Product: ' . ($enquiry['product'] ?? '—'),
        'Quantity: ' . ($enquiry['quantity'] ?? '—'),
        'Email: ' . ($enquiry['email'] ?? ''),
        'Phone: ' . ($enquiry['phone'] ?? '—'),
        'Message: ' . ($enquiry['message'] ?? '—'),
        'Manage: ' . rtrim((string) cfg('client_origin', ''), '/') . '/admin',
    ];
    return send_mail((string) cfg('notify_email', 'info@shaktiglobaltex.com'), $subject, implode("\n", $lines), (string) ($enquiry['email'] ?? ''));
}

function mail_enquiry_confirmation(array $enquiry): bool
{
    $lines = [
        'Hello ' . ($enquiry['name'] ?? '') . ',',
        '',
        'Thank you for contacting Shakti Global Tex. Our export desk will reach you within 24 hours with specifications and pricing.',
        '',
        'Your reference: ' . (!empty($enquiry['product']) ? $enquiry['product'] : 'General enquiry'),
        '',
        '— Shakti Global Tex, Panipat, India',
    ];
    return send_mail(
        (string) ($enquiry['email'] ?? ''),
        'We received your sample request — Shakti Global Tex',
        implode("\n", $lines),
        (string) cfg('notify_email', 'info@shaktiglobaltex.com')
    );
}

function mail_contact_alert(array $contact): bool
{
    $body = 'Email: ' . ($contact['email'] ?? '')
        . "\nCompany: " . (!empty($contact['company']) ? $contact['company'] : '—')
        . "\n\n" . ($contact['message'] ?? '');
    return send_mail(
        (string) cfg('notify_email', 'info@shaktiglobaltex.com'),
        'Website contact — ' . ($contact['name'] ?? ''),
        $body,
        (string) ($contact['email'] ?? '')
    );
}
