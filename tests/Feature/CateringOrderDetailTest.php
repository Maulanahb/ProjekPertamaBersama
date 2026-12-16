<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CateringOrderDetailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    private User $produksi;

    private User $gudang;

    private Customer $customer;

    private Product $productA;

    private Product $productB;

    private CateringOrder $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->owner = User::factory()->create(['role' => UserRole::Owner]);
        $this->produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang]);

        $this->customer = Customer::factory()->create([
            'name' => 'PT Makmur Sentosa Bersama',
            'phone' => '081298765432',
            'email' => 'kontak@makmursentosa.com',
            'address' => 'Gedung Wisma Niaga Lt. 8, Jl. Thamrin No. 12, Jakarta Pusat',
            'is_active' => true,
        ]);

        $this->productA = Product::factory()->create([
            'name' => 'Paket Nasi Liwet Ayam Bakar Komplit',
            'unit' => 'porsi',
            'selling_price' => 45000,
            'is_active' => true,
        ]);

        $this->productB = Product::factory()->create([
            'name' => 'Puding Pandan Organik Gula Aren',
            'unit' => 'porsi',
            'selling_price' => 15000,
            'is_active' => true,
        ]);

        $this->order = CateringOrder::create([
            'order_number' => 'ORD-20261017-0099',
            'customer_id' => $this->customer->id,
            'created_by' => $this->admin->id,
            'order_date' => '2026-10-17',
            'delivery_date' => '2026-10-25',
            'status' => 'pending',
            'total_amount' => 3000000.00,
            'notes' => 'Tolong sediakan sendok garpu kayu ramah lingkungan dan sambal dipisah wadahnya.',
        ]);

        $this->order->details()->create([
            'product_id' => $this->productA->id,
            'quantity' => 50,
            'unit_price' => 45000.00,
            'subtotal' => 2250000.00,
            'notes' => 'Ayam bakar sambal terpisah',
        ]);

        $this->order->details()->create([
            'product_id' => $this->productB->id,
            'quantity' => 50,
            'unit_price' => 15000.00,
            'subtotal' => 750000.00,
            'notes' => 'Dingin sebelum dikirim',
        ]);
    }

    public function test_guests_are_redirected_to_login_from_catering_order_detail(): void
    {
        $response = $this->get(route('catering-orders.show', $this->order));

        $response->assertRedirect(route('login'));
    }

    public function test_admin_can_view_catering_order_detail(): void
    {
        $response = $this->actingAs($this->admin)->get(route('catering-orders.show', $this->order));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('CateringOrders/Show')
            ->where('order.order_number', $this->order->order_number)
        );
    }

    public function test_owner_can_view_catering_order_detail(): void
    {
        $response = $this->actingAs($this->owner)->get(route('catering-orders.show', $this->order));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('CateringOrders/Show')
            ->where('order.order_number', $this->order->order_number)
        );
    }

    public function test_produksi_and_gudang_can_view_catering_order_detail(): void
    {
        $this->actingAs($this->produksi)
            ->get(route('catering-orders.show', $this->order))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('CateringOrders/Show')
                ->where('order.order_number', $this->order->order_number)
            );

        $this->actingAs($this->gudang)
            ->get(route('catering-orders.show', $this->order))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('CateringOrders/Show')
                ->where('order.order_number', $this->order->order_number)
            );
    }

    public function test_order_detail_displays_full_customer_information(): void
    {
        $response = $this->actingAs($this->admin)->get(route('catering-orders.show', $this->order));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('CateringOrders/Show')
            ->where('order.customer.name', 'PT Makmur Sentosa Bersama')
            ->where('order.customer.phone', '081298765432')
            ->where('order.customer.email', 'kontak@makmursentosa.com')
            ->where('order.customer.address', 'Gedung Wisma Niaga Lt. 8, Jl. Thamrin No. 12, Jakarta Pusat')
        );
        $this->assertStringContainsString(
            'Nama Pelanggan / Institusi',
            (string) file_get_contents(resource_path('js/Pages/CateringOrders/Show.tsx'))
        );
    }

    public function test_order_detail_displays_invoice_number_delivery_date_and_special_notes(): void
    {
        $response = $this->actingAs($this->admin)->get(route('catering-orders.show', $this->order));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('CateringOrders/Show')
            ->where('order.order_number', 'ORD-20261017-0099')
            ->where('order.delivery_date_formatted', '25 Oktober 2026')
            ->where('order.notes', 'Tolong sediakan sendok garpu kayu ramah lingkungan dan sambal dipisah wadahnya.')
        );
        $this->assertStringContainsString(
            'Nomor Invoice',
            (string) file_get_contents(resource_path('js/Pages/CateringOrders/Show.tsx'))
        );
    }

    public function test_order_detail_displays_menu_items_table_with_prices_quantities_and_subtotals(): void
    {
        $response = $this->actingAs($this->admin)->get(route('catering-orders.show', $this->order));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('CateringOrders/Show')
            ->where('order.details.0.product_name', 'Paket Nasi Liwet Ayam Bakar Komplit')
            ->where('order.details.0.notes', 'Ayam bakar sambal terpisah')
            ->where('order.details.0.unit_price', fn ($v): bool => (float) $v === 45000.0)
            ->where('order.details.0.subtotal', fn ($v): bool => (float) $v === 2250000.0)
            ->where('order.details.1.product_name', 'Puding Pandan Organik Gula Aren')
            ->where('order.details.1.notes', 'Dingin sebelum dikirim')
            ->where('order.details.1.unit_price', fn ($v): bool => (float) $v === 15000.0)
            ->where('order.details.1.subtotal', fn ($v): bool => (float) $v === 750000.0)
            ->where('order.total_portions', 100)
            ->where('order.formatted_total', 'Rp 3.000.000')
        );
    }

    public function test_order_detail_has_action_buttons_for_admin(): void
    {
        $response = $this->actingAs($this->admin)->get(route('catering-orders.show', $this->order));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('CateringOrders/Show')
            ->where('auth.permissions', fn ($perms): bool => (bool) ($perms['catering-orders.manage'] ?? false) === true)
        );

        $source = (string) file_get_contents(resource_path('js/Pages/CateringOrders/Show.tsx'));
        $this->assertStringContainsString('Lihat Ringkasan Invoice', $source);
        $this->assertStringContainsString('Cetak Invoice', $source);
        $this->assertStringContainsString('Edit Pesanan', $source);
        $this->assertStringContainsString('Batalkan Pesanan', $source);
    }

    public function test_admin_can_cancel_catering_order_via_action(): void
    {
        $this->assertEquals('pending', $this->order->status);

        $response = $this->actingAs($this->admin)->patch(
            route('catering-orders.update-status', $this->order),
            ['status' => 'cancelled']
        );

        $response->assertRedirect();
        $this->assertEquals('cancelled', $this->order->fresh()->status);

        // Setelah dibatalkan, halaman detail menampilkan status dibatalkan & terkunci
        $this->actingAs($this->admin)
            ->get(route('catering-orders.show', $this->order))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('CateringOrders/Show')
                ->where('order.status', 'cancelled')
                ->where('order.status_label', 'Dibatalkan')
            );
        $this->assertStringContainsString(
            'Pesanan telah dibatalkan (terkunci)',
            (string) file_get_contents(resource_path('js/Pages/CateringOrders/Show.tsx'))
        );
    }

    public function test_non_admin_cannot_see_edit_or_cancel_action_buttons(): void
    {
        $response = $this->actingAs($this->owner)->get(route('catering-orders.show', $this->order));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('CateringOrders/Show')
            ->where('auth.permissions', fn ($perms): bool => (bool) ($perms['catering-orders.manage'] ?? false) === false)
        );
    }

    public function test_show_returns_404_when_order_does_not_exist(): void
    {
        $response = $this->actingAs($this->admin)->get('/catering-orders/999999');

        $response->assertNotFound();
    }

    public function test_admin_can_access_edit_page_and_update_catering_order(): void
    {
        $editResponse = $this->actingAs($this->admin)->get(route('catering-orders.edit', $this->order));

        $editResponse->assertOk();
        $editResponse->assertInertia(fn (Assert $page): Assert => $page
            ->component('CateringOrders/Edit')
            ->where('order.order_number', $this->order->order_number)
        );

        $updateResponse = $this->actingAs($this->admin)->put(
            route('catering-orders.update', $this->order),
            [
                'customer_id' => $this->customer->id,
                'delivery_date' => '2026-10-28',
                'backdate_reason' => 'Pembaruan data pesanan historis uji test',
                'status' => 'confirmed',
                'notes' => 'Catatan pesanan diperbarui oleh admin.',
            ]
        );

        $updateResponse->assertRedirect(route('catering-orders.show', $this->order));

        $this->assertDatabaseHas('catering_orders', [
            'id' => $this->order->id,
            'delivery_date' => '2026-10-28 00:00:00',
            'status' => 'confirmed',
            'notes' => 'Catatan pesanan diperbarui oleh admin.',
        ]);
    }
}
