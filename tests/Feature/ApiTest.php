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
            'email' => ' ADMIN@ptmas.test ',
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

    public function test_password_only_login_cannot_issue_tokens_for_two_factor_accounts(): void
    {
        $this->admin->forceFill(['two_factor_secret' => 'secret', 'two_factor_confirmed_at' => now()])->save();

        foreach (['/api/login', '/api/v1/login'] as $path) {
            $this->postJson($path, ['email' => $this->admin->email, 'password' => 'password'])
                ->assertForbidden()
                ->assertJsonPath('message', 'Akun dengan autentikasi dua faktor (2FA) tidak dapat login API hanya dengan kata sandi.');
        }
        $this->assertCount(0, $this->admin->tokens);
    }

    public function test_inactive_accounts_cannot_use_existing_tokens_on_either_api_prefix(): void
    {
        $token = $this->admin->createToken('existing', ['ingredients:read'])->plainTextToken;
        $this->admin->update(['status' => UserStatus::TidakAktif]);

        foreach (['/api/ingredients', '/api/v1/ingredients'] as $path) {
            $this->withToken($token)->get($path)->assertForbidden()
                ->assertJsonPath('message', 'Akun Anda sedang nonaktif atau diarsipkan.');
        }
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

    public function test_authenticated_can_list_ingredients_with_pagination_and_role_isolation(): void
    {
        Ingredient::factory()->count(5)->create(['is_active' => true, 'current_stock' => 25, 'minimum_stock' => 5]);

        $owner = User::factory()->superAdmin()->create();
        Sanctum::actingAs($owner, ['ingredients:read']);
        $this->getJson('/api/v1/ingredients?per_page=3&sort=-current_stock')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'category', 'unit', 'current_stock', 'minimum_stock', 'is_low_stock'],
                ],
                'links',
                'meta',
            ])
            ->assertJsonPath('meta.per_page', 3);

        // Admin operasional hanya menerima katalog tanpa saldo stok maupun harga beli, serta tidak boleh sort stok.
        Sanctum::actingAs($this->admin, ['ingredients:read']);
        $adminResponse = $this->getJson('/api/v1/ingredients?per_page=3')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 3);
        $this->assertArrayNotHasKey('current_stock', $adminResponse->json('data.0'));
        $this->assertArrayNotHasKey('minimum_stock', $adminResponse->json('data.0'));
        $this->assertArrayNotHasKey('is_low_stock', $adminResponse->json('data.0'));
        $this->assertArrayNotHasKey('price_per_unit', $adminResponse->json('data.0'));
        $this->getJson('/api/v1/ingredients?sort=current_stock')->assertUnprocessable();

        // Gudang melihat saldo stok tetapi bebas harga beli.
        $gudang = User::factory()->gudang()->create();
        Sanctum::actingAs($gudang, ['ingredients:read']);
        $gudangResponse = $this->getJson('/api/v1/ingredients?per_page=3')->assertOk();
        $this->assertArrayHasKey('current_stock', $gudangResponse->json('data.0'));
        $this->assertArrayNotHasKey('price_per_unit', $gudangResponse->json('data.0'));
    }

    public function test_supply_order_api_requires_idempotency_key_and_is_idempotent(): void
    {
        $rs = Customer::factory()->create(['name' => 'RSUD Malang']);
        $sku = Ingredient::factory()->create(['name' => 'Wortel', 'unit' => 'kg', 'selling_price' => 12000]);

        $this->publishTestPrices([$sku->id => 12000]);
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
            ->assertJsonPath('message', 'Header Idempotency-Key wajib diisi (maksimal 64 karakter).');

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
