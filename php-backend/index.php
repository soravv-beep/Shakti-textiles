<?php
// ── YE FILE KYA HAI: API ka main darwaza. Har /api/* request yahin aati hai;
//    routes.php se sahi function bulata hai aur JSON reply bhejta hai. ──────
/**
 * Shakti Global Tex — PHP API front controller.
 * Deployed at public_html/api/index.php; every /api/* request is rewritten here.
 */

declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';

php_bootstrap();

/* Any uncaught error becomes a JSON 500 instead of an HTML stack trace. */
set_exception_handler(static function (Throwable $e): void {
    error_log('[php-api] uncaught: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode([
        'success' => false,
        'message' => 'Something went wrong on our side. Please try again.',
    ]);
});

require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/validate.php';
require __DIR__ . '/lib/ratelimit.php';
require __DIR__ . '/lib/uploads.php';
require __DIR__ . '/lib/mailer.php';
require __DIR__ . '/lib/repo.php';
require __DIR__ . '/lib/routes.php';

/* CORS first: a blocked origin must fail before anything else runs. */
apply_cors();

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/* Make sure the schema exists (idempotent, cheap) so a fresh deploy works
   even before migrate.php has been run. */
try {
    if (!DB::tableExists('products')) {
        DB::install();
    }
} catch (Throwable $e) {
    error_log('[php-api] schema check failed: ' . $e->getMessage());
}

dispatch();
