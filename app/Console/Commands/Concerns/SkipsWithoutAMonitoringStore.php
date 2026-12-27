<?php

namespace App\Console\Commands\Concerns;

use App\Services\Monitoring\Support\MonitoringStore;
use Illuminate\Support\Facades\Cache;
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
        $missing = MonitoringStore::missing(table: $table);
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
