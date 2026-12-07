<?php
// ── YE FILE KYA HAI: Saare API URLs ki list — kaunsa path, kaunsa method,
//    kaunsa function chalega. Naya endpoint yahin add hota hai. ──────────
/**
 * Routes — a 1:1 mirror of server/src/routes/index.js.
 * Same paths, same methods, same bodies, same response shapes.
 */

declare(strict_types=1);

/** Route table: [allowed methods, path regex, handler]. Order matters. */
function routes(): array
{
    return [
        [['GET'], '/health', 'h_health'],

        /* Public content */
        [['GET'], '/products', 'h_products'],
        [['GET'], '/products/([^/]+)', 'h_product_by_slug'],
        [['GET'], '/industries', 'h_industries'],
        [['GET'], '/stats', 'h_stats'],
        [['GET'], '/testimonials', 'h_testimonials'],
        [['GET'], '/certificates', 'h_certificates'],
        [['GET'], '/hero-slides', 'h_hero_slides'],
        [['GET'], '/site-content/([^/]+)', 'h_site_content'],

        /* Public writes (rate-limited) */
        [['POST'], '/enquiry', 'h_create_enquiry'],
        [['POST'], '/contact', 'h_create_contact'],

        /* Auth */
        [['POST'], '/auth/login', 'h_login'],
        [['POST'], '/auth/logout', 'h_logout'],
        [['GET'], '/auth/me', 'h_me'],

        /* Admin: inbox */
        [['GET'], '/admin/enquiries', 'h_admin_enquiries'],
        [['PATCH'], '/admin/enquiries/([^/]+)', 'h_admin_enquiry_update'],
        [['DELETE'], '/admin/enquiries/([^/]+)', 'h_admin_enquiry_delete'],
        [['GET'], '/admin/contacts', 'h_admin_contacts'],
        [['DELETE'], '/admin/contacts/([^/]+)', 'h_admin_contact_delete'],

        /* Admin: products */
        [['GET'], '/admin/products', 'h_admin_products'],
        [['POST'], '/admin/products', 'h_admin_product_create'],
        [['PATCH'], '/admin/products/([^/]+)', 'h_admin_product_update'],
        [['DELETE'], '/admin/products/([^/]+)', 'h_admin_product_delete'],

        /* Admin: testimonials */
        [['GET'], '/admin/testimonials', 'h_admin_testimonials'],
        [['POST'], '/admin/testimonials', 'h_admin_testimonial_create'],
        [['DELETE'], '/admin/testimonials/([^/]+)', 'h_admin_testimonial_delete'],

        /* Admin: stats */
        [['GET'], '/admin/stats', 'h_admin_stats'],
        [['PATCH'], '/admin/stats/([^/]+)', 'h_admin_stat_update'],

        /* Admin: certificates */
        [['GET'], '/admin/certificates', 'h_admin_certificates'],
        [['PUT'], '/admin/certificates/([^/]+)', 'h_admin_certificate_upsert'],

        /* Admin: hero slides */
        [['GET'], '/admin/hero-slides', 'h_admin_hero_slides'],
        [['POST'], '/admin/hero-slides', 'h_admin_hero_create'],
        [['PATCH'], '/admin/hero-slides/([^/]+)', 'h_admin_hero_update'],
        [['DELETE'], '/admin/hero-slides/([^/]+)', 'h_admin_hero_delete'],

        /* Admin: industries */
        [['GET'], '/admin/industries', 'h_admin_industries'],
        [['POST'], '/admin/industries', 'h_admin_industry_create'],
        [['PATCH'], '/admin/industries/([^/]+)', 'h_admin_industry_update'],
        [['DELETE'], '/admin/industries/([^/]+)', 'h_admin_industry_delete'],

        /* Admin: site content */
        [['GET'], '/admin/site-content', 'h_admin_site_content'],
        [['PUT'], '/admin/site-content/([^/]+)', 'h_admin_site_content_update'],

        /* Admin: accounts — "me" must be matched before the :id rule */
        [['GET'], '/admin/accounts', 'h_admin_accounts'],
        [['POST'], '/admin/accounts', 'h_admin_account_create'],
        [['PATCH'], '/admin/accounts/me/password', 'h_admin_own_password'],
        [['PATCH'], '/admin/accounts/([^/]+)/password', 'h_admin_account_password'],
        [['DELETE'], '/admin/accounts/([^/]+)', 'h_admin_account_delete'],

        /* Admin: uploads */
        [['POST'], '/admin/uploads/certificate', 'h_admin_upload_certificate'],
        [['POST'], '/admin/uploads/media', 'h_admin_upload_media'],
    ];
}

/** Current API path with the mount prefix (/api) and script name stripped. */
function api_path(): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    /* Apache sets SCRIPT_NAME to the real entry file (…/api/index.php). PHP's
       built-in server sets it to the requested path instead, so only trust it
       when it actually points at a .php file.
       A front controller included from a router script reports the URI here;
       in that case PHP_SELF/SCRIPT_NAME are not a mount prefix. */
    $base = substr($script, -4) === '.php' ? rtrim(dirname($script), '/') : '';
    if ($base !== '' && $base !== '/' && strpos($path, $base) === 0) {
        $path = substr($path, strlen($base));
    }
    if (strpos($path, '/api') === 0 && $base !== '/api') {
        $path = substr($path, 4);
    }
    if ($path === '' || $path === false) {
        $path = '/';
    }
    return '/' . ltrim($path, '/');
}

function dispatch(): void
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $path = api_path();
    foreach (routes() as [$verbs, $pattern, $handler]) {
        if (!in_array($method, $verbs, true)) {
            continue;
        }
        if (preg_match('#^' . $pattern . '$#', $path, $matches)) {
            $params = array_map('urldecode', array_slice($matches, 1));
            $handler(...$params);
            return;
        }
    }
    fail(404, 'Endpoint not found.');
}

/* ══════════════════════════════════════════════════════════
   Public handlers
   ══════════════════════════════════════════════════════════ */

function h_health(): void
{
    ok(['data' => [
        'status' => 'ok',
        'uptime' => (int) ($_SERVER['REQUEST_TIME'] ?? time()) > 0 ? max(0, time() - (int) $_SERVER['REQUEST_TIME']) : 0,
        'driver' => DB::driver(),
        'version' => PHPB_VERSION,
        'php' => PHP_VERSION,
    ]]);
}

function h_products(): void
{
    $products = list_products([
        'industry'      => (string) (query('industry') ?? ''),
        'category'      => (string) (query('category') ?? ''),
        'featured'      => (string) (query('featured') ?? ''),
        'certification' => (string) (query('certification') ?? ''),
        'search'        => (string) (query('search') ?? ''),
    ]);
    ok(['count' => count($products), 'data' => $products]);
}

function h_product_by_slug(string $slug): void
{
    $product = get_product_by_slug($slug);
    if ($product === null) {
        fail(404, 'Product not found.');
    }
    ok(['data' => $product]);
}

function h_industries(): void
{
    ok(['data' => list_industries()]);
}

function h_stats(): void
{
    ok(['data' => list_stats()]);
}

function h_testimonials(): void
{
    ok(['data' => list_testimonials(query('all') === 'true')]);
}

function h_certificates(): void
{
    ok(['data' => list_certificates()]);
}

function h_hero_slides(): void
{
    ok(['data' => list_hero_slides()]);
}

function h_site_content(string $key): void
{
    ok(['data' => get_site_content($key)]);
}

function h_create_enquiry(): void
{
    rate_limit('enquiry');

    (new Validator(request_body()))
        ->required('name', 'Please tell us your name.')
        ->email('email', 'Please enter a valid business email.')
        ->required('product', 'Please select a product.')
        ->required('quantity', 'Please enter an estimated quantity.')
        ->lengthBetween('phone', 7, 20, 'Please enter a valid phone number with country code.')
        ->optionalMax('message', 2000, 'Message is too long.')
        ->validate();

    $body = request_body();
    $enquiry = create_enquiry([
        'name'     => (string) ($body['name'] ?? ''),
        'company'  => (string) ($body['company'] ?? ''),
        'phone'    => (string) ($body['phone'] ?? ''),
        'email'    => (string) ($body['email'] ?? ''),
        'product'  => (string) ($body['product'] ?? ''),
        'quantity' => (string) ($body['quantity'] ?? ''),
        'message'  => (string) ($body['message'] ?? ''),
        'source'   => (string) ($body['source'] ?? 'website'),
    ]);

    if (!mail_enquiry_alert($enquiry)) {
        error_log('[mail] enquiry alert failed');
    }
    if (!mail_enquiry_confirmation($enquiry)) {
        error_log('[mail] confirmation failed');
    }

    ok([
        'message' => 'Sample request submitted successfully. Our team will contact you within 24 hours.',
        'data'    => ['id' => $enquiry['_id']],
    ], 201);
}

function h_create_contact(): void
{
    rate_limit('contact');

    (new Validator(request_body()))
        ->required('name', 'Please tell us your name.')
        ->email('email', 'Please enter a valid business email.')
        ->required('message', 'Please write a short message.')
        ->validate();

    $body = request_body();
    $contact = create_contact([
        'name'    => (string) ($body['name'] ?? ''),
        'email'   => (string) ($body['email'] ?? ''),
        'company' => (string) ($body['company'] ?? ''),
        'message' => (string) ($body['message'] ?? ''),
    ]);

    if (!mail_contact_alert($contact)) {
        error_log('[mail] contact alert failed');
    }

    ok([
        'message' => 'Message sent. We will get back to you within one business day.',
        'data'    => ['id' => $contact['_id']],
    ], 201);
}

/* ══════════════════════════════════════════════════════════
   Auth
   ══════════════════════════════════════════════════════════ */

function h_login(): void
{
    rate_limit('login');

    (new Validator(request_body()))
        ->email('email', 'Enter a valid email.')
        ->required('password', 'Enter your password.')
        ->validate();

    $body = request_body();
    $admin = find_admin_by_email((string) ($body['email'] ?? ''));
    if ($admin === null) {
        fail(401, 'Invalid email or password.');
    }
    if (!password_verify((string) ($body['password'] ?? ''), (string) $admin['password_hash'])) {
        fail(401, 'Invalid email or password.');
    }

    $token = jwt_sign([
        'sub'   => (string) $admin['id'],
        'email' => $admin['email'],
        'name'  => $admin['name'],
        'role'  => 'admin',
    ]);
    set_admin_cookie($token);

    ok([
        'message' => 'Signed in.',
        'data'    => ['id' => $admin['id'], 'name' => $admin['name'], 'email' => $admin['email']],
    ]);
}

function h_logout(): void
{
    clear_admin_cookie();
    ok(['message' => 'Signed out.']);
}

function h_me(): void
{
    $admin = require_admin();
    ok(['data' => ['id' => $admin['id'], 'email' => $admin['email'], 'name' => $admin['name']]]);
}

/* ══════════════════════════════════════════════════════════
   Admin: enquiries / contacts
   ══════════════════════════════════════════════════════════ */

function h_admin_enquiries(): void
{
    require_admin();
    $result = admin_list_enquiries([
        'status' => (string) (query('status') ?? ''),
        'q'      => (string) (query('q') ?? ''),
    ]);
    ok(['data' => $result['enquiries'], 'counts' => $result['counts']]);
}

function h_admin_enquiry_update(string $id): void
{
    require_admin();
    $status = strtoupper((string) (body_field('status') ?? ''));
    if (!in_array($status, ENQUIRY_STATUSES, true)) {
        fail(422, 'Status must be one of: ' . implode(', ', ENQUIRY_STATUSES) . '.');
    }
    $enquiry = admin_update_enquiry($id, ['status' => $status]);
    if ($enquiry === null) {
        fail(404, 'Enquiry not found.');
    }
    ok(['data' => $enquiry]);
}

function h_admin_enquiry_delete(string $id): void
{
    require_admin();
    if (admin_delete_enquiry($id) === null) {
        fail(404, 'Enquiry not found.');
    }
    ok(['message' => 'Enquiry deleted.']);
}

function h_admin_contacts(): void
{
    require_admin();
    ok(['data' => admin_list_contacts()]);
}

function h_admin_contact_delete(string $id): void
{
    require_admin();
    if (admin_delete_contact($id) === null) {
        fail(404, 'Message not found.');
    }
    ok(['message' => 'Message deleted.']);
}

/* ══════════════════════════════════════════════════════════
   Admin: products
   ══════════════════════════════════════════════════════════ */

function h_admin_products(): void
{
    require_admin();
    ok(['data' => admin_list_products()]);
}

function h_admin_product_create(): void
{
    require_admin();
    $body = request_body();
    $upload = handle_upload('image');
    if ($upload !== null) {
        $body['image'] = $upload['url'];
    }
    ok(['data' => admin_create_product($body)], 201);
}

function h_admin_product_update(string $id): void
{
    require_admin();
    $body = request_body();
    $upload = handle_upload('image');
    if ($upload !== null) {
        $body['image'] = $upload['url'];
    }
    $product = admin_update_product($id, $body);
    if ($product === null) {
        fail(404, 'Product not found.');
    }
    ok(['data' => $product]);
}

function h_admin_product_delete(string $id): void
{
    require_admin();
    if (admin_delete_product($id) === null) {
        fail(404, 'Product not found.');
    }
    ok(['message' => 'Product deleted.']);
}

/* ══════════════════════════════════════════════════════════
   Admin: testimonials / stats / certificates
   ══════════════════════════════════════════════════════════ */

function h_admin_testimonials(): void
{
    require_admin();
    ok(['data' => admin_list_testimonials()]);
}

function h_admin_testimonial_create(): void
{
    require_admin();
    ok(['data' => admin_create_testimonial(request_body())], 201);
}

function h_admin_testimonial_delete(string $id): void
{
    require_admin();
    if (admin_delete_testimonial($id) === null) {
        fail(404, 'Testimonial not found.');
    }
    ok(['message' => 'Testimonial deleted.']);
}

function h_admin_stats(): void
{
    require_admin();
    ok(['data' => admin_list_stats()]);
}

function h_admin_stat_update(string $key): void
{
    require_admin();
    $stat = admin_update_stat($key, request_body());
    if ($stat === null) {
        fail(404, 'Stat count not found.');
    }
    ok(['data' => $stat]);
}

function h_admin_certificates(): void
{
    require_admin();
    ok(['data' => admin_list_certificates()]);
}

function h_admin_certificate_upsert(string $key): void
{
    require_admin();
    ok(['data' => upsert_certificate($key, request_body())]);
}

/* ══════════════════════════════════════════════════════════
   Admin: hero slides
   ══════════════════════════════════════════════════════════ */

function h_admin_hero_slides(): void
{
    require_admin();
    ok(['data' => admin_list_hero_slides()]);
}

function h_admin_hero_create(): void
{
    require_admin();
    $body = request_body();
    $upload = handle_upload('image');
    if ($upload !== null) {
        $body['img'] = $upload['url'];
    }
    ok(['data' => admin_create_hero_slide($body)], 201);
}

function h_admin_hero_update(string $id): void
{
    require_admin();
    $body = request_body();
    $upload = handle_upload('image');
    if ($upload !== null) {
        $body['img'] = $upload['url'];
    }
    $slide = admin_update_hero_slide($id, $body);
    if ($slide === null) {
        fail(404, 'Slide not found.');
    }
    ok(['data' => $slide]);
}

function h_admin_hero_delete(string $id): void
{
    require_admin();
    if (admin_delete_hero_slide($id) === null) {
        fail(404, 'Slide not found.');
    }
    ok(['message' => 'Slide deleted.']);
}

/* ══════════════════════════════════════════════════════════
   Admin: industries
   ══════════════════════════════════════════════════════════ */

function h_admin_industries(): void
{
    require_admin();
    ok(['data' => admin_list_industries()]);
}

function h_admin_industry_create(): void
{
    require_admin();
    ok(['data' => admin_create_industry(request_body())], 201);
}

function h_admin_industry_update(string $id): void
{
    require_admin();
    $industry = admin_update_industry($id, request_body());
    if ($industry === null) {
        fail(404, 'Industry not found.');
    }
    ok(['data' => $industry]);
}

function h_admin_industry_delete(string $id): void
{
    require_admin();
    if (admin_delete_industry($id) === null) {
        fail(404, 'Industry not found.');
    }
    ok(['message' => 'Industry deleted.']);
}

/* ══════════════════════════════════════════════════════════
   Admin: site content
   ══════════════════════════════════════════════════════════ */

function h_admin_site_content(): void
{
    require_admin();
    ok(['data' => list_site_content()]);
}

function h_admin_site_content_update(string $key): void
{
    require_admin();
    ok(['data' => update_site_content($key, request_body())]);
}

/* ══════════════════════════════════════════════════════════
   Admin: accounts
   ══════════════════════════════════════════════════════════ */

function h_admin_accounts(): void
{
    require_admin();
    ok(['data' => list_admin_accounts()]);
}

function h_admin_account_create(): void
{
    require_admin();
    (new Validator(request_body()))
        ->required('name', 'Please enter a name.')
        ->email('email', 'Enter a valid email address.')
        ->minLength('password', MIN_PASSWORD_LEN, 'Password must be at least 8 characters.')
        ->validate();
    ok(['data' => create_admin_account(request_body())], 201);
}

function h_admin_own_password(): void
{
    $admin = require_admin();
    (new Validator(request_body()))
        ->required('currentPassword', 'Enter your current password.')
        ->minLength('newPassword', MIN_PASSWORD_LEN, 'New password must be at least 8 characters.')
        ->validate();
    $account = change_own_password($admin['id'], request_body());
    ok(['message' => 'Password updated.', 'data' => $account]);
}

function h_admin_account_password(string $id): void
{
    $admin = require_admin();
    if ($id === (string) $admin['id']) {
        fail(422, 'Use “Change password” to update your own password.');
    }
    (new Validator(request_body()))
        ->minLength('newPassword', MIN_PASSWORD_LEN, 'New password must be at least 8 characters.')
        ->validate();
    $account = reset_admin_password($id, request_body());
    ok(['message' => 'Password reset.', 'data' => $account]);
}

function h_admin_account_delete(string $id): void
{
    $admin = require_admin();
    ok(['message' => 'Account deleted.', 'data' => delete_admin_account($id, (string) $admin['id'])]);
}

/* ══════════════════════════════════════════════════════════
   Admin: uploads (certificates PDF / content media)
   ══════════════════════════════════════════════════════════ */

function h_admin_upload_certificate(): void
{
    require_admin();
    $upload = handle_upload('file');
    if ($upload === null) {
        fail(422, 'No file received.');
    }
    ok(['data' => ['url' => $upload['url'], 'name' => $upload['name']]], 201);
}

function h_admin_upload_media(): void
{
    require_admin();
    $upload = handle_upload('file');
    if ($upload === null) {
        fail(422, 'No file received.');
    }
    ok(['data' => ['url' => $upload['url'], 'name' => $upload['name']]], 201);
}
