<?php

$dashboard = ['label' => 'Beranda', 'route' => 'dashboard', 'icon' => 'grid'];
$laporan = ['label' => 'Cetak Laporan', 'route' => ['reports.index'], 'icon' => 'printer'];

return [

    // 1. Super Admin (Pemilik PT MAS) — Operasional terpadu (RS + Gudang dipisah garis tipis), akses penuh Margin BI & Akun
    'super_admin' => [
        ['title' => 'Utama', 'items' => [
            ['label' => 'Beranda & Margin', 'route' => 'dashboard', 'icon' => 'activity'],
        ]],
        ['title' => 'Operasional', 'items' => [
            ['label' => 'Pesanan RS', 'route' => ['order-intakes.index'], 'badgeKey' => 'order-intakes.index', 'icon' => 'inbox'],
            ['label' => 'Belanja & Packing', 'route' => ['shopping-list.index'], 'badgeKey' => 'shopping-list.index', 'icon' => 'cart'],
            ['label' => 'Riwayat Transaksi', 'route' => ['transaction-history.index'], 'badgeKey' => null, 'icon' => 'clipboard'],
            ['label' => 'Harga Beli', 'route' => ['admin.purchase-prices.index'], 'icon' => 'book', 'dividerBefore' => true],
            ['label' => 'Harga Jual', 'route' => ['admin.price-periods.index'], 'icon' => 'file'],
            ['label' => 'Katalog Bahan (SKU)', 'route' => ['ingredients.index'], 'icon' => 'package'],
            ['label' => 'Persediaan', 'route' => ['stock-cards.index'], 'badgeKey' => 'persediaan.index', 'icon' => 'bar'],
        ]],
        ['title' => 'Master Data', 'items' => [
            ['label' => 'Manajemen Akun', 'route' => ['admin.users.index'], 'icon' => 'users'],
            $laporan,
        ]],
    ],

    // 2. Admin Operasional PT MAS — Fokus Alur RS: Pesanan RS, Nota & Invoice, Harga Jual, Katalog, Rumah Sakit (Tanpa Gudang, Pengadaan, Laba & Manajemen Akun)
    'admin' => [
        ['title' => 'Utama', 'items' => [
            ['label' => 'Beranda Operasional', 'route' => 'dashboard', 'icon' => 'activity'],
        ]],
        ['title' => 'Operasional', 'items' => [
            ['label' => 'Pesanan RS', 'route' => ['order-intakes.index'], 'badgeKey' => 'order-intakes.index', 'icon' => 'inbox'],
            ['label' => 'Nota & Invoice', 'route' => ['supply-orders.index'], 'query' => ['tab' => 'nota'], 'badgeKey' => 'monthly-invoices.index', 'icon' => 'file'],
            ['label' => 'Harga Jual', 'route' => ['admin.price-periods.index'], 'icon' => 'clipboard', 'dividerBefore' => true],
            ['label' => 'Katalog Bahan (SKU)', 'route' => ['ingredients.index'], 'icon' => 'package'],
        ]],
        ['title' => 'Master Data', 'items' => [
            ['label' => 'Rumah Sakit', 'route' => ['customers.index'], 'icon' => 'users'],
            $laporan,
        ]],
    ],

    // 3. Gudang & Pengiriman — Belanja & Packing (Pesanan RS + Untuk Persediaan + Surat Jalan Hari Ini), Persediaan (3 Tab), bebas harga jual/kontrak/margin
    'gudang' => [
        ['title' => 'Utama', 'items' => [$dashboard]],
        ['title' => 'Operasional', 'items' => [
            ['label' => 'Belanja & Packing', 'route' => ['shopping-list.index'], 'badgeKey' => 'shopping-list.index', 'icon' => 'cart'],
            ['label' => 'Persediaan', 'route' => ['ingredients.index'], 'badgeKey' => 'persediaan.index', 'icon' => 'package'],
        ]],
        ['title' => 'Laporan', 'items' => [$laporan]],
    ],

    // 4. Customer (Portal Rumah Sakit — Isolasi Data per customer_id)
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
