<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><title>Penawaran harga PT MAS</title>
<style>
body { font: 11px DejaVu Sans, sans-serif; color: #183746 }
table { width: 100%; border-collapse: collapse }
th,td { padding: 6px; text-align: left; border-bottom: 1px solid #ccdada }
th { background: #e2f4ed }
tr { page-break-inside: avoid }
</style></head>
<body>
<h1>PT MAS · Penawaran harga</h1>
<p>Berlaku {{ $period->starts_on }} sampai {{ $period->ends_on }} untuk seluruh rumah sakit.</p>
<table>
<thead><tr><th>Kode</th><th>Barang</th><th>Satuan</th><th>Harga jual</th></tr></thead>
<tbody>
@foreach ($prices as $id => $item)
    <tr><td>#{{ $id }}</td><td>{{ $item['name'] }}</td><td>{{ $item['unit'] }}</td>
    <td>Rp {{ number_format($item['price'], 2, ',', '.') }}</td></tr>
@endforeach
</tbody></table>
</body></html>
