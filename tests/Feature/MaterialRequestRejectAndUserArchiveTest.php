<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MaterialRequestRejectAndUserArchiveTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(UserRole $role, UserStatus $status = UserStatus::Aktif, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'status' => $status,
            'password' => Hash::make('RahasiaUji123!'),
        ], $overrides));
    }

    public function test_01_gudang_can_reject_pending_material_request_with_reason_without_changing_stock_or_plan(): void
    {
        $gudang = $this->createUser(UserRole::Gudang, UserStatus::Aktif, ['name' => 'Petugas Gudang Uji']);
        $produksi = $this->createUser(UserRole::Produksi, UserStatus::Aktif, ['name' => 'Petugas Produksi Uji']);
        $admin = $this->createUser(UserRole::Admin);
        $owner = $this->createUser(UserRole::Owner);

        $ingredient = Ingredient::create([
            'name' => 'Beras Uji Tolak',
            'category' => 'Bahan Pokok',
            'unit' => 'kg',
            'current_stock' => 30,
            'minimum_stock' => 5,
            'standard_price' => 14000,
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Menu Uji Tolak',
            'selling_price' => 25000,
            'is_active' => true,
        ]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-TEST-REJECT-001',
            'plan_date' => now()->toDateString(),
            'production_date' => now()->addDay()->toDateString(),
            'status' => ProductionPlanStatus::Scheduled,
            'created_by' => $produksi->id,
        ]);
        $plan->details()->create([
            'product_id' => $product->id,
            'planned_quantity' => 20,
        ]);

        $mr = MaterialRequest::create([
            'production_plan_id' => $plan->id,
            'requested_by' => $produksi->id,
            'request_date' => now()->toDateString(),
            'status' => 'pending',
            'notes' => 'Permintaan uji untuk ditolak',
        ]);
        $detail = $mr->details()->create([
            'ingredient_id' => $ingredient->id,
            'requested_quantity' => 10,
            'approved_quantity' => 0,
            'issued_quantity' => 0,
            'unit' => 'kg',
        ]);

        // Role tidak berhak (Produksi & Owner) ditolak 403
        foreach ([$produksi, $owner] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->post(route('material-requests.reject', $mr), [
                    'rejection_reason' => 'Stok tidak mencukupi di gudang.',
                ])
                ->assertForbidden();
        }

        // Alasan wajib diisi
        $this->actingAs($gudang)
            ->from(route('material-requests.show', $mr))
            ->post(route('material-requests.reject', $mr), [
                'rejection_reason' => '',
            ])
            ->assertRedirect(route('material-requests.show', $mr))
            ->assertSessionHasErrors('rejection_reason');

        $this->assertTrue($mr->fresh()->isPending());

        // Gudang menolak dengan alasan sah
        $reason = 'Stok gudang tidak mencukupi untuk 10 kg beras hari ini.';
        $this->actingAs($gudang)
            ->post(route('material-requests.reject', $mr), [
                'rejection_reason' => $reason,
            ])
            ->assertRedirect(route('material-requests.show', $mr));

        $mr->refresh();
        $this->assertTrue($mr->isRejected());
        $this->assertSame($gudang->id, $mr->rejected_by);
        $this->assertNotNull($mr->rejected_at);
        $this->assertSame($reason, $mr->rejection_reason);

        // Stok tidak berubah dan tidak ada transaksi stok keluar
        $this->assertEquals(30.0, (float) $ingredient->fresh()->current_stock);
        $this->assertSame(0, IngredientStockTransaction::where('reference_type', 'material_request')->where('reference_id', $mr->id)->count());

        // Rencana produksi tidak dihapus dan detail tetap utuh
        $this->assertDatabaseHas('production_plans', ['id' => $plan->id, 'deleted_at' => null]);
        $this->assertEquals(20, (int) $plan->fresh()->details()->first()->planned_quantity);

        // MR yang sudah ditolak tidak dapat diverifikasi/dikeluarkan maupun ditolak dua kali
        $this->actingAs($gudang)
            ->from(route('material-requests.show', $mr))
            ->post(route('material-requests.verify', $mr), [
                'items' => [['detail_id' => $detail->id, 'issued_quantity' => 5]],
            ])
            ->assertSessionHasErrors('status');
        $this->assertEquals(30.0, (float) $ingredient->fresh()->current_stock);

        $this->actingAs($gudang)
            ->from(route('material-requests.show', $mr))
            ->post(route('material-requests.reject', $mr), [
                'rejection_reason' => 'Penolakan kedua yang harus gagal',
            ])
            ->assertSessionHasErrors('status');

        // Produksi, Admin, Owner, Gudang melihat status Ditolak & alasan serta filter Ditolak bekerja
        foreach ([$produksi, $admin, $owner, $gudang] as $viewer) {
            $this->actingAs($viewer)
                ->get(route('material-requests.show', $mr))
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('MaterialRequests/Show')
                    ->where('materialRequest.id', $mr->id)
                    ->where('materialRequest.status', 'rejected')
                    ->where('materialRequest.status_label', 'Ditolak')
                    ->where('materialRequest.rejection_reason', $reason)
                    ->where('materialRequest.rejected_by', 'Petugas Gudang Uji')
                );

            $this->actingAs($viewer)
                ->get(route('material-requests.index', ['status' => 'rejected']))
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('MaterialRequests/Index')
                    ->where('filters.status', 'rejected')
                    ->where('materialRequests.data.0.code', '#MR-'.str_pad((string) $mr->id, 4, '0', STR_PAD_LEFT))
                    ->where('materialRequests.data.0.status_label', 'Ditolak')
                );
        }

        // Detail rencana produksi menampilkan status permintaan ditolak
        $this->actingAs($produksi)
            ->get(route('production-plans.show', $plan))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Show')
                ->where('plan.pending_mr', null)
                ->where('plan.approved_mr', null)
                ->where('plan.rejected_mr.id', $mr->id)
                ->where('plan.rejected_mr.rejection_reason', $reason)
            );

        $show = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/ProductionPlans/Show.tsx')));
        $this->assertStringContainsString('Permintaan terakhir ditolak', $show);
    }

    public function test_02_approved_material_request_cannot_be_rejected(): void
    {
        $gudang = $this->createUser(UserRole::Gudang);
        $produksi = $this->createUser(UserRole::Produksi);

        $ingredient = Ingredient::create([
            'name' => 'Gula Uji Approved',
            'category' => 'Bahan Pokok',
            'unit' => 'kg',
            'current_stock' => 20,
            'minimum_stock' => 2,
            'standard_price' => 16000,
            'is_active' => true,
        ]);

        $mr = MaterialRequest::create([
            'production_plan_id' => null,
            'requested_by' => $produksi->id,
            'verified_by' => $gudang->id,
            'request_date' => now()->toDateString(),
            'status' => 'approved',
        ]);
        $mr->details()->create([
            'ingredient_id' => $ingredient->id,
            'requested_quantity' => 2,
            'approved_quantity' => 2,
            'issued_quantity' => 2,
            'unit' => 'kg',
        ]);

        $this->actingAs($gudang)
            ->from(route('material-requests.show', $mr))
            ->post(route('material-requests.reject', $mr), [
                'rejection_reason' => 'Mencoba menolak MR yang sudah selesai',
            ])
            ->assertSessionHasErrors('status');

        $this->assertTrue($mr->fresh()->isApproved());
        $this->assertNull($mr->fresh()->rejected_by);
    }

    public function test_03_backend_rejects_material_request_for_completed_or_cancelled_plan_while_standalone_succeeds(): void
    {
        $produksi = $this->createUser(UserRole::Produksi);
        $ingredient = Ingredient::create([
            'name' => 'Minyak Uji Rencana',
            'category' => 'Bahan Pokok',
            'unit' => 'L',
            'current_stock' => 15,
            'minimum_stock' => 3,
            'standard_price' => 20000,
            'is_active' => true,
        ]);

        $completedPlan = ProductionPlan::create([
            'plan_number' => 'PLN-TEST-DONE-001',
            'plan_date' => now()->subDays(2)->toDateString(),
            'production_date' => now()->subDay()->toDateString(),
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $produksi->id,
        ]);

        $cancelledPlan = ProductionPlan::create([
            'plan_number' => 'PLN-TEST-CANCEL-001',
            'plan_date' => now()->subDay()->toDateString(),
            'production_date' => now()->toDateString(),
            'status' => ProductionPlanStatus::Cancelled,
            'created_by' => $produksi->id,
        ]);

        // Submit paksa ke rencana Selesai -> ditolak validasi bahasa Indonesia, 0 MR tercipta
        $this->actingAs($produksi)
            ->from(route('material-requests.create'))
            ->post(route('material-requests.store'), [
                'production_plan_id' => $completedPlan->id,
                'request_date' => now()->toDateString(),
                'items' => [['ingredient_id' => $ingredient->id, 'requested_quantity' => 2, 'unit' => 'L']],
            ])
            ->assertRedirect(route('material-requests.create'))
            ->assertSessionHasErrors('production_plan_id');

        // Submit paksa ke rencana Dibatalkan -> ditolak validasi bahasa Indonesia, 0 MR tercipta
        $this->actingAs($produksi)
            ->from(route('material-requests.create'))
            ->post(route('material-requests.store'), [
                'production_plan_id' => $cancelledPlan->id,
                'request_date' => now()->toDateString(),
                'items' => [['ingredient_id' => $ingredient->id, 'requested_quantity' => 2, 'unit' => 'L']],
            ])
            ->assertRedirect(route('material-requests.create'))
            ->assertSessionHasErrors('production_plan_id');

        $this->assertDatabaseCount('material_requests', 0);

        // Permintaan Mandiri tanpa rencana tetap berhasil
        $resp = $this->actingAs($produksi)->post(route('material-requests.store'), [
            'production_plan_id' => '',
            'request_date' => now()->toDateString(),
            'notes' => 'Permintaan mandiri darurat',
            'items' => [['ingredient_id' => $ingredient->id, 'requested_quantity' => 2, 'unit' => 'L']],
        ]);

        $mr = MaterialRequest::firstOrFail();
        $resp->assertRedirect(route('material-requests.show', $mr));
        $this->assertNull($mr->production_plan_id);
    }

    public function test_04_archive_staff_guards_session_token_revocation_and_restore_flow(): void
    {
        $admin = $this->createUser(UserRole::Admin, UserStatus::Aktif, [
            'name' => 'Admin Utama Uji',
            'email' => 'admin.utama.uji@contoh.id',
        ]);
        $activeStaff = $this->createUser(UserRole::Gudang, UserStatus::Aktif, [
            'name' => 'Staf Aktif Uji',
            'email' => 'staf.aktif.uji@contoh.id',
        ]);
        $inactiveStaff = $this->createUser(UserRole::Produksi, UserStatus::TidakAktif, [
            'name' => 'Staf Nonaktif Uji',
            'email' => 'staf.nonaktif.uji@contoh.id',
            'remember_token' => 'token-lama-123',
        ]);

        // Buat API token Sanctum dan sesi DB untuk staf nonaktif
        $inactiveStaff->createToken('uji-token');
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->insert([
                'id' => 'sess-uji-arsip-001',
                'user_id' => $inactiveStaff->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => base64_encode('a:0:{}'),
                'last_activity' => time(),
            ]);
        }

        // 1. Admin tidak bisa mengarsipkan dirinya sendiri
        $this->actingAs($admin)
            ->delete(route('admin.users.archive', $admin))
            ->assertSessionHasErrors('archive');
        $this->assertNull($admin->fresh()->deleted_at);

        // 2. Akun Aktif tidak bisa langsung diarsipkan (harus dinonaktifkan dulu)
        $this->actingAs($admin)
            ->delete(route('admin.users.archive', $activeStaff))
            ->assertSessionHasErrors('archive');
        $this->assertNull($activeStaff->fresh()->deleted_at);

        // 3. Perlindungan Admin aktif terakhir: tidak boleh dinonaktifkan/diturunkan
        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => UserRole::Gudang->value,
                'status' => UserStatus::Aktif->value,
            ])
            ->assertSessionHasErrors('status');
        $this->assertSame(UserRole::Admin, $admin->fresh()->role);

        // 4. Tombol Arsipkan tampil pada tab Nonaktif untuk staf Nonaktif
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['status' => 'tidak_aktif']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Admin/Users/Index')
                ->where('users.data.0.name', 'Staf Nonaktif Uji')
                ->where('users.data.0.is_archived', false)
                ->where('users.data.0.status', 'tidak_aktif')
            );

        // 5. Arsipkan akun Nonaktif -> soft delete, token & sesi & remember_token dicabut
        $this->actingAs($admin)
            ->delete(route('admin.users.archive', $inactiveStaff), [
                'archive_reason' => 'Staf uji selesai bertugas',
            ])
            ->assertRedirect(route('admin.users.index', ['status' => 'archived']));

        $archived = User::withTrashed()->findOrFail($inactiveStaff->id);
        $this->assertNotNull($archived->deleted_at);
        $this->assertSame($admin->id, $archived->archived_by);
        $this->assertSame('Staf uji selesai bertugas', $archived->archive_reason);
        $this->assertNull($archived->remember_token);
        $this->assertSame(0, $archived->tokens()->count());
        if (Schema::hasTable('sessions')) {
            $this->assertSame(0, DB::table('sessions')->where('user_id', $archived->id)->count());
        }

        // 6. Akun terarsip tidak bisa login
        auth()->logout();
        $this->post(route('login'), [
            'email' => 'staf.nonaktif.uji@contoh.id',
            'password' => 'RahasiaUji123!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // 7. Akun terarsip ditolak 403 untuk edit, reset, toggle-status, dan arsip ulang
        $this->actingAs($admin)->get(route('admin.users.edit', $archived))->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.users.toggle-status', $archived))->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.users.archive', $archived))->assertForbidden();

        // 8. Hitungan tab akurat: Aktif=2 (admin + activeStaff), Nonaktif=0, Terarsip=1, Semua=3
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['status' => 'archived']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Admin/Users/Index')
                ->where('tabCounts', ['aktif' => 2, 'tidak_aktif' => 0, 'archived' => 1, 'all' => 3])
                ->where('users.data.0.name', 'Staf Nonaktif Uji')
                ->where('users.data.0.is_archived', true)
            );

        // 9. Pulihkan -> kembali berstatus Nonaktif (bukan langsung Aktif)
        $this->actingAs($admin)
            ->patch(route('admin.users.restore', $archived))
            ->assertRedirect(route('admin.users.index', ['status' => UserStatus::TidakAktif->value]));

        $restored = User::findOrFail($archived->id);
        $this->assertNull($restored->deleted_at);
        $this->assertNull($restored->archived_by);
        $this->assertNull($restored->archive_reason);
        $this->assertSame(UserStatus::TidakAktif, $restored->status);
    }

    public function test_05_non_admin_cannot_archive_staff(): void
    {
        $gudang = $this->createUser(UserRole::Gudang);
        $inactive = $this->createUser(UserRole::Produksi, UserStatus::TidakAktif);

        $this->actingAs($gudang)
            ->delete(route('admin.users.archive', $inactive))
            ->assertForbidden();

        $this->assertNull($inactive->fresh()->deleted_at);
    }
}
