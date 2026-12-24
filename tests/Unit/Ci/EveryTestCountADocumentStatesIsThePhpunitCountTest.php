<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\TestSuite;
use ReflectionClass;

/**
 * A document that says a test class has N cases is saying it about the tree as it stands, and nothing checked it.
 *
 * Found by reading `e:415`, whose own verdict carried this among "TWO THINGS STILL TO FIX": "The committed GCC-13
 * document says OrderCompanyOnTheLivePathTest has 6 tests; it has 8, and the slice's claim to have made the record
 * accurate is therefore false for one of two counts." Measured 2026-12-18: it was false for BOTH counts of that
 * document, and for 25 counts across ten documents in all.
 *
 * **Every one of the 25 was an UNDERCOUNT, between +1 and +115, and not one document overstated.** That direction is
 * the reassuring half of the finding: cases were added to these classes by later rounds and the prose was not
 * revisited. Nothing was removed, which is what the hard rule against skipping or deleting a test asks, and this guard
 * would now show a count falling as plainly as it shows one rising.
 *
 * **The census that found it was wrong the first time, and the way it was wrong is the lesson.** Counting
 * `public function test_` counts METHODS. PHPUnit counts CASES, and a method carrying `#[DataProvider]` is as many
 * cases as its provider has rows. On that method count `StorefrontLegalPublisherTest` read 45 against the document's
 * 52 and looked stale; it has exactly 52 cases, and the document was right. Four of the first census's 25 rows were
 * that mistake. So this guard does not count by hand: it asks PHPUnit itself, with
 * `TestSuite::fromClassReflector()`, which is the same count `phpunit --list-tests` prints -- checked against four
 * classes whose provider rows differ from their method count before this file was written.
 *
 * **What is held and what is not.** A document that describes the code in the present tense ("Status: coded and
 * tested", "what it adds") is making a claim about the tree now, and is held. A DATED RECORD is not: a log entry or a
 * review that says what a run reported on a given day is true of that day, and rewriting its figure would falsify the
 * record rather than correct it. Those documents are named below with the words that make them dated, and this guard
 * asserts those words are still there -- so a dated record cannot quietly become a present-tense document while
 * keeping its exemption.
 */
class EveryTestCountADocumentStatesIsThePhpunitCountTest extends TestCase
{
    /**
     * A document whose figures are true of the day it was written, with the words that say so.
     *
     * The phrase must still be in the file: that is what keeps the exemption honest.
     */
    private const A_DATED_RECORD = [
        'docs/gcc/CODE_COMPLETION_HANDOFF.md' => 'Written 2026-12-01 at the end of the code-completion pass',
        'docs/gcc/EXECUTION_STATE.md' => 'It is updated as part of each batch, not as a separate exercise',
        'docs/gcc/reviews/R1-finance-seller-money-access.md' => 'As of 2026-11-18',
    ];

    /**
     * Directories whose every file is a dated record by its nature.
     *
     * The tracker's criteria carry a run's figures at a head; an audit and a handoff are both written on a day and
     * about that day. Each of those is checked by its own guard instead.
     */
    private const DATED_BY_NATURE = [
        'docs/gcc/tracker/',
        'docs/gcc/audits/',
        'docs/gcc/handoffs/',
    ];

    private const CLAIM = '/`?([A-Z][A-Za-z0-9]*Test)`?\s*\((\d+)(?:\s*tests?)?[,:)]/';

    public function test_every_count_a_present_tense_document_states_is_the_count_phpunit_reports(): void
    {
        $wrong = [];
        foreach ($this->claimsOfHeldDocuments() as [$doc, $line, $class, $claimed]) {
            $file = $this->fileOf($class);
            if ($file === null) {
                continue;
            }
            $actual = $this->casesOf($class, $file);
            if ($actual !== $claimed) {
                $wrong[] = sprintf('%s:%d %s says %d, phpunit counts %d', $doc, $line, $class, $claimed, $actual);
            }
        }

        $this->assertSame(
            [],
            $wrong,
            "a document that describes the code in the present tense states a test count the tree does not have.\n"
            . "Correct the number, or, if the document is a record of a day rather than a description of today, name it\n"
            . "in A_DATED_RECORD with the words that say so.\n  " . implode("\n  ", $wrong),
        );
    }

    public function test_every_class_a_held_document_counts_is_in_the_tree(): void
    {
        $missing = [];
        foreach ($this->claimsOfHeldDocuments() as [$doc, $line, $class, $claimed]) {
            if ($this->fileOf($class) === null) {
                $missing[] = sprintf('%s:%d %s (%d)', $doc, $line, $class, $claimed);
            }
        }

        $this->assertSame(
            [],
            $missing,
            "a document counts the cases of a test class that is in no file of this repository.\n  "
            . implode("\n  ", $missing),
        );
    }

    public function test_every_document_exempted_as_a_dated_record_still_says_it_is_one(): void
    {
        foreach (self::A_DATED_RECORD as $path => $words) {
            $this->assertFileExists(
                $this->repositoryRoot() . '/' . $path,
                "$path is exempted from the test counts it states, and is not in the tree",
            );
            $this->assertStringContainsString(
                $words,
                $this->read($path),
                "$path is exempted because it records a day rather than today, and the words that said so are gone. "
                . 'Either put them back, or take the exemption away and correct the counts it states.',
            );
        }
    }

    public function test_the_counting_is_phpunits_own_and_not_a_count_of_methods(): void
    {
        $providerRowsNotMethods = [
            'tests/Feature/Storefront/StorefrontLegalPublisherTest.php' => 52,
            'tests/Feature/Security/SellerApiOwnerOnlyActionsTest.php' => 38,
        ];

        foreach ($providerRowsNotMethods as $file => $cases) {
            $class = $this->classOf($file);
            $methods = preg_match_all('/public function test_/', $this->read($file));
            $this->assertSame(
                $cases,
                $this->casesOf($class, $file),
                "$class is the fixture of this guard's own counting: its case count is what PHPUnit reports",
            );
            $this->assertGreaterThan(
                $methods,
                $cases,
                "$class was chosen because its provider rows make it count MORE than its methods ($methods). If that "
                . 'is no longer true it no longer fixes the difference, and this guard needs another class that does.',
            );
        }
    }

    public function test_the_claim_pattern_reads_both_shapes_a_document_writes(): void
    {
        $shapes = [
            '`SomeThingTest` (12): the first case, the second' => ['SomeThingTest', '12'],
            'tests/Feature/X/SomeThingTest` (12 tests) — drives' => ['SomeThingTest', '12'],
            '`SomeThingTest` (7) and `OtherTest` (3)' => ['SomeThingTest', '7'],
        ];

        foreach ($shapes as $text => [$class, $count]) {
            $this->assertSame(
                1,
                preg_match(self::CLAIM, $text, $m),
                "the claim pattern no longer reads a shape the documents write: $text",
            );
            $this->assertSame([$class, $count], [$m[1], $m[2]], "the pattern read $text wrongly");
        }

        $this->assertSame(
            0,
            preg_match(self::CLAIM, '`SomeThingTest` covers (12) cases'),
            'the claim pattern reads a bracketed number that does not follow the class name',
        );
    }

    /** @return list<array{0: string, 1: int, 2: string, 3: int}> */
    private function claimsOfHeldDocuments(): array
    {
        $claims = [];
        foreach ($this->heldDocuments() as $doc) {
            foreach (explode("\n", $this->read($doc)) as $i => $line) {
                preg_match_all(self::CLAIM, $line, $found, PREG_SET_ORDER);
                foreach ($found as $m) {
                    $claims[] = [$doc, $i + 1, $m[1], (int) $m[2]];
                }
            }
        }

        $this->assertNotEmpty($claims, 'no document states a test count at all, which this guard cannot be right about');

        return $claims;
    }

    /** @return list<string> */
    private function heldDocuments(): array
    {
        $held = [];
        $root = $this->repositoryRoot() . '/docs/gcc';
        $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($walk as $file) {
            if ($file->getExtension() !== 'md') {
                continue;
            }
            $path = 'docs/gcc/' . str_replace($root . '/', '', $file->getPathname());
            if (isset(self::A_DATED_RECORD[$path])) {
                continue;
            }
            foreach (self::DATED_BY_NATURE as $dir) {
                if (str_starts_with($path, $dir)) {
                    continue 2;
                }
            }
            $held[] = $path;
        }
        sort($held);

        return $held;
    }

    private function fileOf(string $class): ?string
    {
        static $byName = null;
        if ($byName === null) {
            $byName = [];
            foreach ($this->testFiles() as $file) {
                $byName[basename($file, '.php')][] = $file;
            }
        }

        return isset($byName[$class]) && count($byName[$class]) === 1 ? $byName[$class][0] : null;
    }

    /** @return list<string> */
    private function testFiles(): array
    {
        $files = [];
        $walk = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->repositoryRoot() . '/tests', \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($walk as $file) {
            if (str_ends_with($file->getFilename(), 'Test.php')) {
                $files[] = 'tests/' . str_replace($this->repositoryRoot() . '/tests' . '/', '', $file->getPathname());
            }
        }

        return $files;
    }

    private function classOf(string $file): string
    {
        preg_match('/^namespace\s+([^;]+);/m', $this->read($file), $m);
        $this->assertNotEmpty($m, "$file declares no namespace");

        return $m[1] . '\\' . basename($file, '.php');
    }

    private function casesOf(string $class, string $file): int
    {
        $fqcn = $this->classOf($file);
        $this->assertTrue(class_exists($fqcn), "$fqcn is in $file and does not load");

        return TestSuite::fromClassReflector(new ReflectionClass($fqcn))->count();
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function read(string $path): string
    {
        $full = $this->repositoryRoot() . '/' . $path;

        $this->assertFileExists($full, "$path is named by this guard and is not in the tree");

        return (string) file_get_contents($full);
    }
}
