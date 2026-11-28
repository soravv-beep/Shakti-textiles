# Deploying to Hostinger (shared hosting, PHP + MySQL)

Target: `https://shaktiglobaltex.com` on a Hostinger **shared** plan
(hPanel, PHP 8.x, MySQL, Apache). No Node.js anywhere in the runtime.

> Verified locally on **PHP 8.3.37** with **MySQL 8.0.46** and SQLite:
> 76/76 API checks pass on both drivers.

---

## 0. What you need before starting

| Item | Where |
|---|---|
| hPanel access | hpanel.hostinger.com |
| Domain pointing at Hostinger + free SSL on | hPanel → **Security → SSL** |
| A local build of the client | `npm run build --prefix client` → `client/dist` |
| This `php-backend/` folder | in the repo |

---

## 1. Create the database (hPanel → Databases → MySQL Databases)

1. **Create database** — note the three generated values:

   ```
   DB name   u123456789_shakti
   DB user   u123456789_shakti
   Password  <copy it>
   Host      localhost
   ```

2. Keep the password somewhere safe — it goes into `shakti-config.php` (§3), not
   into the repo.

## 2. Upload the files

Hostinger's file manager (or SFTP/`scp`) — the final layout must be exactly:

```
/home/u123456789/
├── shakti-config.php        ← secrets, OUTSIDE public_html (recommended)
└── domains/shaktiglobaltex.com/public_html/
    ├── .htaccess            ← php-backend/public_html.htaccess, renamed
    ├── index.html           ← client/dist/index.html
    ├── assets/              ← client/dist/assets/
    ├── api/                 ← php-backend contents
    │   ├── index.php
    │   ├── .htaccess
    │   ├── config.php       ← from config.example.php, filled in
    │   ├── lib/  seed/  tools/
    │   ├── data/            ← writable (0755)
    │   └── uploads/         ← NOT here, see below
    └── uploads/             ← writable (0755), outside api/
```

Notes:

* Upload **`client/dist/*`**, not the `client/` source folder. The ready-made
  `deploy/shakti-hostinger-php.zip` contains exactly this layout (dist at the
  zip root, `api/` and `uploads/` beside it): upload it **into `public_html`**
  and extract — nothing extra to rename except `api/config.php`.
* Do **not** upload `php-backend/data/*.sqlite`, `data/migrate.lock` or any
  local `config.php` (gitignored anyway).
* `uploads/` is a sibling of `api/`, which is why the API config says
  `uploads_dir => dirname(__DIR__) . '/uploads'`. Create it if it is missing;
  the backend writes its own `uploads/.htaccess` that disables PHP there.

## 3. Configure the secrets

Copy `config.example.php` → `public_html/api/config.php` (or, better, put the
same array in `shakti-config.php` one level above `public_html`, which is tried
as a second location).

Fill in at minimum:

```php
'app_env'       => 'production',
'client_origin' => 'https://shaktiglobaltex.com,https://www.shaktiglobaltex.com',
'jwt_secret'    => '<32+ random chars>',       // php -r "echo bin2hex(random_bytes(32));"
'db' => [
    'driver' => 'mysql',
    'host'   => 'localhost',
    'name'   => 'u123456789_shakti',
    'user'   => 'u123456789_shakti',
    'pass'   => '<db password>',
],
'admin_email'    => 'aman.bandhiya12@gmail.com',
'admin_password' => '',          // empty → imports the bcrypt hash from store.json
'notify_email'   => 'info@shaktiglobaltex.com',
```

`admin_password` stays empty on purpose: `migrate.php` copies the existing
bcrypt hash out of `seed/store.json`, so the current password keeps working.
If you would rather set a fresh one, put the plaintext here and it is hashed
with `password_verify`-compatible bcrypt during the migration.

**Production guard:** with `app_env = production`, the API refuses to log anyone
in while `jwt_secret` is empty, shorter than 32 characters, or still the
`CHANGE-ME…` placeholder. That is deliberate — don't "fix" it by switching to
`development`.

## 4. Set the PHP version and permissions

* hPanel → **Advanced → PHP Configuration**: PHP **8.1+** (8.3 preferred).
  Enable `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`.
* Permissions: `api/data` and `uploads` → `0755` (folders), files in them
  `0644`. If writes fail, try `0755` → `0775`.

## 5. Run the migration (once)

hPanel → **Advanced → Cron Jobs** is not needed; use **Terminal** (if your plan
has it) or the browser.

The web endpoint requires a shared secret. Set it in `config.php` **before**
uploading:

```php
'migrate_key' => '<a long random string>',
```

Then open:

```
https://shaktiglobaltex.com/api/migrate.php?key=<that exact string>
```

With `migrate_key` empty the endpoint answers **403** (it is disabled, not
open), and a wrong `?key=` also answers 403. CLI runs (`php migrate.php`) are
always allowed.

Expected output:

```
Driver: mysql
Schema ready.

Migration complete.

  products       43
  industries      5
  stats           4
  testimonials    3
  certificates    6
  hero_slides     5
  site_content    7
  admins          1
```

* Re-running is blocked by `api/data/migrate.lock`. Delete the lock (or pass
  `?force=1` together with the key) only if you really mean to re-import.
* The import is idempotent per collection *only* while the lock exists, so
  don't delete the lock casually on a live site with real enquiries.
* **After a successful migration, delete `api/migrate.php`** — it is the only
  endpoint that can rewrite the catalogue.

If the schema is missing later (fresh DB, restored backup without tables), the
API recreates empty tables on the first request automatically, but the data has
to come from the migration.

## 6. Public HTML `.htaccess`

Copy `php-backend/public_html.htaccess` to `public_html/.htaccess`. It does
three things that matter:

1. Forces HTTPS (matching Hostinger's proxy header too).
2. SPA fallback: `/products`, `/admin`, … → `index.html`, but **only when the
   path is not a real file** — a directory check would 301 `/products` to
   `/products/` and break React Router.
3. Serves `/api/*` untouched, blocks `*.sql`, `*.json`, `*.lock`, `config.php`.

`public_html/api/.htaccess` (already in `php-backend/`) does the API routing and
blocks everything except `index.php`.

## 7. Verify after deploy

```bash
# 1. API is alive and on MySQL
curl -s https://shaktiglobaltex.com/api/health
#    {"success":true,"data":{"status":"ok","driver":"mysql",…}}

# 2. Catalogue is imported
curl -s https://shaktiglobaltex.com/api/products | grep -o '"count":43'

# 3. The SPA loads and deep links don't 404
curl -sI https://shaktiglobaltex.com/products | head -1

# 4. Full API suite against production (creates and deletes its own rows)
cd php-backend
BASE_URL=https://shaktiglobaltex.com/api \
EMAIL=aman.bandhiya12@gmail.com PASSWORD='<admin password>' \
bash tools/smoke.sh
```

Then in a browser: home page renders, product images load from `/uploads/…`,
enquiry form submits, `/admin` login works, uploading a product image works
(that's the multipart path).

## 8. Email

Default is PHP `mail()`, which works on Hostinger once the domain's mail is on
their platform. Set `notify_email` to the inbox that should receive enquiries.
For SMTP instead (recommended once you have a mailbox):

```php
'mail' => [
    'transport' => 'smtp',
    'host'      => 'smtp.hostinger.com',
    'port'      => 465,
    'user'      => 'info@shaktiglobaltex.com',
    'pass'      => '<mailbox password>',
    'secure'    => 'ssl',
    'from'      => 'Shakti Global Tex <info@shaktiglobaltex.com>',
],
```

Mail failure never fails the request: the enquiry is stored first, so nothing is
lost if the mail server is down (the error goes to the PHP error log). SMTP
connect/read timeouts are 8 seconds so a slow mail server cannot leave the form
hanging. Alerts use the enquirer's address as `Reply-To`, so hitting reply in
the inbox answers the buyer (the confirmation mail uses `notify_email`).

**Deliverability (do this once):** the `From:` address must belong to the
domain. In hPanel → **Emails**, create the mailbox you send from, then publish
the SPF record hPanel shows for the domain (Hostinger's own is
`v=spf1 include:_spf.mail.hostinger.com ~all`) and enable **DKIM** for that
domain in the same screen. Without SPF/DKIM, Gmail/Outlook will junk the
alerts even though `mail()` succeeds.

## 9. Backups

The database is the site now:

* hPanel → **Files → Backups** for the files.
* hPanel → **Databases → phpMyAdmin → Export** for the data (do this before any
  update). Keep `uploads/` in the same backup — the DB stores only the paths.

## 10. Troubleshooting

| Symptom | Cause / fix |
|---|---|
| `/api/health` returns HTML or 404 | `api/.htaccess` missing, or `mod_rewrite` off — the `FallbackResource` block covers that |
| `driver: "sqlite"` in production | MySQL connection failed; check name/user/pass and that `pdo_mysql` is enabled. The error is in the PHP error log. Set `'allow_sqlite_fallback' => false` (as in `config.example.php`) and the API answers **500** instead, with the reason in the log |
| Every image under `/uploads` returns 500 | an old copy of `uploads/.htaccess` with a bare `php_flag` on a PHP-FPM host — delete that file, the API rewrites it with `mod_php` guards on the next upload |
| Login returns 500 "JWT_SECRET is missing or too weak" | set a 32+ char `jwt_secret` |
| Login works, but the cookie is dropped | SSL not active yet, or `client_origin` doesn't match the exact origin (scheme + host, no trailing slash) |
| 403 on every API call | your browser sent a different `Origin`; add it to `client_origin` |
| Uploads 500 / files missing | `uploads/` not writable, or `uploads_dir` points outside `public_html` |
| Images 404 but DB has paths | `uploads/` was not uploaded next to `api/`, or `.htaccess` blocks the extension |
| `/products` redirects to `/products/` | the root `.htaccess` has a directory (`-d`) condition — remove it |
| Migration says "already completed" | `api/data/migrate.lock` exists; delete it deliberately |
| An image upload fails with "larger than the server accepts" | the host's `post_max_size` / `upload_max_filesize` is below the file. hPanel → **Advanced → PHP Configuration** raises both to 8M/8M+ |
| `/products` answers 301 then 200 | expected: `client/dist/products/` is a real folder, so Apache's `DirectorySlash` adds the trailing slash. React Router renders `/products/` normally |
| `/api/lib/repo.php` or `/api/seed/store.json` is reachable | `api/.htaccess` is missing or mod_rewrite is off. Those folders must answer **403** |
| Admin pages appear in Google | keep `robots.txt` (blocks `/admin`) and the SPA's `noindex` meta. Optionally add `X-Robots-Tag: noindex` for `/admin*` at server level if the panel allows custom headers |
| Any 500 | hPanel → **Advanced → Error Log**, or `api/data/` — the API logs with `error_log()` |
