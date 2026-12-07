<?php
// ── YE FILE KYA HAI: Admin login/session. JWT token httpOnly cookie me rakhta
//    hai, password bcrypt hash se check karta hai. ─────────────────────────
/**
 * Auth — JWT (HS256) in an httpOnly cookie, bcrypt password hashes.
 * Mirrors server/src/middleware/auth.js: same payload, same cookie name,
 * same 7-day expiry, and the account must still exist on every request.
 */

declare(strict_types=1);

function b64url_encode(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

function b64url_decode(string $encoded)
{
    $padded = strtr($encoded, '-_', '+/');
    $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
    return base64_decode($padded, true);
}

function jwt_secret(): string
{
    return (string) cfg('jwt_secret', '');
}

/** Production refuses to sign tokens with a missing/weak secret. */
function assert_jwt_secret(): void
{
    $secret = jwt_secret();
    $weak = $secret === ''
        || strlen($secret) < 32
        || $secret === 'dev-only-secret-change-me'
        || stripos($secret, 'change-me') !== false;
    if (cfg('app_env') === 'production' && $weak) {
        fail(500, 'Server misconfigured: JWT_SECRET is missing or too weak (32+ characters required).');
    }
    if ($secret === '') {
        // Local/dev only — never reached in production because of the guard above.
        return;
    }
}

function jwt_sign(array $claims): string
{
    assert_jwt_secret();
    $secret = jwt_secret() !== '' ? jwt_secret() : 'dev-only-secret-change-me';
    $header = ['alg' => 'HS256', 'typ' => 'JWT'];
    $issuedAt = time();
    $ttl = (int) cfg('jwt_expires_in', 604800);
    if ($ttl <= 0) {
        $ttl = 604800;
    }
    $payload = array_merge($claims, ['iat' => $issuedAt, 'exp' => $issuedAt + $ttl]);
    $segments = [
        b64url_encode(json_encode($header, JSON_UNESCAPED_SLASHES)),
        b64url_encode(json_encode($payload, JSON_UNESCAPED_SLASHES)),
    ];
    $signature = hash_hmac('sha256', implode('.', $segments), $secret, true);
    $segments[] = b64url_encode($signature);
    return implode('.', $segments);
}

/** Returns the payload array, or null when the token is invalid/expired. */
function jwt_verify(string $token): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }
    [$headerB64, $payloadB64, $signatureB64] = $parts;
    $secret = jwt_secret() !== '' ? jwt_secret() : 'dev-only-secret-change-me';
    $expected = b64url_encode(hash_hmac('sha256', $headerB64 . '.' . $payloadB64, $secret, true));
    if (!hash_equals($expected, $signatureB64)) {
        return null;
    }
    $header = json_decode((string) b64url_decode($headerB64), true);
    if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256') {
        return null;
    }
    $payload = json_decode((string) b64url_decode($payloadB64), true);
    if (!is_array($payload)) {
        return null;
    }
    if (isset($payload['exp']) && (int) $payload['exp'] < time()) {
        return null;
    }
    return $payload;
}

function set_admin_cookie(string $token): void
{
    $secure = cfg('app_env') === 'production' || request_is_https();
    $sameSite = cfg('app_env') === 'production' ? 'Strict' : 'Lax';
    $ttl = (int) cfg('jwt_expires_in', 604800);
    setcookie((string) cfg('cookie_name', 'st_admin_token'), $token, [
        'expires'  => time() + $ttl,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => $sameSite,
    ]);
}

function clear_admin_cookie(): void
{
    setcookie((string) cfg('cookie_name', 'st_admin_token'), '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'secure'   => cfg('app_env') === 'production' || request_is_https(),
        'httponly' => true,
        'samesite' => cfg('app_env') === 'production' ? 'Strict' : 'Lax',
    ]);
}

/** Raw token from the cookie or an Authorization: Bearer header. */
function admin_token(): ?string
{
    $cookieName = (string) cfg('cookie_name', 'st_admin_token');
    if (!empty($_COOKIE[$cookieName])) {
        return (string) $_COOKIE[$cookieName];
    }
    $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (stripos($header, 'Bearer ') === 0) {
        return trim(substr($header, 7));
    }
    return null;
}

/**
 * Validates the admin session. Returns the admin row; sends 401 and exits
 * otherwise (deleting an account revokes its cookie immediately).
 */
function require_admin(): array
{
    $token = admin_token();
    if ($token === null || $token === '') {
        fail(401, 'Authentication required. Please sign in.');
    }
    $payload = jwt_verify($token);
    if ($payload === null || ($payload['role'] ?? '') !== 'admin') {
        fail(401, 'Session expired or invalid. Please sign in again.');
    }
    $account = find_admin_by_id((string) ($payload['sub'] ?? ''));
    if ($account === null) {
        fail(401, 'Session expired or invalid. Please sign in again.');
    }
    return $account;
}
