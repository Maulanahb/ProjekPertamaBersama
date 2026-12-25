<?php

$dashboard = ['label' => 'Beranda', 'route' => 'dashboard', 'icon' => 'grid'];
$kartuStok = ['label' => 'Kartu Stok', 'route' => ['stock-cards.index'], 'icon' => 'bar'];
$purchaseOrder = ['label' => 'Pembelian Vendor', 'route' => ['purchase-orders.index', 'purchase-orders.create'], 'icon' => 'file'];
$penerimaan = ['label' => 'Pembelian & Penerimaan', 'route' => ['material-receipts.index'], 'icon' => 'inbox'];
$laporan = ['label' => 'Cetak Laporan', 'route' => ['reports.index'], 'icon' => 'printer'];

return [

    // 1. Admin & Pemilik PT MAS — 5 tahap utama + kelompok Gudang & Pengadaan yang dapat dibuka dari akun yang sama
    'admin' => [
        ['title' => 'Utama', 'items' => [
            ['label' => 'Beranda & Margin', 'route' => 'dashboard', 'icon' => 'activity'],
        ]],
        ['title' => 'Pesanan & Penagihan RS', 'items' => [
            ['label' => 'PO Masuk', 'route' => ['order-intakes.index'], 'badgeKey' => 'order-intakes.index', 'icon' => 'inbox'],
            ['label' => 'Belanja', 'route' => ['shopping-list.index'], 'badgeKey' => 'shopping-list.index', 'icon' => 'cart'],
            ['label' => 'Timbang', 'route' => ['supply-orders.index'], 'query' => ['tab' => 'timbang'], 'badgeKey' => 'supply-orders.index', 'icon' => 'package'],
            ['label' => 'Nota Harian', 'route' => ['supply-orders.index'], 'query' => ['tab' => 'nota'], 'badgeKey' => 'supply-orders.nota', 'icon' => 'file'],
            ['label' => 'Invoice', 'route' => ['monthly-invoices.index'], 'badgeKey' => 'monthly-invoices.index', 'icon' => 'clipboard'],
        ]],
        ['title' => 'Gudang & Pengadaan', 'collapsible' => true, 'items' => [
            ['label' => 'Beranda Gudang', 'route' => ['gudang.dashboard'], 'badgeKey' => null, 'icon' => 'grid'],
            $penerimaan,
            $kartuStok,
            $purchaseOrder,
            ['label' => 'Pemasok', 'route' => ['suppliers.index'], 'badgeKey' => null, 'icon' => 'truck'],
        ]],
        ['title' => 'Master Data', 'items' => [
            ['label' => 'Harga Jual', 'route' => ['admin.price-periods.index'], 'icon' => 'file'],
            ['label' => 'Katalog Bahan (SKU)', 'route' => ['ingredients.index'], 'icon' => 'package'],
            ['label' => 'Rumah Sakit (Klien)', 'route' => ['customers.index'], 'icon' => 'user'],
            ['label' => 'Kelola Akun', 'route' => ['admin.users.index'], 'icon' => 'users'],
            ['label' => 'Pengajuan Akun', 'route' => ['admin.account-requests.index'], 'icon' => 'user-plus'],
            ['label' => 'Reset Kata Sandi', 'route' => ['admin.password-resets.index'], 'icon' => 'key'],
            $laporan,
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
