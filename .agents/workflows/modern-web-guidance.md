---
name: modern-web-guidance
description: Search and apply Google Chrome Modern Web Guidance best practices for HTML, CSS, React/Inertia TSX, Blade print/PDF, and client-side JS/TS
---

# Workflow: modern-web-guidance

Ikuti skill `modern-web-guidance` secara berurutan sebelum mengubah kode HTML/CSS/React TSX/Blade/JS klien:

1. **Search Use Case** (2-5 kata generik, tanpa nama framework/aplikasi; pecah jika multi-fitur):
   ```powershell
   npx.cmd -y modern-web-guidance@latest search "<query>"
   ```
   Jika hasil kosong/lemah, ulangi sekali dengan sinonim elemen HTML/CSS/UI (`dialog`, `popover`, `table`, `form`, `responsive`).

2. **Retrieve Guide**:
   ```powershell
   npx.cmd -y modern-web-guidance@latest retrieve "<id>"
   ```
   Bisa menggabungkan beberapa ID dipisah koma. Jika output ditulis ke file sementara, baca seluruhnya dengan `read_file`.

3. **Implementasi di FoodFlow / PT MAS Supply**:
   - Terapkan pola modern dan fallback Baseline yang diminta ke **React 19 + Inertia.js v3 + TypeScript (`.tsx`) + Tailwind CSS v3** (SPA) atau **Blade + Alpine.js** (khusus template cetak/PDF).
   - Pertahankan token desain di `tailwind.config.js` & `resources/css/app.css`, layout `ErpLayout`, dan ikon `<Icon name="..." />` / `<x-icon name="..." />` tanpa emoji default.

4. **Verifikasi & Pengungkapan**:
   - Jalankan `npm run typecheck`, `npm run build` (jika mengubah TSX/CSS/JS), dan test terkait (`php artisan test --filter=...`).
   - Sertakan bagian `### Modern Web Guidance` di akhir jawaban sesuai format `SKILL.md`.

## Mode Alternatif: Audit Modernisasi Menyeluruh
Hanya jika diminta audit/modernisasi codebase secara luas (bukan perbaikan fitur spesifik):
```powershell
npx.cmd -y modern-web-guidance@latest legacy-scan resources/js --json
```
Verifikasi temuan terhadap `keepWhen` / `dropWhen` sebelum memodernisasi.
