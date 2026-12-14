<x-app-layout>
    @php
    $canManage = in_array(Auth::user()->role?->value, ['admin', 'produksi'], true);

    $statusTone = [
        'scheduled'   => ['bg-blue-50 border-blue-200 text-blue-800', 'bg-blue-500', 'Dijadwalkan'],
        'in_progress' => ['bg-amber-50 border-amber-200 text-amber-800', 'bg-amber-500', 'Sedang Dimasak'],
        'completed'   => ['bg-emerald-50 border-emerald-200 text-emerald-800', 'bg-emerald-500', 'Selesai'],
        'draft'       => ['bg-slate-50 border-slate-200 text-slate-600', 'bg-slate-400', 'Draft'],
        'cancelled'   => ['bg-rose-50 border-rose-200 text-rose-700', 'bg-rose-500', 'Dibatalkan'],
    ];

    $monthName = $currentDate->translatedFormat('F Y');
    @endphp

    <x-page-header eyebrow="Operasional Dapur Katering" :title="__('Kalender Jadwal Masak Dapur')"
        subtitle="Pantau distribusi jadwal memasak harian, alokasi porsi pesanan katering, dan kesiapan operasional dapur.">
        <x-slot name="actions">
            <div class="flex items-center gap-2.5">
                <a href="{{ route('production-plans.index') }}"
                   class="inline-flex items-center gap-2 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:bg-slate-50 hover:text-primary transition">
                    <x-icon name="table" class="h-4 w-4 text-muted" />
                    <span>Tampilan Tabel</span>
                </a>

                @if ($canManage)
                <x-button :href="route('production-plans.create')" id="btn-create-production-plan">
                    <x-icon name="plus" class="h-4 w-4" />
                    <span>Buat Rencana Baru</span>
                </x-button>
                @endif
            </div>
        </x-slot>
    </x-page-header>

    <div class="space-y-6">

        <x-flash-alert />

        {{-- Navigasi Bulan & KPI Bulanan --}}
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            {{-- Kontrol Pemilih Bulan --}}
            <div class="inline-flex items-center gap-2 rounded-card border border-line bg-white p-1.5 shadow-card">
                <a href="{{ route('production-plans.calendar', ['month' => $prevMonth, 'year' => $prevYear]) }}"
                   class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-line text-slate-600 hover:bg-slate-50 hover:text-primary transition"
                   title="Bulan sebelumnya" aria-label="Bulan sebelumnya">
                    <x-icon name="chevron-left" class="h-4 w-4" />
                </a>

                <div class="min-w-[170px] text-center font-display text-base font-bold capitalize text-ink">
                    {{ $monthName }}
                </div>

                <a href="{{ route('production-plans.calendar', ['month' => $nextMonth, 'year' => $nextYear]) }}"
                   class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-line text-slate-600 hover:bg-slate-50 hover:text-primary transition"
                   title="Bulan berikutnya" aria-label="Bulan berikutnya">
                    <x-icon name="chevron-right" class="h-4 w-4" />
                </a>

                <div class="h-5 w-px bg-line mx-1"></div>

                <a href="{{ route('production-plans.calendar', ['month' => now()->month, 'year' => now()->year]) }}"
                   class="rounded-lg px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-primary/10 hover:text-primary transition">
                    Bulan Ini
                </a>
            </div>

            {{-- 4 Metrik Ringkasan Kalender --}}
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:gap-4">
                <div class="rounded-lg border border-line bg-white px-3.5 py-2.5 shadow-xs">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-muted">Total Batch</div>
                    <div class="mt-0.5 text-lg font-bold font-display text-ink">{{ $totalPlans }} <span class="text-xs font-normal text-muted">Jadwal</span></div>
                </div>
                <div class="rounded-lg border border-line bg-white px-3.5 py-2.5 shadow-xs">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-muted">Target Masak</div>
                    <div class="mt-0.5 text-lg font-bold font-display text-primary">{{ number_format($totalPortions, 0, ',', '.') }} <span class="text-xs font-normal text-muted">Porsi</span></div>
                </div>
                <div class="rounded-lg border border-line bg-white px-3.5 py-2.5 shadow-xs">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Pesanan Belum Direncanakan</div>
                    <div class="mt-0.5 text-lg font-bold font-display {{ ($unplannedOrdersCount ?? 0) > 0 ? 'text-rose-600' : 'text-amber-600' }}">{{ $unplannedOrdersCount ?? 0 }} <span class="text-xs font-normal text-muted">Pesanan</span></div>
                </div>
                <div class="rounded-lg border border-line bg-white px-3.5 py-2.5 shadow-xs">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Selesai</div>
                    <div class="mt-0.5 text-lg font-bold font-display text-emerald-600">{{ $completedBatches }} <span class="text-xs font-normal text-muted">Batch</span></div>
                </div>
            </div>
        </div>

        {{-- Daftar Pesanan Terkonfirmasi Bulan Ini --}}
        @if (isset($monthOrders) && $monthOrders->isNotEmpty())
        <div class="rounded-card border border-line bg-white p-4 shadow-card">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-ink">Pesanan Katering Terkonfirmasi ({{ $monthName }})</h2>
                    <p class="text-xs text-muted">Klik buat rencana untuk menyusun jadwal masak dengan ID pesanan dan tanggal kirim terisi otomatis.</p>
                </div>
                <span class="text-xs font-medium text-muted">{{ $monthOrders->count() }} pesanan</span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-xs">
                    <thead class="bg-slate-50 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-3 py-2">Tgl Kirim</th>
                            <th class="px-3 py-2">Pesanan &amp; Pelanggan</th>
                            <th class="px-3 py-2">Menu &amp; Porsi</th>
                            <th class="px-3 py-2">Status Rencana</th>
                            <th class="px-3 py-2">Status Bahan (MR)</th>
                            <th class="px-3 py-2">Kesiapan Stok</th>
                            <th class="px-3 py-2 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($monthOrders as $ord)
                            @php $meta = $orderMeta[$ord->id] ?? []; @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="whitespace-nowrap px-3 py-2.5 font-medium text-ink">
                                    {{ $ord->delivery_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="font-semibold text-ink">{{ $ord->order_number }}</div>
                                    <div class="text-muted">{{ $ord->customer?->name ?? 'Pelanggan' }}</div>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="font-medium text-ink">{{ number_format($meta['total_portions'] ?? 0, 0, ',', '.') }} porsi</div>
                                    <div class="truncate max-w-[220px] text-muted">{{ $meta['menu_summary'] ?: '-' }}</div>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-medium {{ ($meta['has_plan'] ?? false) ? 'bg-blue-50 text-blue-800' : 'bg-amber-50 text-amber-800' }}">
                                        {{ $meta['plan_status_label'] ?? 'Belum Ada Rencana' }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-slate-700">
                                    {{ $meta['mr_status_label'] ?? 'Belum Diajukan' }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5">
                                    @if ($meta['has_shortage'] ?? false)
                                        <span class="inline-flex rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700">
                                            Stok Kurang ({{ $meta['shortage_count'] }} bahan)
                                        </span>
                                    @else
                                        <span class="inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">
                                            Stok Cukup
                                        </span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right">
                                    @if (! empty($meta['active_plan']))
                                        <a href="{{ route('production-plans.show', $meta['active_plan']) }}" class="font-semibold text-primary hover:underline">Lihat Rencana</a>
                                    @elseif ($canManage)
                                        <a href="{{ route('production-plans.create', ['catering_order_id' => $ord->id]) }}" class="inline-flex items-center gap-1 rounded-md bg-primary px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-primary-dark">
                                            Buat Rencana
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        {{-- Grid Kalender Bulanan --}}
        <div class="rounded-card border border-line bg-white shadow-card overflow-hidden">
            <div class="overflow-x-auto">
                <div class="min-w-[680px]">
            {{-- Header Nama Hari --}}
            <div class="grid grid-cols-7 border-b border-line bg-slate-50/80 text-center text-xs font-bold uppercase tracking-wider text-slate-600">
                <div class="py-3">Senin</div>
                <div class="py-3">Selasa</div>
                <div class="py-3">Rabu</div>
                <div class="py-3">Kamis</div>
                <div class="py-3">Jumat</div>
                <div class="py-3 text-blue-700">Sabtu</div>
                <div class="py-3 text-rose-700">Minggu</div>
            </div>

            {{-- Slot Hari Kalender --}}
            <div class="grid grid-cols-7 gap-px bg-slate-200">
                @foreach ($calendarDays as $day)
                    @php
                        $isCurrentMonth = $day['is_current_month'];
                        $isToday = $day['is_today'];
                        $plans = $day['plans'];
                    @endphp
                    <div class="min-h-[135px] flex flex-col justify-between p-2.5 transition {{ $isCurrentMonth ? 'bg-white' : 'bg-slate-50/70 text-slate-400' }} hover:bg-slate-50/50">
                        {{-- Bilah Tanggal Atas --}}
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="text-[11px] font-bold text-muted">
                                @if ($loop->first || $day['day_number'] === 1)
                                    {{ $day['date']->translatedFormat('M') }}
                                @endif
                            </span>

                            @if ($isToday)
                                <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-primary font-bold text-xs text-white shadow-xs">
                                    {{ $day['day_number'] }}
                                </span>
                            @else
                                <span class="text-xs font-semibold {{ $isCurrentMonth ? 'text-slate-800' : 'text-slate-400' }}">
                                    {{ $day['day_number'] }}
                                </span>
                            @endif
                        </div>

                        {{-- Kartu Batch Rencana Masak & Pesanan Belum Direncanakan --}}
                        <div class="flex-1 space-y-1.5 overflow-y-auto max-h-[150px] pr-0.5">
                            @foreach ($day['unplanned_orders'] ?? [] as $uOrder)
                                @php
                                    $uMeta = $orderMeta[$uOrder->id] ?? [];
                                    $uHref = $canManage
                                        ? route('production-plans.create', ['catering_order_id' => $uOrder->id])
                                        : route('catering-orders.show', $uOrder);
                                @endphp
                                <a href="{{ $uHref }}"
                                   class="group block rounded-md border border-dashed border-amber-300 bg-amber-50/70 p-1.5 text-[11px] text-amber-900 transition hover:border-primary hover:bg-primary/5"
                                   title="Pesanan terkonfirmasi belum ada rencana: {{ $uOrder->order_number }} ({{ $uOrder->customer?->name ?? 'Pelanggan' }}) — {{ $uMeta['total_portions'] ?? 0 }} porsi">
                                    <div class="flex items-center justify-between gap-1 leading-tight">
                                        <span class="font-bold truncate">{{ $uOrder->order_number }}</span>
                                        <span class="rounded bg-amber-200/80 px-1 text-[9px] font-bold">Baru</span>
                                    </div>
                                    <div class="mt-0.5 truncate text-[10px] font-medium">
                                        {{ $uOrder->customer?->name ?? 'Pelanggan' }}
                                    </div>
                                    <div class="mt-0.5 flex items-center justify-between text-[10px]">
                                        <span>{{ number_format($uMeta['total_portions'] ?? 0, 0, ',', '.') }} porsi</span>
                                        @if ($uMeta['has_shortage'] ?? false)
                                            <span class="font-semibold text-rose-700">Stok Kurang</span>
                                        @else
                                            <span class="font-semibold text-primary">+ Rencana</span>
                                        @endif
                                    </div>
                                </a>
                            @endforeach

                            @foreach ($plans as $plan)
                                @php
                                    $st = $statusTone[$plan->status->value] ?? ['bg-slate-50 border-slate-200 text-slate-700', 'bg-slate-400', $plan->status->value];
                                    $pMeta = $planMeta[$plan->id] ?? [];
                                    $custName = $plan->cateringOrder?->customer?->name ?? 'Dapur Umum';
                                    $orderCode = $plan->cateringOrder?->order_number ?? '';
                                    $totalPorsi = $plan->totalPlannedQuantity();
                                    $menuList = $plan->details->map(fn($d) => $d->product?->name)->filter()->take(2)->implode(', ');
                                @endphp
                                <a href="{{ route('production-plans.show', $plan) }}"
                                   class="group block rounded-md border p-1.5 text-[11px] transition shadow-2xs hover:shadow-xs {{ $st[0] }}"
                                   title="Rencana #{{ $plan->plan_number }}&#10;Pesanan: {{ $orderCode }} ({{ $custName }})&#10;Target: {{ $totalPorsi }} Porsi&#10;MR: {{ $pMeta['mr_status_label'] ?? '-' }}&#10;Menu: {{ $menuList }}">
                                    <div class="flex items-center justify-between gap-1 leading-tight">
                                        <span class="font-bold truncate">{{ $plan->plan_number }}</span>
                                        <span class="inline-flex h-1.5 w-1.5 rounded-full {{ $st[1] }}"></span>
                                    </div>
                                    <div class="mt-0.5 truncate text-[10px] font-medium opacity-90">
                                        {{ $custName }}
                                    </div>
                                    <div class="mt-0.5 flex items-center justify-between text-[10px] opacity-80">
                                        <span>{{ number_format($totalPorsi, 0, ',', '.') }} porsi</span>
                                        <span class="font-semibold">{{ $st[2] }}</span>
                                    </div>
                                    <div class="mt-0.5 flex items-center justify-between gap-1 text-[9px] opacity-80">
                                        <span class="truncate">MR: {{ $pMeta['mr_status_label'] ?? 'Belum' }}</span>
                                        @if ($pMeta['has_shortage'] ?? false)
                                            <span class="shrink-0 font-bold text-rose-700">Kurang</span>
                                        @endif
                                    </div>
                                </a>
                            @endforeach
                        </div>

                        {{-- Quick Add jika slot kosong dan role admin/produksi --}}
                        @if ($plans->isEmpty() && $canManage && $isCurrentMonth)
                            <div class="mt-1 pt-1 opacity-0 hover:opacity-100 transition text-right">
                                <a href="{{ route('production-plans.create') }}?production_date={{ $day['date_string'] }}"
                                   class="inline-flex items-center gap-1 text-[10px] font-semibold text-primary hover:text-primary-dark"
                                   title="Buat rencana masak untuk tanggal ini">
                                    <x-icon name="plus" class="h-3 w-3" />
                                    <span>Jadwal</span>
                                </a>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
                </div>
            </div>
        </div>

        {{-- Legenda Status --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-card border border-line bg-white p-4 shadow-card text-xs">
            <span class="font-semibold text-slate-700">Legenda Status Dapur:</span>
            <div class="flex flex-wrap items-center gap-4">
                <span class="flex items-center gap-1.5">
                    <span class="h-2 w-2 rounded-full bg-blue-500"></span>
                    <span class="text-slate-600">Dijadwalkan</span>
                </span>
                <span class="flex items-center gap-1.5">
                    <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                    <span class="text-slate-600">Sedang Dimasak</span>
                </span>
                <span class="flex items-center gap-1.5">
                    <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                    <span class="text-slate-600">Selesai</span>
                </span>
                <span class="flex items-center gap-1.5">
                    <span class="h-2 w-2 rounded-full bg-slate-400"></span>
                    <span class="text-slate-600">Draft</span>
                </span>
            </div>
        </div>

    </div>
</x-app-layout>
