<?php
// ── YE FILE KYA HAI: Ek baar chalne wali import script — seed/store.json ka
//    data DB me daalti hai (43 products, admin, content...). Lock lagti hai. ─
/**
 * One-time migration — imports seed/store.json into MySQL (or SQLite).
 * ---------------------------------------------------------------------
 *   php migrate.php            (CLI — always allowed)
 *   https://site.com/api/migrate.php?key=<migrate_key>   (needs the key below)
 *
 * HTTP runs are refused unless `migrate_key` is configured AND matches, so an
 * unprotected migrate.php can never re-import the catalogue from the internet.
 *
 * The script writes data/migrate.lock when it finishes, and refuses to run a
 * second time. Delete the lock file (and this script) once the site is live.
 *
 * It imports: 1 admin, 43 products, 5 industries, 4 stats, 3 testimonials,
 * 6 certificates, 5 hero slides, 7 site-content blocks — plus any enquiries /
 * contacts that were in the JSON store.
 */

declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
php_bootstrap();

require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/repo.php';

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
}

/* The CLI is trusted (it needs filesystem access anyway); the web endpoint is
   not. No key configured → the endpoint is disabled rather than open. */
if (!$isCli) {
    $expectedKey = (string) cfg('migrate_key', '');
    if ($expectedKey === '') {
        http_response_code(403);
        echo "migrate.php is disabled over HTTP: set 'migrate_key' in config.php (or MIGRATE_KEY) and call it with ?key=…, or run `php migrate.php` from the CLI.\n";
        exit(1);
    }
    if (!hash_equals($expectedKey, (string) query('key'))) {
        http_response_code(403);
        echo "Forbidden: a valid ?key= is required.\n";
        exit(1);
    }
}

$lockFile = rtrim((string) cfg('data_dir'), '/\\') . '/migrate.lock';
$forced = $isCli ? in_array('--force', $argv ?? [], true) : (query('force') === '1');

if (is_file($lockFile) && !$forced) {
    echo "Migration already completed at " . trim((string) @file_get_contents($lockFile)) . ".\n";
    echo "Delete data/migrate.lock (or pass --force) to run it again.\n";
    exit(1);
}

/* ── Load the exported Node store ─────────────────────── */
$seedFile = (string) cfg('seed_file', __DIR__ . '/seed/store.json');
if (!is_file($seedFile)) {
    echo "Seed file not found: $seedFile\n";
    exit(1);
}
$seed = json_decode((string) file_get_contents($seedFile), true);
if (!is_array($seed)) {
    echo "Seed file is not valid JSON: $seedFile\n";
    exit(1);
}

$driver = DB::install();
echo "Driver: $driver\n";
echo "Schema ready.\n\n";

$stamp = static fn (array $row): array => [
    'created_at' => to_iso((string) ($row['createdAt'] ?? '')) ?: now_iso(),
    'updated_at' => to_iso((string) ($row['updatedAt'] ?? '')) ?: now_iso(),
];
$idOf = static fn (array $row, string $prefix): string => (string) ($row['_id'] ?? '') !== ''
    ? (string) $row['_id']
    : $prefix . bin2hex(random_bytes(7));

$counts = [];

/* ── Products ──────────────────────────────────────────── */
DB::delete('products', '1 = 1');
foreach (($seed['products'] ?? []) as $p) {
    $data = [
        'slug'             => (string) ($p['slug'] ?? ''),
        'name'             => (string) ($p['name'] ?? ''),
        'category'         => (string) ($p['category'] ?? ''),
        'image'            => (string) ($p['image'] ?? ''),
        'shortDescription' => (string) ($p['shortDescription'] ?? ''),
        'description'      => (string) ($p['description'] ?? ''),
        'benefits'         => $p['benefits'] ?? [],
        'specs'            => $p['specs'] ?? [],
        'industries'       => $p['industries'] ?? [],
        'certifications'   => $p['certifications'] ?? [],
        'tags'             => $p['tags'] ?? [],
        'minOrderQty'      => (string) ($p['minOrderQty'] ?? ''),
        'featured'         => !empty($p['featured']),
        'active'           => ($p['active'] ?? true) !== false,
        'sortOrder'        => (int) ($p['sortOrder'] ?? 0),
    ];
    $row = array_merge(
        ['id' => $idOf($p, 'p')],
        product_columns($data),
        $stamp($p)
    );
    DB::insert('products', $row);
    $counts['products'] = ($counts['products'] ?? 0) + 1;
}

/* ── Industries ────────────────────────────────────────── */
DB::delete('industries', '1 = 1');
foreach (($seed['industries'] ?? []) as $ind) {
    $row = array_merge([
        'id'             => $idOf($ind, 'i'),
        'name'           => (string) ($ind['name'] ?? ''),
        'icon'           => (string) ($ind['icon'] ?? ''),
        'description'    => (string) ($ind['description'] ?? ''),
        'sub_industries' => json_enc($ind['subIndustries'] ?? []),
        'sort_order'     => (int) ($ind['sortOrder'] ?? 0),
    ], $stamp($ind));
    DB::insert('industries', $row);
    $counts['industries'] = ($counts['industries'] ?? 0) + 1;
}

/* ── Stats ─────────────────────────────────────────────── */
DB::delete('stats', '1 = 1');
foreach (($seed['stats'] ?? []) as $stat) {
    DB::insert('stats', array_merge([
        'id'          => $idOf($stat, 's'),
        'stat_key'    => (string) ($stat['key'] ?? ''),
        'value'       => (int) ($stat['value'] ?? 0),
        'suffix'      => (string) ($stat['suffix'] ?? ''),
        'label'       => (string) ($stat['label'] ?? ''),
        'caption'     => (string) ($stat['caption'] ?? ''),
        'order_index' => (int) ($stat['order'] ?? 0),
    ], $stamp($stat)));
    $counts['stats'] = ($counts['stats'] ?? 0) + 1;
}

/* ── Testimonials ──────────────────────────────────────── */
DB::delete('testimonials', '1 = 1');
foreach (($seed['testimonials'] ?? []) as $t) {
    DB::insert('testimonials', array_merge([
        'id'        => $idOf($t, 't'),
        'quote'     => (string) ($t['quote'] ?? ''),
        'name'      => (string) ($t['name'] ?? ''),
        'role'      => (string) ($t['role'] ?? ''),
        'company'   => (string) ($t['company'] ?? ''),
        'city'      => (string) ($t['city'] ?? ''),
        'featured'  => ($t['featured'] ?? true) !== false ? 1 : 0,
    ], $stamp($t)));
    $counts['testimonials'] = ($counts['testimonials'] ?? 0) + 1;
}

/* ── Certificates ──────────────────────────────────────── */
DB::delete('certificates', '1 = 1');
foreach (($seed['certificates'] ?? []) as $c) {
    DB::insert('certificates', array_merge([
        'id'          => $idOf($c, 'c'),
        'cert_key'    => (string) ($c['key'] ?? ''),
        'name'        => (string) ($c['name'] ?? ''),
        'description' => (string) ($c['description'] ?? ''),
        'file_url'    => (string) ($c['fileUrl'] ?? ''),
        'file_name'   => (string) ($c['fileName'] ?? ''),
    ], $stamp($c)));
    $counts['certificates'] = ($counts['certificates'] ?? 0) + 1;
}

/* ── Hero slides ───────────────────────────────────────── */
DB::delete('hero_slides', '1 = 1');
foreach (($seed['heroSlides'] ?? []) as $h) {
    DB::insert('hero_slides', array_merge([
        'id'              => $idOf($h, 'h'),
        'img'             => (string) ($h['img'] ?? ''),
        'alt'             => (string) ($h['alt'] ?? ''),
        'eyebrow'         => (string) ($h['eyebrow'] ?? ''),
        'line1'           => (string) ($h['line1'] ?? ''),
        'line2'           => (string) ($h['line2'] ?? ''),
        'slide_desc'      => (string) ($h['desc'] ?? ''),
        'cta_label'       => (string) ($h['ctaLabel'] ?? 'Explore'),
        'cta_to'          => (string) ($h['ctaTo'] ?? '/products'),
        'secondary_label' => (string) ($h['secondaryLabel'] ?? ''),
        'secondary_to'    => (string) ($h['secondaryTo'] ?? ''),
        'sort_order'      => (int) ($h['sortOrder'] ?? 0),
        'active'          => ($h['active'] ?? true) !== false ? 1 : 0,
    ], $stamp($h)));
    $counts['hero_slides'] = ($counts['hero_slides'] ?? 0) + 1;
}

/* ── Site content ──────────────────────────────────────── */
DB::delete('site_content', '1 = 1');
foreach (($seed['siteContent'] ?? []) as $block) {
    DB::insert('site_content', array_merge([
        'id'          => $idOf($block, 'sc'),
        'content_key' => (string) ($block['key'] ?? ''),
        'data'        => json_enc($block['data'] ?? []),
    ], $stamp($block)));
    $counts['site_content'] = ($counts['site_content'] ?? 0) + 1;
}

/* ── Enquiries / contacts (usually empty, kept for completeness) ── */
DB::delete('enquiries', '1 = 1');
foreach (($seed['enquiries'] ?? []) as $e) {
    DB::insert('enquiries', array_merge([
        'id'       => $idOf($e, 'e'),
        'name'     => (string) ($e['name'] ?? ''),
        'company'  => (string) ($e['company'] ?? ''),
        'phone'    => (string) ($e['phone'] ?? ''),
        'email'    => (string) ($e['email'] ?? ''),
        'product'  => (string) ($e['product'] ?? ''),
        'quantity' => (string) ($e['quantity'] ?? ''),
        'message'  => (string) ($e['message'] ?? ''),
        'status'   => strtoupper((string) ($e['status'] ?? 'NEW')),
        'source'   => (string) ($e['source'] ?? 'website'),
    ], $stamp($e)));
    $counts['enquiries'] = ($counts['enquiries'] ?? 0) + 1;
}

DB::delete('contacts', '1 = 1');
foreach (($seed['contacts'] ?? []) as $c) {
    DB::insert('contacts', array_merge([
        'id'      => $idOf($c, 'ct'),
        'name'    => (string) ($c['name'] ?? ''),
        'email'   => (string) ($c['email'] ?? ''),
        'company' => (string) ($c['company'] ?? ''),
        'message' => (string) ($c['message'] ?? ''),
        'handled' => !empty($c['handled']) ? 1 : 0,
    ], $stamp($c)));
    $counts['contacts'] = ($counts['contacts'] ?? 0) + 1;
}

/* ── Admins ────────────────────────────────────────────── */
$adminEmail = strtolower(trim((string) cfg('admin_email', '')));
$adminPassword = (string) cfg('admin_password', '');
$adminName = (string) cfg('admin_name', 'Administrator');
$importedAdmins = 0;

foreach (($seed['admins'] ?? []) as $a) {
    $email = strtolower(trim((string) ($a['email'] ?? '')));
    if ($email === '' || (string) ($a['passwordHash'] ?? '') === '') {
        continue;
    }
    if (find_admin_by_email($email) !== null) {
        continue;
    }
    DB::insert('admins', array_merge([
        'id'            => $idOf($a, 'a'),
        'name'          => (string) ($a['name'] ?? 'Administrator'),
        'email'         => $email,
        'password_hash' => (string) $a['passwordHash'],
    ], $stamp($a)));
    $importedAdmins++;
}

if ($adminEmail !== '' && $adminPassword !== '') {
    if (strlen($adminPassword) < MIN_PASSWORD_LEN) {
        echo "ADMIN_PASSWORD is shorter than " . MIN_PASSWORD_LEN . " characters — skipped.\n";
    } else {
        $existing = find_admin_by_email($adminEmail);
        $hash = password_hash($adminPassword, PASSWORD_BCRYPT, ['cost' => 10]);
        if ($existing !== null) {
            DB::update('admins', ['password_hash' => $hash, 'updated_at' => now_iso()], 'id = ?', [$existing['id']]);
        } else {
            $now = now_iso();
            DB::insert('admins', [
                'id'            => new_id(),
                'name'          => $adminName !== '' ? $adminName : 'Administrator',
                'email'         => $adminEmail,
                'password_hash' => $hash,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $importedAdmins++;
        }
    }
}

if (count_admins() === 0) {
    echo "\nNo admin account exists. Set admin_email + admin_password in config.php and run again.\n";
    exit(1);
}

$counts['admins'] = count_admins();

/* ── Uploaded files (optional copy from the Node app) ──── */
$sourceUploads = dirname($seedFile) . '/../uploads';
$targetUploads = (string) cfg('uploads_dir', dirname(PHPB_ROOT) . '/uploads');
$copied = 0;
if (is_dir($sourceUploads) && is_dir($targetUploads) && realpath($sourceUploads) !== realpath($targetUploads)) {
    foreach (glob(rtrim($sourceUploads, '/\\') . '/*') ?: [] as $file) {
        if (is_file($file)) {
            $dest = rtrim($targetUploads, '/\\') . '/' . basename($file);
            if (!is_file($dest) && @copy($file, $dest)) {
                $copied++;
            }
        }
    }
}

/* ── Lock + report ─────────────────────────────────────── */
@mkdir(dirname($lockFile), 0775, true);
@file_put_contents($lockFile, gmdate('c'));

echo "Migration complete.\n\n";
foreach ($counts as $table => $count) {
    printf("  %-14s %d\n", $table, $count);
}
if ($copied > 0) {
    printf("  %-14s %d\n", 'uploads copied', $copied);
}
echo "\nLocked: " . $lockFile . "\n";
echo "Now delete migrate.php from the server, or keep the lock file in place.\n";
