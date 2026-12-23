<?php

namespace App\Services\Migrations;

/** Which migrations were rehearsed on a disposable copy and passed, as the repository records it (`m:997`). */
final class RehearsalRecord
{
    public const FILE = 'data/migrations/rehearsals.json';

    public const PASSED = 'passed';

    public function names(string $migration): bool
    {
        return in_array($migration, $this->passed(), true);
    }

    /** @return list<string> */
    private function passed(): array
    {
        $record = json_decode((string) @file_get_contents(database_path(self::FILE)), true);

        return array_column(
            array_filter($record['rehearsals'] ?? [], static fn (array $entry): bool => ($entry['result'] ?? null) === self::PASSED),
            'migration',
        );
    }
}
