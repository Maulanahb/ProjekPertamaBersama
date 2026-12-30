# PRD PT MAS Supply

**Versi 1.9 · diperbarui 29 Desember 2026 · Disinkronkan dengan Tabel Terpadu Belanja & Packing dan Alokasi Stok**

Dokumen ini menjelaskan perilaku produk yang dituju serta implementasi V4/V5 terkini. Untuk ringkasan alur operasional yang berjalan, lihat [alur operasional](workflows.md). Prioritas dan kriteria uji di bawah mencakup standar MVP dan pembaruan V4/V5.

Revisi ini memuat hasil diskusi keempat (R4) tanggal 22 Desember. [Daftar revisi](revisi.md) membedakan fitur yang tersedia, target pengembangan dan keputusan terbuka. Lihat juga [riwayat rilis](../../CHANGELOG.md).

## 1. Gambaran produk

### Problem statement

Dalam *Transkrip Gabungan & Ringkasan Diskusi*, bagian kebutuhan supplier RS, mitra menjelaskan bahwa setiap RS memiliki SOP dan format PO sendiri. Pengetikan ulang membuka peluang salah jumlah dan pesanan terlewat. Ketika nota harian direkap terpisah, Admin harus mencocokkan kembali selisih invoice akhir bulan. Harga jual berlaku per periode sementara harga pasar berubah harian, sehingga Owner sulit menilai margin. Katalog diperkirakan memuat 300–500 jenis barang, bukan jumlah baris setiap PO.

### Goals

- Pangkas waktu pencatatan tanpa mewajibkan RS mengubah cara memesan.
- Gunakan data PO yang disetujui sebagai dasar daftar belanja, nota, dan invoice yang bisa ditelusuri.
- Tampilkan perubahan biaya beli dan risiko margin sambil menunggu validasi rumus HPP.

Masukan Pak Yoga pada 18 Desember menjadi dasar rancangan pipeline, uji teknologi, dan simulasi biaya di bagian 8. Alokasi belanja adalah usulan operasional tim yang perlu diuji bersama mitra.

PT MAS membeli bahan pangan berdasarkan pesanan rumah sakit. Setiap RS dapat mempertahankan format PO masing-masing. Tim PT MAS perlu mencatat pesanan sekali, menggabungkan kebutuhan belanja, lalu menelusuri setiap tagihan sampai ke barang yang dikirim. Owner perlu mengetahui dampak perubahan harga beli terhadap keuntungan bulanan.

Acuan waktu untuk harga, belanja dan penagihan

| Acuan | Penggunaan |
|---|---|
| Tanggal PO | Intake Admin dan Portal menyimpan `document_order_date` (input opsional/terbaca parser, terpisah untuk tampilan & PDF), `input_date` (otomatis), dan tanggal acuan harga efektif melalui `OrderIntake::effectiveOrderDate()` (snapshot pesanan saat disetujui -> koreksi beralasan Admin -> tanggal pembuatan draf / `inputDate()`). Koreksi tanggal acuan harga hanya oleh Admin dengan alasan wajib dan jejak audit. API memakai `order_date` atau hari penerimaan jika kosong. Kebijakan final mitra atas PO yang terlambat diinput tetap menunggu konfirmasi |
| Tanggal pembelian aktual | Mencatat biaya dan riwayat harga beli |
| Tanggal pengiriman | Mengelompokkan kebutuhan belanja berdasarkan jadwal dan nota berdasarkan realisasi pengiriman untuk invoice bulanan |

## 2. Target users dan batas akses

| Pengguna | Pekerjaan utama | Batas akses |
|---|---|---|
| Super Admin / Pemilik (`super_admin`) | Akses penuh ERP: harga beli (`standard_price`), harga jual kontrak & `publish`, persetujuan PO (`Setujui & Kirim ke Gudang` atau `Setujui & Langsung Belanja`), belanja & packing, penerbitan & pelunasan invoice, koreksi nota final, dashboard HPP/margin/laba BI, biaya lain, riwayat transaksi, dan manajemen akun | Satu-satunya peran yang dapat mengakses dashboard laba/HPP/margin/biaya lain, manajemen akun, `publish` kontrak, verifikasi lunas invoice, dan koreksi nota final |
| Admin Operasional (`admin`) | Tinjau & setujui PO RS (`Setujui & Kirim ke Gudang`), revisi PO, lihat/cetak/kirim Nota Harian final, persiapan & pengiriman Invoice, Katalog Bahan (SKU), dan draf/impor Harga Jual (tanpa `publish`) | Dilarang mengakses Belanja & Packing/gudang/pembelian bahan, stok & kartu stok, `standard_price`, manajemen akun, dashboard laba/margin/HPP/biaya lain, `publish` kontrak, verifikasi lunas invoice, atau koreksi nota final |
| Staf Gudang & Pengiriman (`gudang`) | Beranda Gudang, Belanja & Packing (`Pesanan RS` dan `Untuk Persediaan`, termasuk input harga pasar & unggah nota belanja AI), Persediaan (3 tab: Stok Bahan Baku, Kartu Stok, Penerimaan Fisik), Surat Jalan Hari Ini, dan cetak laporan non-finansial | Wajib bebas 100% harga jual/kontrak (`unit_sell_price`, `selling_price`), tagihan, margin, HPP, invoice, dan `standard_price` katalog master pada layar, props Inertia, ekspor, dan PDF Surat Jalan. Impor CSV master bahan tidak tersedia bagi `gudang` |
| Customer / RS (`customer`) | Portal RS: mengunggah/mengirim PO, mengajukan revisi, memeriksa pengiriman, mengunduh nota dan invoice RS sendiri | Akun terikat pada `customer_id` aktif dan status RS aktif. Bebas harga beli dan data RS lain; tidak dapat menyetujui revisi |

### User stories

| ID | Kebutuhan pengguna | Acuan |
|---|---|---|
| US-01 | Sebagai Owner, saya ingin menyalin harga periode lalu agar cukup mengubah barang yang harganya berubah. | FR-01 |
| US-02 | Sebagai RS, saya ingin memeriksa hasil pembacaan PO sebelum mengirimkannya agar salah baca bisa dikoreksi. | FR-02 |
| US-03 | Sebagai Admin, saya ingin mengetik pesanan saat AI gagal agar pesanan tetap diproses. | FR-02 |
| US-04 | Sebagai Admin, saya ingin membandingkan permintaan revisi dengan PO asal agar perubahan dapat dipertanggungjawabkan. | FR-03 |
| US-05 | Sebagai petugas Gudang atau Super Admin, saya ingin melihat kebutuhan, stok tersedia, sisa yang perlu dibeli, dan langsung mengisi belanja/packing dalam satu layar agar tidak membeli dua kali. | FR-04, FR-05 |
| US-06 | Sebagai petugas Gudang atau Super Admin, saya ingin mencatat pembelian untuk pesanan RS maupun persediaan stok dalam satu menu `Belanja & Packing` (vendor opsional) agar input lapangan lebih ringkas. | FR-05 |
| US-07 | Sebagai petugas Gudang, saya ingin satu klik `Selesaikan Packing` otomatis menerbitkan nota final dan surat jalan sambil memberi notifikasi in-app ke Admin tanpa menunggu persetujuan ulang. | FR-06 |
| US-08 | Sebagai Admin, saya ingin membuka nota dari invoice agar selisih tagihan mudah dilacak. | FR-07 |
| US-09 | Sebagai Owner, saya ingin melihat tanggal dan harga beli terakhir agar bisa menilai risiko harga jual. | FR-08 |

## 3. Functional requirements dan aturan bisnis

Setiap kode turunan menjelaskan satu perilaku yang dapat diuji. Rincian operasional merupakan rancangan untuk validasi. Angka contoh hanya data uji. Bila dokumen, data master, dan aturan bisnis tidak cukup untuk mengambil keputusan, tampilkan bagian yang belum jelas dan minta pemeriksaan pengguna berwenang. Jangan mengisi nilai dengan tebakan. AI mengusulkan hasil baca. Sistem menghitung nilai transaksi dari data terverifikasi.

### FR-01 · Daftar harga dan penawaran

Admin mengelola harga jual per RS melalui **Pesanan & Penagihan RS → Harga Jual**. Form bahan baku tidak memiliki harga jual terpisah. Nilai lama hanya boleh menjadi usulan draf pertama. Harga beli aktual tetap dicatat terpisah. Admin dapat mengisi harga dari nota AI pada baris belanja yang kosong. Pembelian terkonfirmasi menjadi acuan bulan berikutnya. Saat meninjau PO, Admin dapat mengisi harga khusus transaksi untuk bahan yang belum tercantum di periode terbit. Sistem mencatat harga tersebut pada PO tanpa mengubah kontrak. Customer hanya menerima daftar yang diterbitkan.

| ID | Fitur | Perilaku dan kriteria pemeriksaan |
|---|---|---|
| FR-01.01 | Master barang | Cari berdasarkan kode atau nama. Tampilkan satuan dan harga pada periode yang dipilih. Bedakan barang bernama serupa dengan kode dan satuan. Jika barang belum terdaftar, Admin memeriksa master sebelum memetakan baris PO. |
| FR-01.02 | Buat periode | Masukkan tanggal awal dan akhir. Keduanya termasuk dalam masa berlaku. Tolak akhir sebelum awal. Periksa bentrok hanya untuk RS yang sama atau sesama periode umum. Contoh periode 1–7 Januari dan 8–14 Januari tidak bertabrakan. Periode kedua yang mulai tanggal 7 bertabrakan. |
| FR-01.03 | Salin dan ubah | Pilih periode sumber. Salin harga per barang dan satuan ke draf independen. Tampilkan harga lama, harga baru dan selisih. Bedakan kolom kosong dari nilai nol. Simpan draf tanpa mengubah penawaran yang sudah aktif. |
| FR-01.04 | Publikasi | Periksa konflik tanggal saat mengaktifkan. Jika gagal, tampilkan periode yang bentrok dan pertahankan draf. PDF berisi periode, nama barang, satuan dan harga jual. Jangan sertakan modal, margin atau data transaksi RS lain. |
| FR-01.05 | Pencarian harga PO | Ambil periode terbit terbaru untuk RS tersebut yang sudah mulai pada tanggal PO tersimpan. Jika tidak ada, cari periode umum dengan aturan yang sama. Simpan periode dan harga pada baris transaksi. Tanggal persetujuan dan pengiriman tidak mengubah harga. |
| FR-01.06 | Jeda periode | Jika periode terpilih sudah berakhir, tampilkan sumber harga untuk diperiksa Admin. Tanpa periode terbit, simpan intake sebagai draf dan tahan persetujuan atau pembuatan pesanan API. Jika SKU belum tercantum pada periode terbit, hanya Admin pada tinjauan PO boleh mengisi harga positif khusus transaksi. Catat harga dan pemberi persetujuan. Jangan mengubah harga terbit atau menganggap Rp0 sebagai harga kosong. Tolak satuan yang tidak cocok. Jangan memakai harga beli, harga master atau kontrak RS lain. |

Owner membuat periode mingguan, bulanan, atau rentang khusus di web. Owner dapat menyalin periode sebelumnya, mengedit hanya barang yang berubah, meninjau selisih, dan menerbitkan daftar harga atau surat penawaran PDF. Setiap RS dapat memiliki daftar dan harga berbeda pada tanggal yang sama. Menu **Harga Beli** khusus pemilik menyajikan analisis **Per bahan** (grafik harga harian + rata-rata bergerak 7 hari dan tabel rincian harian) serta tab **Belanja harian**. Pemilik dapat memilih rentang pembelian terpisah dari masa berlaku kontrak. Acuan awal memakai bulan kalender sebelumnya. Rata-rata tertimbang berasal dari nilai pembelian terkonfirmasi dibagi jumlah dalam satuan yang sebanding. Catatan pasar manual hanya menjadi pembanding.

Pemilik memilih harga per bahan. Saran harga dibulatkan ke atas ke rupiah penuh dari rata-rata beli dibagi (1 − target margin dalam pecahan). Estimasi margin terhadap harga jual positif belum memperhitungkan ongkir, susut dan biaya lain. Perubahan acuan tidak menimpa harga jual atau menerbitkan kontrak.

Sistem mencegah periode terbit tumpang tindih dalam cakupan yang sama. Jika tanggal pemesanan atau harga barang belum tersedia, Admin harus melengkapinya sebelum menyetujui PO. Simpan periode, satuan, dan harga satuan pada setiap baris transaksi. Pergantian periode tidak mengubah transaksi lama.

**R4 · TASK-16 dan TASK-21.** Admin dapat memberi pelanggan kode unik untuk penomoran PO dan nota. Nomor lama tetap tersimpan. Untuk impor, pilih pelanggan dan periode, lalu unggah XLSX atau CSV (berkas `.xls` lama perlu disimpan ulang sebagai `.xlsx` atau `.csv` lebih dahulu). Periksa lembar, nama barang, alias pelanggan, satuan, duplikat dan harga. Koreksi atau keluarkan baris bermasalah. Menerapkan pratinjau hanya mengisi formulir. Admin harus menyimpan draf dan menerbitkannya secara terpisah.

### FR-02 · Penerimaan dan pemeriksaan PO

Mengubah dokumen menjadi draf yang dapat diperiksa. Customer memeriksa unggahannya sendiri. Admin memutuskan apakah draf menjadi pesanan.

| ID | Fitur | Perilaku dan kriteria pemeriksaan |
|---|---|---|
| FR-02.01 | Identitas dan sumber | Portal mengambil RS dari akun. Untuk WA, Admin memilih RS dan menyimpan pesan atau berkas asal. Nama dalam dokumen yang berbeda dari RS terpilih harus ditandai untuk diperiksa. AI tidak boleh memindahkan pesanan antar-RS. Terima XLSX dengan namespace standar, baik bawaan maupun berprefiks. Tolak file kosong dan format yang tidak didukung dengan pesan Indonesia yang jelas. |
| FR-02.02 | Data kepala PO | Untuk RS berkode, nomor PO otomatis per bulan dan kode RS (contoh PO-011226-HTKP) ditetapkan saat draf dibuat. Nomor eksternal hasil ekstraksi tetap terpisah. Tanggal PO otomatis mengikuti pembuatan draf dan tetap saat AI membaca ulang. Acuan harga memakai tanggal pembuatan draf (`input_date`), sementara tanggal dokumen RS (`document_order_date`) disimpan terpisah untuk tampilan & PDF Invoice (tidak otomatis menjadi acuan harga). Simpan tanggal asli bila Admin mengoreksi acuan dengan alasan. Tanggal kirim diisi manual dan wajib sebelum persetujuan. Admin dapat mengetik peruntukan opsional hingga 40 karakter. Pada tabel tinjauan, kolom **Nama di PO RS** memiliki lebar minimal 200–240 px dan dapat dilebarkan pengguna dengan overflow aksesibel; kolom **Harga Kontrak** diletakkan setelah **Jumlah** dan **Satuan**, menampilkan pesan harga belum ada secara ringkas di dalam sel harga dengan tetap mematuhi izin harga. |
| FR-02.03 | Rincian barang | Pertahankan teks asli, usulan barang master, jumlah, satuan, harga pada dokumen bila tercantum, dan catatan. Tampilkan satu baris per rincian. Untuk teks seperti `dada ayam 50okg`, pertahankan baris dan teks asal, beri peringatan dan minta jumlah yang benar. Jangan memilih 50 atau 500 kg secara otomatis. Nama mirip seperti `sawi hiju` hanya menghasilkan kandidat hingga dipilih pengguna, kecuali ada alias persis yang sudah disetujui RS tersebut. Jangan menggabungkan baris bernama mirip sebelum validasi. Harga dokumen hanya pembanding terhadap FR-01. |
| FR-02.04 | Koreksi dan input manual | Pengguna dapat menambah baris terlewat, memperbaiki nilai atau menghapus hasil baca ganda dari draf. Pertahankan sumber asli. Tombol pemrosesan otomatis di UI memakai label **`Proses`** dan **`Diproses…`** saat berjalan (tanpa penyebutan merek penyedia AI pada antarmuka), dengan fungsi pembacaan otomatis tetap aktif. Jika AI hanya membaca sebagian, jangan membuang koreksi yang sudah dilakukan. Admin dapat mulai manual tanpa menunggu AI. |
| FR-02.05 | Pemeriksaan akhir | Tandai sumber identik atau nomor PO yang pernah digunakan oleh RS yang sama. Tawarkan pemeriksaan terhadap PO terdahulu. Jangan otomatis menghapus pengajuan karena kemungkinan revisi. Sistem menggantikan tombol klarifikasi manual dengan penanda otomatis **`Perlu diperiksa`** pada baris yang katalognya ambigu/belum cocok, jumlah tidak valid, satuan tidak sesuai, atau harga belum tersedia; penanda hilang otomatis setelah dikoreksi secara valid tanpa konfirmasi tambahan, sementara catatan asli dan draf tetap utuh. Tahan persetujuan bila validasi ambiguitas, satuan, jumlah, atau harga belum lulus. |
| FR-02.06 | Keputusan | Konfirmasi customer mengirim draf PO kepada Admin. **`Simpan Draf Tinjauan`** menyimpan koreksi internal, mencatat penyimpan terakhir dan versi, lalu mengembalikan pengguna ke **Antrean PO** dengan filter, tampilan, halaman, dan status sebelumnya (jika validasi atau konflik versi gagal, pengguna tetap di halaman tinjauan tanpa kehilangan isian lokal). **`admin` (Admin Operasional)** menyetujui lewat **`Setujui & Kirim ke Gudang`** yang kembali ke Antrean PO dengan pemberitahuan RS/PO (tanpa akses gudang). **`super_admin`** dapat memilih **`Setujui & Kirim ke Gudang`** atau **`Setujui & Langsung Belanja`**. Persetujuan membuat satu pesanan Confirmed per peruntukan, memasukkan PO ke antrean Gudang, serta mengirim **notifikasi in-app** dan memperbarui badge antrean sidebar ke Gudang/Super Admin (tanpa WA otomatis). RS pemilik dapat mengunduh draf nota PDF melalui Riwayat & Nota. Penolakan tidak menambah belanja, stok, omzet atau tagihan. Pengulangan klik tidak menggandakan pesanan. |
| FR-02.07 | Penyesuaian bahan baku | Admin dapat menyaring baris bermasalah, memeriksa padanan, atau membuat bahan baku baru dari review PO. Harga dokumen hanya usulan. Sebagai pengecualian, Admin dapat menambahkan barang baru dan harga pertamanya pada periode yang mencakup tanggal PO. Harga lama tidak berubah. Saat ada jeda, jangan mengubah periode yang telah berakhir. Terbitkan periode untuk tanggal PO sebelum menambah barang. Pencarian katalog memprioritaskan kandidat untuk barang belum terpetakan. Layar review tidak menyimpan alias baru. |
| FR-02.08 | Persetujuan harga | Tampilkan sumber harga saat memakai periode sebelumnya. Satu klik persetujuan PO sekaligus menyetujui harga tanpa checkbox tambahan. Jika sumber harga draf berubah sebelum persetujuan, minta pemeriksaan ulang. Order API menyimpan harga saat dibuat. Transaksi lama tidak dihitung ulang. |
| FR-02.09 | Satuan dan pemetaan customer | Pertahankan satuan dari sumber. Jika kosong, customer wajib melengkapinya sebelum mengirim. Satuan katalog hanya saran. Tampilkan status Terpetakan atau Belum terpetakan serta ringkasan yang bisa difilter. Barang tanpa padanan boleh dikirim untuk diperiksa Admin. |

RS dapat mengirim PDF, Excel, CSV, foto, atau teks melalui portal. Jika pesanan datang melalui WhatsApp, Admin memilih RS lalu mengunggah berkas atau menempelkan pesan. Daftar harga RS hanya untuk dilihat. Pencarian SKU tetap tersedia saat koreksi PO. Pemesanan langsung dari katalog dan pengulangan pesanan tanpa PO tidak tersedia.

**Status implementasi R4 · TASK-17.** Pemisahan peruntukan per baris (`Pasien`, `Dokter`, `Karyawan`, custom, atau kosong) sudah tersedia untuk memecah otomatis 1 PO campuran menjadi beberapa `SupplyOrder` dan nota terpisah saat disetujui (ringkasan intake `Campuran (N)`), sementara seluruh nota eligible tetap digabung ke satu invoice bulanan per RS. Kebijakan akhir mitra terkait 1 PO campuran vs PO terpisah tetap menunggu konfirmasi.

1. Simpan dokumen asli secara privat bersama identitas RS dan waktu penerimaan.
2. Baca data terstruktur dengan parser lokal. Gunakan AI untuk dokumen visual atau teks yang sulit diurai. Sediakan input manual jika proses gagal.
3. Tampilkan sumber dan hasil ekstraksi berdampingan. Periksa nomor PO jika tersedia, tanggal pesan, tanggal kirim, barang, jumlah, dan satuan.
4. Cocokkan nama atau alias dengan master barang. Tandai kemungkinan duplikasi, barang ambigu, satuan yang hilang, dan selisih harga pada dokumen. AI tidak menentukan harga jual.
5. Untuk unggahan portal, customer memeriksa hasil ekstraksi, mengoreksi bila perlu, lalu mengonfirmasi pengajuan. Untuk unggahan Admin dari WhatsApp, dokumen langsung masuk pemeriksaan Admin tanpa konfirmasi ulang customer.
6. Admin memeriksa kedua jalur dan menyetujui atau menolak. Hanya pesanan yang disetujui masuk daftar belanja dan menghasilkan draf nota.

### FR-03 · Revisi mendadak

Menjaga bukti perubahan dan memastikan hanya versi yang disetujui memengaruhi pekerjaan tim.

**Status implementasi FR-03.05** — Revisi yang disetujui memperbarui daftar belanja dan melepas cadangan serta alokasi yang melebihi jumlah baru. Nomor nota pada tahap Confirmed dianggap nomor draf. Revisi dikunci saat Delivered atau sudah masuk invoice.

| ID | Fitur | Perilaku dan kriteria pemeriksaan |
|---|---|---|
| FR-03.01 | Pilih pesanan | Tampilkan nomor PO, RS, tanggal kirim dan versi aktif. Customer hanya dapat mengajukan revisi PO miliknya. Admin wajib menautkan permintaan WA ke pesanan yang benar sebelum memproses isi pesan. |
| FR-03.02 | Interpretasi | Dari 20 kg, “tambah 5” menghasilkan 25 kg jika satuan terkonfirmasi, “jadi 5 kg” menghasilkan 5 kg dan “kurangi 5 kg” menghasilkan 15 kg. Pembatalan satu barang tidak membatalkan seluruh PO. Jika barang atau maksud tidak jelas, minta klarifikasi. |
| FR-03.03 | Pratinjau | Perlihatkan barang, jumlah lama, perubahan bertanda positif atau negatif, jumlah akhir, satuan, harga periode asli serta selisih total. Tolak hasil negatif. Tunjukkan item yang dibatalkan secara eksplisit. Baris yang tidak disebut tetap sama. |
| FR-03.04 | Persetujuan | Periksa kembali versi PO sebelum menyimpan. Jika muncul revisi lain, tampilkan versi terbaru untuk ditinjau ulang. Simpan bukti bersama keputusan. Tampilkan waktu pengajuan saat disimpan dan waktu keputusan secara terpisah. Nama pengambil keputusan hanya ditampilkan kepada Admin. Revisi yang ditolak dan permintaan yang belum diputuskan tidak mengubah data aktif. |
| FR-03.05 | Dampak belanja | Jika kebutuhan naik, tampilkan hanya tambahan yang belum tercakup. Jika turun, lepaskan kelebihan cadangan yang belum keluar dan pertahankan transaksi pembelian. Jangan menimpa nota final atau invoice. Prosedur koreksi dokumen final menunggu validasi mitra. |

Semua tambahan barang memakai periode harga yang tersimpan pada PO awal, termasuk revisi setelah pergantian periode. Jika harga barang tidak tersedia pada periode tersebut, tahan persetujuan sampai Admin menyelesaikan kekosongan harga. Jangan mengambil harga periode baru secara otomatis.

Customer mengajukan perubahan melalui portal atau WhatsApp. Admin memilih PO asal dan memasukkan koreksi manual atau meminta AI membaca pesan. Tampilkan nilai lama, perubahan, dan hasil akhir sebelum persetujuan. Bedakan “tambah 5 kg” dari “jadi 5 kg”.

Selama menunggu atau jika ditolak, pesanan lama tetap berlaku. Saat disetujui, perbarui kebutuhan dan draf nota satu kali. Pertahankan harga awal untuk perubahan jumlah barang yang sama. Simpan pesan asli, versi, waktu, pelaksana, dan keputusan. Barang yang telah dibeli tetap tercatat. Setelah nota terbit, arahkan perubahan ke proses koreksi yang dapat ditelusuri.

Setiap revisi wajib memiliki bukti yang terhubung ke PO asal. Simpan permintaan dari akun portal, salinan pesan atau tangkapan layar WhatsApp yang relevan, atau berkas revisi. Untuk telepon, Admin mencatat nama pemberi instruksi, waktu, dan isi permintaan. Hanya Admin yang dapat memproses revisi dengan AI dan mengambil keputusan.

### FR-04 · Daftar belanja satu halaman

**Status implementasi** — Halaman **`Belanja & Packing`** (`super_admin` dan `gudang`) menggabungkan `Pembelian Bahan Baku` melalui switch **`Pesanan RS`** vs **`Untuk Persediaan`** di bawah tab peran masing-masing (`super_admin`: 3 tab `Belanja & Packing` | `Nota Harian` | `Invoice Bulanan`; `gudang`: 2 tab `Belanja & Packing` | `Surat Jalan Hari Ini`). Pada mode **`Pesanan RS`** (tampilan `Per RS`), **tabel bawah duplikat per RS/PO (`PESAN`/`CADANGAN`/`BELI`, tombol `Gunakan stok` terpisah, dan `Sedang Dibuka`) telah dihapus dari alur layar utama**; pengguna tetap memakai filter rumah sakit, **pemilih PO ringkas** (termasuk peruntukan dan tanggal untuk banyak PO per RS, centang seleksi lintas PO, pencarian, tautan `Detail PO`, dan deep link `order_id`), tepat di atas **satu tabel terpadu yang dapat diedit**. Tab **`Gabungan`** dipertahankan untuk rekap lintas PO terpilih (`Buka PO` kembali ke tabel terpadu). Cetak dan unduh TXT mengikuti pilihan di layar tanpa harga beli/jual bagi `gudang`.

`super_admin` dan `gudang` menggunakan daftar belanja yang sama; `admin` (Admin Operasional) tidak memiliki akses gudang maupun daftar belanja. `gudang` dapat menginput harga pasar dan mengunggah nota belanja saat belanja/packing, tetapi tetap bebas 100% harga jual/kontrak, margin, HPP, dan `standard_price` katalog master. Label teknis `AI` dihapus dari tombol, bantuan, dan pesan error alur pembelian Gudang/Super Admin (**`Tambah Nota`**, **`Unggah Nota`**, status sibuk **`Diproses…`**) sementara pembacaan nota otomatis tetap berfungsi.

| ID | Fitur | Perilaku dan kriteria pemeriksaan |
|---|---|---|
| FR-04.01 | Filter dan pilihan | Mulai dari Per RS dan Hari Ini berdasarkan jadwal kirim. Saat memilih Besok atau rentang tanggal, tampilkan tanggal sebenarnya dan jumlah PO terpilih. Pilih Semua hanya berlaku pada hasil filter. Bedakan kondisi tidak ada PO dari semua kebutuhan sudah terpenuhi. |
| FR-04.02 | Sumber kebutuhan | Gunakan baris Confirmed dan Preparing versi aktif. Abaikan draf, Pending, Cancelled dan Delivered. Kelompokkan berdasarkan tanggal, kode barang dan satuan yang kompatibel. Tampilkan PO terlambat yang belum selesai pada cakupan tanggal terkait. |
| FR-04.03 | Rincian per PO | Dari total barang, buka kontribusi setiap RS dan nomor PO. Tampilkan jumlah pesanan, sudah dipenuhi, cadangan aktif dan sisa terbuka. Jumlah sisa per PO harus sama dengan total gabungan pada filter yang sama. |
| FR-04.04 | Stok sebelumnya | Tampilkan sumber stok dan jumlah yang bebas. Petugas memeriksa kondisi fisik sebelum memilih jumlah yang akan dipakai. Bila stok telah dipakai PO lain, hitung ulang dan minta konfirmasi atas jumlah baru. Menutup notifikasi tidak mencadangkan stok. |
| FR-04.05 | Perubahan dan cetak | Setelah revisi disetujui, tandai kebutuhan yang bertambah atau berkurang. Cantumkan tanggal kebutuhan, pilihan PO, barang, satuan dan sisa belanja pada cetakan. Mencetak, mengunduh atau membuka ulang halaman tidak mengubah saldo. |

Sediakan dua tampilan dalam satu halaman. Pertahankan filter tanggal kirim (Hari Ini, Besok, Semua, atau rentang tanggal) saat pengguna beralih tampilan.

- **Per RS** (tampilan awal). Tampilkan peruntukan, jumlah pesanan, cadangan dan sisa beli untuk setiap PO menurut tanggal kirim dan RS.
- **Gabungan**. Tampilkan total kebutuhan per tanggal, barang dan satuan serta kontribusi setiap RS dan PO. Pertahankan peruntukan agar petugas bisa menyortir barang.

**Status implementasi R4 · TASK-19.** Kedua tampilan memakai pilihan PO yang sama untuk menghitung sisa beli, mencetak, dan mengunduh TXT. Pengguna bisa mencari nomor PO langsung di kedua tampilan.

Kedua tampilan menggunakan revisi terakhir yang disetujui dan alokasi pembelian yang sama. Tampilkan barang, satuan, kebutuhan, jumlah yang dialokasikan, dan selisih. Beralih tampilan tidak membuat transaksi baru. Pembelian yang belum dialokasikan ditampilkan terpisah agar tidak dianggap memenuhi beberapa PO sekaligus. Cetak dan unduh mengikuti tampilan serta filter aktif.

Gabungkan hanya barang dan satuan yang setara. Jangan menjumlahkan ikat dengan kg tanpa konversi yang dikonfirmasi. Tampilkan perubahan setelah tim mulai belanja. Sediakan cetak dan unduhan daftar tanpa harga beli.

**Notifikasi stok sebelum belanja.** Selalu tampilkan kebutuhan asli. Contoh “PO membutuhkan 30 kg ayam. Ada sisa 5 kg dari kemarin yang belum dialokasikan. Jika layak digunakan, cukup beli 25 kg.” Tampilkan asal dan tanggal stok serta pilihan Gunakan, Gunakan sebagian, atau Abaikan. Sebelum petugas memeriksa kelayakan dan mengonfirmasi, daftar tetap menunjukkan 30 kg. Setelah konfirmasi, cadangkan stok untuk PO terpilih dan tampilkan rincian pengurang. Jangan memakai stok rusak, kedaluwarsa atau sudah dicadangkan. Periksa ulang saldo saat menyimpan.

### FR-05 · Realisasi pembelian

**`super_admin`** dan **`gudang`** memasukkan nota belanja (manual atau pembacaan nota otomatis multi-nota dengan label **`Tambah Nota`**, **`Unggah Nota`**, dan status sibuk **`Diproses…`** tanpa label teknis `AI`) melalui **`Belanja & Packing`** baik pada mode **`Pesanan RS`** maupun **`Untuk Persediaan`** (tanpa RS wajib). **`admin`** (Admin Operasional) tidak memiliki akses pembelian/gudang. **`Vendor (opsional)`** disembunyikan dalam panel lipat secara default tanpa menu sidebar vendor terpisah; tautan riwayat, manajemen, dan PO vendor tetap terjangkau secara kontekstual sesuai hak akses (`super_admin` untuk harga/riwayat/PO vendor). `gudang` tetap bebas 100% harga jual/kontrak, margin, HPP, dan `standard_price` katalog master.

Pada mode **`Pesanan RS`**, tepat di bawah pemilih PO ringkas, tampil **satu tabel terpadu yang langsung dapat diedit** dengan urutan kolom: **`Bahan`**, **`Kebutuhan`**, **`Dibeli`** (memuat checkbox **Gunakan stok** per bahan beserta jumlah stok dipakai rapi tepat di bawah input `Dibeli`, tanpa kolom `Gunakan Stok` terpisah), **`Kirim Aktual`**, **`Harga Pasar`**, dan **`Biaya`**, serta kolom khusus pemilik (`super_admin`) **`Kontrak`** dan **`Tagihan`** (hilang 100% bagi `gudang`). Aturan stok dan perhitungan:
- **Stok tersedia & centang**: menampilkan saldo stok tersedia (memperhitungkan cadangan PO lain dan pemakaian baris lain ber-SKU sama dalam satu PO agar tidak terpakai ganda) beserta input jumlah pakai yang dapat diedit dalam satuan dan desimal Indonesia (`6,3`, `28,5`) tepat di bawah input `Dibeli`. Jika stok tersedia `0`, checkbox tidak ditampilkan.
- **Default & master checkbox**: baris baru dengan stok tersedia tercentang otomatis hingga `min(tersedia, kebutuhan)`. Di bawah tabel tersedia master checkbox **`Gunakan stok tersedia untuk semua bahan`** dengan status parsial (`indeterminate`) saat sebagian bahan berstok tercentang.
- **Saran pembelian (`Dibeli`)**: dihitung ulang otomatis sebagai `max(0, kebutuhan - stok dipilih)` (saat tidak dicentang, stok dipakai = `0` dan saran beli = `kebutuhan`). Kolom **`Dibeli`** diisi awal dari saran pembelian dan tetap dapat diubah manual; **toggle centang stok maupun ubah jumlah pakai tidak menimpa isian manual, hasil unggah nota, atau nilai draf yang sudah disimpan**.
- **Validasi pembelian nol & kirim aktual**: pembelian `0` tidak mewajibkan `Harga Pasar` dan tidak membuat dokumen penerimaan. `Kirim Aktual` tetap wajib diisi manual dan divalidasi `<= stok dipilih + Dibeli` (mencegah pemakaian diam-diam stok gudang tak terkait). Melepas centang atau menurunkan pemakaian stok di bawah cadangan lama melepas alokasi/cadangan berlebih saat finalisasi.
- **Sisa & non-stok (Opsi B)**: hanya tampil saat `sisa = stok dipilih + Dibeli - Kirim Aktual > 0` beserta checkbox default tercentang **`Simpan sisa ke inventori`** (tanpa istilah *Susut* di UI). Bila tidak dicentang, selisih dicatat sebagai kerugian non-stok (`damaged_quantity` / `rusak` pada porsi pembelian, atau transaksi `out` bertipe `supply_order_waste` terbatas pada porsi `stok dipilih`) **tanpa mengurangi stok gudang yang tidak terkait**.
  - *Contoh 1*: kebutuhan `25 kg`, tersedia `6,3 kg` -> default pakai `6,3 kg`, saran beli `18,7 kg`. Jika beli aktual `20 kg` dan kirim `25 kg` -> `Sisa 1,3 kg` (centang = simpan `1,3 kg` ke inventori; lepas centang = catat non-stok `1,3 kg`, stok akhir `0 kg`).
  - *Contoh 2*: kebutuhan `6,5 kg`, tersedia `35 kg` -> default pakai `6,5 kg`, saran beli `0 kg` (tanpa wajib harga pasar), setelah kirim `6,5 kg` tersisa `28,5 kg` di gudang.
- **Draf & persistensi**: `Simpan Draf` menyimpan `use_stock`, `selected_stock_quantity`, `bought_quantity`, `delivered_quantity`, `unit_buy_price`, dan `remainder_action` di `packing_draft` server maupun `sessionStorage` tanpa mutasi stok fisik atau cadangan.

| ID | Fitur | Perilaku dan kriteria pemeriksaan |
|---|---|---|
| FR-05.01 | Input pembelian | Dari Belanja, isi jumlah awal dari sisa PO terpilih setelah alokasi. Admin menyesuaikan jumlah dan tanggal aktual. Pilihan isi harga kosong dari nota hanya berlaku untuk satu kecocokan nama dan satuan serta mempertahankan isian manual. Satu transaksi menyimpan tanggal beli, nama toko opsional, sumber manual atau berkas, dan baris barang. Untuk tiap baris, periksa barang, satuan, jumlah dan harga satuan. Dua nota dari toko berbeda pada hari yang sama tetap dua transaksi meski barangnya sama. |
| FR-05.02 | Pemeriksaan nota | Bandingkan jumlah kali harga satuan dengan subtotal tertulis dan jumlah subtotal dengan total nota bila tersedia. Tandai selisih untuk diperiksa Admin. Jangan membagi diskon, ongkos atau selisih ke barang secara diam-diam. Jika harga kabur, minta input manual dan jangan memakai harga jual sebagai pengganti. |
| FR-05.03 | Penerimaan fisik | Pisahkan jumlah dibeli, jumlah diterima layak, rusak dan kekurangan terhadap nota. Hanya jumlah layak yang tersedia untuk alokasi. Contoh nota 12 kg, diterima 10 kg layak dan 1 kg rusak berarti kurang 1 kg terhadap nota. Biaya selisih menunggu keputusan mitra. |
| FR-05.04 | Pratinjau alokasi | Perlihatkan sumber pembelian, PO tujuan, tanggal kebutuhan, kekurangan sebelum alokasi, usulan jumlah dan sisa sesudahnya. Prioritas tanggal hanya berlaku untuk PO terpilih. Jika ada PO lebih awal di luar pilihan, tampilkan peringatan tanpa mengubah pilihan Admin. |
| FR-05.05 | Simpan dan telusuri | Periksa ulang saldo dan kebutuhan sebelum menyimpan seluruh pembagian. Bila gagal, jangan menyimpan sebagian alokasi tanpa pemberitahuan. Dari nota pembelian, tunjukkan PO penerima dan sisa bebas. Dari PO, tunjukkan sumber pemenuhan sesuai hak akses. |

**Alokasi harian dan per PO**

1. Buka daftar harian berdasarkan tanggal kirim, default Hari Ini. Untuk belanja malam ini bagi pengiriman besok, pilih Besok. Tanggal PO menentukan harga jual, sedangkan tanggal nota menentukan kapan pembelian dicatat.
2. Admin memilih satu PO, beberapa PO, atau semua PO yang memenuhi filter. Tampilkan nomor PO, RS, dan total kebutuhan terpilih. PO lain tetap terlihat sebagai kebutuhan yang belum dipenuhi.
3. Catat pembelian dari nota atau formulir manual. Admin memeriksa barang, satuan dan jumlah aktual. Nota tidak menentukan RS tujuan. Pembelian tanpa PO tujuan tetap berstatus belum dialokasikan.
4. Urutkan PO terpilih berdasarkan tanggal kirim paling awal yang belum terpenuhi. Tandai keterlambatan. Alokasikan otomatis jika cukup untuk satu tanggal lalu lanjutkan ke tanggal berikutnya. Jika kurang, Admin membagi manual antar-PO pada tanggal tersebut sebelum memenuhi tanggal berikutnya. Tampilkan pratinjau sebelum disimpan. Sisanya tetap bebas.
5. Simpan hubungan baris pembelian dan baris PO. Satu PO dapat dipenuhi dari beberapa nota. Cegah jumlah yang dibagikan melampaui pembelian atau kebutuhan. Alokasi hanya mencadangkan barang. Jangan mengurangi stok keluar dua kali atau menganggap PO sudah Delivered.

Contoh dua PO membutuhkan 20 dan 15 kg ayam. Jika 35 kg dibeli, usulkan 20 dan 15 kg. Jika hanya 30 kg, Admin bisa memilih 20 dan 10 kg sehingga PO kedua masih kurang 5 kg. Nota berikutnya 8 kg cukup untuk menutup 5 kg dan menyisakan 3 kg bebas.

Admin mencatat tanggal, barang, jumlah, satuan, harga beli aktual, dan nama toko atau pedagang jika diketahui. Nama vendor berupa teks bebas opsional. Pembelian dapat disimpan tanpa registrasi vendor maupun nota fisik.

Admin dapat memfoto atau mengunggah nota untuk dibaca AI, memeriksa jumlah dan harga, atau mengisi manual. Simpan setiap pembelian secara terpisah walaupun barang dan tanggalnya sama. Satu pembelian dapat memenuhi beberapa PO. Cegah alokasi ganda dan tampilkan sisa, rusak, atau kekurangan secara terpisah.

### FR-06 · Pengelolaan pesanan dan nota

Admin dan Gudang mencatat pemenuhan internal. Akun RS aktif hanya dapat mengunduh dokumen milik RS sendiri. Pending dan Cancelled tidak menyediakan PDF nota.

| ID | Fitur | Perilaku dan kriteria pemeriksaan |
|---|---|---|
| FR-06.01 | Pending dan Confirmed | Pending menunggu keputusan dan belum menjadi kebutuhan belanja. Setelah Admin menyetujui, versi aktif menjadi Confirmed, masuk rekap dan memiliki draf nota. Draf bukan dasar penagihan akhir bulan. |
| FR-06.02 | Packing & Preparing | Pada **`Belanja & Packing`**, `gudang` dan `super_admin` langsung mengedit **satu tabel terpadu** (`Bahan`, `Kebutuhan`, `Dibeli` dengan checkbox `Gunakan stok` per bahan di bawah inputnya, `Kirim Aktual`, `Harga Pasar`, `Biaya`; plus `Kontrak` dan `Tagihan` khusus `super_admin`, serta master checkbox massal di bawah tabel) untuk PO yang dipilih pada pemilih PO ringkas di atas tabel. `Dibeli` diisi awal dari saran `max(0, kebutuhan - stok dipilih)` tanpa menimpa edit manual/nota/draf; `Kirim Aktual` diisi manual dan divalidasi `<= stok dipilih + Dibeli`. Draf menyimpan pilihan stok tanpa mutasi stok fisik; melepas centang `Gunakan stok` melepas alokasi/cadangan lama saat finalisasi. Untuk PO yang dibuka lewat detail pesanan (`supply-orders.show`), mekanisme peninjauan timbang tetap tersedia sesuai izin peran. |
| FR-06.03 | Draf dan nota final | Saat Confirmed atau Preparing, tampilkan watermark “DRAF – BELUM MENJADI TAGIHAN”, versi PO, jadwal dan estimasi dari jumlah yang disetujui × harga jual awal. Hasil timbang sementara tidak mengubah draf. Setelah Delivered, tutup akses draf dan sediakan nota final dengan tanggal realisasi, jumlah aktual, subtotal dan total. Pertahankan nomor nota, referensi PO, RS, barang, satuan dan harga jual. Nomor nota memiliki urutan tersendiri per bulan dan RS (contoh 011226-HTKP untuk RS tanpa peruntukan; RS dengan peruntukan memakai akhiran peruntukan seperti 011226-HPSN-Pasien, 011226-HPSN-Marketing, atau 011226-HBBD-Karyawan). Cetak peruntukan secara terpisah pada nota dan laporan pesanan. PDF RS tidak memuat harga beli, pemasok atau catatan internal; pratinjau/cetak Surat Jalan Gudang wajib bebas 100% harga jual, kontrak, margin, dan HPP. Pada dokumen final (Nota Harian, Invoice Bulanan, Invoice Periode), kolom tanda tangan pemilik **Pak Iwan** dan **Pihak Rumah Sakit** kosong secara default (siap tinta basah) hingga `super_admin` menyimpan tanda tangan PNG permanen lewat `POST /admin/owner-signature` (dan dapat dihapus kembali lewat `DELETE /admin/owner-signature`). |
| FR-06.04 | Delivered | Satu klik **`Selesaikan Packing`** setelah validasi (dibungkus `DB::transaction()`, `lockForUpdate()`, dan kunci idempotensi) mencatat pembelian/penerimaan, alokasi tanpa hitung ganda, pemisahan sisa pembelian sesuai checkbox **`Simpan sisa ke inventori`**, tanggal realisasi, petugas, jumlah akhir, serta otomatis memfinalisasi **nota dan surat jalan sekaligus** tanpa persetujuan Admin terpisah maupun langkah surat jalan sebelumnya. Stok keluar dipotong satu kali dan transaksi masuk ke omzet serta daftar nota siap rekap. Sistem mengirim **notifikasi in-app** (`packing_completed`, tanpa WA otomatis) ke `admin` dan `super_admin` agar nota final dapat dilihat, dicetak, dan dikirim manual. Pengunduhan PDF atau pembukaan WhatsApp tidak menjalankan langkah ini. |
| FR-06.05 | Pembatalan dan pengecualian | Pada pembatalan sebelum realisasi, keluarkan kebutuhan dari daftar aktif dan lepaskan cadangan yang belum dipakai. Pertahankan pembelian dan riwayatnya. Setelah realisasi, jangan menghapus transaksi atau mengembalikannya diam-diam ke Preparing. Tandai untuk koreksi Admin. |

Alur utama adalah Pending → Confirmed → Preparing → Delivered. Admin menyetujui pesanan. Admin atau Gudang menandai persiapan dan penyelesaian secara internal serta mencatat tanggal realisasi. Cancelled digunakan untuk pembatalan. Status Delivered tidak memerlukan konfirmasi penerimaan melalui portal RS.

Versi draf dimulai dari 1 dan bertambah setiap kali revisi disetujui. Permintaan tertunda atau ditolak tidak mengubah draf. Tautan draf menyajikan versi terbaru. Salinan yang sudah diunduh tetap menunjukkan versi saat dicetak. Unduh ulang setelah perubahan. Mengunduh dokumen tidak mengubah stok, omzet atau piutang.

Catat jumlah yang benar-benar dibeli dari nota terverifikasi atau input manual, lalu cocokkan dengan PO per barang dan satuan. Jangan mengasumsikan penyusutan. Jika alokasi memenuhi PO, cukup konfirmasi jumlah PO tanpa mengetik ulang. Jika kurang, tampilkan kekurangan untuk dibeli lagi atau ajukan koreksi jumlah yang dipenuhi. Kelebihan pembelian tetap menjadi stok bebas. Jangan mengubah jumlah PO atau tagihan hanya karena jumlah pembelian berbeda.

Saat kirim, terbitkan nota PDF yang bisa dicetak atau dilampirkan Admin secara manual melalui WhatsApp. Menandai pesanan Delivered membuat nota siap direkap dan tidak mengubah status pembayaran.

### FR-07 · Invoice dan pembayaran

Admin menerbitkan invoice dan mencatat pelunasan. Customer hanya melihat dokumen final serta status tagihan RS sendiri.

| ID | Fitur | Perilaku dan kriteria pemeriksaan |
|---|---|---|
| FR-07.01 | Seleksi nota | Hanya nota final Delivered yang memenuhi syarat dapat ditagihkan. Kelompokkan per RS dan bulan realisasi (`delivered_at`). Khusus data lama Delivered tanpa tanggal realisasi, gunakan jadwal (`delivery_date`) sebagai cadangan. Tandai penggunaan jadwal lama. Pada pesanan yang belum terkirim, tampilkan tanggal sebagai jadwal saja. Draf nota tidak pernah menjadi dasar invoice. Perlihatkan nomor nota, tanggal, PO, nilai, status dan alasan pengecualian. Bedakan nota batal, sudah tertagih, atau masih berselisih. Jangan membuat invoice kosong. |
| FR-07.02 | Pemeriksaan draf | Tampilkan jumlah nota dan totalnya. Buka rincian sampai ke PO. Nota dari periode harga berbeda mempertahankan harga masing-masing. Menjalankan rekap ulang tidak boleh menggandakan nota. Periksa sekali lagi kelayakan setiap nota saat penerbitan. |
| FR-07.03 | Terbit dan kirim | Simpan nomor invoice, RS, bulan tagihan, tanggal terbit, jatuh tempo, daftar nota dan total. Piutang timbul saat diterbitkan. Admin mengunduh PDF/XLSX, mengirim melalui WA dan mencatat Terkirim. Mengunduh ulang tidak menambah piutang atau menandai Terkirim. |
| FR-07.06 | Ekspor periode RS (Invoice & Rekap PO) | Pada halaman **Invoice Bulanan**, `admin` dan `super_admin` memilih RS dan bulan untuk mengekspor: (1) **Invoice Periode** dalam satu berkas **PDF** dan satu berkas **XLSX** (3 lembar: `Ringkasan`, `Rekap PO`, `Rincian Barang`) yang memuat ringkasan tagihan, rekap PO, rincian barang per nota (`qty aktual × harga kontrak tersimpan`), dan koreksi tagihan — hanya nota final (`delivered`) yang masuk tagihan; serta (2) **Rekap Semua PO RS** dalam satu berkas **PDF** dan satu berkas **XLSX** (3 lembar: `Ringkasan PO`, `Daftar Semua PO`, `Rincian Barang PO`) yang secara tegas terpisah dari tagihan dan mencakup seluruh PO bulan tersebut (termasuk belum selesai, berselisih, dan dibatalkan) beserta status masing-masing. Ekspor per dokumen invoice juga tersedia dalam PDF dan XLSX. Seluruh ekspor dibatasi `super_admin`/`admin`, terisolasi per RS, ternetralisasi dari formula spreadsheet, serta bebas harga beli, margin, catatan internal, dan bukti pembayaran. |
| FR-07.04 | Jatuh tempo | Tampilkan termin RS dan tanggal acuannya. Bila jatuh tempo telah lewat dan belum lunas, tampilkan peringatan tanpa mengubah jumlah tagihan. Jangan menebak termin dari isi chat. Aturan pilot menambahkan termin RS dalam hari kalender ke tanggal terbit. Default 30 hari bila belum diatur. Nol hari berarti jatuh tempo pada tanggal terbit. Tanggal draf hanya estimasi. Saat terbit, simpan termin dan jatuh tempo agar perubahan termin RS tidak mengubah invoice lama. Dasar hitung ini masih menunggu konfirmasi mitra. |
| FR-07.05 | Pelunasan | Admin mencocokkan pembayaran dengan RS, nomor invoice dan total. Jika dana belum sesuai, pertahankan status belum lunas dan minta pemeriksaan. Jika sesuai, catat tanggal bayar dan pelaksana. Bukti opsional disimpan privat. Pengulangan konfirmasi tidak menambah uang masuk. |

Pada akhir bulan, sistem otomatis menyiapkan draf invoice per RS dari pesanan Delivered berdasarkan tanggal realisasi. Tampilkan jumlah nota, nilai setiap nota, koreksi dan total tagihan. Tampilkan nota berselisih untuk ditinjau. Kecualikan nota batal dan cegah satu nota tertagih dua kali.

Status invoice mengikuti Draf → Diterbitkan → Terkirim → Lunas. Admin memeriksa dan menerbitkan PDF, mengirimkannya secara manual melalui WhatsApp, lalu menandai Terkirim. RS dapat mengunduh dokumen sendiri. Dari invoice, Admin dapat membuka nota dan PO asal. Koreksi setelah penerbitan harus menyimpan jejak perubahan.

RS mentransfer dana di luar aplikasi dan dapat mengirim bukti melalui WhatsApp. Setelah memeriksa penerimaan dana, Admin mencatat tanggal bayar, melampirkan bukti jika diperlukan, lalu menandai Lunas. Sistem memperbarui piutang dan menandai invoice belum lunas yang melewati jatuh tempo. Bukti yang masuk tidak otomatis melunasi invoice.

### FR-08 · Analisis harga dan laporan Owner

**Super Admin (`super_admin`)** memeriksa perubahan harga beli/margin, transaksi, dan biaya. Admin Operasional (`admin`) tidak memiliki akses dashboard laba, HPP, margin, maupun biaya lain. Semua nilai harus dapat ditelusuri ke sumber dan periode yang dipilih.

| ID | Fitur | Perilaku dan kriteria pemeriksaan |
|---|---|---|
| FR-08.01 | Riwayat harga | Tampilkan nama, satuan, tanggal dan harga beli terverifikasi terakhir, harga terendah, tertinggi, rata-rata tertimbang dan jumlah transaksi. Jika beberapa pembelian terjadi pada hari sama, pertahankan semuanya. Jika urutan tidak diketahui, jangan menyatakan salah satunya paling baru tanpa keterangan. |
| FR-08.02 | Indikator | Hitung dari harga jual aktif dan pembelian terakhir yang satuannya sebanding. Tampilkan label teks bersama warna. Bedakan harga nol, data hilang, dan margin nol. Buka rincian sumber angka. Peringatan tidak mengubah harga periode berjalan. |
| FR-08.03 | Biaya operasional | Admin mencatat tanggal, kategori, nominal dan keterangan biaya seperti ongkir. Tampilkan biaya berdasarkan tanggal pengeluaran. Hindari pencatatan ulang biaya yang sudah masuk nilai persediaan. Biaya bersama tetap di tingkat usaha sampai dasar alokasi disepakati. |
| FR-08.04 | Tiga tingkat laporan | Ringkasan usaha menampilkan total periode. Klik RS untuk melihat kontribusi barang dan nota. Klik barang untuk melihat kontribusi tiap RS. Gunakan jumlah realisasi dan biaya historis yang sama pada ketiga tampilan. Alokasi fisik menunjukkan asal barang, sedangkan biaya per unit mengikuti metode HPP pilot. |
| FR-08.05 | Rekonsiliasi waktu | Filter omzet memakai tanggal realisasi, pembelian memakai tanggal beli, dan uang masuk memakai tanggal pelunasan. Contoh penjualan Desember dibayar Januari tetap menjadi omzet Desember dan kas masuk Januari. Piutang akhir Desember masih mencakup invoice yang telah terbit saat itu. |
| FR-08.06 | Kelengkapan data | Jika biaya satu baris belum diketahui, tandai baris dan agregat terdampak sebagai belum lengkap. Tampilkan omzet yang dapat diverifikasi. Jangan menganggap modal nol, menyembunyikan baris, atau menyajikan laba parsial sebagai laba seluruh periode. |

Tampilkan harga beli terakhir, minimum, maksimum, rata-rata, tren historis, serta perbandingan dengan harga jual aktif per barang dan satuan. Grafik dan indikator harga beli hanya menggunakan nota pembelian terverifikasi. Pencatatan harga pasar bersifat opsional untuk referensi penetapan harga jual berikutnya. Log pasar dan harga master tidak menggantikan harga beli aktual. Jika data kosong, tampilkan “Belum ada data”. Indikator tidak mengubah harga otomatis.

Usulan indikator awal memakai selisih harga satuan dibagi harga jual. Aman mulai 15%, Perhatian mulai 10% hingga di bawah 15%, Waspada mulai 0% hingga di bawah 10%, dan Merugi di bawah 0%. Jika harga jual nol atau data tidak lengkap, jangan hitung persentase. Indikator ini belum memperhitungkan HPP lengkap.

Grafik perbandingan memakai harga jual terbit pada akhir bulan yang dipilih atau hari ini jika lebih awal. Tanpa harga terbit, tampilkan “Belum tersedia”. Laporan transaksi tetap memakai harga saat transaksi.

Owner dapat melihat omzet, estimasi HPP, laba kotor dan margin per periode untuk seluruh usaha, per RS, dan per barang. Setiap angka dapat ditelusuri ke nota, PO dan alokasi pembelian. Tampilkan uang masuk, piutang, pembelian, biaya operasional termasuk ongkir, dan laba operasional usaha secara terpisah. Jangan membagi biaya bersama ke RS atau barang sebelum dasar pembagiannya disepakati.

**Status implementasi R4 · TASK-23.** Dashboard Admin menampilkan strip operasional atas (PO Baru Hari Ini, Perlu Ditinjau, tautan Daftar Pesanan & Nota Terkirim), antrean 10 PO prioritas, kartu RS Aktif vs RS Bertransaksi, serta pembanding harga kontrak per RS dengan badge sumber (`Kontrak RS`, `Fallback Umum`, `Harga Umum`, `Belum Ada Kontrak`) dan rentang periode aktif. Validasi prioritas operasional bersama mitra tetap berjalan.

**Metode pilot HPP adalah rata-rata tertimbang bergerak.** Rumus final masih menunggu validasi mitra untuk susut, tenaga kerja dan alokasi biaya. Beri label “Estimasi” pada HPP, margin dan laba yang bergantung pada metode sementara.

### Non-functional requirements

| ID | Kriteria verifikasi |
|---|---|
| NFR-01 Keandalan | Simulasikan AI tidak merespons, hasil kosong, dan format rusak untuk PO, revisi dan pembelian. Sumber tetap tersimpan, Admin bisa mengisi manual dari awal atau memperbaiki sebagian. Respons terlambat tidak menimpa koreksi. Untuk nota, Admin memilih menerapkan pratinjau AI atau mempertahankan isian manual. Menghentikan AI tetap mempertahankan lampiran. |
| NFR-02 Integritas | Klik simpan ulang atau dua pengguna memproses nota yang sama tidak menggandakan transaksi, alokasi atau invoice. Saat membuat draf, blokir berkas identik meski namanya berubah. Untuk input manual dengan tanggal, toko atau pemasok dan rincian barang sama, tampilkan nomor penerimaan sebelumnya dan minta konfirmasi transaksi berbeda. |
| NFR-03 Kerahasiaan | Uji batas akses empat peran (`super_admin`, `admin`, `gudang`, `customer`) pada halaman, API, berkas asli, cetakan dan ekspor. Gunakan sampel tersamarkan sampai izin mengirim data eksternal jelas. |
| NFR-04 Kinerja | Target pilot yang diusulkan adalah 95% pemuatan daftar belanja selesai dalam 3 detik pada data 500 SKU. Catat perangkat, jaringan, jumlah PO dan pengguna saat uji. Ukur waktu AI terpisah. |
| NFR-05 Kemudahan penggunaan | Uji unggah, koreksi manual dan daftar belanja melalui HP serta laptop. Semua tindakan utama harus dapat diselesaikan pada keduanya. |
| NFR-06 Audit | Riwayat harga, revisi, alokasi, dan pelunasan mencatat waktu, pelaksana dan perubahan. |
| NFR-07 Pemulihan | Usulan backup harian database dan dokumen privat ke lokasi terpisah. Uji pemulihan dan cocokkan satu invoice dengan PO serta bukti asal sebelum pilot. |

### Usulan aturan finansial yang perlu divalidasi

- Tagihan memakai jumlah realisasi yang dikonfirmasi internal dikali harga jual periode PO awal, dikurangi koreksi yang disetujui. Hasil timbang dapat kurang atau lebih dari PO sesuai stok. Gunakan kuantitas aktual termasuk pecahan. Setelah realisasi, catat tambahan melalui PO baru. Invoice menjumlahkan nota final yang belum ditagih. Ongkir keluar tetap biaya operasional.
- Termin adalah batas waktu pelunasan per RS. Usulan awal memakai hari kalender sejak penerbitan invoice. Konfirmasi jika RS menghitung sejak dokumen lengkap diterima.
- Telusuri modal setiap RS dari baris nota beli melalui alokasi, PO, jumlah yang keluar dan nota jual. Pisahkan biaya yang dicadangkan dari HPP barang yang sudah diserahkan. Tandai biaya belum lengkap. Sisa bebas belum dibebankan ke RS.
- Acuan biaya persediaan adalah [IAS 2 Inventories](https://www.ifrs.org/issued-standards/list-of-standards/ias-2-inventories/). Gunakan rincian berikut untuk pilot.

### Rumus dan contoh uji

Hitung per SKU dan satuan yang sudah disetarakan. Semua angka contoh adalah data simulasi. Gunakan presisi desimal untuk biaya satuan dan bulatkan nilai uang ke rupiah di akhir perhitungan. Jika pembagi nol atau biaya belum lengkap, tandai belum tersedia.

| Ukuran | Rumus dan sumber |
|---|---|
| Kebutuhan terbuka | Jumlah PO versi disetujui dikurangi jumlah sudah dipenuhi dan cadangan aktif untuk PO tersebut. Minimum nol per baris |
| Saran belanja | Maksimum antara nol dan total kebutuhan terbuka dikurangi stok bebas layak yang dipilih. Setelah stok menjadi cadangan, hitung ulang kebutuhan terbuka tanpa mengurangi stok yang sama lagi |
| Nilai pembelian | Jumlah dibeli × harga satuan pada nota terverifikasi. Catat jumlah diterima layak dan selisih fisik secara terpisah bila ada |
| Biaya rata-rata baru | (Nilai persediaan sebelum penerimaan + biaya perolehan yang masuk persediaan) ÷ (qty saldo sebelumnya + qty diterima). Hitung ulang setiap penerimaan, termasuk stok yang dicadangkan tetapi belum keluar |
| HPP baris | Qty keluar terkonfirmasi × biaya rata-rata saat keluar. Simpan hasil historis agar pembelian berikutnya tidak mengubah transaksi lama |
| Nilai saldo | Nilai persediaan awal + nilai penerimaan − HPP keluar ± penyesuaian persediaan terdokumentasi |
| Nilai nota | Jumlah seluruh (qty dipenuhi × harga jual periode PO awal) dikurangi koreksi yang belum tercermin dalam qty |
| Invoice dan piutang | Invoice = jumlah nota final yang belum ditagih untuk RS dan bulan realisasi. Piutang = total invoice diterbitkan dikurangi pelunasan dan kredit sah, masing-masing dihitung sekali |
| Omzet dan laba | Omzet = jumlah nilai penjualan Delivered setelah koreksi. Laba kotor = omzet − HPP. Margin kotor = laba kotor ÷ omzet × 100%. Laba operasional = laba kotor − biaya operasional yang belum masuk HPP |
| Rekap per RS atau barang | Jumlahkan omzet dan HPP baris sesuai kelompok. Hitung margin dari total kelompok, jangan merata-ratakan persentase baris. Invoice dan pembayaran tidak menambah omzet lagi |
| Indikator risiko | (Harga jual aktif − harga beli terakhir) ÷ harga jual aktif × 100%. Tampilkan tanggal beli. Rata-rata harga beli periode = total nilai pembelian ÷ total qty dibeli pada periode tersebut |

Contoh ayam tanpa susut, koreksi atau biaya tambahan. PO RS A 20 kg dan RS B 10 kg. Sisa 5 kg bernilai Rp160.000 dikonfirmasi layak. Admin membeli 25 kg × Rp35.000 = Rp875.000. Biaya rata-rata = (160.000 + 875.000) ÷ 30 = Rp34.500/kg. Harga jual kedua PO Rp42.500/kg.

| Realisasi | Omzet | Estimasi HPP | Laba kotor |
|---|---:|---:|---:|
| RS A, 20 kg | Rp850.000 | Rp690.000 | Rp160.000 |
| RS B, 10 kg | Rp425.000 | Rp345.000 | Rp80.000 |
| Total ayam | Rp1.275.000 | Rp1.035.000 | Rp240.000 |

Margin kotor = 240.000 ÷ 1.275.000 × 100% ≈ 18,82%. Jika ongkir Rp40.000 merupakan satu-satunya beban operasional, estimasi laba operasional usaha Rp200.000. Jangan menyebutnya laba bersih final.

## 4. Acceptance criteria dan skenario penerimaan MVP

| ID | Kondisi uji | Hasil yang diharapkan |
|---|---|---|
| UAT-01 | PO 7 Januari sebanyak 20 kg dengan harga Rp42.500/kg dibuat sebagai draf tanggal 7, disetujui tanggal 8 dan dikirim tanggal 9 saat harga Rp44.000 | Nota Rp850.000. Invoice Januari mempertahankan nilai tersebut |
| UAT-02 | PO 31 Januari dikirim 1 Februari | Harga mengikuti 31 Januari. Nota masuk invoice Februari satu kali |
| UAT-03 | Dokumen yang sama diterima dari portal dan WA | Admin mendapat peringatan sebelum pesanan kedua menambah kebutuhan |
| UAT-04 | Dua RS memesan 20 kg dan 25 kg ayam untuk tanggal yang sama. Tim sudah membeli dan mengalokasikan 40 kg | Satu baris menunjukkan kebutuhan 45 kg dan kekurangan 5 kg tanpa membuka detail |
| UAT-05 | RS pertama meminta tambahan 5 kg pada UAT-04 | Sebelum persetujuan kebutuhan tetap 45 kg. Setelah disetujui menjadi 50 kg dan kekurangan 10 kg |
| UAT-06 | Kebutuhan turun menjadi 35 kg setelah pembelian 40 kg | Tampilkan kelebihan 5 kg. Riwayat pembelian tetap 40 kg |
| UAT-07 | `super_admin` atau `gudang` membeli barang yang sama dua kali dengan harga berbeda, sekali tanpa memilih vendor (panel `Vendor (opsional)` tertutup) | Kedua transaksi tersimpan melalui **`Belanja & Packing` (`Untuk Persediaan`)** dan dapat ditelusuri. `gudang` tetap bebas harga jual/kontrak/margin/HPP & `standard_price` katalog; `admin` operasional tidak dapat mengakses rute pembelian/gudang |
| UAT-08 | PO 20 kg dan pembelian terverifikasi 21 kg. Petugas mengonfirmasi `Kirim aktual` 20 kg | Tampil **`Sisa pembelian 1 kg`** dengan checkbox **`Simpan sisa ke inventori`** tercentang default (tanpa istilah *Susut* di UI). Jika tetap tercentang, nota 20 kg dan sisa bebas masuk stok 1 kg. Jika tidak dicentang, nota 20 kg, stok tidak bertambah, dan selisih 1 kg tercatat non-stok untuk audit/biaya |
| UAT-09 | Dua nota Rp850.000 dan Rp440.000 direkap dua kali. RS mengirim bukti transfer melalui WA | Total tetap Rp1.290.000 tanpa duplikasi. Piutang berkurang satu kali setelah Admin memverifikasi dana dan mencatat pelunasan |
| UAT-10 | AI gagal membaca foto atau tidak mengenali satuan | Admin dapat melengkapi manual tanpa mengunggah ulang. Tidak ada persetujuan otomatis |
| UAT-11 | Customer mencoba membuka invoice milik RS lain | Akses ditolak dan rincian transaksi tidak ditampilkan |
| UAT-12 | RS mengunggah PO melalui portal dan Admin mengunggah PO lain dari WA | Hanya jalur portal meminta konfirmasi customer. Kedua PO menunggu keputusan Admin |
| UAT-13 | Admin menerima revisi via WA | Bukti wajib tercatat sebelum keputusan. Setelah persetujuan, versi awal dan bukti tetap dapat ditelusuri |
| UAT-14 | Gudang menekan satu kali **`Selesaikan Packing`** setelah validasi (tanpa konfirmasi portal RS atau persetujuan Admin ulang) | Nota final dan surat jalan otomatis terbit satu kali, masuk rekap bulan realisasi tanpa mengubah status pembayaran, surat jalan Gudang bebas harga jual/kontrak/margin/HPP, serta notifikasi in-app (`packing_completed`) terkirim ke `admin` dan `super_admin` tanpa WA otomatis |
| UAT-15 | Dua PO dari RS yang sama pada tanggal yang sama membutuhkan 20 kg dan 25 kg ayam. Sebanyak 15 kg dialokasikan ke PO pertama. Beralih dari Gabungan ke masing-masing PO lalu kembali | Gabungan kurang 30 kg dari 45 kg. PO pertama kurang 5 kg, PO kedua kurang 25 kg. Filter dan total tetap sama setelah berpindah tampilan |
| UAT-16 | Admin menyetujui tambahan 5 kg pada PO kedua di UAT-15 lalu Gudang mencetak PO tersebut | Gabungan menjadi 50 kg. Cetakan hanya memuat PO kedua dengan 30 kg ayam tanpa harga beli |
| UAT-17 | PO lama direvisi setelah harga naik. Barang tambahan dulu Rp10.000, sekarang Rp12.000 | Tambahan 2 unit bernilai Rp20.000. Jika harga lama tidak ada, persetujuan tertahan |
| UAT-18 | Admin memilih PO 20 dan 15 kg, mengecualikan PO 10 kg. Nota pertama 30 kg dibagi 20 dan 10 kg, lalu tersedia 8 kg lagi | Setelah konfirmasi, PO kedua menerima tambahan 5 kg, tersisa 3 kg bebas. PO ketiga tetap kurang 10 kg |
| UAT-19 | AI gagal saat membaca nota. Admin memasukkan rincian manual lalu respons AI datang terlambat | Hanya satu pembelian tersimpan dengan nilai yang dikonfirmasi Admin |
| UAT-20 | Kebutuhan hari ini 20 kg, besok 15 dan 10 kg. Tersedia 35 kg untuk seluruh PO | Hari ini menerima 20 kg otomatis. Admin membagi 15 kg untuk kedua PO besok. Total kekurangan 10 kg |
| UAT-21 | Kebutuhan 30 kg dan stok bebas 5 kg | Muncul alasan saran 25 kg. Abaikan tetap 30 kg, pakai 3 kg menjadi 27 kg, pakai 5 kg menjadi 25 kg. Membuka ulang tidak mengurangi dua kali |
| UAT-22 | Jalankan contoh ayam FR-08, lalu masukkan pembelian baru dengan harga berbeda | Total HPP historis tetap Rp1.035.000. Rekap usaha, per RS dan per barang cocok |
| UAT-23 | RS mengunduh draf 20 kg. Revisi tambah 5 kg menunggu, lalu disetujui. Gudang mencatat timbang sementara 23 kg | Versi 1 tetap 20 kg sampai persetujuan. Unduhan berikutnya versi 2 berisi 25 kg. Keduanya bertanda draf dan belum masuk invoice |
| UAT-24 | Jadwal 31 Desember, realisasi 1 Januari sebanyak 23 kg | Tautan draf ditutup. Nota final memuat 23 kg dan ditagihkan satu kali pada Januari. RS lain dan RS nonaktif tidak dapat mengunduh kedua PDF |
| UAT-25 | Dua RS memesan barang yang sama dengan kontrak Rp40.000 dan Rp43.000/kg | Untuk 1 kg per RS, nilai nota Rp40.000 dan Rp43.000. Harga periode berikutnya tidak mengubah keduanya |
| UAT-26 | Tiga PO masing-masing 1 kg dengan stok cukup dan harga Rp40.000/kg. Kirim 1,03 kg, 1,20 kg dan 1,40 kg | Nota Rp41.200, Rp48.000 dan Rp56.000. Stok keluar 3,63 kg. Invoice satu RS dalam bulan yang sama Rp145.200 tanpa koreksi atau nota lain |
| UAT-27 | Tiga PO terpisah untuk pasien, dokter dan karyawan pada satu RS dan hari yang sama | Tiga nomor nota berbeda dengan akhiran peruntukan yang benar (misalnya `011226-HPSN-Pasien`, `021226-HPSN-Dokter`, `031226-HPSN-Karyawan`). Setiap nota layak masuk invoice tepat sekali |
| UAT-28 | Dokumen PO bertanggal 31 Januari, draf dibuat 1 Februari, kirim 2 Februari | Catat tanggal dokumen, tanggal draf dan harga terpilih. Intake saat ini memakai 1 Februari. Validasi kebijakan lintas periode bersama mitra |
| UAT-29 | Admin membuka Tinjau PO dengan baris ambigu/harga kosong, mengoreksi lalu klik **`Simpan Draf Tinjauan`** | Kolom **Nama di PO RS** min 200–240 px dapat dilebarkan; **Harga Kontrak** berada setelah **Jumlah** dan **Satuan** dengan pesan harga kosong ringkas. Penanda **`Perlu diperiksa`** muncul otomatis tanpa toggle manual dan hilang setelah koreksi valid. Tombol AI berlabel **`Proses`** / **`Diproses…`** tanpa merek penyedia. Simpan draf kembali ke Antrean PO mempertahankan filter/tampilan/halaman/status; bila error tetap di halaman tinjauan |
| UAT-30 | `admin` (Admin Operasional) menyetujui PO lewat **`Setujui & Kirim ke Gudang`**; `super_admin` melihat opsi **`Setujui & Langsung Belanja`** | `admin` kembali ke Antrean PO dengan pemberitahuan RS/PO dan tetap ditolak (`403`) di rute gudang. PO tampil di antrean Gudang dengan notifikasi in-app dan badge sidebar (tanpa WA otomatis). `super_admin` dapat langsung menuju **`Belanja & Packing`** untuk PO tersebut |
| UAT-31 | `super_admin` dan `gudang` membuka sidebar dan switch **`Pesanan RS`** \| **`Untuk Persediaan`** di **`Belanja & Packing`** | Tidak ada menu sidebar `Pembelian Bahan Baku` atau `Vendor` terpisah. Sidebar `super_admin` menyatukan menu operasional RS & gudang di bawah grup `Operasional` dengan pemisah sebelum `Harga Jual`. `Untuk Persediaan` memuat form pembelian/riwayat/multi-nota AI dengan `Vendor (opsional)` tertutup default. `gudang` mempertahankan `Persediaan` (3 tab) dan `Surat Jalan Hari Ini`; `super_admin` mempertahankan 3 tab (`Belanja & Packing`, `Nota Harian`, `Invoice Bulanan`) |
| UAT-32 | Packing satu tabel terpadu (`super_admin` & `gudang`): (a) kebutuhan `25 kg`, stok tersedia `6,3 kg` -> default pakai `6,3 kg`, saran beli `18,7 kg`, beli aktual `20 kg`, kirim `25 kg`; (b) kebutuhan `6,5 kg`, tersedia `35 kg` -> pakai `6,5 kg`, beli `0 kg` (tanpa harga pasar); (c) master checkbox sebagian/semua/kosong + baris stok `0` tanpa checkbox; (d) dua baris SKU sama & dua PO berebut stok + lepas centang cadangan lama; (e) simpan draf & klik ganda **`Selesaikan Packing`** | Tidak ada tabel bawah duplikat `PESAN`/`CADANGAN`/`BELI` maupun label teknis `AI` (`Tambah Nota`, `Unggah Nota`, `Diproses…`). Pada (a) tampil **`Sisa 1,3 kg`** dengan centang **`Simpan sisa ke inventori`** (centang = stok akhir `1,3 kg`; lepas = `1,3 kg` non-stok, stok akhir `0 kg`, stok tak terkait tidak terpotong). Pada (b) tidak ada nota pembelian tercipta dan sisa stok gudang `28,5 kg`. Toggle tidak menimpa nilai manual/nota/draf; draf memulihkan `use_stock` & `selected_stock_quantity` tanpa mutasi fisik. Validasi server & lock mencegah pemakaian ganda lintas baris/PO, melepas cadangan saat uncheck, dan menjaga surat jalan Gudang bebas harga jual/kontrak/margin/HPP |

## 5. Success metrics dan pengukuran pilot

Gunakan sampel PO yang sama untuk membandingkan proses lama dan aplikasi. Catat waktu dari penerimaan sampai persetujuan, jumlah baris yang dikoreksi, kesalahan kuantitas dan satuan, serta waktu rekonsiliasi akhir bulan. Target awal untuk skenario uji adalah nol nota ganda dan seluruh nilai invoice dapat ditelusuri. Tetapkan target penghematan waktu setelah pengukuran awal.

## 6. Batas MVP dan keputusan terbuka

### 6.1 Termasuk dalam MVP

FR-01 sampai FR-08 mencakup harga per periode, dua jalur input PO, revisi dengan bukti, daftar belanja Gabungan dan Per PO, pembelian aktual, status pesanan dan nota, invoice bulanan, pencatatan pelunasan manual, serta analisis historis. HPP dan laba yang memakai rumus sementara wajib dilabeli estimasi.

### 6.2 Di luar MVP

Di luar MVP adalah forecasting, katalog belanja customer, registrasi dan kontrak vendor, PO vendor wajib, gudang kompleks, kalkulasi ongkir otomatis, bot pesan, dan pengiriman otomatis melalui WhatsApp API.

MVP juga mengecualikan pengelolaan armada, pelacakan dan optimasi rute, akun pengemudi, konfirmasi penerimaan RS melalui web, modul bukti serah terima, tanda tangan digital, integrasi bank, payment gateway, dan verifikasi bukti transfer oleh AI. Pembayaran sebagian ditunda.

### 6.3 Keputusan terbuka

Fitur inti tetap masuk MVP. Aturan berikut perlu dikonfirmasi sebelum tim menguji bagian terkait dengan mitra.

| Hal yang perlu diputuskan | Dampak |
|---|---|
| Barang tanpa harga, jeda periode dan penambahan barang setelah terbit | Konfirmasi kapan memakai daftar umum atau periode sebelumnya dan kapan pesanan ditahan |
| Tanggal dokumen berbeda dari tanggal draf | Tentukan acuan kontrak, hak koreksi Admin dan jejak perubahan |
| Beberapa peruntukan pada satu PO | Pilih PO terpisah atau pemecahan per baris. Format `PO-RSA-261222-P-001` dan `NT-RSA-261222-P-001` masih usulan |
| Belanja dan serah terima antar-Admin | Handoff 4-role (`admin` -> `gudang` -> `admin`), penggabungan menu V4/V5, dan notifikasi in-app sudah diterapkan; validasi lapangan bersama mitra tetap berjalan |
| Omzet dan dashboard nota harian | Sepakati definisi jumlah RS, cakupan nota final, perlakuan koreksi, pajak dan batas bulan invoice |
| Prioritas jika beberapa RS kekurangan barang pada tanggal sama | Admin membagi manual. Konfirmasi bila ada aturan khusus mitra |
| Dasar tagihan saat jumlah diterima berbeda dari nota, termasuk batas kelebihan kirim | Menentukan koreksi, retur, dan kelayakan nota untuk ditagih |
| Tenggat pembayaran tiap RS dan kebutuhan cicilan | Pembayaran sebagian ditunda sampai mitra mengonfirmasi kebutuhan |
| Validasi rata-rata tertimbang bergerak untuk pilot, susut, tenaga kerja dan pembagian biaya | Menentukan HPP final serta laba aktual |
| Ambang indikator dan definisi rata-rata harga beli | Menentukan interpretasi laporan Owner |
| Penyedia AI dan hosting final serta izin pemrosesan dokumen | Validasi rekomendasi melalui pilot sebelum mengirim data asli |

## 7. Pembagian tugas dan dokumentasi tim

| Anggota | Tanggung jawab utama | Estimasi awal |
|---|---|---:|
| Maul | FR-07–08, invoice, pelunasan, indikator harga, HPP, laporan dan pengujian | Estimasi ulang |
| Zaki | FR-01–06, harga periode, PO, revisi, belanja, AI nota, alokasi, realisasi, nota dan pengujian | Estimasi ulang |
| Syafrida | Audit skema, ERD, migrasi, indeks, integritas transaksi, validasi master barang, kamus data dan dokumentasi teknis | 86 jam |
| Mutiara | QA dan dokumentasi, data uji beserta hasil acuan, evaluasi AI, pengujian regresi, laporan bug, UAT dan panduan | 93 jam |
| Yola | Navigasi tiga peran, komponen UI, portal, tabel harga, pemeriksaan PO, revisi, belanja, invoice, dashboard dan tampilan seluler | 96 jam |

Estimasi awal 489 jam selama 9–10 minggu perlu ditinjau ulang setelah perubahan pembagian FR-01–06 ke Zaki serta FR-07–08 ke Maul. Pembagian pendapatan mengikuti kontribusi aktual. Riset penyedia teknologi, metode HPP final, deployment dan pemeliharaan dihitung terpisah.

**Mutiara Inayah Maylafaiza memiliki dua fokus utama, yaitu Quality Assurance dan dokumentasi proyek.** Mutiara menyusun skenario dan hasil pengujian, laporan bug, dokumentasi UAT, serta panduan pengguna. Bersama Syafrida, Mutiara memeriksa kelengkapan catatan tim dan menyelaraskan panduan pengguna dengan dokumentasi teknis.

**Setiap anggota yang mengerjakan tugas wajib memperbarui Notion untuk pekerjaannya sendiri.** Kewajiban ini berlaku bagi Maul, Zaki, Syafrida, Mutiara, dan Yola. Untuk tugas bersama, masing-masing anggota mencatat kontribusinya pada halaman tugas yang sama.

Saat memperbarui progres atau menyelesaikan tugas, cantumkan nama pelaksana, tanggal, status, pekerjaan yang dilakukan, hasil atau tautan bukti, serta kendala dan tindak lanjut jika ada.

## 8. Rancangan pilot dan dasar RAB

### Alur data sampai frontend

| Tahap | Pemrosesan dan penyimpanan | Tampilan pengguna |
|---|---|---|
| Penerimaan | Laravel menyimpan sumber di penyimpanan privat dan identitas pengunggah, RS, tanggal serta penanda duplikasi di database | Form portal atau Admin dengan pilihan input manual sejak awal |
| Ekstraksi | Baca Excel/CSV secara lokal. Coba parser teks untuk WA. Kirim hanya dokumen yang memerlukan AI dan diizinkan. Simpan hasil sebagai draf terpisah dari transaksi | React/Inertia menampilkan sumber, tabel koreksi, peringatan dan opsi lanjut manual |
| Validasi | Cocokkan alias, satuan dan harga periode PO. Persetujuan Admin menyimpan versi pesanan dan harga di database transaksi | Antrean persetujuan, rincian PO dan riwayat revisi |
| Pembelian | Gabungkan kebutuhan, validasi nota atau input manual, simpan pembelian dan alokasi terpisah | Daftar Gabungan, Per PO dan sisa kebutuhan |
| Penagihan | Hitung nilai dengan kode aplikasi. Buat PDF dari transaksi tervalidasi dan kaitkan nota ke invoice bulanan per RS | Nota, invoice, unduhan privat, status pelunasan |
| BI | Agregasi transaksi langsung dari PostgreSQL untuk pilot. Pisahkan transaksi selesai, pembayaran, biaya dan estimasi. Pertimbangkan warehouse jika pengukuran menunjukkan laporan mengganggu operasional | Grafik harga, indikator risiko, omzet, piutang dan estimasi laba di dashboard Owner |

### Rekomendasi teknologi untuk pilot

- Uji [Gemini Flash-Lite](https://ai.google.dev/gemini-api/docs/document-processing) terlebih dahulu karena integrasi sudah ada dan PDF didukung. Bandingkan [DeepSeek Flash](https://api-docs.deepseek.com/quick_start/pricing/) dan [Qwen VL](https://www.alibabacloud.com/help/id/model-studio/model-pricing) dengan sampel tersamarkan yang sama. Pilih berdasarkan kesalahan qty dan harga, waktu koreksi dan biaya per dokumen tervalidasi. Input manual tetap tersedia sejak awal.
- Uji [Biznet GIO NEO Lite](https://www.biznetgio.com/en/product/neo-lite) 2 vCPU, RAM 4 GB, PostgreSQL dan penyimpanan objek privat. Alternatif [IDCloudHost](https://idcloudhost.com/pricing/). Uji beban, pemulihan backup dan izin pengolahan data sebelum produksi. Pilihan ini belum mengikat.

### Kapasitas dokumen dan kompresi

Simpan satu sumber asli privat per dokumen. Gunakan tautan internal untuk menampilkan berkas yang sama di beberapa halaman. Untuk foto besar, buat salinan terkompresi sementara untuk pratinjau atau ekstraksi jika angka masih terbaca. Pertahankan lapisan teks dan tanda tangan PDF. Jangan menimpa bukti asli. Kompresi salinan sementara menghemat transfer, tetapi tidak mengurangi ruang arsip asli.

Ruang arsip bulanan (GB desimal) = jumlah hari operasi × jumlah seluruh (berkas per hari × rata-rata MB per berkas menurut jenis) ÷ 1.000. Tambahkan berkas bulanan, versi yang disimpan, dan backup secara terpisah.

| Simulasi 30 hari | Jumlah per hari | MB rata-rata | GB per bulan |
|---|---:|---:|---:|
| Foto nota dan bukti revisi | 30 | 2 | 1,8 |
| PO dan nota PDF | 20 | 1 | 0,6 |
| Total sumber asli | 50 | | 2,4 |

Dalam 12 bulan, arsip contoh mencapai 28,8 GB sebelum backup. Jika foto sudah dikompresi menjadi 0,5 MB sebelum unggah dan mitra menerima versi itu sebagai bukti asli, kebutuhannya (30 × 0,5 + 20 × 1) × 30 ÷ 1.000 = 1,05 GB/bulan atau 12,6 GB/tahun. Ini skenario, bukan jaminan rasio kompresi. Ukur ukuran dan keterbacaan sampel nyata. Usulan peringatan kapasitas pada 80%. Jangan menghapus bukti otomatis sebelum kebijakan retensi disepakati.

### Dasar RAB

Biaya operasi = server + pemrosesan AI + penyimpanan aktual + backup + transfer + domain + pemeliharaan + pajak. Hitung biaya pengembangan per fitur dari jam masing-masing anggota di Notion dikali tarif yang disepakati ditambah biaya langsung. Hindari menghitung pekerjaan bersama dua kali.

---

## 9. Draf Pembaruan Requirement 4 (24 Desember 2026)

Status keputusan client dan ruang lingkup per tahap:

| Topik | Sudah Diputuskan | Masih Usulan | Belum Dikonfirmasi / Ditunda |
|---|---|---|---|
| **PO Campuran & Nota (Tahap 2)** | Pesanan campuran dipecah otomatis menjadi beberapa PO terpisah (1 PO = 1 peruntukan, ID & nota sendiri). Tiap PO & pesanan susulan mendapat ID baru tanpa akhiran. Nomor urut diulang tiap hari dan memuat identitas RS. Kategori baku: `pasien`, `dokter`, `karyawan`. Invoice bulanan dibuat per RS dari seluruh nota harian memenuhi syarat. | Pemisahan atau penggabungan nota di invoice bulanan per peruntukan. | Kategori tambahan seperti `Umum`; pemisahan invoice bulanan per peruntukan. |
| **Impor Excel Harga Kontrak (Tahap 3)** | Tiap RS memiliki daftar barang dan harga sendiri dengan periode bulanan atau tahunan. Hasil impor berupa draf; barang yang tidak cocok ditandai, bukan ditebak. | Admin memilih padanan manual atau membuat bahan baru langsung dari layar pratinjau draf. | Contoh file Excel asli dari mitra; aturan final penanganan barang tidak cocok. |
| **Tanggal (Tahap 4)** | Tanggal pesan asli tidak boleh diubah dan dibedakan dari tanggal kirim (serta tanggal input). | Acuan harga kontrak memakai tanggal dokumen PO; acuan bulan omzet & invoice memakai tanggal realisasi kirim. | Penetapan final acuan tanggal harga kontrak dan bulan omzet/invoice. |
| **Daftar Belanja & Dashboard (Tahap 1 & 5)** | Daftar belanja tampil per RS dan Gabungan (sudah digabung dengan `Untuk Persediaan` pada V4/V5). Dashboard Admin berurutan dari atas: prioritas PO/pesanan perlu ditinjau, ringkasan RS & omzet, omzet/HPP/margin (Estimasi, khusus `super_admin`), lalu omzet per RS yang dapat diklik hingga sumber pembelian. | Penyempurnaan UX lanjutan setelah uji lapangan V4/V5. | Rumus final omzet, HPP, margin, dan pajak. (Batas akses 4 peran sudah diterapkan di V4/V5.) |
