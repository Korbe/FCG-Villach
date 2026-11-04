<?php

namespace App\Console\Commands;

use App\Services\Tracker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneStatistics extends Command
{
    protected $signature = 'statistics:prune {--days=400 : Keep this many days of data}';

    protected $description = 'Delete page view and sermon play statistics older than the retention period';

    public function handle(): int
    {
        $limit = now(Tracker::TIMEZONE)->subDays(max(1, (int) $this->option('days')))->toDateString();

        $views = DB::table('page_views')->where('day', '<', $limit)->delete();
        $plays = DB::table('sermon_plays')->where('day', '<', $limit)->delete();

        $this->info("Deleted {$views} page views and {$plays} sermon plays older than {$limit}.");

        return self::SUCCESS;
    }
}
