<x-report-document
    title="Laporan Rencana Produksi & BOM"
    subtitle="Rekap jadwal masak, pesanan katering terkait, target porsi terkunci, dan status rencana produksi."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="[
        ['label' => 'Total Rencana', 'value' => number_format($plans->count(), 0, ',', '.') . ' batch'],
        ['label' => 'Total Target Porsi', 'value' => number_format($plans->sum(fn ($p) => $p->totalPlannedQuantity()), 0, ',', '.') . ' porsi'],
        ['label' => 'Selesai', 'value' => number_format($plans->where('status', \App\Enums\ProductionPlanStatus::Completed)->count(), 0, ',', '.') . ' batch'],
        ['label' => 'Aktif / Draft', 'value' => number_format($plans->whereIn('status', [\App\Enums\ProductionPlanStatus::Draft, \App\Enums\ProductionPlanStatus::Scheduled, \App\Enums\ProductionPlanStatus::InProgress])->count(), 0, ',', '.') . ' batch'],
    ]">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-3 py-2 text-center">No</th>
                <th class="border border-slate-200 px-3 py-2">No. Rencana</th>
                <th class="border border-slate-200 px-3 py-2">Tanggal Masak</th>
                <th class="border border-slate-200 px-3 py-2">Pesanan &amp; Pelanggan</th>
                <th class="border border-slate-200 px-3 py-2">Menu Hidangan</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Target Porsi</th>
                <th class="border border-slate-200 px-3 py-2">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($plans as $i => $plan)
            <tr>
                <td class="border border-slate-200 px-3 py-2 text-center">{{ $i + 1 }}</td>
                <td class="border border-slate-200 px-3 py-2 font-mono font-semibold">{{ $plan->plan_number }}</td>
                <td class="border border-slate-200 px-3 py-2 whitespace-nowrap">{{ $plan->production_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2">
                    <div class="font-medium">{{ $plan->cateringOrder?->order_number ?? '-' }}</div>
                    <div class="text-[11px] text-slate-500">{{ $plan->cateringOrder?->customer?->name ?? '-' }}</div>
                </td>
                <td class="border border-slate-200 px-3 py-2">
                    {{ $plan->details->map(fn ($d) => $d->resolvedProductName() . ' (' . $d->planned_quantity . ')')->implode(', ') ?: '-' }}
                </td>
                <td class="border border-slate-200 px-3 py-2 text-right font-semibold">{{ number_format($plan->totalPlannedQuantity(), 0, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $plan->status->label() }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada rencana produksi pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</x-report-document>
