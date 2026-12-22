# Laporan revisi PT MAS Supply

## R4 · Diskusi mitra 22 Desember 2026

Pembaruan 23 Desember untuk TASK-14. Tabel ini membandingkan kebutuhan dengan kode `0050474`. Nomor baris mengikuti urutan diskusi, bukan jadwal rilis. Lihat [PRD v1.7](prd.md), [skenario uji](../quality/testing.md) dan [changelog](../../CHANGELOG.md).

| R4 | Tiket | Yang tersedia | Tindak lanjut |
|---|---|---|---|
| 01 · Kontrak | TASK-15 | Periode per RS dan daftar umum, harga transaksi tersimpan | Putuskan aturan harga kosong, jeda dan penambahan barang setelah terbit. Uji dua RS dengan SKU sama. |
| 02 · Excel | TASK-16 | Pratinjau XLSX/CSV untuk draf harga per pelanggan, pencocokan SKU dan koreksi | Uji contoh tersamarkan dari mitra, termasuk lembar berbeda dan baris ambigu. |
| 03 · Peruntukan | TASK-17 | Admin mengisi satu peruntukan per pesanan | Uji nota terpisah untuk pasien, dokter dan karyawan. Konfirmasi penanganan satu PO campuran. |
| 04 · Timbangan | TASK-18 | Nilai akhir memakai jumlah terkirim dan harga kontrak tersimpan | Periksa angka bawaan sebelum final, selisih stok, koreksi, PDF dan invoice melalui UAT-26. |
| 05 · Belanja | TASK-19 | Filter tanggal kirim, Gabungan dan Per PO | Validasi tampilan per RS, rincian pesanan dan status masuk bersama Gudang. |
| 06 · Revisi | TASK-20 | Harga baris lama dan referensi periode asal dipertahankan | Uji perubahan jumlah, tambahan dan pembatalan setelah pergantian bulan. |
| 07 · Nomor | TASK-21 | Kode unik pada master pelanggan, urutan bulanan per kode RS, nomor eksternal terpisah | Sepakati format dan tanggal acuan. Uji pergantian bulan dan penerbitan serentak. |
| 08 · Akses | TASK-22 | Admin mengelola harga jual | Konfirmasi hak lihat dan ubah. Pertahankan kerahasiaan harga beli dan margin dari Gudang serta isolasi antar-RS. |
| 09 · Dashboard | TASK-23 | Omzet per RS dan penelusuran dokumen | Definisikan jumlah RS, prioritaskan PO baru dan bedakan pembanding harga per kontrak. |
| 10 · HPP | TASK-24 | Estimasi HPP dan biaya operasional terpisah | Cocokkan dengan satu contoh bulan dari mitra. Konfirmasi pajak, komponen biaya dan dasar omzet. |
| 11 · Navigasi | TASK-25 | Menu operasional per peran | Simulasikan pergantian Admin dari review PO sampai invoice. Catat risiko proses ganda. |
| 12 · Uji coba | TASK-26 | Deploy demo berhasil pada kedua cabang | Pastikan pemisahan data, lalu uji tiga peran, invoice dan verifikasi pembayaran dengan data sintetis. |

Dua pemeriksaan tambahan mencakup tanggal dokumen yang berbeda dari tanggal input (TASK-27) serta format PO dan barang ambigu (TASK-28). Minta contoh PO, kontrak, nota, daftar belanja, invoice dan perhitungan yang sudah disamarkan. Catat keputusan mitra beserta tanggalnya sebelum mengubah aturan.

## FR-01 · Periode harga jual

Masukan 20 Desember 2026. Menu Harga Jual sudah tersedia. Penyempurnaan tampilan periode dan laporan PDF masih tercatat sebagai usulan.

| Bagian | Usulan revisi | Kriteria pemeriksaan |
| --- | --- | --- |
| Navigasi Admin | Menu Harga Jual membuka periode. Pintasan dashboard tetap tersedia. | Admin dapat membuka periode langsung dari navigasi utama. |
| Kelola periode | Tonjolkan periode aktif, rentang berlaku dan status publikasi. Beri penanda harga berubah dan barang yang belum memiliki harga. | Admin dapat menemukan barang yang perlu diperiksa sebelum menerbitkan harga. |
| Laporan PDF | Perjelas identitas PT MAS, periode, hierarki judul, satuan dan harga. Ratakan angka ke kanan dan ulangi kepala tabel di setiap halaman. | Laporan beberapa halaman tetap terbaca saat dicetak dan tidak memuat harga beli. |
