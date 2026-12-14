<x-report-document
    title="Laporan Material Request"
    subtitle="Rekapitulasi permintaan bahan baku Produksi ke Gudang beserta status verifikasi dan pemenuhan."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="[
        ['label' => 'Total Permintaan', 'value' => number_format($requests->count(), 0, ',', '.') . ' MR'],
        ['label' => 'Terpenuhi', 'value' => number_format($requests->filter(fn ($r) => $r->isFulfilled())->count(), 0, ',', '.') . ' MR'],
        ['label' => 'Sebagian / Menunggu', 'value' => number_format($requests->filter(fn ($r) => $r->isPending() || $r->isApprovedWaitingDelivery() || $r->isPartiallyFulfilled())->count(), 0, ',', '.') . ' MR'],
        ['label' => 'Ditolak', 'value' => number_format($requests->filter(fn ($r) => $r->isRejected())->count(), 0, ',', '.') . ' MR'],
    ]">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-3 py-2 text-center">No</th>
                <th class="border border-slate-200 px-3 py-2">Kode MR</th>
                <th class="border border-slate-200 px-3 py-2">Tanggal</th>
                <th class="border border-slate-200 px-3 py-2">Rencana Produksi</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Item Bahan</th>
                <th class="border border-slate-200 px-3 py-2">Status</th>
                <th class="border border-slate-200 px-3 py-2">Pemohon / Verifikator</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($requests as $i => $mr)
            <tr>
                <td class="border border-slate-200 px-3 py-2 text-center">{{ $i + 1 }}</td>
                <td class="border border-slate-200 px-3 py-2 font-mono font-semibold">#MR-{{ str_pad((string) $mr->id, 4, '0', STR_PAD_LEFT) }}</td>
                <td class="border border-slate-200 px-3 py-2 whitespace-nowrap">{{ $mr->request_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $mr->productionPlan?->plan_number ?? 'Permintaan Mandiri' }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right">{{ $mr->details->count() }} item</td>
                <td class="border border-slate-200 px-3 py-2">{{ $mr->statusLabel() }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $mr->requester?->name ?? '-' }} / {{ $mr->approver?->name ?? '-' }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada Material Request pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</x-report-document>
