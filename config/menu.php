<?php

$dashboard = ['label' => 'Beranda', 'route' => 'dashboard', 'icon' => 'grid'];
$kartuStok = ['label' => 'Kartu Stok', 'route' => ['stock-cards.index'], 'icon' => 'bar'];
$purchaseOrder = ['label' => 'Pembelian Vendor', 'route' => ['purchase-orders.index', 'purchase-orders.create'], 'icon' => 'file'];
$penerimaan = ['label' => 'Pembelian & Penerimaan', 'route' => ['material-receipts.index'], 'icon' => 'inbox'];
$laporan = ['label' => 'Cetak Laporan', 'route' => ['reports.index'], 'icon' => 'printer'];

return [

    // 1. Admin & Pemilik PT MAS — Seluruh grup berjudul seragam dropdown; alur utama terbuka default, grup sekunder tertutup kecuali aktif
    'admin' => [
        ['title' => 'Utama', 'collapsible' => true, 'defaultOpen' => true, 'items' => [
            ['label' => 'Beranda & Margin', 'route' => 'dashboard', 'icon' => 'activity'],
            ['label' => 'Beranda Gudang', 'route' => ['gudang.dashboard'], 'badgeKey' => null, 'icon' => 'grid'],
        ]],
        ['title' => 'Pesanan RS', 'collapsible' => true, 'defaultOpen' => true, 'items' => [
            ['label' => 'PO Masuk', 'route' => ['order-intakes.index'], 'badgeKey' => 'order-intakes.index', 'icon' => 'inbox'],
            ['label' => 'Daftar Belanja', 'route' => ['shopping-list.index'], 'badgeKey' => 'shopping-list.index', 'icon' => 'cart'],
        ]],
        ['title' => 'Gudang & Pengadaan', 'collapsible' => true, 'defaultOpen' => true, 'items' => [
            $purchaseOrder,
            $penerimaan,
            $kartuStok,
            ['label' => 'Pemasok', 'route' => ['suppliers.index'], 'badgeKey' => null, 'icon' => 'truck'],
        ]],
        ['title' => 'Pengiriman & Penagihan', 'collapsible' => true, 'defaultOpen' => true, 'items' => [
            ['label' => 'Antrean Timbang', 'route' => ['supply-orders.index'], 'query' => ['tab' => 'timbang'], 'badgeKey' => 'supply-orders.index', 'icon' => 'package'],
            ['label' => 'Nota Harian', 'route' => ['supply-orders.index'], 'query' => ['tab' => 'nota'], 'badgeKey' => 'supply-orders.nota', 'icon' => 'file'],
            ['label' => 'Invoice', 'route' => ['monthly-invoices.index'], 'badgeKey' => 'monthly-invoices.index', 'icon' => 'clipboard'],
        ]],
        ['title' => 'Master Data', 'collapsible' => true, 'defaultOpen' => false, 'items' => [
            ['label' => 'Rumah Sakit (Klien)', 'route' => ['customers.index'], 'icon' => 'user'],
            ['label' => 'Katalog Bahan (SKU)', 'route' => ['ingredients.index'], 'icon' => 'package'],
            ['label' => 'Harga Jual', 'route' => ['admin.price-periods.index'], 'icon' => 'file'],
        ]],
        ['title' => 'Akun & Laporan', 'collapsible' => true, 'defaultOpen' => false, 'items' => [
            ['label' => 'Kelola Akun', 'route' => ['admin.users.index'], 'icon' => 'users'],
            ['label' => 'Pengajuan Akun', 'route' => ['admin.account-requests.index'], 'icon' => 'user-plus'],
            ['label' => 'Reset Kata Sandi', 'route' => ['admin.password-resets.index'], 'icon' => 'key'],
            $laporan,
        ]],
    ],

    // 2. Gudang & Pengiriman — Operasional Fisik, Timbang Aktual & Retur (Harga Beli & Margin Dikunci)
    'gudang' => [
        ['title' => 'Utama', 'collapsible' => true, 'defaultOpen' => true, 'items' => [$dashboard]],
        ['title' => 'Operasional Gudang', 'collapsible' => true, 'defaultOpen' => true, 'items' => [
            ['label' => 'Daftar Belanja', 'route' => ['shopping-list.index'], 'badgeKey' => 'shopping-list.index', 'icon' => 'cart'],
            $penerimaan,
            $kartuStok,
            ['label' => 'Stok Bahan Baku', 'route' => ['ingredients.index'], 'icon' => 'package'],
            ['label' => 'Antrean Timbang', 'route' => ['supply-orders.index'], 'query' => ['tab' => 'timbang'], 'badgeKey' => 'supply-orders.index', 'icon' => 'truck'],
        ]],
        ['title' => 'Laporan', 'collapsible' => true, 'defaultOpen' => false, 'items' => [$laporan]],
    ],

    // 3. Customer (Portal Rumah Sakit — Isolasi Data per customer_id)
    'customer' => [
        ['title' => 'Portal Rumah Sakit', 'collapsible' => true, 'defaultOpen' => true, 'items' => [
            ['label' => 'Ringkasan RS', 'route' => ['portal.dashboard'], 'icon' => 'grid'],
            ['label' => 'Daftar Harga Jual', 'route' => ['portal.catalog'], 'icon' => 'package'],
            ['label' => 'Kirim Pesanan', 'route' => ['portal.orders.create'], 'icon' => 'cart'],
            ['label' => 'Riwayat & Nota', 'route' => ['portal.orders.index'], 'icon' => 'file'],
            ['label' => 'Invoice Bulanan', 'route' => ['portal.invoices.index'], 'icon' => 'clipboard'],
        ]],
    ],

];
