<?php
// ── YE FILE KYA HAI: Asli data ka kaam. Products, enquiries, admins,
//    content — sab DB reads/writes isi file me hain. ─────────────────────
/**
 * Repository — the PHP twin of server/src/services/data.js.
 * Every controller/handler talks only to these functions, so the API contract
 * (field names, ordering, defaults, status codes) matches the Node app exactly.
 */

declare(strict_types=1);

const ENQUIRY_STATUSES = ['NEW', 'CONTACTED', 'QUOTED', 'CLOSED'];
const PRODUCT_CATEGORIES = ['Bathmat', 'Pillow', 'Pouf', 'Rug And Carpets', 'Throw'];
const CERT_KEYS = ['OEKO-TEX', 'GRS', 'GOTS', 'ISO 9001', 'SEDEX', 'REACH'];
const MIN_PASSWORD_LEN = 8;

/* ── JSON helpers ──────────────────────────────────────── */

function json_col($value, array $default = []): array
{
    if ($value === null || $value === '') {
        return $default;
    }
    $decoded = json_decode((string) $value, true);
    return is_array($decoded) ? $decoded : $default;
}

function json_enc($value): string
{
    return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Unicode-safe length (mbstring is present on Hostinger). */
function tlen(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
}

/* ── row → API object mappers (Mongo-shaped output) ────── */

function map_product(array $row): array
{
    return [
        '_id'              => $row['id'],
        'slug'             => $row['slug'],
        'name'             => $row['name'],
        'category'         => $row['category'],
        'image'            => $row['image'],
        'shortDescription' => $row['short_description'],
        'description'      => (string) ($row['description'] ?? ''),
        'benefits'         => json_col($row['benefits'] ?? null),
        'specs'            => json_col($row['specs'] ?? null),
        'industries'       => json_col($row['industries'] ?? null),
        'certifications'   => json_col($row['certifications'] ?? null),
        'tags'             => json_col($row['tags'] ?? null),
        'minOrderQty'      => $row['min_order_qty'],
        'featured'         => (bool) ((int) $row['featured']),
        'active'           => (bool) ((int) $row['active']),
        'sortOrder'        => (int) $row['sort_order'],
        'createdAt'        => $row['created_at'],
        'updatedAt'        => $row['updated_at'],
    ];
}

function map_industry(array $row): array
{
    return [
        '_id'           => $row['id'],
        'name'          => $row['name'],
        'icon'          => $row['icon'],
        'description'   => (string) ($row['description'] ?? ''),
        'subIndustries' => json_col($row['sub_industries'] ?? null),
        'sortOrder'     => (int) $row['sort_order'],
        'createdAt'     => $row['created_at'],
        'updatedAt'     => $row['updated_at'],
    ];
}

function map_stat(array $row): array
{
    return [
        '_id'       => $row['id'],
        'key'       => $row['stat_key'],
        'value'     => (int) $row['value'],
        'suffix'    => $row['suffix'],
        'label'     => $row['label'],
        'caption'   => $row['caption'],
        'order'     => (int) $row['order_index'],
        'createdAt' => $row['created_at'],
        'updatedAt' => $row['updated_at'],
    ];
}

function map_testimonial(array $row): array
{
    return [
        '_id'       => $row['id'],
        'quote'     => $row['quote'],
        'name'      => $row['name'],
        'role'      => $row['role'],
        'company'   => $row['company'],
        'city'      => $row['city'],
        'featured'  => (bool) ((int) $row['featured']),
        'createdAt' => $row['created_at'],
        'updatedAt' => $row['updated_at'],
    ];
}

function map_certificate(array $row): array
{
    return [
        '_id'         => $row['id'],
        'key'         => $row['cert_key'],
        'name'        => $row['name'],
        'description' => (string) ($row['description'] ?? ''),
        'fileUrl'     => $row['file_url'],
        'fileName'    => $row['file_name'],
        'createdAt'   => $row['created_at'],
        'updatedAt'   => $row['updated_at'],
    ];
}

function map_hero_slide(array $row): array
{
    return [
        '_id'            => $row['id'],
        'img'            => $row['img'],
        'alt'            => $row['alt'],
        'eyebrow'        => $row['eyebrow'],
        'line1'          => $row['line1'],
        'line2'          => $row['line2'],
        'desc'           => (string) ($row['slide_desc'] ?? ''),
        'ctaLabel'       => $row['cta_label'],
        'ctaTo'          => $row['cta_to'],
        'secondaryLabel' => $row['secondary_label'],
        'secondaryTo'    => $row['secondary_to'],
        'sortOrder'      => (int) $row['sort_order'],
        'active'         => (bool) ((int) $row['active']),
        'createdAt'      => $row['created_at'],
        'updatedAt'      => $row['updated_at'],
    ];
}

function map_site_content(array $row): array
{
    return [
        '_id'       => $row['id'],
        'key'       => $row['content_key'],
        'data'      => json_col($row['data'] ?? null, []),
        'createdAt' => $row['created_at'],
        'updatedAt' => $row['updated_at'],
    ];
}

function map_enquiry(array $row): array
{
    return [
        '_id'       => $row['id'],
        'name'      => $row['name'],
        'company'   => $row['company'],
        'phone'     => $row['phone'],
        'email'     => $row['email'],
        'product'   => $row['product'],
        'quantity'  => $row['quantity'],
        'message'   => (string) ($row['message'] ?? ''),
        'status'    => $row['status'],
        'source'    => $row['source'],
        'createdAt' => $row['created_at'],
        'updatedAt' => $row['updated_at'],
    ];
}

function map_contact(array $row): array
{
    return [
        '_id'       => $row['id'],
        'name'      => $row['name'],
        'email'     => $row['email'],
        'company'   => $row['company'],
        'message'   => $row['message'],
        'handled'   => (bool) ((int) $row['handled']),
        'createdAt' => $row['created_at'],
        'updatedAt' => $row['updated_at'],
    ];
}

/** Never leak password hashes to the client. */
function map_admin(array $row): array
{
    return [
        '_id'       => $row['id'],
        'name'      => $row['name'],
        'email'     => $row['email'],
        'createdAt' => $row['created_at'],
        'updatedAt' => $row['updated_at'],
    ];
}

/* ── Public reads ──────────────────────────────────────── */

function list_stats(): array
{
    $rows = DB::all('SELECT * FROM stats ORDER BY order_index ASC, label ASC');
    return array_map('map_stat', $rows);
}

/**
 * GET /api/products filters, identical to data.js:
 * industry, category, featured, certification, search — case-insensitive.
 */
function list_products(array $q = []): array
{
    $where = ['active = 1'];
    $params = [];

    if (!empty($q['category'])) {
        $where[] = 'LOWER(category) = LOWER(?)';
        $params[] = (string) $q['category'];
    }
    if (!empty($q['certification'])) {
        $where[] = 'certifications LIKE ?';
        $params[] = '%"' . like_escape((string) $q['certification']) . '"%';
    }
    if (!empty($q['industry'])) {
        $where[] = 'industries LIKE ?';
        $params[] = '%"' . like_escape((string) $q['industry']) . '"%';
    }
    if (($q['featured'] ?? '') === 'true') {
        $where[] = 'featured = 1';
    }
    if (isset($q['search']) && trim((string) $q['search']) !== '') {
        $needle = '%' . str_replace(['%', '_'], '', trim((string) $q['search'])) . '%';
        $where[] = '(LOWER(name) LIKE LOWER(?) OR LOWER(short_description) LIKE LOWER(?)'
            . ' OR LOWER(category) LIKE LOWER(?) OR LOWER(tags) LIKE LOWER(?))';
        array_push($params, $needle, $needle, $needle, $needle);
    }

    $sql = 'SELECT * FROM products WHERE ' . implode(' AND ', $where) . ' ORDER BY sort_order ASC, name ASC';
    return array_map('map_product', DB::all($sql, $params));
}

function get_product_by_slug(string $slug): ?array
{
    $row = DB::one('SELECT * FROM products WHERE LOWER(slug) = LOWER(?) AND active = 1 LIMIT 1', [$slug]);
    return $row === null ? null : map_product($row);
}

function list_industries(): array
{
    $rows = DB::all('SELECT * FROM industries ORDER BY sort_order ASC, name ASC');
    return array_map('map_industry', $rows);
}

function list_testimonials(bool $includeAll = false): array
{
    $sql = 'SELECT * FROM testimonials';
    if (!$includeAll) {
        $sql .= ' WHERE featured = 1';
    }
    $sql .= ' ORDER BY created_at ASC';
    return array_map('map_testimonial', DB::all($sql));
}

function list_certificates(): array
{
    $rows = DB::all('SELECT * FROM certificates ORDER BY cert_key ASC');
    return array_map('map_certificate', $rows);
}

function list_hero_slides(): array
{
    $rows = DB::all('SELECT * FROM hero_slides WHERE active = 1 ORDER BY sort_order ASC');
    return array_map('map_hero_slide', $rows);
}

/* ── Site content ──────────────────────────────────────── */

/** GET /api/site-content/:key → the block's data object only (or null). */
function get_site_content(string $key)
{
    $row = DB::one('SELECT * FROM site_content WHERE content_key = ? LIMIT 1', [$key]);
    if ($row === null) {
        return null;
    }
    return json_col($row['data'] ?? null, []);
}

function list_site_content(): array
{
    $rows = DB::all('SELECT * FROM site_content ORDER BY content_key ASC');
    return array_map('map_site_content', $rows);
}

function update_site_content(string $key, $body): array
{
    $data = null;
    if (is_string($body)) {
        $decoded = json_decode($body, true);
        $data = is_array($decoded) ? $decoded : null;
    } elseif (is_array($body)) {
        $data = $body;
    }
    if ($data === null || ($data !== [] && array_is_list($data))) {
        fail(422, 'Content must be a JSON object.');
    }
    $existing = DB::one('SELECT * FROM site_content WHERE content_key = ? LIMIT 1', [$key]);
    $now = now_iso();
    if ($existing !== null) {
        DB::update('site_content', ['data' => json_enc($data), 'updated_at' => $now], 'id = ?', [$existing['id']]);
        $id = $existing['id'];
    } else {
        $id = new_id();
        DB::insert('site_content', [
            'id' => $id,
            'content_key' => $key,
            'data' => json_enc($data),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
    $row = DB::one('SELECT * FROM site_content WHERE id = ?', [$id]);
    return map_site_content($row);
}

/* ── Public writes ─────────────────────────────────────── */

function create_enquiry(array $input): array
{
    $id = new_id();
    $now = now_iso();
    $doc = [
        'id'       => $id,
        'name'     => (string) ($input['name'] ?? ''),
        'company'  => (string) ($input['company'] ?? ''),
        'phone'    => (string) ($input['phone'] ?? ''),
        'email'    => normalize_email((string) ($input['email'] ?? '')),
        'product'  => (string) ($input['product'] ?? ''),
        'quantity' => (string) ($input['quantity'] ?? ''),
        'message'  => str_limit((string) ($input['message'] ?? ''), 2000),
        'status'   => 'NEW',
        'source'   => (string) ($input['source'] ?? 'website'),
        'created_at' => $now,
        'updated_at' => $now,
    ];
    DB::insert('enquiries', $doc);
    return map_enquiry($doc);
}

function create_contact(array $input): array
{
    $id = new_id();
    $now = now_iso();
    $doc = [
        'id'         => $id,
        'name'       => (string) ($input['name'] ?? ''),
        'email'      => normalize_email((string) ($input['email'] ?? '')),
        'company'    => (string) ($input['company'] ?? ''),
        'message'    => str_limit((string) ($input['message'] ?? ''), 2000),
        'handled'    => 0,
        'created_at' => $now,
        'updated_at' => $now,
    ];
    DB::insert('contacts', $doc);
    return map_contact($doc);
}

/* ── Auth ──────────────────────────────────────────────── */

function find_admin_by_email(string $email): ?array
{
    return DB::one('SELECT * FROM admins WHERE LOWER(email) = LOWER(?) LIMIT 1', [trim($email)]);
}

function find_admin_by_id(string $id): ?array
{
    if ($id === '') {
        return null;
    }
    return DB::one('SELECT * FROM admins WHERE id = ? LIMIT 1', [$id]);
}

function count_admins(): int
{
    return (int) DB::val('SELECT COUNT(*) FROM admins');
}

/* ── Admin accounts ────────────────────────────────────── */

function list_admin_accounts(): array
{
    $rows = DB::all('SELECT * FROM admins ORDER BY created_at ASC');
    return array_map('map_admin', $rows);
}

function create_admin_account(array $body): array
{
    $name = trim((string) ($body['name'] ?? ''));
    $email = strtolower(trim((string) ($body['email'] ?? '')));
    $password = (string) ($body['password'] ?? '');

    if ($name === '') {
        fail(422, 'Name is required.');
    }
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        fail(422, 'Enter a valid email address.');
    }
    if (tlen($password) < MIN_PASSWORD_LEN) {
        fail(422, 'Password must be at least ' . MIN_PASSWORD_LEN . ' characters.');
    }
    if (find_admin_by_email($email) !== null) {
        fail(409, 'An account with this email already exists.');
    }

    $now = now_iso();
    $row = [
        'id'            => new_id(),
        'name'          => $name,
        'email'         => $email,
        'password_hash' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]),
        'created_at'    => $now,
        'updated_at'    => $now,
    ];
    DB::insert('admins', $row);
    return map_admin($row);
}

function set_admin_password(string $id, string $newPassword): array
{
    if (tlen($newPassword) < MIN_PASSWORD_LEN) {
        fail(422, 'New password must be at least ' . MIN_PASSWORD_LEN . ' characters.');
    }
    $admin = find_admin_by_id($id);
    if ($admin === null) {
        fail(404, 'Account not found.');
    }
    DB::update('admins', [
        'password_hash' => password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 10]),
        'updated_at'    => now_iso(),
    ], 'id = ?', [$id]);
    return map_admin(find_admin_by_id($id));
}

function change_own_password(string $id, array $body): array
{
    $admin = find_admin_by_id($id);
    if ($admin === null) {
        fail(404, 'Account not found.');
    }
    $current = (string) ($body['currentPassword'] ?? '');
    if (!password_verify($current, (string) $admin['password_hash'])) {
        fail(401, 'Current password is incorrect.');
    }
    return set_admin_password($id, (string) ($body['newPassword'] ?? ''));
}

function reset_admin_password(string $id, array $body): array
{
    return set_admin_password($id, (string) ($body['newPassword'] ?? ''));
}

function delete_admin_account(string $id, string $currentAdminId): array
{
    $target = find_admin_by_id($id);
    if ($target === null) {
        fail(404, 'Account not found.');
    }
    if ($id === $currentAdminId) {
        fail(422, 'You cannot delete the account you are signed in with.');
    }
    if (count_admins() <= 1) {
        fail(422, 'You cannot delete the last admin account.');
    }
    DB::delete('admins', 'id = ?', [$id]);
    return map_admin($target);
}

/* ── Admin: enquiries + contacts ───────────────────────── */

function admin_list_enquiries(array $q = []): array
{
    $where = [];
    $params = [];
    if (!empty($q['status'])) {
        $where[] = 'status = ?';
        $params[] = strtoupper((string) $q['status']);
    }
    if (!empty($q['q'])) {
        $needle = '%' . str_replace(['%', '_'], '', trim((string) $q['q'])) . '%';
        $where[] = '(LOWER(name) LIKE LOWER(?) OR LOWER(email) LIKE LOWER(?)'
            . ' OR LOWER(company) LIKE LOWER(?) OR LOWER(product) LIKE LOWER(?))';
        array_push($params, $needle, $needle, $needle, $needle);
    }
    $sql = 'SELECT * FROM enquiries';
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY created_at DESC LIMIT 500';
    $rows = array_map('map_enquiry', DB::all($sql, $params));

    $counts = [];
    foreach (ENQUIRY_STATUSES as $status) {
        $counts[$status] = (int) DB::val('SELECT COUNT(*) FROM enquiries WHERE status = ?', [$status]);
    }
    return ['enquiries' => $rows, 'counts' => $counts];
}

function admin_update_enquiry(string $id, array $body): ?array
{
    $row = DB::one('SELECT * FROM enquiries WHERE id = ?', [$id]);
    if ($row === null) {
        return null;
    }
    $status = strtoupper((string) ($body['status'] ?? ''));
    DB::update('enquiries', ['status' => $status, 'updated_at' => now_iso()], 'id = ?', [$id]);
    return map_enquiry(DB::one('SELECT * FROM enquiries WHERE id = ?', [$id]));
}

function admin_delete_enquiry(string $id): ?array
{
    $row = DB::one('SELECT * FROM enquiries WHERE id = ?', [$id]);
    if ($row === null) {
        return null;
    }
    DB::delete('enquiries', 'id = ?', [$id]);
    return map_enquiry($row);
}

function admin_list_contacts(): array
{
    $rows = DB::all('SELECT * FROM contacts ORDER BY created_at DESC LIMIT 500');
    return array_map('map_contact', $rows);
}

function admin_delete_contact(string $id): ?array
{
    $row = DB::one('SELECT * FROM contacts WHERE id = ?', [$id]);
    if ($row === null) {
        return null;
    }
    DB::delete('contacts', 'id = ?', [$id]);
    return map_contact($row);
}

/* ── Admin: products ───────────────────────────────────── */

function slugify(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9\s-]/', '', $value) ?? '';
    $value = preg_replace('/[\s_]+/', '-', $value) ?? '';
    $value = preg_replace('/-+/', '-', $value) ?? '';
    return trim($value, '-');
}

function title_case(string $value): string
{
    return preg_replace_callback('/\b\w/u', static fn (array $m): string => strtoupper($m[0]), $value) ?? $value;
}

function split_list($value): array
{
    if (is_array($value)) {
        return array_values(array_map(static fn ($v) => (string) $v, $value));
    }
    $parts = preg_split('/[\n,]/', (string) $value) ?: [];
    $out = [];
    foreach ($parts as $part) {
        $trimmed = trim($part);
        if ($trimmed !== '') {
            $out[] = $trimmed;
        }
    }
    return $out;
}

function sanitize_product_body(array $body): array
{
    $out = [];
    foreach (['slug', 'name', 'category', 'image', 'shortDescription', 'description', 'minOrderQty'] as $field) {
        if (array_key_exists($field, $body)) {
            $out[$field] = is_array($body[$field]) ? '' : (string) $body[$field];
        }
    }
    foreach (['industries', 'certifications', 'tags', 'benefits'] as $field) {
        if (array_key_exists($field, $body)) {
            $out[$field] = split_list($body[$field]);
        }
    }
    if (array_key_exists('specs', $body)) {
        $raw = $body['specs'];
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        $specs = [];
        if (is_array($raw)) {
            foreach ($raw as $row) {
                if (is_array($row) && !empty($row['label']) && !empty($row['value'])) {
                    $specs[] = ['label' => (string) $row['label'], 'value' => (string) $row['value']];
                }
            }
        }
        $out['specs'] = $specs;
    }
    foreach (['featured', 'active'] as $field) {
        if (array_key_exists($field, $body)) {
            $out[$field] = boolish($body[$field]);
        }
    }
    if (array_key_exists('sortOrder', $body)) {
        $out['sortOrder'] = (int) $body['sortOrder'];
    }
    if (!empty($out['name'])) {
        $out['name'] = title_case(trim($out['name']));
        if (empty($out['slug'])) {
            $out['slug'] = slugify($out['name']);
        }
    }
    if (!empty($out['slug'])) {
        $out['slug'] = slugify($out['slug']);
    }
    return $out;
}

function product_columns(array $data): array
{
    $columns = [
        'slug' => 'slug', 'name' => 'name', 'category' => 'category', 'image' => 'image',
        'shortDescription' => 'short_description', 'description' => 'description',
        'benefits' => 'benefits', 'specs' => 'specs', 'industries' => 'industries',
        'certifications' => 'certifications', 'tags' => 'tags', 'minOrderQty' => 'min_order_qty',
        'featured' => 'featured', 'active' => 'active', 'sortOrder' => 'sort_order',
    ];
    $jsonFields = ['benefits', 'specs', 'industries', 'certifications', 'tags'];
    $row = [];
    foreach ($data as $key => $value) {
        if (!isset($columns[$key])) {
            continue;
        }
        $column = $columns[$key];
        if (in_array($key, $jsonFields, true)) {
            $row[$column] = json_enc($value);
        } elseif ($key === 'featured' || $key === 'active') {
            $row[$column] = $value ? 1 : 0;
        } elseif ($key === 'sortOrder') {
            $row[$column] = (int) $value;
        } else {
            $row[$column] = (string) $value;
        }
    }
    return $row;
}

function admin_list_products(): array
{
    $rows = DB::all('SELECT * FROM products ORDER BY sort_order ASC, name ASC');
    return array_map('map_product', $rows);
}

function admin_create_product(array $body): array
{
    $data = sanitize_product_body($body);
    if (empty($data['name']) || empty($data['category'])) {
        fail(422, 'Name and category are required.');
    }
    if (DB::one('SELECT id FROM products WHERE LOWER(slug) = LOWER(?) LIMIT 1', [$data['slug']]) !== null) {
        fail(409, 'A product with this slug already exists.');
    }
    $now = now_iso();
    $row = array_merge([
        'id' => new_id(),
        'slug' => '',
        'name' => '',
        'category' => '',
        'image' => '',
        'short_description' => '',
        'description' => '',
        'benefits' => json_enc([]),
        'specs' => json_enc([]),
        'industries' => json_enc([]),
        'certifications' => json_enc([]),
        'tags' => json_enc([]),
        'min_order_qty' => '',
        'featured' => 0,
        'active' => 1,
        'sort_order' => 0,
        'created_at' => $now,
        'updated_at' => $now,
    ], product_columns($data));
    DB::insert('products', $row);
    return map_product(DB::one('SELECT * FROM products WHERE id = ?', [$row['id']]));
}

function admin_update_product(string $id, array $body): ?array
{
    $existing = DB::one('SELECT * FROM products WHERE id = ?', [$id]);
    if ($existing === null) {
        return null;
    }
    $data = sanitize_product_body($body);
    if (isset($data['slug']) && $data['slug'] !== $existing['slug']
        && DB::one('SELECT id FROM products WHERE LOWER(slug) = LOWER(?) AND id <> ? LIMIT 1', [$data['slug'], $id]) !== null) {
        fail(409, 'A product with this slug already exists.');
    }
    $columns = product_columns($data);
    $columns['updated_at'] = now_iso();
    DB::update('products', $columns, 'id = ?', [$id]);
    return map_product(DB::one('SELECT * FROM products WHERE id = ?', [$id]));
}

function admin_delete_product(string $id): ?array
{
    $row = DB::one('SELECT * FROM products WHERE id = ?', [$id]);
    if ($row === null) {
        return null;
    }
    DB::delete('products', 'id = ?', [$id]);
    return map_product($row);
}

/* ── Admin: testimonials ───────────────────────────────── */

function admin_list_testimonials(): array
{
    $rows = DB::all('SELECT * FROM testimonials ORDER BY created_at DESC');
    return array_map('map_testimonial', $rows);
}

function admin_create_testimonial(array $body): array
{
    $now = now_iso();
    $row = [
        'id'         => new_id(),
        'quote'      => (string) ($body['quote'] ?? ''),
        'name'       => (string) ($body['name'] ?? ''),
        'role'       => (string) ($body['role'] ?? ''),
        'company'    => (string) ($body['company'] ?? ''),
        'city'       => (string) ($body['city'] ?? ''),
        'featured'   => boolish($body['featured'] ?? true) ? 1 : 0,
        'created_at' => $now,
        'updated_at' => $now,
    ];
    DB::insert('testimonials', $row);
    return map_testimonial($row);
}

function admin_delete_testimonial(string $id): ?array
{
    $row = DB::one('SELECT * FROM testimonials WHERE id = ?', [$id]);
    if ($row === null) {
        return null;
    }
    DB::delete('testimonials', 'id = ?', [$id]);
    return map_testimonial($row);
}

/* ── Admin: stats ──────────────────────────────────────── */

function admin_list_stats(): array
{
    return list_stats();
}

function admin_update_stat(string $key, array $body): ?array
{
    $row = DB::one('SELECT * FROM stats WHERE stat_key = ? LIMIT 1', [$key]);
    if ($row === null) {
        return null;
    }
    $patch = [];
    if (array_key_exists('value', $body)) {
        $patch['value'] = (int) $body['value'];
    }
    if (array_key_exists('suffix', $body)) {
        $patch['suffix'] = (string) $body['suffix'];
    }
    if (array_key_exists('label', $body)) {
        $patch['label'] = (string) $body['label'];
    }
    if (array_key_exists('caption', $body)) {
        $patch['caption'] = (string) $body['caption'];
    }
    if (array_key_exists('order', $body)) {
        $patch['order_index'] = (int) $body['order'];
    }
    $patch['updated_at'] = now_iso();
    DB::update('stats', $patch, 'stat_key = ?', [$key]);
    return map_stat(DB::one('SELECT * FROM stats WHERE stat_key = ?', [$key]));
}

/* ── Admin: certificates ───────────────────────────────── */

function admin_list_certificates(): array
{
    return list_certificates();
}

function upsert_certificate(string $key, array $body): array
{
    $existing = DB::one('SELECT * FROM certificates WHERE cert_key = ? LIMIT 1', [$key]);
    $now = now_iso();
    $fields = [
        'name'        => (string) ($body['name'] ?? ''),
        'description' => (string) ($body['description'] ?? ''),
        'file_url'    => (string) ($body['fileUrl'] ?? ''),
        'file_name'   => (string) ($body['fileName'] ?? ''),
        'updated_at'  => $now,
    ];
    if ($existing !== null) {
        DB::update('certificates', $fields, 'cert_key = ?', [$key]);
    } else {
        DB::insert('certificates', array_merge([
            'id' => new_id(),
            'cert_key' => $key,
            'created_at' => $now,
        ], $fields));
    }
    return map_certificate(DB::one('SELECT * FROM certificates WHERE cert_key = ? LIMIT 1', [$key]));
}

/* ── Admin: hero slides ────────────────────────────────── */

function sanitize_hero_body(array $body): array
{
    $out = [];
    foreach (['img', 'alt', 'eyebrow', 'line1', 'line2', 'desc', 'ctaLabel', 'ctaTo', 'secondaryLabel', 'secondaryTo'] as $field) {
        if (array_key_exists($field, $body)) {
            $out[$field] = is_array($body[$field]) ? '' : (string) $body[$field];
        }
    }
    if (array_key_exists('sortOrder', $body)) {
        $out['sortOrder'] = (int) $body['sortOrder'];
    }
    if (array_key_exists('active', $body)) {
        $out['active'] = boolish($body['active']);
    }
    return $out;
}

function hero_columns(array $data): array
{
    $columns = [
        'img' => 'img', 'alt' => 'alt', 'eyebrow' => 'eyebrow', 'line1' => 'line1',
        'line2' => 'line2', 'desc' => 'slide_desc', 'ctaLabel' => 'cta_label',
        'ctaTo' => 'cta_to', 'secondaryLabel' => 'secondary_label',
        'secondaryTo' => 'secondary_to', 'sortOrder' => 'sort_order', 'active' => 'active',
    ];
    $row = [];
    foreach ($data as $key => $value) {
        if (!isset($columns[$key])) {
            continue;
        }
        $column = $columns[$key];
        if ($key === 'active') {
            $row[$column] = $value ? 1 : 0;
        } elseif ($key === 'sortOrder') {
            $row[$column] = (int) $value;
        } else {
            $row[$column] = (string) $value;
        }
    }
    return $row;
}

function admin_list_hero_slides(): array
{
    $rows = DB::all('SELECT * FROM hero_slides ORDER BY sort_order ASC');
    return array_map('map_hero_slide', $rows);
}

function admin_create_hero_slide(array $body): array
{
    $data = sanitize_hero_body($body);
    if (empty($data['img'])) {
        fail(422, 'Slide image is required.');
    }
    $now = now_iso();
    $row = array_merge([
        'id' => new_id(),
        'img' => '', 'alt' => '', 'eyebrow' => '', 'line1' => '', 'line2' => '',
        'slide_desc' => '', 'cta_label' => 'Explore', 'cta_to' => '/products',
        'secondary_label' => '', 'secondary_to' => '', 'sort_order' => 0, 'active' => 1,
        'created_at' => $now, 'updated_at' => $now,
    ], hero_columns($data));
    DB::insert('hero_slides', $row);
    return map_hero_slide(DB::one('SELECT * FROM hero_slides WHERE id = ?', [$row['id']]));
}

function admin_update_hero_slide(string $id, array $body): ?array
{
    $existing = DB::one('SELECT * FROM hero_slides WHERE id = ?', [$id]);
    if ($existing === null) {
        return null;
    }
    $columns = hero_columns(sanitize_hero_body($body));
    $columns['updated_at'] = now_iso();
    DB::update('hero_slides', $columns, 'id = ?', [$id]);
    return map_hero_slide(DB::one('SELECT * FROM hero_slides WHERE id = ?', [$id]));
}

function admin_delete_hero_slide(string $id): ?array
{
    $row = DB::one('SELECT * FROM hero_slides WHERE id = ?', [$id]);
    if ($row === null) {
        return null;
    }
    DB::delete('hero_slides', 'id = ?', [$id]);
    return map_hero_slide($row);
}

/* ── Admin: industries (nested) ────────────────────────── */

function sanitize_industry_body(array $body): array
{
    $out = [];
    if (array_key_exists('name', $body)) {
        $out['name'] = trim((string) $body['name']);
    }
    if (array_key_exists('description', $body)) {
        $out['description'] = (string) $body['description'];
    }
    if (array_key_exists('icon', $body)) {
        $out['icon'] = (string) $body['icon'];
    }
    if (array_key_exists('sortOrder', $body)) {
        $out['sortOrder'] = (int) $body['sortOrder'];
    }
    if (array_key_exists('subIndustries', $body)) {
        $raw = $body['subIndustries'];
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        $subs = [];
        if (is_array($raw)) {
            foreach ($raw as $sub) {
                $subName = trim((string) ($sub['name'] ?? ''));
                if ($subName === '') {
                    continue;
                }
                $applications = [];
                if (isset($sub['applications']) && is_array($sub['applications'])) {
                    foreach ($sub['applications'] as $app) {
                        $applications[] = [
                            'name' => trim((string) ($app['name'] ?? '')),
                            'note' => (string) ($app['note'] ?? ''),
                        ];
                    }
                }
                $subs[] = ['name' => $subName, 'applications' => $applications];
            }
        }
        $out['subIndustries'] = $subs;
    }
    return $out;
}

function industry_columns(array $data): array
{
    $row = [];
    if (array_key_exists('name', $data)) {
        $row['name'] = (string) $data['name'];
    }
    if (array_key_exists('icon', $data)) {
        $row['icon'] = (string) $data['icon'];
    }
    if (array_key_exists('description', $data)) {
        $row['description'] = (string) $data['description'];
    }
    if (array_key_exists('subIndustries', $data)) {
        $row['sub_industries'] = json_enc($data['subIndustries']);
    }
    if (array_key_exists('sortOrder', $data)) {
        $row['sort_order'] = (int) $data['sortOrder'];
    }
    return $row;
}

function admin_list_industries(): array
{
    return list_industries();
}

function admin_create_industry(array $body): array
{
    $data = sanitize_industry_body($body);
    if (empty($data['name'])) {
        fail(422, 'Industry name is required.');
    }
    if (DB::one('SELECT id FROM industries WHERE LOWER(name) = LOWER(?) LIMIT 1', [$data['name']]) !== null) {
        fail(409, 'An industry with this name already exists.');
    }
    $now = now_iso();
    $row = array_merge([
        'id' => new_id(), 'name' => '', 'icon' => '', 'description' => '',
        'sub_industries' => json_enc([]), 'sort_order' => 0,
        'created_at' => $now, 'updated_at' => $now,
    ], industry_columns($data));
    DB::insert('industries', $row);
    return map_industry(DB::one('SELECT * FROM industries WHERE id = ?', [$row['id']]));
}

function admin_update_industry(string $id, array $body): ?array
{
    $existing = DB::one('SELECT * FROM industries WHERE id = ?', [$id]);
    if ($existing === null) {
        return null;
    }
    $data = sanitize_industry_body($body);
    if (isset($data['name']) && $data['name'] !== $existing['name']
        && DB::one('SELECT id FROM industries WHERE LOWER(name) = LOWER(?) AND id <> ? LIMIT 1', [$data['name'], $id]) !== null) {
        fail(409, 'An industry with this name already exists.');
    }
    $columns = industry_columns($data);
    $columns['updated_at'] = now_iso();
    DB::update('industries', $columns, 'id = ?', [$id]);
    return map_industry(DB::one('SELECT * FROM industries WHERE id = ?', [$id]));
}

function admin_delete_industry(string $id): ?array
{
    $row = DB::one('SELECT * FROM industries WHERE id = ?', [$id]);
    if ($row === null) {
        return null;
    }
    DB::delete('industries', 'id = ?', [$id]);
    return map_industry($row);
}
