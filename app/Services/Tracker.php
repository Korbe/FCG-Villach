<?php

namespace App\Services;

use App\Models\PageView;
use App\Models\Post;
use App\Models\SermonPlay;
use App\Support\UserAgent;
use Illuminate\Http\Request;
use Throwable;

/**
 * Anonymous, cookie-free statistics. No IP address and no user agent is stored:
 * a visitor is only a short hash that changes every day, so nobody can be
 * recognised across days.
 */
class Tracker
{
    public const TIMEZONE = 'Europe/Vienna';

    public static function today(): string
    {
        return now(self::TIMEZONE)->toDateString();
    }

    public function shouldTrack(Request $request, int $status): bool
    {
        if ($status !== 200 || ! $request->isMethod('GET')) {
            return false;
        }

        $routeName = $request->route()?->getName();
        if (! $routeName || ! str_starts_with($routeName, 'public.')) {
            return false;
        }

        // Inertia partial reloads and browser prefetching are not real page views.
        if ($request->hasHeader('X-Inertia-Partial-Data') || $request->hasHeader('X-Inertia-Partial-Component')) {
            return false;
        }
        if (str_contains(strtolower($request->header('Purpose', '').$request->header('Sec-Purpose', '')), 'prefetch')) {
            return false;
        }

        // Do not count the team's own visits.
        if ($request->user() !== null) {
            return false;
        }

        return ! UserAgent::isBot($request->userAgent());
    }

    public function recordPageView(Request $request): void
    {
        try {
            $agent = UserAgent::parse($request->userAgent());

            PageView::create([
                'day' => self::today(),
                'path' => mb_substr('/'.trim($request->path(), '/'), 0, 191),
                'route' => $request->route()?->getName(),
                'device' => $agent['device'],
                'browser' => $agent['browser'],
                'os' => $agent['os'],
                'referrer' => $this->externalReferrer($request),
                'visitor' => $this->visitorHash($request),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function recordSermonPlay(Request $request, Post $post, string $type): void
    {
        try {
            if (UserAgent::isBot($request->userAgent())) {
                return;
            }

            SermonPlay::create([
                'post_id' => $post->id,
                'day' => self::today(),
                'type' => $type,
                'device' => UserAgent::parse($request->userAgent())['device'],
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function visitorHash(Request $request): string
    {
        return substr(hash('sha256', implode('|', [
            $request->ip(),
            $request->userAgent(),
            self::today(),
            config('app.key'),
        ])), 0, 16);
    }

    private function externalReferrer(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        if (! $host) {
            return null;
        }

        $host = preg_replace('/^www\./', '', strtolower($host));
        $own = preg_replace('/^www\./', '', strtolower($request->getHost()));

        return $host === $own ? null : mb_substr($host, 0, 120);
    }
}
