<?php
// ── YE FILE KYA HAI: Sabse pehle load hoti hai. config.php padhti hai,
//    request body/JSON response, size guard aur client IP sambhalti hai. ───
/**
 * Bootstrap — config loading, JSON helpers, request/response plumbing.
 * Every entry point (index.php, migrate.php) includes this first.
 */

declare(strict_types=1);

date_default_timezone_set('UTC');

define('PHPB_ROOT', dirname(__DIR__));          // …/api
define('PHPB_VERSION', '1.0.0');

/** Config defaults, all overridable by environment variables. */
function php_defaults(): array
{
    return [
        'app_env'        => getenv('APP_ENV') ?: 'production',
        'debug'          => getenv('APP_DEBUG') === '1',
        'client_origin'  => getenv('CLIENT_ORIGIN') ?: 'https://shaktiglobaltex.com',
        'cookie_name'    => getenv('COOKIE_NAME') ?: 'st_admin_token',
        'jwt_secret'     => getenv('JWT_SECRET') ?: '',
        'jwt_expires_in' => (int) (getenv('JWT_EXPIRES_IN') ?: 604800),
        'admin_email'    => getenv('ADMIN_EMAIL') ?: '',
        'admin_password' => getenv('ADMIN_PASSWORD') ?: '',
        'admin_name'     => getenv('ADMIN_NAME') ?: 'Administrator',
        'db' => [
            'driver'      => getenv('DB_DRIVER') ?: 'mysql',
            'host'        => getenv('DB_HOST') ?: 'localhost',
            'port'        => getenv('DB_PORT') ?: '3306',
            'name'        => getenv('DB_NAME') ?: '',
            'user'        => getenv('DB_USER') ?: '',
            'pass'        => getenv('DB_PASS') ?: '',
            'sqlite_path' => getenv('DB_SQLITE_PATH') ?: PHPB_ROOT . '/data/shakti.sqlite',
            'charset'     => 'utf8mb4',
            /* DB_ALLOW_SQLITE_FALLBACK=0 → a MySQL failure is a real error. */
            'allow_sqlite_fallback' => getenv('DB_ALLOW_SQLITE_FALLBACK') !== '0',
        ],
        'data_dir'         => getenv('DATA_DIR') ?: PHPB_ROOT . '/data',
        'uploads_dir'      => getenv('UPLOADS_DIR') ?: dirname(PHPB_ROOT) . '/uploads',
        'uploads_url'      => '/uploads',
        'max_upload_bytes' => 5 * 1024 * 1024,
        'max_json_bytes'   => 1024 * 1024,
        'rate_limit'       => ['window' => 900, 'max' => 20],
        'mail' => [
            'transport' => getenv('MAIL_TRANSPORT') ?: 'mail',
            'host'      => getenv('SMTP_HOST') ?: '',
            'port'      => (int) (getenv('SMTP_PORT') ?: 587),
            'user'      => getenv('SMTP_USER') ?: '',
            'pass'      => getenv('SMTP_PASS') ?: '',
            'secure'    => getenv('SMTP_SECURE') ?: '',
            'from'      => getenv('MAIL_FROM') ?: 'Shakti Global Tex <info@shaktiglobaltex.com>',
        ],
        'notify_email'    => getenv('ENQUIRY_NOTIFY_EMAIL') ?: 'info@shaktiglobaltex.com',
        'whatsapp_number' => getenv('WHATSAPP_NUMBER') ?: '919053591999',
        'trust_proxy'     => getenv('TRUST_PROXY') !== '0',
        'seed_file'       => getenv('SEED_FILE') ?: PHPB_ROOT . '/seed/store.json',
        /* Shared secret for the one-time migrate.php web endpoint. Empty →
           the endpoint answers 403; CLI runs are unaffected. */
        'migrate_key'     => getenv('MIGRATE_KEY') ?: '',
    ];
}

/** Loads config.php (or a shakti-config.php above public_html) once. */
function load_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }
    $config = php_defaults();
    $candidates = [
        PHPB_ROOT . '/config.php',                       // api/config.php
        dirname(PHPB_ROOT, 2) . '/shakti-config.php',    // outside public_html
    ];
    foreach ($candidates as $file) {
        if (is_file($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                $config = array_replace_recursive($config, $loaded);
                break;
            }
        }
    }
    return $config;
}

/** cfg('db.host') style dot access. */
function cfg(string $key = '', $default = null)
{
    $config = load_config();
    if ($key === '') {
        return $config;
    }
    $node = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($node) || !array_key_exists($part, $node)) {
            return $default;
        }
        $node = $node[$part];
    }
    return $node;
}

/* ── responses ─────────────────────────────────────────── */

function json_out(int $status, array $payload): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        /* The API answers JSON, not pages — never let it into the index. */
        header('X-Robots-Tag: noindex');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ok(array $payload = [], int $status = 200): void
{
    json_out($status, array_merge(['success' => true], $payload));
}

function fail(int $status, string $message, ?array $errors = null): void
{
    $payload = ['success' => false, 'message' => $message];
    if ($errors !== null && $errors !== []) {
        $payload['errors'] = $errors;
    }
    json_out($status, $payload);
}

/* ── request helpers ───────────────────────────────────── */

/**
 * PHP only populates $_POST/$_FILES for POST. The admin UI sends multipart
 * PATCH requests when editing a product/slide with a new image, so parse those
 * bodies by hand and fill the same superglobals the upload handler expects.
 */
function maybe_parse_multipart(): void
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method === 'POST') {
        return;
    }
    $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
    if (stripos($contentType, 'multipart/form-data') === false) {
        return;
    }
    parse_multipart_to_globals($contentType);
}

function parse_multipart_to_globals(string $contentType): void
{
    if (!preg_match('/boundary=(?:"([^"]+)"|([^;]+))/i', $contentType, $m)) {
        return;
    }
    $boundary = trim($m[1] !== '' ? $m[1] : $m[2]);
    if ($boundary === '') {
        return;
    }
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
        return;
    }
    $maxUpload = (int) cfg('max_upload_bytes', 5 * 1024 * 1024);
    if ($maxUpload > 0 && strlen($raw) > $maxUpload * 4) {
        $label = function_exists('upload_limit_mb') ? upload_limit_mb() : '5';
        json_out(413, ['success' => false, 'message' => 'File too large — the maximum size is ' . $label . ' MB.']);
    }

    $fields = [];
    foreach (explode('--' . $boundary, $raw) as $segment) {
        $segment = ltrim($segment, "\r\n");
        if ($segment === '' || strpos($segment, '--') === 0) {
            continue;
        }
        $divider = strpos($segment, "\r\n\r\n");
        if ($divider === false) {
            continue;
        }
        $headerBlock = substr($segment, 0, $divider);
        $content = substr($segment, $divider + 4);
        if (substr($content, -2) === "\r\n") {
            $content = substr($content, 0, -2);
        }
        if (!preg_match('/name="([^"]*)"/i', $headerBlock, $nameMatch)) {
            continue;
        }
        $fieldName = $nameMatch[1];
        if (!preg_match('/filename="([^"]*)"/i', $headerBlock, $fileMatch)) {
            $fields[$fieldName] = $content;
            continue;
        }
        if ($fileMatch[1] === '') {
            continue; // empty file input
        }
        $mime = 'application/octet-stream';
        if (preg_match('/Content-Type:\s*([^\r\n]+)/i', $headerBlock, $mimeMatch)) {
            $mime = trim($mimeMatch[1]);
        }
        $tmp = tempnam(sys_get_temp_dir(), 'phpb');
        if ($tmp === false) {
            continue;
        }
        file_put_contents($tmp, $content);
        $_FILES[$fieldName] = [
            'name'     => $fileMatch[1],
            'type'     => $mime,
            'tmp_name' => $tmp,
            'error'    => UPLOAD_ERR_OK,
            'size'     => strlen($content),
            'manual'   => true,
        ];
    }
    $_POST = $fields;
}

/** Bytes for a php.ini shorthand value (8M, 512K, 1G); 0 = unlimited. */
function ini_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '' || $value === '-1') {
        return 0;
    }
    $number = (float) $value;
    switch (strtolower(substr($value, -1))) {
        case 'g':
            $number *= 1024;
            // no break
        case 'm':
            $number *= 1024;
            // no break
        case 'k':
            $number *= 1024;
    }
    return (int) $number;
}

/**
 * Shared hosts usually cap post_max_size below our own limit. When PHP drops
 * an oversized body the request arrives empty, so every field looks "missing"
 * and the visitor sees a validation error. Report the real cause instead.
 */
function guard_oversized_body(): void
{
    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length <= 0) {
        return;
    }
    $limit = ini_bytes((string) ini_get('post_max_size'));
    if ($limit > 0 && $length > $limit) {
        json_out(413, [
            'success' => false,
            'message' => 'This upload is larger than the server accepts (' . rtrim(rtrim(number_format($limit / 1048576, 1, '.', ''), '0'), '.') . ' MB). Please reduce the file size and try again.',
        ]);
    }
}

/** Parsed JSON body (400 on malformed, 413 when too large) or the form fields. */
function request_body(): array
{
    static $body = null;
    if ($body !== null) {
        return $body;
    }
    guard_oversized_body();
    maybe_parse_multipart();
    $raw = file_get_contents('php://input');
    $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');

    if ($raw === false || $raw === '') {
        $body = is_array($_POST) ? $_POST : [];
        return $body;
    }
    if (str_contains($contentType, 'application/json')) {
        if (strlen($raw) > (int) cfg('max_json_bytes')) {
            json_out(413, ['success' => false, 'message' => 'Payload too large.']);
        }
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            json_out(400, ['success' => false, 'message' => 'Malformed JSON body.']);
        }
        if (!is_array($decoded)) {
            json_out(400, ['success' => false, 'message' => 'Malformed JSON body.']);
        }
        $body = $decoded;
        return $body;
    }
    $body = is_array($_POST) ? $_POST : [];
    return $body;
}

function body_field(string $key, $default = null)
{
    $body = request_body();
    return array_key_exists($key, $body) ? $body[$key] : $default;
}

function query(string $key, $default = null)
{
    return array_key_exists($key, $_GET) ? $_GET[$key] : $default;
}

/**
 * Real client IP. Cloudflare/CDN headers are trusted verbatim; a plain
 * X-Forwarded-For list is NOT, because a client can prepend its own value and
 * then dodge the rate limiter (login brute force). Only the last hop, which the
 * proxy in front of us appended, is used.
 */
function client_ip(): string
{
    if (boolish(cfg('trust_proxy', true))) {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'] as $header) {
            $value = trim((string) ($_SERVER[$header] ?? ''));
            if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
                return $value;
            }
        }
        $forwarded = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($forwarded !== '') {
            $hops = array_values(array_filter(array_map('trim', explode(',', $forwarded)), 'strlen'));
            $last = $hops === [] ? '' : (string) end($hops);
            if (filter_var($last, FILTER_VALIDATE_IP) !== false) {
                return $last;
            }
        }
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function request_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
}

function self_origin(): string
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return (request_is_https() ? 'https' : 'http') . '://' . $host;
}

/**
 * CORS: allow-list from CLIENT_ORIGIN plus our own origin (single-service
 * deploys). Unknown origins get a 403, exactly like the Express app.
 */
function apply_cors(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') {
        return; // same-origin / curl: nothing to negotiate
    }
    $allowed = array_filter(array_map(
        static fn ($value) => strtolower(trim($value)),
        explode(',', (string) cfg('client_origin', ''))
    ));
    $lower = strtolower(trim($origin));
    if ($lower === strtolower(self_origin()) || in_array($lower, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization');
        header('Access-Control-Max-Age: 86400');
        return;
    }
    fail(403, 'Not allowed by CORS');
}

/* ── small utilities ───────────────────────────────────── */

/** Mongo-ish 16 char id so existing URLs/records keep their shape. */
function new_id(): string
{
    $alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
    $id = '';
    for ($i = 0; $i < 16; $i++) {
        $id .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $id;
}

function now_iso(): string
{
    return gmdate('Y-m-d\TH:i:s.000\Z');
}

/** Accepts ISO strings, 'YYYY-MM-DD HH:MM:SS' or empty. Always returns ISO or ''. */
function to_iso(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return '';
    }
    return gmdate('Y-m-d\TH:i:s.000\Z', $ts);
}

function boolish($value): bool
{
    return !($value === false || $value === 'false' || $value === 0 || $value === '0');
}

/** Escapes LIKE wildcards so a search for "100%" stays literal. */
function like_escape(string $value): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
}

function str_limit(string $value, int $max): string
{
    return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
}

/** Boots the shared error handling + UTC + polyfills. */
function php_bootstrap(): void
{
    if (!function_exists('str_contains')) { // PHP < 8 guard, kept for 7.4 hosts
        function str_contains(string $haystack, string $needle): bool
        {
            return $needle === '' || strpos($haystack, $needle) !== false;
        }
    }
    load_config();
    error_reporting(E_ALL & ~E_DEPRECATED);
    /* Some shared hosts put ini_set() in disable_functions; calling it then
       raises a warning on every request. Never assume it exists. */
    if (function_exists('ini_set')) {
        @ini_set('display_errors', '0');
        @ini_set('log_errors', '1');
    }
}
