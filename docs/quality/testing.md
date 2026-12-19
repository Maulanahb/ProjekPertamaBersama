# Strategi pengujian PT MAS Supply (FoodFlow Vol 2)

Tujuan pengujian adalah memastikan setiap peran hanya menerima data yang diizinkan, stok berubah sesuai barang fisik, dan setiap nota ditagih tepat sekali. Gunakan data sintetis dan pisahkan basis data pengujian dari data operasional.

## Pengujian otomatis

PHPUnit 12.5 menggunakan konfigurasi `phpunit.xml` dengan SQLite dalam memori. Uji fitur memakai factory, `RefreshDatabase` dan `assertInertia` untuk memeriksa komponen, properti, dan data yang tidak boleh dikirim. Uji integrasi eksternal memakai respons tiruan. Verifikasi penguncian serentak secara terpisah pada PostgreSQL uji.

| Cakupan | Acuan di direktori `tests` | Hasil yang harus dibuktikan |
| --- | --- | --- |
| Identitas dan sesi | `Feature/Auth/AuthenticationTest.php`, `Feature/Auth/SocialiteAuthenticationTest.php`, `Feature/Auth/TwoFactorAuthenticationTest.php`, `Feature/AuthHardeningTest.php` | Login dan pengalihan benar, email Google terverifikasi, tantangan 2FA, pencabutan akses dan pembatasan percobaan. |
| Pemisahan peran | `Feature/CustomerPortalIsolationTest.php`, `Feature/PtMasReviewHardeningTest.php`, `Feature/PtMasMarginAndSecurityTest.php` | RS lain tidak dapat diakses, akun nonaktif ditolak, harga beli tidak bocor ke Gudang, hanya Admin dapat melihat margin. |
| Keamanan Wave A | `Feature/SecurityWaveAHardeningTest.php` | Pemeriksaan Markdown secara rekursif, pengamanan formula CSV, keluaran cetak, validasi ulang aktor antrean, batas impor, status PO, header dan tanda tangan. |
| Ekstraksi dan kontrak | `Unit/PtMasOrderParserAndMatcherTest.php`, `Feature/OrderIntakeFlowTest.php` | CSV, XLSX, teks, respons Gemini dan kegagalan koneksi, satuan, alias, harga periode dan selisih harga PO. |
| Persediaan | `Feature/MaterialReceiptStockInTest.php`, `Feature/StockCardAdjustmentTest.php`, `Feature/IngredientImportTest.php` | Hanya barang baik menambah stok, selisih fisik tercatat, impor tervalidasi. |
| Pesanan dan penagihan | `Feature/ApiTest.php`, `Feature/SupplyOrderNotaAndInvoiceTest.php` | Token dan idempotensi, kuantitas aktual, nota, pengelompokan tagihan dan pencegahan duplikasi. |

Jalankan pengujian terarah selama perubahan, lalu verifikasi seluruh rangkaian sebelum rilis dari akar proyek.

```powershell
php artisan test --compact tests/Feature/SecurityWaveAHardeningTest.php tests/Feature/Auth/SocialiteAuthenticationTest.php
php artisan test --compact tests/Unit/PtMasOrderParserAndMatcherTest.php
php vendor/bin/pint --dirty --format agent
npm run typecheck
npm run build
php artisan test --compact
git diff --check
```

Pint memformat PHP yang berubah. Pemeriksaan TypeScript dan kompilasi Vite harus sama-sama berhasil. Tinjau perubahan format dan catat kasus yang dilewati beserta alasannya.

## Playwright dengan pytest

Gunakan Python dengan `pytest`, `pytest-playwright` dan Chromium. Konfigurasi `pytest.ini` mencari `tests/e2e/test_*.py` dan menggunakan aplikasi lokal pada port 8000. Pastikan aplikasi uji berjalan, bahasa aplikasi Indonesia, aset tersedia, dan akun uji aktif tanpa tantangan 2FA. Siapkan katalog dengan harga beli positif serta setidaknya satu penerimaan dengan rincian berharga untuk menguji penyamaran data.

| Peran | Email bawaan fixture | Tujuan setelah login |
| --- | --- | --- |
| Admin | `admin@ptmas.test` | `/admin/dashboard` |
| Gudang | `gudang@ptmas.test` | `/gudang/dashboard` |
| RS | `customer@rsmalang.test` | `/portal/dashboard` |

Akun bawaan di atas langsung cocok dengan `PtMasDemoSeeder` (password `password123`). Gunakan `E2E_CUSTOMER_EMAIL` dan `E2E_PASSWORD` melalui environment variable bila menggunakan akun uji lain, serta `--base-url` untuk menyesuaikan alamat server uji.

```powershell
python -m pytest --collect-only -q
python -m pytest tests/e2e -v
```

`test_auth.py` memeriksa login gagal dan berhasil, pengalihan `/dashboard`, penolakan lintas peran, navigasi Inertia dan logout. `test_inventory.py` memeriksa katalog, hak impor, kartu stok, penerimaan dan data harga Gudang. Jika daftar penerimaan kosong, pemeriksaan harga detail tidak dijalankan. Lengkapi data dan ulangi sebelum menyetujui cakupan tersebut. Lindungi rekaman penelusuran dan tangkapan layar kegagalan karena dapat berisi data sesi.

## Daftar penerimaan pengguna (UAT)

Siapkan dua RS dengan harga kontrak berbeda untuk SKU yang sama. Catat saldo awal, jumlah pesanan, harga kontrak, dan biaya internal sebagai pembanding.

- [ ] **Admin** membuat PO vendor dan mencatat penerimaan parsial dengan satu baris baik serta satu baris rusak. Saldo tetap sampai Gudang mengonfirmasi.
- [ ] **Gudang** mengonfirmasi sekali, memeriksa kartu stok, lalu mencoba mengonfirmasi ulang. Hanya jumlah baik yang masuk satu kali. Periksa halaman, ekspor, dan cetakan tanpa harga beli.
- [ ] **RS pertama** mengunggah PO, mengoreksi satuan dan mengirim draf. **RS kedua** ditolak saat membuka draf, berkas, pesanan, nota atau tagihan milik RS pertama.
- [ ] **Admin** memeriksa harga PO yang berbeda dari kontrak, menyetujui pemetaan dan memeriksa nilai jual. Ulangi lewat API dengan kunci yang sama dan pastikan pengulangan permintaan API hanya menghasilkan satu pesanan API.
- [ ] **Gudang** menimbang, mengirim, lalu menyimpan ulang jumlah yang sama. Saldo akhir sesuai jumlah terkirim dan tidak berkurang dua kali.
- [ ] **Admin** menerbitkan tagihan bulanan dan mengulang proses tanpa nota baru. Tidak muncul tagihan ganda. Periksa jatuh tempo, status lunas, pembatasan koreksi setelah penagihan dan margin setelah biaya operasional.
- [ ] **Penguji** menonaktifkan akun uji yang masih memiliki sesi, token dan pekerjaan antrean. Pastikan akses berikutnya ditolak dan pekerjaan tidak menghasilkan data terlarang.

Catat versi aplikasi, lingkungan, pelaksana, tanggal, hasil aktual, bukti yang sudah disamarkan dan keputusan lulus atau gagal untuk tiap skenario. Tunda rilis jika ada kebocoran data, duplikasi transaksi, atau selisih stok yang belum dijelaskan.
