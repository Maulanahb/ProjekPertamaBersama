<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice Periode {{ $dataset['customer']['name'] }} {{ $dataset['billing_period'] }}</title>
    <style>
        @page { margin: 22px 24px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5px; color: #0f172a; line-height: 1.42; }
        .draft { padding: 7px 10px; border: 1px solid #b45309; background: #fffbeb; color: #92400e; text-align: center; font-weight: bold; margin-bottom: 10px; }
        .top { border-bottom: 2px solid #1d4ed8; padding-bottom: 8px; margin-bottom: 12px; }
        .brand { font-size: 13px; font-weight: bold; color: #1d4ed8; }
        .sub { font-size: 8.5px; color: #475569; margin-top: 2px; }
        .doc-title { font-size: 15px; font-weight: bold; margin-top: 5px; }
        .section-title { font-size: 10.5px; font-weight: bold; color: #1e3a8a; margin: 14px 0 6px; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead { display: table-header-group; }
        tr, .note-box, .nota-header { page-break-inside: avoid; }
        td, th { vertical-align: top; word-wrap: break-word; }
        .meta { margin-bottom: 10px; }
        .meta td { padding: 2px 4px; }
        .grid th, .grid td { border: 1px solid #cbd5e1; padding: 5px 4px; }
        .grid th { background: #eff6ff; color: #1e3a8a; font-size: 8.5px; text-align: left; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .total td { background: #eff6ff; font-weight: bold; font-size: 10px; color: #1e3a8a; }
        .subtotal td { background: #f8fafc; font-weight: bold; }
        .nota-block { margin-top: 10px; }
        .nota-header { background: #f1f5f9; border: 1px solid #cbd5e1; border-bottom: 0; padding: 5px 7px; font-size: 9px; }
        .muted { color: #475569; font-size: 8.5px; }
        .note-box { margin-top: 12px; padding: 8px 10px; background: #f8fafc; border: 1px solid #cbd5e1; font-size: 8.5px; }
        .sign-table { width: 100%; margin-top: 26px; border-collapse: collapse; page-break-inside: avoid; }
        .sign-table td { width: 50%; text-align: center; vertical-align: top; padding: 0 12px; }
        .sign-label { font-size: 8.5px; color: #334155; }
        .sign-space { height: 52px; }
        .sign-img { height: 48px; width: auto; max-width: 170px; display: block; margin: 2px auto; }
        .sign-line { border-top: 1px solid #64748b; width: 78%; margin: 0 auto; padding-top: 4px; font-size: 9px; font-weight: bold; color: #0f172a; }
        .sign-role { font-size: 8px; color: #475569; margin-top: 2px; }
        .printed { margin-top: 10px; font-size: 8px; color: #64748b; text-align: right; }
    </style>
</head>
<body>
    @php
        $customer = $dataset['customer'];
        $summary = $dataset['summary'];
        $fmtQty = static fn (float $v): string => rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ',');
    @endphp

    @if ($summary['is_draft_banner'])
        <div class="draft">REKAP TAGIHAN PERIODE ({{ strtoupper($summary['document_status_label']) }}) — HANYA NOTA FINAL</div>
    @endif

    <div class="top">
        <div class="brand">PT MAS Supply</div>
        <div class="sub">Dokumen Penagihan Bulanan Rumah Sakit — Hanya Nota Final (Terkirim) dan Koreksi Tagihan</div>
        <div class="doc-title">INVOICE BULANAN PERIODE {{ strtoupper($dataset['period_label']) }}</div>
    </div>

    <table class="meta">
        <tr>
            <td style="width: 54%;">
                <strong>Ditagihkan kepada</strong><br>
                {{ $customer['name'] }}<br>
                @if (!empty($customer['address'])){{ $customer['address'] }}<br>@endif
                @if (!empty($customer['city'])){{ $customer['city'] }}@endif
            </td>
            <td>
                <strong>Periode tagihan:</strong> {{ $dataset['period_label'] }} ({{ $dataset['billing_period'] }})<br>
                <strong>Status dokumen:</strong> {{ $summary['document_status_label'] }}<br>
                <strong>Termin default RS:</strong> TOP {{ $customer['payment_term_days'] }} hari kalender<br>
                <strong>Jumlah nota final:</strong> {{ $summary['nota_count'] }} nota ({{ $summary['total_item_lines'] }} baris barang)<br>
                <strong>Total tagihan:</strong> Rp {{ number_format((float) $summary['grand_total'], 2, ',', '.') }}
            </td>
        </tr>
    </table>

    <div class="section-title">1. Ringkasan Tagihan &amp; Invoice Periode</div>
    <table class="grid">
        <thead>
            <tr>
                <th scope="col" style="width: 65%;">Komponen Tagihan</th>
                <th scope="col" class="num" style="width: 35%;">Nominal</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Subtotal Nota Final ({{ $summary['nota_count'] }} nota; Qty Aktual &times; Harga Kontrak Tersimpan)</td>
                <td class="num">Rp {{ number_format((float) $summary['nota_subtotal'], 2, ',', '.') }}</td>
            </tr>
            <tr>
                <td>Total Koreksi Tagihan</td>
                <td class="num">Rp {{ number_format((float) $summary['adjustment_total'], 2, ',', '.') }}</td>
            </tr>
            <tr class="total">
                <td>TOTAL TAGIHAN PERIODE</td>
                <td class="num">Rp {{ number_format((float) $summary['grand_total'], 2, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    @if ($dataset['invoices'] !== [])
        <table class="grid" style="margin-top: 8px;">
            <thead>
                <tr>
                    <th scope="col" style="width: 19%;">No. Invoice</th>
                    <th scope="col" style="width: 12%;">Status</th>
                    <th scope="col" style="width: 11%;">Tgl Terbit</th>
                    <th scope="col" style="width: 11%;">Jatuh Tempo</th>
                    <th scope="col" class="num" style="width: 7%;">Nota</th>
                    <th scope="col" class="num" style="width: 14%;">Subtotal</th>
                    <th scope="col" class="num" style="width: 12%;">Koreksi</th>
                    <th scope="col" class="num" style="width: 14%;">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($dataset['invoices'] as $inv)
                    <tr>
                        <td><strong>{{ $inv['invoice_number'] }}</strong></td>
                        <td>{{ $inv['status_label'] }}</td>
                        <td>{{ $inv['issue_date'] }}</td>
                        <td>{{ $inv['due_date'] }}</td>
                        <td class="num">{{ $inv['nota_count'] }}</td>
                        <td class="num">Rp {{ number_format((float) $inv['nota_subtotal'], 2, ',', '.') }}</td>
                        <td class="num">Rp {{ number_format((float) $inv['adjustment_amount'], 2, ',', '.') }}</td>
                        <td class="num"><strong>Rp {{ number_format((float) $inv['total_amount'], 2, ',', '.') }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($dataset['corrections'] !== [])
        <div class="section-title">Rincian Koreksi Tagihan</div>
        <table class="grid">
            <thead>
                <tr>
                    <th scope="col" style="width: 20%;">No. Invoice</th>
                    <th scope="col" style="width: 18%;">Waktu</th>
                    <th scope="col" class="num" style="width: 18%;">Nominal</th>
                    <th scope="col" style="width: 44%;">Alasan Koreksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($dataset['corrections'] as $corr)
                    <tr>
                        <td>{{ $corr['invoice_number'] }}</td>
                        <td>{{ $corr['at'] }}</td>
                        <td class="num">Rp {{ number_format((float) $corr['delta_amount'], 2, ',', '.') }}</td>
                        <td>{{ $corr['reason'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="section-title">2. Rekap PO / Nota Final ({{ $summary['nota_count'] }} nota)</div>
    <table class="grid">
        <thead>
            <tr>
                <th scope="col" class="num" style="width: 4%;">No</th>
                <th scope="col" style="width: 11%;">Tgl Realisasi</th>
                <th scope="col" style="width: 10%;">Tgl PO</th>
                <th scope="col" style="width: 18%;">No. Nota PT MAS</th>
                <th scope="col" style="width: 15%;">Ref. PO RS</th>
                <th scope="col" style="width: 16%;">No. Invoice</th>
                <th scope="col" class="num" style="width: 6%;">Item</th>
                <th scope="col" class="num" style="width: 20%;">Nominal Nota</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($dataset['orders'] as $order)
                <tr>
                    <td class="num">{{ $loop->iteration }}</td>
                    <td>{{ $order['realization_date'] }}@if ($order['is_legacy_schedule']) <span class="muted">(jadwal lama)</span>@endif</td>
                    <td>{{ $order['document_order_date'] }}</td>
                    <td>
                        <strong>{{ $order['nota_number'] }}</strong>
                        <div class="muted">{{ $order['order_number'] }}</div>
                        @if ($order['nota_category'])
                            <div class="muted">Peruntukan: {{ $order['nota_category'] }}</div>
                        @endif
                    </td>
                    <td>{{ $order['external_po_number'] }}</td>
                    <td>
                        {{ $order['invoice_number'] }}
                        <div class="muted">{{ $order['invoice_status_label'] }}</div>
                    </td>
                    <td class="num">{{ $order['items_count'] }}</td>
                    <td class="num">Rp {{ number_format((float) $order['subtotal'], 2, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" style="text-align: center; color: #64748b; padding: 10px;">
                        Belum ada nota final (Terkirim) untuk rumah sakit dan periode ini.
                    </td>
                </tr>
            @endforelse
            <tr class="subtotal">
                <td colspan="7" class="num">Subtotal Nota Final ({{ $summary['nota_count'] }} nota)</td>
                <td class="num">Rp {{ number_format((float) $summary['nota_subtotal'], 2, ',', '.') }}</td>
            </tr>
            @if (abs((float) $summary['adjustment_total']) >= 0.005)
                <tr>
                    <td colspan="7" class="num">Koreksi Tagihan</td>
                    <td class="num">Rp {{ number_format((float) $summary['adjustment_total'], 2, ',', '.') }}</td>
                </tr>
            @endif
            <tr class="total">
                <td colspan="7" class="num">TOTAL TAGIHAN</td>
                <td class="num">Rp {{ number_format((float) $summary['grand_total'], 2, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <div class="section-title">3. Rincian Barang per Nota Final</div>
    @forelse ($dataset['orders'] as $order)
        <div class="nota-block">
            <div class="nota-header">
                <strong>{{ $loop->iteration }}. {{ $order['nota_number'] }}</strong>
                &middot; PO {{ $order['order_number'] }}
                @if ($order['external_po_number'] !== '-') &middot; Ref. PO RS: {{ $order['external_po_number'] }} @endif
                @if ($order['nota_category']) &middot; Peruntukan: {{ $order['nota_category'] }} @endif
                &middot; Realisasi: {{ $order['realization_date'] }}
                &middot; Tgl PO: {{ $order['document_order_date'] }}
            </div>
            <table class="grid">
                <thead>
                    <tr>
                        <th scope="col" class="num" style="width: 5%;">No</th>
                        <th scope="col" style="width: 34%;">Nama Bahan</th>
                        <th scope="col" style="width: 9%;">Satuan</th>
                        <th scope="col" class="num" style="width: 11%;">Qty PO</th>
                        <th scope="col" class="num" style="width: 11%;">Qty Aktual</th>
                        <th scope="col" class="num" style="width: 14%;">Harga Kontrak</th>
                        <th scope="col" class="num" style="width: 16%;">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($order['items'] as $item)
                        <tr>
                            <td class="num">{{ $loop->iteration }}</td>
                            <td>{{ $item['item_name'] }}</td>
                            <td>{{ $item['unit'] }}</td>
                            <td class="num">{{ $fmtQty((float) $item['ordered_qty']) }}</td>
                            <td class="num">{{ $fmtQty((float) $item['actual_qty']) }}</td>
                            <td class="num">Rp {{ number_format((float) $item['contract_price'], 2, ',', '.') }}</td>
                            <td class="num">Rp {{ number_format((float) $item['subtotal'], 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="muted" style="text-align: center;">Nota lama tanpa rincian baris barang.</td>
                        </tr>
                    @endforelse
                    <tr class="subtotal">
                        <td colspan="6" class="num">Subtotal {{ $order['nota_number'] }}</td>
                        <td class="num">Rp {{ number_format((float) $order['subtotal'], 2, ',', '.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @empty
        <p class="muted">Tidak ada rincian barang karena belum terdapat nota final pada periode ini.</p>
    @endforelse

    <div class="note-box">
        <strong>Catatan rekonsiliasi</strong><br>
        Tagihan hanya mencakup nota final (status Terkirim) yang dihitung dari Qty Aktual &times; Harga Kontrak Tersimpan pada masing-masing PO, ditambah koreksi tagihan resmi bila ada. PO yang masih diproses, berselisih, atau dibatalkan dicatat terpisah pada Rekap Semua PO RS.
    </div>
    <table class="sign-table">
        <tr>
            <td>
                <div class="sign-label">Hormat kami,<br>PT MAS Supply</div>
                <div class="sign-space">
                    @if (!$summary['is_draft_banner'] && !empty($ownerSignatureDataUri))
                        <img src="{{ $ownerSignatureDataUri }}" alt="Tanda tangan Pak Iwan" class="sign-img">
                    @endif
                </div>
                <div class="sign-line">Pak Iwan</div>
                <div class="sign-role">Pemilik PT MAS Supply</div>
            </td>
            <td>
                <div class="sign-label">Mengetahui / Diterima oleh,<br>Pihak Rumah Sakit</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $customer['name'] ?? 'Pihak Rumah Sakit' }}</div>
                <div class="sign-role">Perwakilan Rumah Sakit</div>
            </td>
        </tr>
    </table>
    <div class="printed">Dicetak pada {{ $dataset['printed_at']->format('d/m/Y H:i') }} WIB</div>
</body>
</html>
