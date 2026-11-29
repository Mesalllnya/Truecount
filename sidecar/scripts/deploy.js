/**
 * Deploy kontrak TrueCount Anchor ke NEAR testnet.
 *
 * Penggunaan:
 *   1. Isi sidecar/.env (lihat .env.example)
 *   2. Build kontrak:  cd contract && cargo build --release --target wasm32-unknown-unknown
 *   3. Jalankan:       npm run deploy
 *
 * Script ini aman dijalankan berulang: kode yang sama di-deploy ulang
 * (idempotent), dan `new` hanya menginisialisasi state saat pertama kali.
 * Menjalankan `new` dua kali akan gagal dengan "already initialized"
 * — itu normal, kode tetap ter-deploy.
 */

import { readFileSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import { Near } from 'near-kit';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

// ── Env loader (sama dengan src/server.js) ──────────────────
const envPath = path.join(__dirname, '..', '.env');
if (!existsSync(envPath)) {
  console.error('ERROR: sidecar/.env tidak ditemukan. Salin .env.example lalu isi.');
  process.exit(1);
}
for (const line of readFileSync(envPath, 'utf8').split(/\r?\n/)) {
  const trimmed = line.trim();
  if (!trimmed || trimmed.startsWith('#')) continue;
  const eq = trimmed.indexOf('=');
  if (eq === -1) continue;
  const key = trimmed.slice(0, eq).trim();
  const value = trimmed.slice(eq + 1).trim();
  if (!(key in process.env)) process.env[key] = value;
}

const NETWORK = process.env.NEAR_NETWORK || 'testnet';
const ACCOUNT = process.env.NEAR_ACCOUNT || '';
const PRIVATE_KEY = process.env.NEAR_PRIVATE_KEY || '';
const CONTRACT_ID = process.env.NEAR_CONTRACT_ID || ACCOUNT;

if (!ACCOUNT || !PRIVATE_KEY || PRIVATE_KEY.includes('GANTI_DENGAN')) {
  console.error('ERROR: NEAR_ACCOUNT / NEAR_PRIVATE_KEY belum diisi di sidecar/.env');
  process.exit(1);
}

const WASM_PATH = path.join(
  __dirname, '..', 'contract', 'target', 'wasm32-unknown-unknown',
  'release', 'truecount_anchor.wasm'
);
if (!existsSync(WASM_PATH)) {
  console.error(`ERROR: wasm tidak ditemukan: ${WASM_PATH}`);
  console.error('Build dulu: cd contract && cargo build --release --target wasm32-unknown-unknown');
  process.exit(1);
}

const near = new Near({ network: NETWORK, privateKey: PRIVATE_KEY, defaultSignerId: ACCOUNT });
const wasm = readFileSync(WASM_PATH);

console.log(`[deploy] network = ${NETWORK}`);
console.log(`[deploy] signer = ${ACCOUNT}`);
console.log(`[deploy] contract = ${CONTRACT_ID}`);
console.log(`[deploy] wasm = ${(wasm.length / 1024).toFixed(1)} KB`);

try {
  const result = await near
    .transaction(ACCOUNT)
    .deployContract(CONTRACT_ID, wasm)
    .functionCall(CONTRACT_ID, 'new', {})
    .send();

  const txHash = result?.transaction?.hash;
  console.log('\n[deploy] SUKSES');
  console.log(`[deploy] tx_hash = ${txHash}`);
  console.log(
    `[deploy] explorer = https://${NETWORK === 'mainnet' ? '' : 'testnet.'}nearblocks.io/txns/${txHash}`
  );
  console.log('\nLangkah berikutnya: pastikan NEAR_CONTRACT_ID di .env = ' + CONTRACT_ID);
} catch (err) {
  // `new` dua kali gagal "already initialized" — kode tetap ter-deploy.
  const msg = String(err?.message || err);
  if (msg.includes('already initialized') || msg.includes('init')) {
    console.log('\n[deploy] Kode ter-deploy; inisialisasi sudah pernah dilakukan (normal).');
    console.log('[deploy] Verifikasi: curl http://127.0.0.1:8787/health');
  } else {
    console.error('\n[deploy] GAGAL:', msg);
    process.exit(1);
  }
}
