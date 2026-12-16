<?php

namespace Tests\Feature;

use App\Enums\PasswordResetStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\PasswordResetRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UatBagianAFixesTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::Aktif,
        ]);
    }

    public function test_a11_delivered_and_cancelled_catering_orders_cannot_be_edited_or_reverted(): void
    {
        $admin = $this->createAdmin();
        $customer = Customer::factory()->create();

        $deliveredOrder = CateringOrder::create([
            'order_number' => 'ORD-20261212-9001',
            'customer_id' => $customer->id,
            'created_by' => $admin->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDay()->toDateString(),
            'status' => 'delivered',
            'total_amount' => 310000,
        ]);

        // Halaman detail menyembunyikan tombol edit & batal
        $this->actingAs($admin)->get(route('catering-orders.show', $deliveredOrder))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('CateringOrders/Show')
                ->where('order.status', 'delivered')
            );
        $this->assertStringContainsString(
            'Pesanan selesai (terkunci)',
            (string) file_get_contents(resource_path('js/Pages/CateringOrders/Show.tsx'))
        );

        // Akses halaman edit ditolak (redirect ke show dengan error)
        $this->actingAs($admin)->get(route('catering-orders.edit', $deliveredOrder))
            ->assertRedirect(route('catering-orders.show', $deliveredOrder))
            ->assertSessionHasErrors('status');

        // Submit update status mundur ke processing ditolak
        $this->actingAs($admin)->patch(route('catering-orders.update-status', $deliveredOrder), [
            'status' => 'processing',
        ])->assertSessionHasErrors('status');

        $this->assertSame('delivered', $deliveredOrder->fresh()->status);

        // Daftar pesanan tidak lagi memakai onchange auto-submit di input tanggal
        $this->actingAs($admin)->get(route('catering-orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('CateringOrders/Index'));
        $indexSource = (string) file_get_contents(resource_path('js/Pages/CateringOrders/Index.tsx'));
        $this->assertStringNotContainsString('this.form.submit()', $indexSource);
        $this->assertStringContainsString('Terapkan', $indexSource);
    }

    public function test_a08_and_a09_ingredient_edit_locks_current_stock_and_provides_csv_template(): void
    {
        $admin = $this->createAdmin();
        $ingredient = Ingredient::factory()->create([
            'name' => 'Beras Uji',
            'unit' => 'kg',
            'current_stock' => 20,
            'minimum_stock' => 5,
            'is_active' => true,
        ]);

        // Form edit tidak punya input editable current_stock
        $this->actingAs($admin)->get(route('ingredients.edit', $ingredient))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Ingredients/Edit')
                ->where('ingredient.id', $ingredient->id)
            );

        $ingredientFormSource = (string) file_get_contents(resource_path('js/Pages/Ingredients/IngredientForm.tsx'));
        $this->assertStringContainsString('Saldo Stok Saat Ini (Read-Only)', $ingredientFormSource);
        $this->assertStringContainsString('id="current_stock_display"', $ingredientFormSource);

        // Submit PUT mencoba ubah current_stock ke 21 -> diabaikan, stok tetap 20
        $this->actingAs($admin)->put(route('ingredients.update', $ingredient), [
            'name' => 'Beras Uji',
            'category' => 'Bahan Pokok',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'current_stock' => 21,
            'is_active' => '1',
        ])->assertRedirect(route('ingredients.index'));

        $this->assertEquals(20.0, (float) $ingredient->fresh()->current_stock);

        // Template CSV tersedia untuk diunduh
        $templateResponse = $this->actingAs($admin)->get(route('ingredients.import.template'));
        $templateResponse->assertOk();
        $content = $templateResponse->streamedContent();
        $this->assertStringContainsString('name,category,unit,minimum_stock,current_stock,price_per_unit', $content);
    }

    public function test_a15_stock_card_displays_running_balance_column(): void
    {
        $admin = $this->createAdmin();
        $ingredient = Ingredient::factory()->create([
            'name' => 'Gula Pasir',
            'unit' => 'kg',
            'current_stock' => 29,
            'is_active' => true,
        ]);

        // Saldo awal 20 -> Masuk +10 (30) -> Penyesuaian -1 (29)
        IngredientStockTransaction::create([
            'ingredient_id' => $ingredient->id,
            'transaction_type' => 'in',
            'quantity' => 10,
            'transaction_date' => now()->subDay()->toDateString(),
            'notes' => 'Penerimaan PO',
            'created_by' => $admin->id,
        ]);
        IngredientStockTransaction::create([
            'ingredient_id' => $ingredient->id,
            'transaction_type' => 'adjustment',
            'quantity' => -1,
            'transaction_date' => now()->toDateString(),
            'notes' => 'Opname fisik',
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($admin)->get(route('stock-cards.index', ['ingredient_id' => $ingredient->id]));
        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('StockCards/Index')
                ->where('transactions.data', function ($items): bool {
                    $balances = collect($items)->pluck('balance_after')->map(fn ($v): float => (float) $v)->all();

                    return in_array(30.0, $balances, true) && in_array(29.0, $balances, true);
                })
            );
        $this->assertStringContainsString(
            'Saldo Berjalan',
            (string) file_get_contents(resource_path('js/Pages/StockCards/Index.tsx'))
        );
    }

    public function test_a19_password_reset_page_displays_validation_errors_and_random_generator(): void
    {
        $admin = $this->createAdmin();
        $staff = User::factory()->create([
            'role' => UserRole::Gudang,
            'status' => UserStatus::Aktif,
        ]);
        $resetRequest = PasswordResetRequest::create([
            'user_id' => $staff->id,
            'email' => $staff->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        // Submit kata sandi lemah -> redirect dengan error yang tampil jelas di halaman
        $response = $this->actingAs($admin)
            ->followingRedirects()
            ->from(route('admin.password-resets.index'))
            ->put(route('admin.password-resets.approve', $resetRequest), [
                'password' => 'lemah',
                'password_confirmation' => 'lemah',
            ]);

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/PasswordResets/Index')
            ->where('errors.password', 'Kata sandi baru minimal harus terdiri dari 10 karakter.')
        );
        $response->assertDontSee('The password field must be at least 10 characters.');

        $requestListSource = (string) file_get_contents(resource_path('js/Pages/Admin/AccountRequests/Index.tsx'));
        $resetIndexSource = (string) file_get_contents(resource_path('js/Pages/Admin/PasswordResets/Index.tsx'));
        $this->assertStringContainsString('Permintaan reset kata sandi tidak dapat diproses:', $requestListSource);
        $this->assertStringContainsString('Otomatis Sistem', $resetIndexSource);

        // Mode otomatis di server: Admin tidak perlu mengetik kata sandi manual
        $autoResponse = $this->actingAs($admin)
            ->put(route('admin.password-resets.approve', $resetRequest), [
                'mode' => 'auto',
            ]);

        $autoResponse->assertRedirect(route('admin.password-resets.index'));
        $autoResponse->assertSessionHas('generated_password');

        $generatedPassword = (string) session('generated_password');
        $this->assertSame(12, strlen($generatedPassword));
        $this->assertTrue(Hash::check($generatedPassword, $staff->fresh()->password));
    }

    public function test_a22_admin_does_not_see_owner_only_nutrition_links_and_sitemap_redirects_work(): void
    {
        $admin = $this->createAdmin();
        $owner = User::factory()->create([
            'role' => UserRole::Owner,
            'status' => UserStatus::Aktif,
        ]);

        // Admin tidak melihat tautan Evaluasi Gizi di Monitoring & Laporan
        $this->actingAs($admin)->get(route('owner.production-monitoring.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Owner/ProductionMonitoring')
                ->where('auth.user.role', 'admin')
            );

        $this->actingAs($admin)->get(route('owner.reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Reports/Hub')
                ->where('auth.user.role', 'admin')
            );

        // Owner tetap melihat tautan Evaluasi Gizi (bersyarat auth.user?.role === 'owner' di TSX)
        $this->actingAs($owner)->get(route('owner.reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Reports/Hub')
                ->where('auth.user.role', 'owner')
            );

        foreach (['Owner/ProductionMonitoring.tsx', 'Reports/Hub.tsx'] as $tsx) {
            $source = (string) file_get_contents(resource_path("js/Pages/{$tsx}"));
            $this->assertStringContainsString("auth.user?.role === 'owner'", $source);
            $this->assertStringContainsString("route('owner.nutrition.index')", $source);
        }

        // Sitemap & redirect /tentang -> /tentang-foodflow, /fitur -> /fitur-foodflow
        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('/tentang-foodflow')
            ->assertSee('/fitur-foodflow')
            ->assertDontSee('/tentang</loc>', false)
            ->assertDontSee('/fitur</loc>', false);

        $this->get('/tentang')->assertRedirect('/tentang-foodflow');
        $this->get('/fitur')->assertRedirect('/fitur-foodflow');
    }

    public function test_stock_card_orders_newest_first_and_google_accounts_hide_manual_reset_button(): void
    {
        $admin = $this->createAdmin();
        $ingredient = Ingredient::factory()->create([
            'name' => 'Tepung Terigu',
            'unit' => 'kg',
            'current_stock' => 29,
            'is_active' => true,
        ]);

        IngredientStockTransaction::create([
            'ingredient_id' => $ingredient->id,
            'transaction_type' => 'in',
            'quantity' => 10,
            'transaction_date' => now()->subDays(2)->toDateString(),
            'notes' => 'Mutasi Lama',
            'created_by' => $admin->id,
        ]);
        IngredientStockTransaction::create([
            'ingredient_id' => $ingredient->id,
            'transaction_type' => 'adjustment',
            'quantity' => -1,
            'transaction_date' => now()->toDateString(),
            'notes' => 'Mutasi Terbaru',
            'created_by' => $admin->id,
        ]);

        // Mutasi Terbaru harus tampil sebelum Mutasi Lama, dengan saldo berjalan tetap akurat
        $this->actingAs($admin)->get(route('stock-cards.index', ['ingredient_id' => $ingredient->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('StockCards/Index')
                ->where('transactions.data.0.notes', 'Mutasi Terbaru')
                ->where('transactions.data.0.balance_after', fn ($v): bool => (float) $v === 29.0)
                ->where('transactions.data.1.notes', 'Mutasi Lama')
                ->where('transactions.data.1.balance_after', fn ($v): bool => (float) $v === 30.0)
            );

        // User Google Terhubung tidak menampilkan tombol Reset Password di Kelola Staf & menampilkan metode login di antrean reset
        $googleStaff = User::factory()->create([
            'name' => 'Staf Google',
            'email' => 'staf.google@gmail.com',
            'google_id' => 'google-uid-999',
            'role' => UserRole::Gudang,
            'status' => UserStatus::Aktif,
        ]);

        $this->actingAs($admin)->get(route('admin.users.index', ['search' => 'staf.google@gmail.com']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->where('users.data.0.google_sso.code', 'connected')
            );

        $usersIndexSource = (string) file_get_contents(resource_path('js/Pages/Admin/Users/Index.tsx'));
        $this->assertStringContainsString("user.google_sso.code === 'connected'", $usersIndexSource);
        $this->assertStringContainsString('Google SSO', $usersIndexSource);

        PasswordResetRequest::create([
            'user_id' => $googleStaff->id,
            'email' => $googleStaff->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $this->actingAs($admin)->get(route('admin.password-resets.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/PasswordResets/Index')
                ->where('requests.data.0.google_connected', true)
            );

        $requestListSource = (string) file_get_contents(resource_path('js/Pages/Admin/AccountRequests/Index.tsx'));
        $resetIndexSource = (string) file_get_contents(resource_path('js/Pages/Admin/PasswordResets/Index.tsx'));
        $this->assertStringContainsString('Google Terhubung', $requestListSource);
        $this->assertStringContainsString('Masuk via Google', $resetIndexSource);
        $this->assertStringContainsString('Otomatis Sistem', $resetIndexSource);
    }

    public function test_a09_export_pdf_downloads_real_pdf_file_via_dompdf(): void
    {
        $admin = $this->createAdmin();
        Ingredient::factory()->create([
            'name' => 'Beras PDF Uji',
            'unit' => 'kg',
            'current_stock' => 15,
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)->get(route('export.data', ['module' => 'ingredients', 'format' => 'pdf']));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', strtolower((string) $response->headers->get('Content-Type')));
        $this->assertStringContainsString('.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    public function test_a15_creating_ingredient_with_initial_stock_logs_saldo_awal_mutation_in_stock_card(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)->post(route('ingredients.store'), [
            'name' => 'Garam Dapur Uji',
            'category' => 'Bumbu',
            'unit' => 'kg',
            'minimum_stock' => 2,
            'current_stock' => 7,
            'standard_price' => 5000,
            'is_active' => '1',
        ])->assertRedirect(route('ingredients.index'));

        $ingredient = Ingredient::where('name', 'Garam Dapur Uji')->firstOrFail();

        $this->assertDatabaseHas('ingredient_stock_transactions', [
            'ingredient_id' => $ingredient->id,
            'transaction_type' => 'in',
            'quantity' => 7,
            'reference_type' => 'initial_stock',
            'reference_id' => $ingredient->id,
        ]);

        $this->actingAs($admin)->get(route('stock-cards.index', ['ingredient_id' => $ingredient->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('StockCards/Index')
                ->where('transactions.data.0.notes', 'Saldo Awal pendaftaran master bahan baku.')
                ->where('transactions.data.0.quantity', fn ($v): bool => (float) $v === 7.0)
                ->where('transactions.data.0.unit', 'kg')
            );
    }
}
