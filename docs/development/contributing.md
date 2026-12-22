# Panduan Kolaborasi Tim & Alur Kerja Git — PT MAS Supply

Dokumen ini menjadi standar kerja bersama bagi tim pengembang **PT MAS Supply (FoodFlow Vol 2)** agar riwayat Git bersih, konflik merge minimal, standar keamanan terjaga, dan seluruh perubahan mudah ditinjau.

---

## 1. Struktur Tim & Kepemilikan Area

| Anggota | Peran | Fokus Utama |
|---|---|---|
| **Maulana (`Maulanahb`)** & **Rachmad Zaki Setyawan (`Zaki`)** | Fullstack | Backend Laravel 13, Frontend Inertia/React, AI PO Pipeline, BI Margin, Keamanan, Review & Merge PR |
| **Syafrida Ade (`Syafrida`)** | Database Engine & Dokumenter | Skema PostgreSQL/SQLite, migrasi, indeks, relasi data, dokumentasi teknis |
| **Mutiara Inayah Maylafaiza (`Mutiara`)** | Quality Assurance & Dokumenter | PHPUnit Feature/Unit tests, Playwright E2E, skenario UAT, pelacakan bug |
| **Yola Aida (`Yola`)** | Frontend | Komponen UI React 19 + TS + Tailwind v3, Portal RS, responsivitas & konsistensi visual |

---

## 2. Alur Percabangan Git & Remote Guard

1. **Remote Resmi**: Seluruh push dan Pull Request diarahkan **hanya** ke repositori `Maulanahb/ProjekPertamaBersama` (remote `projek-pertama-bersama` atau `origin` jika di-clone langsung dari repo tersebut). Jangan pernah push pekerjaan PT MAS Supply ke repositori lama di luar proyek ini.
2. **Dilarang Commit Langsung ke `main` / `develop`**: Setiap pekerjaan wajib dibuat pada cabang terpisah dari `develop` terbaru:

```bash
git fetch projek-pertama-bersama
git checkout -b feat/<nama-fitur> projek-pertama-bersama/develop
```

   - **Push & merge rutin hanya ke `develop`** (auto-deploy ke `https://dev.ptmassupply.web.id`).
   - **`main`** (`https://ptmassupply.web.id`) hanya menerima PR `develop -> main` dan **wajib menunggu konfirmasi eksplisit admin** sebelum di-merge.

3. **Konvensi Nama Cabang**:
   - `feat/<topik>` — fitur baru (mis. `feat/whatsapp-po-webhook`)
   - `fix/<topik>` — perbaikan bug (mis. `fix/invoice-rounding`)
   - `security/<topik>` — hardening keamanan
   - `docs/<topik>` — pembaruan dokumentasi
   - `chore/<topik>` — perawatan tooling, konfigurasi, atau dependensi

4. **Konvensi Pesan Commit (Conventional Commits)**:
   - `feat(scope): ringkasan perubahan`
   - `fix(scope): ringkasan perbaikan`
   - `security(scope): ringkasan hardening`
   - `test(scope): tambah atau perbarui pengujian`
   - `refactor(scope): perapihan tanpa ubah perilaku`
   - `docs(scope): pembaruan dokumentasi`

---

## 3. Manajemen Dependensi, Lockfile & `.gitignore`

- **Lockfile Wajib Ikut Commit**: `composer.lock` dan `package-lock.json` harus selalu sinkron dengan `composer.json` dan `package.json` agar versi dependensi identik di seluruh laptop tim.
- **Persetujuan Dependensi Baru**: Jangan menambahkan paket Composer atau npm baru tanpa persetujuan lead/tim; prioritaskan utilitas yang sudah terpasang.
- **Berkas yang DILARANG Masuk Git**:
  - `.env` dan semua file `.env.*` (kecuali `.env.example`)
  - Kredensial API/database nyata (password DB, `GEMINI_API_KEY`, `GOOGLE_CLIENT_SECRET`, SSH private key)
  - Direktori cache lokal: `vendor/`, `node_modules/`, `public/build/`, `graphify-out/`, `.github/context-mode/`, `.impeccable/`, `.superpowers/`, `.ecc/`

---

## 4. Standar Kualitas Kode & Pengujian

- **Backend (Laravel 13 / PHP 8.4)**:
  - Gunakan `php artisan make:... --no-interaction`, PHP Typed Enum di `app/Enums/`, Form Request di `app/Http/Requests/`, dan Service class untuk logika bisnis.
  - Wajib `DB::transaction()` + `lockForUpdate()` pada mutasi stok dan transisi status transaksi kritis.
  - Jaga ketat isolasi 3 role: `gudang` tidak boleh menerima harga beli (`standard_price`/`unit_price`), dan `customer` hanya boleh mengakses data `customer_id`-nya tanpa `cost_price`.
- **Frontend (Inertia v3 + React 19 + TS + Tailwind v3)**:
  - Ikuti [DESIGN.md](../../DESIGN.md), pakai komponen di `resources/js/Components/`, dan ikon `<Icon name="..." />` (tanpa emoji Unicode).
- **Verifikasi Wajib Sebelum Push / PR**:

```bash
php vendor/bin/pint --dirty --format agent
npm run typecheck
npm run build
php artisan test --compact
git diff --check
```

---

## 5. Checklist Pull Request

Sebelum meminta review PR ke `develop`:
- [ ] Cabang dibuat dari `develop` terbaru dan bebas merge conflict.
- [ ] Seluruh perintah verifikasi di atas lulus tanpa error.
- [ ] Fitur atau perbaikan bug baru disertai minimal 1 PHPUnit Feature/Unit Test.
- [ ] Isolasi 3 role (`admin`, `gudang`, `customer`) tetap terjaga tanpa kebocoran harga/data RS lain.
- [ ] Dokumentasi proyek terkait di `docs/`, `README.md`, atau `DESIGN.md` sudah ikut disinkronkan jika fitur/role/arsitektur/API berubah.
- [ ] Tidak ada rahasia, `.env`, atau file sementara lokal yang ter-stage.

---

## 6. Dukungan AI Coding Agent di Repositori

Repositori ini menyediakan konfigurasi agent terpadu yang otomatis terbaca oleh **Antigravity**, **OpenAI Codex CLI**, dan **Claude Code**:
- [AGENTS.md](../../AGENTS.md) & [CLAUDE.md](../../CLAUDE.md): pedoman proyek, isolasi 3 role, dan protokol eksekusi always-on.
- `.agents/skills/` (tersinkron di `.claude/skills/`): skill domain (`ptmas-supply-dev`), keamanan (`laravel-owasp-security`, `differential-review`, `insecure-defaults`), Laravel (`laravel-best-practices`, `testing-best-practices`, `tailwindcss-development`), serta kualitas & UX (`ponytail`, `copywriting`, `frontend-design`, `impeccable`).
- `.agents/rules/` & `.agents/workflows/`: auto-routing skill, `ponytail` (`full` default), auto-trigger `brainstorming` saat bingung/minta pilihan, dan auto-sync dokumentasi proyek.
- **Tata kelola**: perubahan pada `.agents/`, `.claude/`, `.codex/`, `AGENTS.md`, dan `CLAUDE.md` memerlukan konfirmasi sebelum diterapkan, sedangkan dokumen di `docs/`, `README.md`, dan `DESIGN.md` dapat langsung disinkronkan mengikuti perubahan kode.
