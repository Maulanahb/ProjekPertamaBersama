# Laporan revisi PT MAS Supply

## R4 · Diskusi mitra 22 Desember 2026

Pembaruan 23 Desember untuk TASK-14. Tabel ini membandingkan kebutuhan dengan kode `0050474`. Nomor baris mengikuti urutan diskusi, bukan jadwal rilis. Lihat [PRD v1.7](prd.md), [skenario uji](../quality/testing.md) dan [changelog](../../CHANGELOG.md).

| R4 | Tiket | Yang tersedia | Tindak lanjut |
|---|---|---|---|
| 01 · Kontrak | TASK-15 | Periode per RS dan daftar umum, harga transaksi tersimpan | Putuskan aturan harga kosong, jeda dan penambahan barang setelah terbit. Uji dua RS dengan SKU sama. |
| 02 · Excel | TASK-16 | Pratinjau XLSX/CSV untuk draf harga per pelanggan, pencocokan SKU dan koreksi | Uji contoh tersamarkan dari mitra, termasuk lembar berbeda dan baris ambigu. |
| 03 · Peruntukan | TASK-17 | Pemisahan peruntukan per baris (`Pasien`, `Dokter`, `Karyawan`, custom, kosong) memecah otomatis 1 PO campuran menjadi beberapa `SupplyOrder` & nota terpisah saat disetujui (ringkasan intake `Campuran (N)`), tampil di Portal RS, daftar/detail invoice, serta PDF | Konfirmasi mitra atas kebijakan akhir 1 PO campuran vs PO terpisah |
| 04 · Timbangan | TASK-18 | Nilai akhir memakai jumlah terkirim dan harga kontrak tersimpan | Periksa angka bawaan sebelum final, selisih stok, koreksi, PDF dan invoice melalui UAT-26. |
| 05 · Belanja | TASK-19 | Mode `Per RS` (dikelompokkan tanggal -> RS -> PO -> item), `Gabungan`, dan `Per PO` memakai kunci agregasi seragam `date:sku_or_line:unit` berbasis skala integer miligram/mililiter, rekonsiliasi seleksi, subtotal butuh/cadangan/beli, dan ekspor TXT per RS | Validasi alur penyortiran fisik di layar bersama Gudang |
| 06 · Revisi | TASK-20 | Harga baris lama dan referensi periode asal dipertahankan | Uji perubahan jumlah, tambahan dan pembatalan setelah pergantian bulan. |
| 07 · Nomor | TASK-21 | Kode unik pada master pelanggan, urutan bulanan per kode RS, nomor eksternal terpisah | Sepakati format dan tanggal acuan. Uji pergantian bulan dan penerbitan serentak. |
| 08 · Akses | TASK-22 | Admin menjalankan fungsi Gudang, mengelola harga dan memasukkan nota belanja. Gudang hanya membaca harga jual pada detail PO | Uji akses kedua peran. Pertahankan kerahasiaan harga beli dan margin dari Gudang serta isolasi antar-RS. |
| 09 · Dashboard | TASK-23 | Strip operasional atas (PO Baru Hari Ini, Perlu Ditinjau, tautan pesanan/nota), antrean 10 PO prioritas, kartu RS Aktif vs RS Bertransaksi, dan pembanding harga kontrak per RS dengan badge sumber (`Kontrak RS`, `Fallback Umum`, `Harga Umum`, `Belum Ada Kontrak`) | Validasi bersama Admin atas prioritas antrean harian dan ambang risiko |
| 10 · HPP | TASK-24 | Rekonsiliasi omzet, koreksi invoice final, estimasi HPP dan biaya operasional terpisah terverifikasi pada pengujian otomatis; selisih invoice final (`period_mismatch`, `customer_mismatch`, `period_and_customer_mismatch`, `unlinked_period_invoice`) dan nota tanpa rincian barang dipisahkan di laporan Owner beserta tautan dokumen; drill-down RS menampilkan fallback riwayat penerimaan umum layak per barang hingga tanggal realisasi RS saat alokasi fisik kosong; label laba kotor (Rp) dan margin kotor (%) dipisahkan dengan pemberitahuan pajak belum diperhitungkan; referensi baca-saja harga beli bulan sebelumnya khusus Admin (`GET /admin/price-periods/purchase-reference`) memuat tren harian per SKU dan penanda multi-harga | Tahap 4 terbuka: validasi satu contoh bulan tersamarkan per RS bersama mitra dan konfirmasi perlakuan pajak, komponen biaya, serta dasar omzet |
| 11 · Navigasi | TASK-25 | Menu operasional 4 tahap per peran, tab terpadu Belanja & Packing / Nota Harian / Invoice Bulanan (`NotaInvoiceTabs`), pratinjau nota live, tab Kelola Akun, Riwayat Transaksi terpadu, dan Nomor PO otomatis read-only | Simulasikan pergantian Admin dari review PO sampai invoice. Catat risiko proses ganda. |
| 12 · Uji coba | TASK-26 | Deploy demo berhasil pada kedua cabang | Pastikan pemisahan data, lalu uji tiga peran, invoice dan verifikasi pembayaran dengan data sintetis. |

Dua pemeriksaan tambahan mencakup tanggal dokumen yang berbeda dari tanggal input (TASK-27 — resolver terpusat `OrderIntake::effectiveOrderDate()`, input opsional `document_order_date`, dan koreksi tanggal beralasan khusus Admin beserta jejak audit, sambil menunggu konfirmasi kebijakan final mitra atas PO terlambat input) serta format PO dan barang ambigu (TASK-28). Minta contoh PO, kontrak, nota, daftar belanja, invoice dan perhitungan yang sudah disamarkan. Catat keputusan mitra beserta tanggalnya sebelum mengubah aturan.

## FR-01 · Periode harga jual

Masukan 20 Desember 2026. Menu Harga Jual sudah tersedia. Penyempurnaan tampilan periode dan laporan PDF masih tercatat sebagai usulan.

| Bagian | Usulan revisi | Kriteria pemeriksaan |
| --- | --- | --- |
| Navigasi Admin | Menu Harga Jual membuka periode. Pintasan dashboard tetap tersedia. | Admin dapat membuka periode langsung dari navigasi utama. |
| Kelola periode | Tonjolkan periode aktif, rentang berlaku dan status publikasi. Beri penanda harga berubah dan barang yang belum memiliki harga. | Admin dapat menemukan barang yang perlu diperiksa sebelum menerbitkan harga. |
| Laporan PDF | Perjelas identitas PT MAS, periode, hierarki judul, satuan dan harga. Ratakan angka ke kanan dan ulangi kepala tabel di setiap halaman. | Laporan beberapa halaman tetap terbaca saat dicetak dan tidak memuat harga beli. |
