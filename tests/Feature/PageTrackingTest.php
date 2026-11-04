<?php

namespace Tests\Feature;

use App\Models\PageView;
use App\Models\Post;
use App\Models\SermonPlay;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Tests\Unit\UserAgentTest;

class PageTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function visit(string $path, string $ua = UserAgentTest::WINDOWS_CHROME, array $headers = [])
    {
        return $this->withHeaders(array_merge(['User-Agent' => $ua], $headers))->get($path);
    }

    public function test_a_public_page_view_is_recorded(): void
    {
        $this->visit('/kontakt')->assertOk();

        $this->assertDatabaseCount('page_views', 1);
        $view = PageView::first();
        $this->assertSame('/kontakt', $view->path);
        $this->assertSame('public.contact', $view->route);
        $this->assertSame('desktop', $view->device);
        $this->assertSame('Chrome', $view->browser);
        $this->assertSame('Windows', $view->os);
    }

    public function test_the_start_page_is_recorded_as_slash(): void
    {
        $this->visit('/');

        $this->assertSame('/', PageView::firstOrFail()->path);
    }

    public function test_query_strings_are_not_stored(): void
    {
        $this->visit('/predigten/archiv?page=2&geheim=abc');

        $this->assertSame('/predigten/archiv', PageView::firstOrFail()->path);
    }

    public function test_mobile_and_tablet_devices_are_told_apart(): void
    {
        $this->visit('/', UserAgentTest::IPHONE);
        $this->visit('/', UserAgentTest::IPAD);
        $this->visit('/', UserAgentTest::WINDOWS_CHROME);

        $this->assertSame(['desktop', 'mobile', 'tablet'], PageView::orderBy('device')->pluck('device')->all());
    }

    public function test_team_pages_are_recorded_with_their_slug(): void
    {
        $this->visit('/about/erika-korbitsch');

        $view = PageView::firstOrFail();
        $this->assertSame('/about/erika-korbitsch', $view->path);
        $this->assertSame('public.about.team', $view->route);
    }

    public function test_bots_are_not_counted(): void
    {
        $this->visit('/', UserAgentTest::GOOGLEBOT);
        $this->visit('/', 'curl/8.4.0');

        $this->assertDatabaseCount('page_views', 0);
    }

    public function test_logged_in_team_members_are_not_counted(): void
    {
        $this->actingAs(User::factory()->create());

        $this->visit('/');

        $this->assertDatabaseCount('page_views', 0);
    }

    public function test_login_and_unknown_pages_are_not_counted(): void
    {
        $this->visit('/login');
        $this->visit('/gibt-es-nicht')->assertNotFound();
        $this->visit('/about/niemand')->assertNotFound();

        $this->assertDatabaseCount('page_views', 0);
    }

    public function test_admin_pages_are_not_counted(): void
    {
        $this->actingAs(User::factory()->create());

        $this->visit('/statistics')->assertOk();
        $this->visit('/dashboard')->assertOk();

        $this->assertDatabaseCount('page_views', 0);
    }

    public function test_only_successful_get_requests_are_counted(): void
    {
        $post = Post::factory()->create();

        $this->post(route('public.blog.post.viewed', $post), [], ['User-Agent' => UserAgentTest::WINDOWS_CHROME]);

        $this->assertDatabaseCount('page_views', 0);
    }

    public function test_inertia_partial_reloads_and_prefetching_are_not_counted(): void
    {
        $this->visit('/', headers: ['X-Inertia' => 'true', 'X-Inertia-Partial-Data' => 'news', 'X-Inertia-Partial-Component' => 'Public/Home']);
        $this->visit('/', headers: ['Sec-Purpose' => 'prefetch']);

        $this->assertDatabaseCount('page_views', 0);
    }

    public function test_inertia_navigation_counts_as_a_page_view(): void
    {
        $this->visit('/kontakt', headers: ['X-Inertia' => 'true']);

        $this->assertDatabaseCount('page_views', 1);
    }

    public function test_only_external_referrers_are_stored(): void
    {
        $this->visit('/', headers: ['Referer' => 'https://www.google.com/search?q=fcg+villach']);
        $this->visit('/kontakt', headers: ['Referer' => url('/')]);
        $this->visit('/about');

        $this->assertSame('google.com', PageView::where('path', '/')->value('referrer'));
        $this->assertNull(PageView::where('path', '/kontakt')->value('referrer'));
        $this->assertNull(PageView::where('path', '/about')->value('referrer'));
    }

    public function test_neither_ip_address_nor_user_agent_is_stored(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->visit('/');

        $columns = Schema::getColumnListing('page_views');
        $this->assertNotContains('ip', $columns);
        $this->assertNotContains('ip_address', $columns);
        $this->assertNotContains('user_agent', $columns);

        $row = json_encode(PageView::firstOrFail()->getAttributes());
        $this->assertStringNotContainsString('203.0.113.77', $row);
        $this->assertStringNotContainsString('Mozilla', $row);
    }

    public function test_visitor_id_is_stable_per_visitor_and_day_but_changes_daily(): void
    {
        $this->travelTo(Carbon::parse('2026-11-05 10:00:00', 'Europe/Vienna'));

        $this->visit('/');
        $this->visit('/kontakt');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->visit('/');

        [$a1, $a2, $other] = PageView::orderBy('id')->pluck('visitor')->all();
        $this->assertSame($a1, $a2);
        $this->assertNotSame($a1, $other);
        $this->assertSame(16, strlen($a1));

        $this->travelTo(Carbon::parse('2026-11-06 10:00:00', 'Europe/Vienna'));
        $this->visit('/');

        $this->assertNotSame($a1, PageView::orderByDesc('id')->value('visitor'));
    }

    public function test_the_day_uses_vienna_time(): void
    {
        $this->travelTo(Carbon::parse('2026-11-05 23:30:00', 'UTC'));

        $this->visit('/');

        $this->assertSame('2026-11-06', PageView::firstOrFail()->day->toDateString());
    }

    public function test_a_tracking_failure_never_breaks_the_page(): void
    {
        Schema::drop('page_views');

        $this->visit('/kontakt')->assertOk();
    }

    public function test_sermon_plays_are_recorded_per_type_and_device(): void
    {
        $post = Post::factory()->create();
        $headers = ['User-Agent' => UserAgentTest::IPHONE];

        $this->post(route('public.blog.post.viewed', $post), [], $headers);
        $this->post(route('public.blog.post.completed', $post), [], $headers);

        $this->assertDatabaseCount('sermon_plays', 2);
        $this->assertSame(1, SermonPlay::where('type', 'viewed')->where('device', 'mobile')->count());
        $this->assertSame(1, SermonPlay::where('type', 'completed')->count());
        $this->assertSame(1, (int) $post->fresh()->viewed);
    }

    public function test_bot_plays_are_not_recorded_but_the_counter_still_works(): void
    {
        $post = Post::factory()->create();

        $this->post(route('public.blog.post.viewed', $post), [], ['User-Agent' => UserAgentTest::GOOGLEBOT]);

        $this->assertDatabaseCount('sermon_plays', 0);
        $this->assertSame(1, (int) $post->fresh()->viewed);
    }

    public function test_deleting_a_sermon_removes_its_plays(): void
    {
        $post = Post::factory()->create();
        $this->post(route('public.blog.post.viewed', $post), [], ['User-Agent' => UserAgentTest::WINDOWS_CHROME]);

        $post->delete();

        $this->assertDatabaseCount('sermon_plays', 0);
    }
}
