<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Tests\Support\ReadsCitedTests;

/**
 * `docs/gcc/THREAT_MODEL.md` names a real control for each of the nine classes, and every test it cites exists (M3-08).
 *
 * A threat model is the document most likely to be true when it is written and false six months later: a control is renamed, a test is
 * deleted with the pull request that replaced it, a class is added to the requirement and nobody adds the section. The usual result is a
 * document a reviewer trusts and should not, which is worse than no document, because it closes the question.
 *
 * So the file is read rather than admired. The ways to fail:
 *
 *   - one of the nine classes the requirement names has no section;
 *   - a section leaves out one of the seven fields, or leaves one empty;
 *   - a test the document cites under **Pinned by** is not in the tree, by class or by method name;
 *   - the section that lists the classes with no control is missing, so a class whose control is only an intention could be written as
 *     though it had one;
 *   - a class names a risk id that is in no Discovery register, or a test axis nobody defined while claiming somebody did
 *     (M3-08's third and fourth criteria, `axis-m`:1188 and `axis-m`:1189);
 *   - a class names no axis that is DEFINED, with its goal, its scenarios and its acceptance criterion under a heading of its own.
 *
 * **There are two places an axis can be defined, and this guard knows both.** Report 09 defines A1 to A13 and stays as it was written: it
 * is a dated report, report 10 says in as many words that 09 is not edited to add to it, and the criterion beside this one counts exactly
 * thirteen. So an axis the report has not got is defined in the threat model itself, in the parts the report gives its own. Until
 * 2026-12-22 a class could have no axis at all as long as the document said so, and two of the nine did; an excuse is not an axis, and
 * the excuse is gone. What a class may still do is mention a package nobody defined, and then only while it says so.
 *
 * Report 10 also proposed four packages of tests (B14 to B17) and one axis (A14). No class rests on them. The document says where each
 * one is, by file, and this guard follows the files.
 *
 * What it does NOT check: whether the risk ids a class names are the RIGHT ones for it. That mapping is editorial, written down here so a
 * reader can disagree with it; the guard checks that every id resolves and that no axis is claimed that does not exist.
 *
 * The nine slugs are pinned HERE and not read from the document, because the requirement is nine named classes: a document that renamed
 * one of them to something it had a test for would otherwise pass.
 */
class ThreatModelTest extends TestCase
{
    use ReadsCitedTests;

    private const DOCUMENT = 'docs/gcc/THREAT_MODEL.md';

    /** The nine classes of the requirement (plan lines 625-637), as the headings must spell them. */
    private const CLASSES = [
        'country-to-country-data-leaks',
        'unauthorised-staff-access',
        'mixed-money-and-balances',
        'leaked-integration-keys',
        'currency-context-errors',
        'overlapping-stock-or-reservations',
        'theme-or-cache-leaks-between-countries',
        'notifications-to-the-wrong-audience',
        'mixed-webhooks-and-historical-orders',
    ];

    /** What each class must say. `Pinned by` may read `none`, and then the gap has to name it. */
    private const FIELDS = ['Asset', 'Boundary', 'Threat', 'Control', 'Pinned by', 'Gap', 'Owner'];

    public function test_every_one_of_the_nine_classes_has_a_section(): void
    {
        $sections = $this->sections();

        $this->assertSame(
            self::CLASSES,
            array_keys($sections),
            'The nine classes of the requirement, in order, must each be a `## <n>. <slug>` heading of ' . self::DOCUMENT
            . '. A class the requirement names and the document does not is the gap this guard exists for.',
        );
    }

    public function test_every_section_answers_all_seven_questions(): void
    {
        $incomplete = [];
        foreach ($this->sections() as $slug => $body) {
            foreach (self::FIELDS as $field) {
                if (preg_match('/^- \*\*' . preg_quote($field, '/') . '\.?\*\*\s*(.+)/mu', $body, $match) !== 1) {
                    $incomplete[] = "{$slug}: no **{$field}**";
                    continue;
                }
                if (mb_strlen(trim($match[1])) < 20) {
                    $incomplete[] = "{$slug}: **{$field}** says almost nothing";
                }
            }
        }

        $this->assertSame([], $incomplete, "Correct these sections of " . self::DOCUMENT . ":\n  " . implode("\n  ", $incomplete));
    }

    /**
     * The one that makes the document worth reading: a cited test has to be in the tree. A control named in prose and pinned by a test
     * that was deleted reads exactly like a control that is still there.
     */
    public function test_every_test_the_document_cites_exists_by_class_and_by_method(): void
    {
        $citations = $this->citations();
        $this->assertNotEmpty($citations, 'the document cites no test at all, so this guard proved nothing');
        $this->assertGreaterThanOrEqual(
            count(self::CLASSES),
            count($citations),
            'each class must cite at least one test, so there cannot be fewer citations than classes',
        );

        $missing = [];
        foreach ($citations as $citation => $slug) {
            foreach ($this->citationsThatAreNotInTheTree([$citation => $slug]) as $fault) {
                $missing[] = "{$slug}: {$fault}";
            }
        }

        $this->assertSame(
            [],
            $missing,
            "These tests are cited by " . self::DOCUMENT . " and are not in the tree:\n  " . implode("\n  ", $missing)
            . "\n\nA control is pinned by a test that runs, or it is a gap. Cite the test that replaced it, or move the line to the Gap.",
        );
    }

    public function test_the_document_states_which_classes_have_no_control_pinned_to_them(): void
    {
        $document = $this->document();

        $this->assertStringContainsString(
            '## The classes no control is pinned to',
            $document,
            self::DOCUMENT . ' must carry that section even when the answer is none: the requirement asks for the classes with no control,'
            . ' and a document that simply omits them reads as though every class were covered.',
        );

        $withoutAControl = [];
        foreach ($this->sections() as $slug => $body) {
            if (preg_match('/^- \*\*Pinned by\.?\*\*\s*none\b/mui', $body) === 1) {
                $withoutAControl[] = $slug;
            }
        }

        $closing = substr($document, (int) strpos($document, '## The classes no control is pinned to'));
        foreach ($withoutAControl as $slug) {
            $this->assertStringContainsString(
                $slug,
                $closing,
                "{$slug} says `Pinned by: none`, so the closing section has to name it rather than leave a reader to find it.",
            );
        }

        if ($withoutAControl === []) {
            $this->assertStringContainsString(
                'None.',
                $closing,
                'every class cites a test, so the closing section must say so in as many words rather than being silent',
            );
        }
    }


    /** The Discovery register of gaps and risks, which the classes cite by id. */
    private const REGISTER = 'docs/gcc/audits/2026-11-12-0115-discovery-01/05-gap-risk-register.md';

    /** The Discovery test strategy, which defines the axes and the packages. */
    private const STRATEGY = 'docs/gcc/audits/2026-11-12-0115-discovery-01/09-test-strategy.md';

    /** The Discovery roadmap, which proposes packages B14 to B17 and axis A14. */
    private const ROADMAP = 'docs/gcc/audits/2026-11-12-0115-discovery-01/10-implementation-roadmap.md';

    /** What an axis of report 09 carries in its table, in the words this document uses for the same five rows. */
    private const PARTS_OF_AN_AXIS = ['Goal', 'Scenarios', 'Data needed', 'Kind of test', 'Acceptance criterion (PROPOSED)'];

    /** Report 09's own note, in its own words: the packages and the axis it does NOT define. */
    private const THE_UNDEFINED_ARE_PROPOSALS = 'الحزم B14 إلى B17 والمحور A14';

    /** What report 09 says about them, in its own words. */
    private const AND_ARE_NOT_DEFINED_HERE = 'ولم تُعرَّف في هذا التقرير';

    public function test_every_class_names_the_risks_the_discovery_register_recorded_for_it(): void
    {
        $register = $this->fileUnderTheRepository(path: self::REGISTER);
        $faults = [];

        foreach ($this->sections() as $slug => $body) {
            if (preg_match('/^- \*\*Risks[^*]*\*\*\s*(.+)/mu', $body, $line) !== 1) {
                $faults[] = "{$slug}: names no risk of the Discovery register";

                continue;
            }

            preg_match_all('/\bR-\d{3}\b/u', $line[1], $ids);

            if ($ids[0] === []) {
                $faults[] = "{$slug}: its risks line carries no R-id at all";

                continue;
            }

            foreach (array_unique($ids[0]) as $id) {
                if (!str_contains($register, $id)) {
                    $faults[] = "{$slug}: cites {$id}, which is in no row of the register";
                }
            }
        }

        $this->assertSame(
            [],
            $faults,
            "Correct these in " . self::DOCUMENT . ":\n  " . implode("\n  ", $faults)
            . "\n\nA threat class that names no recorded risk is a class nobody wrote down as a risk, and an id that resolves nowhere "
            . 'is worse than none: it reads as a citation.',
        );
    }

    /**
     * Every class names an axis somebody DEFINED: a heading with a goal, scenarios and an acceptance criterion under it.
     *
     * The rule before this one let a class have none as long as it said so, which kept the criterion open for ever and gave nobody a reason
     * to write the axis. A package (a `B` number) does not count here: a package is a set of tests, and the sentence asks for an axis.
     */
    public function test_every_one_of_the_nine_classes_names_an_axis_that_is_defined_under_a_heading(): void
    {
        $withoutOne = [];

        foreach ($this->sections() as $slug => $body) {
            $defined = array_filter(
                $this->axesAndPackagesNamedBy(class: $body),
                fn (array $named): bool => $named['letter'] === 'A' && $this->isDefined(letter: 'A', number: $named['number']),
            );

            if ($defined === []) {
                $withoutOne[] = $slug;
            }
        }

        $this->assertSame(
            [],
            $withoutOne,
            'These classes of ' . self::DOCUMENT . ' name no test axis that is defined under a `### A<n>.` heading, in report 09 or in the '
            . "threat model itself:\n  " . implode("\n  ", $withoutOne) . "\n\nDefine the axis with the parts its siblings have, and name it "
            . 'in the class. A sentence that says there is none is not an axis.',
        );
    }

    /**
     * An axis a class names is defined somewhere, or the class says it is not -- and the strategy still says what it does not define.
     *
     * Report 09's note is what makes "report 09 does not define A14 and B14 to B17" true, and that is why the axis this programme added is
     * in the threat model. If the note goes, somebody edited a dated report, and both documents have to be read again.
     */
    public function test_an_axis_a_class_names_is_defined_in_the_strategy_or_the_class_says_it_is_not(): void
    {
        $strategy = $this->fileUnderTheRepository(path: self::STRATEGY);

        $this->assertStringContainsString(
            self::THE_UNDEFINED_ARE_PROPOSALS,
            $strategy,
            'report 09 no longer carries the note that names the packages it does not define. It is a dated report and is not edited; if '
            . 'it defines them now, ' . self::DOCUMENT . ' defines an axis and lists packages it no longer has to.',
        );
        $this->assertStringContainsString(self::AND_ARE_NOT_DEFINED_HERE, $strategy, "report 09's note no longer says they are undefined");

        $faults = [];

        foreach ($this->sections() as $slug => $body) {
            $line = $this->axisLineOf(class: $body);

            if ($line === null) {
                $faults[] = "{$slug}: names no test axis of the Discovery strategy";

                continue;
            }

            $named = $this->axesAndPackagesNamedBy(class: $body);

            if ($named === []) {
                $faults[] = "{$slug}: its test-axis line names neither an axis nor a package";

                continue;
            }

            foreach ($named as ['letter' => $letter, 'number' => $number]) {
                if (!$this->isDefined(letter: $letter, number: $number) && stripos($line, 'not defined') === false) {
                    $faults[] = "{$slug}: names {$letter}{$number}, which neither report 09 nor this document defines, without saying so";
                }
            }
        }

        $this->assertSame(
            [],
            $faults,
            "Correct these in " . self::DOCUMENT . ":\n  " . implode("\n  ", $faults)
            . "\n\nAn axis named as though it existed is the way a test strategy comes to look complete.",
        );
    }

    /**
     * An axis defined here has what report 09 gives its own, a number nobody else holds, and a class that uses it.
     */
    public function test_an_axis_this_document_defines_has_the_parts_its_siblings_have(): void
    {
        $axes = $this->axesDefinedHere();
        $this->assertNotSame([], $axes, self::DOCUMENT . ' defines no axis, and a class that names one of its own names nothing');

        $strategy = $this->fileUnderTheRepository(path: self::STRATEGY);
        $roadmap = $this->fileUnderTheRepository(path: self::ROADMAP);
        $usedByAClass = array_merge(...array_map(
            fn (string $body): array => array_column($this->axesAndPackagesNamedBy(class: $body), 'number'),
            array_values($this->sections()),
        ));
        $faults = [];

        foreach ($axes as $number => $body) {
            if (preg_match("/^### A{$number}\\./mu", $strategy) === 1 || preg_match("/^- \\*\\*A{$number} /mu", $roadmap) === 1) {
                $faults[] = "A{$number}: the number is taken by a Discovery report";
            }
            if (!in_array((string) $number, $usedByAClass, true)) {
                $faults[] = "A{$number}: no class names it";
            }
            if (preg_match('/^\*\*The gap today:\*\*\s*\n+- .{20,}/mu', $body) !== 1) {
                $faults[] = "A{$number}: does not open with the gap today, as bullets";
            }
            foreach (self::PARTS_OF_AN_AXIS as $part) {
                if (preg_match('/^\| ' . preg_quote($part, '/') . ' \| .{20,} \|$/mu', $body) !== 1) {
                    $faults[] = "A{$number}: has no row for its {$part}";
                }
            }
        }

        $this->assertSame([], $faults, 'Correct these in ' . self::DOCUMENT . ":\n  " . implode("\n  ", $faults));
    }

    /** A scenario nobody asks is allowed, and said; a scenario that is silent about it is not. */
    public function test_every_scenario_of_an_axis_defined_here_says_which_test_asks_it_today(): void
    {
        $faults = [];

        foreach ($this->axesDefinedHere() as $number => $body) {
            preg_match('/^\| Scenarios \| (.+) \|$/mu', $body, $cell);
            preg_match_all('/\((\d+)\) /u', $cell[1] ?? '', $scenarios);
            preg_match_all('/^\| (\d+) \| (.+?) \| (.+) \|$/mu', $body, $asked, PREG_SET_ORDER);

            $this->assertNotSame([], $scenarios[1], "A{$number} numbers no scenario, so nothing can say who asks one");

            if ($scenarios[1] !== array_column($asked, 1)) {
                $faults[] = "A{$number}: its scenarios and the table of who asks them are not the same list";
            }

            foreach ($asked as [, $scenario, $by]) {
                preg_match_all('/`([A-Z][A-Za-z0-9]*Test::test_[a-z0-9_]+)`/u', $by, $cited);

                if ($cited[1] === [] && $by !== 'nobody') {
                    $faults[] = "A{$number}, scenario {$scenario}: cites no test and does not say that nobody asks it";
                }

                foreach ($this->citationsThatAreNotInTheTree(array_fill_keys($cited[1], $scenario)) as $fault) {
                    $faults[] = "A{$number}, scenario {$scenario}: {$fault}";
                }
            }
        }

        $this->assertSame([], $faults, 'Correct these in ' . self::DOCUMENT . ":\n  " . implode("\n  ", $faults));
    }

    /** What report 10 proposed is a list of its own, so a package it adds or a file that moves is noticed here. */
    public function test_each_package_report_ten_proposed_is_named_by_a_file_that_is_in_the_tree(): void
    {
        preg_match_all('/^- \*\*((?:A|B)\d+) — /mu', $this->fileUnderTheRepository(path: self::ROADMAP), $proposed);
        $this->assertCount(5, $proposed[1], 'report 10 no longer proposes A14 and B14 to B17 the way this guard reads them');

        preg_match_all('/^\| ((?:A|B)\d+) \| (.+?) \| (.+) \|$/mu', $this->document(), $rows, PREG_SET_ORDER);
        $faults = [];

        foreach ($rows as [, $package, , $where]) {
            preg_match_all('#`(tests/[A-Za-z0-9_/]+(?:\.php|/))`#u', $where, $files);

            if ($files[1] === []) {
                $faults[] = "{$package}: names no file";
            }
            foreach ($files[1] as $file) {
                if (!file_exists($this->repositoryRoot() . '/' . $file)) {
                    $faults[] = "{$package}: {$file} is not in the tree";
                }
            }
        }

        $this->assertEqualsCanonicalizing($proposed[1], array_column($rows, 1), 'the packages report 10 proposed and the ones this document places');
        $this->assertSame([], $faults, 'Correct these in ' . self::DOCUMENT . ":\n  " . implode("\n  ", $faults));
    }

    /** The whole of a class's **Test axis** line, however many lines it is wrapped over. */
    private function axisLineOf(string $class): ?string
    {
        return preg_match('/^- \*\*Test axis[^*]*\*\*\s*(.+(?:\n(?!- \*\*|## |---).*)*)/mu', $class, $line) === 1 ? $line[1] : null;
    }

    /** @return list<array{letter: string, number: string}> what a class names in bold on its axis line, in the order it names them */
    private function axesAndPackagesNamedBy(string $class): array
    {
        preg_match_all('/\*\*(?<letter>A|B)(?<number>\d{1,2})\*\*/u', (string) $this->axisLineOf(class: $class), $named, PREG_SET_ORDER);

        return array_map(static fn (array $one): array => ['letter' => $one['letter'], 'number' => $one['number']], $named);
    }

    /** An axis is defined by a heading of its own, in either document; a package by its row in report 09's table. */
    private function isDefined(string $letter, string $number): bool
    {
        $strategy = $this->fileUnderTheRepository(path: self::STRATEGY);

        return $letter === 'A'
            ? preg_match("/^### A{$number}\\./mu", $strategy) === 1 || isset($this->axesDefinedHere()[$number])
            : preg_match("/\\| B{$number} /u", $strategy) === 1;
    }

    /** @return array<int|string, string> the body of each `### A<n>.` heading of this document, by its number */
    private function axesDefinedHere(): array
    {
        preg_match_all('/^### A(\d+)\..*\n((?:(?!#{2,3} ).*\n?)*)/mu', $this->document(), $axes);

        return array_combine($axes[1], $axes[2]);
    }

    private function fileUnderTheRepository(string $path): string
    {
        $full = $this->repositoryRoot() . '/' . $path;
        $this->assertFileExists($full, $path . ' has moved, so this guard could check nothing');

        return (string) file_get_contents($full);
    }

    /** @return array<string, string> the body of each class section, by the slug of its heading, in the order they appear */
    private function sections(): array
    {
        $document = $this->document();
        $sections = [];

        // A body ends at the next heading of any kind, so the last class does not read what follows the nine as its own.
        foreach (preg_split('/^(?=## )/mu', $document) ?: [] as $section) {
            if (preg_match('/^## \d+\.\s*([a-z0-9-]+)\s*$/mu', $section, $heading) === 1) {
                $sections[$heading[1]] = $section;
            }
        }

        return $sections;
    }

    /** @return array<string, string> every `Class::method` the Pinned by lines name, with the slug that names it */
    private function citations(): array
    {
        $citations = [];
        foreach ($this->sections() as $slug => $body) {
            if (preg_match('/^- \*\*Pinned by\.?\*\*(.+?)(?=^- \*\*)/mus', $body, $match) !== 1) {
                continue;
            }

            preg_match_all('/`([A-Z][A-Za-z0-9]*Test)::(test_[a-z0-9_]+)`/u', $match[1], $found, PREG_SET_ORDER);
            foreach ($found as $citation) {
                $citations[$citation[1] . '::' . $citation[2]] = $slug;
            }
        }

        return $citations;
    }

    private function document(): string
    {
        $path = $this->repositoryRoot() . '/' . self::DOCUMENT;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    private function repositoryRoot(): string
    {
        return $this->testTreeRoot();
    }
}
