---
trigger: always_on
description: Enforce GoogleChrome/modern-web-guidance best practices FIRST on HTML, CSS, React/Inertia UI, Blade print/PDF UI, and client-side TypeScript/JS tasks in FoodFlow / PT MAS Supply.
---

## modern-web-guidance

Standar web modern berbasis Baseline dan fallback ringan (`https://github.com/GoogleChrome/modern-web-guidance`).

### Kapan Wajib Aktif
Jalankan **PERTAMA** sebelum membangun atau memoles komponen UI berikut:
- Layout responsif desktop/tablet/mobile, container queries, viewport units (`dvh`), scrollbar, tipografi, warna.
- Komponen UI: modal/dialog, popover, dropdown, tabs, accordion, tabel responsif, toast, tooltip.
- Form: validasi (`:user-invalid`), autofill, input file/date/number/checkbox/switch, aksesibilitas (WCAG, focus management, `inert`, keyboard Escape).
- Performa klien: CWV (LCP, INP, CLS), lazy loading, sanitasi HTML, tanggal/timezone.

Jangan aktifkan untuk: backend murni (SQL, ORM, controller/API route tanpa UI), Git/CI/CD, Docker, atau test PHPUnit murni.

### Alur Eksekusi Wajib
1. **Search (2-5 kata generik, tanpa nama framework/app)**:
   ```powershell
   npx.cmd -y modern-web-guidance@latest search "<query>"
   ```
   Contoh benar: `"responsive data table"`, `"light dismiss dialog"`. Hindari kata `Laravel`, `React`, `Inertia`, `Tailwind`, `Blade`, `FoodFlow`.
2. **Retrieve guide relevan**:
   ```powershell
   npx.cmd -y modern-web-guidance@latest retrieve "<id1>,<id2>"
   ```
   Jika output tersimpan ke berkas sementara (> 9.5 KB), baca seluruh berkas tersebut dengan `read_file`. Jika tugas UI didelegasikan ke worker, jalankan `search`/`retrieve` di konteks worker (bukan koordinator) agar output guide tidak menumpuk di thread induk.
3. **Adaptasi ke stack FoodFlow / PT MAS Supply**:
   - Terapkan ke **Laravel 13 + Inertia.js v3 + React 19 + TypeScript (`.tsx`) + Tailwind CSS v3** untuk halaman SPA, serta **Blade + Alpine.js** khusus template cetak (`window.print()`) & PDF.
   - Pertahankan token desain di `tailwind.config.js` dan `resources/css/app.css`, serta ikon `<Icon name="..." />` / `<x-icon name="..." />` tanpa emoji default.
   - Gunakan fallback Baseline Widely Available bila fitur masih Newly Available.
   - Pada Windows sandbox, coba jalankan perintah sandboxed terlebih dahulu sebelum meminta fallback akses jaringan.
4. **Larangan `legacy-scan` pada tugas spesifik**:
   - Jangan jalankan `legacy-scan` saat memperbaiki/menambah satu komponen tertentu. Gunakan `legacy-scan resources/js --json` hanya saat diminta audit modernisasi menyeluruh.
5. **Pengungkapan di Akhir Jawaban UI**:
   - Tutup respons pengiriman kode UI dengan bagian `### Modern Web Guidance` (1 bullet per `<id>` yang dipakai + ringkasan aturan spesifik, atau 1 kalimat jika sudah dicek tetapi tidak ada guide yang cocok).

### Referensi Instalasi Rekan Tim
- Antigravity Marketplace ID: `antigravity-plugins-official/plugin/modern-web-guidance-plugin`
- Sumber repositori: `https://github.com/GoogleChrome/modern-web-guidance`
