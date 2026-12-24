# Arsitektur PT MAS Supply (FoodFlow Vol 2)

Admin dapat mengirim nota JPG, PNG, WebP atau PDF hingga 8 MB ke Gemini melalui formulir penerimaan. Server memeriksa struktur respons. Ekstraksi hanya mengisi formulir. Saat draf penerimaan atau revisi disimpan, lampiran yang disertakan masuk ke penyimpanan privat. Bukti hanya dapat diunduh oleh Admin aktif. Konfirmasi fisik dan alokasi merupakan dua transaksi terpisah. Saat Gemini gagal, formulir manual tetap tersedia.

Untuk revisi WhatsApp, Admin dapat mengirim teks pesan dan baris PO (ID, nama, satuan, jumlah) ke Gemini. Server memeriksa bentuk respons, ID, satuan dan jumlah sebelum menampilkan usulan. Interpretasi tidak menulis data. Jika gagal, Admin tetap dapat mengisi perubahan manual. Persetujuan menghitung ulang perubahan dari data yang dikunci.

PT MAS Supply menghubungkan pengadaan bahan dari vendor, persediaan gudang, pemenuhan pesanan rumah sakit (RS), dan penagihan. Satu aplikasi Laravel melayani ERP internal, Portal RS, serta integrasi sistem informasi rumah sakit (SIMRS).

## Batas komponen

| Komponen | Tanggung jawab |
| --- | --- |
| Laravel 13 dan PHP 8.4 | Rute, autentikasi, otorisasi, validasi, transaksi Eloquent, dan layanan bisnis. |
| Inertia.js v3, React 19, TypeScript, Tailwind CSS v3 | Halaman ERP dan Portal RS di `resources/js/Pages`. Pengendali menentukan data yang boleh diterima setiap peran. Vite membangun aset. |
| Blade, Alpine.js, DomPDF | Blade menyediakan halaman induk Inertia dan templat dokumen. Alpine.js menangani interaksi cetak di peramban. DomPDF merender PDF di server. |
| API JSON dan Sanctum | Integrasi katalog dan pesanan melalui [kontrak OpenAPI](../api/openapi.yaml). |
| Basis data dan penyimpanan privat | Eloquent menyimpan relasi dan transaksi bisnis. Berkas asli PO serta hasil ekspor memiliki siklus hidup tersendiri. Lihat [kamus data](database.md). |

`routes/web.php` memisahkan ERP dan portal. `/dashboard` mengarahkan pengguna ke `/admin/dashboard`, `/gudang/dashboard`, atau `/portal/dashboard`. `routes/auth.php` menangani sesi web, sedangkan `routes/api.php` menetapkan kemampuan token. [Kontrol keamanan](security.md) berlaku sampai ke data yang diekspor dan dicetak.

## Dari PO rumah sakit ke pesanan

1. **Penerimaan dokumen.** Admin atau RS memasukkan dokumen atau teks. Sistem menyimpan sumber, hash, nomor PO eksternal jika ada, dan penanda potensi duplikasi. Pemeriksaan ini berbeda dari jaminan idempotensi API.
2. **Ekstraksi.** `OrderIntakeParserService` memilih parser berdasarkan jenis sumber. Hasil seragam memuat nomor PO, tanggal kirim, daftar barang, mesin parser, dan peringatan. Setiap baris mempertahankan nama asli, kuantitas, satuan, harga pada PO, serta catatan.
3. **Pemetaan.** `OrderItemMatcherService` mencocokkan nama, alias RS dan satuan dengan katalog aktif. Tampilkan hingga tiga kandidat untuk diperiksa. Layar pemeriksaan memakai harga periode dari `PricePeriodService::pricesOn()`.
4. **Pemeriksaan RS.** Unggahan portal masuk sebagai `customer_draft`. RS memeriksa pemetaan dan kuantitas, lalu mengirimnya menjadi `needs_review`. Unggahan Admin langsung memasuki tahap ini.
5. **Keputusan Admin.** `OrderIntakeApprovalService` mengunci intake dan RS dalam transaksi. Setelah memeriksa `needs_review`, harga dan konfirmasi sumber periode lama, layanan menyimpan `price_period_id` serta harga per baris. Persetujuan mengubah intake menjadi `approved` dan membuat pesanan `confirmed`. Penolakan menghasilkan `rejected`. [Kamus data](database.md) menjelaskan nomor PO, nomor nota dan peruntukan.

| Sumber | Jalur ekstraksi | Jika tidak ada hasil |
| --- | --- | --- |
| CSV, Excel XLSX | `SpreadsheetOrderParser` membaca berkas secara lokal. Pembaca XLSX menggunakan ZipArchive dan SimpleXML. | Periksa struktur kolom dan lembar pertama. |
| Teks | `GeminiOrderParser` bila kunci tersedia | `LocalTextOrderParser` memproses teks secara lokal. |
| PDF | Gemini | Sistem mencoba membaca potongan teks PDF menggunakan parser lokal, kemudian menawarkan pemeriksaan manual. |
| Foto atau gambar | Gemini atau OrcaRouter sesuai konfigurasi | Periksa dokumen secara manual jika ekstraksi tidak menghasilkan baris. |

Gemini mencoba `GEMINI_MODEL` terlebih dahulu, kemudian daftar cadangan tanpa duplikasi, yaitu `gemini-flash-lite-latest`, `gemini-3.5-flash-lite`, `gemini-3.1-flash-lite` dan `gemini-flash-latest`. Pengecualian koneksi atau respons 404, 429, 500, 502, 503, dan 504 dapat memicu percobaan model berikutnya.

Dengan `AI_PROVIDER=gemini`, `GeminiOrderParser` dapat mengalihkan ekstraksi ke OrcaRouter (`parser_engine` bernilai `orcarouter_deepseek`) jika semua syarat berikut terpenuhi.
- `GEMINI_API_KEY` kosong, atau Gemini berakhir dengan kegagalan yang dapat dicoba ulang (pengecualian koneksi atau status HTTP 404, 429, 500, 502, 503, 504). Error non-retryable lain (mis. 400, 401, 403) dan JSON respons yang tidak valid tidak memicu fallback.
- `ORCAROUTER_API_KEY` terisi dan `ORCAROUTER_BASE_URL` berupa URL HTTPS valid (tanpa userinfo, query, atau fragment).
- Jenis input berupa **teks atau gambar** (`image/*`); PDF biner tidak dialihkan ke OrcaRouter dan kembali ke fallback teks PDF lokal atau pemeriksaan manual.

Dengan `AI_PROVIDER=orcarouter`, permintaan langsung dikirim ke endpoint OpenAI-compatible OrcaRouter (khusus teks dan gambar, wajib HTTPS `ORCAROUTER_BASE_URL`). Nilai `AI_PROVIDER` tidak dikenal ditolak secara fail-closed. Tanpa API key provider aktif, jalur lokal dan pemeriksaan manual tetap tersedia.

**Katalog dan pesanan.** `/portal/catalog` hanya menampilkan harga RS dari `PricePeriodService::pricesOn()` untuk hari ini. RS mengirim PO melalui intake. `POST /api/v1/supply-orders` membuat pesanan langsung berstatus `pending` dengan nomor dari `OrderIntake::poNumber()`. Admin mengonfirmasi pesanan sebelum pemenuhan.

**Harga dan biaya.** Persetujuan intake dan pesanan API memakai `PricePeriodService::quote()` berdasarkan `order_date` dan `customer_id`. Periode khusus RS didahulukan, disusul daftar umum bila tidak ada periode RS yang sudah dimulai. Harga dokumen (`po_unit_price`) hanya untuk pembanding. `Ingredient::resolvePilotUnitCost()` memberi estimasi biaya internal dan dapat mengembalikan `null` saat biaya belum lengkap.

## Pengadaan, pemenuhan, dan penagihan

| Tahap | Perubahan yang dicatat |
| --- | --- |
| Pengadaan | Admin menerbitkan PO vendor dan mencatat penerimaan berdasarkan PO atau pembelian langsung. `MaterialReceiptService` menunggu pemeriksaan Gudang sebelum menambah stok untuk barang berkondisi `baik`. |
| Pemenuhan | Gudang mencatat kuantitas aktual. `SupplyOrderController` mengunci pesanan, rincian, dan seluruh bahan terkait berurutan menurut ID sebelum validasi atomik presisi 2 desimal serta kecukupan stok kumulatif per bahan. Saat pengiriman disimpan sebagai `delivered`, perubahan stok mengikuti selisih kuantitas terhadap pengiriman terdahulu dengan resolusi biaya per baris (`0 -> N` memakai rata-rata berjalan terbaru, `5 -> 0` mereset snapshot). |
| Penagihan | `MonthlyInvoiceService` mengelola siklus `draft` -> `issued` -> `sent` -> `paid` berbasis tanggal realisasi (`delivered_at`, fallback `delivery_date`). Perintah terjadwal akhir bulan `ptmas:generate-monthly-invoice-drafts` menyiapkan draf otomatis secara idempoten. Seleksi nota memisahkan nota batal, sudah tertagih, berselisih (`billing_dispute_reason`), dan belum terkirim; draf tanpa nota layak dapat dibuang (`DELETE /monthly-invoices/{id}/draft`); penerbitan memeriksa ulang setiap nota dan mencatat piutang satu kali; koreksi ber-`operation_id`, bukti pembayaran privat (terkunci setelah `paid`, PDF diunduh sebagai `attachment` dengan header CSP sandbox), serta verifikasi pelunasan (wajib `sent` dan `paid_date <= today`) dicatat pada `audit_trail`. |
| Analisis | `MarginAnalyticsService` memakai realisasi kirim (`delivered_at`/`delivery_date`), merekonsiliasi koreksi invoice final (`adjustment_amount`) di tingkat Usaha dan Per Rumah Sakit, menyusun laporan 3 tingkat (Usaha, RS, Barang) berbasis estimasi HPP rata-rata tertimbang bergerak (`average_unit_cost`/`inventory_value`/`cost_incomplete`/`unit_cost_snapshot`), menandai kelengkapan biaya (`is_cost_complete`) tanpa mengirim laba parsial di props lama, membedakan laba kotor (Rp) dari margin kotor (%) dengan status pajak belum dikonfirmasi di dashboard serta panel laporan, merekonsiliasi waktu (omzet terkoreksi, pembelian berbasis `purchase_date` efektif, kas masuk, piutang historis akhir periode yang hanya membalik koreksi pasca-terbit, beban), menyelaraskan indikator risiko 7 tingkat (`15% / 10% / 0%`), serta menyediakan referensi baca-saja harga beli terverifikasi bulan kalender sebelumnya khusus Admin (`GET /admin/price-periods/purchase-reference`) bagi penyusunan draf periode harga. |

## Antrean dan pemeliharaan

`ExportService` membentuk berkas unduhan dan menetralkan formula spreadsheet. `UserSessionRevocationService` mencabut akses saat hak pengguna berubah. Pekerjaan yang sudah masuk antrean tetap wajib memeriksa pengguna saat dijalankan.

- `ExportDataJob` memeriksa peran, modul, dan izin harga beli, lalu membaca data melalui `lazyById(100)`. Berkas sementara dibersihkan melalui `finally`. Hasil akhir berada di direktori `exports` pada disk lokal.
- `ProcessIngredientImport` memeriksa Admin aktif, membaca CSV dengan `fgetcsv` hingga 1.000 baris data, lalu meneruskan baris ke `IngredientImportService`. Berkas impor dibersihkan setelah pemrosesan.
- Kedua pekerjaan menetapkan `$tries = 3`, `$backoff = [10, 60]` detik, dan `$timeout = 60` detik. Pastikan `retry_after` lebih besar dari batas waktu pekerjaan.

`routes/console.php` menjadwalkan `sanctum:prune-expired --hours=24` setiap hari. Tugas harian `ptmas:prune-transient-artifacts` memakai `withoutOverlapping()` dan menghapus kunci idempotensi berdasarkan waktu pembuatan serta ekspor lokal berdasarkan waktu modifikasi yang lebih lama dari 24 jam. Pembersihan terjadi saat tugas berjalan. Lihat [kesiapan operasi](../operations/readiness.md).
