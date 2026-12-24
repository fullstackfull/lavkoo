<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\WalksTheDocsHub;

/**
 * `docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md` is the owner's short answer to "what is left that a session cannot do" -- every criterion of the
 * tracker that is not MET, filed by what its own text says it waits on. Asked for in the round-23 instruction, point 8.
 *
 * Five things can go wrong with such a list, and this guards each:
 *
 *  - **It goes stale.** A criterion raised to MET, or a new one written, changes what the list should say and nothing would notice. So the
 *    list is GENERATED and this runs the generator in `--check` mode. The project has been bitten by exactly this twice:
 *    `AFTER-THE-MERGE-WHAT-IS-ACTIONABLE.md` was written against 130 CODED and 89 MISSING and three merges later described a world that no
 *    longer existed, and its own re-measurement went stale in turn.
 *  - **Its one hand-held table rots.** `CLOSABLE_BY_CODE` names the criteria a reading found actionable; if one is raised to MET the table
 *    would keep offering it as work. So every entry must still name a criterion that is CODED or MISSING.
 *  - **Its other hand-held table rots differently.** `READ_RATHER_THAN_MATCHED` names the criteria whose class was READ rather than
 *    matched, because the first phrase matching anywhere in a twelve-thousand-character line is often a phrase from a test description
 *    and not from the sentence that says why the row is not MET. Each entry carries that sentence, so each can go stale three ways: the
 *    criterion can be raised to MET, the sentence can be edited out of it, and the patterns can be taught the phrase, which makes the
 *    entry unnecessary. All three fail here.
 *  - **Its note on what ALSO waits on a decision rots.** `ALSO_WAITS_ON_AN_OWNER_DECISION` names the criteria whose class is right and
 *    which wait first on a decision all the same, so the consolidated owner-decision report can find them wherever the list files them.
 *    Each carries the sentence that says so, and the entry is worth nothing once the row stops saying it or is moved into the owner class
 *    itself, where the list already says it. Both fail here.
 *  - **Nobody reads it.** A register is only a register if a reader arriving at the hub gets to it, which is the rule
 *    {@see DeferredRiskRegisterIsReachableTest} states and applies to the deferred risks.
 *
 * What this does NOT check is whether a verdict is RIGHT. The verdicts are read off each criterion's own sentence, and a criterion whose
 * text is stale is classified by the stale text: correcting the criterion is the fix, not teaching the tool an exception.
 */
class TheBlockedListIsWhatItsToolProducesTest extends TestCase
{
    private const LIST = 'WHAT-WAITS-ON-SOMEONE-ELSE.md';

    private const TOOL = 'docs/gcc/tools/build_blocked_list.php';

    use WalksTheDocsHub;

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    public function test_the_list_is_what_its_tool_produces(): void
    {
        $command = sprintf(
            '%s %s --check 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($this->repositoryRoot() . '/' . self::TOOL),
        );

        exec($command, $output, $status);

        $this->assertSame(
            0,
            $status,
            "the committed list is not what the generator produces, so it has drifted from the criteria it is made of. THIS IS THE GUARD "
            . "DOING ITS JOB: a criterion moved in an axis file. The fix is ONE COMMAND:\n  php " . self::TOOL . "\n"
            . implode("\n", $output),
        );
    }

    public function test_every_criterion_the_list_offers_as_code_is_still_open(): void
    {
        $states = $this->criterionStates();

        foreach ($this->closableByCode() as $id => $needs) {
            $this->assertArrayHasKey(
                $id,
                $states,
                "the list offers `{$id}` as work a session can do, and no criterion is at that line at all. A criterion was inserted above "
                . 'it in its axis file and the id has drifted. Read the axis file, find the criterion this entry was written for, and '
                . 'correct the id in ' . self::TOOL,
            );

            $this->assertNotSame(
                'MET',
                $states[$id],
                "the list offers `{$id}` as work a session can do -- \"{$needs}\" -- and that criterion is now MET. Remove the entry from "
                . 'CLOSABLE_BY_CODE in ' . self::TOOL . ' rather than leaving the list offering work that is finished',
            );
        }
    }

    /**
     * A table with nothing in it would pass the case above vacuously, so an empty one has to be DECLARED empty.
     *
     * This case used to require the table to hold something, and on 2026-12-16 a reading emptied it honestly: of the criteria whose own
     * text names no blocker, none was left that a session could close by writing code. Its own failure message said what to do then --
     * "say so in the tool rather than emptying the table" -- so the tool now carries `NOTHING_LEFT_TO_CLOSE_BY_CODE`, the day of that
     * reading, and this requires the declaration and the table to agree. A table emptied by accident, or by an id drifting out of the
     * axis file, still fails here; one emptied by a reading passes with a date a reader can check.
     */
    public function test_an_empty_table_is_declared_and_not_an_accident(): void
    {
        $table = $this->closableByCode();
        $emptiedOn = $this->emptiedOn();

        if ($table === []) {
            $this->assertMatchesRegularExpression(
                '/^\d{4}-\d{2}-\d{2}$/',
                $emptiedOn,
                'CLOSABLE_BY_CODE is empty and nothing says a reading emptied it, so the case above proves nothing. Set '
                . 'NOTHING_LEFT_TO_CLOSE_BY_CODE in ' . self::TOOL . " to the day of the reading, or put the entry back.",
            );

            return;
        }

        $this->assertSame(
            '',
            $emptiedOn,
            'the tool declares the day a reading emptied CLOSABLE_BY_CODE and the table has entries in it, so one of the two is stale.',
        );
    }

    /**
     * Every reading in `READ_RATHER_THAN_MATCHED` is still a reading, still true of the criterion, and still one the patterns do not make.
     *
     * The third of those is the one that keeps the table from growing without limit: the entries exist because the patterns get a row
     * wrong, so an entry whose pattern class has come to agree with the reading is no longer doing anything and has to go. The tool works
     * the pattern class out itself and prints it, so this guard and the tool cannot hold different patterns.
     */
    public function test_every_class_that_was_read_rather_than_matched_is_still_a_reading_the_patterns_do_not_make(): void
    {
        $states = $this->criterionStates();
        $lines = $this->criterionLines();
        $classes = $this->classesTheListHas();
        $table = $this->readRatherThanMatched();

        $this->assertNotSame([], $table, 'the tool printed no readings at all, so every case below would pass vacuously');

        foreach ($table as $id => $entry) {
            $this->assertArrayHasKey(
                $id,
                $states,
                "a class was read for `{$id}` and no criterion is at that line at all. A criterion was inserted above it in its axis file "
                . 'and the id has drifted. Read the axis file, find the criterion the reading was written for, and correct the id in '
                . self::TOOL,
            );

            $this->assertNotSame(
                'MET',
                $states[$id],
                "a class was read for `{$id}` and that criterion is now MET, so the blocked list does not carry it at all. Remove the entry "
                . 'from READ_RATHER_THAN_MATCHED in ' . self::TOOL,
            );

            $this->assertStringContainsString(
                $entry['sentence'],
                $lines[$id],
                "the reading for `{$id}` quotes a sentence that criterion no longer carries, so the evidence for filing it under "
                . "\"{$entry['read']}\" is gone. Read the criterion again: either the quote needs correcting to what it now says, or the "
                . 'whole entry does',
            );

            $this->assertContains(
                $entry['read'],
                $classes,
                "the reading for `{$id}` files it under \"{$entry['read']}\", which is not a class the list has. The class names in "
                . self::TOOL . ' must be spelled exactly as CLASSES and UNCLASSIFIED spell them',
            );

            $this->assertNotSame(
                $entry['read'],
                $entry['pattern_class'],
                "the reading for `{$id}` files it under \"{$entry['read']}\" and the patterns now reach the same answer on their own, so "
                . 'the entry does nothing. Remove it from READ_RATHER_THAN_MATCHED in ' . self::TOOL . ': the table exists for the rows the '
                . 'patterns get wrong, and an entry that agrees with them only hides how many that is',
            );
        }
    }

    /**
     * The fifth thing: a row noted as ALSO waiting on a decision stops saying so, or the list moves it into the owner class itself.
     *
     * The note exists so the consolidated owner-decision report can find the criteria that hang off a decision but are filed elsewhere,
     * and it is only worth anything while each row still says, in its own words, that a decision comes first. Two ways it rots: the row is
     * rewritten and the quoted sentence goes, or the row is reclassified into `a decision that is the owner's`, after which the note adds
     * nothing because the list already says it.
     */
    public function test_every_row_that_also_waits_on_a_decision_still_says_so_in_its_own_words(): void
    {
        $states = $this->criterionStates();
        $lines = $this->criterionLines();
        $table = $this->alsoWaitsOnADecision();

        $this->assertNotSame([], $table, 'the tool printed no such rows at all, so every case below would pass vacuously');

        foreach ($table as $id => $entry) {
            $this->assertArrayHasKey(
                $id,
                $states,
                "`{$id}` is noted as also waiting on a decision and no criterion is at that line at all. The id has drifted: read the axis "
                . 'file, find the criterion the note was written for, and correct the id in ' . self::TOOL,
            );

            $this->assertNotSame(
                'MET',
                $states[$id],
                "`{$id}` is noted as also waiting on a decision and that criterion is now MET, so the blocked list does not carry it. "
                . 'Remove the entry from ALSO_WAITS_ON_AN_OWNER_DECISION in ' . self::TOOL,
            );

            $this->assertStringContainsString(
                $entry['sentence'],
                $lines[$id],
                "the note on `{$id}` quotes a sentence that criterion no longer carries, so the evidence that a decision comes first is "
                . 'gone. Read the criterion again: either the quote needs correcting to what it now says, or the whole entry does',
            );

            $this->assertNotSame(
                "a decision that is the owner's",
                $entry['class'],
                "`{$id}` is now filed under the owner class itself, so the note repeats what the list already says. Remove the entry from "
                . 'ALSO_WAITS_ON_AN_OWNER_DECISION in ' . self::TOOL,
            );
        }
    }

    public function test_the_list_is_reached_by_following_links_from_the_hub(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(
            self::LIST,
            $reached,
            'nothing a reader opens leads to ' . self::LIST . ', so the one list of what waits on somebody is not where it is read. '
            . 'Reached from the hub: ' . implode(', ', array_keys($reached)),
        );
    }

    /**
     * Every criterion of the tracker, as `<axis letter>:<line>` => its state.
     *
     * @return array<string, string>
     */
    private function criterionStates(): array
    {
        $states = [];

        foreach (glob($this->repositoryRoot() . '/docs/gcc/tracker/axis-*.md') ?: [] as $file) {
            preg_match('/axis-([a-m])-/', basename($file), $axis);

            foreach (file($file) ?: [] as $index => $line) {
                if (preg_match('/^\s*- \[(MET|CODED|MISSING)\]/', $line, $found)) {
                    $states[$axis[1] . ':' . ($index + 1)] = $found[1];
                }
            }
        }

        return $states;
    }

    /**
     * Every criterion that is not MET, as `axis:line` => its whole line, for checking that a quoted sentence is still in it.
     *
     * @return array<string, string>
     */
    private function criterionLines(): array
    {
        $lines = [];

        foreach (glob($this->repositoryRoot() . '/docs/gcc/tracker/axis-*.md') ?: [] as $file) {
            preg_match('/axis-([a-m])-/', basename($file), $axis);

            foreach (file($file) ?: [] as $index => $line) {
                $lines[$axis[1] . ':' . ($index + 1)] = $line;
            }
        }

        return $lines;
    }

    /**
     * The class names the generated list actually prints, read off its own summary table.
     *
     * Taken from the list rather than from the tool's source for one reason: a reading that names a class the list does not have would
     * file a criterion into a heading nobody can find, and reading the list is the only way to notice that.
     *
     * @return list<string>
     */
    private function classesTheListHas(): array
    {
        $list = (string) file_get_contents($this->repositoryRoot() . '/docs/gcc/' . self::LIST);

        preg_match_all('/^\| ([^|*]+) \| \d+ \|$/m', $list, $found);

        return array_map(trim(...), $found[1]);
    }

    /**
     * The readings, asked of the tool for the same reason as the table below, and carrying the class the patterns alone reach.
     *
     * @return array<string, array{read: string, sentence: string, pattern_class: string|null}>
     */
    private function readRatherThanMatched(): array
    {
        $command = sprintf(
            '%s %s --read-rather-than-matched 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($this->repositoryRoot() . '/' . self::TOOL),
        );

        exec($command, $output, $status);

        $this->assertSame(0, $status, 'the tool would not print its readings: ' . implode("\n", $output));

        $table = json_decode(implode("\n", $output), associative: true);

        $this->assertIsArray($table, 'the tool did not print its readings as JSON: ' . implode("\n", $output));

        return $table;
    }

    /**
     * The rows whose class is right and whose first dependency is a decision, asked of the tool, each with the class it is filed under.
     *
     * @return array<string, array{sentence: string, class: string|null}>
     */
    private function alsoWaitsOnADecision(): array
    {
        $command = sprintf(
            '%s %s --also-waits-on-an-owner-decision 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($this->repositoryRoot() . '/' . self::TOOL),
        );

        exec($command, $output, $status);

        $this->assertSame(0, $status, 'the tool would not print those rows: ' . implode("\n", $output));

        $table = json_decode(implode("\n", $output), associative: true);

        $this->assertIsArray($table, 'the tool did not print those rows as JSON: ' . implode("\n", $output));

        return $table;
    }

    /**
     * The tool's own hand-held table, asked of the tool rather than parsed out of its source, so the two cannot disagree.
     *
     * A first version of this read the constant with a regular expression over the file's text and silently matched 5 of the 7 entries --
     * it required single quotes, and two values carry an apostrophe. A guard that reads less than it thinks it does is the failure this
     * whole file exists to prevent, so the tool prints the table itself.
     *
     * @return array<string, string>
     */
    /** The day a reading emptied the table, as the tool declares it; empty while the table still has entries. */
    private function emptiedOn(): string
    {
        $command = sprintf(
            '%s %s --emptied-on 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($this->repositoryRoot() . '/' . self::TOOL),
        );

        exec($command, $output, $status);

        $this->assertSame(0, $status, 'the tool would not print its declaration: ' . implode("\n", $output));

        return trim(implode("\n", $output));
    }

    private function closableByCode(): array
    {
        $command = sprintf(
            '%s %s --closable-by-code 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($this->repositoryRoot() . '/' . self::TOOL),
        );

        exec($command, $output, $status);

        $this->assertSame(0, $status, 'the tool would not print its table: ' . implode("\n", $output));

        $table = json_decode(implode("\n", $output), associative: true);

        $this->assertIsArray($table, 'the tool did not print its table as JSON: ' . implode("\n", $output));

        return $table;
    }
}
