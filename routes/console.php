<?php

use App\Services\PtMas\MonthlyInvoiceService;
use Database\Seeders\PurchasePriceLocalSeeder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('ptmas:generate-monthly-invoice-drafts {period?}', function (MonthlyInvoiceService $invoiceService, ?string $period = null): void {
    $resolvedPeriod = $period ?: now((string) config('app.timezone', 'Asia/Jakarta'))->format('Y-m');
    $count = $invoiceService->generateMonthlyDraftsForAllCustomers($resolvedPeriod);
    $this->info("Draf invoice bulanan diproses untuk {$count} rumah sakit (periode {$resolvedPeriod}).");
})->purpose('Siapkan draf invoice bulanan otomatis untuk seluruh RS aktif dengan nota terealisasi');

Artisan::command('ptmas:clean-local-purchase-prices', function (): void {
    $deleted = PurchasePriceLocalSeeder::cleanup();
    $this->info("Data uji lokal Harga Beli dibersihkan: {$deleted['receipts']} nota, {$deleted['notes']} catatan pasar.");
})->purpose('Bersihkan nota RC-LOCAL-PP-* dan catatan pasar [Seed Lokal]% pada lingkungan local/testing');

Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::command('ptmas:generate-monthly-invoice-drafts')
    ->lastDayOfMonth('23:00')
    ->timezone((string) config('app.timezone', 'Asia/Jakarta'))
    ->withoutOverlapping();

Schedule::command('ptmas:capture-daily-snapshot')
    ->dailyAt('23:55')
    ->timezone((string) config('app.timezone', 'Asia/Jakarta'))
    ->withoutOverlapping();

Schedule::call(function (): void {
    if (Schema::hasTable('idempotency_keys')) {
        DB::table('idempotency_keys')
            ->where('created_at', '<', now()->subHours(24))
            ->delete();
    }

    $disk = Storage::disk('local');
    if ($disk->exists('exports')) {
        $cutoff = now()->subHours(24)->getTimestamp();
        foreach ($disk->files('exports') as $file) {
            if ($disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
            }
        }
    }
})->name('ptmas:prune-transient-artifacts')->daily()->withoutOverlapping();
