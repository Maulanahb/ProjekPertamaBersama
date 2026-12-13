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

<body class="overflow-x-clip bg-white font-sans text-ink antialiased" x-data="{ mobileMenuOpen: false, scrolled: false }" @scroll.window="scrolled = window.scrollY > 20" @keydown.escape.window="mobileMenuOpen = false">

    {{-- ===== STRIP FOODFLOW (ikut tergulung) ===== --}}
    <div class="bg-ink px-4 py-1 text-center text-small text-white/90 print:hidden">
        Sistem dapur ini dibuat oleh tim <strong class="font-semibold text-white">FoodFlow</strong>, ERP untuk katering dan dapur sentral.
        <a href="#alur" class="ml-1 inline-flex min-h-[44px] items-center font-semibold text-sky-200 underline underline-offset-4 hover:text-white">Lihat cara kerjanya</a>
    </div>

    {{-- ===== NAVBAR ===== --}}
    <header>
        <a href="#konten-utama" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-full focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white focus:shadow-lg">Loncat ke konten utama</a>
        <nav aria-label="Navigasi Utama"
            class="fixed left-1/2 top-11 z-50 w-[calc(100%-1.5rem)] max-w-6xl -translate-x-1/2 rounded-full border border-line transition-[top,background-color,box-shadow] duration-300 print:hidden sm:top-12 sm:w-[calc(100%-3rem)]"
            :class="scrolled ? '!top-3 sm:!top-4 bg-white/95 shadow-[0_10px_30px_-10px_rgba(29,78,216,0.25)] backdrop-blur-md' : 'bg-white/85 shadow-sm backdrop-blur-md'">
            <div class="grid h-14 grid-cols-[auto_1fr] items-center gap-3 pl-3 pr-2 sm:h-16 sm:pl-4 sm:pr-3 lg:grid-cols-[1fr_auto_1fr] lg:pl-5">

                {{-- Brand: FoodFlow (nama mitra jadi teks kecil) --}}
                <a href="#beranda" class="flex min-h-[44px] min-w-0 items-center gap-2.5 justify-self-start" @click="mobileMenuOpen = false" aria-label="FoodFlow, ke beranda">
                    <span class="flex h-10 w-12 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-white p-1 sm:h-11 sm:w-14">
                        <x-brand-logo class="h-full w-full object-contain" />
                    </span>
                    <span class="min-w-0 leading-tight">
                        <span class="block truncate font-display text-body font-bold text-ink sm:text-h3">FoodFlow</span>
                        <span class="hidden truncate text-small text-muted sm:block">{{ $mitra['nama'] }} · {{ $mitra['kota'] }}</span>
                    </span>
                </a>

                <div class="hidden items-center gap-1 lg:flex">
                    @foreach ($nav as [$href, $label])
                    <a href="{{ $href }}" class="inline-flex min-h-[44px] items-center whitespace-nowrap rounded-full px-3 py-2 text-body font-medium text-slate-700 transition hover:bg-primary/10 hover:text-primary xl:px-4">{{ $label }}</a>
                    @endforeach
                </div>

                <div class="hidden justify-self-end lg:block">
                    <a href="{{ $mitra['wa'] ?: '#kontak' }}" class="{{ $btnPrimary }} !px-5 !py-2.5"><x-icon name="arrow" class="h-4 w-4" /> Pesan Katering</a>
                </div>

                <button type="button" class="flex h-11 w-11 items-center justify-center justify-self-end rounded-full text-ink transition hover:bg-primary/10 hover:text-blue-700 lg:hidden"
                    @click="mobileMenuOpen = !mobileMenuOpen" aria-label="Menu" :aria-expanded="mobileMenuOpen">
                    <x-icon name="menu" class="h-6 w-6" x-show="!mobileMenuOpen" />
                    <x-icon name="close" class="h-6 w-6" x-show="mobileMenuOpen" x-cloak />
                </button>
            </div>

            <div x-show="mobileMenuOpen" x-cloak
                x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 -translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                @click.outside="mobileMenuOpen = false"
                class="absolute inset-x-0 top-full mt-2 rounded-3xl border border-line bg-white p-3 shadow-popover lg:hidden">
                <div class="flex flex-col gap-1">
                    @foreach ($nav as [$href, $label])
                    <a href="{{ $href }}" @click="mobileMenuOpen = false" class="flex min-h-[44px] items-center rounded-full px-4 py-3 text-body font-medium text-slate-700 transition hover:bg-primary/10 hover:text-blue-700">{{ $label }}</a>
                    @endforeach
                    <a href="{{ $mitra['wa'] ?: '#kontak' }}" @click="mobileMenuOpen = false" class="{{ $btnPrimary }} mt-2">Pesan Katering</a>
                </div>
            </div>
        </nav>
    </header>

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
                        <a href="{{ $mitra['wa'] }}" class="{{ $btnPrimary }}"><x-icon name="arrow" class="h-5 w-5" /> Pesan via WhatsApp</a>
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

    {{-- ===== FOOTER ===== --}}
    <footer class="overflow-hidden bg-ink text-white/80">
        <div class="mx-auto w-full max-w-[120rem] px-6 pb-8 pt-14 sm:px-10 lg:px-16">
            <div class="flex flex-col gap-10 lg:flex-row lg:justify-between lg:gap-12">
                <div class="max-w-sm">
                    <div class="mb-4 flex items-center gap-3">
                        @if ($mitra['logo'])
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white p-2">
                            <img src="{{ asset($mitra['logo']) }}" alt="" class="h-full w-full object-contain" loading="lazy">
                        </span>
                        @endif
                        <div class="font-display text-h3 text-white">{{ $mitra['nama'] }}</div>
                    </div>
                    <p class="text-small leading-relaxed">{{ $mitra['tagline'] }}</p>
                </div>

                <div>
                    <h3 class="mb-4 text-body font-semibold text-white">Navigasi Halaman</h3>
                    <ul class="space-y-1">
                        @foreach ($nav as [$href, $label])
                        <li><a href="{{ $href }}" class="inline-flex min-h-[44px] items-center text-body transition hover:text-white">{{ $label }}</a></li>
                        @endforeach
                        @if (Route::has('pages.about-foodflow'))
                        <li><a href="{{ route('pages.about-foodflow') }}" class="inline-flex min-h-[44px] items-center text-body transition hover:text-white">Tentang FoodFlow</a></li>
                        @endif
                        @if (Route::has('pages.features-foodflow'))
                        <li><a href="{{ route('pages.features-foodflow') }}" class="inline-flex min-h-[44px] items-center text-body transition hover:text-white">Fitur FoodFlow ERP</a></li>
                        @endif
                    </ul>
                </div>

                <div>
                    <h3 class="mb-4 text-body font-semibold text-white">Kontak Dapur Sentral</h3>
                    <ul class="space-y-1 text-small leading-relaxed">
                        <li class="max-w-[16rem] py-1.5">{{ $mitra['alamat'] }}</li>
                        <li class="py-1 text-white/75">{{ $mitra['jam'] }}</li>
                        <li><a href="tel:{{ $mitra['telp_href'] }}" class="inline-flex min-h-[44px] items-center transition hover:text-white">{{ $mitra['telp'] }}</a></li>
                        <li><a href="mailto:{{ $mitra['email'] }}" class="inline-flex min-h-[44px] items-center transition hover:text-white">{{ $mitra['email'] }}</a></li>
                    </ul>
                </div>

                <div class="max-w-xs">
                    <h3 class="mb-4 text-body font-semibold text-white">Standar &amp; Mutu Usaha</h3>
                    <ul class="space-y-2.5">
                        @foreach ($standar as $std)
                        <li class="flex items-start gap-2 text-small"><x-icon name="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-sky-300" /><span>{{ $std }}</span></li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="mt-8 flex flex-col items-center gap-3">
                <span class="text-label uppercase text-slate-300">Didukung oleh</span>

                <a href="{{ Route::has('pages.about-foodflow') ? route('pages.about-foodflow') : '#beranda' }}" class="inline-flex items-center gap-2.5 rounded-xl border border-white/15 bg-white/10 px-4 py-2 text-white shadow-sm transition hover:bg-white/15">
                    <span class="flex h-8 w-10 items-center justify-center rounded-lg bg-white p-1 shadow-sm">
                        <x-brand-logo loading="lazy" class="h-full w-full" />
                    </span>
                    <span class="font-display text-h3 font-semibold text-white">FoodFlow</span>
                </a>
            </div>
        </div>
    </footer>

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