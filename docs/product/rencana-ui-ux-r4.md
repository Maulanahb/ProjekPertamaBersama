# Rencana eksekusi UI/UX PT MAS Supply dari audit R4

25 Desember 2026 · Acuan kode `3049041` · Usulan untuk ditinjau sebelum implementasi

**Tujuan.** Pak Iwan bisa melihat pekerjaan yang menunggu, memproses pesanan sampai pembayaran dari satu akun, dan menelusuri angka sampai dokumen sumber. Petugas Gudang dapat membedakan jumlah pesanan, kebutuhan belanja dan hasil timbang di desktop maupun HP.

**Acuan.** [PRD](prd.md), [revisi R4](revisi.md), [alur operasional](workflows.md), [rekonsiliasi TASK-24](rencana-task-24.md), [standar UI](../../DESIGN.md), [keamanan](../architecture/security.md) dan [skenario QA](../quality/testing.md). Jika catatan lama berbeda dari tampilan, reproduksi di versi kerja sebelum mengubahnya. Contohnya, aplikasi sudah memakai Per RS dan Gabungan, sedangkan panduan lama masih menyebut Per PO.

## Arah produk

- Pakai akun `admin` yang ada sebagai Super Admin. Pertahankan tiga role, pemeriksaan akun aktif, pemisahan data RS dan batas harga di server, ekspor serta PDF. Jangan memperluas izin Gudang. Pembagian hak Admin Karyawan menunggu keputusan Pak Iwan.
- Pertahankan identitas visual, warna, tipografi, ikon dan komponen yang ada. Tata ulang urutan informasi, navigasi dan tindakan. Gunakan Laravel 13, Inertia 3, React 19, TypeScript dan Tailwind 3 tanpa dependensi baru.
- Rancang seluruh alur untuk desktop terlebih dahulu, termasuk Gudang. Uji layar 1440 px dan laptop 1024 px sebelum memeriksa tampilan responsif. Pertahankan fungsi utama pada HP.
- Setiap halaman menjawab tiga pertanyaan pengguna. Pekerjaan mana yang perlu saya kerjakan, apa yang sudah tersimpan, dan apa langkah berikutnya? Tampilkan satu tindakan utama berdasarkan status. Pisahkan navigasi daftar dari tindakan yang mengubah transaksi.
- Gunakan istilah yang sama di menu, judul, pencarian, tombol, PDF, dan pesan kesalahan. Pertahankan nomor PO RS, nomor internal, dan nomor nota sebagai identitas berbeda. Jangan menetapkan format baru.
- Kerjakan per alur. Sebelum implementasi tiap tahap, sketsakan kondisi normal, kosong, gagal dan belum tersimpan untuk desktop dan HP. Reproduksi masalah dengan tes yang relevan, lakukan perubahan terkecil, ulangi tes, dan periksa hasil render. Setiap tahap bisa ditinjau dan digabung sendiri ke `develop`.

## Susunan layar desktop

| Layar | Bagian atas | Area kerja dan tindakan |
|---|---|---|
| Beranda | Pekerjaan hari ini dan jumlah yang menunggu | Antrean dengan tindakan per baris, ringkasan keuangan, lalu rincian per RS dan grafik |
| Tinjau PO | RS, nomor, tanggal, peruntukan dan jumlah masalah | Bandingkan sumber asli dengan tabel koreksi. Sumber bisa diciutkan untuk memperlebar tabel. Tampilkan hasil pemisahan nota dekat tombol setuju |
| Belanja | Tanggal, pencarian, Per RS atau Gabungan dan jumlah PO terpilih | Sejajarkan Pesan, Cadangan dan Beli. Tampilkan asal PO serta jalan ke penerimaan atau timbang |
| Timbang | RS, nomor PO, status draf dan tanggal realisasi | Sejajarkan barang, satuan, PO, aktual dan selisih. Letakkan simpan draf dan tinjau dekat tabel. Tempatkan revisi dan pembatalan sebagai tindakan sekunder |
| Kontrak | RS, periode, sumber harga dan status | Bandingkan acuan pembelian, harga lama dan harga baru per baris. Beri ringkasan sebelum terbit |
| Nota dan invoice | RS, tanggal atau periode, status dan pencarian | Daftar dokumen, kelayakan, nominal, tindakan sesuai status dan tautan kembali ke sumber |

Pada HP, dahulukan identitas transaksi, status, angka yang sedang diedit dan tindakan utama. Pindahkan detail sekunder ke bagian yang bisa dibuka. Saat mengubah ukuran layar, pertahankan isian pengguna.

## Urutan dan ketergantungan

Mulai dari definisi status dan navigasi. Amankan timbang dan cetak sebagai perubahan transaksi pertama. Belanja dan kontrak dapat dikerjakan terpisah setelah istilah dan filter disepakati. Selesaikan angka dashboard setelah daftar tujuannya stabil. Pisahkan perubahan penyimpanan kerja antarpetugas agar tidak menahan perbaikan layar lain.

### 1. Navigasi dan arti angka · TASK-22, TASK-25

**Berkas utama** — `config/menu.php`, `NavigationMenuService.php`, `HandleInertiaRequests.php`, `AdminFlowTabs.tsx`, `ErpLayout.tsx`, `OrderIntakeController.php`, `SupplyOrderController.php` dan halaman daftar masing-masing.

- [ ] Catat kondisi awal tes dan reproduksi kegagalan percobaan ulang Gemini pada `OrderIntakeFlowTest` secara terisolasi. Bedakan masalah integrasi dari regresi UI. Periksa kembali alur ini di tahap 4.
- [ ] Tambahkan jalur langsung untuk Nota Harian, Pembelian & Penerimaan, Kartu Stok dan Pembelian Vendor bagi Admin di sidebar desktop dan menu HP. Periksa jalur Pemasok dan pengajuan akun. Tempatkan fungsi Gudang dalam satu kelompok yang bisa dibuka dari akun yang sama.
- [ ] Pertahankan lima tahap utama PO Masuk → Belanja → Timbang → Nota → Invoice. Hubungkan penerimaan dari Belanja bila stok perlu ditambah. Pesanan yang sudah cukup stok bisa langsung ditimbang.
- [ ] Samakan arti setiap angka dengan daftar setelah diklik. Bedakan PO baru hari ini dari seluruh PO yang perlu ditinjau, PO terjadwal dari yang masih perlu dibeli, nota hari ini dari arsip, dan nota belum ditagih dari jumlah invoice. Nyatakan tanggal atau bulan pada tempat angka ditampilkan.
- [ ] Ganti batas 50 PO dan 60 pesanan dengan paginasi. Uji 51 PO dan 61 pesanan. Semuanya bisa dicapai tanpa duplikasi dan tanpa kehilangan pencarian, tab atau urutan.
- [ ] Uji melalui `AdminFlowUxTest` dan `HospitalSupplyCycleTest`. Untuk PO kemarin dan hari ini, angka cocok dengan seluruh hasil filter tujuan. Tab aktif, tanggal, pencarian dan konteks RS tetap benar saat membuka detail lalu kembali. Gudang dan Customer tidak memperoleh menu atau izin Admin.

### 2. Timbang dan nota harian · TASK-18

**Berkas utama** — `SupplyOrders/Index.tsx`, `SupplyOrders/Show.tsx`, `SupplyOrderController.php`, `ptmas-nota.blade.php`.

- [ ] Pertahankan `tab=nota` atau `tab=timbang` saat mencari. Sediakan pilihan eksplisit untuk membuka arsip. Pencarian RS di nota hari ini tidak boleh mengembalikan pesanan yang belum terkirim atau nota kemarin.
- [ ] Sebelum terkirim, tampilkan **Lihat Draf Nota**. Sesudah finalisasi, tampilkan **Cetak Nota Final** dan bagikan versi tersimpan. Samakan label di daftar dan detail. Pertahankan Surat Jalan untuk Gudang. Beri peringatan bila koreksi belum disimpan.
- [ ] Bedakan hasil timbang tersimpan, jumlah belum diperiksa dan angka nol. Usulan awal untuk baris baru adalah kolom aktual kosong dengan aksi **Sesuai PO**. Jangan menghapus draf lama. Perlihatkan selisih, satuan, RS, peruntukan dan tanggal realisasi sebelum konfirmasi. Cegah pengiriman ganda dan penggunaan versi lama.
- [ ] Uji `SupplyOrderNotaAndInvoiceTest`, `NotaCategorySplitTest` dan dialog timbang di `tests/e2e/test_supply_layout.py`. Pada Rp40.000/kg, angka 1,03, 1,20 dan 1,40 kg menghasilkan Rp41.200, Rp48.000 dan Rp56.000. Draf 1,035 tetap tersimpan dan finalisasi meminta koreksi presisi. Stok kurang atau versi kedaluwarsa tidak memotong stok. Cocokkan angka akhir di detail, PDF dan invoice.

### 3. Belanja dan penerimaan · TASK-19

**Berkas utama** — `ShoppingList/Index.tsx`, `ShoppingListController.php`, `MaterialReceipts/`, `StockCards/`, `PtMasGudang.tsx`.

- [ ] Pertahankan urutan tanggal → RS → PO → barang. Tampilkan peruntukan, jumlah pesanan, cadangan, sisa beli dan pintasan timbang. Sediakan jalan langsung dari beranda Gudang dan akses pilihan PO tanpa menggulir ke dasar halaman.
- [ ] Dalam Gabungan, tampilkan asal RS, nomor PO dan peruntukan untuk setiap bagian. Gunakan perhitungan yang sama untuk layar, cetak dan TXT dengan pilihan PO yang sama. Jangan kurangi stok bebas sebelum cadangan dikonfirmasi atau menghitung alokasi dua kali.
- [ ] Uji `ShoppingListTest` dan `HospitalSupplyCycleTest`. Dua RS memesan SKU sama sebanyak 10 dan 5 kg, cadangan pertama 3 kg. Sisa beli 7 dan 5 kg harus sama dengan gabungan 12 kg. Keluarkan PO kedua dan pastikan hasil berubah menjadi 7 kg. Uji juga dua peruntukan pada RS yang sama serta satuan berbeda.

### 4. Kontrak, pemeriksaan dan revisi PO · TASK-15–17, TASK-20–21

**Berkas utama** — `PricePeriods/`, `OrderIntakes/`, `CustomerPortal/ReviewIntake.tsx`, `OrderRevision.tsx`, `OrderIntakeController.php`, `PricePeriodController.php`.

- [ ] Buka formulir draf harga dalam fokus. Dekatkan referensi beli minimum, maksimum, rata-rata dan tren bulan sebelumnya ke baris barang. Tampilkan sumber harga (khusus RS atau umum), masa berlaku, perubahan, barang tanpa harga dan jumlah barang sebelum terbit. Batasi referensi beli ke Admin.
- [ ] Pakai kembali pratinjau Excel/CSV. Tandai SKU ganda, satuan berbeda dan baris tanpa pasangan. Tambahkan filter **Belum Ada Harga**. Tunjukkan perbedaan nilai kosong dan Rp0. Selaraskan validasi manual dan impor sesudah keputusan mitra, tanpa diam-diam mengganti harga.
- [ ] Kelompokkan masalah PO yang harus ditinjau, beri jalan ke baris pertama yang bermasalah dan tunjukkan sumber asli saat mengoreksi. Bedakan tanggal dokumen, input, acuan kontrak dan kirim. Ringkas pembagian nota sebelum persetujuan PO campuran. Saat revisi, tampilkan periode asal dan dampak perubahan.
- [ ] Uji ulang percobaan kedua setelah AI gagal. Tunjukkan opsi isi manual dan pertahankan koreksi ketika ekstraksi gagal. Pisahkan perbaikan integrasi bila penyebabnya di luar UI.
- [ ] Uji `PricePeriodImportPreviewTest`, `PricePeriodTest`, `PoDateSeparationTest`, `NotaCategorySplitTest` dan `OrderRevisionTest`. Gunakan dua RS dengan harga berbeda untuk barang sama, lalu revisi setelah periode berganti. Harga transaksi asal tetap. Sawi tanpa jenis harus bisa ditandai untuk klarifikasi. Tidak ada persetujuan otomatis dari AI.

### 5. Dashboard, invoice dan pembayaran · TASK-23–24

**Berkas utama** — `PtMasAdmin.tsx`, `OwnerFinancialReportPanel.tsx`, `MarginAnalyticsService.php`, `MonthlyInvoices/`, `CustomerPortal/InvoicesIndex.tsx`.

- [ ] Letakkan antrean terlambat, prioritas hari ini dan tombol tinjau di atas grafik. Pisahkan periode laporan dari antrean operasional. Satukan kartu omzet berulang. Bedakan RS aktif, RS bertransaksi, omzet, estimasi HPP, laba kotor dalam rupiah dan margin dalam persen.
- [ ] Dari RS dan bulan yang dipilih, sediakan penelusuran ke penjualan, PO, nota, pembelian sumber dan koreksi. Tampilkan peringatan jika komponen biaya belum lengkap. Tumpuk pemilih komoditas dan judul grafik pada HP agar tidak bertabrakan.
- [ ] Perlihatkan nota siap ditagih dan alasan pengecualian per RS dan bulan realisasi. Tampilkan status draf, terbit, jatuh tempo, menunggu verifikasi bukti dan lunas sesuai data yang ada. Tandai selisih pembayaran dan tampilkan langkah berikutnya di Admin dan Portal RS. Unggahan bukti tidak otomatis melunasi invoice.
- [ ] Uji `AdminDashboardR4Test`, `OwnerAnalyticsFr08Test`, `MonthlyInvoiceFr07Test` dan `CustomerPortalIsolationTest`. Cocokkan jumlah dengan daftar, buka asal nominal, dan kembali tanpa kehilangan bulan atau RS. Draf tidak masuk tagihan dan satu nota tidak ditagih dua kali.

### 6. Backend draf dan serah terima antar-Admin · TASK-25

**Syarat mulai.** Tahap 1–5 lulus uji satu siklus dua RS hingga pembayaran, angka di daftar dan dokumen cocok, serta tidak ada masalah yang menghalangi transaksi atau membuka data di luar izin. Perbaikan paginasi masuk tahap 1 agar pekerjaan lama bisa ditemukan sejak awal.

**Berkas utama** — `OrderIntakeController.php`, `SupplyOrderController.php`, daftar dan detail PO, timbang dan revisi.

- [ ] Periksa skema, pencatatan aktivitas dan versi yang tersedia. Simpan koreksi barang, satuan, jumlah dan peruntukan saat Admin memilih **Simpan Draf Tinjauan**. Draf tidak menyetujui PO, membuat nota atau mengubah stok.
- [ ] Ambil identitas petugas dari sesi di server. Bedakan pengunggah, penyimpan terakhir dan pemberi persetujuan. Tampilkan waktu serta nama petugas berwenang pada daftar dan detail. Tangani konflik versi dengan memberi pilihan memuat data terbaru tanpa menghilangkan koreksi lokal secara diam-diam.
- [ ] Uji dua sesi Admin. Admin A menyimpan lalu menutup halaman. Admin B membuka draf dan melanjutkan. Penyimpanan dari versi lama ditolak, persetujuan hanya terjadi sekali, dan draf tidak dapat diakses Gudang atau RS. Hak Admin Karyawan tetap di luar lingkup.

## Pemeriksaan lintas tahap

- [ ] Pada 360, 390, 768, 1024 dan 1440 px, halaman tidak melebar atau menimpa kontrol. Di HP, tindakan tinjau, timbang dan cetak bisa ditemukan tanpa menggeser seluruh tabel. Tabel yang perlu digeser punya area fokus tersendiri. Uji Tab, Escape, fokus balik, label, pembacaan angka dan tombol saat menyimpan.
- [ ] Perbarui pengujian browser untuk label yang disepakati, termasuk **Tinjau Pesanan** serta tab **Per RS** dan **Gabungan**. Jangan melemahkan pemeriksaan lebar halaman. Simpan bukti sebelum dan sesudah dengan data sintetis.
- [ ] Periksa langsung tiga role. Gudang bebas dari harga beli dan margin di layar, respons, ekspor dan PDF. Customer hanya melihat data RS sendiri serta dokumen yang diizinkan. Pastikan akses ditolak di server juga.
- [ ] Jalankan tes fitur terkait per tahap, lalu `php vendor/bin/pint --dirty --format agent` untuk perubahan PHP, `npm run typecheck`, `npm run build`, `php artisan test --compact`, E2E dengan basis data uji terisolasi, `git diff --check` dan `graphify update .` setelah perubahan kode. Catat hasil aktual serta kegagalan yang masih ada. Patokan audit awal 416 dari 417 tes PHPUnit lulus.
- [ ] Uji satu siklus utuh dua RS dari PO sampai verifikasi pembayaran. Perbarui panduan alur, QA dan desain yang terdampak pada tahap implementasi. Tinjau per tahap sebelum lanjut. Rencana ini tidak mencakup deployment.

## Keputusan tim dan konfirmasi mitra

**Keputusan tim pada 25 Desember.** Identitas visual tetap. Tata ulang alur dan isi halaman dengan prioritas desktop untuk seluruh pekerjaan. HP tetap responsif. Kerjakan penyimpanan draf tinjauan dan pencatatan petugas pada tahap backend tersendiri setelah alur utama stabil.

**Untuk Pak Iwan sebelum mengubah aturan bisnis.** Pastikan kebijakan harga kosong atau nol, tanggal acuan PO terlambat, PO campuran, format nomor, izin harga Gudang, basis omzet, HPP, pajak dan periode invoice. Sambil menunggu, pertahankan perilaku transaksi yang berlaku dan beri label yang jujur atas estimasi.
