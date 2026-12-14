<x-report-document
    title="Laporan Pemakaian Bahan, Sisa Layak & Waste"
    subtitle="Rekap pemakaian bahan riil dibanding resep, sisa layak kembali ke gudang, waste, dan status Perlu Ditinjau."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="[
        ['label' => 'Total Catatan', 'value' => number_format($usages->count(), 0, ',', '.') . ' item'],
        ['label' => 'Total Sisa Layak', 'value' => number_format((float) $usages->sum('remaining_quantity'), 2, ',', '.') . ' unit'],
        ['label' => 'Total Waste', 'value' => number_format((float) $usages->sum('waste_quantity'), 2, ',', '.') . ' unit'],
        ['label' => 'Perlu Ditinjau', 'value' => number_format($usages->where('needs_review', true)->count(), 0, ',', '.') . ' item'],
    ]">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-3 py-2 text-center">No</th>
                <th class="border border-slate-200 px-3 py-2">Rencana</th>
                <th class="border border-slate-200 px-3 py-2">Bahan Baku</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Resep</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Aktual</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Sisa Layak</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Waste</th>
                <th class="border border-slate-200 px-3 py-2">Status Evaluasi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($usages as $i => $u)
            <tr>
                <td class="border border-slate-200 px-3 py-2 text-center">{{ $i + 1 }}</td>
                <td class="border border-slate-200 px-3 py-2 font-mono">{{ $u->productionPlan?->plan_number ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2 font-medium">{{ $u->ingredient?->name ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono">{{ number_format((float) $u->planned_quantity, 2, ',', '.') }} {{ $u->unit }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono font-semibold">{{ number_format((float) $u->actual_quantity, 2, ',', '.') }} {{ $u->unit }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono">{{ number_format((float) ($u->remaining_quantity ?? 0), 2, ',', '.') }} {{ $u->unit }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono">{{ number_format((float) ($u->waste_quantity ?? 0), 2, ',', '.') }} {{ $u->unit }}</td>
                <td class="border border-slate-200 px-3 py-2">
                    @if ($u->needs_review)
                        <span class="font-bold text-amber-800">Perlu Ditinjau</span>
                    @elseif ((float) $u->difference_quantity > 0)
                        <span class="text-rose-700">Boros</span>
                    @elseif ((float) $u->difference_quantity < 0)
                        <span class="text-emerald-700">Hemat</span>
                    @else
                        <span>Sesuai</span>
                    @endif
                    @if ($u->return_status && $u->return_status !== 'none')
                        <div class="text-[11px] text-slate-500">{{ $u->returnStatusLabel() }}</div>
                    @endif
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="8" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada data pemakaian bahan pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</x-report-document>
