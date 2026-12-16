<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\WalksTheDocsHub;

/**
 * `docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md` is the owner's short answer to "what is left that a session cannot do" -- every criterion of the
 * tracker that is not MET, filed by what its own text says it waits on. Asked for in the round-23 instruction, point 8.
 *
 * Three things can go wrong with such a list, and this guards each:
 *
 *  - **It goes stale.** A criterion raised to MET, or a new one written, changes what the list should say and nothing would notice. So the
 *    list is GENERATED and this runs the generator in `--check` mode. The project has been bitten by exactly this twice:
 *    `AFTER-THE-MERGE-WHAT-IS-ACTIONABLE.md` was written against 130 CODED and 89 MISSING and three merges later described a world that no
 *    longer existed, and its own re-measurement went stale in turn.
 *  - **Its one hand-held table rots.** `CLOSABLE_BY_CODE` names the criteria a reading found actionable; if one is raised to MET the table
 *    would keep offering it as work. So every entry must still name a criterion that is CODED or MISSING.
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
