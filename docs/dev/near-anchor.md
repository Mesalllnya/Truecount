# NEAR Anchor — Audit Blockchain Nyata (Issue #79)

> **Apa ini:** fitur yang menerbitkan **Merkle root hasil seal** election ke
> **NEAR testnet**, sehingga server tidak bisa mengubah hasil riwayat tanpa
> ketahuan. Verifikasi jadi bisa cross-check: root lokal (DB) vs root on-chain.

## Latar belakang

Sebelum fitur ini, "blockchain" TrueCount adalah **hash-chain lokal** di tabel
`blocks` — database yang sama dengan ballot. Siapa pun yang punya akses DB bisa
menghapus/mengganti seluruh rantai tanpa terdeteksi (diakui di
[`docs/archive/deploy-to-cloud-plan.md`](../archive/deploy-to-cloud-plan.md)).

Dengan anchor on-chain, root sudah tercatat di ledger NEAR yang **immutable dan
publik** — siapa pun bisa mengecek sendiri lewat explorer (tx hash ditampilkan
di UI panel *Blockchain Audit*).

**Arsitektur: hybrid** — hash-chain lokal tetap dipertahankan, ditambah publish
root on-chain. *Bukan* voting penuh on-chain.

```
Admin klik Seal
   │
   ▼
PHP: sealElection() ──block election_sealed──► DB lokal  (transaksi, commit)
   │
   │  SETELAH commit — gagal anchor tidak membatalkan seal
   ▼
POST sidecar /anchor { election_id, merkle_root, ballot_count }
   │
   ▼
near-kit call kontrak "set"  →  tx_hash
   │
   ▼
sidecar konfirmasi tulisan terbaca view call → kembali ke PHP
   │
   ▼
Kolom anchor (anchor_status, tx_hash, ...) di-update di tabel blocks
```

## Komponen

| Komponen | Lokasi | Fungsi |
|---|---|---|
| Sidecar Node | [`sidecar/`](../../sidecar/) | HTTP lokal yang memegang kunci NEAR; `POST /anchor`, `GET /read/:id`, `GET /health` |
| Kontrak anchor | [`sidecar/contract/`](../../sidecar/contract/) | Storage `set(election_id, merkle_root)` / `get` (Rust + near-sdk) |
| Client PHP | [`backend/helpers/near_anchor.php`](../../backend/helpers/near_anchor.php) | Panggil sidecar (file_get_contents, tanpa ekstensi curl) |
| Integrasi seal/verify | [`backend/services/crypto/BlockchainService.php`](../../backend/services/crypto/BlockchainService.php) | `sealElection()` → anchor; `verifyChain()` → on-chain check; `retryAnchor()` |
| Endpoint retry | `POST /api/elections/blockchain/anchor?id=` | Admin-only |
| UI | `frontend/src/pages/DashboardPage.jsx` (tab Blockchain Audit) | Status anchor, link tx explorer, tombol *Anchor on-chain* |
| Migration | [`database/migrations/020_add_block_anchor.sql`](../../database/migrations/020_add_block_anchor.sql) | Kolom anchor di `blocks` |

> **Kenapa kolom baru, bukan extension JSON `data`?**
> Field `data` ikut dihitung ke `current_hash`. Mengubahnya setelah block dibuat
> akan merusak verifikasi hash-chain. Kolom anchor berada **di luar payload
> yang di-hash**, jadi verifikasi lokal tidak terpengaruh sama sekali.

## Setup (4 langkah)

### 1. Buat akun testnet

```bash
# Via near-cli-rs (faucet testnet, gratis)
npx near-cli-rs account create-account sponsor-by-faucet-service \
  NAMA_UNIK_ANDA.testnet autogenerate-new-keypair print-to-terminal \
  network-config testnet create
```

Simpan **SECRET KEYPAIR** dan **Seed Phrase** yang dicetak — itu kunci privat
akun Anda. Alternatif: buat lewat [wallet.testnet.near.org](https://wallet.testnet.near.org).

> Untuk repo ini akun yang dipakai: `tc79anchor.testnet`.

### 2. Faucet / dana

Akun dari langkah 1 sudah otomatis di-faucet oleh CLI (testnet).
Kalau membuat akun manual, minta dana lewat faucet testnet (mis.
[faucet.testnet.near.org](https://faucet.testnet.near.org)) — cukup ~1 NEAR
untuk deploy kontrak + ratusan transaksi anchor.

### 3. Deploy kontrak

```bash
cd sidecar

# a. Salin config lalu isi kunci
copy .env.example .env     # Windows: copy, macOS/Linux: cp
#    isi NEAR_ACCOUNT, NEAR_PRIVATE_KEY, NEAR_CONTRACT_ID

# b. Build kontrak (butuh Rust + rustup target wasm32-unknown-unknown)
cd contract
cargo build --release --target wasm32-unknown-unknown
cd ..

# c. Deploy + inisialisasi (near-kit)
npm install
npm run deploy
```

Kontrak di-deploy ke `NEAR_CONTRACT_ID` (boleh sama dengan `NEAR_ACCOUNT`).
Script `npm run deploy` aman dijalankan ulang.

**Verifikasi:** buka tx hash di
`https://testnet.nearblocks.io/txns/<TX_HASH>`.

### 4. Jalankan sidecar

```bash
cd sidecar
npm install
npm start          # http://127.0.0.1:8787
```

Cek:

```bash
curl http://127.0.0.1:8787/health
# {"status":"ok","configured":true,"network":"testnet",...}
```

Dari root repo, jalankan backend + frontend + sidecar sekaligus:

```bash
cd frontend
npm run dev:full   # PHP :8000 + Vite :5173 + sidecar :8787
```

> `dev:full` tetap jalan walau sidecar belum terinstall/terkonfigurasi —
> hanya proses `near` yang error, PHP & Vite lanjut. Anchor akan berstatus
> `pending` sampai sidecar hidup (bisa di-retry dari UI).

## Konfigurasi

### Root `.env` (backend PHP)

```env
NEAR_ANCHOR_ENABLED=true          # false = fitur anchor dimatikan total
NEAR_ANCHOR_URL=http://127.0.0.1:8787
NEAR_ANCHOR_TIMEOUT=30            # detik
```

### `sidecar/.env` (sidecar Node — TIDAK di-commit)

```env
NEAR_NETWORK=testnet
NEAR_ACCOUNT=xxx.testnet
NEAR_PRIVATE_KEY=ed25519:...      # RAHASIA
NEAR_CONTRACT_ID=xxx.testnet
ANCHOR_PORT=8787
ANCHOR_HOST=127.0.0.1
```

### Mode Docker

Sidecar jalan otomatis sebagai service `sidecar` di `docker-compose.yml`
(`docker compose up -d`) — tidak perlu `npm start` manual. Backend
memanggilnya lewat `NEAR_ANCHOR_URL=http://sidecar:8787` (default di
`.env.docker.example`). Kunci tetap di `sidecar/.env` yang di-mount ke
container; port host hanya dibuka di loopback untuk cek `/health`.
Detail: [`docs/deploy/docker.md`](../deploy/docker.md).

## Status anchor

| `anchor_status` | Arti | Bisa retry? |
|---|---|---|
| `none` | Belum pernah dicoba (block lama / anchor dimatikan) | Ya |
| `pending` | Sidecar/RPC tidak terjangkau saat seal | Ya |
| `anchored` | Tercatat on-chain, `tx_hash` tersimpan | Tidak perlu (idempotent) |
| `failed` | Sidecar merespons tapi transaksi gagal | Ya |

Retry: tombol **Anchor on-chain** di tab *Blockchain Audit*, atau

```http
POST /api/elections/blockchain/anchor?id=<ELECTION_ID>
Authorization: Bearer <admin token>
```

Retry **idempotent**: bila sudah `anchored` tidak mengirim tx baru.

## Gerbang integritas sebelum anchor

Sebelum backend memanggil sidecar `POST /anchor` (baik saat seal/penutupan
maupun saat tombol *Anchor on-chain*), `BlockchainService::publishAnchor()`
menjalankan `assertAnchorIntegrity()` yang **wajib lolos 100%**:

1. **Hash chain lokal valid** — urutan `block_index`, `previous_hash`,
   `current_hash`, genesis block, dan posisi `election_sealed`.
2. **Merkle root cocok** — root dihitung ulang langsung dari baris `ballots`
   saat itu dan harus sama persis dengan `merkle_root` + `ballot_count` di
   block `election_sealed`.

Bila salah satu gagal, anchor **tidak dikirim** dan
`BlockchainIntegrityException` dilempar. Endpoint memetakannya ke
**HTTP 409** + `code: blockchain_integrity_failed`, sehingga UI menampilkan
error integritas (bukan kegagalan jaringan yang bisa di-retry). Data yang
sudah korup tidak pernah terkunci permanen ke blockchain.

> Catatan: gerbang hanya berjalan saat `NEAR_ANCHOR_ENABLED=true`. Bila anchor
> dimatikan tidak ada panggilan sidecar, jadi tidak ada yang perlu digerbang.

## Status perbandingan on-chain (`verifyChain`)

Field tambahan pada `GET /api/elections/blockchain/verify?id=` (additive,
tidak mengubah kontrak lama):

| Field | Arti |
|---|---|
| `onchain_valid` | `true` = root NEAR == root lokal; `false` = beda; `null` = belum bisa dicek |
| `onchain_status` | `match` · `mismatch` · `not_anchored` · `unreachable` · `read_failed` · `disabled` · `not_sealed` |
| `onchain_merkle_root` | Root yang terbaca dari kontrak |
| `merkle_root` | Root lokal (dihitung ulang dari ballot sekarang) |
| `tx_hash` · `anchor_status` · `anchor_error` | Status anchor tersimpan |

**Perbandingan dilakukan against root hasil hitung-ulang dari ballot**, bukan
terhadap isi kolom `data` — sehingga menyerang DB (mengubah ballot ATAU block)
selalu ketahuan.

### Jaminan kegagalan

- **Sidecar/RPC mati** → seal **tetap sukses**, anchor `pending`, verify
  melaporkan `unreachable` secara jujur. Verifikasi lokal tidak terpengaruh.
- **Demo offline** → anchor gagal ≠ seal gagal. Internet putus pun demo
  live tetap jalan; anchor tinggal di-retry setelah koneksi pulih.

## Pengujian

```bash
# E2E penuh: seal → anchor testnet → verify → tamper → retry (butuh sidecar hidup)
php tests/blockchain/test-anchor-e2e.php

# Fallback offline (pastikan sidecar MATI)
php tests/blockchain/test-anchor-offline.php

# Gerbang integritas: tamper ballot / hash chain → anchor DITOLAK (409)
# Membuat & menghapus sendiri 1 election uji closed; sidecar tidak dipanggil.
php tests/blockchain/test-anchor-integrity-gate.php
```

Kriteria selesai (DoD):

1. ✅ Seal → `tx_hash` bisa dibuka di NEAR explorer, isinya root sama dengan
   root lokal.
2. ✅ `GET /elections/blockchain/verify` melaporkan `onchain_valid: true`.
3. ✅ Tamper 1 baris ballot → verify lokal gagal **dan** perbandingan
   on-chain jujur menunjukkan ketidakcocokan (`mismatch`).
4. ✅ Demo tidak butuh wallet/extension browser — sidecar jalan otomatis.

## Keamanan kunci

- Kunci privat NEAR **hanya** di `sidecar/.env` (sudah masuk `.gitignore`).
  `.env.example` hanya berisi placeholder.
- Backend PHP **tidak pernah** memegang kunci — hanya HTTP ke sidecar di
  `127.0.0.1` (sidecar default hanya listen localhost).
- Kontrak menolak penulisan selain dari `owner` (akun sidecar), dan menolak
  perubahan root yang sudah tercatat — inilah yang membuat catatan on-chain
  immutable bahkan bagi pemilik server.

## Biaya

Testnet **gratis** (faucet). View call gratis. Set-anchor ~0.001 NEAR gas per
election — beberapa ratus election pun terjangkau dari faucet.
