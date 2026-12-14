<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicNavigationAndContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_navbar_and_footer_display_required_links_and_active_states_across_all_public_pages(): void
    {
        $pages = [
            ['url' => route('welcome'), 'active_label' => 'Beranda', 'active_href' => route('welcome')],
            ['url' => route('pages.about-foodflow'), 'active_label' => 'Tentang', 'active_href' => route('pages.about-foodflow')],
            ['url' => route('pages.features-foodflow'), 'active_label' => 'Fitur', 'active_href' => route('pages.features-foodflow')],
        ];

        foreach ($pages as $page) {
            $response = $this->get($page['url']);
            $response->assertOk();

            // Navbar desktop & mobile memiliki Beranda, Tentang, Fitur, Kontak, Login Petugas
            $response->assertSee('aria-label="Navigasi Utama"', false);
            $response->assertSee('id="public-mobile-nav"', false);
            $response->assertSee('aria-controls="public-mobile-nav"', false);
            $response->assertSee('Beranda');
            $response->assertSee('Tentang');
            $response->assertSee('Fitur');
            $response->assertSee('Kontak');
            $response->assertSee('Login Petugas');
            $response->assertSee(route('pages.about-foodflow'), false);
            $response->assertSee(route('pages.features-foodflow'), false);
            $response->assertSee(route('login'), false);

            // Tidak menambahkan Ajukan Akun atau Lupa Password ke navbar publik
            $response->assertDontSee('Ajukan Akun');
            $response->assertDontSee('Lupa Password');

            // Status aktif aria-current="page" tampil untuk halaman aktif
            $response->assertSee('aria-current="page"', false);

            // Footer bersama memuat Tentang FoodFlow dan Fitur FoodFlow
            $response->assertSee('Navigasi Halaman');
            $response->assertSee('Tentang FoodFlow');
            $response->assertSee('Fitur FoodFlow');

            // Proteksi overflow horizontal pada body
            $response->assertSee('overflow-x-clip', false);
        }
    }

    public function test_about_and_features_pages_have_breadcrumbs_ctas_and_internal_cross_links(): void
    {
        $about = $this->get(route('pages.about-foodflow'));
        $about->assertOk();
        $about->assertSee('aria-label="Breadcrumb"', false);
        $about->assertSeeInOrder(['Beranda', 'Tentang FoodFlow']);
        $about->assertSee(route('pages.features-foodflow'), false);
        $about->assertSee('Kembali ke Beranda');
        $about->assertSee('https://wa.me/6285334772234', false);
        $about->assertSee('0853-3477-2234');

        $features = $this->get(route('pages.features-foodflow'));
        $features->assertOk();
        $features->assertSee('aria-label="Breadcrumb"', false);
        $features->assertSeeInOrder(['Beranda', 'Fitur FoodFlow']);
        $features->assertSee(route('pages.about-foodflow'), false);
        $features->assertSee('Kembali ke Beranda');
        $features->assertSee('https://wa.me/6285334772234', false);
        $features->assertSee('0853-3477-2234');
    }

    public function test_contact_number_whatsapp_links_and_structured_data_are_consistent_and_old_numbers_removed(): void
    {
        $expectedWaHref = 'https://wa.me/6285334772234?text='.rawurlencode('Halo Dapur Tiara, saya ingin bertanya tentang pemesanan katering.');

        foreach ([
            route('welcome'),
            route('pages.about-foodflow'),
            route('pages.features-foodflow'),
        ] as $url) {
            $resp = $this->get($url);
            $resp->assertOk();

            // Nomor baru tampil konsisten
            $resp->assertSee('0853-3477-2234');
            $resp->assertSee('tel:+6285334772234', false);
            $resp->assertSee($expectedWaHref, false);

            // Nomor lama tidak boleh muncul lagi di halaman publik mana pun
            $resp->assertDontSee('(0341) 491-234');
            $resp->assertDontSee('(0354) 491-234');
            $resp->assertDontSee('+62354491234');
            $resp->assertDontSee('wa.me/62341');
            $resp->assertDontSee('wa.me/62354');
        }

        // Structured data pada landing page memakai format internasional +6285334772234
        $home = $this->get(route('welcome'));
        $home->assertOk();
        $home->assertSee('"telephone":"+6285334772234"', false);
        $home->assertSee('kontak@foodflow-catering.id');
        $home->assertSee('Jl. Perintis Kemerdekaan No. 85, Kota Kediri 64127');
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
