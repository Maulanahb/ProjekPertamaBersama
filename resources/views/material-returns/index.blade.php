<x-app-layout>
    @php
        view()->share('resolvedPageTitle', 'Monitoring Sisa Bahan Produksi');
    @endphp

    <x-page-header
        eyebrow="Monitoring Gudang & Produksi"
        title="Monitoring Sisa Bahan Produksi"
        subtitle="Pantau catatan sisa bahan layak pakai yang dilaporkan oleh tim Produksi pada saat realisasi masak.">
        <x-slot name="actions">
            <x-badge variant="info">{{ number_format($returns->total(), 0, ',', '.') }} Catatan Tercatat</x-badge>
        </x-slot>
    </x-page-header>

    <div class="space-y-6">
        <x-flash-alert />

        <x-card :padding="false" class="overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-body">
                    <thead class="bg-primary/5">
                        <tr>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Rencana &amp; MR</th>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Bahan Baku</th>
                            <th scope="col" class="px-4 py-3.5 text-right text-label uppercase text-muted">Sisa Layak</th>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Dicatat Oleh &amp; Waktu</th>
                            <th scope="col" class="px-4 py-3.5 text-left text-label uppercase text-muted">Catatan Produksi</th>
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
                            </td>
                            <td class="px-4 py-4">
                                <div class="font-medium text-ink">{{ $usage->ingredient?->name ?? '-' }}</div>
                                @if ($usage->needs_review)
                                    <span class="mt-1 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900">
                                        Perlu Ditinjau
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-4 text-right font-mono font-semibold text-primary">
                                {{ number_format((float) $usage->remaining_quantity, 2, ',', '.') }} {{ $usage->unit }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-4 text-small">
                                <div class="font-medium text-ink">{{ $usage->recorder?->name ?? '-' }}</div>
                                <div class="text-muted">{{ $usage->updated_at?->locale('id')->translatedFormat('d M Y H:i') ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-4 text-small text-muted">
                                {{ $usage->notes ?: '-' }}
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-muted">
                                Belum ada catatan sisa bahan layak pakai dari Produksi.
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
