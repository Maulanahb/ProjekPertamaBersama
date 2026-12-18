<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1D4ED8">
    <link rel="icon" type="image/png" href="{{ asset('images/Logo.png') }}">

    <title>Akses Ditolak (403) — PT MAS Supply</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700&display=swap">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-canvas font-sans antialiased text-ink">
    <div class="flex min-h-screen flex-col">
        <header class="flex h-14 shrink-0 items-center justify-between border-b border-line/80 bg-white/80 px-6 backdrop-blur-sm">
            <a href="{{ auth()->check() ? route('dashboard') : route('welcome') }}" class="inline-flex items-center gap-2.5">
                <x-brand-logo class="h-8 w-11" />
                <span class="font-display text-lg font-bold tracking-tight text-ink">PT MAS Supply</span>
            </a>

            <a href="{{ auth()->check() ? route('dashboard') : route('welcome') }}"
               class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 transition-colors hover:text-primary">
                <x-icon name="arrow-left" class="h-3.5 w-3.5" />
                <span>{{ auth()->check() ? 'Ke Dashboard' : 'Ke Halaman Depan' }}</span>
            </a>
        </header>

        <main class="flex flex-1 items-center justify-center px-6 py-12">
            <div class="w-full max-w-lg rounded-2xl border border-line bg-white p-8 text-center shadow-card sm:p-10">
                <div class="mx-auto mb-5 flex h-16 w-16 items-center justify-center rounded-2xl bg-rose-50 text-rose-600">
                    <x-icon name="lock" class="h-8 w-8" />
                </div>

                <div class="inline-flex items-center gap-1.5 rounded-md border border-rose-200 bg-rose-50 px-3 py-1 text-xs font-bold uppercase tracking-wider text-rose-700">
                    <span>Error 403</span>
                </div>

                <h1 class="mt-4 font-display text-2xl font-bold tracking-tight text-ink sm:text-3xl">
                    Akses Ditolak
                </h1>

                <p class="mt-2.5 text-sm leading-relaxed text-muted">
                    {{ isset($exception) && $exception->getMessage() ? $exception->getMessage() : 'Maaf, peran akun Anda tidak memiliki izin untuk membuka halaman atau tindakan ini.' }}
                </p>

                <div class="mt-4 inline-flex max-w-full items-center gap-2 rounded-lg border border-line bg-slate-50 px-3 py-1.5 text-xs text-slate-600">
                    <span class="font-semibold text-slate-500">URL:</span>
                    <code class="truncate font-mono text-ink">/{{ ltrim(request()->path(), '/') }}</code>
                </div>

                <div class="mt-7 flex flex-col gap-3 sm:flex-row sm:justify-center">
                    @auth
                        <a href="{{ route('dashboard') }}"
                           class="inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-primary px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark">
                            <x-icon name="grid" class="h-4 w-4" />
                            <span>Kembali ke Dashboard</span>
                        </a>
                        <button type="button" onclick="window.history.back()"
                                class="inline-flex h-11 items-center justify-center gap-2 rounded-lg border border-line bg-white px-5 text-sm font-medium text-ink shadow-sm transition hover:bg-slate-50">
                            <x-icon name="arrow-left" class="h-4 w-4" />
                            <span>Halaman Sebelumnya</span>
                        </button>
                    @else
                        <a href="{{ route('welcome') }}"
                           class="inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-primary px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark">
                            <x-icon name="arrow-left" class="h-4 w-4" />
                            <span>Kembali ke Halaman Depan</span>
                        </a>
                        <a href="{{ route('login') }}"
                           class="inline-flex h-11 items-center justify-center gap-2 rounded-lg border border-line bg-white px-5 text-sm font-medium text-ink shadow-sm transition hover:bg-slate-50">
                            <x-icon name="lock" class="h-4 w-4" />
                            <span>Masuk ke Sistem</span>
                        </a>
                    @endauth
                </div>
            </div>
        </main>

        <footer class="py-5 text-center text-xs text-muted">
            &copy; {{ date('Y') }} PT MAS Supply
        </footer>
    </div>
</body>

</html>
