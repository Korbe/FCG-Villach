<?php

namespace App\Console\Commands;

use App\Mail\MonthlyStatisticsReport;
use App\Services\StatisticsService;
use App\Services\Tracker;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendStatisticsReport extends Command
{
    protected $signature = 'statistics:report
        {--month= : Month to report as YYYY-MM (default: the previous month)}
        {--to= : Recipient (default: config statistics.report_to)}';

    protected $description = 'Send the monthly website statistics report by e-mail';

    public function handle(StatisticsService $statistics): int
    {
        $month = $this->resolveMonth();
        if ($month === null) {
            $this->error('Ungueltiger Monat. Erwartet wird das Format YYYY-MM, z. B. 2026-10.');

            return self::INVALID;
        }

        $recipient = $this->option('to') ?: config('statistics.report_to');
        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $this->error('Ungueltige Empfaenger-Adresse: '.$recipient);

            return self::INVALID;
        }

        try {
            Mail::to($recipient)->send(new MonthlyStatisticsReport($month, $statistics->forMonth($month)));
        } catch (Throwable $e) {
            report($e);
            $this->error('Der Bericht konnte nicht gesendet werden: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Statistik-Bericht fuer '.$month->format('Y-m').' an '.$recipient.' gesendet.');

        return self::SUCCESS;
    }

    private function resolveMonth(): ?CarbonImmutable
    {
        $option = $this->option('month');

        if ($option === null || $option === '') {
            return CarbonImmutable::parse(Tracker::today(), Tracker::TIMEZONE)->startOfMonth()->subMonthNoOverflow();
        }

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $option)) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m', $option, Tracker::TIMEZONE);
    }
}
