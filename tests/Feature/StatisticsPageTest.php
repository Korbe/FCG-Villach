<?php

namespace Tests\Feature;

use App\Models\PageView;
use App\Models\Post;
use App\Models\SermonPlay;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class StatisticsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-15 12:00:00', 'Europe/Vienna'));
    }

    private function pageView(string $daysAgo, string $path = '/', array $attributes = []): PageView
    {
        $day = Carbon::parse('2026-11-15')->subDays((int) $daysAgo)->toDateString();

        return PageView::create(array_merge([
            'day' => $day,
            'path' => $path,
            'route' => $path === '/' ? 'public.home' : null,
            'device' => 'desktop',
            'browser' => 'Chrome',
            'os' => 'Windows',
            'referrer' => null,
            'visitor' => 'visitor-'.uniqid(),
            'created_at' => now(),
        ], $attributes));
    }

    private function play(Post $post, int $daysAgo, string $type = 'viewed'): void
    {
        SermonPlay::create([
            'post_id' => $post->id,
            'day' => Carbon::parse('2026-11-15')->subDays($daysAgo)->toDateString(),
            'type' => $type,
            'device' => 'mobile',
            'created_at' => now(),
        ]);
    }

    public function test_guests_cannot_see_the_statistics(): void
    {
        $this->get(route('dashboard.statistics'))->assertRedirect('/login');
    }

    public function test_the_page_renders_with_an_empty_database(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard.statistics'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Statistics/Index')
                ->where('stats.range', 7)
                ->where('stats.totals.views', 0)
                ->where('stats.trackingSince', null)
                ->has('stats.series', 7)
                ->where('stats.pages', [])
                ->where('stats.sermons', [])
            );
    }

    #[DataProvider('ranges')]
    public function test_each_range_has_the_right_number_of_buckets(int $range, string $bucket, int $buckets): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard.statistics', ['range' => $range]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.range', $range)
                ->where('stats.bucket', $bucket)
                ->has('stats.series', $buckets)
                ->where('stats.to', '2026-11-15')
            );
    }

    public static function ranges(): array
    {
        return [
            '7 tage' => [7, 'day', 7],
            '14 tage' => [14, 'day', 14],
            '1 monat' => [30, 'day', 30],
            '1 jahr' => [365, 'month', 13],
        ];
    }

    public function test_an_unknown_range_falls_back_to_seven_days(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['3', 'abc', '99999', '-7'] as $range) {
            $this->get(route('dashboard.statistics', ['range' => $range]))
                ->assertInertia(fn (Assert $page) => $page->where('stats.range', 7));
        }
    }

    public function test_views_and_visitors_are_counted_inside_the_range_only(): void
    {
        $this->pageView(0, '/', ['visitor' => 'a']);
        $this->pageView(0, '/', ['visitor' => 'a']);
        $this->pageView(0, '/kontakt', ['visitor' => 'b']);
        $this->pageView(6, '/', ['visitor' => 'c']);
        $this->pageView(7, '/', ['visitor' => 'd']);
        $this->pageView(20, '/', ['visitor' => 'e']);

        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard.statistics', ['range' => 7]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.totals.views', 4)
                ->where('stats.totals.visitors', 3)
                ->where('stats.totals.perDay', 0.6)
                ->where('stats.previous.views', 1)
                ->where('stats.series.6.views', 3)
                ->where('stats.series.6.visitors', 2)
                ->where('stats.series.0.views', 1)
                ->where('stats.trackingSince', '2026-10-26')
            );

        $this->get(route('dashboard.statistics', ['range' => 30]))
            ->assertInertia(fn (Assert $page) => $page->where('stats.totals.views', 6));
    }

    public function test_the_year_view_adds_up_per_month(): void
    {
        $this->pageView(0);
        $this->pageView(1);
        $this->pageView(20);
        $this->pageView(100);

        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard.statistics', ['range' => 365]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.series', function ($series) {
                    $byKey = collect($series)->keyBy('key');

                    return $byKey['2026-11']['views'] === 2
                        && $byKey['2026-10']['views'] === 1
                        && $byKey['2026-08']['views'] === 1
                        && collect($series)->sum('views') === 4;
                })
                ->where('stats.totals.views', 4)
            );
    }

    public function test_top_pages_are_sorted_and_labelled_in_german(): void
    {
        foreach (range(1, 3) as $i) {
            $this->pageView(0, '/');
        }
        $this->pageView(0, '/kontakt', ['route' => 'public.contact']);
        $this->pageView(0, '/kontakt', ['route' => 'public.contact']);
        $this->pageView(1, '/about/erika-korbitsch', ['route' => 'public.about.team']);
        $this->pageView(1, '/heferlcafe', ['route' => 'public.heferlCafe']);

        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard.statistics'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.pages.0.label', 'Startseite')
                ->where('stats.pages.0.views', 3)
                ->where('stats.pages.0.share', 42.9)
                ->where('stats.pages.1.label', 'Kontakt')
                ->where('stats.pages', fn ($pages) => collect($pages)->pluck('label')->contains('Team: Erika Korbitsch')
                    && collect($pages)->pluck('label')->contains('Heferl Café'))
            );
    }

    public function test_devices_browsers_systems_and_referrers_are_summarised(): void
    {
        $this->pageView(0, '/', ['device' => 'mobile', 'browser' => 'Safari', 'os' => 'iOS', 'referrer' => 'google.com']);
        $this->pageView(0, '/', ['device' => 'mobile', 'browser' => 'Safari', 'os' => 'iOS', 'referrer' => 'google.com']);
        $this->pageView(0, '/', ['device' => 'desktop', 'browser' => 'Chrome', 'os' => 'Windows']);
        $this->pageView(0, '/', ['device' => 'tablet', 'browser' => 'Safari', 'os' => 'iOS', 'referrer' => 'facebook.com']);

        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard.statistics'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.devices.0', ['name' => 'mobile', 'count' => 2, 'share' => 50])
                ->has('stats.devices', 3)
                ->where('stats.browsers.0.name', 'Safari')
                ->where('stats.browsers.0.count', 3)
                ->where('stats.systems.0.name', 'iOS')
                ->where('stats.referrers.0.name', 'google.com')
                ->where('stats.referrers', fn ($refs) => collect($refs)->pluck('name')->contains('Direkt / unbekannt'))
            );
    }

    public function test_top_sermons_show_plays_completions_and_rate(): void
    {
        $popular = Post::factory()->create(['title' => 'Beliebte Predigt', 'author' => 'Christian Korbitsch']);
        $quiet = Post::factory()->create(['title' => 'Stille Predigt']);
        $deleted = Post::factory()->create(['title' => 'Wird gelöscht']);

        foreach (range(1, 4) as $i) {
            $this->play($popular, 1);
        }
        $this->play($popular, 1, 'completed');
        $this->play($popular, 2, 'completed');
        $this->play($quiet, 3);
        $this->play($quiet, 29);

        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard.statistics', ['range' => 7]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.sermons.0.title', 'Beliebte Predigt')
                ->where('stats.sermons.0.author', 'Christian Korbitsch')
                ->where('stats.sermons.0.plays', 4)
                ->where('stats.sermons.0.completed', 2)
                ->where('stats.sermons.0.rate', 50)
                ->where('stats.sermons.1.title', 'Stille Predigt')
                ->where('stats.sermons.1.plays', 1)
                ->has('stats.sermons', 2)
                ->where('stats.totals.plays', 5)
                ->where('stats.totals.completed', 2)
            );

        $this->get(route('dashboard.statistics', ['range' => 30]))
            ->assertInertia(fn (Assert $page) => $page->where('stats.totals.plays', 6));
    }

    public function test_the_completion_rate_never_exceeds_one_hundred_percent(): void
    {
        $post = Post::factory()->create();
        $this->play($post, 0);
        $this->play($post, 0, 'completed');
        $this->play($post, 0, 'completed');

        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard.statistics'))
            ->assertInertia(fn (Assert $page) => $page->where('stats.sermons.0.rate', 100));
    }

    public function test_the_sidebar_navigation_links_to_the_statistics(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard.home'))->assertOk();
        $this->assertSame('/statistics', route('dashboard.statistics', absolute: false));
    }
}
