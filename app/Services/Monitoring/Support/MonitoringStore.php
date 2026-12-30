<?php

namespace App\Services\Monitoring\Support;

use Illuminate\Support\Facades\DB;

/** Where monitoring keeps what it measures, and what of it a host is still without: the connection that `config/monitoring.php` names, or a table of its migrations. */
final class MonitoringStore
{
    /** What a host lacks before it can keep a row of this table, in words for its operator, or null when nothing is missing. */
    public static function missing(string $table): ?string
    {
        $connection = config('monitoring.connection', 'monitoring') ?? config('database.default');

        return match (true) {
            config("database.connections.{$connection}") === null => "the database connection [{$connection}], which `monitoring.connection` names and config/database.php does not define",
            !DB::connection($connection)->getSchemaBuilder()->hasTable($table) => "the table `{$table}` on the connection [{$connection}]",
            default => null,
        };
    }
}
