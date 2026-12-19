# Alur Operasional & Use Cases — PT MAS Supply

Dokumen ini memetakan alur kerja bisnis utama, pengelolaan master data, serta transisi status pada sistem **PT MAS Supply (FoodFlow Vol 2)**. Kebutuhan bisnis tingkat tinggi / PRD dikelola terpisah oleh PM.

---

## 1. Matriks Akses Modul per Role

| Modul / Alur | Admin | Gudang | Customer (Portal RS) |
|---|---|---|---|
| Dashboard Margin & Analitik BI (`/admin/margin`) | Penuh | Tidak | Tidak |
| Manajemen Pengguna, Reset Password & Pengajuan Akun | Penuh | Tidak | Tidak |
| Master Rumah Sakit & Harga Kontrak (`/customers`) | Penuh | Tidak | Lihat katalog kontrak sendiri (`/portal/catalog`) |
| Master Bahan Baku / SKU (`/ingredients`) | Penuh + `selling_price`, `standard_price`, Impor CSV | Lihat/edit operasional + stok (**tanpa harga beli & tanpa impor CSV**) | Tidak |
| Master Vendor / Pasar (`/suppliers`) | Penuh | Lihat daftar & detail | Tidak |
| Purchase Order Vendor (`/purchase-orders`) | Penuh | Tidak | Tidak |
| Penerimaan Fisik Bahan (`/material-receipts`) | Buat/edit/batal draft + lihat | Konfirmasi / Tolak penerimaan fisik (**tanpa harga beli**) | Tidak |
| Kartu Stok & Penyesuaian (`/stock-cards`, `/stock-adjustments`) | Lihat kartu stok | Lihat kartu stok + catat penyesuaian opname | Tidak |
| Intake PO Multi-Format (`/order-intakes` & `/portal/intakes`) | Input, review, approve, reject | Tidak | Unggah PO, crosscheck/revisi draft, submit, batal draft |
| Pesanan Suplai & Nota PDF (`/supply-orders` & `/portal/orders`) | Lihat, konfirmasi, tandai kirim, unduh Nota PDF | Lihat, tandai kirim/fulfill, unduh Nota PDF | Lihat pesanan sendiri + unduh Nota PDF sendiri |
| Invoice Bulanan (`/monthly-invoices` & `/portal/invoices`) | Generate, lihat, tandai lunas, unduh PDF | Tidak | Lihat & unduh Invoice PDF milik RS sendiri |
| Ekspor Data (`/export/{module}/{format}`) | `customers`, `ingredients` (+harga beli), `suppliers` | `ingredients` (**tanpa harga beli**), `suppliers` | Tidak |

---

## 2. Pengelolaan Master Data

### A. Master Bahan Baku / SKU (`ingredients`)
- Menyimpan nama bahan, kategori, satuan baku, `current_stock`, `minimum_stock`, `selling_price` (harga jual standar), `standard_price` (harga beli pasar — khusus Admin), catatan, dan status aktif.
- Status stok dihitung konsisten: **Habis** (`<= 0`), **Kritis/Menipis** (`<= minimum_stock`), dan **Aman** (`> minimum_stock`).
- Perubahan saldo stok tidak dilakukan lewat edit bebas angka stok, melainkan melalui mutasi teraudit (`IN` penerimaan, `OUT` pengiriman suplai, `ADJUSTMENT` opname).
- Perubahan harga beli pasar oleh Admin dicatat ke `ingredient_price_logs` untuk analitik tren harga BI.
- Impor massal CSV (`POST /ingredients/import`) khusus Admin, dibaca streaming (`fgetcsv`) dengan batas maksimal 1.000 baris per unggahan, serta mendukung eksekusi sinkron atau background queue (`ProcessIngredientImport`).

### B. Master Rumah Sakit, Harga Kontrak & Alias (`customers`, `customer_item_prices`, `customer_item_aliases`)
- Setiap RS klien memiliki profil kontak, kota, kanal PO utama (`image`, `pdf`, `excel`, `text`, `manual`), termin pembayaran (`payment_term_days`), dan status aktif.
- Harga jual per RS ditentukan oleh `customer_item_prices` (berdasarkan rentang tanggal berlaku) dengan fallback ke `ingredients.selling_price` — **tidak pernah jatuh ke `standard_price` (harga beli pasar)**.
- Penamaan barang berbeda antar-RS (mis. *"Ikan Dori Fil"*, *"Ayam Potong 10"*) dipetakan melalui `customer_item_aliases` agar ekstraksi PO otomatis langsung mengenali SKU katalog internal.

### C. Master Vendor / Pasar (`vendors`, model `Supplier`)
- Mencatat pemasok bahan (pasar induk, distributor frozen food, suplier sayur/daging) yang menjadi rujukan transaksi `PurchaseOrder` dan `MaterialReceipt`.

---

## 3. Alur Inti 1: Pemesanan RS & AI PO Multi-Format (2-Step Crosscheck)

```text
RS Unggah PO (Foto/PDF/Excel/CSV/Teks WA) atau Pilih Katalog
        │
        ▼
Ekstraksi & Pencocokan Otomatis
(GeminiOrderParser / SpreadsheetOrderParser / LocalTextOrderParser -> OrderItemMatcherService)
        │
        ▼
[Status: draft] Layar Crosscheck Split-Screen RS (/portal/intakes/{id}/review)
 - RS melihat preview dokumen asli vs tabel item hasil baca
 - RS bebas ubah qty, satuan, pilih SKU kontrak, tambah/hapus baris, & tambah catatan
 - Harga `po_unit_price` dari PO tetap dipertahankan jika ada
        │
        ├── RS klik "Batalkan Draft" -> DELETE /portal/intakes/{id}
        │
        ▼ RS klik "Konfirmasi & Kirim ke PT MAS" (POST /portal/intakes/{id}/submit)
[Status: pending_review] Antrean Review Admin PT MAS (/order-intakes/{id}/review)
        │
        ├── Admin Tolak (POST /order-intakes/{id}/reject) -> [Status: rejected]
        │
        ▼ Admin Setujui (POST /order-intakes/{id}/approve)
[Status: approved] -> Terbit SupplyOrder baru (transaksional via OrderIntakeApprovalService)
```

Alternatif cepat: RS juga dapat memesan langsung dari katalog harga kontrak (`/portal/orders/create` -> `POST /portal/orders/catalog`) tanpa unggah berkas, atau sistem SIMRS eksternal mengirim pesanan melalui REST API `POST /api/v1/supply-orders` dengan `Idempotency-Key`.

---

## 4. Alur Inti 2: Pemenuhan Pengiriman & Nota Kirim (`SupplyOrder`)

Transisi status `SupplyOrder` dijaga dengan `DB::transaction()` dan `lockForUpdate()`:

1. **Draft / Pending** -> Admin melakukan konfirmasi pesanan (`POST /supply-orders/{id}/confirm`) menjadi **Confirmed**.
2. **Confirmed** -> Admin atau Gudang memproses pengiriman (`POST /supply-orders/{id}/fulfill`) dengan mengisi kuantitas terkirim riil, kondisi/selisih jika ada, serta catatan pengiriman -> status menjadi **Delivered**.
3. Saat `fulfill` berhasil:
   - Mutasi stok keluar (`OUT`) tercatat pada `ingredient_stock_transactions` dan mengurangi `ingredients.current_stock`.
   - **Nota Kirim PDF** (`/supply-orders/{id}/nota-pdf`) tersedia untuk Admin, Gudang, dan RS pemilik pesanan, lengkap dengan detail item dan catatan pengiriman.

---

## 5. Alur Inti 3: Pengadaan Vendor, Penerimaan Fisik & Kartu Stok

1. **Admin membuat Purchase Order** (`POST /purchase-orders`) ke vendor terpilih dengan daftar bahan, kuantitas, dan harga beli (`unit_price`). Status awal `draft` / `ordered`.
2. **Admin membuat Draft Penerimaan Bahan** (`POST /material-receipts`) tertaut ke PO atau penerimaan langsung -> status `pending_confirmation` (belum menambah stok).
3. **Gudang memverifikasi fisik barang tiba**:
   - Konfirmasi (`POST /material-receipts/{id}/confirm`): dikunci `lockForUpdate()` pada `MaterialReceipt` dan parent `PurchaseOrder`. Menolak otomatis jika PO sudah `cancelled` atau `received`. Hanya item berkondisi **Baik** yang menambah `current_stock` dan menulis transaksi `IN` di `ingredient_stock_transactions`. Status PO diperbarui otomatis ke `partially_received` atau `received` sesuai `receiptProgress()`.
   - Penolakan (`POST /material-receipts/{id}/reject`): wajib menyertakan alasan penolakan, tidak mengubah stok maupun PO.
4. **Penguncian status manual PO** (`PATCH /purchase-orders/{id}/status`):
   - Menolak perubahan manual ke `received` bila belum ada penerimaan terkonfirmasi penuh (`is_fully_received`).
   - Menolak pembatalan (`cancelled`) bila PO sudah memiliki penerimaan bahan terkonfirmasi.
5. **Penyesuaian Stok (Opname)**: Gudang mencatat selisih fisik vs sistem melalui `/stock-adjustments/create` sehingga seluruh riwayat mutasi tetap terlacak di `/stock-cards`.

---

## 6. Alur Inti 4: Rekap Invoice Bulanan & Dashboard Margin BI

1. **Generate Invoice Bulanan** (`POST /monthly-invoices/generate`): Admin memilih RS dan periode `YYYY-MM`. `MonthlyInvoiceService` menghimpun seluruh `SupplyOrder` berstatus `delivered` pada bulan tersebut tanpa duplikasi dan menerbitkan `MonthlyInvoice` (dengan jatuh tempo sesuai `payment_term_days` RS).
2. **Unduh & Pelunasan Invoice**:
   - Admin dan RS pemilik dapat mengunduh dokumen resmi melalui `/monthly-invoices/{id}/pdf`.
   - Admin menandai pembayaran lunas via `POST /monthly-invoices/{id}/mark-paid` secara idempoten.
3. **Dashboard Margin & Analitik BI** (`/admin/margin`):
   - Admin memperbarui harga beli pasar (`POST /admin/market-prices`) dan mencatat biaya operasional (`POST /admin/expenses`).
   - `MarginAnalyticsService` memisahkan **Omzet Terealisasi (`delivered`)** dari **Pipeline Pesanan Berjalan**, menghitung margin kotor & bersih, serta menyajikan 4 grafik interaktif: tren harga pasar vs harga kontrak, perbandingan margin per RS, top item (berdasarkan omzet/margin/qty), dan rasio kondisi penerimaan/retur.

---

## 7. Alur Inti 5: Manajemen Akun, 2FA & Ekspor Data

- **Onboarding Staf/RS**: Pengguna baru dapat dibuat langsung oleh Admin (`/admin/users/create`) atau diajukan melalui formulir `/account-request` untuk disetujui/ditolak Admin.
- **Lupa Kata Sandi**: Didukung mekanisme persetujuan reset Admin (`/admin/password-resets`) dan token reset standar, disertai pencabutan sesi/token aktif via `UserSessionRevocationService`.
- **Keamanan Akun**: 2FA TOTP + recovery codes tersedia di `/profile`, penonaktifan user langsung mencabut seluruh sesi & Sanctum token.
- **Ekspor**: Modul `customers` (Admin), `ingredients` (Admin + harga beli / Gudang tanpa harga beli), dan `suppliers` (Admin & Gudang) mendukung format CSV streaming (`lazyById(100)`), Excel CSV, PDF/Print bertanda tangan (`sessionStorage`), dan Background Queue (`ExportDataJob`).
