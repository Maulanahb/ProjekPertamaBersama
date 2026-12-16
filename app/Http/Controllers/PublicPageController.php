<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class PublicPageController extends Controller
{
    public function welcome(): Response
    {
        $mitra = config('mitra');
        $stats = [
            ['package', '1.500+', 'Porsi / Hari', 'Rata-rata produksi harian'],
            ['users', '14+', 'Instansi & Mitra', 'Sekolah, korporat & event'],
            ['check', '99.2%', 'Ketepatan Waktu', 'Pengiriman sebelum acara'],
            ['clock', $mitra['hours_opens'].'–'.$mitra['hours_closes'], 'Jam Operasional', 'Setiap hari'],
        ];
        $profile = [
            ['Nama Unit Usaha', 'Dapur Sentral '.$mitra['name']],
            ['Wilayah Layanan', 'Kota '.$mitra['city'].' & Wilayah Sekitarnya'],
            ['Kapasitas Dapur', 'Maksimal 2.000 porsi per hari'],
            ['Jadwal Operasional', $mitra['hours_label']],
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

        $menu = [
            ['name' => 'Nasi Lemak', 'note' => 'Nasi gurih dengan telur, sambal, kacang, dan pelengkap khas.', 'price' => 'Satuan?', 'img' => asset('images/menu/nasi-lemak.webp'), 'r' => 1.0],
            ['name' => 'Ayam Bakar', 'note' => 'Ayam bakar berbumbu rempah, disajikan dengan lalapan segar.', 'price' => 'Request?', 'img' => asset('images/menu/ayam-bakar.webp'), 'r' => 0.402],
            ['name' => 'Sate', 'note' => 'Sate bakar berbumbu dengan lalapan, cocok untuk prasmanan.', 'price' => 'Acara?', 'img' => asset('images/menu/sate.webp'), 'r' => 0.691],
            ['name' => 'Tumpeng', 'note' => 'Nasi kuning tumpeng lengkap untuk syukuran dan acara besar.', 'price' => 'Harian?', 'img' => asset('images/menu/tumpeng.webp'), 'r' => 0.931],
            ['name' => 'Nasi Goreng', 'note' => 'Nasi goreng spesial dengan bumbu rahasia dan topping pilihan.', 'price' => 'Paket?', 'img' => asset('images/menu/nasi-goreng.webp'), 'r' => 0.8],
        ];

        $image = $this->image('images/hero/katering', ['webp', 'jpg']);
        $prices = array_column($packages, 2);
        $home = route('welcome');

        return $this->publicPage('Public/Welcome', 'home', [
            'hero' => [
                'image' => $image,
                'mobile' => str_ends_with((string) $image, '.webp') ? $this->image('images/hero/katering-mobile', ['webp']) : null,
                'thumbnail' => $this->image('images/menu/sate-thumb', ['webp']) ?? $this->image('images/menu/sate', ['webp']),
                'title' => 'Katering',
                'tagline' => 'Katering nasi kotak, prasmanan, dan acara instansi dari dapur di Kediri.',
            ],
            'stats' => $stats,
            'profile' => $profile,
            'groups' => $groups,
            'packages' => $packages,
            'menu' => $menu,
            'menuBackground' => $this->image('images/hero-kitchen', ['avif']),
            'teamImage' => $this->image('images/tim/tim'),
            'roles' => array_map(fn (array $role): array => [
                'label' => $role[0],
                'photo' => $this->image('images/tim/'.$role[1]),
                'icon' => $role[2],
            ], [['Admin', 'admin', 'cart'], ['Gudang', 'gudang', 'package'], ['Produksi', 'produksi', 'book'], ['Owner', 'owner', 'activity']]),
        ], [
            'title' => 'FoodFlow — Dapur Sentral Katering '.$mitra['city'],
            'description' => 'FoodFlow ERP Katering — '.$mitra['name'].' melayani nasi kotak, prasmanan, dan acara di '.$mitra['city'].' dengan operasional dapur terpadu.',
            'keywords' => "FoodFlow, FoodFlow ERP, FoodFlow katering, katering {$mitra['city']}, nasi kotak {$mitra['city']}, prasmanan, katering instansi, {$mitra['name']}",
            'canonical' => $home,
            'preloadHero' => true,
            'includeDisplayFonts' => true,
            'bodyClass' => 'overflow-x-clip bg-white font-sans text-ink antialiased',
            'schema' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'WebSite',
                        '@id' => $home.'#website',
                        'url' => $home,
                        'name' => 'FoodFlow — '.$mitra['name'],
                        'alternateName' => ['FoodFlow', 'FoodFlow ERP', $mitra['name']],
                        'inLanguage' => 'id-ID',
                    ],
                    [
                        '@type' => 'SoftwareApplication',
                        '@id' => $home.'#software',
                        'name' => 'FoodFlow ERP',
                        'applicationCategory' => 'BusinessApplication',
                        'operatingSystem' => 'Web',
                        'url' => $home,
                    ],
                    [
                        '@type' => 'FoodEstablishment',
                        '@id' => $home.'#organization',
                        'name' => $mitra['name'],
                        'url' => $home,
                        'telephone' => $mitra['phone_href'],
                        'email' => $mitra['email'],
                        'image' => asset('images/og-foodflow.png'),
                        'servesCuisine' => 'Indonesian Catering',
                        'priceRange' => 'Rp'.number_format(min($prices), 0, ',', '.').' - Rp'.number_format(max($prices), 0, ',', '.'),
                        'address' => [
                            '@type' => 'PostalAddress',
                            'streetAddress' => $mitra['address'],
                            'addressLocality' => $mitra['city'],
                            'addressCountry' => 'ID',
                        ],
                        'openingHoursSpecification' => [[
                            '@type' => 'OpeningHoursSpecification',
                            'dayOfWeek' => $mitra['hours_days'],
                            'opens' => $mitra['hours_opens'],
                            'closes' => $mitra['hours_closes'],
                        ]],
                        'hasOfferCatalog' => [
                            '@type' => 'OfferCatalog',
                            'name' => 'Paket Katering '.$mitra['name'],
                            'itemListElement' => array_map(static fn (array $package): array => [
                                '@type' => 'Offer',
                                'itemOffered' => ['@type' => 'Service', 'name' => $package[0].' — '.$package[1]],
                                'price' => (string) $package[2],
                                'priceCurrency' => 'IDR',
                            ], $packages),
                        ],
                    ],
                ],
            ],
        ]);
    }

    public function about(): Response
    {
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

        return $this->publicPage('Public/About', 'about', [
            'faqs' => $faqs,
        ], [
            'title' => $pageTitle,
            'description' => $pageDescription,
            'keywords' => 'FoodFlow, tentang FoodFlow, FoodFlow ERP, sistem ERP katering Indonesia, aplikasi dapur produksi, katering Dapur Tiara Kediri',
            'canonical' => route('pages.about-foodflow'),
            'schema' => $schema,
        ]);
    }

    public function features(): Response
    {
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

        return $this->publicPage('Public/Features', 'features', [
            'modules' => $modules,
        ], [
            'title' => $pageTitle,
            'description' => $pageDescription,
            'keywords' => 'fitur FoodFlow, FoodFlow ERP, software katering Indonesia, kartu stok bahan baku, kalkulator resep katering, aplikasi dapur katering',
            'canonical' => route('pages.features-foodflow'),
            'schema' => $schema,
        ]);
    }

    /**
     * @param  list<string>  $extensions
     */
    private function image(string $base, array $extensions = ['webp', 'avif', 'jpg', 'jpeg', 'png']): ?string
    {
        foreach ($extensions as $extension) {
            $path = $base.'.'.$extension;
            if (is_file(public_path($path))) {
                return asset($path);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array{title: string, description: string, keywords: string, canonical: string, schema: array<string, mixed>, preloadHero?: bool, includeDisplayFonts?: bool, bodyClass?: string}  $seo
     */
    private function publicPage(string $component, string $active, array $props, array $seo): Response
    {
        $mitra = config('mitra');
        $seo += [
            'robots' => 'index, follow',
            'bodyClass' => 'min-h-screen overflow-x-clip bg-canvas font-sans text-ink antialiased',
            'ogImage' => asset('images/og-foodflow.png'),
            'ogImageAlt' => 'FoodFlow — Platform ERP Manajemen Katering & Dapur Produksi',
        ];

        return Inertia::render($component, [
            'active' => $active,
            'seoTitle' => $seo['title'],
            'seo' => $seo,
            'mitra' => [
                'name' => $mitra['name'],
                'city' => $mitra['city'],
                'logo' => $mitra['logo'] ? asset($mitra['logo']) : null,
                'wa' => $mitra['whatsapp_url'],
                'phoneDisplay' => $mitra['phone_display'],
                'phoneHref' => 'tel:'.$mitra['phone_href'],
                'email' => $mitra['email'],
                'address' => $mitra['address'],
                'hours' => $mitra['hours_label'],
            ],
            ...$props,
        ])->withViewData(['seo' => $seo]);
    }
}
