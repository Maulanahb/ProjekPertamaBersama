<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'email' => 'admin@ptmas.test',
            'password' => Hash::make('password'),
            'role' => UserRole::Admin,
            'status' => UserStatus::Aktif,
        ]);
    }

    public function test_login_success_and_returns_sanctum_token(): void
    {
        $response = $this->postJson('/api/v1/login', [
            'email' => 'admin@ptmas.test',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'token',
                'token_type',
                'expires_at',
                'user' => ['id', 'name', 'email', 'role'],
            ]);
    }

    public function test_login_with_invalid_credentials_returns_401(): void
    {
        $response = $this->postJson('/api/v1/login', [
            'email' => 'admin@ptmas.test',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('message', 'Kredensial tidak valid.');
    }

    public function test_unauthenticated_request_returns_401(): void
    {
        $response = $this->getJson('/api/v1/ingredients');

        $response->assertStatus(401);
    }

    public function test_authenticated_can_list_ingredients_with_pagination(): void
    {
        Ingredient::factory()->count(5)->create(['is_active' => true]);

        Sanctum::actingAs($this->admin, ['ingredients:read']);

        $response = $this->getJson('/api/v1/ingredients?per_page=3');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'category', 'unit', 'current_stock', 'minimum_stock'],
                ],
                'links',
                'meta',
            ])
            ->assertJsonPath('meta.per_page', 3);
    }

    public function test_supply_order_api_requires_idempotency_key_and_is_idempotent(): void
    {
        $rs = Customer::factory()->create(['name' => 'RSUD Malang']);
        $sku = Ingredient::factory()->create(['name' => 'Wortel', 'unit' => 'kg', 'selling_price' => 12000]);

        Sanctum::actingAs($this->admin, ['supply-orders:create']);

        $payload = [
            'customer_id' => $rs->id,
            'external_po_number' => 'PO-API-001',
            'delivery_date' => now()->addDay()->format('Y-m-d'),
            'items' => [
                ['ingredient_id' => $sku->id, 'quantity' => 5],
            ],
        ];

        $this->postJson('/api/v1/supply-orders', $payload)
            ->assertStatus(400)
            ->assertJsonPath('message', 'Header Idempotency-Key wajib diisi.');

        $key = (string) Str::uuid();
        $first = $this->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/supply-orders', $payload)
            ->assertStatus(201);

        $second = $this->withHeaders(['Idempotency-Key' => $key])
            ->postJson('/api/v1/supply-orders', $payload)
            ->assertStatus(201)
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('supply_orders', 1);
    }

    public function test_logout_revokes_token(): void
    {
        $token = $this->admin->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/logout');

        $response->assertOk()
            ->assertJsonPath('message', 'Logout berhasil.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
