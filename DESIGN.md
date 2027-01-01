# DESIGN.md — Sistem Desain UI PT MAS Supply (Soft Pine & Lime)

Dokumen ini menjadi acuan standar visual, token desain, pola komponen React/Inertia, serta tampilan cetak/PDF untuk aplikasi **PT MAS Supply (FoodFlow Vol 2)**. Seluruh token di bawah disinkronkan langsung dengan `@theme` di [resources/css/app.css](resources/css/app.css) (Tailwind CSS v4 via `@tailwindcss/vite`) dan [resources/js/Layouts/ErpLayout.tsx](resources/js/Layouts/ErpLayout.tsx).

---

## 1. Arah Visual & Prinsip Desain

Sistem desain **Soft Pine & Lime** untuk **PT. Manggala Areta Solusindo** dirancang untuk dasbor operasional dan pemantauan pemilik berdensitas tinggi yang tenang, presisi, dan mudah dipindai:

- **Hijau Pinus Gelap (`#0C291B`) & Hijau Limau Lembut (`#EBF9D8` / `#9EE04B`)**: bilah navigasi kiri hijau pinus gelap yang kokoh, tombol aksi utama `pine-dark`, batang progres & garis grafik tren **Sage Teal** (`#3D7A68`), serta latar kartu sorotan KPI & antrean prioritas bernuansa hijau limau lembut di atas kanvas terang (`#F7FAF8`) dan kartu putih bersih (`#FFFFFF`).
- **Antrean kerja terlebih dahulu**: Prioritas Tindak Lanjut, Daftar PO & Pekerjaan Aktif, dan kartu hitung cepat ditempatkan di bagian atas sebelum analitik agar pengguna tahu harus menekan apa dalam hitungan detik.
- **Kepadatan data operasional**: tabel menjadi elemen utama halaman daftar/review; angka kuantitas, stok, harga, dan margin wajib rata kanan dengan `tabular-nums`. Nominal rupiah memakai awalan `Rp` dengan pemisah titik (`Rp13.133.700`); persentase memakai koma desimal (`19,68%`).
- **Bebas emoji default**: seluruh ikon menggunakan `<Icon name="..." />` (Lucide React) pada halaman SPA atau `<x-icon name="..." />` pada template cetak Blade. Dilarang memakai emoji Unicode di tombol, label, modal, flash message, atau PDF.

---

## 2. Token Desain (`@theme` di `resources/css/app.css`)

### Palet Warna (Soft Pine & Lime)

| Peran | Token Tailwind | Nilai Hex | Penggunaan |
|---|---|---|---|
| Primary / Pine Dark | `primary` / `pine-dark` | `#0C291B` | Jangkar navigasi sidebar, tombol aksi utama, penekanan prioritas |
| Pine Mid | `pine-mid` / `sidebar-hover` | `#153E2A` | Hover sidebar & tombol primer |
| Lime Tint | `lime-tint` / `lime-surface` / `primary-container` | `#EBF9D8` | Latar kartu KPI, item antrean prioritas, kartu performa RS |
| Lime Soft | `lime-soft` | `#9EE04B` | Penanda status aktif, badge antrean, aksen border (`lime-soft/60`) |
| Secondary / Sage Teal | `secondary` / `sage-teal` | `#3D7A68` | Batang progres, garis grafik tren, fokus input, tautan sekunder |
| Tertiary | `tertiary` | `#5D5248` | Aksen netral hangat (container `#EFECE7`) |
| Canvas | `canvas` | `#F7FAF8` | Latar halaman utama terang lembut |
| Surface Low / Muted | `surface-low` / `border-muted` | `#F0F5F2` / `#EBF1ED` | Permukaan tonal sekunder & pemisah halus |
| Surface Dim | `surface-dim` | `#E4ECE7` | Latar kartu redup & track progress |
| Ink | `ink` | `#16201A` | Teks utama & judul |
| Muted | `muted` | `#46574D` | Label sekunder & metadata |
| Outline | `outline` | `#667A6E` | Border kontrol dengan kontras memadai |
| Line / Border Subtle | `line` / `border-subtle` | `#DCE5DF` | Hairline border kartu, tabel, & pemisah |
| Sidebar Surface | `sidebar-surface` | `#0C291B` | Sidebar hijau pinus gelap (teks `#F2FBF5`, muted `#A7C9B4`) |
| Success | `success-bg` / `success-border` / `success-text` | `#EBF9D8` / `#9EE04B` / `#0C291B` | Status aktif, lunas, terkirim, aman |
| Warning / Amber | `warning-bg` / `warning-border` / `warning-text` | `#FFFBEB` / `#E5A952` / `#9A6312` | Menunggu verifikasi, stok menipis, draft |
| Danger / Coral | `danger-bg` / `danger-border` / `danger-text` | `#FDECEC` / `#F3C6C6` / `#BA1A1A` | Ditolak, dibatalkan, stok habis, error (`coral-text`: `#B85C5C`) |
| Info | `info-bg` / `info-border` / `info-text` | `#F0F5F2` / `#DCE5DF` / `#153E2A` | Diproses, informasi sistem, status AI |

Aturan status: selalu tampilkan teks status yang eksplisit; jangan mengandalkan warna saja.

### Tipografi

- **Body / Heading / Tabel (`font-sans`, `font-display`, `font-mono`)**: `Inter` (fallback `Inter Fallback`, sans-serif) secara menyeluruh untuk seluruh antarmuka.
- **Skala Tipografi**:
  - `text-h1`: `24px / 32px` (`-0.3px`, `700`) — judul halaman utama
  - `text-h2`: `20px / 28px` (`-0.2px`, `600`) — judul seksi
  - `text-h3`: `16px / 24px` (`-0.1px`, `600`) — sub-seksi / kartu
  - `text-body`: `14px / 22px` — isi teks & sel tabel standar
  - `text-small`: `12px / 18px` — metadata, filter, & catatan
  - `text-label`: `13px / 18px` (`600`) — label form & header tabel ringkas
- **Angka**: semua tabel & nominal (`kg`, `pcs`, `Rp`, `%`) memakai `font-variant-numeric: tabular-nums` (`.tabular`).

### Harga beli harian dan kontrak

Menu **Harga Beli** (khusus `super_admin`, tepat di atas **Harga Jual**) menyediakan dua tab: **Per bahan** (grafik harga harian + rata-rata bergerak 7 hari dan tabel rincian tanggal, jumlah, harga/satuan, serta sumber nota) dan **Belanja harian** (buku harga semua bahan per tanggal). Di **Harga Jual**, pisahkan tanggal berlaku kontrak dari rentang pembelian acuan. Tampilkan rata-rata tertimbang beserta satuan dan sumbernya dekat isian harga baru. Bedakan catatan pasar manual dari nota terkonfirmasi. Pemilik meninjau simulasi margin per bahan dan memilih sendiri kapan memakai saran. Pada layar sempit, pertahankan label, satuan dan tindakan di dekat nilai terkait.

### Radius & Elevasi

- `rounded-card`: `16px`, `rounded-input` / `rounded-btn`: `8px`, `rounded-full`: `9999px` (khusus badge/pill status)
- `shadow-card`, `shadow-bento`, `shadow-card-hover`, `shadow-well`, `shadow-popover`, `shadow-modal`, `shadow-glow` (elevasi berlapis netral `#16201A` dengan sorotan atas tipis `inset 0 1px 0`, dipasangkan hairline `border-ink/[0.06]`; utilitas `.bento-card`, `.bento-interactive`, dan `.surface-well`).

---

## 3. Arsitektur Layout & Shell Bersama

Aplikasi menggunakan **Inertia.js v3 + React 19 + TypeScript + Tailwind CSS v3**:

- **Shell Terautentikasi**: [ErpLayout.tsx](resources/js/Layouts/ErpLayout.tsx)
  - Sidebar kiri tetap (desktop) & drawer responsif (mobile/tablet) dengan navigasi berbasis role (`admin`, `gudang`, `customer` Portal RS).
  - Form pembelian dari Belanja mengutamakan jumlah, harga satuan dan subtotal. Tampilkan rincian kerusakan sesuai kebutuhan. Nama bahan pada draf harga membuka riwayat jika tersedia.
  - Pisahkan Harga Beli, Harga Jual, dan Katalog Bahan (SKU) dari tahap operasional dengan garis tipis sebelum Harga Beli (untuk `super_admin`) atau sebelum Harga Jual (untuk `admin`). Di Manajemen Akun, gabungkan tab Pengguna, Rumah Sakit, Pengajuan Akun, dan Reset Kata Sandi dengan badge permintaan tertunda.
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
- **Analitik (`Components/Dashboard/` & `Components/Analytics/` & `Components/Charts/`)**: `/admin/dashboard` menyajikan strip 4 KPI eksekutif dengan delta MoM dan disclosure `Rincian Penyusun KPI` ([ExecutiveKpiStrip.tsx](resources/js/Components/Dashboard/ExecutiveKpiStrip.tsx)), antrean prioritas ([ActionQueueCard.tsx](resources/js/Components/Dashboard/ActionQueueCard.tsx)), 2 sparkline harian keyboard-accessible ([MiniSparkline.tsx](resources/js/Components/Charts/MiniSparkline.tsx)), 4 tahap operasional satu baris, antrean PO aktif, wawasan umur piutang/DSO, funnel PO 6 tahap, dan progres target bulanan ([BiInsightPanels.tsx](resources/js/Components/Dashboard/BiInsightPanels.tsx), memakai native `<progress class="mas-progress">`), performa RS terpadu dengan panel rincian inline ([HospitalPerformanceSection.tsx](resources/js/Components/Dashboard/HospitalPerformanceSection.tsx)), serta CTA ke `/admin/margin`. `/admin/margin` dan `/admin/analytics` memuat 3 tab penuh tanpa accordion tertutup (`Grafik & Margin` dengan form edit target bulanan Pemilik, `Rekonsiliasi & Laporan`, `Risiko Harga & Biaya Lain`) beserta grafik batang proporsional ([FulfillmentRatioChart.tsx](resources/js/Components/Charts/FulfillmentRatioChart.tsx)) dan konfirmasi audit/biaya ([OperationsExpenseSection.tsx](resources/js/Components/Analytics/OperationsExpenseSection.tsx)). `ActionQueueCard` dan `.mas-progress` juga dipakai untuk kualitas pengiriman Gudang dan ringkasan belanja Portal RS.
- **Feedback Muat Halaman (`Layouts/ErpLayout.tsx`)**: saat navigasi GET / pergantian filter Inertia aktif (`> 80ms`), tampilkan `BentoPageSkeleton` (`.skeleton-surface` + `.skeleton-shape`, hormat `prefers-reduced-motion` dan `forced-colors`) di dalam `<main>` pengganti garis loading atas.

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

Portal RS dan halaman masuk memakai palet biru. Login desktop menampilkan foto armada dengan pembesaran perlahan dan teks rata tengah di kiri. Logo dan formulir berada di panel putih di kanan. Ponsel langsung menampilkan formulir dan tautan alur kerja. Animasi mengikuti preferensi pengurangan gerak. Tanggal pesanan disorot di samping judul langkah pertama dan di bawahnya pada ponsel. Dashboard RS menampilkan dua kartu dan lima pesanan terbaru.

Pada formulir PO, tanggal pesanan disorot biru. Pemberitahuan di atas ringkasan mengarahkan pengguna ke baris pertama yang perlu diperiksa. Harga kontrak per satuan tampil di bawah nama barang pada tabel PO. Tombol Hapus muncul di samping catatan jika ada beberapa baris.
