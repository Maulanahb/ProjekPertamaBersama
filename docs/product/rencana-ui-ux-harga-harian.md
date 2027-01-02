# Rencana UI/UX harga beli harian dan draf kontrak RS

31 Desember 2026 · **Selesai diimplementasikan** · Contoh angka memakai data simulasi

**Tujuan** — Pak Iwan bisa mengecek harga beli hari ini, menelusuri perubahan harga satu bahan, lalu menentukan sendiri harga kontrak per bahan untuk RS yang dipilih.

**Keputusan** — Rentang pembelian bebas dipilih (maksimal 366 hari inklusif). Tampilkan acuan dan simulasi margin. Pemilik menentukan harga setiap bahan. Pada implementasi final, analisis harga beli dipisahkan menjadi menu **Harga Beli** (`/admin/purchase-prices`) tepat di atas **Harga Jual** (`/admin/price-periods`) agar kontrak dan analisis pembelian tidak bercampur.

## 1. Masuk melalui Harga Beli

Sediakan menu khusus pemilik **Harga Beli** tepat di atas **Harga Jual** dengan dua tab: **Per bahan** (grafik harga harian + MA 7 hari tertimbang volume pada jendela `[H-6..H]`, garis terputus saat jeda > 6 hari tanpa pembelian) dan **Belanja harian** (daftar seluruh bahan aktif per tanggal). URL lama `/admin/price-periods?tab=daily` dialihkan ke `/admin/purchase-prices?tab=daily` khusus pemilik. Dari Belanja & Packing, tautan **Cek harga hari ini** tampil khusus `isOwner` (`super_admin`) dan membuka tab harian. Akses harian tidak perlu diawali pemilihan RS karena harga beli berasal dari pembelian usaha; RS baru dipilih saat menyusun draf di **Harga Jual**.

| Pekerjaan | Langkah | Hasil |
|---|---|---|
| Telusuri harga | Buka Harga Beli tab **Per bahan**, pilih bahan & rentang, buka rincian tanggal | Tren harian, MA 7 hari tertimbang volume, dan rincian nota/catatan |
| Cek belanja | Buka Harga Beli tab **Belanja harian**, pilih tanggal, cari bahan | Terlihat harga, jumlah dan sumber hari itu |
| Susun kontrak | Pilih Gunakan rentang di draf, pilih RS dan periode berlaku | Semua bahan memakai rentang acuan yang sama. Harga jual tetap utuh (bila draf kotor, muncul dialog konfirmasi) |
| Ubah acuan dari draf | Pilih rentang, tekan Terapkan acuan | Ringkasan, grafik dan simulasi mengikuti tanggal yang sama |

## 2. Harga beli harian

Sketsa desktop dengan contoh tanggal 3 Desember 2026. Tanggal awal mengikuti hari ini.

```text
Harga Jual      Periode harga    [Harga beli harian]

[Hari ini]  [3 Des 2026]    [Cari bahan ...]    [Semua sumber]

Bahan             Dibeli     Beli rata-rata     Catatan pasar     Sumber
Ayam / kg          20 kg          Rp38.000                 —     2 nota
Telur / kg         15 kg          Rp29.000          Rp29.500     1 nota
Cabai / kg             —                 —          Rp55.000     Manual

                                              [Catat harga pasar]
```

- Urutkan bahan yang ada pembelian atau catatan lebih dahulu. Pencarian tetap menjangkau katalog aktif agar harga pertama mudah dicatat. Sediakan filter Semua sumber, Ada nota, Hanya catatan dan Belum dicatat.
- Gunakan tanggal pembelian aktual. Tampilkan jumlah dan harga rata-rata tertimbang dari nota terkonfirmasi. Dua nota berbeda pada hari yang sama tetap bisa dibuka satu per satu. Hari tanpa transaksi tampil dengan tanda pisah dan keterangan saat dibuka.
- **Catat harga pasar** membuka isian tanggal, bahan, satuan, harga dan catatan. Saat dibuka dari baris, isi tanggal dan bahan lebih dahulu. Untuk tanggal lampau, tampilkan tanggal lengkap di tombol simpan agar pengguna bisa mengeceknya.
- **Koreksi catatan** memperlihatkan nilai lama, harga baru dan alasan wajib. Simpan versi lama, waktu serta pelakunya. Tampilkan satu catatan aktif per bahan, satuan dan tanggal. Setelah berhasil, kembali ke baris yang berubah. Jika gagal, pertahankan isian dan sediakan Coba lagi.
- **Batas penting** — Koreksi berlaku untuk catatan manual. Nota terkonfirmasi terkunci. Tampilkan tautan Lihat nota untuk memeriksa kesalahan sumber. Catatan manual tidak menimpa harga master hari ini, stok, HPP, nota, invoice atau kontrak. Form harga pasar yang ada memperbarui harga master sehingga perilaku itu perlu dipisahkan sebelum dipakai untuk catatan bertanggal.

## 3. Riwayat satu bahan

Nama bahan membuka panel rincian di samping daftar. Di HP, panel memakai layar penuh dengan tombol Kembali. Saat ditutup, pulihkan tanggal, pencarian, posisi gulir dan fokus ke nama bahan.

1. Di bagian atas tampilkan nama dan satuan, misalnya **Ayam per kg**. Mulai dari bulan tanggal yang sedang diperiksa sampai akhir bulan atau hari ini, mana yang lebih awal.
2. Sediakan pilihan **7 hari terakhir**, **Bulan ini**, **Bulan lalu** dan **Pilih tanggal**. Tampilkan tanggal awal dan akhir lengkap saat rentang melintasi tahun. Kedua batas ikut dihitung. Tolak tanggal terbalik atau masa depan dan jelaskan di dekat isian.
3. Tonjolkan rata-rata tertimbang, total jumlah, jumlah nota dan hari pembelian. Susulkan harga terendah, tertinggi dan grafik harian. Beri jeda pada hari tanpa pembelian. Tabel tanggal di bawah grafik menyediakan informasi yang sama tanpa perlu mengarahkan kursor.
4. Buka satu tanggal untuk melihat pemasok, nomor nota, kuantitas dan harga per satuan. Pisahkan catatan pasar saat membandingkan dengan nota. Jika ada beberapa harga pada tanggal terakhir dan urutannya tidak pasti, tampilkan rentangnya.
5. **Gunakan rentang di draf** membawa tanggal acuan dan memfokuskan bahan tersebut di draf. Jika ada draf terbuka, tunjukkan RS dan periode tujuannya sebelum kembali. Jika belum, buka pembuatan draf dan minta pengguna memilih cakupan. Jangan membuat atau menerbitkan kontrak otomatis.

## 4. Draf kontrak dan simulasi

Pakai ulang formulir Harga Jual. Ganti acuan tetap bulan sebelumnya dengan pilihan tanggal yang sama untuk tabel dan rincian grafik. Bedakan masa berlaku kontrak dari rentang pembelian melalui label dan posisi.

```text
Draf harga · RS Contoh
Berlaku untuk RS     [11 Des 2026] sampai [31 Des 2026]
Acuan pembelian      [ 1 Des 2026] sampai [ 3 Des 2026]  [Terapkan acuan]

Bahan          Acuan beli     Periode lalu     Harga baru      Est. margin
Ayam / kg        Rp38.875         Rp45.000       [46.000]           15,49%
  3 hari beli · 80 kg · Rp35.000–Rp40.000                 [Lihat riwayat]
  Target margin [15]%     Saran Rp45.736/kg              [Pakai saran]

                                                            [Simpan draf]
```

- **Bawaan** — Bulan kalender sebelum awal kontrak. Kontrak Januari 2027 memakai Desember 2026 sejauh data tersedia. Jika rentang diatur manual, pertahankan saat masa berlaku berubah. Sediakan Kembali ke bulan sebelumnya. Perubahan acuan tidak mengubah tanggal berlaku maupun harga yang diketik.
- **Fokus per bahan** — Tampilkan simulasi pada baris yang dibuka. Input target margin kosong pada awalnya. Angka 15% di sketsa hanya contoh. Tampilkan harga saran, dasar hitung, dan perkiraan margin dari harga baru. Pak Iwan boleh mengetik nilai sendiri atau menekan Pakai saran untuk satu baris. Jika menimpa isian, sediakan Urungkan. Tidak ada pengisian massal.
- **Perhitungan contoh** — 10 kg × Rp35.000, 50 kg × Rp40.000, dan 20 kg × Rp38.000 menghasilkan Rp3.110.000 ÷ 80 kg = **Rp38.875/kg**. Saran dengan target 15% adalah Rp38.875 ÷ 0,85, dibulatkan ke atas menjadi **Rp45.736/kg**. Harga pilihan Rp46.000 menghasilkan (46.000 − 38.875) ÷ 46.000 = **15,49%**.
- **Arti angka** — Labeli sebagai estimasi margin terhadap harga beli. Ongkir, susut dan biaya lain belum diperhitungkan. Pakai transaksi terkonfirmasi dengan satuan setara. Catatan pasar manual menjadi pembanding terpisah dan tidak menambah bobot pembelian. Tampilkan jumlah transaksi yang dikecualikan beserta alasannya.
- **Simpan dan terbitkan** — Simpan draf mempertahankan harga pilihan dan rentang acuan pemilik agar bisa ditinjau lagi. Muat ulang data pembelian saat draf dibuka dan beri waktu pembaruan. Jika acuan berubah, minta pemilik meninjau ulang, pertahankan harga pilihannya. Terbitkan tetap tindakan terpisah dengan ringkasan RS, tanggal, perubahan, barang kosong dan Rp0. Kontrak terbit tetap terkunci.

## 5. Kondisi yang harus terlihat

| Kondisi | Respons antarmuka |
|---|---|
| Tanggal baru dipilih, belum diterapkan | Tampilkan rentang aktif dan pesan “Rentang baru belum diterapkan”. Tahan Pakai saran sampai data sesuai |
| Memuat, gagal atau respons terlambat | Pertahankan isian harga jual. Abaikan respons rentang lama. Tawarkan Coba lagi tanpa menampilkan hasil lama sebagai acuan baru |
| Tidak ada nota yang sesuai | “Belum ada pembelian terkonfirmasi pada rentang ini.” Tawarkan Ubah rentang. Harga manual tetap bisa diisi, saran dan margin tidak tersedia |
| Target di luar 0% hingga kurang dari 100% | Jelaskan batas pada kolom target dan tahan saran. Harga jual kosong mengecualikan bahan, Rp0 tetap nol dan tidak menghitung persentase margin |
| Ada catatan yang belum disimpan | Saat berpindah tanggal atau menutup panel, tawarkan Simpan, Buang perubahan atau Kembali mengedit |
| Harga di bawah acuan | Tampilkan teks “Di bawah harga beli acuan” dan selisih per satuan. Keputusan harga tetap pada pemilik |

## 6. Tampilan dan akses

- Ikuti [sistem desain PT MAS](../../DESIGN.md). Gunakan Inter, bidang terang, aksi utama merah, fokus hijau, angka rata kanan dan lebar digit seragam. Gunakan teks untuk menjelaskan status. Pertahankan filter harga kosong, berubah dan Rp0 di draf.
- Di desktop, pertahankan kepala tabel dan nama bahan saat menggulir. Di HP, susun nama dan satuan di atas harga, sumber dan tombol rincian. Tampilkan isian harga baru dekat acuannya. Hindari tabel 31 kolom. Pastikan semua kontrol berlabel, dapat dipakai dengan keyboard dan memiliki fokus terlihat.
- Hanya pemilik melihat buku harga, data acuan pembelian, simulasi margin dan tindakan terbitkan. Admin operasional tetap dapat mengelola draf sesuai izin. Gudang tetap memasukkan harga belanja melalui alur yang ada. Portal RS serta dokumen penawaran tidak menerima data internal. Terapkan batas tersebut pada data yang dikirim server.

## 7. Urutan validasi sebelum implementasi

- [ ] **Rentang di draf** — Uji draf Januari dengan acuan Desember, lalu kontrak 11–31 Desember dengan acuan 1–3 Desember. Mengganti rentang memperbarui tabel dan grafik tanpa mengubah tanggal kontrak atau harga yang sudah diisi.
- [ ] **Buku harian** — Temukan dua nota ayam pada tanggal yang sama, buka masing-masing, koreksi catatan pasar kemarin dan periksa jejak perubahan. Rata-rata pembelian dan harga master tetap sama.
- [ ] **Simulasi** — Reproduksi contoh Rp38.875, Rp45.736 dan 15,49%. Uji harga kosong, Rp0, data tidak tersedia dan satuan yang tidak bisa dikonversi. Pakai saran lalu urungkan tanpa mengubah bahan lain.
- [ ] **Uji bersama Pak Iwan** — Di laptop 1024 dan 1440 piksel serta HP 360–390 piksel, minta beliau mencari harga beli, memilih rentang dan menyimpan harga sendiri tanpa menghitung di luar aplikasi. Pastikan beliau dapat menyebutkan tanggal berlaku kontrak dan tanggal acuan dengan benar.

**Bagian yang dipakai ulang** — [Draf Harga Jual](../../resources/js/Pages/PricePeriods/Index.tsx), [panel acuan](../../resources/js/Pages/PricePeriods/PurchaseReferencePanel.tsx), [perhitungan riwayat](../../app/Services/PtMas/MarginAnalyticsService.php) dan [pencatatan pasar saat ini](../../app/Http/Controllers/MarginDashboardController.php). Rencana ini belum mengubah aplikasi.
