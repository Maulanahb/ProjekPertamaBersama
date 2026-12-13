<x-app-layout>
    @php
        $canManage = in_array(Auth::user()->role?->value, ['admin', 'gudang'], true);
        $hasFilter = $selectedIngredientId || $selectedType || $fromDate || $toDate;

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

    <div class="space-y-4 sm:space-y-6">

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
                    <p class="text-xs text-muted">Operator: <span class="font-medium text-ink">{{ $tx->creator?->name ?? '-' }}</span></p>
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
                            <th scope="col" class="px-3 py-3 text-left text-label uppercase text-muted">Tanggal</th>
                            <th scope="col" class="px-3 py-3 text-left text-label uppercase text-muted">Bahan Baku</th>
                            <th scope="col" class="px-3 py-3 text-left text-label uppercase text-muted">Mutasi</th>
                            <th scope="col" class="px-3 py-3 text-right text-label uppercase text-muted">Masuk</th>
                            <th scope="col" class="px-3 py-3 text-right text-label uppercase text-muted">Keluar</th>
                            <th scope="col" class="px-3 py-3 text-right text-label uppercase text-muted">Penyesuaian</th>
                            <th scope="col" class="px-3 py-3 text-right text-label uppercase text-muted">Saldo Berjalan</th>
                            <th scope="col" class="hidden px-3 py-3 text-left text-label uppercase text-muted xl:table-cell">Catatan</th>
                            <th scope="col" class="hidden px-3 py-3 text-left text-label uppercase text-muted lg:table-cell">Operator</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-white">
                        @forelse ($transactions as $tx)
                        @php
                            $type = strtolower($tx->transaction_type);
                            $qty = (float) $tx->quantity;
                            $unit = $tx->ingredient?->unit ?? '';
                            $balanceAfter = $runningBalances[$tx->id] ?? null;
                        @endphp
                        <tr class="transition hover:bg-primary/5">
                            <td class="whitespace-nowrap px-3 py-3 text-xs tabular-nums text-ink">{{ $tx->transaction_date?->format('d/m/Y') }}</td>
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
                            <td class="hidden px-3 py-3 text-xs text-muted xl:table-cell">
                                <div class="max-w-[9.5rem] truncate" title="{{ $tx->notes ?: '-' }}">{{ $tx->notes ?: '-' }}</div>
                            </td>
                            <td class="hidden whitespace-nowrap px-3 py-3 text-xs text-muted lg:table-cell">
                                <div class="max-w-[7.5rem] truncate" title="{{ $tx->creator?->name ?? '-' }}">{{ $tx->creator?->name ?? '-' }}</div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="9" class="px-6 py-12 text-center text-muted">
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

    </div>
</x-app-layout>