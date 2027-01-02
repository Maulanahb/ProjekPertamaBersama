@props([
    'title' => 'PT MAS Supply — Sistem Supply & Penagihan Bahan Makanan Rumah Sakit',
    'description' => 'PT MAS Supply — Sistem operasional pengadaan, stok gudang, Pesanan (PO) Masuk multi-format, nota pengiriman, invoice bulanan, dan analisis margin untuk distribusi bahan baku rumah sakit.',
    'keywords' => 'PT MAS, supplier bahan makanan rumah sakit, supply order, nota pengiriman, invoice bulanan, manajemen stok bahan baku',
    'canonical' => url()->current(),
    'robots' => 'noindex, nofollow',
    'ogType' => 'website',
    'ogImage' => null,
    'ogImageAlt' => 'PT MAS Supply — Sistem Supply Bahan Makanan Rumah Sakit',
])

<meta name="description" content="{{ $description }}">
@if ($keywords)
    <meta name="keywords" content="{{ $keywords }}">
@endif
<meta name="author" content="PT MAS Supply">
<meta name="robots" content="{{ $robots }}">
<meta name="theme-color" content="#1D4ED8">

<link rel="canonical" href="{{ $canonical }}">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">

<meta property="og:type" content="{{ $ogType }}">
<meta property="og:locale" content="id_ID">
<meta property="og:site_name" content="PT MAS Supply">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical }}">
@if ($ogImage)
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:alt" content="{{ $ogImageAlt }}">
@endif
