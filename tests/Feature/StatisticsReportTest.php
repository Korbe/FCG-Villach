<?php

namespace Tests\Feature;

use App\Mail\MonthlyStatisticsReport;
use App\Models\PageView;
use App\Models\Post;
use App\Models\SermonPlay;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class StatisticsReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo(Carbon::parse('2026-11-01 06:00:00', 'Europe/Vienna'));
    }

    private function views(string $day, int $count, string $path = '/', string $route = 'public.home', string $device = 'desktop', ?string $referrer = null): void
    {
        foreach (range(1, $count) as $i) {
            PageView::create([
                'day' => $day, 'path' => $path, 'route' => $route, 'device' => $device,
                'browser' => 'Chrome', 'os' => 'Windows', 'referrer' => $referrer,
                'visitor' => "v$i", 'created_at' => now(),
            ]);
        }
    }

    public function test_it_reports_the_previous_month_to_the_office_by_default(): void
    {
        $this->artisan('statistics:report')->assertSuccessful();

        Mail::assertSent(MonthlyStatisticsReport::class, function (MonthlyStatisticsReport $mail) {
            return $mail->hasTo('office@fcg-villach.at')
                && $mail->monthName === 'Oktober 2026'
                && $mail->envelope()->subject === 'Statistik Oktober 2026 - FCG Villach';
        });
        Mail::assertSentCount(1);
    }

    public function test_a_specific_month_can_be_requested(): void
    {
        $this->artisan('statistics:report', ['--month' => '2026-03'])->assertSuccessful();

        Mail::assertSent(MonthlyStatisticsReport::class, fn ($mail) => $mail->monthName === 'März 2026');
    }

    public function test_in_january_the_report_covers_december_of_the_year_before(): void
    {
        $this->travelTo(Carbon::parse('2027-01-01 06:00:00', 'Europe/Vienna'));

        $this->artisan('statistics:report')->assertSuccessful();

        Mail::assertSent(MonthlyStatisticsReport::class, fn ($mail) => $mail->monthName === 'Dezember 2026');
    }

    public function test_the_recipient_can_be_changed_by_option_and_by_config(): void
    {
        $this->artisan('statistics:report', ['--to' => 'pastor@example.com'])->assertSuccessful();
        Mail::assertSent(MonthlyStatisticsReport::class, fn ($mail) => $mail->hasTo('pastor@example.com'));

        config(['statistics.report_to' => 'kasse@example.com']);
        $this->artisan('statistics:report')->assertSuccessful();
        Mail::assertSent(MonthlyStatisticsReport::class, fn ($mail) => $mail->hasTo('kasse@example.com'));
    }

    public function test_the_default_recipient_is_the_office_address(): void
    {
        $this->assertSame('office@fcg-villach.at', config('statistics.report_to'));
    }

    public function test_invalid_input_sends_nothing(): void
    {
        foreach (['2026-13', '2026-00', '26-10', 'oktober', '2026-1'] as $month) {
            $this->artisan('statistics:report', ['--month' => $month])->assertExitCode(2);
        }
        $this->artisan('statistics:report', ['--to' => 'keine-mail'])->assertExitCode(2);

        Mail::assertNothingSent();
    }

    public function test_a_mail_failure_is_reported_as_a_failed_command(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP nicht erreichbar'));

        $this->artisan('statistics:report')->assertFailed();
    }

    public function test_the_report_contains_the_numbers_of_the_month_and_the_comparison(): void
    {
        $this->views('2026-10-05', 6, '/', 'public.home', 'mobile', 'google.com');
        $this->views('2026-10-06', 4, '/heferlcafe', 'public.heferlCafe');
        $this->views('2026-09-10', 5);
        $this->views('2026-11-01', 9);

        $post = Post::factory()->create(['title' => 'Vertrauen lernen']);
        foreach (range(1, 3) as $i) {
            SermonPlay::create(['post_id' => $post->id, 'day' => '2026-10-07', 'type' => 'viewed', 'device' => 'mobile', 'created_at' => now()]);
        }
        SermonPlay::create(['post_id' => $post->id, 'day' => '2026-10-07', 'type' => 'completed', 'device' => 'mobile', 'created_at' => now()]);

        $this->artisan('statistics:report')->assertSuccessful();

        Mail::assertSent(MonthlyStatisticsReport::class, function (MonthlyStatisticsReport $mail) {
            $this->assertSame(10, $mail->stats['totals']['views']);
            $this->assertSame(5, $mail->stats['previous']['views']);

            $html = $mail->render();
            foreach (['Statistik Oktober 2026', 'Seitenaufrufe', 'Startseite', 'Heferl Café', 'Vertrauen lernen',
                'google.com', 'Smartphone', '+100 %', 'Statistik im Dashboard ansehen'] as $text) {
                $this->assertStringContainsString($text, $html);
            }

            return true;
        });
    }

    public function test_an_empty_month_still_produces_a_readable_report(): void
    {
        $this->artisan('statistics:report')->assertSuccessful();

        Mail::assertSent(MonthlyStatisticsReport::class, function (MonthlyStatisticsReport $mail) {
            $this->assertStringContainsString('keine Seitenaufrufe aufgezeichnet', $mail->render());

            return true;
        });
    }

    public function test_the_month_comparison_uses_calendar_months(): void
    {
        $this->views('2026-02-28', 3);
        $this->views('2026-03-01', 7);
        $this->views('2026-03-31', 2);
        $this->views('2026-04-01', 50);

        $stats = app(\App\Services\StatisticsService::class)
            ->forMonth(\Carbon\CarbonImmutable::parse('2026-03-15'));

        $this->assertSame('2026-03-01', $stats['from']);
        $this->assertSame('2026-03-31', $stats['to']);
        $this->assertSame(31, $stats['range']);
        $this->assertSame(9, $stats['totals']['views']);
        $this->assertSame(3, $stats['previous']['views']);
    }

    public function test_the_report_is_scheduled_for_the_first_of_each_month(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains($event->command, 'statistics:report'));

        $this->assertCount(1, $events);
        $this->assertSame('0 6 1 * *', $events->first()->expression);
        $this->assertSame('Europe/Vienna', (string) $events->first()->timezone);
    }

    public function test_change_formatting(): void
    {
        $this->assertSame('+50 %', MonthlyStatisticsReport::formatChange(150, 100));
        $this->assertSame('-25 %', MonthlyStatisticsReport::formatChange(75, 100));
        $this->assertSame('0 %', MonthlyStatisticsReport::formatChange(100, 100));
        $this->assertSame('neu', MonthlyStatisticsReport::formatChange(10, 0));
        $this->assertSame('–', MonthlyStatisticsReport::formatChange(0, 0));
        $this->assertNull(MonthlyStatisticsReport::change(5, 0));
    }
}
