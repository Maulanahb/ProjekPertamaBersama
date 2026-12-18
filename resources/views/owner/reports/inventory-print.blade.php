@php
    $showPrices = (bool) ($canViewPrices ?? true);
    $summaryCards = [
        ['label' => 'Jenis Bahan Aktif', 'value' => number_format($reportData->count(), 0, ',', '.') . ' item'],
        ['label' => 'Total Mutasi Masuk', 'value' => number_format((float) $reportData->sum('total_in'), 2, ',', '.')],
        ['label' => 'Stok di Bawah Min', 'value' => number_format($reportData->filter(fn ($r) => $r['current_stock'] <= (float) ($r['ingredient']->minimum_stock ?? 0))->count(), 0, ',', '.') . ' item'],
    ];
    if ($showPrices) {
        $summaryCards[] = ['label' => 'Estimasi Nilai Stok', 'value' => 'Rp ' . number_format((float) ($totalStockValue ?? 0), 0, ',', '.')];
    }
@endphp

<x-report-document
    title="LAPORAN MUTASI & PERSEDIAAN BAHAN BAKU GUDANG"
    subtitle="Rekapitulasi mutasi barang masuk vendor (IN), pengeluaran pengiriman RS (OUT), penyesuaian fisik, dan saldo akhir per SKU."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="$summaryCards">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-3 py-2 text-center">No</th>
                <th class="border border-slate-200 px-3 py-2">Bahan Baku (SKU)</th>
                <th class="border border-slate-200 px-3 py-2">Satuan</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Masuk (IN)</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Keluar (OUT)</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Penyesuaian</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Saldo Akhir</th>
                @if ($showPrices)
                    <th class="border border-slate-200 px-3 py-2 text-right">Harga Beli Pasar</th>
                    <th class="border border-slate-200 px-3 py-2 text-right">Nilai Stok (Rp)</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($reportData as $i => $row)
            <tr>
                <td class="border border-slate-200 px-3 py-2 text-center">{{ $i + 1 }}</td>
                <td class="border border-slate-200 px-3 py-2 font-medium">{{ $row['ingredient']->name }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $row['ingredient']->unit }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono text-emerald-700">{{ $row['total_in'] > 0 ? '+' : '' }}{{ number_format($row['total_in'], 2, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono text-rose-700">{{ $row['total_out'] > 0 ? '-' : '' }}{{ number_format($row['total_out'], 2, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono">{{ number_format($row['total_adj'], 2, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono font-semibold">{{ number_format($row['current_stock'], 2, ',', '.') }}</td>
                @if ($showPrices)
                    <td class="border border-slate-200 px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap">
                        {{ ($row['unit_price'] ?? 0) > 0 ? 'Rp ' . number_format((float) $row['unit_price'], 0, ',', '.') : '-' }}
                    </td>
                    <td class="border border-slate-200 px-3 py-2 text-right font-mono tabular-nums font-semibold whitespace-nowrap">
                        {{ ($row['stock_value'] ?? 0) > 0 ? 'Rp ' . number_format((float) $row['stock_value'], 0, ',', '.') : 'Rp 0' }}
                    </td>
                @endif
            </tr>
            @empty
            <tr>
                <td colspan="{{ $showPrices ? 9 : 7 }}" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada data bahan baku aktif.</td>
            </tr>
            @endforelse
        </tbody>
        @if ($showPrices && $reportData->isNotEmpty())
        <tfoot class="bg-slate-50 font-bold text-slate-900">
            <tr>
                <td colspan="8" class="border border-slate-200 px-3 py-2 text-right uppercase text-[11px]">Total Estimasi Nilai Persediaan</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap">Rp {{ number_format((float) ($totalStockValue ?? 0), 0, ',', '.') }}</td>
            </tr>
        </tfoot>
        @endif
    </table>
</x-report-document>
