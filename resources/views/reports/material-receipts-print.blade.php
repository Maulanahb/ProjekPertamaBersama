@php
    $showPrices = (bool) ($canViewPrices ?? false);
    $receiptTotalValue = function ($rc) use ($showPrices): float {
        if (! $showPrices) {
            return 0.0;
        }

        return (float) $rc->details->sum(function ($d): float {
            $price = (float) ($d->price ?? $d->unit_price ?? 0);

            return (float) $d->quantity * $price;
        });
    };
    $confirmedTotalValue = $showPrices
        ? (float) $receipts->filter(fn ($r) => $r->isConfirmed())->sum($receiptTotalValue)
        : 0.0;

    $summaryCards = [
        ['label' => 'Total Penerimaan', 'value' => number_format($receipts->count(), 0, ',', '.') . ' dokumen'],
        ['label' => 'Terkonfirmasi', 'value' => number_format($receipts->filter(fn ($r) => $r->isConfirmed())->count(), 0, ',', '.') . ' dokumen'],
        ['label' => 'Menunggu / Ditolak', 'value' => number_format($receipts->filter(fn ($r) => $r->isPendingConfirmation() || $r->isRejected())->count(), 0, ',', '.') . ' dokumen'],
    ];

    if ($showPrices) {
        $summaryCards[] = ['label' => 'Nilai Terkonfirmasi', 'value' => 'Rp ' . number_format($confirmedTotalValue, 0, ',', '.')];
    } else {
        $summaryCards[] = ['label' => 'Total Item Fisik', 'value' => number_format($receipts->sum(fn ($r) => $r->details->count()), 0, ',', '.') . ' baris'];
    }
@endphp

<x-report-document
    title="Laporan Penerimaan Bahan Baku"
    subtitle="Rekap penerimaan bahan baku dari Purchase Order maupun penerimaan langsung beserta status konfirmasi Gudang."
    :fromDate="$fromDate"
    :toDate="$toDate"
    :printedAt="$printedAt"
    :summaryCards="$summaryCards">
    <table class="report-table min-w-full border border-slate-200 text-xs">
        <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase text-slate-700">
            <tr>
                <th class="border border-slate-200 px-3 py-2 text-center">No</th>
                <th class="border border-slate-200 px-3 py-2">No. Penerimaan</th>
                <th class="border border-slate-200 px-3 py-2">Tanggal</th>
                <th class="border border-slate-200 px-3 py-2">Supplier / Ref PO</th>
                <th class="border border-slate-200 px-3 py-2 text-right">Item Bahan</th>
                @if ($showPrices)
                <th class="border border-slate-200 px-3 py-2 text-right">Nilai (Rp)</th>
                @endif
                <th class="border border-slate-200 px-3 py-2">Status</th>
                <th class="border border-slate-200 px-3 py-2">Konfirmasi Gudang</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($receipts as $i => $rc)
            @php $rcVal = $receiptTotalValue($rc); @endphp
            <tr>
                <td class="border border-slate-200 px-3 py-2 text-center">{{ $i + 1 }}</td>
                <td class="border border-slate-200 px-3 py-2 font-mono font-semibold whitespace-nowrap">{{ $rc->receipt_number }}</td>
                <td class="border border-slate-200 px-3 py-2 whitespace-nowrap">{{ $rc->receipt_date?->locale('id')->translatedFormat('d M Y') ?? '-' }}</td>
                <td class="border border-slate-200 px-3 py-2">
                    <div class="font-medium">{{ $rc->supplier?->name ?? 'Penerimaan Langsung' }}</div>
                    <div class="text-[11px] text-slate-500">{{ $rc->purchaseOrder?->order_number ?? 'Tanpa PO' }}</div>
                </td>
                <td class="border border-slate-200 px-3 py-2 text-right whitespace-nowrap">{{ $rc->details->count() }} item</td>
                @if ($showPrices)
                <td class="border border-slate-200 px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap">
                    {{ $rcVal > 0 ? 'Rp ' . number_format($rcVal, 0, ',', '.') : '-' }}
                </td>
                @endif
                <td class="border border-slate-200 px-3 py-2">{{ $rc->status instanceof \App\Enums\MaterialReceiptStatus ? $rc->status->label() : (string) $rc->status }}</td>
                <td class="border border-slate-200 px-3 py-2">{{ $rc->confirmer?->name ?? '-' }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="{{ $showPrices ? 8 : 7 }}" class="border border-slate-200 px-4 py-6 text-center text-slate-500">Tidak ada penerimaan bahan pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
        @if ($showPrices && $receipts->isNotEmpty())
        <tfoot class="bg-slate-50 font-bold text-slate-900">
            <tr>
                <td colspan="5" class="border border-slate-200 px-3 py-2 text-right uppercase text-[11px]">Total Nilai Terkonfirmasi</td>
                <td class="border border-slate-200 px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap">Rp {{ number_format($confirmedTotalValue, 0, ',', '.') }}</td>
                <td colspan="2" class="border border-slate-200 px-3 py-2"></td>
            </tr>
        </tfoot>
        @endif
    </table>
</x-report-document>
