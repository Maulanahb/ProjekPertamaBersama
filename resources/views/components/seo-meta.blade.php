@props([
    'title' => config('app.name', 'FoodFlow') . ' — ERP Manajemen Bisnis Katering & Dapur Produksi',
    'description' => 'FoodFlow — Sistem ERP Manajemen Katering Modern & Dapur Produksi Katering. Kelola pesanan katering, resep menu bergizi, stok bahan baku, jadwal masak, dan rekapitulasi laporan dalam satu platform terintegrasi.',
    'keywords' => 'FoodFlow, ERP katering, sistem manajemen katering, manajemen stok bahan baku, sistem informasi gizi katering, aplikasi dapur produksi, kalkulator resep katering, katering Kediri',
    'canonical' => url()->current(),
    'robots' => 'index, follow',
    'ogType' => 'website',
    'ogImage' => asset('images/og-foodflow.png'),
    'ogImageAlt' => 'FoodFlow — Platform ERP Manajemen Katering & Dapur Produksi',
])

<meta name="google-site-verification" content="pbHcyAnf2ZglfrQf3c-HPQQpUFMXh2u5Nd-JP-VQgIE">
<meta name="description" content="{{ $description }}">
@if ($keywords)
    <meta name="keywords" content="{{ $keywords }}">
@endif
<meta name="author" content="FoodFlow — Sistem ERP Katering & Dapur Sentral">
<meta name="robots" content="{{ $robots }}">
<meta name="theme-color" content="#1D4ED8">

<link rel="canonical" href="{{ $canonical }}">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
<link rel="icon" type="image/png" href="{{ asset('images/Logo.png') }}">
<link rel="apple-touch-icon" href="{{ asset('images/Logo.png') }}">
<link rel="manifest" href="{{ asset('site.webmanifest') }}">

{{-- Open Graph / Facebook / WhatsApp / LinkedIn --}}
<meta property="og:type" content="{{ $ogType }}">
<meta property="og:locale" content="id_ID">
<meta property="og:site_name" content="{{ config('app.name', 'FoodFlow') }}">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:image" content="{{ $ogImage }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="{{ $ogImageAlt }}">

{{-- Twitter / X Card --}}
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $title }}">
<meta name="twitter:description" content="{{ $description }}">
<meta name="twitter:image" content="{{ $ogImage }}">
<meta name="twitter:image:alt" content="{{ $ogImageAlt }}">
