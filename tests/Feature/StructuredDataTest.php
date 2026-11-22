<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Support\StructuredData;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StructuredDataTest extends TestCase
{
    use RefreshDatabase;

    private function graph(string $path): array
    {
        $html = $this->get($path)->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('#<script type="application/ld\+json">#', $html), "$path: genau ein JSON-LD-Block erwartet");
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);

        $data = json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('https://schema.org', $data['@context']);

        return $data['@graph'];
    }

    private function node(array $graph, string $type): ?array
    {
        foreach ($graph as $node) {
            if (in_array($type, (array) $node['@type'], true)) {
                return $node;
            }
        }

        return null;
    }

    public static function publicPaths(): array
    {
        return [
            ['/'], ['/about'], ['/veranstaltungen'], ['/heferlcafe'], ['/predigten'],
            ['/predigten/archiv'], ['/kontakt'], ['/spenden'], ['/impressum'], ['/datenschutz'],
            ['/about/erika-korbitsch'],
        ];
    }

    #[DataProvider('publicPaths')]
    public function test_every_public_page_has_valid_json_ld_with_church_and_website(string $path): void
    {
        $graph = $this->graph($path);

        $church = $this->node($graph, 'Church');
        $this->assertSame(['Church', 'Organization'], $church['@type']);
        $this->assertSame('https://fcg-villach.at/#church', $church['@id']);
        $this->assertSame('Vassacher Straße 28', $church['address']['streetAddress']);
        $this->assertSame('office@fcg-villach.at', $church['email']);

        $website = $this->node($graph, 'WebSite');
        $this->assertSame('https://fcg-villach.at/#website', $website['@id']);
        $this->assertSame(['@id' => 'https://fcg-villach.at/#church'], $website['publisher']);
    }

    #[DataProvider('publicPaths')]
    public function test_every_reference_in_the_graph_points_to_an_existing_node(string $path): void
    {
        $graph = $this->graph($path);
        $ids = [];

        $collect = function ($value) use (&$collect, &$ids) {
            if (is_array($value)) {
                if (isset($value['@id']) && count($value) > 1) {
                    $ids[$value['@id']] = true;
                }
                foreach ($value as $child) {
                    $collect($child);
                }
            }
        };
        $collect($graph);

        $refs = [];
        $find = function ($value) use (&$find, &$refs) {
            if (is_array($value)) {
                if (array_keys($value) === ['@id']) {
                    $refs[] = $value['@id'];
                }
                foreach ($value as $child) {
                    $find($child);
                }
            }
        };
        $find($graph);

        foreach ($refs as $ref) {
            $this->assertArrayHasKey($ref, $ids, "$path: Verweis auf unbekannten Knoten $ref");
        }
    }

    public function test_page_types_and_urls(): void
    {
        $expected = [
            '/about' => 'AboutPage',
            '/kontakt' => 'ContactPage',
            '/veranstaltungen' => 'CollectionPage',
            '/predigten' => 'CollectionPage',
            '/predigten/archiv' => 'CollectionPage',
            '/spenden' => 'WebPage',
            '/impressum' => 'WebPage',
            '/' => 'WebPage',
        ];

        foreach ($expected as $path => $type) {
            $page = $this->node($this->graph($path), $type);
            $this->assertNotNull($page, "$path: $type fehlt");
            $this->assertSame('https://fcg-villach.at'.($path === '/' ? '' : $path), $page['url']);
            $this->assertSame('de-AT', $page['inLanguage']);
        }
    }

    public function test_breadcrumbs_exist_except_on_the_start_page(): void
    {
        $this->assertNull($this->node($this->graph('/'), 'BreadcrumbList'));

        $crumbs = $this->node($this->graph('/about/erika-korbitsch'), 'BreadcrumbList')['itemListElement'];
        $this->assertSame(['Startseite', 'Über uns', 'Erika Korbitsch'], array_column($crumbs, 'name'));
        $this->assertSame([1, 2, 3], array_column($crumbs, 'position'));
        $this->assertSame('https://fcg-villach.at/about', $crumbs[1]['item']);

        $archive = $this->node($this->graph('/predigten/archiv'), 'BreadcrumbList')['itemListElement'];
        $this->assertSame(['Startseite', 'Predigten', 'Archiv'], array_column($archive, 'name'));
    }

    public function test_team_page_has_a_person_with_role_and_employer(): void
    {
        $graph = $this->graph('/about/christian-korbitsch');

        $this->assertNotNull($this->node($graph, 'ProfilePage'));
        $person = $this->node($graph, 'Person');
        $this->assertSame('Christian Korbitsch', $person['name']);
        $this->assertSame('Pastor', $person['jobTitle']);
        $this->assertSame(['@id' => 'https://fcg-villach.at/#church'], $person['worksFor']);
        $this->assertStringStartsWith('https://fcg-villach.at/images/portraits/Christian-Korbitsch.jpg', $person['image']);
        $this->assertArrayNotHasKey('email', $person);
        $this->assertArrayNotHasKey('telephone', $person);
    }

    public function test_a_team_member_without_role_gets_no_empty_job_title(): void
    {
        $person = $this->node($this->graph('/about/natania-tochukwu'), 'Person');

        $this->assertArrayNotHasKey('jobTitle', $person);
        $this->assertSame('Natania Tochukwu', $person['name']);
    }

    public function test_the_heferl_cafe_page_describes_the_monthly_event(): void
    {
        $event = $this->node($this->graph('/heferlcafe'), 'Event');

        $this->assertSame('Heferl Café', $event['name']);
        $this->assertSame('P1M', $event['eventSchedule']['repeatFrequency']);
        $this->assertSame('https://schema.org/Friday', $event['eventSchedule']['byDay']);
        $this->assertSame(1, $event['eventSchedule']['byMonthWeek']);
        $this->assertSame('14:00:00', $event['eventSchedule']['startTime']);
        $this->assertSame('18:00:00', $event['eventSchedule']['endTime']);
        $this->assertSame('Europe/Vienna', $event['eventSchedule']['scheduleTimezone']);
        $this->assertSame(['@id' => 'https://fcg-villach.at/#church'], $event['location']);
        $this->assertTrue($event['isAccessibleForFree']);
        $this->assertSame(0, $event['offers']['price']);
    }

    public function test_the_events_page_lists_all_events_with_a_fixed_schedule(): void
    {
        $list = $this->node($this->graph('/veranstaltungen'), 'ItemList');
        $names = array_column(array_column($list['itemListElement'], 'item'), 'name');

        $this->assertSame(['Gottesdienst', 'Gemeindegebet', 'Heferl Café', 'Bibelstunde', 'Hauskreis Erika'], $names);
        $this->assertNotContains('Gebet & Seelsorge', $names);

        $service = $list['itemListElement'][0]['item'];
        $this->assertSame('P1W', $service['eventSchedule']['repeatFrequency']);
        $this->assertSame('https://schema.org/Sunday', $service['eventSchedule']['byDay']);
        $this->assertSame('10:00:00', $service['eventSchedule']['startTime']);
    }

    public function test_the_location_is_only_set_where_it_is_known(): void
    {
        $items = array_column(array_column($this->node($this->graph('/veranstaltungen'), 'ItemList')['itemListElement'], 'item'), null, 'name');

        $this->assertArrayHasKey('location', $items['Gottesdienst']);
        $this->assertArrayHasKey('location', $items['Heferl Café']);
        $this->assertArrayNotHasKey('location', $items['Bibelstunde']);
        $this->assertArrayNotHasKey('location', $items['Hauskreis Erika']);
    }

    public function test_the_contact_page_points_to_the_church_as_main_entity(): void
    {
        $page = $this->node($this->graph('/kontakt'), 'ContactPage');

        $this->assertSame(['@id' => 'https://fcg-villach.at/#church'], $page['mainEntity']);
    }

    public function test_sermons_are_listed_as_audio_objects_without_empty_entries(): void
    {
        Post::factory()->create(['title' => 'Mit Audio', 'author' => 'Christian Korbitsch', 'published_at' => '2026-10-04 10:00:00'])
            ->addMediaFromString('x')->usingFileName('predigt.mp3')->toMediaCollection('audio');
        Post::factory()->create(['title' => 'Ohne Audio', 'published_at' => now()->subDay()]);

        $list = $this->node($this->graph('/predigten'), 'ItemList');

        $this->assertCount(1, $list['itemListElement']);
        $audio = $list['itemListElement'][0]['item'];
        $this->assertSame('AudioObject', $audio['@type']);
        $this->assertSame('Mit Audio', $audio['name']);
        $this->assertSame('2026-10-04', $audio['uploadDate']);
        $this->assertSame('Christian Korbitsch', $audio['creator']['name']);
        $this->assertStringContainsString('predigt.mp3', $audio['contentUrl']);
    }

    public function test_no_sermon_list_when_there_are_no_sermons(): void
    {
        $this->assertNull($this->node($this->graph('/predigten'), 'ItemList'));
    }

    public function test_non_public_pages_get_no_json_ld(): void
    {
        $this->assertStringNotContainsString('application/ld+json', $this->get('/login')->getContent());
        $this->assertStringNotContainsString('application/ld+json', $this->get('/gibt-es-nicht')->getContent());
    }

    public function test_json_ld_cannot_be_broken_out_of_the_script_tag(): void
    {
        Post::factory()->create(['title' => '</script><script>alert(1)</script>', 'published_at' => now()->subDay()])
            ->addMediaFromString('x')->usingFileName('a.mp3')->toMediaCollection('audio');

        $html = $this->get('/predigten')->getContent();
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);

        $this->assertStringNotContainsString('<script>alert', $match[1]);

        $list = $this->node(json_decode($match[1], true)['@graph'], 'ItemList');
        $this->assertSame('</script><script>alert(1)</script>', $list['itemListElement'][0]['item']['name']);
    }

    public function test_next_occurrence_of_weekly_events(): void
    {
        $event = config('church.events.gottesdienst');

        // Saturday -> next day (Sunday)
        $next = StructuredData::nextOccurrence($event, Carbon::parse('2026-11-21 12:00', 'Europe/Vienna'));
        $this->assertSame('2026-11-22T10:00:00+01:00', $next->toIso8601String());

        // Sunday 09:00 -> same day
        $next = StructuredData::nextOccurrence($event, Carbon::parse('2026-11-22 09:00', 'Europe/Vienna'));
        $this->assertSame('2026-11-22', $next->toDateString());

        // Sunday 13:00, the service is over -> one week later
        $next = StructuredData::nextOccurrence($event, Carbon::parse('2026-11-22 13:00', 'Europe/Vienna'));
        $this->assertSame('2026-11-29', $next->toDateString());
    }

    public function test_next_occurrence_of_the_monthly_event(): void
    {
        $event = config('church.events.heferl-cafe');

        $this->assertSame('2026-12-04', StructuredData::nextOccurrence($event, Carbon::parse('2026-11-22 12:00', 'Europe/Vienna'))->toDateString());
        $this->assertSame('2026-12-04T14:00:00+01:00', StructuredData::nextOccurrence($event, Carbon::parse('2026-11-22 12:00', 'Europe/Vienna'))->toIso8601String());
        // first Friday of November 2026 is the 6th: still running at 15:00
        $this->assertSame('2026-11-06', StructuredData::nextOccurrence($event, Carbon::parse('2026-11-06 15:00', 'Europe/Vienna'))->toDateString());
        // after 18:00 -> next month
        $this->assertSame('2026-12-04', StructuredData::nextOccurrence($event, Carbon::parse('2026-11-06 19:00', 'Europe/Vienna'))->toDateString());
        // year change
        $this->assertSame('2027-01-01', StructuredData::nextOccurrence($event, Carbon::parse('2026-12-20 12:00', 'Europe/Vienna'))->toDateString());
    }

    public function test_events_without_a_known_start_week_have_no_start_date(): void
    {
        $this->assertNull(StructuredData::nextOccurrence(config('church.events.bibelstunde'), now()));
        $this->assertNull(StructuredData::nextOccurrence(config('church.events.gebet-seelsorge'), now()));
    }

    public function test_the_heferl_event_has_start_and_end_date_in_vienna_time(): void
    {
        $this->travelTo(Carbon::parse('2026-11-22 12:00', 'Europe/Vienna'));

        $event = $this->node($this->graph('/heferlcafe'), 'Event');

        $this->assertSame('2026-12-04T14:00:00+01:00', $event['startDate']);
        $this->assertSame('2026-12-04T18:00:00+01:00', $event['endDate']);
    }

    public function test_summer_time_is_handled(): void
    {
        $next = StructuredData::nextOccurrence(config('church.events.heferl-cafe'), Carbon::parse('2026-06-20 12:00', 'Europe/Vienna'));

        $this->assertSame('2026-07-03T14:00:00+02:00', $next->toIso8601String());
    }
}
