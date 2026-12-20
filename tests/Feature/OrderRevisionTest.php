<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderRevisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_checks_ai_preview_and_can_replace_an_item_without_changing_the_original_period(): void
    {
        $user = User::factory()->customer(Customer::factory()->create()->id)->create();
        [$rice, $egg] = Ingredient::factory()->count(2)->create(['unit' => 'kg', 'is_active' => true]);
        $this->publishTestPrices([$rice->id => 12000, $egg->id => 27000]);
        $this->actingAs($user)->post(route('portal.orders.store-catalog'), ['delivery_date' => today()->toDateString(), 'items' => [['ingredient_id' => $rice->id, 'quantity' => 20]]])->assertSessionHasNoErrors();
        $order = SupplyOrder::sole();
        $line = $order->items()->sole();
        $url = "/supply-orders/{$order->id}/revisions";
        $this->get(route('portal.orders.show', $order))->assertOk()->assertInertia(fn ($page) => $page->where('revision.version', 1)->missing('revision.lines.0.unit_cost_price'));
        $this->postJson("$url/interpret", ['message' => 'jadi 5 kg'])->assertForbidden();
        config(['services.gemini.api_key' => 'test']);
        $answer = fn (string $unit) => ['candidates' => [['content' => ['parts' => [['text' => json_encode(['changes' => [['line' => $line->id, 'unit' => $unit, 'action' => 'set', 'quantity' => 5]]])]]]]]];
        Http::fakeSequence()->push($answer('kg'))->push($answer('pcs'));
        $this->actingAs(User::factory()->admin()->create())->postJson("$url/interpret", ['message' => 'jadi 5 kg'])->assertOk()->assertJsonPath('changes.0.delta', -15);
        $this->postJson("$url/interpret", ['message' => 'jadi 5 pcs'])->assertUnprocessable();
        $this->assertDatabaseCount('order_revisions', 0);
        $this->post($url, ['version' => 1, 'message' => 'Ganti beras dengan telur 2 kg', 'changes' => [
            ['line' => $line->id, 'action' => 'cancel'], ['line' => -$egg->id, 'action' => 'add', 'quantity' => 2],
        ]])->assertSessionHasNoErrors();
        $this->post("$url/1/approve")->assertSessionHasNoErrors();
        $this->assertEquals($egg->id, $order->items()->sole()->ingredient_id);
        $this->assertEquals(54000, $order->refresh()->total_sell_amount);
    }

    public function test_revision_is_scoped_versioned_and_applied_once_at_original_price(): void
    {
        $rs = Customer::factory()->create();
        $user = User::factory()->customer($rs->id)->create();
        $admin = User::factory()->admin()->create();
        $rice = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);
        $this->publishTestPrices([$rice->id => 12000]);
        $this->actingAs($user)->post(route('portal.orders.store-catalog'), ['delivery_date' => today()->toDateString(), 'items' => [['ingredient_id' => $rice->id, 'quantity' => 20]]])->assertSessionHasNoErrors();
        $order = SupplyOrder::sole();
        $line = $order->items()->sole();
        $url = "/supply-orders/{$order->id}/revisions";
        $data = ['version' => 1, 'message' => 'Tambah 5 kg', 'changes' => [['line' => $line->id, 'action' => 'add', 'quantity' => 5]]];
        $this->actingAs(User::factory()->customer(Customer::factory()->create()->id)->create())->post($url, $data)->assertForbidden();
        $this->actingAs($user)->post($url, $data)->assertSessionHasNoErrors();
        $this->assertEquals(20, $line->refresh()->quantity);
        $this->post("$url/1/approve")->assertForbidden();
        $this->actingAs($admin)->post("$url/1/approve")->assertSessionHasNoErrors();
        $this->assertEquals(25, $line->refresh()->quantity);
        $this->assertEquals(300000, $order->refresh()->total_sell_amount);
        $this->post("$url/1/approve")->assertSessionHasErrors('revision');
        $this->post($url, $data)->assertSessionHasErrors('revision');
        $data['version'] = 2;
        $data['changes'][0]['action'] = 'subtract';
        $data['changes'][0]['quantity'] = 26;
        $this->post($url, $data)->assertSessionHasErrors('revision');
        $data['changes'][0]['quantity'] = 5;
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->post("$url/2/reject", ['reason' => 'Belum jelas'])->assertSessionHasNoErrors();
        $this->assertEquals(25, $line->refresh()->quantity);
        $this->assertSame('rejected', DB::table('order_revisions')->find(2)->status);
        $order->update(['status' => 'delivered']);
        $this->post($url, $data)->assertSessionHasErrors('revision');
    }
}
