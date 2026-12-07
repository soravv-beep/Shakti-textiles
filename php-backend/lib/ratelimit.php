<?php
// ── YE FILE KYA HAI: Spam/brute-force rok. Ek IP se 15 min me 20 se zyada
//    request par 429. File-based, DB ke bina bhi chalta hai. ─────────────
/**
 * File-based rate limiting — 20 requests / 15 minutes / IP on login, /enquiry
 * and /contact, matching the express-rate-limit setup. No database needed, so
 * it keeps working even when the DB is down.
 */

declare(strict_types=1);

function rate_limit_dir(): string
{
    $dir = rtrim((string) cfg('data_dir', PHPB_ROOT . '/data'), '/\\') . '/ratelimit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

/** Increments the bucket for this IP and aborts with 429 once over the limit. */
function rate_limit(string $bucket): void
{
    $window = (int) cfg('rate_limit.window', 900);
    $max = (int) cfg('rate_limit.max', 20);
    if ($max <= 0) {
        return;
    }
    $dir = rate_limit_dir();
    if (!is_dir($dir) || !is_writable($dir)) {
        return; // never take the site down over a counter
    }
    $ip = preg_replace('/[^A-Za-z0-9:._-]/', '_', client_ip()) ?: 'unknown';
    $file = $dir . '/' . preg_replace('/[^A-Za-z0-9_-]/', '_', $bucket) . '-' . sha1($ip) . '.json';

    $now = time();
    $state = ['start' => $now, 'count' => 0];
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($decoded) && isset($decoded['start'], $decoded['count'])) {
            $state = ['start' => (int) $decoded['start'], 'count' => (int) $decoded['count']];
        }
    }
    if ($now - $state['start'] >= $window) {
        $state = ['start' => $now, 'count' => 0];
    }
    $state['count']++;
    @file_put_contents($file, json_encode($state), LOCK_EX);

    if ($state['count'] > $max) {
        header('Retry-After: ' . max(1, $window - ($now - $state['start'])));
        fail(429, 'Too many requests — please try again shortly.');
    }
}
