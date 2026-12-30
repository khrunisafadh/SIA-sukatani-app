# SIA Sukatani — Sistem Informasi Administrasi RT 01/RW 08

Aplikasi web **Sistem Informasi Administrasi (SIA) RT 01/RW 08 Kelurahan Sukatani, Kecamatan Tapos, Kota Depok** yang dirancang untuk mendigitalisasi pengelolaan data kependudukan, pengajuan dan penerbitan surat administrasi, pelaporan warga pindah/datang, transparansi kas RT, serta pencatatan *audit trail* berbasis peran (*Role-Based Access Control / RBAC*).

- **URL Produksi:** https://sia-sukatani-app.vercel.app/
- **Repositori GitHub:** https://github.com/khrunisafadh/SIA-sukatani-app

---

## Fitur Utama

1. **Halaman Utama (*Landing Page*) & Transparansi Kas Publik**
   - Informasi layanan administrasi RT, alur pengajuan surat, panduan persyaratan, FAQ, dan ringkasan serta grafik arus kas RT yang tersinkronisasi *real-time* dengan modul Bendahara.
2. **Autentikasi & Hak Akses Berbasis Peran (RBAC)**
   - Mendukung empat peran: **Ketua RT**, **Sekretaris RT**, **Bendahara RT**, dan **Warga**.
   - Dilengkapi *rate limiting* (maksimal 5 kali gagal login), *hash* kata sandi Bcrypt, wajib ganti kata sandi saat login pertama, dan penolakan akses lintas peran (`403 Forbidden`).
3. **Manajemen Data Warga**
   - Pengelolaan data warga (CRUD), pencarian, filter status hunian, penyamaran (*masking*) NIK & Nomor KK secara bawaan, serta pengecekan keunikan NIK secara langsung (`GET /admin/warga/check-nik`).
4. **Pengajuan, Verifikasi, Pengesahan, & PDF Surat**
   - Mendukung 6 jenis surat (Surat Keterangan Kematian, Surat Keterangan Tempat Tinggal, Surat Keterangan, Surat Pernyataan Belum Menikah, Surat Pernyataan Tidak Bekerja, dan Surat Pernyataan Tidak Mampu).
   - Penerbitan nomor surat resmi (khusus surat keterangan) dan pembuatan dokumen PDF A4 otomatis (`LetterPdfService`), pencatatan pengesahan fisik RT/RW, serta konfirmasi WhatsApp gratis melalui tautan `wa.me` (*pre-filled message*).
5. **Pelaporan Warga Pindah / Datang (Mutasi)**
   - Pelaporan mandiri oleh warga beserta unggahan dokumen KTP/KK, pelacakan status *real-time* (WIB), pratinjau dokumen, verifikasi tiga *checklist* oleh pengurus, permintaan revisi, serta sinkronisasi otomatis ke data warga dan status unit rumah saat disetujui.
6. **Manajemen Kas RT (Bendahara)**
   - Terisolasi khusus untuk peran Bendahara (*separation of duties*), mencakup pencatatan pemasukan/pengeluaran, filter periode, grafik arus kas bulanan, dan pembaruan otomatis ke halaman publik.
7. **Audit Trail (*Read-Only*)**
   - Pencatatan riwayat aktivitas penting sistem khusus Ketua RT, dilengkapi penyamaran alamat IP, validasi integritas *hash* SHA-256, serta ekspor laporan CSV dan PDF.

---

## Teknologi yang Digunakan

| Lapisan | Teknologi & Versi | Keterangan |
| :--- | :--- | :--- |
| **Backend** | Laravel 13, PHP 8.4 | Logika bisnis, autentikasi, RBAC, migrasi, *audit logging* |
| **Frontend** | React 18.3, Inertia.js v2, Tailwind CSS 3.4, Vite 8 | Antarmuka SPA responsif desktop & seluler |
| **Basis Data** | TiDB Cloud Serverless (kompatibel MySQL 8.0) | Basis data relasional produksi dengan koneksi terenkripsi TLS/SSL |
| **Hosting & Deployment** | Vercel Serverless (`vercel-php@0.8.0`) | *Continuous Deployment* otomatis dari cabang `main` |
| **Layanan Pendukung** | DomPDF (`LetterPdfService`), WhatsApp (`wa.me` / siap Fonnte) | Pembuatan dokumen surat PDF A4 dan konfirmasi layanan |
| **Pengujian** | PHPUnit 12 | *Feature Testing* dan *Black Box Testing* (147 *test* lulus) |
| **Desain UI/UX** | Figma | Perancangan *wireframe* dan *mockup* antarmuka |

---

## Cara Instalasi dan Menjalankan Secara Lokal

### Prasyarat
- PHP `>= 8.3` (disarankan PHP `8.4` / Laravel Herd)
- Composer `>= 2.x`
- Node.js `>= 20.x` dan NPM
- MySQL / TiDB Cloud Serverless (atau SQLite untuk pengujian cepat)

### Langkah Instalasi

1. **Kloning repositori:**
   ```bash
   git clone https://github.com/khrunisafadh/SIA-sukatani-app.git
   cd SIA-sukatani-app
   ```

2. **Pasang dependensi backend dan frontend:**
   ```bash
   composer install
   npm install
   ```

3. **Salin berkas contoh variabel lingkungan dan buat kunci aplikasi:**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Konfigurasi basis data** pada berkas `.env` (lihat bagian contoh variabel lingkungan di bawah), lalu jalankan migrasi dan pengisian data awal (*seeder*):
   ```bash
   php artisan migrate --seed
   ```

5. **Kompilasi aset frontend dan jalankan server lokal:**
   ```bash
   npm run build
   php artisan serve
   ```
   Akses aplikasi melalui peramban pada `http://127.0.0.1:8000`.

---

## Contoh Variabel Lingkungan (`.env.example`)

> **Keamanan:** Berkas `.env` dan kredensial/API key **tidak pernah diunggah** ke repositori (dikecualikan melalui `.gitignore`). Gunakan `.env.example` sebagai acuan konfigurasi lokal maupun *Environment Variables* pada Vercel.

```dotenv
APP_NAME="SIA Sukatani"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8000

# Basis Data (MySQL lokal atau TiDB Cloud Serverless)
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sukatani_app
DB_USERNAME=root
DB_PASSWORD=
# Aktifkan baris berikut jika menggunakan TiDB Cloud Serverless (wajib TLS/SSL):
# MYSQL_ATTR_SSL_CA=true

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database

# Notifikasi WhatsApp (default: mode simulasi + tautan gratis wa.me)
WHATSAPP_NOTIFICATIONS_ENABLED=true
WHATSAPP_DRIVER=dummy
WHATSAPP_API_TOKEN=
WHATSAPP_API_ENDPOINT=https://api.fonnte.com/send
```

---

## Pengujian Otomatis & Black Box

Pengujian menggunakan basis data terisolasi SQLite `:memory:` (`phpunit.xml`) sehingga aman dijalankan tanpa memengaruhi data produksi:

```bash
# Menjalankan 32 skenario Black Box sesuai laporan (BB-01 s.d. BB-32)
php artisan test tests/Feature/BlackBoxPdfScenarioTest.php

# Menjalankan seluruh rangkaian pengujian (147 test)
php artisan test
```

---

## Anggota Tim (Kelompok 6)

Proyek Capstone — Program Studi S1 Sistem Informasi, Fakultas Ilmu Komputer, **Universitas Pembangunan Nasional Veteran Jakarta** (2026).  
**Dosen Pengampu:** Ade Hikma Tiana, S.Kom., M.Kom.

| Nama | NIM | Peran | Kontribusi Utama |
| :--- | :--- | :--- | :--- |
| **Khoirunnisa Fadilah** | 2310512061 | Project Coordinator & Full-Stack Developer | Pengelolaan repositori & integrasi sistem, *Landing Page*, RBAC, Modul Data Warga, Portal Warga, Modul Kas Bendahara, dan *deployment* (Vercel & TiDB Cloud) |
| **Aliya Zafira** | 2310512077 | System Analyst & Module Developer | Modul Pengajuan & Pengelolaan Surat, PDF Surat, Kelola Akun & Peran, serta penyusunan WBS, jadwal, dan PRD |
| **Ghita Cahya Ramadhanti** | 2310512078 | System Analyst & Module Developer | Modul Pelaporan & Verifikasi Pindah/Datang, Audit Trail, serta rancangan arsitektur sistem, ERD, dan Baseline Project |
