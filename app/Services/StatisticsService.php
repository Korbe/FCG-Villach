<?php

namespace App\Services;

use App\Models\Post;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StatisticsService
{
    public const RANGES = [7, 14, 30, 365];

    private const PAGE_LABELS = [
        'public.home' => 'Startseite',
        'public.about' => 'Über uns',
        'public.events' => 'Veranstaltungen',
        'public.donate' => 'Spenden',
        'public.contact' => 'Kontakt',
        'public.blog' => 'Predigten',
        'public.blog.archive' => 'Predigten-Archiv',
        'public.heferlCafe' => 'Heferl Café',
        'public.imprint' => 'Impressum',
        'public.privacy' => 'Datenschutz',
    ];

    public static function normalizeRange(mixed $range): int
    {
        return in_array((int) $range, self::RANGES, true) ? (int) $range : 7;
    }

    public function forRange(int $days): array
    {
        $to = CarbonImmutable::parse(Tracker::today(), Tracker::TIMEZONE);
        $from = $to->subDays($days - 1);
        $previousTo = $from->subDay();
        $previousFrom = $previousTo->subDays($days - 1);

        return $this->forPeriod($from, $to, $previousFrom, $previousTo, $days > 30);
    }

    /**
     * Statistics for the calendar month containing $month, compared with the month before.
     */
    public function forMonth(CarbonImmutable $month): array
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth()->startOfDay();
        $previousFrom = $from->subMonthNoOverflow()->startOfMonth();
        $previousTo = $from->subDay();

        return $this->forPeriod($from, $to, $previousFrom, $previousTo, false);
    }

    public function forPeriod(
        CarbonImmutable $from,
        CarbonImmutable $to,
        CarbonImmutable $previousFrom,
        CarbonImmutable $previousTo,
        bool $byMonth = false,
    ): array {
        $days = (int) $from->diffInDays($to) + 1;

        $daily = $this->dailyViews($from, $to);
        $totalViews = (int) $daily->sum('views');
        $totalVisitors = (int) $daily->sum('visitors');
        $plays = $this->playTotals($from, $to);

        $previousDaily = $this->dailyViews($previousFrom, $previousTo);
        $previousPlays = $this->playTotals($previousFrom, $previousTo);

        return [
            'range' => $days,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'bucket' => $byMonth ? 'month' : 'day',
            'trackingSince' => ($since = DB::table('page_views')->min('day')) ? substr((string) $since, 0, 10) : null,
            'series' => $this->series($daily, $from, $to, $byMonth),
            'totals' => [
                'views' => $totalViews,
                'visitors' => $totalVisitors,
                'perDay' => round($totalViews / $days, 1),
                'plays' => $plays['plays'],
                'completed' => $plays['completed'],
            ],
            'previous' => [
                'views' => (int) $previousDaily->sum('views'),
                'visitors' => (int) $previousDaily->sum('visitors'),
                'plays' => $previousPlays['plays'],
            ],
            'pages' => $this->topPages($from, $to, $totalViews),
            'sermons' => $this->topSermons($from, $to),
            'devices' => $this->distribution('device', $from, $to, 3),
            'browsers' => $this->distribution('browser', $from, $to, 6),
            'systems' => $this->distribution('os', $from, $to, 6),
            'referrers' => $this->distribution('referrer', $from, $to, 8, 'Direkt / unbekannt'),
        ];
    }

    private function dailyViews(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DB::table('page_views')
            ->selectRaw('day, count(*) as views, count(distinct visitor) as visitors')
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->groupBy('day')
            ->get()
            ->map(fn ($row) => (object) [
                'day' => substr((string) $row->day, 0, 10),
                'views' => (int) $row->views,
                'visitors' => (int) $row->visitors,
            ])
            ->keyBy('day');
    }

    private function series(Collection $daily, CarbonImmutable $from, CarbonImmutable $to, bool $byMonth): array
    {
        $buckets = [];

        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $key = $byMonth ? $day->format('Y-m') : $day->toDateString();
            $buckets[$key] ??= [
                'key' => $key,
                'label' => $byMonth ? $day->locale('de')->translatedFormat('M y') : $day->format('d.m.'),
                'views' => 0,
                'visitors' => 0,
            ];

            $row = $daily->get($day->toDateString());
            if ($row) {
                $buckets[$key]['views'] += $row->views;
                $buckets[$key]['visitors'] += $row->visitors;
            }
        }

        return array_values($buckets);
    }

    private function playTotals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = DB::table('sermon_plays')
            ->selectRaw("sum(case when type = 'viewed' then 1 else 0 end) as plays, sum(case when type = 'completed' then 1 else 0 end) as completed")
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->first();

        return ['plays' => (int) ($row->plays ?? 0), 'completed' => (int) ($row->completed ?? 0)];
    }

    private function topPages(CarbonImmutable $from, CarbonImmutable $to, int $total): array
    {
        return DB::table('page_views')
            ->select('path', 'route')
            ->selectRaw('count(*) as views')
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->groupBy('path', 'route')
            ->orderByDesc('views')
            ->orderBy('path')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'label' => $this->pageLabel($row->path, $row->route),
                'path' => $row->path,
                'views' => (int) $row->views,
                'share' => $total > 0 ? round($row->views / $total * 100, 1) : 0,
            ])
            ->all();
    }

    private function pageLabel(string $path, ?string $route): string
    {
        if ($route === 'public.about.team') {
            $slug = basename($path);

            return 'Team: '.(config("team.$slug.name") ?? $slug);
        }

        return self::PAGE_LABELS[$route] ?? $path;
    }

    private function topSermons(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = DB::table('sermon_plays')
            ->select('post_id')
            ->selectRaw("sum(case when type = 'viewed' then 1 else 0 end) as plays, sum(case when type = 'completed' then 1 else 0 end) as completed")
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->groupBy('post_id')
            ->orderByDesc('plays')
            ->orderByDesc('completed')
            ->limit(10)
            ->get();

        $posts = Post::whereIn('id', $rows->pluck('post_id'))->get()->keyBy('id');

        return $rows->map(function ($row) use ($posts) {
            $post = $posts->get($row->post_id);
            $plays = (int) $row->plays;
            $completed = (int) $row->completed;

            return [
                'id' => (int) $row->post_id,
                'title' => $post?->title ?? 'Gelöschte Predigt',
                'author' => $post?->author,
                'plays' => $plays,
                'completed' => $completed,
                'rate' => $plays > 0 ? min(100, (int) round($completed / $plays * 100)) : 0,
            ];
        })->all();
    }

    private function distribution(string $column, CarbonImmutable $from, CarbonImmutable $to, int $limit, ?string $nullLabel = null): array
    {
        $rows = DB::table('page_views')
            ->selectRaw("$column as name, count(*) as count")
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->groupBy($column)
            ->orderByDesc('count')
            ->orderBy($column)
            ->limit($limit)
            ->get();

        $total = (int) DB::table('page_views')
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->count();

        return $rows->map(fn ($row) => [
            'name' => $row->name ?? $nullLabel ?? 'Unbekannt',
            'count' => (int) $row->count,
            'share' => $total > 0 ? round($row->count / $total * 100, 1) : 0,
        ])->all();
    }
}
