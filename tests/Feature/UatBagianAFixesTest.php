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
            ->assertDontSee('id="btn-edit-order"', false)
            ->assertDontSee('id="btn-cancel-order"', false)
            ->assertSee('Pesanan selesai (terkunci)');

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
            ->assertDontSee('onchange="this.form.submit()"', false)
            ->assertSee('Terapkan');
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
            ->assertSee('Saldo Stok Saat Ini (Read-Only)')
            ->assertDontSee('name="current_stock"', false);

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
        $response->assertOk();
        $response->assertSee('Saldo Berjalan');
        $response->assertSee('30,00 kg');
        $response->assertSee('29,00 kg');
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
        $response->assertSee('Permintaan reset kata sandi tidak dapat diproses:');
        $response->assertSee('Kata sandi baru minimal harus terdiri dari 10 karakter.');
        $response->assertDontSee('The password field must be at least 10 characters.');
        $response->assertSee('Otomatis Sistem');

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
            ->assertDontSee(route('owner.nutrition.index'));

        $this->actingAs($admin)->get(route('owner.reports.index'))
            ->assertOk()
            ->assertDontSee(route('owner.nutrition.index'));

        // Owner tetap melihat tautan Evaluasi Gizi
        $this->actingAs($owner)->get(route('owner.reports.index'))
            ->assertOk()
            ->assertSee(route('owner.nutrition.index'));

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

        // Mutasi Terbaru harus tampil sebelum Mutasi Lama, dengan saldo berjalan tetap akurat (kolom Saldo Berjalan sebelum Catatan)
        $this->actingAs($admin)->get(route('stock-cards.index', ['ingredient_id' => $ingredient->id]))
            ->assertOk()
            ->assertSeeInOrder(['29,00 kg', 'Mutasi Terbaru', '30,00 kg', 'Mutasi Lama']);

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
            ->assertSee('Google SSO')
            ->assertDontSee(route('admin.users.reset-password', $googleStaff));

        PasswordResetRequest::create([
            'user_id' => $googleStaff->id,
            'email' => $googleStaff->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $this->actingAs($admin)->get(route('admin.password-resets.index'))
            ->assertOk()
            ->assertSee('Google Terhubung')
            ->assertSee('Masuk via Google')
            ->assertSee('Otomatis Sistem');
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
            ->assertSee('Saldo Awal pendaftaran master bahan baku.')
            ->assertSee('7,00 kg');
    }
}
