# DESIGN.md — Sistem Desain UI PT MAS Supply

Dokumen ini menjadi acuan standar visual, token desain, pola komponen React/Inertia, serta tampilan cetak/PDF untuk aplikasi **PT MAS Supply (FoodFlow Vol 2)**. Seluruh token di bawah disinkronkan langsung dengan [tailwind.config.js](tailwind.config.js), [resources/css/app.css](resources/css/app.css), dan [resources/js/Layouts/ErpLayout.tsx](resources/js/Layouts/ErpLayout.tsx).

---

## 1. Arah Visual & Prinsip Desain

Antarmuka PT MAS Supply dirancang sebagai sistem operasional B2B logistik pangan rumah sakit yang tenang, presisi, mudah dipindai, dan bebas elemen dekoratif berlebihan:

- **Permukaan terang dan kontras tinggi**: latar kanvas hijau lembut (`#F7FAF8`), kartu putih bersih (`#FFFFFF`), teks utama gelap (`#16201A`), dan garis pemisah tipis (`#DCE5DF`).
- **Dua warna identitas resmi PT. Manggala Areta Solusindo**: **Merah Kirmizi** (`#B91C1C` / `#93000B`) untuk CTA utama, tombol masuk, dan penekanan prioritas, serta **Hijau Hutan** (`#15803D` / `#006D30`) untuk aksen fokus input, tautan sekunder, status selesai, dan panel visual berlapis gradasi.
- **Kepadatan data operasional**: tabel menjadi elemen utama halaman daftar/review; angka kuantitas, stok, harga, dan margin wajib rata kanan dengan `tabular-nums`.
- **Bebas emoji default**: seluruh ikon menggunakan `<Icon name="..." />` (Lucide React) pada halaman SPA atau `<x-icon name="..." />` pada template cetak Blade. Dilarang memakai emoji Unicode di tombol, label, modal, flash message, atau PDF.

---

## 2. Token Desain (`tailwind.config.js` & `resources/css/app.css`)

### Palet Warna

| Peran | Token Tailwind | Nilai Hex | Penggunaan |
|---|---|---|---|
| Primary | `primary` | `#1D4ED8` | Tombol primer, fokus, link aktif |
| Primary Dark | `primary-dark` | `#1E40AF` | Fokus aksesibel & aksen gelap |
| Primary Container | `primary-container` | `#2563EB` | Hover tombol primer, ring input |
| Primary Soft | `primary-soft` | `#DBEAFE` | Sorotan lembut & latar badge info |
| Secondary / Accent | `secondary` / `accent` | `#0284C7` / `#06B6D4` | Aksen sekunder & seri grafik BI |
| Canvas | `canvas` | `#F8FAFC` | Latar halaman utama |
| Ink | `ink` | `#0F172A` | Teks utama & judul |
| Muted | `muted` | `#475569` | Label sekunder & metadata (kontras >=7:1 pada `#F8FAFC`/`#FFFFFF`) |
| Batas kontrol | `outline` / `--control-border` | `#6B7B8F` | Input, tombol sekunder, dan batas langkah nonaktif di permukaan terang (kontras >=3:1). Garis pemisah tabel dan kartu tetap halus. |
| Petunjuk isian | `--placeholder-color` | `#526074` | Contoh format pada kolom kosong (kontras >=4,5:1). Label tetap terlihat saat kolom terisi. |
| Line | `line` | `#E2E8F0` | Border panel, tabel, & pemisah |
| Sidebar Dark | `sidebar-start` -> `sidebar-end` | `#0F172A` -> `#1E3A8A` | Gradasi sidebar navigasi utama |
| Success | `success-bg` / `success-border` / `success-text` | `#ECFDF5` / `#A7F3D0` / `#047857` | Status aktif, lunas, terkirim, aman |
| Warning | `warning-bg` / `warning-border` / `warning-text` | `#FFFBEB` / `#FDE68A` / `#B45309` | Menunggu verifikasi, stok menipis, draft |
| Danger | `danger-bg` / `danger-border` / `danger-text` | `#FEF2F2` / `#FFDAD6` / `#93000A` | Ditolak, dibatalkan, stok habis, error |
| Info | `info-bg` / `info-border` / `info-text` | `#F0F5F2` / `#DCE5DF` / `#14532D` | Diproses, informasi sistem, status AI |

Aturan status: selalu tampilkan teks status yang eksplisit; jangan mengandalkan warna saja.

### Tipografi

- **Body / Heading / Tabel (`font-sans`, `font-display`, `font-mono`)**: `Inter` (fallback `Inter Fallback`, sans-serif) secara menyeluruh untuk seluruh antarmuka.
- **Skala Tipografi**:
  - `text-h1`: `32px / 40px` (`-0.02em`, `600`) — judul halaman utama
  - `text-h2`: `22px / 28px` (`-0.01em`, `600`) — judul seksi
  - `text-h3`: `18px / 24px` (`-0.005em`, `600`) — sub-seksi / kartu
  - `text-body`: `14px / 20px` — isi teks & sel tabel standar
  - `text-small`: `13px / 18px` — metadata, filter, & catatan
  - `text-label`: `12px / 16px` (`0.06em`, `700`) — chip status & header tabel ringkas
- **Angka**: semua tabel & nominal (`kg`, `pcs`, `Rp`, `%`) memakai `font-variant-numeric: tabular-nums` (`.tabular`).

### Radius & Elevasi

- `rounded-card`: `20px`, `rounded-input` / `rounded-btn`: `10px`, `rounded-full`: `9999px`
- `shadow-card`, `shadow-popover`, `shadow-modal`, `shadow-glow` (gunakan elevasi lembut dan border `border-line`, hindari bayangan berat bertumpuk).

---

## 3. Arsitektur Layout & Shell Bersama

Aplikasi menggunakan **Inertia.js v3 + React 19 + TypeScript + Tailwind CSS v3**:

- **Shell Terautentikasi**: [ErpLayout.tsx](resources/js/Layouts/ErpLayout.tsx)
  - Sidebar kiri tetap (desktop) & drawer responsif (mobile/tablet) dengan navigasi berbasis role (`admin`, `gudang`, `customer` Portal RS).
  - Form pembelian dari Belanja mengutamakan jumlah, harga satuan dan subtotal. Tampilkan rincian kerusakan sesuai kebutuhan. Nama bahan pada draf harga membuka riwayat jika tersedia.
  - Pisahkan Harga Jual dan Katalog Bahan (SKU) dari tahap operasional dengan garis tipis sebelum Harga Jual. Di Manajemen Akun, gabungkan tab Pengguna, Rumah Sakit, Pengajuan Akun, dan Reset Kata Sandi dengan badge permintaan tertunda.
  - Semua grup sidebar di desktop dan menu HP langsung terbuka untuk setiap role. Pengguna tetap bisa menutup grup yang memiliki tombol lipat. Grup `Gudang & Pengadaan` berisi `Pembelian Bahan Baku` dan `Kartu Stok` untuk `super_admin`. Untuk `admin` operasional, menu gudang dan pengadaan disembunyikan seluruhnya. Untuk `gudang`, grup `Persediaan` berisi `Pembelian Bahan Baku` (form langsung terpisah) dan satu menu `Persediaan` dengan 3 tab (`Stok Bahan Baku`, `Kartu Stok`, `Penerimaan Fisik`) melalui `InventoryTabs.tsx`.
  - **Navigasi Alur Admin**: Beranda Admin ([PtMasAdmin.tsx](resources/js/Pages/Dashboards/PtMasAdmin.tsx)) menampilkan 4 kartu navigasi Prioritas Hari Ini (`Pesanan RS`, `Belanja & Packing`, `Nota Harian`, `Invoice Bulanan`) dalam satu baris desktop tepat di atas tabel antrean prioritas, plus tautan cepat `Riwayat Transaksi`. Halaman operasional Admin (`OrderIntakes`, `ShoppingList`, `SupplyOrders`, `MonthlyInvoices`) menampilkan compact horizontal stepper 4 langkah ([AdminFlowTabs.tsx](resources/js/Components/Navigation/AdminFlowTabs.tsx)) tepat di bawah judul halaman dengan propagasi konteks `customer_id`, angka `data-flow-count`, sorotan biru pada tahap aktif, dan gulir horizontal responsif pada layar kecil.
  - Topbar menampilkan tanggal lokal (`id-ID`), tombol *Command Palette* (`Ctrl+K` melalui [CommandPalette.tsx](resources/js/Components/Navigation/CommandPalette.tsx)), serta identitas pengguna & aksi logout.
  - Flash notification terpusat satu jalur via Sonner `<Toaster />` di [ErpLayout.tsx](resources/js/Layouts/ErpLayout.tsx) (konfirmasi simpan profil/kata sandi tampil inline di formulir masing-masing agar tidak ganda).
- **Shell Tamu / Auth**: [GuestLayout.tsx](resources/js/Layouts/GuestLayout.tsx) untuk login, lupa kata sandi, 2FA challenge, dan pengajuan akun.
- **Template Cetak & PDF (Blade)**: khusus keluaran cetak browser (`window.print()`) dan DomPDF di `resources/views/pdf/` (`ptmas-nota.blade.php`, `ptmas-invoice.blade.php`), `resources/views/exports/` (`print.blade.php`, `pdf.blade.php`), dan `resources/views/reports/`. Gunakan kelas `.no-print` untuk toolbar layar dan `@media print` untuk tata letak kertas A4.

---

## 4. Katalog Komponen React Inti (`resources/js/Components/`)

Gunakan ulang komponen berikut sebelum membuat elemen baru:

- **UI Dasar (`Components/Ui/`)**: `Button`, `Badge`, `Card`, `Combobox`, `Dialog` (berbasis Radix UI Dialog), `Icon` (Lucide React), `PageHeader`.
- **Tabel & Filter (`Components/Tables/`)**: `FilterBar`, `SortableHeader`, `RowActionButton` (mendukung mode ikon-saja maupun ikon+teks melalui prop `text` seperti di [Ingredients/Index.tsx](resources/js/Pages/Ingredients/Index.tsx)), `Pagination`. Selalu bungkus tabel dalam `.table-region` atau kontainer `overflow-x-auto` agar viewport `1024px–1279px` dan mobile tidak overflow horizontal. Pada layar kecil, gunakan `grid-cols-1` untuk panel grafik atau tabel. Posisikan label `sr-only` relatif terhadap tombol aksi agar label tetap berada di area gulir tabel.
- **Form (`Components/Forms/`)**: `FormInputs` (`TextInput`, `TextareaInput`, `DateInput` format Indonesia `DD/MM/YYYY` dengan nilai kanonis ISO `YYYY-MM-DD`, serta `MonthInput` pilihan bulan Indonesia + tahun bernilai `YYYY-MM`; label selalu terlihat, border `border-line`, ring fokus 2px `primary`, validasi `:user-invalid` setelah interaksi). Pada tinjauan PO Admin, tampilkan nomor PO RS, tanggal pesanan dan tanggal pengiriman dalam satu baris di layar lebar. Letakkan peruntukan di bawahnya dan buka catatan kosong hanya saat diminta.
- **Feedback (`Components/Feedback/`)**: `ConfirmDialog` (wajib untuk aksi destruktif/perubahan status kritis), `ErrorSummary`, `LogoutDialog` (pemulihan penuh terhadap HTTP 419/jaringan/pembatalan). Notifikasi flash global tampil tunggal lewat Sonner di `ErpLayout`.
- **Analitik (`Components/Charts/`)**: `ChartCanvas` (wrapper Chart.js pada 3 tab beranda `Ringkasan & Grafik`, `Laporan Keuangan`, `Harga & Operasional` di [PtMasAdmin.tsx](resources/js/Pages/Dashboards/PtMasAdmin.tsx)).

---

## 5. Pola Khusus Dua Portal

1. **Internal ERP (Admin & Gudang)**:
   - Prioritaskan kejelasan tabel, filter status, dan tombol aksi yang sesuai izin (`auth.permissions`).
   - Jangan pernah merender kolom harga beli (`standard_price`/`unit_price`) atau tombol kelola PO vendor bagi role `gudang`.
   - Split-screen review intake ([OrderIntakes/Review.tsx](resources/js/Pages/OrderIntakes/Review.tsx)) menampilkan dokumen asli di panel kiri dan tabel pemetaan item + catatan di panel kanan.
2. **Portal Rumah Sakit (`CustomerPortal/*`)**:
   - Tinjauan PO menampilkan tanggal pembuatan otomatis dan aksi Hapus di ujung kanan baris bahan.
   - Alur pengiriman PO memakai indikator progres 2 langkah (`1. Unggah / Tempel PO` -> `2. Crosscheck & Revisi Tabel` -> `3. Diverifikasi Admin PT MAS`) pada [CreateOrder.tsx](resources/js/Pages/CustomerPortal/CreateOrder.tsx) dan [ReviewIntake.tsx](resources/js/Pages/CustomerPortal/ReviewIntake.tsx).
   - Hanya tampilkan **Harga Kontrak**; jangan tampilkan informasi HPP/harga beli internal PT MAS.

---

## 6. Standar Aksesibilitas, Responsivitas & Anti-Slop

- **Fokus & Keyboard**: semua elemen interaktif memakai `:focus-visible` (`outline: 2px solid #1d4ed8; outline-offset: 2px`), tersedia skip link `Lewati ke konten utama` ke `#main-content`, drawer mobile memakai `role="dialog"`, `aria-modal="true"`, dan `inert` pada latar dengan pemulihan fokus saat ditutup via tombol/backdrop/`Escape`, grup sidebar collapsible mempertahankan elemen `aria-controls` dengan `hidden` saat tertutup, dialog (Radix Dialog & `CommandPalette`) mendukung `Escape` serta pemulihan fokus, batas tombol sidebar gelap (`Profil` `border-slate-400`, `Keluar` `border-[#F08C8E]`) dan pencarian cepat (`border-outline`) memenuhi kontras non-teks >=3:1, strip horizontal (`AdminFlowTabs`, `NotaInvoiceTabs`) menggulir otomatis item yang difokuskan pada layar kecil (390px), dan frasa dinamis di dalam `Badge`/elemen `inline-flex` dirender dengan spasi/string utuh agar pembaca layar tidak menggabungkan kata tanpa spasi.
- **Reduced Motion**: patuhi `@media (prefers-reduced-motion: reduce)` yang sudah tersedia di `resources/css/app.css`.
- **Responsivitas**: uji pada desktop (`>=1280px`), laptop kompak (`1024px–1279px`, padding tabel otomatis dikompakkan oleh `.table-region`), tablet (`768px`), dan mobile (`360px–430px`).
- **Anti-Slop**:
  - Jangan membuat metrik, badge, atau tombol dekoratif tanpa dukungan backend nyata.
  - Jangan menumpuk kartu statistik berlebihan pada halaman master data yang fokusnya tabel.
  - Jangan mengganti tabel operasional desktop menjadi daftar kartu tanpa alasan kegunaan yang jelas.

---

## 7. Verifikasi Perubahan UI

Setiap perubahan pada `resources/js/` atau `resources/css/` wajib melalui:
1. Cek panduan web modern (`modern-web-guidance`) sebelum membangun komponen UI baru.
2. `npm run typecheck` (0 error TypeScript).
3. `npm run build` (build Vite bersih).
4. Uji fitur Inertia (`php artisan test --compact`) serta pengecekan tampilan desktop & mobile.
