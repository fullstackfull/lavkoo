<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tests\Support\ReadsTheDiscoveryReports;
use Tests\Support\WalksTheDocsHub;

/**
 * m:427: each feature is classified -- preserve, extend, refactor, new, dependent on an open pull request, unknown -- before it is designed.
 *
 * WHICH LIST "each feature" IS was the question left open, and the owner's decision 37 had already answered it for the sister criterion
 * `m:946`: the reuse matrix of report 04. So the feature list is that matrix with the rows of the annexes it condenses, and
 * `REUSE_CLASSIFICATION_REGISTER.md` prints the class of every row of it. These cases hold the register to the reports, with a reader of
 * their own rather than the tool's, because a tool that skipped a table would otherwise agree with itself:
 *
 *  - every row of the matrix and of section 5 of every annex has exactly one line, and exactly one of the six classes;
 *  - a row whose own mark names a class carries that class, read by the leading word as report 04's section 1 says;
 *  - a row whose mark names none cites a line that carries the class, or is printed as undecided with who settles it;
 *  - the count per class is the count of the lines;
 *  - `m:427` and `m:946` stay on ONE list: the components here are the components the census of `m:946` counts, and no coverage gap is
 *    among them, because a gap is a question the discovery could not answer and not a feature;
 *  - and the tool really refuses: a row nobody classed is named, a seventh class is refused, and so is a class the cited line does not carry.
 *
 * What this does NOT check is whether a class is the RIGHT one, or came before the design. No test can: that is `m:949`, a reviewer's.
 */
class EveryRowOfTheFeatureListCarriesOneReuseClassTest extends TestCase
{
    use ReadsTheDiscoveryReports;
    use WalksTheDocsHub;

    private const TOOL = 'docs/gcc/tools/build_reuse_classification.php';

    private const READ_BY_HAND = 'docs/gcc/tools/data/reuse-classes-of-the-annex-rows.json';

    private const PLACES = 'docs/gcc/tools/data/where-the-findings-of-report-04-were-read.json';

    private const REGISTER = 'REUSE_CLASSIFICATION_REGISTER.md';

    private const KEY = 'REUSE_CLASSIFICATION.md';

    private const MATRIX = '04-preserve-extend-refactor-new-matrix.md';

    /** The six of the requirement, under the word the reports write for each. The sixth has no word there. */
    private const CLASS_OF_THE_WORD = [
        'Preserve' => 'Reuse As-Is',
        'Extend' => 'Extend Existing',
        'Refactor' => 'Refactor Carefully',
        'Isolate' => 'Refactor Carefully',
        'New' => 'New Capability Required',
        'Dependent-On-PR' => 'Dependent on Open PR',
    ];

    private const UNDECIDED = 'Unknown / Requires Verification';

    /** The rows of section 5 of the annexes, counted on 2026-12-22. The reports are dated: a row fewer is a row somebody deleted. */
    private const ANNEX_ROWS = 407;

    private const ANNEXES = 23;

    /** The row a mutation of the hand-read file takes, and what the reports and the register call it. */
    private const A_ROW_READ_BY_HAND = 'E02:378';

    private ?string $mutatedData = null;

    protected function tearDown(): void
    {
        if ($this->mutatedData !== null) {
            unlink($this->mutatedData);
        }
        parent::tearDown();
    }

    public function test_the_register_is_what_its_tool_writes(): void
    {
        [$status, $output] = $this->runTheTool('--check');

        $this->assertSame(0, $status, "The reuse register and the reports it is built from disagree, or a row carries no class.\n" . $output);
    }

    public function test_every_row_of_the_matrix_and_of_the_annexes_has_one_line_and_one_of_the_six_classes(): void
    {
        $list = $this->theFeatureList();
        $lines = $this->linesOfTheRegister();

        $this->assertCount(self::ANNEX_ROWS + $this->censusOfTheSisterCriterion(), $list, 'this reader no longer finds the list the reports hold');

        $this->assertSame([], array_values(array_diff(array_keys($list), array_keys($lines))), 'rows of the feature list are in no line of the register');
        $this->assertSame([], array_values(array_diff(array_keys($lines), array_keys($list))), 'the register holds lines of no row of the feature list');

        $classes = [...array_values(self::CLASS_OF_THE_WORD), self::UNDECIDED];
        $unclassed = array_filter($lines, static fn (array $line): bool => count($line['classes']) !== 1 || !in_array($line['classes'][0], $classes, true));

        $this->assertSame([], array_keys($unclassed), 'these rows do not carry exactly one of the six classes');
    }

    public function test_a_row_that_names_its_class_carries_that_class_in_the_register(): void
    {
        $lines = $this->linesOfTheRegister();
        $moved = [];

        foreach ($this->theFeatureList() as $place => $mark) {
            $own = $this->classNamedBy($mark);
            if ($own !== null && $lines[$place]['classes'] !== [$own]) {
                $moved[] = "{$place} is marked {$mark} and the register gives it " . implode(', ', $lines[$place]['classes']);
            }
        }

        $this->assertSame([], $moved, 'the register reclassifies a row the reports classed themselves');
    }

    /** The rows this reader finds without a class of their own are the ones the register has to account for, one by one. */
    public function test_a_row_that_names_no_class_says_where_its_class_is_recorded_or_who_settles_it(): void
    {
        $register = $this->contentsOf(document: self::REGISTER);
        $elsewhere = $this->sectionOfTheRegister($register, 'Rows whose own mark names no class, and where their class is recorded');
        $undecided = $this->sectionOfTheRegister($register, 'Rows whose class is not decided');
        $unmarked = array_keys(array_filter($this->theFeatureList(), fn (?string $mark): bool => $this->classNamedBy($mark) === null));

        $this->assertNotSame([], $unmarked, 'every row names its own class, so this case and the hand-read file have nothing left to hold');

        foreach ($unmarked as $place) {
            $recorded = $this->rowNamed($elsewhere, $place);
            $open = $this->rowNamed($undecided, $place);

            $this->assertTrue(($recorded === null) !== ($open === null), "{$place} is in neither section, or in both: it is classed somewhere or it is open");

            if ($recorded !== null) {
                $this->assertMatchesRegularExpression('/^`(?:\d\d|E\d\d):\d+`/', $recorded[4], "{$place} does not cite the line its class is recorded on");
                $this->assertContains($recorded[3], self::CLASS_OF_THE_WORD, "{$place} is printed as classed, and in none of the five a report can give");
            } else {
                $this->assertGreaterThan(15, mb_strlen($open[3]), "{$place} is undecided and the register does not say who settles it");
            }
        }
    }

    public function test_the_count_per_class_is_the_count_of_the_lines(): void
    {
        $counted = ['annexes' => [], 'matrix' => []];
        foreach ($this->linesOfTheRegister() as $place => $line) {
            $where = str_starts_with($place, 'E') ? 'annexes' : 'matrix';
            $counted[$where][$line['classes'][0]] = ($counted[$where][$line['classes'][0]] ?? 0) + 1;
        }

        $printed = $this->tableRows($this->sectionOfTheRegister($this->contentsOf(document: self::REGISTER), 'The count per class'));
        $this->assertCount(8, $printed, 'the six classes, the rows without one, and the total');

        foreach (array_slice($printed, 0, 6) as $row) {
            $class = trim($row[0], '*');
            $this->assertSame((int) $row[2], $counted['annexes'][$class] ?? 0, "the annex rows of {$class}");
            $this->assertSame((int) $row[3], $counted['matrix'][$class] ?? 0, "the components of {$class}");
        }

        $this->assertSame(['0', '0'], array_slice($printed[6], 2), 'the register counts rows that carry no class at all');
        $this->assertSame(['**' . self::ANNEX_ROWS . '**', '**' . $this->censusOfTheSisterCriterion() . '**'], array_slice($printed[7], 2));
    }

    /**
     * `m:427` and `m:946` are one list. Decision 37 restated `m:946` to "Every subsystem component of the reuse matrix carries a class", and
     * its own guard counts the components; if this register counted another list the word "feature" would mean two things on one axis.
     */
    public function test_the_two_criteria_are_read_against_one_list_and_no_coverage_gap_is_on_it(): void
    {
        $components = array_filter(array_keys($this->linesOfTheRegister()), static fn (string $place): bool => str_starts_with($place, '04:'));
        $this->assertCount($this->censusOfTheSisterCriterion(), $components, 'the register and the guard of m:946 no longer count the same components');

        $ruling = $this->contentsOf(document: 'OWNER_DECISION_REGISTER.md');
        $this->assertStringContainsString('"Every subsystem component of the reuse matrix carries a class"', $ruling, 'the ruling both rows stand on is gone');

        foreach ([self::REGISTER, self::KEY] as $document) {
            $text = $this->contentsOf(document: $document);
            $this->assertStringContainsString('`m:427`', $text, "{$document} does not say which criterion it answers");
            $this->assertStringContainsString('`m:946`', $text, "{$document} does not say that the sister criterion uses the same list");
            $this->assertStringContainsString('COVERAGE_GAPS.md', $text, "{$document} does not say where the coverage gaps are kept instead");
        }

        foreach ($this->linesOfTheRegister() as $place => $line) {
            $this->assertDoesNotMatchRegularExpression('/\bG[12]-E\d\d-\d+\b/', $line['component'], "{$place} is a coverage gap entered as a feature");
        }
    }

    /** The half no register can answer is said to be a reviewer's, in the key and in the register alike. */
    public function test_the_key_leaves_whether_a_class_is_right_and_came_first_to_the_reviewer(): void
    {
        foreach ([self::REGISTER, self::KEY] as $document) {
            $this->assertMatchesRegularExpression(
                '/RIGHT one.{0,120}before the design.{0,260}reviewer.{0,120}`m:949`|RIGHT one.{0,400}reviewer.{0,120}`m:949`/su',
                $this->contentsOf(document: $document),
                "{$document} reads as if a recorded class were a reviewed one",
            );
        }
    }

    public function test_a_row_nobody_classed_is_named_and_turns_the_tool_red(): void
    {
        [$status, $output] = $this->runTheToolOn(static function (array $data): array {
            $data['rows'] = array_values(array_filter($data['rows'], static fn (array $entry): bool => $entry['row'] !== self::A_ROW_READ_BY_HAND));

            return $data;
        });

        $this->assertSame(1, $status, 'a row with no class passes');
        $this->assertStringContainsString('carry no class: ' . self::A_ROW_READ_BY_HAND, $output, 'the row without a class is not named');
        $this->assertStringContainsString(
            '| `' . self::A_ROW_READ_BY_HAND . '` |',
            $this->sectionOfTheRegister($output, 'Rows that carry no class'),
            'the register the tool would write does not print the row under the heading a reader looks at',
        );
    }

    public function test_a_class_that_is_not_of_the_six_or_not_on_the_cited_line_is_refused(): void
    {
        $refused = [
            'none of the six classes' => ['class' => 'Rewrite Everything'],
            'the lines it cites record Refactor Carefully' => ['class' => 'Reuse As-Is'],
            'words that are not on that line' => ['evidence' => [['at' => '04:46', 'words' => '(E02 L2)']]],
            'names nobody who settles it' => ['class' => self::UNDECIDED],
        ];

        foreach ($refused as $why => $change) {
            [$status, $output] = $this->runTheToolOn(static function (array $data) use ($change): array {
                foreach ($data['rows'] as $position => $entry) {
                    $data['rows'][$position] = $entry['row'] === self::A_ROW_READ_BY_HAND ? [...$entry, ...$change] : $entry;
                }

                return $data;
            });

            $this->assertSame(1, $status, 'the tool accepts: ' . json_encode($change));
            $this->assertStringContainsString(self::A_ROW_READ_BY_HAND, $output);
            $this->assertStringContainsString($why, $output);
        }
    }

    /** m:1090: the places the register adds to report 04 are refused by the finding, not accepted on their word. */
    public function test_a_finding_without_a_place_and_a_place_without_a_tag_are_refused(): void
    {
        $refused = [
            'names no file, line and tag, and has no entry' => null,
            'names no file and line' => ['at' => 'lavkoo:app/Utils/currency.php'],
            'carries the tag ""' => ['state' => ''],
            'is entered as UNKNOWN, which its own row does not say' => ['state' => 'UNKNOWN'],
            'does not say what the line shows' => ['shows' => ' '],
        ];

        foreach ($refused as $why => $change) {
            [$status, $output] = $this->runTheToolOn(
                static function (array $data) use ($change): array {
                    $data['rows'][0] = $change === null ? null : [...$data['rows'][0], ...$change];
                    $data['rows'] = array_values(array_filter($data['rows']));

                    return $data;
                },
                option: 'places',
                file: self::PLACES,
            );

            $this->assertSame(1, $status, 'the tool accepts: ' . json_encode($change));
            $this->assertStringContainsString('04:47 ' . $why, $output);
        }
    }

    public function test_a_reader_reaches_the_register_from_the_hub(): void
    {
        $this->assertArrayHasKey(self::REGISTER, $this->documentsReachableFromTheHub(), 'nothing a reader opens leads to the register of the classes');
    }

    /** How many components the guard of `m:946` counts, read from that guard so that the two cannot count two lists. */
    private function censusOfTheSisterCriterion(): int
    {
        return (new ReflectionClass(TheDiscoveryMatricesStillResolveAgainstTheMergedTreeTest::class))->getConstant('COMPONENTS');
    }

    /**
     * Every row of the matrix and of section 5 of the annexes, by place, with the mark of its class column.
     *
     * @return array<string, string|null> null where the row's table has no column for a class
     */
    private function theFeatureList(): array
    {
        $annexes = glob($this->discoveryDirectory() . '/evidence/E*.md') ?: [];
        $this->assertCount(self::ANNEXES, $annexes);

        $list = $this->rowsBetween('04', $this->discoveryReport(self::MATRIX), '## 3. ', '## 4. ');
        foreach ($annexes as $annex) {
            $list += $this->rowsBetween(substr(basename($annex), 0, 3), (string) file_get_contents($annex), '## 5. ', '## 6. ');
        }

        return $list;
    }

    /** @return array<string, string|null> */
    private function rowsBetween(string $code, string $report, string $from, string $to): array
    {
        $lines = explode("\n", $report);
        $starts = array_keys(array_filter($lines, static fn (string $line): bool => str_starts_with($line, $from)));
        $ends = array_keys(array_filter($lines, static fn (string $line): bool => str_starts_with($line, $to)));
        $this->assertCount(1, $starts, "{$code} has no section that starts with {$from}");
        $this->assertCount(1, $ends, "{$code} has no section that starts with {$to}");

        $rows = [];
        $classColumn = false;
        for ($at = $starts[0]; $at < $ends[0]; $at++) {
            if (!str_starts_with($lines[$at], '|')) {
                continue;
            }
            if (preg_match('/^\|[\s|:-]+\|$/', $lines[$at + 1]) === 1) {
                $classColumn = str_contains(explode('|', $lines[$at])[2], 'التصنيف');
                $at++;

                continue;
            }

            $rows[$code . ':' . ($at + 1)] = $classColumn ? trim(preg_split('/(?<!\\\\)\|/', $lines[$at])[2]) : null;
        }

        return $rows;
    }

    private function classNamedBy(?string $mark): ?string
    {
        preg_match('/^[`*\s]*([A-Za-z-]+)/', (string) $mark, $word);

        return self::CLASS_OF_THE_WORD[$word[1] ?? ''] ?? null;
    }

    /**
     * The lines of the register's two lists, by the place each names.
     *
     * @return array<string, array{component: string, classes: list<string>}>
     */
    private function linesOfTheRegister(): array
    {
        $register = $this->contentsOf(document: self::REGISTER);
        $lines = [];

        foreach (['The rows of the annexes' => [1, 3], 'The components of the matrix' => [2, 4]] as $section => [$component, $class]) {
            foreach (explode("\n", $this->sectionOfTheRegister($register, $section)) as $line) {
                if (preg_match('/^\| `((?:\d\d|E\d\d):\d+)` \|/', $line, $place) !== 1) {
                    continue;
                }

                $cells = array_map('trim', preg_split('/(?<!\\\\)\|/', trim($line, '|')));
                $lines[$place[1]] = [
                    'component' => $cells[$component],
                    'classes' => [...($lines[$place[1]]['classes'] ?? []), $cells[$class]],
                ];
            }
        }

        return $lines;
    }

    private function sectionOfTheRegister(string $register, string $heading): string
    {
        $from = strpos($register, "\n## {$heading}\n");
        $this->assertNotFalse($from, "the register has no section called \"{$heading}\"");
        $body = substr($register, $from + 1);

        return substr($body, 0, strpos($body, "\n## ") ?: null);
    }

    /** @return list<string>|null the cells of the row that names this place */
    private function rowNamed(string $section, string $place): ?array
    {
        foreach ($this->tableRows($section) as $row) {
            if ($row[0] === "`{$place}`") {
                return $row;
            }
        }

        return null;
    }

    /** @return array{int, string} the exit code and everything the tool said */
    private function runTheTool(string $arguments): array
    {
        exec(sprintf('%s %s %s 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($this->repositoryRoot() . '/' . self::TOOL), $arguments), $output, $status);

        return [$status, implode("\n", $output)];
    }

    /** The same on a copy of the hand-read file that `$change` has altered, printing the register instead of writing it. */
    private function runTheToolOn(callable $change, string $option = 'data', string $file = self::READ_BY_HAND): array
    {
        $this->mutatedData ??= (string) tempnam(sys_get_temp_dir(), 'reuse-classes-');
        $data = json_decode((string) file_get_contents($this->repositoryRoot() . '/' . $file), true, flags: JSON_THROW_ON_ERROR);
        file_put_contents($this->mutatedData, json_encode($change($data), JSON_THROW_ON_ERROR));

        return $this->runTheTool("--print --{$option}=" . escapeshellarg($this->mutatedData));
    }
}
