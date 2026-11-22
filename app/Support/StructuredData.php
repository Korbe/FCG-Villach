<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Builds the schema.org JSON-LD graph that is rendered into the HTML head on the server,
 * so that search engines and AI crawlers see it without executing JavaScript.
 */
class StructuredData
{
    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;

    private const PAGE_TYPES = [
        'Public/About' => 'AboutPage',
        'Public/Contact' => 'ContactPage',
        'Public/Events' => 'CollectionPage',
        'Public/Blog' => 'CollectionPage',
        'Public/BlogArchive' => 'CollectionPage',
        'Public/TeamSingle' => 'ProfilePage',
    ];

    private const REPEAT = ['weekly' => 'P1W', 'biweekly' => 'P2W', 'monthly_first' => 'P1M'];

    /**
     * @return string a complete <script type="application/ld+json"> element, or '' for non-public pages
     */
    public static function render(string $component, array $props, string $path, ?Carbon $now = null): string
    {
        $graph = self::graph($component, $props, $path, $now);

        if ($graph === []) {
            return '';
        }

        return '<script type="application/ld+json">'
            .json_encode(['@context' => 'https://schema.org', '@graph' => $graph], self::FLAGS)
            .'</script>';
    }

    public static function graph(string $component, array $props, string $path, ?Carbon $now = null): array
    {
        if (! str_starts_with($component, 'Public/')) {
            return [];
        }

        $now ??= now(config('church.timezone'));
        $url = self::url('/'.trim($path, '/'));

        $graph = [self::church(), self::website()];
        $graph = array_merge($graph, self::page($component, $props, $url, $now));

        return $graph;
    }

    public static function url(string $path = '/'): string
    {
        $base = rtrim(config('church.url'), '/');

        return $path === '/' || $path === '' ? $base : $base.'/'.ltrim($path, '/');
    }

    private static function churchId(): string
    {
        return self::url().'/#church';
    }

    private static function websiteId(): string
    {
        return self::url().'/#website';
    }

    public static function church(): array
    {
        $c = config('church');
        $logo = self::url($c['logo']);

        return [
            '@type' => ['Church', 'Organization'],
            '@id' => self::churchId(),
            'name' => $c['name'],
            'alternateName' => $c['alternate_name'],
            'url' => self::url(),
            'logo' => ['@type' => 'ImageObject', 'url' => $logo, 'contentUrl' => $logo],
            'image' => $logo,
            'description' => $c['description'],
            'email' => $c['email'],
            'telephone' => $c['telephone'],
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $c['address']['street'],
                'postalCode' => $c['address']['postal_code'],
                'addressLocality' => $c['address']['city'],
                'addressRegion' => $c['address']['region'],
                'addressCountry' => $c['address']['country'],
            ],
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => $c['geo']['latitude'],
                'longitude' => $c['geo']['longitude'],
            ],
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'contactType' => 'customer support',
                'email' => $c['email'],
                'telephone' => $c['telephone'],
                'availableLanguage' => 'de',
            ],
            'areaServed' => ['@type' => 'City', 'name' => $c['address']['city']],
            'knowsLanguage' => 'de',
            'publicAccess' => true,
            'memberOf' => ['@type' => 'Organization', 'name' => $c['member_of']],
        ];
    }

    public static function website(): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => self::websiteId(),
            'url' => self::url(),
            'name' => config('church.name'),
            'alternateName' => config('church.alternate_name'),
            'inLanguage' => config('church.locale'),
            'publisher' => ['@id' => self::churchId()],
        ];
    }

    private static function page(string $component, array $props, string $url, Carbon $now): array
    {
        $isTeam = $component === 'Public/TeamSingle';
        $config = config("church.pages.$component");

        if ($isTeam) {
            $name = $props['person']['name'] ?? null;
            $description = $props['person']['lead'] ?? null;
        } else {
            $name = $config['name'] ?? null;
            $description = $config['description'] ?? null;
        }

        $page = array_filter([
            '@type' => self::PAGE_TYPES[$component] ?? 'WebPage',
            '@id' => $url.'#webpage',
            'url' => $url,
            'name' => $name,
            'description' => $description ?: null,
            'inLanguage' => config('church.locale'),
            'isPartOf' => ['@id' => self::websiteId()],
            'about' => ['@id' => self::churchId()],
        ], fn ($value) => $value !== null);

        $nodes = [];
        $crumbs = self::breadcrumbs($component, $name, $url);
        if (count($crumbs) > 1) {
            $page['breadcrumb'] = ['@id' => $url.'#breadcrumb'];
            $nodes[] = self::breadcrumbList($url, $crumbs);
        }

        switch ($component) {
            case 'Public/Contact':
                $page['mainEntity'] = ['@id' => self::churchId()];
                break;

            case 'Public/Events':
                $nodes = array_merge($nodes, [self::eventList($url, $now)]);
                $page['mainEntity'] = ['@id' => $url.'#events'];
                break;

            case 'Public/HeferlCafe':
                if (isset(config('church.events')['heferl-cafe'])) {
                    $nodes[] = self::event('heferl-cafe', config('church.events.heferl-cafe'), $now);
                    $page['mainEntity'] = ['@id' => self::eventId('heferl-cafe', config('church.events.heferl-cafe'))];
                }
                break;

            case 'Public/TeamSingle':
                if ($person = self::person($props['person'] ?? [], $url)) {
                    $nodes[] = $person;
                    $page['mainEntity'] = ['@id' => $url.'#person'];
                }
                break;

            case 'Public/Blog':
            case 'Public/BlogArchive':
                $posts = $props['posts']['data'] ?? $props['posts'] ?? [];
                if ($list = self::sermonList($url, is_array($posts) ? $posts : [])) {
                    $nodes[] = $list;
                    $page['mainEntity'] = ['@id' => $url.'#sermons'];
                }
                break;
        }

        return array_merge([$page], $nodes);
    }

    /**
     * @return array<int, array{name: string, url: string}>
     */
    private static function breadcrumbs(string $component, ?string $name, string $url): array
    {
        $home = ['name' => 'Startseite', 'url' => self::url()];

        if ($component === 'Public/Home') {
            return [$home];
        }

        if ($component === 'Public/TeamSingle') {
            return [$home, ['name' => 'Über uns', 'url' => self::url('/about')], ['name' => (string) $name, 'url' => $url]];
        }

        if ($component === 'Public/BlogArchive') {
            return [$home, ['name' => 'Predigten', 'url' => self::url('/predigten')], ['name' => 'Archiv', 'url' => $url]];
        }

        return [$home, ['name' => (string) $name, 'url' => $url]];
    }

    private static function breadcrumbList(string $url, array $crumbs): array
    {
        $items = [];
        foreach (array_values($crumbs) as $i => $crumb) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $crumb['name'],
                'item' => $crumb['url'],
            ];
        }

        return ['@type' => 'BreadcrumbList', '@id' => $url.'#breadcrumb', 'itemListElement' => $items];
    }

    private static function person(array $person, string $url): ?array
    {
        if (empty($person['name'])) {
            return null;
        }

        return array_filter([
            '@type' => 'Person',
            '@id' => $url.'#person',
            'name' => $person['name'],
            'jobTitle' => $person['role'] ?: null,
            'description' => $person['lead'] ?: null,
            'image' => ! empty($person['imageUrl']) ? self::url($person['imageUrl']) : null,
            'url' => $url,
            'worksFor' => ['@id' => self::churchId()],
        ], fn ($value) => $value !== null);
    }

    private static function eventList(string $url, Carbon $now): array
    {
        $items = [];
        $position = 0;

        foreach (config('church.events') as $key => $event) {
            if ($event['frequency'] === null) {
                continue;
            }

            $items[] = [
                '@type' => 'ListItem',
                'position' => ++$position,
                'item' => self::event($key, $event, $now),
            ];
        }

        return ['@type' => 'ItemList', '@id' => $url.'#events', 'name' => 'Regelmäßige Veranstaltungen', 'itemListElement' => $items];
    }

    private static function eventId(string $key, array $event): string
    {
        return self::url($event['path']).'#'.$key;
    }

    public static function event(string $key, array $event, Carbon $now): array
    {
        $startTime = $event['start'].':00';
        $schedule = array_filter([
            '@type' => 'Schedule',
            'repeatFrequency' => self::REPEAT[$event['frequency']],
            'byDay' => 'https://schema.org/'.$event['day'],
            'byMonthWeek' => $event['frequency'] === 'monthly_first' ? 1 : null,
            'startTime' => $startTime,
            'endTime' => $event['end'] ? $event['end'].':00' : null,
            'scheduleTimezone' => config('church.timezone'),
        ], fn ($value) => $value !== null);

        $next = self::nextOccurrence($event, $now);

        $node = array_filter([
            '@type' => 'Event',
            '@id' => self::eventId($key, $event),
            'name' => $event['name'],
            'description' => $event['description'],
            'url' => self::url($event['path']),
            'startDate' => $next?->toIso8601String(),
            'endDate' => $next && $event['end'] ? $next->copy()->setTimeFromTimeString($event['end'])->toIso8601String() : null,
            'eventSchedule' => $schedule,
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'location' => $event['at_church'] ? ['@id' => self::churchId()] : null,
            'organizer' => ['@id' => self::churchId()],
            'image' => $event['image'] ? self::url($event['image']) : null,
            'inLanguage' => 'de',
            'isAccessibleForFree' => true,
            'offers' => [
                '@type' => 'Offer',
                'price' => 0,
                'priceCurrency' => 'EUR',
                'availability' => 'https://schema.org/InStock',
                'url' => self::url($event['path']),
            ],
        ], fn ($value) => $value !== null);

        return $node;
    }

    /**
     * Next start of an event, or null if it cannot be derived (every second week has no known starting week).
     */
    public static function nextOccurrence(array $event, Carbon $now): ?Carbon
    {
        $frequency = $event['frequency'] ?? null;
        $dayIndex = ['Sunday' => 0, 'Monday' => 1, 'Tuesday' => 2, 'Wednesday' => 3, 'Thursday' => 4, 'Friday' => 5, 'Saturday' => 6][$event['day'] ?? ''] ?? null;

        if (! in_array($frequency, ['weekly', 'monthly_first'], true) || $dayIndex === null) {
            return null;
        }

        $now = $now->copy()->setTimezone(config('church.timezone'));
        $isOver = function (Carbon $start) use ($event, $now): bool {
            $end = $event['end']
                ? $start->copy()->setTimeFromTimeString($event['end'])
                : $start->copy()->addHours(2);

            return $end->lt($now);
        };

        if ($frequency === 'weekly') {
            $day = $now->copy()->startOfDay();
            while ($day->dayOfWeek !== $dayIndex) {
                $day->addDay();
            }
            $start = $day->setTimeFromTimeString($event['start']);

            return $isOver($start) ? $start->addWeek() : $start;
        }

        for ($month = 0; $month < 3; $month++) {
            $first = $now->copy()->startOfMonth()->addMonthsNoOverflow($month)->firstOfMonth($dayIndex);
            $start = $first->setTimeFromTimeString($event['start']);

            if (! $isOver($start)) {
                return $start;
            }
        }

        return null;
    }

    private static function sermonList(string $url, array $posts): ?array
    {
        $items = [];

        foreach ($posts as $post) {
            if (empty($post['audio']) || empty($post['title'])) {
                continue;
            }

            $date = null;
            if (! empty($post['published_at'])) {
                try {
                    $date = Carbon::createFromFormat('d.m.Y', $post['published_at'], config('church.timezone'))->toDateString();
                } catch (\Throwable) {
                    $date = null;
                }
            }

            $items[] = [
                '@type' => 'ListItem',
                'position' => count($items) + 1,
                'item' => array_filter([
                    '@type' => 'AudioObject',
                    'name' => $post['title'],
                    'contentUrl' => $post['audio'],
                    'uploadDate' => $date,
                    'creator' => ! empty($post['author']) ? ['@type' => 'Person', 'name' => $post['author']] : null,
                    'publisher' => ['@id' => self::churchId()],
                    'inLanguage' => 'de',
                ], fn ($value) => $value !== null),
            ];
        }

        if ($items === []) {
            return null;
        }

        return ['@type' => 'ItemList', '@id' => $url.'#sermons', 'name' => 'Predigten', 'itemListElement' => $items];
    }
}
