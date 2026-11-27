require('dotenv').config();
const http = require('http');

process.env.NODE_ENV = process.env.NODE_ENV || 'development';

const connectDB = require('./config/db');
const createApp = require('./app');
const data = require('./services/data');

let memoryStore = null;
async function getStore() {
  if (!memoryStore) memoryStore = require('./store/memory');
  return memoryStore;
}

async function main() {
  /* A missing JWT_SECRET in production would fall back to the dev secret in
     middleware/auth.js — anyone could mint an admin token. Refuse to boot. */
  if (process.env.NODE_ENV === 'production' && !(process.env.JWT_SECRET || '').trim()) {
    console.error('[server] JWT_SECRET is not set. Production needs a long random secret — set it in the host\'s env vars.');
    process.exit(1);
  }
  if (process.env.NODE_ENV === 'production'
    && !process.env.ADMIN_PASSWORD
    && !process.env.MONGODB_URI) {
    console.warn('[server] ADMIN_PASSWORD not set — the fresh store will use the default dev password. Set ADMIN_PASSWORD before going live.');
  }

  const { ok, driver } = await connectDB();
  let store = null;
  if (!ok) {
    store = await getStore();
    if (process.env.NODE_ENV === 'production') {
      console.warn('[server] WARNING: file store in production — most hosts wipe the disk on deploy/restart, so enquiries and admin edits will be lost. Set MONGODB_URI (free Atlas tier is enough).');
    }
  }
  // Tell the data layer which backend is live. Without this every controller
  // silently stays on the in-memory driver even when Mongo is connected.
  data.setDriver(driver);

  const app = createApp({ store });
  const parsedPort = Number(process.env.PORT);
  const PORT = Number.isFinite(parsedPort) && parsedPort > 0 ? parsedPort : 5000;
  const server = http.createServer(app);

  server.listen(PORT, () => {
    console.log(`[server] Shakti Global Tex API on http://localhost:${PORT} (driver: ${driver})`);
  });

  server.on('error', (err) => {
    if (err.code === 'EADDRINUSE') {
      console.error(`[server] Port ${PORT} pehle se kisi aur process ke paas hai (purana instance zinda hai).`);
      console.error('[server] Fix: us process ko band karo, ya server/.env mein PORT=5001 set karke dobara chalao.');
      process.exit(1);
    }
    throw err;
  });

  const shutdown = (signal) => {
    console.log(`\n[server] ${signal} received — shutting down.`);
    server.close(() => process.exit(0));
    setTimeout(() => process.exit(0), 3000);
  };
  process.on('SIGINT', () => shutdown('SIGINT'));
  process.on('SIGTERM', () => shutdown('SIGTERM'));
}

main().catch((err) => {
  console.error('[server] fatal:', err);
  process.exit(1);
});
