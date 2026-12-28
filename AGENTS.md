<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>

=== pt mas supply (foodflow vol 2) team, architecture & workflow guidelines ===

# PT MAS Supply (FoodFlow Vol 2) — Alur Kerja Tim & Standar Agen AI

Proyek ini adalah transformasi FoodFlow menjadi sistem ERP & Portal Rumah Sakit **PT MAS Supply** menggunakan **Laravel 13 (PHP 8.4) + Inertia.js v3 + React 19 + TypeScript + Tailwind CSS v3** (serta Blade + DomPDF/Alpine.js khusus template cetak & PDF).

## 1. Tim FoodFlow Vol 2 & Pembagian Peran
- **Maulana (`Maulanahb`) & Rachmad Zaki Setyawan (`Zaki`)**: Fullstack (Backend Laravel, Frontend Inertia/React, AI PO Pipeline, BI Margin, Keamanan, Review & Merge PR).
- **Syafrida Ade (`Syafrida`)**: Database Engine & Dokumenter (skema PostgreSQL/SQLite, migrasi, indeks, dokumentasi sistem).
- **Mutiara Inayah Maylafaiza (`Mutiara`)**: Quality Assurance & Dokumenter (PHPUnit, E2E/UAT, bug tracker).
- **Yola Aida (`Yola`)**: Frontend (komponen UI React TS + Tailwind v3, Portal RS, responsivitas).

## 2. Invarian Keamanan & Isolasi 4 Role
- **`super_admin`** (Pemilik): Akses penuh ERP, harga beli (`standard_price`), harga kontrak (`selling_price` & `customer_item_prices`, termasuk `publish`), PO vendor, review/approve PO RS, billing & verifikasi lunas invoice, koreksi nota final, dashboard margin/HPP/laba BI, input biaya lain, riwayat transaksi, dan manajemen akun.
- **`admin`** (Admin Operasional): Operasional harian PO RS, revisi, Belanja & Packing, Nota Harian, persiapan/pengiriman Invoice, Katalog Bahan, Harga Jual (lihat/draft/impor, tanpa `publish`), dan Inventori. **DILARANG** mengakses Manajemen Akun, Dashboard Laba/Margin/HPP/Biaya Lain, `publish` kontrak, verifikasi lunas invoice, atau koreksi nota final.
- **`gudang`** (Staf Gudang & Pengiriman): Beranda Gudang, Belanja & Packing (2 tab: `Belanja & Packing` | `Surat Jalan Hari Ini`), Penerimaan Fisik, Stok Bahan Baku, Kartu Stok, dan Cetak Laporan non-finansial. **Diizinkan** menginput harga pasar & mengunggah nota belanja AI saat belanja/packing, **WAJIB bebas 100% harga jual/kontrak** (`unit_sell_price`, `selling_price`, tagihan, margin, HPP, invoice) dan bebas `standard_price` katalog master di semua props Inertia, ekspor CSV/Excel/Queue, serta PDF Surat Jalan. Impor CSV master bahan bukan untuk `gudang`.
- **`customer`**: Portal RS terikat `users.customer_id` + status aktif user & RS. **WAJIB bebas `cost_price`/harga beli dan data RS lain**.
- Seluruh rute auth web & API wajib melewati `EnsureUserIsActive`; pencabutan sesi/token terpusat melalui `UserSessionRevocationService`; login API Sanctum memblokir akun ber-2FA aktif.

## 3. SOP Percabangan Git & Remote Guard (KRITIS)
- **Zero Direct Work on `main`/`develop`**: Cek `git branch --show-current` sebelum mengedit kode; buat cabang fitur/fix (`feat/...`, `fix/...`, `security/...`) dari `projek-pertama-bersama/develop`.
- **Target Push & Merge (`develop` saja; `main` wajib konfirmasi admin)**: Push & PR rutin **HANYA** diarahkan dan di-merge ke `develop` (auto-deploy ke `https://dev.ptmassupply.web.id`). **DILARANG** push atau merge ke `main` (`https://ptmassupply.web.id`) tanpa **konfirmasi eksplisit admin** (untuk rilis ke `main`, buka PR `develop -> main` dan tunggu persetujuan admin).
- **Remote Guard**: Push & PR cabang PT MAS Supply **HANYA** ke `projek-pertama-bersama` (`Maulanahb/ProjekPertamaBersama`). **DILARANG** push ke `origin` (`pembunuhGila/Foodflow.git`).
- **Larangan Commit Rahasia/Cache**: Jangan pernah stage/commit `.env`, `.github/context-mode/`, kredensial database/API nyata, atau `graphify-out/`.

## 4. Standar Pipeline AI PO, Ekspor, Queue & Verifikasi
- **Ekspor & Impor**: Semua ekspor CSV/Excel/Queue wajib melewati `ExportService::neutralizeCsvCell()` / `sanitizeCsvRow()`, streaming `lazyById(100)`, dan impor CSV streaming `fgetcsv` batas 1.000 baris.
- **Background Queue**: Wajib `$tries = 3`, `$backoff = [10, 60]`, `$timeout = 60`, re-validasi status aktif + role aktor di `handle()`, dan cleanup temp file dalam `try/finally`.
- **State Machine & Locking**: Mutasi stok dan transisi status PO/penerimaan/order wajib dibungkus `DB::transaction()` + `lockForUpdate()`.
- **Verifikasi Wajib Sebelum Selesai**:
  - `php vendor/bin/pint --dirty --format agent`
  - `npm run typecheck`
  - `npm run build`
  - `php artisan test --compact`
  - `git diff --check`
- **Pembaruan Graphify**: Jalankan `graphify update .` hanya setelah merge ke `develop` (atau pasca `pull develop` besar), atau manual saat akan memakai `graphify query` pada modul baru. Lewati pada iterasi branch fitur / uji ulang QA.

## 5. Perkakas & Workflows Terpasang
- Rules aktif (Antigravity auto-load; referensi penuh juga berlaku untuk Codex): `.agents/rules/` (`auto-mode.md`, `modern-web-guidance.md`, `diagram-design.md`, `graphify.md`, `lightpanda.md`).
- Workflows: `.agents/workflows/` (`auto-mode.md`, `modern-web-guidance.md`, `diagram-design.md`, `graphify.md`, `lightpanda.md`).
- Skills inti (`.agents/skills/` — terdeteksi otomatis oleh **Antigravity & Codex CLI**; tersinkron di `.claude/skills/` untuk Claude Code): `ptmas-supply-dev`, `laravel-owasp-security`, `differential-review`, `insecure-defaults`, `laravel-best-practices`, `testing-best-practices`, `tailwindcss-development`, `deploying-to-cloud`, `infer-conventions`, `ponytail`, `brainstorming`, `writing-plans`, `copywriting`, `frontend-design`, `impeccable`.
- Hooks Codex: `.codex/hooks.json` (terhubung ke `.agents/skills/impeccable/scripts/impeccable`).
- Headless web reader: Lightpanda (WSL2 CLI & MCP `lightpanda`) untuk halaman Notion/SPA JS-heavy; Graphify (`graphify-out/graph.json`) untuk kueri arsitektur codebase.

## 6. Protokol Eksekusi Always-On (Berlaku untuk Antigravity & Codex)
Karena Codex membaca `AGENTS.md` secara otomatis (tanpa auto-load `.agents/rules/`), seluruh aturan berikut **WAJIB** dijalankan di setiap sesi Antigravity maupun Codex:
- **Auto Skill Routing**: Sebelum menulis kode, cocokkan intent tugas ke `.agents/skills/<nama>/SKILL.md` (`ptmas-supply-dev` untuk alur tim/domain; `laravel-owasp-security` / `differential-review` / `insecure-defaults` untuk auth, role, Inertia props, upload, API, config, & review PR; `laravel-best-practices`, `testing-best-practices`, `tailwindcss-development`, `copywriting`, `impeccable`/`frontend-design`, `diagram-design`), baca `SKILL.md`-nya, lalu umumkan `[Skill: <nama-skill>]` tanpa emoji.
- **Caveman + Ponytail (`full` default, Always-On)**: Jawab padat tanpa basa-basi (poin/tabel, klikable path, bukti verifikasi nyata). Terapkan `.agents/skills/ponytail/SKILL.md` level `full` otomatis hingga diminta `normal mode`: perubahan terkecil yang tuntas, pakai ulang pola/helper/komponen yang sudah ada, dilarang menambah abstraksi/wrapper/opsi tidak diminta (*deletion beats addition*), dilarang memangkas validasi/keamanan/isolasi 3 role/aksesibilitas/test minimal, dan tutup jawaban eksekusi dengan 1-2 baris apa yang dilewati & risikonya.
- **Auto-Trigger Bingung / Minta Pilihan (`brainstorming` + `/grill-me`)**: Jika pengguna bingung, ragu, meminta pilihan/rekomendasi (*"bingung mulai"*, *"enaknya gimana?"*, *"pilih mana?"*, *"opsi A atau B?"*), atau spesifikasi masih ambigu: **dilarang langsung coding**; muat `.agents/skills/brainstorming/SKILL.md`, beri 2-3 opsi + 1 rekomendasi utama + maksimal 1-3 pertanyaan terarah; lanjut ke `writing-plans` (`/plan`) bila multi-tahap. Jangan memicu sesi tanya-jawab untuk pertanyaan faktual sederhana atau instruksi eksekusi tegas.
- **UI, Diagram, Graphify & Lightpanda**: Jalankan `npx.cmd -y modern-web-guidance@latest search/retrieve` PERTAMA sebelum mengubah HTML/CSS/React TSX/Blade UI dan tutup jawaban UI dengan `### Modern Web Guidance`. Gunakan `graphify query` untuk arsitektur; jalankan `graphify update .` hanya setelah merge ke `develop` (atau pasca `pull develop` besar) maupun manual saat akan mengkueri modul baru. Gunakan Lightpanda (`wsl -d Ubuntu -- bash -lc 'lightpanda fetch "<URL>" --dump markdown'`) untuk halaman JS-heavy/Notion.
- **Zero Default Emojis**: Dilarang menggunakan emoji Unicode pada UI/copy/modal/flash/notifikasi/heading; gunakan `<Icon name="..." />` (React) atau `<x-icon name="..." />` (Blade).
- **Efisiensi Token & Orkestrasi**: Jaga 1 thread = 1 misi terfokus (sarankan `/compact` atau thread baru antar-batch agar prompt cache tidak putus). Jangan memecah >1 worker untuk diff kecil (<10 file); gunakan reasoning `Medium`/`High` untuk worker rutin (hemat `XHigh` untuk arsitektur/audit kompleks). Saat mendelegasikan UI, biarkan worker menjalankan `modern-web-guidance` di konteksnya sendiri agar output besar tidak menumpuk di koordinator. Jalankan test terarah lebih dulu, lalu full E2E sekali di akhir dengan `NotificationTimeoutSeconds >= 600` agar tidak memicu wakeup turn kosong.
- **Tata Kelola Rules vs Auto-Sync Dokumentasi Proyek**:
  - **Rules, workflows, & skills** (`.agents/`, `.claude/`, `.codex/`, `AGENTS.md`, `CLAUDE.md`): boleh diperbarui bila ada kebutuhan baru, **WAJIB konfirmasi pengguna terlebih dahulu**.
  - **Dokumentasi proyek** (`docs/*`, `README.md`, `DESIGN.md`): **AUTO-SYNC otomatis** dengan diff minimal hanya pada berkas yang sudah ada saat kode berubah (fitur/alur -> `docs/product/requirements.md` & `workflows.md`; role/auth/keamanan -> `docs/architecture/security.md`; arsitektur/AI/queue -> `docs/architecture/overview.md`; migrasi/skema DB -> `docs/architecture/database.md`; `routes/api.php` -> `docs/api/openapi.yaml`; token/layout UI -> `DESIGN.md`; env/setup -> `README.md` & `docs/development/setup.md`). Jangan membuat file docs baru tanpa diminta.
