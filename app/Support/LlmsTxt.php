<?php

namespace App\Support;

use App\Models\Post;
use Carbon\Carbon;

/**
 * Builds /llms.txt: a short, markdown-formatted overview of the website for AI assistants and crawlers.
 */
class LlmsTxt
{
    public const SERMON_LIMIT = 10;

    public static function build(): string
    {
        $c = config('church');
        $a = $c['address'];
        $lines = [];

        $lines[] = '# '.$c['name'].' ('.$c['alternate_name'].')';
        $lines[] = '';
        $lines[] = '> '.$c['summary'];
        $lines[] = '';
        $lines[] = 'Die Website ist auf Deutsch. Alle Angebote sind frei zugänglich, eine Anmeldung ist nicht nötig.';
        $lines[] = '';
        $lines[] = '- Adresse: '.$a['street'].', '.$a['postal_code'].' '.$a['city'].', '.$a['region'].', Österreich';
        $lines[] = '- Telefon: '.$c['telephone_display'];
        $lines[] = '- E-Mail: '.$c['email'];
        $lines[] = '';

        $lines[] = '## Seiten';
        $lines[] = '';
        foreach (['Public/Home', 'Public/About', 'Public/Events', 'Public/HeferlCafe', 'Public/Blog', 'Public/BlogArchive', 'Public/Contact', 'Public/Donate'] as $component) {
            $page = $c['pages'][$component];
            $lines[] = '- ['.$page['name'].']('.StructuredData::url($page['path']).'): '.$page['description'];
        }
        $lines[] = '';

        $lines[] = '## Regelmäßige Termine';
        $lines[] = '';
        foreach ($c['events'] as $event) {
            $lines[] = '- '.$event['name'].': '.$event['label'].'. '.$event['description'];
        }
        $lines[] = '';
        $lines[] = 'Veranstaltungsort der Gottesdienste und des Heferl Cafés ist die Vassacher Straße 28 in Villach.';
        $lines[] = '';

        $team = config('team', []);
        if ($team !== []) {
            $lines[] = '## Team';
            $lines[] = '';
            foreach ($team as $slug => $person) {
                $role = $person['role'] ?: 'Teammitglied';
                $lines[] = '- ['.$person['name'].']('.StructuredData::url('/about/'.$slug).'): '.$role;
            }
            $lines[] = '';
        }

        $sermons = self::latestSermons();
        if ($sermons !== []) {
            $lines[] = '## Neueste Predigten';
            $lines[] = '';
            foreach ($sermons as $sermon) {
                $title = $sermon['title'].' ('.$sermon['author'].', '.$sermon['date'].')';
                $lines[] = $sermon['audio'] ? '- ['.$title.']('.$sermon['audio'].')' : '- '.$title;
            }
            $lines[] = '';
            $lines[] = 'Alle Predigten: '.StructuredData::url('/predigten/archiv');
            $lines[] = '';
        }

        $lines[] = '## Rechtliches';
        $lines[] = '';
        foreach (['Public/Imprint', 'Public/PrivacyPolicy'] as $component) {
            $page = $c['pages'][$component];
            $lines[] = '- ['.$page['name'].']('.StructuredData::url($page['path']).')';
        }
        $lines[] = '';

        $lines[] = '## Optional';
        $lines[] = '';
        $lines[] = '- [Sitemap]('.StructuredData::url('/sitemap.xml').'): alle öffentlichen Seiten';
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @return array<int, array{title: string, author: string, date: string, audio: ?string}>
     */
    private static function latestSermons(): array
    {
        return Post::with('media')
            ->where('published_at', '<=', Carbon::now())
            ->orderByDesc('published_at')
            ->limit(self::SERMON_LIMIT)
            ->get()
            ->map(fn (Post $post) => [
                'title' => $post->title,
                'author' => $post->author,
                'date' => $post->published_at->format('d.m.Y'),
                'audio' => $post->getFirstMediaUrl('audio') ?: null,
            ])
            ->all();
    }
}
