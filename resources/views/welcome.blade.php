@php
// ============ DATA MITRA: terpusat dari config/mitra.php ============
$mitraConfig = config('mitra');
$mitra = [
    'nama' => $mitraConfig['name'],
    'kota' => $mitraConfig['city'],
    'logo' => $mitraConfig['logo'],
    'wa' => $mitraConfig['whatsapp_url'],
    'telp' => $mitraConfig['phone_display'],
    'telp_href' => $mitraConfig['phone_href'],
    'email' => $mitraConfig['email'],
    'alamat' => $mitraConfig['address'],
    'jam' => $mitraConfig['hours_label'],
    'hero_kata' => 'Katering', // kata raksasa di hero
    'tagline' => 'Katering nasi kotak, prasmanan, dan acara instansi dari dapur di Kediri.',
];

// Urutan disamakan dengan urutan section di halaman. Dipakai di navbar, menu mobile, dan footer.
$nav = [
    ['#beranda', 'Beranda'],
    ['#menu-pilihan', 'Menu & Paket'],
    ['#keunggulan', 'Kelebihan Sistem'],
    ['#alur', 'Cara Kerja'],
    ['#kontak', 'Kontak'],
];

// Sesuaikan angka dengan data riil mitra sebelum dipublikasikan
$stats = [
    ['package', '1.500+', 'Porsi / Hari', 'Rata-rata produksi harian'],
    ['users', '14+', 'Instansi & Mitra', 'Sekolah, korporat & event'],
    ['check', '99.2%', 'Ketepatan Waktu', 'Pengiriman sebelum acara'],
    ['clock', $mitraConfig['hours_opens'].'–'.$mitraConfig['hours_closes'], 'Jam Operasional', 'Setiap hari'],
];
$profile = [
['Nama Unit Usaha', 'Dapur Sentral '.$mitra['nama']],
['Wilayah Layanan', 'Kota '.$mitra['kota'].' & Wilayah Sekitarnya'],
['Kapasitas Dapur', 'Maksimal 2.000 porsi per hari'],
['Jadwal Operasional', $mitra['jam']],
['Standar Sanitasi', 'Sertifikasi Laik Higiene Sanitasi Jasa Boga'],
['Jenis Layanan', 'Nasi Kotak, Prasmanan Event, Katering Instansi'],
];
$groups = [
['Karbohidrat Pilihan', 'Nasi Liwet, Nasi Kuning, Kentang', '±250 kkal'],
['Protein Unggulan', 'Ayam Bakar, Rendang, Ikan Dori', '±180 kkal'],
['Sayuran Segar', 'Capcay, Tumis Buncis, Sayur Asem', '±40 kkal'],
['Buah & Pencuci Mulut', 'Semangka, Melon, Puding Buah', '±60 kkal'],
['Minuman Pelengkap', 'Infused Water, Jus Buah, Teh Dingin', '±75 kkal'],
];
$packages = [
['Paket Reguler', 'Nasi Kotak Harian', 22000, ['Nasi putih pulen (200g)', 'Ayam goreng laos gurih (85g)', 'Tumis buncis wortel bakso', 'Kerupuk udang renyah', 'Air mineral & buah pisang']],
['Paket Premium', 'Corporate Buffet / Prasmanan', 45000, ['Nasi liwet / nasi putih wangi', 'Daging sapi rendang empuk (90g)', 'Kakap asam manis krispi', 'Capcay kuah seafood spesial', 'Puding cokelat vla vanila']],
['Paket Sehat', 'Healthy Box Gizi Seimbang', 28000, ['Nasi merah organik (180g)', 'Dada ayam panggang rosemary', 'Tahu bacem kukus rendah lemak', 'Salad sayur saus wijen sangrai', 'Jus jeruk murni tanpa gula']],
];
$standar = ['Sertifikat Laik Higiene Sanitasi Jasa Boga', 'Standar Keamanan Pangan Olahan Siap Saji', 'Formula Resep Terstandarisasi Chef', 'Audit Mutasi Stok Realtime & Transparan', 'Perlindungan Privasi Data Pelanggan'];

$btnPrimary = 'inline-flex items-center justify-center gap-2 rounded-full bg-primary px-6 py-3 text-body font-semibold text-white transition hover:bg-primary-container hover:shadow-glow active:scale-[0.98]';
$btnLight = 'inline-flex items-center justify-center gap-2 rounded-full bg-white px-6 py-3 text-body font-semibold text-primary shadow-sm border border-line transition hover:bg-sky-50 active:scale-[0.98]';

// Judul tab dibuat pendek supaya tidak terpotong
$judul = 'FoodFlow — Dapur Sentral Katering '.$mitra['kota'];
$deskripsi = 'FoodFlow ERP Katering — '.$mitra['nama'].' melayani nasi kotak, prasmanan, dan acara di '.$mitra['kota'].' dengan operasional dapur terpadu.';
$seoSchema = [
'@context' => 'https://schema.org',
'@graph' => [
['@type' => 'WebSite', '@id' => url('/').'#website', 'url' => url('/'), 'name' => 'FoodFlow — '.$mitra['nama'], 'alternateName' => ['FoodFlow', 'FoodFlow ERP', $mitra['nama']], 'inLanguage' => 'id-ID'],
[
'@type' => 'SoftwareApplication', '@id' => url('/').'#software',
'name' => 'FoodFlow ERP', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'url' => url('/'),
],
[
'@type' => 'FoodEstablishment', '@id' => url('/').'#organization',
'name' => $mitra['nama'], 'url' => url('/'), 'telephone' => '+'.ltrim($mitra['telp_href'], '+'), 'email' => $mitra['email'],
'image' => asset('images/og-foodflow.png'), 'servesCuisine' => 'Indonesian Catering',
'priceRange' => 'Rp'.number_format(min(array_column($packages, 2)), 0, ',', '.').' - Rp'.number_format(max(array_column($packages, 2)), 0, ',', '.'),
'address' => ['@type' => 'PostalAddress', 'streetAddress' => $mitra['alamat'], 'addressLocality' => $mitra['kota'], 'addressCountry' => 'ID'],
'openingHoursSpecification' => [['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $mitraConfig['hours_days'], 'opens' => $mitraConfig['hours_opens'], 'closes' => $mitraConfig['hours_closes']]],
'hasOfferCatalog' => ['@type' => 'OfferCatalog', 'name' => 'Paket Katering '.$mitra['nama'], 'itemListElement' => array_map(fn ($p) => ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => $p[0].' — '.$p[1]], 'price' => (string) $p[2], 'priceCurrency' => 'IDR'], $packages)],
],
],
];
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $judul }}</title>

    <meta name="theme-color" content="#1D4ED8">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('images/Logo.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/Logo.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">

    <x-seo-meta :title="$judul" :description="$deskripsi"
        keywords="FoodFlow, FoodFlow ERP, FoodFlow katering, katering {{ $mitra['kota'] }}, nasi kotak {{ $mitra['kota'] }}, prasmanan, katering instansi, {{ $mitra['nama'] }}"
        :canonical="url('/')" robots="index, follow" />

    <script type="application/ld+json">
        {!! json_encode($seoSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    @if (file_exists(public_path('images/hero/katering-mobile.webp')) && file_exists(public_path('images/hero/katering.webp')))
    <link rel="preload" as="image" type="image/webp" imagesrcset="{{ asset('images/hero/katering-mobile.webp') }} 768w, {{ asset('images/hero/katering.webp') }} 1220w" imagesizes="100vw" fetchpriority="high">
    @endif
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Anton&family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&family=Plus+Jakarta+Sans:wght@600;700&display=swap">
    <link data-async-font rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anton&family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&family=Plus+Jakarta+Sans:wght@600;700&display=swap" media="print">
    <noscript>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anton&family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&family=Plus+Jakarta+Sans:wght@600;700&display=swap">
    </noscript>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        [x-cloak] {
            display: none !important;
        }

        html {
            scroll-behavior: smooth;
        }

        .reveal,
        .reveal-group>* {
            opacity: 0;
            transform: translateY(24px);
            transition: opacity .55s ease, transform .55s ease;
        }

        .reveal.visible,
        .reveal-group.visible>* {
            opacity: 1;
            transform: none;
        }

        .reveal-group.visible>*:nth-child(2) {
            transition-delay: .08s;
        }

        .reveal-group.visible>*:nth-child(3) {
            transition-delay: .16s;
        }

        .reveal-group.visible>*:nth-child(4) {
            transition-delay: .24s;
        }

        .reveal-group.visible>*:nth-child(5) {
            transition-delay: .32s;
        }

        @media (prefers-reduced-motion: reduce) {

            html {
                scroll-behavior: auto;
            }

            .reveal,
            .reveal-group>* {
                opacity: 1;
                transform: none;
                transition: none;
            }
        }
    </style>
</head>

<body class="overflow-x-clip bg-white font-sans text-ink antialiased">

    {{-- ===== STRIP FOODFLOW (ikut tergulung) ===== --}}
    <div class="bg-ink px-4 py-1 text-center text-small text-white/90 print:hidden">
        Sistem dapur ini dibuat oleh tim <strong class="font-semibold text-white">FoodFlow</strong>, ERP untuk katering dan dapur sentral.
        <a href="{{ route('pages.features-foodflow') }}" class="ml-1 inline-flex min-h-[44px] items-center font-semibold text-sky-200 underline underline-offset-4 hover:text-white">Lihat fitur lengkapnya</a>
    </div>

    {{-- ===== NAVBAR PUBLIK BERSAMA ===== --}}
    <x-public-header active="home" />

    <main id="konten-utama">

        {{-- Tiap section dibungkus elemen ber-id agar link navbar selalu nyambung.
             Kalau komponen di dalamnya sudah punya id yang sama, hapus salah satunya. --}}

        {{-- ===== HERO: foto penuh + judul raksasa ===== --}}
        <div id="beranda" class="scroll-mt-24">
            <x-mitra.hero :mitra="$mitra" />
        </div>

        {{-- ===== MENU PILIHAN (carousel) ===== --}}
        <div id="menu-pilihan" class="scroll-mt-24">
            <x-mitra.menu :mitra="$mitra" />
        </div>

        {{-- ===== KEUNGGULAN SISTEM ===== --}}
        <div id="keunggulan" class="scroll-mt-24">
            <x-mitra.keunggulan />
        </div>

        {{-- ===== CARA KERJA (alur terintegrasi) ===== --}}
        <div id="alur" class="scroll-mt-24">
            <x-mitra.alur :mitra="$mitra" />
        </div>

        {{-- ===== PESAN + PORTAL PETUGAS (kiri: pesan, kanan: portal) ===== --}}
        <section id="kontak" class="relative scroll-mt-24 overflow-hidden bg-gradient-to-br from-wash-from via-wash-via to-wash-to py-20">
            {{-- Bercak cahaya --}}
            <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
                <div class="absolute -right-40 top-24 h-[520px] w-[520px] rounded-full bg-primary-container/20 blur-3xl"></div>
                <div class="absolute -bottom-24 -left-28 h-96 w-96 rounded-full bg-cyan-ops/20 blur-3xl"></div>
            </div>

            {{-- Sambungan dari section Cara Kerja --}}
            <div class="pointer-events-none absolute inset-x-0 top-0 h-48 bg-gradient-to-b from-canvas to-transparent" aria-hidden="true"></div>

            <div class="relative z-10 mx-auto grid max-w-6xl items-center gap-10 px-4 sm:px-6 lg:grid-cols-2 lg:gap-16 lg:px-8">
                {{-- Kiri: ajakan memesan --}}
                <div class="text-center lg:text-left">
                    <h2 class="reveal mb-4 font-display text-3xl font-bold text-ink sm:text-4xl">Siap Memesan Katering<br class="hidden sm:block"> untuk Acara Anda?</h2>
                    <p class="reveal mx-auto mb-8 max-w-lg text-body text-slate-700 lg:mx-0">Hubungi kami untuk konsultasi menu, jumlah porsi, dan jadwal kirim. Pesanan dicatat langsung di sistem sehingga tidak ada yang terlewat.</p>
                    <div class="reveal mb-8 flex flex-wrap justify-center gap-3 lg:justify-start">
                        @if ($mitra['wa'])
                        <a href="{{ $mitra['wa'] }}" target="_blank" rel="noopener noreferrer" class="{{ $btnPrimary }}"><x-icon name="arrow" class="h-5 w-5" /> Pesan via WhatsApp</a>
                        @endif
                        <a href="tel:{{ $mitra['telp_href'] }}" class="{{ $mitra['wa'] ? 'inline-flex items-center justify-center gap-2 rounded-full border border-primary/30 bg-white/80 px-6 py-3 text-body font-semibold text-primary transition hover:bg-white' : $btnPrimary }}">{{ $mitra['telp'] }}</a>
                        <a href="mailto:{{ $mitra['email'] }}" class="inline-flex items-center justify-center gap-2 rounded-full border border-primary/30 bg-white/80 px-6 py-3 text-body font-semibold text-primary transition hover:bg-white">{{ $mitra['email'] }}</a>
                    </div>
                    <ul class="reveal space-y-1.5 text-small text-slate-700">
                        <li>{{ $mitra['alamat'] }}</li>
                        <li class="flex items-center justify-center gap-2 lg:justify-start"><x-icon name="clock" class="h-4 w-4 text-primary" /> {{ $mitra['jam'] }}</li>
                    </ul>
                </div>

                {{-- Kanan: portal petugas --}}
                <div class="reveal w-full max-w-md justify-self-center rounded-card border border-line bg-white p-6 text-left shadow-popover sm:p-8 lg:justify-self-end">
                    <div class="mb-1 flex items-center gap-2 text-label uppercase text-primary"><x-icon name="lock" class="h-3.5 w-3.5" /> Portal Petugas Dapur</div>
                    <p class="mb-5 text-small text-muted">Khusus staf yang akunnya sudah didaftarkan Admin: Admin, Gudang, Produksi, dan Owner.</p>
                    @auth
                    <a href="{{ route('dashboard') }}" class="{{ $btnPrimary }} w-full"><x-icon name="grid" class="h-5 w-5" /> Buka Dashboard Saya</a>
                    @else
                    @if (Route::has('login'))
                    <a href="{{ route('login') }}" class="{{ $btnPrimary }} w-full"><x-icon name="arrow" class="h-5 w-5" /> Login Petugas</a>
                    @endif
                    @if (Route::has('auth.google'))
                    <a href="{{ route('auth.google') }}" class="mt-3 inline-flex w-full items-center justify-center gap-2.5 rounded-full border border-line bg-white px-6 py-3 text-body font-medium text-ink transition hover:bg-canvas"><x-icon name="key" class="h-4 w-4" /> Masuk dengan Google SSO</a>
                    @endif
                    @endauth
                </div>
            </div>
        </section>
    </main>

    {{-- ===== FOOTER PUBLIK BERSAMA ===== --}}
    <x-public-footer />

    <script>
        // Munculkan elemen saat mendekati viewport; fallback agar tidak pernah blank
        (function() {
            const targets = document.querySelectorAll('.reveal, .reveal-group');
            if (!('IntersectionObserver' in window)) {
                targets.forEach((el) => el.classList.add('visible'));
                return;
            }
            const io = new IntersectionObserver((entries) => {
                entries.forEach((e) => {
                    if (e.isIntersecting) {
                        e.target.classList.add('visible');
                        io.unobserve(e.target);
                    }
                });
            }, {
                threshold: 0.02,
                rootMargin: '120px 0px'
            });
            targets.forEach((el) => io.observe(el));
        })();
    </script>
</body>

</html>