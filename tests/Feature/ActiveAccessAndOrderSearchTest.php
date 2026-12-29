<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ActiveAccessAndOrderSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_authenticated_application_routes_include_active_middleware(): void
    {
        $missing = [];

        /** @var RoutingRoute $route */
        foreach (Route::getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            $requiresAuth = false;
            $checksActive = false;

            foreach ($middleware as $entry) {
                if (! is_string($entry)) {
                    continue;
                }

                if ($entry === 'auth' || str_starts_with($entry, 'auth:') || str_contains($entry, 'Illuminate\\Auth\\Middleware\\Authenticate')) {
                    $requiresAuth = true;
                }

                if ($entry === 'active' || $entry === EnsureUserIsActive::class) {
                    $checksActive = true;
                }
            }

            if ($requiresAuth && ! $checksActive) {
                $missing[] = ($route->getName() ?: $route->uri()).' ('.implode(',', $middleware).')';
            }
        }

        $this->assertSame([], $missing, 'Rute terautentikasi tanpa EnsureUserIsActive: '.implode('; ', $missing));
    }

    public function test_inactive_and_archived_users_are_blocked_on_gudang_reports_master_export_and_lookup_routes(): void
    {
        $rs = Customer::factory()->create(['is_active' => true]);
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $archivedAdmin = User::factory()->admin()->create();
        $archivedAdmin->delete();
        $inactiveGudang = User::factory()->gudang()->inactive()->create();
        $inactiveCustomer = User::factory()->customer($rs->id)->inactive()->create();

        $webChecks = [
            [route('gudang.dashboard'), $inactiveGudang],
            [route('reports.index'), $inactiveGudang],
            [route('reports.supply-orders'), $inactiveGudang],
            [route('reports.inventory'), $inactiveGudang],
            [route('reports.stock-cards'), $inactiveGudang],
            [route('reports.material-receipts'), $inactiveGudang],
            [route('reports.purchase-orders'), $inactiveAdmin],
            [route('reports.suppliers'), $archivedAdmin],
            [route('ingredients.index'), $inactiveGudang],
            [route('suppliers.index'), $inactiveGudang],
            [route('customers.index'), $inactiveAdmin],
            [route('purchase-orders.index'), $archivedAdmin],
            [route('export.data', ['module' => 'ingredients', 'format' => 'csv']), $inactiveGudang],
            [route('lookup.ingredients', ['q' => 'Ayam']), $inactiveGudang],
            [route('lookup.orders', ['q' => 'SO-']), $inactiveAdmin],
            [route('portal.orders.lookup', ['q' => 'SO-']), $inactiveCustomer],
        ];

        foreach ($webChecks as [$url, $user]) {
            $this->actingAs($user)
                ->withSession(['private' => true])
                ->get($url)
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors('email')
                ->assertSessionMissing('private')
                ->assertSessionHas('inertia.clear_history', true);
            $this->assertGuest();
        }

        $jsonChecks = [
            [route('lookup.ingredients', ['q' => 'Ayam']), $inactiveGudang],
            [route('lookup.orders', ['q' => 'SO-']), $archivedAdmin],
            [route('portal.orders.lookup', ['q' => 'SO-']), $inactiveCustomer],
        ];

        foreach ($jsonChecks as [$url, $user]) {
            $this->actingAs($user)
                ->getJson($url)
                ->assertForbidden()
                ->assertJson(['message' => 'Akun Anda sedang nonaktif atau diarsipkan.']);
        }

        $inactiveRs = Customer::factory()->create(['is_active' => false]);
        $customerOfInactiveRs = User::factory()->customer($inactiveRs->id)->create();
        $this->actingAs($customerOfInactiveRs)
            ->getJson(route('portal.orders.lookup', ['q' => 'SO-']))
            ->assertForbidden();

        auth()->logout();
        $this->getJson(route('lookup.orders', ['q' => 'SO-']))->assertUnauthorized();
        $this->getJson(route('portal.orders.lookup', ['q' => 'SO-']))->assertUnauthorized();
        $this->get(route('lookup.orders', ['q' => 'SO-']))->assertRedirect(route('login'));
        $this->get(route('portal.orders.lookup', ['q' => 'SO-']))->assertRedirect(route('login'));
    }

    public function test_admin_and_gudang_can_search_orders_by_order_nota_and_external_po_without_price_or_invoice_leaks(): void
    {
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Medika Nusantara', 'is_active' => true]);

        Ingredient::query()->create([
            'name' => 'Ayam Fillet Uji',
            'category' => 'Hewani',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'current_stock' => 25,
            'standard_price' => 31000,
            'selling_price' => 45000,
            'is_active' => true,
        ]);

        $order = $this->createSupplyOrder($rs, [
            'order_number' => 'SO-20261224-1111',
            'nota_number' => '011226-RSMA',
            'external_po_number' => 'PO/RSMA/777',
            'status' => 'confirmed',
            'total_sell_amount' => 450000,
            'total_cost_amount' => 310000,
            'notes' => 'Catatan internal rahasia',
        ]);

        $deletedOrder = $this->createSupplyOrder($rs, [
            'order_number' => 'SO-20261224-9999',
            'nota_number' => '991226-RSMA',
            'external_po_number' => 'PO/RSMA/DEL',
            'status' => 'cancelled',
        ]);
        $deletedOrder->delete();

        $expectedRow = [
            'id' => $order->id,
            'order_number' => 'SO-20261224-1111',
            'nota_number' => '011226-RSMA',
            'external_po_number' => 'PO/RSMA/777',
            'status' => 'confirmed',
            'customer_name' => 'RS Medika Nusantara',
        ];

        foreach ([$admin, $gudang] as $staff) {
            foreach (['so-20261224-1111', '011226-rsma', 'po/rsma/777'] as $term) {
                $response = $this->actingAs($staff)
                    ->getJson(route('lookup.orders', ['q' => $term, 'limit' => 5]))
                    ->assertOk()
                    ->assertExactJson(['data' => [$expectedRow]]);

                $body = (string) $response->getContent();
                $this->assertStringNotContainsString('310000', $body);
                $this->assertStringNotContainsString('450000', $body);
                $this->assertStringNotContainsString('Catatan internal rahasia', $body);
            }

            $this->actingAs($staff)
                ->getJson(route('lookup.orders', ['q' => '991226-RSMA']))
                ->assertOk()
                ->assertExactJson(['data' => []]);

            $this->actingAs($staff)
                ->get(route('supply-orders.show', $order->id))
                ->assertOk();
        }

        // lookup.ingredients: Super Admin mendapat stok+harga beli+jual, Admin hanya jual tanpa stok/beli, Gudang hanya stok tanpa keduanya.
        $superAdminIng = $this->actingAs(User::factory()->superAdmin()->create())
            ->getJson(route('lookup.ingredients', ['q' => 'Ayam Fillet Uji']))
            ->assertOk();
        $this->assertArrayHasKey('standard_price', $superAdminIng->json('data.0'));
        $this->assertArrayHasKey('selling_price', $superAdminIng->json('data.0'));
        $this->assertArrayHasKey('current_stock', $superAdminIng->json('data.0'));
        $this->assertArrayHasKey('minimum_stock', $superAdminIng->json('data.0'));

        $adminIng = $this->actingAs($admin)
            ->getJson(route('lookup.ingredients', ['q' => 'Ayam Fillet Uji']))
            ->assertOk();
        $this->assertArrayHasKey('selling_price', $adminIng->json('data.0'));
        $this->assertArrayNotHasKey('standard_price', $adminIng->json('data.0'));
        $this->assertArrayNotHasKey('current_stock', $adminIng->json('data.0'));
        $this->assertArrayNotHasKey('minimum_stock', $adminIng->json('data.0'));
        $this->assertStringNotContainsString('31000', (string) $adminIng->getContent());

        $gudangIng = $this->actingAs($gudang)
            ->getJson(route('lookup.ingredients', ['q' => 'Ayam Fillet Uji']))
            ->assertOk();
        $this->assertSame('Ayam Fillet Uji', $gudangIng->json('data.0.name'));
        $this->assertArrayHasKey('current_stock', $gudangIng->json('data.0'));
        $this->assertArrayNotHasKey('standard_price', $gudangIng->json('data.0'));
        $this->assertArrayNotHasKey('selling_price', $gudangIng->json('data.0'));
        $this->assertStringNotContainsString('31000', (string) $gudangIng->getContent());
        $this->assertStringNotContainsString('45000', (string) $gudangIng->getContent());
    }

    public function test_order_search_enforces_min_length_wildcard_escaping_and_result_limit(): void
    {
        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);

        for ($i = 1; $i <= 25; $i++) {
            $seq = str_pad((string) $i, 4, '0', STR_PAD_LEFT);
            $this->createSupplyOrder($rs, [
                'order_number' => "SO-LIMIT-{$seq}",
                'nota_number' => "NT-LIMIT-{$seq}",
                'external_po_number' => "PO-LIMIT-{$seq}",
            ]);
        }

        $this->actingAs($admin)
            ->getJson(route('lookup.orders', ['q' => '']))
            ->assertOk()
            ->assertExactJson(['data' => []]);

        $this->actingAs($admin)
            ->getJson(route('lookup.orders', ['q' => 'S']))
            ->assertOk()
            ->assertExactJson(['data' => []]);

        foreach (['%%', '__', '!!'] as $wildcard) {
            $this->actingAs($admin)
                ->getJson(route('lookup.orders', ['q' => $wildcard]))
                ->assertOk()
                ->assertExactJson(['data' => []]);
        }

        $response = $this->actingAs($admin)
            ->getJson(route('lookup.orders', ['q' => 'LIMIT', 'limit' => 100]))
            ->assertOk();

        $this->assertCount(20, $response->json('data'));
    }

    public function test_customer_is_blocked_from_staff_search_and_portal_order_search_is_isolated_to_own_hospital(): void
    {
        $rsA = Customer::factory()->create(['name' => 'RS Alpha', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Beta', 'is_active' => true]);

        $customerA = User::factory()->create([
            'role' => UserRole::Customer,
            'customer_id' => $rsA->id,
        ]);

        $orderA = $this->createSupplyOrder($rsA, [
            'order_number' => 'SO-SHARED-0001',
            'nota_number' => '011226-ALPH',
            'external_po_number' => 'PO/ALPH/101',
            'status' => 'delivered',
            'total_sell_amount' => 120000,
            'total_cost_amount' => 80000,
        ]);

        $orderB = $this->createSupplyOrder($rsB, [
            'order_number' => 'SO-SHARED-0002',
            'nota_number' => '011226-BETA',
            'external_po_number' => 'PO/BETA/202',
            'status' => 'delivered',
            'total_sell_amount' => 999000,
            'total_cost_amount' => 555000,
        ]);

        // Diblokir dari endpoint pencarian staf & detail staf
        $this->actingAs($customerA)->getJson(route('lookup.orders', ['q' => 'SO-SHARED']))->assertForbidden();
        $this->actingAs($customerA)->getJson(route('lookup.ingredients', ['q' => 'Ayam']))->assertForbidden();
        $this->actingAs($customerA)->get(route('supply-orders.show', $orderA->id))->assertForbidden();

        // Hanya menemukan pesanan milik RS sendiri walau query cocok lintas RS atau memanipulasi customer_id
        $expectedA = [
            'id' => $orderA->id,
            'order_number' => 'SO-SHARED-0001',
            'nota_number' => '011226-ALPH',
            'external_po_number' => 'PO/ALPH/101',
            'status' => 'delivered',
        ];

        $res = $this->actingAs($customerA)
            ->getJson(route('portal.orders.lookup', ['q' => 'SO-SHARED', 'customer_id' => $rsB->id]))
            ->assertOk()
            ->assertExactJson(['data' => [$expectedA]]);
        $this->assertStringNotContainsString('80000', (string) $res->getContent());
        $this->assertStringNotContainsString('RS Beta', (string) $res->getContent());

        foreach (['011226-BETA', 'PO/BETA/202', 'SO-SHARED-0002'] as $otherTerm) {
            $this->actingAs($customerA)
                ->getJson(route('portal.orders.lookup', ['q' => $otherTerm]))
                ->assertOk()
                ->assertExactJson(['data' => []]);
        }

        $this->actingAs($customerA)
            ->getJson(route('portal.orders.lookup', ['q' => '011226-ALPH']))
            ->assertOk()
            ->assertExactJson(['data' => [$expectedA]]);

        $this->actingAs($customerA)->get(route('portal.orders.show', $orderA->id))->assertOk();
        $this->actingAs($customerA)->get(route('portal.orders.show', $orderB->id))->assertForbidden();
    }

    public function test_order_search_handles_non_scalar_query_with_validation_error(): void
    {
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $customer = User::factory()->customer($rs->id)->create();

        foreach ([$admin, $gudang] as $staff) {
            $this->actingAs($staff)
                ->getJson('/lookup/orders?q[]=foo')
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['q']);
        }

        $this->actingAs($customer)
            ->getJson('/portal/orders/lookup?q[]=foo')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['q']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createSupplyOrder(Customer $customer, array $overrides = []): SupplyOrder
    {
        return SupplyOrder::query()->create(array_merge([
            'order_number' => SupplyOrder::generateOrderNumber(),
            'nota_number' => null,
            'customer_id' => $customer->id,
            'external_po_number' => null,
            'source_type' => 'manual',
            'order_date' => '2026-12-24',
            'delivery_date' => '2026-12-25',
            'status' => 'confirmed',
            'total_sell_amount' => 0,
            'total_cost_amount' => 0,
            'notes' => null,
        ], $overrides));
    }
}
