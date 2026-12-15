@php
    $activeOrderTotal = (float) $orders->where('status', '!=', 'cancelled')->sum('total_amount');
@endphp

<x-report-document
    title="Laporan Pesanan Katering"
    subtitle="Rekapitulasi pesanan katering pelanggan, jadwal acara, porsi, dan nilai transaksi."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="[
        ['label' => 'Total Pesanan', 'value' => number_format($orders->count(), 0, ',', '.') . ' pesanan'],
        ['label' => 'Total Porsi', 'value' => number_format($orders->sum(fn ($o) => $o->details->sum('quantity')), 0, ',', '.') . ' porsi'],
        ['label' => 'Selesai / Aktif', 'value' => number_format($orders->where('status', '!=', 'cancelled')->count(), 0, ',', '.') . ' pesanan'],
        ['label' => 'Nilai Pesanan Aktif', 'value' => 'Rp ' . number_format($activeOrderTotal, 0, ',', '.')],
    ]">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-3 py-2 text-center">No</th>
                <th class="border border-slate-200 px-3 py-2">No. Pesanan</th>
                <th class="border border-slate-200 px-3 py-2">Tanggal Diterima / Acara</th>
                <th class="border border-slate-200 px-3 py-2">Pelanggan</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Total Porsi</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Nilai (Rp)</th>
                <th class="border border-slate-200 px-3 py-2">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($orders as $i => $order)
            <tr>
                <td class="border border-slate-200 px-3 py-2 text-center">{{ $i + 1 }}</td>
                <td class="border border-slate-200 px-3 py-2 font-mono font-semibold whitespace-nowrap">{{ $order->order_number }}</td>
                <td class="border border-slate-200 px-3 py-2 whitespace-nowrap">{{ $order->delivery_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $order->customer?->name ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right tabular-nums">{{ number_format((int) $order->details->sum('quantity'), 0, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap">Rp {{ number_format((float) $order->total_amount, 0, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $order->status_label }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada data pesanan pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
        @if ($orders->isNotEmpty())
        <tfoot class="bg-slate-50 font-bold text-slate-900">
            <tr>
                <td colspan="5" class="border border-slate-200 px-3 py-2 text-right uppercase text-[11px]">Total Nilai Pesanan Aktif</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap">Rp {{ number_format($activeOrderTotal, 0, ',', '.') }}</td>
                <td class="border border-slate-200 px-3 py-2"></td>
            </tr>
        </tfoot>
        @endif
    </table>
</x-report-document>
