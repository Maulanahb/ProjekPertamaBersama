<?php

namespace Tests\Feature;

use App\Enums\AccountRequestStatus;
use App\Enums\PasswordResetStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AccountRequest;
use App\Models\Ingredient;
use App\Models\PasswordResetRequest;
use App\Models\User;
use App\Services\DemoRoleSwitcherService;
use Database\Seeders\E2ETestUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoRoleSwitcherTest extends TestCase
{
    use RefreshDatabase;

    private User $demoAdmin;

    private User $demoGudang;

    private User $demoProduksi;

    private User $demoOwner;

    private User $demoInactive;

    private User $realAdmin;

    private User $realGudang;

    protected function setUp(): void
    {
        parent::setUp();

        config(['demo.role_switcher' => true]);

        $this->seed(E2ETestUserSeeder::class);

        $this->demoAdmin = User::where('email', 'demo.admin@foodflow.test')->firstOrFail();
        $this->demoGudang = User::where('email', 'demo.gudang@foodflow.test')->firstOrFail();
        $this->demoProduksi = User::where('email', 'demo.produksi@foodflow.test')->firstOrFail();
        $this->demoOwner = User::where('email', 'demo.owner@foodflow.test')->firstOrFail();
        $this->demoInactive = User::where('email', 'demo.inactive@foodflow.test')->firstOrFail();

        $this->realAdmin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::Aktif,
            'is_demo' => false,
        ]);

        $this->realGudang = User::factory()->create([
            'role' => UserRole::Gudang,
            'status' => UserStatus::Aktif,
            'is_demo' => false,
        ]);
    }

    public function test_1_guest_cannot_switch_role(): void
    {
        $response = $this->post(route('demo.switch-role'), ['role' => 'gudang']);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_2_real_admin_and_real_staff_cannot_see_switcher_and_get_403_on_endpoint(): void
    {
        $adminDashboard = $this->actingAs($this->realAdmin)->get(route('admin.dashboard'));
        $adminDashboard->assertOk();
        $adminDashboard->assertDontSee('demo-role-switcher-select', false);
        $adminDashboard->assertDontSee('Mode Demo — Role:');

        $this->actingAs($this->realAdmin)
            ->post(route('demo.switch-role'), ['role' => 'gudang'])
            ->assertForbidden();

        $gudangDashboard = $this->actingAs($this->realGudang)->get(route('gudang.dashboard'));
        $gudangDashboard->assertOk();
        $gudangDashboard->assertDontSee('demo-role-switcher-select', false);

        $this->actingAs($this->realGudang)
            ->post(route('demo.switch-role'), ['role' => 'admin'])
            ->assertForbidden();
    }

    public function test_3_feature_flag_disabled_hides_ui_and_rejects_endpoint(): void
    {
        config(['demo.role_switcher' => false]);

        $dashboard = $this->actingAs($this->demoAdmin)->get(route('admin.dashboard'));
        $dashboard->assertOk();
        $dashboard->assertDontSee('demo-role-switcher-select', false);
        $dashboard->assertDontSee('Mode Demo — Role:');

        $this->actingAs($this->demoAdmin)
            ->post(route('demo.switch-role'), ['role' => 'gudang'])
            ->assertForbidden();

        $this->assertAuthenticatedAs($this->demoAdmin);
    }

    public function test_4_5_6_12_demo_admin_can_switch_sequentially_and_preserves_original_user_without_mutating_db_role(): void
    {
        // Mulai sebagai demo.admin -> switch ke Gudang
        $toGudang = $this->actingAs($this->demoAdmin)
            ->post(route('demo.switch-role'), ['role' => 'gudang']);

        $toGudang->assertRedirect(route('gudang.dashboard'));
        $toGudang->assertSessionHas('success', 'Mode demo: Anda sekarang sebagai Gudang.');
        $this->assertAuthenticatedAs($this->demoGudang);
        $this->assertSame(UserRole::Gudang, auth()->user()->role);
        $this->assertSame($this->demoAdmin->id, session(DemoRoleSwitcherService::SESSION_KEY.'.original_user_id'));
        $this->assertTrue(session(DemoRoleSwitcherService::SESSION_KEY.'.active'));

        // Lanjut switch ke Produksi
        $toProduksi = $this->post(route('demo.switch-role'), ['role' => 'produksi']);
        $toProduksi->assertRedirect(route('produksi.dashboard'));
        $toProduksi->assertSessionHas('success', 'Mode demo: Anda sekarang sebagai Produksi.');
        $this->assertAuthenticatedAs($this->demoProduksi);
        $this->assertSame(UserRole::Produksi, auth()->user()->role);
        $this->assertSame($this->demoAdmin->id, session(DemoRoleSwitcherService::SESSION_KEY.'.original_user_id'));

        // Lanjut switch ke Owner
        $toOwner = $this->post(route('demo.switch-role'), ['role' => 'owner']);
        $toOwner->assertRedirect(route('owner.dashboard'));
        $toOwner->assertSessionHas('success', 'Mode demo: Anda sekarang sebagai Owner.');
        $this->assertAuthenticatedAs($this->demoOwner);
        $this->assertSame(UserRole::Owner, auth()->user()->role);
        $this->assertSame($this->demoAdmin->id, session(DemoRoleSwitcherService::SESSION_KEY.'.original_user_id'));

        // Switch kembali ke Admin via switcher
        $toAdmin = $this->post(route('demo.switch-role'), ['role' => 'admin']);
        $toAdmin->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($this->demoAdmin);

        // Pastikan kolom users.role di database tidak pernah diubah oleh switcher
        $this->assertSame(UserRole::Admin, $this->demoAdmin->fresh()->role);
        $this->assertSame(UserRole::Gudang, $this->demoGudang->fresh()->role);
        $this->assertSame(UserRole::Produksi, $this->demoProduksi->fresh()->role);
        $this->assertSame(UserRole::Owner, $this->demoOwner->fresh()->role);
    }

    public function test_7_other_role_dashboards_and_modules_remain_403_after_switch(): void
    {
        $this->actingAs($this->demoAdmin)
            ->post(route('demo.switch-role'), ['role' => 'gudang'])
            ->assertRedirect(route('gudang.dashboard'));

        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('owner.dashboard'))->assertForbidden();
        $this->get(route('produksi.dashboard'))->assertForbidden();
        $this->get(route('admin.users.index'))->assertForbidden();

        // Switch ke Owner -> tetap read-only seperti Owner biasa
        $this->post(route('demo.switch-role'), ['role' => 'owner'])
            ->assertRedirect(route('owner.dashboard'));

        $this->get(route('owner.dashboard'))->assertOk();
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('ingredients.create'))->assertForbidden();
        $this->get(route('catering-orders.create'))->assertForbidden();
    }

    public function test_8_direct_demo_gudang_login_cannot_escalate_to_demo_admin(): void
    {
        $dashboard = $this->actingAs($this->demoGudang)->get(route('gudang.dashboard'));
        $dashboard->assertOk();
        $dashboard->assertDontSee('demo-role-switcher-select', false);

        $this->actingAs($this->demoGudang)
            ->post(route('demo.switch-role'), ['role' => 'admin'])
            ->assertForbidden();

        $this->assertAuthenticatedAs($this->demoGudang);
    }

    public function test_9_invalid_role_returns_422_not_500_and_keeps_current_user(): void
    {
        $response = $this->actingAs($this->demoAdmin)
            ->from(route('admin.dashboard'))
            ->post(route('demo.switch-role'), ['role' => 'superadmin']);

        $response->assertStatus(302);
        $response->assertSessionHasErrors('role');
        $this->assertAuthenticatedAs($this->demoAdmin);

        // JSON request mengembalikan 422 secara eksplisit
        $jsonResponse = $this->actingAs($this->demoAdmin)
            ->postJson(route('demo.switch-role'), ['role' => 'superadmin']);

        $jsonResponse->assertUnprocessable();
        $this->assertAuthenticatedAs($this->demoAdmin);
    }

    public function test_10_inactive_or_duplicate_demo_target_fails_safely(): void
    {
        // Nonaktifkan demo.gudang (demo.inactive tidak boleh menjadi target)
        $this->demoGudang->update(['status' => UserStatus::TidakAktif]);

        $response = $this->actingAs($this->demoAdmin)
            ->post(route('demo.switch-role'), ['role' => 'gudang']);

        $response->assertRedirect(route('admin.dashboard'));
        $response->assertSessionHas('error');
        $this->assertAuthenticatedAs($this->demoAdmin);

        // Duplikat akun demo aktif untuk role yang sama juga harus gagal aman
        $this->demoGudang->update(['status' => UserStatus::Aktif]);
        User::factory()->create([
            'role' => UserRole::Gudang,
            'status' => UserStatus::Aktif,
            'is_demo' => true,
        ]);

        $dupResponse = $this->actingAs($this->demoAdmin)
            ->post(route('demo.switch-role'), ['role' => 'gudang']);

        $dupResponse->assertRedirect(route('admin.dashboard'));
        $dupResponse->assertSessionHas('error');
        $this->assertAuthenticatedAs($this->demoAdmin);
    }

    public function test_11_real_account_cannot_be_selected_as_switch_target(): void
    {
        // Hapus demo.gudang sementara realGudang (is_demo=false) tetap aktif
        $this->demoGudang->delete();

        $response = $this->actingAs($this->demoAdmin)
            ->post(route('demo.switch-role'), ['role' => 'gudang']);

        $response->assertRedirect(route('admin.dashboard'));
        $response->assertSessionHas('error');
        $this->assertAuthenticatedAs($this->demoAdmin);
        $this->assertNotEquals($this->realGudang->id, auth()->id());
    }

    public function test_13_return_action_restores_original_demo_admin_and_clears_switcher_session(): void
    {
        $this->actingAs($this->demoAdmin)
            ->post(route('demo.switch-role'), ['role' => 'produksi'])
            ->assertRedirect(route('produksi.dashboard'));

        $this->assertAuthenticatedAs($this->demoProduksi);

        $returnResponse = $this->post(route('demo.switch-role.return'));
        $returnResponse->assertRedirect(route('admin.dashboard'));
        $returnResponse->assertSessionHas('success', 'Mode demo: Anda kembali sebagai Admin.');
        $this->assertAuthenticatedAs($this->demoAdmin);
        $this->assertFalse(session()->has(DemoRoleSwitcherService::SESSION_KEY));
    }

    public function test_14_logout_clears_switcher_session_and_dashboards_redirect_to_login(): void
    {
        $this->actingAs($this->demoAdmin)
            ->post(route('demo.switch-role'), ['role' => 'owner'])
            ->assertRedirect(route('owner.dashboard'));

        $this->assertTrue(session()->has(DemoRoleSwitcherService::SESSION_KEY));

        $logout = $this->post(route('logout'));
        $logout->assertRedirect(route('welcome'));
        $this->assertGuest();
        $this->assertFalse(session()->has(DemoRoleSwitcherService::SESSION_KEY));

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('owner.dashboard'))->assertRedirect(route('login'));
        $this->get(route('gudang.dashboard'))->assertRedirect(route('login'));
    }

    public function test_15_demo_account_is_blocked_from_sensitive_and_destructive_endpoints(): void
    {
        $accountRequest = AccountRequest::create([
            'name' => 'Calon Staf Asli',
            'email' => 'calon.staf@example.com',
            'requested_role' => UserRole::Gudang,
            'phone' => '081234567890',
            'status' => AccountRequestStatus::Diajukan,
        ]);

        $resetRequest = PasswordResetRequest::create([
            'user_id' => $this->realGudang->id,
            'email' => $this->realGudang->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $ingredient = Ingredient::factory()->create();

        // Kelola staf/user
        $this->actingAs($this->demoAdmin)->get(route('admin.users.create'))->assertForbidden();
        $this->actingAs($this->demoAdmin)->post(route('admin.users.store'), [])->assertForbidden();
        $this->actingAs($this->demoAdmin)->get(route('admin.users.edit', $this->realGudang))->assertForbidden();
        $this->actingAs($this->demoAdmin)->put(route('admin.users.update', $this->realGudang), [])->assertForbidden();
        $this->actingAs($this->demoAdmin)->patch(route('admin.users.toggle-status', $this->realGudang))->assertForbidden();
        $this->actingAs($this->demoAdmin)->put(route('admin.users.reset-password', $this->realGudang), [])->assertForbidden();
        $this->actingAs($this->demoAdmin)->patch(route('admin.users.unlink-google', $this->realGudang))->assertForbidden();

        // Approve / reject pengajuan akun
        $this->actingAs($this->demoAdmin)->put(route('admin.account-requests.approve', $accountRequest), [])->assertForbidden();
        $this->actingAs($this->demoAdmin)->patch(route('admin.account-requests.reject', $accountRequest), [])->assertForbidden();

        // Proses reset password pengguna
        $this->actingAs($this->demoAdmin)->put(route('admin.password-resets.approve', $resetRequest), [])->assertForbidden();
        $this->actingAs($this->demoAdmin)->patch(route('admin.password-resets.reject', $resetRequest), [])->assertForbidden();

        // Pengaturan keamanan akun (password, 2FA, hapus akun)
        $this->actingAs($this->demoAdmin)->put(route('password.update'), [])->assertForbidden();
        $this->actingAs($this->demoAdmin)->post(route('profile.two-factor.enable'))->assertForbidden();
        $this->actingAs($this->demoAdmin)->delete(route('profile.destroy'))->assertForbidden();

        // Hapus data asli
        $this->actingAs($this->demoAdmin)->delete(route('ingredients.destroy', $ingredient))->assertForbidden();
    }

    public function test_16_demo_mode_banner_and_active_role_are_displayed_after_switch(): void
    {
        $this->actingAs($this->demoAdmin)
            ->post(route('demo.switch-role'), ['role' => 'gudang'])
            ->assertRedirect(route('gudang.dashboard'));

        $dashboard = $this->get(route('gudang.dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('Mode Demo — Role:');
        $dashboard->assertSee('Gudang');
        $dashboard->assertSee('data demo');
        $dashboard->assertSee('Kembali ke Demo Admin');
        $dashboard->assertSee('demo-role-switcher-select', false);
    }

    public function test_17_switch_endpoint_cannot_be_accessed_via_get(): void
    {
        $this->actingAs($this->demoAdmin)
            ->get('/demo/switch-role')
            ->assertMethodNotAllowed();

        $this->actingAs($this->demoAdmin)
            ->get('/demo/switch-role/return')
            ->assertMethodNotAllowed();
    }

    public function test_18_demo_user_seeder_is_idempotent_and_preserves_existing_passwords(): void
    {
        $customHash = Hash::make('CustomDemoPass999!');
        $this->demoAdmin->update(['password' => $customHash]);

        $countBefore = User::where('email', 'like', 'demo.%@foodflow.test')->count();

        $this->seed(E2ETestUserSeeder::class);
        $this->seed(E2ETestUserSeeder::class);

        $countAfter = User::where('email', 'like', 'demo.%@foodflow.test')->count();

        $this->assertSame(5, $countBefore);
        $this->assertSame($countBefore, $countAfter);
        $this->assertSame($customHash, $this->demoAdmin->fresh()->password);
        $this->assertTrue($this->demoAdmin->fresh()->is_demo);
        $this->assertFalse($this->demoInactive->fresh()->is_demo);
        $this->assertSame(UserStatus::TidakAktif, $this->demoInactive->fresh()->status);
    }
}
