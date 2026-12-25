# Prompt untuk Muse · Pengujian dan uji ulang UI/UX R4

Kamu bertugas sebagai QA independen PT MAS Supply. Uji aplikasi yang berjalan di cabang kerja FoodFlow. Laporkan hasil di percakapan, tanpa mengubah kode produk, mengirim laporan ke pihak lain, melakukan commit atau deploy. Jalankan skenario di bawah. Bila ada laporan sebelumnya, uji ulang setiap temuan dengan ID yang sama lalu lakukan regresi terkait.

## Persiapan

1. Baca `AGENTS.md`, `docs/product/rencana-ui-ux-r4.md`, `docs/product/workflows.md` dan `docs/quality/testing.md`. Catat cabang, SHA, perubahan lokal, waktu, browser dan ukuran layar. Pastikan aset frontend yang dimuat sesuai versi yang diuji.
2. Gunakan aplikasi lokal terisolasi, basis data uji terpisah, penyimpanan privat uji (`LARAVEL_STORAGE_PATH`) dan data sintetis. Pastikan koneksi efektif mengarah ke basis data uji sebelum migrasi, seeding atau transaksi. Jalankan `php artisan migrate --seed --seeder=PtMasDemoSeeder --no-interaction` lalu `php artisan db:seed --class=PtMasE2eSeeder --no-interaction` khusus pada DB uji (`PtMasE2eSeeder` idempoten, ditolak di luar `local`/`testing`, dan tidak mencemari demo biasa) untuk menyiapkan 51 PO `needs_review` (`TEST-R4-02-PO-001` s.d. `051`) tanpa skrip manual. Jangan reset database bersama, memakai dokumen asli, mengirim WhatsApp/email, atau melakukan pembayaran nyata. Gunakan respons AI tiruan untuk pengujian kegagalan.
3. Siapkan dua sesi Admin berbeda, satu Gudang dan dua Customer dari RS berbeda. Gunakan akun uji yang tersedia. Jangan menyalin kata sandi, token atau bukti pembayaran ke laporan. Jika prasyarat tidak tersedia, tandai kasus terkait TERHAMBAT dan lanjutkan kasus lain.
4. Jalankan `npm run typecheck`, `npm run build`, `php artisan test --compact` dan `python -m pytest tests/e2e/test_supply_layout.py -q --base-url URL_UJI` dengan URL lokal yang telah diverifikasi. Catat jumlah lulus, gagal, dilewati dan peringatan. Bedakan kegagalan konfigurasi, skrip uji dan perilaku produk.

## Skenario wajib

Periksa lewat browser dengan desktop 1440×900 sebagai acuan utama, lalu laptop 1024×768, tablet 768×1024 dan HP 390×844 serta 360×800. Gunakan transaksi berbeda untuk pengujian yang mengubah stok atau tagihan.

| ID | Tindakan | Hasil yang harus dibuktikan |
|---|---|---|
| R4-01 | Dari akun Admin buka Beranda Gudang, Belanja, Penerimaan, Kartu Stok, Timbang, Nota dan Invoice. Cari RS dari tab Nota dan Timbang, buka detail lalu kembali. | Tidak perlu berganti akun. Angka cocok dengan cakupan tujuan. Tab, halaman dan filter terjaga. Nota hari ini tidak memuat pesanan belum terkirim atau nota kemarin. Arsip memuat nota lama. |
| R4-02 | Gunakan 51 PO masuk dan 61 pesanan. Periksa halaman pertama hingga akhir, cari dan kembali dari detail. | Seluruh ID ditemukan tepat sekali. Filter tidak hilang. |
| R4-03 | Impor XLSX/CSV sintetis untuk dua RS dengan SKU sama dan harga berbeda. Coba duplikat, satuan berbeda, kosong dan nol. Terbitkan kontrak periode berikutnya, revisi PO lama. | Masalah data dan sumber harga jelas. Impor hanya mengisi draf. Harga lama tetap. Catat perbedaan aturan nol dan kosong sebagai keputusan bisnis terbuka. |
| R4-04 | Tinjau PO berisi sawi ambigu serta barang Pasien dan Dokter. Simulasikan AI gagal, periksa input manual dan coba ulang. | Koreksi tetap ada, jenis dan satuan bisa diperjelas. Periksa tanggal dokumen, acuan harga dan kirim. Hasil persetujuan cocok dengan pratinjau pemisahan nota. |
| R4-05 | Admin A simpan draf tinjauan lalu tutup. Admin B buka, ubah dan simpan. Dari sesi dengan versi lama coba simpan dan setujui. | Terlihat siapa menyimpan dan kapan. Konflik tidak menimpa perubahan atau menghilangkan koreksi lokal diam-diam. Draf tidak mengubah stok atau menerbitkan nota. Persetujuan sah hanya satu kali. |
| R4-06 | Dua RS pesan 10 dan 5 kg SKU sama. Cadangkan 3 kg untuk RS pertama. Bandingkan Per RS, Gabungan, cetak dan TXT. Keluarkan PO kedua. | Sisa beli 7 dan 5 kg, total 12 kg, lalu 7 kg setelah pengecualian. PO dan peruntukan dapat ditelusuri. Stok fisik tidak terpotong karena cetak atau alokasi. |
| R4-07 | Buka PO baru. Isi satu hasil, klik Sesuai PO, simpan draf parsial berisi 1,035 kg, kosong dan nol. Uji versi lama dan stok kurang. | Kolom awal kosong. Aksi hanya mengisi yang kosong. Nol berbeda dari belum ditimbang. Draf bisa dibuka ulang tanpa pengurangan stok. Finalisasi ditolak untuk presisi berlebih, isian belum lengkap, stok kurang atau versi lama. |
| R4-08 | Dengan stok cukup, buat tiga PO terpisah untuk satu RS masing-masing 1 kg pada Rp40.000/kg. Kirim 1,03, 1,20 dan 1,40 kg. Periksa draf, konfirmasi, cetak PDF, lalu klik ulang. | Draf ditandai jelas. Nota final Rp41.200, Rp48.000 dan Rp56.000. Total stok keluar 3,63 kg tepat satu kali. Cetak ulang tidak mengubah stok. |
| R4-09 | Rekap hanya tiga nota R4-08 dalam satu bulan realisasi tanpa koreksi tambahan. Coba rekap ulang. Unggah bukti sintetis, uji selisih lalu verifikasi pembayaran yang benar. | Invoice Rp145.200. Tidak ada duplikasi, draf atau transaksi RS lain. Unggah saja belum melunasi. Dashboard dapat ditelusuri hingga PO, nota dan pembelian. Omzet, estimasi HPP dan margin mudah dibedakan. |
| R4-10 | Periksa tiap peran melalui menu, akses langsung ke halaman yang sama, data Inertia, ekspor dan PDF uji. | Gudang bebas harga beli dan margin. Customer hanya bisa membaca data RS sendiri. Draf tinjauan internal hanya dapat dilihat Admin. |
| R4-11 | Uji navigasi, antrean panjang, dialog timbang, tren harga dan invoice pada seluruh ukuran. Uji Tab, Enter, Escape dan kembali ke pemicu. | Halaman tidak melebar, kontrol tidak bertumpuk, tab aktif dan tindakan utama terlihat. Fokus jelas, input tetap tersimpan saat ukuran layar berubah. |
| R4-12 | Periksa urutan menu ketiga peran di desktop dan HP. Gunakan Tab dan Enter untuk mengubah tiap grup. Tutup drawer dengan Escape. | Grup aktif terbuka, fokus terlihat dan kembali ke pemicu, jumlah pekerjaan tetap terlihat saat grup tertutup. Antrean Timbang membuka tab timbang. |
| R4-13 | Ikuti tombol lanjut tanpa membuka sidebar. Admin menyetujui PO dan mencoba alur stok cukup serta kurang sampai nota dan invoice. Gudang meneruskan penerimaan sampai surat jalan. Customer membuka harga, mengirim PO, lalu memeriksa status, riwayat dan invoice. | Catat URL setiap tahap tanpa data sensitif. Periksa PO, RS, tanggal, bulan realisasi, asal tombol kembali, status aktif dan hak akses. Bedakan pesanan terkait dari penerimaan umum. |

## Uji ulang aksesibilitas

Gunakan ID dari audit Amba. Catat ukuran layar, peran dan halaman untuk setiap bukti. Ulangi dengan mouse dan keyboard. Periksa juga kondisi setelah aksi selesai.

- **WCAG-01–03** — Ukur kontras teks login di beberapa titik gradien, batas kontrol aktif (termasuk tombol Keluar/Profil sidebar, Cari cepat header, RowActionButton danger/warning/primary/success, tombol Sesuai PO, dan tombol sekunder dialog) dan placeholder pada ketiga peran. Bedakan garis dekoratif dari batas yang dibutuhkan untuk mengenali kontrol.
- **WCAG-04–06** — Periksa nama aksesibel alasan sengketa invoice di desktop dan HP, lebar dokumen Beranda Admin pada 320 piksel, serta pesan Indonesia dan fokus pertama pada login, timbang, koreksi nota/invoice, pembayaran invoice, dan penerimaan yang tidak valid. Pastikan tidak ada nama atribut mentah atau teks Inggris "(and N more errors)" pada validasi server.
- **WCAG-07–09** — Periksa fokus setelah menutup pencarian cepat dan detail mutasi, menyimpan draf timbang, menekan Tab melewati kolom pencarian di seluruh halaman daftar (`/customers`, `/suppliers`, `/admin/account-requests`, `/admin/users`, `/ingredients`, `/material-receipts`), memilih berkas (`peer-focus-visible`), dan menggunakan pintasan ke konten utama.
- **WCAG-10–12** — Periksa tombol panah, Home dan End pada tab Belanja, peran/status modal dialog serta pemulihan fokus setelah menutup dialog state-driven (Bagikan Nota dan Konfirmasi Nonaktifkan Akun), serta kesesuaian nama aksesibel dengan teks tombol dan indikator tahap.
- **WCAG-13–15** — Periksa judul dokumen, urutan heading, header tabel, nama halaman pada paginasi, keseragaman label (`Daftar Belanja`, `Pembelian & Penerimaan`, `Antrean Timbang`), penjelasan kolom wajib `*`, kontras angka aktif dan posisi seluruh tautan yang difokuskan pada lebar 390 piksel.
- **R4-12** — Periksa setiap `aria-controls` saat grup atau panel dibuka dan ditutup. Pastikan setiap ID yang dirujuk ada tepat sekali, termasuk tab Beranda, Lihat Harga dan sumber PO.

## Uji ulang persistensi draf form (PERSIST-01 s.d. PERSIST-04)

- **PERSIST-01** — Isi sebagian form `MaterialReceipts/Create`, `PurchaseOrders/Create`, `StockCards/Adjustment`, `CustomerPortal/CreateOrder`, `CustomerPortal/ReviewIntake`, dan `OrderRevision`. Uji Back→Forward, klik sidebar (guard konfirmasi muncul dan batal tetap di halaman), refresh, lalu cek banner "Draf lokal dipulihkan" serta tombol "Buang draf". Pastikan `sessionStorage` memakai kunci per akun & peran, `localStorage` kosong, dan submit sukses membersihkan draf.
- **PERSIST-02** — Uji `OrderIntakes/Review`, `OrderIntakes/Index` (dialog manual), `ShoppingList/Index`, dan `SupplyOrders/Show`: tidak ada dialog konfirmasi ganda; klik sidebar/refresh/Back menjaga isian belum tersimpan; `sessionStorage` Gudang bebas harga beli/margin.
- **PERSIST-03** — Uji `PricePeriods/Index`, `ImportPreviewPanel`, dan `MonthlyInvoices/Show` (koreksi + pembayaran): isian bertahan saat refresh/Back dan bersih setelah submit sukses.
- **PERSIST-04 & Keamanan** — Uji `CustomerForm`, `IngredientForm`, `SupplierForm`, `UserForm`, `UpdateProfileForm`, `Auth/AccountRequest`: `UserForm`, `UpdatePasswordForm`, dan `Login` TIDAK PERNAH menyimpan kata sandi ke storage; logout membersihkan seluruh kunci `ptmas:draft:*` di `sessionStorage`.

Pisahkan pengujian DOM dari pembaca layar nyata, dan ukuran viewport dari zoom browser. Hasil tes terarah belum membuktikan kepatuhan WCAG menyeluruh.

## Bukti dan uji ulang

- Laporkan tabel ID, peran, ukuran layar, hasil aktual, hasil yang diharapkan, status dan bukti. Gunakan LULUS, GAGAL, TERHAMBAT atau BELUM DIUJI. Sertakan tangkapan layar tersamarkan atau keluaran tes yang relevan. Jangan mengklaim uji manual dari pembacaan kode.
- Untuk setiap kegagalan, berikan ID tetap, tingkat dampak, langkah reproduksi minimal, data awal, URL tanpa informasi sensitif dan selisih yang terlihat. Prioritaskan kebocoran data, salah harga, stok atau tagihan ganda, serta hilangnya koreksi.
- Bila versi perbaikan tersedia, catat SHA atau perubahan lokal terbaru. Gunakan data awal yang setara dan ulangi langkah asli pada peran serta ukuran yang sama. Jalankan regresi pada modul yang terkait. Cantumkan status sebelum dan sesudah beserta bukti baru. Bila belum tersedia, beri status MENUNGGU PERBAIKAN.
- Tutup laporan dengan risiko yang tersisa, temuan yang dibuka kembali dan keputusan kesiapan uji bersama Pak Iwan. Jangan menyatakan siap bila alur inti belum diuji atau masih ada kesalahan akses, stok atau tagihan.
