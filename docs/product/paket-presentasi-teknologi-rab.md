# Paket Presentasi Teknologi, Pipeline & RAB — PT MAS Supply (FoodFlow Vol 2)

> Angka biaya adalah asumsi perencanaan internal. Konfirmasi harga perpanjangan, pajak, kurs, kuota dan wilayah server sebelum penawaran. Akurasi model serta penghematan belum diukur pada dokumen mitra.

**Tanggal:** 21 Desember 2026  
**Disusun untuk:** Review Dosen Pembimbing (Pak Yoga) & Presentasi Penawaran Mitra PT MAS  
**Diagram Visual Pendamping:** [pipeline-ptmas.html](../architecture/pipeline-ptmas.html) (buka di browser untuk presentasi atau cetak ke PDF)

---

## 1. Ringkasan Eksekutif & Arsitektur Pipeline

PT MAS Supply mengelola pasokan harian 300-500 jenis bahan pangan (sayur, hewani, nabati, sembako) ke berbagai rumah sakit (Malang, Kepanjen, Pasuruan, hingga Bali) dengan model **Made-to-Order**.

### Pemetaan Masalah Mitra -> Solusi yang Diterapkan

| No. | Masalah Lapangan Mitra PT MAS | Solusi yang Diterapkan di Sistem | Modul Terkait |
| --- | --- | --- | --- |
| 1 | Format PO tiap RS berbeda (PDF, Excel, foto, chat WA) dan tiap RS punya SOP sendiri sehingga pengetikan ulang rawan salah/terlewat. | Hybrid AI Vision (PDF/foto/WA) + Parser Lokal Excel/CSV (Rp0) + Portal RS opsional + fallback manual; RS tidak dipaksa mengubah SOP. | FR-02, FR-03 |
| 2 | Pengelolaan 300-500 SKU, rekap belanja harian lintas RS, dan revisi mendadak rawan beli ganda atau terlewat. | Master SKU terpusat, revisi pesanan berversi, Daftar Belanja otomatis (Gabungan & Per PO), cadangan stok layak, serta alokasi pembelian pasar ke PO tujuan. | FR-01, FR-03, FR-04, FR-05 |
| 3 | Pembuatan nota pengiriman dan invoice bulanan masih terpisah sehingga memicu duplikasi dan selisih saat rekonsiliasi akhir bulan. | Single source of truth: PO disetujui -> timbang aktual -> Nota PDF otomatis -> rekap Invoice Bulanan per RS berbasis tanggal realisasi (anti-duplikat). | FR-06, FR-07 |
| 4 | Harga beli pasar berfluktuasi setiap hari sedangkan harga jual ke RS dikunci per periode, sehingga HPP, margin, dan laba sulit dipantau Owner. | Harga jual periode terkunci per tanggal PO, pencatatan harga beli aktual terpisah (terisolasi dari Gudang & RS), grafik & indikator hanya dari nota beli terverifikasi (log pasar opsional), HPP moving average (label Estimasi), biaya operasional (ongkir), serta Dashboard BI Margin dengan 4 ambang risiko harga + penanda data kosong/tidak pasti. | FR-01, FR-05, FR-08 |

### Alur Pipeline End-to-End

1. **Kanal Masuk (FR-02, FR-03, FR-05):** PO masuk via WhatsApp (diunggah Admin) atau Portal RS (unggah sendiri). Pemesanan langsung dari katalog ditutup; daftar harga RS hanya untuk dilihat. Nota belanja pasar diunggah sebagai foto/PDF atau diinput manual tanpa wajib mendaftarkan master vendor.
2. **Penyimpanan Privat & Anti-Duplikasi:** Sumber PO dan nota diarsipkan secara privat dengan pemeriksaan hash isi berkas (berkas identik yang diganti namanya tetap diblokir) serta nomor PO per RS. Input manual nota serupa menampilkan peringatan dan memerlukan konfirmasi transaksi berbeda. Lampiran revisi dan bukti pembelian hanya bisa diunduh Admin.
3. **Hybrid Extraction Pipeline (Smart Router):**
   - **Excel/CSV** -> diproses lokal (`SpreadsheetOrderParser`) tanpa biaya token. Rust opsional untuk CSV dengan PHP sebagai cadangan. Periksa pemisah, judul kolom, jumlah dan satuan.
   - **PDF scan, foto PO, teks WA tidak beraturan, revisi WA & foto nota pasar** -> diproses **Multimodal Vision LLM** menjadi JSON terstruktur.
   - **Fallback Manual & Perlindungan Input (NFR-01):** Jika API gagal/timeout/tulisan tangan buram, formulir manual tetap dipakai tanpa menghilangkan lampiran. Pada nota belanja, Admin memilih secara eksplisit untuk menerapkan hasil AI atau mempertahankan isian manual sehingga respons AI terlambat tidak menimpa koreksi.
4. **Pemeriksaan dan realisasi (FR-01 sampai FR-07).** Admin mencocokkan hasil ekstraksi dengan SKU, satuan dan harga jual periode PO. Setelah disetujui, RS dapat mengunduh draf nota berversi sebagai bukti pesanan. Tim memeriksa daftar belanja, mengonfirmasi penerimaan dan mengalokasikan barang ke PO. Hanya nota final setelah realisasi (`delivered_at`, cadangan jadwal lama diberi penanda) yang masuk rekap penagihan dengan aturan jatuh tempo pilot: tanggal terbit + termin RS (bawaan 30 hari, menunggu konfirmasi mitra).
5. **Database Transaksional vs Data Warehouse (FR-07 & FR-08):**
   - **Usulan pilot:** Agregasi BI dijalankan langsung di atas **PostgreSQL terindeks** dengan transaksi ACID (`DB::transaction` + `lockForUpdate`) serta *snapshot* biaya historis per baris pengiriman. Pada skala 300-500 SKU dan ~1.500 dokumen/bulan, query terindeks jauh lebih hemat, sederhana, dan real-time dibanding membangun Data Warehouse terpisah. Uji lokal pilot telah dijalankan untuk daftar belanja 500 SKU (p95 141,10 ms), 8 skenario tata letak Playwright, dan pemulihan cadangan SQLite (`tools/sqlite_snapshot.py`).
   - **Fase Scale (masa depan):** Data Warehouse / Read-Replica baru dipertimbangkan jika volume transaksi melampaui ~100.000 baris/bulan atau beban pelaporan mulai mengganggu transaksi operasional.
6. **Antarmuka Frontend 3 Peran Terisolasi (React 19 + Inertia v3 + Tailwind v3):**
   - **Admin & Pemilik:** Harga periode, surat penawaran PDF, review AI, pembelian & alokasi, invoice bulanan, biaya operasional, serta 5 grafik BI Margin (hanya berbasis nota beli aktual terverifikasi; tampil "Belum ada data" saat kosong).
   - **Gudang / Operasional:** Daftar belanja gabungan & per PO, cek fisik penerimaan, persiapan & timbang kirim (**bebas harga beli & margin** di UI, PDF, dan ekspor).
   - **Portal Rumah Sakit:** Daftar harga jual (hanya lihat), unggah PO, ajukan revisi, pantau status kirim, unduh draf nota berversi lalu Nota Final & Invoice PDF (**terkunci ketat pada RS masing-masing**).

---

## 2. Analisis & Perbandingan Teknologi AI / Konversi Dokumen

Untuk menjawab pertanyaan *"model AI apa yang paling bagus menyelesaikan masalah ini?"*, opsi teknologi dibagi ke dalam **4 kategori**.

Asumsi beban simulasi (mengacu pada [prd.md](prd.md)): **50 dokumen/hari** (~1.500 dokumen/bulan), di mana ~30% berupa Excel/CSV (lokal Rp0) dan **~1.050 dokumen/bulan** berupa foto/PDF/teks WA yang masuk ke AI.

### A. Kategori 1 — Multimodal Vision LLM (Rekomendasi Utama)
Mampu membaca PDF, foto struk tulisan tangan, maupun chat WA acak dan langsung mengeluarkan JSON terstruktur dalam **1 langkah**.

| Model / Penyedia | Asumsi tarif (per 1M Token) | Estimasi ~1.050 Dok/Bln | Kelebihan | Catatan |
| --- | --- | ---: | --- | --- |
| **Google Gemini Flash-Lite / Flash** | ~$0,10-$0,30 input / $0,40-$2,50 output | **Rp15.000 - Rp50.000** | Sudah terintegrasi di kode, native PDF & foto, paid tier tidak memakai data untuk training. | Baseline utama untuk uji pilot. |
| **Alibaba Qwen-VL (`Qwen-VL-OCR` / `Qwen-VL-Plus`)** | OCR: ~$0,043-$0,072 in / $0,07-$0,16 out; Plus: ~$0,20 / $0,60 | **Rp10.000 - Rp40.000** | Sangat hemat, kuat pada teks padat, tabel, dan angka nota Asia. | Sangat layak diadu langsung dengan Gemini. |
| **OpenAI (`GPT-4o-mini` / `GPT-4.1-mini`)** | $0,15 input / $0,60 output | **Rp20.000 - Rp85.000** | *Structured Outputs* (JSON Schema) sangat ketat, jarang merusak format. | Foto resolusi tinggi memakan tile token lebih besar. |
| **Anthropic (`Claude Haiku`)** | ~$0,10-$1,00 input / $0,50-$5,00 output | **Rp50.000 - Rp180.000** | Native PDF & penalaran tabel rapi. | Biaya per dokumen lebih tinggi dibanding Gemini & Qwen. |

### B. Kategori 2 — Dedicated Cloud Document AI / Expense OCR
Dirancang khusus untuk faktur/struk cetak dengan koordinat tabel, tetapi **tidak menangani teks chat WA acak** dan ditagih **per halaman**.

| Layanan | Asumsi tarif | Estimasi ~1.050 Hal/Bln | Catatan Kritis |
| --- | --- | ---: | --- |
| **Mistral OCR 3 / 4** | $2 - $4 per 1.000 halaman | **Rp35.000 - Rp70.000** | Kuat mengubah PDF tabel panjang ke Markdown; perlu 1 tahap LLM ringan untuk mapping SKU. |
| **Azure AI Document Intelligence** *(Prebuilt Invoice/Receipt)* | $10 per 1.000 halaman (**Free 500 hal/bln**) | **Rp0 - Rp90.000** *(potong free tier)* | Kandidat pembanding terbaik di kategori OCR berkat kuota gratis 500 halaman/bulan. |
| **AWS Textract (`AnalyzeExpense`)** | $10 per 1.000 halaman (Free 100 hal/bln, 3 bln) | **~Rp170.000** | Cocok untuk invoice cetak formal, kurang luwes untuk nota tulisan tangan pasar Indonesia. |
| **Google Cloud Document AI** *(Invoice/Expense Parser)* | $0,10 per blok **10 halaman** ($10 / 1.000 hal) | **~Rp1.700.000** *(jika 1.050 struk 1 hal)* | **Tidak direkomendasikan:** aturan pembulatan blok 10 halaman membuat struk 1 halaman 10x lebih mahal. |

### C. Kategori 3 — Open-Source / Self-Hosted
- **PaddleOCR / Tesseract (CPU):** Gratis lisensi dan jalan di VPS biasa, tetapi akurasi turun drastis pada foto miring/gelap dan nota tulisan tangan pedagang pasar.
- **IBM Docling / Marker:** Baik untuk konversi PDF digital ke Markdown/JSON lokal, lemah untuk foto struk tulisan tangan.
- **Self-Hosted Qwen2.5-VL / DeepSeek-OCR:** Pemrosesan lokal jika seluruh layanan dijalankan sendiri tanpa biaya token, tetapi **membutuhkan server GPU** (sewa GPU cloud mulai **Rp3.000.000 - Rp6.000.000/bulan**) — tidak ekonomis dibanding API Rp15.000 - Rp85.000/bulan pada volume PT MAS.

### D. Kategori 4 — Parser Lokal Non-AI (Wajib untuk Excel/CSV)
- **Excel (`.xlsx`) & CSV** diproses langsung di server aplikasi (`SpreadsheetOrderParser`): tanpa biaya API AI, tetap perlu validasi.

### Matriks Benchmark Wajib Uji (PIC: Mutiara — QA)
Gunakan **10-15 dokumen sampel tersamarkan** yang sama (campuran PO PDF tabel, foto PO, teks WA, revisi WA, dan foto nota pasar tulisan tangan) untuk menguji **Gemini Flash-Lite vs Qwen-VL-OCR/Plus vs GPT-4o-mini vs Azure Document Intelligence/Mistral OCR**:

| Parameter Evaluasi | Bobot | Metrik Ukur |
| --- | ---: | --- |
| Akurasi Qty, Satuan & Harga | 35% | Persentase baris benar tanpa salah angka |
| Biaya per 100 Dokumen Tervalidasi | 25% | Total token/halaman x tarif resmi |
| Kecepatan Respon & Stabilitas | 15% | Rata-rata detik per dokumen + error rate |
| Ketahanan Format (Foto Buram / Tulisan Tangan / WA) | 15% | Jumlah format berhasil terbaca utuh |
| Kemudahan Integrasi & Kebijakan Privasi Data | 10% | Dukungan JSON schema + jaminan data tidak dipakai training |

---

## 3. Perbandingan 8 Opsi Hosting & Infrastruktur

Target spesifikasi produksi pilot untuk Laravel 13 + PostgreSQL + Queue Worker + Storage: **2 vCPU, 2-4 GB RAM, 50-80 GB SSD/NVMe**.

| Provider | Lokasi Server | Contoh Paket (2-4 GB RAM) | Perkiraan Biaya / Bln | Kelebihan | Kekurangan / Catatan |
| --- | --- | --- | ---: | --- | --- |
| **Biznet GIO NEO Lite** | Jakarta (ID) | 2 GB (Rp80rb-109rb) / 4 GB (~Rp200rb-an) | Rp80rb - Rp250rb | Bayar Rupiah, bandwidth IIX lokal cepat, faktur pajak PPN resmi. | Unmanaged VPS (tim kelola Linux/Nginx/DB). |
| **IDCloudHost Cloud VPS** | Jakarta / SGP | 2 GB Basic mulai Rp87rb (NVMe eXtreme Rp149rb) | Rp87rb - Rp250rb | Bayar Rupiah/per jam, familiar di pasar UMKM Indonesia. | Storage dasar lebih kecil (mulai 20 GB), unmanaged. |
| **Hostinger VPS KVM 2** | Jakarta (CGK1) | 2 vCPU, 4 GB RAM, 50 GB NVMe | Rp145rb promo / Rp245rb renewal | Data center Jakarta, harga promo 4 GB sangat kompetitif ($8,99 -> $14,99). | Harga promo butuh komitmen bayar di muka 12-24 bln. |
| **AWS Lightsail** | Singapore | 2 GB ($10) / 4 GB ($20) + 60-80 GB SSD | Rp165rb - Rp330rb | Flat-rate termasuk 3-4 TB transfer, sangat stabil. | Bayar USD/kartu kredit; belum ada region Jakarta. |
| **DigitalOcean / Vultr** | Singapore | 2 GB ($12) / 4 GB ($20-$24) | Rp195rb - Rp395rb | Sangat stabil, dokumentasi Laravel lengkap, billing per jam. | Bayar USD/kartu kredit, unmanaged VPS. |
| **Hetzner Cloud** | Singapore | 2 vCPU, 4 GB RAM (CPX) | Rp280rb - Rp350rb | Performa CPU AMD EPYC tinggi (€16-€20/bln). | Region SGP lebih mahal 20-40% dari EU, verifikasi akun ketat. |
| **Alibaba Cloud ECS** | Jakarta (`id-jakarta`) | Fleksibel (Prepaid / Postpaid) | Variatif | Data center fisik di Jakarta, ekosistem enterprise lengkap. | Billing compute, disk & traffic ($0,09/GB) terpisah. |
| **Laravel Cloud** | Global Managed | Starter ($5) / Growth ($20) + usage | Rp550rb - Rp900rb | layanan terkelola: deploy Git, SSL, DB, queue & scale-to-zero otomatis. | Bayar USD & tagihan berfluktuasi mengikuti pemakaian. |

**Panduan Rekomendasi ke Mitra:**
- **Prioritas biaya rendah + bayar Rupiah + administrasi PT:** Biznet GIO NEO Lite / IDCloudHost / Hostinger Jakarta.
- **Prioritas kestabilan global + tarif flat jelas:** AWS Lightsail / DigitalOcean Singapore (latency Jawa-Bali ke Singapore ~15-30 ms).
- **Prioritas tanpa repot operasional server:** Laravel Cloud.

---

## 4. RAB Penawaran Harga Pengembangan per Fitur

Harga dihitung berdasarkan kompleksitas modul, integrasi AI, keamanan isolasi 3 peran, serta pengujian otomatis.

### A. 3 Skenario Harga Jual (1x Bayar / Beli Putus) & Alasan Harga per Fitur

| Modul / Komponen Pekerjaan | Pilot (Rp22 jt) | Standar (Rp38 jt) | Komersial (Rp60 jt) | Alasan Harga (Pekerjaan & Manfaat bagi Mitra) |
| --- | ---: | ---: | ---: | --- |
| Setup Arsitektur, Auth, 2FA, Isolasi 3 Role & Master SKU/RS | Rp2.000.000 | Rp3.500.000 | Rp5.500.000 | Pondasi keamanan: login 2FA, cabut akses otomatis saat staf nonaktif, kunci data 3 peran (Gudang bebas harga beli, RS tidak saling intip), plus master 300–500 barang & profil RS. |
| FR-01: Manajemen Periode Harga Jual & Surat Penawaran PDF | Rp1.500.000 | Rp2.500.000 | Rp4.000.000 | Salin daftar harga periode lama agar cukup ubah barang yang naik/turun, cegah tanggal periode bentrok, kunci harga sesuai tanggal pesan asli, dan cetak penawaran PDF tanpa bocor modal. |
| FR-02: AI PO Reader Multi-Format (PDF/Excel/Foto/WA) + Review | Rp3.500.000 | Rp6.000.000 | Rp9.500.000 | **Paling kompleks:** menggabungkan pembaca Excel/CSV lokal (Rp0) + AI untuk foto/PDF/chat WA, arsip privat, cegah PO ganda, pencocokan nama barang/alias tiap RS, layar koreksi berdampingan, dan ketik manual anti-macet. |
| FR-03: Revisi Pesanan Mendadak (Portal + AI WA + Versi) | Rp1.500.000 | Rp2.500.000 | Rp4.000.000 | Membedakan pesan *"tambah 5 kg"* vs *"jadi 5 kg"*, pratinjau selisih sebelum disetujui, arsip bukti WA/portal, penomoran versi draf otomatis, serta tetap memakai harga jual periode PO awal. |
| FR-04: Daftar Belanja Otomatis (Gabungan/Per PO + Cadangan Stok) | Rp1.500.000 | Rp2.500.000 | Rp4.000.000 | Rekap otomatis ratusan item lintas RS dalam satu layar (Gabungan & Per PO), pengingat sisa stok layak kemarin agar tidak beli dua kali, dan cetak/unduh daftar belanja bebas harga beli. |
| FR-05: Realisasi Belanja, AI Nota Pasar & Alokasi per PO | Rp2.500.000 | Rp4.500.000 | Rp7.000.000 | Baca foto/PDF nota pasar dengan persetujuan eksplisit Admin, blokir unggah nota sama dua kali, pisahkan barang layak/rusak/kurang saat cek Gudang, dan bagi satu nota belanja ke beberapa PO RS tanpa potong stok ganda. |
| FR-06: Pemenuhan Kirim, Timbang Aktual & Nota PDF Otomatis | Rp1.500.000 | Rp2.500.000 | Rp4.000.000 | Terbitkan draf nota berversi sebelum kirim (bertanda *belum jadi tagihan*), catat timbang/jumlah kirim aktual, kurangi stok gudang tepat satu kali, lalu ganti otomatis ke Nota Resmi PDF saat terkirim. |
| FR-07: Rekap Invoice Bulanan Anti-Duplikat & Pelunasan | Rp2.000.000 | Rp3.500.000 | Rp5.500.000 | Rekap otomatis nota resmi per RS sesuai bulan kirim asli, cegah satu nota ditagih dua kali, hitung jatuh tempo, catat koreksi beraudit tanpa merusak nota lama, arsip bukti transfer privat, dan pantau telat bayar. |
| FR-08: Dashboard BI Margin, HPP Moving Average & Risiko Harga | Rp2.500.000 | Rp4.500.000 | Rp7.500.000 | Hitung modal barang rata-rata historis (transaksi lama tidak berubah saat beli stok baru), laporan 3 tingkat (Usaha, RS, Barang), pisahkan omzet/piutang/kas masuk/ongkir, 5 grafik pemilik, dan peringatan untung tipis dari nota beli asli. |
| Portal Rumah Sakit (Self-Service & Isolasi Antar-RS) | Rp1.500.000 | Rp2.500.000 | Rp4.000.000 | Tampilan HP & laptop khusus pihak RS: lihat daftar harga (tanpa belanja bebas), unggah & cek PO 2 langkah, ajukan revisi, serta unduh draf nota, nota resmi, dan invoice milik RS sendiri. |
| QA dan uji regresi, Dokumentasi, Deploy & Training | Rp2.000.000 | Rp3.500.000 | Rp5.000.000 | 350 pengujian otomatis keamanan & transaksi, uji layar HP/laptop, uji kecepatan 500 barang, alat cadangan/pemulihan data, panduan UAT 24 skenario, pemasangan server, dan pelatihan pemakaian. |
| **TOTAL HARGA PENGEMBANGAN** | **Rp22.000.000** | **Rp38.000.000** | **Rp60.000.000** | **Total cakupan 8 modul inti + Portal RS + keamanan 3 peran + pengujian.** |

**Catatan jujur untuk proyek pertama tim mahasiswa (5 orang, estimasi ~489 jam / 2–2,5 bulan):**
- **Rp38–60 juta** adalah patokan harga pasar *software house*/freelancer berpengalaman dan memang cenderung terasa berat bagi mitra UMKM pertama.
- **Rp22 juta (Pilot)** setara ~Rp45.000/jam atau **Rp4,4 juta/orang** untuk 2–2,5 bulan kerja — sudah di bawah tarif agency, tetapi tetap realistis untuk kerja sama komersial pertama yang serius.
- **Opsi Perkenalan / Portfolio Mahasiswa (Rp12–15 juta):** layak ditawarkan khusus bila tim ingin mempercepat kesepakatan mitra pertama dan portofolio (~Rp25–31 ribu/jam, atau Rp2,4–3 juta/orang), bisa dikombinasikan dengan skema perawatan bulanan setelah jalan (misal Rp500rb–1 jt/bln).

### B. Opsi Skema Pembayaran untuk Mitra
1. **Beli Putus (Termin 3 Tahap):** DP 30% di awal -> 40% saat UAT lulus -> 30% saat Go-Live. Garansi perbaikan bug 1-2 bulan; setelah itu opsional retainer maintenance **Rp1.000.000 - Rp1.500.000/bulan**.
2. **Skema Hybrid Ringan (Setup + Langganan):** Setup awal **Rp10.000.000 - Rp15.000.000** + langganan **Rp1.500.000 - Rp2.500.000/bulan** (sudah mencakup server, kuota API AI standar, backup harian, dan dukungan teknis).

### C. Simulasi Pembagian Pendapatan 5 Anggota (Sesuai Kontribusi Aktual)
Mengikuti prinsip arahan dosen (*sama rasa sama rata sesuai kontribusi aktual*; bobot akhir dikunci dari catatan jam & deliverable masing-masing anggota di Notion):

| Anggota | Peran & Tanggung Jawab Utama | Usulan Bobot | Di Rp22 Juta | Di Rp38 Juta |
| --- | --- | ---: | ---: | ---: |
| **Rachmad Zaki Setyawan** | Fullstack FR-01 s/d FR-06, integrasi & PRD | 28% | Rp6.160.000 | Rp10.640.000 |
| **Maulana** | Fullstack FR-07 s/d FR-08, arsitektur inti, security & UI polish | 28% | Rp6.160.000 | Rp10.640.000 |
| **Yola Aida** | Frontend UI/UX 3 peran, komponen & responsivitas mobile | 16% | Rp3.520.000 | Rp6.080.000 |
| **Mutiara Inayah Maylafaiza** | QA, benchmark AI, UAT, bug tracker & dokumenter | 14% | Rp3.080.000 | Rp5.320.000 |
| **Syafrida Ade** | Database engine, skema/indeks, ERD & dokumenter | 14% | Rp3.080.000 | Rp5.320.000 |
| **Total** | | **100%** | **Rp22.000.000** | **Rp38.000.000** |

---

## 5. Skenario Biaya Operasional Bulanan Mitra & Waktu Balik Modal

### A. Skenario Biaya Operasional (Cloud + AI + Penyimpanan)

| Komponen | Skenario 1: Hemat (Pilot VPS Lokal) | Skenario 2: Standar Produksi (Rekomendasi) | Skenario 3: Managed Cloud (Zero DevOps) |
| --- | ---: | ---: | ---: |
| **Server / Hosting** | VPS 2 GB RAM (Biznet GIO NEO Lite Rp109rb / IDCloudHost Rp87rb) | VPS 4 GB RAM (Hostinger JKT Rp245rb / AWS Lightsail SGP Rp330rb / DO SGP Rp390rb) | Laravel Cloud Starter/Growth + usage (~Rp550rb - Rp750rb) |
| **API AI (~1.050 dok/bln)** | Gemini Flash-Lite / Qwen-VL (~Rp50.000) | Gemini Flash-Lite / GPT-4o-mini (~Rp75.000) | Gemini Flash-Lite / GPT-4o-mini (~Rp75.000) |
| **Storage Arsip & Backup Harian** | ~Rp25.000 | ~Rp65.000 | ~Rp65.000 |
| **Domain `.id`/`.com` (prorata)** | ~Rp20.000 | ~Rp20.000 | ~Rp20.000 |
| **Total Biaya Infrastruktur / Bln** | **~Rp182.000 - Rp204.000** | **~Rp405.000 - Rp550.000** | **~Rp710.000 - Rp910.000** |
| **Opsional: Maintenance Tim** | Rp0 / Rp1.000.000 | Rp1.000.000 - Rp1.500.000 | Rp500.000 - Rp1.000.000 |

### B. Simulasi waktu balik modal

Asumsi untuk diskusi, belum dikonfirmasi mitra. Jika selisih yang dapat dicegah mencapai 1% dari contoh omzet Rp350 juta per bulan, manfaat kotor menjadi Rp3,5 juta per bulan. Waktu administrasi tidak dihitung lagi agar manfaat tidak dihitung ganda.

| Paket | Investasi | Operasional per bulan, batas atas | Biaya tahun pertama | Waktu balik modal |
|---|---:|---:|---:|---:|
| Pilot | Rp22 juta | Rp204.000 | Rp24.448.000 | 6,7 bulan |
| Standar | Rp38 juta | Rp550.000 | Rp44.600.000 | 12,9 bulan |
| Komersial | Rp60 juta | Rp910.000 | Rp70.920.000 | 23,2 bulan |

Biaya tahun pertama = investasi + 12 × operasional. Waktu balik modal = investasi ÷ (manfaat kotor bulanan − operasional − pemeliharaan). Jika penyebut nol atau negatif, skenario tidak mencapai balik modal. Tabel mengasumsikan tanpa kontrak pemeliharaan. Pada paket standar dengan dukungan Rp1 juta per bulan, tahun pertama Rp56,6 juta dan waktu balik modal 19,5 bulan. Jangan menambahkan infrastruktur lagi pada langganan yang sudah mencakupnya.

### C. Dasar harga dan validasi pilot

Harga per modul adalah usulan penawaran. Contoh uji kelayakan internal untuk paket standar menggunakan estimasi awal 489 jam tim × Rp60.000/jam = Rp29.340.000. Sisa Rp8.660.000 dari Rp38 juta harus menutup biaya langsung lain, risiko revisi dan margin. Pada cakupan jam yang sama, pilot Rp22 juta kurang Rp7.340.000 dari biaya kerja saja. Kurangi cakupan atau sepakati subsidi sebelum menawarkan pilot. Catat jam aktual per FR dan per anggota di Notion, lalu hitung ulang. Persentase kontribusi diterapkan pada dana setelah pengeluaran bersama, sedangkan tabel pembagian sebelumnya hanya ilustrasi nilai bruto.

Ukur waktu input dan koreksi per PO, kesalahan jumlah, satuan dan harga, duplikasi serta selisih rupiah sebelum dan sesudah pilot. Bandingkan dokumen yang sama dan laporkan jumlah sampel serta biaya per dokumen yang berhasil diverifikasi.

---

## 6. Kerangka 9 Slide Presentasi (Siap Pindah ke PPT / Canva)

| Slide | Judul Slide | Poin Kunci yang Ditampilkan |
| --- | --- | --- |
| 1 | **Masalah & Konteks PT MAS** | 300-500 SKU, multi-RS, format PO variatif (PDF/Excel/Foto/WA), harga beli fluktuatif harian vs harga kontrak periode, selisih rekonsiliasi nota-invoice. |
| 2 | **Solusi: Integrated Made-to-Order ERP** | 3 peran terisolasi (Admin/Owner, Gudang bebas harga beli, Portal RS terkunci per RS) + 8 modul inti (FR-01 s/d FR-08). |
| 3 | **Pipeline Data End-to-End** | Tampilkan diagram visual dari [pipeline-ptmas.html](../architecture/pipeline-ptmas.html): Input -> Storage -> Hybrid AI/Lokal -> Staging -> PostgreSQL -> BI -> Frontend. |
| 4 | **Kenapa Hybrid AI + Parser Lokal?** | Excel/CSV gratis Rp0 lokal; PDF/Foto/WA pakai Vision LLM; manual fallback anti-macet; AI hanya mengusulkan draf (human-in-the-loop). |
| 5 | **Perbandingan 4 Kategori Teknologi AI** | Vision LLM (Gemini, Qwen-VL, GPT-4o-mini, Claude) vs Cloud OCR (Azure, Mistral, AWS, jebakan blok Google DocAI) vs Open-Source/GPU + rencana benchmark Mutiara. |
| 6 | **Demo Alur Kerja & Bukti Mesin Jalan** | Screenshot/demo singkat FR-01 s/d FR-08 di `main` (laporan PHPUnit dari commit yang didemokan, uji lokal 500 SKU/Playwright/restore SQLite, PDF Nota & Invoice, 5 grafik BI Margin berbasis nota beli aktual). |
| 7 | **Opsi Hosting & Biaya Operasional** | Matriks 8 provider (Lokal Jakarta vs Singapore vs Laravel Cloud) + 3 skenario biaya bulanan (Rp182rb - Rp910rb/bln). |
| 8 | **Harga per Fitur dan Balik Modal** | Tabel RAB 3 skenario (Rp22jt / Rp38jt / Rp60jt), skema Beli Putus vs Hybrid, serta simulasi standar 12,9 bulan sebelum pemeliharaan. |
| 9 | **Pembagian Tim & Roadmap Pilot** | Bobot kontribusi 5 anggota berbasis log Notion + 3 langkah berikutnya (Konfirmasi Q-01 s/d Q-10 bahasa umum & contoh HPP di `docs/quality/testing.md` -> 24 skenario UAT mitra -> Go-Live). |
