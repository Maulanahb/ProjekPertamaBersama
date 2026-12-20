<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShoppingListTest extends TestCase
{
    use RefreshDatabase;

    public function test_reservations_are_shared_rechecked_and_released_after_revision(): void
    {
        $user = User::factory()->customer(Customer::factory()->create()->id)->create();
        $admin = User::factory()->admin()->create();
        $rice = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true, 'current_stock' => 5]);
        $this->publishTestPrices([$rice->id => 12000]);
        $this->actingAs($user)->get('/shopping-list')->assertForbidden();
        foreach ([today(), today()->addDay()] as $date) {
            $this->post(route('portal.orders.store-catalog'), ['delivery_date' => $date->toDateString(), 'items' => [['ingredient_id' => $rice->id, 'quantity' => 20]]])->assertSessionHasNoErrors();
        }
        [$first,$second] = SupplyOrder::orderBy('id')->get();
        $this->actingAs($admin)->get('/shopping-list?all=1')->assertInertia(fn ($p) => $p->has('rows', 0));
        $first->update(['status' => 'confirmed']);
        $second->update(['status' => 'preparing']);
        $this->actingAs(User::factory()->gudang()->create())->get('/shopping-list')->assertInertia(fn ($p) => $p->has('rows', 1)->where('rows.0.lines.0.free', 5)->missing('rows.0.lines.0.standard_price'));
        $data = ['line' => $first->items->first()->id, 'quantity' => 4, 'free' => 5, 'reserved' => 0, 'needed' => 20, 'checked' => true];
        $this->post("/shopping-list/{$first->id}/reserve", $data)->assertSessionHasNoErrors();
        $this->post("/shopping-list/{$second->id}/reserve", array_replace($data, ['line' => $second->items->first()->id]))->assertSessionHasErrors('stock');
        $this->assertEquals(5, $rice->refresh()->current_stock);
        $url = "/supply-orders/{$first->id}/revisions";
        $this->actingAs($admin)->post($url, ['version' => 1, 'message' => 'Jadi 2 kg', 'changes' => [['line' => $data['line'], 'action' => 'set', 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->post("$url/1/approve")->assertSessionHasNoErrors();
        $this->get('/shopping-list?all=1')->assertInertia(fn ($p) => $p->has('rows', 2)->where('rows.0.lines.0.reserved', 2)->where('rows.1.lines.0.free', 3)->where('rows.0.changes.0.delta', -18));
    }
}
