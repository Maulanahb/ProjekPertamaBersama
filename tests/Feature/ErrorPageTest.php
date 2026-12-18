<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_receives_custom_404_page_for_unknown_web_url(): void
    {
        $this->get('/halaman-tidak-ditemukan-xyz?token=private')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Errors/NotFound')
                ->where('status', 404)
                ->where('requestedPath', '/halaman-tidak-ditemukan-xyz')
                ->where('isAuthenticated', false)
                ->where('homeUrl', route('welcome'))
                ->where('loginUrl', route('login'))
                ->where('userRoleLabel', null)
                ->where('message', 'Maaf, halaman yang Anda cari tidak tersedia, sudah dipindahkan, atau alamat URL yang dimasukkan kurang tepat.')
            )->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $source = (string) file_get_contents(resource_path('js/Pages/Errors/NotFound.tsx'));
        foreach (['Halaman Tidak Ditemukan', 'Kembali ke Halaman Depan', 'Masuk ke Sistem', 'requestedPath', 'Kembali ke Dashboard', 'window.history.back()'] as $text) {
            $this->assertStringContainsString($text, $source);
        }
    }

    public function test_authenticated_user_receives_custom_404_page_with_dashboard_link(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/users/999999/edit')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Errors/NotFound')
                ->where('isAuthenticated', true)
                ->where('dashboardUrl', route('dashboard'))
                ->where('userRoleLabel', $admin->role->label())
            );
    }

    public function test_unknown_web_url_recognizes_session_cookie_without_route_middleware(): void
    {
        $admin = User::factory()->admin()->create();
        $this->withSession([auth()->guard('web')->getName() => $admin->id]);
        $sessionId = session()->getId();
        session()->save();
        session()->flush();

        $this->withCookie(config('session.cookie'), $sessionId)->get('/rute-tidak-terdaftar')
            ->assertViewHas('page.encryptHistory', true)
            ->assertNotFound()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Errors/NotFound')
                ->where('isAuthenticated', true)
                ->where('dashboardUrl', route('dashboard'))
            );
    }

    public function test_unknown_api_endpoint_still_returns_json_404(): void
    {
        $this->getJson('/api/endpoint-tidak-ada')->assertNotFound()
            ->assertExactJson(['message' => 'Resource tidak ditemukan.']);
        $this->get('/api/endpoint-tidak-ada', ['X-Inertia' => 'true'])->assertNotFound()
            ->assertExactJson(['message' => 'Resource tidak ditemukan.']);
    }

    public function test_web_json_clients_still_receive_json_errors_without_inertia(): void
    {
        $this->getJson('/tidak-ada')->assertNotFound()->assertJsonStructure(['message'])->assertJsonMissingPath('component');

        $this->actingAs(User::factory()->gudang()->create())->getJson(route('admin.dashboard'))
            ->assertForbidden()->assertJsonPath('message', 'Akses Ditolak: Anda tidak memiliki wewenang untuk mengakses halaman ini.')
            ->assertJsonMissingPath('component');
    }

    public function test_api_forbidden_remains_json_even_with_an_inertia_header(): void
    {
        Route::get('/api/forbidden', static function (): never {
            abort(403, 'Akses ditolak.');
        });

        $this->get('/api/forbidden', ['X-Inertia' => 'true'])
            ->assertForbidden()->assertJsonPath('message', 'Akses ditolak.')
            ->assertJsonMissingPath('component');
    }

    public function test_role_middleware_preserves_403_for_inertia_visits(): void
    {
        $initial = $this->actingAs(User::factory()->gudang()->create())->get(route('gudang.dashboard'))->assertOk();

        $this->get(route('admin.dashboard'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $initial->viewData('page')['version'] ?? '',
        ])->assertForbidden()->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'Errors/Forbidden')
            ->assertJsonPath('props.status', 403)
            ->assertJsonPath('props.isAuthenticated', true);
    }

    public function test_inertia_visits_receive_error_components_with_the_original_http_status(): void
    {
        Route::get('/akses-ditolak', static fn (): never => throw new AccessDeniedHttpException);

        $this->getJson('/akses-ditolak', ['X-Inertia' => 'true'])
            ->assertForbidden()->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'Errors/Forbidden')
            ->assertJsonPath('props.status', 403)
            ->assertJsonPath('props.message', 'Maaf, peran akun Anda tidak memiliki izin untuk membuka halaman atau tindakan ini.');

        $this->getJson('/tidak-ada', ['X-Inertia' => 'true'])
            ->assertNotFound()->assertHeader('X-Inertia', 'true')->assertHeader('Vary', 'X-Inertia')
            ->assertJsonPath('component', 'Errors/NotFound')
            ->assertJsonPath('props.status', 404)
            ->assertJsonPath('props.requestedPath', '/tidak-ada');
    }

    public function test_unauthorized_role_receives_custom_403_page_with_navigation_links(): void
    {
        $gudang = User::factory()->gudang()->create();

        $this->actingAs($gudang)->get(route('admin.dashboard'))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Errors/Forbidden')
                ->where('status', 403)
                ->where('isAuthenticated', true)
                ->where('dashboardUrl', route('dashboard'))
                ->where('message', 'Akses Ditolak: Anda tidak memiliki wewenang untuk mengakses halaman ini.')
                ->where('userRoleLabel', $gudang->role->label())
            )->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $source = (string) file_get_contents(resource_path('js/Pages/Errors/Forbidden.tsx'));
        $this->assertStringContainsString('Akses Ditolak', $source);
        $this->assertStringContainsString('<ErrorPage', $source);
        $shared = (string) file_get_contents(resource_path('js/Pages/Errors/NotFound.tsx'));
        $this->assertStringContainsString('Halaman Sebelumnya', $shared);
        $this->assertStringContainsString('Kembali ke Dashboard', $shared);
    }
}
