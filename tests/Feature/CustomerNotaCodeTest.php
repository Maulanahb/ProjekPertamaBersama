<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class CustomerNotaCodeTest extends TestCase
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

    public function test_admin_can_create_customer_with_normalized_nota_code_or_null(): void
    {
        $this->actingAs($this->admin)->post(route('customers.store'), [
            'name' => 'RS Hermina Tangkuban Perahu',
            'nota_code' => '  htkp1 ',
            'is_active' => true,
        ])->assertRedirect(route('customers.index', ['search' => 'RS Hermina Tangkuban Perahu']));

        $this->assertDatabaseHas('customers', [
            'name' => 'RS Hermina Tangkuban Perahu',
            'nota_code' => 'HTKP1',
        ]);

        // Multiple customers without nota_code (null / blank) are allowed.
        foreach (['RS Tanpa Kode A' => null, 'RS Tanpa Kode B' => '   '] as $name => $code) {
            $this->actingAs($this->admin)->post(route('customers.store'), [
                'name' => $name,
                'nota_code' => $code,
                'is_active' => true,
            ])->assertSessionHasNoErrors();

            $this->assertDatabaseHas('customers', [
                'name' => $name,
                'nota_code' => null,
            ]);
        }
    }

    public function test_nota_code_validation_rejects_invalid_format_length_non_string_and_duplicates(): void
    {
        Customer::factory()->create(['name' => 'RS Existing', 'nota_code' => 'HTKP']);
        $softDeleted = Customer::factory()->create(['name' => 'RS Archived', 'nota_code' => 'OLD1']);
        $softDeleted->delete();

        $invalidCodes = [
            'HT-KP',
            'HT KP',
            'HT_KP',
            'HT/KP',
            'HTKP!',
            str_repeat('A', 21),
            12345,
            ['HTKP'],
            'HTKP',
            'htkp',
            'OLD1',
        ];

        foreach ($invalidCodes as $index => $code) {
            $this->actingAs($this->admin)->post(route('customers.store'), [
                'name' => "RS Invalid {$index}",
                'nota_code' => $code,
                'is_active' => true,
            ])->assertSessionHasErrors('nota_code');
        }
    }

    public function test_admin_can_update_clear_and_keep_own_nota_code_while_blocking_other_customers_code(): void
    {
        $first = Customer::factory()->create(['name' => 'RS Satu', 'nota_code' => 'RSS1']);
        Customer::factory()->create(['name' => 'RS Dua', 'nota_code' => 'RSD2']);

        // Keeping own code passes unique validation.
        $this->actingAs($this->admin)->put(route('customers.update', $first), [
            'name' => 'RS Satu',
            'nota_code' => 'RSS1',
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        // Changing to another customer's code (even lowercase) fails.
        $this->actingAs($this->admin)->put(route('customers.update', $first), [
            'name' => 'RS Satu',
            'nota_code' => 'rsd2',
            'is_active' => true,
        ])->assertSessionHasErrors('nota_code');

        $this->assertSame('RSS1', $first->fresh()->nota_code);

        // Changing to a valid new code succeeds.
        $this->actingAs($this->admin)->put(route('customers.update', $first), [
            'name' => 'RS Satu',
            'nota_code' => ' rss9 ',
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->assertSame('RSS9', $first->fresh()->nota_code);

        // Clearing code explicitly to blank sets NULL.
        $this->actingAs($this->admin)->put(route('customers.update', $first), [
            'name' => 'RS Satu',
            'nota_code' => '',
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->assertNull($first->fresh()->nota_code);
    }

    public function test_older_update_request_without_nota_code_preserves_existing_code(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'RS Legacy Form',
            'nota_code' => 'LGCY',
            'city' => 'Malang',
        ]);

        $this->actingAs($this->admin)->put(route('customers.update', $customer), [
            'name' => 'RS Legacy Form Updated',
            'phone' => '081234567890',
            'email' => 'legacy@rs.test',
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertSame('RS Legacy Form Updated', $customer->name);
        $this->assertSame('LGCY', $customer->nota_code);
    }

    public function test_updating_nota_code_preserves_historic_po_and_nota_numbers_while_new_orders_use_new_code(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 23)->startOfDay());

        $customer = Customer::factory()->create([
            'name' => 'RS Hermina Pilot',
            'nota_code' => 'HTKP',
        ]);

        $historicOrder = SupplyOrder::create([
            'order_number' => OrderIntake::poNumber($customer, true),
            'nota_number' => SupplyOrder::generateNotaNumber($customer),
            'customer_id' => $customer->id,
            'order_date' => '2026-12-23',
            'delivery_date' => '2026-12-23',
            'status' => 'delivered',
        ]);

        $historicIntake = OrderIntake::create([
            'customer_id' => $customer->id,
            'uploaded_by' => $this->admin->id,
            'source_type' => 'text',
            'parser_engine' => 'local_text_parser',
            'status' => 'approved',
            'raw_text' => 'wortel 1 kg',
            'file_hash' => hash('sha256', 'historic-htkp'),
            'parsed_payload' => ['po_number' => $historicOrder->order_number],
            'supply_order_id' => $historicOrder->id,
        ]);

        $this->assertSame('PO-011226-HTKP', $historicOrder->order_number);
        $this->assertSame('011226-HTKP', $historicOrder->nota_number);

        $this->actingAs($this->admin)->put(route('customers.update', $customer), [
            'name' => 'RS Hermina Pilot',
            'nota_code' => 'HTK2',
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $historicOrder->refresh();
        $historicIntake->refresh();
        $customer->refresh();

        $this->assertSame('PO-011226-HTKP', $historicOrder->order_number);
        $this->assertSame('011226-HTKP', $historicOrder->nota_number);
        $this->assertSame('PO-011226-HTKP', $historicIntake->parsed_payload['po_number']);

        $this->assertSame('PO-011226-HTK2', OrderIntake::poNumber($customer));
        $this->assertSame('011226-HTK2', SupplyOrder::generateNotaNumber($customer));
    }

    public function test_customers_can_be_searched_by_nota_code_and_props_expose_code(): void
    {
        $hermina = Customer::factory()->create([
            'name' => 'RS Hermina Badung',
            'nota_code' => 'HBBD',
            'city' => 'Badung',
        ]);
        Customer::factory()->create([
            'name' => 'RSUD Saiful Anwar',
            'nota_code' => 'RSSA',
            'city' => 'Malang',
        ]);

        $this->actingAs($this->admin)
            ->get(route('customers.index', ['search' => 'hbbd']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Customers/Index')
                ->has('customers.data', 1)
                ->where('customers.data.0.id', $hermina->id)
                ->where('customers.data.0.nota_code', 'HBBD')
            );

        $this->actingAs($this->admin)
            ->get(route('customers.show', $hermina))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Customers/Show')
                ->where('customer.nota_code', 'HBBD')
            );

        $this->actingAs($this->admin)
            ->get(route('customers.edit', $hermina))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Customers/Edit')
                ->where('customer.nota_code', 'HBBD')
            );
    }

    public function test_non_admin_cannot_create_or_update_customer_nota_code(): void
    {
        $customer = Customer::factory()->create(['nota_code' => 'SAFE']);

        foreach ([$this->gudang, $this->customerUser] as $user) {
            $this->actingAs($user)->post(route('customers.store'), [
                'name' => 'RS Blocked',
                'nota_code' => 'BLCK',
            ])->assertForbidden();

            $this->actingAs($user)->put(route('customers.update', $customer), [
                'name' => $customer->name,
                'nota_code' => 'HACK',
            ])->assertForbidden();
        }

        $this->assertSame('SAFE', $customer->fresh()->nota_code);
    }

    public function test_unique_index_migration_normalizes_legacy_blanks_and_rejects_case_duplicates(): void
    {
        $migration = require database_path('migrations/2026_12_23_010124_add_unique_index_to_customers_nota_code.php');
        $migration->down();

        $nullA = DB::table('customers')->insertGetId([
            'name' => 'Legacy Null A',
            'nota_code' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $emptyB = DB::table('customers')->insertGetId([
            'name' => 'Legacy Empty B',
            'nota_code' => '',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $spacesC = DB::table('customers')->insertGetId([
            'name' => 'Legacy Spaces C',
            'nota_code' => '   ',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $lowerD = DB::table('customers')->insertGetId([
            'name' => 'Legacy Lower D',
            'nota_code' => ' hpsn ',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertNull(DB::table('customers')->where('id', $nullA)->value('nota_code'));
        $this->assertNull(DB::table('customers')->where('id', $emptyB)->value('nota_code'));
        $this->assertNull(DB::table('customers')->where('id', $spacesC)->value('nota_code'));
        $this->assertSame('HPSN', DB::table('customers')->where('id', $lowerD)->value('nota_code'));

        // DB unique constraint blocks duplicate non-null codes directly.
        $this->expectException(QueryException::class);
        DB::table('customers')->insert([
            'name' => 'DB Duplicate Code',
            'nota_code' => 'HPSN',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_unique_index_migration_fails_loudly_on_legacy_case_insensitive_duplicates(): void
    {
        $migration = require database_path('migrations/2026_12_23_010124_add_unique_index_to_customers_nota_code.php');
        $migration->down();

        DB::table('customers')->insert([
            [
                'name' => 'Legacy Dup Upper',
                'nota_code' => 'HTKP',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Legacy Dup Lower',
                'nota_code' => ' htkp ',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTKP');
        $migration->up();
    }
}
