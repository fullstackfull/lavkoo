<?php

namespace Tests\Unit\Ci;

use Tests\TestCase;

/**
 * No rules array in the application bounds a field named by its position, except where a positional key is the point.
 *
 * A rules array is a map of field name => rules. An entry written without `=>` takes the array's next integer key, so its rules become the
 * rule set of an attribute called `0`, which no request carries. The validator has nothing to apply them to and refuses nothing, while in
 * the file the rule sits directly under the field it was meant for and reads as if it bounds it. Nothing complains: the array is valid,
 * the rule set is valid, and the attribute never arrives.
 *
 * A guard is the only thing that tells the two apart, because reading cannot: `PaymentMethodUpdateRequest` carried a 36-name
 * `Rule::in(...)` of payment gateways this way for the whole life of the file, under a `'gateway' => 'required'` it appeared to belong to.
 *
 * `docs/gcc/tools/which_rules_bound_a_field_by_its_position.php` is the census. This is the register that reads it, and it fails in BOTH
 * directions: a file reported and in neither list fails, and a file listed and no longer reported fails too, so an entry comes out only
 * when its defect is closed. `STILL_A_DEFECT` is empty, which is the claim that every instance in the tree is either fixed or excused.
 */
class NoRuleBoundsAFieldByItsPositionTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/which_rules_bound_a_field_by_its_position.php';

    /**
     * Files the census reports where a positional key is correct, each with why.
     *
     * @var array<string, string>
     */
    private const ACCOUNTED_FOR = [
        'app/Services/Platform/PasswordPolicy.php' => 'rules() here returns a rule LIST for one field, not a rules map -- its own '
            . 'docblock says @return array<int, string> and every caller spreads it as \'password\' => app(PasswordPolicy::class)'
            . '->rules(), so the integer keys are what the caller wants and the field name is supplied where it is spread',
    ];

    /**
     * Files the census reports where the positional key is a defect, each naming what is wrong. Empty: there are none.
     *
     * @var array<string, string>
     */
    private const STILL_A_DEFECT = [];

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = sys_get_temp_dir() . '/gcc-positional-' . getmypid();
        $this->removeSandbox();
    }

    protected function tearDown(): void
    {
        $this->removeSandbox();

        parent::tearDown();
    }

    public function test_the_census_answers_the_two_registers_and_nothing_else(): void
    {
        $reported = $this->askTheNet();
        $registered = array_merge(array_keys(self::ACCOUNTED_FOR), array_keys(self::STILL_A_DEFECT));
        sort($registered);

        $this->assertSame(
            $registered,
            $reported,
            "The census and the registers disagree.\n\nReported and in neither register (read the array, then account for it or move the "
            . "rule onto its field):\n  "
            . implode("\n  ", array_diff($reported, $registered))
            . "\n\nRegistered and no longer reported (the rule was moved onto its field: take the entry out):\n  "
            . implode("\n  ", array_diff($registered, $reported)),
        );
    }

    public function test_no_file_is_in_both_registers(): void
    {
        $both = array_intersect(array_keys(self::ACCOUNTED_FOR), array_keys(self::STILL_A_DEFECT));

        $this->assertSame([], $both, "A file is both excused and a defect, which says nothing:\n  " . implode("\n  ", $both));
    }

    public function test_every_file_in_the_registers_is_still_in_the_tree(): void
    {
        $gone = [];

        foreach (array_merge(array_keys(self::ACCOUNTED_FOR), array_keys(self::STILL_A_DEFECT)) as $file) {
            if (!is_file($this->repositoryRoot() . '/' . $file)) {
                $gone[] = $file;
            }
        }

        $this->assertSame([], $gone, "A register entry names a file that is not there:\n  " . implode("\n  ", $gone));
    }

    public function test_every_reason_says_something(): void
    {
        foreach (array_merge(self::ACCOUNTED_FOR, self::STILL_A_DEFECT) as $file => $reason) {
            $this->assertGreaterThan(60, strlen($reason), $file . ' is accounted for by a reason too short to be one');
        }
    }

    public function test_the_gateway_list_is_no_longer_one_of_them(): void
    {
        $this->assertArrayNotHasKey('app/Http/Requests/Admin/PaymentMethodUpdateRequest.php', array_flip($this->askTheNet()));
    }

    public function test_the_net_still_finds_a_rule_attached_to_nothing(): void
    {
        $this->write('app/Http/Requests/DetachedRequest.php', <<<'PHP'
        <?php

        class DetachedRequest extends FormRequest
        {
            public function rules(): array
            {
                return [
                    'gateway' => 'required',
                    Rule::in(['stripe', 'paypal']),
                    'mode' => 'required|in:live,test',
                ];
            }
        }
        PHP);

        $this->assertSame(
            ['app/Http/Requests/DetachedRequest.php'],
            $this->askTheNet(tree: $this->sandbox),
            'the net did not report a rule written with no field name of its own, so its silence over the real tree proves nothing',
        );
    }

    public function test_the_net_does_not_report_a_fields_own_rules_spread_over_lines(): void
    {
        $this->write('app/Http/Requests/SpreadRequest.php', <<<'PHP'
        <?php

        class SpreadRequest extends FormRequest
        {
            public function rules(): array
            {
                return [
                    'email' => [
                        'required',
                        'string',
                        'max:255',
                        Rule::unique('users', 'email')->ignore($this->route('id')),
                    ],
                    'password' => [
                        'nullable',
                        'min:8',
                    ],
                ];
            }
        }
        PHP);

        $this->assertSame(
            [],
            $this->askTheNet(tree: $this->sandbox),
            'the net reported the elements of a per-field rule list, which are positional by design -- the commonest shape in the tree, '
            . 'so without this the answer over the real tree would be dozens of false positives',
        );
    }

    /** @return list<string> the distinct paths the census reports, sorted */
    private function askTheNet(?string $tree = null): array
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

        $paths = [];
        foreach ($output as $line) {
            if (str_contains($line, "\t")) {
                $paths[] = strtok($line, "\t");
            }
        }

        $paths = array_values(array_unique($paths));
        sort($paths);

        return $paths;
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
