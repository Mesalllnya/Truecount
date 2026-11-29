/**
 * TrueCount NEAR Anchor Sidecar
 *
 * HTTP kecil yang dipanggil backend PHP untuk menerbitkan / membaca
 * Merkle root hasil seal di NEAR testnet.
 *
 *   POST /anchor  { election_id, merkle_root, ballot_count }
 *                 → function call kontrak `set` → { tx_hash, ... }
 *   GET  /read/:election_id
 *                 → view call kontrak `get` → { merkle_root|null }
 *   GET  /health  → status konfigurasi (tanpa membocorkan kunci)
 *
 * Config dari env (lihat .env.example). Kunci tidak pernah dikirim
 * keluar dari proses ini.
 */

import http from 'node:http';
import { readFileSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import { Near } from 'near-kit';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

// ── Env loader sederhana (tanpa dependency dotenv) ──────────
function loadEnv() {
  const envPath = path.join(__dirname, '..', '.env');
  if (!existsSync(envPath)) return;
  for (const line of readFileSync(envPath, 'utf8').split(/\r?\n/)) {
    const trimmed = line.trim();
    if (!trimmed || trimmed.startsWith('#')) continue;
    const eq = trimmed.indexOf('=');
    if (eq === -1) continue;
    const key = trimmed.slice(0, eq).trim();
    const value = trimmed.slice(eq + 1).trim();
    if (!(key in process.env)) process.env[key] = value;
  }
}
loadEnv();

const NETWORK = process.env.NEAR_NETWORK || 'testnet';
const ACCOUNT = process.env.NEAR_ACCOUNT || '';
const PRIVATE_KEY = process.env.NEAR_PRIVATE_KEY || '';
const CONTRACT_ID = process.env.NEAR_CONTRACT_ID || '';
const PORT = Number(process.env.ANCHOR_PORT || 8787);
const HOST = process.env.ANCHOR_HOST || '127.0.0.1';

const EXPLORER =
  NETWORK === 'mainnet'
    ? 'https://nearblocks.io/txns'
    : 'https://testnet.nearblocks.io/txns';

function isConfigured() {
  return Boolean(
    NETWORK && ACCOUNT && PRIVATE_KEY && CONTRACT_ID &&
    !PRIVATE_KEY.includes('GANTI_DENGAN')
  );
}

let near = null;
function getNear() {
  if (!isConfigured()) {
    throw Object.assign(new Error('Sidecar belum dikonfigurasi (NEAR_* belum diisi di sidecar/.env)'), { code: 'not_configured' });
  }
  if (!near) {
    near = new Near({
      network: NETWORK,
      privateKey: PRIVATE_KEY,
      defaultSignerId: ACCOUNT,
    });
  }
  return near;
}

// ── Handlers ────────────────────────────────────────────────

async function handleAnchor(body) {
  const { election_id, merkle_root, ballot_count } = body ?? {};

  if (typeof election_id !== 'string' && typeof election_id !== 'number') {
    return { status: 400, json: { success: false, error: 'election_id wajib diisi' } };
  }
  if (typeof merkle_root !== 'string' || !/^[a-f0-9]{64}$/i.test(merkle_root)) {
    return { status: 400, json: { success: false, error: 'merkle_root harus 64 karakter hex' } };
  }

  const id = String(election_id);
  const root = merkle_root.toLowerCase();

  const result = await getNear().call(CONTRACT_ID, 'set', {
    election_id: id,
    merkle_root: root,
  });

  const txHash = result?.transaction?.hash;
  if (!txHash) {
    throw Object.assign(new Error('Transaksi NEAR tidak mengembalikan tx_hash'), { code: 'no_tx_hash' });
  }

  // Konfirmasi tulisan benar-benar terbaca oleh view call.
  // Tanpa ini, verify yang berjalan segera setelah seal bisa membaca
  // state lama (RPC node belum sinkron) → false "not_anchored".
  const near = getNear();
  const deadline = Date.now() + 20000;
  let confirmed = false;
  while (Date.now() < deadline) {
    try {
      const check = await near.view(CONTRACT_ID, 'get', { election_id: id });
      if (typeof check === 'string' && check.toLowerCase() === root) {
        confirmed = true;
        break;
      }
    } catch {
      // RPC belum siap — coba lagi.
    }
    await new Promise(r => setTimeout(r, 700));
  }

  if (!confirmed) {
    return {
      status: 502,
      json: {
        success: false,
        error: 'Tx terkirim tetapi tulisan belum terbaca oleh RPC (kemungkinan besar sudah on-chain)',
        code: 'unconfirmed',
        tx_hash: txHash,
      },
    };
  }

  return {
    status: 200,
    json: {
      success: true,
      tx_hash: txHash,
      near_account: ACCOUNT,
      near_network: NETWORK,
      contract_id: CONTRACT_ID,
      election_id: id,
      merkle_root: root,
      ballot_count: typeof ballot_count === 'number' ? ballot_count : null,
      explorer_url: `${EXPLORER}/${txHash}`,
    },
  };
}

async function handleRead(electionId) {
  if (!/^\d+$/.test(electionId)) {
    return { status: 400, json: { success: false, error: 'election_id tidak valid' } };
  }

  const root = await getNear().view(CONTRACT_ID, 'get', { election_id: electionId });

  return {
    status: 200,
    json: {
      success: true,
      election_id: electionId,
      merkle_root: typeof root === 'string' ? root : null,
      found: typeof root === 'string',
      near_network: NETWORK,
      contract_id: CONTRACT_ID,
    },
  };
}

function handleHealth() {
  return {
    status: 200,
    json: {
      status: 'ok',
      configured: isConfigured(),
      network: NETWORK,
      account: isConfigured() ? ACCOUNT : null,
      contract_id: isConfigured() ? CONTRACT_ID : null,
      explorer: EXPLORER,
    },
  };
}

// ── HTTP server ─────────────────────────────────────────────

function readBody(req) {
  return new Promise((resolve, reject) => {
    let data = '';
    req.on('data', chunk => {
      data += chunk;
      if (data.length > 64 * 1024) {
        reject(Object.assign(new Error('Body terlalu besar'), { code: 'payload_too_large' }));
        req.destroy();
      }
    });
    req.on('end', () => resolve(data));
    req.on('error', reject);
  });
}

function send(res, status, json) {
  const payload = JSON.stringify(json);
  res.writeHead(status, {
    'Content-Type': 'application/json; charset=utf-8',
    'Content-Length': Buffer.byteLength(payload),
  });
  res.end(payload);
}

const server = http.createServer(async (req, res) => {
  const url = new URL(req.url, `http://${req.headers.host || 'localhost'}`);
  const { pathname } = url;

  try {
    if (req.method === 'GET' && pathname === '/health') {
      return send(res, ...Object.entries(handleHealth()).map(([, v]) => v).length === 2
        ? [handleHealth().status, handleHealth().json]
        : [200, {}]);
    }

    if (req.method === 'POST' && pathname === '/anchor') {
      const raw = await readBody(req);
      let body;
      try {
        body = JSON.parse(raw || '{}');
      } catch {
        return send(res, 400, { success: false, error: 'JSON tidak valid' });
      }
      const out = await handleAnchor(body);
      return send(res, out.status, out.json);
    }

    const readMatch = pathname.match(/^\/read\/(\d+)$/);
    if (req.method === 'GET' && readMatch) {
      const out = await handleRead(readMatch[1]);
      return send(res, out.status, out.json);
    }

    send(res, 404, { success: false, error: 'Endpoint tidak ditemukan' });
  } catch (err) {
    const code = err?.code || 'internal';
    const status =
      code === 'not_configured' ? 503 :
      code === 'payload_too_large' ? 413 :
      502;
    console.error(`[anchor] ${req.method} ${pathname} gagal:`, err?.message || err);
    send(res, status, {
      success: false,
      error: err?.message || 'Kesalahan sidecar',
      code,
    });
  }
});

server.listen(PORT, HOST, () => {
  console.log(`[anchor] TrueCount NEAR anchor sidecar`);
  console.log(`[anchor] http://${HOST}:${PORT} (network=${NETWORK})`);
  if (!isConfigured()) {
    console.log('[anchor] PERINGATAN: belum dikonfigurasi — isi sidecar/.env lalu restart.');
  } else {
    console.log(`[anchor] account=${ACCOUNT} contract=${CONTRACT_ID}`);
  }
});
