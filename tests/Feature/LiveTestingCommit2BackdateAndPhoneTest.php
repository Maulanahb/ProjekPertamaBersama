<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LiveTestingCommit2BackdateAndPhoneTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);
        $this->customer = Customer::create([
            'name' => 'CV Pelanggan Validasi Uji',
            'phone' => '0853-3477-2234',
            'address' => 'Jl. Uji Validasi No. 2, Kediri',
            'is_active' => true,
        ]);
        $this->product = Product::create([
            'name' => 'Paket Katering Validasi Uji',
            'category' => 'Paket Utama',
            'selling_price' => 25000,
            'is_active' => true,
        ]);
    }

    public function test_backdate_order_without_reason_is_rejected_even_when_notes_filled(): void
    {
        $yesterday = Carbon::yesterday()->format('Y-m-d');

        $response = $this->actingAs($this->admin)->post(route('catering-orders.store'), [
            'customer_id' => $this->customer->id,
            'order_date' => $yesterday,
            'delivery_date' => $yesterday,
            'notes' => 'Catatan pesanan biasa panjang sekali tidak boleh menggantikan alasan backdate',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 10, 'unit_price' => 25000],
            ],
        ]);

        $response->assertSessionHasErrors('backdate_reason');
        $this->assertDatabaseCount('catering_orders', 0);

        // Kurang dari 5 karakter juga ditolak
        $shortResp = $this->actingAs($this->admin)->post(route('catering-orders.store'), [
            'customer_id' => $this->customer->id,
            'order_date' => $yesterday,
            'delivery_date' => $yesterday,
            'backdate_reason' => 'abc',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 10, 'unit_price' => 25000],
            ],
        ]);

        $shortResp->assertSessionHasErrors('backdate_reason');
        $this->assertDatabaseCount('catering_orders', 0);
    }

    public function test_backdate_order_with_valid_reason_succeeds_and_displays_in_detail(): void
    {
        $yesterday = Carbon::yesterday()->format('Y-m-d');
        $reason = 'Pencatatan ulang pesanan WA yang sudah terlaksana kemarin';

        $this->actingAs($this->admin)->post(route('catering-orders.store'), [
            'customer_id' => $this->customer->id,
            'order_date' => $yesterday,
            'delivery_date' => $yesterday,
            'backdate_reason' => $reason,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 10, 'unit_price' => 25000],
            ],
        ])->assertRedirect();

        $order = CateringOrder::firstOrFail();
        $this->assertSame($reason, $order->backdate_reason);

        $this->actingAs($this->admin)
            ->get(route('catering-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('CateringOrders/Show')
                ->where('order.backdate_reason', $reason)
            );
        $this->assertStringContainsString(
            'Alasan Pencatatan Mundur',
            (string) file_get_contents(resource_path('js/Pages/CateringOrders/Show.tsx'))
        );
    }

    public function test_customer_and_supplier_reject_invalid_phone_numbers_like_abc_exclamation(): void
    {
        // Customer store ditolak
        $this->actingAs($this->admin)->post(route('customers.store'), [
            'name' => 'Pelanggan Telepon Salah',
            'phone' => 'abc!!!',
            'is_active' => true,
        ])->assertSessionHasErrors('phone');

        $this->assertDatabaseMissing('customers', ['name' => 'Pelanggan Telepon Salah']);

        // Customer update ditolak
        $this->actingAs($this->admin)->put(route('customers.update', $this->customer), [
            'name' => $this->customer->name,
            'phone' => 'abc!!!',
            'is_active' => true,
        ])->assertSessionHasErrors('phone');

        $this->assertSame('0853-3477-2234', $this->customer->fresh()->phone);

        // Supplier store ditolak
        $this->actingAs($this->admin)->post(route('suppliers.store'), [
            'name' => 'Supplier Telepon Salah',
            'phone' => 'abc!!!',
            'is_active' => true,
        ])->assertSessionHasErrors('phone');

        $this->assertDatabaseMissing('vendors', ['name' => 'Supplier Telepon Salah']);

        // Supplier store valid dengan tanda +, spasi, -, () diterima
        $this->actingAs($this->admin)->post(route('suppliers.store'), [
            'name' => 'Supplier Telepon Valid Uji',
            'phone' => '+62 (853) 3477-2234',
            'is_active' => true,
        ])->assertRedirect();

        $supplier = Supplier::where('name', 'Supplier Telepon Valid Uji')->firstOrFail();
        $this->assertSame('+62 (853) 3477-2234', $supplier->phone);

        // Supplier update ditolak bila diubah menjadi tidak valid
        $this->actingAs($this->admin)->put(route('suppliers.update', $supplier), [
            'name' => $supplier->name,
            'phone' => 'abc!!!',
            'is_active' => true,
        ])->assertSessionHasErrors('phone');

        $this->assertSame('+62 (853) 3477-2234', $supplier->fresh()->phone);
    }
}
