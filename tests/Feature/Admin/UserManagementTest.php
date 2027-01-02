<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_users_list(): void
    {
        $admin = User::factory()->superAdmin()->create();
        User::factory()->gudang()->create(['name' => 'Staf Gudang 1']);

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/Users/Index')
            ->where('users.data', fn (Collection $users): bool => $users->contains('name', 'Staf Gudang 1'))
            ->missing('users.data.0.password')
            ->missing('users.data.0.remember_token')
            ->missing('users.data.0.two_factor_secret')
            ->missing('users.data.0.two_factor_recovery_codes')
        );
    }

    public function test_non_admin_cannot_access_user_management(): void
    {
        $gudang = User::factory()->gudang()->create();
        $customer = User::factory()->customer()->create();

        $this->actingAs($gudang)->get(route('admin.users.index'))->assertStatus(403);
        $this->actingAs($customer)->get(route('admin.users.index'))->assertStatus(403);
    }

    public function test_guest_is_redirected_to_login_when_accessing_user_management(): void
    {
        $response = $this->get(route('admin.users.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_admin_can_filter_users_by_search_and_role(): void
    {
        $admin = User::factory()->superAdmin()->create();
        User::factory()->gudang()->create(['name' => 'Budi Gudang', 'email' => 'budi@test.com']);
        User::factory()->customer()->create(['name' => 'RS Portal', 'email' => 'rs@test.com']);

        $response = $this->actingAs($admin)->get(route('admin.users.index', [
            'search' => 'Budi',
            'role' => UserRole::Gudang->value,
        ]));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/Users/Index')
            ->where('filters.role', 'gudang')
            ->where('filters.search', 'Budi')
            ->has('users.data', 1)
            ->where('users.data.0.name', 'Budi Gudang')
        );
    }

    public function test_admin_can_view_create_user_form(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($admin)->get(route('admin.users.create'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/Users/Create')
            ->has('roles', 4)
            ->has('statuses', 2)
        );
    }

    public function test_admin_can_register_new_user_with_role(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RSUD Kepanjen']);

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'PIC RSUD Kepanjen',
            'email' => 'pic.kepanjen@ptmas.test',
            'password' => 'PtMasAman123',
            'password_confirmation' => 'PtMasAman123',
            'role' => UserRole::Customer->value,
            'customer_id' => $rs->id,
            'status' => UserStatus::Aktif->value,
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('users', [
            'email' => 'pic.kepanjen@ptmas.test',
            'role' => UserRole::Customer->value,
            'customer_id' => $rs->id,
            'status' => UserStatus::Aktif->value,
        ]);
    }

    public function test_admin_cannot_register_user_with_duplicate_email(): void
    {
        $admin = User::factory()->superAdmin()->create();
        User::factory()->create(['email' => 'duplikat@foodflow.test']);

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'User Lain',
            'email' => 'duplikat@foodflow.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => UserRole::Gudang->value,
        ]);

        $response->assertSessionHasErrors('email');
    }

    public function test_admin_can_view_edit_user_form(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $targetUser = User::factory()->gudang()->create();

        $response = $this->actingAs($admin)->get(route('admin.users.edit', $targetUser));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/Users/Edit')
            ->where('user.email', $targetUser->email)
            ->missing('user.password')
            ->missing('user.remember_token')
            ->missing('user.two_factor_secret')
            ->missing('user.two_factor_recovery_codes')
            ->missing('user.google_id')
        );
    }

    public function test_admin_can_update_user_information_and_role(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $targetUser = User::factory()->gudang()->create();

        $response = $this->actingAs($admin)->put(route('admin.users.update', $targetUser), [
            'name' => 'Nama Baru',
            'email' => 'namabaru@ptmas.test',
            'role' => UserRole::Admin->value,
            'status' => UserStatus::Aktif->value,
        ]);

        $response->assertRedirect(route('admin.users.index'));

        $targetUser->refresh();
        $this->assertSame('Nama Baru', $targetUser->name);
        $this->assertSame('namabaru@ptmas.test', $targetUser->email);
        $this->assertSame(UserRole::Admin, $targetUser->role);
    }

    public function test_admin_can_toggle_user_status_between_active_and_inactive(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $targetUser = User::factory()->create(['status' => UserStatus::Aktif]);

        // Nonaktifkan
        $response = $this->actingAs($admin)->patch(route('admin.users.toggle-status', $targetUser));
        $response->assertRedirect(route('admin.users.index', ['status' => UserStatus::TidakAktif->value]));
        $targetUser->refresh();
        $this->assertSame(UserStatus::TidakAktif, $targetUser->status);

        // Aktifkan kembali
        $response = $this->actingAs($admin)->patch(route('admin.users.toggle-status', $targetUser));
        $response->assertRedirect(route('admin.users.index', ['status' => UserStatus::Aktif->value]));
        $targetUser->refresh();
        $this->assertSame(UserStatus::Aktif, $targetUser->status);
    }

    public function test_admin_cannot_deactivate_own_account(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($admin)->patch(route('admin.users.toggle-status', $admin));

        $response->assertSessionHasErrors('status');
        $admin->refresh();
        $this->assertSame(UserStatus::Aktif, $admin->status);
    }

    public function test_admin_can_reset_user_password(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $targetUser = User::factory()->create(['password' => Hash::make('old-password')]);

        $response = $this->actingAs($admin)->put(route('admin.users.reset-password', $targetUser), [
            'password' => 'NewSecurePass123',
            'password_confirmation' => 'NewSecurePass123',
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $targetUser->refresh();

        $this->assertTrue(Hash::check('NewSecurePass123', $targetUser->password));
    }

    public function test_generated_password_is_only_shown_on_the_first_visit_after_reset(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->gudang()->create();

        $this->actingAs($admin)->put(route('admin.users.reset-password', $user), ['mode' => 'auto'])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('generated_password');

        $password = session('generated_password');
        $this->assertTrue(Hash::check($password, $user->fresh()->password));
        $this->get(route('admin.users.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/Users/Index')
            ->where('generatedPassword', $password)
            ->where('generatedPasswordUser', "{$user->name} ({$user->email})")
        );
        $this->get(route('admin.users.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('generatedPassword', null)
            ->where('generatedPasswordUser', null)
        );
    }

    public function test_admin_can_register_google_only_user_without_manual_password(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Rina Google SSO',
            'email' => 'Rina.SSO@Gmail.com',
            'auth_mode' => 'google_only',
            'role' => UserRole::Gudang->value,
            'status' => UserStatus::Aktif->value,
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('status');

        $created = User::where('email', 'rina.sso@gmail.com')->first();
        $this->assertNotNull($created);
        $this->assertSame('Rina Google SSO', $created->name);
        $this->assertSame(UserRole::Gudang, $created->role);
        $this->assertSame(UserStatus::Aktif, $created->status);
        $this->assertNull($created->google_id);
        $this->assertNotEmpty($created->password);
    }

    public function test_updating_user_email_resets_existing_google_sso_link(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $targetUser = User::factory()->gudang()->create([
            'email' => 'lama@gmail.com',
            'google_id' => 'google-uid-old',
            'avatar' => 'https://example.com/old-avatar.png',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.users.update', $targetUser), [
            'name' => $targetUser->name,
            'email' => 'baru@gmail.com',
            'role' => UserRole::Gudang->value,
            'status' => UserStatus::Aktif->value,
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('status');

        $targetUser->refresh();
        $this->assertSame('baru@gmail.com', $targetUser->email);
        $this->assertNull($targetUser->google_id);
        $this->assertNull($targetUser->avatar);
    }

    public function test_admin_can_unlink_google_sso_from_user_account(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $targetUser = User::factory()->gudang()->create([
            'google_id' => 'google-uid-123',
            'avatar' => 'https://example.com/avatar.png',
        ]);

        $response = $this->actingAs($admin)->patch(route('admin.users.unlink-google', $targetUser));

        $response->assertRedirect(route('admin.users.edit', $targetUser));
        $response->assertSessionHas('status');

        $targetUser->refresh();
        $this->assertNull($targetUser->google_id);
        $this->assertNull($targetUser->avatar);
    }

    public function test_non_admin_cannot_unlink_google_sso(): void
    {
        $gudang = User::factory()->gudang()->create();
        $targetUser = User::factory()->customer()->create([
            'google_id' => 'google-uid-456',
        ]);

        $this->actingAs($gudang)
            ->patch(route('admin.users.unlink-google', $targetUser))
            ->assertForbidden();

        $this->assertSame('google-uid-456', $targetUser->fresh()->google_id);
    }

    public function test_concurrent_archive_before_row_lock_blocks_update_and_toggle_status(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $targetForUpdate = User::factory()->gudang()->create(['name' => 'Nama Awal']);

        $archivedOnce = false;
        Event::listen(TransactionBeginning::class, function () use (&$archivedOnce, $targetForUpdate): void {
            if ($archivedOnce) {
                return;
            }
            $archivedOnce = true;
            DB::table('users')
                ->where('id', $targetForUpdate->id)
                ->update(['deleted_at' => now()]);
        });

        $this->actingAs($owner)
            ->put(route('admin.users.update', $targetForUpdate), [
                'name' => 'Nama Diubah Saat Arsip',
                'email' => $targetForUpdate->email,
                'role' => UserRole::Gudang->value,
                'status' => UserStatus::Aktif->value,
            ])
            ->assertForbidden();

        $this->assertSame('Nama Awal', User::withTrashed()->findOrFail($targetForUpdate->id)->name);

        $targetForToggle = User::factory()->gudang()->create(['status' => UserStatus::Aktif]);
        $toggledArchiveOnce = false;
        Event::listen(TransactionBeginning::class, function () use (&$toggledArchiveOnce, $targetForToggle): void {
            if ($toggledArchiveOnce) {
                return;
            }
            $toggledArchiveOnce = true;
            DB::table('users')
                ->where('id', $targetForToggle->id)
                ->update(['deleted_at' => now()]);
        });

        $this->actingAs($owner)
            ->patch(route('admin.users.toggle-status', $targetForToggle))
            ->assertForbidden();

        $this->assertSame(UserStatus::Aktif, User::withTrashed()->findOrFail($targetForToggle->id)->status);
    }

    public function test_toggle_status_locks_target_and_active_super_admins_in_single_ordered_query(): void
    {
        $ownerA = User::factory()->superAdmin()->create();
        $ownerB = User::factory()->superAdmin()->create();

        $userSelectQueries = [];
        DB::listen(function (QueryExecuted $query) use (&$userSelectQueries): void {
            $sql = strtolower($query->sql);
            if (str_contains($sql, 'from "users"') && str_contains($sql, 'order by "id" asc')) {
                $userSelectQueries[] = $sql;
            }
        });

        $this->actingAs($ownerA)
            ->patch(route('admin.users.toggle-status', $ownerB))
            ->assertRedirect(route('admin.users.index', ['status' => UserStatus::TidakAktif->value]));

        $this->assertCount(1, $userSelectQueries);
        $this->assertStringContainsString('"users"."id" = ?', $userSelectQueries[0]);
        $this->assertStringContainsString('"role" = ?', $userSelectQueries[0]);
        $this->assertSame(UserStatus::TidakAktif, $ownerB->fresh()->status);
    }
}
