<?php

namespace Tests\Support;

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

    /** @param array<string, mixed> $actual */
    private function assertMatchesGolden(string $name, array $actual): void
    {
        $path = dirname(__DIR__) . '/Fixtures/SaudiGolden/' . $name . '.json';
        $encoded = json_encode($this->normalized($actual), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (getenv('RECORD_SAUDI_GOLDEN') === '1') {
            file_put_contents($path, $encoded . "\n");
            $this->markTestSkipped("recorded {$name}");
        }

        $this->assertFileExists($path, 'no golden file: record it from main');
        $this->assertSame(rtrim((string) file_get_contents($path)), $encoded, "the Saudi answer of {$name} changed");
    }
}
