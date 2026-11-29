# TrueCount - Knowledge Transfer

> **Untuk AI / developer baru:** Baca dokumen ini sebelum menyentuh kode apapun.
> Berisi semua keputusan desain, konvensi, state proyek saat ini, dan konteks yang tidak terlihat dari kode saja.
>
> **Dokumentasi pengguna** (bukan untuk AI): lihat [`PANDUAN_ADMIN.md`](../admin/PANDUAN_ADMIN.md) — panduan operasional untuk admin/panitia. Dokumen ini (knowledge_transfer.md) khusus context untuk AI/developer.

---

## 1. Identitas Proyek

| Atribut | Nilai |
| --- | --- |
| **Nama** | TrueCount |
| **Tipe** | Aplikasi e-voting akademik (bukan production-critical) |
| **Bahasa UI** | Indonesia (Bahasa Indonesia penuh, termasuk path URL) |
| **Status** | Semua sprint selesai (Sprint 1–4 + 4b) ✅ |
| **Repositori** | Monorepo - backend PHP + frontend React dalam satu folder |
| **Tujuan** | Proyek Akhir Mata Kuliah Kriptografi |
| **Universitas** | UPN "Veteran" Yogyakarta - Program Studi Informatika |
| **Angkatan** | 2024 |

### Tim Pengembang

| # | Nama | Peran | Fokus Sprint |
| --- | ------ | ------- | -------------- |
| 1 | **Rio Meidi Ataurrahman** | Authentication & User Management | Sprint 1 (Auth, Invite, Dashboard) · Sprint 4 (MFA: WebAuthn, USB Token) · **Sprint 4b (Auth Security Layer: Session Mgmt, Failed Attempts, Camera Enforcement)** |
| 2 | **Muhamad Ifsal Fadhilah** | Election Management & Voting System | **Sprint 2 (Election CRUD, Voting, Results) ✅ SELESAI** |
| 3 | **Erlan Rifqi Davin D** | Cryptography & Advanced Security | **Sprint 3 (Vigenere, AES-256-GCM, ChaCha20, Blockchain, Steganografi) ✅ SELESAI** |

---

## 2. Tech Stack & Versi

### Frontend

| Package | Versi | Catatan |
| --- | --- | --- |
| React | 19.x | Pakai function components + hooks |
| Vite | 8.x | Dev server port **5173**, HMR port 5183 |
| esbuild | 0.28.x | DevDependency - Vite 8 TIDAK lagi bundle esbuild, harus diinstall terpisah |
| terser | 5.x | Minifier production build (esbuild minify tidak kompatibel dengan target lama) |
| concurrently | 9.x | Jalankan PHP + Vite sekaligus: `npm run dev:full` |
| react-router-dom | 7.x | URL Bahasa Indonesia: `/masuk`, `/daftar`, `/dasbor` |
| axios | 1.x | Diinstall tapi belum dipakai - fetch native dipakai di Sprint 1 |
| @tauri-apps/cli | 2.x | Desktop wrapper, opsional |
| @tauri-apps/api | 2.x | JS bindings untuk Tauri commands |

**Script npm penting:**

- `npm run dev` - hanya frontend Vite (backend PHP HARUS dijalankan manual)
- `npm run dev:backend` - hanya backend PHP di :8000
- `npm run dev:full` - PHP + Vite sekaligus dalam satu terminal (pakai concurrently)
- `npm run free-ports` - bebasin port 5173/5183/8000 kalau kena "Port already in use" (script: `scripts/free-ports.ps1`)

### Backend

| Teknologi | Versi | Catatan |
| --- | --- | --- |
| PHP | 8.1+ | Native, tanpa framework |
| MySQL | 8.0+ | atau MariaDB 10.6+ |
| JWT | HS256 | Implementasi custom di `helpers/jwt.php` - tanpa library |
| Password hash | Argon2id | `password_hash(..., PASSWORD_ARGON2ID)` |

---

## 3. Desain System

### Font

- **Plus Jakarta Sans** - diload via Google Fonts di `index.html`
- Weight yang dipakai: 300 (italic accent), 400, 500, 600, 700, 800

### Palette

| Token CSS | Nilai | Penggunaan |
| --- | --- | --- |
| `--red` | `#F13C35` | CTA, aksen, error state, icon hover |
| `--red-dark` | `#c72e27` | Hover state button merah |
| `--black` | `#0d0d0d` | Teks utama, background dark section |
| `--cream` | `#fafaf8` | Background halaman utama |
| `--white` | `#ffffff` | Card, nav |
| `--border` | `#e4e4e1` | Divider, input border |
| `--muted` | `#6a6a67` | Teks sekunder |

### Design Language

- **Artsy / editorial** - terinspirasi gambar halftone pop-art (`raise_hand.jpg`)
- Heading besar dengan weight 800, line-height < 1.0, letter-spacing negatif
- Kata kunci di h1 hero dibuat *italic* weight 300 warna merah
- Animasi purposeful: `heroIn` (slide up), `rippleGrow` (easter egg), `tagPop` (spring)
- Semua section-reveal pakai `IntersectionObserver` dengan threshold 0.12–0.15
- **Landing page (Nov 2026):** hero memakai animasi bertahap per baris (`landing-lineUp`), wipe pada gambar, dan *pointer FX* (`heroPointerMove` / `cardGlowMove`) yang menulis `--mx`/`--my`/`--rx`/`--ry` untuk spotlight + rotasi 3D halus. FX dimatikan untuk `pointerType === 'touch'` dan `prefers-reduced-motion: reduce`, serta di-throttle per frame (`requestAnimationFrame`).

### Kursor Kustom (Custom Cursor)

TrueCount pakai kumpulan kursor kustom untuk berbagai state interaksi, agar aplikasi punya identitas visual yang konsisten dan terasa lebih native.

- **Asset:** `frontend/public/assets/CursorTrueCount/TrueCount_cursor_full_set/` (file `.cur` + PNG 32px/64px per state)
- **Style:** `frontend/src/styles/cursor.css` — diimpor di `frontend/src/main.jsx` sehingga berlaku aplikasi-wide
- **State yang tersedia:** `normal`, `link`, `tombol`, `pilih`, `text`, `text_v`, `crosshair`, `move`, `resize_ew/ns/nwse/nesw`, `grab`, `grabbing`, `zoom_in/out`, `copy`, `menu`, `wait`, `loading`, `help`, `nope`
- **Fallback:** Tiap kursor punya PNG 32px (utama) + 64px (layar tinggi DPI), lalu fallback ke cursor bawaan browser (`auto`, `pointer`, `text`, dll.)
- **Aksesibilitas:** Animasi kursor dimatikan untuk pengguna yang mengaktifkan `prefers-reduced-motion: reduce`
- **Pemakaian class utility:** `.tc-loading`, `.tc-copy`, `.tc-grab`, `.tc-grabbing`, `.tc-zoom-in`, `.tc-zoom-out`, `.tc-help`, `.tc-not-allowed`, `.tc-text`, `.tc-crosshair`, dll.

### Detail Visual: Status Indicator Dot (Kamera Verifikasi)

Di `LoginPage` (`/masuk`), indikator status kamera menggunakan titik kecil (`.status-dot` dalam `.camera-status-indicator`) yang **berkedip warna hijau ↔ abu-abu** selama kamera diverifikasi aktif:

- File CSS: `frontend/src/pages/AuthPage.css`
- Animasi: `statusBlink` (1.5s, infinite)
- Warna hijau: `#2a7a3b` (kamera aktif / terverifikasi)
- Warna abu-abu: `#9ca3af` (fase blink)
- Elemen HTML: `<span className="status-dot" aria-hidden="true"></span>` + teks "verifikasi kamera"
- `prefers-reduced-motion: reduce` mematikan animasi → titik tetap hijau statis

---

## 4. Struktur File Kunci

### Backend

```
backend/index.php           - Router utama, match() berdasarkan $uri + access log + exception handler
backend/helpers/response.php - jsonResponse() + CORS multi-origin (FRONTEND_ORIGIN + origin Tauri)
backend/helpers/logger.php   - tc_log() file logger → backend/storage/logs/app.log
backend/helpers/jwt.php      - generateJwt() + verifyJwt() - HS256 manual
backend/helpers/storage.php  - storageRoot()/storagePath() - satu root storage (backend/storage atau TC_STORAGE_ROOT)
backend/helpers/auth_photo.php - encryptAuthPhoto()/decryptAuthPhoto() - AES-256-GCM untuk foto auth & foto ID
backend/config/database.php  - getDB() singleton PDO
backend/config/app.php       - Konstanta JWT_SECRET, JWT_EXPIRE, ARGON2_*
backend/config/env.php       - Baca variabel .env (DB_HOST, DB_NAME, JWT_SECRET, ENCRYPTION_KEY_B64, dll.)
backend/helpers/datetime.php - Helper tanggal/WIB (Asia/Jakarta)
backend/helpers/webauthn.php - Helper WebAuthn (attestation/verifikasi)
backend/helpers/election_scheduler.php - Jadwal pemilihan (start/end time)
backend/middleware/auth.php  - requireAuth() / requireAdmin() → return payload atau exit 401
backend/api/auth/register.php   - invite-gated (wajib invite_token valid) + simpan foto ID terenkripsi AES-256-GCM ke storage/id_photos
backend/api/auth/check_username.php - GET /auth/check-username - cek ketersediaan username
backend/api/auth/login.php
backend/api/auth/logout.php
backend/api/auth/me.php
backend/api/auth/change_password.php     - POST /auth/change-password - ganti password
backend/api/auth/webauthn_login_start.php  - POST /auth/webauthn/login/start - login Windows Hello
backend/api/auth/webauthn_login_verify.php - POST /auth/webauthn/login/verify - verify Windows Hello
backend/api/auth/webauthn_register_start.php - POST /auth/webauthn/register/start - register Windows Hello
backend/api/auth/webauthn_register_verify.php - POST /auth/webauthn/register/verify - verify register WebAuthn
backend/api/auth/webauthn_list.php       - GET /auth/webauthn/list - daftar Windows Hello
backend/api/auth/webauthn_revoke.php     - POST /auth/webauthn/{id}/revoke - hapus Windows Hello
backend/api/auth/security_setup.php  - GET /auth/security-setup - cek status keamanan user (wajib setup)
backend/api/auth/security_status.php - POST /auth/security-status - cek status keamanan by identifier (publik)
backend/api/auth/attempts_log.php    - POST /auth/attempts/log - log attempt login (internal backend)
backend/api/auth/attempts_reset.php  - POST /auth/attempts/reset - reset failed attempts
backend/api/auth/attempts_list.php   - GET /auth/attempts/list - daftar percobaan login (admin audit)
backend/api/auth/attempts_photo.php  - GET /auth/attempts/{id}/photo - foto kamera percobaan login
backend/api/invites/create.php  - POST /invites (admin) buat undangan
backend/api/invites/list.php    - GET /invites (admin) daftar + stats status
backend/api/invites/verify.php  - GET /invites/verify?token= (publik)
backend/api/invites/revoke.php  - POST /invites/{id}/revoke - batalkan undangan
backend/api/mfa/usb/register_start.php  - POST /mfa/usb/register/start - generate challenge
backend/api/mfa/usb/register_verify.php - POST /mfa/usb/register/verify - verify ECDSA + simpan credential
backend/api/mfa/usb/authenticate_start.php - POST /mfa/usb/authenticate/start - challenge login MFA USB
backend/api/mfa/usb/authenticate_verify.php - POST /mfa/usb/authenticate/verify - verifikasi signature → JWT
backend/api/mfa/usb/list.php    - GET /mfa/usb/list - daftar token user
backend/api/mfa/usb/revoke.php  - POST /mfa/usb/{id}/revoke - nonaktifkan token
backend/api/mfa/usb/label.php   - POST /mfa/usb/{id}/label - update label
backend/api/elections/create.php    - POST /elections - buat pemilihan (admin)
backend/api/elections/list.php      - GET /elections - daftar pemilihan
backend/api/elections/show.php      - GET /elections/:id - detail pemilihan
backend/api/elections/update.php    - PUT /elections/:id - ubah pemilihan (admin)
backend/api/elections/delete.php    - DELETE /elections/:id - hapus pemilihan (admin)
backend/api/elections/results.php   - GET /elections/:id/results - hasil tally
backend/api/elections/vote.php      - POST /elections/:id/vote - kirim suara (voter)
backend/api/elections/candidates/create.php    - POST /elections/:id/candidates - tambah kandidat
backend/api/elections/candidates/list.php      - GET /elections/:id/candidates - daftar kandidat
backend/api/elections/candidates/show_photo.php - GET /elections/:id/candidates/:cid/photo - foto kandidat
backend/api/elections/candidates/upload_photo.php - POST /elections/:id/candidates/:cid/photo - upload foto
backend/api/elections/candidates/update.php    - PUT /elections/:id/candidates/:cid - ubah kandidat
backend/api/elections/candidates/delete.php    - DELETE /elections/:id/candidates/:cid - hapus kandidat
backend/api/elections/voters/list.php      - GET /elections/:id/voters - daftar voter
backend/api/elections/voters/register.php  - POST /elections/:id/voters - daftarkan voter
backend/api/elections/voters/delete.php    - DELETE /elections/:id/voters/:userId - keluarkan voter
backend/api/elections/blockchain-seal.php  - POST /elections/blockchain/seal - seal block
backend/api/elections/blockchain-verify.php - GET /elections/blockchain/verify - verifikasi blockchain
backend/api/users/voters.php    - GET /users/voters - daftar semua voter aktif (admin)
backend/api/users/search.php    - GET /users/search?q= - cari pengguna (admin)
backend/api/users/profile.php   - GET /users/profile?id= - profil user + foto ID (sendiri atau admin)
backend/api/users/show_photo.php - GET /users/photo?id= - foto KTP/SIM terenkripsi (didekripsi saat disajikan)
backend/api/users/request_change.php - POST /users/request-change - ajukan perubahan username/email/phone/address
backend/api/voice-messages/admins.php   - GET /voice-messages/admins - daftar admin penerima
backend/api/voice-messages/create.php   - POST /voice-messages - upload + enkripsi pesan suara
backend/api/voice-messages/inbox.php    - GET /voice-messages/inbox - pesan suara yang diterima
backend/api/voice-messages/mark_read.php - POST /voice-messages/:id/read - tandai sudah dibaca
backend/api/voice-messages/show_audio.php - GET /voice-messages/:id/audio - playback (hanya penerima)
backend/api/encrypted-messages/create.php  - POST /encrypted-messages - buat pesan terenkripsi
backend/api/encrypted-messages/get.php     - GET /encrypted-messages/:id - ambil pesan terenkripsi
backend/services/crypto/AESGCMService.php        - Enkripsi AES-256-GCM (ballot, file)
backend/services/crypto/ChaCha20Poly1305Service.php - Enkripsi ChaCha20-Poly1305 (pesan, file)
backend/services/crypto/VigenereCipherService.php - Enkripsi Vigenere (pesan klasik)
backend/services/crypto/SteganographyService.php  - Sembunyikan pesan dalam gambar (LSB)
backend/services/crypto/FileEncryptionService.php - Enkripsi file upload (nonce, auth_tag, mime_type)
backend/services/crypto/EncryptedMessageService.php - Service pesan terenkripsi
backend/services/crypto/BlockchainService.php     - Blockchain sederhana (seal & verify hasil pemilihan)
backend/services/crypto/BallotService.php         - Enkripsi/dekripsi ballot suara
backend/services/crypto/BallotTallyService.php    - Tally hasil pemilihan
```

### Frontend

``` 
frontend/src/App.jsx            - BrowserRouter + Routes + AuthProvider + FailedAttemptsProvider
frontend/src/hooks/
  useUsbToken.ts          - Hook USB token: listen event Tauri, decrypt, sign, register API, `errorRef`
  useUsbRegisterFlow.ts   - Flow registrasi terpadu (auto-provision): deteksi drive → buat token bila kosong → sign → submit. Dipakai bersama 3 surface
  useWebAuthn.ts          - Hook WebAuthn (Windows Hello): login & register flow
  useAuth.ts              - Hook auth umum: changePassword, webauthn register/list/revoke
  useAuthSecurity.tsx     - **Hook keamanan auth: failed attempts tracking, camera permission, auth guard, security setup check**
  useAuthSession.tsx      - **Hook session management: AuthProvider, useAuth, useApi (auto 401 handling, token expiry)**
  useFaceDetection.ts     - **Hook deteksi wajah/kamera: verifikasi frame tidak gelap/shutter tertutup (canvas sampling)**
frontend/src/pages/
  LandingPage.jsx + .css        - Hero dengan raise_hand.jpg + nav link tengah, tombol Masuk (ikon) di kanan, CTA hero: Masuk sekarang · Daftar dengan undangan (→ /daftar, pintu alur undangan desktop) · Pelajari caranya
  LoginPage.jsx                 - Form login (card center), fetch ke /auth/login + status dongle (DETEKSI USB ASLI via scanForTokens, polling 2 detik) + banner sukses registrasi + **password fallback setelah 5 gagal + kamera wajib untuk Windows Hello + camera auto-off saat pindah halaman** + tombol "Daftar dengan undangan" (→ /daftar) sebagai pintu alur undangan desktop
  UserSecurityLogPage.jsx + .css - **Halaman Log Keamanan Pengguna (/log-keamanan/:id): riwayat percobaan login beserta foto kamera, hanya bisa diakses admin via pencarian user di dasbor**
  RegisterPage.jsx              - Register INVITE-ONLY 2 langkah: verifikasi ?undangan=<token> via GET /invites/verify → **step 1 foto ID (KTP/SIM)** → step 2 form akun. Tanpa token tampil form input link/kode undangan manual (extractInviteToken → replace URL). Validasi inline per field saat blur/submit + cek username debounce 500 ms (GET /auth/check-username)
  SecuritySetupPage.tsx         - **Halaman setup keamanan wajib (/atur-keamanan): user pilih Windows Hello atau Dongle sebelum akses dashboard**
  AuthPage.css                  - Shared CSS untuk Login + Register + SecuritySetup + state panel undangan
  DashboardPage.jsx + .css      - Dasbor + easter egg 5-klik + auth guard; admin lihat tab (Pemilihan, Undangan, Blockchain Audit, Log Keamanan) via `?tab=` query
  VotePage.jsx + .css          - Halaman pemilihan (/pilih): kandidat demo, tombol besar berwarna + ikon SVG + auth guard
  ProfileSettingsPage.jsx + .css - Halaman pengaturan (/pengaturan): change password, Windows Hello, USB token management
  UserProfilePage.jsx + .css    - Halaman profil (/profil/:userId?): data profil, foto KTP/SIM terenkripsi + lightbox, form permintaan perubahan data ke admin
  UsbTokenTestPage.jsx + .css  - Halaman test USB token (/usb-token-test): deteksi, decrypt, challenge-response
  AboutPage.jsx                - Halaman tentang aplikasi (/tentang): informasi proyek, tim, stack teknologi
  ClientConfigPage.jsx + .css  - Halaman konfigurasi server desktop (/__server): mode Client/Server + panduan menyalakan server (XAMPP, migrate, jalankan backend, firewall), tes koneksi, simpan & sambungkan
  ServerErrorPage.jsx          - Halaman /server-error saat backend/database tidak dapat dihubungi
  ResultsPage.jsx + .css       - Halaman hasil pemilihan (/hasil/:id): tally suara, verifikasi blockchain, statistik partisipasi
  EncryptedMessagesPage.jsx    - Halaman **Safe Zone** (/safe-zone): sub-tab **Komunikasi Terenkripsi** (tab **Pesan Teks** (enkripsi/dekripsi) + **Pesan Suara** (admin)) dan **Penyimpanan File** (admin), sinkron dengan `?tab=komunikasi|file` + `?sub=teks|suara`
  DevPage.jsx + DevPage.css    - **Halaman Dev (/dev): diagram flow aplikasi + grid algoritma kriptografi, hanya Admin + Dev**
frontend/src/components/
  HealthMonitor.jsx             - Render null; polling /health di background, error → console (bukan UI)
  Skeleton.jsx + .css           - Komponen loading placeholder
  IdPhotoCapture.jsx + .css     - Kamera capture foto KTP/SIM saat registrasi: guide frame, ganti kamera, ambil ulang, hasil foto
  Icon.jsx                      - Kumpulan ikon SVG inline yang dipakai lintas halaman (termasuk ikon kartu statistik undangan)
  TextMessagesPanel.jsx         - Panel tab Pesan Teks: pilihan algoritma AES-256-GCM/ChaCha20-Poly1305/Vigenère + field key Vigenère, enkripsi & dekripsi via ID pesan
  VoiceMessagesPanel.jsx + .css - Panel tab Pesan Suara (admin): rekam via MediaRecorder, pratinjau, kirim terenkripsi, inbox + playback
  UsbTokenPanel.jsx + .css      - Panel kelola USB token
  AuthGuard.jsx                 - **Route guard: redirect ke /atur-keamanan jika belum setup Windows Hello/Dongle**
  RoleGuard.jsx                 - **Route guard: hanya izinkan role yang diizinkan (admin/dev untuk /dev)**
  Nav.jsx                       - **Navigation seragam: baca `user` dari `useAuth()` (prop `user` cuma fallback), tampilkan menu akun (avatar inisial · username · badge role) + dropdown Pengaturan / Log Keamanan Saya (admin saja) / Keluar; drawer mobile via `.nav-menu`; TIDAK tampil di halaman auth (`/masuk`, `/daftar`) yang memakai chrome sendiri (back-btn + logo)**
  ElectionModals.jsx            - **Modal CRUD pemilihan & kandidat di dasbor admin**
  IsometricFlow.tsx           - **Diagram alur 2D: Flow Aplikasi (GET /dev/flow)** — kanvas ber-grid + panah SVG
  IsoNode.tsx                 - **Kartu langkah** pada diagram (ikon peran + label), posisi via CSS variable
  IsoShared.tsx               - Loading / error + retry / section header / legenda (dipakai kedua tab)
  isoTheme.ts                 - Palet peran, withAlpha(), konstanta layout kanvas
  IsometricCrypto.tsx         - **Grid algoritma kriptografi (GET /dev/crypto)**
  CryptoCard.tsx              - Kartu algoritma kripto yang bisa dibuka
frontend/src/index.css          - Reset global + font family
frontend/src/main.jsx           - ReactDOM.createRoot + impor `cursor.css` agar kursor kustom TrueCount berlaku di seluruh aplikasi
frontend/src/styles/cursor.css  - Kumpulan aturan kursor kustom untuk state normal, link, tombol, teks, resize, grab, grabbing, zoom, copy, menu, wait, loading, help, dan nope (PNG 32/64px + fallback bawaan browser)
```

### Database

```
database/migrations/001_init.sql  - 10 tabel (lihat seksi DB)
database/seeds/001_admin.sql      - Admin: username=admin, password=Admin@1234
database/seeds/002_dummy_users.sql - User dummy: pemilih1, pemilih2 (lihat seksi 4.5)
database/seeds/003_dev_user.sql    - User dev: username=dev, password=Dev@1234, role=dev
database/migrate.php              - php database/migrate.php [--seed] [--fresh]
```

### Akun User (untuk testing)

| Username | Password | Role | Email | Keterangan |
| --- | --- | --- | --- | --- |
| `admin` | `Admin@1234` | admin | admin@truecount.local | Akun utama (seed 001) |
| `pemilih1` | `Pemilih@123` | voter | pemilih1@truecount.local | Dummy - testing pemilihan |
| `pemilih2` | `Pemilih@123` | voter | pemilih2@truecount.local | Dummy - testing pemilihan |
| `dev` | `Dev@1234` | dev | dev@truecount.local | Akses halaman dev (`/dev`) - seed 003 |

- Semua password di-hash dengan **Argon2id** (memory=65536, time=4, threads=2)
- Seed dijalankan via `php database/migrate.php --seed`
- User `tc_test_*`, `bound_*`, dll. adalah **sisa test suite** (`tests/api_test.php`) — kalau muncul, hapus dengan:
  ```sql
  DELETE FROM users WHERE username LIKE 'tc_test_%' OR username LIKE 'bound_%';
  ```

---

## 5. URL Routing Frontend

| Path | Komponen | Keterangan |
| --- | --- | --- |
| `/` | `LandingPage` | Halaman utama |
| `/__server` | `ClientConfigPage` | Konfigurasi runtime desktop (Client/Server — mode `standalone` lama otomatis dianggap Server) — juga dibuka via Ctrl+Shift+Alt+S |
| `/tentang` | `AboutPage` | Halaman tentang aplikasi (proyek, tim, stack) |
| `/masuk` | `LoginPage` | Login + tombol "Daftar dengan undangan" (→ `/daftar`) untuk alur desktop |
| `/daftar` | `RegisterPage` | Pendaftaran - invite-only, via query `?undangan=<token>` ATAU tempel link/kode undangan manual. Setelah token valid: **step 1 foto KTP/SIM** (wajib) → **step 2 detail akun** dengan validasi inline + cek username |
| `/atur-keamanan` | `SecuritySetupPage` | **Setup keamanan wajib (Windows Hello/Dongle) — redirect dari AuthGuard** |
| `/dasbor` | `DashboardPage` | Dasbor (easter egg 5-klik, tab admin: Pemilihan/Undangan/Blockchain Audit/Log Keamanan via `?tab=`, ada auth guard) |
| `/pilih` | `VotePage` | Halaman pemilihan - kandidat, tombol besar berwarna (Sprint 2 ✅, ada auth guard) |
| `/hasil/:id` | `ResultsPage` | Hasil pemilihan + verifikasi blockchain (Sprint 2 ✅, ada auth guard) |
| `/pengaturan` | `ProfileSettingsPage` | Pengaturan keamanan: change password, Windows Hello, USB token |
| `/profil/:userId?` | `UserProfilePage` | Profil pengguna + foto KTP/SIM (lightbox) + form permintaan perubahan data; tanpa `userId` = profil sendiri, admin boleh lihat user lain |
| `/server-error` | `ServerErrorPage` | Halaman error saat backend/database tidak dapat dihubungi |
| `/usb-token-test` | `UsbTokenTestPage` | Halaman test USB token: deteksi, decrypt, challenge-response (ada auth guard) |
| `/safe-zone` (alias lama `/pesan-terenkripsi`) | `EncryptedMessagesPage` | **Safe Zone**: sub-tab **Komunikasi Terenkripsi** (Pesan Teks & Pesan Suara, admin) + **Penyimpanan File** (admin), state via `?tab=komunikasi\|file` & `?sub=teks\|suara` (ada auth guard) |
| `/pesan-suara` | Redirect → `/safe-zone?tab=komunikasi&sub=suara` | Alias lama halaman pesan suara |
| `/log-keamanan/:id` | `UserSecurityLogPage` | **Riwayat percobaan login + foto kamera (audit admin)** |
| `/dev` | `DevPage` | **Halaman Dev - diagram flow isometrik + grid kriptografi (hanya admin + dev)** |
| `/login` | Redirect → `/masuk` | Alias lama |
| `/register` | Redirect → `/daftar` | Alias lama |
| `/dashboard` | Redirect → `/dasbor` | Alias lama |
| `*` | Redirect → `/` | Catchall |

---

## 6. API Endpoints

Base URL: `http://localhost:8000`

| Method | Path | Auth | Request Body | Response |
| --- | --- | --- | --- | --- |
| GET | `/health` | - | - | `{status, app, database, ip}` - status `ok`/`degraded`, dipakai indikator status di frontend |
| POST | `/auth/register` | Invite token | `{username, email, password, invite_token, id_photo?, id_photo_type?}` | `201 {message, user}` - publik TIDAK bisa daftar bebas. `id_photo` = data URL JPEG/PNG (maks 5 MB), disimpan terenkripsi AES-256-GCM di `storage/id_photos/` |
| GET | `/auth/check-username?username=` | - | query `username` | `200 {available, message}` - cek ketersediaan username (debounce 500 ms di register) |
| POST | `/auth/login` | - | `{identifier, password}` | `200 {message, token, user}` |
| POST | `/auth/logout` | - | - | `200 {message}` |
| GET | `/auth/me` | Bearer JWT | - | `200 {user}` |
| POST | `/auth/change-password` | Bearer JWT | `{current_password, new_password}` | `200 {message}` - ganti password (Argon2id) |
| POST | `/auth/webauthn/register/start` | Bearer JWT | `{display_name?}` | `200 {challenge, challenge_id, user, rp}` - mulai register Windows Hello |
| POST | `/auth/webauthn/register/verify` | Bearer JWT | `{challenge_id, credential_id, attestation_object, client_data_json}` | `201 {message, credential_id}` - verifikasi registrasi WebAuthn |
| GET | `/auth/webauthn/list` | Bearer JWT | - | `200 {credentials}` - daftar Windows Hello user |
| POST | `/auth/webauthn/{id}/revoke` | Bearer JWT | - | `200 {message}` - hapus Windows Hello |
| GET | `/auth/security-setup` | Bearer JWT | - | `200 {has_webauthn, has_dongle, requires_setup, user_id}` - **cek status keamanan user** |
| POST | `/auth/security-status` | - | `{identifier}` | `200 {found, has_webauthn, has_dongle, requires_setup}` - **cek status keamanan by identifier (publik)** |
| POST | `/auth/attempts/log` | - | `{identifier, method, success, error?, user_agent?}` | `200 {message}` - **log attempt login ke DB (dipanggil oleh backend secara internal saat login; frontend TIDAK lagi memanggil ini langsung untuk mencegah duplikasi baris)** |
| POST | `/auth/attempts/reset` | - | `{identifier}` | `200 {message}` - **reset failed attempts (dipanggil backend setelah login berhasil)** |
| GET | `/auth/attempts/list` | Bearer JWT (admin) | - | `200 {attempts}` - **daftar riwayat percobaan login (audit admin)** |
| GET | `/auth/attempts/{id}/photo` | Bearer JWT (admin) | - | `image/*` - **foto kamera percobaan login** |
| GET | `/invites` | Bearer JWT (admin) | - | `200 {stats, invites}` - status: `menunggu`/`diterima`/`kedaluwarsa`/`dibatalkan` |
| POST | `/invites` | Bearer JWT (admin) | `{email?, role?}` | `201 {message, invite}` - `invite.link` = `/daftar?undangan=<token>` |
| GET | `/invites/verify` | - | query `?token=` | `200 {valid, invite}` / `400` / `404` |
| POST | `/invites/{id}/revoke` | Bearer JWT (admin) | - | `200 {message}` - batalkan undangan |
| POST | `/mfa/usb/register/start` | Bearer JWT | - | `200 {challenge_id, challenge}` - challenge 32 byte random, TTL 5 menit |
| POST | `/mfa/usb/register/verify` | Bearer JWT | `{challenge_id, signature, public_key, label?}` | `201 {message, credential}` - verifikasi ECDSA P-256 |
| POST | `/mfa/usb/authenticate/start` | - (identifier-based) | `{identifier}` | `200 {challenge_id, challenge, allowCredentials[], user}` - mulai MFA login USB token |
| POST | `/mfa/usb/authenticate/verify` | - | `{challenge_id, credential_id, signature}` | `200 {message, token, user}` - verifikasi MFA login USB token, return JWT |
| GET | `/mfa/usb/list` | Bearer JWT | - | `200 {credentials}` - daftar USB token user |
| POST | `/mfa/usb/{id}/revoke` | Bearer JWT | - | `200 {message}` - nonaktifkan token |
| POST | `/mfa/usb/{id}/label` | Bearer JWT | `{label}` | `200 {message, label}` - update label |
| GET | `/elections` | Bearer JWT | - | `200 {elections}` - daftar pemilihan |
| POST | `/elections` | Bearer JWT (admin) | `{title, description, start_time, end_time, status?}` | `201 {election}` - buat pemilihan baru |
| GET | `/elections/:id` | Bearer JWT | - | `200 {election, candidates}` - detail pemilihan + kandidat |
| PUT | `/elections/:id` | Bearer JWT (admin) | `{title, description, start_time, end_time, status?}` | `200 {message}` - ubah pemilihan |
| DELETE | `/elections/:id` | Bearer JWT (admin) | - | `200 {message}` - hapus pemilihan |
| GET | `/elections/:id/candidates` | Bearer JWT | - | `200 {candidates}` - daftar kandidat |
| POST | `/elections/:id/candidates` | Bearer JWT (admin) | `{name, vision, mission, photo_path?}` | `201 {candidate}` - tambah kandidat |
| GET | `/elections/:id/candidates/:cid/photo` | Bearer JWT | - | `image/*` - foto kandidat terenkripsi |
| POST | `/elections/:id/candidates/:cid/photo` | Bearer JWT (admin) | form-data `photo` | `200 {message, photo_path}` - upload foto kandidat |
| PUT | `/elections/:id/candidates/:cid` | Bearer JWT (admin) | `{name, vision, mission}` | `200 {message}` - ubah kandidat |
| DELETE | `/elections/:id/candidates/:cid` | Bearer JWT (admin) | - | `200 {message}` - hapus kandidat |
| GET | `/elections/:id/voters` | Bearer JWT (admin) | - | `200 {voters}` - daftar voter terdaftar |
| POST | `/elections/:id/voters` | Bearer JWT (admin) | `{user_id}` | `201 {voter}` - daftarkan voter ke pemilihan |
| DELETE | `/elections/:id/voters/:userId` | Bearer JWT (admin) | - | `200 {message}` - keluarkan voter dari pemilihan |
| GET | `/elections/:id/results` | Bearer JWT | - | `200 {results, total_votes}` - hasil tally pemilihan |
| POST | `/elections/:id/vote` | Bearer JWT | `{candidate_id, encrypted_vote, nonce, integrity_hash}` | `201 {message}` - kirim suara (voter) |
| POST | `/elections/blockchain/seal` | Bearer JWT (admin) | - | `200 {block}` - seal block blockchain |
| GET | `/elections/blockchain/verify` | Bearer JWT | - | `200 {valid, blocks}` - verifikasi integritas blockchain |
| GET | `/users/voters` | Bearer JWT (admin) | - | `200 {voters}` - daftar semua voter aktif di sistem |
| GET | `/users/search?q=` | Bearer JWT (admin) | - | `200 {users}` - cari pengguna (admin, untuk log keamanan) |
| GET | `/users/profile?id=` | Bearer JWT | query `id` (opsional) | `200 {user}` - profil + `id_photo_path`/`id_photo_type`; tanpa `id` = profil sendiri, admin boleh lihat user lain |
| GET | `/users/photo?id=` | Bearer JWT | query `id` = `photo_path` | `image/jpeg` - foto KTP/SIM didekripsi AES-256-GCM saat disajikan |
| POST | `/users/request-change` | Bearer JWT | `{user_id, field, new_value, reason}` | `200 {message}` - ajukan perubahan `username`/`email`/`phone`/`address`; tersimpan di `change_requests` |
| GET | `/voice-messages/admins` | Bearer JWT (admin) | - | `200 {admins}` - daftar admin aktif selain akun sendiri |
| POST | `/voice-messages` | Bearer JWT (admin) | form-data `audio`, `recipient_id`, `duration_seconds` | `201 {message, voice_message}` - audio dienkripsi ChaCha20-Poly1305 |
| GET | `/voice-messages/inbox` | Bearer JWT (admin) | - | `200 {messages, total}` - pesan suara yang diterima |
| POST | `/voice-messages/{id}/read` | Bearer JWT (admin) | - | `200 {message}` - tandai pesan sudah dibaca |
| GET | `/voice-messages/{id}/audio` | Bearer JWT (admin, penerima) | - | `audio/*` - playback audio (`404` jika bukan penerima) |
| POST | `/encrypted-messages` | Bearer JWT | `{message, algorithm, vigenere_key?}` | `201 {success, message, data:{id, algorithm}}` - server yang mengenkripsi. `algorithm`: `aes256gcm` (default) / `chacha20` / `vigenere` (wajib `vigenere_key` huruf A-Z) |
| GET | `/encrypted-messages/:id` | Bearer JWT | header `X-Vigenere-Key` (untuk pesan Vigenere) | `200 {success, message, data:{id, plaintext}}` - dekripsi pesan milik user sendiri |
| GET | `/dev/flow` | Bearer JWT (admin/dev) | - | `200 {flow: [...]}` - data alur aplikasi (nodes & edges) untuk halaman dev |
| GET | `/dev/crypto` | Bearer JWT (admin/dev) | - | `200 {algorithms: [...]}` - data algoritma kriptografi untuk halaman dev |

### Error Format

Semua error menggunakan format: `{ "error": "Pesan error dalam Bahasa Indonesia." }`

### HTTP Status Codes yang dipakai

- `200` - OK
- `201` - Created (register berhasil / undangan dibuat)
- `401` - Unauthorized (token invalid / credentials salah)
- `403` - Forbidden (akun nonaktif / bukan admin / daftar tanpa undangan)
- `404` - Not found (endpoint atau undangan tidak ada)
- `405` - Method not allowed
- `409` - Conflict (username/email duplikat)
- `422` - Unprocessable Entity (validasi gagal)

---
 
## 7. Database Schema
 
16 tabel inti + `change_requests` - lihat folder `database/migrations/` (migration 001–015, termasuk `014_add_id_photo_to_users.sql` dan `015_add_profile_fields_to_users.sql`). Tabel `change_requests` dibuat otomatis oleh `users/request_change.php` saat permintaan perubahan pertama dikirim.

| Tabel | Sprint | Keterangan |
| --- | --- | --- |
| `users` | 1 ✅ | id, username, email, password_hash, role (admin/voter/dev), is_active, id_photo_path, id_photo_type (ktp/sim), phone, address |
| `biometric_credentials` | 4 | WebAuthn/FIDO2 - FK ke users (termasuk last_used_at) |
| `usb_tokens` | 4 | USB Token (legacy table dari migration 001) |
| `usb_token_credentials` | 4 | **USB Token (software token di flashdisk) - ECDSA P-256 public key storage** |
| `webauthn_challenges` | 4 | Challenge WebAuthn (TTL 5 menit, single-use) - registration & authentication |
| `usb_challenges` | 4 | **Challenge sementara untuk register/authenticate USB token (TTL 5 menit, single-use)** |
| `auth_attempts` | 4b | **Log percobaan login: user_id, identifier, method (webauthn/dongle/password), success, error, ip_address, user_agent, photo_path, created_at** |
| `invites` | 2 ✅ | Undangan pendaftaran - token, email (nullable), role, status (pending/accepted/revoked), expires_at, created_by, used_by |
| `elections` | 2 ✅ | Pemilihan - FK ke users (created_by) |
| `candidates` | 2 ✅ | Kandidat - FK ke elections (termasuk photo_path) |
| `voters` | 2 ✅ | Partisipasi (has_voted tapi BUKAN isi suara) - FK ke users + elections |
| `ballots` | 2 ✅ | **TIDAK ada FK ke users** - privacy by design (encrypted_vote, nonce, integrity_hash) |
| `encrypted_messages` | 3 ✅ | Modul kriptografi (Vigenere, AES-256-GCM, ChaCha20) |
| `encrypted_files` | 3 ✅ | File terenkripsi (nonce, auth_tag, file_size, mime_type via migration 011) |
| `voice_messages` | 3 ✅ | Pesan suara antar-admin - sender_id, recipient_id, file_id (FK encrypted_files), duration_seconds, is_read, read_at (migration 013) |
| `blocks` | 3 ✅ | Blockchain sederhana (seal & verify hasil pemilihan) |
| `change_requests` | 5 | Permintaan perubahan profil (username/email/phone/address) — dibuat otomatis oleh endpoint `POST /users/request-change`, status pending/approved/rejected |

**Penting:** `ballots` tidak punya FK ke `users` atau `voters` secara sengaja - suara dan identitas pemilih terpisah.

---

## 8. Auth Flow

```
1. Admin POST /invites → buat undangan (token random, expiry 7 hari, role + email opsional)
2. Calon pengguna buka /daftar?undangan=<token> (atau tempel link/kode undangan di halaman /daftar → URL diseragamkan jadi ?undangan=<token>) → frontend cek GET /invites/verify
3. User POST /auth/register dengan invite_token → undangan divalidasi
   (pending + belum kedaluwarsa) → password di-hash Argon2id → simpan ke DB
   → undangan ditandai accepted (UPDATE bersyarat, atomik)
3a. Sebelum form akun, UI mewajibkan foto KTP/SIM (step 1). Foto dikirim sebagai
    data URL, divalidasi (JPEG/PNG, maks 5 MB), dienkripsi AES-256-GCM, lalu
    disimpan di storage/id_photos/. Kolom users.id_photo_path + id_photo_type diisi.
3b. Form akun memvalidasi inline saat blur & submit: username 3+ (huruf kecil/angka/
    underscore, cek ketersediaan via GET /auth/check-username), email valid,
    password min. 8 karakter + 1 angka + 1 karakter khusus, konfirmasi cocok.
4. User POST /auth/login → verifikasi Argon2id → generate JWT HS256
5. Frontend simpan token di localStorage key: 'tc_token' + AuthContext
6. Request ke endpoint protected → kirim header: Authorization: Bearer <token>
7. middleware/auth.php → requireAuth() / requireAdmin() → verifyJwt() → return payload
8. Logout → frontend hapus 'tc_token' dari localStorage

=== Auth Security Layer (Sprint 4b) ===
9. Saat akses route protected (/dasbor, /pilih, /pengaturan, dll):
   - AuthGuard cek GET /auth/security-setup (pakai JWT)
   - Jika requires_setup=true → redirect ke /atur-keamanan (simpan returnTo)
10. Di /atur-keamanan:
    - User WAJIB setup minimal 1 metode: Windows Hello (butuh kamera) ATAU Dongle
    - Setelah setup → redirect balik ke returnTo (default /dasbor)
11. Saat login di /masuk:
    - Default: Windows Hello (jika tersedia & kamera aktif)
    - Dongle: jika Tauri desktop
    - Kata Sandi: HIDDEN by default
      → Muncul jika: 5+ percobaan gagal (lock 15 menit) ATAU user belum setup keamanan (onboarding)
    - Semua attempt (success/gagal) di-log ke DB **oleh backend secara internal** di `login.php`, `webauthn_login_verify.php`, dan `authenticate_verify.php` (single source of truth — frontend hanya simpan counter lokal untuk UI lockout/password fallback)
    - Kamera wajib aktif untuk Windows Hello (verifikasi frame bukan gelap/shutter tertutup)
    - Foto kamera ditangkap sebelum auth dikirim (simpan ke `auth_attempts.photo_path`)
12. Auto-session management:
    - Cek JWT expiry client-side tiap 30 detik → auto-logout jika expired
    - Intercept fetch → 401 → auto-logout + redirect /masuk
    - Nav bar: saat authenticated tampil **menu akun** (avatar inisial + username + badge role) → dropdown Pengaturan, Log Keamanan Saya (`/log-keamanan/{id}`, hanya role admin), Keluar; `user` diambil dari `useAuth()`, bukan dari prop App
```

**Tanpa undangan valid, `POST /auth/register` → 403** - pendaftaran publik ditutup.
Role akun baru mengikuti role di undangan (`voter` default, admin bisa undang admin).
Undangan terikat email → email akun dipaksa mengikuti email undangan.

**JWT Payload:**

```json
{ "sub": 1, "username": "admin", "email": "...", "role": "admin", "iat": ..., "exp": ... }
```

**Username dari token di frontend:**

```js
const payload = JSON.parse(atob(token.split('.')[1]))
payload.username  // "admin"
```

---

## 8.5. Flow Aplikasi (End-to-End)

Berikut alur lengkap penggunaan aplikasi dari awal hingga akhir, menurut peran pengguna:

### A. Alur Admin / Panitia

```mermaid
flowchart TD
    A["Login /masuk<br/>Windows Hello / Dongle / Kata Sandi fallback"] --> B["AuthGuard cek security setup"]
    B -->|"belum setup"| C["Redirect /atur-keamanan"]
    B -->|"sudah"| D["/dasbor — panel undangan<br/>statistik menunggu/diterima/kedaluwarsa/dibatalkan"]
    C --> D
    D --> E["Buat undangan: POST /invites<br/>link /daftar?undangan=token"]
    E --> F["Bagikan tautan undangan ke calon pemilih"]
    F --> G["Buat pemilihan: POST /elections<br/>judul, deskripsi, waktu, status"]
    G --> H["Kelola kandidat: POST /elections/:id/candidates<br/>+ upload foto"]
    H --> I["Daftarkan voter: POST /elections/:id/voters"]
    I --> J["Pantau hasil /hasil/:id<br/>tally + blockchain verify"]
    J --> K["Seal blok: POST /elections/blockchain/seal"]
    K --> L["Verifikasi integritas:<br/>GET /elections/blockchain/verify"]
    L --> M["Audit: /users/search → /log-keamanan/:id"]
    M --> N["Logout → hapus token dari localStorage"]
```

### B. Alur Pemilih (Voter)

```mermaid
flowchart TD
    A["Terima tautan/kode undangan dari admin"] --> B["Buka /daftar?undangan=token<br/>atau tempel link/kode di kolom undangan"]
    B --> C["Cek validitas: GET /invites/verify?token=..."]
    C --> D["Step 1: foto KTP/SIM via kamera<br/>dienkripsi AES-256-GCM → storage/id_photos"]
    D --> D1["Step 2: detail akun + validasi inline<br/>POST /auth/register + invite_token<br/>password di-hash Argon2id"]
    D1 --> E["Login /masuk<br/>Windows Hello → Dongle → Kata Sandi"]
    E --> F["Kamera diverifikasi aktif<br/>(Windows Hello / Kata Sandi)"]
    F --> G{"Sudah setup keamanan?"}
    G -->|"belum"| H["Redirect /atur-keamanan<br/>wajib Windows Hello atau Dongle"]
    G -->|"sudah"| I["Masuk /pilih<br/>lihat kandidat pemilihan aktif"]
    H --> I
    I --> J["Kirim suara: POST /elections/:id/vote<br/>AES-256-GCM, tanpa FK ke user"]
    J --> K["Lihat hasil /hasil/:id<br/>tally + verifikasi blockchain"]
    K --> L["Kelola keamanan di /pengaturan<br/>password, Windows Hello, USB token"]
    L --> M["(Opsional) Daftarkan USB token<br/>di /usb-token-test untuk MFA"]
    M --> N["Logout"]
```

### C. Alur Login dengan Security Layer (Sprint 4b)

```mermaid
flowchart TD
    A["User buka /masuk"] --> B["Default method<br/>Windows Hello (supported + kamera aktif)<br/>Dongle (Tauri) · Kata Sandi HIDDEN"]
    B --> C["Input identifier (username/email)"]
    C --> D["POST /auth/security-status"]
    D --> E{"Punya WebAuthn / Dongle?"}
    E -->|"belum"| F["Kata Sandi TAMPIL (onboarding)"]
    E -->|"sudah"| G["Pilih method"]
    F --> G
    G --> H["Windows Hello<br/>kamera wajib aktif (canvas sampling)<br/>ambil foto → loginWithWindowsHello"]
    G --> I["Dongle<br/>start USB auth → input PIN<br/>sign challenge → verify → JWT"]
    G --> J["Kata Sandi<br/>kamera tetap diverifikasi<br/>POST /auth/login + photo"]
    H --> R{"Berhasil?"}
    I --> R
    J --> R
    R -->|"ya"| S["login(token, user) → navigate /dasbor<br/>reset counter lokal + backend reset attempts"]
    R -->|"tidak, sudah 5x"| T["Lock 15 menit<br/>Kata Sandi TAMPIL (emergency fallback)"]
    T -.-> J
```

### D. Alur USB Token (Sprint 4 + auto-provision)

```mermaid
flowchart TD
    A["Colok flashdisk"] --> B["App desktop polling tiap 2 detik<br/>list_usb_drives (deteksi drive ADA token & KOSONG)"]
    B --> C{"Flashdisk berisi<br/>.truecount_token?"}
    C -->|"kosong"| C2["Form PIN BARU + konfirmasi<br/>create_usb_token_file<br/>generate keypair → encrypt → tulis file"]
    C -->|"sudah ada"| D["Form PIN yang sudah ada"]
    C2 --> D
    D --> E["Daftarkan: /mfa/usb/register/start<br/>challenge → decrypt → sign<br/>→ /mfa/usb/register/verify"]
    E --> F["Token terdaftar ke akun<br/>tampil di tab USB Token<br/>daftar, revoke, label"]
    F --> G["Login MFA: /mfa/usb/authenticate/start<br/>wait USB → input PIN → sign<br/>→ /mfa/usb/authenticate/verify → JWT"]

    C -.->|"alternatif CLI"| C1["php database/generate_test_token.php<br/>drive user_id pin"]
    C1 --> D
```

> **Catatan:** logika di atas dikodekan sekali di `frontend/src/hooks/useUsbRegisterFlow.ts` dan dipakai bersama oleh `ProfileSettingsPage`, `SecuritySetupPage`, dan `UsbTokenPanel` — jangan diduplikasi lagi di masing-masing surface.

---

## 9. Konvensi Kode

### PHP

- Tidak pakai framework - semua native
- Setiap endpoint adalah file terpisah di `api/<modul>/<action>.php`
- `require_once` di setiap file, bukan autoloader
- `jsonResponse()` selalu dipakai untuk output JSON - tidak pernah `echo json_encode()` langsung
- PDO prepared statements - tidak pernah string interpolasi untuk query

### React / JS

- Function components only - tidak ada class component
- CSS Modules tidak dipakai - file `.css` per halaman di folder yang sama
- State management: React `useState` + `localStorage` - belum ada Context/Redux
- Fetch native dipakai (bukan axios) di Sprint 1
- Animasi lewat CSS keyframes + `IntersectionObserver` hook - tidak ada Framer Motion

### CSS

- CSS custom properties (variables) di `:root` tiap file - belum ada design token global
- Mobile-first dengan breakpoint `768px`, `860px`, `1024px`, `1440px`
- Animasi menggunakan `cubic-bezier(0.22, 1, 0.36, 1)` sebagai `--ease-out` utama
- `--ease-spring: cubic-bezier(0.34, 1.56, 0.64, 1)` untuk efek bounce

---

## 10. Easter Egg Dashboard

Brand "TrueCount" di dashboard adalah `<button>` (bukan teks). Klik 5x:

1. Counter 1–4: muncul 5 titik di sebelah brand, mengisi satu per satu (merah)
2. Klik ke-5: Web Audio API beep 880→440Hz, overlay merah muncul
3. Overlay: 3 lingkaran merah mengembang dari tengah (ripple), card notif pop-in dengan username
4. Username diambil dari JWT di localStorage via `atob(token.split('.')[1])`

---

## 11. Desktop (Tauri)

Desktop app **sudah bisa di-build dan berjalan** - installer `.msi` + `.exe` (NSIS) sukses dihasilkan:

- Rust + Cargo sudah terinstall di mesin developer.
- Icons: sudah di-generate dari `frontend/public/raise_hand.jpg` via
  `npx tauri icon public/raise_hand.jpg --fit cover`.
- Backend PHP **di-spawn otomatis** oleh Rust saat app start (bukan lagi proses terpisah).
- Folder `backend/` di-bundle ke installer sebagai resource
  (`"resources": { "../../backend": "backend" }` di `tauri.conf.json`).

### Auto-spawn PHP - sudah diimplementasi di `src-tauri/src/lib.rs`

1. Startup: cek port 8000 - kalau sudah ada server lain, skip spawn.
2. Cari folder backend: resource dir (production) → relatif lokasi exe → cwd (dev).
3. Spawn `php -S 127.0.0.1:8000 -t <backend> <backend>/index.php` dengan
   `CREATE_NO_WINDOW` (tanpa konsol) di Windows.
4. Saat app ditutup (`RunEvent::Exit`): child process PHP di-kill.
5. Path `\\?\` (Windows extended-length path dari Tauri) di-strip dulu -
   PHP tidak bisa membuka file dengan prefix itu.
6. **PHP harus terinstall di mesin user & ada di PATH** - belum di-bundle
   sebagai sidecar binary (masih rencana Sprint 4).

### Konfigurasi penting `src-tauri/`

- `Cargo.toml`: `tauri = { version = "2", features = ["wry"], default-features = false }`
  - fitur `dialog` di-disable karena butuh `TaskDialogIndirect` yang tidak ada
  di Windows lama (error "Entry Point Not Found").
- `main.rs`: `windows_subsystem = "windows"` - release build tanpa window konsol.
- `lib.rs`: `tauri::Builder::<tauri::Wry>::default()` - type runtime explicit
  karena `default-features = false`.
- `vite.config.js`: minifier **terser**, target `['es2020', 'chrome90', 'safari13']`
  - kombinasi yang kompatibel dengan Vite 8 (esbuild & terser keduanya devDependency).
- `frontend/src/pages/LoginPage.jsx` (baris ~355): deteksi lingkungan Tauri pakai
  `'__TAURI_INTERNALS__' in window` — **bukan** `window.__TAURI__`.
  `window.__TAURI__` hanya tersedia kalau `app.withGlobalTauri` di `tauri.conf.json`
  di-set `true` (belum ada di proyek ini). `__TAURI_INTERNALS__` selalu tersedia
  saat berjalan di Tauri (dev & build), konsisten dengan `hooks/useUsbToken.ts`.
  Jika pakai `window.__TAURI__`, tombol "Dongle Keamanan" di halaman masuk akan
  selalu **disabled** di app desktop.

### Logging (untuk debugging)

| File | Lokasi (Windows) |
| --- | --- |
| Log app (spawn, path, error) | `%LOCALAPPDATA%\com.truecount.app\logs\truecount.log` |
| Log PHP server | `%LOCALAPPDATA%\com.truecount.app\logs\php.log` |

---

## 11.5. USB Token System (Sprint 4)

> **Status:** Registrasi & manajemen token sudah jalan. **Login MFA via USB token juga sudah diimplementasi** (`/mfa/usb/authenticate/*`) — identifier-based challenge → sign → verify → JWT. Lihat Section 12 (Sprint 4) untuk detail lengkap.

### Arsitektur

| Komponen | File | Fungsi |
|----------|------|--------|
| **Rust Monitor** | `src-tauri/src/usb_token.rs` | Background task polling drive removable tiap 2 detik, scan file `.truecount_token`, emit event `usb-token-detected` (include `is_valid` flag) |
| **Tauri Command** | `decrypt_usb_token_private_key` | Decrypt private key PKCS#8 (AES-256-GCM + PBKDF2) dari file USB, return JWK untuk Web Crypto API |
| **Tauri Command** | `scan_usb_tokens` | Scan aktif semua drive removable → return daftar token ditemukan (include `is_valid` flag untuk deteksi corrupt) |
| **Tauri Command** | `list_usb_drives` | Daftar SEMUA drive removable (termasuk yang belum ada token) — untuk UI pemilihan drive **dan deteksi flashdisk kosong saat auto-provision**. Field `is_removable=false` menandai entri debug (current working directory pada build debug), bukan drive fisik |
| **Tauri Command** | `create_usb_token_file` | Buat file token BARU di USB: generate keypair P-256 → encrypt PKCS#8 (PBKDF2+AES-GCM) → tulis `.truecount_token`. **TANPA registrasi** — daftar terpisah |
| **Frontend Hook** | `frontend/src/hooks/useUsbToken.ts` | Listen event Tauri, polling scan, state management, crypto helpers (importKey, sign, verify). Menyimpan `errorRef` (mirror sinkron `error`) agar pesan error decrypt terbaca tepat setelah await |
| **Frontend Hook** | `frontend/src/hooks/useUsbRegisterFlow.ts` | **Flow registrasi terpadu (auto-provision)**: polling `list_usb_drives` → auto-pilih drive → `create-pin` (flashdisk kosong) ATAU `enter-pin` (sudah ada token) → sign → submit. Berisi guard `runIdRef` agar start/submit lama yang masih tertunda di jaringan tidak menulis state setelah user keluar |
| **Panel** | `frontend/src/components/UsbTokenPanel.jsx` | Panel "USB Token": daftar token, register flow (modal), **buat token baru (modal)**, revoke, label |
| **Halaman** | `frontend/src/pages/ProfileSettingsPage.jsx` | Tab **USB Token (MFA)** di `/pengaturan` — surface utama register + kelola token (admin) |
| **Halaman** | `frontend/src/pages/SecuritySetupPage.tsx` | `/atur-keamanan` — pemilihan metode wajib; langkah Dongle memakai `useUsbRegisterFlow` |
| **Test Page** | `frontend/src/pages/UsbTokenTestPage.jsx` | Halaman `/usb-token-test` - UI deteksi token, input PIN, dekripsi, challenge-response test |
| **Generator** | `database/generate_test_token.php` | CLI generate file `.truecount_token` untuk testing (alternatif dev) |
| **Migration** | `database/migrations/003_usb_tokens.sql` + `004_usb_challenges.sql` | Tabel `usb_token_credentials` (public key) + `usb_challenges` (challenge TTL 5 menit) |

### Format File Token (`.truecount_token`)

```json
{
  "v": 1,
  "uid": 1,
  "alg": "ES256",
  "pk": "base64url(SPKI_DER_public_key)",
  "sk_enc": "base64url(AES256_GCM(PKCS8_DER_private_key))",
  "salt": "base64url(PBKDF2_salt)",
  "iv": "base64url(AES_GCM_iv)"
}
```

- **Kriptografi**: ECDSA P-256 (secp256r1) — sama dengan WebAuthn/FIDO2
- **Enkripsi Private Key**: AES-256-GCM + PBKDF2-HMAC-SHA256 (100k iterasi)
- **Credential ID**: SHA-256(SPKI public key) — identifier unik per token

### Flow Test

```
Cara utama (auto-provision — satu langkah):
1. Buka Pengaturan → tab USB Token → "＋ Daftarkan USB Baru"
2. Colok flashdisk kosong → auto-detect (±2 detik) → form PIN BARU muncul
3. Isi PIN + konfirmasi → "Buat & Daftarkan Token"
   (file .truecount_token ditulis, lalu langsung didaftarkan)

Cara lama (token sudah ada / via CLI):
1. Generate token: php database/generate_test_token.php H:/ 1 "123456"
2. Colok USB → "＋ Daftarkan USB Baru" → auto-detect → form PIN yang sudah ada
3. Verify signature di backend → token terdaftar ke akun login
4. Tab USB Token menampilkan token + bisa revoke/label
```

### Tauri Config (Permission FS)

> ⚠️ **Format lama (`scope` di `plugins.fs`) TIDAK berlaku lagi** — Tauri v2 memindahkan permission ke folder `capabilities/`. Config lama menyebabkan error `PluginInitialization("fs", ... unknown field 'scope')`.

**1. `tauri.conf.json` (hanya ini yang valid):**
```json
"plugins": {
  "fs": {
    "requireLiteralLeadingDot": false
  }
}
```

**2. `capabilities/default.json` (permission file system):**
```json
{
  "identifier": "default",
  "windows": ["main"],
  "permissions": [
    "core:default",
    "opener:default",
    "fs:default",
    {
      "identifier": "fs:scope",
      "allow": [
        { "path": "$REMOVABLE/**" },
        { "path": "$REMOVABLE/.truecount_token" }
      ]
    }
  ]
}
```

**3. Commands Rust (tidak butuh permission FS)** — monitor & decrypt membaca file langsung dari Rust (`std::fs`), bukan lewat plugin FS JS. Permission FS di atas hanya untuk pemakaian JS langsung ke filesystem di masa depan.

### Database Migration Baru

```sql
-- database/migrations/003_usb_tokens.sql
CREATE TABLE `usb_token_credentials` (
  `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `credential_id` VARBINARY(32) NOT NULL,  -- SHA-256(SPKI)
  `public_key` VARBINARY(200) NOT NULL,    -- SPKI DER
  `label` VARCHAR(100),
  `aaguid` BINARY(16),
  `sign_count` INT UNSIGNED DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `last_used_at` TIMESTAMP NULL,
  `revoked_at` TIMESTAMP NULL,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uk_user_credential` (`user_id`, `credential_id`)
);

-- database/migrations/004_usb_challenges.sql
-- Tabel usb_challenges: challenge random 32 byte (TTL 5 menit, single-use)
-- untuk flow register & authenticate
```

### Cara Membuat Token USB (Panduan Lengkap)

> **Syarat:** Flashdisk biasa apa pun (FAT32/NTFS/exFAT, kosong atau berisi file lain — tidak akan dihapus). Butuh OpenSSL terinstall di PATH.

**Langkah 1 — Colok flashdisk & cari huruf drive**

Buka Windows Explorer → lihat huruf drive flashdisk (misal `E:`, `F:`, `H:`).

Cek dari PowerShell:
```powershell
Get-WmiObject Win32_Volume | Where-Object { $_.DriveType -eq 2 } | Select DriveLetter, Label
```
Drive dengan `DriveType = 2` = removable (flashdisk).

**Langkah 2 — Generate file token**

```bash
php database/generate_test_token.php <drive> <user_id> <pin>
```

| Argumen | Contoh | Keterangan |
| --- | --- | --- |
| `<drive>` | `H:/` | Path flashdisk (Windows: `H:/`, Linux: `/media/user/USB`, macOS: `/Volumes/USB`) |
| `<user_id>` | `1` | User ID (hanya untuk tampilan deteksi, bukan binding akun) |
| `<pin>` | `"123456"` | PIN MFA — wajib diinput setiap pakai token |

Contoh lengkap:
```bash
# Flashdisk di H:, hint user_id=1, PIN 123456
php database/generate_test_token.php H:/ 1 "123456"
```

Output sukses:
```
[→] Generate ECDSA P-256 keypair via openssl CLI...
    OK - keypair generated (138 bytes private, 91 bytes public)
[✓] Token file dibuat: H:/.truecount_token
    User ID: 1
    PIN: 123456
    Credential ID: 9ac1e993...2851
```

**Langkah 3 — Verifikasi file ada**

```powershell
# File .truecount_token tersembunyi (attrib +h), cek dengan:
dir /a H:\.truecount_token
```

**Langkah 4 — Gunakan di aplikasi**

1. Jalankan app desktop: `cd frontend && npm run desktop:dev`
2. Login → **Pengaturan** → tab **USB Token (MFA)** → **"＋ Daftarkan USB Baru"**
3. App auto-detect flashdisk (polling tiap 2 detik) → form PIN muncul (PIN baru kalau flashdisk kosong, PIN lama kalau sudah ada token)
4. Token terdaftar ke akun yang sedang login

> **Cara tanpa CLI:** flashdisk kosong juga bisa langsung dipakai — langkah 1–3 di atas tidak wajib. Cukup colok flashdisk kosong lalu ikuti "＋ Daftarkan USB Baru"; file token dibuat otomatis.

### Apa Isi File `.truecount_token`

```json
{
  "v": 1,
  "uid": 1,
  "alg": "ES256",
  "pk": "MFkwEw...",       ← public key SPKI (aman dibaca siapapun)
  "sk_enc": "O0aFAhQ...",  ← private key PKCS#8 TERENKRIPSI AES-256-GCM
  "salt": "uciOgXS...",    ← salt PBKDF2
  "iv": "w4wTCZ8C..."      ← IV AES-GCM
}
```

Kriptografi: PBKDF2-HMAC-SHA256 (100k iterasi, PIN → key) → AES-256-GCM (private key) → ECDSA P-256 (signature challenge).

### Troubleshooting Token USB

| Gejala | Penyebab | Solusi |
| --- | --- | --- |
| App tidak mendeteksi flashdisk | File token belum dibuat | Jalankan `generate_test_token.php` ke drive yang benar |
| Drive tidak muncul di Explorer | Flashdisk belum ke-mount | Cabut → colok ulang |
| "USB dicabut" saat register | Flashdisk dilepas di tengah flow | Colok lagi — UI otomatis kembali ke state menunggu (fix Sprint 4) |
| Decrypt gagal "wrong PIN" | PIN salah / file dari flashdisk lain | PIN default generator: `123456` |
| **Status dongle kuning (warning)** | File `.truecount_token` corrupt / field hilang / bukan JSON valid | Hapus file → buat ulang via "＋ Buat Token di USB" atau CLI |
| App di browser tidak auto-detect | Auto-detect hanya di Tauri desktop | Jalankan `npm run desktop:dev`, bukan browser |
| Event terlewat (USB dicolok sebelum app buka) | Event hanya emit 1x per drive | Fixed: frontend aktif polling `scan_usb_tokens` tiap 2 detik |
| **Tombol "Buat Token" tolak / error overwrite** | Flashdisk sudah punya token, belum centang konfirmasi | Centang "Saya paham, timpa token lama" lalu coba lagi |
| **Error "missing required key userId"** | Tauri v2 rename snake_case → camelCase | Sudah fix: `#[tauri::command(rename_all = "snake_case")]` |

### Keamanan & Keterbatasan (Testing Only)

| Aspek | Status |
|-------|--------|
| Private key tidak pernah ke server | ✅ Hanya di memory frontend sesaat |
| Challenge-response replay protection | ✅ Challenge random 32 byte, single-use |
| User verification (PIN) | ✅ Wajib untuk decrypt |
| File token bisa di-copy | ⚠️ Ya — ini software token, bukan hardware secure element |
| PIN bisa di-keylog | ⚠️ Ya — inherent ke software token |
| Tidak ada user presence (touch) | ⚠️ Beda dengan FIDO2 hardware key |
| **Integrasi ke auth MFA** | ✅ Sudah terintegrasi — login via `/mfa/usb/authenticate/*` (challenge → sign → verify → JWT) |

---

## 12. State Sprint

### Sprint 1 - SELESAI ✅ (Rio Meidi Ataurrahman)

- Struktur proyek (backend + frontend monorepo)
- Database schema (10 tabel di migration 001) + migration runner (`database/migrate.php`)
- Auth API: register, login, logout, me, change-password
- **Pendaftaran via undangan (invite-only) ✅** - publik ditutup, admin buat undangan via `/invites`, halaman `/daftar` terbuka lewat tautan `?undangan=<token>` ATAU tempel link/kode undangan manual di halaman (alur desktop), dasbor admin punya panel referal (stats: menunggu/diterima/kedaluwarsa/dibatalkan + form buat undangan + salin tautan)
- Landing Page (artsy, raise_hand.jpg, Jakarta Sans, #F13C35) - tombol Daftar dihapus, hanya Masuk (dengan ikon) di kanan nav
- Login + Register pages (split layout, animasi)
- Dashboard (easter egg 5-klik + panel undangan admin)
- Test otomatis: `php tests/api_test.php` (41 test, 100% pass)

### Sprint 2 - SELESAI ✅ (Muhamad Ifsal Fadhilah)

- **Election Management & Voting System sudah diimplementasikan sepenuhnya**
- Endpoint: `GET/POST /elections`, `GET/PUT/DELETE /elections/:id`, `GET/POST /elections/:id/candidates`, `GET/POST /elections/:id/candidates/:cid/photo`, `PUT/DELETE /elections/:id/candidates/:cid`, `GET/POST /elections/:id/voters`, `DELETE /elections/:id/voters/:userId`, `GET /elections/:id/results`, `POST /elections/:id/vote`, `POST/GET /elections/blockchain/seal|verify`
- Frontend: `VotePage` (`/pilih`), `ResultsPage` (`/hasil/:id`), `ElectionModals.jsx` (CRUD modal), `DashNav.jsx`
- Tabel: `elections`, `candidates`, `voters`, `ballots` (privacy by design: ballots tanpa FK ke users)
- Integrasi auth guard di halaman voting, JWT middleware
- Enkripsi ballot (AES-256-GCM) + blockchain seal/verify untuk integritas hasil

### Sprint 3 - SELESAI ✅ (Erlan Rifqi Davin D)

- **Modul Kriptografi & Keamanan Lanjutan sudah diimplementasikan sepenuhnya**
- Enkripsi pesan: Vigenere, AES-256-GCM, ChaCha20-Poly1305
- Enkripsi file upload (ChaCha20-Poly1305 dengan nonce, auth_tag, file_size, mime_type)
- Simple Blockchain (logging aktivitas pemilihan)
- Frontend: `EncryptedMessagesPage` (`/pesan-terenkripsi`) dengan tab Pesan Teks + Pesan Suara
- Tabel: `encrypted_messages`, `encrypted_files`, `blocks`
- Endpoint: `POST/GET /encrypted-messages`, `POST/GET /elections/blockchain/seal|verify`

### Sprint 4 - SELESAI ✅ (Rio Meidi Ataurrahman)

- WebAuthn biometrics (Windows Hello) ✅ — register, list, revoke via `/auth/webauthn/*`
- **Profile Settings Page ✅** (`/pengaturan`) — halaman terpusat untuk:
  - Change Password (Argon2id)
  - Windows Hello management (WebAuthn)
  - USB Token management (dipindahkan dari dasbor)
- **USB Token Test System ✅** (deteksi auto, decrypt, challenge-response test di `/usb-token-test`)
- **USB Token Login MFA ✅** (login pakai USB token via `/mfa/usb/authenticate/*` - identifier-based challenge → sign → verify → JWT)
- **USB Token Management ✅** (daftar/revoke/label token via `/mfa/usb/*` - register flow end-to-end: challenge → sign → verify)
- **USB Token Creation ✅** (User bikin token sendiri — generate keypair + encrypt + tulis file. **Auto-provision**: lewat "＋ Daftarkan USB Baru", flashdisk kosong langsung dibuatkan token + didaftarkan dalam satu langkah; tombol "＋ Buat Token di USB" tetap ada untuk membuat token terpisah/tanpa registrasi)
- Auto-spawn PHP dari Tauri untuk standalone desktop ✅ (selesai - catatan: masih butuh PHP terinstall di sistem user; bundling `php.exe` sebagai sidecar belum dilakukan)
- **Auth Security Layer (Sprint 4b) ✅**:
  - **AuthProvider & useAuth** (`hooks/useAuthSession.tsx`) — session management global, auto-expiry check, fetch interceptor 401
  - **useAuthSecurity** (`hooks/useAuthSecurity.tsx`) — failed attempts tracking, camera permission + frame validation, security setup check
  - **AuthGuard** (`components/AuthGuard.jsx`) — route guard redirect ke `/atur-keamanan` jika user belum setup keamanan
  - **SecuritySetupPage** (`pages/SecuritySetupPage.tsx`) — halaman setup keamanan wajib (Windows Hello/Dongle)
  - **LoginPage Updated** — password fallback logic, camera verification, photo capture (fixed: use captured photo directly, not stale state), **camera auto-off saat pindah halaman**, useAuth login()
  - **Nav Updated** — menu akun saat authenticated (avatar inisial, username, badge role, dropdown Pengaturan / **Profil** (`/profil`) / Log Keamanan Saya — admin saja / Keluar)
  - **Backend**: `/auth/security-setup`, `/auth/security-status`, `/auth/attempts/log`, `/auth/attempts/reset`, `/auth/attempts/list`, `/auth/attempts/{id}/photo`
  - **Database**: `auth_attempts` table (migration 007 + 009 photo_path)
  - **Camera enforcement**: real-time frame validation via canvas sampling, periodic re-check, Lenovo shutter detection
  - **Password fallback**: hanya muncul setelah 5 gagal (lock 15 menit) atau user belum setup keamanan (onboarding)
  - **Audit logging**: semua attempt di-log ke DB oleh backend secara internal (single source of truth, mencegah duplikasi baris); frontend simpan counter lokal untuk UI lockout/password fallback + photo capture
- **Menu akun di navbar ✅** (issue #24) — `Nav.jsx` mengambil `user` dari `useAuth()` (prop `user` tetap didukung sebagai fallback) lalu merender `AccountMenu`: avatar inisial (lingkaran hitam) + username (ellipsis 140px) + badge role (`admin`→Admin, `dev`→Dev, `voter`→Pemilih) dalam chip putih berborder, dan dropdown berisi email (non-interaktif), **Pengaturan**, pemisah, **Keluar** (logout lama dipakai ulang — konfirmasi tidak ditambah), plus **Log Keamanan Saya** (`/log-keamanan/{user.id}`) yang **hanya dirender untuk role `admin`** karena `GET /auth/attempts/list` & `GET /users/search` dibungkus `requireAdmin()` — tanpa itu akun voter/dev mendapat 403. **Link `Pengaturan` dihapus dari `PROTECTED_LINKS` di `App.jsx`** (ikon `Settings` ikut dihapus dari import) — pengaturan profil khusus diakses lewat menu akun. Menu tertutup saat klik di luar / Esc / navigasi route (komponen di-`key` per `location.pathname`) / Tab keluar dari blok; memakai `aria-haspopup="menu"`, `aria-expanded`, `role="menu"` + `role="menuitem"`, navigasi panah Home/End, dan focus ring merah. Layout: blok `.nav-menu` (`display: contents` di desktop, jadi drawer `fixed` di ≤767px) memuat `.nav-links` + `.nav-actions` — ini sekaligus memperbaiki overflow horizontal navbar mobile. Dropdown animasi fade/scale dan dinonaktifkan pada `prefers-reduced-motion`. Tidak ada perubahan backend maupun kontrak API.
- Flow register token memakai ECDSA P-256 signature (raw r||s 64 bytes → backend convert ke DER untuk openssl_verify)
- PHP 8.4: `openssl_pkey_get_public/private` TIDAK menerima DER binary langsung, harus wrap PEM
- Challenge disimpan di tabel `usb_challenges` (TTL 5 menit, single-use)
- Browser mode (non-Tauri): decrypt fallback pakai Web Crypto langsung (untuk dev tanpa Tauri)
- **Pembuatan token & pendaftaran terpisah** — `create_usb_token_file` (Rust) hanya tulis file, registrasi via `/mfa/usb/register/*` (backend). User bikin token sendiri dari UI panel, tidak perlu CLI admin
- **Validasi format token** — `scan_usb_tokens` return `is_valid` flag; frontend tampilkan status **kuning (warning)** kalau file corrupt/format invalid
- **Overwrite protection** — UI wajib centang konfirmasi sebelum menimpa token lama di flashdisk yang sudah berisi token
- Generator CLI `database/generate_test_token.php` tetap ada sebagai alternatif dev

---

## 11.6. Auth Security Layer (Sprint 4b)

> **Tujuan:** Memastikan user memiliki keamanan berlapis (Windows Hello ATAU Dongle) sebelum akses dashboard, dengan fallback password yang terkendali dan logging audit trail lengkap.

### Fitur Utama

| Fitur | Deskripsi |
|-------|-----------|
| **Mandatory Security Setup** | User WAJIB setup Windows Hello atau Dongle di `/atur-keamanan` sebelum akses dashboard |
| **Camera Enforcement** | **SEMUA metode masuk** (Windows Hello, Dongle, Kata Sandi) butuh kamera aktif — frame wajib valid (bukan gelap/shutter tertutup); login diblokir + tercatat sebagai percobaan gagal bila kamera offline. Verifikasi real-time via canvas sampling |
| **Password Fallback Controlled** | Kata Sandi hanya muncul setelah: 5+ percobaan gagal (lock 15 menit) ATAU user belum setup keamanan (onboarding) |
| **Failed Attempts Tracking** | Semua attempt (success/gagal) di-log ke DB oleh backend secara internal; frontend hanya menyimpan counter lokal untuk UI lockout & password fallback, mencegah duplikasi baris log |
| **Auto Session Management** | Cek JWT expiry tiap 30 detik → auto-logout; intercept fetch 401 → auto-logout + redirect |
| **Audit Photo Capture** | Ambil foto webcam sebelum auth attempt (simpan ke `auth_attempts.photo_path`) |

### Arsitektur

| Komponen | File | Fungsi |
|----------|------|--------|
| **AuthProvider** | `hooks/useAuthSession.tsx` | Global auth state via Context: login/logout/refreshUser, auto-expiry check, fetch interceptor 401 |
| **useAuth** | `hooks/useAuthSession.tsx` | Hook akses auth state: user, token, isAuthenticated, login(), logout() |
| **useApi** | `hooks/useAuthSession.tsx` | Wrapper fetch dengan auto auth header + 401 handling |
| **useAuthSecurity** | `hooks/useAuthSecurity.tsx` | Failed attempts tracking (localStorage + server), camera permission + frame validation, security setup check |
| **AuthGuard** | `components/AuthGuard.jsx` | Route guard: cek `/auth/security-setup`, redirect ke `/atur-keamanan` jika requires_setup |
| **SecuritySetupPage** | `pages/SecuritySetupPage.tsx` | UI setup keamanan wajib: pilih Windows Hello (butuh kamera) atau Dongle (butuh Tauri) |
| **LoginPage** | `pages/LoginPage.jsx` | Updated: password fallback logic, camera verification, photo capture, useAuth login() |

### Database Migration Baru

```sql
-- database/migrations/007_auth_attempts.sql
CREATE TABLE `auth_attempts` (
    `id` INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    `user_id` INT UNSIGNED NULL,
    `identifier` VARCHAR(255) NOT NULL,
    `method` ENUM('webauthn', 'dongle', 'password') NOT NULL,
    `success` TINYINT(1) NOT NULL DEFAULT 0,
    `error` TEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` TEXT NULL,
    `photo_path` VARCHAR(500) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_identifier` (`identifier`),
    INDEX `idx_created_at` (`created_at`),
    
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Backend Endpoints Baru

| Method | Path | Auth | Deskripsi |
|--------|------|------|-----------|
| GET | `/auth/security-setup` | Bearer JWT | Cek status keamanan user (has_webauthn, has_dongle, requires_setup) |
| POST | `/auth/attempts/log` | - | Log attempt login (identifier, method, success, error, user_agent, photo) |
| POST | `/auth/attempts/reset` | - | Reset failed attempts untuk identifier |
| POST | `/auth/security-status` | - | Cek status keamanan by identifier (publik, untuk login page) |

### Flow Login dengan Security Layer

```mermaid
flowchart TD
    A["User buka /masuk"] --> B["Default method<br/>Windows Hello (supported + kamera aktif)<br/>Dongle (Tauri desktop)<br/>Kata Sandi: HIDDEN"]
    B --> C["Input identifier (username/email)"]
    C --> D["POST /auth/security-status"]
    D --> E{"Punya Windows Hello / Dongle?"}
    E -->|"belum"| F["identifierNeedsSetup = true<br/>Kata Sandi TAMPIL (onboarding)"]
    E -->|"sudah"| G["Pilih method"]
    F --> G
    G --> H["Windows Hello<br/>verifyCameraActive (canvas sampling)<br/>captureAuthPhoto → loginWithWindowsHello"]
    G --> I["Dongle<br/>start USB auth → wait USB → input PIN<br/>sign challenge → verify"]
    G --> J["Kata Sandi<br/>kamera tetap diverifikasi<br/>POST /auth/login + photo"]
    H --> K{"Berhasil?"}
    I --> K
    J --> K
    K -->|"ya"| L["login(token, user) via useAuth<br/>navigate /dasbor"]
    K -->|"tidak"| M["increment() counter lokal<br/>+ backend log ke auth_attempts"]
    M --> N{"Sudah 5x gagal?"}
    N -->|"belum"| G
    N -->|"ya"| O["Lock 15 menit<br/>showPasswordFallback = true<br/>Kata Sandi TAMPIL"]
    O -.-> J
    L --> P["reset() counter lokal<br/>+ POST /auth/attempts/reset"]
```

**Protected Routes** (`/dasbor`, `/pilih`, `/pengaturan`, `/profil`, dll.):

- `AuthGuard` → `GET /auth/security-setup` (pakai JWT).
- `requires_setup=true` → redirect `/atur-keamanan` (state `returnTo`).
- Di `/atur-keamanan`: user setup Windows Hello/Dongle → complete → navigate `returnTo`.

### Camera Verification Logic

```typescript
// Frame sampling via canvas (analyzeFrame di useAuthSecurity.tsx)
- Sample ~1000 pixels per frame
- Deteksi UTAMA berdasarkan kerataan frame (flatPercent):
  flatPercent ≥ 85% (piksel nyaris seragam) = FAIL "flat"  → shutter Lenovo tertutup
    (shutter Lenovo menghasilkan frame abu-abu RATA + ikon lock, BUKAN hitam)
  nonBlackPercent < 5%   = FAIL "black" → tidak ada gambar
  avgBrightness < 10     = FAIL "dark"  → gelap sekali
- Need ≥ 1 valid frame out of 2 quick checks (warmup 250ms, lolos pertama langsung berhenti — deteksi awal ±0.25 dtk)
- Jika frame tertutup/gelap: stream TETAP dipertahankan → "watch mode" polling 500ms:
  alert tertutup/gelap dalam ±1 detik, dan saat shutter dibuka kembali PULIH instan
  (tanpa buka ulang kamera / tanpa nunggu interval)
- Re-check level perangkat (getUserMedia gagal): interval cepat 750ms
- Alert ke user spesifik per penyebab (buka shutter / nyalakan lampu / ubah posisi / ganti kamera)
- Tombol "Ganti Kamera" (switchCamera) untuk berpindah antar perangkat video input
  (laptop Lenovo sering punya 2 kamera: IR + RGB) — deviceId dilacak di deviceIdRef
```

### Password Fallback Rules

| Kondisi | Kata Sandi Tampil? |
|---------|-------------------|
| User belum setup Windows Hello/Dongle | ✅ Ya (onboarding) |
| 5+ percobaan gagal (lock aktif) | ✅ Ya (emergency fallback) |
| Lock expired tapi count ≥ 5 | ✅ Ya |
| Normal (punya keamanan, <5 gagal) | ❌ Tidak |

---

## 12. Dev Page (Sprint 5) — Halaman Eksklusif Admin + Dev

### Tujuan

Halaman eksklusif untuk role `admin` dan `dev` di URL `/dev`. Berisi diagram alur interaktif bergaya isometrik yang menjelaskan cara kerja aplikasi TrueCount dari awal hingga akhir, serta grid algoritma kriptografi yang diterapkan. Cocok digunakan sebagai dokumentasi teknis untuk tim dan materi presentasi (pitch deck) untuk evaluator.

### Akses & Middleware

- Role `dev` ditambahkan ke migration `012_add_dev_role.sql` (`ALTER TABLE users MODIFY role ENUM('admin','voter','dev')` + index `idx_users_role`) dan seed `003_dev_user.sql` (user `dev` / `Dev@1234` / role `dev`).
- Backend middleware `requireDevOrAdmin()` di `backend/middleware/auth.php` — paksa autentikasi + role admin atau dev, jika bukan → 403 Forbidden.
- Frontend `RoleGuard` (`components/RoleGuard.jsx`) — cek `user.role` dari JWT, jika bukan `admin`/`dev` redirect ke `/masuk` atau tampilkan 403.
- Route di `frontend/src/App.jsx` — `RoleGuard allowedRoles={['admin','dev']}` di dalam `AuthGuard`.

### Endpoint Data

| Method | Path | Auth | Keterangan |
|--------|------|------|------------|
| GET | `/dev/flow` | Bearer JWT (admin/dev) | Data alur aplikasi (nodes & edges) — dari `backend/api/dev/flow.php` |
| GET | `/dev/crypto` | Bearer JWT (admin/dev) | Data algoritma kriptografi — dari `backend/api/dev/crypto.php` |

### Komponen Frontend Baru

| File | Fungsi |
|------|--------|
| `frontend/src/pages/DevPage.jsx` | Halaman utama dev — 2 tab: Flow Aplikasi + Algoritma Kriptografi |
| `frontend/src/pages/DevPage.css` | Styling diagram + tab (posisi node lewat CSS variable, SVG edge, layout stack vertikal di mobile) |
| `frontend/src/components/RoleGuard.jsx` | Route guard untuk role admin/dev |
| `frontend/src/components/IsometricFlow.tsx` | Diagram alur 2D: Flow Aplikasi (6 node: Pengguna → Login → Setup Keamanan → Dasbor → Input Suara → Hasil + Blockchain), kanvas ber-grid + panah SVG |
| `frontend/src/components/IsoNode.tsx` | Kartu satu langkah pada diagram (ikon peran + label), posisi & ukuran via custom property `--left/--top/--w/--h` |
| `frontend/src/components/IsoShared.tsx` | Blok bersama: loading, error + retry, section header, item legenda |
| `frontend/src/components/isoTheme.ts` | Palet peran, `withAlpha()`, dan konstanta layout kanvas (`FLOW_NODE_W/H`, `FLOW_CELL_X/Y`, `FLOW_PAD`) |
| `frontend/src/components/IsometricCrypto.tsx` | Grid 8 algoritma kripto (Argon2id, JWT HS256, AES-256-GCM, ChaCha20-Poly1305, Vigenere, Steganografi LSB, Blockchain, ECDSA P-256) |
| `frontend/src/components/CryptoCard.tsx` | Kartu algoritma kripto yang bisa dibuka (deskripsi + file + key size + mode) |

### Teknologi Diagram

SVG untuk panah antar node + positioning CSS (custom property) untuk kartu node: ringan, tanpa library eksternal, dan bisa jatuh ke stack vertikal pada layar kecil lewat media query.

### Catatan Penting

- Halaman dev bersifat **read-only**, tidak boleh mengubah data produksi.
- Diagram tetap ringan (SVG + CSS, tanpa library 3D) agar tidak mengganggu performa halaman lain.
- Cocok sebagai materi presentasi (pitch deck) saat sidang proyek akhir.

---

## 12.5. Update Pasca-Sprint (22–26 Nov 2026)

Perubahan setelah commit dokumentasi terakhir (`671d4f5`, 22 Nov 2026):

| Fitur/Perbaikan | Detail |
|---|---|
| **Vigenère terintegrasi ke Pesan Terenkripsi** | `EncryptedMessageService` mendukung `aes256gcm`, `chacha20`, dan `vigenere`. Vigenere memakai `crypto_version = 0` (tanpa nonce/tag/AAD), key hanya huruf A-Z. `POST /encrypted-messages` menerima plaintext (`message`) dan server yang mengenkripsi; `GET /encrypted-messages/:id` membaca header `X-Vigenere-Key`. UI `TextMessagesPanel` menampilkan pilihan algoritma + field key Vigenère. |
| **Registrasi 2 langkah + foto ID** | Setelah undangan valid, user wajib mengambil foto KTP/SIM (kamera via `IdPhotoCapture`, bisa ganti kamera/ambil ulang) sebelum mengisi detail akun. Panduan visual webcam/selfie + aturan foto tampil di step ini. Foto dikirim sebagai `id_photo` (data URL) + `id_photo_type`, divalidasi maks 5 MB (JPEG/PNG), dienkripsi AES-256-GCM, disimpan di `storage/id_photos/`, dan dicatat di `users.id_photo_path` / `id_photo_type`. |
| **Validasi inline register** | Field divalidasi saat blur & submit: username 3+ karakter (huruf kecil/angka/underscore) + cek ketersediaan debounce 500 ms, email format valid, password min. 8 karakter + 1 angka + 1 karakter khusus, konfirmasi cocok. Pesan error per field + fokus otomatis ke field invalid pertama. |
| **Halaman Profil Pengguna** | Route `/profil/:userId?`: data profil (email, telepon, alamat, tanggal bergabung), foto KTP/SIM terenkripsi dengan lightbox, dan form pengajuan perubahan data. Endpoint `GET /users/profile`, `GET /users/photo`, `POST /users/request-change` (tabel `change_requests`). Admin bisa membuka profil user lain; user biasa hanya profil sendiri. |
| **Kartu statistik undangan** | 5 kartu (total, menunggu, diterima, kedaluwarsa, dibatalkan) kini punya ikon + warna status: total merah, menunggu kuning, diterima hijau, kedaluwarsa merah gelap, dibatalkan abu-abu. Warna diselaraskan dengan badge tabel undangan. |
| **Fix modal nonaktifkan USB token** | Modal konfirmasi tidak lagi "stuck disabled" setelah token dinonaktifkan; state modal/loading di-reset dengan benar di `UsbTokenPanel.jsx`, `useUsbToken.ts`, dan `ProfileSettingsPage.jsx`. |
| **Auto-provision USB token** | Daftar & buat token kini **satu langkah**: flashdisk kosong yang dicolok langsung diminta PIN baru, file `.truecount_token` ditulis lalu langsung didaftarkan — tanpa lewat modal "Buat Token" terpisah. Logika dikonsolidasi ke hook baru `hooks/useUsbRegisterFlow.ts` (dipakai `ProfileSettingsPage`, `SecuritySetupPage`, `UsbTokenPanel`). Polling deteksi diganti dari `scan_usb_tokens` (hanya drive ber-token) ke `list_usb_drives` (termasuk drive kosong); field baru `is_removable` mencegah auto-provision menulis ke current working directory pada build debug. Kalau terdeteksi >1 flashdisk, user diminta memilih. Perbaikan pendukung: pesan error server (409 "sudah memiliki 1 dongle aktif", 409 "sudah terdaftar pada admin lain") kini diteruskan ke UI, `useUsbToken.errorRef` menyediakan pesan decrypt sinkron, dan guard `runIdRef` mencegah start/submit basi menulis state setelah user keluar. Juga dihapus 190 baris modal USB dobel di `ProfileSettingsPage.jsx` (dua blok dirender bersamaan → ID elemen kembar + modal tumpang tindih). |
| **Landing page** | Animasi hero bertahap + pointer spotlight/rotasi halus dan glow kartu fitur; semua FX menghormati `prefers-reduced-motion` dan tidak aktif di perangkat sentuh. |

---

## 13. File yang Harus Diperbarui saat Sprint 2+

Saat menambahkan endpoint baru, selalu update:

1. `backend/index.php` - tambah route baru ke match()
2. `database/migrations/` - file SQL baru kalau butuh tabel
3. `README.md` - seksi API Endpoints
4. `tests/api_test.php` - tambah test case
5. `docs/dev/knowledge_transfer.md` - update State Sprint
6. `docs/dev/pembagian_jobdesk_secure_e_voting.md` - update pembagian tugas (file ada di `docs/dev/`, BUKAN `docs/project/`)

---

## 14. Hal-hal yang Perlu Diperhatikan

1. **CORS** - origin web dikunci di `.env` key `FRONTEND_ORIGIN`. Kalau port frontend berubah, update ini. Origin Tauri (`http://tauri.localhost`, `tauri://localhost`, `http://localhost`, `http://127.0.0.1`) sudah diizinkan otomatis di `helpers/response.php` untuk desktop app. Sejak 20 Nov 2026, origin dengan host **IP privat** (10.x / 172.16–31.x / 192.168.x, port berapa pun) juga diizinkan otomatis — client demo (HP / laptop peserta) membuka frontend via IP LAN laptop server. Origin publik selain whitelist tetap ditolak.
2. **JWT Secret** - ada di `.env` key `JWT_SECRET`. Nilai default di `.env.example` JANGAN dipakai di production.
3. **Password akun seed (HARDCODED)** - `admin`=`Admin@1234`, `dev`=`Dev@1234`, `pemilih1`/`pemilih2`=`Pemilih@123`. Hash Argon2id-nya **hardcoded** di `database/seeds/*.sql` (bukan di-generate ulang saat `--seed`). Jika ingin mengubah password default, generate hash baru via `password_hash('...', PASSWORD_ARGON2ID, ['memory_cost'=>65536,'time_cost'=>4,'threads'=>2])` lalu update file seed-nya — pastikan hash sesuai password (jangan copy-paste antar seed, karena bisa menyebabkan login gagal seperti kasus user `dev`).
4. **`ballots` tidak punya FK ke users** - ini by design, jangan ditambahkan.
5. **Tauri icons** - sudah di-generate dari `frontend/public/icon/TrueCount_logo_transparent.png`. Kalau ganti desain logo: copy file PNG baru ke `src-tauri/icons/icon.png`, lalu jalankan `npx tauri icon src-tauri/icons/icon.png` untuk generate semua format platform (`.ico` Windows, `.icns` macOS, PNG, dll.).
6. **axios belum dipakai** - diinstall tapi Sprint 1 pakai `fetch` native. Sprint 2 boleh migrasi ke axios atau tetap pakai fetch.
7. **`draft_user` belum ada** - reset password, email verification, dan roles lanjutan belum diimplementasi.
8. **Vite 8 + minifier** - jangan set `minify: 'esbuild'`; pakai `terser`. Target build jangan lebih tinggi dari `es2020`/`chrome90`/`safari13` atau transform destructuring akan gagal.
9. **Tauri `default-features = false`** - jangan enable fitur `dialog` Tauri (butuh `TaskDialogIndirect`, error di Windows lama). Kalau butuh dialog native, pakai plugin terpisah.
10. **Path `\\?\`** - Tauri resource dir mengembalikan Windows extended path; selalu strip prefix `\\?\` sebelum dipakai sebagai argumen proses PHP.
11. **Pendaftaran publik ditutup** - akun baru hanya lewat undangan admin (`POST /invites`). Undangan kedaluwarsa otomatis sesuai `INVITE_EXPIRE_DAYS` (default 7 hari, bisa diatur di `.env`). Jangan buka `POST /auth/register` tanpa validasi `invite_token`.

12. **Auth Security Layer (Sprint 4b)** - User WAJIB setup Windows Hello atau Dongle di `/atur-keamanan` sebelum akses dashboard. Password hanya muncul setelah 5 gagal (lock 15 menit) atau onboarding. Semua attempt di-log ke DB + photo. Kamera wajib aktif untuk Windows Hello (verifikasi frame real-time). Auto-session expiry check tiap 30 detik + fetch interceptor 401.
13. **Log Waktu Lokal (WIB)** - Semua log backend (app.log) menggunakan zona waktu Asia/Jakarta (UTC+7/WIB) via `date_default_timezone_set('Asia/Jakarta')` di `backend/index.php` dan `backend/helpers/logger.php`. Akses log dan error log mencatat semua request termasuk timestamp WIB.
14. **Verifikasi Gambar/Foto** - LoginPage menampilkan pratinjau foto yang ditangkap (`photo-preview` dengan `photo-thumbnail`) sebelum auth dikirimkan, sehingga user dapat memastikan gambar benar-benar tertangkap. Ada tombol "Ulangi" untuk menangkap foto ulang.
15. **Fix: Waktu Log Keamanan (WIB)** - Kolom `auth_attempts.created_at` bertipe `TIMESTAMP` dibaca MySQL dalam zona waktu server (UTC+7), lalu diformat backend sebagai UTC → waktu tampil maju 7 jam di browser. Perbaikan di `backend/api/auth/attempts_list.php`: baca sebagai Unix timestamp (UTC) lalu format `gmdate(DATE_ATOM)`.
16. **Fix: Duplikasi Baris Log Login** - Sebelumnya setiap login membuat 2 baris di `auth_attempts` (frontend POST `/auth/attempts/log` + backend `logAuthAttempt()` internal). Perbaikan di `frontend/src/hooks/useAuthSecurity.tsx`: frontend `increment()` hanya simpan counter lokal (UI lockout/password fallback), DB logging sepenuhnya tanggung backend sebagai single source of truth.

17. **Kamera hanya hidup di halaman Masuk (fix kebocoran stream)** - Aturan: **getUserMedia hanya boleh dipanggil dari `LoginPage` (`/masuk`)**. Dulu LED kamera bisa tetap nyala setelah pindah halaman karena race condition: dua `checkCamera` yang tumpang tindih (StrictMode dev, atau interval recheck 3 detik vs durasi check >3 detik) meninggalkan stream orphan yang tidak pernah di-stop. Perbaikan di `frontend/src/hooks/useAuthSecurity.tsx` + `App.jsx`:
    - Registry global `activeCameraStreams` + `stopAllCameraStreams()` — setiap stream yang dibuat didaftarkan dan bisa dipaksa mati dari mana pun.
    - `checkCamera` concurrency-safe: guard `runId` — stream milik run yang sudah basi langsung dihentikan saat `getUserMedia` resolve (tidak pernah bocor).
    - `CameraRouteGuard` di `App.jsx` — setiap route ≠ `/masuk` memanggil `stopAllCameraStreams()` (jaminan mutlak: landing page & halaman setelah login selalu kamera-off).
    - Cleanup unmount + event `pagehide` juga memanggil `stopAllCameraStreams()`.
    - `SecuritySetupPage` tidak membuka kamera sama sekali (registrasi Windows Hello tidak butuh `getUserMedia` — biometrik ditangani Windows Hello/WebAuthn).

18. **Konsol Bersih + Fix Event USB Tauri + Migrasi Voice Message** (19 Nov 2026):
    - Log kamera `INFO` (verifikasi frame tiap ±500 ms, tunggu video, foto diambil) **tidak lagi dicetak ke konsol**. Semua `INFO` tetap tersimpan di `window.__TC_CAMERA_LOGS__`, `localStorage` (`tc_camera_debug_logs`), dan file log Tauri via `log_from_frontend`; hanya `WARN`/`ERROR` yang tampil di konsol (`frontend/src/utils/cameraLogger.ts`).
    - Pemanggilan `console.log` langsung di `useAuthSecurity.tsx` diganti `logCamera('INFO', ...)` agar konsol tidak banjir.
    - Petunjuk halaman server (`Ctrl+Shift+Alt+S` / `__tcServerConfig()`) hanya dicetak **sekali** dan hanya saat `import.meta.env.DEV` (`App.jsx`).
    - Warning `event.listen not allowed. Plugin not found` berasal dari permission `event:default` yang bukan plugin Tauri v2. Permission itu dihapus dari `frontend/src-tauri/capabilities/default.json`; `core:default` sudah mencakup `core:event:default`. Hook `useUsbToken` juga tidak lagi menampilkan warning untuk kegagalan capability yang memang diperkirakan.
    - Error 500 `GET /voice-messages/inbox` disebabkan tabel `voice_messages` belum ada. Jalankan `php database/migrate.php` (menerapkan `013_create_voice_messages.sql`). Sudah diverifikasi query inbox berjalan normal setelah migrasi.

19. **Fix: Mode Server/Standalone di aplikasi terinstal** (19 Nov 2026) - Error `PHP Fatal error: .env file tidak ditemukan` terjadi karena installer membawa `backend/` (read-only di Program Files) tanpa `.env`, dan `storage/logs` juga tidak bisa ditulis.
    - Rust sekarang menyalin backend ke `%APPDATA%\com.truecount.app\backend` (writable) dan menjalankan PHP dari sana.
    - `.env` server dibaca dari `%APPDATA%\com.truecount.app\.env` lewat env `TC_ENV_PATH` (didukung `backend/config/env.php`). Kalau belum ada, Rust mencoba menyalin dari repo/installer; kalau tetap tidak ada, proses simpan mode dibatalkan dengan pesan jelas.
    - Data `storage/` dan `uploads/` tidak ditimpa saat backend di-update (penanda versi di `backend.version`).
    - `.env` **tetap tidak boleh** di-bundle ke installer karena berisi kredensial DB dan akan ikut ke semua laptop peserta.
    - Untuk laptop server yang memakai installer: salin sekali `Copy-Item .env "$env:APPDATA\com.truecount.app\.env"`, lalu pilih mode Server → Simpan.
    - Halaman `/__server` sekarang mendeteksi IP LAN laptop lewat command Rust `get_lan_ip` dan otomatis mengisi alamat `http://<ip-lan>:8000` saat mode Server dipilih (tidak lagi hanya `localhost`).

20. **Fix: Storage root seragam + foto auth tidak tampil** (19 Nov 2026) - Foto login/auth lama tidak tampil di aplikasi terinstal walaupun masih ada di database (`auth_attempts.photo_path`).
    - **Akar masalah:** dua root storage berbeda. Foto auth pakai `<project-root>/storage/auth_photos` (3x `..` dari `backend/api/auth`), sedangkan file terenkripsi pakai `<backend>/storage/private/`. Saat backend pindah ke `%APPDATA%\com.truecount.app\backend`, `<project-root>` ikut berubah jadi `%APPDATA%\com.truecount.app` sehingga foto lama (di repo) tidak ditemukan.
    - **Fix:** helper baru `backend/helpers/storage.php` dengan fungsi `storageRoot()` dan `storagePath()`. Semua kode (login, webauthn, usb, attempts_log, attempts_photo, FileEncryptionService, voice create) sekarang pakai `storagePath()` yang resolve ke `<backend>/storage/` (default) atau `TC_STORAGE_ROOT` (override).
    - **Migrasi data:** 55 file `storage/auth_photos/*.jpg` disalin dari `<repo>/storage/auth_photos/` ke `<repo>/backend/storage/auth_photos/` dan ke `%APPDATA%\com.truecount.app\backend\storage/auth_photos/`.
    - **Installer:** `tauri.conf.json` resources diubah dari `"../../backend": "backend"` menjadi daftar eksplisit folder kode saja (`index.php`, `api`, `config`, `helpers`, `middleware`, `services`). Folder `storage/` dan `uploads/` tidak lagi di-bundle — mencegah data user bocor ke PC peserta.
    - **Foto kandidat:** `candidates.photo_path` memang selalu NULL (upload baru pakai `photo_file_id` → `encrypted_files`). Kandidat id 5 punya foto terenkripsi yang tersimpan di `backend/storage/private/encrypted-files/`. Kandidat id 3 dan 4 tidak pernah punya foto. 8 file `c_*.jpg` di `backend/uploads/candidates` adalah file yatim dari record lama.
    - **Fix tambahan — kode selalu di-copy:** `prepare_runtime_backend` di Rust sekarang **selalu** memanggil `copy_backend_dir` setiap app start (tidak hanya saat versi berubah). Sebelumnya, kode hanya di-copy saat `first_install || version_changed` — akibatnya perubahan kode dalam versi yang sama (0.2.0 → 0.2.0) tidak pernah ter-copy ke `%APPDATA%`, sehingga foto tetap 404 karena kode lama masih dipakai. Data `storage/` & `uploads/` tetap tidak ditimpa (`preserve_data=true`).

21. **Fix: Upload voice message gagal 500 karena merge conflict** (19 Nov 2026) - `backend/api/voice-messages/create.php` masih menyimpan marker konflik Git (`<<<<<<<`, `=======`, `>>>>>>>`), sehingga PHP mengalami parse error dan `POST /voice-messages` membalas halaman error (bukan JSON) saat tombol **Kirim Audio** ditekan.

22. **`TC_STORAGE_ROOT` ditambahkan ke `.env` / `.env.example` + `deploy-server.ps1`** (21 Nov 2026) - Sebelumnya storage foto/auth terpecah jadi dua lokasi tergantung server mana yang jalan: app desktop Tauri pakai `%APPDATA%\com.truecount.app\backend\storage\`, sedangkan `deploy-server.ps1` pakai `backend/storage` di repo. Akibatnya ada foto yang tersimpan di satu lokasi tapi dicari di lokasi lain → 404 di halaman Log Keamanan / foto paslon.
    - `storage.php` sudah support `getenv('TC_STORAGE_ROOT')` sejak awal, tapi variabel belum di-set di `.env`.
    - `.env` (laptop dev): `TC_STORAGE_ROOT=D:/3_Coding/3_Project/trueCount/Truecount/backend/storage` (path absolut agar bekerja dari CWD apapun).
    - `.env.example`: `TC_STORAGE_ROOT=backend/storage` sebagai contoh (harus disesuaikan path absolut di setiap mesin).
    - `deploy-server.ps1`: `New-EnvFile` sekarang menyertakan `TC_STORAGE_ROOT=backend/storage`; `Initialize-Env` auto-heal `.env` lama yang belum punya nilai ini.
    - Saat PHP di-spawn, semua variabel `.env` (termasuk `TC_STORAGE_ROOT`) dilewatkan lewat `TC_ENV_PATH` → `putenv()` di `config/env.php`, sehingga `storagePath()` selalu mengembalikan lokasi yang sama baik di Tauri maupun `deploy-server.ps1`.
    - **Fix:** konflik diselesaikan memakai `storagePath('private', 'encrypted-files')` (bukan path `dirname(__DIR__, 2)` lama), dan `backend/helpers/storage.php` di-require eksplisit di `create.php`.
    - **Frontend (`VoiceMessagesPanel.jsx`, dulu `AdminVoiceMessagesPage.jsx`):** object URL pratinjau sekarang dikelola lewat ref + state (tidak lagi `URL.createObjectURL()` di dalam render yang bocor setiap re-render); ada handler `recorder.onerror`, `recorder.start(250)` agar chunk periodik masuk, dan blob kosong ditolak dengan pesan jelas. Object URL pratinjau dicabut saat rekam ulang, hapus, kirim, dan unmount.
    - **Verifikasi:** `php -l backend/api/voice-messages/create.php` bersih dan `npm run build` sukses.
    - **Catatan operasional:** perekaman butuh secure context (`https://` atau `localhost`) dan izin mikrofon. Batas durasi 300 detik, ukuran file 20 MB.

22. **Issue #36: Enkripsi foto log keamanan** (20 Nov 2026) - Semua foto percobaan login (`auth_attempts.photo_path`) dienkripsi sebelum disimpan agar tidak bisa dibaca langsung dari storage.
    - **Algoritma:** AES-256-GCM via `backend/helpers/auth_photo.php` (pakai `AESGCMService`, kunci `ENCRYPTION_KEY_B64`) — sama dengan implementasi Erlan.
    - **Path tetap:** file disimpan di lokasi yang sama (`storage/auth_photos/<file>.jpg`), kolom `photo_path` di database **TIDAK berubah** agar referensi data tidak ancur. Nonce (12B) + auth tag (16B) disisipkan di **awal file yang sama** (`[nonce][tag][ciphertext]`), **tanpa file sampingan (.json)**.
    - **Simpan:** 4 endpoint (`login`, `attempts/log`, `webauthn/login/verify`, `mfa/usb/authenticate/verify`) sekarang memanggil `encryptAuthPhoto()` sebelum menyisipkan `photo_path`. Kalau enkripsi gagal, percobaan tetap dicatat tanpa foto (autentikasi tidak terhalang).
    - **Tampilkan:** `GET /auth/attempts/{id}/photo` (`attempts_photo.php`) mendekripsi terlebih dahulu via `decryptAuthPhoto()` sebelum mengirim gambar. Foto lama (legacy, awalan JPEG `FF D8 FF`) tetap disajikan utuh untuk backward compatibility.
    - **Migrasi:** 56 foto lama di `backend/storage/auth_photos/` dienkripsi in-place via `scripts/reencrypt_auth_photos.php` (nama file tidak berubah; sidecar `.json` dari format awal dihapus setelah konversi ke single-file).
    - **Frontend:** `UserSecurityLogPage` menampilkan pesan error Bahasa Indonesia dengan `role="alert"` saat foto gagal dimuat/didekripsi.
    - **Verifikasi:** `php -l` semua file bersih, `npm run build` sukses, uji round-trip enkripsi/dekripsi pada file asli berhasil.

23. **Perbaikan foto log keamanan yang hilang** (20 Nov 2026) - 16 baris di `auth_attempts` memiliki `photo_path` yang merujuk ke file gambar yang tidak ada di storage (hilang sejak migrasi storage root sebelumnya). Akibatnya halaman Log Keamanan menampilkan error "Foto tidak ditemukan di penyimpanan."
    - **Script baru:** `scripts/cleanup_missing_auth_photos.php` — mendeteksi `photo_path` yang file-nya tidak ada dan mengosongkannya (NULL) di database sehingga frontend menampilkan placeholder kamera kosong alih-ang error alert.
    - **Jalankan:** `php scripts/cleanup_missing_auth_photos.php --apply`. Tanpa `--apply` berjalan sebagai dry-run.
    - **Hasil:** 16 referensi foto hilang dikosongkan, 38 foto tersisa tetap valid dan bisa didekripsi.

24. **Log percobaan gagal Windows Hello di sisi perangkat (cancel / PIN salah)** (20 Nov 2026) - Saat user menekan Batal atau salah PIN Windows Hello sampai ditolak OS, `navigator.credentials.get()` reject **di perangkat** sehingga `/auth/webauthn/login/verify` tidak pernah terpanggil — backend tidak mencatat baris log & **foto kamera tidak tersimpan** padahal sudah di-capture sebelum prompt.
    - **Fix:** `LoginPage.jsx` menambah helper `logDeviceSideFailure()` yang memanggil `POST /auth/attempts/log` (dengan `auth_photo` + `user_agent`) **hanya** dari path `catch` alur WebAuthn (kegagalan tahap perangkat).
    - **Anti-duplikasi:** kegagalan tahap **verify** (signature salah dsb.) tetap dicatat oleh backend internal `webauthn_login_verify.php` beserta foto — frontend TIDAK mengirim ulang untuk path `result === null`, sehingga tidak ada duplikasi baris (lihat catatan poin 319). Endpoint `webauthn_login_start.php` memang tidak pernah mencatat attempt (sama seperti sebelumnya).
    - **Counter lockout:** `increment()` lokal sudah berjalan untuk semua path kegagalan (cancel/PIN termasuk) → setelah 5 gagal opsi Kata Sandi muncul (`showPasswordFallback`), jadi user tidak perlu terjebak menunggu Windows Hello ter-lock OS.
    - **Batasan OS:** percobaan PIN berulang di dialog Windows dikelola OS (biasanya 3x lalu minta password akun) — aplikasi web **tidak bisa melihat** penolakan PIN per-sesi; hitungan gagal aplikasi terjadi saat dialog Windows menolak/menutup (reject → NotAllowedError).
    - **Verifikasi:** `npm run build` sukses.

25. **Fix: `DB_HOST=localhost` menyebabkan delay ±2 detik per koneksi MySQL** (20 Nov 2026) - Gejala: aplikasi terus-menerus menampilkan "menghubungkan ke server" / terlempar ke halaman *Server Tidak Respons*, padahal status server **nyala** dan `/health` bisa dibuka di browser. Akar masalah: di Windows, `localhost` di-resolve mysqlnd ke **IPv6 (`::1`) lebih dulu**; MySQL tidak listen di IPv6 → menunggu timeout ±2 detik baru fallback ke IPv4. Semua request yang kena DB (termasuk `/health`) jadi ~2,06 detik. Karena tombol **Masuk** mengecek `/health` dengan timeout **2.000 ms**, check-nya **selalu** kedaluwarsa → selalu ke `/server-error`, sementara Tes Koneksi di halaman config (timeout 3.500 ms) lolos → status terlihat "nyala". Terukur: `localhost` = 2046 ms, `127.0.0.1` = **2 ms**.
    - **Fix:** `DB_HOST` → `127.0.0.1` di `.env` (dev) **dan** `%APPDATA%\com.truecount.app\.env` (runtime aplikasi). `deploy-server.ps1` kini memaksa `DB_HOST=127.0.0.1` saat membuat `.env` baru dan **auto-heal** `.env` lama yang masih `localhost` (dengan backup) — plus timeout health check `Start-DemoServer` dinaikkan 2 → 5 detik.
    - **Verifikasi:** `/health` turun dari ~2.060 ms ke 9–25 ms.

26. **Fix: CORS menolak origin IP LAN (browser/HP tidak bisa connect, padahal request sampai)** (20 Nov 2026) - `backend/helpers/response.php` hanya meng-echo `FRONTEND_ORIGIN` atau origin lokal (localhost/127.0.0.1). Browser yang membuka frontend via `http://<ip-lan>:5173` (HP, laptop peserta) diblokir CORS-nya: request **sampai** di log server, tapi browser menolak menyerahkan respons → fetch melempar TypeError "Tidak bisa menghubungi server". (Buka `/health` langsung di browser tetap jalan karena navigasi biasa tidak kena CORS — inilah yang membuat gejalanya membingungkan.)
    - **Fix:** `response.php` kini juga mengizinkan origin dengan host **IP privat** (10.x, 172.16–31.x, 192.168.x) dengan port berapa pun, selain whitelist lama (`FRONTEND_ORIGIN`, `http://tauri.localhost`, `tauri://localhost`) dan origin lokal.

27. **Update: Halaman Koneksi Server — "Simpan & sambungkan" tanpa dilempar ke landing page** (20 Nov 2026) - Sebelumnya `handleSave` melakukan `window.location.assign('/')` setelah simpan, sehingga user terlempar ke landing page walau koneksi belum teruji. Kini: setelah simpan, halaman **tetap di tempat** dan langsung mencoba koneksi **3× otomatis** (jeda 1,5 detik — menampung backend yang baru dinyalakan), dengan progres "Menyambungkan ke server (percobaan X dari 3)…" di panel status. Berhasil → catatan hijau + tombol manual **Buka beranda**; gagal → pesan "Konfigurasi tersimpan, tetapi server belum terhubung" + saran Tes Koneksi. Chip **Alamat aktif** ikut ter-update setelah simpan; retry lama otomatis dibatalkan saat user mengedit input/pindah halaman.

28. **Fix: Pesan error kamera untuk non-secure context** (20 Nov 2026) - Browser hanya mengekspos `navigator.mediaDevices` di **secure context** (HTTPS / localhost). Halaman yang dibuka via `http://<ip-lan>` tidak mendapat API kamera sama sekali — dulu ditampilkan sebagai "Kamera tidak didukung pada perangkat ini" (menyesatkan). Kini `useAuthSecurity.tsx` mendeteksi `window.isSecureContext === false` dan menampilkan: *"Kamera hanya tersedia di HTTPS atau aplikasi desktop TrueCount…"*. **Catatan penting:** aplikasi desktop Tauri tetap bisa kamera walau `http://` (webview = secure context, terlihat di log: `{"isTauri":true,"isSecureContext":true,"protocol":"http:"}`) — jadi untuk demo pakai aplikasi desktop, HTTPS tidak diperlukan sama sekali.

29. **Fitur: Mode demo browser dengan HTTPS self-signed (`npm run dev:https`)** (20 Nov 2026) - Untuk akses via **browser** yang butuh kamera (mis. HP), halaman harus HTTPS. `frontend/vite.config.js` kini mendukung mode `TC_HTTPS=1` (script `npm run dev:https`): Vite melayani **HTTPS self-signed** (`@vitejs/plugin-basic-ssl`), membuka bind ke LAN, dan **mem-proxy route API** (`/health`, `/auth`, `/elections`, `/uploads`, `/users`, `/mfa`, `/invites`, `/voice-messages`, `/encrypted-messages`, `/dev`, `/__tc-setup`) ke PHP `127.0.0.1:8000` — sehingga halaman & API berada di **origin yang sama** (tanpa CORS, tanpa mixed content). Alamat server di aplikasi cukup diisi sama dengan URL halaman (`https://<ip-lan>:5173`).
    - **Aturan emas skema:** `npm run dev -- --host` ↔ URL `http://…`; `npm run dev:https` ↔ URL `https://…`. Salah pasangan → error browser **"not send any data" / "tidak dapat menerima apa-apa"** (server menutup koneksi tanpa data saat menerima salaman TLS yang tidak dimengerti).
    - **Gejala terkait:** membuka `/health` yang tidak kena proxy akan "ketendang ke landing page" (Vite melayani `index.html`, router SPA tidak mengenali path). Sertifikat self-signed → peringatan merah sekali per perangkat (Advanced → Proceed) — itu normal.
    - **Untuk demo dengan aplikasi desktop, mode ini TIDAK diperlukan** — lihat poin 28.

30. **Fix: warning `identifier ... ends with .app` + noise `PLUGIN_TIMINGS` di `tauri build`** (21 Nov 2026) - `npm run desktop:build` selalu menampilkan `Warn The bundle identifier "com.truecount.app" ... ends with ".app"` (berpotensi konflik dengan ekstensi bundle macOS) dan laporan `PLUGIN_TIMINGS` dari rolldown (callback terser lambat). Kini output build bersih.
    - **Identifier** di `tauri.conf.json` diganti `com.truecount.desktop` (aturan Tauri: jangan berakhiran `.app`).
    - **Folder data TETAP `com.truecount.app`** — `pin_data_dir()` di `lib.rs` mengganti segmen identifier pada path turunan Tauri (`app_config_dir`, `app_log_dir`) dengan `DATA_DIR_NAME = "com.truecount.app"`, sehingga `%APPDATA%\com.truecount.app` (config, `.env`, backend) dan `%LOCALAPPDATA%\com.truecount.app\logs` **tidak berpindah** dan semua prosedur manual (copy `.env`, cek log) tetap berlaku. Kalau suatu saat folder data ingin ikut diganti, hapus pin ini **dengan migrasi** (rename folder lama) — jangan dilepas begitu saja.
    - **Efek samping uninstaller NSIS:** skrip uninstall Tauri menjalankan `RmDir /r "$APPDATA\${BUNDLEID}"` — dengan identifier baru, data `com.truecount.app` **tidak lagi ikut terhapus** saat uninstall (sebelumnya data ikut terhapus). Uninstall jadi tidak "bersih" dari sisa data, tapi data pemilu/log tidak hilang tanpa sengaja.
    - **`PLUGIN_TIMINGS`** dimatikan via `build.rollupOptions.checks.bundlerTimings: false` di `vite.config.js` (terser memang berat tapi disengaja — lihat poin 8).
    - **Verifikasi:** `npm run desktop:build` sukses tanpa warning; UpgradeCode MSI tetap `925055e1-…` (upgrade dari instalasi lama tetap jalan, registry uninstall memakai product name `TrueCount`, bukan identifier).

31. **Vigenère masuk ke modul Pesan Terenkripsi** (22 Nov 2026) - Sebelumnya `EncryptedMessageService` hanya AES/ChaCha; sekarang `vigenere` didukung penuh. Penting:
    - `POST /encrypted-messages` menerima **plaintext** (`message`), bukan ciphertext. Server memilih algoritma (`aes256gcm` default / `chacha20` / `vigenere`) dan mengenkripsi sendiri.
    - Vigenere memakai `crypto_version = 0` dan **tidak** memakai nonce/tag/AAD. Key wajib huruf A-Z (divalidasi di `VigenereCipherService::normalizeKey`). Spasi, angka, dan tanda baca tidak diubah.
    - Dekripsi Vigenere membaca key dari header `X-Vigenere-Key`; AES/ChaCha tetap memakai AAD user-specific (`crypto_version = 1`).
    - Jangan mencampur key Vigenere dengan AES/ChaCha — pesan Vigenere tanpa key yang benar akan menghasilkan plaintext salah (bukan error auth seperti AEAD).

32. **Foto ID saat registrasi + halaman profil** (22–24 Nov 2026) - Registrasi kini 2 langkah: foto KTP/SIM → detail akun.
    - UI mewajibkan foto untuk undangan role `voter` maupun `admin`; backend memvalidasi `id_photo_type` (`ktp`/`sim`), format data URL JPEG/PNG, dan ukuran maks 5 MB.
    - Foto dienkripsi AES-256-GCM (`encryptAuthPhoto`) sebelum ditulis ke `storage/id_photos/`; `users.id_photo_path` menyimpan path relatif dan `id_photo_type` menyimpan jenisnya.
    - `GET /users/photo?id=<path>` mendekripsi saat disajikan. Hanya user sendiri atau admin yang boleh melihat profil/foto.
    - Migrasi baru: `014_add_id_photo_to_users.sql` dan `015_add_profile_fields_to_users.sql` (phone, address). Jalankan `php database/migrate.php` setelah pull.
    - Permintaan perubahan data disimpan di tabel `change_requests` (dibuat otomatis oleh endpoint). Belum ada UI persetujuan admin — peninjauan masih manual di database.

33. **Perbaikan UI pasca-sprint** (25–26 Nov 2026) - Beberapa perbaikan yang perlu diketahui saat mengubah UI:
    - Kartu statistik undangan memakai class `stat-card--<key>` + ikon dari `Icon.jsx`; warna status didefinisikan di `DashboardPage.css` dan harus konsisten dengan badge tabel undangan.
    - Modal nonaktifkan USB token di `UsbTokenPanel.jsx` sekarang menutup & mereset state setelah revoke sukses; jangan mengembalikan `disabled` statis pada tombol konfirmasi.
    - Landing page memakai pointer FX (`--mx`/`--my`/`--rx`/`--ry`) yang di-throttle `requestAnimationFrame`; pastikan guard `prefers-reduced-motion` dan `pointerType === 'touch'` tetap ada saat menambah animasi.
<<
34. **Fix: `GET /elections` 500 untuk pemilih (`only_full_group_by`)** (26 Nov 2026) - Jalur voter di `backend/api/elections/list.php` memilih `v.id`/`v.has_voted` tanpa agregat padahal query-nya `GROUP BY e.id`. MySQL 8 (baik Docker maupun `sql_mode` default lain) menolaknya dengan error 1055 → exception handler balikin "Terjadi kesalahan pada server". Jalur admin tidak terpengaruh (query beda), sehingga gejalanya khas: **admin lihat paslon, pemilih dapat error**.
    - **Fix:** bungkus jadi `MAX(v.id) AS voter_record_id`, `MAX(v.has_voted) AS has_voted`.
    - **Bonus:** 7 file PHP punya baris kosong sebelum `<?php` → warning `headers already sent` sehingga `http_response_code()` gagal dan **status 4xx/5xx tidak pernah terkirim** (error balik jadi 200). Baris awal dipotong: `candidates/create.php`, `vote.php`, `results.php`, `blockchain-verify.php`, `encrypted-messages/create.php`, `encrypted-messages/get.php`, `EncryptedMessageService.php`.
    - **Catatan Docker:** kode backend di-COPY ke image (bukan volume) → ubahan PHP wajib `docker compose --env-file .env.docker up -d --build backend`, kalau tidak tetap jalan kode lama.

35. **Foto paslon dipisah ke folder sendiri** (26 Nov 2026) - Sebelumnya semua file terenkripsi (foto paslon + voice message) campur di `storage/private/encrypted-files/`. Sekarang foto paslon disimpan di `storage/private/candidate-photos/`.
    - **Skema:** tabel `encrypted_files` dapat kolom baru `storage_dir VARCHAR(64) NOT NULL DEFAULT 'encrypted-files'` (migration `016_add_storage_dir_to_encrypted_files.sql`, pola idempoten information_schema sama dengan 011). `FileEncryptionService::encryptAndStore()` menerima parameter ke-4 `$subdir`; `decryptById()` membaca `storage_dir` dari DB (baris lama tanpa nilai → fallback `encrypted-files`).
    - **Penulis foto paslon** (wajib ikut `'candidate-photos'`): `upload_photo.php` dan `scripts/bulk_import_paslon.php`. Voice message tetap default `encrypted-files`.
    - **Validasi anti path-traversal:** `SUBDIR_PATTERN` di `getStorageDirectory()` hanya menerima segmen `[a-z0-9][a-z0-9_-]{0,63}` (maksimal 3 segmen dipisah `/`, total ≤ 64 karakter, tanpa titik) — nama folder apa pun di luar pola ini akan melempar exception, jadi jangan pernah meneruskan input user mentah sebagai `$subdir`. Pola ini diperluas di catatan 39 untuk mendukung `admin-private/{adminId}`.
    - **Data lama:** pindah pakai `scripts/move_candidate_photos.php` (dry-run default, `--apply` untuk eksekusi; idempoten). Script tidak ikut ke image Docker karena `scripts` ada di `.dockerignore` — copy dulu ke container kalau perlu.
    - Folder baru ikut didaftarkan di `docker/entrypoint.sh`, `Dockerfile`, dan `frontend/src-tauri/src/lib.rs` (daftar `create_dir_all`).
    - **Celah lama yang belum ditangani:** `candidates/delete.php` menghapus baris kandidat tapi **tidak** menghapus file di `encrypted_files` (FK-nya `ON DELETE SET NULL` juga tidak memicu hapus file) → file `.enc` jadi yatim. Bersihkan manual lewat DB + storage kalau menemukan. Hapus election pun tidak membersihkan foto kandidatnya.

36. **Foto paslon: dari file terenkripsi ke PNG steganografi** (26 Nov 2026) - Syarat dosen: foto paslon harus **steganografi** tapi **masih bisa dilihat dari disk seperti biasa**, dengan metadata nama paslon dll di dalamnya. Sebelumnya foto disimpan sebagai file `.enc` (ChaCha20) sehingga tidak bisa dibuka langsung.
    - **Alur baru** (`upload_photo.php`): validasi gambar → konversi PNG → `SteganographyService::embedMessage()` menyisipkan metadata ke piksel (LSB) → hasilnya **disimpan sebagai PNG biasa** di `storage/private/candidate-photos/` → path relatif dicatat ke `candidates.photo_path`, `photo_file_id` dikosongkan. Tidak ada lagi `FileEncryptionService` di jalur foto.
    - **Metadata yang disisipkan**: `application`, `version`, `election_id`, `election_title`, `candidate_id`, `candidate_name`, `vision`, `mission`, `uploaded_by`, `uploaded_at`. Metadata masih **di-encrypt ChaCha20-Poly1305** di dalam payload stego (AAD = `truecount:steganography:v1:user:<uploader>`), jadi pembaca butuh `SteganographyService::extractMessage($pngPath, $userIdPengunggah)` — bukan sekadar baca byte.
    - **Frontend** `CandidatePhoto` (ElectionModals.jsx): `photo_path` diawali `private/` → dianggap path storage privat dan diambil lewat endpoint `/elections/{id}/candidates/{cid}/photo` (butuh auth). Path publik lama (`/uploads/...`) tetap diambil langsung. Jangan campur keduanya.
    - **`show_photo.php`** melayani dua jalur: `photo_path` terisi → baca PNG langsung dari disk; kalau tidak → fallback `photo_file_id` → dekripsi (data lama). Guard path: tolak `..`, absolute path, dan drive letter.
    - **Data lama**: migrasi lewat `scripts/migrate_photos_to_stego.php` (dry-run default, `--apply` eksekusi) — dekripsi `.enc` → embed ulang metadata berisi nama → simpan PNG → bersihkan `.enc` + baris `encrypted_files`. Idempoten.
    - **Yang TIDAK berubah**: voice message & file lain tetap terenkripsi di `private/encrypted-files/` lewat `FileEncryptionService` (default `$subdir`). Test: `backend/tests/test_candidate_steganography.php` (baca PNG dari `photo_path`, ekstrak metadata, cocokkan dengan DB), `test_security_steganography_tampering.php` (1 bit payload diubah → ekstraksi ditolak AEAD), `test_security_unauthorized.php` (dinamis, ambil file dari DB), `test_security_ciphertext_tampering.php` (masih untuk jalur terenkripsi).
    - **Kapasitas**: LSB menyimpan 3 bit/pixel. Payload stego = header 37 byte + ciphertext. Kalau visi+misi sangat panjang, foto kecil bisa gagal embed ("Kapasitas gambar tidak mencukupi") — foto di atas ~100x100 px aman untuk metadata normal.

37. **Kebijakan dongle: khusus admin, maksimal 1, unik antar admin** (26 Nov 2026) - Aturan baru: dongle HANYA untuk `role=admin`, satu admin maksimal 1 dongle aktif, dan satu credential dongle tidak boleh terdaftar pada dua admin berbeda.
    - **Backend (dijaga di 4 lapis):**
      - `mfa/usb/register_start.php` → cek role (403 non-admin) + cek sudah punya dongle aktif (409 "Anda sudah memiliki 1 dongle aktif…") *sebelum* challenge dibuat, supaya user dapat pesan jelas tanpa repot colok USB.
      - `mfa/usb/register_verify.php` → cek role; `credential_id` (= SHA-256 public key) yang sudah dimiliki user lain → 409 "sudah terdaftar pada admin lain"; jumlah dongle aktif maksimal 1 (revoke-lama pun tetap ditolak kalau masih ada yang aktif).
      - `mfa/usb/authenticate_start.php` & `authenticate_verify.php` → login dongle non-admin ditolak 403 (verify dicek sebelum JWT diterbitkan).
      - `auth/security_setup.php` & `auth/security_status.php` → `has_dongle` hanya dihitung untuk admin (non-admin selalu `false`, sehingga `requires_setup` ikut benar). `security_status` kini mengembalikan `role` (dipakai halaman login menyembunyikan opsi dongle); `security_setup` mengembalikan `dongle_allowed`.
    - **DB:** migration `018_dongle_admin_unique.sql` → UNIQUE KEY `uq_usb_token_credentials_credential_id` (`credential_id`) sebagai penegakan terakhir (catatan: unique `(user_id, credential_id)` sudah ada sejak awal lewat `uk_user_credential`).
    - **Frontend:** `LoginPage.jsx` → opsi "Dongle Keamanan", polling scan USB 2 detik, dan default method hanya aktif saat `role === 'admin'` dari `/auth/security-status`; `SecuritySetupPage.tsx` → tombol & langkah dongle dirender hanya untuk admin; `ProfileSettingsPage.jsx` → tab "USB Token" difilter admin-only.
    - **Efek samping untuk data lama:** voter yang credential-nya cuma dongle kini `has_dongle=false` → dipaksa setup Windows Hello di login berikutnya. Credential dongle non-admin yang masih tersisa di DB tidak bisa dipakai login (ditolak 403) — aman, tapi bisa di-revoke manual untuk rapi.
    - **Test:** `tests/usb_register_e2e_test.php` mendukung env `TC_TEST_BASE` dan otomatis revoke dongle aktif sebelum register (karena aturan maks-1). Skrip tes aturan (register pertama 201 → daftar lagi 409 → lintas-admin 409 → setelah revoke 200) dijalankan terhadap backend lokal `:8010` maupun Docker `:8000`.

38. **Halaman `/__server`: Standalone dihapus + panduan menyalakan server** (29 Nov 2026) - `ClientConfigPage` sekarang hanya menawarkan **Client** dan **Server**.
    - Mode `standalone` tetap dikenali di `appConfig.ts`/Rust sebagai nilai lama (default dev), tetapi halaman menampilkannya sebagai **Server** dan menyimpannya sebagai `server` (`uiMode()` di `ClientConfigPage.jsx`). Jangan hapus dukungan `standalone` di Rust tanpa memigrasikan `app_config.json` lama.
    - Saat mode Server aktif, form menampilkan `ServerGuide` (`SERVER_STEPS`): nyalakan MySQL XAMPP → isi `.env` → `php database/migrate.php --seed` → jalankan `php -S 0.0.0.0:8000 -t backend backend/index.php` (atau biarkan Tauri spawn) → `.\scripts\deploy-server.ps1 -OpenFirewall` → tes `/health`. Gaya: `.cc-guide*` di `ClientConfigPage.css`, grid mode jadi 2 kolom.
    - `npm run build` sukses setelah perubahan; tidak ada perubahan backend/API.

39. **Admin Private Storage: penyimpanan pribadi terenkripsi per admin** (29 Nov 2026) - Implementasi issue #76. Setiap admin punya folder sendiri di `storage/private/admin-private/{adminId}/`, dan semua file otomatis dienkripsi lewat `FileEncryptionService` yang sudah ada (tidak ada service/algoritma crypto baru).
    - **Algoritma (pilihan user): otomatis per tipe file.** Audio → `AudioObfuscationService` (header dipertahankan, samples di-XOR), non-audio → ChaCha20-Poly1305 dengan AAD `truecount:file:v1:user:{adminId}`. Tidak ada perubahan pada `ChaCha20Poly1305Service`/`AESGCMService`.
    - **Path per admin:** `FileEncryptionService::adminStorageDir($adminId)` → `admin-private/{adminId}`; `ADMIN_SUBDIR = 'admin-private'`. `SUBDIR_PATTERN` diperluas menjadi `^[a-z0-9][a-z0-9_-]{0,63}(\/[a-z0-9][a-z0-9_-]{0,63}){0,2}$` + batas 64 karakter (sesuai kolom `encrypted_files.storage_dir`). Tetap tidak ada titik, jadi `..`/path absolut mustahil lolos.
    - **Endpoint baru (semua `requireAdmin()`):**
      | Method | Endpoint | Fungsi |
      |---|---|---|
      | POST | `/admin/storage/upload` | multipart field `file`, maks 20 MB (`FileEncryptionService::MAX_FILE_SIZE` sekarang `public`) |
      | GET | `/admin/storage/list` | metadata file milik admin (`WHERE user_id = ? AND storage_dir LIKE 'admin-private/%'`) |
      | GET | `/admin/storage/{id}/download` | dekripsi + kirim isi asli (`Content-Disposition: attachment`, `nosniff`, `no-store`) |
      | GET | `/admin/storage/{id}/info` | metadata detail tanpa dekripsi |
      | DELETE | `/admin/storage/{id}` | hapus disk + baris DB |
    - **File baru:** `backend/api/admin/storage/{upload,list,download,delete,info}.php`; routing di `backend/index.php` (grup `// ── Admin Private Storage`). Method salah → 405.
    - **Service:** `FileEncryptionService` dapat `adminStorageDir()`, `metadataById()`, `deleteById()`, dan parameter opsional `$subdirPrefix` di `decryptById()`/`metadataById()`/`deleteById()` supaya file kategori lain milik admin yang sama (mis. `candidate-photos` atau voice message) tidak bisa diunduh/dihapus lewat endpoint ini. `deleteById()` menolak `stored_path` yang tidak cocok pola nama acak dan tetap menghapus baris DB kalau file sudah hilang dari disk.
    - **Integritas:** SHA-256 diverifikasi sebelum dekripsi, lalu AEAD (Poly1305) memvalidasi ciphertext; file yang diubah manual → 422 "Integritas file gagal". Ukuran plaintext juga dicocokkan dengan `file_size` di DB.
    - **Folder:** `private/admin-private` didaftarkan di `docker/entrypoint.sh`, `frontend/src-tauri/src/lib.rs`, dan `docs/deploy/deploy.md`. Subfolder per admin dibuat otomatis oleh service (`mkdir 0700`).
    - **Test:** `backend/tests/test_admin_private_storage.php` — upload (via service) → cek folder & ciphertext bukan plaintext → decrypt cocok → tamper ditolak → delete menghapus disk + DB. Jalankan `php backend/tests/test_admin_private_storage.php`.

40. **Safe Zone: navbar diganti + Penyimpanan File (drag & drop) + kuota 50 MB** (29 Nov 2026) - Menindaklanjuti issue #76 dari sisi UI.
    - **Navbar:** link `Pesan Terenkripsi` (`/pesan-terenkripsi`, ikon `MessageCircle`) di `App.jsx` diganti menjadi **Safe Zone** (`/safe-zone`, ikon `ShieldCheck`). URL lama tetap hidup sebagai redirect yang **membawa query string** (`SafeZoneRedirect`), dan `/pesan-suara` kini mengarah ke `/safe-zone?tab=komunikasi&sub=suara`.
    - **Halaman `EncryptedMessagesPage`** sekarang punya 2 tingkat tab:
      - Tab utama (`?tab=`): **Komunikasi Terenkripsi** dan **Penyimpanan File** (hanya admin — endpoint storage dibungkus `requireAdmin()`).
      - Sub-tab di dalam komunikasi (`?sub=`): **Pesan Teks** & **Pesan Suara** (admin).
      - `normalizeParams()` memetakan nilai lama `?tab=teks|suara` ke `?tab=komunikasi&sub=…` dan memaksa nilai default saat user tidak berhak (voter tidak bisa `?tab=file`, non-admin tidak bisa `?sub=suara`).
    - **`AdminStoragePanel.jsx` + `.css`** (baru): area **drag & drop** (klik juga membuka file picker, multi-file), bar **kuota**, daftar berupa **list sederhana** (ikon tipe, nama, ukuran, tanggal, tombol unduh/hapus), **pencarian** (filter nama/tipe), refresh, dan alert sukses/error. Unduh memakai fetch + object URL (karena endpoint butuh header `Authorization`), hapus pakai `confirm()`.
    - **Kuota 50 MB per akun admin:** `FileEncryptionService::ADMIN_STORAGE_QUOTA` (50*1024*1024) + `adminStorageUsage($adminId)` → `SUM(file_size)` baris `storage_dir LIKE 'admin-private/%'`. `upload.php` menolak dengan **413** + pesan "Kuota penyimpanan tidak cukup …" bila file melebihi sisa, dan `list.php`/respons upload mengembalikan `usage {used, quota, remaining, files}`.
    - **Batas upload PHP:** default `upload_max_filesize=2M`/`post_max_size=8M` memotong request sebelum sampai ke kode → ditambahkan `-d upload_max_filesize=25M -d post_max_size=25M` pada spawn Tauri (`lib.rs`), `npm run dev:backend`, dan perintah `php -S` di `ClientConfigPage`/`docs`. `upload.php` juga memberi pesan 413 yang jelas kalau `post_max_size` tetap kecil (deteksi `CONTENT_LENGTH` vs `ini_get`). Docker sudah 25M/30M lewat `docker/php.ini`.
    - **Test:** `backend/tests/test_admin_private_storage.php` (service) + skrip E2E HTTP sementara yang memverifikasi 413 saat sisa kuota kurang, 201 saat muat, `usage` ikut berubah, list mengembalikan usage, dan 403 untuk non-admin.
