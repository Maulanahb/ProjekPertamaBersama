<x-app-layout>
    @php
        $canCreate = in_array(Auth::user()->role?->value, ['admin', 'produksi'], true);
        $currentSort = ($currentSort ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $tabLink = fn ($s) => route('material-requests.index', array_filter([
            'status' => $s,
            'search' => $currentSearch,
            'sort' => $currentSort === 'asc' ? 'asc' : null,
        ], fn ($v) => filled($v)));
        $tabs = [
            ['label' => 'Menunggu Verifikasi', 'href' => $tabLink('pending'), 'active' => $currentStatus === 'pending'],
            ['label' => 'Menunggu Diterima Produksi', 'href' => $tabLink('approved_waiting_delivery'), 'active' => $currentStatus === 'approved_waiting_delivery'],
            ['label' => 'Terpenuhi Sebagian', 'href' => $tabLink('partially_fulfilled'), 'active' => $currentStatus === 'partially_fulfilled'],
            ['label' => 'Terpenuhi', 'href' => $tabLink('fulfilled'), 'active' => in_array($currentStatus, ['fulfilled', 'approved'], true)],
            ['label' => 'Ditolak', 'href' => $tabLink('rejected'), 'active' => $currentStatus === 'rejected'],
            ['label' => 'Semua Status', 'href' => $tabLink('all'), 'active' => $currentStatus === 'all'],
        ];
        if ($pendingCount > 0) {
            $tabs[0]['count'] = $pendingCount;
        }
        if (($approvedWaitingCount ?? 0) > 0) {
            $tabs[1]['count'] = $approvedWaitingCount;
        }
        if (($partiallyFulfilledCount ?? 0) > 0) {
            $tabs[2]['count'] = $partiallyFulfilledCount;
        }
        if (($rejectedCount ?? 0) > 0) {
            $tabs[4]['count'] = $rejectedCount;
        }
    @endphp

    <x-page-header eyebrow="Persediaan & Bahan" :title="__('Permintaan Bahan Baku & Verifikasi Stok Keluar')"
                   subtitle="Verifikasi permintaan bahan baku dari dapur dan catat transaksi stok keluar (Stok OUT) ke kartu stok.">
        <x-slot name="actions">
            @if ($pendingCount > 0)
                <x-badge variant="warning">{{ $pendingCount }} Menunggu Verifikasi</x-badge>
            @endif

            @if ($canCreate)
                <x-button :href="route('material-requests.create')">
                    <x-icon name="plus" class="h-4 w-4" />
                    Ajukan Permintaan Bahan
                </x-button>
            @endif
        </x-slot>
    </x-page-header>

    <div class="space-y-6">

        <x-flash-alert />

        @if ($errors->has('status') || $errors->has('general'))
            <div class="flex items-center gap-2 rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text" role="alert">
                <x-icon name="alert" class="h-5 w-5 shrink-0" />
                <span>{{ $errors->first('status') ?? $errors->first('general') }}</span>
            </div>
        @endif

        {{-- Filter: pencarian + urutan + tab status --}}
        <x-filter-bar :action="route('material-requests.index')" :search="$currentSearch ?? ''"
                      placeholder="Cari ID, PLN-XXXX, atau pemohon..."
                      :tabs="$tabs" :hidden="request()->has('status') ? ['status' => $currentStatus] : []">
            <div class="flex items-center gap-2">
                <label for="mr_sort" class="sr-only">Urutan</label>
                <select id="mr_sort" name="sort" onchange="this.form.submit()"
                        class="rounded-input border border-line bg-white px-3 py-2 text-small text-ink focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary">
                    <option value="desc" @selected($currentSort === 'desc')>Terbaru (DESC)</option>
                    <option value="asc" @selected($currentSort === 'asc')>Terlama (ASC)</option>
                </select>
                @if ($currentSearch || $currentSort === 'asc')
                    <a href="{{ route('material-requests.index', ['status' => $currentStatus]) }}" class="text-small font-medium text-primary hover:text-primary-dark">Reset filter</a>
                @endif
            </div>
        </x-filter-bar>

        {{-- Tabel --}}
        <x-card :padding="false" class="overflow-hidden">
            @if ($materialRequests->isEmpty())
                <div class="px-6 py-12 text-center text-muted">
                    <div class="flex flex-col items-center justify-center">
                        <x-icon name="clipboard" class="mb-3 h-10 w-10 text-muted/50" />
                        <p class="font-medium text-ink">Tidak ada permintaan bahan</p>
                        <p class="mt-1 text-small text-muted">
                            @if ($currentStatus === 'pending')
                                Saat ini tidak ada permintaan bahan dari dapur yang membutuhkan verifikasi stok keluar.
                            @else
                                Tidak ada data permintaan bahan yang sesuai dengan kriteria filter.
                            @endif
                        </p>
                    </div>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-body">
                        <thead class="bg-primary/5">
                            <tr>
                                <th class="px-4 py-3.5 text-left text-label uppercase text-muted xl:px-6">ID Permintaan</th>
                                <th class="hidden px-4 py-3.5 text-left text-label uppercase text-muted xl:table-cell xl:px-6">Tanggal</th>
                                <th class="px-4 py-3.5 text-left text-label uppercase text-muted xl:px-6">Rencana Produksi</th>
                                <th class="px-4 py-3.5 text-left text-label uppercase text-muted xl:px-6">Pemohon</th>
                                <th class="hidden px-4 py-3.5 text-left text-label uppercase text-muted xl:table-cell xl:px-6">Jumlah Item</th>
                                <th class="px-4 py-3.5 text-left text-label uppercase text-muted xl:px-6">Status</th>
                                <th class="px-4 py-3.5 text-right text-label uppercase text-muted xl:px-6">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line bg-white">
                            @foreach ($materialRequests as $req)
                                <tr class="transition hover:bg-primary/5">
                                    <td class="whitespace-nowrap px-4 py-4 font-medium text-ink xl:px-6">
                                        <div>#MR-{{ str_pad($req->id, 4, '0', STR_PAD_LEFT) }}</div>
                                        <div class="text-xs font-normal text-muted xl:hidden">
                                            {{ $req->request_date ? \Carbon\Carbon::parse($req->request_date)->locale('id')->translatedFormat('d M Y') : '-' }}
                                            · {{ $req->details_count ?? $req->details->count() }} Bahan
                                        </div>
                                    </td>
                                    <td class="hidden whitespace-nowrap px-4 py-4 text-small text-muted xl:table-cell xl:px-6">
                                        {{ $req->request_date ? \Carbon\Carbon::parse($req->request_date)->locale('id')->translatedFormat('d M Y') : '-' }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-4 xl:px-6">
                                        @if ($req->productionPlan)
                                            <a href="{{ route('production-plans.show', $req->productionPlan) }}" class="text-small font-medium text-primary transition hover:text-primary-dark">{{ $req->productionPlan->plan_number }}</a>
                                        @else
                                            <span class="text-small italic text-muted">Permintaan Mandiri (Tanpa Rencana)</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 xl:px-6">
                                        <div class="font-medium text-ink">{{ $req->requestedBy?->name ?? 'Dapur' }}</div>
                                        <div class="text-small text-muted">{{ $req->requestedBy?->role?->label() ?? 'Staff' }}</div>
                                    </td>
                                    <td class="hidden whitespace-nowrap px-4 py-4 text-ink xl:table-cell xl:px-6">
                                        {{ $req->details_count ?? $req->details->count() }} Bahan
                                    </td>
                                    <td class="px-4 py-4 xl:px-6">
                                        @php
                                            $reqStatus = $req->resolvedStatus();
                                            $reqVariant = match ($reqStatus) {
                                                \App\Enums\MaterialRequestStatus::Fulfilled => 'success',
                                                \App\Enums\MaterialRequestStatus::Rejected => 'danger',
                                                \App\Enums\MaterialRequestStatus::ApprovedWaitingDelivery => 'info',
                                                default => 'warning',
                                            };
                                        @endphp
                                        <x-badge :variant="$reqVariant">{{ $reqStatus->label() }}</x-badge>
                                        @if ($req->isRejected() && $req->rejection_reason)
                                            <div class="mt-1 max-w-[220px] truncate text-xs text-danger-text" title="{{ $req->rejection_reason }}">
                                                {{ $req->rejection_reason }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-4 text-right text-small font-medium xl:px-6">
                                        @if ($req->isPartiallyFulfilled())
                                            <a href="{{ route('material-requests.show', $req) }}" class="text-primary transition hover:text-primary-dark">Kirim Sisa &rarr;</a>
                                        @elseif ($req->isPending() || $req->isApprovedWaitingDelivery())
                                            <a href="{{ route('material-requests.show', $req) }}" class="text-primary transition hover:text-primary-dark">Proses &rarr;</a>
                                        @else
                                            <a href="{{ route('material-requests.show', $req) }}" class="text-primary transition hover:text-primary-dark">Detail</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($materialRequests->hasPages())
                    <div class="border-t border-line bg-primary/5 px-6 py-4">
                        {{ $materialRequests->links() }}
                    </div>
                @endif
            @endif
        </x-card>

    </div>
</x-app-layout>