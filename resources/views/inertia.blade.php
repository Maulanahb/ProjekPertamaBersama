@php
    $seoData = isset($seo) && is_array($seo) ? $seo : null;
    $pageTitle = is_string($seoData['title'] ?? null) && $seoData['title'] !== ''
        ? $seoData['title']
        : config('app.name', 'FoodFlow');
    $includeDisplayFonts = (bool) ($seoData['includeDisplayFonts'] ?? false);
    $fontHref = $includeDisplayFonts
        ? 'https://fonts.googleapis.com/css2?family=Anton&family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&family=Plus+Jakarta+Sans:wght@600;700&display=swap'
        : 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700&display=swap';
    $bodyClass = is_string($seoData['bodyClass'] ?? null) && $seoData['bodyClass'] !== ''
        ? $seoData['bodyClass']
        : 'min-h-screen bg-canvas font-sans antialiased text-ink';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title inertia>{{ $pageTitle }}</title>

    @if ($seoData)
        <x-seo-meta
            :title="$pageTitle"
            :description="$seoData['description'] ?? ''"
            :keywords="$seoData['keywords'] ?? null"
            :canonical="$seoData['canonical'] ?? url()->current()"
            :robots="$seoData['robots'] ?? 'index, follow'"
            :og-type="$seoData['ogType'] ?? 'website'"
            :og-image="$seoData['ogImage'] ?? asset('images/og-foodflow.png')"
            :og-image-alt="$seoData['ogImageAlt'] ?? 'FoodFlow — Platform ERP Manajemen Katering & Dapur Produksi'" />
        @if (! empty($seoData['schema']))
            <script type="application/ld+json">{!! json_encode($seoData['schema'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        @endif
    @else
        <meta name="robots" content="noindex, nofollow">
        <meta name="theme-color" content="#1D4ED8">
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
        <link rel="icon" type="image/png" href="{{ asset('images/Logo.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/Logo.png') }}">
        <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    @if (! empty($seoData['preloadHero']) && file_exists(public_path('images/hero/katering-mobile.webp')) && file_exists(public_path('images/hero/katering.webp')))
        <link rel="preload" as="image" type="image/webp" imagesrcset="{{ asset('images/hero/katering-mobile.webp') }} 768w, {{ asset('images/hero/katering.webp') }} 1220w" imagesizes="100vw" fetchpriority="high">
    @endif
    <link rel="preload" as="style" href="{{ $fontHref }}">
    <link data-async-font rel="stylesheet" href="{{ $fontHref }}" media="print">
    <noscript>
        <link rel="stylesheet" href="{{ $fontHref }}">
    </noscript>

    @routes
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/inertia.tsx'])
    @inertiaHead
</head>

<body class="{{ $bodyClass }}">
    @inertia
</body>

</html>
