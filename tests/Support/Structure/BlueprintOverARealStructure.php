<?php

namespace Tests\Support\Structure;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Fluent;

/** A change of a table, carried out only where it is not a test re-making a table the real structure already has. */
final class BlueprintOverARealStructure extends Blueprint
{
    public function build(): void
    {
        if (!RealStructure::has($this->getTable())) {
            if ($this->creating() && !self::askedByAMigration()) {
                RealStructure::wasBuiltByATest($this->getTable());
            }
            parent::build();

            return;
        }

        if (!$this->creating() && self::askedByAMigration()) {
            parent::build();
        } elseif ($this->dropping()) {
            // The test wants the table gone in order to make its own: what it gets is the real one, as empty as the one it would have made.
            $this->connection->table($this->getTable())->delete();
        }
    }

    private function dropping(): bool
    {
        return array_filter($this->getCommands(), static fn (Fluent $command): bool => in_array($command->name, ['drop', 'dropIfExists'], true)) !== [];
    }

    private static function askedByAMigration(): bool
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT | DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            if (($frame['object'] ?? null) instanceof Migration) {
                return true;
            }
        }

        return false;
    }
}
