# Kesiapan produksi PT MAS Supply (FoodFlow Vol 2)

**Infrastruktur/server dan domain resmi produksi PT MAS Supply belum ditetapkan.** Daftar ini memuat persyaratan penerimaan lingkungan. Setiap butir perlu bukti verifikasi sebelum layanan dibuka untuk pengguna.

## Infrastruktur dan runtime

- [ ] Tentukan penanggung jawab layanan, lokasi data, lingkungan uji terpisah, kapasitas awal, akses administrasi terbatas, dan prosedur penanganan insiden.
- [ ] Sediakan PHP 8.4 untuk proses web dan CLI, Composer, penggerak `pdo_pgsql`, ekstensi `mbstring`, `fileinfo`, `zip`, XML dan SimpleXML. Aktifkan **OPcache** produksi (`opcache.enable=1`, `opcache.validate_timestamps=0`, `opcache.memory_consumption=128`, `opcache.max_accelerated_files=20000`). Jalankan `composer install --no-dev --optimize-autoloader` serta `composer check-platform-reqs --no-dev` pada artefak rilis, lalu jalankan `php artisan optimize` (config, route, view, event cache) setiap rilis. Uji pembacaan XLSX dan pembuatan PDF.
- [ ] Siapkan PostgreSQL 16+ dengan akun aplikasi berizin terbatas. Periksa koneksi terenkripsi, ruang penyimpanan, indeks, migrasi serta penguncian transaksi serentak di lingkungan uji.
- [ ] Bangun aset dengan `npm ci`, `npm run typecheck` dan `npm run build` dari berkas pengunci dependensi. Pastikan manifest dan aset Vite dari versi yang sama tersedia di server.
- [ ] Arahkan akar situs hanya ke `public/`. Batasi hak tulis proses aplikasi pada direktori yang diperlukan seperti `storage/` dan `bootstrap/cache/`. Pastikan berkas konfigurasi, kode dan log tidak dapat diunduh publik.
- [ ] Setelah domain disetujui, siapkan DNS, sertifikat HTTPS/TLS beserta pembaruan otomatis, pengalihan HTTP, dan dukungan HTTPS untuk subdomain yang tercakup HSTS. Tentukan alamat proksi tepercaya secara eksplisit.
- [ ] Sinkronkan waktu sistem untuk verifikasi TOTP dan jadwal. Periksa zona waktu aplikasi, batas bulan penagihan dan tanggal pengiriman.

## Konfigurasi lingkungan

Simpan nilai rahasia pada pengelola rahasia atau konfigurasi server yang aksesnya dibatasi. Jangan menyalin nilai produksi ke repositori, log, rekaman pengujian atau variabel berawalan `VITE_`.

| Kelompok | Pemeriksaan |
| --- | --- |
| Aplikasi | `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` sesuai domain HTTPS resmi, `APP_KEY` unik dan dicadangkan secara aman. Tetapkan `TRUSTED_PROXIES` sesuai topologi jaringan. |
| Basis data | `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` dan `DB_PASSWORD` tersedia bagi proses web, antrean dan penjadwal. |
| Sesi dan cache | Gunakan `SESSION_DRIVER=database` untuk pencabutan sesi terpusat, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true` dan `SESSION_SAME_SITE=lax`. Tetapkan `CACHE_STORE` bersama untuk pembatasan permintaan, TOTP dan kunci penjadwal. |
| Berkas | `FILESYSTEM_DISK=local` menggunakan penyimpanan privat. Pastikan proses web, pekerja dan penjadwal mengakses berkas yang sama jika berjalan pada mesin berbeda. |
| Antrean | Siapkan `QUEUE_CONNECTION=database` atau koneksi persisten yang sudah diuji. Untuk antrean basis data, `DB_QUEUE_RETRY_AFTER` bawaan 90 detik harus tetap di atas batas waktu pekerjaan 60 detik. |
| Integrasi opsional | Jika dipakai, periksa `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` dan `GOOGLE_REDIRECT_URI` dengan jalur `/auth/google/callback`. Aktifkan `GEMINI_API_KEY` dan `GEMINI_MODEL` hanya setelah alur pengiriman dokumen disetujui. Uji konfigurasi `MAIL_MAILER` untuk fitur pengiriman email yang digunakan. |

**Dilarang menjalankan `PtMasDemoSeeder` di produksi.** Jangan aktifkan `PTMAS_ALLOW_DEMO_SEED`. Siapkan akun Admin resmi melalui prosedur akses yang disetujui, aktifkan 2FA dan uji pemulihan akses.

## Pekerja antrean dan penjadwal

- [ ] Jalankan `php artisan queue:work --tries=3 --timeout=60` di bawah pengawas proses yang dapat memulai ulang pekerja. Uji pekerjaan ekspor dan impor, pembatalan akses aktor, serta pembersihan berkas sementara. Setelah pergantian versi, gunakan `php artisan queue:restart` dan pastikan pekerja kembali aktif.
- [ ] Jalankan `php artisan schedule:run` melalui cron setiap menit dari akar aplikasi. Contoh berikut memakai jalur ilustratif yang harus disesuaikan dengan server resmi.

```cron
* * * * * cd /srv/ptmas/current && /usr/bin/php artisan schedule:run
```

- [ ] Verifikasi `php artisan schedule:list`. Dua tugas harian berjalan pukul 00.00 waktu penjadwal, yaitu `sanctum:prune-expired --hours=24` dan `ptmas:prune-transient-artifacts`. Pastikan hasil ekspor dan kunci idempotensi berumur lebih dari 24 jam dibersihkan sesuai [aturan retensi](../architecture/overview.md).
- [ ] Pastikan `storage/app/private` tidak terhubung ke direktori publik. Tetapkan retensi dokumen PO asal secara terpisah dari retensi ekspor sementara.

## Pemulihan dan observabilitas

- [ ] Tetapkan batas kehilangan data (RPO) serta waktu pemulihan (RTO). Cadangkan PostgreSQL dan dokumen privat secara konsisten, terenkripsi, dengan lokasi cadangan terpisah dan akses terbatas.
- [ ] Uji pemulihan pada lingkungan terisolasi. Cocokkan jumlah pesanan, saldo stok, relasi nota dan tagihan, keterbacaan berkas, serta data terenkripsi dengan kunci yang sesuai. Catat durasi aktual dan tanggal latihan.
- [ ] Pantau `/up`, respons 5xx, latensi, kegagalan login, koneksi PostgreSQL, antrean tertua, `failed_jobs`, eksekusi penjadwal, ruang disk dan kedaluwarsa sertifikat. Lengkapi pemeriksaan kesehatan HTTP dengan pengujian akses basis data dan antrean.
- [ ] Kirim peringatan ke petugas yang bertanggung jawab. Samarkan token, kata sandi, kode pemulihan, isi dokumen RS dan tanda tangan. Uji bahwa peringatan benar-benar diterima.

## Keputusan rilis

- [ ] Tinjau perubahan migrasi, buat cadangan, jalankan migrasi yang disetujui dan periksa `php artisan migrate:status`. Siapkan versi aplikasi sebelumnya dan prosedur pemulihan yang kompatibel dengan skema.
- [ ] Lampirkan hasil [pengujian dan UAT](../quality/testing.md), termasuk isolasi tiga peran, transaksi stok dan idempotensi. Pastikan integrasi eksternal menggunakan lingkungan yang benar.
- [ ] Catat versi, waktu rilis, penanggung jawab, bukti pemulihan dan kriteria pembatalan rilis. Tunda pembukaan akses jika domain, cadangan, isolasi data atau pemantauan belum terverifikasi.
