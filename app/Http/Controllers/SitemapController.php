<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * Hasilkan XML Sitemap dinamis untuk halaman publik FoodFlow.
     */
    public function __invoke(): Response
    {
        $lastModFor = function (string $relativeView): string {
            $fullPath = resource_path($relativeView);
            $timestamp = file_exists($fullPath) ? filemtime($fullPath) : time();

            return Carbon::createFromTimestamp($timestamp)->toAtomString();
        };

        $urls = [
            [
                'loc' => url('/'),
                'lastmod' => $lastModFor('js/Pages/Public/Welcome.tsx'),
                'changefreq' => 'weekly',
                'priority' => '1.0',
            ],
            [
                'loc' => route('pages.about-foodflow'),
                'lastmod' => $lastModFor('js/Pages/Public/About.tsx'),
                'changefreq' => 'monthly',
                'priority' => '0.9',
            ],
            [
                'loc' => route('pages.features-foodflow'),
                'lastmod' => $lastModFor('js/Pages/Public/Features.tsx'),
                'changefreq' => 'monthly',
                'priority' => '0.9',
            ],
        ];

        $xmlLines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($urls as $entry) {
            $loc = htmlspecialchars($entry['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xmlLines[] = '    <url>';
            $xmlLines[] = "        <loc>{$loc}</loc>";
            $xmlLines[] = "        <lastmod>{$entry['lastmod']}</lastmod>";
            $xmlLines[] = "        <changefreq>{$entry['changefreq']}</changefreq>";
            $xmlLines[] = "        <priority>{$entry['priority']}</priority>";
            $xmlLines[] = '    </url>';
        }

        $xmlLines[] = '</urlset>';

        return response(implode("\n", $xmlLines)."\n", 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
