@php
    $seoData = isset($seo) && is_array($seo) ? $seo : null;
    $pageTitle = is_string($seoData['title'] ?? null) && $seoData['title'] !== ''
        ? $seoData['title']
        : 'PT MAS Supply';
    $fontHref = 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700&display=swap';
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

    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1D4ED8">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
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
