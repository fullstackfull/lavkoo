<?php

namespace App\Services\Migrations;

use App\Exceptions\MigrationNotRehearsedException;
use App\Services\AuditLogger;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use ReflectionClass;

/**
 * Stands before every migration the framework runs, whoever asked for it: the shell, or one of the panel's buttons (`m:998`).
 *
 * It writes who, when, which database and which migration into the platform's audit trail. That line is best effort, as every line of the
 * trail is: a trail that cannot be written, or is not there yet on a fresh installation, never stops a migration.
 *
 * With `gcc.migrations.only_rehearsed` on it also refuses to go forward with a migration no rehearsal record names, before its first
 * statement. The ones that ran before it in the same run were all recorded. Going back is never refused: it is the way out of trouble.
 */
final class MigrationWatch
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RehearsalRecord $record,
    ) {
    }

    public function handle(MigrationStarted $event): void
    {
        $name = $this->nameOf($event->migration);

        if ($event->method === 'up') {
            $this->refuseTheUnrehearsed([$name]);
        }

        $this->audit->record(
            action: $event->method === 'up' ? 'migration.started' : 'migration.taken_back',
            subject: ['type' => 'migration', 'id' => $name],
            context: [
                'database' => DB::connection()->getDatabaseName(),
                'asked_from' => app()->runningInConsole() ? 'console' : 'panel',
            ],
        );
    }

    /**
     * @param list<string> $migrations
     * @throws MigrationNotRehearsedException
     */
    public function refuseTheUnrehearsed(array $migrations): void
    {
        if (!config('gcc.migrations.only_rehearsed') || MigrationRehearsal::isRunning()) {
            return;
        }

        $unrehearsed = array_values(array_filter($migrations, fn (string $migration): bool => !$this->record->names($migration)));

        if ($unrehearsed !== []) {
            throw new MigrationNotRehearsedException($unrehearsed);
        }
    }

    private function nameOf(Migration $migration): string
    {
        return basename((string) (new ReflectionClass($migration))->getFileName(), '.php');
    }
}
