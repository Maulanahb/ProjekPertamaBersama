---
name: ptmas-supply-dev
description: Panduan dan SOP alur kerja pengembangan fitur, isolasi 3 role PT MAS Supply, pipeline AI PO multi-format, pengujian otomatis, keamanan, dan manajemen Git untuk tim FoodFlow Vol 2 (Maul/Maulanahb, Zaki, Syafrida, Mutiara, Yola). Gunakan saat anggota tim mulai mengoding, membuat fitur/bugfix, menulis test, review PR, atau mempersiapkan commit & push.
---

# Skill: PT MAS Supply (FoodFlow Vol 2) Development Workflow

Skill ini memandu asisten AI untuk mendampingi tim **FoodFlow Vol 2 — PT MAS Supply** (Sistem Supplier Bahan Makanan & Frozen Food Rumah Sakit) mengembangkan fitur secara presisi, aman, terisolasi per role, dan sesuai standar Laravel 13 + Inertia v3 + React 19 + TypeScript.

---

## 1. Tim FoodFlow Vol 2 & Pembagian Peran

Mengacu pada Notion Hub **FoodFlow Vol 2** (`Requirement 2 / 18 Des 2026`), kenali anggota tim dan arahkan tugas ke area yang tepat:

- **Maulana (`Maulanahb`) & Rachmad Zaki Setyawan (`Zaki`) — Fullstack**
  - Fokus: Arsitektur inti Laravel 13 + Inertia v3 + React 19 + TS, pipeline AI PO multi-format (`GeminiOrderParser`, `SpreadsheetOrderParser`, `OrderItemMatcherService`), analitik BI & margin (`MarginAnalyticsService`), billing bulanan (`MonthlyInvoiceService`), keamanan & hardening auth/2FA/API, serta code review & merge PR.
- **Syafrida Ade (`Syafrida`) — Database Engine & Dokumenter**
  - Fokus: Desain skema PostgreSQL/SQLite, migrasi, indeks komposit, integritas relasi & constraints, serta dokumentasi sistem/arsitektur.
- **Mutiara Inayah Maylafaiza (`Mutiara`) — Quality Assurance & Dokumenter**
  - Fokus: Skenario uji fungsional & keamanan, PHPUnit Feature/Unit tests, E2E/UAT, bug tracker, dan dokumentasi pengujian.
- **Yola Aida (`Yola`) — Frontend**
  - Fokus: Komponen UI React 19 + TypeScript + Tailwind CSS v3 (`resources/js/Pages/`, `resources/js/Components/`), Portal Rumah Sakit, UX responsif, dan konsistensi desain bebas emoji.

---

## 2. Invarian Keamanan & Isolasi 3 Role (WAJIB DIJAGA)

Sistem PT MAS Supply hanya menggunakan **3 role aktif** (`App\Enums\UserRole`):

1. **`admin` (Admin PT MAS / Pak Iwan)**:
   - Akses penuh: kelola staf/akun, rumah sakit & harga kontrak (`customer_item_prices`), katalog bahan (`selling_price` & `standard_price`), PO vendor, review & approve intake PO RS, manajemen pengiriman, tagihan bulanan, biaya operasional, dan Dashboard Margin BI.
2. **`gudang` (Tim Gudang)**:
   - Akses operasional stok & penerimaan fisik (`ingredients`, `material-receipts`, `stock-cards`, pemenuhan `supply-orders`).
   - **INVARIAN KERAS**: Gudang **DILARANG** melihat harga beli pasar (`standard_price`, `unit_price`, total nilai beli PO) di Inertia props, ekspor CSV/Excel/Queue, maupun tampilan cetak/PDF (`MaterialReceiptController`, `ReportController`, `ExportController`, `ExportDataJob`).
   - Impor CSV master bahan (`ingredients.import` & `ProcessIngredientImport`) **khusus Admin**.
3. **`customer` (Portal Rumah Sakit)**:
   - Terikat ketat ke `users.customer_id` dan status aktif user + customer (`EnsureUserIsActive` + isolasi portal).
   - **INVARIAN KERAS**: Hanya boleh melihat/mengubah intake, pesanan, harga kontrak, nota, dan invoice milik `customer_id`-nya sendiri, serta **DILARANG** melihat `cost_price`, `standard_price`, atau data RS lain.

---

## 3. Aturan Git Branching & Remote Guard (KRITIS)

- **DILARANG keras push cabang/fitur PT MAS Supply ke remote `origin` (`pembunuhGila/Foodflow.git`)!**
- **Remote resmi PT MAS Supply**: `projek-pertama-bersama` (`https://github.com/Maulanahb/ProjekPertamaBersama.git`).
- **DILARANG mengedit atau commit langsung ke `main` maupun `develop`**. Selalu cek cabang aktif (`git branch --show-current`) dan kerjakan di cabang fitur/perbaikan (`feat/...`, `fix/...`, `security/...`, `docs/...`) yang ditarik dari `projek-pertama-bersama/develop`.
- **Alur Merge (`develop` saja; `main` wajib konfirmasi admin)**: Push & merge PR rutin **HANYA** ke `develop` (auto-deploy ke `https://dev.ptmassupply.web.id`). **DILARANG** push atau merge ke `main` (`https://ptmassupply.web.id`) tanpa **konfirmasi eksplisit admin**.
- **DILARANG men-stage/commit**: `.env`, `.env.*` (kecuali `.env.example`), `.github/context-mode/`, kredensial API/DB nyata, atau artefak cache lokal (`graphify-out/`, `public/build/`).

---

## 4. Alur Kerja Standar Pengembangan Fitur (5 Tahap)

### Tahap 1: Setup Branch & Sinkronisasi
```bash
git fetch projek-pertama-bersama
git checkout -b feat/<nama-fitur> projek-pertama-bersama/develop
```

### Tahap 2: Implementasi Backend & Frontend
- **Backend (Laravel 13, PHP 8.4)**:
  - Gunakan `php artisan make:... --no-interaction` untuk file baru.
  - Gunakan Form Request (`app/Http/Requests/`), PHP Typed Enum (`app/Enums/`), dan Service class (`app/Services/`) untuk logika bisnis & transaksi DB.
  - Gunakan `DB::transaction()` + `lockForUpdate()` untuk mutasi stok, penerimaan PO, dan transisi status kritis (`SupplyOrder`, `OrderIntake`, `MaterialReceipt`, `PurchaseOrder`, `MonthlyInvoice`).
  - Cek aturan `laravel-best-practices` sebelum menulis query/controller/job baru.
- **Frontend (Inertia v3 + React 19 + TypeScript + Tailwind CSS v3)**:
  - Jalankan `modern-web-guidance` sebelum membangun/memoles UI.
  - Gunakan `ErpLayout`, komponen `resources/js/Components/`, dan `<Icon name="..." />` (React) atau `<x-icon name="..." />` (Blade print/PDF). **Zero Unicode emojis** di UI.
  - Untuk Blade print/PDF (`resources/views/exports/print.blade.php`, `resources/views/reports/`, `resources/views/pdf/`), wajib pakai `@js(...)` untuk nilai dinamis di atribut Alpine/JS dan `sessionStorage` (bukan `localStorage`) untuk data sementara sesi.

### Tahap 3: Pengujian Otomatis (PHPUnit)
- Setiap fitur/perbaikan wajib disertai test di `tests/Feature/` atau `tests/Unit/` (ikuti skill `testing-best-practices`):
  - Uji akses tamu (`302`), role tidak berwenang (`403`), isolasi antar-RS (`customer_id`), dan larangan bocor harga beli (`standard_price`/`cost_price`).
  - Uji validasi input, state machine transisi ilegal, serta idempotency/concurrency edge cases.
  - Gunakan `assertInertia(...)` untuk halaman SPA.

### Tahap 4: Verifikasi Penuh (Evidence Before Assertions)
Jalankan dan pastikan seluruh perintah ini lulus sebelum klaim selesai atau push:
```powershell
php vendor/bin/pint --dirty --format agent
npm run typecheck
npm run build
php artisan test --compact
git diff --check
```
Jalankan `graphify update .` hanya setelah merge ke `develop` (atau pasca `pull develop` besar), atau manual saat akan memakai `graphify query` pada modul baru. Lewati pada iterasi branch fitur dan uji ulang QA.

### Tahap 5: Commit Modular & Pull Request ke `projek-pertama-bersama`
- Format Conventional Commits: `feat(scope): ...`, `fix(scope): ...`, `security(scope): ...`, `test(scope): ...`, `refactor(scope): ...`.
- Push hanya ke `projek-pertama-bersama`:
  ```bash
  git push projek-pertama-bersama <nama-branch>
  ```
- Buat PR ke `Maulanahb/ProjekPertamaBersama` base `develop` dengan ringkasan perubahan & bukti verifikasi, lalu merge ke `develop` setelah CI lulus. Untuk naik ke `main`, buka PR `develop -> main` dan **tunggu konfirmasi eksplisit admin**.

---

## 5. Standar Pipeline AI PO, Ekspor, Queue & Keamanan

1. **AI PO Multi-Format (`GeminiOrderParser`, `SpreadsheetOrderParser`, `OrderItemMatcherService`)**:
   - Pertahankan 2-step crosscheck Customer Portal (`draft` -> revisi/mapping -> `submitted` -> Admin `approve`).
   - Jangan jatuhkan harga kontrak (`resolveContractPriceFor`) ke `standard_price` (harga beli pasar).
   - Simpan `po_unit_price` dan catatan item/order hingga nota & PDF.
2. **Ekspor & Impor Data (`ExportService`, `ExportDataJob`, `IngredientController`, `ProcessIngredientImport`)**:
   - CSV/Excel wajib netralisasi formula spreadsheet via `ExportService::neutralizeCsvCell()` / `sanitizeCsvRow()`.
   - Dataset besar wajib streaming (`lazyById(100)` + `streamDownload`) dan impor CSV wajib streaming `fgetcsv` dengan batas 1.000 baris sebelum buffering.
3. **Background Queue & Scheduler**:
   - Semua Queue Job wajib memiliki `$tries = 3`, `$backoff = [10, 60]`, `$timeout = 60` (< `retry_after`), hanya membawa ID/path, memverifikasi ulang status aktif & role aktor di `handle()`, dan membersihkan temp file di blok `try/finally`.
   - Pruning berkala token Sanctum kedaluwarsa, `idempotency_keys` (>24 jam), dan artefak ekspor (>24 jam) diatur di `routes/console.php`.
4. **Auth, Session & Headers**:
   - Semua rute terautentikasi web & API dilindungi `EnsureUserIsActive`; pencabutan sesi/token terpusat via `UserSessionRevocationService`.
   - Login API Sanctum memblokir akun ber-2FA aktif; rute sensitif diberi rate limiter; `SecurityHeadersMiddleware` mengirim `COOP`/`CORP`/`nosniff`/`SAMEORIGIN`.

---

## 6. Tata Kelola Pembaruan Rules & Workflows
- Aturan di `.agents/rules/`, `.agents/workflows/`, `.agents/skills/`, `AGENTS.md`, dan `CLAUDE.md` boleh diperbarui bila ada penambahan modul, peran, atau standar kerja baru.
- Setiap penambahan atau perubahan rules/workflows **wajib mendapat konfirmasi pengguna terlebih dahulu** sebelum ditulis atau di-commit.
