# Keamanan PT MAS Supply (FoodFlow Vol 2)

Admin dapat membuka Daftar Belanja, Penerimaan Bahan dan Kartu Stok dari menu. Hak akses Gudang dan Portal RS tetap terpisah. `HerminaPilotSeeder` hanya berjalan pada local, testing atau staging. Akun baru menggunakan sandi acak atau `PTMAS_DEMO_<KODE>_PASSWORD`. Admin dapat mengatur ulang sandi lewat Kelola Akun.

Rute draf nota RS (`/supply-orders/{id}/draft-nota-pdf`) khusus pengguna customer aktif dari RS pemilik yang aktif. Hanya Confirmed dan Preparing dengan nomor nota dapat mengunduh draf. Setelah Delivered, gunakan jalur nota final. Kedua respons PDF menggunakan `private, no-store`. Berkas yang sudah diunduh tidak dapat ditarik kembali.

Hanya Admin aktif dapat mengunduh lampiran revisi dan nota pembelian. URL menggunakan ID bukti, tanpa menerima jalur berkas dari pengguna. Gudang tidak dapat mengubah realisasi setelah Delivered. Koreksi Admin memerlukan alasan dan hanya berlaku selama nota belum masuk invoice.

Setiap permintaan harus lolos pemeriksaan identitas, status akun, kewenangan peran dan, untuk rumah sakit (RS), kepemilikan objek. Periksa kembali pembatasan ini pada data Inertia, respons JSON, dokumen, dan pekerjaan antrean.

## Batas akses per peran

| Peran | Kewenangan | Batas data |
| --- | --- | --- |
| `super_admin` | Pemilik penuh ERP: kelola akun, RS, harga beli harian (`/admin/purchase-prices`), harga kontrak & publikasi, PO vendor, penerimaan & stok, persetujuan pesanan, tagihan & verifikasi pelunasan (`mark-paid`), tanda tangan permanen pemilik, serta margin/HPP BI. | Penyesuaian opname stok fisik tetap menggunakan rute khusus Gudang (`/stock-adjustments`). |
| `admin` | Admin operasional RS: kelola RS, katalog metadata & draf harga jual/kontrak (tanpa publikasi), intake PO, pesanan suplai, draf/terbit/kirim/koreksi invoice, serta dasbor operasional. | Bebas harga beli (`standard_price`, `unit_price`, `cost_price`), HPP/margin/beban usaha, saldo stok (`current_stock`, `minimum_stock`, `stock-cards`, `material-receipts`, `shopping-list`, `suppliers`, `purchase-orders`), kelola akun, publikasi kontrak, `mark-paid`, dan API stok/harga beli. |
| `gudang` | Katalog operasional (read-only), kartu stok, penyesuaian stok, buat/konfirmasi/tolak fisik penerimaan (tanpa tautan PO vendor), pencatatan harga beli harian & verifikasi foto nota beli (`/admin/purchase-prices`, tanpa akses Harga Kontrak RS maupun Margin), pemenuhan pesanan dan laporan yang diizinkan. | Nilai kontrak/jual RS (`selling_price`, `/admin/price-periods`), margin/HPP/beban usaha (`/admin/margin`, `/admin/expenses`), nilai beli master (`standard_price`), `unit_price` & `notes` pada penerimaan fisik, serta sinyal billing/invoice (`invoice_number`, `unbilled_nota`) tetap terisolasi. CRUD & impor CSV master bahan khusus `super_admin`/`admin`. |
| `customer` | Katalog kontrak, draf PO, pesanan, nota dan tagihan final milik RS sendiri. | Ikuti `users.customer_id`. Dilarang mengirim data RS lain, catatan internal pesanan/baris, `standard_price`, `cost_price`, `unit_cost_price`, subtotal biaya, total biaya atau margin. |

`IngredientController` mengirim nilai pengganti nol untuk harga katalog Gudang dan seluruh mutasi master bahan (`create/store/edit/update/toggle-status/destroy/import`) dibatasi `role:admin`. `MaterialReceiptController` mengirim `canViewPrices=false`, `unit_price=null` pada detail, serta `notes=null` (dan mengecualikan `notes` dari pencarian) untuk Gudang. `SupplyOrderController` menghilangkan `monthly_invoice_id`, `invoice_number`, `stats.unbilled_nota`, dan `has_price_discrepancy` dari props Gudang. Pengujian harus memeriksa nilai di respons server, termasuk ketika kolom visual tersembunyi.

`PortalController` memeriksa keterikatan pengguna dengan RS aktif. Rute bersama untuk berkas PO (`/order-intakes/{id}/file`), nota (`/supply-orders/{id}/nota-pdf`), dan PDF tagihan (`/monthly-invoices/{id}/pdf`) seluruhnya dilindungi middleware `active` dan memeriksa kepemilikan `customer_id` terlebih dahulu sebelum status RS aktif bagi customer (403 bila milik RS lain atau RS nonaktif). Lampiran PO asli (`/order-intakes/{id}/file`) juga mengirim header `X-Content-Type-Options: nosniff` serta `Content-Security-Policy` (`frame-ancestors 'self'` untuk PDF preview dan `sandbox` untuk gambar/lampiran lain). Rute PDF nota hanya membuka pesanan `delivered` bagi customer, sedangkan rute PDF invoice menolak draf (403). Grup rute ERP invoice, sengketa, PDF, dan portal dilindungi middleware `active`. Bukti transfer pembayaran (`GET/POST /monthly-invoices/{id}/payment-proof`) memvalidasi MIME dan ekstensi, disimpan privat di penyimpanan lokal, dinormalisasi ekstensi unduhannya, dan dibatasi khusus Admin. Pada pembuatan pesanan API, server mengambil RS dari akun pelanggan walaupun klien mengirim ID berbeda.

## Identitas dan sesi

- **Sesi web.** `LoginRequest` menormalkan email dan memeriksa kredensial. `User::isActive()` mensyaratkan status `aktif` dan akun yang belum diarsipkan. Tujuan pengalihan diperiksa dengan `canAccessIntendedPath()` dan ID sesi diregenerasi. `Inertia::encryptHistory()` diaktifkan pada konteks aman Web Crypto (HTTPS dan loopback `localhost`/`127.0.0.1`/`::1`) melalui `HandleInertiaRequests::supportsHistoryEncryption()`.
- **Pemeriksaan per rute.** Alias `active` mengarah ke `EnsureUserIsActive` pada API terlindungi, `/dashboard`, profil dan grup autentikasi web yang menggunakannya. Akun nonaktif menerima 403 pada API. Pada web, middleware mengakhiri sesi, memperbarui token CSRF dan memanggil `Inertia::clearHistory()`. Grup ERP dan portal dengan `role` memeriksa status aktif dan daftar peran melalui `EnsureUserHasRole`. Keduanya memiliki jalur penanganan yang berbeda.
- **Google OAuth.** `SocialiteController` mensyaratkan `email_verified` bernilai boolean `true`, ID Google dan email terisi, serta akun lokal aktif yang sudah terdaftar. Pencarian memakai ID Google lalu email ternormalisasi. Identitas Google yang berbeda tidak boleh menimpa ikatan yang ada.
- **Dua faktor.** `User::canUseTwoFactor()` membatasi 2FA pada Admin. Rahasia dan kode pemulihan dienkripsi. Login dengan kata sandi atau Google tetap memerlukan tantangan jika 2FA telah dikonfirmasi. Tantangan login dengan kata sandi berlaku lima menit. Setelah verifikasi TOTP enam digit, `Cache::add` menolak penggunaan ulang kombinasi akun dan kode selama 120 detik. Kode pemulihan dikonsumsi sekali dalam transaksi yang mengunci baris pengguna dengan `lockForUpdate()`.
- **Pencabutan.** `UserSessionRevocationService::revokeAll()` menghapus token Sanctum, membersihkan `remember_token` dan menghapus sesi basis data jika tabel tersedia. Pemanggil dapat mempertahankan sesi saat ini, misalnya saat mengganti kata sandi sendiri. Uji pencabutan ketika peran, status, RS atau kata sandi berubah. Saat keluar dari web, sesi dibatalkan, token CSRF diperbarui dan riwayat Inertia dibersihkan.
- **Kelangsungan administrasi.** `Admin/UserController` mengunci baris `super_admin` aktif dengan `lockForUpdate()` di dalam transaksi sebelum mengizinkan penurunan peran, penonaktifan atau pengarsipan `super_admin` aktif terakhir, serta menolak domain arsip `.invalid` pada form akun. Migrasi promosi awal (`2026_12_28_000002_promote_existing_admins_to_super_admin`) bersifat fail-closed terhadap `config('mitra.super_admin_email')` dan hanya mempromosikan otomatis jika terdapat tepat satu admin aktif.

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
- Tanda tangan pemilik (`OwnerSignatureService`) bersifat **opt-in** (kosong secara default untuk tinta basah). Rute preset (`GET /admin/owner-signature/preset`), simpan (`POST /admin/owner-signature`), dan hapus (`DELETE /admin/owner-signature`) dibatasi khusus `super_admin` dengan `Cache-Control: private, no-store`, berkas preset berada di luar `public/` (`resources/assets/signatures/ttd-pak-iwan.png`), dan unggahan PNG didekode serta di-encode ulang via GD sebelum disimpan privat. Draf dokumen dan Surat Jalan Gudang tidak pernah menerima tanda tangan digital, sedangkan pada cetak web (`/supply-orders/{id}/nota-print`, `/monthly-invoices/{id}/print`) pengeditan kolom pemilik dikunci khusus `super_admin`.
- Persistensi draf formulir (`useFormDraft`) hanya memakai `sessionStorage` (dibersihkan saat logout), mengecualikan kata sandi/token/berkas, dan memangkas kunci harga beli/HPP/margin untuk seluruh peran selain `super_admin`.

## Perlindungan lingkungan

`SecurityHeadersMiddleware` menetapkan COOP dan CORP ke `same-origin`, `X-Frame-Options` ke `SAMEORIGIN` dan `X-Content-Type-Options` ke `nosniff`. Respons untuk pengguna terautentikasi atau rute `two-factor.*` memakai `private` dan `no-store`. HSTS berlaku di lingkungan produksi dengan `includeSubDomains`.

**Jangan menjalankan `PtMasDemoSeeder` atau mengaktifkan simulasi demo di produksi.** Seeder menolak lingkungan `production` kecuali ada pengesampingan eksplisit (`PTMAS_ALLOW_DEMO_SEED=true`), dan preset simulasi `POST /order-intakes/demo-preset` selalu dinonaktifkan saat `APP_ENV=production` atau `PTMAS_ENABLE_DEMO_PRESETS=false`. Periksa [kesiapan produksi](../operations/readiness.md) dan [pengujian keamanan](../quality/testing.md) sebelum rilis.
