# Shakti Global Tex — PHP backend (`php-backend/`)

A drop-in replacement for the Node/Express API in `server/`, written in plain PHP
8.1+ with **PDO + MySQL**. It exists because the site now runs on **Hostinger
shared hosting**, which offers PHP + MySQL but no Node.js process.

* Same routes, same JSON envelope, same validation messages — the React client
  is **unchanged** (`client/src/lib/api.js` already uses `VITE_API_URL || ''`,
  i.e. same-origin `/api`).
* Driver: **MySQL** on the host, **SQLite** automatically when MySQL is
  unreachable (local dev, previews, or a bad DB password) — the same SQL runs on
  both.
* No Composer, no framework, no build step. Upload the folder and it runs.

---

## 1. What is in here

```
php-backend/
├── index.php              front controller — every /api/* request lands here
├── .htaccess              rewrites /api/* → index.php, blocks internals
├── config.example.php     template — copy to config.php on the host
├── config.php             LOCAL DEV ONLY (SQLite, gitignored — never deploy)
├── schema.sql             MySQL DDL, generated from the code (see §6)
├── migrate.php            one-time import of seed/store.json → database
├── seed/store.json        full data export from the Node backend
├── public_html.htaccess   the site-root .htaccess (HTTPS + SPA fallback)
├── lib/
│   ├── bootstrap.php      config lookup, JSON helpers, multipart PATCH parser
│   ├── db.php             PDO wrapper + schema (single source of truth)
│   ├── auth.php           JWT HS256 in an httpOnly cookie, require_admin()
│   ├── validate.php       express-validator-equivalent rules
│   ├── ratelimit.php      file-based limiter (20 req / 15 min / IP)
│   ├── uploads.php        extension + MIME whitelist, 5 MB cap, random names
│   ├── mailer.php         mail() by default, optional SMTP
│   ├── repo.php           data layer + camelCase ⇄ column mappers
│   └── routes.php         route table + all handlers
├── tools/
│   ├── smoke.sh           76-check end-to-end API test
│   └── gen-schema.php     regenerates schema.sql from DB::schemaStatements()
├── data/                  runtime: SQLite file, rate-limit counters, migrate.lock
└── uploads/               product images + certificate PDFs (writable)
```

## 2. Local development (SQLite, zero setup)

```bash
cd php-backend
php migrate.php            # imports seed/store.json into data/shakti.sqlite
php -S 127.0.0.1:5000 ../.tools/router.php   # or: php -S 127.0.0.1:5000 -t .
```

Then run the client as usual (`cd client && npm run dev`) — Vite proxies `/api`
and `/uploads` to port 5000, so the React app talks to PHP instead of Express
with **no code change**. Keep the Node API stopped, or move one of them to
another port.

Any static file server works; the `.tools/router.php` helper only exists so
`/uploads/*` is served during local testing.

## 3. Testing against MySQL

The backend picks MySQL whenever `db.driver = 'mysql'` and the connection works.
To test the real production path locally without touching an existing MySQL
service, run a throwaway server on another port:

```bash
# once — a separate datadir, empty root password, port 3307
mysqld --no-defaults --initialize-insecure \
       --basedir="…/MySQL Server 8.0" --datadir="$PWD/.tools/mysql-data"
mysqld --no-defaults --basedir="…/MySQL Server 8.0" \
       --datadir="$PWD/.tools/mysql-data" --port=3307 --bind-address=127.0.0.1 &

mysql -u root -h 127.0.0.1 -P 3307 \
      -e "CREATE DATABASE shakti_php_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Point the app at it with environment variables (they override `config.php` only
when no `config.php` exists — so rename it aside for the test, or just edit it):

```bash
DB_DRIVER=mysql DB_HOST=127.0.0.1 DB_PORT=3307 DB_NAME=shakti_php_test \
DB_USER=root DB_PASS= DB_ALLOW_SQLITE_FALLBACK=0 \
JWT_SECRET=local-dev-secret-0123456789abcdef0123456789abcdef \
APP_ENV=development \
php migrate.php --force
```

## 4. Smoke test

`tools/smoke.sh` exercises every endpoint (public reads, filters, 404s,
validation, malformed JSON, CORS, auth, CRUD, multipart uploads, status
pipeline, account rules, logout). It restores the seed values it changes and
deletes the rows it creates, so it is safe to run against a live database.

```bash
BASE_URL=http://127.0.0.1:5000/api \
EMAIL=aman.bandhiya12@gmail.com PASSWORD='Bandhiya@11' \
PHP_BIN=php bash tools/smoke.sh
```

Result on this build: **76 passed, 0 failed** on SQLite *and* on MySQL 8.0.46.

## 5. API contract (identical to the Node backend)

Envelope: success `{ "success": true, "data": … }`, failure
`{ "success": false, "message": "…", "errors": [{ "field", "message" }] }`.
Lists also return `count`/`total`. Records expose `_id` (16-char id, same shape
as the old Mongo ids), camelCase fields and ISO-8601 date strings.

**Public**

| Method | Endpoint |
|---|---|
| GET | `/api/health` → `{status, uptime, driver, version, php}` |
| GET | `/api/products` — `?industry= &category= &featured= &certification= &search=` |
| GET | `/api/products/:slug` |
| GET | `/api/industries` · `/api/stats` · `/api/testimonials?all=true` |
| GET | `/api/certificates` · `/api/hero-slides` |
| GET | `/api/site-content/:key` |
| POST | `/api/enquiry` · `/api/contact` (rate-limited, validated, mails the team) |

**Admin (JWT httpOnly cookie)**

```
POST  /api/auth/login              POST /api/auth/logout        GET /api/auth/me
GET   /api/admin/enquiries         PATCH /api/admin/enquiries/:id   DELETE …
GET   /api/admin/contacts          DELETE /api/admin/contacts/:id
GET   /api/admin/products          POST  /api/admin/products   (multipart image)
PATCH /api/admin/products/:id      DELETE /api/admin/products/:id
GET   /api/admin/testimonials      POST  …                     DELETE /api/admin/testimonials/:id
GET   /api/admin/stats             PATCH /api/admin/stats/:key
GET   /api/admin/certificates      PUT   /api/admin/certificates/:key
GET   /api/admin/hero-slides       POST/PATCH/DELETE /api/admin/hero-slides[/:id]
GET   /api/admin/industries        POST/PATCH/DELETE /api/admin/industries[/:id]
GET   /api/admin/site-content      PUT   /api/admin/site-content/:key
GET   /api/admin/accounts          POST  /api/admin/accounts
PATCH /api/admin/accounts/me/password   PATCH /api/admin/accounts/:id/password
DELETE /api/admin/accounts/:id
POST  /api/admin/uploads/certificate    POST /api/admin/uploads/media
```

## 6. Schema

`lib/db.php → DB::schemaStatements()` is the single source of truth; `index.php`
creates missing tables on the first request, so a fresh deploy works before you
run anything. Regenerate the reference SQL after changing it:

```bash
php tools/gen-schema.php > schema.sql
```

Design choices:

| Decision | Why |
|---|---|
| `VARCHAR(32)` ISO strings for dates | no MySQL/SQLite `DATETIME` dialect mismatch |
| arrays/objects as `TEXT` JSON | same shape as the old store, mapped in `repo.php` |
| unique strings `VARCHAR(191)` | fits the 767-byte index limit on older InnoDB |
| reserved words avoided (`stat_key`, `cert_key`, `content_key`, `order_index`, `slide_desc`) | portable DDL |
| secondary indexes created best-effort | MySQL has no `CREATE INDEX IF NOT EXISTS` |

## 7. Parity notes (behaviour kept on purpose)

* Enquiry statuses are `NEW → CONTACTED → QUOTED → CLOSED` (the code's list, not
  the marketing brief's "won/lost").
* `PUT /admin/site-content/:key` rejects a top-level array with 422
  "Content must be a JSON object." — the client always sends an object.
* Deleting yourself, or the last remaining admin, returns 422.
* `PATCH /admin/accounts/me/password` is matched before `:id/password`.
* `GET /site-content/:key` returns the object only (no `_id`/timestamps).
* Admin `PATCH` with a multipart body works — PHP does not parse multipart for
  PATCH, so `bootstrap.php` does it manually (the admin forms depend on it).
* Foreign `Origin` → 403, before auth runs. `OPTIONS` → 204.
* Production refuses to issue a token if `JWT_SECRET` is missing or under 32 chars.
* `db.allow_sqlite_fallback => false` on the host: a wrong MySQL password then
  answers 500 with a `[db] MySQL connection failed…` log line instead of quietly
  serving an empty SQLite catalogue. Local dev keeps the fallback (or set
  `DB_ALLOW_SQLITE_FALLBACK=0` to reproduce production).
* `migrate.php` over HTTP needs `migrate_key` configured **and** matched via
  `?key=`; with no key set the endpoint is disabled (403). CLI runs are
  unaffected. This is why the guide can safely ask you to upload the file.
* `tools/smoke.sh` leaves no rows behind: the content test edits the existing
  `welcome` block, restores it (with an exit-trap safety net), and deletes
every record it creates.
* Uploaded SVGs are scanned and **rejected** when they contain `<script>`,
  event handlers (`onload=…`) or other script vectors — an SVG served from our
  own origin would otherwise be stored XSS against the admin session.
* Upload limits follow the host: the advertised maximum is
  `min(config max_upload_bytes, php.ini upload_max_filesize)`, and a body larger
  than `post_max_size` answers **413** with the real limit instead of a
  misleading "field is required" 422.
* `api/.htaccess` answers **403** for `/api/lib/…`, `/api/seed/…`, `/api/tools/…`,
  `/api/data/…` and every dotfile: they are real files, but they are not URLs.
* `/admin` is kept out of search results by `robots.txt` (shipped in the client)
  plus a `noindex` meta tag the SPA sets on those routes.

## 8. Legacy: the Node backend in `server/`

`server/` is **kept, not deleted**, as the reference implementation and for
anyone who wants to run the site on a VPS/Render with Node 20. It is no longer
the production target: Hostinger shared hosting cannot run a Node process.
Both backends read the same seed data (`server/src/seed/seedData.js` ⇄
`php-backend/seed/store.json`) and speak the same API.

Deployment steps: see **[DEPLOY-HOSTINGER.md](DEPLOY-HOSTINGER.md)**.
