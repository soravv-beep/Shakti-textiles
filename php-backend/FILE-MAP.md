# SHAKTI GLOBAL TEX — ZIP FILE MAP (kaunsi file kya karti hai)

> Is zip ko seedha `public_html` me extract karo. Neeche har file ka kaam likha hai.
> File ke naam **badle nahi ja sakte** — `index.html`, `.htaccess`, `api/index.php`,
> `assets/*` sab inhi naam se server dhoondhta hai. Pehchan ke liye har file ke
> top pe `YE FILE KYA HAI` comment daal diya gaya hai.

---

## 1. Site root (public_html ke andar)

| File | Kya hai / kya karti hai |
|---|---|
| `index.html` | Website ka single page shell. React app `assets/*.js` se chalta hai, saara content yahin render hota hai. SEO/OG tags bhi isi me hain. |
| `.htaccess` | Site ke rules: HTTPS force, clean URLs (React Router ke liye SPA fallback), 301 `/products` → `/products/`, security headers, asset cache 1 saal, `/admin` noindex, internal files block. |
| `assets/index-DwYWUW2T.js` | Poora React app ek bundle me (product pages, admin panel, forms). Naam me hash hai — Vite build ka normal output, cache busting ke liye. |
| `assets/index-D1gniw3J.css` | Poori site ki styling (Tailwind build) — ruby/blush/bordeaux colour tokens, Inter font. |
| `logo.png` | Favicon + apple-touch-icon + header logo. |
| `robots.txt` | Google ko kya crawl karna hai / kya nahi (`/admin` disallow). |
| `sitemap.xml` | 47 public URLs ki list (SEO ke liye). |
| `_FILE-MAP.md` | Yahi guide. `.htaccess` ise browser se block karta hai, sirf File Manager me dikhega. |
| `hero/*.jpg` | Home page ke 6 hero images — `hero-1..hero-5.jpg` + `carpet-showroom.jpg`. |
| `products/<category>/N.jpg` | Seeded product images. Categories: `bathmat`, `pillow`, `pouf`, `rugs`, `throw`. Numbers = product ka order. |

## 2. `api/` — PHP backend (e.g. `https://site.com/api/health`)

| File | Kya karta hai |
|---|---|
| `api/index.php` | **Front controller.** Har `/api/*` request yahin aati hai; `routes.php` se sahi handler bulata hai, JSON reply deta hai, uncaught error ko JSON 500 banata hai. |
| `api/.htaccess` | api folder ke andar rules: sab kuch `index.php` pe rewrite, aur `lib/`, `seed/`, `data/`, dotfiles browser se block. |
| `api/config.example.php` | **Settings ka sample.** Iski copy `config.php` banao aur DB/mail/JWT/migrate_key bharo. Ye file hi deploy ke baad edit karni hoti hai. |
| `api/migrate.php` | **Ek baar chalne wali import script.** `seed/store.json` ka data DB me daalti hai (1 admin, 43 products, 5 industries, 4 stats, 3 testimonials, 6 certificates, 5 hero slides, 7 content blocks). CLI ya `?key=<migrate_key>` se chalti hai, lock file lagati hai. Kaam ke baad delete kar dena. |
| `api/schema.sql` | MySQL tables ka reference structure (10 tables). `migrate.php`/`db.php` isi shape ko follow karte hain; manual import ki zaroorat nahi. |
| `api/lib/bootstrap.php` | Sabse pehle load hoti hai — config load, JSON response envelope `{success,data}`, request body parse (JSON + multipart PATCH), oversized body guard, client IP. |
| `api/lib/db.php` | PDO connection + `CREATE TABLE` statements. Driver: MySQL (production), SQLite fallback (sirf local). |
| `api/lib/routes.php` | Saare API endpoint ki table: path + method + handler. Naya endpoint yahin add hota hai. |
| `api/lib/repo.php` | Data layer — products, enquiries, admins, site content, hero slides, testimonials… saari SQL isi file me. |
| `api/lib/validate.php` | Input validation — galat field par `422` + `errors:[{field,message}]`. |
| `api/lib/auth.php` | Admin login/session — JWT (HS256) httpOnly cookie me, password bcrypt hash. |
| `api/lib/uploads.php` | Image/PDF upload — size + mime whitelist, random filename, `uploads/` me PHP na chale. |
| `api/lib/mailer.php` | Email — admin ko enquiry alert, customer ko confirmation. `mail()` ya SMTP. |
| `api/lib/ratelimit.php` | Rate limit — per IP 20 request / 15 min (login, enquiry, contact), file-based. |
| `api/seed/store.json` | Seed data (catalogue + content) jo `migrate.php` import karta hai. Isme product text, prices, categories sab hai. |
| `api/data/.gitkeep` | Khali folder — logs, rate-limit counters aur `migrate.lock` yahan bante hain. **Writable (755/775) hona chahiye.** |

## 3. `uploads/` — user-uploaded files

| File | Kya karta hai |
|---|---|
| `uploads/.htaccess` | Security: is folder me koi `.php`/script kabhi execute na ho, sirf image/PDF serve ho. **Folder writable (755) rakho.** |

Baaki `uploads/` khali hai — site ki apni images `hero/` aur `products/` me hain.
Admin panel se jo nayi image/PDF upload hogi wo yahan aayegi.

---

## Upload ke turant baad 4 kaam

1. `api/config.example.php` → copy karke `api/config.php` (ya `public_html` ke bahar `shakti-config.php`) — DB creds, `jwt_secret`, `mail.*`, `migrate_key`.
2. `api/` aur `uploads/` ke permissions check karo, `uploads/` writable.
3. `https://site.com/api/health` kholo → `"driver":"mysql"` aana chahiye. Phir `api/migrate.php` ek baar chalao (key ke saath ya CLI se).
4. Migrate ke baad `api/data/migrate.lock` aur `api/migrate.php` delete karo; admin login test karo.
