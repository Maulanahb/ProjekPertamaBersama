# Alur Operasional & Use Cases — PT MAS Supply

Panduan ini menjelaskan alur yang tersedia. Lihat [revisi R4](revisi.md) untuk kebutuhan yang belum diterapkan dan [panduan uji](../quality/testing.md) untuk contoh nominal.

## FR-02 · Pemeriksaan PO

Admin dapat memilih **Simpan Draf Tinjauan** untuk menyimpan koreksi sebelum persetujuan dan kembali ke **Antrean Pesanan** (`/order-intakes`, pagination langsung 10 baris per halaman) dengan filter, halaman, serta status sebelumnya. Antrean diurutkan berdasarkan `COALESCE(submitted_at, created_at)` sehingga draf lama Customer yang baru dikonfirmasi tetap tampil di urutan teratas. Saat Customer mengonfirmasi PO di Portal RS, `order_intakes.submitted_at` diisi dan notifikasi in-app (`customer_po_submitted`) dikirim ke seluruh `super_admin` dan `admin` aktif non-arsip (tautan relatif `/order-intakes/{id}/review`). Admin lain bisa melanjutkan dari daftar **Pesanan (PO) Masuk**. Periksa nama pengunggah, penyimpan terakhir dan waktu simpan sebelum mengedit. Saat PO disetujui melalui **Setujui & Kirim ke Gudang** (atau **Setujui & Langsung Belanja** khusus Super Admin), identitas pemberi persetujuan dicatat terpisah dan notifikasi in-app dikirim ke antrean Gudang (tanpa WA otomatis). Draf internal tidak mengubah berkas asli, hasil ekstraksi, stok atau tagihan dan tidak tampil di Portal RS.

Jika **Konflik Versi Draf Tinjauan** muncul, catat koreksi lokal yang masih diperlukan. Pilih **Muat Ulang Data Terbaru**, bandingkan hasilnya, lalu terapkan kembali koreksi yang masih relevan. Pemuatan ulang mengganti isian lokal dengan versi tersimpan.

Saat Admin membuka kembali PO yang telah disetujui, halaman tinjauan menampilkan baris pesanan terkini beserta revisi yang disetujui dan harga kontrak yang tersimpan. Berkas asli tetap tersedia untuk membandingkan perubahan. Nilai pesanan dapat berbeda dari nota jika jumlah yang dikirim berbeda. Nama bahan nonaktif tetap terlihat di PO yang disetujui. Katalog pilihan hanya memuat bahan aktif.

Pada tabel PO, cari SKU berdasarkan nama, satuan, atau kategori. Bahan berharga tampil lebih dulu. Pemberitahuan di atas ringkasan membedakan isian wajib dari bahan yang dapat dicocokkan admin. Bila periode kontrak sudah berakhir, sumber estimasi terakhir ditampilkan di bawah ringkasan.

Dari portal, sistem menampilkan nomor PO otomatis sebelum unggahan atau input pesan. Nomor RS yang terbaca dari dokumen atau pesan disimpan untuk Admin tanpa perlu diisi customer. Tanggal kirim wajib diisi sebelum ekstraksi. Harga mengacu pada tanggal pembuatan draf. Jika tanggal di luar periode terbit, portal menampilkan estimasi periode terakhir sebelum tanggal PO, atau menunda estimasi bila belum ada periode yang dapat dipakai.

Admin memilih RS dan mengunggah sumber, menempel pesan, atau memilih Input manual. Di portal, akun menentukan RS dan konfirmasi customer hanya mengirim draf untuk ditinjau Admin. Perbedaan nama RS yang terbaca dan kemungkinan duplikasi menjadi peringatan untuk Admin. Periksa PO terdahulu sebelum memutuskan apakah dokumen merupakan revisi.

Pada draf manual, Admin dapat menempel satu pesan WhatsApp dan memilih **Proses** (label tombol saat berjalan: **Diproses…**). Jika penyedia utama mengalami gangguan sementara, teks atau foto PO dapat dialihkan ke layanan cadangan bila dikonfigurasi. PDF biner tidak dialihkan. Hasil baca ditambahkan ke tabel tanpa mengganti baris yang sudah diketik. Periksa kemungkinan baris ganda. Pesan dan hasil ekstraksi tersimpan pada draf. Koreksi manual di layar baru tersimpan saat draf disimpan atau persetujuan. Jika pembacaan gagal, coba lagi atau lanjutkan secara manual.

Customer wajib mengisi satuan yang tidak tercantum pada sumber. Pemilihan barang hanya menyarankan satuan dan tidak mengubah isian. Barang belum terpetakan tetap dapat dikirim kepada Admin. Ringkasan di atas tabel dapat menyaring baris yang perlu diperiksa.

Pada kolom SKU Katalog, ketik potongan nama barang atau kategori lalu pilih barang sesuai satuan. Pencarian mengabaikan huruf besar dan kecil. Jika tidak ada teks yang cocok, daftar hasil kosong. Customer dapat menyerahkan item yang belum cocok kepada Admin.

Gunakan **Tampilkan yang bermasalah** untuk memeriksa padanan, satuan, jumlah dan harga. Jika ada beberapa jenis sawi, pastikan jenisnya sebelum memilih SKU. Untuk bahan yang belum memiliki harga kontrak pada periode RS bulan berjalan, Admin dapat mengisi harga jual langsung di baris PO dengan dua pilihan: **Gunakan untuk PO ini saja** (default) atau **Simpan juga ke kontrak RS bulan ini** (diterapkan atomik saat persetujuan dengan `lockForUpdate()`, menolak timpa jika Admin lain sudah mengisi, dan diblokir untuk periode lintas bulan/umum). Untuk bahan baru, periksa harga dan cakupan periode sebelum memilih **Simpan dan gunakan**. Harga lama pada transaksi historis tidak berubah.

Admin Operasional mengelola **Pesanan (PO) Masuk**, **Nota & Invoice**, **Harga Jual**, **Katalog Bahan (SKU)** non-gudang, **Rumah Sakit**, dan laporan pengiriman RS tanpa akses ke gudang atau pengadaan. Super Admin melihat seluruh operasional RS dan gudang dalam satu grup **Operasional** (dipisah garis tipis sebelum **Harga Jual**), termasuk **Riwayat Transaksi**, **Persediaan**, dan **Manajemen Akun**. Gudang membuka **Persediaan** untuk berpindah antara tab **Stok Bahan Baku**, **Kartu Stok**, dan **Penerimaan Fisik**. Pembelian bahan baku kini tergabung di dalam **Belanja & Packing** melalui switch **Pesanan RS** | **Untuk Persediaan** (tanpa menu sidebar terpisah untuk pembelian maupun vendor; **Vendor (opsional)** terlipat secara default). Pada pembelian langsung tanpa PO, tersedia aksi **Simpan & Konfirmasi** satu klik untuk menyimpan sekaligus mengonfirmasi penerimaan fisik dalam satu transaksi. Tab **Riwayat Pembelian**, **Pesanan Vendor**, dan **Daftar & Riwayat Vendor** dapat diakses secara kontekstual khusus Super Admin.

Di dalam tab **Belanja & Packing** (**Pesanan RS**), tidak ada lagi tabel bawah duplikat per RS/PO (`PESAN`/`CADANGAN`/`BELI`). Filter rumah sakit dan **pemilih PO ringkas** (termasuk peruntukan, tanggal, centang seleksi lintas PO, dan pencarian) berada tepat di atas **satu tabel terpadu** (`Bahan`, `Kebutuhan`, `Dibeli` yang merangkum checkbox **Gunakan stok** per bahan dan input jumlah stok dipakai rapi tepat di bawah input `Dibeli` tanpa kolom `Gunakan Stok` terpisah, `Kirim Aktual`, `Harga Pasar`, `Biaya`; plus `Kontrak` dan `Tagihan` khusus `super_admin`). Baris berstok default tercentang hingga `min(tersedia, kebutuhan)` dengan master checkbox **Gunakan stok tersedia untuk semua bahan** (status parsial `indeterminate`) di bawah tabel dan tanpa checkbox bila stok `0`. Kolom **Dibeli** terisi awal dari saran `max(0, kebutuhan - stok dipilih)` tanpa menimpa edit manual, unggah nota, atau draf (`packing_draft`). Pembelian `0` tidak mewajibkan harga pasar; `Kirim Aktual` diisi manual dan divalidasi `<= stok dipilih + Dibeli`. Saat `stok dipilih + Dibeli - Kirim Aktual > 0`, tampil **Sisa X [unit]** dengan centang default **Simpan sisa ke inventori** (bila dilepas, selisih dicatat sebagai non-stok tanpa mengurangi stok gudang tak terkait). Label teknis `AI` dihapus dari alur pembelian (**Tambah Nota**, **Unggah Nota**, **Diproses…**). Satu tombol **Selesaikan Packing** langsung memvalidasi, melepas cadangan berlebih saat uncheck, dan memfinalisasi nota serta surat jalan sekaligus mengirim notifikasi in-app kembali ke Admin (tanpa WA otomatis).

Di Tinjau PO (Admin maupun Portal RS) dan Packing, titik atau koma tunggal pada kuantitas (mis. `1.035` maupun `1,035`) dibaca konsisten sebagai pemisah desimal; titik hanya diperlakukan sebagai pemisah ribuan bila disertai koma desimal (`1.250,5`) atau minimal dua kelompok ribuan (`1.000.000`). Selisih subtotal tertulis terhadap hasil hitung pada nota pembelian ditandai dan wajib dikonfirmasi sebelum finalisasi Packing (selaras dengan Catat Pembelian). TXT menampilkan saran beli per baris sesuai pilihan stok, sedangkan kebutuhan gabungan hanya mengurangi cadangan. Stok bebas yang belum dicadangkan dapat muncul pada lebih dari satu PO.

Pada dokumen final (**Nota Harian Final**, **Invoice Bulanan**, dan **Invoice Periode** — baik PDF DomPDF maupun cetak web), kolom tanda tangan pemilik **Pak Iwan** dan **Pihak Rumah Sakit** kosong secara default (siap tinta basah). Bila `super_admin` menyimpan tanda tangan PNG permanen lewat tombol **Simpan Permanen (TTD Pemilik)** (`POST /admin/owner-signature`, tersimpan privat di `signatures/owner-signature.png`), tanda tangan tersebut otomatis disematkan tepat satu kali di kolom kiri dokumen final — termasuk **Surat Jalan Gudang Final** secara **read-only** tanpa harga maupun canvas/tombol edit TTD (tetap dapat dihapus kembali ke mode tinta basah lewat tombol **Hapus TTD Permanen** / `DELETE /admin/owner-signature`). Draf nota/invoice dan draf Surat Jalan tidak pernah menyertakan gambar tanda tangan pemilik.

Untuk PO teks, nomor eksternal hasil AI harus tertulis eksplisit di pesan sumber (berawalan kode PO/order atau didahului label nomor PO/order) dan tidak mengambil judul pesan atau awalan nama barang. Penanganan satuan R5 mengikuti kontrak masing-masing (`ikat` tetap `ikat`, `kg` tetap `kg`, tanpa konversi otomatis lintas satuan); pesanan berbasis nominal rupiah (mis. `wortel Rp10.000` atau `10 ribu`) dipertahankan sebagai catatan nominal (`qty` kosong) dan ditahan sampai Admin mengonfirmasi jumlah dan satuan aktual; baris bersatuan tak dikenal (mis. `satuan-X`), satuan kosong, atau jumlah `0`/negatif tetap tampil di layar tinjau dengan peringatan dan ditahan sebelum persetujuan. Tanggal PO ditetapkan saat draf dibuat. AI membaca tanggal dokumen RS secara terpisah bila tersedia. Pilih **Hapus** di kanan baris untuk membuang bahan dari draf. Di layar tinjau Admin, peruntukan dapat dipilih untuk seluruh PO atau per barang. Gunakan **Tambah catatan** untuk instruksi pengiriman. Catatan yang sudah ada langsung ditampilkan. Tanggal input sistem dicatat otomatis terpisah dari tanggal dokumen. Resolver terpusat `OrderIntake::effectiveOrderDate()` menentukan tanggal acuan harga kontrak (snapshot pesanan saat disetujui -> koreksi beralasan Admin -> tanggal pembuatan draf / `inputDate()`). Tanggal dokumen RS (`document_order_date`) tetap disimpan terpisah untuk tampilan dan PDF Invoice tanpa otomatis menjadi acuan harga. Admin dapat melakukan koreksi tanggal acuan harga melalui opsi `Koreksi acuan harga` yang mewajibkan alasan dan menyimpan jejak audit; input `order_date` biasa pada intake bernomor sistem tetap diabaikan dan Portal RS tidak dapat mengubah tanggal acuan harga. Isi jadwal kirim secara manual. Satu PO campuran yang memuat lebih dari satu peruntukan baris (`Pasien`, `Dokter`, `Karyawan`, custom, atau kosong) otomatis dipecah menjadi beberapa `SupplyOrder` dan nota terpisah saat disetujui, sedangkan ringkasan pada intake mencatat `Campuran (N)`. Persetujuan dicatat terpisah. Pilih barang master aktif untuk setiap baris, lengkapi jumlah positif dan cocokkan satuan. Harga dokumen hanya pembanding. Penolakan tidak membuat pesanan.

Dokumen ini memetakan alur kerja bisnis utama, pengelolaan master data, serta transisi status pada sistem **PT MAS Supply (FoodFlow Vol 2)**. Kebutuhan bisnis tingkat tinggi / PRD dikelola terpisah oleh PM.

---

## FR-03 · Revisi pesanan

1. Buka detail pesanan dan periksa RS, tanggal kirim, nomor PO dan versi. RS mengajukan melalui portal. Admin dapat menyalin pesan WhatsApp sebagai bukti dan mengisi perubahan manual atau meminta bantuan Gemini.
2. Pilih tambah, kurangi, ubah jadi atau batalkan barang. Periksa satuan, jumlah akhir dan selisih nilai. Tambahkan barang baru secara manual dari katalog periode asal. Minimal satu barang harus tersisa.
3. Satu pengajuan menunggu keputusan per pesanan. Admin memilih Setujui revisi atau mengisi alasan lalu memilih Tolak. Keputusan tersimpan di riwayat. Hanya persetujuan yang mengubah versi dan total PO. Periksa kembali angka realisasi untuk baris yang berubah.
4. Selesaikan pengajuan sebelum menandai Delivered. Selisih jumlah pesanan belum memperhitungkan cadangan dan pembelian.

## FR-04 · Daftar belanja

Pada tampilan Gabungan, Admin memilih PO lalu menekan **Simpan pilihan untuk Gudang**. Perubahan terbatas pada hasil pencarian yang tampil. Gudang memuat ulang halaman untuk melihat pilihan tersebut. Filter lokal tidak memengaruhi cadangan. Setelah nota pembelian dialokasikan, sisa belanja berkurang sesuai alokasi.

1. Pilih tanggal kirim. Tampilan awal **Per RS** mengelompokkan barang menurut tanggal, RS dan PO. Cari nama RS, nomor PO atau peruntukan. Gunakan **Gabungan** untuk melihat total dan asal kebutuhan setiap barang. Kolom Beli menunjukkan jumlah pesanan dikurangi cadangan. Pilihan PO yang sama berlaku untuk cetak dan unduhan TXT.
2. Buka rincian barang. Stok bebas merupakan saldo bersama setelah cadangan seluruh PO aktif, termasuk di luar filter. Periksa fisik sebelum mengonfirmasi jumlah cadangan. Isi nol untuk melepasnya. Abaikan tidak menyimpan perubahan.
3. Cetak atau unduh TXT sesuai pilihan. Hanya konfirmasi cadangan mengubah sisa belanja. Pengurangan fisik terjadi saat Delivered. Persetujuan revisi dapat mengurangi atau melepas cadangan.

## FR-05 · Pembelian dan alokasi

1. Admin membuka Daftar Belanja → Alokasi pembelian → Catat pembelian. Isi manual atau baca foto/PDF dengan Gemini. Periksa nama, satuan, jumlah dibeli, jumlah layak, rusak, harga beli dan selisih nota. Nama toko opsional. Pilih Terapkan hasil AI atau Pertahankan isian manual. Hentikan AI jika perlu tanpa kehilangan lampiran. Hasil AI tetap draf sampai disimpan. Jika ada peringatan ganda, periksa nomor penerimaan sebelumnya. Konfirmasikan pembelian manual berbeda hanya jika memang ada dua transaksi. Berkas identik tidak dapat disimpan dua kali.
2. Gudang memeriksa penerimaan. Hanya barang layak yang dikonfirmasi menambah saldo. Kekurangan terhadap nota = dibeli − layak − rusak.
3. Admin memilih PO di Daftar Belanja dan memilih baris nota. Tanggal paling awal diprioritaskan. Jika tidak cukup untuk satu tanggal, bagi manual. Periksa sisa dan simpan. Saldo fisik tidak berkurang saat alokasi.
4. Detail penerimaan menampilkan tujuan dan jumlah belum dialokasikan. Detail PO menunjukkan asal nota. Sisa nota adalah kuantitas tanpa tautan PO dan tetap dibatasi saldo gudang bebas saat dialokasikan.

## FR-06 · Realisasi pengiriman

Kirim Pesanan menampilkan lima draf terbaru. Koreksi otomatis disimpan di database dan bisa dilanjutkan setelah masuk kembali. PO masuk ke antrean admin setelah dikonfirmasi. Dashboard dan Riwayat menampilkan lima PO terbaru yang menunggu verifikasi. Dashboard RS menampilkan lima pesanan terbaru. Dashboard dan riwayat diurutkan menurut tanggal PO terbaru, lalu ID terbesar jika tanggal sama. Riwayat memuat sepuluh pesanan per halaman. Duplikasi PO diperiksa untuk tanggal kirim yang sama. Riwayat dapat difilter menurut tanggal PO dan menyediakan tautan Kembali ke Dashboard. Katalog dan invoice dapat difilter per bulan. Jika kontrak bulan ini belum terbit, katalog menampilkan harga terakhir yang sudah terbit beserta periodenya.

Di portal RS, buka **Dashboard → Lihat Semua Pesanan → Detail pesanan → Unduh Draf Nota PDF** saat Confirmed atau Preparing. Draf memakai jumlah PO yang disetujui dan nomor versi. Unduh ulang setelah revisi disetujui. Saat Delivered, tombol berubah menjadi **Unduh Nota PDF** dengan jumlah realisasi. Hanya nota final yang dapat direkap.

Kolom aktual yang belum diperiksa mulai kosong. Isi hasil timbang atau gunakan **Sesuai PO** untuk mengisi baris kosong tanpa menimpa angka yang sudah ada. Angka nol berarti barang tidak dikirim. **Simpan Draf Timbang** menerima isian parsial hingga tiga desimal tanpa memotong stok. Untuk finalisasi dan koreksi, isi setiap baris dengan maksimal dua desimal. Sistem tidak membulatkan hasil timbang otomatis.

Jika versi PO berubah saat formulir terbuka, penyimpanan draf maupun finalisasi ditolak. Buka kembali versi terbaru dan cocokkan semua hasil timbang. Untuk koreksi nota lama, periksa kartu stok jika riwayat stok keluar salah satu bahan yang pernah dikirim tidak ditemukan.

Pilih **Tinjau Hasil Timbang**. Cocokkan RS, peruntukan, tanggal realisasi, jumlah aktual dan selisih dari PO. Centang konfirmasi seluruh barang lalu pilih **Konfirmasi & Tandai Terkirim**. Jika angka berubah, periksa ulang sebelum mengonfirmasi. Barang yang belum dipetakan ke katalog harus diselesaikan oleh Admin terlebih dahulu.

Sebelum pengiriman, Admin dapat membuka **Lihat Draf Nota**. Setelah pengiriman dikonfirmasi, tersedia **Cetak Nota Final** dan **Lanjut ke Invoice**. Cetak dan bagikan menggunakan versi terakhir yang tersimpan. Pencarian di Timbang dan Nota Hari Ini tetap mengikuti antrean yang dipilih. Gunakan Arsip Nota untuk tanggal sebelumnya.

Admin melihat estimasi PO dan hasil timbang dengan harga kontrak yang sama (estimasi HPP/margin per nota khusus `super_admin`). Untuk PO 1 kg pada Rp40.000/kg, estimasi tetap Rp40.000 saat realisasi 1,5 kg menghasilkan tagihan final Rp60.000. Gudang bebas 100% harga jual/kontrak maupun margin pada seluruh rute operasional (`/supply-orders`, `/supply-orders/{id}`, `/supply-orders?tab=nota` berlabel **Surat Jalan Hari Ini**, PDF surat jalan `showPrices=false`, katalog bahan `/ingredients`, `/ingredients/{id}`, `/lookup/ingredients`, ekspor bahan CSV/Excel/PDF/Queue, serta detail penerimaan `/material-receipts/{id}`).

Jumlah aktual boleh lebih kecil atau lebih besar dari PO selama stok bebas mencukupi. Untuk PO 1 kg seharga Rp40.000/kg, pengiriman 1,03 kg mengurangi stok 1,03 kg dan menghasilkan nota Rp41.200. Jika stok kurang, lengkapi penerimaan atau sesuaikan jumlah yang benar-benar dikirim. Jangan mengubah harga kontrak.

Setelah realisasi, buat PO baru untuk tambahan pesanan. Hanya Admin dapat mengoreksi salah timbang dengan alasan selama nota belum masuk invoice, termasuk draf invoice. Koreksi menyesuaikan stok sebesar selisihnya dan tercatat pada detail pesanan.

Periksa ketersediaan setelah cadangan PO lain. Pilih Isi sesuai PO atau koreksi jumlah. Tanggal realisasi diisi hari ini dan bisa disesuaikan sebelum konfirmasi pertama. Nota draf menunjukkan jadwal. Nota final dan invoice menggunakan realisasi. Admin dapat membatalkan sebelum realisasi dengan alasan setelah menyelesaikan revisi tertunda. Pembatalan melepas cadangan tanpa menghapus pembelian. Koreksi turun membatasi alokasi penerimaan sesuai jumlah terkirim per baris. Laporan menandai alokasi lama yang berlebih untuk diperiksa.

## 1. Matriks Akses Modul per Role

| Modul / Alur | Super Admin (Pemilik) | Admin Operasional | Gudang | Customer (Portal RS) |
|---|---|---|---|---|
| Dashboard Margin & Analitik BI (`/admin/margin`) & Biaya Operasional | Penuh | Tidak (403) | Tidak (403) | Tidak (403) |
| Manajemen Pengguna, Reset Password, Pengajuan Akun & Riwayat Transaksi | Penuh | Tidak (403) | Tidak (403) | Tidak (403) |
| Harga Beli Harian, Catatan Pasar & Upload Nota Multi-Format (`/admin/purchase-prices`) | Penuh (+ tautan ke draf Harga Kontrak) | Tidak (403) | Catat harga beli harian & verifikasi nota beli multi-format (**tanpa akses Harga Kontrak RS & Margin**) | Tidak (403) |
| Master Rumah Sakit & Harga Kontrak (`/customers`, `/admin/price-periods`) | Penuh termasuk `publish` & `save_to_contract` | Kelola profil, lihat/draft/impor (tanpa `publish`) | Tidak | Lihat katalog kontrak sendiri (`/portal/catalog`) |
| Master Bahan Baku / SKU (`/ingredients`, `/lookup/ingredients`) | Penuh + `selling_price`, `standard_price`, stok, Impor CSV | Katalog SKU non-gudang + `selling_price`, Impor CSV (`name,category,unit`) (**tanpa stok & `standard_price`**) | Lihat katalog dan stok (**kunci `standard_price` & `selling_price` dihilangkan; tanpa impor CSV**) | Tidak |
| Master Vendor / Pasar (`/suppliers`) | Penuh | Tidak (403) | Lihat daftar & detail | Tidak |
| Purchase Order Vendor (`/purchase-orders`) | Penuh | Tidak (403) | Tidak | Tidak |
| Penerimaan Fisik Bahan (`/material-receipts`) | Buat/edit/batal draft + lihat | Tidak (403) | Catat pembelian langsung (menu terpisah), Konfirmasi / Tolak penerimaan fisik di tab `Penerimaan Fisik` (`Persediaan`) + baca nota AI (`interpret`) (**kunci `unit_price` dihilangkan dari `details[]`; tanpa catatan internal pembelian**) | Tidak |
| Kartu Stok & Penyesuaian (`/stock-cards`, `/stock-adjustments`) | Lihat kartu stok | Tidak (403) | Lihat kartu stok + catat penyesuaian opname | Tidak |
| Intake PO Multi-Format (`/order-intakes` & `/portal/intakes`) | Input, review, approve (termasuk `save_to_contract`), reject | Input, review, approve (tanpa `save_to_contract`), reject | Tidak | Unggah PO, crosscheck/revisi draft, submit, batal draft |
| Pesanan Suplai, Belanja & Packing (`shopping-list`, `/supply-orders`, `/portal/orders`) | Penuh termasuk koreksi nota pasca-Delivered | Pesanan RS dan nota tanpa belanja, packing, atau pemenuhan | 1 menu `Belanja & Packing` (2 tab: `Belanja & Packing` \| `Surat Jalan Hari Ini`), boleh input harga pasar (`complete-packing`), **100% bebas harga jual/kontrak** (`unit_sell_price` dihilangkan), surat jalan PDF tanpa harga (`showPrices=false`) | Lihat pesanan sendiri + unduh Nota PDF sendiri |
| Invoice Bulanan (`/monthly-invoices` & `/portal/invoices`) | Penuh termasuk verifikasi lunas (`mark-paid`) | Seleksi nota, draf, terbitkan, tandai terkirim, koreksi, bukti bayar (tanpa `mark-paid`) | Tidak | Lihat & unduh Invoice PDF final milik RS sendiri (tanpa draf/bukti internal) |
| Ekspor Data (`/export/{module}/{format}`) | `customers`, `ingredients` (+stok, harga jual & beli), `suppliers` | `customers`, `ingredients` (+harga jual saja, **tanpa stok & harga beli**) | `ingredients` (+stok saja, **tanpa harga jual kontrak & tanpa harga beli pasar**), `suppliers` | Tidak |

---

Pada tinjauan PO, periksa jumlah yang tidak terbaca dan pilih sendiri kandidat nama yang mirip. Berkas kosong atau tidak didukung harus diperbaiki sebelum diunggah ulang. Pada riwayat revisi, buka rincian untuk melihat waktu keputusan. Admin juga melihat nama pengambil keputusan.

## 2. Pengelolaan Master Data

Admin membuka Harga Jual dan Katalog Bahan (SKU) dari Pesanan & Penagihan RS, setelah Invoice. Master Data memuat Rumah Sakit (Klien), Kelola Akun dan Cetak Laporan. Di Kelola Akun, pilih Pengguna, Pengajuan Akun atau Reset Kata Sandi. Angka pada menu menjumlahkan pengajuan dan permintaan reset yang menunggu tindakan.

### A. Master Bahan Baku / SKU (`ingredients`)
- Menyimpan nama bahan, kategori, satuan baku, `current_stock`, `minimum_stock`, `selling_price` (referensi lama untuk draf awal), `standard_price` (harga beli pasar — khusus Admin), catatan, dan status aktif.
- Status stok dihitung konsisten: **Habis** (`<= 0`), **Kritis/Menipis** (`<= minimum_stock`), dan **Aman** (`> minimum_stock`).
- Perubahan saldo stok tidak dilakukan lewat edit bebas angka stok, melainkan melalui mutasi teraudit (`IN` penerimaan, `OUT` pengiriman suplai, `ADJUSTMENT` opname).
- Perubahan harga master dicatat di `ingredient_price_logs`. Catatan pasar bertanggal di Harga Jual terpisah dari perubahan harga master.
- Impor massal CSV (`POST /ingredients/import`) khusus Admin, dibaca streaming (`fgetcsv`) dengan batas maksimal 1.000 baris per unggahan, serta mendukung eksekusi sinkron atau background queue (`ProcessIngredientImport`).

### B. Master Rumah Sakit, Harga Kontrak & Alias (`customers`, `price_periods`, `customer_item_aliases`)
- Pemilik membuka menu **Harga Beli** (di atas Harga Jual) atau tautan **Cek harga hari ini** dari Belanja & Packing. Tab **Per bahan** menampilkan pencarian bahan, grafik harga harian bersama rata-rata bergerak 7 hari kalender, dan tabel tanggal/jumlah/harga per satuan/sumber nota; tab **Belanja harian** menampilkan seluruh bahan per tanggal untuk memeriksa nota atau mencatat harga pasar. Koreksi catatan memerlukan alasan dan menyimpan versi sebelumnya. Nota terkonfirmasi tetap terkunci.
- Pada draf di **Harga Jual**, buat periode kontrak per RS (atau global) dengan membedakan tanggal berlaku kontrak dan tanggal pembelian acuan. Pilih rentang acuan (atau bawa langsung dari Harga Beli), periksa rata-rata tertimbang dan tren per bahan, lalu masukkan target margin untuk simulasi. Pilih saran per bahan atau ketik harga sendiri. Simpan draf sebelum menerbitkan.
- Setiap RS klien memiliki profil kontak, kota, kanal PO utama (`image`, `pdf`, `excel`, `text`, `manual`), termin pembayaran (`payment_term_days`), dan status aktif.
- Isi kode pelanggan yang unik sebelum membuat PO pertama. Dari detail pelanggan, buka harga kontrak dan pastikan pelanggan yang dipilih sudah benar.
- Pilih tanggal awal dan akhir, lalu unggah XLSX atau CSV. Simpan ulang berkas XLS lama sebagai XLSX atau CSV terlebih dahulu. Periksa lembar dan jumlah baris. Cocokkan barang yang ambigu, periksa satuan, perbaiki harga, dan hapus baris ganda. Terapkan hasil ke formulir, tinjau kembali lalu simpan draf. Penerbitan tetap memerlukan tindakan Admin.
- Di **Harga Jual**, pilih RS atau daftar umum. Buat draf, periksa harga lalu terbitkan. Periode untuk RS berbeda boleh bertepatan. Saat memeriksa PO, sistem mendahulukan periode terbit RS yang sudah mulai pada tanggal PO. Jika tidak ada, sistem mencari periode umum. Jika barang belum tercantum di periode terbit, Admin dapat mengisi harga jual khusus PO itu saat meninjau pesanan. Harga kontrak yang ada tetap terkunci. Nomor otomatis mengikuti urutan bulanan per RS, misalnya `PO-011226-HPSN`. Nomor nota juga mengikuti urutan bulanan per RS dan memakai akhiran peruntukan bila ada, misalnya `011226-HPSN-Pasien` atau `011226-HBBD-Karyawan` (tanpa peruntukan: `011226-HTKP`). Tanggal dokumen yang tidak tersedia memakai tanggal input sebagai acuan sementara.
- Dari **Belanja**, pilih PO lalu **Catat Pembelian**. Admin memeriksa sisa kebutuhan setelah alokasi dan menyesuaikan jumlah aktual. Jika ada kerusakan, buka rincian. Isi harga manual atau unggah nota dan pilih **Isi harga kosong dari nota** setelah memeriksa kecocokan. Hanya nama dan satuan yang cocok tunggal yang diisi. Periksa tanggal dan total sebelum mengirim ke Gudang.
- Setelah konfirmasi Gudang, pembelian dengan satuan sebanding menjadi acuan otomatis untuk draf harga bulan berikutnya. Klik nama bahan untuk menelusuri grafik dan transaksi.
- Gunakan **Belum Ada Harga** untuk meninjau baris tanpa harga. Sebelum mengunci periode, periksa RS atau cakupan umum, perubahan dari periode sebelumnya dan peringatan periode yang bertumpang tindih. Nilai kosong dan harga nol perlu diperiksa terpisah.
- Saat menyusun draf periode harga, Admin dapat membuka panel baca-saja **Referensi Harga Beli Bulan Sebelumnya** (`GET /admin/price-periods/purchase-reference`) untuk melihat transaksi pembelian terverifikasi bulan kalender sebelum `starts_on`, minimum/maksimum/rata-rata tertimbang per SKU, penanda multi-harga (termasuk tanggal sebelum tanggal terakhir), serta grafik tren harga harian per SKU di dialog transaksi tanpa mengubah draf atau kontrak terbit.
- Saat ada jeda, tampilkan harga periode terbit sebelumnya dan setujui bersama PO. Jika tidak ada periode sebelumnya, dokumen dan pesan tetap bisa diajukan, tetapi persetujuan dan order API harus menunggu harga terbit. Barang tanpa harga atau satuan berbeda tetap memblokir persetujuan. Pesanan API mempertahankan harga saat pengajuan.
- Penamaan barang berbeda antar-RS (mis. *"Ikan Dori Fil"*, *"Ayam Potong 10"*) dipetakan melalui `customer_item_aliases` agar ekstraksi PO otomatis langsung mengenali SKU katalog internal.

### C. Master Vendor / Pasar (`vendors`, model `Supplier`)
- Mencatat pemasok bahan (pasar induk, distributor frozen food, suplier sayur/daging) yang menjadi rujukan transaksi `PurchaseOrder` dan `MaterialReceipt`.

---

## 3. Alur Inti 1: Pemesanan RS & AI PO Multi-Format (2-Step Crosscheck)

```text
RS mengunggah PO (foto, PDF, XLSX atau CSV) atau menempel teks WA
        │
        ▼
Ekstraksi & Pencocokan Otomatis
(GeminiOrderParser / SpreadsheetOrderParser / LocalTextOrderParser -> OrderItemMatcherService)
        │
        ▼
[Status: customer_draft] Layar Crosscheck Split-Screen RS (/portal/intakes/{id}/review)
 - RS melihat preview dokumen asli vs tabel item hasil baca
 - RS bebas ubah qty, satuan, pilih SKU kontrak, tambah/hapus baris, & tambah catatan
 - Harga `po_unit_price` dari PO tetap dipertahankan jika ada
        │
        ├── RS klik "Batalkan Draft" -> DELETE /portal/intakes/{id}
        │
        ▼ RS klik "Konfirmasi & Kirim ke PT MAS" (POST /portal/intakes/{id}/submit)
[Status: needs_review] Antrean Review Admin PT MAS (/order-intakes/{id}/review)
        │
        ├── Admin Tolak (POST /order-intakes/{id}/reject) -> [Status: rejected]
        │
        ▼ Admin Setujui (POST /order-intakes/{id}/approve)
[Status: approved] -> Terbit SupplyOrder baru (transaksional via OrderIntakeApprovalService)
```

Daftar harga di Portal hanya untuk dilihat. RS mengirim PO melalui intake; persetujuan Admin menghitung harga berdasarkan RS dan `order_date` atau tanggal penerimaan bila kosong.

---

## 4. Alur Inti 2: Pemenuhan Pengiriman & Nota Kirim (`SupplyOrder`)

Transisi status `SupplyOrder` dijaga dengan `DB::transaction()` dan `lockForUpdate()`:

1. Pesanan berstatus **Pending** menunggu konfirmasi Admin; persetujuan intake langsung menghasilkan **Confirmed**.
2. Pada **Confirmed** atau **Preparing**, Admin atau Gudang dapat menyimpan draf timbang di **Preparing**. Sertakan `version` dari PO yang ditinjau pada setiap `POST /supply-orders/{id}/fulfill`. Setelah memeriksa berat, kirim jumlah aktual dan tanggal realisasi dengan status `delivered` dan `weight_confirmed=true`. Koreksi Admin juga memerlukan konfirmasi dan alasan.
3. Saat realisasi pertama berhasil, sistem mencatat pengeluaran stok. Menyimpan draf tidak mengurangi stok.
   - Mutasi stok keluar (`OUT`) tercatat pada `ingredient_stock_transactions` dan mengurangi `ingredients.current_stock`.
- RS pemilik dapat mengunduh draf saat **Confirmed** atau **Preparing** dan nota final setelah **Delivered**. Gudang mendapat surat jalan tanpa harga.

---

## 5. Alur Inti 3: Pengadaan Vendor, Penerimaan Fisik & Kartu Stok

1. **Admin membuat Purchase Order** (`POST /purchase-orders`) ke vendor terpilih dengan daftar bahan, kuantitas, dan harga beli (`unit_price`). Status awal `draft` / `ordered`.
2. **Admin membuat Draft Penerimaan Bahan** (`POST /material-receipts`) tertaut ke PO atau penerimaan langsung -> status `pending_confirmation` (belum menambah stok).
3. **Admin atau Gudang memverifikasi fisik barang tiba**:
   - Konfirmasi (`POST /material-receipts/{id}/confirm`): dikunci `lockForUpdate()` pada `MaterialReceipt` dan parent `PurchaseOrder`. Menolak otomatis jika PO sudah `cancelled` atau `received`. Hanya item berkondisi **Baik** yang menambah `current_stock` dan menulis transaksi `IN` di `ingredient_stock_transactions`. Status PO diperbarui otomatis ke `partially_received` atau `received` sesuai `receiptProgress()`.
   - Penolakan (`POST /material-receipts/{id}/reject`): wajib menyertakan alasan penolakan, tidak mengubah stok maupun PO.
4. **Penguncian status manual PO** (`PATCH /purchase-orders/{id}/status`):
   - Menolak perubahan manual ke `received` bila belum ada penerimaan terkonfirmasi penuh (`is_fully_received`).
   - Menolak pembatalan (`cancelled`) bila PO sudah memiliki penerimaan bahan terkonfirmasi.
5. **Penyesuaian Stok (Opname)**: Admin atau Gudang mencatat selisih fisik vs sistem melalui `/stock-adjustments/create` sehingga seluruh riwayat mutasi tetap terlacak di `/stock-cards`.

---

## 6. Alur Inti 4: Rekap Invoice Bulanan (FR-07) & Dashboard Margin BI

Admin dan Super Admin dapat mengubah termin RS (0–180 hari). Termin 0 berarti jatuh tempo pada tanggal terbit. Invoice yang sudah terbit mempertahankan termin historisnya.

Koreksi dengan nominal bertanda dan alasan yang sama pada satu invoice ditolak meski ID operasi baru. Perbedaan kapitalisasi dan spasi diabaikan. Pengiriman ulang operasi yang sama tidak mengubah saldo.

1. **Seleksi Nota & Draf Invoice** (`GET /monthly-invoices`, `POST /monthly-invoices/generate`, dan jadwal otomatis akhir bulan `ptmas:generate-monthly-invoice-drafts`): Admin memilih RS dan bulan realisasi atau rentang tanggal hingga 366 hari inklusif, termasuk lintas bulan (`delivered_at`, cadangan `delivery_date` berlabel jadwal lama untuk nota Delivered tanpa realisasi, format `YYYY-MM`). Sistem mengelompokkan pesanan menjadi **Siap Ditagih**, **Nota Batal**, **Sudah Tertagih**, **Masih Berselisih** (`supply_orders.billing_dispute_reason`), dan **Belum Terkirim**. Rekap ulang hanya menarik nota layak baru tanpa membuat invoice kosong atau duplikasi. Hitungan siap ditagih mencakup nota terkirim untuk RS aktif yang belum masuk invoice dan bebas sengketa. Portal RS dapat menyaring invoice berdasarkan tanggal yang beririsan dengan periode tagihan. Ekspor rekap per bulan tetap memakai bulan kalender. Koreksi invoice lintas bulan dihitung satu kali pada bulan awal periode di laporan margin.
2. **Siklus Status & Penerbitan** (`Draf` -> `Diterbitkan` -> `Terkirim` -> `Lunas`):
   - `POST /monthly-invoices/{id}/refresh-draft`: menyinkronkan ulang nota pada draf (melepas nota batal/berselisih dan menarik nota layak baru, serta menolak bila hasil kosong/negatif). Jika tidak ada lagi nota layak tersisa, Admin dapat membuang draf melalui `DELETE /monthly-invoices/{id}/draft` untuk melepas seluruh nota terkait secara atomik.
   - `POST /monthly-invoices/{id}/issue`: memeriksa ulang kelayakan setiap nota dalam transaksi terkunci, menetapkan tanggal terbit, termin RS saat terbit (default 30 hari, minimal 0), dan jatuh tempo berdasarkan tanggal terbit ditambah termin dalam hari kalender. Nilai draf hanya estimasi. Sistem menyimpan termin final, lalu mencatat piutang satu kali. Kolom `notes` bersifat catatan internal Admin dan tidak dicetak pada PDF RS.
   - `POST /monthly-invoices/{id}/mark-sent`: mencatat pengiriman manual setelah Admin mengirim PDF melalui WhatsApp/email. Mengunduh PDF tidak mengubah status atau piutang.
3. **Koreksi, Jatuh Tempo & Pelunasan**:
   - Koreksi tagihan (`POST /monthly-invoices/{id}/corrections`) mewajibkan `operation_id` anti-duplikat (pengulangan identik bersifat idempoten, sedangkan pemakaian ulang ID dengan nominal/alasan berbeda ditolak) dan mencatat `adjustment_amount` serta `audit_trail` tanpa mengubah nilai nota asli (`supply_orders`).
   - Peringatan lewat jatuh tempo dihitung dari `due_date` terhadap tanggal berjalan untuk status `issued`/`sent` tanpa mengubah jumlah tagihan (dasar hitung hari menunggu konfirmasi mitra). Tanggal terbit (`issue_date`) paling awal sama dengan tanggal realisasi pengiriman terakhir dalam draf dan paling lambat hari ini.
   - Bukti transfer (`POST /monthly-invoices/{id}/payment-proof`) disimpan privat khusus Admin (terkunci setelah status `paid`), tidak otomatis melunasi invoice, dan bukti PDF dikirim sebagai unduhan `attachment` dengan header `Content-Security-Policy: default-src 'none'; sandbox` serta `X-Content-Type-Options: nosniff`. Pelunasan (`POST /monthly-invoices/{id}/mark-paid`) mensyaratkan status `sent`, tanggal bayar antara `issue_date` s.d. hari ini, serta kecocokan nominal terhadap `total_amount` secara idempoten; selisih nominal mempertahankan status belum lunas.
   - Customer dari RS aktif hanya dapat melihat dan mengunduh PDF invoice berstatus final (`issued`, `sent`, `paid`) milik RS sendiri melalui `/portal/invoices` dan `/monthly-invoices/{id}/pdf`.
4. **Ekspor Invoice Periode & Rekap Semua PO RS (PDF & XLSX, Khusus `super_admin`/`admin`)**:
   - **Ekspor Invoice Periode** (`GET /monthly-invoices/export/invoice/pdf` & `GET /monthly-invoices/export/invoice/xlsx`, serta `GET /monthly-invoices/{id}/xlsx` untuk satu invoice): menghasilkan satu berkas PDF dan satu berkas XLSX (3 sheet: `Ringkasan`, `Rekap PO`, `Rincian Barang`) per RS dan bulan yang memuat ringkasan tagihan, rekap PO final, rincian barang per nota (`qty aktual × harga kontrak tersimpan`), dan koreksi tagihan (`adjustment_amount` + riwayat koreksi). Hanya nota final (`delivered`) yang masuk tagihan.
   - **Ekspor Rekap Semua PO RS** (`GET /monthly-invoices/export/po-recap/pdf` & `GET /monthly-invoices/export/po-recap/xlsx`): terpisah secara tegas dari dokumen tagihan (`BUKAN DOKUMEN TAGIHAN / INVOICE`), memuat seluruh PO RS pada bulan terpilih termasuk `pending`, `confirmed`, `preparing`, `delivered` (baik tertagih, siap tagih, maupun berselisih), dan `cancelled` beserta status masing-masing dalam PDF maupun XLSX (3 sheet: `Ringkasan PO`, `Daftar Semua PO`, `Rincian Barang PO`).
### Dashboard Margin & Analitik BI (FR-08)

Beranda utama (`/admin/dashboard`) menampilkan ringkasan simpel berbasis filter bulan dan RS: kartu hero dengan grafik tren harian (`MiniSparkline` dari kombinasi snapshot harian & fallback live) — **Omzet** dan **Laba** untuk `super_admin`, atau **Omzet** dan **Piutang** untuk `admin` operasional (tanpa data laba/HPP/biaya lain) — diikuti daftar **PO & Pekerjaan Aktif**, sementara analitik rincian lengkap (laporan 3 tingkat, beban, dan perbandingan harga) dilipat di dalam `<details>`. Command `ptmas:capture-daily-snapshot` dijadwalkan otomatis setiap pukul **23:55 WIB** (`Asia/Jakarta`) untuk menyimpan snapshot tutup buku harian idempoten (`global` dan `rs:{customer_id}`) ke tabel `daily_operational_snapshots`.

Halaman **Harga Jual** (`/admin/price-periods`) mengelompokkan daftar periode harga per Rumah Sakit dengan dropdown filter RS (publikasi kontrak dibatasi khusus `super_admin`). Pada **Beranda Gudang** (`/gudang/dashboard`), staf Gudang dapat memfilter RS dan langsung masuk ke 1 menu **Belanja & Packing** yang memiliki 2 tab (**Belanja & Packing** | **Surat Jalan Hari Ini**) serta **Penerimaan Fisik**, dapat menginput harga beli pasar (AI/manual), dan tetap 100% bebas harga jual/kontrak di layar maupun PDF Surat Jalan.

Halaman operasional Admin (`PO Masuk`, `Belanja`, `Timbang`, `Nota Harian`, `Invoice`) menyediakan stepper horizontal ringkas di bawah judul halaman untuk berpindah tahap. Filter bulan laporan digunakan untuk membaca kinerja usaha.

- Form operasional utama, portal, harga, invoice, dan manajemen akun menyimpan draf lokal otomatis ke `sessionStorage` per akun dan peran (`super_admin`, `admin`, `gudang`, `customer`; TTL 24 jam, dibersihkan saat submit sukses atau logout, tanpa pernah menyimpan kata sandi, token, objek berkas, nama berkas mentah impor periode, atau harga beli/margin untuk Gudang/Customer) disertai guard global perubahan belum tersimpan (`router.on('before')` & `beforeunload`).
- Dialog persetujuan/penolakan akun dan reset kata sandi menampilkan umpan balik error terfokus (`role="alert"`) saat offline atau gangguan server tanpa menghapus catatan, dan membersihkan hanya draf item terkait saat permintaan sudah selesai diproses admin lain.
3. **Beranda dan Analitik BI**
   - Backend Beranda menyediakan antrean prioritas (`actionQueue`, maks 5 item sesuai peran & batas akses gudang), KPI bulan terpilih (`heroMetrics`, `biFinance`, `kpiBreakdowns`), filter `period` di Nota Harian, `status=unpaid` + `filter_customer=1` di Invoice Bulanan, kualitas pengiriman (`deliveryQuality`) di Beranda Gudang (bebas finansial), serta `spendAnalytics` + `actionQueue` di Portal RS (bebas HPP/harga beli).
   - Pemilik dapat mengakses rute analitik (`/admin/analytics`, alias `/admin/margin`) beserta pengaturan target bulanan (`PUT /admin/analytics/targets` untuk omzet bersih, margin kotor, kas masuk di cakupan semua RS) dan funnel PO (`biFunnel`).
   - Alur PO mengikuti pesanan yang masuk pada bulan terpilih hingga status terkini, termasuk pelunasan lintas bulan. Draf Customer dikecualikan. Untuk pesanan Portal RS, penghitungan dimulai saat RS mengirim pesanan. Satu PO dengan beberapa peruntukan dihitung satu kali setelah semua bagiannya mencapai tahap terkait.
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
- NFR-05. Jalankan `python -m pytest tests/e2e/test_supply_layout.py --base-url URL_UJI` dengan data sintetis dan penyimpanan privat terpisah. Periksa koreksi CSV, tab Per RS dan Gabungan, dialog timbang serta pencarian Nota dan Timbang. Uji perangkat fisik secara terpisah.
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
