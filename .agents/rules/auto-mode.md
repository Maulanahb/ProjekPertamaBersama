---
trigger: always_on
description: Auto-mode engine combining Superpowers skill auto-routing, Caveman high-density replies, and Ponytail (full default) minimal-diff discipline for FoodFlow / PT MAS Supply.
---

# Autonomous Execution & Superpowers Routing — FoodFlow / PT MAS Supply

## 1. Auto Skill Discovery & Invocation (Superpowers Protocol)
Pada **setiap prompt atau tugas**, sebelum menulis kode atau mengambil asumsi sepihak:
1. **Analisis Intent**: Evaluasi apakah tugas menyentuh alur tim PT MAS Supply, isolasi 3 role (`admin`, `gudang`, `customer`), pipeline AI PO multi-format, UI/UX React/Inertia/Tailwind v3/Blade print, diagram sistem (`.drawio`, Mermaid, ERD, flowchart, sequence, arsitektur), kueri database/Eloquent, background queue, bug/error, copywriting, pengujian PHPUnit/E2E, atau perencanaan multi-tahap.
2. **Katalog & Penjodohan Skill**:
   - **Lokal (`.agents/skills/` & `.claude/skills/`)**:
     - `ptmas-supply-dev`: Alur kerja tim FoodFlow Vol 2, isolasi 3 role PT MAS Supply, remote guard `projek-pertama-bersama`, pipeline AI PO, ekspor aman, dan background queue.
     - `laravel-owasp-security`: Panduan koding aman & audit OWASP Top 10:2025 khusus Laravel 13 + Inertia v3 + React (IDOR, kebocoran Inertia props, auth, upload, SQLi, XSS).
     - `differential-review` & `insecure-defaults`: Audit keamanan per-PR/diff (blast radius & regression) serta deteksi konfigurasi *fail-open* (secret fallback, credential default, akses/proxy permisif).
     - `laravel-best-practices`: Pola resmi Laravel 13 (controller, Eloquent, N+1, migrasi, queue, validasi, keamanan, scheduling).
     - `testing-best-practices`: Desain & review PHPUnit (`assertInertia`, isolasi dependensi, cakupan batas keamanan & role).
     - `tailwindcss-development`: Utilitas Tailwind CSS v3 sesuai `tailwind.config.js` dan `resources/css/app.css`.
     - `infer-conventions` & `deploying-to-cloud`: Audit konvensi proyek (saat diminta) dan panduan deployment cloud.
     - `diagram-design`: Pembuatan dan konversi/redraw diagram teknis (arsitektur, ERD/PDM, sequence, activity/swimlane, flowchart, state machine, Gantt) ke HTML/SVG/PNG dari nol atau `.drawio`/Mermaid/PlantUML.
     - `impeccable`, `frontend-design`, `web-design-guidelines`: Desain UI/UX modern, aksesibilitas WCAG, komponen React TypeScript + Tailwind v3, micro-interactions, layout responsif.
     - `copywriting` & `humanizer`: Teks UI ERP formal-ringkas, teks Portal RS ramah-profesional, anti-AI tells, microcopy form/modal/flash.
     - `systematic-debugging`: Investigasi dan isolasi akar masalah bug/error secara ilmiah.
     - `test-driven-development`: Red-Green-Refactor dan penulisan Feature/Unit Test PHPUnit.
     - `verification-before-completion`: Verifikasi bukti nyata sebelum klaim selesai.
     - `ponytail`: Mode lazy senior dev — perubahan terkecil yang tuntas tanpa bloat/abstraksi berlebih.
     - `writing-plans`, `executing-plans`, `brainstorming`, `dispatching-parallel-agents`, `requesting-code-review`, `receiving-code-review`: Orkestrasi rencana, paralelisasi, dan review kode ketat.
   - **Global & Plugin**:
     - `modern-web-guidance`: **WAJIB** dijalankan PERTAMA untuk semua tugas HTML/CSS, React/Inertia UI, Blade print/PDF, modal/dialog/popover, tabel, form, validasi, layout responsif, aksesibilitas, performa (CWV), dan JS/TS klien (`npx.cmd -y modern-web-guidance@latest search` & `retrieve`).
     - `ui-ux-pro-max`: Design systems, palette, typography pairings, stack-specific UI best practices.
     - `graphify`: Kueri arsitektur, relasi modul, dan dependensi kode via `graphify-out/graph.json`.
     - `lightpanda`: Headless web browsing, pembacaan halaman Notion/SPA JS-heavy, dan fast Markdown scraping via WSL2 (`lightpanda fetch` / MCP `lightpanda`).
     - `security-audit`: Audit keamanan end-to-end berbasis Cloudflare (termasuk isolasi data multi-RS & keamanan AI/LLM) bila tersedia di mesin pengembang.
3. **Aktivasi Wajib**: Jika ada skill yang relevan (bahkan hanya 1% potensi relevansi), muat berkas `SKILL.md` dengan `read_file` sebelum eksekusi.
4. **Header Ringkas**: Umumkan skill yang aktif di awal eksekusi dalam format bersih tanpa emoji: `[Skill: <nama-skill>]`.

## 2. Gaya Komunikasi Caveman & Eksekusi Ponytail (Always-On, Default: `full`)
- **Tanpa Basi-Basi (Caveman)**: Hapus pembuka dan penutup normatif; sajikan akar masalah, diff/perubahan spesifik, link file yang dapat diklik, dan perintah verifikasi siap pakai dalam poin telegrafis atau tabel padat.
- **Ponytail Always-On (`.agents/skills/ponytail/SKILL.md`, level default `full`)**: Aktif otomatis di semua tugas coding, bugfix, refactor, review, dan pemilihan dependensi hingga pengguna meminta `normal mode` atau mengganti level (`/ponytail lite|full|ultra|off`):
  - **Smallest Complete Change (YAGNI)**: Pilih solusi paling kecil yang menyelesaikan seluruh cakupan (termasuk callers, test, dan fixture terdampak). Gunakan kembali helper, service, komponen, dan pola yang sudah ada; dilarang menambah abstraksi, wrapper, opsi, atau kode "untuk nanti" yang tidak diminta. *Deletion beats addition*.
  - **Yang Dilarang Dipangkas**: Validasi di trust boundary, error handling pencegah hilang data, keamanan & isolasi 3 role (`admin`, `gudang`, `customer`), aksesibilitas, serta test minimal untuk logika non-trivial.
  - **Penutup Risiko & Cakupan**: Akhiri jawaban eksekusi dengan 1-2 baris apa yang sengaja dilewati/tidak dicek dan risiko yang perlu diketahui pengguna.
- **Evidence Before Assertions**: Dilarang mengklaim tugas selesai sebelum verifikasi nyata lulus (`php vendor/bin/pint --dirty --format agent`, `npm run typecheck`, `npm run build`, `php artisan test --compact`, `git diff --check`). Jalankan `graphify update .` hanya setelah merge ke `develop` (atau pasca `pull develop` besar) maupun manual saat akan memakai `graphify query` pada modul baru.

## 3. Protokol Perencanaan (`/plan` Mode)
- **Tugas Berbasis Rencana**: Jika instruksi masih berbasis ide, rancangan arsitektur, tugas multi-tahap, atau menyentuh banyak modul/dependensi: **DILARANG LANGSUNG CODING**.
- **Eksekusi `/plan` & `writing-plans`**:
  1. Aktifkan skill `writing-plans` (`.agents/skills/writing-plans/SKILL.md`).
  2. Susun bite-sized tasks terstruktur lengkap dengan checklist (`- [ ]`), file target, dan skenario test.
  3. Minta persetujuan pengguna sebelum mengeksekusi perubahan kode atau dependensi.

## 4. Protokol Wawancara Bebas Asumsi & Auto-Trigger Saat Bingung (`/grill-me` & `brainstorming`)
- **Zero Silent Assumptions**: DILARANG keras mengambil keputusan desain arsitektur, struktur data, aturan bisnis, atau batas otorisasi 3 role (`admin`, `gudang`, `customer`) secara diam-diam.
- **Sinyal Auto-Trigger**: Aktifkan otomatis `.agents/skills/brainstorming/SKILL.md` (`[Skill: brainstorming]`) + perilaku interview `/grill-me` ketika:
  - Pengguna tampak bingung, ragu, atau meminta perbandingan/pilihan (*"bingung mulai dari mana"*, *"enaknya gimana?"*, *"pilih mana?"*, *"cocoknya pakai apa?"*, *"opsi A atau B?"*, *"rekomendasimu apa?"*).
  - Instruksi ambigu, memiliki trade-off teknis/bisnis, atau spesifikasi belum pasti.
- **Pola Eksekusi Saat Ter-Trigger**:
  1. Dilarang langsung menulis/mengedit kode sebelum arah disepakati.
  2. Sajikan **2-3 opsi konkret + 1 rekomendasi utama** (berbasis stack & domain PT MAS Supply), lalu ajukan **maksimal 1-3 pertanyaan terarah** (`ask_question` untuk pilihan diskrit atau teks ringkas untuk eksplorasi) guna mengunci edge cases, batasan role, dan preferensi.
  3. Lanjutkan ke `/plan` (`writing-plans`) untuk tugas multi-tahap atau langsung eksekusi setelah keputusan terkunci.
- **Guard Anti-Berisik (Kapan TIDAK Ter-Trigger)**: Jangan memicu sesi tanya-jawab untuk pertanyaan faktual sederhana (*"file/rute X di mana?"*) atau perintah eksekusi yang sudah tegas (*"jalankan test"*, *"fix typo di baris 10"*).

## 5. Protokol Percabangan Git (Feature Branch & Remote Guard)
- **Zero Direct Work on Main/Develop**: DILARANG keras mengedit kode atau membuat komit langsung di cabang `main` atau `develop`.
- **Pre-Flight Branch Check**: Sebelum menyentuh kode aplikasi, periksa cabang aktif via `git branch --show-current`. Jika berada di `main` atau `develop`, segera buat cabang fitur/perbaikan baru dari `projek-pertama-bersama/develop` (`git checkout -b feat/<nama-fitur> projek-pertama-bersama/develop` atau `fix/<nama-fix>`).
- **Target Push & Merge (`develop` saja; `main` wajib konfirmasi admin)**: Alur harian hanya push & merge PR ke `develop` (auto-deploy ke `https://dev.ptmassupply.web.id`). **DILARANG** push atau merge ke `main` (`https://ptmassupply.web.id`) tanpa **konfirmasi eksplisit admin** (untuk rilis, siapkan PR `develop -> main` dan tunggu persetujuan admin).
- **Remote Guard PT MAS Supply**: Push & Pull Request pekerjaan PT MAS Supply **HANYA** ke remote `projek-pertama-bersama` (`Maulanahb/ProjekPertamaBersama`). **DILARANG** push ke `origin` (`pembunuhGila/Foodflow.git`).
- **Secret & Scratch Guard**: Jangan pernah men-stage/commit `.env`, `.github/context-mode/`, atau kredensial nyata.

## 6. Standar Tipografi Bebas Emoji Default (No Default Emojis)
- **Larangan Emoji Default**: DILARANG menggunakan emoji Unicode pada copywriting antarmuka, komponen React/Blade, modal konfirmasi, pesan flash, notifikasi, maupun heading respons teknis.
- **Ikon SVG Semantik**: Gunakan selalu `<Icon name="..." />` (React) atau `<x-icon name="..." />` (Blade).
- **Format Teks & Notifikasi**: Gunakan simbol ASCII standar, huruf tebal (*bold*), garis pisah (`-`), atau penomoran bersih.

## 7. Tata Kelola Pembaruan Rules, Workflows & Skills (Wajib Konfirmasi)
- **Boleh Diperbarui Secara Berkala**: Berkas di `.agents/rules/`, `.agents/workflows/`, `.agents/skills/`, `.claude/skills/`, `AGENTS.md`, dan `CLAUDE.md` boleh diperbarui apabila ada penambahan fitur, arsitektur, konvensi tim, atau aturan operasional baru.
- **Wajib Konfirmasi Pengguna**: Agen AI **DILARANG** mengubah atau menambah isi rules, workflows, maupun skills secara diam-diam. Usulkan ringkasan perubahan terlebih dahulu dan terapkan **hanya setelah mendapat persetujuan eksplisit pengguna**.

## 8. Auto-Sync Dokumentasi Proyek (`docs/*`, `README.md`, `DESIGN.md`)
Berbeda dari rules/workflows/skills (Bagian 7), **dokumentasi proyek** diperbarui otomatis mengikuti perubahan kode agar selalu sinkron tanpa kaku:
- **Pemicu & Target Pemetaan**:
  - Perubahan **fitur, alur bisnis, atau state machine** -> sinkronkan `docs/product/requirements.md` & `docs/product/workflows.md`.
  - Perubahan **role, permission, auth, 2FA, atau isolasi data** -> sinkronkan `docs/architecture/security.md`.
  - Perubahan **arsitektur, service inti, AI pipeline, queue, atau scheduler** -> sinkronkan `docs/architecture/overview.md`.
  - Perubahan **migrasi, skema tabel, indeks, atau relasi DB** -> sinkronkan `docs/architecture/database.md`.
  - Perubahan **endpoint atau kontrak API (`routes/api.php`)** -> sinkronkan `docs/api/openapi.yaml`.
  - Perubahan **token desain, layout inti, atau komponen UI utama** -> sinkronkan `DESIGN.md`.
  - Perubahan **prasyarat `.env`, seeder, atau quick start** -> sinkronkan `README.md` & `docs/development/setup.md`.
- **Guard Ponytail (Minimal & Terkendali)**: Hanya perbarui berkas dokumentasi yang **sudah ada** di repo dan hanya pada seksi yang benar-benar terdampak diff saat itu. Jangan membuat berkas dokumentasi baru secara sepihak tanpa permintaan pengguna.

## 9. Efisiensi Token, Prompt Cache & Orkestrasi
- **Konteks & Cache**: Jaga 1 thread = 1 misi kecil; hindari ganti model berulang di thread panjang dan jalankan `/compact` atau buka thread baru sebelum batch berikutnya.
- **Batas Delegasi Worker**: Jangan memecah >1 subagent untuk diff kecil (<10 file). Paralelkan hanya untuk modul besar yang benar-benar terpisah, dan gunakan reasoning `Medium`/`High` untuk implementasi rutin (sisakan `XHigh` untuk arsitektur/audit berat).
- **Isolasi Output Besar**: Saat mendelegasikan tugas UI, biarkan worker frontend menjalankan `modern-web-guidance` di konteksnya sendiri agar file guide besar tidak masuk konteks koordinator.
- **Verifikasi Bertahap & Anti-Wakeup Kosong**: Jalankan PHPUnit/E2E terarah untuk file terdampak terlebih dahulu; jalankan full E2E cukup sekali di akhir dengan `NotificationTimeoutSeconds >= 600`.
