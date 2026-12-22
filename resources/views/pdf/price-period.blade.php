<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Daftar Harga PT MAS — {{ $customer?->nota_code ?? 'UMUM' }} ({{ $monthLabel ?? $period->starts_on }})</title>
    <style>
        @page { margin: 20px 24px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #0f172a; line-height: 1.4; }
        .kop { border-bottom: 2px solid #1d4ed8; padding-bottom: 8px; margin-bottom: 12px; }
        .brand { font-size: 14px; font-weight: bold; color: #1d4ed8; }
        .addr { font-size: 9px; color: #475569; margin-top: 2px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .meta td { padding: 2px 4px; font-size: 9.5px; }
        table.items { width: 100%; border-collapse: collapse; }
        table.items th, table.items td { border: 1px solid #cbd5e1; padding: 5px 7px; }
        table.items th { background: #fef3c7; color: #0f172a; font-size: 9px; text-transform: uppercase; text-align: left; }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .center { text-align: center; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="kop">
        <div class="brand">PT MAS &mdash; SUPPLIER BAHAN MAKANAN RUMAH SAKIT</div>
        <div class="addr">Ruko Griya Maharaja AR5 &middot; Bocek - Karangploso - Kabupaten Malang &middot; Hp : +62 81 25 25 5334</div>
    </div>

    <table class="meta">
        <tr>
            <td><strong>Daftar Harga Kontrak:</strong> {{ $customer ? $customer->name . ($customer->nota_code ? ' (' . $customer->nota_code . ')' : '') : 'Seluruh Rumah Sakit' }}</td>
            <td class="num"><strong>Periode:</strong> {{ $period->starts_on }} s.d. {{ $period->ends_on }}</td>
        </tr>
        <tr>
            <td><strong>Update:</strong> {{ $monthLabel ?? $period->starts_on }}</td>
            <td class="num"><strong>Jumlah Item:</strong> {{ count($prices) }} barang</td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th class="center" style="width: 7%;">NO</th>
                <th>Nama barang</th>
                <th style="width: 16%;">Satuan</th>
                <th class="num" style="width: 24%;">{{ $monthLabel ?? 'Harga Jual' }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($prices as $idx => $item)
                <tr>
                    <td class="center">{{ $loop->iteration }}</td>
                    <td>{{ $item['name'] }}</td>
                    <td>{{ $item['unit'] }}</td>
                    <td class="num">Rp {{ number_format((float) $item['price'], 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
