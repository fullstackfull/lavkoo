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
 * So the file is read rather than admired. Four ways to fail:
 *
 *   - one of the nine classes the requirement names has no section;
 *   - a section leaves out one of the seven fields, or leaves one empty;
 *   - a test the document cites under **Pinned by** is not in the tree, by class or by method name;
 *   - the section that lists the classes with no control is missing, so a class whose control is only an intention could be written as
 *     though it had one;
 *   - a class names a risk id that is in no Discovery register, or a test axis that report 09 does not define while claiming it does
 *     (M3-08's third and fourth criteria, `axis-m`:1188 and `axis-m`:1189).
 *
 * The axis half is where this document was most likely to go quietly wrong, and it is worth saying why. Report 09 defines axes A1 to A13
 * and packages B1 to B13, and its own note says that packages **B14 to B17** and axis **A14** are proposals of report 10 which "were not
 * defined in this report; they are added after the owner's approval". Webhook mixing is B15. So one of the nine classes has no axis it
 * could be tested under until the owner approves that package, and a document that cited B15 as though it existed would read as coverage.
 * This guard allows a class to name an undefined package ONLY while it says so in as many words, and it asserts report 09 still carries
 * that note -- so the day the owner approves and 09 defines them, this test goes red and the threat model has to be brought up to date.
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
     * An axis a class names is defined in the strategy, or the class says it is not -- and the strategy still says so too.
     *
     * The teeth are in the last clause. Report 09's note is what makes "B15 is not defined" true; when the owner approves those packages
     * and 09 defines them, the note goes, this test goes red, and the threat model is brought up to date instead of quietly keeping a
     * sentence that stopped being true.
     */
    public function test_an_axis_a_class_names_is_defined_in_the_strategy_or_the_class_says_it_is_not(): void
    {
        $strategy = $this->fileUnderTheRepository(path: self::STRATEGY);

        $this->assertStringContainsString(
            self::THE_UNDEFINED_ARE_PROPOSALS,
            $strategy,
            'report 09 no longer carries the note that names the packages it does not define. If the owner has approved them, the axis '
            . 'lines of ' . self::DOCUMENT . ' that say "not defined" are now false and have to name the axis they got.',
        );
        $this->assertStringContainsString(self::AND_ARE_NOT_DEFINED_HERE, $strategy, "report 09's note no longer says they are undefined");

        $faults = [];

        foreach ($this->sections() as $slug => $body) {
            if (preg_match('/^- \*\*Test axis[^*]*\*\*\s*(.+(?:\n(?!- \*\*|## ).*)*)/mu', $body, $line) !== 1) {
                $faults[] = "{$slug}: names no test axis of the Discovery strategy";

                continue;
            }

            $saysItIsNotDefined = stripos($line[1], 'not defined') !== false || stripos($line[1], 'NONE IS DEFINED') !== false;
            preg_match_all('/\*\*(A|B)(\d{1,2})\*\*/u', $line[1], $tokens, PREG_SET_ORDER);

            if ($tokens === []) {
                $faults[] = "{$slug}: its test-axis line names neither an axis nor a package";

                continue;
            }

            foreach ($tokens as [$token, $letter, $number]) {
                $defined = $letter === 'A'
                    ? preg_match('/^### A' . $number . '\./mu', $strategy) === 1
                    : preg_match('/\| B' . $number . ' /u', $strategy) === 1;

                if (!$defined && !$saysItIsNotDefined) {
                    $faults[] = "{$slug}: names {$letter}{$number}, which report 09 does not define, without saying so";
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

        if (preg_match_all('/^## \d+\.\s*([a-z0-9-]+)\s*$/mu', $document, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return [];
        }

        foreach ($matches[1] as $index => [$slug, $_]) {
            $from = $matches[0][$index][1];
            $to = $matches[0][$index + 1][1] ?? strlen($document);
            $sections[$slug] = substr($document, $from, $to - $from);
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
