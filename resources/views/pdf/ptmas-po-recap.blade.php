<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap Semua PO {{ $dataset['customer']['name'] }} {{ $dataset['billing_period'] }}</title>
    <style>
        @page { margin: 20px 22px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #0f172a; line-height: 1.4; }
        .non-billing-banner { padding: 7px 10px; border: 1px solid #d97706; background: #fffbeb; color: #92400e; text-align: center; font-weight: bold; margin-bottom: 10px; }
        .top { border-bottom: 2px solid #334155; padding-bottom: 8px; margin-bottom: 10px; }
        .brand { font-size: 13px; font-weight: bold; color: #1e293b; }
        .sub { font-size: 8.5px; color: #475569; margin-top: 2px; }
        .doc-title { font-size: 14px; font-weight: bold; margin-top: 5px; }
        .section-title { font-size: 10px; font-weight: bold; color: #1e293b; margin: 12px 0 5px; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead { display: table-header-group; }
        tr, .po-header, .note-box { page-break-inside: avoid; }
        td, th { vertical-align: top; word-wrap: break-word; }
        .meta { margin-bottom: 10px; }
        .meta td { padding: 2px 4px; }
        .grid th, .grid td { border: 1px solid #cbd5e1; padding: 4.5px 4px; }
        .grid th { background: #f1f5f9; color: #0f172a; font-size: 8px; text-align: left; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .subtotal td { background: #f8fafc; font-weight: bold; }
        .po-block { margin-top: 9px; }
        .po-header { background: #f8fafc; border: 1px solid #cbd5e1; border-bottom: 0; padding: 5px 7px; font-size: 8.5px; }
        .status-tag { display: inline-block; padding: 1px 5px; border: 1px solid #94a3b8; background: #ffffff; font-weight: bold; font-size: 8px; }
        .muted { color: #475569; font-size: 8px; }
        .note-box { margin-top: 12px; padding: 7px 9px; background: #fffbeb; border: 1px solid #fcd34d; color: #78350f; font-size: 8.5px; }
        .printed { margin-top: 10px; font-size: 8px; color: #64748b; text-align: right; }
    </style>
</head>
<body>
    @php
        $customer = $dataset['customer'];
        $summary = $dataset['summary'];
        $fmtQty = static fn (float $v): string => rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ',');
        $totalEstimatedAll = round(array_sum(array_column($summary['status_breakdown'], 'estimated_total')), 2);
    @endphp

    <div class="non-billing-banner">
        REKAP OPERASIONAL SEMUA PO RUMAH SAKIT — BUKAN DOKUMEN TAGIHAN / INVOICE
    </div>

    <div class="top">
        <div class="brand">PT MAS Supply</div>
        <div class="sub">Rekap Seluruh Pesanan (PO) Bulan Terpilih — Termasuk Belum Selesai, Berselisih, dan Dibatalkan</div>
        <div class="doc-title">REKAP SEMUA PO RS — {{ strtoupper($dataset['period_label']) }}</div>
    </div>

    <table class="meta">
        <tr>
            <td style="width: 55%;">
                <strong>Rumah Sakit</strong><br>
                {{ $customer['name'] }}<br>
                @if (!empty($customer['address'])){{ $customer['address'] }}<br>@endif
                @if (!empty($customer['city'])){{ $customer['city'] }}@endif
            </td>
            <td>
                <strong>Periode:</strong> {{ $dataset['period_label'] }} ({{ $dataset['billing_period'] }})<br>
                <strong>Total PO periode ini:</strong> {{ $summary['total_po_count'] }} PO<br>
                <strong>Terkirim (Nota Final):</strong> {{ $summary['delivered_count'] }} PO<br>
                <strong>Belum selesai (Pending/Confirmed/Preparing):</strong> {{ $summary['open_count'] }} PO<br>
                <strong>Dibatalkan:</strong> {{ $summary['cancelled_count'] }} PO
            </td>
        </tr>
    </table>

    <div class="section-title">1. Ringkasan Status PO (Terpisah dari Tagihan)</div>
    <table class="grid">
        <thead>
            <tr>
                <th scope="col" style="width: 34%;">Status PO</th>
                <th scope="col" class="num" style="width: 14%;">Jumlah PO</th>
                <th scope="col" class="num" style="width: 26%;">Estimasi Nilai PO</th>
                <th scope="col" class="num" style="width: 26%;">Nilai Nota Final</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($summary['status_breakdown'] as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="num">{{ $row['count'] }}</td>
                    <td class="num">Rp {{ number_format((float) $row['estimated_total'], 2, ',', '.') }}</td>
                    <td class="num">Rp {{ number_format((float) $row['final_total'], 2, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr class="subtotal">
                <td>Total Semua PO</td>
                <td class="num">{{ $summary['total_po_count'] }}</td>
                <td class="num">Rp {{ number_format($totalEstimatedAll, 2, ',', '.') }}</td>
                <td class="num">Rp {{ number_format((float) $summary['delivered_final_total'], 2, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <div class="section-title">2. Daftar Semua PO Periode {{ $dataset['period_label'] }}</div>
    <table class="grid">
        <thead>
            <tr>
                <th scope="col" class="num" style="width: 4%;">No</th>
                <th scope="col" style="width: 9%;">Tgl PO</th>
                <th scope="col" style="width: 10%;">Jadwal / Realisasi</th>
                <th scope="col" style="width: 15%;">No. PO / Nota</th>
                <th scope="col" style="width: 12%;">Ref. PO RS</th>
                <th scope="col" style="width: 11%;">Status PO</th>
                <th scope="col" style="width: 15%;">Status Penagihan</th>
                <th scope="col" class="num" style="width: 12%;">Estimasi PO</th>
                <th scope="col" class="num" style="width: 12%;">Nota Final</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($dataset['orders'] as $order)
                <tr>
                    <td class="num">{{ $loop->iteration }}</td>
                    <td>{{ $order['document_order_date'] }}</td>
                    <td>
                        @if ($order['realization_date'])
                            {{ $order['realization_date'] }}
                            <div class="muted">Realisasi</div>
                        @else
                            {{ $order['scheduled_delivery_date'] }}
                            <div class="muted">{{ $order['is_legacy_schedule'] ? 'Jadwal lama' : 'Jadwal' }}</div>
                        @endif
                    </td>
                    <td>
                        <strong>{{ $order['order_number'] }}</strong>
                        @if ($order['nota_number'] !== '-')
                            <div class="muted">Nota: {{ $order['nota_number'] }}</div>
                        @endif
                        @if ($order['nota_category'])
                            <div class="muted">Peruntukan: {{ $order['nota_category'] }}</div>
                        @endif
                    </td>
                    <td>{{ $order['external_po_number'] }}</td>
                    <td><span class="status-tag">{{ $order['po_status_label'] }}</span></td>
                    <td>
                        {{ $order['billing_status_label'] }}
                        <div class="muted">{{ $order['reason'] }}</div>
                    </td>
                    <td class="num">Rp {{ number_format((float) $order['estimated_total'], 2, ',', '.') }}</td>
                    <td class="num">
                        @if ($order['is_final'])
                            Rp {{ number_format((float) $order['final_total'], 2, ',', '.') }}
                        @else
                            -
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" style="text-align: center; color: #64748b; padding: 10px;">
                        Tidak ada PO untuk rumah sakit dan periode ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-title">3. Rincian Barang Semua PO</div>
    @forelse ($dataset['orders'] as $order)
        <div class="po-block">
            <div class="po-header">
                <strong>{{ $loop->iteration }}. {{ $order['order_number'] }}</strong>
                @if ($order['nota_number'] !== '-') &middot; Nota: {{ $order['nota_number'] }} @endif
                @if ($order['external_po_number'] !== '-') &middot; Ref. PO RS: {{ $order['external_po_number'] }} @endif
                @if ($order['nota_category']) &middot; Peruntukan: {{ $order['nota_category'] }} @endif
                &middot; <span class="status-tag">{{ $order['po_status_label'] }}</span>
                &middot; {{ $order['billing_status_label'] }}
            </div>
            <table class="grid">
                <thead>
                    <tr>
                        <th scope="col" class="num" style="width: 5%;">No</th>
                        <th scope="col" style="width: 31%;">Nama Bahan</th>
                        <th scope="col" style="width: 8%;">Satuan</th>
                        <th scope="col" class="num" style="width: 10%;">Qty PO</th>
                        <th scope="col" class="num" style="width: 10%;">Qty Aktual</th>
                        <th scope="col" class="num" style="width: 12%;">Harga Kontrak</th>
                        <th scope="col" class="num" style="width: 12%;">Estimasi PO</th>
                        <th scope="col" class="num" style="width: 12%;">Nilai Final</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($order['items'] as $item)
                        <tr>
                            <td class="num">{{ $loop->iteration }}</td>
                            <td>{{ $item['item_name'] }}</td>
                            <td>{{ $item['unit'] }}</td>
                            <td class="num">{{ $fmtQty((float) $item['ordered_qty']) }}</td>
                            <td class="num">{{ $item['actual_qty'] !== null ? $fmtQty((float) $item['actual_qty']) : '-' }}</td>
                            <td class="num">Rp {{ number_format((float) $item['contract_price'], 2, ',', '.') }}</td>
                            <td class="num">Rp {{ number_format((float) $item['estimated_subtotal'], 2, ',', '.') }}</td>
                            <td class="num">{{ $item['final_subtotal'] !== null ? 'Rp '.number_format((float) $item['final_subtotal'], 2, ',', '.') : '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="muted" style="text-align: center;">PO tanpa rincian baris barang.</td>
                        </tr>
                    @endforelse
                    <tr class="subtotal">
                        <td colspan="6" class="num">Total {{ $order['order_number'] }} ({{ $order['po_status_label'] }})</td>
                        <td class="num">Rp {{ number_format((float) $order['estimated_total'], 2, ',', '.') }}</td>
                        <td class="num">{{ $order['is_final'] ? 'Rp '.number_format((float) $order['final_total'], 2, ',', '.') : '-' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @empty
        <p class="muted">Tidak ada rincian PO pada periode ini.</p>
    @endforelse

    <div class="note-box">
        <strong>Pemisahan dari Tagihan</strong><br>
        Dokumen ini adalah rekap pemantauan seluruh PO (termasuk yang masih diproses, berselisih, dan dibatalkan) dan <strong>bukan</strong> tagihan resmi. Penagihan resmi hanya mengacu pada dokumen <strong>Invoice Bulanan</strong> yang memuat nota final (status Terkirim) beserta koreksi resmi.
    </div>
    <div class="printed">Dicetak pada {{ $dataset['printed_at']->format('d/m/Y H:i') }} WIB</div>
</body>
</html>
