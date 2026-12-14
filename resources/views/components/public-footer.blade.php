@php
    $mitraConfig = config('mitra');
    $homeUrl = Route::has('welcome') ? route('welcome') : url('/');
    $waUrl = $mitraConfig['whatsapp_url'] ?? null;
    $phoneDisplay = $mitraConfig['phone_display'] ?? '0853-3477-2234';
    $phoneHref = $mitraConfig['phone_href'] ?? '+6285334772234';
    $standar = [
        'Sertifikat Laik Higiene Sanitasi Jasa Boga',
        'Standar Keamanan Pangan Olahan Siap Saji',
        'Formula Resep Terstandarisasi Chef',
        'Audit Mutasi Stok Realtime & Transparan',
        'Perlindungan Privasi Data Pelanggan',
    ];
@endphp

<footer class="overflow-hidden bg-ink text-white/80">
    <div class="mx-auto w-full max-w-[120rem] px-6 pb-8 pt-14 sm:px-10 lg:px-16">
        <div class="flex flex-col gap-10 lg:flex-row lg:justify-between lg:gap-12">
            <div class="max-w-sm">
                <div class="mb-4 flex items-center gap-3">
                    @if (! empty($mitraConfig['logo']))
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white p-2">
                            <img src="{{ asset($mitraConfig['logo']) }}" alt="" class="h-full w-full object-contain" loading="lazy">
                        </span>
                    @endif
                    <div class="font-display text-h3 text-white">{{ $mitraConfig['name'] }}</div>
                </div>
                <p class="text-small leading-relaxed">Katering nasi kotak, prasmanan, dan acara instansi dari dapur di {{ $mitraConfig['city'] }}.</p>
            </div>

            <div>
                <h3 class="mb-4 text-body font-semibold text-white">Navigasi Halaman</h3>
                <ul class="space-y-1">
                    <li><a href="{{ $homeUrl }}" class="inline-flex min-h-[44px] items-center text-body transition hover:text-white">Beranda</a></li>
                    <li><a href="{{ route('pages.about-foodflow') }}" class="inline-flex min-h-[44px] items-center text-body transition hover:text-white">Tentang FoodFlow</a></li>
                    <li><a href="{{ route('pages.features-foodflow') }}" class="inline-flex min-h-[44px] items-center text-body transition hover:text-white">Fitur FoodFlow</a></li>
                    <li><a href="{{ $homeUrl }}#kontak" class="inline-flex min-h-[44px] items-center text-body transition hover:text-white">Kontak</a></li>
                    <li><a href="{{ route('login') }}" class="inline-flex min-h-[44px] items-center text-body transition hover:text-white">Login Petugas</a></li>
                </ul>
            </div>

            <div>
                <h3 class="mb-4 text-body font-semibold text-white">Kontak Dapur Sentral</h3>
                <ul class="space-y-1 text-small leading-relaxed">
                    <li class="max-w-[16rem] py-1.5">{{ $mitraConfig['address'] }}</li>
                    <li class="py-1 text-white/75">{{ $mitraConfig['hours_label'] }}</li>
                    <li><a href="tel:{{ $phoneHref }}" class="inline-flex min-h-[44px] items-center transition hover:text-white">{{ $phoneDisplay }}</a></li>
                    @if ($waUrl)
                        <li><a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-[44px] items-center text-sky-200 transition hover:text-white">WhatsApp: {{ $phoneDisplay }}</a></li>
                    @endif
                    <li><a href="mailto:{{ $mitraConfig['email'] }}" class="inline-flex min-h-[44px] items-center transition hover:text-white">{{ $mitraConfig['email'] }}</a></li>
                </ul>
            </div>

            <div class="max-w-xs">
                <h3 class="mb-4 text-body font-semibold text-white">Standar &amp; Mutu Usaha</h3>
                <ul class="space-y-2.5">
                    @foreach ($standar as $std)
                        <li class="flex items-start gap-2 text-small"><x-icon name="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-sky-300" /><span>{{ $std }}</span></li>
                    @endforeach
                </ul>
            </div>
        </div>

        <div class="mt-8 flex flex-col items-center gap-3">
            <span class="text-label uppercase text-slate-300">Didukung oleh</span>

            <a href="{{ route('pages.about-foodflow') }}" class="inline-flex items-center gap-2.5 rounded-xl border border-white/15 bg-white/10 px-4 py-2 text-white shadow-sm transition hover:bg-white/15">
                <span class="flex h-8 w-10 items-center justify-center rounded-lg bg-white p-1 shadow-sm">
                    <x-brand-logo loading="lazy" class="h-full w-full" />
                </span>
                <span class="font-display text-h3 font-semibold text-white">FoodFlow</span>
            </a>
        </div>
    </div>
</footer>
