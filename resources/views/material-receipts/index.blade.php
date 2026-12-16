<x-app-layout>
    @php
        $user = Auth::user();
        $isAdmin = $user->isAdmin();
        $isGudang = $user->isGudang();

        $currentSort = ($currentSort ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $tabLink = fn (string $s) => route('material-receipts.index', array_filter([
            'status' => $s,
            'search' => $currentSearch ?: null,
            'date' => $currentDate ?: null,
            'sort' => $currentSort === 'asc' ? 'asc' : null,
        ], fn ($v) => filled($v)));

        $tabs = [
            ['key' => 'pending_confirmation', 'label' => 'Menunggu Konfirmasi', 'count' => $statusCounts['pending_confirmation'] ?? 0],
            ['key' => 'confirmed', 'label' => 'Terkonfirmasi', 'count' => $statusCounts['confirmed'] ?? 0],
            ['key' => 'rejected', 'label' => 'Ditolak', 'count' => $statusCounts['rejected'] ?? 0],
            ['key' => 'all', 'label' => 'Semua', 'count' => $statusCounts['all'] ?? 0],
        ];
    @endphp

    <x-page-header eyebrow="Pengadaan & Penerimaan" title="Penerimaan Bahan Baku"
                   subtitle="Admin mengisi penerimaan bahan (dengan PO maupun langsung), lalu petugas Gudang mengonfirmasi atau menolak sebelum stok gudang bertambah.">
        <x-slot name="actions">
            @if (($statusCounts['pending_confirmation'] ?? 0) > 0)
                <x-badge variant="warning">{{ $statusCounts['pending_confirmation'] }} Menunggu Konfirmasi</x-badge>
            @endif

            @if ($isAdmin)
                <x-button :href="route('material-receipts.create')">
                    <x-icon name="plus" class="h-4 w-4" />
                    Catat Penerimaan Bahan
                </x-button>
            @elseif ($isGudang)
                <x-button variant="outline" :href="route('purchase-orders.create')">
                    <x-icon name="plus" class="h-4 w-4" />
                    Buat PO Bahan Baku
                </x-button>
            @endif
        </x-slot>
    </x-page-header>

    <div class="space-y-6">
        <x-flash-alert />

        {{-- Daftar PO Aktif (Dipesan / Diterima Sebagian) yang Menunggu Penerimaan --}}
        @if (($pendingPurchaseOrders ?? collect())->isNotEmpty())
        <x-card :padding="false" class="overflow-hidden border-primary/20">
            <div class="flex flex-col gap-1 border-b border-line bg-primary/5 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-body font-semibold text-ink">Purchase Order Menunggu Penerimaan ({{ $pendingPurchaseOrders->count() }})</h2>
                    <p class="text-small text-muted">
                        Daftar PO berstatus <strong>Dipesan</strong> atau <strong>Diterima Sebagian</strong> yang masih memiliki sisa bahan untuk dicatat penerimaannya.
                    </p>
                </div>
                <a href="{{ route('purchase-orders.index') }}" class="text-small font-medium text-primary hover:text-primary-dark">
                    Lihat Semua PO &rarr;
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-small">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-2.5 text-left text-label uppercase text-muted xl:px-6">Nomor PO</th>
                            <th class="px-4 py-2.5 text-left text-label uppercase text-muted">Supplier</th>
                            <th class="px-4 py-2.5 text-left text-label uppercase text-muted">Status PO</th>
                            <th class="px-4 py-2.5 text-right text-label uppercase text-muted">Progres Diterima</th>
                            <th class="px-4 py-2.5 text-right text-label uppercase text-muted xl:px-6">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-white">
                        @foreach ($pendingPurchaseOrders as $po)
                        @php $prog = $po->receiptProgress(); @endphp
                        <tr class="transition hover:bg-primary/5">
                            <td class="whitespace-nowrap px-4 py-3 font-semibold text-ink xl:px-6">
                                <a href="{{ route('purchase-orders.show', $po) }}" class="text-primary hover:underline">{{ $po->order_number }}</a>
                                <div class="text-xs font-normal text-muted">{{ $po->order_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3 text-ink">{{ $po->vendor?->name ?? '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $po->status?->badgeClass() ?? 'bg-slate-100 text-slate-700' }}">
                                    {{ $po->status?->label() ?? '-' }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                                <span class="font-semibold text-ink">{{ rtrim(rtrim(number_format($prog['total_accepted'], 2, ',', '.'), '0'), ',') }}</span>
                                <span class="text-muted">/ {{ rtrim(rtrim(number_format($prog['total_ordered'], 2, ',', '.'), '0'), ',') }}</span>
                                <div class="text-xs text-amber-700">Sisa: {{ rtrim(rtrim(number_format($prog['total_remaining'], 2, ',', '.'), '0'), ',') }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right xl:px-6">
                                <div class="inline-flex items-center gap-3">
                                    @if ($isAdmin)
                                    <a href="{{ route('material-receipts.create', ['purchase_order_id' => $po->id]) }}"
                                       class="inline-flex items-center rounded-md bg-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-primary-dark">
                                        Catat Penerimaan
                                    </a>
                                    @endif
                                    <a href="{{ route('purchase-orders.show', $po) }}" class="text-xs font-medium text-primary hover:underline">
                                        Detail PO
                                    </a>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
        @endif

        {{-- Filter & Pencarian + Tab Status --}}
        <x-card class="p-4">
            <div class="flex flex-col gap-4">
                <nav class="flex flex-wrap items-center gap-1.5 rounded-lg border border-line/70 bg-slate-100 p-1" aria-label="Filter status penerimaan">
                    @foreach ($tabs as $tab)
                        @php $isActive = $currentStatus === $tab['key']; @endphp
                        <a href="{{ $tabLink($tab['key']) }}" @if ($isActive) aria-current="page" @endif
                           class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold transition {{ $isActive ? 'bg-white text-primary shadow-sm' : 'text-slate-600 hover:text-ink' }}">
                            <span>{{ $tab['label'] }}</span>
                            <span class="rounded-full px-1.5 py-0.5 text-[10px] tabular-nums {{ $isActive ? 'bg-primary/10 text-primary' : 'bg-slate-200/80 text-slate-600' }}">
                                {{ $tab['count'] }}
                            </span>
                        </a>
                    @endforeach
                </nav>

                <form method="GET" action="{{ route('material-receipts.index') }}" class="flex flex-col gap-3 md:flex-row md:items-end" role="search">
                    <input type="hidden" name="status" value="{{ $currentStatus }}">

                    <div class="flex-1">
                        <label for="receipt_search" class="mb-1 block text-xs font-medium text-muted">Cari Penerimaan</label>
                        <div class="relative">
                            <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <input id="receipt_search" type="search" name="search" value="{{ $currentSearch ?? '' }}"
                                   placeholder="Cari No. RC, No. PO, Supplier, Bahan, Catatan, atau 'Langsung'..."
                                   class="h-10 w-full rounded-lg border border-line bg-slate-50 pl-10 pr-4 text-sm text-ink placeholder:text-muted/70 focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/20">
                        </div>
                    </div>

                    <div class="w-full md:w-44">
                        <label for="receipt_date_filter" class="mb-1 block text-xs font-medium text-muted">Tanggal Terima</label>
                        <input id="receipt_date_filter" type="date" name="date" value="{{ $currentDate ?? '' }}"
                               class="h-10 w-full rounded-lg border border-line bg-slate-50 px-3 text-sm text-ink focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/20">
                    </div>

                    <div class="w-full md:w-44">
                        <label for="receipt_sort" class="mb-1 block text-xs font-medium text-muted">Urutan</label>
                        <select id="receipt_sort" name="sort" onchange="this.form.submit()"
                                class="h-10 w-full rounded-lg border border-line bg-slate-50 px-3 text-sm text-ink focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/20">
                            <option value="desc" @selected($currentSort === 'desc')>Terbaru (DESC)</option>
                            <option value="asc" @selected($currentSort === 'asc')>Terlama (ASC)</option>
                        </select>
                    </div>

                    <div class="flex items-center gap-2">
                        <x-button type="submit">Terapkan</x-button>
                        @if (filled($currentSearch) || filled($currentDate) || $currentSort === 'asc')
                            <a href="{{ route('material-receipts.index', ['status' => $currentStatus]) }}"
                               class="inline-flex h-10 items-center rounded-lg border border-line bg-white px-3 text-small font-medium text-muted transition hover:text-ink">
                                Reset
                            </a>
                        @endif
                    </div>
                </form>
            </div>
        </x-card>

        {{-- Tabel Penerimaan Bahan --}}
        <x-card :padding="false" class="overflow-hidden">
            @if ($receipts->isEmpty())
                <div class="px-6 py-12 text-center text-muted">
                    <div class="flex flex-col items-center justify-center">
                        <x-icon name="inbox" class="mb-3 h-10 w-10 text-muted/50" />
                        <p class="font-medium text-ink">Tidak ada data penerimaan bahan</p>
                        <p class="mt-1 text-small text-muted">
                            @if ($currentStatus === 'pending_confirmation')
                                Belum ada penerimaan bahan yang menunggu konfirmasi Gudang saat ini.
                            @else
                                Tidak ditemukan data yang sesuai dengan filter atau pencarian Anda.
                            @endif
                        </p>
                    </div>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-body">
                        <thead class="bg-primary/5">
                            <tr>
                                <th class="px-4 py-3.5 text-left text-label uppercase text-muted xl:px-6">No. Penerimaan</th>
                                <th class="hidden px-4 py-3.5 text-left text-label uppercase text-muted md:table-cell">Tanggal Terima</th>
                                <th class="px-4 py-3.5 text-left text-label uppercase text-muted">Supplier &amp; Referensi</th>
                                <th class="hidden px-4 py-3.5 text-left text-label uppercase text-muted lg:table-cell">Ringkasan Bahan</th>
                                <th class="px-4 py-3.5 text-left text-label uppercase text-muted">Status</th>
                                <th class="px-4 py-3.5 text-right text-label uppercase text-muted xl:px-6">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line bg-white">
                            @foreach ($receipts as $rc)
                                @php
                                    $statusEnum = $rc->resolvedStatus();
                                    $poNumber = $rc->resolvedPoNumber();
                                    $supplierName = $rc->resolvedSupplierName();
                                    $goodSum = (float) $rc->details->filter(fn ($d) => $d->condition->isAccepted())->sum('quantity');
                                    $badSum = (float) $rc->details->filter(fn ($d) => ! $d->condition->isAccepted())->sum('quantity');
                                    $ingredientPreview = $rc->details->take(2)->map(fn ($d) => $d->resolvedIngredientName())->implode(', ');
                                    $extraCount = max(0, $rc->details->count() - 2);
                                @endphp
                                <tr class="transition hover:bg-primary/5">
                                    <td class="whitespace-nowrap px-4 py-4 xl:px-6">
                                        <a href="{{ route('material-receipts.show', $rc) }}" class="font-semibold text-primary transition hover:text-primary-dark">
                                            {{ $rc->receipt_number }}
                                        </a>
                                        <div class="mt-0.5 text-xs text-muted md:hidden">
                                            {{ $rc->receipt_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}
                                            · {{ $rc->details_count ?? $rc->details->count() }} item
                                        </div>
                                    </td>
                                    <td class="hidden whitespace-nowrap px-4 py-4 text-small text-muted md:table-cell">
                                        <div>{{ $rc->receipt_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}</div>
                                        <div class="text-xs text-muted">Oleh: {{ $rc->creator?->name ?? $rc->receiver?->name ?? '-' }}</div>
                                    </td>
                                    <td class="px-4 py-4">
                                        @if ($poNumber)
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <x-badge variant="info">Dari PO</x-badge>
                                                @if ($rc->purchaseOrder)
                                                    <a href="{{ route('purchase-orders.show', $rc->purchaseOrder) }}" class="text-small font-medium text-primary hover:underline">
                                                        {{ $poNumber }}
                                                    </a>
                                                @else
                                                    <span class="text-small font-medium text-ink">{{ $poNumber }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <x-badge variant="neutral">Penerimaan Langsung (Tanpa PO)</x-badge>
                                        @endif
                                        <div class="mt-1 text-small text-muted">
                                            Supplier: <span class="font-medium text-ink">{{ $supplierName ?? 'Pembelian Langsung / Umum' }}</span>
                                        </div>
                                    </td>
                                    <td class="hidden px-4 py-4 lg:table-cell">
                                        <div class="max-w-xs truncate font-medium text-ink" title="{{ $rc->details->map(fn ($d) => $d->resolvedIngredientName())->implode(', ') }}">
                                            {{ $ingredientPreview ?: '-' }}@if ($extraCount > 0) <span class="text-muted">+{{ $extraCount }} lainnya</span>@endif
                                        </div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs tabular-nums">
                                            <span class="text-success-text">Baik: {{ rtrim(rtrim(number_format($goodSum, 3, '.', ''), '0'), '.') }}</span>
                                            @if ($badSum > 0)
                                                <span class="text-danger-text">Rusak/Ditolak: {{ rtrim(rtrim(number_format($badSum, 3, '.', ''), '0'), '.') }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-4">
                                        <x-badge :variant="$statusEnum->badgeVariant()">{{ $statusEnum->shortLabel() }}</x-badge>
                                        @if ($rc->isRejected() && $rc->rejection_reason)
                                            <div class="mt-1 max-w-[190px] truncate text-xs text-danger-text" title="{{ $rc->rejection_reason }}">
                                                {{ $rc->rejection_reason }}
                                            </div>
                                        @elseif ($rc->isConfirmed() && $rc->confirmer)
                                            <div class="mt-1 text-xs text-muted">
                                                Oleh {{ $rc->confirmer->name }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-4 text-right text-small font-medium xl:px-6">
                                        <div class="inline-flex items-center justify-end gap-2">
                                            @if ($isGudang && $rc->isPendingConfirmation())
                                                <a href="{{ route('material-receipts.show', $rc) }}"
                                                   class="rounded-md bg-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-primary-dark">
                                                    Konfirmasi / Tolak
                                                </a>
                                            @else
                                                <a href="{{ route('material-receipts.show', $rc) }}"
                                                   class="text-primary transition hover:text-primary-dark">
                                                    Detail &rarr;
                                                </a>
                                            @endif

                                            @if ($isAdmin && $rc->isPendingConfirmation())
                                                <a href="{{ route('material-receipts.edit', $rc) }}"
                                                   class="rounded-md border border-line bg-white px-2.5 py-1 text-xs font-medium text-ink transition hover:bg-slate-50">
                                                    Edit
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($receipts->hasPages())
                    <div class="border-t border-line bg-primary/5 px-6 py-4">
                        {{ $receipts->links() }}
                    </div>
                @endif
            @endif
        </x-card>
    </div>
</x-app-layout>
