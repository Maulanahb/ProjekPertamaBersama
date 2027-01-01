<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->invoice_number }}</title>
    <style>
        @page { margin: 24px 28px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #0f172a; line-height: 1.45; }
        .draft { padding: 8px; border: 1px solid #b45309; background: #fffbeb; text-align: center; font-weight: bold; margin-bottom: 12px; }
        .draft, .overdue { color: #b45309; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead { display: table-header-group; }
        tr, .note-box { page-break-inside: avoid; }
        td, th { vertical-align: top; word-wrap: break-word; }
        .meta { margin-bottom: 14px; }
        .meta td { padding: 3px 4px; }
        .items th, .items td { border: 1px solid #cbd5e1; padding: 6px 4px; }
        .items th { background: #eff6ff; color: #1e3a8a; font-size: 9px; text-align: left; }
        .items .num { text-align: right; font-variant-numeric: tabular-nums; }
        .total td { background: #eff6ff; font-weight: bold; font-size: 11px; color: #1e3a8a; }
        .note-box { margin-top: 14px; padding: 8px 10px; background: #f8fafc; border: 1px solid #cbd5e1; font-size: 9px; }
        .sign-table { width: 100%; margin-top: 28px; border-collapse: collapse; page-break-inside: avoid; }
        .sign-table td { width: 50%; text-align: center; vertical-align: top; padding: 0 12px; }
        .sign-label { font-size: 9px; color: #334155; }
        .sign-space { height: 54px; }
        .sign-img { height: 50px; width: auto; max-width: 170px; display: block; margin: 2px auto; }
        .sign-line { border-top: 1px solid #64748b; width: 78%; margin: 0 auto; padding-top: 4px; font-size: 9.5px; font-weight: bold; color: #0f172a; }
        .sign-role { font-size: 8.5px; color: #475569; margin-top: 2px; }
        .printed { margin-top: 12px; font-size: 8px; color: #64748b; text-align: right; }
    </style>
</head>
<body>
    @if ($invoice->isDraft())
        <div class="draft">DRAF INVOICE - BELUM DITERBITKAN</div>
    @endif
    @include('pdf.partials.ptmas-kop', [
        'subtitle' => 'PT MAS Supply — Supplier Bahan Makanan Rumah Sakit',
        'docTitle' => 'INVOICE BULANAN '.$invoice->invoice_number,
    ])

    <table class="meta">
        <tr>
            <td style="width: 52%;">
                <strong>Ditagihkan kepada</strong><br>
                {{ $invoice->customer?->name ?? '-' }}<br>
                {{ $invoice->customer?->address }}<br>
                {{ $invoice->customer?->city }}
            </td>
            <td>
                <strong>Periode tagihan</strong> {{ $invoice->billing_period }}<br>
                <strong>{{ $invoice->isDraft() ? 'Rencana terbit' : 'Tanggal terbit' }}</strong> {{ $invoice->issue_date?->format('d/m/Y') ?? '-' }}<br>
                <strong>Termin</strong> TOP {{ $invoice->resolvedPaymentTermDays() }} hari kalender sejak terbit<br>
                <strong>Jatuh tempo</strong> {{ $invoice->due_date?->format('d/m/Y') ?? '-' }}<br>
                <strong>Status</strong> {{ $invoice->statusLabel() }}
                @if ($invoice->isOverdue())
                    <br><strong class="overdue">Lewat jatuh tempo {{ $invoice->overdueDays() }} hari</strong>
                @endif
                @if ($invoice->paid_date)
                    <br><strong>Tanggal pelunasan</strong> {{ $invoice->paid_date->format('d/m/Y') }}
                @endif
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th scope="col" class="num" style="width: 5%;">No</th>
                <th scope="col" style="width: 14%;">Tgl Realisasi</th>
                <th scope="col" style="width: 13%;">Tgl PO</th>
                <th scope="col" style="width: 21%;">No. Nota PT MAS</th>
                <th scope="col" style="width: 18%;">Ref. PO RS</th>
                <th scope="col" class="num" style="width: 6%;">Item</th>
                <th scope="col" class="num" style="width: 23%;">Nominal Nota</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->supplyOrders as $order)
                <tr>
                    <td class="num">{{ $loop->iteration }}</td>
                    <td>{{ $order->realizationDate()->format('d/m/Y') }}@if (! $order->delivered_at) <small>(jadwal lama)</small>@endif</td>
                    <td>{{ $order->order_date?->format('d/m/Y') ?? '-' }}</td>
                    <td><strong>{{ $order->nota_number ?? $order->order_number }}</strong></td>
                    <td>{{ $order->external_po_number ?? '-' }}</td>
                    <td class="num">{{ $order->items->count() }}</td>
                    <td class="num">Rp {{ number_format((float) $order->total_sell_amount, 2, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="6" class="num">Subtotal Nota ({{ $invoice->nota_count }} nota)</td>
                <td class="num">Rp {{ number_format($invoice->notaSubtotal(), 2, ',', '.') }}</td>
            </tr>
            @if ((float) $invoice->adjustment_amount != 0.0)
                <tr>
                    <td colspan="6" class="num">Koreksi Tagihan</td>
                    <td class="num">Rp {{ number_format((float) $invoice->adjustment_amount, 2, ',', '.') }}</td>
                </tr>
            @endif
            <tr class="total">
                <td colspan="6" class="num">TOTAL TAGIHAN</td>
                <td class="num">Rp {{ number_format((float) $invoice->total_amount, 2, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <div class="note-box">
        <strong>Catatan rekonsiliasi</strong><br>
        Silakan cocokkan nomor nota, referensi PO, dan nominal dengan dokumen penerimaan rumah sakit.
        Jika ada perbedaan, hubungi PT MAS Supply dengan menyertakan nomor invoice dan nota terkait.
    </div>
    <table class="sign-table">
        <tr>
            <td>
                <div class="sign-label">Hormat kami,<br>PT MAS Supply</div>
                <div class="sign-space">
                    @if (!$invoice->isDraft() && !empty($ownerSignatureDataUri))
                        <img src="{{ $ownerSignatureDataUri }}" alt="Tanda tangan Iwan" class="sign-img">
                    @endif
                </div>
                <div class="sign-line">Iwan</div>
                <div class="sign-role">Pemilik PT MAS Supply</div>
            </td>
            <td>
                <div class="sign-label">Mengetahui / Diterima oleh,<br>Pihak Rumah Sakit</div>
                <div class="sign-space"></div>
                <div class="sign-line">( ............................................ )</div>
                <div class="sign-role">Perwakilan Rumah Sakit</div>
            </td>
        </tr>
    </table>
    <div class="printed">Dicetak pada {{ $printedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</div>
</body>
</html>
