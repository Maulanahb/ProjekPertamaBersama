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

### Cara hitung modal barang (HPP) yang dipakai sementara

Saat ini aplikasi menghitung modal barang memakai **rata-rata modal stok yang ada ditambah belanja baru**, supaya tidak perlu memisahkan karung kemarin dan karung hari ini secara manual.

Contoh mudah dengan ayam (harga jual ke RS Rp42.500/kg):

1. Sisa ayam kemarin: **5 kg** (modal Rp160.000, atau Rp32.000/kg).
2. Belanja hari ini: **25 kg x Rp35.000 = Rp875.000**.
3. Total stok di gudang: **30 kg** dengan total modal **Rp1.035.000**.
4. Modal rata-rata per kg = `Rp1.035.000 / 30 kg` = **Rp34.500/kg**.

Hasil pengiriman hari ini:

| Rumah sakit | Jumlah kirim | Tagihan ke RS | Modal barang (HPP) | Untung kotor |
| --- | ---: | ---: | ---: | ---: |
| RS A | 20 kg | Rp850.000 | Rp690.000 | Rp160.000 |
| RS B | 10 kg | Rp425.000 | Rp345.000 | Rp80.000 |
| Total | 30 kg | Rp1.275.000 | Rp1.035.000 | Rp240.000 (18,8%) |

Catatan penting:

- Kalau ada ongkir kirim Rp40.000, biaya itu dicatat terpisah sebagai biaya operasional usaha, jadi sisa untung usaha **Rp200.000**.
- Kalau besok beli ayam baru seharga Rp40.000/kg, transaksi kemarin yang sudah terkirim **tidak ikut berubah**. Modalnya tetap Rp34.500/kg.
- Selama belum disetujui mitra sebagai rumus final, angka modal dan untung di layar diberi tanda **Estimasi**.

### Daftar pertanyaan untuk mitra (bahasa sehari-hari)

Pakai daftar ini langsung saat ngobrol dengan mitra. Tidak ada istilah teknis atau koding.

| No | Hal yang ditanya | Pertanyaan siap dibacakan | Cara jalan sekarang | Jawaban mitra |
| --- | --- | --- | --- | --- |
| Q-01 | Cara hitung modal barang (HPP) | Menurut Bapak/Ibu, cara hitung modal rata-rata seperti contoh ayam di atas sudah cocok dengan kebiasaan usaha selama ini, atau selama ini hitungnya beda (misal pakai harga beli terakhir saja)? | Pakai rata-rata dari sisa stok + belanja baru, bertanda Estimasi | |
| Q-02 | Barang susut, ongkir, dan kuli | Kalau ada barang menyusut/rusak di jalan, ongkir dari pasar ke gudang, ongkir kirim ke RS, atau biaya tenaga/kuli, mana yang ingin dimasukkan ke modal barang dan mana yang cukup dicatat sebagai biaya usaha bulanan? | Ongkir kirim dan biaya umum dicatat terpisah sebagai biaya usaha; belum ada potongan susut otomatis | |
| Q-03 | Batas waktu bayar RS | Batas waktu bayar (misal 30 hari) itu dihitung dari **tanggal invoice dibuat** atau dari **tanggal tagihan diterima RS**? Apakah tiap RS punya aturan sendiri-sendiri? | Dihitung dari tanggal invoice dibuat ditambah masa bayar RS (kalau belum diisi, dianggap 30 hari) | |
| Q-04 | Barang kurang, rusak, atau lebih saat sampai | Kalau RS pesan 20 kg tapi yang layak diterima 18 kg (2 kg rusak), apakah tagihan langsung ikut 18 kg atau perlu berita acara dulu? Kalau beli/kirim lebih dari pesanan (misal 21 kg), boleh ditagihkan atau harus ada persetujuan RS dulu? | Tagihan ikut jumlah barang yang benar-benar dikirim (tidak boleh melebihi pesanan tanpa revisi atau PO baru) | |
| Q-05 | Revisi setelah tagihan keluar | Kalau RS baru protes atau minta koreksi setelah nota atau invoice bulanan sudah terkirim, cukup dicatat sebagai potongan/penyesuaian di invoice itu atau RS minta surat/nota revisi baru? | Nilai nota lama tidak diubah; koreksi dicatat sebagai penyesuaian resmi di invoice agar ada riwayatnya | |
| Q-06 | Bayar cicilan atau ada potongan | Apakah ada RS yang bayarnya nyicil beberapa kali, atau transfernya kadang terpotong biaya admin bank/pajak? | Sementara hanya mencatat lunas satu kali penuh sesuai total invoice | |
| Q-07 | Kalau barang di pasar kurang | Misal hari yang sama ada dua RS pesan ayam dan barang di pasar tidak cukup untuk semua, apakah ada RS tertentu yang wajib didahulukan atau dibagi sesuai keputusan Admin hari itu? | Admin yang membagi manual; aplikasi hanya mengingatkan pesanan tanggal paling awal | |
| Q-08 | Tanda peringatan untung tipis | Di laporan pemilik, kapan untung per barang dianggap aman, perlu hati-hati, atau rugi? Cukup dihitung dari harga belanja asli di nota (tanpa perlu catat harga pasar terpisah tiap hari)? | Aman mulai 15%, hati-hati 10-14,9%, waspada 0-9,9%, rugi di bawah 0%; pakai harga nota belanja asli | |
| Q-09 | Draf nota untuk RS | Sebelum barang benar-benar dikirim, RS bisa unduh draf nota bertuliskan **"DRAF - BELUM MENJADI TAGIHAN"**. Setelah dikirim, draf ditutup dan diganti nota resmi. Apakah tulisan itu sudah cukup jelas supaya RS tidak salah bayar? | Draf berubah ikut revisi yang disetujui; tagihan akhir bulan hanya ambil nota resmi yang sudah terkirim | |
| Q-10 | Izin baca foto/PDF & simpan arsip | Apakah boleh foto/PDF pesanan dan nota (bisa disamarkan dulu saat uji coba) dibantu dibaca otomatis oleh layanan pihak ketiga seperti Google Gemini? Apakah foto yang sudah diperkecil ukurannya (asal angka masih jelas terbaca) boleh dianggap bukti sah, dan berapa lama berkas wajib disimpan? | Uji coba memakai contoh yang sudah disamarkan dan berkas asli disimpan tanpa dihapus otomatis | |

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
