<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\PricePeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PricePeriodTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_publishes_inclusive_prices_and_conflicting_draft_is_preserved(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $item = Ingredient::create(['name' => 'Ayam', 'category' => 'Hewani', 'unit' => 'kg', 'current_stock' => 0, 'minimum_stock' => 0, 'is_active' => true]);
        $data = ['starts_on' => '2027-01-01', 'ends_on' => '2027-01-07', 'prices' => [$item->id => 42500]];
        $this->actingAs(User::factory()->create(['role' => UserRole::Gudang]))->post('/admin/price-periods', $data)->assertForbidden();
        $this->actingAs($admin)->post('/admin/price-periods', $data)->assertSessionHasNoErrors();
        $this->post('/admin/price-periods/1/publish')->assertSessionHasNoErrors();
        $this->get('/admin/price-periods/1/pdf')->assertOk();
        $data['starts_on'] = '2027-01-07';
        $data['ends_on'] = '2027-01-14';
        $this->post('/admin/price-periods', $data)->assertSessionHasNoErrors();
        $this->post('/admin/price-periods/2/publish')->assertSessionHasErrors('period');
        $this->assertDatabaseHas('price_periods', ['id' => 2, 'published_at' => null]);
        $this->assertSame(42500.0, PricePeriodService::forDate('2027-01-07')->price($item->id, 'kg'));
        $this->expectException(ValidationException::class);
        PricePeriodService::forDate('2027-01-08');
    }
}
