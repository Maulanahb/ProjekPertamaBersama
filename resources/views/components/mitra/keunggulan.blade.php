@php
$items = [
    ['big' => 'Database<br>Terintegrasi', 'desc' => 'Pesanan, gudang, dapur, dan laporan memakai satu database yang sama, tanpa input ulang.'],
    ['big' => '4 Role',                    'desc' => 'Admin, Gudang, Produksi, dan Owner bekerja di satu sistem dengan hak akses masing-masing.'],
    ['big' => 'Stok<br>Realtime',          'desc' => 'Stok terpotong otomatis setiap bahan keluar, dan peringatan muncul sebelum bahan habis.'],
    ['big' => 'Laporan<br>PDF A4',         'desc' => 'Rekap produksi dan mutasi persediaan siap cetak kapan saja.'],
];
$roles = [['Admin', 'admin', 'cart'], ['Gudang', 'gudang', 'package'], ['Produksi', 'produksi', 'book'], ['Owner', 'owner', 'activity']];
$foto = function ($base) {
    foreach (['webp', 'avif', 'jpg', 'jpeg', 'png'] as $ext) {
        if (file_exists(public_path("$base.$ext"))) return asset("$base.$ext");
    }
    return null;
};
$tim = $foto('images/tim/tim');
@endphp

<section id="keunggulan" class="scroll-mt-24 bg-white py-20" x-data="kelebihan(@js(['n' => count($items), 'desc' => array_column($items, 'desc')]))"
    @mouseenter="hold()" @mouseleave="release()" @focusin="hold()" @focusout="release()">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        
        <div class="grid items-center gap-10 lg:grid-cols-[1fr_auto_1fr]">
            <h2 class="text-center font-display text-[clamp(2.25rem,4.5vw,3.75rem)] font-extrabold uppercase leading-[.95] tracking-tight text-ink lg:text-left">Kelebihan<br>Sistem</h2>

            {{-- Gulungan: teks abu di atas/bawah, kartu tim di tengah --}}
            <div class="relative mx-auto h-[30rem] w-[min(29rem,90vw)]" x-cloak>
                @foreach ($items as $i => $it)
                <button type="button" @click="go({{ $i }})" aria-hidden="true" tabindex="-1"
                    class="kl-ghost absolute left-1/2 top-1/2 flex h-[16rem] w-full items-center justify-center text-center font-display text-[clamp(2.75rem,6vw,4.75rem)] font-extrabold leading-none text-slate-200"
                    :style="ghost({{ $i }})">{!! $it['big'] !!}</button>
                @endforeach

                <div class="kl-card absolute left-1/2 top-1/2 h-[16rem] w-full overflow-hidden rounded-[1.75rem] bg-gradient-to-br from-primary to-sidebar-end shadow-popover" :style="card()">
                    @if ($tim)
                    <img src="{{ $tim }}" alt="Tim Admin, Gudang, Produksi, dan Owner" class="absolute inset-0 h-full w-full object-cover">
                    @endif
                    <div class="absolute inset-0 bg-gradient-to-t from-primary/90 via-primary/50 to-primary/30"></div>

                    @foreach ($items as $i => $it)
                    <div class="kl-text absolute inset-0 flex items-center justify-center px-4 pb-10 text-center font-display text-[clamp(2.75rem,6vw,4.5rem)] font-extrabold leading-[.95] text-white" :style="item({{ $i }})">{!! $it['big'] !!}</div>
                    @endforeach

                    <ul class="absolute inset-x-3 bottom-3 flex justify-between text-white/95">
                        @foreach ($roles as [$label, $slug, $ic])
                        <li class="flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-xs font-semibold backdrop-blur"><x-icon :name="$ic" class="h-3 w-3" />{{ $label }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>

            {{-- Tim per role: foto berwarna biru (duotone) --}}
            <div class="flex items-center justify-center lg:justify-end">
                <div class="flex -space-x-4">
                    @foreach ($roles as [$label, $slug, $ic])
                    <span class="kl-duo relative h-16 w-16 overflow-hidden rounded-full bg-sky-300 ring-4 ring-white" title="{{ $label }}">
                        @if ($f = $foto("images/tim/$slug"))
                        <img src="{{ $f }}" alt="" width="64" height="64" loading="lazy" decoding="async" class="h-full w-full object-cover">
                        @else
                        <svg viewBox="0 0 48 48" class="h-full w-full" aria-hidden="true"><circle cx="24" cy="18" r="8" fill="#1d4ed8" opacity=".8"/><path d="M8 46c0-10 7-16 16-16s16 6 16 16z" fill="#1d4ed8" opacity=".8"/></svg>
                        @endif
                    </span>
                    @endforeach
                </div>
                <a href="#alur" aria-label="Lihat alur kerja" class="ml-3 flex h-16 w-16 items-center justify-center rounded-full bg-primary text-white transition hover:bg-primary-container">
                    <svg class="h-6 w-6" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 4v12M4 10h12"/></svg>
                </a>
            </div>
        </div>

        <p class="mx-auto mt-6 min-h-[3rem] max-w-md text-center text-body text-muted" aria-live="polite" x-text="desc[a]"></p>
        <div class="mt-4 text-center">
            <button type="button" disabled aria-disabled="true" title="Demo belum tersedia"
                class="inline-flex min-h-[44px] cursor-not-allowed select-none items-center gap-2 rounded-full border border-slate-300 bg-slate-100 px-7 py-3 text-body font-semibold text-slate-700">
                Demo
                <span class="rounded-full bg-slate-200 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-slate-800">Segera</span>
            </button>
        </div>
    </div>
</section>

<style>
    .kl-duo img { filter: grayscale(1) contrast(1.1); mix-blend-mode: multiply; }
    .kl-duo { isolation: isolate; }
    .kl-ghost { transition: transform .8s cubic-bezier(.2,.8,.2,1), opacity .8s; }
    .kl-card { transition: transform .8s cubic-bezier(.2,.8,.2,1); will-change: transform; }
    .kl-text { transition: transform .8s cubic-bezier(.2,.8,.2,1), opacity .6s; }
    @media (prefers-reduced-motion: reduce) { .kl-ghost, .kl-card, .kl-text { transition: none; } }
</style>
<script>
    window.kelebihan = ({ n, desc }) => ({
        n, desc, a: 1, t: null, hovering: false, paused: false,
        init() { this.paused = matchMedia('(prefers-reduced-motion: reduce)').matches; this.tick(); },
        tick() { clearInterval(this.t); if (!this.paused && !this.hovering) this.t = setInterval(() => { this.a = (this.a + 1) % this.n; }, 3200); },
        hold() { this.hovering = true; this.tick(); }, release() { this.hovering = false; this.tick(); },
        go(i) { this.a = i; this.tick(); },
        d(i) { const h = Math.floor(this.n / 2); return ((i - this.a + this.n + h) % this.n) - h; },
        ghost(i) { const d = this.d(i), k = Math.abs(d); return { transform: `translate(-50%, ${-50 + d * (k === 1 ? 62 : 110)}%)`, opacity: k === 1 ? 1 : 0, zIndex: 0 }; },
        item(i) { const d = this.d(i); return { transform: `translateY(${d * 100}%)`, opacity: d === 0 ? 1 : 0 }; },
        card() { return { transform: `translate(-50%,-50%) rotate(${this.a % 2 ? -4 : 3}deg)`, zIndex: 10 }; },
    });
</script>