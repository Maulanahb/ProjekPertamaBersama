<?php

namespace Tests\Feature;

use App\Models\OrderIntake;
use Database\Seeders\PtMasDemoSeeder;
use Database\Seeders\PtMasE2eSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PtMasE2eSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_does_not_create_r4_02_e2e_fixtures(): void
    {
        $this->seed(PtMasDemoSeeder::class);

        $this->assertSame(
            0,
            OrderIntake::query()
                ->where('external_po_number', 'like', PtMasE2eSeeder::R4_02_PREFIX.'%')
                ->count()
        );
    }

    public function test_e2e_seeder_creates_51_needs_review_intakes_idempotently(): void
    {
        $this->seed(PtMasDemoSeeder::class);
        $baseCount = OrderIntake::query()->count();

        $this->seed(PtMasE2eSeeder::class);
        $this->seed(PtMasE2eSeeder::class);

        $fixtures = OrderIntake::query()
            ->where('external_po_number', 'like', PtMasE2eSeeder::R4_02_PREFIX.'%')
            ->orderBy('external_po_number')
            ->get();

        $this->assertCount(51, $fixtures);
        $this->assertSame($baseCount + 51, OrderIntake::query()->count());
        $this->assertTrue($fixtures->every(static fn (OrderIntake $intake): bool => $intake->status === 'needs_review' && $intake->reviewVersion() === 1));
        $this->assertTrue($fixtures->contains('external_po_number', 'TEST-R4-02-PO-001'));
        $this->assertTrue($fixtures->contains('external_po_number', 'TEST-R4-02-PO-007'));
        $this->assertTrue($fixtures->contains('external_po_number', 'TEST-R4-02-PO-051'));
    }

    public function test_e2e_seeder_requires_demo_prerequisites(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('PtMasDemoSeeder');

        $this->seed(PtMasE2eSeeder::class);
    }

    public function test_e2e_seeder_refuses_to_run_outside_local_or_testing(): void
    {
        $originalEnv = $this->app['env'];

        foreach (['production', 'staging'] as $env) {
            $this->app['env'] = $env;
            try {
                (new PtMasE2eSeeder)->run();
                $this->fail("PtMasE2eSeeder harus menolak environment {$env}.");
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('local atau testing', $exception->getMessage());
            } finally {
                $this->app['env'] = $originalEnv;
            }
        }
    }
}
