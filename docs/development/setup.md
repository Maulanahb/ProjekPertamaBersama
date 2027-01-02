# Panduan Setup Pengembangan Lokal — PT MAS Supply

Panduan ini menyiapkan lingkungan lokal yang seragam bagi seluruh pengembang **PT MAS Supply (FoodFlow Vol 2)** pada Windows (Laragon/PowerShell), macOS, maupun Linux.

Lihat [fitur aplikasi](../../README.md) dan [riwayat rilis](../../CHANGELOG.md) sebelum menyiapkan lingkungan lokal.

---

## 1. Prasyarat Sistem

- **PHP**: `8.4` (ekstensi aktif: `pdo_sqlite`, `pdo_pgsql`, `mbstring`, `xml`, `ctype`, `fileinfo`, `bcmath`, `intl`, `zip`)
- **Composer**: `2.x`
- **Node.js & npm**: Node `20+ LTS`
- **Git**: `2.40+`
- **Opsional**:
  - PostgreSQL `16+` (jika ingin menguji langsung dengan PostgreSQL lokal selain SQLite default)
  - Python `3.11+` + `pytest` + `playwright` (jika menjalankan pengujian E2E browser)

---

## 2. Clone & Konfigurasi Remote Resmi

```bash
git clone https://github.com/Maulanahb/ProjekPertamaBersama.git pt-mas-supply
cd pt-mas-supply
```

Jika repositori lokal memiliki lebih dari satu remote, pastikan remote proyek PT MAS Supply mengarah ke `Maulanahb/ProjekPertamaBersama`:

```bash
git remote -v
```

> Jangan pernah melakukan push perubahan PT MAS Supply ke remote repositori lain di luar `Maulanahb/ProjekPertamaBersama`.

---

## 3. Instalasi Dependensi & Konfigurasi `.env`

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

### Template Environment (Local vs Develop vs Production)

| Lingkungan | Template | Tujuan |
| --- | --- | --- |
| Local | [`.env.example`](../../.env.example) | Pengembangan harian di laptop (SQLite, HTTP) |
| Develop / Demo AWS | [`deploy/env/develop.env.example`](../../deploy/env/develop.env.example) | Server demo/staging AWS (`APP_ENV=staging`, `APP_DEBUG=false`, PostgreSQL 16, HTTPS) |
| Production AWS | [`deploy/env/production.env.example`](../../deploy/env/production.env.example) | Server resmi PT MAS Supply (`APP_ENV=production`, `DB_SSLMODE=require`, HSTS aktif) |

### Konfigurasi Database Lokal

Secara default [`.env.example`](../../.env.example) menggunakan **SQLite** agar langsung jalan tanpa server DB tambahan:

```env
DB_CONNECTION=sqlite
SESSION_SECURE_COOKIE=false
```

Buat berkas SQLite kosong sebelum migrasi:

```powershell
# PowerShell (Windows)
New-Item -ItemType File -Path database\database.sqlite -Force
```

```bash
# macOS / Linux / Git Bash
touch database/database.sqlite
```

Jika ingin menggunakan **PostgreSQL lokal**, ubah blok DB pada `.env` (jangan pernah memasukkan kredensial produksi/cloud nyata ke dokumen atau Git):

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=ptmas_supply
DB_USERNAME=YOUR_LOCAL_PG_USER
DB_PASSWORD=YOUR_LOCAL_PG_PASSWORD
```

### Konfigurasi AI PO Parser (Gemini Flash Lite / OrcaRouter — Opsional)

Tanpa `GEMINI_API_KEY`, aplikasi tetap berjalan normal (input katalog, Excel/CSV, teks WA, dan preview dokumen split-screen aktif). Untuk mengaktifkan ekstraksi otomatis dari **Foto & PDF PO**, buat API key di Google AI Studio lalu isi di `.env` lokal:

```env
AI_PROVIDER=gemini
GEMINI_API_KEY=YOUR_GEMINI_API_KEY
GEMINI_MODEL=gemini-flash-lite-latest
```

Untuk membandingkan ekstraksi PO **teks & gambar** memakai DeepSeek V4.1 Flash Free di OrcaRouter (`OpenAI-compatible`, tidak mendukung PDF biner), ganti `AI_PROVIDER=orcarouter` dan isi key lokal:

```env
AI_PROVIDER=orcarouter
ORCAROUTER_API_KEY=YOUR_ORCAROUTER_API_KEY
ORCAROUTER_BASE_URL=https://api.orcarouter.ai/v1
ORCAROUTER_MODEL=deepseek/deepseek-v4.1-flash-1214-free
```

**OrcaRouter sebagai cadangan.** Pertahankan `AI_PROVIDER=gemini` dan isi `ORCAROUTER_API_KEY` serta `ORCAROUTER_BASE_URL` HTTPS. Teks dan gambar PO dapat dialihkan jika kunci Gemini kosong, koneksi gagal atau model yang dicoba berakhir dengan HTTP 404, 429, 500, 502, 503 atau 504. Respons 400, 401, 403 atau hasil JSON yang tidak valid tidak memicu perpindahan. PDF biner tetap menggunakan Gemini, pembacaan teks lokal atau pemeriksaan manual.

### Konfigurasi Google OAuth (Opsional)

```env
GOOGLE_CLIENT_ID=YOUR_GOOGLE_CLIENT_ID
GOOGLE_CLIENT_SECRET=YOUR_GOOGLE_CLIENT_SECRET
GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"
```

---

## 4. Migrasi & Seed Data Demo PT MAS Supply

Gunakan basis data lokal khusus demo yang masih kosong. Pada PostgreSQL, jalankan seluruh migrasi sesuai urutan bawaan Laravel. Relasi ke pelanggan dan produk dibuat setelah tabel induknya tersedia.

```bash
php artisan migrate --seed --seeder=PtMasDemoSeeder --no-interaction
```

`PtMasDemoSeeder` bersifat idempoten dan menyiapkan 4 rumah sakit klien, katalog bahan, harga kontrak & alias, contoh intake/supply order, serta 4 akun uji (password seluruhnya: `password123`):

| Role | Email | Keterangan |
|---|---|---|
| Admin | `admin@ptmas.test` | Akses penuh ERP & Margin BI |
| Gudang | `gudang@ptmas.test` | Stok, penerimaan fisik, pemenuhan kirim (bebas harga beli) |
| Customer (RS) | `customer@rsmalang.test` | Portal RSUD Dr. Saiful Anwar Malang |
| Customer (RS) | `customer@rspasuruan.test` | Portal RSUD Bangil Pasuruan |

Untuk database lokal yang sudah memiliki Admin aktif, isi `PTMAS_SUPER_ADMIN_EMAIL` dengan email pemilik sebelum menjalankan migrasi. Jika terdapat beberapa admin aktif, migrasi tidak memilih salah satunya tanpa email yang cocok. Jalankan `php artisan migrate` lalu `php artisan db:seed --class=HerminaPilotSeeder`. Jangan jalankan ulang seeder umum pada database bersama karena sandi dan stok demo lama bisa berubah.

Deploy cabang `develop` menjalankan `HerminaPilotSeeder` sekali setelah tahap pemeriksaan kesehatan (penanda `storage/app/hermina-pilot-v1.seeded`). Seeder ini menolak berjalan di luar `local`, `testing`, atau `staging` (tidak dijalankan di `main`/produksi). Empat pesanan selesai memakai kontrak RS masing-masing. Jika RS belum punya periode, seeder menambahkan satu bahan contoh per RS untuk Desember 2026. Stok berkurang sesuai realisasi. Pesanan yang sudah ada dilewati berdasarkan referensi DEMO-HERMINA. Admin dapat mengatur sandi akun baru di Kelola Akun.

Untuk melengkapi data demo lintas 4 peran (PO tinjau, Belanja & Packing, Nota, Invoice lintas status, Dashboard Pemilik, Gudang, Portal RS, serta riwayat Harga Beli & acuan Harga Jual) secara non-destruktif dan idempoten di lingkungan `local`, `testing`, atau `staging` (terblokir di `production`), jalankan `php artisan db:seed --class=PtMasDemoSupplementSeeder`. Pada deploy `develop` pertama pasca rilis pembersihan transaksi latihan (penanda `storage/app/develop-demo-refresh-v1.seeded`), [`deploy/scripts/deploy.sh`](../../deploy/scripts/deploy.sh) menjalankan `RefreshDevelopDemoSeeder` dengan `PTMAS_REFRESH_DEVELOP_DEMO=develop` (terblokir di `production`, non-`pgsql`, maupun nama DB non-`dev`/`develop`/`staging`): mencadangkan tabel transaksi terkompresi ke disk privat `storage/app/private/demo-backups/`, mengganti transaksi latihan lama sambil mempertahankan seluruh akun, master bahan/RS, periode harga lama, serta PO/nota/invoice/penerimaan yang berasal dari Excel/CSV RS, melengkapi periode harga terbit bulan berjalan dan satu bulan sebelumnya, lalu menjalankan `PtMasDemoSupplementSeeder`.

> Catatan keamanan: `PtMasDemoSeeder` otomatis menolak berjalan saat `APP_ENV=production` kecuali `PTMAS_ALLOW_DEMO_SEED=true` ditetapkan secara eksplisit.

Jalankan `php artisan ptmas:seed-dummy-admin` untuk membuat Admin Operasional lokal (`admin.ops@ptmas.test`). Atur `PTMAS_DUMMY_ADMIN_PASSWORD` atau gunakan sandi acak yang ditampilkan sekali saat akun dibuat.

Untuk menyiapkan atau menyinkronkan akun login Portal RS bagi 4 RS Hermina aktif (`customer@htkp.test`, `customer@hkpn.test`, `customer@hpsn.test`, `customer@hbbd.test`) tanpa menyentuh transaksi atau RS non-Hermina, jalankan `php artisan db:seed --class=HerminaCustomerLoginSeeder` (tetapkan `PTMAS_DUMMY_CUSTOMER_PASSWORD` minimal 12 karakter bila ingin memakai sandi tertentu; bila dikosongkan, sistem membuat sandi acak 20 karakter terpisah per akun secara internal tanpa mencetak plaintext sandi ke terminal/log; ditolak otomatis di luar `local`/`testing`/`staging`).

Untuk menyiapkan akun dummy Super Admin (`Pak Iwan`, default `pakiwan@ptmas.test`) secara idempoten di lingkungan lokal/dev/staging tanpa menjalankan seeder demo penuh, jalankan `php artisan ptmas:seed-dummy-super-admin` (opsional set `PTMAS_DUMMY_OWNER_PASSWORD` atau `--password=...`, atau biarkan sistem membuat sandi acak 20 karakter sekali tampil; ditolak otomatis saat `APP_ENV=production`). Nama, email, dan sandi akun ini dapat diganti kapan saja melalui `/profile`.

Untuk menguji menu khusus pemilik **Harga Beli** (`/admin/purchase-prices`: grafik tren + MA 7 hari per bahan, tab Belanja harian, koreksi catatan pasar, dan acuan kontrak di **Harga Jual**) di lingkungan lokal saja setelah `PtMasDemoSeeder`, jalankan `php artisan db:seed --class=PurchasePriceLocalSeeder` (idempoten lintas hari, ditolak otomatis di luar `local`/`testing`, tidak mengubah stok maupun harga master bahan).

> Peringatan: `PurchasePriceLocalSeeder` membuat **17 nota pembelian terkonfirmasi contoh** (`RC-LOCAL-PP-*`) dan **6 catatan pasar manual** (`[Seed Lokal]`), sehingga data contoh ini akan ikut tampil pada Riwayat Pembelian dan laporan pembelian lokal. Setelah selesai menguji, bersihkan dengan `php artisan ptmas:clean-local-purchase-prices` (hanya menghapus data `RC-LOCAL-PP-*` dan `[Seed Lokal]%` yang tidak dirujuk koreksi nyata pengguna; ditolak di luar `local`/`testing`).

---

## 5. Menjalankan Aplikasi & Build Frontend

Mode pengembangan (hot reload Vite + Laravel server):

```bash
# Terminal 1
php artisan serve

# Terminal 2
npm run dev
```

Atau jalankan build aset produksi terlebih dahulu:

```bash
npm run build
php artisan serve
```

### Queue Worker & Scheduler Lokal (Opsional saat menguji ekspor/impor antrean)

```bash
php artisan queue:work --tries=3 --timeout=60
php artisan schedule:list
```

---

## 6. Verifikasi Instalasi

Pastikan seluruh pemeriksaan dasar lulus sebelum mulai mengembangkan fitur:

```bash
php vendor/bin/pint --dirty --format agent
npm run typecheck
npm run build
php artisan test --compact
```

---

## 7. Masalah Umum & Solusi Cepat

- **"Unable to locate file in Vite manifest"**: jalankan `npm run build` atau nyalakan `npm run dev`.
- **Session / CSRF 419 di lokal HTTP**: pastikan `SESSION_SECURE_COOKIE=false` dan `APP_URL=http://localhost:8000` (sesuai URL yang dibuka di browser), lalu jalankan `php artisan optimize:clear`.
- **Ekstraksi Foto/PDF menampilkan info manual fallback**: periksa apakah `GEMINI_API_KEY` terisi valid di `.env` lokal dan jalankan `php artisan config:clear`.
- **Login & navigasi lokal terasa lambat (Windows/Laragon)**:
  - Aktifkan ekstensi PHP **OPcache** di `php.ini` (`zend_extension=opcache`, `opcache.enable=1`, `opcache.enable_cli=0`, `opcache.validate_timestamps=1`), lalu restart server lokal.
  - Buka `http://127.0.0.1:8000` (bukan `http://localhost:8000`) untuk menghindari jeda fallback IPv6 `::1` Windows (~300 ms per request).
  - Saat demo/testing tanpa edit React, matikan `npm run dev` (pastikan berkas `public/hot` terhapus) dan pakai hasil `npm run build`.
  - Biarkan `INERTIA_DEVTOOLS_ENABLED=false` (default); aktifkan hanya saat perlu debugging props Inertia.
