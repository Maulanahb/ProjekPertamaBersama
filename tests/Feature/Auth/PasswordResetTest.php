<?php

namespace Tests\Feature\Auth;

use App\Enums\PasswordResetStatus;
use App\Models\PasswordResetRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Auth/ForgotPassword')
        );

        $source = (string) file_get_contents(resource_path('js/Pages/Auth/ForgotPassword.tsx'));
        $this->assertStringContainsString('Lupa Kata Sandi', $source);
    }

    public function test_user_can_submit_password_reset_request(): void
    {
        $user = User::factory()->create(['email' => 'user@foodflow.test']);

        $response = $this->post('/forgot-password', [
            'email' => 'user@foodflow.test',
        ]);

        $response->assertSessionHas('status');
        $this->assertDatabaseHas('password_reset_requests', [
            'user_id' => $user->id,
            'email' => 'user@foodflow.test',
            'status' => PasswordResetStatus::Diajukan->value,
        ]);
    }

    public function test_unregistered_email_returns_uniform_response_without_creating_reset_request(): void
    {
        $user = User::factory()->create(['email' => 'terdaftar@foodflow.test']);

        $registeredResponse = $this->post('/forgot-password', [
            'email' => $user->email,
        ]);

        $unregisteredResponse = $this->post('/forgot-password', [
            'email' => 'tidakada@foodflow.test',
        ]);

        $unregisteredResponse->assertSessionDoesntHaveErrors('email');
        $unregisteredResponse->assertSessionHas('status', $registeredResponse->getSession()->get('status'));
        $this->assertDatabaseMissing('password_reset_requests', [
            'email' => 'tidakada@foodflow.test',
        ]);
    }

    public function test_forgot_password_is_rate_limited_regardless_of_email_case(): void
    {
        $variants = [
            'enum.t1@example.com',
            'ENUM.T1@EXAMPLE.COM',
            'Enum.T1@example.com',
            'eNuM.t1@Example.com',
            'enum.t1@EXAMPLE.com',
        ];

        foreach ($variants as $index => $variant) {
            $response = $this->post('/forgot-password', [
                'email' => $variant,
            ]);

            $response->assertStatus(302);
            $this->assertSame((string) (4 - $index), $response->headers->get('X-RateLimit-Remaining'));
        }

        $blockedResponse = $this->post('/forgot-password', [
            'email' => 'ENUM.t1@example.com',
        ]);

        $blockedResponse->assertStatus(429);
    }

    public function test_admin_can_view_password_reset_requests_list(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->create(['name' => 'Budi Pemohon']);
        PasswordResetRequest::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.password-resets.index'));

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/PasswordResets/Index')
            ->where('requests.data.0.name', 'Budi Pemohon')
            ->where('requests.data.0.google_connected', false)
            ->where('pendingCount', 1)
            ->missing('requests.data.0.user')
            ->missing('requests.data.0.processor')
        );
    }

    public function test_admin_can_filter_reset_requests_by_staff_name_and_see_google_link_without_its_id(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $staff = User::factory()->gudang()->create(['name' => 'Rani Gudang', 'google_id' => 'google-staff']);
        foreach ([$staff, $admin] as $user) {
            PasswordResetRequest::create([
                'user_id' => $user->id,
                'email' => $user->email,
                'status' => PasswordResetStatus::Diajukan,
            ]);
        }

        $this->actingAs($admin)->get(route('admin.password-resets.index', [
            'search' => 'Rani Gudang',
            'status' => 'diajukan',
        ]))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/PasswordResets/Index')
            ->where('filters.search', 'Rani Gudang')
            ->where('filters.status', 'diajukan')
            ->where('pendingCount', 2)
            ->has('requests.data', 1)
            ->where('requests.data.0.google_connected', true)
            ->missing('requests.data.0.google_id')
        );
    }

    public function test_non_admin_cannot_access_password_reset_requests(): void
    {
        $gudang = User::factory()->gudang()->create();

        $this->actingAs($gudang)->get(route('admin.password-resets.index'))->assertStatus(403);
    }

    public function test_inactive_account_receives_generic_response_without_a_reset_request(): void
    {
        $user = User::factory()->inactive()->create();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
        $this->assertDatabaseMissing('password_reset_requests', ['user_id' => $user->id]);
    }

    public function test_reset_submission_is_rate_limited(): void
    {
        $data = ['email' => 'reset@example.test'];
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.store'), $data)->assertSessionHasErrors('token');
        }
        $this->post(route('password.store'), $data)->assertTooManyRequests();
    }

    public function test_invalid_reset_link_shows_the_same_localized_message_for_any_email(): void
    {
        foreach ([User::factory()->create()->email, 'unknown@example.test'] as $email) {
            $this->post(route('password.store'), [
                'email' => $email,
                'token' => 'invalid-token',
                'password' => 'ReplacedPassword123',
                'password_confirmation' => 'ReplacedPassword123',
            ])->assertSessionHasErrors(['email' => 'Tautan atur ulang kata sandi tidak valid atau sudah kedaluwarsa. Ajukan permintaan baru.']);
        }
    }

    public function test_password_broker_reset_revokes_existing_access(): void
    {
        $user = User::factory()->create();
        $user->createToken('old');
        $this->post(route('password.store'), [
            'email' => $user->email,
            'token' => Password::createToken($user),
            'password' => 'ReplacedPassword123',
            'password_confirmation' => 'ReplacedPassword123',
        ])->assertRedirect(route('login'));

        $this->assertCount(0, $user->tokens);
        $this->assertNull($user->refresh()->remember_token);
    }

    public function test_approval_rejects_non_pending_requests_and_archived_users(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $user = User::factory()->gudang()->create();
        $reset = $user->passwordResetRequests()->create(['email' => $user->email, 'status' => PasswordResetStatus::Gagal]);
        $url = route('admin.password-resets.approve', $reset);
        $this->put($url, ['mode' => 'auto'])->assertSessionHasErrors('status');

        $reset->update(['status' => PasswordResetStatus::Diajukan]);
        $user->update(['email' => 'staff@archive.invalid']);
        $this->put($url, ['mode' => 'auto'])->assertSessionHasErrors('status');
        $user->delete();
        $this->put($url, ['mode' => 'auto'])->assertSessionHasErrors('status');
        $this->assertTrue($reset->refresh()->isPending());
        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_admin_can_approve_password_reset_request_and_update_password(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->create([
            'email' => 'staff@foodflow.test',
            'password' => Hash::make('old-password'),
        ]);

        $resetRequest = PasswordResetRequest::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $user->createToken('old');
        $response = $this->actingAs($admin)->put(route('admin.password-resets.approve', $resetRequest), [
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
            'notes' => 'Password baru telah dikirimkan ke pemohon.',
        ]);

        $response->assertRedirect(route('admin.password-resets.index'));
        $response->assertSessionHas('status');

        $resetRequest->refresh();
        $user->refresh();

        $this->assertSame(PasswordResetStatus::Selesai, $resetRequest->status);
        $this->assertSame($admin->id, $resetRequest->processed_by);
        $this->assertNotNull($resetRequest->processed_at);

        // Verifikasi bahwa user kini dapat login dengan password baru
        $this->assertTrue(Hash::check('NewPassword123', $user->password));
        $this->assertCount(0, $user->tokens);
        $this->assertNull($user->remember_token);

        // Logout admin agar session bersih sebelum uji coba login user
        $this->post('/logout');

        $loginResponse = $this->post('/login', [
            'email' => 'staff@foodflow.test',
            'password' => 'NewPassword123',
        ]);

        $loginResponse->assertRedirect(route($user->getDashboardRoute(), absolute: false));
    }

    public function test_generated_password_is_only_shown_on_the_first_visit_after_reset(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->gudang()->create();
        $reset = PasswordResetRequest::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $this->actingAs($admin)->put(route('admin.password-resets.approve', $reset), ['mode' => 'auto'])
            ->assertRedirect(route('admin.password-resets.index'))
            ->assertSessionHas('generated_password');

        $password = session('generated_password');
        $this->assertTrue(Hash::check($password, $user->fresh()->password));
        $this->get(route('admin.password-resets.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('Admin/PasswordResets/Index')
            ->where('generatedPassword', $password)
            ->where('generatedPasswordUser', "{$user->name} ({$user->email})")
        );
        $this->get(route('admin.password-resets.index'))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('generatedPassword', null)
            ->where('generatedPasswordUser', null)
        );
    }

    public function test_admin_can_reject_password_reset_request(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();

        $resetRequest = PasswordResetRequest::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $response = $this->actingAs($admin)->patch(route('admin.password-resets.reject', $resetRequest), [
            'notes' => 'Permintaan tidak valid.',
        ]);

        $response->assertRedirect(route('admin.password-resets.index'));

        $resetRequest->refresh();
        $this->assertSame(PasswordResetStatus::Gagal, $resetRequest->status);
        $this->assertSame('Permintaan tidak valid.', $resetRequest->admin_notes);
    }

    public function test_reject_does_not_overwrite_request_already_approved_by_another_admin(): void
    {
        $admin1 = User::factory()->superAdmin()->create();
        $admin2 = User::factory()->superAdmin()->create();
        $user = User::factory()->gudang()->create();
        $resetRequest = PasswordResetRequest::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $this->actingAs($admin2)
            ->put(route('admin.password-resets.approve', $resetRequest), [
                'mode' => 'manual',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
                'notes' => 'Disetujui Admin 2.',
            ])
            ->assertRedirect(route('admin.password-resets.index'));

        $processedAt = $resetRequest->refresh()->processed_at;
        $updatedPasswordHash = $user->refresh()->password;

        $this->travel(1)->minutes();

        $response = $this->actingAs($admin1)
            ->from(route('admin.password-resets.index'))
            ->patch(route('admin.password-resets.reject', $resetRequest), [
                'notes' => 'Ditolak dari layar lama Admin 1.',
            ]);

        $response->assertRedirect(route('admin.password-resets.index'));
        $response->assertSessionHasErrors([
            'status' => 'Permintaan pemulihan ini sudah diproses.',
        ]);

        $resetRequest->refresh();
        $this->assertSame(PasswordResetStatus::Selesai, $resetRequest->status);
        $this->assertSame($admin2->id, $resetRequest->processed_by);
        $this->assertSame('Disetujui Admin 2.', $resetRequest->admin_notes);
        $this->assertTrue($processedAt->equalTo($resetRequest->processed_at));
        $this->assertSame($updatedPasswordHash, $user->refresh()->password);
    }

    public function test_duplicate_reject_does_not_overwrite_existing_rejection(): void
    {
        $admin1 = User::factory()->superAdmin()->create();
        $admin2 = User::factory()->superAdmin()->create();
        $user = User::factory()->gudang()->create();
        $resetRequest = PasswordResetRequest::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $this->actingAs($admin1)
            ->patch(route('admin.password-resets.reject', $resetRequest), [
                'notes' => 'Ditolak pertama oleh Admin 1.',
            ])
            ->assertRedirect(route('admin.password-resets.index'));

        $processedAt = $resetRequest->refresh()->processed_at;

        $this->travel(1)->minutes();

        $response = $this->actingAs($admin2)
            ->from(route('admin.password-resets.index'))
            ->patch(route('admin.password-resets.reject', $resetRequest), [
                'notes' => 'Ditolak ulang oleh Admin 2.',
            ]);

        $response->assertRedirect(route('admin.password-resets.index'));
        $response->assertSessionHasErrors([
            'status' => 'Permintaan pemulihan ini sudah diproses.',
        ]);

        $resetRequest->refresh();
        $this->assertSame(PasswordResetStatus::Gagal, $resetRequest->status);
        $this->assertSame($admin1->id, $resetRequest->processed_by);
        $this->assertSame('Ditolak pertama oleh Admin 1.', $resetRequest->admin_notes);
        $this->assertTrue($processedAt->equalTo($resetRequest->processed_at));
    }

    public function test_approve_does_not_overwrite_request_already_rejected_by_another_admin(): void
    {
        $admin1 = User::factory()->superAdmin()->create();
        $admin2 = User::factory()->superAdmin()->create();
        $user = User::factory()->gudang()->create();
        $user->createToken('active-session');
        $originalPasswordHash = $user->password;
        $resetRequest = PasswordResetRequest::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $this->actingAs($admin2)
            ->patch(route('admin.password-resets.reject', $resetRequest), [
                'notes' => 'Ditolak oleh Admin 2.',
            ])
            ->assertRedirect(route('admin.password-resets.index'));

        $processedAt = $resetRequest->refresh()->processed_at;

        $this->travel(1)->minutes();

        $response = $this->actingAs($admin1)
            ->from(route('admin.password-resets.index'))
            ->put(route('admin.password-resets.approve', $resetRequest), [
                'mode' => 'manual',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
                'notes' => 'Disetujui dari layar lama Admin 1.',
            ]);

        $response->assertRedirect(route('admin.password-resets.index'));
        $response->assertSessionHasErrors([
            'status' => 'Permintaan pemulihan ini sudah diproses.',
        ]);
        $response->assertSessionMissing('generated_password');

        $resetRequest->refresh();
        $this->assertSame(PasswordResetStatus::Gagal, $resetRequest->status);
        $this->assertSame($admin2->id, $resetRequest->processed_by);
        $this->assertSame('Ditolak oleh Admin 2.', $resetRequest->admin_notes);
        $this->assertTrue($processedAt->equalTo($resetRequest->processed_at));
        $this->assertSame($originalPasswordHash, $user->refresh()->password);
        $this->assertCount(1, $user->tokens);
    }

    public function test_duplicate_approve_does_not_overwrite_existing_approval(): void
    {
        $admin1 = User::factory()->superAdmin()->create();
        $admin2 = User::factory()->superAdmin()->create();
        $user = User::factory()->gudang()->create();
        $resetRequest = PasswordResetRequest::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $this->actingAs($admin2)
            ->put(route('admin.password-resets.approve', $resetRequest), [
                'mode' => 'manual',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
                'notes' => 'Disetujui pertama oleh Admin 2.',
            ])
            ->assertRedirect(route('admin.password-resets.index'));

        $processedAt = $resetRequest->refresh()->processed_at;
        $updatedPasswordHash = $user->refresh()->password;

        $this->travel(1)->minutes();

        $response = $this->actingAs($admin1)
            ->from(route('admin.password-resets.index'))
            ->put(route('admin.password-resets.approve', $resetRequest), [
                'mode' => 'auto',
                'notes' => 'Disetujui ulang dari layar lama Admin 1.',
            ]);

        $response->assertRedirect(route('admin.password-resets.index'));
        $response->assertSessionHasErrors([
            'status' => 'Permintaan pemulihan ini sudah diproses.',
        ]);
        $response->assertSessionMissing('generated_password');

        $resetRequest->refresh();
        $this->assertSame(PasswordResetStatus::Selesai, $resetRequest->status);
        $this->assertSame($admin2->id, $resetRequest->processed_by);
        $this->assertSame('Disetujui pertama oleh Admin 2.', $resetRequest->admin_notes);
        $this->assertTrue($processedAt->equalTo($resetRequest->processed_at));
        $this->assertSame($updatedPasswordHash, $user->refresh()->password);
    }

    public function test_reject_validates_notes_in_indonesian(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->gudang()->create();
        $resetRequest = PasswordResetRequest::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $tooLongResponse = $this->actingAs($admin)
            ->from(route('admin.password-resets.index'))
            ->patch(route('admin.password-resets.reject', $resetRequest), [
                'notes' => str_repeat('a', 501),
            ]);

        $tooLongResponse->assertRedirect(route('admin.password-resets.index'));
        $tooLongResponse->assertSessionHasErrors([
            'notes' => 'Alasan penolakan tidak boleh lebih dari 500 karakter.',
        ]);

        $nonStringResponse = $this->actingAs($admin)
            ->from(route('admin.password-resets.index'))
            ->patch(route('admin.password-resets.reject', $resetRequest), [
                'notes' => ['bukan-teks'],
            ]);

        $nonStringResponse->assertRedirect(route('admin.password-resets.index'));
        $nonStringResponse->assertSessionHasErrors([
            'notes' => 'Alasan penolakan harus berupa teks.',
        ]);

        $resetRequest->refresh();
        $this->assertTrue($resetRequest->isPending());
        $this->assertNull($resetRequest->processed_by);
        $this->assertNull($resetRequest->processed_at);
    }

    public function test_reject_with_empty_notes_uses_default_indonesian_note(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->gudang()->create();
        $resetRequest = PasswordResetRequest::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);

        $response = $this->actingAs($admin)
            ->patch(route('admin.password-resets.reject', $resetRequest), [
                'notes' => '',
            ]);

        $response->assertRedirect(route('admin.password-resets.index'));

        $resetRequest->refresh();
        $this->assertSame(PasswordResetStatus::Gagal, $resetRequest->status);
        $this->assertSame($admin->id, $resetRequest->processed_by);
        $this->assertSame('Permintaan belum dapat diproses oleh Admin.', $resetRequest->admin_notes);
    }

    public function test_resubmitting_forgot_password_with_existing_pending_request_keeps_single_pending_row(): void
    {
        $user = User::factory()->gudang()->create(['email' => 'ulang.reset@foodflow.test']);

        $firstResponse = $this->post('/forgot-password', [
            'email' => 'ulang.reset@foodflow.test',
        ]);

        $firstResponse->assertSessionHas(
            'status',
            'Jika alamat email tersebut terdaftar di sistem, permintaan pemulihan kata sandi telah diteruskan kepada Admin.'
        );

        $secondResponse = $this->post('/forgot-password', [
            'email' => 'ULANG.RESET@foodflow.test',
        ]);

        $secondResponse->assertSessionHas(
            'status',
            'Jika alamat email tersebut terdaftar di sistem, permintaan pemulihan kata sandi telah diteruskan kepada Admin.'
        );

        $pendingRequests = PasswordResetRequest::query()
            ->where('user_id', $user->id)
            ->where('status', PasswordResetStatus::Diajukan)
            ->get();

        $this->assertCount(1, $pendingRequests);
        $this->assertSame('ulang.reset@foodflow.test', $pendingRequests->first()->email);
    }
}
