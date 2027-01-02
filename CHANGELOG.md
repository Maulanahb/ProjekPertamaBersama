# Riwayat perubahan PT MAS Supply

Tanggal rilis mengacu pada penggabungan kode. Versi PRD menandai revisi dokumen. Status pengujian lapangan dicatat terpisah oleh tim QA.

## Belum dirilis · 30 Desember 2026 (QA BUG-006..011 & R5 TASK-56 Satuan Pesanan)

- **QA BUG-V2-006, 007, 009, 011**: Menyeragamkan pemisah desimal titik/koma tunggal di Packing, mewajibkan konfirmasi selisih subtotal nota di UI & server sebelum finalisasi Packing (selaras dengan `Catat Pembelian`), membatasi nomor PO eksternal AI pada teks hanya untuk nomor tertulis eksplisit, dan menyelaraskan `Saran beli` ekspor TXT per PO dengan stok pilihan Packing.
- **R5 TASK-56 (Satuan Pesanan & Nominal Rupiah)**: Mempertahankan satuan sesuai kontrak (`ikat` tetap `ikat`, `kg` tetap `kg`, tanpa konversi otomatis), menahan pesanan nominal rupiah (`Rp10.000`/`10 ribu`) sebagai catatan nominal tanpa qty fisik agar tidak terbaca ribuan, serta mempertahankan dan menandai baris bersatuan tak dikenal (`satuan-X`), satuan kosong, atau qty `0`/negatif hingga diperbaiki sebelum persetujuan.

## Belum dirilis · 27 Desember 2026 (Alur 4 Tahap, Belanja & Packing, Riwayat Transaksi, Hardening)

- **Alur Operasional 4 Tahap & Tab Terpadu**: Menyatukan navigasi `Belanja & Packing`, `Nota Harian`, dan `Invoice Bulanan` (`NotaInvoiceTabs`), menyederhanakan tab Kelola Akun (`AccountTabs`), menghapus badge Gemini Vision di header `Pesanan RS`, serta menjadikan Nomor PO otomatis read-only.
- **Belanja & Packing Multi-Nota (`completePacking`)**: Menambahkan workspace satu halaman untuk mencatat pembelian multi-nota, pemisahan sisa stok vs susut, pratinjau nota live, alokasi penerimaan untuk multi-baris SKU sama dalam satu PO, serta konsistensi presisi desimal susut/stok.
- **Opsi Harga Khusus Kontrak Kosong & Riwayat Transaksi**: Mendukung pengisian harga jual khusus transaksi (atau simpan ke kontrak RS bulan berjalan) saat meninjau PO, halaman `Riwayat Transaksi` (`/transaction-history`) dengan filter tanggal SQL sebelum batas baris, serta defense-in-depth `role:admin` pada `POST /material-receipts/interpret`.

## Belum dirilis · R4 (TASK-17, TASK-19, TASK-22, TASK-23, TASK-24, TASK-27)

- **TASK-17 (Pemisahan Nota Peruntukan)**: Menyelaraskan pengelompokan kategori (`null:` / `category:<lower>`), ringkasan intake `Campuran (N)`, tampilan peruntukan di Portal RS/invoice/PDF, transaksi `lockForUpdate()` pada `submitIntake`/`destroyIntake`, penyimpanan `submitted_at`, eager-loading anti N+1 `supplyOrders.items`, serta middleware `active` pada rute `order-intakes`.
- **TASK-19 (Daftar Belanja Harian Per RS)**: Menyeragamkan kunci agregasi `date:sku_or_line:unit` dengan skala integer (`*1000`), mengelompokkan mode `Per RS` per tanggal -> RS -> PO -> item, rekonsiliasi state seleksi saat `rows` berubah, subtotal butuh/cadangan/beli, serta ekspor TXT mode `Per RS`.
- **TASK-27 (Pemisahan Tanggal PO)**: Menambahkan resolver terpusat di `OrderIntake` (`documentOrderDate`, `inputDate`, `effectiveOrderDate`), input opsional `document_order_date`, koreksi tanggal acuan harga beralasan khusus Admin beserta audit trail, serta tampilan 5 tanggal di Review PO, Portal RS, detail pesanan, dan kolom `Tgl PO` PDF invoice.
- **TASK-23 (Dashboard Admin & Pembanding Kontrak Per RS)**: Menambahkan strip operasional atas (PO Baru Hari Ini, Perlu Ditinjau, tautan pesanan/nota), antrean 10 PO prioritas, metrik RS Aktif vs RS Bertransaksi, serta pembanding harga kontrak terisolasi per RS (`Kontrak RS`, `Fallback Umum`, `Harga Umum`, `Belum Ada Kontrak`) tanpa mengubah omzet/HPP/margin historis.

## Belum dirilis · TASK-18

- Penyimpanan memeriksa versi PO. Koreksi memerlukan bukti stok keluar per bahan yang sudah dikirim. Draf mendukung tiga angka desimal, sedangkan finalisasi dan koreksi mengikuti dua desimal saldo stok.
- Admin dan Gudang meninjau jumlah aktual dan selisih dari PO sebelum mengonfirmasi pengiriman. Server menolak finalisasi tanpa konfirmasi atau jika ada barang yang belum dipetakan.
- Draf timbang mempertahankan nilai PO dan saldo stok. Admin dapat membandingkan estimasi PO dan tagihan final dengan harga kontrak yang sama.

## 23 Desember 2026 · Dokumentasi R4

- [PRD v1.7](docs/product/prd.md) dan [daftar revisi](docs/product/revisi.md) memetakan 12 butir diskusi mitra ke tiket TASK-14–TASK-28. Format nomor, aturan PO campuran dan akses harga masih menunggu keputusan.
- [Panduan operasional](docs/product/workflows.md) menjelaskan pilihan harga per RS, perbedaan tanggal PO dan pengiriman, serta penanganan selisih timbang. [Skenario QA](docs/quality/testing.md) mencakup rekonsiliasi stok, PDF dan invoice.
- [Arsitektur](docs/architecture/overview.md), [skema data](docs/architecture/database.md), [setup](docs/development/setup.md) dan [kesiapan rilis](docs/operations/readiness.md) diselaraskan dengan kode yang dirilis pada 22 Desember.

## 22 Desember 2026 · Aplikasi dan lingkungan demo

### Pesanan, harga dan nota

- [PR #12](https://github.com/Maulanahb/ProjekPertamaBersama/pull/12) menambahkan periode harga per RS, ekspor daftar harga, penyesuaian jumlah kirim di atas atau di bawah PO sesuai stok, dan laporan pengiriman.
- [PR #18](https://github.com/Maulanahb/ProjekPertamaBersama/pull/18) memisahkan urutan nomor PO dan nota per bulan untuk RS berkode. Admin dapat mencatat satu peruntukan per pesanan. Jadwal kirim diisi manual.

### Ekstraksi dan deployment

- [PR #14](https://github.com/Maulanahb/ProjekPertamaBersama/pull/14) dan [#15](https://github.com/Maulanahb/ProjekPertamaBersama/pull/15) menambahkan OrcaRouter sebagai cadangan Gemini untuk teks dan gambar PO apabila dikonfigurasi. PDF biner tidak dialihkan.
- [PR #16](https://github.com/Maulanahb/ProjekPertamaBersama/pull/16) dan [#17](https://github.com/Maulanahb/ProjekPertamaBersama/pull/17) mengarahkan pemeriksaan HTTPS saat deploy melalui Nginx lokal. Akses domain publik tetap perlu diuji terpisah.
- [PR #19](https://github.com/Maulanahb/ProjekPertamaBersama/pull/19) menambahkan data contoh Hermina. Deploy otomatis menjalankan seeder sekali di `develop` selama berkas penanda tetap ada.
- [PR #13](https://github.com/Maulanahb/ProjekPertamaBersama/pull/13) membawa perubahan `develop` ke `main`. Deployment [develop · 0050474](https://github.com/Maulanahb/ProjekPertamaBersama/actions/runs/51098543285) dan [main · bc06a54](https://github.com/Maulanahb/ProjekPertamaBersama/actions/runs/51101403291) berhasil dengan isi kode yang sama. Validasi produksi resmi tetap terpisah.
