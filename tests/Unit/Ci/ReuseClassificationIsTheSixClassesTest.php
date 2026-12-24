<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\WalksTheDocsHub;

/**
 * M2-V1: every existing feature is classified as one of SIX classes before it is designed, and the classification is where a designer looks.
 *
 * The classification itself is Discovery-01 report 04, which is Arabic, dated, and not rewritten -- and whose own key defines FIVE classes.
 * Five of the requirement's six are there under another name; the sixth, Unknown / Requires Verification, is not a class in the report at
 * all, and what is unknown is written inside the rows instead. That is the failure this guards: a row that carries an unknown also carries a
 * class, and a class reads as a decision.
 *
 * So `REUSE_CLASSIFICATION.md` is the key, and these cases hold it to what it claims:
 *
 *  - the six classes are named, and exactly six;
 *  - each of report 04's five is mapped onto one of them, so the mapping cannot quietly lose one;
 *  - every line of report 04 the register cites really carries an unknown there, and every line that carries one is in the register -- a
 *    citation that drifts is the one failure a reader cannot see;
 *  - every row of the register says who can settle it, which is the part a class never says;
 *  - and both documents are reached by following links from the hub, the way a reader arrives.
 */
class ReuseClassificationIsTheSixClassesTest extends TestCase
{
    use WalksTheDocsHub;

    private const KEY = 'REUSE_CLASSIFICATION.md';

    private const REPORT = 'audits/2026-11-12-0115-discovery-01/04-preserve-extend-refactor-new-matrix.md';

    /** The six the requirement names, in the requirement's own words. */
    private const CLASSES = [
        'Reuse As-Is',
        'Extend Existing',
        'Refactor Carefully',
        'New Capability Required',
        'Dependent on Open PR',
        'Unknown / Requires Verification',
    ];

    /** The template a person filling in a pull request meets, which is the one place the class is ASKED for. */
    private const PULL_REQUEST_TEMPLATE = '.github/PULL_REQUEST_TEMPLATE.md';

    /** The gate that refuses a pull request whose answer to the template's question is missing. */
    private const GATE = 'scripts/ci/pull-request-declares-its-reuse-class.php';

    /** The workflow, and the job in it that runs the gate. */
    private const WORKFLOW = '.github/workflows/ci.yml';

    /** The five report 04's own key defines, each of which has to be mapped onto one of the six. */
    private const REPORT_CLASSES = ['Preserve', 'Extend', 'Refactor', 'New', 'Dependent-On-PR'];

    /** How report 04 writes an unknown, in Arabic and in English. */
    private const UNKNOWN_MARKERS = ['UNKNOWN', 'غير معلوم', 'غير محسوم'];

    public function test_the_key_names_the_six_classes_the_requirement_names(): void
    {
        $text = $this->contentsOf(document: self::KEY);

        foreach (self::CLASSES as $class) {
            $this->assertStringContainsString($class, $text, "the key does not name the class '{$class}'");
        }

        $this->assertCount(6, self::CLASSES, 'the requirement names six classes; this list is what the cases above check');
    }

    /**
     * axis-m:947: a feature is classified BEFORE it is designed, and the row's own measurement said what was missing -- "no test, CI step or
     * pull request template on any of the 142 origin branches asks for a class before a design". The order HELD for what exists (report 04
     * was committed at 2026-11-12 00:12 UTC, before the earliest commit that is not on `main`), and nothing kept it.
     *
     * A template cannot make a decision happen earlier; what it can do is make the class a question that has to be answered, and make the
     * ANSWER say where the class was recorded and when. That second field is the whole of it: a class decided while writing the pull request
     * is not a class that came first, and the template says so in as many words, so "decided here" is an answer a reader can act on rather
     * than a box quietly ticked.
     */
    public function test_the_pull_request_template_asks_for_the_class_and_for_where_it_was_recorded(): void
    {
        $template = $this->theTemplate();

        foreach (self::CLASSES as $class) {
            $this->assertStringContainsString(
                $class,
                $template,
                self::PULL_REQUEST_TEMPLATE . " does not offer the class '" . $class . "'. A template that offers five of the six makes the "
                . 'missing one unaskable, and the sixth is the one that means the class is not yet a decision.',
            );
        }

        $this->assertSame(
            count(self::CLASSES),
            substr_count($template, '- [ ] **'),
            'Each of the six is offered as a box and nothing else is. A seventh box is a class the requirement does not have; a missing one '
            . 'is a class that cannot be chosen.',
        );

        $this->assertMatchesRegularExpression(
            '/[Ww]here the class was recorded/u',
            $template,
            'The template has to ask WHERE the class was recorded, not only which it is. Without that field the answer is a tick, and a tick '
            . 'says nothing about whether the class came before the design -- which is the whole of this criterion.',
        );

        $this->assertMatchesRegularExpression(
            '/and when|with its date/u',
            $template,
            'And when. The date is what places the class against the work, and it is the field M2-19 measured the order with.',
        );

        $this->assertLessThan(
            strpos($template, '## What this changes'),
            (int) strpos($template, '## Reuse class'),
            'The class is asked for BEFORE what changed. A template that asks what was built and then asks which class it is has the order '
            . 'of this requirement backwards on the page a person actually fills in.',
        );
    }

    /**
     * And the template is ASKED, which until 2026-12-18 was all of it: the boxes could be left empty and nothing noticed, which is what kept
     * axis-m:949 CODED after the template landed -- its own words, "no CI step rejects a PR whose boxes are all empty".
     *
     * These cases are the gate measured against bodies built out of the real template, so a change to the template that breaks the gate is
     * red here rather than red on the first pull request someone opens.
     */
    public function test_the_gate_passes_a_body_that_ticks_one_class_and_says_where_it_was_recorded(): void
    {
        [$status, $output] = $this->theGateReads($this->aBodyTicking('Extend Existing', recordedAt: 'docs/gcc/tracker/axis-m-ci-and-tooling.md line 949, 2026-12-01.'));

        $this->assertSame(0, $status, 'a body that answers both halves of the question is refused: ' . $output);
        $this->assertStringContainsString('Extend Existing', $output, 'the gate passes without saying which class it read, so a reader of the log learns nothing');
    }

    public function test_the_gate_refuses_the_template_exactly_as_it_ships(): void
    {
        [$status, $output] = $this->theGateReads($this->theTemplate());

        $this->assertSame(1, $status, 'the untouched template passes, so an empty answer passes, which is the whole of what axis-m:949 says is missing');
        $this->assertStringContainsString('0 of the six', $output);
    }

    public function test_the_gate_refuses_an_empty_body_and_one_that_deletes_the_question(): void
    {
        [$status, $output] = $this->theGateReads('');
        $this->assertSame(1, $status, 'a pull request with no body at all passes');
        $this->assertStringContainsString('NO body', $output);

        $withTheFieldDeleted = explode('**Where the class was recorded, and when:**', $this->aBodyTicking('Reuse As-Is', recordedAt: 'report 04 row 12, 2026-11-12.'))[0];

        [$status, $output] = $this->theGateReads($withTheFieldDeleted);
        $this->assertSame(1, $status, 'deleting the question from the body passes, so the question is optional');
        $this->assertStringContainsString('does not carry', $output);
    }

    public function test_the_gate_refuses_two_classes_and_refuses_a_class_the_template_does_not_offer(): void
    {
        $one = $this->aBodyTicking('Extend Existing', recordedAt: 'report 04 row 12, 2026-11-12.');

        [$status, $output] = $this->theGateReads(str_replace('- [ ] **Reuse As-Is**', '- [x] **Reuse As-Is**', $one));
        $this->assertSame(1, $status, 'two classes pass, and a change works on one thing');
        $this->assertStringContainsString('2 of the six', $output);

        [$status, $output] = $this->theGateReads(str_replace('- [x] **Extend Existing**', '- [x] **Rewrite Everything**', $one));
        $this->assertSame(1, $status, 'a seventh class invented in a body passes, so the six are not the six');
        $this->assertStringContainsString('Rewrite Everything', $output);
    }

    /** The field is the half a tick cannot carry, so an empty one is refused even when the class is chosen. */
    public function test_the_gate_refuses_a_ticked_class_whose_where_and_when_is_left_as_the_templates_comment(): void
    {
        $ticked = str_replace('- [ ] **Refactor Carefully**', '- [x] **Refactor Carefully**', $this->theTemplate());

        [$status, $output] = $this->theGateReads($ticked);

        $this->assertSame(1, $status, 'a tick alone passes, and a class chosen while writing the pull request is a class chosen after the design');
        $this->assertStringContainsString('WHERE IT WAS RECORDED', $output);

        [$status] = $this->theGateReads($this->aBodyTicking('Unknown / Requires Verification', recordedAt: 'Decided here.'));
        $this->assertSame(0, $status, '"Decided here" is refused, and the template says in as many words that it is an answer');
    }

    /** The six live in the template. A gate that repeats them is a second list, and two lists drift. */
    public function test_the_gate_reads_the_six_classes_out_of_the_template_rather_than_carrying_its_own_copy(): void
    {
        $gate = $this->contentsOfTheGate();

        foreach (self::CLASSES as $class) {
            if ($class === 'Unknown / Requires Verification') {
                continue; // named once, in the remedy that tells a person which box to tick when nothing was settled.
            }

            $this->assertStringNotContainsString(
                $class,
                $gate,
                self::GATE . " carries its own copy of the class '{$class}'. It has to read the six out of " . self::PULL_REQUEST_TEMPLATE
                . ', or the template and the gate can come to offer and accept different sets.',
            );
        }

        $this->assertStringContainsString(self::PULL_REQUEST_TEMPLATE, $gate, 'the gate does not read the template at all');
    }

    /**
     * A pull request body is written by anybody who can open one. Interpolated into a `run:` line, the body expression is a shell injection
     * into this repository's own CI -- the body would be pasted into the script the runner executes. It goes through `env:` instead, which
     * is why the gate reads `getenv` and takes no body on the command line.
     */
    public function test_the_workflow_runs_the_gate_with_the_body_in_the_environment_and_never_in_the_shell_text(): void
    {
        $job = $this->theJobThatRunsTheGate();

        $this->assertStringContainsString('if: github.event_name == \'pull_request\'', $job, 'the job runs on pushes too, where there is no body to read');
        $this->assertMatchesRegularExpression('/\n          PR_BODY: \$\{\{ github\.event\.pull_request\.body \}\}\n/', $job, 'the body does not reach the gate through the environment');

        foreach (explode("\n", $job) as $line) {
            if (str_contains($line, 'run:')) {
                $this->assertStringNotContainsString(
                    '${{',
                    $line,
                    'a `run:` line interpolates a GitHub expression. A pull request body in the shell text of a step is a script injection '
                    . 'into this repository\'s CI: ' . trim($line),
                );
            }
        }
    }

    public function test_each_of_report_04s_five_classes_is_mapped_onto_one_of_the_six(): void
    {
        $mapped = [];

        foreach ($this->mappingRows() as $cells) {
            $reportClass = trim($cells[1], '` ');

            $this->assertContains(
                trim($cells[0], '* '),
                self::CLASSES,
                "the mapping's first column is not one of the six classes: {$cells[0]}",
            );

            if (in_array($reportClass, self::REPORT_CLASSES, true)) {
                $mapped[] = $reportClass;
            }
        }

        $this->assertSame(self::REPORT_CLASSES, $mapped, "report 04's five classes are not each mapped exactly once onto one of the six");
    }

    public function test_the_sixth_class_is_the_one_report_04_does_not_have(): void
    {
        $keyOfTheReport = $this->linesOfTheReport(from: 17, to: 26);

        foreach (self::REPORT_CLASSES as $class) {
            $this->assertStringContainsString($class, $keyOfTheReport, "report 04's key no longer defines {$class}, so the mapping is out of date");
        }

        $this->assertStringNotContainsString(
            'Requires Verification',
            $keyOfTheReport,
            'report 04 now defines the sixth class itself, which is a better outcome than this key -- fold the register into it and retire this guard',
        );
    }

    /** A citation that drifts is the one failure a reader of the register cannot see for themselves. */
    public function test_every_report_line_the_register_cites_really_carries_an_unknown(): void
    {
        $lines = explode("\n", $this->contentsOf(document: self::REPORT));
        $cited = $this->citedReportLines();

        $this->assertNotSame([], $cited, 'the register cites no line of report 04, so there is nothing here to check');

        foreach ($cited as $number) {
            $this->assertArrayHasKey($number - 1, $lines, "the register cites line {$number} of report 04, which has " . count($lines) . ' lines');
            $this->assertTrue(
                $this->carriesAnUnknown($lines[$number - 1]),
                "the register cites line {$number} of report 04 as carrying an unknown, and it does not: " . mb_substr(trim($lines[$number - 1]), 0, 120),
            );
        }
    }

    public function test_every_row_of_report_04_that_carries_an_unknown_is_in_the_register(): void
    {
        $missing = array_diff($this->reportRowsCarryingAnUnknown(), $this->citedReportLines());

        $this->assertSame(
            [],
            array_values($missing),
            'rows of report 04 carry an unknown and are in no register, so their class still reads as a decision: lines '
            . implode(', ', $missing),
        );
    }

    public function test_every_row_of_the_register_says_who_can_settle_it(): void
    {
        $rows = $this->registerRows();

        $this->assertGreaterThanOrEqual(11, count($rows), 'the register holds fewer rows than report 04 has unknowns');

        foreach ($rows as $number => $cells) {
            $this->assertNotSame('', trim(end($cells)), "the register's row for report 04 line {$number} does not say who can settle it");
        }
    }

    public function test_the_key_and_the_classification_are_both_reached_by_following_links_from_the_hub(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(self::KEY, $reached, 'nothing a reader opens leads to the six-class key');
        $this->assertArrayHasKey(self::REPORT, $reached, 'nothing a reader opens leads to the classification itself');
        $this->assertContains(self::KEY, $this->linksIn(document: self::HUB), 'the hub must name the key among the documents a reader opens');
        $this->assertArrayNotHasKey('NO_DOCUMENT_LINKS_THIS.md', $reached, 'the walk reaches names that are in no link at all');
    }

    /** @return list<list<string>> the rows of the key's mapping table, cells trimmed */
    private function mappingRows(): array
    {
        $rows = [];

        foreach (explode("\n", $this->contentsOf(document: self::KEY)) as $line) {
            if (!str_starts_with(trim($line), '|')) {
                continue;
            }

            $cells = array_map('trim', explode('|', trim($line, "| \t")));

            if (count($cells) === 3 && in_array(trim($cells[1], '`* '), [...self::REPORT_CLASSES, '*no class*'], true)) {
                $rows[] = $cells;
            }
        }

        $this->assertNotSame([], $rows, 'no mapping row was read out of the key, so everything below means nothing');

        return $rows;
    }

    /**
     * The register's rows, by the report-04 line each is about.
     *
     * @return array<int, list<string>>
     */
    private function registerRows(): array
    {
        $rows = [];

        foreach (explode("\n", $this->contentsOf(document: self::KEY)) as $line) {
            if (preg_match('/^\|\s*(\d+)\s*\|/', trim($line), $match) !== 1) {
                continue;
            }

            $rows[(int) $match[1]] = array_map('trim', explode('|', trim($line, "| \t")));
        }

        return $rows;
    }

    /** @return list<int> the lines of report 04 the register is about, in order */
    private function citedReportLines(): array
    {
        $lines = array_keys($this->registerRows());
        sort($lines);

        return $lines;
    }

    /** @return list<int> every line of report 04 that is a table row and carries an unknown, the key's own definitions aside */
    private function reportRowsCarryingAnUnknown(): array
    {
        $found = [];
        $lines = explode("\n", $this->contentsOf(document: self::REPORT));

        foreach ($lines as $index => $line) {
            $number = $index + 1;

            if ($number >= 17 && $number <= 26) {
                continue;
            }

            if (str_starts_with(trim($line), '|') && $this->carriesAnUnknown($line)) {
                $found[] = $number;
            }
        }

        return $found;
    }

    private function carriesAnUnknown(string $line): bool
    {
        foreach (self::UNKNOWN_MARKERS as $marker) {
            if (str_contains($line, $marker)) {
                return true;
            }
        }

        return false;
    }

    private function theTemplate(): string
    {
        $path = $this->repositoryRoot() . '/' . self::PULL_REQUEST_TEMPLATE;
        $this->assertFileExists($path, self::PULL_REQUEST_TEMPLATE . ' is the one place a pull request is asked for the class');

        return (string) file_get_contents($path);
    }

    private function linesOfTheReport(int $from, int $to): string
    {
        $lines = explode("\n", $this->contentsOf(document: self::REPORT));

        return implode("\n", array_slice($lines, $from - 1, $to - $from + 1));
    }

    private function contentsOfTheGate(): string
    {
        $path = $this->repositoryRoot() . '/' . self::GATE;
        $this->assertFileExists($path, self::GATE . ' is what rejects a pull request that answers nothing; axis-m:949 is CODED without it');

        return (string) file_get_contents($path);
    }

    /** The template with one box ticked and the where-and-when field answered, which is what a filled-in pull request looks like. */
    private function aBodyTicking(string $class, string $recordedAt): string
    {
        $this->assertContains($class, self::CLASSES, "'{$class}' is not one of the six");

        $box = '- [ ] **' . $class . '**';
        $template = $this->theTemplate();
        $this->assertStringContainsString($box, $template, "the template no longer offers '{$class}' as a box to tick");

        $body = str_replace($box, '- [x] **' . $class . '**', $template);

        $field = '**Where the class was recorded, and when:**';
        $this->assertStringContainsString($field, $body);

        return str_replace($field, $field . "\n" . $recordedAt, $body);
    }

    /**
     * @return array{0: int, 1: string} the gate's exit status and everything it printed
     */
    private function theGateReads(string $body): array
    {
        $file = tempnam(sys_get_temp_dir(), 'pr-body-');
        $this->assertIsString($file);

        try {
            file_put_contents($file, $body);

            $command = escapeshellcmd(PHP_BINARY) . ' ' . escapeshellarg($this->repositoryRoot() . '/' . self::GATE)
                . ' ' . escapeshellarg('--body-file=' . $file) . ' 2>&1';

            exec($command, $output, $status);
        } finally {
            unlink($file);
        }

        return [$status, implode("\n", $output)];
    }

    /** The lines of the workflow job that runs the gate, from its key to the next job's. */
    private function theJobThatRunsTheGate(): string
    {
        $path = $this->repositoryRoot() . '/' . self::WORKFLOW;
        $this->assertFileExists($path);

        $workflow = (string) file_get_contents($path);

        $this->assertSame(
            1,
            preg_match('/^  reuse-class-declared:\n(.*?)(?=^  [a-z][a-z0-9-]*:\n)/msu', $workflow, $found),
            self::WORKFLOW . ' has no reuse-class-declared job, so the gate exists and no run calls it',
        );

        $this->assertStringContainsString(self::GATE, $found[1], 'the job does not run ' . self::GATE);

        return $found[1];
    }
}
