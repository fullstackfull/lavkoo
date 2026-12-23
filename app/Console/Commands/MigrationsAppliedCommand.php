<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WorksOnTheDatabaseItNames;
use App\Services\Migrations\MigrationRehearsal;
use App\Services\Migrations\ProgrammeMigrations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Prints which of this programme's migrations a database has run, dated and with the database's name (`m:998`, `m:1152`). It only reads. */
class MigrationsAppliedCommand extends Command
{
    use WorksOnTheDatabaseItNames;

    protected $signature = 'gcc:migrations:applied
        {--connection= : database connection to read (default: the application default)}
        {--expect-database= : refuse to run unless the connected database has exactly this name}';

    protected $description = 'List the migrations of this programme a database has run, with their batch (read-only)';

    public function handle(ProgrammeMigrations $migrations): int
    {
        return $this->onTheDatabaseItNames(function () use ($migrations): int {
            $refusal = $this->refusalOfAnotherDatabase();

            if ($refusal !== null || !Schema::hasTable('migrations')) {
                $this->error($refusal ?? 'This database has no migrations table.');

                return self::FAILURE;
            }

            $applied = DB::table('migrations')->where('migration', '>=', ProgrammeMigrations::FIRST)->orderBy('id')->get(['migration', 'batch']);
            $names = $applied->pluck('migration')->all();

            $this->line('Database "' . $this->databaseTheServerNames() . '", ' . MigrationRehearsal::engine() . ', read at ' . now()->toIso8601String());
            $this->table(['migration', 'batch', 'in this checkout'], $applied->map(static fn (object $row): array => [
                $row->migration,
                $row->batch,
                in_array($row->migration, $migrations->names(), true) ? 'yes' : 'no',
            ])->all());
            $this->line(count($names) . ' of this programme\'s migrations have run here, ' . count($migrations->pending($names)) . ' are pending.');

            return self::SUCCESS;
        });
    }
}
