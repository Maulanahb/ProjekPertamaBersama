<x-report-document
    title="Laporan Penerimaan Bahan Baku"
    subtitle="Rekap penerimaan bahan baku dari Purchase Order maupun penerimaan langsung beserta status konfirmasi Gudang."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="[
        ['label' => 'Total Penerimaan', 'value' => number_format($receipts->count(), 0, ',', '.') . ' dokumen'],
        ['label' => 'Terkonfirmasi', 'value' => number_format($receipts->filter(fn ($r) => $r->isConfirmed())->count(), 0, ',', '.') . ' dokumen'],
        ['label' => 'Menunggu Konfirmasi', 'value' => number_format($receipts->filter(fn ($r) => $r->isPendingConfirmation())->count(), 0, ',', '.') . ' dokumen'],
        ['label' => 'Ditolak', 'value' => number_format($receipts->filter(fn ($r) => $r->isRejected())->count(), 0, ',', '.') . ' dokumen'],
    ]">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-3 py-2 text-center">No</th>
                <th class="border border-slate-200 px-3 py-2">No. Penerimaan</th>
                <th class="border border-slate-200 px-3 py-2">Tanggal</th>
                <th class="border border-slate-200 px-3 py-2">Supplier / Ref PO</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Item Bahan</th>
                <th class="border border-slate-200 px-3 py-2">Status</th>
                <th class="border border-slate-200 px-3 py-2">Konfirmasi Gudang</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($receipts as $i => $rc)
            <tr>
                <td class="border border-slate-200 px-3 py-2 text-center">{{ $i + 1 }}</td>
                <td class="border border-slate-200 px-3 py-2 font-mono font-semibold">{{ $rc->receipt_number }}</td>
                <td class="border border-slate-200 px-3 py-2 whitespace-nowrap">{{ $rc->receipt_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2">
                    <div class="font-medium">{{ $rc->supplier?->name ?? 'Penerimaan Langsung' }}</div>
                    <div class="text-[11px] text-slate-500">{{ $rc->purchaseOrder?->po_number ?? 'Tanpa PO' }}</div>
                </td>
                <td class="border border-slate-200 px-3 py-2 text-right">{{ $rc->details->count() }} item</td>
                <td class="border border-slate-200 px-3 py-2">{{ $rc->statusLabel() }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $rc->confirmer?->name ?? '-' }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada penerimaan bahan pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</x-report-document>
