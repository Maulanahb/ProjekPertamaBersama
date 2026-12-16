<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SeoOptimizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_includes_complete_seo_meta_open_graph_and_twitter_tags(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<meta name="google-site-verification" content="pbHcyAnf2ZglfrQf3c-HPQQpUFMXh2u5Nd-JP-VQgIE">', false);
        $response->assertSee('<title inertia>FoodFlow —', false);
        $response->assertSee('<meta name="description"', false);
        $response->assertSee('<meta name="keywords"', false);
        $response->assertSee('<meta name="robots" content="index, follow">', false);
        $response->assertSee('<link rel="canonical" href="'.url('/').'">', false);
        $response->assertSee('<meta property="og:type" content="website">', false);
        $response->assertSee('<meta property="og:locale" content="id_ID">', false);
        $response->assertSee('<meta property="og:image" content="'.asset('images/og-foodflow.png').'">', false);
        $response->assertSee('<meta name="twitter:card" content="summary_large_image">', false);
        $response->assertSee('<link rel="icon" href="'.asset('favicon.ico').'" sizes="any">', false);
        $response->assertSee('<link rel="icon" type="image/png" href="'.asset('images/Logo.png').'">', false);
        $response->assertSee('<link rel="manifest" href="'.asset('site.webmanifest').'">', false);
        $response->assertDontSee('6281234567890', false);
    }

    public function test_landing_page_outputs_valid_json_ld_structured_data(): void
    {
        $response = $this->get('/');
        $html = $response->getContent();

        $response->assertOk();
        $this->assertMatchesRegularExpression(
            '/<script type="application\/ld\+json">(.*?)<\/script>/s',
            $html
        );

        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);
        $decoded = json_decode($matches[1], true);

        $this->assertIsArray($decoded);
        $this->assertSame('https://schema.org', $decoded['@context'] ?? null);
        $this->assertCount(3, $decoded['@graph'] ?? []);

        $types = array_column($decoded['@graph'], '@type');
        $this->assertContains('WebSite', $types);
        $this->assertContains('SoftwareApplication', $types);
        $this->assertContains('FoodEstablishment', $types);
    }

    public function test_landing_page_uses_semantic_landmarks_and_has_no_dead_placeholder_links(): void
    {
        $response = $this->get('/');
        $html = (string) $response->getContent();

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Public/Welcome')
            ->has('menu', 5)
        );
        $response->assertDontSee('href="#"', false);
        $response->assertDontSee('text-white/40', false);

        $publicSources = preg_replace(
            '/\s+/',
            ' ',
            (string) file_get_contents(resource_path('js/Pages/Public/Welcome.tsx'))
            .' '.(string) file_get_contents(resource_path('js/Layouts/PublicLayout.tsx'))
        );

        $this->assertStringContainsString('<header', (string) $publicSources);
        $this->assertStringContainsString('<main id="konten-utama"', (string) $publicSources);
        $this->assertStringContainsString('<h1', (string) $publicSources);
        $this->assertStringContainsString('<footer', (string) $publicSources);
        $this->assertStringNotContainsString('href="#"', (string) $publicSources);
        $this->assertStringNotContainsString('text-white/40', (string) $publicSources);
        $this->assertStringContainsString('width="240"', (string) $publicSources);
        $this->assertStringContainsString('height="115"', (string) $publicSources);
        $this->assertStringContainsString('loading="lazy"', (string) $publicSources);

        preg_match('/<meta name="description" content="([^"]+)"/', $html, $descMatch);
        $this->assertNotEmpty($descMatch[1] ?? '');
        $this->assertLessThanOrEqual(160, mb_strlen($descMatch[1]));
    }

    public function test_login_page_prevents_search_engine_indexing_and_passes_accessibility_checks(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page): Assert => $page->component('Auth/Login'));
        $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $loginSource = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Auth/Login.tsx')));
        $guestLayoutSource = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Layouts/GuestLayout.tsx')));
        $this->assertStringNotContainsString('<h2', (string) $loginSource);
        $this->assertStringContainsString('flex h-11 w-11 -translate-y-1/2', (string) $loginSource);
        $this->assertStringContainsString('routeName="account-request.create"', (string) $guestLayoutSource);
        $this->assertStringContainsString('<h1', (string) $loginSource);

        $forgot = $this->get('/forgot-password');
        $forgot->assertOk();
        $forgot->assertInertia(fn (Assert $page): Assert => $page->component('Auth/ForgotPassword'));
        $forgot->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $forgotSource = (string) file_get_contents(resource_path('js/Pages/Auth/ForgotPassword.tsx'));
        $this->assertStringNotContainsString('text-tiny', $forgotSource);
    }

    public function test_sitemap_xml_endpoint_returns_valid_xml_document(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));

        $xml = simplexml_load_string((string) $response->getContent());
        $this->assertNotFalse($xml);
        $this->assertSame(url('/'), (string) $xml->url[0]->loc);
        $this->assertSame('1.0', (string) $xml->url[0]->priority);
    }

    public function test_robots_txt_and_static_seo_assets_exist_and_are_configured(): void
    {
        $robotsPath = public_path('robots.txt');
        $manifestPath = public_path('site.webmanifest');
        $ogImagePath = public_path('images/og-foodflow.png');
        $faviconPath = public_path('favicon.ico');

        $this->assertFileExists($robotsPath);
        $this->assertFileExists($manifestPath);
        $this->assertFileExists($ogImagePath);
        $this->assertFileExists($faviconPath);
        $this->assertGreaterThan(0, filesize($ogImagePath));
        $this->assertGreaterThan(0, filesize($faviconPath));
        $this->assertSame("\x00\x00\x01\x00", substr((string) file_get_contents($faviconPath), 0, 4));

        $robots = file_get_contents($robotsPath);
        $this->assertStringContainsString('Allow: /', (string) $robots);
        $this->assertStringContainsString('Disallow: /login', (string) $robots);
        $this->assertStringContainsString('Disallow: /admin/', (string) $robots);
        $this->assertStringContainsString('Disallow: /dashboard', (string) $robots);
        $this->assertStringContainsString('Sitemap: https://foodflow-app.duckdns.org/sitemap.xml', (string) $robots);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertSame('FoodFlow', $manifest['short_name'] ?? null);
    }

    public function test_indonesian_auth_and_pagination_translations_are_loaded(): void
    {
        $this->assertNotSame('auth.failed', __('auth.failed', [], 'id'));
        $this->assertNotSame('pagination.previous', __('pagination.previous', [], 'id'));
        $this->assertNotSame('pagination.next', __('pagination.next', [], 'id'));
    }

    public function test_authenticated_pages_render_dynamic_titles_and_calendar_icons_without_empty_modal_h2(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $calendar = $this->actingAs($admin)->get(route('production-plans.calendar'));
        $calendar->assertOk();
        $calendar->assertInertia(fn (Assert $page): Assert => $page
            ->component('ProductionPlans/Calendar')
            ->where('selectedMonth', now()->month)
            ->where('selectedYear', now()->year)
            ->has('prevMonth')
            ->has('nextMonth')
        );
        $calendar->assertSee('<title inertia>'.e(config('app.name', 'FoodFlow')).'</title>', false);
        $calendar->assertDontSee('<h2 id="confirm-title"', false);
        $calendar->assertDontSee('<h2 id="logout-title"', false);

        $source = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/ProductionPlans/Calendar.tsx')));
        $layout = (string) file_get_contents(resource_path('js/Layouts/ErpLayout.tsx'));
        $inertia = (string) file_get_contents(resource_path('js/inertia.tsx'));

        $this->assertStringContainsString('<ErpLayout title="Kalender Jadwal Masak Dapur">', $source);
        $this->assertStringContainsString('<Head title={title} />', $layout);
        $this->assertStringContainsString('${title} — ${appName}', $inertia);
        $this->assertStringNotContainsString('<h2 id="confirm-title"', $source.$layout);
        $this->assertStringNotContainsString('<h2 id="logout-title"', $source.$layout);
        $this->assertStringContainsString('aria-label="Bulan sebelumnya"', $source);
        $this->assertStringContainsString('aria-label="Bulan berikutnya"', $source);
        $this->assertStringContainsString('<Icon name="chevron-left"', $source);
        $this->assertStringContainsString('<Icon name="chevron-right"', $source);
    }

    public function test_owner_print_reports_include_main_landmark_noindex_and_labelled_signer_inputs(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        foreach (['owner.reports.production', 'owner.reports.inventory', 'owner.reports.suppliers'] as $routeName) {
            $response = $this->actingAs($owner)->get(route($routeName));
            $response->assertOk();
            $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);
            $response->assertSee('<main class="print-container', false);
            $response->assertSee('aria-label="Nama owner atau direktur operasional"', false);
        }
    }

    public function test_landing_login_and_admin_dashboard_preload_fonts_and_label_progressbars(): void
    {
        $landing = $this->get('/');
        $landing->assertOk();
        $landing->assertInertia(fn (Assert $page): Assert => $page->component('Public/Welcome'));
        $landing->assertSee('rel="preconnect" href="https://fonts.gstatic.com" crossorigin', false);
        $landing->assertSee('rel="stylesheet" href="https://fonts.googleapis.com/css2?', false);
        $landing->assertDontSee('onload="this.onload=null', false);

        $welcomeSource = (string) file_get_contents(resource_path('js/Pages/Public/Welcome.tsx'));
        $this->assertStringContainsString('aria-labelledby="hero-judul"', $welcomeSource);

        $login = $this->get('/login');
        $login->assertOk();
        $login->assertInertia(fn (Assert $page): Assert => $page->component('Auth/Login'));
        $login->assertSee('rel="stylesheet" href="https://fonts.googleapis.com/css2?', false);
        $login->assertSee('rel="preconnect" href="https://fonts.gstatic.com" crossorigin', false);
        $login->assertDontSee('onload="this.onload=null', false);

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)->get('/dashboard')->assertRedirect(route('admin.dashboard'));

        $dashboard = $this->actingAs($admin)->get(route('admin.dashboard'));
        $dashboard->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Dashboards/Admin'));
        $dashboard->assertSee('rel="stylesheet" href="https://fonts.googleapis.com/css2?', false);
        $dashboard->assertDontSee('onload="this.onload=null', false);

        $adminTsx = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Dashboards/Admin.tsx')));
        $this->assertStringContainsString('role="progressbar"', (string) $adminTsx);
        $this->assertStringContainsString('aria-label={label}', (string) $adminTsx);
    }

    public function test_landing_page_logos_and_crud_page_titles_are_valid(): void
    {
        $landing = $this->get('/');
        $landing->assertOk();
        $landing->assertInertia(fn (Assert $page): Assert => $page
            ->component('Public/Welcome')
            ->where('mitra.logo', fn ($logo): bool => is_string($logo) && str_contains($logo, 'images/Mitra.png'))
        );
        $landing->assertDontSee('images/mitra.png', false);
        $landing->assertDontSee('images/logo.png', false);

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $createIngredient = $this->actingAs($admin)->get(route('ingredients.create'));
        $createIngredient->assertOk();
        $createIngredient->assertInertia(fn (Assert $page) => $page->component('Ingredients/Create'));
        $this->assertStringContainsString(
            '<ErpLayout title="Tambah Bahan Baku">',
            (string) file_get_contents(resource_path('js/Pages/Ingredients/Create.tsx'))
        );
    }

    public function test_public_about_and_features_pages_render_seo_metadata_faq_schema_and_are_in_sitemap(): void
    {
        $about = $this->get(route('pages.about-foodflow'));
        $about->assertOk();
        $about->assertInertia(fn (Assert $page): Assert => $page
            ->component('Public/About')
            ->has('faqs', 4)
        );
        $about->assertSee('<meta name="robots" content="index, follow">', false);
        $about->assertSee('Tentang FoodFlow');
        $about->assertSee('FAQPage', false);
        $about->assertSee('pbHcyAnf2ZglfrQf3c-HPQQpUFMXh2u5Nd-JP-VQgIE', false);

        preg_match('/<meta name="description" content="([^"]+)"/', (string) $about->getContent(), $aboutDesc);
        $this->assertNotEmpty($aboutDesc[1] ?? '');
        $this->assertLessThanOrEqual(160, mb_strlen($aboutDesc[1]));

        $features = $this->get(route('pages.features-foodflow'));
        $features->assertOk();
        $features->assertInertia(fn (Assert $page): Assert => $page
            ->component('Public/Features')
            ->has('modules', 8)
        );
        $features->assertSee('<meta name="robots" content="index, follow">', false);
        $features->assertSee('SoftwareApplication', false);

        $featuresSource = (string) file_get_contents(resource_path('js/Pages/Public/Features.tsx'));
        $this->assertStringContainsString('Fitur Lengkap FoodFlow ERP', $featuresSource);

        preg_match('/<meta name="description" content="([^"]+)"/', (string) $features->getContent(), $featDesc);
        $this->assertNotEmpty($featDesc[1] ?? '');
        $this->assertLessThanOrEqual(160, mb_strlen($featDesc[1]));

        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOk();
        $sitemap->assertSee(route('pages.about-foodflow'), false);
        $sitemap->assertSee(route('pages.features-foodflow'), false);
        $sitemap->assertDontSee(route('login'), false);

        $this->get('/pesan')->assertRedirect('/#kontak');
    }

    public function test_homepage_uses_lightweight_webp_images_nonblocking_fonts_and_accessible_targets(): void
    {
        $landing = $this->get('/');

        $landing->assertOk();
        $html = (string) $landing->getContent();

        // Pastikan 5 PNG raksasa lama benar-benar sudah dihapus dari public/images/menu/
        foreach (['Nasi lemak.png', 'Nasi Goreng.png', 'sate.png', 'tumpeng.png', 'Ayam bakar.png'] as $legacyPng) {
            $this->assertFileDoesNotExist(public_path('images/menu/'.$legacyPng));
        }

        // Kumpulkan seluruh URL gambar dari props Inertia homepage dan ukur total byte file nyatanya (< 1 MB)
        $props = $landing->inertiaProps();
        $rawSrcs = array_values(array_unique(array_filter(array_merge(
            [
                $props['app']['logoUrl'] ?? null,
                $props['mitra']['logo'] ?? null,
                $props['hero']['image'] ?? null,
                $props['hero']['mobile'] ?? null,
                $props['hero']['thumbnail'] ?? null,
                $props['menuBackground'] ?? null,
                $props['teamImage'] ?? null,
            ],
            array_column($props['menu'] ?? [], 'img'),
            array_column($props['roles'] ?? [], 'photo')
        ))));
        $this->assertNotEmpty($rawSrcs);

        $totalImageBytes = 0;
        $menuWebpBytes = 0;
        $checkedFiles = [];

        foreach ($rawSrcs as $src) {
            $path = (string) parse_url((string) $src, PHP_URL_PATH);
            $relative = ltrim($path, '/');
            if ($relative === '' || isset($checkedFiles[$relative])) {
                continue;
            }

            $fullPath = public_path($relative);
            $this->assertFileExists($fullPath, "Gambar homepage tidak ditemukan: {$relative}");

            $bytes = (int) filesize($fullPath);
            $checkedFiles[$relative] = $bytes;
            $totalImageBytes += $bytes;

            if (str_starts_with($relative, 'images/menu/') && str_ends_with($relative, '.webp')) {
                $menuWebpBytes += $bytes;
            }
        }

        $this->assertLessThan(1_048_576, $totalImageBytes, "Total payload gambar homepage ({$totalImageBytes} B) melebihi batas 1 MB.");
        $this->assertGreaterThan(0, $menuWebpBytes);
        $this->assertLessThan(409_600, $menuWebpBytes, "Total payload gambar menu WebP ({$menuWebpBytes} B) melebihi batas 400 KB.");

        // Pastikan font Google berada di <head> tanpa inline onload= dan tanpa font tidak terpakai
        $headHtml = strstr($html, '</head>', true) ?: '';
        $bodyHtml = strstr($html, '<body') ?: '';
        $this->assertStringContainsString('fonts.googleapis.com/css2?', $headHtml);
        $this->assertStringNotContainsString('fonts.googleapis.com/css2?', $bodyHtml);
        $this->assertStringNotContainsString('onload=', $html);
        $this->assertStringNotContainsString('Alex+Brush', $html);
        $this->assertStringNotContainsString('Cormorant+Garamond', $html);

        $publicSources = preg_replace(
            '/\s+/',
            ' ',
            (string) file_get_contents(resource_path('js/Pages/Public/Welcome.tsx'))
            .' '.(string) file_get_contents(resource_path('js/Layouts/PublicLayout.tsx'))
        );
        $this->assertStringContainsString('min-h-[44px] min-w-[44px]', (string) $publicSources);
        $this->assertStringContainsString('h-11 w-11 items-center justify-center', (string) $publicSources);
    }
}
