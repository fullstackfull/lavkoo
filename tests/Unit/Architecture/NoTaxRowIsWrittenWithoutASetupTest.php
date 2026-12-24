<?php

namespace Tests\Unit\Architecture;

use Tests\TestCase;

/**
 * A tax row is written only from a list the tax guard produced.
 *
 * `CartManager::hasATaxSetup()` makes the six cart entries answer "no tax" instead of reaching into a null `SystemTaxVat` on an
 * installation where the add-on is not published. That fixes what the cart calculates. It does NOT, by itself, fix what the order writer
 * stores: `OrderManager::getAddOrderTaxDetails()` dereferences `$systemTaxVat->tax_type` and `$systemTaxVat->id` with nothing in front of
 * them, so one call reached with the null is an `ErrorException` inside the sale's transaction — the whole sale rolls back, not one row.
 *
 * No call site can be reached, because each one stands inside a frame holding a list that `getAppliedTaxIds()` or
 * `getAppliedShippingTaxIds()` produced, and both answer `[]` when there is no setup, so every loop that would write a row has nothing to
 * iterate. That is an argument about the shape of five call sites, and the next call site written without it would be a rolled-back sale on
 * every installation that has not published the add-on. This test is what makes the argument hold: it refuses a sixth.
 *
 * Five, where it was six until the two panel tills' sale was collapsed into `App\Services\Pos\TillSaleWriter`: two of the six were the
 * same call in two copies of the same method, and the collapse left one. That one stands in `App\Services\Pos\TillTaxRows` now, which the
 * seller app's sale asks as well, so the third till began writing its rows without a sixth call. Nothing about the argument changed --
 * the floor below is a self-check against this test reading a name nothing calls, not a claim that the application needs five of them.
 */
final class NoTaxRowIsWrittenWithoutASetupTest extends TestCase
{
    private const WRITER = 'getAddOrderTaxDetails';

    /** The two entries whose `[]` is what empties every loop below, and the keys their answers are stored under. */
    private const GUARDED = ['applied_tax_ids', 'applied_shipping_cost_tax_ids', '$appliedTaxIds', '$appliedShippingTaxIds'];

    /** How far above a call the guarded list may have been named. Every present call site names it within three lines; this is slack. */
    private const WINDOW = 30;

    private const PRODUCERS = [
        "'applied_tax_ids'" => 'CartManager::getAppliedTaxIds',
        "'applied_shipping_cost_tax_ids'" => 'CartManager::getAppliedShippingTaxIds',
    ];

    /** @return array<string, list<string>> file => its lines */
    private function sourceOfTheApplication(): array
    {
        $files = [];

        foreach (['app', 'Modules'] as $tree) {
            $directory = base_path($tree);

            if (!is_dir($directory)) {
                continue;
            }

            /** @var \SplFileInfo $entry */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $entry) {
                if ($entry->isFile() && $entry->getExtension() === 'php') {
                    $files[str_replace(base_path() . '/', '', $entry->getPathname())] = file($entry->getPathname(), FILE_IGNORE_NEW_LINES);
                }
            }
        }

        ksort($files);

        return $files;
    }

    /** @return list<array{file: string, line: int}> every call to the writer, the declaration excluded */
    private function everyPlaceATaxRowIsWritten(): array
    {
        $calls = [];

        foreach ($this->sourceOfTheApplication() as $file => $lines) {
            foreach ($lines as $index => $line) {
                if (str_contains($line, self::WRITER . '(') && !str_contains($line, 'function ' . self::WRITER)) {
                    $calls[] = ['file' => $file, 'line' => $index + 1];
                }
            }
        }

        return $calls;
    }

    public function test_every_tax_row_is_written_from_a_list_the_guard_produced(): void
    {
        $source = $this->sourceOfTheApplication();
        $calls = $this->everyPlaceATaxRowIsWritten();

        $this->assertGreaterThanOrEqual(
            5,
            count($calls),
            'the tax-row writer is called nowhere, so this test is reading the wrong name and is proving nothing',
        );

        foreach ($calls as $call) {
            $window = array_slice($source[$call['file']], max(0, $call['line'] - 1 - self::WINDOW), self::WINDOW);
            $frame = implode("\n", $window);

            $named = array_filter(self::GUARDED, static fn (string $list): bool => str_contains($frame, $list));

            $this->assertNotEmpty(
                $named,
                "{$call['file']}:{$call['line']} writes a tax row without a guarded list in hand. getAddOrderTaxDetails() reads "
                . '$systemTaxVat->tax_type and ->id, and SystemTaxVat is null on every installation that has not published the tax '
                . 'add-on, so this call is an ErrorException inside the sale transaction and the whole sale rolls back. Write the row '
                . 'inside a loop over getAppliedTaxIds() or getAppliedShippingTaxIds(), which answer [] when there is no setup.',
            );
        }
    }

    public function test_the_two_lists_are_filled_from_nowhere_but_the_guarded_entries(): void
    {
        $assignments = 0;

        foreach ($this->sourceOfTheApplication() as $file => $lines) {
            foreach ($lines as $index => $line) {
                foreach (self::PRODUCERS as $key => $producer) {
                    if (!preg_match('/' . preg_quote($key, '/') . '\s*=>/', $line)) {
                        continue;
                    }

                    $assignments++;
                    $frame = implode("\n", array_slice($lines, max(0, $index - 120), 120));

                    $this->assertStringContainsString(
                        $producer,
                        $frame,
                        "{$file}:" . ($index + 1) . " fills {$key} from something other than {$producer}(). The emptiness of that list "
                        . 'when no tax setup exists is the only thing keeping the order writer away from a null SystemTaxVat.',
                    );
                }
            }
        }

        $this->assertGreaterThanOrEqual(4, $assignments, 'neither list is filled anywhere, so this test is reading the wrong keys');
    }

    /**
     * One function's own text, ending where the next declaration begins.
     *
     * A fixed-width window would spill into the next entry and read ITS guard, so an entry that stopped asking would still pass on its
     * neighbour's text. That hole was found by removing the guard from `getIncludedTaxAmount()` and watching this test stay green.
     */
    private function bodyOfTheFunctionAt(string $source, int $start): string
    {
        $next = preg_match('/\n    (?:public|private|protected)\s/', $source, $match, PREG_OFFSET_CAPTURE, $start + 1)
            ? $match[0][1]
            : strlen($source);

        return substr($source, $start, $next - $start);
    }

    public function test_every_cart_entry_that_reads_a_setup_asks_whether_there_is_one(): void
    {
        $cartManager = file_get_contents(base_path('app/Utils/CartManager.php'));

        $this->assertStringContainsString(
            'private static function hasATaxSetup(',
            $cartManager,
            'the predicate the six entries guard themselves with is gone',
        );

        foreach ([
            'getAppliedTaxIds',
            'getAppliedShippingTaxIds',
            'getAppliedTaxAmount',
            'getAppliedShippingTaxAmount',
            'getIncludedTaxAmount',
            'getIncludedShippingTaxAmount',
        ] as $entry) {
            $start = strpos($cartManager, 'function ' . $entry . '(');

            $this->assertNotFalse($start, "CartManager::{$entry}() is gone; this test no longer describes the application");

            $body = $this->bodyOfTheFunctionAt($cartManager, $start);

            $this->assertStringContainsString(
                'hasATaxSetup($taxConfig)',
                $body,
                "CartManager::{$entry}() reaches into \$taxConfig['SystemTaxVat'] without asking whether there is a setup. On an "
                . 'installation that has not published the tax add-on that offset is null, PHP warns, Laravel turns the warning into an '
                . 'ErrorException, and the cart calculation dies before any view.',
            );
        }
    }
}
