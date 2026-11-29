# Frontend TrueCount

Frontend React 19 + Vite 8 untuk TrueCount. Mendukung web browser dan aplikasi desktop (Tauri).

## Stack

- React 19 + Vite 8
- Tauri v2 (Rust) untuk desktop
- Plus Jakarta Sans (font)

## Development

```bash
npm install
npm run dev:full   # PHP backend + Vite sekaligus
# atau
npm run dev         # Vite saja (backend harus jalan terpisah)
```

### Alamat backend saat dev

Salin `.env.example` ke `.env`, lalu isi `VITE_BACKEND_URL`:

```env
VITE_BACKEND_URL=http://localhost:8000
```

Nilainya dipakai **begitu server frontend dinyalakan**:

- jadi alamat backend aktif — menang atas config tersimpan di localStorage /
  `app_config.json`, jadi mengganti `.env` langsung terasa tanpa hapus config lama;
- otomatis terisi di halaman `/__server` (dengan penanda "Dari `VITE_BACKEND_URL`");
- jadi target proxy Vite untuk route `/auth`, `/elections`, `/health`, dll.

Variabel ini hanya mode dev — build production mengabaikannya. Alamat server
untuk build tetap lewat `VITE_DEFAULT_SERVER_URL`.

## Build

```bash
# Web
npm run build

# Desktop (Tauri)
npm run desktop:build
```

## Struktur

```
frontend/
├── src/
│   ├── pages/           # Halaman: Landing, Masuk, Daftar, Dasbor, Pilih, Hasil, dll.
│   ├── components/      # Nav, AuthGuard, ElectionModals, HealthMonitor, dll.
│   ├── hooks/           # useAuth, useAuthSecurity, useUsbToken, useWebAuthn
│   ├── styles/          # cursor.css
│   ├── utils/           # webauthn.ts
│   └── src-tauri/       # Tauri (desktop wrapper)
├── public/              # Aset statis
└── vite.config.js
```

## Lihat Juga

- [`../README.md`](../README.md) — Dokumentasi lengkap TrueCount
- [`../docs/desktop/desktop.md`](../docs/desktop/desktop.md) — Panduan desktop Tauri
- [`../docs/deploy/deploy.md`](../docs/deploy/deploy.md) — Panduan deploy
