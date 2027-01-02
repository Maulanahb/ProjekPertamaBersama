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

Jika lingkungan lokal memakai `AI_PROVIDER=orcarouter`, jalankan rangkaian tes di PowerShell dengan `cmd.exe /d /c "set AI_PROVIDER=gemini&& php artisan test --compact"`. Tes draf manual di `OrderIntakeFlowTest` memakai respons tiruan Gemini dan mengikuti pilihan penyedia dari lingkungan. Perintah ini hanya mengatur penyedia selama pengujian dan tidak mengubah `.env`.

## Playwright dengan pytest

Gunakan Python dengan `pytest`, `pytest-playwright` dan Chromium. Konfigurasi `pytest.ini` mencari `tests/e2e/test_*.py` dan menggunakan aplikasi lokal pada port 8000. Pastikan aplikasi uji berjalan, bahasa aplikasi Indonesia, aset tersedia, dan akun uji aktif tanpa tantangan 2FA. Siapkan katalog dengan harga beli positif serta setidaknya satu penerimaan dengan rincian berharga untuk menguji penyamaran data.

| Peran | Email bawaan fixture | Tujuan setelah login |
| --- | --- | --- |
| Admin | `admin@ptmas.test` | `/admin/dashboard` |
| Gudang | `gudang@ptmas.test` | `/gudang/dashboard` |
| RS | `customer@rsmalang.test` | `/portal/dashboard` |

Akun bawaan di atas langsung cocok dengan `PtMasDemoSeeder` (password `password123`). Gunakan `E2E_CUSTOMER_EMAIL` dan `E2E_PASSWORD` melalui environment variable bila menggunakan akun uji lain, serta `--base-url` untuk menyesuaikan alamat server uji.

Untuk menjalankan suite E2E lengkap (termasuk skenario paginasi 51 PO `R4-02` di `test_supply_layout.py`) pada basis data SQLite dan storage uji terisolasi tanpa mencemari `PtMasDemoSeeder`, jalankan:

```powershell
# Arahkan DB_DATABASE ke file SQLite temp baru & LARAVEL_STORAGE_PATH ke folder storage temp baru,
# set AI_PROVIDER=gemini serta kosongkan GEMINI_API_KEY & ORCAROUTER_API_KEY, lalu verifikasi koneksi efektif.
php artisan migrate --seed --seeder=PtMasDemoSeeder --no-interaction
php artisan db:seed --class=PtMasE2eSeeder --no-interaction
python -m pytest tests/e2e -v --base-url=http://127.0.0.1:8000
```

`PtMasE2eSeeder` hanya boleh berjalan pada `local`/`testing`, bersifat idempoten, tidak dipanggil oleh `DatabaseSeeder` maupun `PtMasDemoSeeder`, dan menyiapkan tepat 51 PO `needs_review` (`TEST-R4-02-PO-001` s.d. `TEST-R4-02-PO-051`, termasuk `007`). Fixture `login_as` pada `tests/e2e/conftest.py` menggunakan cache cookie sesi per peran agar rangkaian tes tidak memicu `throttle:login` (5/menit per email+IP) tanpa melonggarkan batas keamanan server.

```powershell
python -m pytest --collect-only -q
python -m pytest tests/e2e -v
```

`test_auth.py` memeriksa login gagal dan berhasil, pengalihan `/dashboard`, penolakan lintas peran, navigasi Inertia dan logout. `test_inventory.py` memeriksa katalog, hak impor, kartu stok, penerimaan dan data harga Gudang. Jika daftar penerimaan kosong, pemeriksaan harga detail tidak dijalankan. Lengkapi data dan ulangi sebelum menyetujui cakupan tersebut. Lindungi rekaman penelusuran dan tangkapan layar kegagalan karena dapat berisi data sesi.

`python -m pytest tests/e2e/test_supply_layout.py -q` menguji alur PO, belanja, timbang, nota dan laporan. Gunakan data sintetis dengan PO menunggu pemeriksaan dan pesanan siap ditimbang. Periksa lebar halaman pada 1440, 1024, 768, 360 dan 390 px. Pencarian RS di Nota dan Timbang harus mempertahankan tab asal. Saat beralih antara Per RS dan Gabungan, pilihan tab dan isian pencarian harus tetap benar.

## Daftar penerimaan pengguna (UAT)

Untuk menguji serah terima, jalankan `php vendor/bin/phpunit tests/Feature/OrderIntakeReviewDraftTest.php` dengan dua identitas Admin dari factory. Tes browser `test_review_draft_conflict_keeps_local_edits_until_reload` memakai dua tab dari sesi yang sama dan menyimpan perubahan pada PO uji. Pastikan hanya data sintetis yang dipakai. Lihat [skenario pengujian dan uji ulang Muse](prompt-muse-r4.md).

Siapkan dua RS dengan harga kontrak berbeda untuk SKU yang sama. Catat saldo awal, jumlah pesanan, harga kontrak, dan biaya internal sebagai pembanding.

- [ ] **Admin** membuat PO vendor dan mencatat penerimaan parsial dengan satu baris baik serta satu baris rusak. Saldo tetap sampai Gudang mengonfirmasi.
- [ ] **Gudang** mengonfirmasi sekali, memeriksa kartu stok, lalu mencoba mengonfirmasi ulang. Hanya jumlah baik yang masuk satu kali. Periksa halaman, ekspor, dan cetakan tanpa harga beli.
- [ ] **RS pertama** mengunggah PO, mengoreksi satuan dan mengirim draf. **RS kedua** ditolak saat membuka draf, berkas, pesanan, nota atau tagihan milik RS pertama.
- [ ] **Admin** memeriksa harga PO yang berbeda dari kontrak, menyetujui pemetaan dan memeriksa nilai jual. Ulangi lewat API dengan kunci yang sama dan pastikan pengulangan permintaan API hanya menghasilkan satu pesanan API.
- [ ] **Gudang** menyimpan draf timbang lalu menandai terkirim. Draf tidak memotong stok. Gudang tidak dapat mengoreksi nota final. **Admin** memeriksa saldo dan riwayat koreksi.
- [ ] **Admin** menerbitkan tagihan bulanan dan mengulang proses tanpa nota baru. Tidak muncul tagihan ganda. Periksa jatuh tempo, status lunas, pembatasan koreksi setelah penagihan dan margin setelah biaya operasional.
- [ ] **Penguji** menonaktifkan akun uji yang masih memiliki sesi, token dan pekerjaan antrean. Pastikan akses berikutnya ditolak dan pekerjaan tidak menghasilkan data terlarang.

Catat versi aplikasi, lingkungan, pelaksana, tanggal, hasil aktual, bukti yang sudah disamarkan dan keputusan lulus atau gagal untuk tiap skenario. Tunda rilis jika ada kebocoran data, duplikasi transaksi, atau selisih stok yang belum dijelaskan.

## R4 · Rekonsiliasi nota harian dan invoice

Gunakan [UAT-25 sampai UAT-28 dalam PRD](../product/prd.md). Angka berikut adalah hasil yang diharapkan. Catat hasil pelaksanaan terpisah.

### TASK-16 dan TASK-21

1. Tambahkan dua pelanggan uji. Pastikan kode duplikat ditolak dan nomor transaksi yang sudah terbit tidak berubah setelah profil diedit.
2. Dari detail masing-masing pelanggan, buka kontrak. Pilih periode yang sama dan impor harga tomat berbeda dari XLSX dan CSV. Periksa bahwa lembar, harga dan pelanggan tujuan sesuai.
3. Uji satuan berbeda, nama ambigu, harga kosong dan dua baris yang mengarah ke SKU sama. Koreksi atau keluarkan baris bermasalah. Batalkan pratinjau dan pastikan belum ada perubahan di database.
4. Terapkan hasil dan simpan draf. Pastikan harga di portal tetap sampai Admin menerbitkan draf. Periksa tiap portal setelah terbit dan pastikan Gudang serta pelanggan tidak dapat memakai endpoint impor.

### TASK-18 · UAT-26

- [ ] Simpan 1,035 kg sebagai draf. Finalisasi harus tertahan tanpa pembulatan. Setelah timbang ulang, masukkan hasil dengan maksimal dua desimal.
- [ ] Buka PO di dua sesi. Setujui revisi jumlah di sesi pertama. Pastikan sesi kedua tidak bisa menyimpan draf atau mengirim versi lama meski ID barang tetap sama.
- [ ] Pada data sintetis, hilangkan bukti stok keluar satu SKU dan sisakan transaksi masuk. Koreksi harus ditolak tanpa perubahan saldo atau nota.

Siapkan tiga PO terpisah untuk satu RS, satu SKU dan satu bulan realisasi. Masing-masing memesan 1 kg pada harga kontrak Rp40.000/kg. Mulai dengan stok bebas 5 kg tanpa alokasi lain. Jangan sertakan transaksi lain, diskon atau koreksi dalam invoice pertama.

| PO | Timbang aktual | Nota final | Sisa stok berurutan |
|---|---:|---:|---:|
| A | 1,03 kg | Rp41.200 | 3,97 kg |
| B | 1,20 kg | Rp48.000 | 2,77 kg |
| C | 1,40 kg | Rp56.000 | 1,37 kg |

- [ ] Kosongkan jumlah dan pastikan tinjauan tertahan. Isi kembali, buka tinjauan, centang, kembali lalu ubah jumlah. Pastikan konfirmasi harus diulang. Periksa juga pengiriman yang sama persis dengan PO.
- [ ] Simpan draf timbang. PDF draf tetap menunjukkan estimasi Rp40.000 per PO, stok tetap dan invoice belum memuat nota tersebut. Di pesanan terpisah, cocokkan PO 1 kg dan realisasi 1,5 kg dengan estimasi Rp40.000 serta tagihan final Rp60.000.
- [ ] Setelah setiap realisasi, cocokkan PDF Admin dan RS pemilik dengan kartu stok serta laporan pengiriman. Surat jalan Gudang harus bebas harga. Cetak ulang tidak mengubah saldo.
- [ ] Rekap tiga nota sekali saja. Total 3,63 kg dan Rp145.200. Ulangi rekap dan pastikan tidak ada duplikasi. Setelah masuk invoice, koreksi timbang ditolak.
- [ ] Pada data uji terpisah, kirim 1,03 kg lalu koreksi menjadi 1 kg sebelum penagihan. Hanya Admin dengan alasan yang dapat mengoreksi. Saldo bertambah 0,03 kg dan nota menjadi Rp40.000.
- [ ] Ulangi pengiriman 1,03 kg dengan stok bebas 1 kg. Sistem menahan realisasi tanpa mengubah stok atau menerbitkan nota final.

### Pemeriksaan lintas modul

- [ ] **UAT-25 dan TASK-20.** Terbitkan kontrak berbeda untuk dua RS pada tanggal sama. Tolak periode bertumpuk untuk RS yang sama. Setelah berganti bulan, revisi jumlah dan tambahkan barang sesuai kontrak asal. Cocokkan Portal, API dan nota masing-masing.
- [ ] **UAT-27.** Masukkan tiga PO terpisah untuk tiga peruntukan. Cocokkan kode RS, nomor eksternal, nomor PO, peruntukan dan nomor nota. Periksa hasil saat urutan berganti bulan. Catat PO campuran sebagai keputusan terbuka.
- [ ] **UAT-28.** Bandingkan tanggal dokumen, input, jadwal dan realisasi. Periksa tanggal acuan harga pada intake serta API dengan dan tanpa `order_date`. Invoice mengikuti bulan realisasi.
- [ ] **TASK-28.** Uji teks WA, foto, PDF, XLSX dan CSV sintetis. Untuk dua kandidat sawi, periksa pemilihan SKU dan satuan sebelum persetujuan. Simulasikan kegagalan Gemini yang dapat dicoba ulang. Jika OrcaRouter dikonfigurasi, hanya teks dan gambar yang boleh diteruskan.

Rujukan regresi di `tests/Feature` meliputi `PrdAlignmentTest.php`, `PricePeriodTest.php` (termasuk referensi harga beli baca-saja bulan sebelumnya TASK-24 tahap 3), `OrderRevisionTest.php`, `SupplyOrderNotaAndInvoiceTest.php`, `MonthlyInvoiceFr07Test.php`, dan `OwnerAnalyticsFr08Test.php` (termasuk bukti rekonsiliasi dua RS, nota tanpa baris, invoice tidak cocok & `unlinked_period_invoice`, fallback riwayat penerimaan umum per RS tanpa bocor tanggal/barang/rusak, siklus lintas bulan, biaya belum lengkap, dan omzet nol TASK-24). Pada lingkungan ini, jalankan suite lengkap dengan `php vendor/bin/phpunit` (Artisan meneruskan `--no-interaction` ke PHPUnit). Uji parser ada di `tests/Unit/PtMasOrderParserAndMatcherTest.php`. Validasi satu bulan nyata bersama mitra (TASK-24 tahap 4) tetap terbuka hingga keputusan dan contoh tersamarkan tersedia.
