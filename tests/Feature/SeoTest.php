<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    private function sitemapUrls(): array
    {
        $document = new \DOMDocument();
        $this->assertTrue($document->load(public_path('sitemap.xml')), 'sitemap.xml ist kein gültiges XML');

        $urls = [];
        foreach ($document->getElementsByTagName('loc') as $loc) {
            $urls[] = trim($loc->textContent);
        }

        return $urls;
    }

    public function test_sitemap_is_valid_and_has_no_duplicates(): void
    {
        $urls = $this->sitemapUrls();

        $this->assertNotEmpty($urls);
        $this->assertSame($urls, array_values(array_unique($urls)));
        foreach ($urls as $url) {
            $this->assertStringStartsWith('https://fcg-villach.at', $url);
        }
    }

    public function test_sitemap_contains_every_public_page(): void
    {
        $urls = $this->sitemapUrls();

        $paths = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->getName() ?? '', 'public.')
                && in_array('GET', $route->methods())
                && ! str_contains($route->uri(), '{'))
            ->map(fn ($route) => 'https://fcg-villach.at/'.ltrim($route->uri(), '/'));

        $this->assertNotEmpty($paths);
        foreach ($paths as $url) {
            $this->assertContains($url, $urls, "Sitemap fehlt: $url");
        }
    }

    public function test_sitemap_contains_every_team_member(): void
    {
        $urls = $this->sitemapUrls();

        foreach (array_keys(config('team')) as $slug) {
            $this->assertContains("https://fcg-villach.at/about/$slug", $urls);
        }
    }

    public function test_robots_txt_blocks_private_areas_and_points_to_the_sitemap(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        foreach (['/dashboard', '/posts', '/news', '/gallery', '/statistics', '/login', '/user/'] as $path) {
            $this->assertStringContainsString("Disallow: $path", $robots);
        }
        $this->assertStringContainsString('Sitemap: https://fcg-villach.at/sitemap.xml', $robots);
        $this->assertStringNotContainsString("Disallow: /\n", $robots);
    }

    public function test_public_pages_are_indexable(): void
    {
        foreach (['/', '/about', '/kontakt', '/about/christian-korbitsch'] as $path) {
            $this->get($path)->assertHeaderMissing('X-Robots-Tag');
        }
    }

    public function test_private_and_unknown_pages_are_noindex(): void
    {
        $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/does-not-exist')
            ->assertNotFound()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_layout_declares_german_language_and_structured_data(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString('<html lang="de-AT">', $html);
        $this->assertStringContainsString('"@type":["Church","Organization"]', $html);
        $this->assertStringContainsString('Vassacher Straße 28', $html);
    }

    public function test_page_does_not_load_third_party_fonts(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringNotContainsString('fonts.bunny.net', $html);
        $this->assertStringNotContainsString('rsms.me', $html);
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
    }
}
