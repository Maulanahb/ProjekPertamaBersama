  # TASK-24 · Rekonsiliasi omzet, HPP, margin dan pajak

Rencana 24 Desember 2026 · R4 butir 10 · Acuan kode `5825c74` · [Kartu TASK-24](https://app.notion.com/p/43e6127f2bdf80e8b5eec567250065d6)

**Tujuan.** Admin bisa mencocokkan satu bulan transaksi per RS dengan hitungan mitra, menelusuri setiap selisih hingga dokumen sumber, dan memakai riwayat harga beli saat menyusun kontrak berikutnya.

**Batas kerja.** Pakai [PRD FR-01 dan FR-08](prd.md), [daftar revisi R4](revisi.md) dan [skenario QA](../quality/testing.md). Pertahankan alur Laravel, Inertia, React dan PHPUnit yang ada. Tidak perlu menambah dependensi atau tabel untuk tahap validasi. TASK-16 tetap terpisah.

## Keputusan yang perlu dibawa ke mitra

Minta contoh tersamarkan untuk satu bulan per RS yang diuji. Pertahankan kode penghubung PO, nota, pembelian, invoice, koreksi dan pembayaran. Sertakan stok awal beserta nilainya, biaya operasi dan lembar hitung pembanding. Hapus identitas pribadi dan nomor rekening. Simpan dokumen asli di luar repositori.

| Pertanyaan untuk mitra | Perlakuan selama menunggu jawaban |
|---|---|
| Kapan omzet diakui? Bagaimana nota draf, pengiriman akhir bulan dan koreksi setelah tutup bulan diperlakukan? | Uji perilaku sekarang. Pesanan terkirim masuk bulan realisasi, dengan jadwal sebagai cadangan data lama. Koreksi invoice final memperbarui bulan realisasi. Piutang mengikuti posisi pada akhir bulan. |
| Biaya apa yang masuk HPP? Bagaimana ongkir, susut, tenaga kerja dan biaya bersama dibagi? | Pertahankan estimasi rata-rata tertimbang bergerak saat barang keluar. Biaya bersama tetap di tingkat usaha. Cegah biaya masuk dua kali. |
| Apakah ada pajak di harga jual, pembelian atau invoice? Apa dasar, tarif, pembulatan dan contoh pencatatannya? | Tandai perlakuan pajak belum dikonfirmasi. Jangan mengasumsikan tarif, menyamakan pajak dengan koreksi, atau menampilkan pajak nol. |
| Apakah koreksi invoice perlu dibagi ke barang atau nota tertentu? | Hitung sekali per invoice pada RS pemiliknya. Barang dan nota tetap menunjukkan bruto. |

Catat jawaban, tanggal, pemberi persetujuan dan contoh angka di [revisi R4](revisi.md). Perbarui [PRD](prd.md) dan [alur kerja](workflows.md) sebelum mengubah rumus yang disepakati. Jika jawaban mengubah data historis atau membutuhkan skema pajak, tinjau dampaknya secara terpisah sebelum implementasi.

## Contoh pembanding sintetis

RS A memesan 1 kg. Timbangan 1,03 kg × Rp40.000/kg menghasilkan Rp41.200. Nota kedua 1,20 kg × Rp40.000/kg menghasilkan Rp48.000. Keduanya masuk satu invoice final dengan potongan Rp1.200. Untuk uji ini saja, biaya historis kedua baris Rp30.000/kg. RS B membeli 1 kg dengan harga kontrak berbeda dan biaya historis Rp30.000/kg.

| Lingkup | Bruto nota | Koreksi | Omzet terkoreksi | Estimasi HPP | Estimasi laba kotor | Margin kotor |
|---|---:|---:|---:|---:|---:|---:|
| RS A | Rp89.200 | −Rp1.200 | Rp88.000 | Rp66.900 | Rp21.100 | 23,98% |
| RS B | Rp45.000 | Rp0 | Rp45.000 | Rp30.000 | Rp15.000 | 33,33% |
| Usaha | Rp134.200 | −Rp1.200 | Rp133.000 | Rp96.900 | Rp36.100 | 27,14% |

Ongkir keluar Rp6.100 menghasilkan estimasi laba operasional usaha Rp30.000. Margin kotor usaha dihitung dari Rp36.100 ÷ Rp133.000. Pajak belum dimodelkan. Contoh ini menguji alur awal dan tidak menggantikan contoh mitra.

## Urutan kerja dan bukti

Helium xhigh mengerjakan satu paket per giliran dan menyerahkan perubahan, hasil tes serta selisih yang tersisa. Astra meninjau rumus, batas akses dan bukti sebelum melanjutkan. Gunakan cabang fitur dari `projek-pertama-bersama/develop`. Untuk setiap celah, buat uji yang mereproduksi masalah, jalankan, perbaiki seperlunya, lalu ulangi uji. Pertahankan tes yang sudah membuktikan perilaku benar.

### 1. Buktikan rekonsiliasi sebelum mengubah perhitungan

- [ ] Jalankan [OwnerAnalyticsFr08Test](../../tests/Feature/OwnerAnalyticsFr08Test.php) dan [AdminDashboardR4Test](../../tests/Feature/AdminDashboardR4Test.php). Tambahkan contoh dua RS di atas jika kombinasi itu belum tercakup. Cocokkan keluaran [MarginAnalyticsService::summary](../../app/Services/PtMas/MarginAnalyticsService.php) untuk `summary`, `ownerReport.business`, `ownerReport.by_hospital` dan `revenueByHospital`.
- [x] Cocokkan jumlah bruto nota dengan bruto barang untuk transaksi berbaris. Tambahkan koreksi sekali per invoice final saat beralih ke omzet RS. Pisahkan nota tanpa baris (`header_only_orders`) dan invoice yang periode/RS-nya tidak cocok atau koreksi periode tanpa nota terhubung (`invoice_discrepancies`) sebagai selisih untuk diperiksa. Jangan membagi koreksi secara otomatis.
- [ ] Uji PO Desember, realisasi Januari, pelunasan Februari, koreksi susulan, invoice draf, pesanan batal dan harga kontrak baru. Pastikan harga tersimpan dan HPP historis tetap. Periksa omzet, kas masuk dan piutang pada tanggal acuannya masing-masing.
- [ ] Hilangkan satu biaya RS A dalam data uji. Omzet tetap terlihat, HPP dan laba agregat terdampak serta persentase marginnya tidak tersedia. RS B tetap lengkap. Omzet nol tidak menghasilkan persentase.

### 2. Perjelas angka yang dilihat Admin

- [ ] Di [dashboard Admin](../../resources/js/Pages/Dashboards/PtMasAdmin.tsx) dan [laporan Owner](../../resources/js/Components/Analytics/OwnerFinancialReportPanel.tsx), bedakan laba kotor dalam rupiah dan margin kotor dalam persen. Kartu “Estimasi Margin” saat ini menonjolkan nilai `gross_profit`. Gunakan angka yang sudah dikirim layanan.
- [ ] Periksa pada HP dan laptop bahwa Admin dapat menelusuri RS → nota → PO → alokasi fisik atau fallback riwayat penerimaan umum layak per barang hingga tanggal realisasi RS (`purchase_sources`), melihat bruto, koreksi, selisih rekonsiliasi, biaya belum lengkap, dan status pajak. Pastikan Gudang dan Customer tidak menerima harga beli, HPP atau margin melalui respons maupun dokumen (sisi kode, tipe, dan PHPUnit lulus; verifikasi visual HP/laptop belum dijalankan).

### 3. Sediakan referensi harga bulan sebelumnya

- [ ] Di [periode harga](../../resources/js/Pages/PricePeriods/Index.tsx), pertahankan pembanding harga jual terbit per RS. Untuk setiap SKU yang dipilih Admin, gunakan bulan kalender sebelum tanggal mulai draf. Contoh draf Januari 2027 memakai pembelian 1–31 Desember 2026. Minta mitra memvalidasi acuan untuk periode khusus.
- [ ] Gunakan kembali riwayat pembelian terverifikasi dari analitik. Tampilkan tanggal, harga per satuan, minimum, maksimum dan rata-rata tertimbang berdasarkan kuantitas sebanding. Grafik ringkas dibatasi enam SKU. Pastikan SKU ketujuh juga bisa diperiksa. Hindari memuat seluruh dashboard untuk setiap barang.
- [ ] Di [PricePeriodTest](../../tests/Feature/PricePeriodTest.php), uji pergantian tahun, dua harga pada hari sama, konversi gram ke kg, satuan tidak kompatibel dan bulan kosong. Harga sebelum bulan acuan tidak boleh menjadi transaksi bulan itu. Membuka referensi tidak mengubah draf, kontrak terbit atau transaksi lama.

### 4. Validasi satu bulan per RS bersama mitra

- [ ] Isi satu baris per metrik dan RS. Gunakan selisih aplikasi dikurangi nilai mitra. Telusuri selisih hingga sumber dan sepakati pembulatan. Periksa juga total usaha setelah semua RS cocok.

| RS dan bulan | Metrik | Dokumen sumber | Nilai mitra | Nilai aplikasi | Selisih | Penyebab dan keputusan |
|---|---|---|---:|---:|---:|---|
| … | … | … | … | … | … | … |

- [ ] Setelah keputusan tercatat, tulis tes berdasarkan angka yang sudah disamarkan dan disetujui. Ubah hanya aturan yang berbeda. Sinkronkan [skenario QA](../quality/testing.md) dan ulangi rekonsiliasi.
- [ ] Setelah perubahan kode, jalankan `php vendor/bin/pint --dirty --format agent`, `npm run typecheck`, `npm run build`, `php vendor/bin/phpunit`, `git diff --check` dan `graphify update .`. Pada versi ini, Artisan meneruskan opsi `--no-interaction` ke PHPUnit yang menolaknya.

**Kriteria selesai.** Seluruh selisih dapat dijelaskan dan diterima mitra, aturan omzet, koreksi, HPP dan pajak tercatat, serta tes dan pemeriksaan tiga peran lulus. Selama contoh atau keputusan mitra belum ada, catat hasil teknis sebagai siap divalidasi dan biarkan TASK-24 terbuka.
