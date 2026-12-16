<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FlashAlertColorTest extends TestCase
{
    use RefreshDatabase;

    private User $produksiUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->produksiUser = User::factory()->create([
            'role' => UserRole::Produksi,
        ]);
    }

    public function test_success_alert_renders_green_theme_when_creating_or_updating(): void
    {
        $response = $this->actingAs($this->produksiUser)
            ->withSession(['success' => 'Rencana produksi PRD-20261111-0001 berhasil disimpan.'])
            ->get(route('production-plans.index'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Index')
                ->where('flash.success', 'Rencana produksi PRD-20261111-0001 berhasil disimpan.')
            );

        $flashTsx = (string) file_get_contents(resource_path('js/Components/Feedback/FlashAlert.tsx'));
        $this->assertStringContainsString('bg-success-bg', $flashTsx);
        $this->assertStringContainsString('text-success-text', $flashTsx);
    }

    public function test_delete_alert_renders_red_theme_with_trash_icon_when_deleted(): void
    {
        $response = $this->actingAs($this->produksiUser)
            ->withSession(['success' => 'Rencana produksi PRD-20261111-0001 berhasil dihapus.'])
            ->get(route('production-plans.index'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Index')
                ->where('flash.success', 'Rencana produksi PRD-20261111-0001 berhasil dihapus.')
            );

        $flashTsx = (string) file_get_contents(resource_path('js/Components/Feedback/FlashAlert.tsx'));
        $this->assertStringContainsString('bg-danger-bg', $flashTsx);
        $this->assertStringContainsString('text-danger-text', $flashTsx);
        $this->assertStringContainsString('name="trash"', $flashTsx);
    }

    public function test_error_alert_renders_red_danger_theme(): void
    {
        $response = $this->actingAs($this->produksiUser)
            ->withSession(['error' => 'Terjadi kesalahan sistem saat memproses produksi.'])
            ->get(route('production-plans.index'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Index')
                ->where('flash.error', 'Terjadi kesalahan sistem saat memproses produksi.')
            );

        $flashTsx = (string) file_get_contents(resource_path('js/Components/Feedback/FlashAlert.tsx'));
        $this->assertStringContainsString('bg-danger-bg', $flashTsx);
        $this->assertStringContainsString('text-danger-text', $flashTsx);
    }

    public function test_warning_alert_renders_yellow_theme(): void
    {
        $response = $this->actingAs($this->produksiUser)
            ->withSession(['warning' => 'Rencana produksi sudah memiliki catatan operasional.'])
            ->get(route('production-plans.index'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Index')
                ->where('flash.warning', 'Rencana produksi sudah memiliki catatan operasional.')
            );

        $flashTsx = (string) file_get_contents(resource_path('js/Components/Feedback/FlashAlert.tsx'));
        $this->assertStringContainsString('bg-warning-bg', $flashTsx);
        $this->assertStringContainsString('text-warning-text', $flashTsx);
    }
}
