<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class KitchenWorksheetSignatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_kitchen_worksheet_contains_manual_signature_inputs(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Produksi,
            'name' => 'Budi Staf Dapur',
        ]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-TEST-SIG-001',
            'plan_date' => '2026-10-20',
            'production_date' => '2026-10-21',
            'status' => ProductionPlanStatus::Scheduled,
            'created_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->get(route('production-plans.ingredients', $plan));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Ingredients')
                ->where('defaultSignatures.timDapur', 'Budi Staf Dapur')
                ->has('defaultSignatures.staffGudang')
                ->has('defaultSignatures.kepalaProduksi')
            );

        $ingredientsTsx = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/ProductionPlans/Ingredients.tsx')));
        $this->assertStringContainsString('Disiapkan Oleh (Staff Gudang):', (string) $ingredientsTsx);
        $this->assertStringContainsString('Diterima Oleh (Tim Dapur):', (string) $ingredientsTsx);
        $this->assertStringContainsString('Disetujui (Kepala Produksi / Ahli Gizi):', (string) $ingredientsTsx);
        $this->assertStringContainsString('placeholder="Nama Staff Gudang"', (string) $ingredientsTsx);
        $this->assertStringContainsString('placeholder="Nama Tim Dapur"', (string) $ingredientsTsx);
        $this->assertStringContainsString('placeholder="Nama Kepala Produksi"', (string) $ingredientsTsx);
    }
}
