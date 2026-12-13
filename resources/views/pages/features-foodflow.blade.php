@php
    $pageTitle = 'Fitur FoodFlow ERP — Pesanan, Resep Gizi, Stok Gudang & Laporan Katering';
    $pageDescription = 'Jelajahi fitur lengkap FoodFlow ERP katering: pesanan, kalkulator resep dan gizi, PO bahan baku, kartu stok, realisasi masak, hingga laporan PDF.';
    $modules = [
        [
            'title' => 'Pesanan Catering & Konfirmasi',
            'desc' => 'Catat pesanan nasi kotak, prasmanan, dan instansi lengkap dengan subtotal otomatis, tanggal kirim, dan status konfirmasi yang langsung terhubung ke jadwal produksi.',
        ],
        [
            'title' => 'Recipe Builder & Informasi Nilai Gizi',
            'desc' => 'Susun takaran bahan baku per porsi serta profil kalori, protein, lemak, karbohidrat, dan serat untuk memastikan konsistensi rasa dan kepatuhan gizi menu.',
        ],
        [
            'title' => 'Rencana Produksi & Kalender Jadwal Masak',
            'desc' => 'Buat rencana produksi langsung dari pesanan terkonfirmasi, hitung kebutuhan total bahan otomatis, dan pantau beban masak harian melalui kalender dapur.',
        ],
        [
            'title' => 'Permintaan Bahan & Verifikasi Gudang',
            'desc' => 'Tim produksi mengajukan kebutuhan bahan ke gudang; tim gudang memverifikasi penyerahan fisik sehingga mutasi stok keluar (OUT) tercatat otomatis.',
        ],
        [
            'title' => 'Purchase Order & Penerimaan Fisik Bahan',
            'desc' => 'Buat PO ke supplier langsung dari peringatan stok menipis, lalu periksa kondisi bahan saat tiba (Baik/Rusak/Kedaluwarsa). Hanya bahan layak yang menambah stok.',
        ],
        [
            'title' => 'Kartu Stok Realtime & Opname Penyesuaian',
            'desc' => 'Lacak seluruh riwayat mutasi IN, OUT, dan Adjustment per bahan baku dengan audit trail lengkap untuk mencegah selisih persediaan.',
        ],
        [
            'title' => 'Realisasi Masak & Efisiensi Pemakaian Bahan',
            'desc' => 'Catat jumlah porsi matang aktual sekaligus pemakaian bahan riil di dapur untuk mengukur efisiensi bahan dan varians biaya produksi.',
        ],
        [
            'title' => 'Monitoring Owner & Cetak Laporan Resmi PDF',
            'desc' => 'Pantau KPI produksi, kelengkapan gizi, dan cetak laporan Produksi, Persediaan, serta Supplier dalam format A4 siap tanda tangan digital maupun basah.',
        ],
    ];

    $schema = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'WebPage',
                '@id' => route('pages.features-foodflow').'#webpage',
                'url' => route('pages.features-foodflow'),
                'name' => $pageTitle,
                'description' => $pageDescription,
                'inLanguage' => 'id-ID',
                'isPartOf' => ['@id' => url('/').'#website'],
            ],
            [
                '@type' => 'SoftwareApplication',
                '@id' => url('/').'#software',
                'name' => 'FoodFlow ERP',
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
                'url' => url('/'),
                'description' => $pageDescription,
                'featureList' => array_column($modules, 'title'),
            ],
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'FoodFlow', 'item' => url('/')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Fitur FoodFlow', 'item' => route('pages.features-foodflow')],
                ],
            ],
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}</title>

    <meta name="theme-color" content="#1D4ED8">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('images/Logo.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/Logo.png') }}">

    <x-seo-meta
        :title="$pageTitle"
        :description="$pageDescription"
        keywords="fitur FoodFlow, FoodFlow ERP, software katering Indonesia, kartu stok bahan baku, kalkulator resep katering, aplikasi dapur MBG"
        :canonical="route('pages.features-foodflow')"
        robots="index, follow" />

    <script type="application/ld+json">
        {!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700&display=swap">
    <link data-async-font rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700&display=swap" media="print">
    <noscript>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700&display=swap">
    </noscript>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] {
            display: none !important
        }
    </style>
</head>

<body class="min-h-screen overflow-x-clip bg-canvas font-sans text-ink antialiased">
    <x-public-header active="features" />

    <main id="konten-utama" class="mx-auto max-w-5xl space-y-8 px-4 py-8 sm:space-y-12 sm:px-6 sm:py-16">
        <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-small text-muted">
            <a href="{{ url('/') }}" class="transition hover:text-primary">FoodFlow</a>
            <span>/</span>
            <span class="font-medium text-ink">Fitur FoodFlow</span>
        </nav>

        <section class="rounded-3xl border border-line bg-white p-5 shadow-card sm:p-10 lg:p-12">
            <span class="inline-flex items-center rounded-full bg-primary/10 px-3.5 py-1 text-label uppercase text-primary">
                Arsitektur Modul FoodFlow
            </span>
            <h1 class="mt-4 break-words font-display text-2xl font-bold tracking-tight text-ink sm:text-4xl">
                Fitur Lengkap FoodFlow ERP untuk Operasional Katering Modern
            </h1>
            <p class="mt-4 text-body leading-relaxed text-muted">
                Setiap modul di <strong>FoodFlow</strong> saling terhubung secara kronologis sehingga pesanan pelanggan, kebutuhan bahan baku, transaksi gudang, hingga laporan produksi, persediaan, supplier, dan gizi selalu konsisten tanpa input berulang.
            </p>
        </section>

        <section class="grid grid-cols-1 gap-4 sm:gap-6 md:grid-cols-2">
            @foreach ($modules as $idx => $mod)
                <article class="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-6">
                    <span class="text-label uppercase text-primary">Modul {{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}</span>
                    <h2 class="mt-1.5 font-display text-lg font-bold text-ink sm:text-xl">{{ $mod['title'] }}</h2>
                    <p class="mt-2 text-body leading-relaxed text-muted">{{ $mod['desc'] }}</p>
                </article>
            @endforeach
        </section>

        <section class="rounded-3xl bg-ink p-5 text-white sm:p-10">
            <h2 class="font-display text-xl font-bold sm:text-2xl">Siap Menggunakan FoodFlow?</h2>
            <p class="mt-2 max-w-2xl text-body text-white/80">
                Staf operasional Dapur Tiara dapat langsung masuk menggunakan akun resmi atau Google SSO, sementara informasi lengkap mengenai arsitektur sistem tersedia di halaman Tentang FoodFlow.
            </p>
            <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                <a href="{{ route('login') }}" class="inline-flex min-h-[44px] items-center justify-center rounded-full bg-primary px-5 py-2.5 text-small font-semibold text-white transition hover:bg-primary-dark">
                    Masuk ke FoodFlow ERP
                </a>
                <a href="{{ route('pages.about-foodflow') }}" class="inline-flex min-h-[44px] items-center justify-center rounded-full border border-white/25 bg-white/10 px-5 py-2.5 text-small font-semibold text-white transition hover:bg-white/20">
                    Baca Tentang FoodFlow &amp; FAQ
                </a>
            </div>
        </section>
    </main>

    <footer class="border-t border-line bg-white py-8">
        <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 px-4 text-center text-small text-muted sm:flex-row sm:px-6 sm:text-left">
            <p>&copy; {{ date('Y') }} FoodFlow — Sistem ERP Manajemen Katering &amp; Dapur Produksi.</p>
            <div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-1">
                <a href="{{ url('/') }}" class="inline-flex min-h-[44px] items-center transition hover:text-primary">Beranda</a>
                <a href="{{ route('pages.about-foodflow') }}" class="inline-flex min-h-[44px] items-center transition hover:text-primary">Tentang FoodFlow</a>
                <a href="{{ route('login') }}" class="inline-flex min-h-[44px] items-center transition hover:text-primary">Login ERP</a>
            </div>
        </div>
    </footer>
</body>

</html>