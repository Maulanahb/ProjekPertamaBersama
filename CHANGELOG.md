# Riwayat perubahan PT MAS Supply

Tanggal rilis mengacu pada penggabungan kode. Versi PRD menandai revisi dokumen. Status pengujian lapangan dicatat terpisah oleh tim QA.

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
