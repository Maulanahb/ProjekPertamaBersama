<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1D4ED8">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('images/Logo.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/Logo.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">

    @php
        $appName = config('app.name', 'FoodFlow');
        $yieldedTitle = html_entity_decode(trim((string) $__env->yieldContent('title')), ENT_QUOTES, 'UTF-8');
        $resolvedTitle = $yieldedTitle !== '' ? $yieldedTitle : ($resolvedPageTitle ?? '');
    @endphp
    <title>{{ $resolvedTitle !== '' && $resolvedTitle !== $appName ? "{$resolvedTitle} — {$appName}" : $appName }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700&display=swap">
    <link data-async-font rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700&display=swap" media="print">
    <noscript>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700&display=swap">
    </noscript>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script type="speculationrules">
        {
            "prefetch": [
                {
                    "source": "document",
                    "where": {
                        "and": [
                            { "href_matches": "/*" },
                            { "not": { "href_matches": "/logout" } },
                            { "not": { "href_matches": "/auth/*" } },
                            { "not": { "href_matches": "/demo/*" } },
                            { "not": { "href_matches": "/export/*" } },
                            { "not": { "href_matches": "/*/export" } },
                            { "not": { "href_matches": "/*/export/*" } },
                            { "not": { "href_matches": "/owner/reports/*" } },
                            { "not": { "selector_matches": "[download], [target='_blank'], [data-no-prefetch]" } }
                        ]
                    },
                    "eagerness": "moderate"
                }
            ]
        }
    </script>
    <style>
        [x-cloak] {
            display: none !important
        }

        #ff-nav-progress {
            position: fixed;
            top: 0;
            left: 0;
            z-index: 9999;
            height: 3px;
            width: 0%;
            background: linear-gradient(90deg, #2563EB 0%, #60A5FA 100%);
            opacity: 0;
            pointer-events: none;
            transition: width 240ms ease-out, opacity 180ms ease-out;
        }
    </style>
</head>

<body class="min-h-screen bg-canvas font-sans antialiased text-ink">
    <div id="ff-nav-progress" aria-hidden="true"></div>
@php
    $user = auth()->user();
    $roleValue = $user->role instanceof \BackedEnum ? $user->role->value : (string) $user->role;
    $roleLabel = ['admin' => 'Admin', 'gudang' => 'Staf Gudang', 'produksi' => 'Staf Produksi', 'owner' => 'Owner'][$roleValue] ?? ucfirst($roleValue);
@endphp

    {{-- Kunci scroll halaman saat sidebar terbuka (HP) + tombol Esc untuk menutup --}}
    <div x-data="{ sidebarOpen: false }"
         x-effect="document.body.classList.toggle('overflow-hidden', sidebarOpen)"
         @keydown.escape.window="sidebarOpen = false"
         class="flex min-h-screen">

        <x-sidebar />

        {{-- Latar gelap saat sidebar terbuka di layar kecil --}}
        <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false"
            class="fixed inset-0 z-30 bg-slate-950/60 backdrop-blur-sm lg:hidden"></div>

        <div class="flex min-w-0 flex-1 flex-col">

            {{-- Topbar Operasional Katering --}}
            <header class="sticky top-0 z-20 flex items-center justify-between gap-3 border-b border-line bg-white/95 px-4 py-3 shadow-[0_1px_2px_rgba(15,23,42,0.03)] sm:gap-4 sm:px-6">
                <div class="flex min-w-0 items-center gap-3">
                    <button type="button" class="rounded-lg p-2 text-ink hover:bg-slate-100 lg:hidden" @click="sidebarOpen = true" aria-label="Buka menu">
                        <x-icon name="menu" class="h-5 w-5" />
                    </button>

                    {{-- Status Operasional Dapur Katering --}}
                    <div class="hidden items-center gap-3 whitespace-nowrap md:flex">
                        <div class="inline-flex shrink-0 items-center gap-2 rounded-md bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 border border-emerald-200/60">
                            <span class="h-2 w-2 rounded-full bg-emerald-500 animate-pulse"></span>
                            <span>Operasional Katering Aktif</span>
                        </div>
                        <span class="text-slate-200" aria-hidden="true">|</span>
                        <div class="flex shrink-0 items-center gap-1.5 text-xs font-medium text-slate-500">
                            <x-icon name="calendar" class="h-3.5 w-3.5 text-slate-400" />
                            <span>{{ now()->locale('id')->translatedFormat('l, d F Y') }}</span>
                        </div>
                    </div>

                    {{-- Tanggal ringkas khusus HP --}}
                    <div class="flex items-center gap-1.5 truncate text-xs font-medium text-slate-500 md:hidden">
                        <x-icon name="calendar" class="h-3.5 w-3.5 shrink-0 text-slate-400" />
                        <span class="truncate">{{ now()->locale('id')->translatedFormat('d M Y') }}</span>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                    <x-demo-role-switcher />

                    {{-- User Profile Pill (bisa diklik menuju Pengaturan Profil) --}}
                    <a href="{{ route('profile.edit') }}" title="Buka Pengaturan Akun & Profil"
                       class="flex items-center gap-3 group">
                        <div class="hidden text-right leading-tight sm:block">
                            <div class="text-sm font-semibold text-ink group-hover:text-primary transition-colors">{{ $user->name }}</div>
                            <div class="text-xs text-muted font-medium">{{ $roleLabel }}</div>
                        </div>
                        <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-primary font-display text-sm font-bold text-white shadow-sm ring-2 ring-primary/20 group-hover:bg-primary-dark transition">
                            {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($user->name, 0, 1)) }}
                        </div>
                    </a>
                </div>
            </header>

            @php
                $demoSwitcher = app(\App\Services\DemoRoleSwitcherService::class);
                $showDemoBanner = $demoSwitcher->canUseSwitcher($user, request());
                $demoActiveSession = $demoSwitcher->hasActiveSession(request());
                $demoShortRole = $user->role instanceof \App\Enums\UserRole
                    ? \App\Services\DemoRoleSwitcherService::shortLabel($user->role)
                    : ucfirst($roleValue);
            @endphp
            @if ($showDemoBanner)
                <div role="status" aria-live="polite"
                     class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-200 bg-amber-50 px-4 py-2 text-xs text-amber-900 sm:px-6 print:hidden">
                    <div class="flex items-center gap-2 font-medium">
                        <span class="inline-flex h-2 w-2 shrink-0 rounded-full bg-amber-500" aria-hidden="true"></span>
                        <span>Mode Demo — Role: <strong>{{ $demoShortRole }}</strong> — data demo</span>
                    </div>
                    @if ($demoActiveSession && ! $user->isAdmin())
                        <form method="POST" action="{{ route('demo.switch-role.return') }}" class="inline-flex">
                            @csrf
                            <button type="submit"
                                    class="inline-flex items-center gap-1 rounded-md border border-amber-400 bg-white px-2.5 py-1 text-xs font-semibold text-amber-900 shadow-xs transition hover:bg-amber-100">
                                Kembali ke Demo Admin
                            </button>
                        </form>
                    @endif
                </div>
            @endif

            {{-- Slot header lama tetap didukung --}}
            @isset($header)
            <div class="px-4 pt-4 sm:px-6 sm:pt-6">{{ $header }}</div>
            @endisset

            <main class="min-w-0 flex-1 p-4 sm:p-6">
                {{ $slot }}
            </main>

            @if (config('app.release_commit') && auth()->user()?->isAdmin() && ! auth()->user()?->isDemo())
            <footer class="border-t border-line/60 px-4 py-2.5 text-right text-[11px] text-muted sm:px-6">
                FoodFlow ERP &middot; build <span class="font-mono">{{ config('app.release_commit') }}</span>
            </footer>
            @endif
        </div>
    </div>

    <x-confirm-modal />
    <x-logout-modal />
</body>

</html>