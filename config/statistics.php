<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Monthly statistics report
    |--------------------------------------------------------------------------
    |
    | Recipient of the report sent by "php artisan statistics:report".
    |
    */
    'report_to' => env('STATISTICS_REPORT_TO', 'office@fcg-villach.at'),
];
