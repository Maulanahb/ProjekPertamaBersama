# PT MAS Supply (FoodFlow Vol 2)

Sistem ERP Distribusi Bahan Makanan & Frozen Food Rumah Sakit berbasis web untuk **PT MAS Supply**. Aplikasi ini menyatukan Portal Rumah Sakit (input PO multi-format berbantuan AI dengan *crosscheck* 2 langkah dan katalog harga jual hanya baca), operasional Admin & Gudang dengan isolasi harga ketat, cetak Nota Kirim & Invoice Bulanan PDF, serta Dashboard Margin & Analitik BI.

> Lihat [riwayat rilis dan pembaruan R4](CHANGELOG.md).

---

## Ringkasan Peran (3 Role Aktif)

| Role | Hak Akses Utama | Batasan Isolasi |
|---|---|---|
| **Admin** (`admin`) | Master RS, periode harga umum dan khusus RS, ekspor PDF/XLSX/CSV, harga beli, PO vendor, persetujuan PO, nota, invoice, biaya operasional, analisis margin dan akun | Konfirmasi fisik penerimaan mengikuti alur Gudang |
| **Gudang** (`gudang`) | Stok & katalog bahan, penerimaan fisik PO vendor (`material-receipts`), kartu stok & penyesuaian opname, pemenuhan pengiriman (`supply-orders`), laporan & ekspor stok | **Bebas harga beli** (`standard_price`/`unit_price` disembunyikan di Inertia props, cetak/PDF, & ekspor); tidak dapat mengimpor CSV master bahan |
| **Customer / Portal RS** (`customer`) | Melihat harga kontrak, mengirim PO, memeriksa dan merevisi draf, memantau pengiriman, mengunduh nota dan invoice | Hanya data RS sendiri, tanpa harga beli atau margin. Akun dan RS harus aktif |

---

## Fitur Utama

1. **Intake PO.** Unggah foto, PDF, XLSX atau CSV, atau tempel teks WhatsApp. RS memeriksa pesanan dari Portal sebelum Admin meninjau barang, satuan dan jumlah.
2. **Harga dan nomor dokumen.** Harga mengikuti periode umum atau kontrak khusus RS pada tanggal PO. Untuk RS berkode, nomor PO dan nota memiliki urutan bulanan masing-masing. Admin mencatat satu peruntukan per pesanan.
3. **Pengiriman.** Persetujuan Admin menghasilkan draf nota. Jadwal kirim menentukan kebutuhan belanja. Petugas memeriksa berat aktual sebelum menandai terkirim. Nota final memakai harga kontrak yang tersimpan.
4. **Pengadaan dan stok.** Admin mencatat pembelian. Gudang memeriksa kondisi barang dan mengonfirmasi penerimaan fisik. Hanya jumlah layak yang menambah saldo.
5. **Invoice dan analisis.** Rekap nota final yang layak per RS dan bulan realisasi. Admin memeriksa pelunasan, biaya operasional, omzet, estimasi HPP dan margin.
6. **REST API v1.** Katalog bahan tersedia melalui Sanctum (`GET /api/v1/ingredients`) dengan kemampuan `ingredients:read`.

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

> Atur `GEMINI_API_KEY` untuk membaca foto, teks dan PDF. OrcaRouter dapat menjadi cadangan untuk teks dan gambar. Lihat [konfigurasi dan syarat pengalihan](docs/development/setup.md).

Untuk instalasi lama, tetapkan `PTMAS_SUPER_ADMIN_EMAIL` ke email admin aktif milik pemilik sebelum migrasi. Tanpa nilai ini, migrasi hanya memilih pemilik jika tepat satu kandidat aktif memenuhi syarat.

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

- **Rilis & Perubahan**:
  - [Catatan Rilis (CHANGELOG.md)](CHANGELOG.md)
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
