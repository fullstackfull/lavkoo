<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * For a scheduled command of monitoring on a host that has nowhere to keep its measurements. Neither `config/monitoring.php` nor a migration of the
 * `monitoring_*` tables is in this repository, so a host has them only where they were laid by hand. Without them the command says what is missing,
 * writes it to the log one time and not every minute, and ends well.
 */
trait SkipsWithoutAMonitoringStore
{
    private const SAID = 'monitoring_store_is_missing_was_said';

    private function hasNoMonitoringStore(string $table): bool
    {
        $connection = config('monitoring.connection', 'monitoring') ?? config('database.default');
        $missing = match (true) {
            config("database.connections.{$connection}") === null => "the database connection [{$connection}], which `monitoring.connection` names and config/database.php does not define",
            !DB::connection($connection)->getSchemaBuilder()->hasTable($table) => "the table `{$table}` on the connection [{$connection}]",
            default => null,
        };

        if ($missing === null) {
            Cache::forget(self::SAID);

            return false;
        }

        $words = "Monitoring keeps nothing on this host: it is without {$missing}. No request, gauge or alert is recorded until that is there.";
        $this->warn($words);
        if (Cache::add(self::SAID, true)) {
            Log::warning($words);
        }

        return true;
    }
}
