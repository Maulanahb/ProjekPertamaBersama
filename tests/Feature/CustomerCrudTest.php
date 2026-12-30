<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $gudang;

    private User $customerUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $this->customerUser = User::factory()->create(['role' => UserRole::Customer]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $response = $this->get(route('customers.index'));
        $response->assertRedirect(route('login'));
    }

    public function test_only_admin_can_view_customers_list(): void
    {
        Customer::factory()->count(2)->create();

        $response = $this->actingAs($this->admin)->get(route('customers.index'));
        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Customers/Index')
            ->has('customers.data', 2)
            ->where('filters.search', '')
            ->where('filters.status', '')
            ->where('auth.user.role', 'admin')
            ->where('auth.permissions', fn ($perms): bool => (bool) ($perms['customers.create'] ?? false) === true)
            ->missing('auth.user.password')
            ->missing('auth.user.two_factor_secret')
            ->has('navigation.groups')
            ->where('migratedRoutes', fn ($routes): bool => collect($routes)->contains('customers.index'))
        );
    }

    public function test_customers_inertia_pages_render_for_initial_and_spa_visits(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'SDN Harapan Bangsa',
            'phone' => '081234567890',
            'email' => 'pic@harapanbangsa.sch.id',
        ]);

        $this->actingAs($this->admin)
            ->get(route('customers.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Customers/Create'));

        $this->actingAs($this->admin)
            ->get(route('customers.show', $customer))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Customers/Show')
                ->where('customer.id', $customer->id)
                ->where('customer.name', 'SDN Harapan Bangsa')
            );

        $this->actingAs($this->admin)
            ->get(route('customers.edit', $customer))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Customers/Edit')
                ->where('customer.id', $customer->id)
                ->where('customer.email', 'pic@harapanbangsa.sch.id')
            );

        // Simulasikan kunjungan XHR Inertia (tanpa full reload)
        $version = file_exists(public_path('build/manifest.json'))
            ? hash_file('xxh128', public_path('build/manifest.json'))
            : '';

        $this->actingAs($this->admin)
            ->get(route('customers.index'), [
                'X-Inertia' => 'true',
                'X-Inertia-Version' => $version,
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->assertOk()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'Customers/Index')
            ->assertJsonPath('encryptHistory', true);
    }

    public function test_non_admin_roles_cannot_access_customers(): void
    {
        foreach ([$this->gudang, $this->customerUser] as $user) {
            $response = $this->actingAs($user)->get(route('customers.index'));
            $response->assertForbidden();
        }
    }

    public function test_only_admin_can_access_create_page(): void
    {
        $this->actingAs($this->admin)
            ->get(route('customers.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Customers/Create'));

        $this->actingAs($this->gudang)->get(route('customers.create'))->assertForbidden();
        $this->actingAs($this->customerUser)->get(route('customers.create'))->assertForbidden();
    }

    public function test_admin_can_store_new_customer(): void
    {
        $payload = [
            'name' => 'SDIT Insan Teladan',
            'phone' => '082155667788',
            'email' => 'admin@insanteladan.sch.id',
            'address' => 'Jl. Pendidikan Utama No. 9, Jakarta Selatan',
            'notes' => 'Pesanan katering sehat 120 porsi setiap hari sekolah',
            'is_active' => true,
        ];

        $response = $this->actingAs($this->admin)->post(route('customers.store'), $payload);

        $response->assertRedirect(route('customers.index', ['search' => 'SDIT Insan Teladan']));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('customers', [
            'name' => 'SDIT Insan Teladan',
            'email' => 'admin@insanteladan.sch.id',
            'is_active' => true,
        ]);
    }

    public function test_admin_store_validates_duplicate_name_and_invalid_phone(): void
    {
        Customer::factory()->create(['name' => 'Yayasan Duplikat']);

        $response = $this->actingAs($this->admin)->post(route('customers.store'), [
            'name' => 'Yayasan Duplikat',
            'phone' => 'bukan-nomor',
            'email' => 'tidak-valid',
        ]);

        $response->assertSessionHasErrors(['name', 'phone', 'email']);
    }

    public function test_other_roles_cannot_store_customer(): void
    {
        $payload = [
            'name' => 'PT Semesta Sehat',
        ];

        $this->actingAs($this->gudang)->post(route('customers.store'), $payload)->assertForbidden();
        $this->actingAs($this->customerUser)->post(route('customers.store'), $payload)->assertForbidden();
    }

    public function test_blank_terms_use_the_default_on_create_and_preserve_existing_terms_on_edit(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $data = ['name' => 'RS Mulia', 'payment_term_days' => null];
        $this->post(route('customers.store'), $data)->assertSessionHas('success');
        $customer = Customer::where('name', $data['name'])->sole();
        $this->assertSame(30, $customer->payment_term_days);

        $customer->update(['payment_term_days' => 14]);
        $this->put(route('customers.update', $customer), $data)->assertSessionHas('success');
        $this->assertSame(14, $customer->refresh()->payment_term_days);
        $this->assertTrue($customer->is_active);
    }

    public function test_super_admin_can_save_zero_and_fourteen_day_terms(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $customer = Customer::factory()->create(['payment_term_days' => 30]);
        foreach ([0, 14] as $days) {
            $this->actingAs($owner)->put(route('customers.update', $customer), [
                'name' => $customer->name, 'payment_term_days' => $days, 'is_active' => true,
            ])->assertSessionHas('success');
            $this->assertSame($days, $customer->refresh()->payment_term_days);
        }
    }

    public function test_admin_can_update_customer(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'Klinik Lama Sehat',
        ]);

        $updatePayload = [
            'name' => 'Klinik Pratama Rawat Inap Sehat',
            'phone' => '087788990011',
            'email' => 'gizi@pratamasehat.id',
            'address' => 'Jl. Kesehatan Baru No. 100',
            'notes' => 'Menu diet rendah garam',
            'is_active' => true,
        ];

        $response = $this->actingAs($this->admin)->put(route('customers.update', $customer), $updatePayload);

        $response->assertRedirect(route('customers.index', ['search' => 'Klinik Pratama Rawat Inap Sehat']));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'Klinik Pratama Rawat Inap Sehat',
        ]);
    }

    public function test_admin_can_toggle_customer_status(): void
    {
        $customer = Customer::factory()->create(['is_active' => true]);

        $response = $this->actingAs($this->admin)->patch(route('customers.toggle-status', $customer));
        $response->assertRedirect();
        $this->assertFalse($customer->fresh()->is_active);

        $response = $this->actingAs($this->admin)->patch(route('customers.toggle-status', $customer));
        $response->assertRedirect();
        $this->assertTrue($customer->fresh()->is_active);
    }

    public function test_admin_can_delete_customer_without_orders(): void
    {
        $customer = Customer::factory()->create(['name' => 'Customer Belum Pernah Order']);

        $response = $this->actingAs($this->admin)->delete(route('customers.destroy', $customer));

        $response->assertRedirect(route('customers.index'));
        $response->assertSessionHas('success');

        $this->assertSoftDeleted('customers', [
            'id' => $customer->id,
        ]);
    }

    public function test_customer_with_orders_is_soft_deactivated_instead_of_hard_deleted(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'RSUD Kanjuruhan',
            'is_active' => true,
        ]);

        SupplyOrder::create([
            'order_number' => 'SO-TEST-0001',
            'nota_number' => 'NT-TEST-0001',
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->toDateString(),
            'status' => 'confirmed',
            'total_sell_amount' => 100000,
            'total_buy_cost' => 80000,
            'gross_margin' => 20000,
        ]);

        $response = $this->actingAs($this->admin)->delete(route('customers.destroy', $customer));

        $response->assertRedirect(route('customers.index'));

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'is_active' => false,
        ]);
    }

    public function test_customers_can_be_filtered_by_search_and_status(): void
    {
        Customer::factory()->create([
            'name' => 'SMA Nusantara Harapan',
            'is_active' => true,
        ]);

        Customer::factory()->create([
            'name' => 'Klub Komunitas Yoga',
            'is_active' => false,
        ]);

        // Filter search
        $this->actingAs($this->admin)
            ->get(route('customers.index', ['search' => 'Nusantara']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Customers/Index')
                ->where('filters.search', 'Nusantara')
                ->has('customers.data', 1)
                ->where('customers.data.0.name', 'SMA Nusantara Harapan')
            );

        // Filter status inactive
        $this->actingAs($this->admin)
            ->get(route('customers.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Customers/Index')
                ->where('filters.status', 'inactive')
                ->has('customers.data', 1)
                ->where('customers.data.0.name', 'Klub Komunitas Yoga')
            );
    }

    public function test_customers_can_be_sorted_safely_by_allowed_columns(): void
    {
        $older = Customer::factory()->create([
            'name' => 'Alpha Lama',
            'created_at' => now()->subDays(3),
        ]);
        $newer = Customer::factory()->create([
            'name' => 'Beta Baru',
            'created_at' => now(),
        ]);

        // Sort created_at desc -> newest first
        $this->actingAs($this->admin)
            ->get(route('customers.index', ['sort' => 'created_at', 'dir' => 'desc']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Customers/Index')
                ->where('filters.sort', 'created_at')
                ->where('filters.dir', 'desc')
                ->where('customers.data.0.id', $newer->id)
                ->where('customers.data.1.id', $older->id)
                ->where('customers.data.0.created_at_formatted', fn ($v): bool => is_string($v) && $v !== '')
            );

        // Invalid sort column falls back safely to name asc
        $this->actingAs($this->admin)
            ->get(route('customers.index', ['sort' => 'DROP TABLE customers', 'dir' => 'invalid']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Customers/Index')
                ->where('filters.sort', 'name')
                ->where('filters.dir', 'asc')
                ->where('customers.data.0.id', $older->id)
            );
    }
}
