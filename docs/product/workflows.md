# Alur Operasional & Use Cases — PT MAS Supply

## FR-02 · Pemeriksaan PO

Saat Admin membuka kembali PO yang telah disetujui, halaman tinjauan menampilkan baris pesanan terkini beserta revisi yang disetujui dan harga kontrak yang tersimpan. Berkas asli tetap tersedia untuk membandingkan perubahan. Nilai pesanan dapat berbeda dari nota jika jumlah yang dikirim berbeda. Nama bahan nonaktif tetap terlihat di PO yang disetujui. Katalog pilihan hanya memuat bahan aktif.

Dari portal, sistem menampilkan nomor PO otomatis sebelum unggahan atau input pesan. Nomor RS yang terbaca dari dokumen atau pesan disimpan untuk Admin tanpa perlu diisi customer. Tanggal kirim wajib diisi sebelum ekstraksi. Portal menampilkan estimasi harga hari ini. Sistem menetapkan tanggal PO saat customer mengonfirmasi pengajuan, termasuk bila draf dibuat pada hari sebelumnya. Admin dapat mengoreksi tanggal saat review. Jika tanggal di luar periode terbit, portal menampilkan estimasi periode terakhir sebelum tanggal PO, atau menunda estimasi bila belum ada periode yang dapat dipakai.

Admin memilih RS dan mengunggah sumber, menempel pesan, atau memilih Input manual. Di portal, akun menentukan RS dan konfirmasi customer hanya mengirim draf untuk ditinjau Admin. Perbedaan nama RS yang terbaca dan kemungkinan duplikasi menjadi peringatan untuk Admin. Periksa PO terdahulu sebelum memutuskan apakah dokumen merupakan revisi.

Pada draf manual, Admin dapat menempel satu pesan WhatsApp dan memilih **Baca dengan Gemini**. Pesan dikirim ke Gemini. Hasil baca ditambahkan ke tabel tanpa mengganti baris yang sudah diketik. Periksa kemungkinan baris ganda. Pesan dan hasil ekstraksi tersimpan pada draf. Koreksi manual di layar baru tersimpan saat persetujuan. Jika pembacaan gagal, coba lagi atau lanjutkan secara manual.

Customer wajib mengisi satuan yang tidak tercantum pada sumber. Pemilihan barang hanya menyarankan satuan dan tidak mengubah isian. Barang belum terpetakan tetap dapat dikirim kepada Admin. Ringkasan di atas tabel dapat menyaring baris yang perlu diperiksa.

Pada kolom SKU Katalog, ketik potongan nama barang atau kategori lalu pilih barang sesuai satuan. Pencarian mengabaikan huruf besar dan kecil. Jika tidak ada teks yang cocok, daftar hasil kosong. Customer dapat menyerahkan item yang belum cocok kepada Admin.

Gunakan **Tampilkan yang bermasalah** untuk meninjau padanan, satuan, jumlah dan harga. Untuk barang belum terpetakan, buka pencarian katalog. Kandidat terdekat muncul di bagian atas daftar. Admin memeriksa harga usulan dan memilih **Simpan dan gunakan**. Barang langsung masuk master dan harga ditambahkan hanya ke periode tanggal PO untuk semua RS, termasuk pada cetak ulang penawaran. Penambahan ini memerlukan periode yang mencakup tanggal PO. Penolakan PO tidak membatalkan penambahan ini. Pemetaan dari layar review hanya berlaku untuk PO ini. Alias lama tetap dipakai untuk mencocokkan barang.

PO manual dan simulasi memakai tanggal pembuatan. PO dari dokumen atau WA memakai tanggal yang terbaca atau tanggal penerimaan draf jika kosong. Gunakan **Koreksi** bila tanggal keliru. Persetujuan dicatat terpisah. Tanggal PO menentukan periode harga. Pilih barang master aktif untuk setiap baris, lengkapi jumlah positif dan cocokkan satuan. Harga dokumen hanya pembanding. Persetujuan menghasilkan satu pesanan terkonfirmasi dan nomor nota. Penolakan tidak membuat pesanan.

Dokumen ini memetakan alur kerja bisnis utama, pengelolaan master data, serta transisi status pada sistem **PT MAS Supply (FoodFlow Vol 2)**. Kebutuhan bisnis tingkat tinggi / PRD dikelola terpisah oleh PM.

---

## FR-03 · Revisi pesanan

1. Buka detail pesanan dan periksa RS, tanggal kirim, nomor PO dan versi. RS mengajukan melalui portal. Admin dapat menyalin pesan WhatsApp sebagai bukti dan mengisi perubahan manual atau meminta bantuan Gemini.
2. Pilih tambah, kurangi, ubah jadi atau batalkan barang. Periksa satuan, jumlah akhir dan selisih nilai. Tambahkan barang baru secara manual dari katalog periode asal. Minimal satu barang harus tersisa.
3. Satu pengajuan menunggu keputusan per pesanan. Admin memilih Setujui revisi atau mengisi alasan lalu memilih Tolak. Keputusan tersimpan di riwayat. Hanya persetujuan yang mengubah versi dan total PO. Periksa kembali angka realisasi untuk baris yang berubah.
4. Selesaikan pengajuan sebelum menandai Delivered. Selisih jumlah pesanan belum memperhitungkan cadangan dan pembelian.

## FR-04 · Daftar belanja

Pada tampilan Gabungan, Admin memilih PO lalu menekan **Simpan pilihan untuk Gudang**. Perubahan terbatas pada hasil pencarian yang tampil. Gudang memuat ulang halaman untuk melihat pilihan tersebut. Filter lokal tidak memengaruhi cadangan. Setelah nota pembelian dialokasikan, sisa belanja berkurang sesuai alokasi.

1. Buka Daftar Belanja. Pilih jadwal kirim, cari RS atau nomor PO dan centang pesanan yang akan dibeli. Beralih ke Per PO untuk memeriksa satu pesanan. Pilih Semua tanggal untuk melihat juga keterlambatan.
2. Buka rincian barang. Stok bebas merupakan saldo bersama setelah cadangan seluruh PO aktif, termasuk di luar filter. Periksa fisik sebelum mengonfirmasi jumlah cadangan. Isi nol untuk melepasnya. Abaikan tidak menyimpan perubahan.
3. Cetak atau unduh TXT sesuai pilihan. Hanya konfirmasi cadangan mengubah sisa belanja. Pengurangan fisik terjadi saat Delivered. Persetujuan revisi dapat mengurangi atau melepas cadangan.

## FR-05 · Pembelian dan alokasi

1. Admin membuka Daftar Belanja → Alokasi pembelian → Catat pembelian. Isi manual atau baca foto/PDF dengan Gemini. Periksa nama, satuan, jumlah dibeli, jumlah layak, rusak, harga beli dan selisih nota. Nama toko opsional. Pilih Terapkan hasil AI atau Pertahankan isian manual. Hentikan AI jika perlu tanpa kehilangan lampiran. Hasil AI tetap draf sampai disimpan. Jika ada peringatan ganda, periksa nomor penerimaan sebelumnya. Konfirmasikan pembelian manual berbeda hanya jika memang ada dua transaksi. Berkas identik tidak dapat disimpan dua kali.
2. Gudang memeriksa penerimaan. Hanya barang layak yang dikonfirmasi menambah saldo. Kekurangan terhadap nota = dibeli − layak − rusak.
3. Admin memilih PO di Daftar Belanja dan memilih baris nota. Tanggal paling awal diprioritaskan. Jika tidak cukup untuk satu tanggal, bagi manual. Periksa sisa dan simpan. Saldo fisik tidak berkurang saat alokasi.
4. Detail penerimaan menampilkan tujuan dan jumlah belum dialokasikan. Detail PO menunjukkan asal nota. Sisa nota adalah kuantitas tanpa tautan PO dan tetap dibatasi saldo gudang bebas saat dialokasikan.

## FR-06 · Realisasi pengiriman

Di portal RS, buka **Riwayat & Nota → Detail pesanan → Unduh Draf Nota PDF** saat Confirmed atau Preparing. Draf memakai jumlah PO yang disetujui dan nomor versi. Unduh ulang setelah revisi disetujui. Saat Delivered, tombol berubah menjadi **Unduh Nota Final PDF** dengan jumlah realisasi. Hanya nota final yang dapat direkap.

Jumlah di atas PO ditolak. Sebelum realisasi, ajukan revisi dan tunggu persetujuan. Untuk tambahan setelah realisasi, buat PO tambahan. Koreksi jumlah dalam batas PO hanya dapat dilakukan Admin dengan alasan, sebelum penagihan. Riwayat koreksi tersedia pada detail pesanan.

Periksa ketersediaan setelah cadangan PO lain. Pilih Isi sesuai PO atau koreksi jumlah. Tanggal realisasi diisi hari ini dan bisa disesuaikan sebelum konfirmasi pertama. Nota draf menunjukkan jadwal. Nota final dan invoice menggunakan realisasi. Admin dapat membatalkan sebelum realisasi dengan alasan setelah menyelesaikan revisi tertunda. Pembatalan melepas cadangan tanpa menghapus pembelian. Koreksi turun membatasi alokasi penerimaan sesuai jumlah terkirim per baris. Laporan menandai alokasi lama yang berlebih untuk diperiksa.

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
| Invoice Bulanan (`/monthly-invoices` & `/portal/invoices`) | Seleksi nota, siapkan/rekap ulang draf, terbitkan, tandai terkirim, koreksi audit, verifikasi pelunasan & bukti privat, tandai nota berselisih | Tidak | Lihat & unduh Invoice PDF final milik RS sendiri (tanpa draf/bukti internal) |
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
- Di **Harga Jual**, buat draf, periksa harga dan terbitkan. Nilai lama hanya membantu pengisian draf pertama. Ubah harga berikutnya melalui periode baru. Semua RS memakai daftar yang sama.
- Saat ada jeda, tampilkan harga periode terbit sebelumnya dan setujui bersama PO. Jika tidak ada periode sebelumnya, dokumen dan pesan tetap bisa diajukan, tetapi persetujuan dan order API harus menunggu harga terbit. Barang tanpa harga atau satuan berbeda tetap memblokir persetujuan. Pesanan API mempertahankan harga saat pengajuan.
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

Daftar harga RS hanya untuk dilihat. Portal menerima unggahan PO atau teks. Sistem SIMRS eksternal mengirim pesanan melalui REST API `POST /api/v1/supply-orders` dengan `Idempotency-Key`.

---

## 4. Alur Inti 2: Pemenuhan Pengiriman & Nota Kirim (`SupplyOrder`)

Transisi status `SupplyOrder` dijaga dengan `DB::transaction()` dan `lockForUpdate()`:

1. **Draft / Pending** -> Admin melakukan konfirmasi pesanan (`POST /supply-orders/{id}/confirm`) menjadi **Confirmed**.
2. **Confirmed** -> Admin atau Gudang memproses pengiriman (`POST /supply-orders/{id}/fulfill`) dengan mengisi kuantitas terkirim riil, kondisi/selisih jika ada, serta catatan pengiriman -> status menjadi **Delivered**.
3. Saat `fulfill` berhasil:
   - Mutasi stok keluar (`OUT`) tercatat pada `ingredient_stock_transactions` dan mengurangi `ingredients.current_stock`.
   - **Nota Kirim PDF** (`/supply-orders/{id}/nota-pdf`) tersedia untuk Admin dan Gudang setelah nota terbit, serta untuk RS pemilik pesanan hanya setelah status menjadi **Delivered**.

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

## 6. Alur Inti 4: Rekap Invoice Bulanan (FR-07) & Dashboard Margin BI

1. **Seleksi Nota & Draf Invoice** (`GET /monthly-invoices`, `POST /monthly-invoices/generate`, dan jadwal otomatis akhir bulan `ptmas:generate-monthly-invoice-drafts`): Admin memilih RS dan bulan realisasi (`delivered_at`, cadangan `delivery_date` berlabel jadwal lama untuk nota Delivered tanpa realisasi, format `YYYY-MM`). Sistem mengelompokkan pesanan menjadi **Siap Ditagih**, **Nota Batal**, **Sudah Tertagih**, **Masih Berselisih** (`supply_orders.billing_dispute_reason`), dan **Belum Terkirim**. Rekap ulang hanya menarik nota layak baru tanpa membuat invoice kosong atau duplikasi. Hitungan siap ditagih mencakup nota terkirim untuk RS aktif yang belum masuk invoice dan bebas sengketa. Daftar pesanan memakai bulan berjalan, sedangkan dasbor mengikuti bulan pilihan.
2. **Siklus Status & Penerbitan** (`Draf` -> `Diterbitkan` -> `Terkirim` -> `Lunas`):
   - `POST /monthly-invoices/{id}/refresh-draft`: menyinkronkan ulang nota pada draf (melepas nota batal/berselisih dan menarik nota layak baru, serta menolak bila hasil kosong/negatif). Jika tidak ada lagi nota layak tersisa, Admin dapat membuang draf melalui `DELETE /monthly-invoices/{id}/draft` untuk melepas seluruh nota terkait secara atomik.
   - `POST /monthly-invoices/{id}/issue`: memeriksa ulang kelayakan setiap nota dalam transaksi terkunci, menetapkan tanggal terbit, termin RS saat terbit (default 30 hari, minimal 0), dan jatuh tempo berdasarkan tanggal terbit ditambah termin dalam hari kalender. Nilai draf hanya estimasi. Sistem menyimpan termin final, lalu mencatat piutang satu kali. Kolom `notes` bersifat catatan internal Admin dan tidak dicetak pada PDF RS.
   - `POST /monthly-invoices/{id}/mark-sent`: mencatat pengiriman manual setelah Admin mengirim PDF melalui WhatsApp/email. Mengunduh PDF tidak mengubah status atau piutang.
3. **Koreksi, Jatuh Tempo & Pelunasan**:
   - Koreksi tagihan (`POST /monthly-invoices/{id}/corrections`) mewajibkan `operation_id` anti-duplikat (pengulangan identik bersifat idempoten, sedangkan pemakaian ulang ID dengan nominal/alasan berbeda ditolak) dan mencatat `adjustment_amount` serta `audit_trail` tanpa mengubah nilai nota asli (`supply_orders`).
   - Peringatan lewat jatuh tempo dihitung dari `due_date` terhadap tanggal berjalan untuk status `issued`/`sent` tanpa mengubah jumlah tagihan (dasar hitung hari menunggu konfirmasi mitra). Tanggal terbit (`issue_date`) paling awal sama dengan tanggal realisasi pengiriman terakhir dalam draf dan paling lambat hari ini.
   - Bukti transfer (`POST /monthly-invoices/{id}/payment-proof`) disimpan privat khusus Admin (terkunci setelah status `paid`), tidak otomatis melunasi invoice, dan bukti PDF dikirim sebagai unduhan `attachment` dengan header `Content-Security-Policy: default-src 'none'; sandbox` serta `X-Content-Type-Options: nosniff`. Pelunasan (`POST /monthly-invoices/{id}/mark-paid`) mensyaratkan status `sent`, tanggal bayar antara `issue_date` s.d. hari ini, serta kecocokan nominal terhadap `total_amount` secara idempoten; selisih nominal mempertahankan status belum lunas.
   - Customer dari RS aktif hanya dapat melihat dan mengunduh PDF invoice berstatus final (`issued`, `sent`, `paid`) milik RS sendiri melalui `/portal/invoices` dan `/monthly-invoices/{id}/pdf`.
### Dashboard Margin & Analitik BI (FR-08)
3. **Dashboard Margin & Analitik BI** (`/admin/margin` & `/admin/dashboard`):
   - **Riwayat & Indikator Risiko Harga (`FR-08.01`, `FR-08.02`)**: Menghitung harga beli terakhir, minimum, maksimum, rata-rata tertimbang periode, dan jumlah transaksi dari `material_receipts` terkonfirmasi terhadap harga jual terbit pada akhir bulan terpilih (atau hari ini bila lebih awal). Seluruh transaksi di hari yang sama dipertahankan, dan bila harga pada tanggal beli terakhir berbeda, sistem menahan harga terakhir serta indikator margin sampai urutannya jelas. Panel tren harga beli aktual vs kontrak dan ringkasan kontribusi RS memakai ambang risiko PRD seragam (`15% / 10% / 0%` berbasis nilai mentah sebelum pembulatan, serta membedakan harga jual kosong vs nol).
   - **Biaya Operasional (`FR-08.03`)**: Kategori `shipping` (ongkir), `manpower`, `waste`, `transport`, dan `other` dicatat di tingkat usaha menurut `expense_date` tanpa dibagi ke RS/barang.
   - **Laporan 3 Tingkat & Metode Pilot HPP (`FR-08.04`, `FR-08.06`)**: Menyajikan tab `Ringkasan Usaha`, `Per Rumah Sakit`, dan `Per Barang` berbasis rata-rata tertimbang bergerak (`average_unit_cost` / `inventory_value` / `cost_incomplete` / `unit_cost_snapshot`) yang diberi label **Estimasi**. Pengiriman `SupplyOrderController::fulfill()` memblokir pengiriman melebihi saldo stok secara atomik serta memisahkan resolusi biaya per baris (`0 -> N` dan `5 -> 0 -> 4`). Koreksi invoice final (`adjustment_amount`) direkonsiliasi di tingkat Usaha dan Per Rumah Sakit (`Omzet Bruto Nota`, `Koreksi Invoice Final`, `Omzet Terkoreksi`), sedangkan tab Per Barang menampilkan omzet bruto nota beserta catatan koreksi invoice belum dialokasikan ke barang. Baris tanpa biaya (`is_cost_complete = false`) tetap menampilkan omzet terverifikasi tanpa menyajikan laba parsial pada ringkasan, grafik, maupun detail/daftar order. Rincian barang menampilkan alokasi fisik FR-05 (`receipt_allocations`) beserta tautan pesanan dan penerimaan. Riwayat penerimaan umum tampil terpisah. Alokasi tidak mengubah HPP historis.
   - **Rekonsiliasi Waktu (`FR-08.05`)**: Memisahkan omzet terkoreksi (`delivered_at`/`delivery_date` + koreksi invoice final periode), pembelian (`purchase_date`, fallback `purchase_orders.order_date` lalu `receipt_date` dengan catatan transparan), uang masuk (`paid_date`/`paid_at`), piutang akhir periode (invoice final historis yang hanya membalik koreksi pasca-terbit sesudah akhir periode), dan beban operasional (`expense_date`). Nilai pembelian mengikuti jumlah pada nota dikali harga satuan terverifikasi yang dibulatkan ke dua desimal sebelum dikalikan. Harga fisik yang hilang tidak menambah jumlah barang yang kurang. Nilai fisik mencakup barang baik dan rusak. Kekurangan pada nota dihitung sekali, terpisah dari stok dan HPP. Penerimaan lama tanpa rincian nota memakai nilai fisik.
   - Admin juga tetap dapat memperbarui harga beli pasar (`POST /admin/market-prices`) dan melihat 4 grafik interaktif (tren harga beli aktual vs kontrak, margin per RS, top item, dan rasio retur). Tren hanya memakai nota pembelian terverifikasi hingga akhir bulan pilihan. Harga terakhir dari bulan sebelumnya diberi penanda. Log pasar opsional dan harga master tidak mengisi grafik atau indikator saat nota belum tersedia. Akurasi pengiriman kosong jika belum ada baris terkirim.

---

## 7. Alur Inti 5: Manajemen Akun, 2FA & Ekspor Data

- **Onboarding Staf/RS**: Pengguna baru dapat dibuat langsung oleh Admin (`/admin/users/create`) atau diajukan melalui formulir `/account-request` untuk disetujui/ditolak Admin.
- **Lupa Kata Sandi**: Didukung mekanisme persetujuan reset Admin (`/admin/password-resets`) dan token reset standar, disertai pencabutan sesi/token aktif via `UserSessionRevocationService`.
- **Keamanan Akun**: 2FA TOTP + recovery codes tersedia di `/profile`, penonaktifan user langsung mencabut seluruh sesi & Sanctum token.
- **Ekspor**: Modul `customers` (Admin), `ingredients` (Admin + harga beli / Gudang tanpa harga beli), dan `suppliers` (Admin & Gudang) mendukung format CSV streaming (`lazyById(100)`), Excel CSV, PDF/Print bertanda tangan (`sessionStorage`), dan Background Queue (`ExportDataJob`).

## Validasi lokal NFR-04, NFR-05 dan NFR-07

- NFR-04. Uji daftar belanja 500 SKU, 4 PO, 2 RS, satu Admin, SQLite lokal pada Core i3-1220P. Setelah 3 pemanasan, 25 permintaan Laravel menghasilkan p95 141,10 ms dengan 11 kueri. Batas otomatis 3 detik berlaku untuk respons aplikasi, tanpa latensi jaringan, render browser atau AI.
- NFR-05. Jalankan `python -m pytest tests/e2e/test_supply_layout.py --base-url URL_DEMO` hanya pada lingkungan demo dengan penyimpanan privat terpisah. Uji membuat draf CSV. Delapan kasus Chromium lulus pada ukuran 390 ? 844 dan 1440 ? 900, termasuk koreksi jumlah dan perpindahan Gabungan/Per PO. UAT perangkat fisik masih diperlukan.
- NFR-07. Pada data demo dengan CSV sintetis yang ditautkan khusus untuk pengujian, hasil restore mempertahankan INV-202612-0001 senilai Rp3.147.500, NT-20261211-0003, SO-20261211-0003 dan checksum sumber. Berkas berubah dan tujuan yang sudah ada ditolak. Ikuti [prosedur pemulihan](../architecture/database.md#pemulihan-sqlite-untuk-pilot).

---

## 8. Draf Alur Tambahan Requirement 4 (Validasi Mitra)

1. **Pemecahan PO Campuran & Peruntukan (Tahap 2 — Belum Diimplementasikan)**:
   - **Sudah Diputuskan**: Satu PO hanya memiliki satu peruntukan (`pasien`, `dokter`, atau `karyawan`). Jika sumber PO berisi campuran peruntukan, saat persetujuan sistem memecah otomatis menjadi beberapa `SupplyOrder` terpisah, masing-masing dengan ID PO baru (reset nomor urut harian + identitas RS, tanpa akhiran) dan Nota tersendiri. Pesanan susulan juga mendapat ID baru.
   - **Belum Dikonfirmasi**: Apakah kategori `Umum` diperlukan dan apakah `MonthlyInvoice` tetap satu per RS atau dipisah per peruntukan.
2. **Impor Excel Harga Kontrak per RS (Tahap 3 — Menunggu Contoh File)**:
   - **Sudah Diputuskan**: Tiap RS memiliki daftar barang & harga kontrak sendiri (periode bulanan atau tahunan). Impor menghasilkan draf untuk diperiksa; barang yang tidak cocok ditandai eksplisit (bukan ditebak).
   - **Masih Usulan**: Admin memetakan padanan manual atau menambah bahan baru dari layar pratinjau draf.
3. **Pemisahan Tiga Tanggal (Tahap 4 — Sebagian)**:
   - **Sudah Diputuskan**: Tanggal dokumen PO asli tidak boleh tertimpa dan dibedakan dari tanggal input sistem serta tanggal kirim.
   - **Masih Usulan**: Harga kontrak mengacu ke tanggal dokumen PO; bulan omzet & invoice mengacu ke tanggal realisasi kirim.
4. **Daftar Belanja & Dashboard Admin (Tahap 1 & 5 — Terimplementasi di `design`)**:
   - **Sudah Diputuskan**: Daftar Belanja default per RS dengan rincian PO langsung terbuka; Dashboard Admin menampilkan prioritas PO masuk, ringkasan RS & omzet, kartu terpisah Omzet / Estimasi HPP / Estimasi Margin, serta Omzet per RS yang dapat diklik hingga nota & sumber pembelian.
   - **Masih Usulan**: Pertahankan atau sederhanakan mode Gabungan pada Daftar Belanja.
   - **Ditunda**: Penyesuaian akses harga Admin/Gudang serta rumus final omzet, HPP, margin, dan pajak.
