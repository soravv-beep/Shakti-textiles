/* Explicit path so the env file is found even when the host starts the app
   from a different working directory (Hostinger/Passenger, PM2, systemd). */
require('dotenv').config({ path: require('path').join(__dirname, '..', '.env') });
const express = require('express');
const cors = require('cors');
const morgan = require('morgan');
const cookieParser = require('cookie-parser');
const fs = require('fs');
const path = require('path');

const routes = require('./routes');
const { errorHandler } = require('./middleware/errorHandler');
const { uploadsStatic } = require('./middleware/upload');

function createApp({ store = null } = {}) {
  const app = express();

  app.disable('x-powered-by');
  /* Render/Railway/nginx terminate TLS in front of us. Without this, req.ip
     is the proxy's IP (every visitor shares one rate-limit bucket) and
     req.protocol stays http. */
  if (process.env.NODE_ENV === 'production' || process.env.TRUST_PROXY === '1') {
    app.set('trust proxy', 1);
  }
  app.use(morgan(process.env.NODE_ENV === 'production' ? 'combined' : 'dev'));
  app.use(express.json({ limit: '1mb' }));
  app.use(express.urlencoded({ extended: true }));
  app.use(cookieParser());

  // Case-insensitive match: Render URLs are lowercase in the browser but
  // people often type capitals in CLIENT_ORIGIN (e.g. Shakti-textiles-4).
  const origins = (process.env.CLIENT_ORIGIN || 'http://localhost:5173')
    .split(',').map((s) => s.trim().toLowerCase()).filter(Boolean);

  /* Single-service deploy (Render/Railway/custom domain): the built client is
     served by this same app, so the browser's Origin equals our own host.
     That origin is allowed without listing it in CLIENT_ORIGIN — otherwise a
     forgot env var turns every admin save and form POST into a 403. */
  const corsOptions = (req, cb) => {
    const origin = req.headers.origin;
    if (!origin) return cb(null, { origin: true, credentials: true });
    const lower = String(origin).toLowerCase();
    const selfOrigin = `${req.protocol}://${req.get('host')}`.toLowerCase();
    if (lower === selfOrigin || origins.includes(lower)) {
      return cb(null, { origin: true, credentials: true });
    }
    const err = new Error('Not allowed by CORS');
    err.status = 403; // report a blocked origin as 403, not a 500
    return cb(err);
  };
  app.use('/api', cors(corsOptions));

  // Uploaded images / certificate PDFs
  uploadsStatic(app);

  app.use('/api', routes);

  /* Single-service deploy (Render/Railway): serve the built React client
     from client/dist when it exists. Locally without a client build the
     API keeps running on its own. */
  const clientDist = path.join(__dirname, '..', '..', 'client', 'dist');
  const clientIndex = path.join(clientDist, 'index.html');
  if (!fs.existsSync(clientIndex) && process.env.NODE_ENV === 'production') {
    console.warn('[server] client/dist not found — the API is running but the website will 404. Run `npm run build` (or upload client/dist) and restart.');
  }
  if (fs.existsSync(clientIndex)) {
    /* redirect:false — Vite copies client/public/products/ into dist, and the
       default directory redirect would turn the /products page into a 301 to
       /products/ before React Router ever sees it. */
    app.use(express.static(clientDist, { redirect: false }));
    // SPA fallback — deep links like /admin or /products/:slug load the app.
    app.get('*', (req, res, next) => {
      if (req.path.startsWith('/api')) return next();
      if (req.path.startsWith('/uploads')) {
        return res.status(404).json({ success: false, message: 'File not found.' });
      }
      res.sendFile(clientIndex);
    });
  }

  app.use(errorHandler);
  return app;
}

module.exports = createApp;
