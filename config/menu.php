<?php

$dashboard = ['label' => 'Beranda', 'route' => 'dashboard', 'icon' => 'grid'];
$kartuStok = ['label' => 'Kartu Stok', 'route' => ['stock-cards.index'], 'icon' => 'bar'];
$purchaseOrder = ['label' => 'Pembelian Vendor', 'route' => ['purchase-orders.index', 'purchase-orders.create'], 'icon' => 'file'];
$penerimaan = ['label' => 'Pembelian & Penerimaan', 'route' => ['material-receipts.index'], 'icon' => 'inbox'];
$laporan = ['label' => 'Cetak Laporan', 'route' => ['reports.index'], 'icon' => 'printer'];

return [

    // 1. Admin & Pemilik PT MAS — Pusat Kendali, Margin, Intake PO, Harga Jual, Nota & Invoice
    'admin' => [
        ['title' => 'Utama', 'items' => [
            ['label' => 'Beranda & Margin', 'route' => 'dashboard', 'icon' => 'activity'],
        ]],
        ['title' => 'Pesanan & Penagihan RS', 'items' => [
            ['label' => 'PO Masuk', 'route' => ['order-intakes.index'], 'icon' => 'inbox'],
            ['label' => 'Belanja', 'route' => ['shopping-list.index'], 'icon' => 'cart'],
            ['label' => 'Timbang', 'route' => ['supply-orders.index'], 'query' => ['tab' => 'timbang'], 'badgeKey' => 'supply-orders.index', 'icon' => 'package'],
            ['label' => 'Nota', 'route' => ['supply-orders.index'], 'query' => ['tab' => 'nota'], 'badgeKey' => null, 'icon' => 'file'],
            ['label' => 'Invoice', 'route' => ['monthly-invoices.index'], 'icon' => 'clipboard'],
        ]],
        ['title' => 'Master Data', 'items' => [
            ['label' => 'Harga Jual', 'route' => ['admin.price-periods.index'], 'icon' => 'file'],
            ['label' => 'Katalog Bahan (SKU)', 'route' => ['ingredients.index'], 'icon' => 'package'],
            ['label' => 'Rumah Sakit (Klien)', 'route' => ['customers.index'], 'icon' => 'user'],
            ['label' => 'Vendor / Pasar', 'route' => ['suppliers.index'], 'icon' => 'truck'],
        ]],
        ['title' => 'Pengadaan & Stok', 'items' => [$purchaseOrder, $penerimaan, $kartuStok]],
        ['title' => 'Pengguna & Laporan', 'items' => [
            ['label' => 'Kelola Akun', 'route' => ['admin.users.index'], 'icon' => 'users'],
            $laporan,
        ]],
    ],

    // 2. Gudang & Pengiriman — Operasional Fisik, Timbang Aktual & Retur (Harga Beli & Margin Dikunci)
    'gudang' => [
        ['title' => 'Utama', 'items' => [$dashboard]],
        ['title' => 'Pengiriman RS', 'items' => [
            ['label' => 'Daftar Belanja', 'route' => ['shopping-list.index'], 'icon' => 'cart'],
            ['label' => 'Antrean Kirim RS', 'route' => ['supply-orders.index'], 'icon' => 'truck'],
        ]],
        ['title' => 'Persediaan', 'items' => [
            ['label' => 'Stok Bahan Baku', 'route' => ['ingredients.index'], 'icon' => 'package'],
            $kartuStok,
            $penerimaan,
        ]],
        ['title' => 'Laporan', 'items' => [$laporan]],
    ],

    // 3. Customer (Portal Rumah Sakit — Isolasi Data per customer_id)
    'customer' => [
        ['title' => 'Portal Rumah Sakit', 'items' => [
            ['label' => 'Ringkasan RS', 'route' => ['portal.dashboard'], 'icon' => 'grid'],
            ['label' => 'Kirim Pesanan', 'route' => ['portal.orders.create'], 'icon' => 'cart'],
            ['label' => 'Riwayat & Nota', 'route' => ['portal.orders.index'], 'icon' => 'file'],
            ['label' => 'Daftar Harga Jual', 'route' => ['portal.catalog'], 'icon' => 'package'],
            ['label' => 'Invoice Bulanan', 'route' => ['portal.invoices.index'], 'icon' => 'clipboard'],
        ]],
    ],

];
