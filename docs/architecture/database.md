# Kamus data PT MAS Supply (FoodFlow Vol 2)

`monthly_targets` menyimpan satu baris per bulan (`period` berformat YYYY-MM). Target omzet bersih dan kas masuk dalam rupiah, target margin kotor dalam persen. Nilai kosong berarti belum ditetapkan. Kolom `updated_by` mencatat pemilik terakhir yang memperbarui target. Target berlaku untuk seluruh RS.

`customers.nota_code` dapat kosong. Kode yang diisi harus unik, termasuk untuk pelanggan yang diarsipkan. Pengubahan profil tidak menulis ulang nomor PO atau nota yang sudah diterbitkan.

`customer_po_sequences` menyimpan penghitung `last_number` per `suffix` bulan dan kode RS, misalnya `1226-HTKP`. `OrderIntake::poNumber()` memakai bulan saat nomor dipesan dan menaikkan penghitung dalam transaksi. Draf menyimpan nomor seperti `PO-011226-HTKP` di `parsed_payload.po_number`. Untuk RS berkode, persetujuan menyalinnya ke `supply_orders.order_number`. API langsung memesan nomor saat membuat pesanan. Tanpa kode RS, nomor intake memakai tanggal dan 12 karakter acak, sedangkan persetujuan intake memakai `SupplyOrder::generateOrderNumber()`.

`SupplyOrder::generateNotaNumber()` memakai bulan `order_date` dan kode RS untuk urutan nota tersendiri, misalnya `011226-HTKP`. Pencarian memperhitungkan nomor pada pesanan yang dihapus secara lunak. Tanpa kode RS, formatnya `NT-YYYYMMDD-XXXX`. Kolom `nota_category` pada `order_intakes` dan `supply_orders` menyimpan satu peruntukan opsional di luar nomor nota.

Instalasi PostgreSQL baru menjalankan migrasi dari awal. Relasi `catering_orders.customer_id` dan `catering_order_details.product_id` dibuat setelah tabel `customers` dan `products` tersedia. Keduanya tetap memakai `ON DELETE CASCADE`. SQLite mendefinisikan relasi langsung saat membuat tabel detail.

## FR-01 — Periode harga jual

`price_periods` menyimpan `customer_id` opsional (FK ke `customers.id`, `nullOnDelete`, indeks `['customer_id', 'starts_on']`), batas inklusif `starts_on` dan `ends_on`, pembuat, waktu publikasi (kosong untuk draf), serta `prices` berupa JSON dengan kunci ID bahan dan nilai nama, satuan serta harga jual.

Pasangan opsional `reference_start` dan `reference_end` menyimpan rentang pembelian acuan pemilik. Batas ini tidak menentukan masa berlaku harga jual.

- Jika `customer_id` kosong, periode berlaku umum. Jika terisi, periode khusus untuk RS itu.
- Publikasi mengunci baris periode dan memeriksa bentrok tanggal inklusif dalam cakupan yang sama. Dua RS berbeda dapat menerbitkan periode dengan rentang identik.
- `PricePeriodService::quote()` memilih periode terbit RS terbaru yang sudah dimulai pada tanggal PO. Jika tidak ada, pencarian berlanjut ke daftar umum. Bila periode terpilih sudah berakhir, persetujuan intake memerlukan konfirmasi `period-{id}`. Untuk penambahan bahan, `forDate()` hanya mencari periode yang masih mencakup tanggal PO, juga dengan prioritas RS lalu umum.

Baris `supply_order_items` menyimpan `price_period_id` dan harga transaksi. Referensi periode kosong untuk data lama.

Nama tabel di bawah mengikuti migrasi dalam `database/migrations` dan pemetaan Eloquent di `app/Models`. Migrasi `2026_12_18_000001_add_pt_mas_supply_tables.php` menambahkan kontrak RS, pengolahan PO, pengiriman, penagihan, dan analisis biaya pada skema persediaan.

## FR-03 — Riwayat revisi

`order_revisions` menyimpan ID pesanan, versi asal, sumber, pesan, perubahan JSON per baris, pengaju, keputusan, alasan, pemutus dan waktu. Versi aktif = 1 + jumlah persetujuan. Pengajuan dan keputusan mengunci pesanan dalam transaksi. Pembatalan baris mempertahankan nilai awal dalam riwayat.

## FR-04 — Cadangan bahan

`supply_order_items.reserved_quantity` menyimpan jumlah stok yang dicadangkan dalam satuan baris PO. Saldo bebas = maksimum dari 0 dan saldo fisik dikurangi seluruh cadangan Confirmed dan Preparing untuk bahan yang sama. Penyimpanan memeriksa ulang pesanan, baris, dan saldo bahan di dalam transaksi dengan penguncian. Cadangan berhenti dihitung setelah pesanan keluar dari status aktif.

## FR-05 — Alokasi pembelian

Kolom unik nullable `submission_key` dan `receipt_fingerprint` menjaga pembuatan draf baru melalui formulir. Kunci formulir dibatasi per Admin. Sidik berkas atau rincian awal manual berlaku lintas Admin dan dilepas saat pembatalan atau penolakan. Konfirmasi transaksi manual berbeda hanya melewati pemeriksaan rincian. Data lama tidak diisi ulang.

`material_receipts.purchase_review` menyimpan sumber, nilai nota, selisih dan angka per baris untuk Admin. `receipt_allocations` menghubungkan detail penerimaan layak dengan baris PO beserta jumlah dan petugas. Jumlah ini sudah termasuk dalam `reserved_quantity`. Transaksi mengunci pesanan, baris PO, detail penerimaan, dan bahan sebelum memvalidasi alokasi. Revisi turun mempertahankan alokasi terdahulu terlebih dahulu. Pembatalan melepas tautan tanpa menghapus penerimaan.

Kolom `supply_orders.shopping_selected` menyimpan pilihan bersama per PO. Nilai kosong berarti terpilih secara default. Tabel `operational_evidence` menghubungkan ID revisi atau penerimaan dengan berkas privat. Tabel `delivery_corrections` menyimpan pelaksana, waktu, alasan serta jumlah sebelum dan sesudah koreksi per barang.

## FR-06 — Realisasi

`supply_orders.delivered_by` menyimpan petugas saat realisasi pertama bersama `delivered_at`. Pembatalan menyimpan `cancelled_at`, `cancelled_by` dan `cancellation_reason`.

## Tabel Operasional Aktif PT MAS Supply

Ada dua perbedaan penting antara istilah bisnis dan penyimpanan fisik.

- Modul `suppliers` menggunakan model `Supplier` dengan `$table = 'vendors'`. Kunci `purchase_orders.vendor_id` dan `material_receipts.supplier_id` sama-sama menunjuk ke `vendors.id`.
- Rincian yang disebut `order_intake_items` tersimpan dalam JSON `order_intakes.parsed_payload`. Elemen `items` menyimpan hasil ekstraksi dan `verified_items` menyimpan hasil pemeriksaan Portal RS bila tersedia. Koreksi draf tinjauan sementara milik Admin disimpan terpisah di JSON `order_intakes.review_draft` agar sumber asli dan tampilan Portal RS tidak berubah sebelum persetujuan. Migrasi tidak membuat tabel terpisah dengan nama tersebut. Rincian pesanan setelah persetujuan berada di `supply_order_items`.

### Relasi utama

Diagram menggunakan nama fisik. `||` berarti tepat satu, `o|` atau `|o` berarti nol atau satu, dan `o{` berarti nol atau lebih. Untuk menjaga keterbacaan, relasi audit pengguna hanya ditampilkan pada beberapa tabel.

```mermaid
erDiagram
    customers |o--o{ users : menaungi
    customers |o--o{ price_periods : memiliki
    price_periods |o--o{ supply_order_items : menentukan
    customers ||--o{ customer_item_prices : menyepakati
    ingredients ||--o{ customer_item_prices : memiliki
    customers ||--o{ customer_item_aliases : menggunakan
    ingredients ||--o{ customer_item_aliases : dipetakan
    ingredients ||--o{ ingredient_price_logs : dicatat
    ingredients ||--o{ market_price_notes : diamati
    customers ||--o{ order_intakes : mengirim
    order_intakes |o--o{ supply_orders : sumber
    customers ||--o{ supply_orders : memesan
    supply_orders ||--o{ supply_order_items : berisi
    ingredients |o--o{ supply_order_items : dirujuk
    customers ||--o{ monthly_invoices : ditagih
    monthly_invoices |o--o{ supply_orders : menghimpun
    users |o--o{ operational_expenses : mencatat
    users ||--o{ idempotency_keys : memiliki
    users ||--o{ password_reset_requests : mengajukan
```

```mermaid
erDiagram
    vendors ||--o{ purchase_orders : memasok
    purchase_orders ||--o{ purchase_order_details : berisi
    ingredients ||--o{ purchase_order_details : dipesan
    vendors |o--o{ material_receipts : mengirim
    purchase_orders |o--o{ material_receipts : acuan
    material_receipts ||--o{ material_receipt_details : berisi
    ingredients ||--o{ material_receipt_details : diterima
    ingredients ||--o{ ingredient_stock_transactions : berubah
    users ||--o{ ingredient_stock_transactions : mencatat
```

### Identitas dan katalog

| Tabel | Kolom utama dan aturan |
| --- | --- |
| `users` | `email`, `password`, `role`, `status`, `customer_id` opsional, `google_id`, `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`, `deleted_at`. Peran `super_admin` (Pemilik), `admin` (Admin Operasional), `gudang`, `customer`. Migrasi `2026_12_28_000002_promote_existing_admins_to_super_admin` mempromosikan `admin` eksisting ke `super_admin` bila belum ada `super_admin`. Status `aktif` atau `tidak_aktif`. |
| `customers` | Profil RS dengan `name`, `email`, `phone`, `address`, `city`, `nota_code` (`string(20)`, opsional), `nota_categories` (JSON opsional daftar peruntukan), `preferred_intake_channel`, `payment_term_days` dan `is_active`. Identitas RS membatasi data portal. |
| `ingredients` | SKU dengan `name`, `category`, `unit`, `current_stock`, `minimum_stock`, `is_active`, `standard_price` untuk harga beli, `average_unit_cost`, `inventory_value`, dan `cost_incomplete` untuk metode pilot HPP rata-rata tertimbang bergerak, serta `selling_price` sebagai data lama untuk inisialisasi draf pertama. |
| `customer_item_prices` | `contract_price` desimal (14,2), `is_active`. Kombinasi `customer_id`, `ingredient_id` dan `effective_period` unik. Periode menggunakan `YYYY-MM`. |
| `customer_item_aliases` | `alias_name`, `normalized_alias`, `unit_hint`, `ingredient_id` dan `created_by`. Indeks `customer_id` bersama `normalized_alias` mendukung pencarian per RS. |
| `ingredient_price_logs` | `ingredient_id`, `price_type`, `old_price`, `new_price`, `changed_by`, `reason` dan `recorded_at`. Analisis pasar memfilter `buy_market`. |
| `market_price_notes` | Catatan manual per bahan, satuan dan tanggal. Koreksi menyimpan harga, alasan, pelaku, waktu serta `previous_id` yang merujuk versi sebelumnya. |

### PO rumah sakit, pengiriman, dan keuangan

| Tabel | Kolom utama dan aturan |
| --- | --- |
| `order_intakes` | `customer_id`, `uploaded_by`, `reviewed_by`, `reviewed_at`, `approved_by`, `approved_at`, `source_type`, `parser_engine`, `external_po_number`, `nota_category` (peruntukan opsional, maks. 40 karakter), `delivery_date`, `file_path`, `file_hash`, `is_duplicate`, `raw_text`, `parsed_payload` (termasuk `po_number`, `order_date` hari pembuatan draf, dan `document_order_date` jika terbaca dari dokumen), `review_draft` (JSON draf tinjauan khusus Admin), `review_version` (integer positif untuk penguncian optimis antar-sesi Admin, default `1`), `submitted_at` (timestamp nullable berindeks `order_intakes_submitted_at_index`, diisi saat Customer submit atau PO dibuat Admin untuk pengurutan antrean `latest` dan analitik PO masuk hari ini), dan `supply_order_id`. Status aplikasi meliputi `customer_draft`, `needs_review`, `approved` dan `rejected`. |
| `supply_orders` | `order_number` unik, `nota_number` unik jika diisi (tanpa peruntukan di dalam nomor), `nota_category` (peruntukan opsional, maks. 40 karakter), `customer_id`, `intake_id` dan `monthly_invoice_id` opsional untuk dua relasi terakhir, tiga tanggal utama (`order_date`, `delivery_date`, `delivered_at`), `delivered_by`, `cancelled_at`/`cancelled_by`/`cancellation_reason`, `total_sell_amount`, `total_cost_amount`, `billing_dispute_reason` opsional untuk menahan nota berselisih dari penagihan, dan `packing_draft` JSON tersembunyi (draf belanja & packing termasuk `use_stock`, `selected_stock_quantity`, dan `remainder_action`). Status yang dikenali meliputi `pending`, `confirmed`, `preparing`, `delivered`, `cancelled`. |
| `notifications` | Tabel standar Laravel `database` notification (`id` UUID, `type`, `notifiable_type`, `notifiable_id`, `data` JSON, `read_at`, `timestamps`) untuk notifikasi serah terima internal `po_sent_to_warehouse` (Admin -> Gudang) dan `packing_completed` (Gudang -> Admin) tanpa WA/email otomatis. |
| `supply_order_items` | `supply_order_id`, `ingredient_id` dan `price_period_id` opsional, `raw_item_name`, `unit`, `quantity` dan `delivered_quantity` desimal (10,3), `po_unit_price`, `unit_sell_price`, `unit_cost_price`, `unit_cost_snapshot` desimal (14,4) untuk presisi HPP historis, `subtotal_sell`, `subtotal_cost`, `is_cost_complete` untuk menandai kelengkapan HPP baris, `has_price_discrepancy` dan `notes`. |
| `monthly_invoices` | `invoice_number` unik, `customer_id`, `billing_period` (bulan awal), `period_start` dan `period_end` (tanggal inklusif, diisi otomatis untuk bulan lama yang valid), `issue_date`, `due_date`, `payment_term_days`, `total_amount`, `adjustment_amount`, `nota_count`, `issued_at`/`issued_by`, `sent_at`/`sent_by`, `paid_at`, `paid_date`, `paid_amount`, `paid_by`, `payment_reference`, `payment_proof_path`, `payment_proof_name`, `payment_check_note`, dan `audit_trail` (JSON append-only). Status `draft`, `issued`, `sent`, atau `paid`. Indeks `['status', 'due_date']` mendukung pantauan jatuh tempo. |
| `operational_expenses` | `expense_date`, `category` (`shipping`, `manpower`, `waste`, `transport`, `other`), `description`, `amount` desimal (15,2) dan `created_by`. Indeks tanggal dan kategori. |
| `daily_operational_snapshots` | Rekap tutup buku harian idempoten (global & per RS): `snapshot_date` (`date`, berindeks), `scope_key` (`string(32)`: `global` atau `rs:{customer_id}`), `customer_id` opsional (`nullOnDelete`), `po_incoming_count`, `nota_final_count`, `revenue_amount`, `cogs_amount`, `gross_profit_amount`, `other_expense_amount`, `estimated_net_profit`, `inventory_value`, `low_stock_sku_count`, `is_cost_complete`, dan `captured_at`. Unique `['snapshot_date', 'scope_key']`, indeks `['customer_id', 'snapshot_date']`. Diisi terjadwal pukul `23:55` WIB oleh `ptmas:capture-daily-snapshot`. |

`supply_orders.intake_id` merupakan kunci asing opsional. Penunjuk balik `order_intakes.supply_order_id` berupa bilangan tanpa batasan kunci asing pada migrasi tersebut. Layanan persetujuan mengunci dokumen sumber untuk mencegah persetujuan berulang. Untuk penagihan, `monthly_invoice_id` yang sudah terisi mengecualikan pesanan dari pemilihan berikutnya.

### Tanggal PO dan pengiriman

| Kolom | Peran | Penetapan |
| --- | --- | --- |
| `order_date` | Acuan harga dan bulan nomor nota untuk RS berkode | Hari pembuatan draf pada intake. API menerima tanggal PO hingga tanggal kirim, dengan nilai bawaan hari ini. |
| `delivery_date` | Jadwal kirim dan filter belanja | Diisi manual di Portal dan wajib sebelum persetujuan Admin. |
| `delivered_at` | Realisasi pertama, dasar invoice dan analisis margin | Mengikuti `realization_date` saat menjadi `delivered`, paling lambat hari ini. Data lama tanpa realisasi memakai `delivery_date`. |

### Pengadaan dan persediaan

| Tabel | Kolom utama dan aturan |
| --- | --- |
| `vendors` | `name`, `phone`, `email`, `address`, `notes`, `is_active` dan `deleted_at`. |
| `purchase_orders` | `order_number` unik, `vendor_id`, `created_by`, `order_date`, `expected_date`, `total_amount`. `PurchaseOrderStatus` mencakup `draft`, `ordered`, `partially_received`, `received`, `cancelled`. |
| `purchase_order_details` | `purchase_order_id`, `ingredient_id`, `quantity`, `unit`, `price`, `subtotal` dan `notes`. |
| `material_receipts` | `receipt_number` unik, `receipt_date`, `purchase_date` opsional (berindeks; jatuh ke `purchase_orders.order_date` lalu `receipt_date`), `purchase_order_id` dan `supplier_id` opsional, nama vendor dan nomor PO saat pencatatan, pelaku dan waktu keputusan. `MaterialReceiptStatus` mencakup `pending_confirmation`, `confirmed`, `rejected`, `cancelled`. |
| `material_receipt_details` | `material_receipt_id`, `ingredient_id`, `ingredient_name_snapshot`, `quantity`, `unit`, `unit_price` dan `condition`. Hanya `baik` menambah stok. Kondisi lain adalah `rusak`, `kedaluwarsa` dan `tidak_sesuai`. |
| `ingredient_stock_transactions` | `ingredient_id`, `transaction_type`, `quantity`, `transaction_date`, `created_by` dan `notes`. Pasangan `reference_type` dan `reference_id` menghubungkan mutasi dengan dokumen sumber secara logis (`supply_order`, `supply_order_waste` untuk sisa non-stok dari porsi stok terpilih saat packing, `material_receipt`, dan penyesuaian opname). |

### Akses dan infrastruktur aplikasi

| Tabel | Fungsi dan kolom penting |
| --- | --- |
| `idempotency_keys` | Pasangan unik `user_id` dan `key`, `request_hash`, `response_status`, `response_body`. Status kosong menandai reservasi yang belum selesai. |
| `password_reset_requests` | `user_id`, `email`, `status`, `processed_by`, `processed_at` dan `admin_notes`. Status `diajukan`, `diproses`, `selesai` atau `gagal`. |
| `account_requests`, `password_reset_tokens` | Pengajuan akun dan penyimpanan token pemulihan kata sandi. |
| `personal_access_tokens` | Token Sanctum dengan pemilik polimorfik `tokenable_type` dan `tokenable_id`, `token`, `abilities`, `last_used_at` dan `expires_at`. |
| `sessions` | Sesi basis data dengan `id`, `user_id`, `payload` dan `last_activity`. Pencabutan sesi mencari baris berdasarkan pengguna. |
| `jobs` | Antrean basis data dengan `queue`, `payload`, `attempts`, `reserved_at` dan `available_at`. `failed_jobs` dan `job_batches` mendukung pelacakan kegagalan dan kelompok pekerjaan. |
| `cache`, `cache_locks` | Penyimpanan nilai sementara dan kunci ketika penggerak cache basis data digunakan. |

## Tabel Legacy Skema Lama

Migrasi historis juga mencakup `products`, `product_ingredients`, `catering_orders`, `catering_order_details`, `production_plans`, `production_plan_details`, `productions`, `production_material_usages`, `material_requests` dan `material_request_details`. Tabel tersebut berada di luar alur aktif PT MAS Supply. Sebelum merencanakan penghapusan, periksa data dan referensi yang masih tersisa, termasuk `purchase_orders.material_request_id`.

## Pemulihan SQLite untuk pilot

Hentikan penulisan aplikasi dan pekerja antrean selama pencadangan agar dokumen privat tetap konsisten dengan database. Pastikan jalur sesuai lingkungan aktif. Contoh PowerShell untuk lokasi terpisah yang aksesnya dibatasi dan terenkripsi, dengan direktori baru untuk setiap salinan.

```powershell
$stamp = Get-Date -Format yyyyMMdd-HHmmss
python tools/sqlite_snapshot.py backup database/database.sqlite storage/app/private "E:/PTMAS/$stamp"
python tools/sqlite_snapshot.py restore "E:/PTMAS/$stamp" "D:/UjiPulih/$stamp"
```

Gunakan hanya backup tepercaya. Utilitas memeriksa isi manifest SHA-256, integritas SQLite, relasi dan keberadaan lampiran PO, bukti pembayaran serta bukti operasional. Manifest membantu mendeteksi perubahan tidak sengaja. Salinan tidak dienkripsi oleh utilitas. Simpan kunci aplikasi secara terpisah. Gunakan hanya direktori dokumen biasa tanpa tautan simbolik.

Restore menghasilkan database.sqlite dan private di direktori baru. Jangan timpa data aktif. Di lingkungan terisolasi, cocokkan nominal invoice dengan nota, PO, dan berkas sumber. Penjadwalan harian dan lokasi penyimpanan produksi perlu disiapkan di hosting yang dipilih. PostgreSQL memerlukan prosedur tersendiri.
