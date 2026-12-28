<?php

namespace Tests\Feature\Auth;

use App\Enums\AccountRequestStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AccountRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_request_screen_can_be_rendered_with_prefilled_email(): void
    {
        $response = $this->get(route('account-request.create', ['email' => 'stafbaru@gmail.com']));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Auth/AccountRequest')
            ->where('prefilledEmail', 'stafbaru@gmail.com')
            ->has('roles', 1)
        );
        $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $source = (string) file_get_contents(resource_path('js/Pages/Auth/AccountRequest.tsx'));
        $this->assertStringContainsString('Ajukan Akun Staf', $source);
    }

    public function test_guest_can_submit_operational_staff_account_request(): void
    {
        $response = $this->post(route('account-request.store'), [
            'name' => 'Siti Gudang',
            'email' => 'Siti.Gudang@Ptmas.Test',
            'requested_role' => UserRole::Gudang->value,
            'phone' => '081234567890',
            'notes' => 'Staf gudang shift pagi',
        ]);

        $response->assertRedirect(route('account-request.create'));
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('account_requests', [
            'name' => 'Siti Gudang',
            'email' => 'siti.gudang@ptmas.test',
            'requested_role' => UserRole::Gudang->value,
            'phone' => '081234567890',
            'status' => AccountRequestStatus::Diajukan->value,
        ]);
    }

    public function test_guest_cannot_submit_account_request_for_existing_user_or_pending_email(): void
    {
        User::factory()->create(['email' => 'existing@foodflow.test']);
        AccountRequest::factory()->create([
            'email' => 'pending@foodflow.test',
            'status' => AccountRequestStatus::Diajukan,
        ]);

        $existingResponse = $this->post(route('account-request.store'), [
            'name' => 'Existing User',
            'email' => 'existing@foodflow.test',
            'requested_role' => UserRole::Gudang->value,
        ]);
        $existingResponse->assertSessionHasErrors('email');

        $pendingResponse = $this->post(route('account-request.store'), [
            'name' => 'Pending User',
            'email' => 'pending@foodflow.test',
            'requested_role' => UserRole::Gudang->value,
        ]);
        $pendingResponse->assertSessionHasErrors('email');
    }

    public function test_guest_cannot_request_admin_role(): void
    {
        $response = $this->post(route('account-request.store'), [
            'name' => 'Calon Admin',
            'email' => 'admin.calon@ptmas.test',
            'requested_role' => UserRole::Admin->value,
        ]);

        $response->assertSessionHasErrors('requested_role');
    }

    public function test_admin_can_view_account_requests_list(): void
    {
        $admin = User::factory()->superAdmin()->create();
        AccountRequest::factory()->create([
            'name' => 'Budi Pemohon Akun',
            'email' => 'budi.akun@foodflow.test',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.account-requests.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/AccountRequests/Index')
            ->where('requests.data.0.name', 'Budi Pemohon Akun')
            ->where('requests.data.0.email', 'budi.akun@foodflow.test')
            ->where('requests.data.0.is_pending', true)
        );
    }

    public function test_non_admin_cannot_access_admin_account_requests(): void
    {
        $gudang = User::factory()->gudang()->create();
        $accountRequest = AccountRequest::factory()->create();

        $this->actingAs($gudang)->get(route('admin.account-requests.index'))->assertForbidden();
        $this->actingAs($gudang)->put(route('admin.account-requests.approve', $accountRequest))->assertForbidden();
        $this->actingAs($gudang)->patch(route('admin.account-requests.reject', $accountRequest))->assertForbidden();
    }

    public function test_admin_can_approve_account_request_and_new_staff_can_login(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $accountRequest = AccountRequest::factory()->create([
            'name' => 'Dewi Gudang',
            'email' => 'dewi.gudang@foodflow.test',
            'requested_role' => UserRole::Gudang,
            'status' => AccountRequestStatus::Diajukan,
        ]);

        $response = $this->actingAs($admin)->put(route('admin.account-requests.approve', $accountRequest), [
            'role' => UserRole::Gudang->value,
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'notes' => 'Akun diaktifkan untuk staf gudang.',
        ]);

        $response->assertRedirect(route('admin.account-requests.index'));
        $response->assertSessionHas('status');

        $accountRequest->refresh();
        $this->assertSame(AccountRequestStatus::Disetujui, $accountRequest->status);
        $this->assertSame($admin->id, $accountRequest->processed_by);
        $this->assertNotNull($accountRequest->processed_at);

        $createdUser = User::where('email', 'dewi.gudang@foodflow.test')->first();
        $this->assertNotNull($createdUser);
        $this->assertSame('Dewi Gudang', $createdUser->name);
        $this->assertSame(UserRole::Gudang, $createdUser->role);
        $this->assertSame(UserStatus::Aktif, $createdUser->status);
        $this->assertTrue(Hash::check('Password123', $createdUser->password));

        $this->post('/logout');

        $loginResponse = $this->post('/login', [
            'email' => 'dewi.gudang@foodflow.test',
            'password' => 'Password123',
        ]);

        $loginResponse->assertRedirect(route('gudang.dashboard', absolute: false));
        $this->assertAuthenticatedAs($createdUser);
    }

    public function test_admin_can_reject_account_request_without_creating_user(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $accountRequest = AccountRequest::factory()->create([
            'email' => 'tolak@foodflow.test',
            'status' => AccountRequestStatus::Diajukan,
        ]);

        $response = $this->actingAs($admin)->patch(route('admin.account-requests.reject', $accountRequest), [
            'notes' => 'Tidak terdaftar dalam jadwal shift karyawan.',
        ]);

        $response->assertRedirect(route('admin.account-requests.index'));
        $response->assertSessionHas('status');

        $accountRequest->refresh();
        $this->assertSame(AccountRequestStatus::Ditolak, $accountRequest->status);
        $this->assertSame('Tidak terdaftar dalam jadwal shift karyawan.', $accountRequest->admin_notes);
        $this->assertDatabaseMissing('users', ['email' => 'tolak@foodflow.test']);
    }

    public function test_admin_account_requests_index_avoids_n_plus_one_and_uses_minimal_queries(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $processorA = User::factory()->superAdmin()->create();
        $processorB = User::factory()->superAdmin()->create();

        AccountRequest::factory()->count(5)->create([
            'status' => AccountRequestStatus::Diajukan,
        ]);

        AccountRequest::factory()->count(2)->create([
            'status' => AccountRequestStatus::Disetujui,
            'processed_by' => $processorA->id,
            'processed_at' => now(),
        ]);

        AccountRequest::factory()->create([
            'status' => AccountRequestStatus::Ditolak,
            'processed_by' => $processorB->id,
            'processed_at' => now(),
        ]);

        $this->actingAs($admin);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->get(route('admin.account-requests.index'));

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/AccountRequests/Index')
            ->where('pendingCount', 5)
            ->where('requests.total', 8)
            ->where('requests.data', fn (Collection $requests): bool => $requests->whereNotNull('processor_name')->count() === 3)
        );
        $this->assertLessThanOrEqual(3, count($queries));
    }

    public function test_admin_account_requests_index_filters_status_and_search_accurately(): void
    {
        $admin = User::factory()->superAdmin()->create();

        AccountRequest::factory()->create([
            'name' => 'Rani Dapur',
            'email' => 'rani.dapur@foodflow.test',
            'status' => AccountRequestStatus::Diajukan,
        ]);

        AccountRequest::factory()->create([
            'name' => 'Budi Gudang',
            'email' => 'budi.gudang@foodflow.test',
            'status' => AccountRequestStatus::Disetujui,
        ]);

        $filteredStatus = $this->actingAs($admin)->get(route('admin.account-requests.index', [
            'status' => AccountRequestStatus::Diajukan->value,
        ]));
        $filteredStatus->assertOk();
        $filteredStatus->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/AccountRequests/Index')
            ->has('requests.data', 1)
            ->where('requests.data.0.name', 'Rani Dapur')
            ->where('pendingCount', 1)
        );

        $filteredSearch = $this->actingAs($admin)->get(route('admin.account-requests.index', [
            'search' => 'budi.gudang',
        ]));
        $filteredSearch->assertOk();
        $filteredSearch->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/AccountRequests/Index')
            ->has('requests.data', 1)
            ->where('requests.data.0.name', 'Budi Gudang')
            ->where('pendingCount', 1)
        );
    }

    public function test_account_request_screen_prefills_name_and_email(): void
    {
        $response = $this->get(route('account-request.create', [
            'name' => 'Rina Google',
            'email' => 'rina.google@gmail.com',
        ]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Auth/AccountRequest')
            ->where('prefilledName', 'Rina Google')
            ->where('prefilledEmail', 'rina.google@gmail.com')
        );
    }

    public function test_admin_can_approve_account_request_in_google_only_mode_without_manual_password(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $accountRequest = AccountRequest::factory()->create([
            'name' => 'Andi Google',
            'email' => 'andi.google@gmail.com',
            'requested_role' => UserRole::Gudang,
            'status' => AccountRequestStatus::Diajukan,
        ]);

        $response = $this->actingAs($admin)->put(route('admin.account-requests.approve', $accountRequest), [
            'auth_mode' => 'google_only',
            'role' => UserRole::Gudang->value,
            'notes' => 'Aktifkan khusus Google SSO.',
        ]);

        $response->assertRedirect(route('admin.account-requests.index'));
        $response->assertSessionHas('status');

        $accountRequest->refresh();
        $this->assertSame(AccountRequestStatus::Disetujui, $accountRequest->status);

        $createdUser = User::where('email', 'andi.google@gmail.com')->first();
        $this->assertNotNull($createdUser);
        $this->assertSame('Andi Google', $createdUser->name);
        $this->assertSame(UserRole::Gudang, $createdUser->role);
        $this->assertSame(UserStatus::Aktif, $createdUser->status);
        $this->assertNotEmpty($createdUser->password);
    }
}
