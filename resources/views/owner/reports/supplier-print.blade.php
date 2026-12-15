<x-report-document
    title="LAPORAN REKAPITULASI & EVALUASI MITRA SUPPLIER"
    subtitle="Rekap profil vendor pemasok, jumlah Purchase Order aktif (tanpa PO dibatalkan), dan akumulasi nilai belanja."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="[
        ['label' => 'Total Mitra Supplier', 'value' => number_format($reportData->count(), 0, ',', '.') . ' mitra'],
        ['label' => 'Mitra Aktif', 'value' => number_format($reportData->filter(fn ($r) => $r['supplier']->is_active)->count(), 0, ',', '.') . ' mitra'],
        ['label' => 'Total PO Aktif', 'value' => number_format($totalAllPo, 0, ',', '.') . ' PO'],
        ['label' => 'Total Nilai Belanja', 'value' => 'Rp ' . number_format($totalAllSpend, 0, ',', '.')],
    ]">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-3 py-2 text-center">No</th>
                <th class="border border-slate-200 px-3 py-2">Nama Supplier</th>
                <th class="border border-slate-200 px-3 py-2">Kontak</th>
                <th class="border border-slate-200 px-3 py-2 text-right">PO Aktif</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Total Belanja (Rp)</th>
                <th class="border border-slate-200 px-3 py-2">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($reportData as $i => $row)
            <tr>
                <td class="border border-slate-200 px-3 py-2 text-center">{{ $i + 1 }}</td>
                <td class="border border-slate-200 px-3 py-2 font-medium">{{ $row['supplier']->name }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $row['supplier']->phone ?: ($row['supplier']->email ?: '-') }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right tabular-nums whitespace-nowrap">{{ number_format($row['po_count'], 0, ',', '.') }} Transaksi</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap">Rp {{ number_format($row['po_spend'], 0, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $row['supplier']->is_active ? 'Aktif' : 'Nonaktif' }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada data mitra supplier.</td>
            </tr>
            @endforelse
        </tbody>
        @if ($reportData->isNotEmpty())
        <tfoot class="bg-slate-50 font-bold text-slate-900">
            <tr>
                <td colspan="4" class="border border-slate-200 px-3 py-2 text-right uppercase text-[11px]">Total Nilai Belanja Semua Mitra</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap">Rp {{ number_format($totalAllSpend, 0, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2"></td>
            </tr>
        </tfoot>
        @endif
    </table>
</x-report-document>
