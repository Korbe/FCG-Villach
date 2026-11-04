<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SermonsPublicTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_has_no_latest_sermon_when_none_exists(): void
    {
        $this->get(route('public.home'))
            ->assertInertia(fn (Assert $page) => $page->where('latestPost', null));
    }

    public function test_home_shows_the_newest_published_sermon(): void
    {
        Post::factory()->create(['title' => 'Alt', 'published_at' => now()->subDays(10)]);
        Post::factory()->create(['title' => 'Neu', 'published_at' => now()->subDay()]);

        $this->get(route('public.home'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('latestPost.title', 'Neu')
                ->has('latestPost', fn (Assert $post) => $post
                    ->hasAll(['id', 'title', 'audio', 'published_at', 'author', 'photo'])
                )
            );
    }

    public function test_future_and_unscheduled_sermons_are_not_public(): void
    {
        Post::factory()->create(['title' => 'Zukunft', 'published_at' => now()->addDays(3)]);
        Post::factory()->create(['title' => 'Entwurf', 'published_at' => null]);

        $this->get(route('public.home'))
            ->assertInertia(fn (Assert $page) => $page->where('latestPost', null));

        $this->get(route('public.blog'))
            ->assertInertia(fn (Assert $page) => $page->has('posts', 0));

        $this->get(route('public.blog.archive'))
            ->assertInertia(fn (Assert $page) => $page->has('posts.data', 0));
    }

    public function test_blog_shows_only_the_four_newest_sermons_newest_first(): void
    {
        foreach (range(1, 6) as $day) {
            Post::factory()->create(['title' => "Predigt $day", 'published_at' => now()->subDays($day)]);
        }

        $this->get(route('public.blog'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('posts', 4)
                ->where('posts.0.title', 'Predigt 1')
                ->where('posts.3.title', 'Predigt 4')
            );
    }

    public function test_sermon_without_photo_gets_an_avatar_with_the_author_name(): void
    {
        Post::factory()->create(['author' => 'Max Muster', 'published_at' => now()->subDay()]);

        $this->get(route('public.blog'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('posts.0.photo', fn ($url) => str_contains($url, 'ui-avatars.com') && str_contains($url, 'Max+Muster'))
            );
    }

    public function test_archive_is_paginated_by_five(): void
    {
        foreach (range(1, 7) as $day) {
            Post::factory()->create(['published_at' => now()->subDays($day)]);
        }

        $this->get(route('public.blog.archive'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('posts.data', 5)
                ->where('posts.total', 7)
            );

        $this->get(route('public.blog.archive', ['page' => 2]))
            ->assertInertia(fn (Assert $page) => $page->has('posts.data', 2));
    }

    public function test_listening_statistics_are_counted(): void
    {
        $post = Post::factory()->create(['published_at' => now()->subDay()]);

        $this->post(route('public.blog.post.viewed', $post))->assertRedirect();
        $this->post(route('public.blog.post.viewed', $post))->assertRedirect();
        $this->post(route('public.blog.post.completed', $post))->assertRedirect();

        $post->refresh();
        $this->assertSame(2, (int) $post->viewed);
        $this->assertSame(1, (int) $post->completed);
    }

    public function test_statistics_for_unknown_sermon_return_404(): void
    {
        $this->post('/predigten/stats/999/viewed')->assertNotFound();
    }
}
