@props(['active' => null])

@php
    $mitraConfig = config('mitra');
    $homeUrl = Route::has('welcome') ? route('welcome') : url('/');
    $kontakUrl = $active === 'home' ? '#kontak' : ($homeUrl.'#kontak');

    $linkBase = 'inline-flex min-h-[44px] items-center whitespace-nowrap rounded-full px-3 py-2 text-small font-medium transition lg:px-4';
    $linkOn = 'bg-primary/10 font-semibold text-primary';
    $linkOff = 'text-slate-700 hover:bg-primary/10 hover:text-primary';

    $items = [
        ['key' => 'home', 'label' => 'Beranda', 'href' => $homeUrl],
        ['key' => 'about', 'label' => 'Tentang', 'href' => route('pages.about-foodflow')],
        ['key' => 'features', 'label' => 'Fitur', 'href' => route('pages.features-foodflow')],
        ['key' => 'contact', 'label' => 'Kontak', 'href' => $kontakUrl],
    ];
@endphp

{{-- Header publik bersama: dipakai di Landing Page, Tentang FoodFlow, dan Fitur FoodFlow --}}
<header x-data="{ open: false, scrolled: false }"
        @scroll.window="scrolled = window.scrollY > 20"
        @keydown.escape.window="open = false"
        class="sticky top-0 z-50 px-3 pt-3 print:hidden sm:px-6 sm:pt-4">

    <a href="#konten-utama" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-full focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white focus:shadow-lg">Loncat ke konten utama</a>

    <nav aria-label="Navigasi Utama"
         class="relative mx-auto max-w-6xl rounded-full border border-line backdrop-blur-md transition-[background-color,box-shadow] duration-300"
         :class="scrolled ? 'bg-white/95 shadow-[0_10px_30px_-10px_rgba(29,78,216,0.25)]' : 'bg-white/85 shadow-sm'">

        <div class="grid h-14 grid-cols-[1fr_auto] items-center gap-2 pl-3 pr-2 sm:h-16 sm:gap-3 sm:pl-4 sm:pr-3 md:grid-cols-[1fr_auto_1fr] lg:pl-5">

            {{-- Brand --}}
            <a href="{{ $homeUrl }}" class="flex min-h-[44px] min-w-0 items-center gap-2 justify-self-start sm:gap-2.5" @click="open = false" aria-label="FoodFlow, ke beranda">
                <span class="flex h-9 w-11 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-white p-1 sm:h-10 sm:w-12">
                    <x-brand-logo class="h-full w-full object-contain" />
                </span>
                <span class="min-w-0 leading-tight">
                    <span class="block truncate font-display text-body font-bold tracking-tight text-ink sm:text-lg">FoodFlow</span>
                    <span class="hidden truncate text-xs text-muted lg:block">{{ $mitraConfig['name'] }} &middot; {{ $mitraConfig['city'] }}</span>
                </span>
            </a>

            {{-- Menu desktop / tablet (768px+) --}}
            <div class="hidden items-center gap-0.5 md:flex lg:gap-1">
                @foreach ($items as $item)
                    <a href="{{ $item['href'] }}"
                       @if ($active === $item['key']) aria-current="page" @endif
                       class="{{ $linkBase }} {{ $active === $item['key'] ? $linkOn : $linkOff }}">{{ $item['label'] }}</a>
                @endforeach
            </div>

            {{-- CTA Login Petugas (desktop) + Hamburger (mobile) --}}
            <div class="flex items-center gap-2 justify-self-end">
                @auth
                    <a href="{{ route('dashboard') }}"
                       class="hidden min-h-[44px] items-center whitespace-nowrap rounded-full bg-primary px-4 text-small font-semibold text-white transition hover:bg-primary-container hover:shadow-glow md:inline-flex lg:px-5">
                        Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}"
                       class="hidden min-h-[44px] items-center whitespace-nowrap rounded-full bg-primary px-4 text-small font-semibold text-white transition hover:bg-primary-container hover:shadow-glow md:inline-flex lg:px-5">
                        Login Petugas
                    </a>
                @endauth

                {{-- Hamburger (HP < 768px) --}}
                <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="public-mobile-nav" aria-label="Buka menu navigasi"
                        class="flex h-11 w-11 items-center justify-center rounded-full text-ink transition hover:bg-primary/10 hover:text-primary md:hidden">
                    <x-icon name="menu" class="h-6 w-6" x-show="!open" />
                    <x-icon name="close" class="h-6 w-6" x-show="open" x-cloak />
                </button>
            </div>
        </div>

        {{-- Menu HP: dropdown melayang di bawah pill --}}
        <div id="public-mobile-nav"
             x-show="open" x-cloak @click.outside="open = false"
             x-transition:enter="transition ease-out duration-150"
             x-transition:enter-start="opacity-0 -translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-100"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="absolute inset-x-0 top-full mt-2 rounded-3xl border border-line bg-white p-3 shadow-popover md:hidden">
            <div class="flex flex-col gap-1">
                @foreach ($items as $item)
                    <a href="{{ $item['href'] }}" @click="open = false"
                       @if ($active === $item['key']) aria-current="page" @endif
                       class="flex min-h-[44px] items-center rounded-full px-4 text-body font-medium transition {{ $active === $item['key'] ? 'bg-primary/10 font-semibold text-primary' : 'text-slate-700 hover:bg-primary/10 hover:text-primary' }}">{{ $item['label'] }}</a>
                @endforeach
                @auth
                    <a href="{{ route('dashboard') }}" @click="open = false"
                       class="mt-2 inline-flex min-h-[44px] items-center justify-center rounded-full bg-primary px-5 text-body font-semibold text-white transition hover:bg-primary-container">
                        Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}" @click="open = false"
                       class="mt-2 inline-flex min-h-[44px] items-center justify-center rounded-full bg-primary px-5 text-body font-semibold text-white transition hover:bg-primary-container">
                        Login Petugas
                    </a>
                @endauth
            </div>
        </div>
    </nav>
</header>
