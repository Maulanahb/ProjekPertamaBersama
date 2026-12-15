<x-app-layout>
    @php
        view()->share('resolvedPageTitle', 'Monitoring Sisa Bahan Produksi');
        $tabs = [
            'all' => ['label' => 'Semua Tercatat', 'count' => $counts['all'] ?? 0],
            'pending_return' => ['label' => 'Sisa Aktif', 'count' => $counts['pending_return'] ?? 0],
            'returned' => ['label' => 'Riwayat Dikonfirmasi', 'count' => $counts['returned'] ?? 0],
            'rejected_return' => ['label' => 'Riwayat Ditolak', 'count' => $counts['rejected_return'] ?? 0],
        ];
    @endphp

    <x-page-header
        eyebrow="Monitoring Gudang & Produksi"
        title="Monitoring Sisa Bahan Produksi"
        subtitle="Pantau catatan sisa bahan layak pakai yang dilaporkan oleh tim Produksi pada saat realisasi masak (mode monitoring baca-saja).">
    </x-page-header>

    <div class="space-y-6">
        <x-flash-alert />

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
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Status</th>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Keterangan Monitoring</th>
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
                            <td class="whitespace-nowrap px-4 py-4">
                                @if ($usage->return_status === 'returned')
                                    <x-badge variant="success">Riwayat Dikonfirmasi</x-badge>
                                @elseif ($usage->return_status === 'rejected_return')
                                    <x-badge variant="danger">Riwayat Ditolak</x-badge>
                                @else
                                    <x-badge variant="info">Tercatat (Monitoring)</x-badge>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-small text-muted">
                                <div>Pembaruan: {{ $usage->updated_at?->locale('id')->translatedFormat('d M Y H:i') ?? '-' }}</div>
                                @if ($usage->returnConfirmer)
                                    <div class="mt-0.5 text-ink">Riwayat diproses: <span class="font-medium">{{ $usage->returnConfirmer->name }}</span></div>
                                @endif
                                @if ($usage->return_notes)
                                    <div class="mt-0.5 italic">Catatan: {{ $usage->return_notes }}</div>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-muted">
                                Belum ada catatan sisa bahan layak pakai pada filter ini.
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
