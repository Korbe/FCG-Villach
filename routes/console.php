<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('statistics:prune')->daily();

// Sent on the 1st for the complete previous month, so the report contains the last day too.
Schedule::command('statistics:report')->monthlyOn(1, '06:00')->timezone('Europe/Vienna');
