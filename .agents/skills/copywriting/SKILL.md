---
name: copywriting
description: Use when writing, rewriting, or improving Portal Rumah Sakit copy, ERP UI microcopy, and customer- or staff-facing text for PT MAS Supply (FoodFlow Vol 2). Applies to headlines, CTAs, feature descriptions, form labels, empty states, flash messages, modal confirmations, print/PDF headers, and status updates. Enforces strict anti-AI tone, dual-voice standards (formal-operational for Admin/Gudang ERP, clear-professional for Portal Rumah Sakit), zero Unicode emojis, and zero-hallucinated-claims.
---

# Copywriting Skill — PT MAS Supply (FoodFlow Vol 2)

Keahlian ini memandu pembuatan dan penyuntingan teks antarmuka (*copywriting* & *microcopy*) yang konkret, manusiawi, bebas klise AI (*anti-AI tells*), dan bebas emoji default untuk **PT MAS Supply** (ERP internal & Portal Rumah Sakit).

---

## 1. Konteks Produk & Batasan Fakta (Zero Hallucinated Claims)

PT MAS Supply adalah sistem **ERP Distribusi Bahan Makanan & Frozen Food Rumah Sakit** dengan **3 role aktif** (`Admin`, `Gudang`, `Customer / Portal Rumah Sakit`).

- **DILARANG mengarang statistik atau testimoni fiktif** (mis. "Dipercaya 500+ rumah sakit" atau "Hemat waktu 90%") jika tidak berasal dari data nyata sistem.
- **Gunakan fakta fungsional nyata PT MAS Supply**:
  - Rumah sakit dapat mengunggah PO harian dalam berbagai format (foto/gambar, PDF, Excel/CSV, atau teks WhatsApp) lalu melakukan **crosscheck & revisi 2 langkah** sebelum dikirim ke Admin PT MAS.
  - Admin PT MAS meninjau intake PO, memetakan SKU katalog & harga kontrak khusus per rumah sakit, lalu menerbitkan pesanan suplai (`Supply Order`).
  - Tim Gudang mengelola stok, penerimaan fisik PO vendor, kartu stok, dan pemenuhan kirim tanpa akses ke harga beli pasar (`standard_price`/`unit_price`).
  - Pengiriman menghasilkan **Nota Kirim PDF** dan direkap otomatis menjadi **Invoice Bulanan** serta **Dashboard Margin & Analitik BI** bagi Admin.

---

## 2. Standar Suara & Nada (Dual-Voice Framework)

### A. Internal ERP (`Admin` & `Gudang`)
- **Karakter:** Formal, ringkas, operasional, berorientasi tindakan (*actionable*).
- **Terminologi Baku:** `Intake PO`, `Pesanan Suplai`, `Rumah Sakit`, `Harga Kontrak`, `Harga Beli Pasar` (khusus Admin), `PO Vendor`, `Penerimaan Bahan`, `Kartu Stok`, `Nota Kirim`, `Invoice Bulanan`, `Margin BI`.
- **Contoh:**
  - Baik: *"Intake PO berhasil disetujui dan pesanan suplai diterbitkan."*
  - Baik: *"Penerimaan bahan menunggu konfirmasi fisik gudang."*
  - Baik: *"Harga kontrak belum diatur untuk item ini."*
  - Hindari: *"Hore! Pesanan baru rumah sakit berhasil masuk ke sistem cerdas kami!"*

### B. Portal Rumah Sakit (`Customer`)
- **Karakter:** Sopan, jelas, transparan, profesional B2B layanan kesehatan.
- **Terminologi Baku:** `Kirim Pesanan`, `Crosscheck Tabel Pesanan`, `Daftar Harga Kontrak`, `Riwayat & Nota`, `Invoice Bulanan`.
- **Contoh:**
  - Baik: *"Periksa hasil pembacaan otomatis sebelum dikirim ke PT MAS. Anda dapat mengubah jumlah, memilih SKU kontrak, atau menambah baris."*
  - Baik: *"Invoice bulanan siap diunduh dan diverifikasi bagian keuangan."*
  - Hindari: *"Entitas klien diwajibkan melakukan validasi payload intake guna inisiasi pemenuhan."*

---

## 3. Diagnosis Situasi Sebelum Menulis

| Situasi | Masukan | Tindakan |
|---|---|---|
| **A. Dari Awal** | Halaman/fitur baru tanpa draf | Susun teks langsung dari alur operasional nyata PT MAS Supply. |
| **B. Refinement** | Draf kasar sudah ada | Pertahankan istilah baku, rapikan struktur, hapus AI tells. |
| **C. Point Edit (Microcopy)** | Revisi label tombol, flash, badge, atau empty state | Ubah hanya elemen yang diminta secara presisi. |

---

## 4. Gerbang Tiga Pertanyaan

Uji setiap judul, deskripsi, atau CTA penting:
1. **Konkret:** Pembaca langsung paham objek fisiknya (*"Unggah PO PDF, foto, Excel, atau tempel teks WA"* > *"Solusi digitalisasi pengadaan terpadu"*).
2. **Terverifikasi:** Klaim sesuai perilaku aktual kode/fitur, bukan jargon kosong.
3. **Lolos Swap Test:** Spesifik untuk operasional suplai bahan pangan rumah sakit PT MAS, bukan teks SaaS generik.

---

## 5. Larangan Pola AI & Emoji (Strict Anti-AI Tells)

Hindari:
1. **Kontras Semu:** *"Bukan sekadar sistem ERP, melainkan mitra transformasi rantai pasok Anda."*
2. **Daftar Negasi Beruntun:** *"Tanpa ribet, tanpa repot, tanpa selisih, tanpa input manual."*
3. **Kalimat Berekor Panjang:** Menumpuk 4+ manfaat abstrak dalam satu kalimat.
4. **Retoris Terjawab Sendiri:** *"Hasilnya? Pengiriman lebih cepat."*
5. **Klise AI:** `di era digital yang serba cepat`, `solusi terdepan`, `menyelami`, `lanskap`, `bukti nyata`, `tak dapat dipungkiri`, `seamless`, `unlock the power`, `game-changer`, `robust`, `revolutionize`.
6. **Larangan Emoji Default di UI:** DILARANG menggunakan emoji Unicode pada label, tombol, modal, flash message, atau print/PDF; gunakan `<Icon name="..." />` (React) atau `<x-icon name="..." />` (Blade).

---

## 6. Standar UI Microcopy

- **Tombol Aksi (CTA):** `[Kata Kerja Aksi] + [Objek Spesifik]` — mis. `"Konfirmasi & Kirim ke PT MAS"`, `"Setujui Intake PO"`, `"Tandai Sudah Dikirim"`, `"Konfirmasi Penerimaan"`, `"Tandai Lunas"`. Hindari `"Submit"`, `"OK"`, `"Proses"`.
- **Empty States:** Nyatakan kondisi kosong + konteks singkat + tombol aksi utama bila relevan.
- **Flash / Toast:** Sebutkan objek dan hasil tindakan (mis. *"Invoice bulanan RSUD Dr. Saiful Anwar Malang berhasil ditandai lunas."*).
- **Modal Konfirmasi:** Pertanyaan langsung, jelaskan dampak transaksi/stok, dan tombol aksi tegas (mis. `"Ya, Tolak Intake PO"` / `"Batal"`).

---

## 7. Hubungan dengan Skill Lain di Workspace

- **humanizer**: Menghilangkan kalimat kaku/robotik pada teks panjang atau dokumentasi.
- **frontend-design** & **impeccable**: Menjaga hierarki visual, tipografi (`Plus Jakarta Sans` + `Inter`), dan kualitas UX komponen React TSX + Tailwind v3.
- **web-design-guidelines**: Memastikan semantik HTML dan aksesibilitas WCAG terpenuhi.
