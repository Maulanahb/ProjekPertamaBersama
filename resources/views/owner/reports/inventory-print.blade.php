<x-report-document
    title="LAPORAN MUTASI & PERSEDIAAN BAHAN BAKU GUDANG"
    subtitle="Rekapitulasi mutasi barang masuk (IN), pengeluaran ke dapur (OUT), penyesuaian fisik, dan saldo akhir stok bahan."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="[
        ['label' => 'Jenis Bahan Aktif', 'value' => number_format($reportData->count(), 0, ',', '.') . ' item'],
        ['label' => 'Total Mutasi Masuk', 'value' => number_format((float) $reportData->sum('total_in'), 2, ',', '.')],
        ['label' => 'Total Mutasi Keluar', 'value' => number_format((float) $reportData->sum('total_out'), 2, ',', '.')],
        ['label' => 'Stok di Bawah Min', 'value' => number_format($reportData->filter(fn ($r) => $r['current_stock'] <= (float) ($r['ingredient']->minimum_stock ?? 0))->count(), 0, ',', '.') . ' item'],
    ]">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-3 py-2 text-center">No</th>
                <th class="border border-slate-200 px-3 py-2">Bahan Baku</th>
                <th class="border border-slate-200 px-3 py-2">Satuan</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Masuk (IN)</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Keluar (OUT)</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Penyesuaian</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Saldo Akhir</th>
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
            </tr>
            @empty
            <tr>
                <td colspan="7" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada data bahan baku aktif.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</x-report-document>
