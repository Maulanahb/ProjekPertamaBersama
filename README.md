# PT MAS Supply (FoodFlow Vol 2)

Sistem ERP Distribusi Bahan Makanan & Frozen Food Rumah Sakit berbasis web untuk **PT MAS Supply**. Aplikasi ini menyatukan Portal Rumah Sakit (input PO multi-format berbantuan AI dengan *crosscheck* 2 langkah), operasional Admin & Gudang dengan isolasi harga ketat, cetak Nota Kirim & Invoice Bulanan PDF, serta Dashboard Margin & Analitik BI.

---

## Ringkasan Peran (3 Role Aktif)

| Role | Hak Akses Utama | Batasan Isolasi |
|---|---|---|
| **Admin** (`admin`) | Penuh: master RS & harga kontrak, katalog SKU (`selling_price` & `standard_price`), PO vendor, review/approve Intake PO RS, pesanan suplai, invoice bulanan, biaya operasional, Dashboard Margin BI, manajemen akun & 2FA | Tidak ada (akses penuh operasional & finansial) |
| **Gudang** (`gudang`) | Stok & katalog bahan, penerimaan fisik PO vendor (`material-receipts`), kartu stok & penyesuaian opname, pemenuhan pengiriman (`supply-orders`), laporan & ekspor stok | **Bebas harga beli** (`standard_price`/`unit_price` disembunyikan di Inertia props, cetak/PDF, & ekspor); tidak dapat mengimpor CSV master bahan |
| **Customer / Portal RS** (`customer`) | Dashboard RS, kirim PO (katalog atau unggah Foto/PDF/Excel/CSV/teks WA), crosscheck & revisi draft PO, riwayat pengiriman & unduh Nota PDF, daftar harga kontrak, unduh Invoice Bulanan PDF | Terikat ketat pada `customer_id` + status aktif user & RS; **bebas `cost_price`** dan terisolasi dari data RS lain |

---

## Fitur Utama

1. **AI PO Multi-Format & Crosscheck 2 Langkah**: Unggah PO rumah sakit dalam format foto, PDF (`GeminiOrderParser` dengan failover model), Excel/CSV (`SpreadsheetOrderParser`), atau teks WhatsApp (`LocalTextOrderParser`). Sistem memetakan alias SKU & harga kontrak per RS, lalu menyajikan layar split-screen revisi draft sebelum dikirim ke Admin PT MAS.
2. **Review Intake & Manajemen Pesanan Suplai**: Admin meninjau item, menyesuaikan kuantitas/SKU/catatan, menyetujui menjadi `SupplyOrder`, mengonfirmasi pengiriman, dan mencetak **Nota Kirim PDF**.
3. **Pengadaan Vendor, Penerimaan Fisik & Kartu Stok**: PO ke vendor/pasar, pemeriksaan barang tiba (`Baik`/`Rusak`/`Kedaluwarsa`/`Tidak Sesuai`) yang dikunci transaksi (`lockForUpdate`), dan kartu mutasi stok (`IN`/`OUT`/`ADJUSTMENT`).
4. **Invoice Bulanan & Dashboard Margin BI**: Rekap otomatis seluruh pesanan `delivered` per RS per periode bulanan, pelacakan pelunasan idempoten, pencatatan biaya operasional, dan 4 grafik analitik BI (tren harga pasar vs kontrak, margin per RS, top SKU, dan rasio retur/kondisi penerimaan).
5. **REST API v1 & Keamanan**: Endpoint Sanctum (`/api/v1/login`, `/logout`, `/ingredients`, `/supply-orders` + `Idempotency-Key`), 2FA TOTP & anti-replay recovery code, Google OAuth, `EnsureUserIsActive`, `UserSessionRevocationService`, netralisasi CSV Formula Injection, dan security headers (`COOP`/`CORP`).

---

## Tech Stack

- **Backend**: Laravel 13 (PHP 8.4), Laravel Sanctum 4, Laravel Socialite 5, DomPDF 3
- **Frontend SPA**: Inertia.js v3, React 19, TypeScript, Tailwind CSS v3, Radix UI, Lucide Icons, Chart.js 4, Vite 8
- **Cetak & PDF**: Blade + DomPDF / Alpine.js (`window.print()`)
- **Database**: SQLite (default pengembangan lokal & PHPUnit) / PostgreSQL 16+ (produksi)
- **Pengujian & Linter**: PHPUnit 12.5, Playwright (`pytest`), Laravel Pint, TypeScript `tsc --noEmit`

---

## Quick Start Lokal

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed --seeder=PtMasDemoSeeder
npm run build
php artisan serve
```

> Untuk mengaktifkan ekstraksi PO otomatis dari Foto & PDF, isi `GEMINI_API_KEY` dan `GEMINI_MODEL=gemini-flash-lite-latest` di `.env` lokal. Detail lengkap tersedia di [docs/development/setup.md](docs/development/setup.md).

### Akun Demo Lokal (`PtMasDemoSeeder`, Password: `password123`)

| Role | Email | Dashboard |
|---|---|---|
| Admin PT MAS | `admin@ptmas.test` | `/dashboard` (`/admin/dashboard`) |
| Staf Gudang | `gudang@ptmas.test` | `/dashboard` (`/gudang/dashboard`) |
| RSUD Dr. Saiful Anwar Malang | `customer@rsmalang.test` | `/portal/dashboard` |
| RSUD Bangil Pasuruan | `customer@rspasuruan.test` | `/portal/dashboard` |

> `PtMasDemoSeeder` otomatis diblokir di environment `production` kecuali `PTMAS_ALLOW_DEMO_SEED=true` disetel eksplisit.

---

## Perintah Verifikasi

```bash
php vendor/bin/pint --dirty --format agent
npm run typecheck
npm run build
php artisan test --compact
```

---

## Indeks Dokumentasi

- **Produk & Alur Bisnis**:
  - [PRD PT MAS Supply](docs/product/prd.md) *(dikelola oleh PM)*
  - [Alur Operasional & Use Cases](docs/product/workflows.md)
- **Arsitektur & Keamanan**:
  - [Gambaran Arsitektur & Pipeline AI](docs/architecture/overview.md)
  - [Skema & Kamus Basis Data](docs/architecture/database.md)
  - [Keamanan, Autentikasi & Isolasi 3 Role](docs/architecture/security.md)
- **API & Desain UI**:
  - [Spesifikasi OpenAPI 3.0](docs/api/openapi.yaml)
  - [Sistem Desain UI](DESIGN.md)
- **Pengembangan, Pengujian & Operasi**:
  - [Panduan Setup Lokal](docs/development/setup.md)
  - [Panduan Kolaborasi & Git Tim](docs/development/contributing.md)
  - [Strategi Pengujian & QA](docs/quality/testing.md)
  - [Kesiapan Operasional & Produksi](docs/operations/readiness.md)
