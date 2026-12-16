<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductIngredient;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LiveTestingCommit1PlanOrderLockTest extends TestCase
{
    use RefreshDatabase;

    private User $produksi;

    private Customer $customer;

    private Product $menuA;

    private Product $menuB;

    private Ingredient $beras;

    protected function setUp(): void
    {
        parent::setUp();

        $this->produksi = User::factory()->create(['role' => UserRole::Produksi, 'status' => 'aktif']);
        $this->customer = Customer::create([
            'name' => 'PT Uji Katering Nusantara',
            'phone' => '081234567890',
            'address' => 'Jl. Uji Coba No. 1, Kediri',
            'is_active' => true,
        ]);

        $this->beras = Ingredient::create([
            'name' => 'Beras Uji Kunci Order',
            'category' => 'Bahan Pokok',
            'unit' => 'kg',
            'current_stock' => 200,
            'minimum_stock' => 10,
            'price_per_unit' => 14000,
        ]);

        $this->menuA = Product::create([
            'name' => 'Paket Katering A Uji',
            'category' => 'Paket Utama',
            'selling_price' => 25000,
            'is_active' => true,
        ]);

        $this->menuB = Product::create([
            'name' => 'Paket Katering B Uji',
            'category' => 'Paket Utama',
            'selling_price' => 30000,
            'is_active' => true,
        ]);

        ProductIngredient::create([
            'product_id' => $this->menuA->id,
            'ingredient_id' => $this->beras->id,
            'quantity_per_unit' => 0.25,
            'unit' => 'kg',
        ]);
    }

    private function makeOrder(string $status = 'confirmed', ?string $deliveryDate = null, int $qty = 40): CateringOrder
    {
        $date = $deliveryDate ?? Carbon::today()->addDays(2)->format('Y-m-d');
        $order = CateringOrder::create([
            'order_number' => 'ORD-UJI-'.strtoupper(uniqid()),
            'customer_id' => $this->customer->id,
            'order_date' => Carbon::today()->format('Y-m-d'),
            'delivery_date' => $date,
            'status' => $status,
            'total_amount' => $qty * 25000,
            'created_by' => $this->produksi->id,
        ]);

        $order->details()->create([
            'product_id' => $this->menuA->id,
            'quantity' => $qty,
            'unit_price' => 25000,
            'subtotal' => $qty * 25000,
        ]);

        return $order;
    }

    public function test_create_form_removes_optional_order_label_and_manual_menu_inputs(): void
    {
        $order = $this->makeOrder('confirmed');

        $response = $this->actingAs($this->produksi)->get(route('production-plans.create'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('ProductionPlans/Create')
            ->where('availableOrders.0.order_number', $order->order_number)
        );

        $form = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/ProductionPlans/Create.tsx')));
        $this->assertStringNotContainsString('Hubungkan ke Pesanan Catering (Opsional)', $form);
        $this->assertStringNotContainsString('Input manual menu', $form);
        $this->assertStringNotContainsString('Tambah Menu Lain', $form);
        $this->assertStringContainsString('Menu &amp; Porsi Terkunci', $form);
    }

    public function test_plan_without_catering_order_is_rejected(): void
    {
        $today = Carbon::today()->format('Y-m-d');

        $response = $this->actingAs($this->produksi)->post(route('production-plans.store'), [
            'plan_date' => $today,
            'production_date' => $today,
            'items' => [
                ['product_id' => $this->menuA->id, 'planned_quantity' => 20],
            ],
        ]);

        $response->assertSessionHasErrors('catering_order_id');
        $this->assertDatabaseCount('production_plans', 0);
    }

    public function test_plan_for_draft_cancelled_completed_or_duplicate_order_is_rejected(): void
    {
        $today = Carbon::today()->format('Y-m-d');

        foreach (['pending', 'cancelled', 'delivered', 'processing'] as $badStatus) {
            $order = $this->makeOrder($badStatus);
            $this->actingAs($this->produksi)
                ->post(route('production-plans.store'), [
                    'catering_order_id' => $order->id,
                    'plan_date' => $today,
                    'production_date' => $order->delivery_date->format('Y-m-d'),
                ])
                ->assertSessionHasErrors('catering_order_id');
        }

        // Order valid dibuatkan rencana pertama -> berhasil
        $confirmed = $this->makeOrder('confirmed');
        $this->actingAs($this->produksi)
            ->post(route('production-plans.store'), [
                'catering_order_id' => $confirmed->id,
                'plan_date' => $today,
                'production_date' => $confirmed->delivery_date->format('Y-m-d'),
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('production_plans', 1);

        // Duplikat rencana aktif untuk order yang sama -> ditolak
        $this->actingAs($this->produksi)
            ->post(route('production-plans.store'), [
                'catering_order_id' => $confirmed->id,
                'plan_date' => $today,
                'production_date' => $confirmed->delivery_date->format('Y-m-d'),
            ])
            ->assertSessionHasErrors('catering_order_id');

        $this->assertDatabaseCount('production_plans', 1);
    }

    public function test_plan_with_mismatched_date_or_forced_different_menu_or_quantity_is_rejected(): void
    {
        $order = $this->makeOrder('confirmed', Carbon::today()->addDays(3)->format('Y-m-d'), 40);
        $today = Carbon::today()->format('Y-m-d');

        // Tanggal produksi tidak sesuai delivery_date order
        $this->actingAs($this->produksi)
            ->post(route('production-plans.store'), [
                'catering_order_id' => $order->id,
                'plan_date' => $today,
                'production_date' => Carbon::today()->addDays(5)->format('Y-m-d'),
            ])
            ->assertSessionHasErrors('production_date');

        // Paksa menu berbeda dari order
        $this->actingAs($this->produksi)
            ->post(route('production-plans.store'), [
                'catering_order_id' => $order->id,
                'plan_date' => $today,
                'production_date' => $order->delivery_date->format('Y-m-d'),
                'items' => [
                    ['product_id' => $this->menuB->id, 'planned_quantity' => 40],
                ],
            ])
            ->assertSessionHasErrors('items');

        // Paksa porsi berbeda dari order
        $this->actingAs($this->produksi)
            ->post(route('production-plans.store'), [
                'catering_order_id' => $order->id,
                'plan_date' => $today,
                'production_date' => $order->delivery_date->format('Y-m-d'),
                'items' => [
                    ['product_id' => $this->menuA->id, 'planned_quantity' => 999],
                ],
            ])
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('production_plans', 0);
    }

    public function test_valid_plan_locks_menu_quantity_date_and_bom_to_order_and_calendar_updates(): void
    {
        $deliveryDate = Carbon::today()->addDays(2)->format('Y-m-d');
        $order = $this->makeOrder('confirmed', $deliveryDate, 40);

        // Sebelum ada rencana, kalender menampilkan Buat Rencana
        $calBefore = $this->actingAs($this->produksi)->get(route('production-plans.calendar', [
            'month' => Carbon::parse($deliveryDate)->month,
            'year' => Carbon::parse($deliveryDate)->year,
        ]));
        $calBefore->assertOk();
        $calBefore->assertInertia(fn (Assert $page): Assert => $page
            ->component('ProductionPlans/Calendar')
            ->where('auth.permissions', fn (Collection $permissions): bool => ($permissions['production-plans.manage'] ?? false) === true)
            ->where('monthOrders.0.order_number', $order->order_number)
            ->where('monthOrders.0.active_plan_id', null)
            ->where('calendarDays', fn (Collection $days): bool => $days->pluck('unplanned_orders')->collapse()->contains('id', $order->id))
        );

        $calendar = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/ProductionPlans/Calendar.tsx')));
        $this->assertStringContainsString('> Buat Rencana </AppLink>', $calendar);

        // Simpan rencana dari order
        $this->actingAs($this->produksi)
            ->post(route('production-plans.store'), [
                'catering_order_id' => $order->id,
                'plan_date' => Carbon::today()->format('Y-m-d'),
                'production_date' => $deliveryDate,
            ])
            ->assertRedirect();

        $plan = ProductionPlan::with('details')->firstOrFail();
        $this->assertSame($order->id, $plan->catering_order_id);
        $this->assertSame($deliveryDate, $plan->production_date->format('Y-m-d'));
        $this->assertCount(1, $plan->details);
        $this->assertSame($this->menuA->id, $plan->details->first()->product_id);
        $this->assertSame(40, (int) $plan->details->first()->planned_quantity);
        $this->assertSame('Paket Katering A Uji', $plan->details->first()->product_name_snapshot);

        // Cek BOM pada show mengikuti snapshot order (40 * 0.25 kg = 10 kg)
        $this->actingAs($this->produksi)
            ->get(route('production-plans.show', $plan))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Show')
                ->where('calculation.items.0.formatted_required', '10 kg')
            );

        // Setelah punya rencana, kalender menampilkan Lihat Rencana (bukan Buat Rencana lagi untuk order ini)
        $calAfter = $this->actingAs($this->produksi)->get(route('production-plans.calendar', [
            'month' => Carbon::parse($deliveryDate)->month,
            'year' => Carbon::parse($deliveryDate)->year,
        ]));
        $calAfter->assertOk();
        $calAfter->assertInertia(fn (Assert $page): Assert => $page
            ->component('ProductionPlans/Calendar')
            ->where('monthOrders.0.order_number', $order->order_number)
            ->where('monthOrders.0.active_plan_id', $plan->id)
            ->where('calendarDays', fn (Collection $days): bool => $days->pluck('unplanned_orders')->collapse()->doesntContain('id', $order->id))
        );
        $this->assertStringContainsString('ord.active_plan_id ? (', $calendar);
        $this->assertStringContainsString('Lihat Rencana </AppLink> ) : canManage ? (', $calendar);

        // Rencana yang sudah punya order tidak bisa diubah menu/porsinya lewat PUT
        $this->actingAs($this->produksi)
            ->put(route('production-plans.update', $plan), [
                'catering_order_id' => $order->id,
                'plan_date' => Carbon::today()->format('Y-m-d'),
                'production_date' => $deliveryDate,
                'status' => ProductionPlanStatus::Draft->value,
                'items' => [
                    ['product_id' => $this->menuB->id, 'planned_quantity' => 10],
                ],
            ])
            ->assertSessionHasErrors('items');
    }
}
