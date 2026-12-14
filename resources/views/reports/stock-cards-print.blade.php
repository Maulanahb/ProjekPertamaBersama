<x-report-document
    title="Laporan Kartu Stok Detail"
    subtitle="Rincian kronologis mutasi masuk (IN), keluar (OUT), pengembalian sisa bahan, dan penyesuaian fisik."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="[
        ['label' => 'Total Mutasi', 'value' => number_format($transactions->count(), 0, ',', '.') . ' transaksi'],
        ['label' => 'Mutasi Masuk', 'value' => number_format($transactions->where('transaction_type', 'in')->count(), 0, ',', '.') . ' kali'],
        ['label' => 'Mutasi Keluar', 'value' => number_format($transactions->where('transaction_type', 'out')->count(), 0, ',', '.') . ' kali'],
        ['label' => 'Penyesuaian', 'value' => number_format($transactions->where('transaction_type', 'adjustment')->count(), 0, ',', '.') . ' kali'],
    ]">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-3 py-2 text-center">No</th>
                <th class="border border-slate-200 px-3 py-2">Tanggal</th>
                <th class="border border-slate-200 px-3 py-2">Bahan Baku</th>
                <th class="border border-slate-200 px-3 py-2">Jenis</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Jumlah</th>
                <th class="border border-slate-200 px-3 py-2">Keterangan / Referensi</th>
                <th class="border border-slate-200 px-3 py-2">Petugas</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($transactions as $i => $tx)
            <tr>
                <td class="border border-slate-200 px-3 py-2 text-center">{{ $i + 1 }}</td>
                <td class="border border-slate-200 px-3 py-2 whitespace-nowrap">{{ $tx->transaction_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2 font-medium">{{ $tx->ingredient?->name ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2 uppercase">{{ $tx->transaction_type }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono">{{ number_format((float) $tx->quantity, 2, ',', '.') }} {{ $tx->ingredient?->unit ?? '' }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $tx->notes ?: ($tx->reference_type ?? '-') }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $tx->creator?->name ?? 'Sistem' }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada mutasi stok pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</x-report-document>
