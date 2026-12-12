<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * No figure this application asks for is bounded by how many characters it is, and every exception is accounted for.
 *
 * `'unit_price' => 'required|min:1'` reads as a minimum price of one. It is not one. Laravel measures an attribute
 * numerically only where the rule set names a numeric TYPE -- `numeric`, `integer`, `decimal`, `digits` -- and measures
 * anything else by its length. Measured in this application's own validator:
 *
 *     min:1 given 'abc'    PASSES      three characters
 *     min:1 given '-7'     PASSES      two characters
 *     min:1 given '0.5'    PASSES      three characters, and 0.5 is below the stated minimum
 *     numeric|min:1 'abc'  refused
 *     gt:-1 given 'abc'    refused     a comparison against a numeric parameter refuses a word on its own
 *
 * The sibling census `which_figures_are_asked_for_without_a_bound.php` counts `min:` and `max:` AS bounds, so this entire
 * family passed it: four seller API rule sets -- a product's selling price on both versions, and v2's purchase price and tax
 * -- took `abc`, `-7` and `0` as money while the panel's two forms asked `required|numeric|gt:0`. They were found by holding
 * the six rule arrays that write one `products` row side by side, which is the only way to see it: each line reads as a
 * bound, and reading one line cannot tell a length from a value.
 *
 * `docs/gcc/tools/which_figures_are_bounded_by_their_length.php` is the mechanical answer and this is the register that
 * reads it. It fails in BOTH directions: a figure reported and not accounted for fails, and an entry no longer reported
 * fails too, so an entry leaves only when its defect is closed. `ACCOUNTED_FOR` is empty, which is the claim that no figure
 * in `app/` or `Modules/` is measured by its length.
 *
 * It lives in tests/Unit/Ci with the other guards of this programme's instruments: it reads files and opens no connection.
 */
class EveryFigureBoundedByItsLengthIsAccountedForTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/which_figures_are_bounded_by_their_length.php';

    /**
     * Every hit the census reports where measuring the length is right, as `path` => `field` => the reason.
     *
     * Empty, and that is the claim. The census already declines to report a field declared `string` (a length bound that is
     * meant to be one, as `tax_class` and `tax_number` are) or `array` (a row count, as `quantity_tiers` is), so an entry
     * here would be something neither of those excuses covers.
     *
     * @var array<string, array<string, string>>
     */
    private const ACCOUNTED_FOR = [];

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = sys_get_temp_dir() . '/gcc-length-bounds-' . getmypid();
        $this->removeSandbox();
    }

    protected function tearDown(): void
    {
        $this->removeSandbox();

        parent::tearDown();
    }

    public function test_the_census_answers_the_register_and_nothing_else(): void
    {
        $reported = $this->askTheCensus();
        $registered = [];

        foreach (self::ACCOUNTED_FOR as $file => $fields) {
            foreach (array_keys($fields) as $field) {
                $registered[] = $file . "\t" . $field;
            }
        }

        sort($registered);

        $this->assertSame(
            $registered,
            array_map(static fn (string $line): string => implode("\t", array_slice(explode("\t", $line), 0, 2)), $reported),
            "The census and this register disagree.\n\nReported and not accounted for -- a figure measured by its length: name "
            . "the numeric type beside the bound, or add an entry here with the reason:\n  " . implode("\n  ", $reported)
            . "\n\nAccounted for and no longer reported (take the entry out):\n  " . implode("\n  ", $registered),
        );
    }

    public function test_every_reason_says_something(): void
    {
        foreach (self::ACCOUNTED_FOR as $file => $fields) {
            foreach ($fields as $field => $reason) {
                $this->assertGreaterThan(30, strlen($reason), $file . "'s " . $field . ' is accounted for by a reason too short to be one');
            }
        }

        $this->assertTrue(true, 'an empty register is the claim that there is nothing to excuse');
    }

    public function test_the_census_still_finds_a_figure_bounded_by_its_length(): void
    {
        $this->write('app/Http/Controllers/PlantedController.php', <<<'PHP'
        <?php

        class PlantedController
        {
            public function store(Request $request)
            {
                $request->validate([
                    'name' => 'required|string|max:20',
                    'unit_price' => 'required|min:1',
                ]);
            }
        }
        PHP);

        $this->assertSame(
            ["app/Http/Controllers/PlantedController.php\tunit_price\tWORD-PASSES"],
            $this->askTheCensus(tree: $this->sandbox),
            'the census did not report a price bounded by its character count, so its silence over the real tree proves nothing',
        );
    }

    public function test_the_census_says_which_hits_still_refuse_a_word(): void
    {
        $this->write('app/Http/Controllers/ComparedController.php', <<<'PHP'
        <?php

        class ComparedController
        {
            public function store(Request $request)
            {
                $request->validate([
                    'shipping_cost' => 'required|gt:-1|max:5',
                ]);
            }
        }
        PHP);

        $this->assertSame(
            ["app/Http/Controllers/ComparedController.php\tshipping_cost\tVALUE-UNBOUNDED"],
            $this->askTheCensus(tree: $this->sandbox),
            'a comparison rule refuses a word on its own, so the hit is the stated maximum measuring characters and the census '
            . 'has to say which of the two it found',
        );
    }

    public function test_the_census_does_not_report_a_figure_whose_value_is_bounded(): void
    {
        $this->write('app/Http/Controllers/BoundedController.php', <<<'PHP'
        <?php

        class BoundedController
        {
            public function store(Request $request)
            {
                $request->validate([
                    'unit_price' => 'required|numeric|gt:0',
                    'purchase_price' => ['required', 'numeric', 'min:0'],
                    'pagination_limit' => 'required|decimal:0,2|min:5|max:100',
                    'quantity_tiers' => ['nullable', 'array', 'max:50'],
                    'tax_number' => 'nullable|string|max:60',
                    'discount' => 'required|gt:-1',
                ]);
            }
        }
        PHP);

        $this->assertSame(
            [],
            $this->askTheCensus(tree: $this->sandbox),
            'the census reported a figure whose value IS bounded, which would make its answer over the real tree a list of fixes',
        );
    }

    /** @return list<string> the `path<TAB>field<TAB>verdict` lines the census reports, sorted */
    private function askTheCensus(?string $tree = null): array
    {
        $command = sprintf(
            'cd %s && TREE=%s %s %s 2>&1',
            escapeshellarg($this->repositoryRoot()),
            escapeshellarg($tree ?? $this->repositoryRoot()),
            escapeshellarg(PHP_BINARY),
            escapeshellarg(self::TOOL),
        );

        exec($command, $output, $status);

        $this->assertSame(0, $status, "the census did not run:\n" . implode("\n", $output));

        $lines = array_values(array_filter($output, static fn (string $line): bool => str_contains($line, "\t")));
        sort($lines);

        return $lines;
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function write(string $relative, string $contents): void
    {
        $path = $this->sandbox . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $contents);
    }

    private function removeSandbox(): void
    {
        if (!is_dir($this->sandbox)) {
            return;
        }

        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->sandbox, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        ) as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->sandbox);
    }
}
