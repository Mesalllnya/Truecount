# TrueCount - Flow Pengguna (User Flow)

> Dokumen ini menjelaskan alur lengkap penggunaan aplikasi TrueCount dari awal hingga akhir, dibedakan per peran pengguna. Untuk konteks teknis AI/developer, lihat [`knowledge_transfer.md`](knowledge_transfer.md).

---

## 1. Ringkasan Alur Umum (Semua Pengguna)

```mermaid
flowchart TD
    A["Landing Page /"] --> B["/masuk (Login)"]
    B --> C{"Sudah setup keamanan?"}
    C -->|"Belum"| D["/atur-keamanan (Security Setup)"]
    C -->|"Sudah"| E["/dasbor (Dashboard)"]
    D --> E
```

Setelah login dan setup keamanan selesai, pengguna dapat mengakses halaman terlindungi sesuai perannya.

---

## 2. Alur Calon Pengguna (Pemilih Baru)

Pendaftaran publik **ditutup**. Akun baru hanya bisa dibuat lewat tautan undangan yang dibuat admin.

### Langkah demi langkah:

```mermaid
flowchart TD
    A["Admin buat undangan di /dasbor"] --> B["Dapat tautan /daftar?undangan=token"]
    B --> C["Bagikan ke calon pengguna"]
    C --> D["Calon pengguna buka tautan undangan"]
    D --> E{"GET /invites/verify<br/>token valid?"}
    E -->|"valid"| F["Step 1 — Verifikasi Identitas<br/>ambil foto KTP/SIM via kamera"]
    E -->|"invalid / kedaluwarsa"| G["Error: Undangan tidak berlaku"]
    F --> F1["Step 2 — Detail Akun<br/>username, email, password + validasi inline"]
    F1 --> H["Cek username (debounce 500 ms)<br/>GET /auth/check-username"]
    H --> I["POST /auth/register + invite_token + id_photo"]
    I --> J["Redirect /masuk<br/>notifikasi Akun berhasil dibuat"]
    J --> K["Login via /masuk (bagian 3)"]
```

### Detail halaman register (`/daftar`):

| Kondisi | Tampilan |
|---------|----------|
| Belum ada token `?undangan=` | State "Punya undangan?" + kolom **Link atau kode undangan** (tombol Tempel) + tombol Masuk |
| Token sedang dicek | Skeleton loading |
| Token tidak valid / kedaluwarsa | Error "Undangan tidak berlaku" + tombol Masuk + "Masukkan kode undangan lain" |
| Token valid | **Step 1 Foto ID** → **Step 2 Detail Akun** dengan progress indicator |

**Step 1 — Verifikasi Identitas (foto ID):**

- Pilih jenis identitas: **KTP** atau **SIM**
- Panduan visual dua format: **Webcam** (kamera laptop/PC) dan **Selfie** (kamera depan ponsel)
- Aturan foto: wajah & ID jelas/tidak buram, keduanya muat satu frame, cahaya cukup
- Kamera: guide frame, tombol **Ganti Kamera** (jika ada >1 kamera), **Ambil Foto**, dan **Ambil Ulang**
- Tombol **Lanjutkan ke Detail Akun** aktif setelah foto terekam

**Step 2 — Detail Akun:**

- Field: username, email, password, konfirmasi password
- Validasi inline muncul saat field kehilangan fokus (blur) dan saat submit:
  - Username minimal 3 karakter, hanya huruf kecil/angka/underscore, dicek ketersediaan otomatis (debounce 500 ms)
  - Email harus format valid
  - Password minimal 8 karakter, wajib mengandung minimal 1 angka dan 1 karakter khusus
  - Konfirmasi harus sama dengan password
- Submit menandai semua field tersentuh → pesan error tampil dan fokus pindah ke field invalid pertama
- Foto ID bisa diperiksa lewat thumbnail → klik untuk lightbox, atau **Ubah Foto ID**
- Email otomatis diisi dan dikunci jika undangan terikat email
- Role akun mengikuti role di undangan (`voter` default, admin bisa undang admin)

---

## 3. Alur Login (`/masuk`)

Halaman login menampilkan **3 metode auth**, tersedia sesuai kondisi perangkat dan user:

| Metode | Ikon | Keterangan | Kapan tersedia |
|--------|------|------------|----------------|
| **Windows Hello** | 👆 Sidik jari | Sidik jari, wajah, atau PIN Windows (kamera wajib aktif) | Default, jika kamera aktif & WebAuthn supported |
| **Dongle USB** | 🔑 Kunci | USB token fisik (TrueCount Token), ECDSA P-256, kamera wajib aktif | Hanya di app desktop (Tauri) · **khusus role admin** (maks 1 per admin, unik antar admin) |
| **Kata Sandi** | 🔒 Kunci | Username/email + password, kamera wajib aktif | Saat onboarding, setelah 5x gagal, atau kamera tidak tersedia |

### Detail proses login:

```mermaid
flowchart TD
    A["Buka /masuk"] --> B["Kamera dicek otomatis (useCameraPermission)<br/>status-dot berkedip hijau ↔ abu-abu"]
    B --> C["Ketik identifier<br/>username / email"]
    C --> D["POST /auth/security-status"]
    D --> E{"Punya WebAuthn / Dongle?"}
    E -->|"belum"| F["identifierNeedsSetup = true<br/>Kata Sandi otomatis dipilih (onboarding)"]
    E -->|"sudah"| G["Pilih metode"]
    F --> G
    G --> H["Windows Hello"]
    G --> I["Dongle USB (Tauri only, khusus admin)"]
    G --> J["Kata Sandi"]
    H --> H1["Verifikasi kamera<br/>canvas sampling, frame tidak gelap/shutter<br/>ambil foto auth_photo"]
    H1 --> H2["loginWithWindowsHello(identifier, photo)"]
    I --> I1["startUsbAuthenticate(identifier)<br/>scan USB tiap 2 detik → input PIN<br/>dekripsi private key → sign challenge"]
    I1 --> I2["verifyUsbAuthenticate(challenge_id, signature, photo)"]
    J --> J1["Verifikasi kamera tetap aktif<br/>POST /auth/login + auth_photo"]
    H2 --> K["JWT diterima"]
    I2 --> K
    J1 --> K
    K --> L["Simpan tc_token di localStorage<br/>navigate /dasbor"]
    L --> M["Kamera dimatikan otomatis<br/>saat meninggalkan /masuk"]
```

Catatan:

- Foto bisa di-capture ulang sebelum auth dikirim.
- Setiap percobaan (sukses/gagal) di-log backend ke `auth_attempts`: foto kamera, IP, `user_agent`, method.
- Gagal 5× → lock 15 menit → Kata Sandi otomatis muncul sebagai *emergency fallback*.

### Status indikator kamera (`status-dot`):

- Warna **hijau `#2a7a3b`** ↔ **abu-abu `#9ca3af`**, berkedip setiap 1,5 detik
- File CSS: `frontend/src/pages/AuthPage.css`
- `prefers-reduced-motion: reduce` → animasi dimatikan, titik tetap hijau statis

---

## 4. Alur Setup Keamanan Wajib (`/atur-keamanan`)

Sebelum mengakses halaman terlindungi (`/dasbor`, `/pilih`, `/pengaturan`, dll.), `AuthGuard` memeriksa `GET /auth/security-setup`. Jika `requires_setup = true`, user diarahkan ke halaman ini dengan `returnTo` disimpan.

Pilih **minimal satu** metode:

### A. Windows Hello (WebAuthn)
```mermaid
flowchart TD
    A["Pilih Windows Hello"] --> B["Masukkan nama perangkat<br/>contoh: Laptop Kantor"]
    B --> C["Browser meminta autentikasi WebAuthn<br/>Face ID / Windows Hello / PIN"]
    C --> D["Kamera tidak dinyalakan<br/>(hanya aktif di halaman Masuk)"]
    D --> E["Kredensial disimpan di biometric_credentials"]
    E --> F["Berhasil → redirect returnTo<br/>default /dasbor"]
```

### B. Dongle Keamanan (USB Token)
```mermaid
flowchart TD
    A["Pilih Dongle Keamanan"] --> B["Pilih drive USB terdeteksi<br/>scan otomatis tiap 2 detik"]
    B --> C["Buat token baru di flashdisk<br/>atau pilih token yang sudah ada"]
    C --> D["Masukkan PIN (min. 4 karakter)"]
    D --> E["Sign challenge<br/>verifikasi di backend /mfa/usb/register/*"]
    E --> F["Token terdaftar ke akun user"]
    F --> G["Berhasil → redirect returnTo<br/>default /dasbor"]
```

---

## 5. Alur Admin / Panitia (`/dasbor`)

Setelah login dan setup keamanan, admin melihat dashboard dengan 4 panel utama:

### A. Panel Undangan (Referral Pendaftaran)

```mermaid
flowchart TD
    A["Lihat statistik undangan<br/>total, menunggu, diterima, kedaluwarsa, dibatalkan"] --> B["Buat undangan baru<br/>email opsional + peran voter/admin"]
    B --> C["Dapat tautan /daftar?undangan=token"]
    C --> D["Salin & bagikan ke calon pemilih"]
    D --> E["Batalkan undangan berstatus menunggu"]
    E -.-> F["Kedaluwarsa otomatis 7 hari<br/>INVITE_EXPIRE_DAYS di .env"]
```

Kartu statistik di panel undangan memakai warna + ikon status:

| Kartu | Warna | Ikon |
|-------|-------|------|
| Total undangan | Merah | clipboard |
| Menunggu | Kuning | clock |
| Diterima | Hijau | circle-check |
| Kedaluwarsa | Merah gelap | alert |
| Dibatalkan | Abu-abu | circle-slash |

Admin juga bisa membuat undangan sekaligus banyak: **satu email**, **bulk email** (tempel beberapa email), atau **bulk count** (1–100 link anonim). Semua link bisa disalin sekaligus lewat **Salin Semua Link**.

### B. Panel Manajemen Pemilihan (Election Management)

```mermaid
flowchart TD
    A["Buat pemilihan baru<br/>judul, deskripsi, waktu mulai/selesai, status"] --> B["Kelola kandidat<br/>tambah, ubah, hapus paslon<br/>+ upload foto terenkripsi"]
    B --> C["Tentukan peserta pemilih<br/>daftarkan voter ke pemilihan"]
    C --> D["Ubah status<br/>Draft → Aktif → Selesai"]
    D --> E["Hapus pemilihan<br/>hanya jika masih Draft"]
```

Status pemilihan:

| Status | Label | Artinya |
|--------|-------|---------|
| `draft` | Draft | Belum dibuka untuk voting |
| `active` | Aktif | Sedang voting berlangsung |
| `closed` | Selesai | Hasil tersedia, bisa di-seal |

### C. Blockchain Audit

```mermaid
flowchart TD
    A["Pilih pemilihan berstatus Selesai (closed)"] --> B["Seal<br/>cetak blok blockchain + merkle root semua suara"]
    B --> C["Verify<br/>periksa integritas rantai blockchain"]
```

### D. Log Keamanan Pengguna (Audit Admin)

```mermaid
flowchart TD
    A["Cari pengguna via /users/search<br/>username atau email"] --> B["Klik user"]
    B --> C["Lihat riwayat percobaan login<br/>di /log-keamanan/:id"]
```

Setiap baris log menampilkan:

- Waktu, metode (Windows Hello / Dongle / Kata Sandi)
- Status (Berhasil / Gagal), IP address, keterangan error
- Foto kamera (bisa diperbesar via lightbox)

Hanya admin yang bisa mengakses halaman ini.

---

## 6. Alur Pemilih Terdaftar (Voter) — Memilih Suara

### 6.1 Di Dashboard (`/dasbor`, tampilan voter)

- Lihat daftar pemilihan yang aktif dan terdaftar di akunnya
- Status tiap pemilihan:
  - **Belum Memilih** (merah)
  - **Pilihan Tersimpan (Belum Diinput)** (biru)
  - **Sudah Memilih** (hijau)

### 6.2 Di Halaman Pemilihan (`/pilih`)

```mermaid
flowchart TD
    A["Pilih salah satu pemilihan aktif"] --> B["Lihat daftar kandidat<br/>foto, visi, misi"]
    B --> C["Klik kartu kandidat<br/>draft tersimpan di localStorage"]
    C --> D["Bisa ubah pilihan kapan saja<br/>sebelum menekan tombol final"]
    D --> E["Klik Input Suara → dialog konfirmasi"]
    E --> F["POST /elections/:id/vote"]
    F --> G["Suara dienkripsi AES-256-GCM<br/>tanpa FK ke user (privasi by design)"]
    G --> H["Halaman konfirmasi<br/>Suara kamu telah berhasil diinput"]
    H --> I["has_voted = true<br/>tidak bisa memilih lagi"]
```

### 6.3 Lihat Hasil (`/hasil/:id`)

- Total suara, jumlah pemilih terdaftar, persentase partisipasi
- Daftar hasil per kandidat dengan bar progres dan persentase
- Pemilihan yang **Selesai** menampilkan pemenang dengan badge "Pemenang"

---

## 7. Alur Halaman Akun (`/pengaturan`, `/profil`, `/safe-zone`)

### 7.0 Pengaturan Akun (`/pengaturan`)

Terdapat 3 tab:

### Tab Password
- Ubah kata sandi lama → baru (min. 8 karakter), hash dengan Argon2id

### Tab Windows Hello (WebAuthn)
- Lihat daftar Windows Hello yang sudah terdaftar
- Daftarkan baru (memunculkan dialog Windows Hello di perangkat)
- Hapus kredensial yang tidak diperlukan

### Tab USB Token (MFA)
- Lihat daftar USB token terdaftar (aktif/nonaktif)
- **Buat Token di USB baru:** pilih drive flashdisk, buat PIN, file token dibuat di flashdisk
- **Daftarkan USB Baru:** scan flashdisk → input PIN → sign challenge → ikat ke akun
- Ubah label token / Nonaktifkan token
- Modal nonaktifkan token menutup otomatis setelah berhasil dan tidak tertinggal dalam state disabled

### 7.1 Profil Pengguna (`/profil` atau `/profil/:userId`)

- Menampilkan username, role, email, telepon, alamat, tanggal bergabung
- **Foto Identitas (KTP/SIM)** ditampilkan dari storage terenkripsi; klik foto untuk memperbesar (lightbox)
- Data profil **tidak bisa diubah langsung**. User mengajukan perubahan lewat form:
  - Pilih field: username / email / telepon / alamat
  - Isi nilai baru + alasan → `POST /users/request-change`
  - Permintaan tersimpan di tabel `change_requests` untuk ditinjau admin
- Tanpa `userId` di URL = profil sendiri. Admin bisa membuka `/profil/:userId` milik user lain.

### 7.2 Safe Zone (`/safe-zone`, dulu `/pesan-terenkripsi`)

Navbar menampilkan menu **Safe Zone** (ikon perisai). Di dalamnya ada dua sub-tab:

**Sub-tab Komunikasi Terenkripsi**

Tab **Pesan Teks** mendukung 3 algoritma:

| Algoritma | Key | Catatan |
|-----------|-----|---------|
| AES-256-GCM | otomatis (server) | Default, AEAD dengan AAD user |
| ChaCha20-Poly1305 | otomatis (server) | AEAD dengan AAD user |
| Vigenère | user memasukkan key huruf A-Z | Cipher klasik untuk demonstrasi; tanpa nonce/tag |

Alur: tulis pesan → pilih algoritma → (khusus Vigenère) isi key → **Enkripsi** → server menyimpan ciphertext dan mengembalikan ID pesan. Untuk membaca, masukkan ID pesan + key Vigenère (jika perlu) → **Dekripsi**.

Tab **Pesan Suara** khusus admin (rekam, kirim, inbox, playback terenkripsi ChaCha20-Poly1305).

**Sub-tab Penyimpanan File** (khusus admin)

- Area **drag & drop** (atau klik untuk memilih) untuk mengunggah banyak file sekaligus — maksimal 20 MB per file
- **Kuota 50 MB per akun admin**, ditampilkan sebagai bar pemakaian (terpakai / sisa)
- File otomatis dienkripsi (ChaCha20-Poly1305; audio memakai obfuscasi) di folder `storage/private/admin-private/{adminId}/`
- Tampilan berupa **list sederhana**: ikon tipe, nama, ukuran, tanggal, serta tombol **Unduh** (didekripsi otomatis) dan **Hapus**
- **Pencarian** menyaring nama/tipe file, plus tombol muat ulang
- Endpoint: `POST /admin/storage/upload`, `GET /admin/storage/list`, `GET /admin/storage/{id}/download`, `GET /admin/storage/{id}/info`, `DELETE /admin/storage/{id}` — semua `requireAdmin()`, non-admin mendapat 403

---

## 8. Alur Logout

- Di semua halaman terlindungi ada tombol **Logout** di nav bar
- `localStorage.removeItem('tc_token')` → redirect ke `/masuk`
- Token JWT dihapus, sesi berakhir

---

## 9. Ringkasan Route & Akses

| Path | Siapa yang Akses | Keterangan |
|------|-----------------|------------|
| `/` | Semua | Landing page |
| `/tentang` | Semua | Info proyek & tim |
| `/masuk` | Semua | Login (3 metode auth) |
| `/daftar?undangan=...` | Punya undangan | Register invite-only: step foto KTP/SIM → detail akun |
| `/atur-keamanan` | Belum setup | Setup Windows Hello / Dongle wajib |
| `/dasbor` | Login + setup | Dashboard (admin atau voter) |
| `/pilih` | Login + setup | Halaman voting |
| `/hasil/:id` | Login + setup | Lihat hasil pemilihan |
| `/pengaturan` | Login + setup | Kelola password, WebAuthn, USB token |
| `/profil/:userId?` | Login + setup | Profil + foto ID; admin boleh lihat user lain |
| `/server-error` | Semua | Halaman saat server/database tidak terhubung |
| `/__server` | Desktop | Konfigurasi Client/Server + panduan menyalakan server |
| `/usb-token-test` | Login + setup | Test USB token |
| `/safe-zone` | Login + setup | **Safe Zone**: komunikasi terenkripsi (teks AES/ChaCha/Vigenère, suara admin) + penyimpanan file admin (kuota 50 MB); alias lama `/pesan-terenkripsi` |
| `/log-keamanan/:id` | Admin only | Audit log login + foto kamera |
| `/dev` | Admin + Dev | Halaman dev - visualisasi flow isometrik & kriptografi |

Alias lama (`/login`, `/register`, `/dashboard`) redirect otomatis ke path baru.

---

## 10. Fitur Keamanan Penting dalam Flow

| Fitur | Deskripsi |
|-------|-----------|
| Pendaftaran hanya via undangan | Tidak ada register bebas, wajib `invite_token` |
| Setup keamanan wajib | Tidak bisa masuk dashboard sebelum pasang Windows Hello atau Dongle |
| Kamera hanya nyala di halaman Masuk | Kamera hanya aktif di `/masuk` dan **wajib online untuk SEMUA metode masuk** (Windows Hello, Dongle, Kata Sandi) — login diblokir bila kamera tertutup/gelap; dipaksa mati otomatis di halaman lain (landing, dasbor, dll.); frame diverifikasi tidak gelap/shutter tertutup |
| Foto kamera sebagai audit | Ditangkap sebelum setiap percobaan login, disimpan di `auth_attempts.photo_path` |
| Foto ID terenkripsi | Foto KTP/SIM saat registrasi dienkripsi AES-256-GCM dan hanya bisa dilihat pemilik akun atau admin |
| Lockout 15 menit | Setelah 5x percobaan gagal, kata sandi muncul sebagai emergency fallback |
| Suara anonIM | `ballots` tidak punya FK ke `users` (privasi by design) |
| Blockchain seal/verify | Integritas hasil pemilihan |
| Auto-session management | Cek expiry JWT tiap 30 detik, auto-logout jika expired atau 401 |

---

## 11. Halaman Dev (`/dev`) — Admin + Developer

Halaman dev eksklusif untuk role `admin` dan `dev`, berisi visualisasi alur aplikasi bergaya isometrik dan grid algoritma kriptografi sebagai dokumentasi teknis dan materi pitch deck.

### Akses
- URL: `/dev` (diakses setelah login + setup keamanan)
- Role yang diizinkan: `admin`, `dev` (dicek oleh `RoleGuard` di frontend dan `requireDevOrAdmin()` di backend middleware)
- User dev default: `dev` / `Dev@1234` (seed `003_dev_user.sql`)

### Dua Section Visualisasi Isometrik

#### A. Flow Aplikasi
Menampilkan alur lengkap aplikasi dari awal hingga akhir sebagai blok 3D isometrik:
1. **Pengguna** → membuka aplikasi
2. **Login / Masuk** → 3 metode: Windows Hello, Dongle USB, Kata Sandi
3. **Setup Keamanan** → wajib setup Windows Hello atau Dongle sebelum akses dasbor
4. **Dasbor** → Admin (undangan, pemilihan, blockchain audit) | Pemilih (daftar pemilihan aktif)
5. **Input Suara** → Pemilih memilih kandidat, suara dienkripsi AES-256-GCM
6. **Hasil + Blockchain** → tally suara + verifikasi integritas blockchain

Warna per peran: 🟠 Admin = Oranye, 🔵 Pemilih = Biru, 🟢 Sistem = Hijau. Klik node untuk lihat detail.

#### B. Algoritma Kriptografi
Menampilkan 8 algoritma kriptografi sebagai blok 3D dengan ikon:
| Algoritma | Digunakan Untuk |
|-----------|-----------------|
| Argon2id | Hash password |
| JWT HS256 | Token otentikasi |
| AES-256-GCM | Enkripsi suara + file |
| ChaCha20-Poly1305 | Enkripsi pesan/file |
| Vigenere | Enkripsi pesan klasik |
| Steganografi (LSB) | Sembunyikan pesan dalam gambar |
| Blockchain sederhana | Integritas hasil pemilihan |
| ECDSA P-256 | USB Token / WebAuthn signature |

Klik algoritma untuk lihat detail implementasi (file PHP, ukuran key, mode operasi).

### Catatan
- Halaman dev bersifat **read-only**, tidak mengubah data produksi.
- Semua akses ke halaman dev dicatat untuk audit.
- Cocok sebagai materi presentasi (pitch deck) saat sidang proyek akhir.

---

## 12. Diagram Alur Pengguna (Mermaid)

Diagram di bawah ini menggunakan sintaksis **Mermaid**. Untuk melihat render visual, buka file ini di GitHub, GitLab, VS Code (dengan extension Mermaid), atau salin blok kode ke [mermaid.live](https://mermaid.live).

### 12.1 Alur Keseluruhan (Overview)

```mermaid
flowchart TD
    A[Landing Page /] --> B[Halaman Masuk /masuk]
    B --> C{Token JWT ada?}
    C -- Tidak --> B
    C -- Ya --> D{Setup keamanan selesai?}
    D -- Belum --> E[Atur Keamanan /atur-keamanan]
    D -- Sudah --> F[Dasbor /dasbor]
    E --> F

    F --> G[Admin / Panitia]
    F --> H[Pemilih / Voter]

    G --> G1[Panel Undangan]
    G --> G2[Manajemen Pemilihan]
    G --> G3[Blockchain Audit]
    G --> G4[Log Keamanan Pengguna]

    H --> H1[Lihat Pemilihan Aktif]
    H --> H2[Pilih Suara /pilih]
    H --> H3[Lihat Hasil /hasil/:id]

    F --> P[Pengaturan /pengaturan]
    F --> Q[Profil /profil]

    B --> R[Daftar /daftar?undangan=]
    R -->|Invite valid + foto ID| B

    style F fill:#e1f5e1,stroke:#2a7a3b
    style G fill:#fff4e1,stroke:#b45309
    style H fill:#eef6ff,stroke:#1d4ed8
```

### 12.2 Alur Registrasi (Hanya Lewat Undangan)

```mermaid
flowchart TD
    A[Admin buat undangan di /dasbor] --> B[Dapatkan tautan /daftar?undangan=<token>]
    B --> C[Calon pengguna buka tautan]
    C --> D{Token valid?}
    D -- Tidak --> E[Tampilkan error "Undangan tidak berlaku"]
    D -- Ya --> F[Step 1: Verifikasi Identitas]
    F --> F1[Step 2: Detail Akun]
    F1 --> G[Isi username, email, password<br/>+ foto ID wajib]
    G --> H[Klik Buat akun]
    H --> I[POST /auth/register + invite_token + id_photo]
    I --> J{Berhasil?}
    J -- Tidak --> K[Tampilkan error per field]
    K --> G
    J -- Ya --> L[Redirect ke /masuk + notifikasi sukses]
    L --> M[Login]

    style I fill:#f9f,stroke:#333,stroke-width:2px
    style L fill:#bfb,stroke:#2a7a3b
```

### 12.3 Alur Login (`/masuk`) — 3 Metode

```mermaid
flowchart TD
    A[User buka /masuk] --> B[Kamera dicek otomatis]
    B --> C{Status kamera}
    C -- Tidak aktif --> D[Peringatan: Buka shutter kamera]
    C -- Aktif --> E[User ketik identifier username/email]

    E --> F[POST /auth/security-status]
    F --> G{User punya WebAuthn/Dongle?}
    G -- Belum --> H[Metode Kata Sandi otomatis dipilih]
    G -- Sudah --> I[Windows Hello default]

    H --> J[Pilih metode auth]
    I --> J

    J --> K[Windows Hello]
    J --> L[Dongle USB]
    J --> M[Kata Sandi]

    K --> N[Kamera wajib aktif + capture foto]
    N --> O[loginWithWindowsHello]
    O --> P[Backend verifikasi WebAuthn]

    L --> Q[startUsbAuthenticate + scan USB]
    Q --> R[Input PIN + dekripsi private key]
    R --> S[Sign challenge]
    S --> T[verifyUsbAuthenticate → JWT]

    M --> U[Kamera tetap diverifikasi]
    U --> V[POST /auth/login + photo]

    P --> W[Berhasil?]
    T --> W
    V --> W

    W -- Gagal --> X[Counter gagal +1]
    X --> Y{Gagal >= 5x?}
    Y -- Ya --> Z[Lock 15 menit + Kata Sandi muncul]
    Y -- Tidak --> J
    Z --> J

    W -- Berhasil --> AA[Simpan tc_token ke localStorage]
    AA --> AB[Redirect ke /dasbor]
    AA --> AC[Kamera matikan otomatis]

    style W fill:#bfb,stroke:#2a7a3b
    style Y fill:#ff9,stroke:#b45309
    style AB fill:#bfb,stroke:#2a7a3b
```

### 12.4 Alur Setup Keamanan Wajib (`/atur-keamanan`)

```mermaid
flowchart TD
    A[AuthGuard cek /auth/security-setup] --> B{requires_setup = true?}
    B -- Tidak --> C[Izinkan akses ke route tujuan]
    B -- Ya --> D[Redirect ke /atur-keamanan]
    D --> E[Pilih metode: Windows Hello atau Dongle]

    E --> F[Windows Hello]
    E --> G[Dongle USB]

    F --> H[Masukkan nama perangkat]
    H --> I[navigator.credentials.create WebAuthn]
    I --> J[POST /auth/webauthn/register/verify]
    J --> K[Berhasil → Kredensial disimpan]

    G --> L[Pilih drive USB]
    L --> M[Buat token di flashdisk atau pakai yang ada]
    M --> N[Input PIN min 4 karakter]
    N --> O[startUsbRegister → challenge]
    O --> P[Decrypt private key + sign]
    P --> Q[verifyUsbRegister → terdaftar]

    K --> R[Setup selesai]
    Q --> R
    R --> S[Redirect ke returnTo default /dasbor]

    style R fill:#bfb,stroke:#2a7a3b
    style S fill:#e1f5e1,stroke:#2a7a3b
```

### 12.5 Alur Admin / Panitia (`/dasbor`)

```mermaid
flowchart TD
    A[Admin login & setup selesai] --> B[Dasbor /dasbor]

    B --> C[Panel Undangan]
    C --> C1[Lihat statistik undangan]
    C1 --> C2[Buat undangan baru email + peran]
    C2 --> C3[Dapatkan tautan /daftar?undangan=]
    C3 --> C4[Bagikan ke calon pemilih]
    C --> C5[Batalkan undangan menunggu]

    B --> D[Panel Manajemen Pemilihan]
    D --> D1[Buat pemilihan baru judul, waktu, status]
    D1 --> D2[Kelola kandidat tambah/ubah/hapus + foto]
    D2 --> D3[Daftarkan peserta pemilih voter]
    D3 --> D4[Ubah status draft → active → closed]

    D4 --> E{Pemilihan status closed?}
    E --> Ya[F[Panel Blockchain Audit]]
    E --> Tidak[G[Tutup pemilihan dulu]]

    F --> F1[Seal blok blockchain]
    F1 --> F2[Verify integritas rantai]

    B --> H[Log Keamanan Pengguna]
    H --> H1[Cari user via /users/search]
    H1 --> H2[Lihat log /log-keamanan/:id]
    H2 --> H3[Lihat foto kamera setiap percobaan]

    style F fill:#eef6ff,stroke:#1d4ed8
    style H fill:#fff4e1,stroke:#b45309
```

### 12.6 Alur Pemilih / Voter

```mermaid
flowchart TD
    A[Pemilih login & setup selesai] --> B[Dasbor /dasbor]

    B --> C[Lihat daftar pemilihan aktif]
    C --> D{Terdaftar di pemilihan?}
    D -- Tidak --> E[Belum ada pemilihan aktif]
    D -- Ya --> F[Pilih salah satu pemilihan /pilih]

    F --> G[Lihat daftar kandidat foto + visi + misi]
    G --> H[Klik kartu kandidat → draft tersimpan localStorage]
    H --> I{Ubah pilihan?}
    I -- Ya --> G
    I -- Tidak --> J[Klik Input Suara]

    J --> K[Konfirmasi dialog]
    K --> L[POST /elections/:id/vote]
    L --> M[Suara dienkripsi AES-256-GCM]
    M --> N[Berhasil?]

    N -- Berhasil --> O[Halaman konfirmasi "Suara berhasil diinput"]
    N -- Gagal --> P[Tampilkan error]
    P --> G

    O --> Q[Tidak bisa pilih lagi has_voted = true]
    Q --> R[Lihat hasil /hasil/:id]

    B --> S[Pengaturan /pengaturan]

    style O fill:#bfb,stroke:#2a7a3b
    style Q fill:#ff9,stroke:#b45309
    style R fill:#eef6ff,stroke:#1d4ed8
```

### 12.7 Alur Logout

```mermaid
flowchart TD
    A[Di halaman terlindungi klik Logout] --> B[localStorage.removeItem tc_token]
    B --> C[Token JWT dihapus]
    C --> D[Redirect ke /masuk]
    D --> E[Sesi berakhir]

    style E fill:#bfb,stroke:#2a7a3b
```

---

## 13. Tabel Ringkasan Status Diagram

| Status | Warna | Keterangan |
|--------|-------|------------|
| Berhasil / Aktif | Hijau `#2a7a3b` | Proses selesai atau halaman utama |
| Proses / Menunggu | Biru `#1d4ed8` | Sedang berlangsung atau membutuhkan aksi user |
| Peringatan / Gagal | Oranye `#b45309` | Error, lockout, atau kondisi peringatan |

---

## 14. Diagram Alur Singkat (Admin vs Pemilih)

```mermaid
flowchart LR
    subgraph admin["Admin"]
        A1["Undangan"] --> A2["Buat Pemilihan"] --> A3["Kelola Kandidat"] --> A4["Daftarkan Voter"] --> A5["Buka Voting"] --> A6["Tutup"] --> A7["Seal Blockchain"] --> A8["Audit Log"]
    end

    subgraph voter["Pemilih"]
        V1["Undangan"] --> V2["Daftar<br/>(foto KTP/SIM)"] --> V3["Login"] --> V4["Setup Keamanan"] --> V5["Lihat Pemilihan"] --> V6["Pilih Kandidat"] --> V7["Input Suara"] --> V8["Lihat Hasil"]
    end
```

---

> Dokumentasi ini sejalan dengan [`README.md`](../../README.md) dan [`docs/dev/knowledge_transfer.md`](knowledge_transfer.md). Untuk detail endpoint API dan struktur file, lihat keduanya.
