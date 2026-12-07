<?php
// ── YE FILE KYA HAI: File upload (product image / certificate PDF). Size +
//    mime check, safe random naam, uploads folder me PHP na chale. ────────
/**
 * Uploads — whitelisted mime+extension, 5 MB cap, random filenames, and a
 * .htaccess in the uploads folder that stops PHP from ever executing there.
 * Field names mirror the Express routes:
 *   products / hero-slides → "image"    certificates / media → "file"
 */

declare(strict_types=1);

function uploads_dir(): string
{
    $dir = rtrim((string) cfg('uploads_dir', dirname(PHPB_ROOT) . '/uploads'), '/\\');
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function uploads_url(string $filename): string
{
    return rtrim((string) cfg('uploads_url', '/uploads'), '/') . '/' . $filename;
}

/**
 * Effective upload cap: our configured limit, lowered to whatever php.ini
 * allows (shared hosts often set upload_max_filesize below 5 MB). Telling the
 * admin "5 MB" when the host only takes 2 MB sends them chasing ghosts.
 */
function upload_limit_bytes(): int
{
    $limit = (int) cfg('max_upload_bytes', 5 * 1024 * 1024);
    $ini = function_exists('ini_get') ? ini_bytes((string) ini_get('upload_max_filesize')) : 0;
    if ($ini > 0 && ($limit <= 0 || $ini < $limit)) {
        $limit = $ini;
    }
    return $limit > 0 ? $limit : 5 * 1024 * 1024;
}

function upload_limit_mb(): string
{
    return rtrim(rtrim(number_format(upload_limit_bytes() / 1048576, 1, '.', ''), '0'), '.');
}

/**
 * SVG can carry script. An uploaded SVG is served from our own origin, so
 * <script>/onload= inside it is stored XSS against the admin session. There is
 * no sanitiser here on purpose: reject the file instead.
 */
function assert_safe_svg(string $markup): void
{
    $dangerous = preg_match('/<script|<foreignobject|<iframe|<embed|<object|javascript:|data:text\/html/i', $markup)
        || preg_match('/[\s"\'\/]on[a-z]+\s*=/i', $markup);
    if ($dangerous) {
        fail(415, 'This SVG contains script or event handlers. Please upload a plain SVG, PNG, JPG, WebP or PDF file.');
    }
}

/** Mime => canonical extension (SVG needs an explicit entry, finfo says image/svg+xml). */
function upload_mime_map(): array
{
    return [
        'image/png'     => 'png',
        'image/jpeg'    => 'jpg',
        'image/pjpeg'   => 'jpg',
        'image/webp'    => 'webp',
        'image/svg+xml' => 'svg',
        'application/pdf' => 'pdf',
    ];
}

function upload_extension_map(): array
{
    return ['png' => 'png', 'jpg' => 'jpg', 'jpeg' => 'jpg', 'webp' => 'webp', 'svg' => 'svg', 'pdf' => 'pdf'];
}

function uploads_guard(): void
{
    $dir = uploads_dir();
    $htaccess = $dir . '/.htaccess';
    /* Rewrite when the file is missing OR was written by an older version
       (no RemoveHandler line) — a stale rule set on an upgraded host would
       keep answering 500 for every uploaded file under PHP-FPM/LiteSpeed. */
    $needsWrite = !is_file($htaccess);
    if (!$needsWrite) {
        $current = (string) @file_get_contents($htaccess);
        $needsWrite = $current === ''
            || strpos($current, 'RemoveHandler') === false
            || strpos($current, 'X-Content-Type-Options') === false;
    }
    if ($needsWrite) {
        $rules = <<<'HT'
# Uploaded files are data, never code.
# php_flag only exists under mod_php; on PHP-FPM/LiteSpeed an unguarded
# php_flag makes the server answer 500 for every file in this folder.
<IfModule mod_php.c>
  php_flag engine off
</IfModule>
<IfModule mod_php7.c>
  php_flag engine off
</IfModule>
# FPM/CGI hosts: strip the handlers instead of relying on php_flag.
<IfModule mod_mime.c>
  RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phps .pl .py .cgi .sh
  RemoveType .php .phtml .php3 .php4 .php5 .php7 .php8 .phps
</IfModule>
<FilesMatch "\.(php|phtml|php3|php4|php5|php7|php8|phps|pl|py|cgi|sh|htaccess)$">
  Require all denied
</FilesMatch>
AddType image/svg+xml .svg
<IfModule mod_headers.c>
  Header always set X-Content-Type-Options "nosniff"
</IfModule>
HT;
        @file_put_contents($htaccess, $rules . PHP_EOL);
    }
}

/**
 * Handles one uploaded file. Returns ['url'=>…, 'name'=>…] or null when the
 * field was empty. Bad type → 415, too large → 413 (same as the Node app).
 */
function handle_upload(string $field = 'file'): ?array
{
    if (!isset($_FILES[$field])) {
        return null;
    }
    $file = $_FILES[$field];
    if (is_array($file['name'])) {
        fail(400, 'Only one file can be uploaded at a time.');
    }
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        fail(413, 'File too large — the maximum size is ' . upload_limit_mb() . ' MB.');
    }
    if ($error !== UPLOAD_ERR_OK) {
        fail(400, 'Upload failed. Please try again.');
    }

    $max = upload_limit_bytes();
    if ((int) $file['size'] > $max) {
        fail(413, 'File too large — the maximum size is ' . upload_limit_mb() . ' MB.');
    }

    $originalName = (string) ($file['name'] ?? 'file');
    $originalExt = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $extMap = upload_extension_map();
    if (!isset($extMap[$originalExt])) {
        fail(415, 'Only PNG, JPG, WebP, SVG or PDF files are allowed.');
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    $manual = !empty($file['manual']); // parsed from a multipart PATCH body
    if ($tmp === '' || (!is_uploaded_file($tmp) && !$manual)) {
        fail(400, 'Upload failed. Please try again.');
    }

    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = (string) finfo_file($finfo, $tmp);
            finfo_close($finfo);
        }
    }
    if ($mime === '' && function_exists('mime_content_type')) {
        $mime = (string) mime_content_type($tmp);
    }
    if ($mime === '') {
        // Fall back to the claimed type only when nothing can sniff the file.
        $mime = (string) ($file['type'] ?? '');
    }
    $mimeMap = upload_mime_map();
    $mime = strtolower(trim(explode(';', $mime)[0]));
    if (!isset($mimeMap[$mime])) {
        fail(415, 'Only PNG, JPG, WebP, SVG or PDF files are allowed.');
    }
    $expectedExt = $mimeMap[$mime];
    if ($extMap[$originalExt] !== $expectedExt) {
        fail(415, 'Only PNG, JPG, WebP, SVG or PDF files are allowed.');
    }
    if ($expectedExt === 'svg') {
        assert_safe_svg((string) @file_get_contents($tmp));
    }

    uploads_guard();
    $dir = uploads_dir();
    $safeField = preg_replace('/[^a-z0-9]/i', '', $field) ?: 'file';
    $filename = $safeField . '-' . bin2hex(random_bytes(8)) . '.' . $expectedExt;
    $target = $dir . '/' . $filename;
    if ($manual) {
        // Bodies we parsed ourselves land in the system temp dir, which can be
        // a different filesystem (open_basedir / tmpfs on shared hosts), and
        // rename() fails across devices — fall back to copy + unlink.
        $stored = @rename($tmp, $target);
        if (!$stored) {
            $stored = @copy($tmp, $target);
            if ($stored) {
                @unlink($tmp);
            }
        }
    } else {
        $stored = move_uploaded_file($tmp, $target);
    }
    if (!$stored) {
        error_log('[upload] cannot write to ' . $dir . ' — check permissions (chmod 775).');
        fail(500, 'Could not store the uploaded file. Please contact the site administrator.');
    }
    @chmod($dir . '/' . $filename, 0644);

    return ['url' => uploads_url($filename), 'name' => $originalName];
}
