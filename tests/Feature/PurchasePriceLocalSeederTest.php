<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\MarketPriceNote;
use App\Models\MaterialReceipt;
use App\Models\User;
use App\Services\PtMas\MarginAnalyticsService;
use Database\Seeders\PtMasDemoSeeder;
use Database\Seeders\PurchasePriceLocalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PurchasePriceLocalSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_does_not_create_local_purchase_price_fixtures(): void
    {
        $this->seed(PtMasDemoSeeder::class);

        $this->assertSame(
            0,
            MaterialReceipt::query()
                ->where('receipt_number', 'like', PurchasePriceLocalSeeder::RECEIPT_PREFIX.'%')
                ->count()
        );
        $this->assertSame(0, MarketPriceNote::query()->count());
    }

    public function test_local_purchase_price_seeder_is_idempotent_and_preserves_master_prices(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 31, 9, 0, 0, (string) config('app.timezone', 'Asia/Jakarta')));

        $this->seed(PtMasDemoSeeder::class);

        /** @var Ingredient $tempe */
        $tempe = Ingredient::query()->whereRaw('LOWER(name) = ?', ['tempe'])->firstOrFail();
        /** @var Ingredient $ayam */
        $ayam = Ingredient::query()->whereRaw('LOWER(name) = ?', ['ayam dada/paha'])->firstOrFail();
        $initialTempeStd = (string) $tempe->standard_price;
        $initialTempeStock = (string) $tempe->current_stock;

        $this->seed(PurchasePriceLocalSeeder::class);
        $firstReceiptCount = MaterialReceipt::query()
            ->where('receipt_number', 'like', PurchasePriceLocalSeeder::RECEIPT_PREFIX.'%')
            ->count();
        $firstNoteCount = MarketPriceNote::query()->count();

        $this->seed(PurchasePriceLocalSeeder::class);

        $this->assertSame(17, $firstReceiptCount);
        $this->assertSame(
            $firstReceiptCount,
            MaterialReceipt::query()
                ->where('receipt_number', 'like', PurchasePriceLocalSeeder::RECEIPT_PREFIX.'%')
                ->count()
        );
        $this->assertSame(6, $firstNoteCount);
        $this->assertSame($firstNoteCount, MarketPriceNote::query()->count());

        $tempe->refresh();
        $this->assertSame($initialTempeStd, (string) $tempe->standard_price);
        $this->assertSame($initialTempeStock, (string) $tempe->current_stock);

        $today = now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString();
        $start30d = now((string) config('app.timezone', 'Asia/Jakarta'))->subDays(29)->toDateString();
        $analytics = app(MarginAnalyticsService::class);

        $tempeRef = $analytics->purchasePriceReferenceForPreviousMonth($today, [$tempe->id], $start30d, $today);
        $tempeItem = $tempeRef['items'][0];
        $this->assertGreaterThanOrEqual(10, count($tempeItem['daily_trend']));
        $this->assertNotEmpty($tempeItem['multi_price_dates']);
        $this->assertCount(3, $tempeItem['market_notes']);

        $ayamPrevMonth = $analytics->purchasePriceReferenceForPreviousMonth($today, [$ayam->id]);
        $this->assertSame(38875.0, (float) $ayamPrevMonth['items'][0]['weighted_avg_buy_price']);
    }

    public function test_local_purchase_price_seeder_requires_demo_prerequisites(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('PtMasDemoSeeder');

        $this->seed(PurchasePriceLocalSeeder::class);
    }

    public function test_local_purchase_price_seeder_is_idempotent_across_different_days_and_preserves_user_notes(): void
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $this->travelTo(Carbon::create(2026, 12, 30, 9, 0, 0, $tz));
        $this->seed(PtMasDemoSeeder::class);
        $this->seed(PurchasePriceLocalSeeder::class);

        $owner = User::query()->where('email', 'admin@ptmas.test')->firstOrFail();
        $tempe = Ingredient::query()->whereRaw('LOWER(name) = ?', ['tempe'])->firstOrFail();
        $userNote = MarketPriceNote::query()->create([
            'ingredient_id' => $tempe->id,
            'unit' => strtolower(trim((string) $tempe->unit)),
            'date' => '2026-12-25',
            'price' => 14100.00,
            'reason' => 'Catatan manual nyata',
            'previous_id' => null,
            'initial_slot' => 1,
            'changed_by' => $owner->id,
            'recorded_at' => now(),
        ]);

        $this->travelTo(Carbon::create(2026, 12, 31, 9, 0, 0, $tz));
        $this->seed(PurchasePriceLocalSeeder::class);

        $this->assertSame(
            17,
            MaterialReceipt::query()->where('receipt_number', 'like', PurchasePriceLocalSeeder::RECEIPT_PREFIX.'%')->count(),
        );
        $this->assertSame(
            6,
            MarketPriceNote::query()->where('reason', 'like', PurchasePriceLocalSeeder::NOTE_MARKER.'%')->count(),
        );
        $this->assertDatabaseHas('market_price_notes', [
            'id' => $userNote->id,
            'reason' => 'Catatan manual nyata',
        ]);
    }

    public function test_local_purchase_price_cleanup_removes_only_local_seed_records_and_blocks_non_local(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 31, 9, 0, 0, (string) config('app.timezone', 'Asia/Jakarta')));
        $this->seed(PtMasDemoSeeder::class);
        $this->seed(PurchasePriceLocalSeeder::class);

        $owner = User::query()->where('email', 'admin@ptmas.test')->firstOrFail();
        $tempe = Ingredient::query()->whereRaw('LOWER(name) = ?', ['tempe'])->firstOrFail();
        $userNote = MarketPriceNote::query()->create([
            'ingredient_id' => $tempe->id,
            'unit' => strtolower(trim((string) $tempe->unit)),
            'date' => '2026-12-24',
            'price' => 14200.00,
            'reason' => 'Catatan manual nyata',
            'previous_id' => null,
            'initial_slot' => 1,
            'changed_by' => $owner->id,
            'recorded_at' => now(),
        ]);
        $demoReceiptCount = MaterialReceipt::query()
            ->where('receipt_number', 'not like', PurchasePriceLocalSeeder::RECEIPT_PREFIX.'%')
            ->count();

        $this->artisan('ptmas:clean-local-purchase-prices')->assertSuccessful();

        $this->assertSame(
            0,
            MaterialReceipt::query()->where('receipt_number', 'like', PurchasePriceLocalSeeder::RECEIPT_PREFIX.'%')->count(),
        );
        $this->assertSame(
            0,
            MarketPriceNote::query()->where('reason', 'like', PurchasePriceLocalSeeder::NOTE_MARKER.'%')->count(),
        );
        $this->assertSame(
            $demoReceiptCount,
            MaterialReceipt::query()->where('receipt_number', 'not like', PurchasePriceLocalSeeder::RECEIPT_PREFIX.'%')->count(),
        );
        $this->assertDatabaseHas('market_price_notes', [
            'id' => $userNote->id,
            'reason' => 'Catatan manual nyata',
        ]);

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('local atau testing');
            PurchasePriceLocalSeeder::cleanup();
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_local_purchase_price_seeder_refuses_to_run_outside_local_or_testing(): void
    {
        $originalEnv = $this->app['env'];

        foreach (['production', 'staging'] as $env) {
            $this->app['env'] = $env;
            try {
                (new PurchasePriceLocalSeeder)->run();
                $this->fail("PurchasePriceLocalSeeder harus menolak environment {$env}.");
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('local atau testing', $exception->getMessage());
            } finally {
                $this->app['env'] = $originalEnv;
            }
        }
    }
}
