# Shakti Global Tex — Full-Stack B2B Website

Proof-led, export-grade website for a handcrafted home-textile manufacturer
(rugs, cushions, poufs, bathmats and throws — Panipat, India). React + Vite +
Tailwind frontend, Express + MongoDB backend, with an admin dashboard for
enquiries, catalogue and content.

> All numbers, people and certifications in the seed data are **placeholders**
> for the client to verify — every figure is editable via `/admin` (no deploys
> needed for content changes).

---

## Quick start (zero config)

```bash
# 1. Backend — http://localhost:5000
cd server && npm install && npm run dev

# 2. Frontend — http://localhost:5173 (proxies /api and /uploads to :5000)
cd client && npm install && npm run dev
```

Without `MONGODB_URI` the API runs on a built-in **file-backed store**
(`server/data/store.json`) pre-seeded with the full catalogue — perfect for
demos. Enquiries, admin accounts and content edits survive restarts; delete that
file to re-seed. Set `MONGODB_URI` for real hosting (the API switches to Mongo
automatically).

## Production mode (MongoDB Atlas)

```bash
cd server
cp .env.example .env        # set MONGODB_URI, JWT_SECRET, SMTP*, CLIENT_ORIGIN
npm run seed                # upserts admin + all site content into Mongo
npm start
```

Admin login credentials come from `ADMIN_EMAIL` / `ADMIN_PASSWORD` (in `server/.env`
for local dev, in the host's env vars for production). The built-in fallback is a
dev-only account — always set your own before going live.
The admin UI lives at `/admin` and is intentionally **not linked** from public navigation.

---

## Architecture

```
├── client/                    React 18 + Vite + Tailwind (strict 4-color tokens)
│   ├── src/components/        hero, stat-strip, cert-grid, product cards,
│   │                          industry explorer, timeline, testimonials,
│   │                          enquiry modal, chat widget (all reusable)
│   ├── src/pages/             Home, Products, ProductDetail,
│   │                          About, Contact, 404 + admin/*
│   ├── src/lib/api.js         TanStack Query hooks for every endpoint
│   └── tailwind.config.js     ruby / blush / crimson / bordeaux tokens
└── server/                    Node + Express REST API
    ├── src/models/            Mongoose schemas (7 collections)
    ├── src/controllers/       public / enquiry / auth / admin
    ├── src/routes/            endpoint wiring + validation + rate limits
    ├── src/middleware/        JWT auth, express-validator, multer, errors
    ├── src/services/          uniform data layer (Mongo ⇄ memory), mailer
    ├── src/store/             zero-config in-memory store
    ├── src/seed/              seed script + editable seed data
    └── uploads/               product images + certificate PDFs (multer)
```

### Production target: Hostinger shared hosting (PHP + MySQL)

Shared hosting has **no Node.js process**, so the API also exists as plain PHP in
**`php-backend/`** — same routes, same JSON contract, same validation messages
(`/api/*`, `{success,data}`, `errors:[{field,message}]`). The React client needs
no changes: `client/src/lib/api.js` already calls same-origin `/api`.

* Deploy steps: **[`php-backend/DEPLOY-HOSTINGER.md`](php-backend/DEPLOY-HOSTINGER.md)**
* Backend reference: **[`php-backend/README.md`](php-backend/README.md)**

> `server/` (Node + Express) is **legacy**: kept as the reference implementation
> and for VPS/Render deployments, but it is not what the live site runs on.

### Design system (enforced in `tailwind.config.js` + `index.css`)

| Token | Hex | Use |
|---|---|---|
| `ruby` | `#9B111E` | eyebrows, stat numbers, links, active states, timeline circles |
| `blush` | `#FBE4E3` | light section background, dark-section text |
| `crimson` | `#D72638` | CTAs, chat bubble, badges — never large fills, never small text |
| `bordeaux` | `#3F0D12` | dark bands, footer, body text on light, hero base |

All stat numbers render with `font-variant-numeric: tabular-nums`.
Hover states darken (crimson→ruby→bordeaux); gradients appear only in hero +
closing banner.

---

## API

**Public**

| Method | Endpoint | Notes |
|---|---|---|
| GET | `/api/health` | uptime probe |
| GET | `/api/products` | `?industry=&category=&featured=&certification=&search=` |
| GET | `/api/products/:slug` | 404 handled in UI |
| GET | `/api/industries` | 3-level nested data |
| GET | `/api/stats` | homepage stat strip |
| GET | `/api/testimonials` | `?all=true` includes unfeatured |
| GET | `/api/certificates` | includes PDF URLs when uploaded |
| GET | `/api/hero-slides` | homepage hero slider |
| GET | `/api/site-content/:key` | editable blocks: welcome, process, closingCta, trustedBy, about, contactPage, footer |
| POST | `/api/enquiry` | rate-limited, validated, emails via Nodemailer |
| POST | `/api/contact` | rate-limited, validated |

**Admin (JWT httpOnly cookie)**

```
POST   /api/auth/login            POST /api/auth/logout     GET /api/auth/me
GET    /api/admin/enquiries       PATCH  /api/admin/enquiries/:id   (status pipeline)
GET    /api/admin/contacts        DELETE /api/admin/contacts/:id   (Contact-page messages)
GET    /api/admin/products        POST /api/admin/products   (multipart image)
PATCH  /api/admin/products/:id    DELETE /api/admin/products/:id
GET    /api/admin/testimonials    POST /api/admin/testimonials
DELETE /api/admin/testimonials/:id
GET    /api/admin/stats           PATCH /api/admin/stats/:key
GET    /api/admin/certificates    PUT /api/admin/certificates/:key
GET    /api/admin/hero-slides     POST/PATCH/DELETE /api/admin/hero-slides[/:id]
GET    /api/admin/industries      POST/PATCH/DELETE /api/admin/industries[/:id]
GET    /api/admin/site-content    PUT /api/admin/site-content/:key
GET    /api/admin/accounts        POST /api/admin/accounts
PATCH  /api/admin/accounts/:id/password    PATCH /api/admin/accounts/me/password
DELETE /api/admin/accounts/:id
POST   /api/admin/uploads/certificate   (PDF upload → returns URL)
POST   /api/admin/uploads/media         (image upload for content blocks)
```

All POST submissions return human-readable success/error messages; validation
errors arrive as `{ errors: [{ field, message }] }` for inline form display.

## Form UX contract

Inline validation on blur → submit disabled while POST is in flight (spinner) →
success toast + reset on 200 → friendly retry state on failure. No silent failures.

## Deployment

### Live: Hostinger shared hosting — PHP + MySQL

Use **`php-backend/`** plus `client/dist`. Full walkthrough:
[`php-backend/DEPLOY-HOSTINGER.md`](php-backend/DEPLOY-HOSTINGER.md).

### Node alternative: one Render service (API + built client)

The Express app serves `client/dist` itself, so there is no separate frontend
to configure and no CORS to get wrong.

| Render setting | Value |
|---|---|
| Build command | `npm run build` |
| Start command | `npm run start` (or the `Procfile`) |
| Health check path | `/api/health` |

Env vars to set (Dashboard → Environment):

```
NODE_ENV=production
JWT_SECRET=<long random string>        # mandatory — the server refuses to boot without it
ADMIN_EMAIL=you@yourdomain.com
ADMIN_PASSWORD=<strong password>       # used only when the admin list is empty
CLIENT_ORIGIN=https://your-app.onrender.com   # optional: same-origin is always allowed
MONGODB_URI=mongodb+srv://…            # strongly recommended, see below
```

### Hostinger (shared hosting with Node.js, or a VPS)

Hostinger disks are **persistent**, so the file store and uploaded images survive
deploys — Mongo is optional there. Keep `server/data/store.json` and
`server/uploads/` in your backups; they are the database.

**Shared hosting (hPanel → Advanced → Node.js):**

1. Build locally: `npm run build --prefix client` → produces `client/dist`.
2. Upload `server/` (without `node_modules`), `client/dist/`, and the root
   `package.json` so the layout stays `…/server` + `…/client/dist` next to each other.
3. hPanel → Node.js → Create Application: root `server`, startup file
   `src/server.js`, Node 20 → then **Run NPM Install**.
4. Environment variables (hPanel panel or `server/.env`): `NODE_ENV=production`,
   `JWT_SECRET`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `CLIENT_ORIGIN=https://yourdomain.com`.
   Do **not** set `PORT` — the host injects it. A unix socket path in `PORT` is
   supported too.
5. Install the free SSL **before** signing in: cookies are `secure` in production,
   so login only works over HTTPS.
6. Restart, then check `/api/health` (expect the site to load, `driver: memory`)
   and `/admin`.
7. If uploads fail with `EACCES`, `chmod -R 775 server/uploads server/data`.

**VPS (Ubuntu):** `git clone` → `npm ci` (root, server, client with `--include=dev`)
→ `npm run build --prefix client` → `server/.env` → `pm2 start server/src/server.js`
→ Nginx proxy to port 5000 with `client_max_body_size 6M;` → `certbot --nginx`.

### Data persistence (read this before going live)

Without `MONGODB_URI` the API uses the file store (`server/data/store.json`).
It seeds itself with the full catalogue on first boot, so the site **works** on a
fresh deploy — but most hosts wipe the disk on redeploy/restart, which discards
enquiries, uploaded images and admin edits.

- Set `MONGODB_URI` (free Atlas M0 tier) for real data, then run
  `npm run seed` once against that database.
- Uploaded images live in `server/uploads/` (gitignored). On ephemeral disks they
  vanish with the disk — use S3/R2/Cloudinary if you upload product photos in
  production.
- Add `MONGO_IP_ALLOWLIST=0.0.0.0/0` in Atlas (Render's outbound IPs are dynamic).

### Split deploy (client on Vercel/Netlify, API elsewhere)

Only if you really want two hosts: build the client with
`VITE_API_URL=https://api.example.com` (+ `VITE_WHATSAPP_NUMBER`), and add that
origin to the API's `CLIENT_ORIGIN`. Admin cookies are `sameSite=strict`, so the
admin console must be served from the **same site** as the API — keep `/admin`
on the API host.

### Security defaults

- CORS: allow-list (`CLIENT_ORIGIN`) **plus** the app's own origin, so same-origin
deploys work without extra config; foreign origins get 403.
- JWTs are httpOnly, `secure`, `sameSite=strict` cookies in production.
- Login/enquiry endpoints are rate-limited per IP (20 requests / 15 min) and
`trust proxy` is enabled in production so Render's `X-Forwarded-For` is used.
- Change the default admin password and remove it from this README before go-live.

## Verified end-to-end

- All public endpoints + admin CRUD smoke-tested with curl (auth, validation, filters)
- Browser-tested: hero → sections, enquiry modal (blur validation, spinner,
  success toast, DB write), pre-filled product field, 3-level industry explorer,
  contact form, admin login → inbox → status change, client production build
