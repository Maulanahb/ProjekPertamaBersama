<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $draft ? 'Draf Nota v'.$version : 'Nota Pengiriman' }} {{ $order->nota_number }}</title>
    <style>
        @page { margin: 20px 24px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #0f172a; line-height: 1.45; }
        .meta-table { width: 100%; margin-bottom: 12px; border-collapse: collapse; }
        .meta-table td { padding: 3px 4px; vertical-align: top; }
        .items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .items th, .items td { border: 1px solid #cbd5e1; padding: 6px 7px; }
        .items th { background: #eff6ff; color: #1e3a8a; font-size: 9px; text-transform: uppercase; text-align: left; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .total-row td { background: #f8fafc; font-weight: bold; font-size: 11px; }
        .sign-table { width: 100%; margin-top: 28px; border-collapse: collapse; page-break-inside: avoid; }
        .sign-table td { text-align: center; vertical-align: top; padding: 0 12px; }
        .sign-label { font-size: 9px; color: #334155; }
        .sign-space { height: 54px; }
        .sign-img { height: 50px; width: auto; max-width: 170px; display: block; margin: 2px auto; }
        .sign-line { border-top: 1px solid #64748b; width: 78%; margin: 0 auto; padding-top: 4px; font-size: 9.5px; font-weight: bold; color: #0f172a; }
        .sign-role { font-size: 8.5px; color: #475569; margin-top: 2px; }
    </style>
</head>
<body>
    @if ($draft)
        <div style="position: fixed; top: 42%; left: 0; width: 100%; text-align: center; transform: rotate(-24deg); color: #92400e; opacity: 0.16; font-size: 28px; font-weight: bold;">
            DRAF – BELUM MENJADI TAGIHAN
        </div>
    @endif
    @include('pdf.partials.ptmas-kop', [
        'subtitle' => 'PT MAS Supply — Supplier Bahan Makanan Rumah Sakit · Pasokan Harian Bahan Segar, Hewani, Frozen & Groceries',
        'docTitle' => !$showPrices ? 'SURAT JALAN / PACKING LIST GUDANG' : ($draft ? 'BUKTI PESANAN DISETUJUI' : 'NOTA PENGIRIMAN & PENAGIHAN HARIAN'),
        'docMetaNote' => $draft ? 'DRAF – BELUM MENJADI TAGIHAN · Versi '.$version : null,
    ])

    <table class="meta-table">
        <tr>
            <td style="width: 55%;">
                <strong>Kepada Yth:</strong><br>
                {{ $order->customer?->name ?? '-' }}<br>
                {{ $order->customer?->address ?? '' }} {{ $order->customer?->city ? '('.$order->customer->city.')' : '' }}
            </td>
            <td style="width: 45%;">
                <strong>No. Nota:</strong> {{ $order->nota_number ?? '-' }}<br>
                @if ($order->nota_category)<strong>Peruntukan</strong> {{ $order->nota_category }}<br>@endif
                <strong>No. PO:</strong> {{ $order->order_number }}<br>
                <strong>Ref. PO RS:</strong> {{ $order->external_po_number ?? '-' }}<br>
                <strong>{{ $order->status === 'delivered' ? 'Tgl Realisasi' : 'DRAF · Jadwal Kirim' }}:</strong> {{ $order->realizationDate()->format('d/m/Y') }}
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 5%;">No</th>
                <th>Uraian Bahan Makanan</th>
                <th class="num" style="width: 12%;">Qty PO</th>
                <th class="num" style="width: 13%;">Qty Kirim</th>
                <th style="width: 10%;">Satuan</th>
                @if ($showPrices)
                    <th class="num" style="width: 15%;">Harga Kontrak</th>
                    <th class="num" style="width: 17%;">Subtotal</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($order->items as $idx => $item)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td>
                        <strong>{{ $item->ingredient?->name ?? $item->raw_item_name }}</strong>
                        @if ($internal && $item->notes)
                            <div style="font-size: 8.5px; color: #475569;">{{ $item->notes }}</div>
                        @endif
                    </td>
                    <td class="num">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, ',', '.'), '0'), ',') }}</td>
                    <td class="num">{{ $draft ? '-' : rtrim(rtrim(number_format($item->effectiveQuantity(), 3, ',', '.'), '0'), ',') }}</td>
                    <td>{{ $item->unit }}</td>
                    @if ($showPrices)
                        <td class="num">Rp {{ number_format((float) $item->unit_sell_price, 0, ',', '.') }}</td>
                        <td class="num">Rp {{ number_format($draft ? $item->orderedSubtotal() : (float) $item->subtotal_sell, 0, ',', '.') }}</td>
                    @endif
                </tr>
            @endforeach
            @if ($showPrices)
                <tr class="total-row">
                    <td colspan="6" class="num">{{ $draft ? 'ESTIMASI PESANAN' : 'TOTAL NOTA' }}</td>
                    <td class="num">Rp {{ number_format($draft ? $order->draftNotaTotal() : (float) $order->total_sell_amount, 0, ',', '.') }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    @if ($internal && !empty($order->notes))
        <div style="margin-top: 10px; padding: 7px 9px; border: 1px solid #cbd5e1; background: #f8fafc; font-size: 9px;">
            <strong>Catatan Pengiriman:</strong> {{ $order->notes }}
        </div>
    @endif

    @if ($draft)
        @if ($showPrices)
            <p>Nilai mengikuti PO terakhir yang disetujui. Unduh ulang setelah revisi. Tagihan mengikuti nota final berdasarkan realisasi.</p>
            <table class="sign-table">
                <tr>
                    <td style="width: 50%;">
                        <div class="sign-label">Hormat kami,<br>PT MAS Supply</div>
                        <div class="sign-space"></div>
                        <div class="sign-line">Iwan</div>
                        <div class="sign-role">Pemilik PT MAS Supply</div>
                    </td>
                    <td style="width: 50%;">
                        <div class="sign-label">Penerima,<br>Pihak Rumah Sakit</div>
                        <div class="sign-space"></div>
                        <div class="sign-line">( ............................................ )</div>
                        <div class="sign-role">Instalasi Gizi / Penerima RS</div>
                    </td>
                </tr>
            </table>
        @endif
    @elseif ($showPrices)
        <table class="sign-table">
            <tr>
                <td style="width: 50%;">
                    <div class="sign-label">Hormat kami,<br>PT MAS Supply</div>
                    <div class="sign-space">
                        @if (!empty($ownerSignatureDataUri))
                            <img src="{{ $ownerSignatureDataUri }}" alt="Tanda tangan Iwan" class="sign-img">
                        @endif
                    </div>
                    <div class="sign-line">Iwan</div>
                    <div class="sign-role">Pemilik PT MAS Supply</div>
                </td>
                <td style="width: 50%;">
                    <div class="sign-label">Penerima,<br>Pihak Rumah Sakit</div>
                    <div class="sign-space"></div>
                    <div class="sign-line">( ............................................ )</div>
                    <div class="sign-role">Instalasi Gizi / Penerima RS</div>
                </td>
            </tr>
        </table>
    @else
        <table class="sign-table">
            <tr>
                <td style="width: 33.33%;">
                    <div class="sign-label">Hormat kami,<br>PT MAS Supply</div>
                    <div class="sign-space">
                        @if (!empty($ownerSignatureDataUri))
                            <img src="{{ $ownerSignatureDataUri }}" alt="Tanda tangan Iwan" class="sign-img">
                        @endif
                    </div>
                    <div class="sign-line">Iwan</div>
                    <div class="sign-role">Pemilik PT MAS Supply</div>
                </td>
                <td style="width: 33.33%;">
                    <div class="sign-label">Pengirim,<br>PT MAS Supply</div>
                    <div class="sign-space"></div>
                    <div class="sign-line">Bagian Gudang / Kurir</div>
                    <div class="sign-role">Pengiriman</div>
                </td>
                <td style="width: 33.34%;">
                    <div class="sign-label">Penerima,<br>Pihak Rumah Sakit</div>
                    <div class="sign-space"></div>
                    <div class="sign-line">( ............................................ )</div>
                    <div class="sign-role">Instalasi Gizi / Penerima RS</div>
                </td>
            </tr>
        </table>
    @endif
    <div style="margin-top: 14px; font-size: 8px; color: #64748b; text-align: right;">
        Dicetak otomatis dari Sistem PT MAS pada {{ $printedAt->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
    </div>
</body>
</html>
