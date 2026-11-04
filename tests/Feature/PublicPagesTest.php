<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('pages')]
    public function test_public_page_renders_its_inertia_component(string $routeName, string $component): void
    {
        $this->get(route($routeName))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component));
    }

    public static function pages(): array
    {
        return [
            'startseite' => ['public.home', 'Public/Home'],
            'über uns' => ['public.about', 'Public/About'],
            'events' => ['public.events', 'Public/Events'],
            'spenden' => ['public.donate', 'Public/Donate'],
            'kontakt' => ['public.contact', 'Public/Contact'],
            'heferl café' => ['public.heferlCafe', 'Public/HeferlCafe'],
            'predigten' => ['public.blog', 'Public/Blog'],
            'predigten archiv' => ['public.blog.archive', 'Public/BlogArchive'],
            'impressum' => ['public.imprint', 'Public/Imprint'],
            'datenschutz' => ['public.privacy', 'Public/PrivacyPolicy'],
        ];
    }

    public function test_unknown_url_returns_a_real_404_page(): void
    {
        $this->get('/gibt-es-nicht')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('PageNotFound'));
    }

    public function test_missing_build_assets_return_404(): void
    {
        $this->get('/build/assets/gibt-es-nicht.js')->assertNotFound();
    }
}
