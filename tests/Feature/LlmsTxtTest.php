<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LlmsTxtTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_is_served_as_plain_text_and_is_cacheable(): void
    {
        $this->get('/llms.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertHeader('Cache-Control', 'max-age=3600, public')
            ->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_it_follows_the_llms_txt_structure(): void
    {
        $text = $this->get('/llms.txt')->getContent();

        $this->assertStringStartsWith('# Freie Christengemeinde Villach (FCG Villach)', $text);
        $this->assertMatchesRegularExpression('/^> .+/m', $text);
        foreach (['## Seiten', '## Regelmäßige Termine', '## Team', '## Rechtliches', '## Optional'] as $heading) {
            $this->assertStringContainsString("\n$heading\n", $text);
        }
        $this->assertStringNotContainsString("\r", $text);
        $this->assertStringNotContainsString('<', $text);
    }

    public function test_it_contains_the_key_facts(): void
    {
        $text = $this->get('/llms.txt')->getContent();

        foreach (['Vassacher Straße 28, 9500 Villach', 'office@fcg-villach.at', '+43 650 5893093',
            'Gottesdienst: Jeden Sonntag um 10 Uhr', 'Heferl Café: Jeden ersten Freitag im Monat, 14 bis 18 Uhr',
            'Gebet & Seelsorge: Auf Anfrage'] as $fact) {
            $this->assertStringContainsString($fact, $text);
        }
    }

    public function test_all_links_are_absolute_and_point_to_existing_pages(): void
    {
        $text = $this->get('/llms.txt')->getContent();

        preg_match_all('/\]\((https?:\/\/[^)]+)\)/', $text, $matches);
        $this->assertNotEmpty($matches[1]);

        foreach (array_unique($matches[1]) as $url) {
            $this->assertStringStartsWith('https://fcg-villach.at', $url);
            $path = parse_url($url, PHP_URL_PATH) ?: '/';
            if ($path === '/sitemap.xml') {
                $this->assertFileExists(public_path('sitemap.xml'));

                continue;
            }
            $this->get($path)->assertOk();
        }
    }

    public function test_every_team_member_is_listed_with_a_link(): void
    {
        $text = $this->get('/llms.txt')->getContent();

        foreach (config('team') as $slug => $person) {
            $this->assertStringContainsString('['.$person['name'].'](https://fcg-villach.at/about/'.$slug.')', $text);
        }
        $this->assertStringContainsString('[Natania Tochukwu](https://fcg-villach.at/about/natania-tochukwu): Teammitglied', $text);
    }

    public function test_no_sermon_section_without_sermons(): void
    {
        $this->assertStringNotContainsString('## Neueste Predigten', $this->get('/llms.txt')->getContent());
    }

    public function test_the_latest_ten_published_sermons_are_listed(): void
    {
        foreach (range(1, 12) as $day) {
            Post::factory()->create(['title' => "Predigt $day", 'author' => 'Christian Korbitsch', 'published_at' => now()->subDays($day)]);
        }
        Post::factory()->create(['title' => 'Noch nicht veröffentlicht', 'published_at' => now()->addDays(3)]);
        Post::factory()->create(['title' => 'Entwurf', 'published_at' => null]);

        $text = $this->get('/llms.txt')->getContent();

        $this->assertStringContainsString('## Neueste Predigten', $text);
        $this->assertSame(10, preg_match_all('/^- Predigt \d+ \(Christian Korbitsch, /m', $text));
        $this->assertStringContainsString('Predigt 1 (', $text);
        $this->assertStringNotContainsString('Predigt 11 (', $text);
        $this->assertStringNotContainsString('Noch nicht veröffentlicht', $text);
        $this->assertStringNotContainsString('Entwurf', $text);
        $this->assertStringContainsString('Alle Predigten: https://fcg-villach.at/predigten/archiv', $text);
    }

    public function test_a_sermon_with_audio_is_linked_to_the_file(): void
    {
        Post::factory()->create(['title' => 'Mit Audio', 'author' => 'Erika Korbitsch', 'published_at' => now()->subDay()])
            ->addMediaFromString('x')->usingFileName('predigt.mp3')->toMediaCollection('audio');

        $this->assertMatchesRegularExpression(
            '/^- \[Mit Audio \(Erika Korbitsch, \d{2}\.\d{2}\.\d{4}\)\]\(http[^)]*predigt\.mp3\)$/m',
            $this->get('/llms.txt')->getContent()
        );
    }

    public function test_the_donation_account_is_not_part_of_the_file(): void
    {
        $this->assertStringNotContainsString('IBAN', $this->get('/llms.txt')->getContent());
        $this->assertStringNotContainsString('AT60', $this->get('/llms.txt')->getContent());
    }

    public function test_the_visit_is_not_counted_as_a_page_view(): void
    {
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'])
            ->get('/llms.txt')->assertOk();

        $this->assertDatabaseCount('page_views', 0);
    }

    public function test_the_file_is_not_in_the_sitemap(): void
    {
        $this->assertStringNotContainsString('llms.txt', file_get_contents(public_path('sitemap.xml')));
    }
}
