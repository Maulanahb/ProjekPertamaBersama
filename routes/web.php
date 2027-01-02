<?php

use App\Http\Controllers\Admin\AccountRequestController as AdminAccountRequestController;
use App\Http\Controllers\Admin\OwnerSignatureController;
use App\Http\Controllers\Admin\PasswordResetRequestController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerPortal\PortalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\IngredientController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\MarginDashboardController;
use App\Http\Controllers\MaterialReceiptController;
use App\Http\Controllers\MonthlyInvoiceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderIntakeController;
use App\Http\Controllers\OrderRevisionController;
use App\Http\Controllers\Owner\ReportController;
use App\Http\Controllers\PricePeriodController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\ReceiptAllocationController;
use App\Http\Controllers\ShoppingListController;
use App\Http\Controllers\StockCardController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplyOrderController;
use App\Http\Controllers\TransactionHistoryController;
use App\Services\PtMas\OperationalEvidence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

// Halaman root langsung mengarahkan ke dashboard sesuai role bila login, atau halaman masuk PT MAS
Route::get('/', function (Request $request): RedirectResponse {
    if ($request->user() !== null) {
        return redirect()->route($request->user()->getDashboardRoute());
    }

    return redirect()->route('login');
})->name('welcome');

// Halaman publik penjelasan alur kerja sistem PT. Manggala Areta Solusindo
Route::get('/alur-kerja', function (): Response {
    return Inertia::render('Auth/Workflow');
})->name('workflow.index');

// Redirect generic dashboard ke dashboard sesuai role
Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'active'])
    ->name('dashboard');

// 1. Super Admin (Pemilik) & Admin Operasional PT MAS
Route::middleware(['auth', 'active', 'role:super_admin,admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'admin'])->name('dashboard');

    Route::get('/price-periods', [PricePeriodController::class, 'index'])->name('price-periods.index');
    Route::get('/price-periods/lookup', [PricePeriodController::class, 'lookup'])->name('price-periods.lookup');
    Route::post('/price-periods/import-preview', [PricePeriodController::class, 'importPreview'])->middleware('throttle:30,1')->name('price-periods.import-preview');
    Route::post('/price-periods', [PricePeriodController::class, 'save'])->name('price-periods.save');
    Route::get('/price-periods/{id}/pdf', [PricePeriodController::class, 'pdf'])->whereNumber('id')->name('price-periods.pdf');
    Route::get('/price-periods/{id}/export', [PricePeriodController::class, 'export'])->whereNumber('id')->name('price-periods.export');
});

// 1b. Khusus Super Admin (Pemilik): Manajemen Akun, Publish Kontrak, Margin/Laba BI & Biaya Lain
Route::middleware(['auth', 'active', 'role:super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->withTrashed()->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->withTrashed()->name('users.update');
    Route::patch('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->withTrashed()->name('users.toggle-status');
    Route::delete('/users/{user}/archive', [UserController::class, 'archive'])->withTrashed()->name('users.archive');
    Route::patch('/users/{user}/restore', [UserController::class, 'restore'])->withTrashed()->name('users.restore');
    Route::put('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->withTrashed()->name('users.reset-password');
    Route::patch('/users/{user}/unlink-google', [UserController::class, 'unlinkGoogle'])->withTrashed()->name('users.unlink-google');

    Route::get('/password-resets', [PasswordResetRequestController::class, 'index'])->name('password-resets.index');
    Route::put('/password-resets/{passwordReset}/approve', [PasswordResetRequestController::class, 'approve'])->name('password-resets.approve');
    Route::patch('/password-resets/{passwordReset}/reject', [PasswordResetRequestController::class, 'reject'])->name('password-resets.reject');

    Route::get('/account-requests', [AdminAccountRequestController::class, 'index'])->name('account-requests.index');
    Route::put('/account-requests/{accountRequest}/approve', [AdminAccountRequestController::class, 'approve'])->name('account-requests.approve');
    Route::patch('/account-requests/{accountRequest}/reject', [AdminAccountRequestController::class, 'reject'])->name('account-requests.reject');

    Route::post('/price-periods/{id}/publish', [PricePeriodController::class, 'publish'])->whereNumber('id')->name('price-periods.publish');

    // Dashboard Margin & Profit Bersih Owner + Harga Beli Pasar & Beban Operasional
    Route::get('/analytics', [DashboardController::class, 'admin'])->name('analytics');
    Route::put('/analytics/targets', [MarginDashboardController::class, 'updateTargets'])->name('analytics.targets');
    Route::get('/margin', [MarginDashboardController::class, 'index'])->name('margin.index');
    Route::post('/market-prices', [MarginDashboardController::class, 'updateMarketPrice'])->name('market-prices.update');
    Route::post('/expenses', [MarginDashboardController::class, 'storeExpense'])->name('expenses.store');
    Route::delete('/expenses/{operationalExpense}', [MarginDashboardController::class, 'destroyExpense'])->name('expenses.destroy');

    Route::get('/owner-signature/preset', [OwnerSignatureController::class, 'preset'])->name('owner-signature.preset');
    Route::post('/owner-signature', [OwnerSignatureController::class, 'store'])->name('owner-signature.store');
    Route::delete('/owner-signature', [OwnerSignatureController::class, 'destroy'])->name('owner-signature.destroy');
});

// 1c. Harga Beli Harian & Pembacaan Foto Nota Beli (Super Admin & Gudang; tanpa harga kontrak RS)
Route::middleware(['auth', 'active', 'role:super_admin,gudang'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/purchase-prices', [PricePeriodController::class, 'purchasePrices'])->name('purchase-prices.index');
    Route::get('/price-periods/purchase-reference', [PricePeriodController::class, 'purchaseReference'])->middleware('throttle:60,1')->name('price-periods.purchase-reference');
    Route::post('/price-periods/market-notes', [PricePeriodController::class, 'storeMarketNote'])->middleware('throttle:60,1')->name('price-periods.market-notes.store');
    Route::post('/purchase-prices/interpret-receipt', [PricePeriodController::class, 'interpretReceiptNote'])->middleware('throttle:10,1')->name('purchase-prices.interpret-receipt');
    Route::post('/purchase-prices/save-receipt-notes', [PricePeriodController::class, 'saveReceiptNotes'])->middleware('throttle:30,1')->name('purchase-prices.save-receipt-notes');
});

// 2. Staff Gudang & Pengiriman (khusus Super Admin & Gudang)
Route::middleware(['auth', 'active', 'role:super_admin,gudang'])->prefix('gudang')->name('gudang.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'gudang'])->name('dashboard');
});

// Pencarian server-side ringan untuk dropdown katalog bahan baku & pesanan/nota (khusus internal)
Route::middleware(['auth', 'active', 'role:super_admin,admin,gudang', 'throttle:60,1'])->prefix('lookup')->name('lookup.')->group(function () {
    Route::get('/ingredients', [LookupController::class, 'ingredients'])->name('ingredients');
    Route::get('/orders', [LookupController::class, 'orders'])->name('orders');
});

// Pusat Cetak Laporan (Super Admin, Admin & Gudang; laporan gudang/pengadaan terisolasi per role)
Route::middleware(['auth', 'active', 'role:super_admin,admin,gudang'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('/', [ReportController::class, 'index'])->name('index');
    Route::get('/supply-orders', [ReportController::class, 'supplyOrders'])->name('supply-orders');
});

Route::middleware(['auth', 'active', 'role:super_admin,gudang'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('/inventory', [ReportController::class, 'inventory'])->name('inventory');
    Route::get('/stock-cards', [ReportController::class, 'stockCards'])->name('stock-cards');
    Route::get('/material-receipts', [ReportController::class, 'materialReceipts'])->name('material-receipts');
});

Route::middleware(['auth', 'active', 'role:super_admin'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('/purchase-orders', [ReportController::class, 'purchaseOrders'])->name('purchase-orders');
    Route::get('/suppliers', [ReportController::class, 'suppliers'])->name('suppliers');
});

// Master Katalog Bahan Baku / SKU (Super Admin & Admin kelola; Gudang read-only stok & katalog tanpa harga)
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/ingredients', [IngredientController::class, 'index'])
        ->middleware('role:super_admin,admin,gudang')
        ->name('ingredients.index');

    Route::get('/ingredients/create', [IngredientController::class, 'create'])
        ->middleware('role:super_admin,admin')
        ->name('ingredients.create');
    Route::post('/ingredients', [IngredientController::class, 'store'])
        ->middleware('role:super_admin,admin')
        ->name('ingredients.store');
    Route::get('/ingredients/import/template', [IngredientController::class, 'downloadImportTemplate'])
        ->middleware('role:super_admin,admin')
        ->name('ingredients.import.template');
    Route::post('/ingredients/import', [IngredientController::class, 'import'])
        ->middleware('role:super_admin,admin')
        ->name('ingredients.import');

    Route::get('/ingredients/{ingredient}', [IngredientController::class, 'show'])
        ->middleware('role:super_admin,admin,gudang')
        ->name('ingredients.show');

    Route::middleware('role:super_admin,admin')->group(function () {
        Route::get('/ingredients/{ingredient}/edit', [IngredientController::class, 'edit'])->name('ingredients.edit');
        Route::put('/ingredients/{ingredient}', [IngredientController::class, 'update'])->name('ingredients.update');
        Route::patch('/ingredients/{ingredient}/toggle-status', [IngredientController::class, 'toggleStatus'])->name('ingredients.toggle-status');
        Route::delete('/ingredients/{ingredient}', [IngredientController::class, 'destroy'])->name('ingredients.destroy');
    });
});

// Master Vendor / Pasar Pemasok (Super Admin kelola penuh; Gudang hanya lihat; Admin diblokir)
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/suppliers', [SupplierController::class, 'index'])
        ->middleware('role:super_admin,gudang')
        ->name('suppliers.index');

    Route::get('/suppliers/create', [SupplierController::class, 'create'])
        ->middleware('role:super_admin')
        ->name('suppliers.create');
    Route::post('/suppliers', [SupplierController::class, 'store'])
        ->middleware('role:super_admin')
        ->name('suppliers.store');

    Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])
        ->middleware('role:super_admin,gudang')
        ->name('suppliers.show');

    Route::middleware('role:super_admin')->group(function () {
        Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::patch('/suppliers/{supplier}/toggle-status', [SupplierController::class, 'toggleStatus'])->name('suppliers.toggle-status');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
    });
});

// Master Data Rumah Sakit / Klien (Super Admin & Admin Operasional)
Route::middleware(['auth', 'active', 'role:super_admin,admin'])->group(function () {
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::patch('/customers/{customer}/toggle-status', [CustomerController::class, 'toggleStatus'])->name('customers.toggle-status');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
});

// Purchase Order Pengadaan ke Vendor / Pasar (khusus Super Admin)
Route::middleware(['auth', 'active', 'role:super_admin'])->group(function () {
    Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
    Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
    Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
    Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
    Route::patch('/purchase-orders/{purchaseOrder}/status', [PurchaseOrderController::class, 'updateStatus'])->name('purchase-orders.update-status');
});

// Penerimaan Bahan Baku dari Vendor & Konfirmasi Fisik Gudang (khusus Super Admin & Gudang)
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/material-receipts', [MaterialReceiptController::class, 'index'])
        ->middleware('role:super_admin,gudang')
        ->name('material-receipts.index');
    Route::middleware('role:super_admin,gudang')->group(function (): void {
        Route::post('/material-receipts/vendors', [MaterialReceiptController::class, 'storeVendor'])->middleware('throttle:20,1')->name('material-receipts.vendors.store');
        Route::post('/material-receipts/interpret', [ReceiptAllocationController::class, 'interpret'])->middleware('throttle:10,1')->name('material-receipts.interpret');
        Route::get('/material-receipts/create', [MaterialReceiptController::class, 'create'])
            ->name('material-receipts.create');
        Route::post('/material-receipts', [MaterialReceiptController::class, 'store'])
            ->name('material-receipts.store');
    });
    Route::get('/material-receipts/{materialReceipt}', [MaterialReceiptController::class, 'show'])
        ->middleware('role:super_admin,gudang')
        ->name('material-receipts.show');
    Route::get('/material-receipts/{materialReceipt}/edit', [MaterialReceiptController::class, 'edit'])
        ->middleware('role:super_admin')
        ->name('material-receipts.edit');
    Route::put('/material-receipts/{materialReceipt}', [MaterialReceiptController::class, 'update'])
        ->middleware('role:super_admin')
        ->name('material-receipts.update');
    Route::patch('/material-receipts/{materialReceipt}/cancel', [MaterialReceiptController::class, 'cancel'])
        ->middleware('role:super_admin')
        ->name('material-receipts.cancel');
    Route::post('/material-receipts/{materialReceipt}/confirm', [MaterialReceiptController::class, 'confirm'])
        ->middleware('role:super_admin,gudang')
        ->name('material-receipts.confirm');
    Route::post('/material-receipts/{materialReceipt}/reject', [MaterialReceiptController::class, 'reject'])
        ->middleware('role:super_admin,gudang')
        ->name('material-receipts.reject');
});

// Kartu Mutasi Stok Bahan & Stock Opname Fisik (khusus Super Admin & Gudang)
Route::middleware(['auth', 'active', 'role:super_admin,gudang'])->group(function () {
    Route::get('/stock-cards', [StockCardController::class, 'index'])->name('stock-cards.index');
    Route::get('/stock-adjustments/create', [StockCardController::class, 'createAdjustment'])->name('stock-adjustments.create');
    Route::post('/stock-adjustments', [StockCardController::class, 'storeAdjustment'])->name('stock-adjustments.store');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->middleware('throttle:step-up')->name('profile.destroy');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])->whereUuid('id')->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
});

// Ekspor Data Excel/CSV & PDF (khusus internal Super Admin, Admin & Gudang)
Route::middleware(['auth', 'active', 'role:super_admin,admin,gudang'])->group(function () {
    Route::get('/export/{module}/{format}', [ExportController::class, 'export'])
        ->name('export.data');
});

// =========================================================================
// PT MAS — Multi-Format Order Intake, Supply Orders, Nota & Monthly Invoice
// =========================================================================

// 1. Smart PO Intake Hub (Super Admin & Admin) + Private File Stream (Super Admin, Admin & Customer pemilik)
Route::middleware(['auth', 'active', 'role:super_admin,admin'])->prefix('order-intakes')->name('order-intakes.')->group(function () {
    Route::get('/', [OrderIntakeController::class, 'index'])->name('index');
    Route::post('/', [OrderIntakeController::class, 'store'])->name('store');
    Route::post('/demo-preset', [OrderIntakeController::class, 'demoPreset'])->name('demo-preset');
    Route::get('/{orderIntake}/review', [OrderIntakeController::class, 'review'])->name('review');
    Route::post('/{orderIntake}/draft', [OrderIntakeController::class, 'saveDraft'])->name('draft');
    Route::post('/{orderIntake}/ingredient', [OrderIntakeController::class, 'addIngredient'])
        ->middleware('role:super_admin')
        ->name('ingredient');
    Route::post('/{orderIntake}/gemini', [OrderIntakeController::class, 'fillWithGemini'])->middleware('throttle:10,1')->name('gemini');
    Route::post('/{orderIntake}/approve', [OrderIntakeController::class, 'approve'])->name('approve');
    Route::post('/{orderIntake}/reject', [OrderIntakeController::class, 'reject'])->name('reject');
});

Route::middleware(['auth', 'active', 'role:super_admin,admin,customer'])
    ->get('/order-intakes/{orderIntake}/file', [OrderIntakeController::class, 'file'])
    ->name('order-intakes.file');

// 2. Supply Orders & Nota Pengiriman (Super Admin, Admin & Gudang fulfillment; Nota PDF juga diakses Customer pemilik)

Route::middleware(['auth', 'active', 'role:super_admin,admin,customer'])->post('/supply-orders/{supplyOrder}/revisions', [OrderRevisionController::class, 'store'])->name('revisions.store');
Route::middleware(['auth', 'active', 'role:super_admin,admin'])->prefix('supply-orders/{supplyOrder}/revisions')->group(function (): void {
    Route::post('/interpret', [OrderRevisionController::class, 'interpret'])->middleware('throttle:10,1')->name('revisions.interpret');
    Route::post('/{revision}/{decision}', [OrderRevisionController::class, 'decide'])->whereNumber('revision')->whereIn('decision', ['approve', 'reject'])->name('revisions.decide');
});

Route::middleware(['auth', 'active', 'role:super_admin,gudang'])->group(function (): void {
    Route::get('/operational-evidence/{id}', [OperationalEvidence::class, 'download'])->whereNumber('id')->name('operational-evidence.download');
    Route::get('/shopping-list', [ShoppingListController::class, 'index'])->name('shopping-list.index');
    Route::post('/shopping-list/{supplyOrder}/reserve', [ShoppingListController::class, 'reserve'])->name('shopping-list.reserve');
    Route::post('/shopping-list/{supplyOrder}/complete-packing', [ShoppingListController::class, 'completePacking'])->name('shopping-list.complete-packing');
});

Route::middleware(['auth', 'active', 'role:super_admin'])->group(function (): void {
    Route::post('/shopping-list/selection', [ShoppingListController::class, 'selection'])->name('shopping-list.selection');
    Route::post('/shopping-list/allocate', [ReceiptAllocationController::class, 'store'])->name('shopping-list.allocate');
});

Route::middleware(['auth', 'active', 'role:super_admin'])
    ->get('/transaction-history', [TransactionHistoryController::class, 'index'])
    ->name('transaction-history.index');

Route::middleware(['auth', 'active', 'role:super_admin,admin'])->post('/supply-orders/{supplyOrder}/cancel', [SupplyOrderController::class, 'cancel'])->name('supply-orders.cancel');

Route::middleware(['auth', 'active', 'role:super_admin,admin,gudang'])->prefix('supply-orders')->name('supply-orders.')->group(function () {

    Route::get('/', [SupplyOrderController::class, 'index'])->name('index');
    Route::get('/{supplyOrder}', [SupplyOrderController::class, 'show'])->name('show');
    Route::post('/{supplyOrder}/fulfill', [SupplyOrderController::class, 'fulfill'])
        ->middleware('role:super_admin,gudang')
        ->name('fulfill');
});

Route::middleware(['auth', 'active', 'role:super_admin,admin'])->group(function () {
    Route::post('/supply-orders/{supplyOrder}/confirm', [SupplyOrderController::class, 'confirm'])
        ->name('supply-orders.confirm');
    Route::patch('/supply-orders/{supplyOrder}/billing-dispute', [SupplyOrderController::class, 'updateBillingDispute'])
        ->name('supply-orders.billing-dispute');
});

Route::middleware(['auth', 'active', 'role:customer'])
    ->get('/supply-orders/{supplyOrder}/draft-nota-pdf', [SupplyOrderController::class, 'notaPdf'])
    ->name('supply-orders.draft-nota-pdf');

Route::middleware(['auth', 'active', 'role:super_admin,admin,gudang,customer'])
    ->get('/supply-orders/{supplyOrder}/nota-pdf', [SupplyOrderController::class, 'notaPdf'])
    ->name('supply-orders.nota-pdf');

Route::middleware(['auth', 'active', 'role:super_admin,admin,gudang,customer'])
    ->get('/supply-orders/{supplyOrder}/nota-print', [SupplyOrderController::class, 'notaPrint'])
    ->name('supply-orders.nota-print');

// 3. Monthly Invoices (Rekap Bulanan Anti-Duplikat — Super Admin & Admin kelola; verifikasi lunas khusus Super Admin; Customer pemilik unduh PDF final)
Route::middleware(['auth', 'active', 'role:super_admin,admin'])->prefix('monthly-invoices')->name('monthly-invoices.')->group(function () {
    Route::get('/', [MonthlyInvoiceController::class, 'index'])->name('index');
    Route::post('/generate', [MonthlyInvoiceController::class, 'generate'])->name('generate');
    Route::get('/export/invoice/pdf', [MonthlyInvoiceController::class, 'exportPeriodInvoicePdf'])->name('export.invoice-pdf');
    Route::get('/export/invoice/print', [MonthlyInvoiceController::class, 'exportPeriodInvoicePrint'])->name('export.invoice-print');
    Route::get('/export/invoice/xlsx', [MonthlyInvoiceController::class, 'exportPeriodInvoiceXlsx'])->name('export.invoice-xlsx');
    Route::get('/export/po-recap/pdf', [MonthlyInvoiceController::class, 'exportPeriodPoRecapPdf'])->name('export.po-recap-pdf');
    Route::get('/export/po-recap/xlsx', [MonthlyInvoiceController::class, 'exportPeriodPoRecapXlsx'])->name('export.po-recap-xlsx');
    Route::get('/{monthlyInvoice}', [MonthlyInvoiceController::class, 'show'])->name('show');
    Route::get('/{monthlyInvoice}/xlsx', [MonthlyInvoiceController::class, 'xlsx'])->name('xlsx');
    Route::post('/{monthlyInvoice}/refresh-draft', [MonthlyInvoiceController::class, 'refreshDraft'])->name('refresh-draft');
    Route::delete('/{monthlyInvoice}/draft', [MonthlyInvoiceController::class, 'discardDraft'])->name('discard-draft');
    Route::post('/{monthlyInvoice}/issue', [MonthlyInvoiceController::class, 'issue'])->name('issue');
    Route::post('/{monthlyInvoice}/mark-sent', [MonthlyInvoiceController::class, 'markSent'])->name('mark-sent');
    Route::post('/{monthlyInvoice}/corrections', [MonthlyInvoiceController::class, 'storeCorrection'])->name('corrections.store');
    Route::post('/{monthlyInvoice}/payment-proof', [MonthlyInvoiceController::class, 'uploadPaymentProof'])->name('payment-proof.upload');
    Route::get('/{monthlyInvoice}/payment-proof', [MonthlyInvoiceController::class, 'paymentProof'])->name('payment-proof');
});

Route::middleware(['auth', 'active', 'role:super_admin'])
    ->post('/monthly-invoices/{monthlyInvoice}/mark-paid', [MonthlyInvoiceController::class, 'markPaid'])
    ->name('monthly-invoices.mark-paid');

Route::middleware(['auth', 'active', 'role:super_admin,admin,customer'])
    ->get('/monthly-invoices/{monthlyInvoice}/pdf', [MonthlyInvoiceController::class, 'pdf'])
    ->name('monthly-invoices.pdf');

Route::middleware(['auth', 'active', 'role:super_admin,admin,customer'])
    ->get('/monthly-invoices/{monthlyInvoice}/print', [MonthlyInvoiceController::class, 'printView'])
    ->name('monthly-invoices.print');

// 4. Portal Web Customer Rumah Sakit (Isolasi ketat berbasis user.customer_id)
Route::middleware(['auth', 'active', 'role:customer'])->prefix('portal')->name('portal.')->group(function () {
    Route::get('/dashboard', [PortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/catalog', [PortalController::class, 'catalog'])->name('catalog');
    Route::get('/orders', [PortalController::class, 'ordersIndex'])->name('orders.index');
    Route::get('/orders/lookup', [PortalController::class, 'lookupOrders'])->middleware('throttle:60,1')->name('orders.lookup');
    Route::get('/orders/create', [PortalController::class, 'createOrder'])->name('orders.create');
    Route::get('/orders/intake-prices', [PortalController::class, 'intakePrices'])->name('orders.intake-prices');
    Route::post('/orders/intake', [PortalController::class, 'storeIntakeOrder'])->name('orders.store-intake');
    Route::get('/intakes/{orderIntake}/review', [PortalController::class, 'reviewIntake'])->name('intakes.review');
    Route::patch('/intakes/{orderIntake}/draft', [PortalController::class, 'saveIntakeDraft'])->middleware('throttle:60,1')->name('intakes.save-draft');
    Route::post('/intakes/{orderIntake}/submit', [PortalController::class, 'submitIntake'])->name('intakes.submit');
    Route::delete('/intakes/{orderIntake}', [PortalController::class, 'destroyIntake'])->name('intakes.destroy');
    Route::get('/orders/{supplyOrder}', [PortalController::class, 'showOrder'])->name('orders.show');
    Route::get('/invoices', [PortalController::class, 'invoicesIndex'])->name('invoices.index');
});

require __DIR__.'/auth.php';
