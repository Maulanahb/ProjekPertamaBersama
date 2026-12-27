# Keamanan PT MAS Supply (FoodFlow Vol 2)

Admin dapat membuka Daftar Belanja, Penerimaan Bahan dan Kartu Stok dari menu. Hak akses Gudang dan Portal RS tetap terpisah. `HerminaPilotSeeder` hanya berjalan pada local, testing atau staging. Akun baru menggunakan sandi acak atau `PTMAS_DEMO_<KODE>_PASSWORD`. Admin dapat mengatur ulang sandi lewat Kelola Akun.

Rute draf nota RS (`/supply-orders/{id}/draft-nota-pdf`) khusus pengguna customer aktif dari RS pemilik yang aktif. Hanya Confirmed dan Preparing dengan nomor nota dapat mengunduh draf. Setelah Delivered, gunakan jalur nota final. Kedua respons PDF menggunakan `private, no-store`. Berkas yang sudah diunduh tidak dapat ditarik kembali.

Hanya Admin aktif dapat mengunduh lampiran revisi dan nota pembelian. URL menggunakan ID bukti, tanpa menerima jalur berkas dari pengguna. Gudang tidak dapat mengubah realisasi setelah Delivered. Koreksi Admin memerlukan alasan dan hanya berlaku selama nota belum masuk invoice.

Setiap permintaan harus lolos pemeriksaan identitas, status akun, kewenangan peran dan, untuk rumah sakit (RS), kepemilikan objek. Periksa kembali pembatasan ini pada data Inertia, respons JSON, dokumen, dan pekerjaan antrean.

## Batas akses per peran

| Peran | Kewenangan | Batas data |
| --- | --- | --- |
| `admin` | Kelola akun, RS, harga beli dan kontrak, PO vendor, draf penerimaan, persetujuan pesanan, tagihan dan margin. | Admin juga dapat menjalankan seluruh fungsi Gudang, termasuk konfirmasi, penolakan dan penyesuaian stok. |
| `gudang` | Harga jual satuan (`unit_sell_price`) pada detail pesanan (`/supply-orders/{id}`, baca saja), akses operasional antrean `?tab=nota` (HTTP 200 tanpa nilai finansial), katalog operasional (read-only), kartu stok, penyesuaian stok, konfirmasi/tolak fisik penerimaan, pemenuhan pesanan, surat jalan tanpa harga, dan laporan yang diizinkan. | Kunci harga/margin khusus Admin (`standard_price`, `selling_price`, `unit_price`, biaya per item, subtotal, total pembelian/penjualan, margin, `po_unit_price`, `has_price_discrepancy`, `monthly_invoice_id`, `invoice_number`, `unbilled_nota`) wajib **dihilangkan sepenuhnya** (bukan `0` atau `null`) pada respons Inertia/JSON di luar pengecualian `unit_sell_price` detail pesanan; catatan internal pembelian (`notes`) disembunyikan. CRUD & impor CSV master bahan khusus Admin (`role:admin`). |
| `customer` | Katalog kontrak, draf PO, pesanan, nota dan tagihan milik RS sendiri. | Ikuti `users.customer_id`. Dilarang mengirim data RS lain, `standard_price`, `cost_price`, `unit_cost_price`, subtotal biaya, total biaya atau margin. |

### Matriks visibilitas kunci harga & finansial Gudang

| Rute / Endpoint | Status HTTP | Kunci harga/finansial dikirim | Kunci khusus Admin dihilangkan |
| --- | --- | --- | --- |
| `GET /ingredients`, `GET /ingredients/{id}` | 200 | Tidak ada | `standard_price`, `selling_price` |
| `GET /lookup/ingredients` | 200 | Tidak ada | `standard_price`, `selling_price` |
| `GET /material-receipts`, `GET /material-receipts/{id}` | 200 | Tidak ada (`notes` internal juga `null`) | `unit_price` pada `details[]`, `purchaseReview` (`null`), `evidenceId` (`null`) |
| `GET /supply-orders`, `GET /supply-orders?tab=nota` | 200 (operasional) | Tidak ada | `total_sell_amount`, `total_cost_amount`, `margin_amount`, `is_cost_complete`, `monthly_invoice_id`, `invoice_number`, `stats.unbilled_nota` |
| `GET /supply-orders/{id}` | 200 | `order.items[].unit_sell_price` saja (baca saja) | `total_sell_amount`, `total_cost_amount`, `margin_amount`, `is_cost_complete`, `monthly_invoice_id`, `invoice_number`, `items[].po_unit_price`, `items[].has_price_discrepancy`, `items[].subtotal_sell`, `items[].unit_cost_price`, `items[].subtotal_cost` |
| `GET /supply-orders/{id}/nota-pdf` | 200 (Surat Jalan) | Tidak ada (`showPrices=false`) | Harga kontrak, subtotal, total |
| `GET /shopping-list` | 200 (Belanja & Packing) | Tidak ada | `unit_sell_price`, `standard_price`, `sources` (dikosongkan `[]`) |
| `POST /shopping-list/{id}/complete-packing`, `POST /material-receipts/interpret`, `GET /transaction-history` | 403 (Admin saja) | Ditolak | Seluruh alur belanja berharga, interpretasi nota pembelian, multi-nota pembelian, dan riwayat finansial |

`IngredientController` menghilangkan kunci `standard_price` dan `selling_price` dari props Inertia Gudang (bukan nilai pengganti `0`) dan seluruh mutasi master bahan (`create/store/edit/update/toggle-status/destroy/import`) dibatasi `role:admin`. `MaterialReceiptController` mengirim `canViewPrices=false`, menghilangkan kunci `unit_price` dari setiap elemen `receipt.details[]` (bukan `null`), serta mengirim `notes=null` (dan mengecualikan `notes` dari pencarian) untuk Gudang. `SupplyOrderController` mempertahankan akses operasional `?tab=nota` (HTTP 200) tanpa nilai finansial, hanya mengizinkan `unit_sell_price` pada detail pesanan Gudang, menghilangkan `monthly_invoice_id`, `invoice_number`, `stats.unbilled_nota`, `total_sell_amount`, `total_cost_amount`, `margin_amount`, `po_unit_price`, `has_price_discrepancy`, `subtotal_sell`, `unit_cost_price`, dan `subtotal_cost` dari props Gudang, serta merender PDF surat jalan dengan `showPrices=false`. Pencarian cepat staf (`GET /lookup/ingredients` dan `GET /lookup/orders`) dibatasi `auth`, `active`, `role:admin,gudang`, dan `throttle:60,1`; `lookup/ingredients` menghilangkan `standard_price` dan `selling_price` untuk Gudang, sedangkan `lookup/orders` hanya mengirim identitas pesanan/nota (`id`, `order_number`, `nota_number`, `external_po_number`, `customer_name`, `status`) tanpa harga beli, harga jual, biaya, margin, catatan, maupun status invoice. Pengujian harus memeriksa ketiadaan kunci secara rekursif di respons server, termasuk ketika kolom visual tersembunyi. Endpoint referensi harga beli bulan sebelumnya (`GET /admin/price-periods/purchase-reference`) dibatasi `auth`, `active`, `role:admin`, dan `throttle:60,1`, mengirim `Cache-Control: private, no-store`, memvalidasi daftar ID SKU aktif nonhapus secara batch (maksimal 100 ID integer unik), dan halaman indeks periode harga tidak memuat harga beli (`standard_price`/`weighted_avg_buy_price`).

`PortalController` memeriksa keterikatan pengguna dengan RS aktif, menyediakan pencarian cepat pesanan/nota milik RS sendiri (`GET /portal/orders/lookup`, dibatasi `throttle:60,1`, tanpa nama RS lain maupun data harga/biaya/margin/invoice), membungkus `submitIntake()` dan `destroyIntake()` dalam `DB::transaction()` + `lockForUpdate()` dengan validasi ulang kepemilikan serta status `customer_draft`, menolak perubahan tanggal acuan harga dari sisi Portal RS, dan saat `approved` membaca item dari pesanan aktual tanpa `cost_price`. Grup rute `order-intakes` (termasuk `POST /order-intakes/{id}/draft` untuk draf tinjauan Admin) dibatasi `auth`, `active`, `role:admin`, menolak `customer_draft` (404), mengambil identitas penyimpan dan pemberi persetujuan dari sesi server (`reviewed_by`/`reviewed_at` terpisah dari `uploaded_by` dan `approved_by`/`approved_at`), serta memverifikasi `review_version` secara atomik dengan `DB::transaction()` + `lockForUpdate()` agar draf atau persetujuan versi lama tidak menimpa. Propagasi filter antrean pada tautan kembali `/order-intakes` <-> `/order-intakes/{id}/review` (termasuk jalur simpan draf, muat ulang, Gemini, tambah bahan, dan tolak) hanya menerima daftar putih parameter (`status`, `search`, `customer_id`, `sort`, `dir`, `page`) dan selalu membangun path relatif internal `/order-intakes` untuk menolak open redirect / URL eksternal. Penyimpanan draf ditulis terpisah ke `order_intakes.review_draft` tanpa mengubah sumber asli, stok, maupun nota, serta tidak dikirim ke Gudang atau Portal RS. Rute bersama untuk berkas PO (`/order-intakes/{id}/file`), nota (`/supply-orders/{id}/nota-pdf`), dan PDF tagihan (`/monthly-invoices/{id}/pdf`) seluruhnya dilindungi middleware `active` dan memeriksa kepemilikan `customer_id` terlebih dahulu sebelum status RS aktif bagi customer (403 bila milik RS lain atau RS nonaktif). Lampiran PO asli (`/order-intakes/{id}/file`) juga mengirim header `X-Content-Type-Options: nosniff` serta `Content-Security-Policy` (`frame-ancestors 'self'` untuk PDF preview dan `sandbox` untuk gambar/lampiran lain). Rute PDF nota hanya membuka pesanan `delivered` bagi customer, sedangkan rute PDF invoice menolak draf (403). Grup rute ERP invoice, sengketa, PDF, dan portal dilindungi middleware `active`. Bukti transfer pembayaran (`GET/POST /monthly-invoices/{id}/payment-proof`) memvalidasi MIME dan ekstensi, disimpan privat di penyimpanan lokal, dinormalisasi ekstensi unduhannya, dan dibatasi khusus Admin. Pada pembuatan pesanan API, server mengambil RS dari akun pelanggan walaupun klien mengirim ID berbeda.

## Identitas dan sesi

- **Sesi web.** `LoginRequest` menormalkan email dan memeriksa kredensial. `User::isActive()` mensyaratkan status `aktif` dan akun yang belum diarsipkan. Tujuan pengalihan diperiksa dengan `canAccessIntendedPath()` dan ID sesi diregenerasi. `Inertia::encryptHistory()` diaktifkan pada konteks aman Web Crypto (HTTPS dan loopback `localhost`/`127.0.0.1`/`::1`) melalui `HandleInertiaRequests::supportsHistoryEncryption()`.
- **Pemeriksaan per rute.** Alias `active` mengarah ke `EnsureUserIsActive` pada seluruh rute web terautentikasi (termasuk `gudang`, `lookup`, `reports`, `ingredients`, `suppliers`, `customers`, `purchase-orders`, `export`, ERP, dan portal) serta API terlindungi. Akun nonaktif atau diarsipkan menerima 403 JSON pada permintaan API/JSON. Pada web HTML/Inertia, middleware mengakhiri sesi, memperbarui token CSRF dan memanggil `Inertia::clearHistory()`. Grup ERP dan portal dengan `role` memeriksa status aktif dan daftar peran melalui `EnsureUserHasRole`. Keduanya memiliki jalur penanganan yang berbeda.
- **Google OAuth.** `SocialiteController` mensyaratkan `email_verified` bernilai boolean `true`, ID Google dan email terisi, serta akun lokal aktif yang sudah terdaftar. Pencarian memakai ID Google lalu email ternormalisasi. Identitas Google yang berbeda tidak boleh menimpa ikatan yang ada.
- **Dua faktor.** `User::canUseTwoFactor()` membatasi 2FA pada Admin. Rahasia dan kode pemulihan dienkripsi. Login dengan kata sandi atau Google tetap memerlukan tantangan jika 2FA telah dikonfirmasi. Tantangan login dengan kata sandi berlaku lima menit. Setelah verifikasi TOTP enam digit, `Cache::add` menolak penggunaan ulang kombinasi akun dan kode selama 120 detik. Kode pemulihan dikonsumsi sekali dalam transaksi yang mengunci baris pengguna dengan `lockForUpdate()`.
- **Pencabutan.** `UserSessionRevocationService::revokeAll()` menghapus token Sanctum, membersihkan `remember_token` dan menghapus sesi basis data jika tabel tersedia. Pemanggil dapat mempertahankan sesi saat ini, misalnya saat mengganti kata sandi sendiri. Uji pencabutan ketika peran, status, RS atau kata sandi berubah. Saat keluar dari web, sesi dibatalkan, token CSRF diperbarui dan riwayat Inertia dibersihkan.
- **Kelangsungan administrasi.** `Admin/UserController` memeriksa keberadaan Admin aktif lain sebelum mengizinkan penurunan peran, penonaktifan atau pengarsipan Admin aktif terakhir.

## Token API dan pembatasan permintaan

Login Sanctum menolak akun nonaktif, RS tanpa profil aktif dan akun dengan 2FA aktif yang mencoba masuk hanya dengan kata sandi. Token berlaku satu hari. Logout API mencabut token saat ini. Rute memakai `auth:sanctum`, `active` dan `throttle:api`. Pemeriksaan `abilities` mewajibkan `ingredients:read` untuk katalog dan `supply-orders:create` untuk membuat pesanan. Lihat [spesifikasi API](../api/openapi.yaml).

Batas berikut berasal dari `AppServiceProvider`. Semua angka berlaku per menit dan batas yang berlaku bersamaan harus dipenuhi seluruhnya.

| Pembatas | Batas |
| --- | --- |
| `login` | 5 per email ternormalisasi dan IP, 25 per IP |
| `password-reset` | 5 per email ternormalisasi dan IP, 10 per IP |
| `account-request` | 10 per IP |
| `two-factor` | 5 per akun yang sedang diverifikasi dan IP, 15 per IP |
| `step-up` | 5 per identitas pengguna dan IP |
| `api` | 60 per pengguna, dengan IP sebagai cadangan |

## Integritas transaksi dan berkas

`EnsureIdempotency` memesan pasangan unik pengguna dan `Idempotency-Key` sebelum pembuatan pesanan. Kunci kosong atau lebih dari 64 bita setelah pemangkasan menghasilkan 400. Sidik permintaan mencakup metode, jalur dan isi mentah. Permintaan berbeda dengan kunci sama menghasilkan 422. Reservasi yang masih diproses atau tidak dapat diverifikasi menghasilkan 409. Pengulangan yang cocok menerima status dan isi sukses tersimpan dengan `Idempotent-Replayed: true`. Respons gagal yang dikembalikan ke middleware melepaskan reservasi.

`DB::transaction()` dan `lockForUpdate()` melindungi perubahan status PO vendor, keputusan atas penerimaan, penyesuaian stok, persetujuan PO RS dan pemenuhan pesanan. Pemeriksaan status dilakukan terhadap baris terkunci. Penerimaan atas PO yang sudah dibatalkan atau diterima penuh harus gagal tanpa menambah stok. Kuantitas kirim yang sudah ditagih tidak boleh diubah.

- `ExportService::sanitizeCsvRow()` menerapkan `neutralizeCsvCell()` ke setiap sel. Karakter awal berisiko seperti `=`, `+`, `-` dan `@`, termasuk setelah spasi, dinetralkan dengan apostrof. Tab atau carriage return di awal juga diperiksa.
- Impor master menggunakan `fgetcsv`, mensyaratkan kolom `name` dan `unit` serta membatasi berkas hingga 1.000 baris data tidak kosong di luar header. `ProcessIngredientImport` memeriksa ulang batas dan akses Admin. `ExportDataJob` memeriksa kembali pengguna aktif dan izin harga saat dieksekusi.
- Modal tanda tangan cetak memakai `sessionStorage` untuk gambar dan penanda waktu di tab terkait. Hindari penyimpanan permanen atau pencatatan isi tanda tangan.

## Perlindungan lingkungan

`SecurityHeadersMiddleware` menetapkan COOP dan CORP ke `same-origin`, `X-Frame-Options` ke `SAMEORIGIN` dan `X-Content-Type-Options` ke `nosniff`. Respons untuk pengguna terautentikasi atau rute `two-factor.*` memakai `private` dan `no-store`. HSTS berlaku di lingkungan produksi dengan `includeSubDomains`.

**Jangan menjalankan `PtMasDemoSeeder` atau mengaktifkan simulasi demo di produksi.** Seeder menolak lingkungan `production` kecuali ada pengesampingan eksplisit (`PTMAS_ALLOW_DEMO_SEED=true`), dan preset simulasi `POST /order-intakes/demo-preset` selalu dinonaktifkan saat `APP_ENV=production` atau `PTMAS_ENABLE_DEMO_PRESETS=false`. Periksa [kesiapan produksi](../operations/readiness.md) dan [pengujian keamanan](../quality/testing.md) sebelum rilis.
