<x-report-document
    title="Laporan Purchase Order (PO)"
    subtitle="Rekapitulasi pesanan pembelian bahan baku ke mitra supplier beserta status dan estimasi nilai belanja."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="[
        ['label' => 'Total PO', 'value' => number_format($purchaseOrders->count(), 0, ',', '.') . ' PO'],
        ['label' => 'PO Aktif/Selesai', 'value' => number_format($purchaseOrders->reject(fn ($p) => $p->status === \App\Enums\PurchaseOrderStatus::Cancelled)->count(), 0, ',', '.') . ' PO'],
        ['label' => 'PO Dibatalkan', 'value' => number_format($purchaseOrders->filter(fn ($p) => $p->status === \App\Enums\PurchaseOrderStatus::Cancelled)->count(), 0, ',', '.') . ' PO'],
        ['label' => 'Total Nilai Aktif', 'value' => 'Rp ' . number_format((float) $purchaseOrders->reject(fn ($p) => $p->status === \App\Enums\PurchaseOrderStatus::Cancelled)->sum(fn ($p) => (float) ($p->computed_total ?? $p->total_amount ?? 0)), 0, ',', '.')],
    ]">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-3 py-2 text-center">No</th>
                <th class="border border-slate-200 px-3 py-2">No. PO</th>
                <th class="border border-slate-200 px-3 py-2">Tanggal Pesan</th>
                <th class="border border-slate-200 px-3 py-2">Supplier</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Total (Rp)</th>
                <th class="border border-slate-200 px-3 py-2">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($purchaseOrders as $i => $po)
            @php
                $poVal = (float) ($po->computed_total ?? 0);
                if ($poVal <= 0) { $poVal = (float) ($po->total_amount ?? 0); }
            @endphp
            <tr>
                <td class="border border-slate-200 px-3 py-2 text-center">{{ $i + 1 }}</td>
                <td class="border border-slate-200 px-3 py-2 font-mono font-semibold">{{ $po->po_number }}</td>
                <td class="border border-slate-200 px-3 py-2 whitespace-nowrap">{{ $po->order_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $po->supplier?->name ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right">Rp {{ number_format($poVal, 0, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $po->status?->label() ?? $po->status }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada Purchase Order pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</x-report-document>
