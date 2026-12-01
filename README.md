# SIMPRO — Pengawasan Pembangunan Kapal

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-13.x-red?style=for-the-badge&logo=laravel" alt="Laravel">
  <img src="https://img.shields.io/badge/Livewire-4.x-purple?style=for-the-badge&logo=livewire" alt="Livewire">
  <img src="https://img.shields.io/badge/TailwindCSS-3.x-blue?style=for-the-badge&logo=tailwindcss" alt="Tailwind">
  <img src="https://img.shields.io/badge/PHP-8.5+-777BB4?style=for-the-badge&logo=php" alt="PHP">
</p>

<p align="center">
  <strong>Aplikasi monitoring progres pembangunan kapal di galangan</strong><br>
  Laporan Harian/Mingguan/Bulanan • Kurva-S • Data Proyek • CCTV • Chat Realtime • RBAC • SSO-ready
</p>

Aplikasi ini dibangun di atas template **client-app** (boilerplate SSO/RBAC Laravel + Livewire).

---

## 📋 Daftar Isi

1. [Tentang Aplikasi](#-tentang-aplikasi)
2. [Fitur Utama](#-fitur-utama)
3. [Tech Stack](#-tech-stack)
4. [Instalasi](#-instalasi)
5. [Konfigurasi](#-konfigurasi)
6. [Mode SSO (IS_USING_SSO)](#-mode-sso-is_using_sso)
7. [Database Schema](#-database-schema)
8. [Permissions & Roles](#-permissions--roles)
9. [CCTV & MediaMTX](#-cctv--mediamtx)
10. [Development](#-development)
11. [Production Deployment](#-production-deployment)
12. [Troubleshooting](#-troubleshooting)

---

## 🎯 Tentang Aplikasi

SIMPRO memonitor progres pembangunan kapal di galangan melalui:

- **Laporan Harian** — aktivitas, personel, peralatan, consumable, dan lampiran foto/dokumen.
- **Laporan Mingguan** — progres per work group dengan lampiran dokumen harian utuh (altChunk).
- **Laporan Bulanan** — konsolidasi bulanan termasuk lembar pengesahan dan lampiran NC.
- **Kurva-S** — perbandingan rencana vs realisasi progress per data kapal.
- **Data Proyek** — register Drawing, Vendor, Material, Pengujian, Rapat, dan Penandatangan per kapal.
- **Laporan NC** — Non Conformance Report dengan foto dan form NC bertanda tangan.
- **CCTV** — pantauan kamera proyek (EZVIZ cloud HLS & RTSP via gateway MediaMTX).

Seluruh dokumen laporan dapat diekspor ke **Excel, PDF, dan Word (.docx)** — generate dokumen berjalan async via queue worker.

Aplikasi mendukung **dual mode operation**:

- **SSO Mode** (`IS_USING_SSO=true`) — login via SSO Server + local login
- **Standalone Mode** (`IS_USING_SSO=false`) — hanya local login, tanpa SSO

---

## ✨ Fitur Utama

### Dashboard
- ✅ Statistik proyek, panel Kurva-S (rencana vs realisasi), dan panel CCTV per data kapal
- ✅ Pusat Dokumen/PDF terilis dan ringkasan deviasi progres

### Manajemen Laporan
- ✅ **Laporan Harian** — aktivitas, personel, peralatan, consumable, lampiran (crop + WebP, async)
- ✅ **Laporan Mingguan** — progres per work group, lampiran laporan eksternal + docx harian utuh
- ✅ **Laporan Bulanan** — konsolidasi + lembar pengesahan + lampiran docx mingguan & NC
- ✅ **Laporan NC** — foto NC + scan form NC bertanda tangan, tracking Open/Close
- ✅ Export Excel (maatwebsite), PDF (dompdf), Word .docx (phpword) — digenerate async via queue
- ✅ Preview & download lampiran, permission terpisah per aksi

### Kurva-S
- ✅ Work group per data kapal, rencana vs realisasi bobot
- ✅ Import/upload & download template Excel
- ✅ Chart deviasi di dashboard

### Data Proyek (per data kapal)
- ✅ Register Drawing (dengan riwayat revisi), Vendor, Material, Pengujian, Rapat — pola Excel-like draft per baris
- ✅ Lampiran multi-file pada Rapat & Pengujian (async, gambar WebP / PDF byte-identical)
- ✅ Katalog dinamis: Jenis/Status Drawing, Kategori/Status Material, Lingkup Vendor, Status Pengujian, Jenis Rapat
- ✅ Penandatangan laporan bulanan per kapal

### Master Data
- ✅ Owner (perusahaan), Data Proyek (data kapal), Galangan, Kelembaban, Cuaca
- ✅ Export/import Excel & export PDF, sorting + filter server-side

### CCTV
- ✅ Vendor EZVIZ (akun cloud, HLS sementara 300 detik, token tidak pernah ke browser)
- ✅ Vendor non-EZVIZ (RTSP) via gateway MediaMTX → HLS
- ✅ Kredensial per proyek tersimpan terenkripsi, uji koneksi sebelum simpan
- ✅ Panel nonton di dashboard + pengaturan kamera per proyek

### Komunikasi & Notifikasi
- ✅ Chat realtime (Laravel Reverb + Echo), badge unread di menu
- ✅ Notifikasi sistem + kirim notifikasi broadcast

### Pengaturan
- ✅ Manajemen user (termasuk impersonate), roles & permissions
- ✅ Konfigurasi system (key-value), pengaturan CCTV
- ✅ Audit log aksi penting (spatie/activitylog)

### Authentication & Authorization
- ✅ Dual login mode: SSO (OAuth 2.0) + local login
- ✅ Register, forgot/reset password, email verification
- ✅ reCAPTCHA v2 opsional (`RECAPTCHA_ENABLED`)
- ✅ RBAC permission-first (`{entity}_{action}`), super admin bypass
- ✅ Route model binding ID terenkripsi (anti-IDOR) pada entity yang tampil di URL

---

## 🛠 Tech Stack

| Komponen | Teknologi | Versi |
|----------|-----------|-------|
| Framework | Laravel | 13.x |
| PHP | PHP | 8.5+ |
| UI Framework | Livewire | 4.x |
| RBAC | Spatie Permission | 6.x |
| Audit Log | Spatie Activity Log | 4.x |
| Database | PostgreSQL (default `db_pengawasan_ptk`) | 17 |
| CSS | TailwindCSS | 3.x |
| JS | Alpine.js + flatpickr + hls.js | - |
| WebSocket | Laravel Reverb | 1.x |
| PDF | DomPDF + Poppler (render lampiran) | 3.x |
| Excel | Maatwebsite Excel | 4.x |
| Word | PHPWord | 1.x |
| Image | Intervention Image (crop → WebP) | 3.x |
| Video Gateway | MediaMTX (RTSP → HLS) | - |
| Testing | PHPUnit | 12.x |
| Security | reCAPTCHA v2 | - |

---

## 📦 Instalasi

### Prasyarat

- PHP 8.5+, Composer 2.x
- Node.js 18+ & npm
- PostgreSQL 17 (atau MySQL 8 / SQLite untuk testing)
- Poppler (`pdfinfo`/`pdftoppm`/`pdftotext`/`pdfseparate`/`pdfunite`) — untuk render halaman lampiran PDF
- MediaMTX — opsional, hanya bila memakai kamera RTSP non-EZVIZ

### Langkah Instalasi

```bash
# 1. Clone repository
git clone <repository-url>
cd pengawasan-pembangunan-kapal

# 2. Install dependencies
composer install
npm install

# 3. Setup environment
cp .env.example .env
php artisan key:generate

# 4. Konfigurasi database & variabel lain di .env (lihat section Konfigurasi)

# 5. Migrate & seed database
php artisan migrate:fresh --seed

# 6. Build assets
npm run build

# 7. Jalankan server (masing-masing di terminal terpisah)
php artisan serve --port=8000   # Terminal 1: app server
php artisan queue:work          # Terminal 2: queue worker (lampiran & generate dokumen)
php artisan reverb:start        # Terminal 3: WebSocket (chat & notifikasi)
```

> **Catatan:**
> - Queue worker **wajib** berjalan — upload lampiran, generate Word/PDF laporan, dan job file lain bersifat async.
> - Poppler wajib tersedia di PATH (atau set `PDF*_BINARY` di `.env`) agar lampiran PDF bisa dirender ke dokumen Word.
> - Jika memakai SSO, pastikan SSO Server sudah running dan kredensial OAuth terkonfigurasi.

---

## ⚙️ Konfigurasi

### Environment Variables (.env)

```env
# Application
APP_NAME=SIMPRO
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

# Database (PostgreSQL)
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=db_pengawasan_ptk
DB_USERNAME=postgres
DB_PASSWORD=

# Queue & cache (queue worker WAJIB untuk lampiran & generate dokumen)
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
FILESYSTEM_DISK=local
BROADCAST_CONNECTION=reverb

# SSO (opsional — lihat section Mode SSO)
IS_USING_SSO=false
SSO_CLIENT_ID=
SSO_CLIENT_SECRET=
SSO_BASE_URL=http://localhost:8111
SSO_REDIRECT_URI=http://localhost:8000/auth/callback
SSO_API_SECRET=

# Gateway MediaMTX untuk kamera non-EZVIZ (RTSP -> HLS)
# MEDIAMTX_API_URL dipanggil sisi server (Docker: http://mediamtx:9997)
# MEDIAMTX_HLS_URL dimuat oleh browser (host/domain yang dapat diakses pemirsa)
MEDIAMTX_API_URL=
MEDIAMTX_HLS_URL=

# Poppler — opsional, default executable di PATH
# PDFINFO_BINARY=
# PDFTOPPM_BINARY=
# PDFTOTEXT_BINARY=
# PDFSEPARATE_BINARY=
# PDFUNITE_BINARY=

# Google reCAPTCHA v2 (opsional)
RECAPTCHA_ENABLED=false
RECAPTCHA_SITE_KEY=
RECAPTCHA_SECRET_KEY=

# Laravel Reverb (WebSocket)
REVERB_APP_ID=1001
REVERB_APP_KEY=laravel-reverb-key
REVERB_APP_SECRET=laravel-reverb-secret
REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http

# Mail (reset password & email verification)
MAIL_MAILER=log
MAIL_FROM_ADDRESS="noreply@app.local"
MAIL_FROM_NAME="${APP_NAME}"

# Force HTTPS di balik proxy (production)
FORCE_HTTPS=false
```

### Port Default

- **App (dev):** `8000`
- **Reverb WebSocket:** `8080`
- **MediaMTX API:** `9997`, **HLS:** `8888` (container `mediamtx`)

---

## 🔀 Mode SSO (IS_USING_SSO)

### Mode 1: SSO Enabled (`IS_USING_SSO=true`)

- ✅ Tombol "Login dengan SSO Server" tampil di halaman login
- ✅ OAuth routes aktif (`/auth/sso/redirect`, `/auth/callback`)
- ✅ API sync endpoints aktif (`/api/sso/*`, dilindungi header `X-SSO-Secret`)
- ✅ Auto-sync user, roles & permissions dari SSO Server

### Mode 2: Standalone (`IS_USING_SSO=false`)

- ✅ Hanya local login + register/forgot password/email verification
- ❌ Tombol SSO tersembunyi; route OAuth & `/api/sso/*` tidak terdaftar (404)

### Switching Modes

```bash
# Edit .env lalu bersihkan cache
php artisan config:clear
php artisan route:clear
```

### SSO Sync Endpoints (saat SSO aktif)

| Method | Endpoint | Auth | Deskripsi |
|--------|----------|------|----------|
| GET | `/api/sso/ping` | X-SSO-Secret | Health check |
| POST | `/api/sso/users/sync` | X-SSO-Secret | Sync/update user |
| POST | `/api/sso/users/remove` | X-SSO-Secret | Nonaktifkan user |
| POST | `/api/sso/users/sync-roles` | X-SSO-Secret | Sync user roles |
| GET | `/api/sso/users` | X-SSO-Secret | List all users |
| POST | `/api/sso/roles/sync` | X-SSO-Secret | Sync role |
| POST | `/api/sso/roles/delete` | X-SSO-Secret | Delete role |
| GET | `/api/sso/roles` | X-SSO-Secret | List all roles |
| GET | `/api/sso/permissions` | X-SSO-Secret | List all permissions |

> Kontrak endpoint `/sso` bersama sso-server — perubahan path/payload harus di dua sisi.

---

## 🗄 Database Schema

### Tabel Utama

| Table | Deskripsi |
|-------|-----------|
| `users` | User accounts (role via Spatie, impersonate) |
| `owners` | Perusahaan/owner |
| `data_kapal` | Proyek pembangunan kapal (+ `penandatangan` JSON) |
| `galangan` | Master galangan |
| `cuaca`, `kelembaban` | Master cuaca & kelembaban |
| `kurva_s_work_groups`, `kurva_s_rencana` | Work group & rencana progress Kurva-S |
| `laporan_harian` + anak (`laporan_aktivitas`, `laporan_personel`, `laporan_peralatan`, `laporan_consumable`, `laporan_lampiran`, `laporan_external`) | Laporan harian & entitas terkait |
| `laporan_mingguan` (+ `laporan_mingguan_progress`, `laporan_mingguan_harian`, `laporan_mingguan_lampiran`) | Laporan mingguan |
| `laporan_bulanan` | Laporan bulanan |
| `laporan_nc` (+ `laporan_nc_foto`, `laporan_nc_form`, `laporan_nc_form_item`) | Non Conformance Report |
| `drawing_register`, `project_vendor`, `project_material`, `pengujian`, `rapat` (+ `rapat_file`, `pengujian_file`) | Register data proyek |
| `cctv_configurations`, `cctv_cameras` | Koneksi & kamera CCTV per proyek (kredensial terenkripsi) |
| `chats`, `chat_participants`, `chat_messages` | Chat realtime |
| `notifications` | Notifikasi user |
| `system_configurations` | Key-value config |
| `activity_log` | Audit log (Spatie) |

Katalog dinamis data proyek: `drawing_types`, `drawing_statuses`, `material_categories`, `material_statuses`, `vendor_lingkups`, `pengujian_statuses`, `rapat_jenis`.

---

## 🔐 Permissions & Roles

Konvensi permission: `{entity}_{action}` — single source of truth di `PermissionSeeder`.

| Entity | Contoh Permission |
|--------|-------------------|
| `dashboard` | `dashboard_view` |
| `owners` | `owners_view/create/update/delete/export_excel/export_pdf` |
| `data_kapal` | `data_kapal_*` + `upload_template`, `download_template`, `manage_kurva_s` |
| `proyek_data` | `proyek_data_view/create/update/delete` |
| Katalog | `drawing_types_*`, `drawing_statuses_*`, `material_categories_*`, `material_statuses_*`, `vendor_lingkups_*`, `pengujian_statuses_*`, `rapat_jenis_*` |
| `galangan`, `kelembaban`, `cuaca` | `_view/create/update/delete/export_excel/export_pdf` |
| `cctv` | `cctv_view`, `cctv_update`, `cctv_watch` |
| `laporan` | `laporan_view/show/create/update/delete/download`, `lampiran_preview`, `lampiran_download`, `export_excel`, `export_pdf`, `view_all_data_kapal`, `nc_update` |
| `users` | `users_*` + `users_impersonate` |
| `roles`, `configuration`, `notifications`, `chat` | sesuai konvensi |

### Roles Default

| Role | Permissions |
|------|-------------|
| `super admin` | Semua (bypass via `Gate::before`) |
| `admin` | Semua permission (eksplisit) |
| `user` | Kosong — permission diberikan admin via UI |

### Akun Seed

| Email | Password | Role |
|-------|----------|------|
| superadmin@app.com | password | super admin |
| admin@app.com | password | admin |
| user@app.com | password | user |

---

## 📹 CCTV & MediaMTX

- **EZVIZ (cloud):** satu `cctv_configurations` per data kapal (AppKey + Secret terenkripsi), dipakai bersama banyak `cctv_cameras` (`device_serial` + `channel_no` unik per proyek). Token akun di-cache terenkripsi sesuai expiry; URL live HLS sementara (300 detik) dan token tidak pernah diteruskan ke browser.
- **Non-EZVIZ (RTSP):** kamera menyimpan `stream_url` terenkripsi; gateway MediaMTX menarik stream dan menyajikan HLS ke browser (`hls.js` di-lazy-load).
- Kredensial diisi lewat **Pengaturan → CCTV** per proyek; tombol **Uji Koneksi** menguji input form sebelum disimpan.
- Untuk kamera RTSP, jalankan container `mediamtx` (lihat `docker/mediamtx.yml`) dan set `MEDIAMTX_API_URL`/`MEDIAMTX_HLS_URL` di `.env`.

---

## 💻 Development

### Menjalankan Dev Server

```bash
# Semua sekaligus (server + queue + logs + vite + reverb)
composer dev

# Atau manual per terminal:
php artisan serve --port=8000   # Terminal 1
php artisan queue:listen        # Terminal 2
npm run dev                     # Terminal 3 (Vite HMR)
php artisan reverb:start        # Terminal 4
php artisan pail                # Terminal 5 (logs, opsional)
```

### Useful Commands

```bash
php artisan migrate:fresh --seed   # Reset + seed database
php artisan optimize:clear         # Clear semua cache
php artisan test                   # Run test suite
./vendor/bin/pint                  # Code style fixer
php artisan view:cache             # Verifikasi semua blade compile
php artisan db:seed --class=PermissionSeeder  # Sinkron permission (idempotent)
```

### Testing

```bash
php artisan test                                   # Full suite
php artisan test --filter=CctvTest                 # CCTV
LOG_DEPRECATIONS_CHANNEL=single php artisan test   # Cek deprecation PHP 8.5/Laravel 13
```

---

## 🚀 Production Deployment

Deployment resmi memakai **Docker + GitLab CI/CD** — satu image multi-stage untuk service `app`, `worker`, `reverb`, `scheduler`, ditambah `mediamtx`. Database PostgreSQL eksternal.

Dokumentasi lengkap: [DEPLOYMENT.md](DEPLOYMENT.md)

Ringkasan checklist:

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` HTTPS
- [ ] `.env` produksi di server (`/opt/simpro`), termasuk `MIGRATE_ON_START` bila diperlukan
- [ ] `docker compose build` lalu `docker compose up -d`
- [ ] Supervisor/service untuk `worker`, `reverb`, `scheduler`, `mediamtx` terverifikasi running
- [ ] `db:seed --class=PermissionSeeder` untuk sinkron permission setelah deploy fitur baru

---

## 🔧 Troubleshooting

### Lampiran/dokumen tidak terproses

**Penyebab:** queue worker tidak berjalan.

```bash
php artisan queue:work
# Cek status worker di Pengaturan → Konfigurasi System
```

### Lampiran PDF tidak ter-render ke Word

**Penyebab:** Poppler tidak ditemukan.

```bash
# Pastikan pdfinfo/pdftoppm ada di PATH, atau set eksplisit:
PDFINFO_BINARY=/usr/bin/pdfinfo   # di .env
php artisan config:clear
```

### Chat/notifikasi tidak realtime

**Penyebab:** Reverb server tidak berjalan.

```bash
php artisan reverb:start --debug
```

### SSO login tidak muncul / route SSO 404

**Penyebab:** `IS_USING_SSO=false` atau config cache.

```bash
IS_USING_SSO=true  # di .env
php artisan config:clear && php artisan route:clear
```

### Kamera RTSP tidak tayang

**Penyebab:** `MEDIAMTX_API_URL`/`MEDIAMTX_HLS_URL` belum di-set atau container `mediamtx` tidak jalan.

### Token EZVIZ gagal autentikasi

Verifikasi AppKey/Secret di **Pengaturan → CCTV → Uji Koneksi**. Di lingkungan lokal pastikan `curl.cainfo`/`openssl.cafile` menunjuk bundle CA valid (error cURL 77 = masalah sertifikat, bukan kredensial).

---

## 📚 Dokumentasi Terkait

- [DEPLOYMENT.md](DEPLOYMENT.md) — Docker & GitLab CI/CD deployment
- [AGENTS.md](AGENTS.md) — catatan teknis proyek & konvensi internal

---

## 📄 Lisensi

MIT License

---

## 🤝 Kontributor

Developed by PT. Biro Klasifikasi Indonesia Development Team

---

**Built with:** [Laravel](https://laravel.com) • [Livewire](https://livewire.laravel.com) • [Spatie Permission](https://spatie.be/docs/laravel-permission) • [TailwindCSS](https://tailwindcss.com) • [Alpine.js](https://alpinejs.dev) • [Laravel Reverb](https://reverb.laravel.com) • [MediaMTX](https://mediamtx.org)
