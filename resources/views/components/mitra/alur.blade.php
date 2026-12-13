@props(['mitra'])
@php
$stages = [
    ['Pengadaan', 'Bahan masuk dari supplier', 'truck', ['Purchase Order ke supplier', 'Terima dan cek kesegaran bahan', 'Stok gudang bertambah otomatis'], 'saldo stok'],
    ['Perencanaan Produksi', 'Pesanan jadi rencana masak', 'book', ['Pesanan katering masuk', 'Kalkulator resep hitung kebutuhan bahan', 'Jadwal masak untuk tim dapur'], 'kebutuhan bahan'],
    ['Produksi', 'Dapur memasak sesuai rencana', 'clock', ['Gudang keluarkan bahan sesuai resep', 'Chef catat porsi matang dan suhu', 'Pemakaian bahan tercatat per batch'], 'porsi matang'],
];
$jam = [['04', 60], ['05', 110], ['06', 150], ['07', 190], ['08', 170], ['09', 90], ['10', 50], ['11', 27]];   // porsi matang per jam (total 847)
$maks = max(array_column($jam, 1));
$titik = collect($jam)->map(fn ($j, $k) => round(($k + .5) / count($jam) * 100, 2).','.round(100 - $j[1] / $maks * 100, 2))->implode(' ');
@endphp

<section id="alur" class="relative scroll-mt-24 bg-canvas py-20">
    {{-- Sambungan dari section keunggulan: putih memudar ke warna section ini --}}
    <div class="pointer-events-none absolute inset-x-0 top-0 h-32 bg-gradient-to-b from-white to-transparent" aria-hidden="true"></div>
    <div class="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="reveal mb-12 text-center">
            <div class="mb-4 inline-flex items-center rounded-full border border-info-border bg-info-bg px-4 py-1.5 text-label uppercase text-info-text">Cara Kerja Dapur Kami</div>
            <h2 class="mb-3 font-display text-3xl font-bold text-ink sm:text-4xl">Dari bahan masuk sampai makanan terkirim,<br class="hidden sm:block"> semuanya terhubung</h2>
            <p class="mx-auto max-w-xl text-body text-muted">
                {{ $mitra['nama'] }} memakai <strong class="font-semibold text-ink">FoodFlow ERP</strong>. Data pengadaan menjadi dasar rencana masak, dan hasil produksi langsung tampil di dashboard.
            </p>
        </div>

        <div class="fl" id="flow">
            <div class="grid gap-0 lg:grid-cols-[1fr_3rem_1fr_3rem_1fr]">
                @foreach ($stages as $i => [$title, $sub, $icon, $steps, $send])
                <div class="fl-lit flex flex-col rounded-card border border-line bg-white p-5 shadow-card" style="--d:{{ $i * 1.5 }}s">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-input bg-primary text-white"><x-icon :name="$icon" class="h-5 w-5" /></span>
                        <div>
                            <div class="text-small text-muted">Tahap {{ $i + 1 }}</div>
                            <h3 class="font-display text-h3 text-ink">{{ $title }}</h3>
                        </div>
                    </div>
                    <p class="mb-3 text-small font-medium text-ink">{{ $sub }}</p>
                    <ul class="mb-4 flex-1 space-y-2">
                        @foreach ($steps as $s)
                        <li class="flex items-start gap-2 text-small text-muted"><x-icon name="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-primary" /><span>{{ $s }}</span></li>
                        @endforeach
                    </ul>
                    <div class="border-t border-line pt-3 text-small text-muted">Dikirim ke dashboard: <span class="font-semibold text-primary">{{ $send }}</span></div>
                </div>
                @if (!$loop->last)
                <div class="relative mx-auto h-8 w-px bg-sky-200 lg:h-px lg:w-full lg:self-center" aria-hidden="true">
                    <span class="fl-hop absolute top-1/2 hidden h-2.5 w-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-primary lg:block" style="--d:{{ .9 + $i * 1.5 }}s"></span>
                </div>
                @endif
                @endforeach
            </div>

            {{-- Tiga jalur menyatu ke dashboard (desktop) --}}
            <svg viewBox="0 0 1216 110" class="hidden h-auto w-full lg:block" fill="none" aria-hidden="true">
                @foreach (['M187 0C187 80 608 30 608 110', 'M608 0V110', 'M1029 0C1029 80 608 30 608 110'] as $k => $d)
                <path id="fl-p{{ $k }}" d="{{ $d }}" stroke="#bae6fd" stroke-width="2" stroke-dasharray="4 6" />
                <circle r="6" fill="#2563eb" opacity="0">
                    <animateMotion dur="9s" repeatCount="indefinite" calcMode="linear" keyPoints="0;0;1;1" keyTimes="0;.4;.6;1"><mpath href="#fl-p{{ $k }}" /></animateMotion>
                    <animate attributeName="opacity" dur="9s" repeatCount="indefinite" values="0;0;1;1;0;0" keyTimes="0;.4;.42;.58;.6;1" />
                </circle>
                @endforeach
            </svg>
            <div class="mx-auto h-8 w-px bg-sky-200 lg:hidden" aria-hidden="true"></div>

            <div class="fl-lit mx-auto max-w-2xl overflow-hidden rounded-card border border-primary-container/40 bg-white shadow-popover" style="--d:5s">
                <div class="bg-gradient-to-r from-sidebar-start to-sidebar-end px-5 py-3">
                    <span class="font-display text-h3 text-white">Monitoring Dashboard</span>
                </div>
                <div class="grid grid-cols-1 gap-3 border-b border-line p-4 sm:grid-cols-3">
                    @foreach ([['Stok kritis', '3'], ['PO berjalan', '2'], ['Pesanan hari ini', '1.250']] as [$l, $v])
                    <div class="rounded-input bg-canvas p-3"><div class="text-small text-muted">{{ $l }}</div><div class="tabular font-display text-h2 text-ink">{{ $v }}</div></div>
                    @endforeach
                </div>
                <div class="p-5">
                    <div class="mb-4 flex items-end justify-between gap-3">
                        <div>
                            <div class="text-small text-muted">Porsi matang per jam</div>
                            <div class="tabular font-display text-h2 text-ink">847 <span class="text-small font-normal text-muted">dari 1.250 porsi</span></div>
                        </div>
                        <span class="rounded-full bg-success-bg px-2.5 py-1 text-small font-semibold text-success-text">68%</span>
                    </div>
                    <div class="relative h-44 border-b border-l border-line" role="img" aria-label="Grafik porsi matang per jam, puncak {{ $maks }} porsi pada pukul 07.00">
                        <div class="absolute inset-0 flex flex-col justify-between" aria-hidden="true"><i class="block border-t border-dashed border-line"></i><i class="block border-t border-dashed border-line"></i><i class="block"></i></div>
                        <div class="relative flex h-full items-end gap-2 px-2 sm:gap-3">
                            @foreach ($jam as $k => [$j, $v])
                            <div class="fl-bar flex-1 rounded-t-md {{ $v === $maks ? 'bg-gradient-to-t from-sidebar-start to-primary' : 'bg-gradient-to-t from-primary to-primary-container/70' }}" style="height:{{ round($v / $maks * 100) }}%;--d:{{ 5.1 + $k * .12 }}s" title="Pukul {{ $j }}.00: {{ $v }} porsi"></div>
                            @endforeach
                        </div>
                        <svg class="pointer-events-none absolute inset-0 h-full w-full" viewBox="0 0 100 100" preserveAspectRatio="none" fill="none" aria-hidden="true">
                            <polyline class="fl-line" points="{{ $titik }}" pathLength="1" stroke="#0f172a" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                        </svg>
                    </div>
                    <div class="flex gap-2 px-2 pt-1.5 text-center text-small text-muted sm:gap-3">
                        @foreach ($jam as [$j, $v])<span class="flex-1">{{ $j }}</span>@endforeach
                    </div>
                    <div class="mt-1 text-center text-small text-muted">Jam (WIB)</div>
                </div>
            </div>
        </div>
    </div>
</section>

<style>
    .fl:not(.on) * { animation-play-state: paused !important; }
    .fl-lit { animation: fl-lit 9s ease-in-out infinite both; animation-delay: var(--d, 0s); }
    @keyframes fl-lit { 0% { opacity: .4; transform: scale(.98); } 8%, 78% { opacity: 1; transform: none; } 90%, 100% { opacity: .4; transform: scale(.98); } }
    .fl-hop { animation: fl-hop 9s linear infinite both; animation-delay: var(--d, 0s); }
    @keyframes fl-hop { 0% { left: 0; opacity: 0; } 2% { opacity: 1; } 12% { left: 100%; opacity: 1; } 14%, 100% { left: 100%; opacity: 0; } }
    .fl-bar { transform-origin: bottom; animation: fl-bar 9s cubic-bezier(.2,.8,.2,1) infinite both; animation-delay: var(--d, 0s); }
    @keyframes fl-bar { 0% { transform: scaleY(0); } 10%, 80% { transform: scaleY(1); } 92%, 100% { transform: scaleY(0); } }
    .fl-line { stroke-dasharray: 1; animation: fl-line 9s ease-out infinite both; animation-delay: 5.9s; }
    @keyframes fl-line { 0% { stroke-dashoffset: 1; } 14%, 80% { stroke-dashoffset: 0; } 92%, 100% { stroke-dashoffset: 1; } }
    @media (prefers-reduced-motion: reduce) {
        .fl-lit { animation: none; opacity: 1; transform: none; }
        .fl-bar { animation: none; transform: none; }
        .fl-line { animation: none; stroke-dashoffset: 0; }
        .fl-hop, .fl svg circle { display: none; }
    }
</style>
<script>
    (function () {
        const f = document.getElementById('flow'); if (!f) return;
        const s = f.querySelector('svg');
        try { s && s.pauseAnimations(); } catch (e) {}
        const run = () => { f.classList.add('on'); try { if (s) { s.setCurrentTime(0); s.unpauseAnimations(); } } catch (e) {} };
        if (!('IntersectionObserver' in window)) return run();
        new IntersectionObserver((e, io) => { if (e[0].isIntersecting) { run(); io.disconnect(); } }, { threshold: .3 }).observe(f);
    })();
</script>