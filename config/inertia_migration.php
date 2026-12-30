<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Daftar Allowlist Route Inertia SPA — PT MAS Supply System
    |--------------------------------------------------------------------------
    */
    'migrated_routes' => [
        // Master Data
        'customers.index',
        'customers.create',
        'customers.show',
        'customers.edit',

        'suppliers.index',
        'suppliers.create',
        'suppliers.show',
        'suppliers.edit',

        'ingredients.index',
        'ingredients.create',
        'ingredients.show',
        'ingredients.edit',

        // Manajemen Akun
        'admin.users.index',
        'admin.users.create',
        'admin.users.edit',
        'admin.account-requests.index',
        'admin.password-resets.index',

        // Pengadaan Vendor & Persediaan Gudang
        'purchase-orders.index',
        'purchase-orders.create',
        'purchase-orders.show',

        'material-receipts.index',
        'material-receipts.create',
        'material-receipts.show',
        'material-receipts.edit',

        'stock-cards.index',
        'stock-adjustments.create',

        // Dashboards & Report Hub
        'dashboard',
        'admin.dashboard',
        'gudang.dashboard',
        'reports.index',

        // Auth & Profile
        'login',
        'password.request',
        'password.reset',
        'account-request.create',
        'two-factor.challenge',
        'verification.notice',
        'password.confirm',
        'profile.edit',

        // PT MAS Supply, Smart Intake, Portal RS, Invoice & Margin
        'admin.purchase-prices.index',
        'admin.price-periods.index',
        'order-intakes.index',
        'order-intakes.review',
        'shopping-list.index',
        'supply-orders.index',
        'supply-orders.show',
        'monthly-invoices.index',
        'monthly-invoices.show',
        'transaction-history.index',
        'admin.analytics',
        'admin.margin.index',
        'portal.dashboard',
        'portal.catalog',
        'portal.orders.index',
        'portal.orders.create',
        'portal.orders.show',
        'portal.intakes.review',
        'portal.invoices.index',
    ],

];
