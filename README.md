# Shakti Global Tex — Frontend (React + Vite + Tailwind)

Marketing site for a handcrafted home-textile manufacturer (rugs, cushions,
poufs, bathmats, throws — Panipat, India). This repo now contains **only the
frontend**: the React SPA, its pages/components and the static images.

```bash
npm install --prefix client   # ya: cd client && npm install
npm run dev                   # http://localhost:5173  (root se, client/ me chalta hai)
npm run build                 # → client/dist (static output)
npm run preview               # built output serve karta hai
```

Root `package.json` sirf `client` ko forward karta hai — scripts `--prefix client`
chalte hain, koi root dependency nahi hai.

---

## What is in the repo

```
├── client/
│   ├── index.html              Vite shell
│   ├── vite.config.js          build → dist, dev proxy /api + /uploads → :5000
│   ├── tailwind.config.js      ruby / blush / crimson / bordeaux tokens
│   ├── public/                 logo.png, robots.txt, sitemap.xml, hero/, products/
│   └── src/
│       ├── main.jsx            router + query client + error boundary
│       ├── App.jsx             route table + per-route meta
│       ├── lib/api.js          data hooks — local content, same { success, data } shape
│       ├── data/site.js        ⭐ site content (products, stats, copy) — edit here
│       ├── context/            enquiry modal state
│       ├── components/         home sections, layout, product card, enquiry, ui
│       └── pages/              Home, Products, ProductDetail, About, Contact, 404
├── netlify.toml                static deploy: build client, SPA fallback
└── screenshots/                UI captures used for review
```

## Design tokens

| Token | Hex | Use |
|---|---|---|
| `ruby` | `#9B111E` | eyebrows, stat numbers, links, active states |
| `blush` | `#FBE4E3` | light section background, dark-section text |
| `crimson` | `#D72638` | CTAs, chat bubble, badges — never large fills |
| `bordeaux` | `#3F0D12` | dark bands, footer, body text, hero base |

Stat numbers render with `font-variant-numeric: tabular-nums`. Hover states
darken (crimson → ruby → bordeaux); gradients appear only in hero + closing
banner.

## Environment

`client/.env.example` → copy to `client/.env`:

* `VITE_API_URL` — leave empty for a same-origin `/api`; set only if the API
  lives on another domain.
* `VITE_WHATSAPP_NUMBER` — chat widget number.

Both are baked in at **build** time, so rebuild after changing them.

## Deploying the frontend only

`npm run build --prefix client` produces `client/dist`, which is plain static
files. Upload that folder to any static host and make sure unknown routes fall
back to `index.html` (React Router deep links such as `/products/rugs` need it).
`netlify.toml` already does this for Netlify.

## Editing content

There is no API any more: every page reads its data from
**`client/src/data/site.js`** — products, industries, stat numbers,
testimonials, certificates, hero slides and the editable page copy under
`siteContent.*`. Change a value there and run `npm run build` to publish it.

`client/src/lib/api.js` keeps the hook names and the `{ success, data }`
envelope the old API returned, so pages never had to change. If a real backend
comes back, rewrite only that file and point it at the new endpoints.

The enquiry and contact forms validate in the browser and then show the success
message locally — **nothing is sent anywhere** until a backend or a form service
is connected. The `/admin` console is gone with the backend; content edits now
happen in `site.js`.

The old backend (Node/Express API, the PHP API for Hostinger, the upload bundle)
remains in git history before commit `698a4da`.
