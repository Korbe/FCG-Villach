@php
    use App\Mail\MonthlyStatisticsReport as Report;
    $totals = $stats['totals'];
    $previous = $stats['previous'];
    $deviceNames = ['desktop' => 'Desktop', 'mobile' => 'Smartphone', 'tablet' => 'Tablet'];
    $number = fn ($n) => number_format($n, 0, ',', '.');
@endphp
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')">
<img src="{{ $logo }}" alt="FCG Villach" width="150" height="68" border="0" style="display: block; margin: 0 auto; width: 150px; height: 68px; border: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic;">
</x-mail::header>
</x-slot:header>

# Statistik {{ $monthName }}

Hier die Zahlen der Website für **{{ $monthName }}** im Vergleich zum Vormonat.

<x-mail::table>
| Kennzahl | {{ $monthName }} | Vormonat | Veränderung |
| :-- | --: | --: | --: |
| Seitenaufrufe | {{ $number($totals['views']) }} | {{ $number($previous['views']) }} | {{ Report::formatChange($totals['views'], $previous['views']) }} |
| Besucher (pro Tag eindeutig) | {{ $number($totals['visitors']) }} | {{ $number($previous['visitors']) }} | {{ Report::formatChange($totals['visitors'], $previous['visitors']) }} |
| Predigt-Wiedergaben | {{ $number($totals['plays']) }} | {{ $number($previous['plays']) }} | {{ Report::formatChange($totals['plays'], $previous['plays']) }} |
</x-mail::table>

Im Durchschnitt wurden **{{ number_format($totals['perDay'], 1, ',', '.') }} Seiten pro Tag** aufgerufen.
@if ($totals['plays'] > 0)
Von den Predigt-Wiedergaben wurden {{ $number($totals['completed']) }} bis zum Ende angehört.
@endif

@if ($totals['views'] === 0)
In diesem Monat wurden keine Seitenaufrufe aufgezeichnet.
@else
## Beliebteste Seiten

<x-mail::table>
| Seite | Aufrufe | Anteil |
| :-- | --: | --: |
@foreach (array_slice($stats['pages'], 0, 5) as $page)
| {{ $page['label'] }} | {{ $number($page['views']) }} | {{ number_format($page['share'], 1, ',', '.') }} % |
@endforeach
</x-mail::table>

@if (count($stats['sermons']))
## Beliebteste Predigten

<x-mail::table>
| Predigt | Wiedergaben | bis zum Ende |
| :-- | --: | --: |
@foreach (array_slice($stats['sermons'], 0, 5) as $sermon)
| {{ $sermon['title'] }} | {{ $number($sermon['plays']) }} | {{ $sermon['rate'] }} % |
@endforeach
</x-mail::table>
@endif

## Geräte

@foreach ($stats['devices'] as $device)
- {{ $deviceNames[$device['name']] ?? $device['name'] }}: {{ number_format($device['share'], 1, ',', '.') }} %
@endforeach

@if (count($stats['referrers']))
## Woher kamen die Besucher?

@foreach (array_slice($stats['referrers'], 0, 5) as $referrer)
- {{ $referrer['name'] }}: {{ number_format($referrer['share'], 1, ',', '.') }} %
@endforeach
@endif
@endif

<x-mail::button :url="$url">
Statistik im Dashboard ansehen
</x-mail::button>

Die Zahlen stammen aus der eigenen, anonymen Besucherzählung der Website (ohne Cookies, ohne IP-Adressen). Bots und Besuche des Teams sind nicht enthalten.

<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} FCG Villach. Alle Rechte vorbehalten.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
