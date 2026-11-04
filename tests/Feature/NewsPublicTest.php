<?php

namespace Tests\Feature;

use App\Models\News;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NewsPublicTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_has_an_empty_news_list_without_news(): void
    {
        $this->get(route('public.home'))
            ->assertInertia(fn (Assert $page) => $page->has('news', 0));
    }

    public function test_home_shows_the_newest_news_first(): void
    {
        $this->travelTo(now()->subDays(2));
        News::factory()->create(['title' => 'Alte Nachricht']);
        $this->travelBack();
        News::factory()->create(['title' => 'Neue Nachricht']);

        $this->get(route('public.home'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('news', 2)
                ->where('news.0.title', 'Neue Nachricht')
                ->where('news.1.title', 'Alte Nachricht')
            );
    }

    public function test_home_shows_at_most_ten_news(): void
    {
        News::factory()->count(12)->create();

        $this->get(route('public.home'))
            ->assertInertia(fn (Assert $page) => $page->has('news', 10));
    }

    public function test_news_includes_its_media_relation(): void
    {
        News::factory()->create();

        $this->get(route('public.home'))
            ->assertInertia(fn (Assert $page) => $page->has('news.0.media', 0));
    }
}
