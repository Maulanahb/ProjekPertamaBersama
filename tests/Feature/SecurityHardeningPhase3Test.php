<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SecurityHardeningPhase3Test extends TestCase
{
    use RefreshDatabase;

    private function createUser(UserRole $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'status' => UserStatus::Aktif,
        ]);
    }

    public function test_non_numeric_route_ids_return_404_instead_of_500(): void
    {
        $admin = $this->createUser(UserRole::Admin);

        $paths = [
            '/catering-orders/abc',
            "/catering-orders/'",
            '/ingredients/abc',
            '/products/abc',
            '/purchase-orders/abc',
            '/suppliers/abc',
            '/customers/abc',
            '/production-plans/abc',
            '/material-requests/abc',
            '/material-receipts/abc',
            '/admin/users/abc/edit',
        ];

        foreach ($paths as $path) {
            $this->actingAs($admin)
                ->get($path)
                ->assertNotFound();
        }
    }

    public function test_authenticated_pages_send_no_store_cache_headers_while_public_homepage_does_not(): void
    {
        // Halaman publik untuk guest tetap boleh di-cache normal
        $publicResponse = $this->get('/');
        $publicResponse->assertOk();
        $publicCacheControl = strtolower((string) $publicResponse->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('no-store', $publicCacheControl);

        // Halaman terautentikasi wajib mengirim Cache-Control: no-store
        $admin = $this->createUser(UserRole::Admin);

        $authResponse = $this->actingAs($admin)->get(route('admin.password-resets.index'));
        $authResponse->assertOk();
        $cacheControl = strtolower((string) $authResponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertSame('no-cache', strtolower((string) $authResponse->headers->get('Pragma')));
    }

    public function test_footer_build_hash_is_hidden_for_all_roles(): void
    {
        config(['app.release_commit' => 'abc1234']);

        $admin = $this->createUser(UserRole::Admin);
        $gudang = $this->createUser(UserRole::Gudang);
        $owner = $this->createUser(UserRole::Owner);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('abc1234');

        $this->actingAs($gudang)->get(route('gudang.dashboard'))
            ->assertOk()
            ->assertDontSee('abc1234');

        $this->actingAs($owner)->get(route('owner.dashboard'))
            ->assertOk()
            ->assertDontSee('abc1234');
    }

    public function test_ingredient_csv_import_enforces_type_size_header_and_row_limits_and_displays_limits_in_modal(): void
    {
        $admin = $this->createUser(UserRole::Admin);

        // Modal menampilkan batas ukuran & jumlah baris
        $this->actingAs($admin)->get(route('ingredients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Ingredients/Index'));

        $modalSource = (string) file_get_contents(resource_path('js/Pages/Ingredients/ImportModal.tsx'));
        $this->assertStringContainsString('5 MB', $modalSource);
        $this->assertStringContainsString('1.000 baris', $modalSource);
        $this->assertStringNotContainsString('Materi Pertemuan 9', $modalSource);

        // 1. Tolak file bukan CSV (mis. PNG)
        $fakeImage = UploadedFile::fake()->image('not-a-csv.png');
        $this->actingAs($admin)
            ->post(route('ingredients.import'), ['csv' => $fakeImage])
            ->assertSessionHasErrors('csv');

        // 2. Tolak file melebihi 5 MB (5120 KB)
        $oversizedCsv = UploadedFile::fake()->create('huge.csv', 6000, 'text/csv');
        $this->actingAs($admin)
            ->post(route('ingredients.import'), ['csv' => $oversizedCsv])
            ->assertSessionHasErrors('csv');

        // 3. Tolak CSV tanpa header wajib name/unit
        $badHeaderCsv = UploadedFile::fake()->createWithContent('bad-header.csv', "foo,bar\n1,2\n");
        $this->actingAs($admin)
            ->post(route('ingredients.import'), ['csv' => $badHeaderCsv])
            ->assertSessionHasErrors('csv');

        // 4. Tolak CSV melebihi 1.000 baris data
        $lines = ['name,unit'];
        for ($i = 1; $i <= 1001; $i++) {
            $lines[] = "Bahan {$i},kg";
        }
        $tooManyRowsCsv = UploadedFile::fake()->createWithContent('too-many.csv', implode("\n", $lines));
        $this->actingAs($admin)
            ->post(route('ingredients.import'), ['csv' => $tooManyRowsCsv])
            ->assertSessionHasErrors('csv');
    }
}
