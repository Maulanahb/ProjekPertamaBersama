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
        .top { border-bottom: 2px solid #1d4ed8; padding-bottom: 10px; margin-bottom: 14px; }
        .brand { font-size: 14px; font-weight: bold; color: #1d4ed8; }
        .doc-title { font-size: 16px; font-weight: bold; margin-top: 6px; }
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
    <div class="top">
        <div class="brand">PT MAS Supply</div>
        <div class="doc-title">INVOICE BULANAN {{ $invoice->invoice_number }}</div>
    </div>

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
                    <td>{{ $order->intake?->documentOrderDate() ? \Illuminate\Support\Carbon::parse($order->intake->documentOrderDate())->format('d/m/Y') : ($order->order_date?->format('d/m/Y') ?? '-') }}</td>
                    <td>
                        <strong>{{ $order->nota_number ?? $order->order_number }}</strong>
                        @if ($order->nota_category)
                            <div style="font-size: 8.5px; color: #475569;">Peruntukan: {{ $order->nota_category }}</div>
                        @endif
                    </td>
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

    @php
        $invoiceCorrections = collect(is_array($invoice->audit_trail) ? $invoice->audit_trail : [])
            ->filter(static fn (array $e): bool => ($e['type'] ?? null) === 'correction' && isset($e['delta_amount']))
            ->values();
        $hasAnyItemLines = $invoice->supplyOrders->contains(static fn ($o): bool => $o->items->isNotEmpty());
        $fmtQty = static fn (float $v): string => rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ',');
    @endphp

    @if ($invoiceCorrections->isNotEmpty())
        <div style="margin-top: 12px; font-weight: bold; color: #1e3a8a; font-size: 10px; margin-bottom: 4px;">Rincian Koreksi Tagihan</div>
        <table class="items">
            <thead>
                <tr>
                    <th scope="col" style="width: 22%;">Waktu</th>
                    <th scope="col" class="num" style="width: 22%;">Nominal</th>
                    <th scope="col" style="width: 56%;">Alasan Koreksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoiceCorrections as $corr)
                    <tr>
                        <td>{{ isset($corr['at']) ? \Illuminate\Support\Carbon::parse($corr['at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : '-' }}</td>
                        <td class="num">Rp {{ number_format((float) $corr['delta_amount'], 2, ',', '.') }}</td>
                        <td>{{ $corr['reason'] ?? ($corr['detail'] ?? 'Koreksi tagihan') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($hasAnyItemLines)
        <div style="margin-top: 14px; font-weight: bold; color: #1e3a8a; font-size: 10px; margin-bottom: 6px;">Rincian Barang per Nota (Qty Aktual &times; Harga Kontrak Tersimpan)</div>
        @foreach ($invoice->supplyOrders as $order)
            @if ($order->items->isNotEmpty())
                <div style="margin-top: 8px; page-break-inside: avoid;">
                    <div style="background: #f1f5f9; border: 1px solid #cbd5e1; border-bottom: 0; padding: 4px 6px; font-size: 9px;">
                        <strong>{{ $order->nota_number ?? $order->order_number }}</strong>
                        &middot; PO {{ $order->order_number }}
                        @if ($order->external_po_number) &middot; Ref. PO RS: {{ $order->external_po_number }} @endif
                        @if ($order->nota_category) &middot; Peruntukan: {{ $order->nota_category }} @endif
                        &middot; Realisasi: {{ $order->realizationDate()->format('d/m/Y') }}
                    </div>
                    <table class="items">
                        <thead>
                            <tr>
                                <th scope="col" class="num" style="width: 5%;">No</th>
                                <th scope="col" style="width: 35%;">Nama Bahan</th>
                                <th scope="col" style="width: 9%;">Satuan</th>
                                <th scope="col" class="num" style="width: 11%;">Qty PO</th>
                                <th scope="col" class="num" style="width: 11%;">Qty Aktual</th>
                                <th scope="col" class="num" style="width: 14%;">Harga Kontrak</th>
                                <th scope="col" class="num" style="width: 15%;">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $orderLineSum = 0.0; @endphp
                            @foreach ($order->items as $item)
                                @php
                                    $actualQty = round($item->effectiveQuantity(), 3);
                                    $contractPrice = round((float) $item->unit_sell_price, 2);
                                    $lineSubtotal = round($actualQty * $contractPrice, 2);
                                    $orderLineSum = round($orderLineSum + $lineSubtotal, 2);
                                @endphp
                                <tr>
                                    <td class="num">{{ $loop->iteration }}</td>
                                    <td>{{ $item->ingredient?->name ?? $item->raw_item_name }}</td>
                                    <td>{{ $item->unit }}</td>
                                    <td class="num">{{ $fmtQty((float) $item->quantity) }}</td>
                                    <td class="num">{{ $fmtQty($actualQty) }}</td>
                                    <td class="num">Rp {{ number_format($contractPrice, 2, ',', '.') }}</td>
                                    <td class="num">Rp {{ number_format($lineSubtotal, 2, ',', '.') }}</td>
                                </tr>
                            @endforeach
                            <tr>
                                <td colspan="6" class="num"><strong>Subtotal {{ $order->nota_number ?? $order->order_number }}</strong></td>
                                <td class="num"><strong>Rp {{ number_format($orderLineSum, 2, ',', '.') }}</strong></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endif
        @endforeach
    @endif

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
                        <img src="{{ $ownerSignatureDataUri }}" alt="Tanda tangan Pak Iwan" class="sign-img">
                    @endif
                </div>
                <div class="sign-line">Pak Iwan</div>
                <div class="sign-role">Pemilik PT MAS Supply</div>
            </td>
            <td>
                <div class="sign-label">Mengetahui / Diterima oleh,<br>Pihak Rumah Sakit</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $invoice->customer?->name ?? 'Pihak Rumah Sakit' }}</div>
                <div class="sign-role">Perwakilan Rumah Sakit</div>
            </td>
        </tr>
    </table>
    <div class="printed">Dicetak pada {{ $printedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</div>
</body>
</html>
