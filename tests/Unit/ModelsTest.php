<?php

namespace Tests\Unit;

use App\Http\Middleware\NoIndexPrivateRoutes;
use App\Models\News;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_suite_never_runs_against_the_real_database(): void
    {
        $this->assertSame('sqlite', DB::getDriverName());
        $this->assertSame(':memory:', DB::getDatabaseName());
    }

    public function test_post_factory_creates_a_valid_sermon(): void
    {
        $post = Post::factory()->create();

        $this->assertDatabaseHas('posts', ['id' => $post->id]);
        $this->assertNotEmpty($post->title);
        $this->assertNotEmpty($post->author);
    }

    public function test_post_only_allows_mass_assignment_of_content_fields(): void
    {
        $post = new Post(['title' => 'T', 'author' => 'A', 'published_at' => now(), 'viewed' => 99, 'completed' => 99]);

        $this->assertSame('T', $post->title);
        $this->assertNull($post->getAttribute('viewed'));
        $this->assertNull($post->getAttribute('completed'));
    }

    public function test_post_dates_are_serialized_in_german_format(): void
    {
        $post = Post::factory()->create(['published_at' => '2026-10-04 10:30:00']);

        $this->assertSame('04.10.2026 10:30:00', $post->fresh()->toArray()['published_at']);
    }

    public function test_post_has_an_audio_collection(): void
    {
        $this->assertNotNull((new Post)->getMediaCollection('audio'));
    }

    public function test_news_factory_creates_valid_news(): void
    {
        $news = News::factory()->create();

        $this->assertDatabaseHas('news', ['id' => $news->id, 'title' => $news->title]);
    }

    public function test_news_images_are_single_file_collections(): void
    {
        $news = new News;

        $this->assertTrue($news->getMediaCollection('title_image')->singleFile);
        $this->assertTrue($news->getMediaCollection('support_image')->singleFile);
    }

    public function test_noindex_middleware_marks_only_non_public_routes(): void
    {
        $middleware = new NoIndexPrivateRoutes;
        $next = fn () => new Response('ok');

        $cases = [
            'public.home' => false,
            'public.about.team' => false,
            'dashboard.home' => true,
            'login' => true,
            null => true,
        ];

        foreach ($cases as $name => $noindex) {
            $request = Request::create('/test');
            $route = new Route('GET', '/test', []);
            if ($name !== null && $name !== '') {
                $route->name($name);
            }
            $request->setRouteResolver(fn () => $route);

            $response = $middleware->handle($request, $next);

            $this->assertSame(
                $noindex ? 'noindex, nofollow' : null,
                $response->headers->get('X-Robots-Tag'),
                'Route: '.($name ?? 'ohne Namen')
            );
        }
    }
}
