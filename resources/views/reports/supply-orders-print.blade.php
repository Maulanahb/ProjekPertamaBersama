@php
    $summaryCards = [
        ['label' => 'Total Nota Terkirim', 'value' => number_format($orders->count(), 0, ',', '.') . ' Nota'],
        ['label' => 'Total Baris Barang', 'value' => number_format($totalItems, 0, ',', '.') . ' Baris'],
    ];
    if ($canViewPrices) {
        $summaryCards[] = ['label' => 'Total Nilai Pengiriman', 'value' => 'Rp ' . number_format($totalSell, 0, ',', '.')];
    }
    $fmtQty = static fn (float $n): string => rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',') ?: '0';
@endphp

<x-report-document
    title="Laporan Pengiriman &amp; Nota Rumah Sakit"
    subtitle="Rekap realisasi pengiriman berdasarkan timbang aktual (kurang maupun tambah) dengan perhitungan subtotal proporsional per berat."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="$summaryCards">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-2.5 py-2 text-center">No</th>
                <th class="border border-slate-200 px-2.5 py-2">No. Nota</th>
                <th class="border border-slate-200 px-2.5 py-2">Tgl Kirim</th>
                <th class="border border-slate-200 px-2.5 py-2">Rumah Sakit</th>
                <th class="border border-slate-200 px-2 py-2">Peruntukan</th>
                <th class="border border-slate-200 px-2.5 py-2">Uraian Bahan</th>
                <th class="border border-slate-200 px-2.5 py-2 text-right">Qty PO</th>
                <th class="border border-slate-200 px-2.5 py-2 text-right">Qty Kirim</th>
                <th class="border border-slate-200 px-2.5 py-2 text-right">Selisih</th>
                <th class="border border-slate-200 px-2.5 py-2">Satuan</th>
                @if ($canViewPrices)
                    <th class="border border-slate-200 px-2.5 py-2 text-right">Harga Satuan</th>
                    <th class="border border-slate-200 px-2.5 py-2 text-right">Subtotal (Rp)</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @php $rowNo = 0; @endphp
            @forelse ($orders as $order)
                @foreach ($order->items as $item)
                    @php
                        $rowNo++;
                        $qtyPo = (float) $item->quantity;
                        $qtyDelivered = (float) ($item->delivered_quantity ?? $item->quantity);
                        $diff = round($qtyDelivered - $qtyPo, 3);
                        $subtotal = round($qtyDelivered * (float) $item->unit_sell_price, 2);
                    @endphp
                    <tr>
                        <td class="border border-slate-200 px-2.5 py-1.5 text-center">{{ $rowNo }}</td>
                        <td class="border border-slate-200 px-2.5 py-1.5 font-mono font-semibold whitespace-nowrap">{{ $order->nota_number ?? $order->order_number }}<br><small>{{ $order->order_number }}</small></td>
                        <td class="border border-slate-200 px-2.5 py-1.5 whitespace-nowrap">{{ $order->realizationDate()->format('d/m/Y') }}</td>
                        <td class="border border-slate-200 px-2.5 py-1.5">{{ $order->customer?->name ?? '-' }}</td>
                        <td class="border border-slate-200 px-2 py-1.5">{{ $order->nota_category ?? '-' }}</td>
                        <td class="border border-slate-200 px-2.5 py-1.5 font-medium">{{ $item->ingredient?->name ?? $item->raw_item_name }}</td>
                        <td class="border border-slate-200 px-2.5 py-1.5 text-right font-mono tabular-nums">{{ $fmtQty($qtyPo) }}</td>
                        <td class="border border-slate-200 px-2.5 py-1.5 text-right font-mono font-semibold tabular-nums">{{ $fmtQty($qtyDelivered) }}</td>
                        <td class="border border-slate-200 px-2.5 py-1.5 text-right font-mono tabular-nums {{ $diff > 0 ? 'text-blue-700 font-semibold' : ($diff < 0 ? 'text-amber-700 font-semibold' : 'text-slate-400') }}">
                            {{ $diff == 0.0 ? '0' : ($diff > 0 ? '+' : '-') . $fmtQty(abs($diff)) }}
                        </td>
                        <td class="border border-slate-200 px-2.5 py-1.5">{{ $item->unit }}</td>
                        @if ($canViewPrices)
                            <td class="border border-slate-200 px-2.5 py-1.5 text-right font-mono tabular-nums whitespace-nowrap">Rp {{ number_format((float) $item->unit_sell_price, 0, ',', '.') }}</td>
                            <td class="border border-slate-200 px-2.5 py-1.5 text-right font-mono font-semibold tabular-nums whitespace-nowrap">Rp {{ number_format($subtotal, 0, ',', '.') }}</td>
                        @endif
                    </tr>
                @endforeach
            @empty
                <tr>
                    <td colspan="{{ $canViewPrices ? 12 : 10 }}" class="border border-slate-200 px-4 py-6 text-center text-slate-500">
                        Belum ada pengiriman berstatus Terkirim pada rentang tanggal ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if ($canViewPrices && $orders->isNotEmpty())
            <tfoot class="bg-slate-50 font-bold text-slate-900">
                <tr>
                    <td colspan="11" class="border border-slate-200 px-2.5 py-2 text-right uppercase text-[11px]">Total Nilai Pengiriman Aktual</td>
                    <td class="border border-slate-200 px-2.5 py-2 text-right font-mono tabular-nums whitespace-nowrap">Rp {{ number_format($totalSell, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
</x-report-document>
