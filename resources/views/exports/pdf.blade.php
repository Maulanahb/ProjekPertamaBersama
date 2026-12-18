<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            margin: 18px 20px;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10px;
            color: #1e293b;
            line-height: 1.4;
        }
        .header {
            border-bottom: 2px solid #1d4ed8;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .brand {
            font-size: 11px;
            font-weight: bold;
            color: #1d4ed8;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        h1 {
            font-size: 16px;
            margin: 4px 0 4px 0;
            color: #0f172a;
        }
        .meta {
            font-size: 9px;
            color: #475569;
            margin: 0;
        }
        .summary {
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            padding: 6px 10px;
            margin-bottom: 10px;
            font-size: 9.5px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }
        th, td {
            border: 1px solid #cbd5e1;
            padding: 5px 6px;
            text-align: left;
            vertical-align: top;
            word-wrap: break-word;
        }
        th {
            background: #e2e8f0;
            font-weight: bold;
            color: #0f172a;
            font-size: 9.5px;
        }
        tbody tr:nth-child(even) {
            background: #f8fafc;
        }
        .empty {
            text-align: center;
            color: #64748b;
            padding: 16px;
        }
        .footer {
            margin-top: 12px;
            font-size: 8.5px;
            color: #64748b;
            text-align: right;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">PT MAS Supply &mdash; Supplier Bahan Makanan Rumah Sakit</div>
        <h1>{{ $title }}</h1>
        <p class="meta">
            Dicetak pada: {{ $printedAt->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
            @if ($user)
                &middot; Oleh: {{ $user->name }}
            @endif
        </p>
    </div>

    <div class="summary">
        Total data sesuai filter: <strong>{{ number_format($totalCount, 0, ',', '.') }}</strong> baris.
        @if ($totalCount > $displayedCount)
            Menampilkan <strong>{{ $displayedCount }}</strong> data terbaru agar dokumen PDF tetap ringan dan cepat diunduh (gunakan ekspor CSV/Excel untuk keseluruhan data).
        @else
            Menampilkan seluruh <strong>{{ $displayedCount }}</strong> data.
        @endif
    </div>

    <table>
        <thead>
            <tr>
                @foreach ($headers as $header)
                    <th>{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $cell)
                        @php $isRupiah = is_string($cell) && str_starts_with(trim($cell), 'Rp'); @endphp
                        <td @if($isRupiah) style="text-align: right; white-space: nowrap;" @endif>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ max(1, count($headers)) }}" class="empty">Tidak ada data yang sesuai dengan filter.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        PT MAS Supply &middot; Dokumen PDF dibuat otomatis oleh sistem
    </div>
</body>
</html>
