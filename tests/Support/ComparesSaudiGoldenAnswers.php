<?php

namespace Tests\Support;

use Tests\Support\Structure\RealStructure;

/**
 * The golden answers of the Saudi store: how an answer is written down, and how the one in hand is held to it.
 *
 * One owner for the two packs that use it -- the checkout (`SaudiGoldenResponsesTest`) and the catalogue
 * (`SaudiCatalogueGoldenAnswersTest`) -- because the rules below decide what a golden file may hide, and two copies of them would drift.
 * The files are in one directory for the same reason: `.github/scripts/saudi-baseline-guard.sh` refuses a pull request that changes or
 * deletes one that is already there.
 *
 * To record again (only for a change the owner approved): RECORD_SAUDI_GOLDEN=1 vendor/bin/phpunit <the test file>.
 */
trait ComparesSaudiGoldenAnswers
{
    /**
     * The values that change from run to run (times, random references) are named, never compared, and a decimal or a count is the number it
     * is whichever way the engine hands it back (SQLite gives 100 and 1, MySQL "100.00" and "1").
     */
    private function normalized(mixed $value, string $key = ''): mixed
    {
        if (is_array($value)) {
            ksort($value);
            $normalized = [];

            foreach ($value as $name => $item) {
                $normalized[$name] = $this->normalized($item, (string) $name);
            }

            return $normalized;
        }

        if (in_array($key, ['transaction_id', 'order_group_id', 'verification_code'], true)) {
            return '<random>';
        }

        if (is_string($value) && str_ends_with($key, '_count') && ctype_digit($value)) {
            return (int) $value;
        }

        if (is_string($value) && preg_match('/^-?\d+\.\d+$/', $value)) {
            $value = (float) $value;
        }

        if (is_float($value)) {
            $rounded = round($value, 6);

            return $rounded === floor($rounded) ? (int) $rounded : $rounded;
        }

        if (is_string($value) && (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}/', $value) || in_array($key, ['created_at', 'updated_at'], true))) {
            return '<time>';
        }

        return $value;
    }

    /**
     * Over the structure of a real database a row has more columns than the tables the files were recorded over, so only the recorded ones are
     * compared and the others are named once. A column that was recorded and is NOT there stays missing, and fails.
     */
    private function onlyWhatWasRecorded(mixed $actual, mixed $recorded, string $where): mixed
    {
        if (is_string($actual) && is_string($recorded) && is_array($row = json_decode($actual, true)) && is_array($recordedRow = json_decode($recorded, true))) {
            $kept = $this->onlyWhatWasRecorded($row, $recordedRow, $where);

            return json_encode(array_replace(array_intersect_key($recordedRow, $kept), $kept));
        }
        if (!is_array($actual) || !is_array($recorded)) {
            return $actual;
        }
        if (array_is_list($actual)) {
            return array_map(fn (mixed $item, int $position): mixed => $this->onlyWhatWasRecorded($item, $recorded[$position] ?? null, $where), $actual, array_keys($actual));
        }
        $extra = array_diff_key($actual, $recorded);
        if ($extra !== [] && $recorded !== []) {
            fwrite(STDERR, "\n{$where} also has, over this structure: " . implode(', ', array_keys($extra)) . "\n");
        }
        $kept = $recorded === [] ? $actual : array_intersect_key($actual, $recorded);
        foreach ($kept as $key => $value) {
            $kept[$key] = $this->onlyWhatWasRecorded($value, $recorded[$key] ?? null, (string) $key);
        }

        return $kept;
    }

    /** @param array<string, mixed> $actual */
    private function assertMatchesGolden(string $name, array $actual): void
    {
        $path = dirname(__DIR__) . '/Fixtures/SaudiGolden/' . $name . '.json';
        $normalized = $this->normalized($actual);
        if (RealStructure::isInForce()) {
            $normalized = $this->onlyWhatWasRecorded($normalized, json_decode((string) @file_get_contents($path), true), $name);
        }
        $encoded = json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (getenv('RECORD_SAUDI_GOLDEN') === '1' && !RealStructure::isInForce()) {
            file_put_contents($path, $encoded . "\n");
            $this->markTestSkipped("recorded {$name}");
        }

        $this->assertFileExists($path, 'no golden file: record it from main');
        $this->assertSame(rtrim((string) file_get_contents($path)), $encoded, "the Saudi answer of {$name} changed");
    }
}
