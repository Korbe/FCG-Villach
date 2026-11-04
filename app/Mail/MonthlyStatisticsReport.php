<?php

namespace App\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Symfony\Component\Mime\Email;

class MonthlyStatisticsReport extends Mailable
{
    public const LOGO_CID = 'fcg-logo';

    public string $monthName;

    public function __construct(public CarbonImmutable $month, public array $stats)
    {
        $this->monthName = $month->locale('de')->translatedFormat('F Y');

        // Embedded (cid) instead of linked, so Outlook shows the logo without asking to download pictures.
        $this->withSymfonyMessage(fn (Email $email) => $email->embedFromPath(
            resource_path('mail/fcg-villach-logo-minimal.png'),
            self::LOGO_CID,
            'image/png',
        ));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Statistik {$this->monthName} - FCG Villach");
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.monthly-statistics',
            with: [
                'url' => route('dashboard.statistics', ['range' => 30]),
                'logo' => 'cid:'.self::LOGO_CID,
            ],
        );
    }

    /**
     * Change in percent compared to the previous month, or null if there is no basis for comparison.
     */
    public static function change(int|float $current, int|float $previous): ?int
    {
        if ($previous <= 0) {
            return null;
        }

        return (int) round(($current - $previous) / $previous * 100);
    }

    public static function formatChange(int|float $current, int|float $previous): string
    {
        $change = self::change($current, $previous);

        if ($change === null) {
            return $current > 0 ? 'neu' : '–';
        }

        return ($change > 0 ? '+' : '').$change.' %';
    }
}
