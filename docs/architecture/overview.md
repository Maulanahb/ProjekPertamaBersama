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
3. **Pemetaan.** `OrderItemMatcherService` membandingkan nama dan alias khusus RS dengan katalog aktif. Satuan membantu membedakan SKU. Pencocokan berdasarkan kemiripan mempertimbangkan hingga tiga kandidat. Baris ambigu perlu diperiksa.
4. **Pemeriksaan RS.** Unggahan portal masuk sebagai `customer_draft`. RS memeriksa pemetaan dan kuantitas, lalu mengirimnya menjadi `needs_review`. Unggahan Admin langsung memasuki tahap ini.
5. **Keputusan Admin.** `OrderIntakeApprovalService` mengunci dokumen dalam transaksi dan memeriksa ulang `needs_review`. Persetujuan menghasilkan `supply_orders` berstatus `confirmed` dan memperbarui dokumen menjadi `approved`. Penolakan menghasilkan `rejected`.

| Sumber | Jalur ekstraksi | Jika tidak ada hasil |
| --- | --- | --- |
| CSV, Excel XLSX | `SpreadsheetOrderParser` membaca berkas secara lokal. Pembaca XLSX menggunakan ZipArchive dan SimpleXML. | Periksa struktur kolom dan lembar pertama. |
| Teks | `GeminiOrderParser` bila kunci tersedia | `LocalTextOrderParser` memproses teks secara lokal. |
| PDF | Gemini | Sistem mencoba membaca potongan teks PDF menggunakan parser lokal, kemudian menawarkan pemeriksaan manual. |
| Foto atau gambar | Gemini | Dokumen dapat diperiksa secara manual jika ekstraksi tidak menghasilkan baris. |

Gemini mencoba `GEMINI_MODEL` terlebih dahulu, kemudian daftar cadangan tanpa duplikasi, yaitu `gemini-flash-lite-latest`, `gemini-3.5-flash-lite`, `gemini-3.1-flash-lite` dan `gemini-flash-latest`. Pengecualian koneksi atau respons 404, 429, 500, 502, 503, dan 504 dapat memicu percobaan model berikutnya. Dengan `AI_PROVIDER=orcarouter`, `GeminiOrderParser` mengalihkan ekstraksi PO (input teks dan gambar saja, wajib HTTPS `ORCAROUTER_BASE_URL`) ke endpoint OpenAI-compatible OrcaRouter (`parser_engine`: `orcarouter_deepseek`) dan menolak nilai `AI_PROVIDER` tidak dikenal secara fail-closed. Tanpa API key provider aktif, jalur lokal dan pemeriksaan manual tetap tersedia.

**Pesanan langsung.** Keranjang katalog portal dan `POST /api/v1/supply-orders` membuat pesanan `pending` tanpa tahap ekstraksi. Admin mengonfirmasi pesanan sebelum pemenuhan. Untuk SKU yang dipetakan, `Ingredient::resolveContractPriceFor()` memilih kontrak aktif terbaru yang berlaku pada periode pengiriman, lalu `selling_price` jika kontrak tidak tersedia. Harga pada PO (`po_unit_price`) dipertahankan untuk rekonsiliasi. Biaya internal memakai `standard_price`.

## Pengadaan, pemenuhan, dan penagihan

| Tahap | Perubahan yang dicatat |
| --- | --- |
| Pengadaan | Admin menerbitkan PO vendor dan mencatat penerimaan berdasarkan PO atau pembelian langsung. `MaterialReceiptService` menunggu pemeriksaan Gudang sebelum menambah stok untuk barang berkondisi `baik`. |
| Pemenuhan | Gudang mencatat kuantitas aktual. `SupplyOrderController` mengunci pesanan, rincian, dan seluruh bahan terkait berurutan menurut ID sebelum validasi atomik presisi 2 desimal serta kecukupan stok kumulatif per bahan. Saat pengiriman disimpan sebagai `delivered`, perubahan stok mengikuti selisih kuantitas terhadap pengiriman terdahulu dengan resolusi biaya per baris (`0 -> N` memakai rata-rata berjalan terbaru, `5 -> 0` mereset snapshot). |
| Penagihan | `MonthlyInvoiceService` mengelola siklus `draft` -> `issued` -> `sent` -> `paid` berbasis tanggal realisasi (`delivered_at`, fallback `delivery_date`). Perintah terjadwal akhir bulan `ptmas:generate-monthly-invoice-drafts` menyiapkan draf otomatis secara idempoten. Seleksi nota memisahkan nota batal, sudah tertagih, berselisih (`billing_dispute_reason`), dan belum terkirim; draf tanpa nota layak dapat dibuang (`DELETE /monthly-invoices/{id}/draft`); penerbitan memeriksa ulang setiap nota dan mencatat piutang satu kali; koreksi ber-`operation_id`, bukti pembayaran privat (terkunci setelah `paid`, PDF diunduh sebagai `attachment` dengan header CSP sandbox), serta verifikasi pelunasan (wajib `sent` dan `paid_date <= today`) dicatat pada `audit_trail`. |
| Analisis | `MarginAnalyticsService` memakai realisasi kirim (`delivered_at`/`delivery_date`), merekonsiliasi koreksi invoice final (`adjustment_amount`) di tingkat Usaha dan Per Rumah Sakit, menyusun laporan 3 tingkat (Usaha, RS, Barang) berbasis estimasi HPP rata-rata tertimbang bergerak (`average_unit_cost`/`inventory_value`/`cost_incomplete`/`unit_cost_snapshot`), menandai kelengkapan biaya (`is_cost_complete`) tanpa mengirim laba parsial di props lama, merekonsiliasi waktu (omzet terkoreksi, pembelian berbasis `purchase_date` efektif, kas masuk, piutang historis akhir periode yang hanya membalik koreksi pasca-terbit, beban), serta menyelaraskan indikator risiko 7 tingkat (`15% / 10% / 0%`) di panel harga beli maupun tren harga pasar. |

## Antrean dan pemeliharaan

`ExportService` membentuk berkas unduhan dan menetralkan formula spreadsheet. `UserSessionRevocationService` mencabut akses saat hak pengguna berubah. Pekerjaan yang sudah masuk antrean tetap wajib memeriksa pengguna saat dijalankan.

- `ExportDataJob` memeriksa peran, modul, dan izin harga beli, lalu membaca data melalui `lazyById(100)`. Berkas sementara dibersihkan melalui `finally`. Hasil akhir berada di direktori `exports` pada disk lokal.
- `ProcessIngredientImport` memeriksa Admin aktif, membaca CSV dengan `fgetcsv` hingga 1.000 baris data, lalu meneruskan baris ke `IngredientImportService`. Berkas impor dibersihkan setelah pemrosesan.
- Kedua pekerjaan menetapkan `$tries = 3`, `$backoff = [10, 60]` detik, dan `$timeout = 60` detik. Pastikan `retry_after` lebih besar dari batas waktu pekerjaan.

`routes/console.php` menjadwalkan `sanctum:prune-expired --hours=24` setiap hari. Tugas harian `ptmas:prune-transient-artifacts` memakai `withoutOverlapping()` dan menghapus kunci idempotensi berdasarkan waktu pembuatan serta ekspor lokal berdasarkan waktu modifikasi yang lebih lama dari 24 jam. Pembersihan terjadi saat tugas berjalan. Lihat [kesiapan operasi](../operations/readiness.md).
