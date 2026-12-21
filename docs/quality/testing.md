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
| RS pertama | `customer@rsmalang.test` | `/portal/dashboard` |
| RS kedua | `customer@rspasuruan.test` | `/portal/dashboard` |

Akun bawaan di atas langsung cocok dengan `PtMasDemoSeeder` (password `password123`). Gunakan `E2E_CUSTOMER_EMAIL` dan `E2E_PASSWORD` melalui environment variable bila menggunakan akun uji lain, serta `--base-url` untuk menyesuaikan alamat server uji.

```powershell
python -m pytest --collect-only -q
python -m pytest tests/e2e -v
```

`test_auth.py` memeriksa login gagal dan berhasil, pengalihan `/dashboard`, penolakan lintas peran, navigasi Inertia dan logout. `test_inventory.py` memeriksa katalog, hak impor, kartu stok, penerimaan dan data harga Gudang. `test_supply_layout.py` memeriksa tata letak responsif (1440 x 900 dan 390 x 844), koreksi PO setelah unggah CSV, serta perpindahan mode Daftar Belanja (`Gabungan`/`Per PO`) pada lingkungan demo terpisah. Jika daftar penerimaan kosong, pemeriksaan harga detail tidak dijalankan. Lengkapi data dan ulangi sebelum menyetujui cakupan tersebut. Lindungi rekaman penelusuran dan tangkapan layar kegagalan karena dapat berisi data sesi.

## Daftar penerimaan pengguna (UAT)

Panduan ini mengikuti **24 skenario PRD v1.6** ([PRD bagian 4](../product/prd.md#4-acceptance-criteria-dan-skenario-penerimaan-mvp)) dan dipakai langsung saat sesi UAT serta pertemuan validasi bersama mitra. Catatan riwayat versi tetap dikelola di Notion.

### Prasyarat sesi UAT

- Gunakan basis data dan direktori penyimpanan privat demo yang terpisah dari data operasional (ikuti [strategi pemulihan SQLite](../architecture/database.md#pemulihan-sqlite-untuk-pilot)).
- Pastikan kode berada pada commit terbaru setelah `php artisan migrate`, `npm run build`, dan seed akun demo aktif (`admin@ptmas.test`, `gudang@ptmas.test`, `customer@rsmalang.test`, `customer@rspasuruan.test`).
- Siapkan perangkat laptop dan HP fisik untuk menguji alur unggah, koreksi manual, Daftar Belanja, serta cetak/unduh PDF dan TXT (melengkapi uji Chromium `test_supply_layout.py`).
- Gunakan sampel dokumen PO/nota tersamarkan (PDF, XLSX/CSV, foto, dan teks WhatsApp) sampai izin pemrosesan data asli oleh penyedia AI dikonfirmasi.
- Validasi otomatis (`PHPUnit` / `pytest`) membuktikan logika inti, isolasi peran, dan regresi; seluruh 24 skenario tetap memerlukan tanda terima manual pada lingkungan demo bersama mitra.

### Matriks 24 skenario UAT (PRD v1.6)

Isi kolom **Status** dengan `Belum diuji`, `Lulus`, atau `Gagal`. Jika gagal, catat langkah reproduksi dan bukti yang sudah disamarkan.

| ID | Peran | Skenario ringkas | Hasil yang diharapkan | Acuan uji otomatis | Status | Penguji / Tgl | Catatan / Bukti |
| --- | --- | --- | --- | --- | --- | --- | --- |
| UAT-01 | Admin | PO 7 Jan (20 kg, Rp42.500/kg), input 8 Jan, kirim 9 Jan saat harga Rp44.000 | Nota Rp850.000; invoice Januari mempertahankan nilai tersebut | `PricePeriodTest` | Belum diuji | | |
| UAT-02 | Admin | PO 31 Jan dikirim 1 Feb | Harga mengikuti 31 Jan; nota masuk invoice Februari satu kali | `MonthlyInvoiceFr07Test` | Belum diuji | | |
| UAT-03 | Admin | Dokumen PO sama diterima dari portal dan WA | Admin mendapat peringatan duplikasi sebelum pesanan kedua menambah kebutuhan | `OrderIntakeFlowTest` | Belum diuji | | |
| UAT-04 | Admin / Gudang | Dua RS pesan 20 kg dan 25 kg ayam tanggal sama; beli dan alokasi 40 kg | Satu baris menampilkan kebutuhan 45 kg dan kekurangan 5 kg tanpa buka detail | `ShoppingListTest` | Belum diuji | | |
| UAT-05 | RS / Admin | RS pertama meminta tambah 5 kg pada UAT-04 | Sebelum setuju tetap 45 kg; sesudah setuju menjadi 50 kg dan kurang 10 kg | `OrderRevisionTest`, `ShoppingListTest` | Belum diuji | | |
| UAT-06 | Admin / Gudang | Kebutuhan turun menjadi 35 kg setelah pembelian 40 kg | Kelebihan 5 kg tampil; riwayat pembelian tetap 40 kg | `OrderRevisionTest`, `ShoppingListTest` | Belum diuji | | |
| UAT-07 | Admin / Gudang | Beli barang sama dua kali harga beda, sekali tanpa nama toko | Kedua transaksi tersimpan dan terlacak; Gudang tidak melihat biaya | `ReceiptAllocationTest` | Belum diuji | | |
| UAT-08 | Admin / Gudang | PO 20 kg, beli terverifikasi 21 kg, konfirmasi kirim 20 kg | Nota 20 kg, sisa bebas 1 kg, tanpa susut otomatis | `ReceiptAllocationTest`, `SupplyOrderNotaAndInvoiceTest` | Belum diuji | | |
| UAT-09 | Admin | Dua nota Rp850.000 dan Rp440.000 direkap dua kali; RS kirim bukti WA | Total tetap Rp1.290.000; piutang berkurang satu kali sesudah verifikasi dana dan pelunasan | `MonthlyInvoiceFr07Test` | Belum diuji | | |
| UAT-10 | Admin | AI gagal baca foto atau tidak mengenali satuan | Admin melengkapi manual tanpa unggah ulang; tidak ada persetujuan otomatis | `OrderIntakeFlowTest`, `PtMasOrderParserAndMatcherTest` | Belum diuji | | |
| UAT-11 | RS | Customer mencoba membuka invoice milik RS lain | Akses ditolak dan rincian transaksi tidak tampil | `MonthlyInvoiceFr07Test`, `CustomerPortalIsolationTest` | Belum diuji | | |
| UAT-12 | RS / Admin | RS unggah PO via portal dan Admin unggah PO lain via WA | Hanya portal meminta konfirmasi customer; keduanya menunggu keputusan Admin | `CustomerPortalIsolationTest`, `OrderIntakeFlowTest` | Belum diuji | | |
| UAT-13 | Admin | Admin menerima revisi via WA | Bukti wajib tercatat sebelum keputusan; versi awal dan bukti tetap terlacak | `OrderRevisionTest` | Belum diuji | | |
| UAT-14 | Gudang / Admin | Gudang menandai Delivered tanpa konfirmasi portal RS | Nota masuk rekap bulan realisasi tanpa mengubah status pembayaran | `SupplyOrderNotaAndInvoiceTest`, `MonthlyInvoiceFr07Test` | Belum diuji | | |
| UAT-15 | Admin / Gudang | Dua PO RS sama (20 dan 25 kg), alokasi 15 kg ke PO pertama; pindah Gabungan/Per PO | Gabungan kurang 30 dari 45 kg; PO1 kurang 5 kg, PO2 kurang 25 kg; filter tetap sama | `ShoppingListTest`, `test_supply_layout.py` | Belum diuji | | |
| UAT-16 | Admin / Gudang | Setujui tambah 5 kg PO kedua di UAT-15, lalu Gudang cetak PO tersebut | Gabungan 50 kg; cetakan hanya memuat PO kedua 30 kg tanpa harga beli | `ShoppingListTest`, `OrderRevisionTest` (cetak manual) | Belum diuji | | |
| UAT-17 | Admin | Revisi PO lama setelah harga naik (Rp10.000 -> Rp12.000) | Tambahan 2 unit bernilai Rp20.000; jika harga lama kosong, persetujuan ditahan | `OrderRevisionTest`, `PricePeriodTest` | Belum diuji | | |
| UAT-18 | Admin | Pilih PO 20 dan 15 kg, kecualikan PO 10 kg; nota 30 kg (20/10) lalu 8 kg | PO kedua terima tambahan 5 kg, sisa 3 kg bebas; PO ketiga tetap kurang 10 kg | `ReceiptAllocationTest`, `PrdAlignmentTest` | Belum diuji | | |
| UAT-19 | Admin | AI gagal baca nota; Admin isi manual lalu respons AI datang terlambat | Hanya satu pembelian tersimpan sesuai nilai konfirmasi Admin (tanpa tertimpa) | `ReceiptAllocationTest` | Belum diuji | | |
| UAT-20 | Admin | Hari ini 20 kg, besok 15 dan 10 kg; tersedia 35 kg untuk seluruh PO | Hari ini otomatis 20 kg; Admin membagi 15 kg untuk besok; total kurang 10 kg | `ReceiptAllocationTest`, `PrdAlignmentTest` | Belum diuji | | |
| UAT-21 | Admin / Gudang | Kebutuhan 30 kg dan stok bebas 5 kg | Saran 25 kg; abaikan tetap 30 kg, pakai 3 -> 27 kg, pakai 5 -> 25 kg; buka ulang tidak dobel | `ShoppingListTest` | Belum diuji | | |
| UAT-22 | Admin | Contoh ayam FR-08 lalu input pembelian baru harga berbeda | HPP historis tetap Rp1.035.000; rekap usaha, per RS, dan per barang cocok | `OwnerAnalyticsFr08Test` | Belum diuji | | |
| UAT-23 | RS / Admin / Gudang | RS unduh draf 20 kg; revisi +5 kg menunggu lalu disetujui; timbang sementara 23 kg | v1 tetap 20 kg sampai setuju; unduhan berikut v2 (25 kg), bertanda draf, belum tertagih | `OrderRevisionTest` | Belum diuji | | |
| UAT-24 | RS / Admin / Gudang | Jadwal 31 Des, realisasi 1 Jan sebanyak 23 kg | Tautan draf ditutup; nota final 23 kg ditagihkan sekali di Januari; RS lain/nonaktif ditolak | `OrderRevisionTest`, `MonthlyInvoiceFr07Test` | Belum diuji | | |

### Uji tambahan keamanan, API dan operasional

- [ ] **Admin dan Gudang** menjalankan penerimaan parsial (1 baris baik, 1 baris rusak). Pastikan hanya jumlah baik yang menambah stok satu kali, saldo tetap sebelum konfirmasi Gudang, serta ekspor dan cetakan Gudang bebas harga beli.
- [ ] **Integrasi API**: kirim ulang `POST /api/v1/supply-orders` dengan `Idempotency-Key` yang sama dan pastikan hanya satu pesanan API tercipta.
- [ ] **Pencabutan akses**: nonaktifkan akun uji yang masih memiliki sesi web, token Sanctum, dan pekerjaan antrean. Pastikan akses berikutnya ditolak dan pekerjaan antrean tidak menghasilkan data terlarang.
- [ ] **Kesiapan NFR lokal**: catat hasil pengujian ulang jika lingkungan berubah (acuan pilot saat ini: daftar belanja 500 SKU p95 `141,10 ms`, 8 uji Playwright `test_supply_layout.py`, serta uji restore SQLite via `tools/sqlite_snapshot.py` untuk `INV-202612-0001`).

### Daftar pertanyaan validasi bisnis untuk mitra

Gunakan tabel berikut saat pertemuan validasi untuk mengunci GAP-01, GAP-11, GAP-12, dan [keputusan terbuka PRD bagian 6.3](../product/prd.md#63-keputusan-terbuka).

| ID | Topik / Acuan | Pertanyaan untuk mitra | Asumsi pilot saat ini | Dampak jika berubah | Keputusan mitra | Tgl / PIC |
| --- | --- | --- | --- | --- | --- | --- |
| Q-01 | Termin & jatuh tempo (GAP-01 / FR-07.04) | Apakah jatuh tempo dihitung sejak tanggal terbit invoice atau sejak dokumen lengkap diterima RS? Apakah tiap RS memiliki termin tetap atau ada termin khusus? | Hari kalender sejak `issue_date` + termin RS (default 30 hari; 0 hari = jatuh tempo saat terbit) | Mengubah rumus `due_date`, peringatan terlambat, dan laporan piutang jatuh tempo | | |
| Q-02 | Selisih barang, retur & batas kirim lebih (GAP-12 / FR-05.03, FR-06) | Saat barang diterima RS berbeda dari PO atau ada rusak/retur, apakah tagihan langsung mengikuti qty layak yang dikonfirmasi atau perlu berita acara koreksi? Bagaimana batas kelebihan kirim dan biaya selisih ke toko? | Tagihan memakai qty realisasi terkonfirmasi (maksimal qty PO); tambahan wajib revisi sebelum kirim atau PO baru setelah kirim; tanpa susut otomatis | Menentukan aturan selisih, kredit/koreksi nota final, dan pelaporan kerugian barang rusak | | |
| Q-03 | Metode HPP, susut & tenaga kerja (GAP-11 / FR-08.04) | Apakah metode rata-rata tertimbang bergerak dapat dipakai sebagai dasar HPP? Komponen susut, tenaga kerja, atau ongkir masuk mana yang harus dibebankan ke HPP vs biaya operasional usaha? | Rata-rata tertimbang bergerak berlabel `Estimasi`; ongkir keluar dan beban umum dicatat sebagai biaya operasional tanpa dibagi ke RS/barang | Mengubah rumus HPP, laba kotor, dan margin pada ketiga tingkat laporan Owner | | |
| Q-04 | Koreksi nota final & invoice terbit (FR-03.05, FR-07) | Jika revisi atau retur baru terjadi setelah nota final atau invoice sudah diterbitkan, apakah cukup memakai penyesuaian di invoice berjalan (koreksi beraudit) atau wajib terbit nota kredit/revisi PDF terpisah? | Revisi dikunci setelah `Delivered`/tertagih; koreksi nominal dilakukan melalui fitur koreksi beraudit pada invoice tanpa menimpa nota asli | Menentukan kebutuhan dokumen kredit resmi dan alur penomoran revisi | | |
| Q-05 | Pembayaran sebagian / cicilan (FR-07.05) | Apakah ada RS yang biasa membayar invoice secara bertahap/cicilan atau memotong transfer (mis. pajak/biaya admin)? | Pelunasan satu kali penuh sesuai nominal invoice; bukti transfer diverifikasi manual oleh Admin | Jika diperlukan, skema pembayaran harus diperluas untuk saldo cicilan dan bukti multipel | | |
| Q-06 | Prioritas alokasi antar-RS (FR-05.04) | Bila beberapa RS kekurangan barang yang sama pada tanggal kirim sama, apakah ada aturan prioritas tetap (mis. kontrak, urutan PO, RS tertentu) atau cukup dibagi manual Admin? | Admin memilih cakupan PO; urutan otomatis hanya berdasarkan tanggal kirim paling awal di antara PO terpilih; bila kurang dibagi manual | Menentukan aturan rekomendasi alokasi pada Daftar Belanja | | |
| Q-07 | Ambang indikator margin & rata-rata beli (FR-08.02) | Apakah ambang risiko margin `Aman >= 15%`, `Perhatian 10–<15%`, `Waspada 0–<10%`, `Merugi < 0%` sudah sesuai target usaha? Apakah cukup memakai harga beli aktual dari nota terverifikasi (log pasar opsional)? | Ambang `15% / 10% / 0%` berbasis `(harga jual - harga beli terakhir) / harga jual`; log pasar opsional | Menentukan warna peringatan dan apakah perlu pencatatan harga pasar rutin | | |
| Q-08 | Alur nota draf vs final ke RS (FR-06.03) | Apakah format watermark `DRAF - BELUM MENJADI TAGIHAN` dan penutupan tautan draf setelah `Delivered` sudah jelas bagi tim RS dan tidak menimbulkan salah tagih? | Draf PDF tersedia saat `Confirmed`/`Preparing` (v1, v2, dst.), ditutup setelah `Delivered` dan diganti Nota Final | Menentukan copy dokumen dan prosedur pengiriman PDF lewat WA | | |
| Q-09 | Penyedia AI, hosting & izin dokumen (PRD bagian 8) | Apakah mitra mengizinkan dokumen PO/nota (asli atau tersamarkan) diproses oleh API AI eksternal (Gemini / alternatif lain)? Apa preferensi hosting, domain resmi, anggaran bulanan, dan jadwal backup (RPO/RTO)? | Uji awal memakai Gemini Flash-Lite dan sampel tersamarkan; server & domain produksi belum ditetapkan | Menentukan pemilihan provider AI, hosting produksi, kebijakan privasi, dan jadwal backup | | |
| Q-10 | Kompresi foto & retensi arsip (PRD bagian 8) | Apakah foto nota terkompresi (mis. sekitar 0,5 MB selama angka terbaca) dapat diterima sebagai arsip bukti asli? Berapa lama dokumen PO, nota, bukti transfer, dan invoice wajib disimpan? | Simpan sumber asli privat tanpa penghapusan otomatis; perkiraan 2,4 GB/bulan untuk 50 berkas/hari tanpa kompresi | Menentukan kapasitas disk/objek, biaya tahunan, dan aturan retensi/backup | | |

### Log pertemuan & keputusan UAT

Salin ringkasan hasil sesi ini ke halaman tugas Notion masing-masing anggota setelah pertemuan selesai.

| Kolom | Isian |
| --- | --- |
| Tanggal & lokasi / tautan rapat | |
| Versi / commit yang diuji | `main` (`2bb082d`) |
| Lingkungan uji (URL, DB, perangkat) | |
| Peserta (PT MAS & tim pengembang) | |
| Ringkasan skenario (`Lulus` / `Gagal` / `Tertunda`) | |
| Keputusan kunci mitra (`Q-01` s.d. `Q-10`) | |
| Tindak lanjut & PIC (tautan Notion) | |
| Keputusan kesiapan pilot (`Lanjut` / `Tunda`) | |

Catat versi aplikasi, lingkungan, pelaksana, tanggal, hasil aktual, bukti yang sudah disamarkan dan keputusan lulus atau gagal untuk tiap skenario. Tunda rilis jika ada kebocoran data, duplikasi transaksi, atau selisih stok yang belum dijelaskan.
