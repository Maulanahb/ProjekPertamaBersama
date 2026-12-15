@php
    $activePoTotal = (float) $purchaseOrders
        ->reject(fn ($p) => $p->status === \App\Enums\PurchaseOrderStatus::Cancelled)
        ->sum(function ($p): float {
            $val = (float) ($p->computed_total ?? 0);

            return $val > 0 ? $val : (float) ($p->total_amount ?? 0);
        });
@endphp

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
        ['label' => 'Total Nilai Aktif', 'value' => 'Rp ' . number_format($activePoTotal, 0, ',', '.')],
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
                <td class="border border-slate-200 px-3 py-2 font-mono font-semibold whitespace-nowrap">{{ $po->order_number }}</td>
                <td class="border border-slate-200 px-3 py-2 whitespace-nowrap">{{ $po->order_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $po->vendor?->name ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap">Rp {{ number_format($poVal, 0, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $po->status?->label() ?? $po->status }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada Purchase Order pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
        @if ($purchaseOrders->isNotEmpty())
        <tfoot class="bg-slate-50 font-bold text-slate-900">
            <tr>
                <td colspan="4" class="border border-slate-200 px-3 py-2 text-right uppercase text-[11px]">Total Nilai PO Aktif</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap">Rp {{ number_format($activePoTotal, 0, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2"></td>
            </tr>
        </tfoot>
        @endif
    </table>
</x-report-document>
