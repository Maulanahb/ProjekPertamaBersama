<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->invoice_number }}</title>
    <style>
        @page { margin: 22px 26px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #0f172a; line-height: 1.45; }
        .top { border-bottom: 2px solid #1d4ed8; padding-bottom: 10px; margin-bottom: 14px; }
        .brand { font-size: 14px; font-weight: bold; color: #1d4ed8; }
        .doc-title { font-size: 16px; font-weight: bold; margin-top: 6px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta td { vertical-align: top; padding: 3px 4px; }
        .items { width: 100%; border-collapse: collapse; }
        .items th, .items td { border: 1px solid #cbd5e1; padding: 6px 8px; }
        .items th { background: #eff6ff; color: #1e3a8a; font-size: 9px; text-transform: uppercase; text-align: left; }
        .num { text-align: right; }
        .total td { background: #eff6ff; font-weight: bold; font-size: 12px; color: #1e3a8a; }
        .note-box { margin-top: 14px; padding: 8px 10px; background: #f8fafc; border: 1px solid #cbd5e1; font-size: 9px; }
    </style>
</head>
<body>
    <div class="top">
        <div class="brand">PT MAS &mdash; INVOICE REKAP BULANAN</div>
        <div class="doc-title">INVOICE TAGIHAN #{{ $invoice->invoice_number }}</div>
    </div>

    <table class="meta">
        <tr>
            <td style="width: 55%;">
                <strong>Ditagihkan Kepada:</strong><br>
                {{ $invoice->customer?->name ?? '-' }}<br>
                {{ $invoice->customer?->address ?? '' }} {{ $invoice->customer?->city ? '('.$invoice->customer->city.')' : '' }}
            </td>
            <td style="width: 45%;">
                <strong>Periode Penagihan:</strong> {{ $invoice->billing_period }}<br>
                <strong>Tanggal Terbit:</strong> {{ $invoice->issue_date->format('d/m/Y') }}<br>
                <strong>Jatuh Tempo:</strong> {{ $invoice->due_date->format('d/m/Y') }}<br>
                <strong>Status:</strong> {{ strtoupper($invoice->status) }}
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 5%;">No</th>
                <th style="width: 14%;">Tgl Kirim</th>
                <th style="width: 22%;">No. Nota PT MAS</th>
                <th style="width: 24%;">Ref. PO Rumah Sakit</th>
                <th class="num" style="width: 11%;">Item</th>
                <th class="num" style="width: 24%;">Nominal Nota</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->supplyOrders as $idx => $order)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td>{{ $order->delivery_date->format('d/m/Y') }}</td>
                    <td><strong>{{ $order->nota_number ?? $order->order_number }}</strong></td>
                    <td>{{ $order->external_po_number ?? '-' }}</td>
                    <td class="num">{{ $order->items->count() }}</td>
                    <td class="num">Rp {{ number_format((float) $order->total_sell_amount, 0, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="5" class="num">TOTAL TAGIHAN ({{ $invoice->nota_count }} NOTA)</td>
                <td class="num">Rp {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <div class="note-box">
        <strong>Catatan Rekonsiliasi:</strong> Setiap nomor Nota pada invoice ini terkunci secara otomatis di sistem PT MAS dan tidak dapat ditagihkan ulang pada periode berikutnya.
        @if ($invoice->notes)
            <br>{{ $invoice->notes }}
        @endif
    </div>
    <div style="margin-top: 12px; font-size: 8px; color: #64748b; text-align: right;">
        Dicetak pada {{ $printedAt->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
    </div>
</body>
</html>
