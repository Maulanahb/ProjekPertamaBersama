<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Profile/Edit')
            ->where('profileUser.email', $user->email)
        );
    }

    public function test_profile_permissions_and_labels_follow_each_role(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $this->actingAs($owner)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('profileUser.canViewUsers', true)
            ->where('profileUser.canDeleteAccount', false));

        User::factory()->superAdmin()->create();
        foreach ([$owner, User::factory()->admin()->create(), User::factory()->gudang()->create(), User::factory()->customer(Customer::factory()->create()->id)->create()] as $user) {
            $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
                ->where('profileUser.roleLabel', $user->role->label())
                ->where('profileUser.canViewUsers', $user->is($owner))
                ->where('profileUser.canDeleteAccount', $user->is($owner)));
        }
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create(['google_id' => 'linked', 'avatar' => 'old-avatar']);

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->google_id);
        $this->assertNull($user->avatar);
    }

    public function test_profile_email_cannot_use_the_archive_domain(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->patch('/profile', [
            'name' => $user->name,
            'email' => 'user@archive.invalid',
        ])->assertSessionHasErrors('email');

        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_non_admins_cannot_delete_their_accounts(): void
    {
        foreach ([User::factory()->admin()->create(), User::factory()->gudang()->create(), User::factory()->customer()->create()] as $user) {
            $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertForbidden();
            $this->assertNotSoftDeleted($user);
        }
    }

    public function test_last_active_admin_cannot_delete_their_account(): void
    {
        $admin = User::factory()->superAdmin()->create();
        User::factory()->superAdmin()->inactive()->create();
        User::factory()->superAdmin()->create(['email' => 'old@archive.invalid']);

        $this->actingAs($admin)->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertNotSoftDeleted($admin);
        $this->assertAuthenticatedAs($admin);
    }

    public function test_admin_can_delete_their_account_when_another_active_admin_exists(): void
    {
        User::factory()->superAdmin()->create();
        $user = User::factory()->superAdmin()->create();
        $user->createToken('old');

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertSoftDeleted($user);
        $this->assertSame(UserStatus::TidakAktif, $user->refresh()->status);
        $this->assertNull($user->remember_token);
        $this->assertCount(0, $user->tokens);
        $response->assertSessionHas('inertia.clear_history', true);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->superAdmin()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
