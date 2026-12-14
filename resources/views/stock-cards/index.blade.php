<x-app-layout>
    @php
        $canManage = Auth::user()?->isGudang() ?? false;
        $hasFilter = $selectedIngredientId || $selectedType || $fromDate || $toDate;
        $receiptMap = $receiptSources ?? collect();
        $requestMap = $requestSources ?? collect();
        $returnMap = $returnSources ?? collect();

        $resolveSource = function ($tx) use ($receiptMap, $requestMap, $returnMap): array {
            $refType = strtolower((string) ($tx->reference_type ?? ''));
            $refId = $tx->reference_id;

            if ($refType === 'material_return' && $refId) {
                $ret = $returnMap->get($refId);
                $planNum = $ret?->productionPlan?->plan_number;

                return [
                    'label' => 'Pengembalian Sisa',
                    'sub' => $planNum ? 'Rencana ' . $planNum : ('Pemakaian #' . $refId),
                    'href' => $ret && $ret->productionPlan ? route('production-plans.material-usages.show', $ret->productionPlan) : null,
                ];
            }

            if (in_array($refType, ['material_receipt', 'materialreceipt'], true) && $refId) {
                $rc = $receiptMap->get($refId);
                $label = $rc ? $rc->receipt_number : ('Penerimaan #' . $refId);
                $po = $rc?->po_number_snapshot ?? $rc?->purchaseOrder?->order_number;

                return [
                    'label' => $label,
                    'sub' => $po ? 'PO ' . $po : 'Penerimaan Langsung',
                    'href' => $rc && ! $rc->trashed() ? route('material-receipts.show', $rc) : null,
                ];
            }

            if ($refType === 'material_request' && $refId) {
                $mr = $requestMap->get($refId);
                $label = '#MR-' . str_pad((string) $refId, 4, '0', STR_PAD_LEFT);
                $plan = $mr?->productionPlan?->plan_number;

                return [
                    'label' => $label,
                    'sub' => $plan ? 'Rencana ' . $plan : 'Permintaan Mandiri',
                    'href' => $mr && ! $mr->trashed() ? route('material-requests.show', $mr) : null,
                ];
            }

            if ($refType === 'initial_stock') {
                return ['label' => 'Saldo Awal', 'sub' => 'Master Bahan Baku', 'href' => null];
            }

            if ($refType === 'adjustment') {
                return ['label' => 'Penyesuaian Fisik', 'sub' => 'Stock Opname', 'href' => null];
            }

            return [
                'label' => $refType !== '' ? ucfirst(str_replace('_', ' ', $refType)) : '-',
                'sub' => $refId ? '#' . $refId : null,
                'href' => null,
            ];
        };

        $selectClass = 'block w-full rounded-input border border-line bg-white px-3 py-2.5 text-body text-ink focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary';
        $inputClass = 'block w-full rounded-input border border-line bg-white px-3 py-2.5 text-body text-ink focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary';

        // Tab jenis mutasi membawa bahan baku dan rentang tanggal
        $tabLink = fn ($t) => route('stock-cards.index', array_filter([
            'ingredient_id' => $selectedIngredientId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'transaction_type' => $t,
        ]));
        $tabs = [
            ['label' => 'Semua Jenis',  'value' => ''],
            ['label' => 'Stok Masuk',   'value' => 'in'],
            ['label' => 'Stok Keluar',  'value' => 'out'],
            ['label' => 'Penyesuaian',  'value' => 'adjustment'],
        ];
    @endphp

    <x-page-header eyebrow="Pengadaan" :title="__('Buku Kartu Mutasi Stok Bahan Baku')"
                   subtitle="Histori lengkap seluruh mutasi stok bahan (masuk penerimaan, keluar dapur, dan penyesuaian fisik).">
        <x-slot name="actions">
            @if ($canManage)
            <x-button :href="route('stock-adjustments.create')">
                <x-icon name="plus" class="h-4 w-4" />
                Penyesuaian Fisik
            </x-button>
            @endif
        </x-slot>
    </x-page-header>

    <div class="space-y-4 sm:space-y-6" x-data="{ detailModalOpen: false, detailTx: { date: '', time: '', ingredient: '', typeLabel: '', qtyText: '', balanceText: '', sourceLabel: '', sourceSub: '', sourceHref: '', operator: '', notes: '' } }">

        <x-flash-alert />

        <!-- Filter: bahan baku + tanggal + tab jenis mutasi dalam satu card -->
        <x-card>
            <div class="space-y-4">
                <form method="GET" action="{{ route('stock-cards.index') }}"
                      class="grid grid-cols-2 items-end gap-3 sm:gap-4 xl:grid-cols-[1fr_11rem_11rem_auto]">
                    <input type="hidden" name="transaction_type" value="{{ $selectedType }}">

                    <div class="col-span-2 xl:col-span-1">
                        <label for="ingredient_id" class="mb-1.5 block text-label uppercase text-muted">Bahan Baku</label>
                        <select name="ingredient_id" id="ingredient_id" onchange="this.form.submit()" class="{{ $selectClass }}">
                            <option value="">Semua Bahan Baku</option>
                            @foreach ($ingredients as $ing)
                            <option value="{{ $ing->id }}" {{ $selectedIngredientId == $ing->id ? 'selected' : '' }}>
                                {{ $ing->name }} (Saldo: {{ (float) ($ing->current_stock ?? 0) }} {{ $ing->unit }})
                            </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label for="from_date" class="mb-1.5 block text-label uppercase text-muted">Dari Tanggal</label>
                        <input type="date" name="from_date" id="from_date" value="{{ $fromDate }}"
                               onchange="this.form.submit()" class="{{ $inputClass }}">
                    </div>

                    <div class="min-w-0">
                        <label for="to_date" class="mb-1.5 block text-label uppercase text-muted">Sampai Tanggal</label>
                        <input type="date" name="to_date" id="to_date" value="{{ $toDate }}"
                               onchange="this.form.submit()" class="{{ $inputClass }}">
                    </div>

                    @if ($hasFilter)
                    <div class="col-span-2 flex items-center xl:col-span-1 xl:h-[2.625rem]">
                        <a href="{{ route('stock-cards.index') }}"
                           class="inline-flex min-h-[44px] items-center text-small font-medium text-primary hover:text-primary-dark xl:min-h-0">Reset filter</a>
                    </div>
                    @endif
                </form>

                {{-- Tab jenis mutasi: bisa digeser horizontal di HP --}}
                <nav class="flex w-full items-center gap-1 overflow-x-auto rounded-full bg-primary/5 p-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" aria-label="Filter jenis mutasi">
                    @foreach ($tabs as $tab)
                    @php $isCurrent = (string) $selectedType === $tab['value']; @endphp
                    <a href="{{ $tabLink($tab['value']) }}"
                       @if ($isCurrent) aria-current="page" @endif
                       class="flex min-h-[40px] flex-1 shrink-0 items-center justify-center whitespace-nowrap rounded-full px-4 py-2 text-center text-small font-semibold transition sm:px-5 {{ $isCurrent ? 'bg-primary text-white shadow-sm' : 'text-ink hover:text-primary' }}">
                        {{ $tab['label'] }}
                    </a>
                    @endforeach
                </nav>
            </div>
        </x-card>

        <!-- Ringkasan saldo jika bahan dipilih -->
        @if ($selectedIngredient)
        <x-card>
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="text-label uppercase text-muted">Kartu Stok Terpilih</p>
                    <h2 class="mt-1 break-words text-lg font-semibold text-ink">{{ $selectedIngredient->name }}</h2>
                </div>
                <div class="sm:text-right">
                    <p class="text-label uppercase text-muted">Saldo Fisik Saat Ini</p>
                    <p class="mt-1 text-2xl font-semibold text-primary">
                        {{ number_format((float) $selectedIngredient->current_stock, 2, ',', '.') }}
                        <span class="text-body font-medium text-muted">{{ $selectedIngredient->unit }}</span>
                    </p>
                </div>
            </div>
        </x-card>
        @endif

        <!-- Kartu stok -->
        <x-card :padding="false" class="overflow-hidden">

            {{-- ===== HP & tablet kecil: daftar kartu ===== --}}
            <ul class="divide-y divide-line bg-white md:hidden" aria-label="Daftar mutasi stok">
                @forelse ($transactions as $tx)
                @php
                    $type = strtolower($tx->transaction_type);
                    $qty = (float) $tx->quantity;
                    $unit = $tx->ingredient?->unit ?? '';
                    $balanceAfter = $runningBalances[$tx->id] ?? null;

                    if ($type === 'in') {
                        $qtyText = '+' . number_format($qty, 2, ',', '.') . ' ' . $unit;
                        $qtyClass = 'text-success-text';
                    } elseif ($type === 'out') {
                        $qtyText = '-' . number_format($qty, 2, ',', '.') . ' ' . $unit;
                        $qtyClass = 'text-danger-text';
                    } else {
                        $qtyText = ($qty >= 0 ? '+' : '') . number_format($qty, 2, ',', '.') . ' ' . $unit;
                        $qtyClass = $qty >= 0 ? 'text-ink' : 'text-danger-text';
                    }
                @endphp
                <li class="space-y-2 px-4 py-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="break-words font-medium text-ink">{{ $tx->ingredient?->name ?? '-' }}</p>
                            <p class="mt-0.5 text-xs tabular-nums text-muted">{{ $tx->transaction_date?->format('d/m/Y') }}</p>
                        </div>
                        @if ($type === 'in')
                        <span class="inline-flex shrink-0 items-center gap-1 rounded-full border border-success-text/20 bg-success-bg px-2 py-0.5 text-xs font-medium text-success-text">
                            <span class="h-1.5 w-1.5 rounded-full bg-success-text"></span> Masuk
                        </span>
                        @elseif ($type === 'out')
                        <span class="inline-flex shrink-0 items-center gap-1 rounded-full border border-danger-text/20 bg-danger-bg px-2 py-0.5 text-xs font-medium text-danger-text">
                            <span class="h-1.5 w-1.5 rounded-full bg-danger-text"></span> Keluar
                        </span>
                        @else
                        <span class="inline-flex shrink-0 items-center gap-1 rounded-full border border-info-text/20 bg-info-bg px-2 py-0.5 text-xs font-medium text-info-text">
                            <span class="h-1.5 w-1.5 rounded-full bg-info-text"></span> Penyesuaian
                        </span>
                        @endif
                    </div>

                    <dl class="grid grid-cols-2 gap-3 rounded-input bg-primary/5 p-3">
                        <div>
                            <dt class="text-label uppercase text-muted">Jumlah</dt>
                            <dd class="mt-0.5 text-sm font-semibold tabular-nums {{ $qtyClass }}">{{ $qtyText }}</dd>
                        </div>
                        <div>
                            <dt class="text-label uppercase text-muted">Saldo Berjalan</dt>
                            <dd class="mt-0.5 text-sm font-semibold tabular-nums text-ink">
                                {{ $balanceAfter !== null ? number_format((float) $balanceAfter, 2, ',', '.') . ' ' . $unit : '-' }}
                            </dd>
                        </div>
                    </dl>

                    @if ($tx->notes)
                    <p class="break-words text-xs text-muted">{{ $tx->notes }}</p>
                    @endif
                    @php $source = $resolveSource($tx); @endphp
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-muted">
                        <span>Sumber:
                            @if ($source['href'])
                                <a href="{{ $source['href'] }}" class="font-medium text-primary hover:underline">{{ $source['label'] }}</a>
                            @else
                                <span class="font-medium text-ink">{{ $source['label'] }}</span>
                            @endif
                        </span>
                        <span>Operator: <span class="font-medium text-ink">{{ $tx->creator?->name ?? '-' }}</span></span>
                    </div>
                </li>
                @empty
                <li class="px-4 py-12 text-center text-muted">
                    <p class="font-medium text-ink">Belum ada riwayat mutasi stok yang sesuai dengan filter.</p>
                    @if ($hasFilter)
                    <a href="{{ route('stock-cards.index') }}" class="mt-1 inline-flex min-h-[44px] items-center text-small font-medium text-primary hover:text-primary-dark">Reset filter</a>
                    @endif
                </li>
                @endforelse
            </ul>

            {{-- ===== Tablet & desktop: tabel ===== --}}
            <div tabindex="0" role="region" aria-label="Buku kartu mutasi stok bahan baku" class="table-region hidden overflow-x-auto md:block">
                <table class="min-w-[900px] w-full text-body">
                    <thead class="bg-primary/5">
                        <tr>
                            <th scope="col" class="px-3 py-3 text-left text-label uppercase text-muted">Tanggal &amp; Waktu</th>
                            <th scope="col" class="px-3 py-3 text-left text-label uppercase text-muted">Bahan Baku</th>
                            <th scope="col" class="px-3 py-3 text-left text-label uppercase text-muted">Mutasi</th>
                            <th scope="col" class="px-3 py-3 text-right text-label uppercase text-muted">Masuk</th>
                            <th scope="col" class="px-3 py-3 text-right text-label uppercase text-muted">Keluar</th>
                            <th scope="col" class="px-3 py-3 text-right text-label uppercase text-muted">Penyesuaian</th>
                            <th scope="col" class="px-3 py-3 text-right text-label uppercase text-muted">Saldo Sesudah</th>
                            <th scope="col" class="px-3 py-3 text-left text-label uppercase text-muted">Sumber</th>
                            <th scope="col" class="hidden px-3 py-3 text-left text-label uppercase text-muted lg:table-cell">Pengguna</th>
                            <th scope="col" class="px-3 py-3 text-right text-label uppercase text-muted">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-white">
                        @forelse ($transactions as $tx)
                        @php
                            $type = strtolower($tx->transaction_type);
                            $qty = (float) $tx->quantity;
                            $unit = $tx->ingredient?->unit ?? '';
                            $balanceAfter = $runningBalances[$tx->id] ?? null;
                            $source = $resolveSource($tx);
                            $typeLabel = $type === 'in' ? 'Masuk' : ($type === 'out' ? 'Keluar' : 'Penyesuaian');
                            $qtyTextModal = $type === 'in'
                                ? '+' . number_format($qty, 2, ',', '.') . ' ' . $unit
                                : ($type === 'out'
                                    ? '-' . number_format($qty, 2, ',', '.') . ' ' . $unit
                                    : (($qty >= 0 ? '+' : '') . number_format($qty, 2, ',', '.') . ' ' . $unit));
                        @endphp
                        <tr class="transition hover:bg-primary/5">
                            <td class="whitespace-nowrap px-3 py-3 text-xs tabular-nums text-ink">
                                <div>{{ $tx->transaction_date?->format('d/m/Y') }}</div>
                                @if ($tx->created_at)
                                    <div class="text-[11px] text-muted">{{ $tx->created_at->format('H:i') }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-3 font-medium text-ink">
                                <div class="max-w-[9rem] truncate" title="{{ $tx->ingredient?->name ?? '-' }}">{{ $tx->ingredient?->name ?? '-' }}</div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-3">
                                @if ($type === 'in')
                                <span class="inline-flex items-center gap-1 rounded-full border border-success-text/20 bg-success-bg px-2 py-0.5 text-xs font-medium text-success-text">
                                    <span class="h-1.5 w-1.5 rounded-full bg-success-text"></span> Masuk
                                </span>
                                @elseif ($type === 'out')
                                <span class="inline-flex items-center gap-1 rounded-full border border-danger-text/20 bg-danger-bg px-2 py-0.5 text-xs font-medium text-danger-text">
                                    <span class="h-1.5 w-1.5 rounded-full bg-danger-text"></span> Keluar
                                </span>
                                @else
                                <span class="inline-flex items-center gap-1 rounded-full border border-info-text/20 bg-info-bg px-2 py-0.5 text-xs font-medium text-info-text">
                                    <span class="h-1.5 w-1.5 rounded-full bg-info-text"></span> Penyesuaian
                                </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-3 text-right text-xs font-medium tabular-nums text-success-text">
                                {{ $type === 'in' ? '+' . number_format($qty, 2, ',', '.') . ' ' . $unit : '-' }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-3 text-right text-xs font-medium tabular-nums text-danger-text">
                                {{ $type === 'out' ? '-' . number_format($qty, 2, ',', '.') . ' ' . $unit : '-' }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-3 text-right text-xs font-medium tabular-nums {{ $qty >= 0 ? 'text-ink' : 'text-danger-text' }}">
                                @if ($type === 'adjustment')
                                {{ ($qty >= 0 ? '+' : '') . number_format($qty, 2, ',', '.') . ' ' . $unit }}
                                @else
                                -
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-3 text-right text-xs font-semibold tabular-nums text-ink">
                                {{ $balanceAfter !== null ? number_format((float) $balanceAfter, 2, ',', '.') . ' ' . $unit : '-' }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-3 text-xs">
                                @if ($source['href'])
                                    <a href="{{ $source['href'] }}" class="font-medium text-primary hover:underline">{{ $source['label'] }}</a>
                                @else
                                    <span class="font-medium text-ink">{{ $source['label'] }}</span>
                                @endif
                                @if (! empty($source['sub']))
                                    <div class="text-[11px] text-muted">{{ $source['sub'] }}</div>
                                @endif
                            </td>
                            <td class="hidden whitespace-nowrap px-3 py-3 text-xs text-muted lg:table-cell">
                                <div class="max-w-[7.5rem] truncate" title="{{ $tx->creator?->name ?? '-' }}">{{ $tx->creator?->name ?? '-' }}</div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-3 text-right text-xs font-medium">
                                <button type="button"
                                    @click="detailTx = @js([
                                        'date' => $tx->transaction_date?->format('d/m/Y') ?? '-',
                                        'time' => $tx->created_at?->format('H:i') ?? '-',
                                        'ingredient' => $tx->ingredient?->name ?? '-',
                                        'typeLabel' => $typeLabel,
                                        'qtyText' => $qtyTextModal,
                                        'balanceText' => $balanceAfter !== null ? number_format((float) $balanceAfter, 2, ',', '.') . ' ' . $unit : '-',
                                        'sourceLabel' => $source['label'],
                                        'sourceSub' => $source['sub'] ?? '',
                                        'sourceHref' => $source['href'] ?? '',
                                        'operator' => $tx->creator?->name ?? '-',
                                        'notes' => $tx->notes ?: '-',
                                    ]); detailModalOpen = true"
                                    class="text-primary transition hover:text-primary-dark hover:underline">Detail</button>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="10" class="px-6 py-12 text-center text-muted">
                                <p class="font-medium text-ink">Belum ada riwayat mutasi stok yang sesuai dengan filter.</p>
                                @if ($hasFilter)
                                <a href="{{ route('stock-cards.index') }}" class="mt-1 inline-block text-small font-medium text-primary hover:text-primary-dark">Reset filter</a>
                                @endif
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            @if ($transactions->hasPages())
            <div class="border-t border-line bg-primary/5 px-4 py-4 sm:px-6">
                {{ $transactions->links() }}
            </div>
            @endif
        </x-card>

        {{-- Modal Detail Mutasi (Read-only untuk Penelusuran Sumber) --}}
        <div x-show="detailModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" @keydown.escape.window="detailModalOpen = false">
            <div class="flex min-h-screen items-center justify-center px-4 py-8">
                <div class="fixed inset-0 bg-black/50" @click="detailModalOpen = false" aria-hidden="true"></div>
                <div x-show="detailModalOpen" x-transition class="relative w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
                    <div class="flex items-start justify-between gap-3 border-b border-line pb-3">
                        <div>
                            <p class="text-label uppercase text-muted">Penelusuran Kartu Stok</p>
                            <h3 class="mt-0.5 text-lg font-semibold text-ink" x-text="detailTx.ingredient"></h3>
                        </div>
                        <button type="button" @click="detailModalOpen = false" class="rounded-lg p-1.5 text-muted hover:bg-slate-100 hover:text-ink" aria-label="Tutup">
                            <x-icon name="close" class="h-4 w-4" />
                        </button>
                    </div>
                    <dl class="mt-4 grid grid-cols-2 gap-3 text-small">
                        <div class="rounded-input bg-primary/5 p-3">
                            <dt class="text-label uppercase text-muted">Tanggal &amp; Waktu</dt>
                            <dd class="mt-1 font-medium text-ink" x-text="detailTx.date + ' ' + detailTx.time"></dd>
                        </div>
                        <div class="rounded-input bg-primary/5 p-3">
                            <dt class="text-label uppercase text-muted">Jenis Mutasi</dt>
                            <dd class="mt-1 font-medium text-ink" x-text="detailTx.typeLabel"></dd>
                        </div>
                        <div class="rounded-input bg-primary/5 p-3">
                            <dt class="text-label uppercase text-muted">Jumlah Mutasi</dt>
                            <dd class="mt-1 font-semibold text-ink" x-text="detailTx.qtyText"></dd>
                        </div>
                        <div class="rounded-input bg-primary/5 p-3">
                            <dt class="text-label uppercase text-muted">Saldo Sesudah Mutasi</dt>
                            <dd class="mt-1 font-semibold text-primary" x-text="detailTx.balanceText"></dd>
                        </div>
                        <div class="col-span-2 rounded-input bg-primary/5 p-3">
                            <dt class="text-label uppercase text-muted">Sumber Dokumen &amp; Pengguna</dt>
                            <dd class="mt-1 font-medium text-ink">
                                <template x-if="detailTx.sourceHref">
                                    <a :href="detailTx.sourceHref" class="text-primary hover:underline" x-text="detailTx.sourceLabel"></a>
                                </template>
                                <template x-if="!detailTx.sourceHref">
                                    <span x-text="detailTx.sourceLabel"></span>
                                </template>
                                <span x-show="detailTx.sourceSub" class="text-muted" x-text="' (' + detailTx.sourceSub + ')'"></span>
                                <div class="mt-1 text-xs text-muted">Oleh: <span class="font-medium text-ink" x-text="detailTx.operator"></span></div>
                            </dd>
                        </div>
                        <div class="col-span-2 rounded-input bg-primary/5 p-3">
                            <dt class="text-label uppercase text-muted">Catatan Lengkap</dt>
                            <dd class="mt-1 whitespace-pre-line text-ink" x-text="detailTx.notes"></dd>
                        </div>
                    </dl>
                    <div class="mt-5 flex justify-end">
                        <x-button type="button" variant="outline" @click="detailModalOpen = false">Tutup</x-button>
                    </div>
                </div>
            </div>
        </div>

    </div>
</x-app-layout>