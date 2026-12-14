<x-app-layout>
    @php
        view()->share('resolvedPageTitle', 'Pengembalian Sisa Bahan Layak Pakai');
        $isGudang = Auth::user()->isGudang();
        $tabs = [
            'pending_return' => ['label' => 'Menunggu Konfirmasi', 'count' => $counts['pending_return'] ?? 0],
            'returned' => ['label' => 'Dikonfirmasi', 'count' => $counts['returned'] ?? 0],
            'rejected_return' => ['label' => 'Ditolak', 'count' => $counts['rejected_return'] ?? 0],
            'all' => ['label' => 'Semua', 'count' => $counts['all'] ?? 0],
        ];
    @endphp

    <x-page-header
        eyebrow="Gudang &amp; Produksi"
        title="Pengembalian Sisa Bahan Layak Pakai"
        subtitle="Verifikasi pengembalian sisa bahan layak pakai dari realisasi masak Produksi agar masuk kembali ke stok dan Kartu Stok gudang.">
    </x-page-header>

    <div class="space-y-6">
        <x-flash-alert />

        @if ($errors->any())
        <div class="rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text" role="alert">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <x-card :padding="false" class="overflow-hidden">
            {{-- Filter Tabs --}}
            <div class="flex flex-wrap items-center gap-2 border-b border-line bg-slate-50/70 px-6 py-3.5">
                @foreach ($tabs as $key => $tab)
                <a href="{{ route('material-returns.index', ['status' => $key]) }}"
                   class="inline-flex items-center gap-2 rounded-lg px-3 py-1.5 text-small font-medium transition {{ $currentStatus === $key ? 'bg-primary text-white shadow-xs' : 'bg-white text-ink border border-line hover:bg-primary/5' }}">
                    <span>{{ $tab['label'] }}</span>
                    <span class="rounded-full px-1.5 py-0.5 text-[11px] {{ $currentStatus === $key ? 'bg-white/20 text-white' : 'bg-slate-100 text-muted' }}">
                        {{ $tab['count'] }}
                    </span>
                </a>
                @endforeach
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-body">
                    <thead class="bg-primary/5">
                        <tr>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Rencana &amp; MR</th>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Bahan Baku</th>
                            <th scope="col" class="px-4 py-3.5 text-right text-label uppercase text-muted">Sisa Layak</th>
                            <th scope="col" class="px-4 py-3.5 text-right text-label uppercase text-muted">Waste</th>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Status</th>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Aksi / Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-white">
                        @forelse ($returns as $usage)
                        @php
                            $plan = $usage->productionPlan;
                            $latestMr = $plan?->materialRequests?->sortByDesc('id')->first();
                            $mrCode = $latestMr ? 'MR-' . str_pad((string) $latestMr->id, 4, '0', STR_PAD_LEFT) : '-';
                        @endphp
                        <tr class="align-top transition hover:bg-primary/5">
                            <td class="whitespace-nowrap px-4 py-4">
                                @if ($plan)
                                    <a href="{{ route('production-plans.material-usages.show', $plan) }}" class="font-semibold text-primary hover:underline">
                                        {{ $plan->plan_number }}
                                    </a>
                                @else
                                    <span class="font-semibold text-ink">Rencana #{{ $usage->production_plan_id }}</span>
                                @endif
                                <div class="mt-0.5 text-small text-muted">Ref MR: {{ $mrCode }}</div>
                                <div class="text-small text-muted">Dicatat: {{ $usage->recorder?->name ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-4">
                                <div class="font-medium text-ink">{{ $usage->ingredient?->name ?? '-' }}</div>
                                @if ($usage->needs_review)
                                    <span class="mt-1 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900">
                                        Perlu Ditinjau
                                    </span>
                                @endif
                                @if ($usage->notes)
                                    <div class="mt-0.5 text-small italic text-muted">{{ $usage->notes }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-4 text-right font-mono font-semibold text-primary">
                                {{ number_format((float) $usage->remaining_quantity, 2, ',', '.') }} {{ $usage->unit }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-4 text-right font-mono text-small text-rose-600">
                                {{ number_format((float) ($usage->waste_quantity ?? 0), 2, ',', '.') }} {{ $usage->unit }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-4">
                                @if ($usage->return_status === 'pending_return')
                                    <x-badge variant="warning">Menunggu Konfirmasi Pengembalian</x-badge>
                                @elseif ($usage->return_status === 'returned')
                                    <x-badge variant="success">Dikembalikan ke Gudang</x-badge>
                                @elseif ($usage->return_status === 'rejected_return')
                                    <x-badge variant="danger">Pengembalian Ditolak</x-badge>
                                @else
                                    <x-badge variant="neutral">{{ $usage->returnStatusLabel() }}</x-badge>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-small">
                                @if ($usage->isPendingReturn() && $isGudang)
                                    <div class="space-y-2" x-data="{ showReject: false }">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <form method="POST" action="{{ route('material-usages.confirm-return', $usage) }}">
                                                @csrf
                                                <button type="submit"
                                                    class="inline-flex items-center gap-1 rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-700">
                                                    Konfirmasi Pengembalian
                                                </button>
                                            </form>

                                            <button type="button" @click="showReject = !showReject"
                                                class="inline-flex items-center gap-1 rounded-md border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-100">
                                                Tolak
                                            </button>
                                        </div>

                                        <form x-show="showReject" x-cloak method="POST" action="{{ route('material-usages.reject-return', $usage) }}" class="space-y-1.5 rounded-md border border-rose-200 bg-rose-50/60 p-2.5">
                                            @csrf
                                            <label for="reject_notes_{{ $usage->id }}" class="block text-[11px] font-semibold text-rose-800">Alasan Penolakan (min. 5 karakter)</label>
                                            <input id="reject_notes_{{ $usage->id }}" type="text" name="return_notes" required minlength="5"
                                                placeholder="Contoh: Kemasan rusak / bahan sudah tidak layak simpan"
                                                class="block w-full rounded border border-rose-300 bg-white px-2.5 py-1.5 text-xs text-ink">
                                            <button type="submit" class="rounded bg-rose-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-rose-700">
                                                Kirim Penolakan
                                            </button>
                                        </form>
                                    </div>
                                @else
                                    @if ($usage->returnConfirmer)
                                        <div class="text-ink">Diproses oleh: <span class="font-medium">{{ $usage->returnConfirmer->name }}</span></div>
                                    @endif
                                    @if ($usage->return_confirmed_at)
                                        <div class="text-muted">{{ $usage->return_confirmed_at->locale('id')->translatedFormat('d M Y H:i') }}</div>
                                    @endif
                                    @if ($usage->return_notes)
                                        <div class="mt-1 italic text-muted">Catatan: {{ $usage->return_notes }}</div>
                                    @endif
                                    @if ($usage->isPendingReturn() && ! $isGudang)
                                        <span class="text-muted">Menunggu konfirmasi petugas Gudang</span>
                                    @endif
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="px-6 py-10 text-center text-muted">
                                Tidak ada data pengembalian sisa bahan pada filter ini.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($returns->hasPages())
            <div class="border-t border-line px-6 py-4">
                {{ $returns->links() }}
            </div>
            @endif
        </x-card>
    </div>
</x-app-layout>
