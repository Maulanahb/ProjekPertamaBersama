<x-report-document
    title="LAPORAN REKAPITULASI CAPAIAN PRODUKSI MASAK"
    subtitle="Rekap target rencana porsi, realisasi matang aktual, persentase ketercapaian, dan status batch produksi."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="[
        ['label' => 'Total Batch', 'value' => number_format($plans->count(), 0, ',', '.') . ' batch'],
        ['label' => 'Target Porsi', 'value' => number_format($totalPlanned, 0, ',', '.') . ' porsi'],
        ['label' => 'Realisasi Matang', 'value' => number_format($totalActual, 0, ',', '.') . ' porsi'],
        ['label' => 'Capaian', 'value' => $achievementRate . '%'],
    ]">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-3 py-2 text-center">No</th>
                <th class="border border-slate-200 px-3 py-2">No. Rencana</th>
                <th class="border border-slate-200 px-3 py-2">Tanggal Masak</th>
                <th class="border border-slate-200 px-3 py-2">Rincian Menu</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Target</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Realisasi</th>
                <th class="border border-slate-200 px-3 py-2">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($plans as $i => $plan)
            <tr>
                <td class="border border-slate-200 px-3 py-2 text-center">{{ $i + 1 }}</td>
                <td class="border border-slate-200 px-3 py-2 font-mono font-semibold">{{ $plan->plan_number }}</td>
                <td class="border border-slate-200 px-3 py-2 whitespace-nowrap">{{ $plan->production_date?->format('d/m/Y') ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2">
                    {{ $plan->details->map(fn ($d) => ($d->resolvedProductName()) . ' (' . $d->planned_quantity . ')')->implode(', ') ?: '-' }}
                </td>
                <td class="border border-slate-200 px-3 py-2 text-right">{{ number_format($plan->totalPlannedQuantity(), 0, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-semibold">{{ number_format($plan->totalActualQuantity(), 0, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $plan->status->label() }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada batch produksi pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</x-report-document>
