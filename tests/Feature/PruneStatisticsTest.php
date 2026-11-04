<?php

namespace Tests\Feature;

use App\Models\PageView;
use App\Models\Post;
use App\Models\SermonPlay;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PruneStatisticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_statistics_are_deleted_and_recent_ones_are_kept(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 12:00:00', 'Europe/Vienna'));
        $post = Post::factory()->create();

        foreach (['2026-11-14', '2025-11-01', '2025-09-01'] as $day) {
            PageView::create(['day' => $day, 'path' => '/', 'device' => 'desktop', 'visitor' => 'x', 'created_at' => now()]);
            SermonPlay::create(['post_id' => $post->id, 'day' => $day, 'type' => 'viewed', 'device' => 'desktop', 'created_at' => now()]);
        }

        $this->artisan('statistics:prune')->assertSuccessful();

        $this->assertSame(['2025-11-01', '2026-11-14'], PageView::orderBy('day')->get()->map(fn ($v) => $v->day->toDateString())->all());
        $this->assertDatabaseCount('sermon_plays', 2);
    }

    public function test_the_retention_period_can_be_changed(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 12:00:00', 'Europe/Vienna'));
        PageView::create(['day' => '2026-11-01', 'path' => '/', 'device' => 'desktop', 'visitor' => 'x', 'created_at' => now()]);
        PageView::create(['day' => '2026-11-14', 'path' => '/', 'device' => 'desktop', 'visitor' => 'y', 'created_at' => now()]);

        $this->artisan('statistics:prune', ['--days' => 7])->assertSuccessful();

        $this->assertDatabaseCount('page_views', 1);
    }

    public function test_pruning_runs_daily(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(fn ($event) => str_contains($event->command, 'statistics:prune'));

        $this->assertCount(1, $events);
        $this->assertSame('0 0 * * *', $events->first()->expression);
    }
}
