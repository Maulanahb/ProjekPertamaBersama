@php
    $pageTitle = 'Tentang FoodFlow — Sistem ERP Katering & Dapur Produksi Indonesia';
    $pageDescription = 'Kenali FoodFlow, sistem ERP katering dan dapur produksi Indonesia untuk mengelola pesanan, resep gizi, stok bahan baku, pengadaan, hingga laporan eksekutif.';
    $faqs = [
        [
            'q' => 'Apa itu FoodFlow?',
            'a' => 'FoodFlow adalah sistem ERP berbasis web yang dirancang khusus untuk bisnis katering dan dapur sentral di Indonesia. FoodFlow menghubungkan pesanan pelanggan, perencanaan masak, resep dan nilai gizi, stok gudang, pengadaan supplier, hingga laporan eksekutif dalam satu platform.',
        ],
        [
            'q' => 'Siapa saja peran pengguna di dalam aplikasi FoodFlow?',
            'a' => 'FoodFlow mendukung empat peran operasional yang terpisah secara aman: Admin (master data, pesanan, pengguna), Gudang (bahan baku, PO, penerimaan fisik, verifikasi stok keluar, kartu stok), Produksi (rencana masak, resep & gizi, permintaan bahan, realisasi porsi), dan Owner (monitoring produksi, evaluasi gizi, laporan cetak PDF).',
        ],
        [
            'q' => 'Bagaimana FoodFlow menjaga akurasi stok bahan baku dapur?',
            'a' => 'Setiap mutasi stok masuk dari Penerimaan Bahan berkondisi baik (IN), pengeluaran ke dapur yang diverifikasi Gudang (OUT), serta penyesuaian opname (Adjustment) otomatis tercatat di Kartu Stok sehingga saldo persediaan selalu transparan dan dapat diaudit.',
        ],
        [
            'q' => 'Di mana FoodFlow diterapkan saat ini?',
            'a' => 'FoodFlow diterapkan untuk mendukung operasional katering Dapur Tiara di Kota Kediri (layanan nasi kotak, prasmanan, dan katering instansi) agar setiap pesanan tepat waktu, tepat porsi, dan terukur nilai gizinya.',
        ],
    ];

    $schema = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'WebPage',
                '@id' => route('pages.about-foodflow').'#webpage',
                'url' => route('pages.about-foodflow'),
                'name' => $pageTitle,
                'description' => $pageDescription,
                'inLanguage' => 'id-ID',
                'isPartOf' => ['@id' => url('/').'#website'],
            ],
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'FoodFlow', 'item' => url('/')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Tentang FoodFlow', 'item' => route('pages.about-foodflow')],
                ],
            ],
            [
                '@type' => 'FAQPage',
                'mainEntity' => array_map(fn (array $item): array => [
                    '@type' => 'Question',
                    'name' => $item['q'],
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => $item['a'],
                    ],
                ], $faqs),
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
        keywords="FoodFlow, tentang FoodFlow, FoodFlow ERP, sistem ERP katering Indonesia, aplikasi dapur produksi, katering Dapur Tiara Kediri"
        :canonical="route('pages.about-foodflow')"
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
    <x-public-header active="about" />

    <main id="konten-utama" class="mx-auto max-w-5xl space-y-8 px-4 py-8 sm:space-y-12 sm:px-6 sm:py-16">
        <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-small text-muted">
            <a href="{{ url('/') }}" class="transition hover:text-primary">FoodFlow</a>
            <span>/</span>
            <span class="font-medium text-ink">Tentang FoodFlow</span>
        </nav>

        <section class="rounded-3xl border border-line bg-white p-5 shadow-card sm:p-10 lg:p-12">
            <span class="inline-flex items-center rounded-full bg-primary/10 px-3.5 py-1 text-label uppercase text-primary">
                FoodFlow ERP Katering Indonesia
            </span>
            <h1 class="mt-4 break-words font-display text-2xl font-bold tracking-tight text-ink sm:text-4xl">
                Tentang FoodFlow: Platform ERP Manajemen Katering &amp; Dapur Produksi
            </h1>
            <p class="mt-4 text-body leading-relaxed text-muted">
                <strong>FoodFlow</strong> adalah aplikasi sistem informasi dan ERP katering berbasis web yang membantu dapur sentral mengelola seluruh rantai operasional secara terpadu — mulai dari penerimaan pesanan katering, perhitungan otomatis kebutuhan bahan baku berdasarkan resep standar, pengadaan ke supplier, kontrol kartu stok gudang, realisasi masak harian, hingga pemantauan performa oleh pemilik usaha.
            </p>
            <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                <a href="{{ route('pages.features-foodflow') }}" class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-full bg-primary px-5 py-2.5 text-small font-semibold text-white transition hover:bg-primary-dark">
                    Lihat Semua Fitur FoodFlow
                </a>
                <a href="{{ route('login') }}" class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-full border border-line bg-white px-5 py-2.5 text-small font-semibold text-ink transition hover:bg-slate-50">
                    Masuk ke Portal Staf
                </a>
            </div>
        </section>

        <section class="grid grid-cols-1 gap-4 sm:gap-6 md:grid-cols-2">
            <article class="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-6">
                <h2 class="font-display text-lg font-bold text-ink sm:text-xl">1. Admin &amp; Operasional Pesanan</h2>
                <p class="mt-2 text-body leading-relaxed text-muted">
                    Mengelola master data supplier, pelanggan, bahan baku, menu hidangan, pesanan katering, serta manajemen akses akun staf termasuk dukungan Google SSO.
                </p>
            </article>
            <article class="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-6">
                <h2 class="font-display text-lg font-bold text-ink sm:text-xl">2. Gudang &amp; Pengadaan Bahan</h2>
                <p class="mt-2 text-body leading-relaxed text-muted">
                    Memantau peringatan stok minimum, menerbitkan Purchase Order, memeriksa kondisi fisik saat Penerimaan Bahan, memverifikasi permintaan dapur, dan mencatat Kartu Stok.
                </p>
            </article>
            <article class="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-6">
                <h2 class="font-display text-lg font-bold text-ink sm:text-xl">3. Tim Produksi &amp; Ahli Gizi</h2>
                <p class="mt-2 text-body leading-relaxed text-muted">
                    Menyusun Rencana Produksi dari pesanan terkonfirmasi, mengatur komposisi resep dan informasi gizi per porsi, mengajukan bahan ke gudang, serta mencatat realisasi porsi dan pemakaian bahan aktual.
                </p>
            </article>
            <article class="rounded-2xl border border-line bg-white p-5 shadow-sm sm:p-6">
                <h2 class="font-display text-lg font-bold text-ink sm:text-xl">4. Owner &amp; Laporan Eksekutif</h2>
                <p class="mt-2 text-body leading-relaxed text-muted">
                    Memantau capaian produksi dan efisiensi pemakaian bahan secara realtime, mengevaluasi kelengkapan gizi menu, serta mencetak laporan resmi Produksi, Persediaan, dan Supplier.
                </p>
            </article>
        </section>

        <section class="rounded-3xl border border-line bg-white p-5 shadow-card sm:p-10">
            <h2 class="font-display text-xl font-bold text-ink sm:text-2xl">Pertanyaan yang Sering Diajukan (FAQ) tentang FoodFlow</h2>
            <div class="mt-6 divide-y divide-line">
                @foreach ($faqs as $faq)
                    <div class="py-5 first:pt-0 last:pb-0">
                        <h3 class="font-display text-base font-semibold text-ink sm:text-lg">{{ $faq['q'] }}</h3>
                        <p class="mt-2 text-body leading-relaxed text-muted">{{ $faq['a'] }}</p>
                    </div>
                @endforeach
            </div>
        </section>
    </main>

    <footer class="border-t border-line bg-white py-8">
        <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 px-4 text-center text-small text-muted sm:flex-row sm:px-6 sm:text-left">
            <p>&copy; {{ date('Y') }} FoodFlow — Sistem ERP Manajemen Katering &amp; Dapur Produksi.</p>
            <div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-1">
                <a href="{{ url('/') }}" class="inline-flex min-h-[44px] items-center transition hover:text-primary">Beranda</a>
                <a href="{{ route('pages.features-foodflow') }}" class="inline-flex min-h-[44px] items-center transition hover:text-primary">Fitur FoodFlow</a>
                <a href="{{ route('login') }}" class="inline-flex min-h-[44px] items-center transition hover:text-primary">Login ERP</a>
            </div>
        </div>
    </footer>
</body>

</html>