<?php

$dashboard = ['label' => 'Beranda', 'route' => 'dashboard', 'icon' => 'grid'];
$kartuStok = ['label' => 'Kartu Stok', 'route' => ['stock-cards.index'], 'icon' => 'bar'];
$purchaseOrder = ['label' => 'Pembelian Vendor', 'route' => ['purchase-orders.index', 'purchase-orders.create'], 'icon' => 'file'];
$penerimaan = ['label' => 'Pembelian & Penerimaan', 'route' => ['material-receipts.index'], 'icon' => 'inbox'];
$laporan = ['label' => 'Cetak Laporan', 'route' => ['reports.index'], 'icon' => 'printer'];

return [

    // 1. Admin & Pemilik PT MAS — Alur operasional 4 tahap + Inventori + Riwayat Transaksi + Manajemen Akun
    'admin' => [
        ['title' => 'Utama', 'items' => [
            ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'activity'],
        ]],
        ['title' => 'Pesanan & Penagihan RS', 'items' => [
            ['label' => 'Pesanan RS', 'route' => ['order-intakes.index'], 'badgeKey' => 'order-intakes.index', 'icon' => 'inbox'],
            ['label' => 'Belanja & Packing', 'route' => ['shopping-list.index'], 'badgeKey' => 'shopping-list.index', 'icon' => 'cart'],
            ['label' => 'Nota & Invoice', 'route' => ['supply-orders.index'], 'query' => ['tab' => 'nota'], 'badgeKey' => 'supply-orders.nota', 'icon' => 'file'],
            ['label' => 'Harga Jual', 'route' => ['admin.price-periods.index'], 'icon' => 'file'],
            ['label' => 'Katalog Bahan (SKU)', 'route' => ['ingredients.index'], 'icon' => 'package'],
        ]],
        ['title' => 'Inventori', 'collapsible' => true, 'items' => [
            ['label' => 'Beranda Gudang', 'route' => ['gudang.dashboard'], 'badgeKey' => null, 'icon' => 'grid'],
            $penerimaan,
            $kartuStok,
            $purchaseOrder,
            ['label' => 'Pemasok', 'route' => ['suppliers.index'], 'badgeKey' => null, 'icon' => 'truck'],
            $laporan,
        ]],
        ['title' => 'Riwayat & Akun', 'items' => [
            ['label' => 'Riwayat Transaksi', 'route' => ['transaction-history.index'], 'badgeKey' => null, 'icon' => 'clipboard'],
            ['label' => 'Manajemen Akun', 'route' => ['admin.users.index'], 'icon' => 'users'],
        ]],
    ],

    // 2. Gudang & Pengiriman — Operasional Fisik, Timbang Aktual & Retur (Harga Beli & Margin Dikunci)
    'gudang' => [
        ['title' => 'Utama', 'items' => [$dashboard]],
        ['title' => 'Pengiriman RS', 'items' => [
            ['label' => 'Daftar Belanja', 'route' => ['shopping-list.index'], 'badgeKey' => 'shopping-list.index', 'icon' => 'cart'],
            ['label' => 'Antrean Kirim RS', 'route' => ['supply-orders.index'], 'badgeKey' => 'supply-orders.index', 'icon' => 'truck'],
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
