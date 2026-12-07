<?php
// ── YE FILE KYA HAI: Settings ka SAMPLE. Iski copy banake config.php karo
//    aur DB / mail / JWT secret / migrate_key bharo. Secrets commit na karo. ─
/**
 * Shakti Global Tex — PHP backend configuration (example)
 * ------------------------------------------------------
 * Copy this file to `config.php` next to it (same folder as index.php) and fill
 * in the values, OR keep secrets out of public_html by placing the same file at
 * `shakti-config.php` one level ABOVE public_html. Lookup order:
 *
 *   1. api/config.php
 *   2. <account home>/shakti-config.php     (outside public_html — preferred)
 *   3. environment variables only
 *
 * Every key below can also be supplied as an environment variable (useful on
 * hosts that expose a panel for env vars); config.php wins when both exist.
 */

return [
    /* 'production' → Secure + SameSite=Strict cookie, JWT_SECRET mandatory. */
    'app_env'        => 'production',

    /* Comma-separated allow-list. Same-origin is always allowed automatically. */
    'client_origin'  => 'https://shaktiglobaltex.com',

    'cookie_name'    => 'st_admin_token',

    /* MANDATORY in production: 32+ random characters.
       Generate: php -r "echo bin2hex(random_bytes(32));" */
    'jwt_secret'     => 'CHANGE-ME-TO-A-LONG-RANDOM-STRING-32-CHARS-MIN',

    /* 7 days, in seconds. */
    'jwt_expires_in' => 604800,

    /* Only used by migrate.php to create the first admin account. */
    'admin_email'    => 'aman.bandhiya12@gmail.com',
    'admin_password' => '',          // leave empty to import the hash from store.json
    'admin_name'     => 'Aman Bandhiya',

    'db' => [
        /* 'mysql' (Hostinger) or 'sqlite' (fallback / local testing). */
        'driver'      => 'mysql',
        'host'        => 'localhost',
        'port'        => '3306',
        'name'        => 'u123456789_shakti',
        'user'        => 'u123456789_shakti',
        'pass'        => '',
        'sqlite_path' => __DIR__ . '/data/shakti.sqlite',
        'charset'     => 'utf8mb4',
        /* false on the live site: if MySQL is misconfigured, fail with a real
           error instead of silently serving an empty SQLite catalogue.
           Keep true locally so the API still runs without MySQL. */
        'allow_sqlite_fallback' => false,
    ],

    /* Writable folders. On Hostinger: public_html/api/data + public_html/uploads */
    'data_dir'    => __DIR__ . '/data',
    'uploads_dir' => dirname(__DIR__) . '/uploads',
    'uploads_url' => '/uploads',

    'max_upload_bytes' => 5 * 1024 * 1024,
    'max_json_bytes'   => 1024 * 1024,

    /* 20 requests / 15 minutes / IP on login, /enquiry and /contact. */
    'rate_limit' => ['window' => 900, 'max' => 20],

    'mail' => [
        /* 'mail' → PHP mail() (default), 'smtp' → SMTP with auth. */
        'transport' => 'mail',
        'host'      => '',
        'port'      => 587,
        'user'      => '',
        'pass'      => '',
        'secure'    => '',          // 'tls' (587), 'ssl' (465) or ''
        'from'      => 'Shakti Global Tex <info@shaktiglobaltex.com>',
    ],

    'notify_email'    => 'info@shaktiglobaltex.com',
    'whatsapp_number' => '919053591999',

    /* Behind Hostinger's proxy: use X-Forwarded-For for the real client IP. */
    'trust_proxy' => true,

    /* migrate.php reads the exported store.json from here. */
    'seed_file' => __DIR__ . '/seed/store.json',

    /* Shared secret required by the one-time web migration:
       https://site.com/api/migrate.php?key=<this value>
       Leave empty to disable the endpoint over HTTP (CLI still works). */
    'migrate_key' => '',
];
