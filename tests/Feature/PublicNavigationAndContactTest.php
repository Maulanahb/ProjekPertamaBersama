<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicNavigationAndContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_navbar_and_footer_display_required_links_and_active_states_across_all_public_pages(): void
    {
        foreach ([
            ['welcome', 'Welcome', 'home'],
            ['pages.about-foodflow', 'About', 'about'],
            ['pages.features-foodflow', 'Features', 'features'],
        ] as [$route, $component, $active]) {
            $response = $this->get(route($route));
            $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
                ->component('Public/'.$component)
                ->where('active', $active)
                ->where('auth.user', null)
                ->where('mitra.logo', asset('images/Mitra.png'))
            );
            $response->assertSee('overflow-x-clip', false)
                ->assertSee('<meta name="robots" content="index, follow">', false)
                ->assertSee('<link rel="canonical" href="'.route($route).'">', false)
                ->assertSee('<script type="application/ld+json">', false);

            $seo = $response->viewData('seo');
            $this->assertLessThanOrEqual(160, mb_strlen($seo['description']));
            $response->assertSee('<title inertia>'.e($seo['title']).'</title>', false)
                ->assertSee('<meta property="og:title" content="'.e($seo['title']).'">', false)
                ->assertSee('<meta name="twitter:description" content="'.e($seo['description']).'">', false);
            preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $response->getContent(), $schema);
            $this->assertSame($response->inertiaProps('seo.schema'), json_decode($schema[1], true, flags: JSON_THROW_ON_ERROR));

            $source = (string) file_get_contents(resource_path("js/Pages/Public/{$component}.tsx"));
            $this->assertStringContainsString('<PublicLayout', $source);
            $this->assertStringContainsString('<Head title={seoTitle} />', $source);
        }

        $layout = (string) file_get_contents(resource_path('js/Layouts/PublicLayout.tsx'));
        foreach (['aria-label="Navigasi Utama"', 'id="public-mobile-nav"', 'aria-controls="public-mobile-nav"',
            'aria-expanded=', 'Escape', 'aria-current=', 'Beranda', 'Tentang', 'Fitur', 'Kontak', 'Login Petugas',
            'pages.about-foodflow', 'pages.features-foodflow', "'login'", 'Navigasi Halaman',
            'Tentang FoodFlow', 'Fitur FoodFlow', 'mitra.phoneDisplay', 'mitra.phoneHref', 'mitra.wa'] as $required) {
            $this->assertStringContainsString($required, $layout);
        }

        foreach (['Ajukan Akun', 'Lupa Password', 'href="#"', 'text-white/40'] as $excluded) {
            $this->assertStringNotContainsString($excluded, $layout);
        }
    }

    public function test_authenticated_inertia_visits_preserve_public_metadata_and_dashboard_access(): void
    {
        $admin = User::factory()->admin()->create();
        $initial = $this->actingAs($admin)->get(route('pages.about-foodflow'))->assertOk();

        $this->get(route('welcome'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $initial->viewData('page')['version'] ?? '',
        ])->assertOk()->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'Public/Welcome')
            ->assertJsonPath('props.auth.user.id', $admin->id)
            ->assertJsonPath('props.seo.canonical', route('welcome'))
            ->assertJsonPath('props.seo.includeDisplayFonts', true)
            ->assertJsonPath('props.seo.schema.@graph.2.@type', 'FoodEstablishment');
    }

    public function test_about_and_features_pages_have_breadcrumbs_ctas_and_internal_cross_links(): void
    {
        foreach ([
            ['pages.about-foodflow', 'About', 'Tentang FoodFlow', 'pages.features-foodflow', 'faqs', 4, 'FAQPage'],
            ['pages.features-foodflow', 'Features', 'Fitur FoodFlow', 'pages.about-foodflow', 'modules', 8, 'SoftwareApplication'],
        ] as [$route, $component, $title, $crossLink, $prop, $count, $schemaType]) {
            $response = $this->get(route($route));
            $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
                ->component('Public/'.$component)
                ->has($prop, $count)
            );
            $response->assertSee('"@type":"BreadcrumbList"', false)
                ->assertSee('"@type":"'.$schemaType.'"', false);

            $source = (string) file_get_contents(resource_path("js/Pages/Public/{$component}.tsx"));
            $this->assertMatchesRegularExpression('/aria-label="Breadcrumb".*Beranda.*'.$title.'/s', $source);
            foreach ([$crossLink, 'Kembali ke Beranda', 'mitra.wa', 'mitra.phoneDisplay'] as $required) {
                $this->assertStringContainsString($required, $source);
            }
        }
    }

    public function test_contact_number_whatsapp_links_and_structured_data_are_consistent_and_old_numbers_removed(): void
    {
        $expectedWaHref = 'https://wa.me/6285334772234?text='.rawurlencode('Halo Dapur Tiara, saya ingin bertanya tentang pemesanan katering.');

        foreach (['welcome', 'pages.about-foodflow', 'pages.features-foodflow'] as $route) {
            $response = $this->get(route($route));
            $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
                ->where('mitra.phoneDisplay', '0853-3477-2234')
                ->where('mitra.phoneHref', 'tel:+6285334772234')
                ->where('mitra.wa', $expectedWaHref)
                ->where('mitra.email', 'kontak@foodflow-catering.id')
                ->where('mitra.address', 'Jl. Perintis Kemerdekaan No. 85, Kota Kediri 64127')
            );
            foreach (['(0341)', '(0354)', '+62354491234', 'wa.me/62341', 'wa.me/62354', '6281234567890'] as $oldNumber) {
                $response->assertDontSee($oldNumber, false);
            }
        }

        $this->get(route('welcome'))->assertSee('"telephone":"+6285334772234"', false)
            ->assertSee('kontak@foodflow-catering.id')
            ->assertSee('Jl. Perintis Kemerdekaan No. 85, Kota Kediri 64127');
    }

    public function test_whatsapp_is_optional_when_no_valid_mobile_number_is_configured(): void
    {
        config(['mitra.whatsapp_url' => null]);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('mitra.wa', null)
            ->where('mitra.phoneHref', 'tel:+6285334772234')
        );
    }

    public function test_public_shortcuts_keep_their_destinations_and_redirect_statuses(): void
    {
        $this->get('/tentang')->assertMovedPermanently()->assertRedirect('/tentang-foodflow');
        $this->get('/fitur')->assertMovedPermanently()->assertRedirect('/fitur-foodflow');
        $this->get('/fitur-erp-katering')->assertMovedPermanently()->assertRedirect('/fitur-foodflow');
        $this->get('/pesan')->assertFound()->assertRedirect('/#kontak');
    }

    public function test_sitemap_remains_clean_and_internal_routes_remain_protected(): void
    {
        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOk();
        preg_match_all('/<loc>(.*?)<\/loc>/', $sitemap->getContent(), $matches);
        $this->assertCount(3, $matches[1]);

        foreach ($matches[1] as $loc) {
            $path = parse_url($loc, PHP_URL_PATH) ?: '/';
            $this->get($path)->assertOk();
        }

        // Login publik tetap 200
        $this->get(route('login'))->assertOk();

        // Dashboard internal tetap terproteksi (redirect ke login untuk guest)
        foreach (['/admin/dashboard', '/gudang/dashboard', '/produksi/dashboard', '/owner/dashboard'] as $internalPath) {
            $this->get($internalPath)->assertRedirect(route('login'));
        }
    }
}
