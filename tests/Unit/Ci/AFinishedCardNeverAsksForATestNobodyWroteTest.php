<?php

namespace Tests\Unit\Ci;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * A card whose work is finished does not ask, as its NEXT TASK, for a test nobody ever wrote.
 *
 * {@see EveryTestACriterionNamesIsInTheTreeTest} reads acceptance criteria only, and says why in its own docblock: of the 82 test
 * names the trackers use that resolve to no file, 77 are proposals in a card's `(10) Next coding task`, where naming a test that does
 * not exist is the POINT. Firing on all of them would bury the real faults in eighty non-faults.
 *
 * That reasoning holds for a card with work left. It does not hold for a card that is finished. Measured 2026-12-09 over the thirteen
 * axis files: **15 cards whose own State line says MERGED, INTEGRATED AND TESTED, COMPLETE IN CODE or CODED, and every one of whose
 * acceptance criteria is MET, still open their `(10) Next coding task` with "add tests/.../<Something>Test" for a class that is in no
 * file** -- A1-01, A1-07, A2-03, A2-11, C-06, C-07, C-09, C-18, D1-08, F-01, F-14, G-01, G-04, H1-12 and I1-07. Each of those cards
 * was proved by tests it does name, under other names, in its own section (7).
 *
 * A proposal on a finished card is not a proposal. It is an instruction to the next session to write something the programme decided
 * it did not need, on a branch that is usually named in the same sentence and no longer exists -- and this programme's sessions read
 * `(10)` to choose what to do next. So the rule here is narrow by the same logic that made the sibling narrow: only finished cards,
 * and a line that says SUPERSEDED and names what did the job instead is accepted, because that is the card answering the question.
 *
 * ## What this does NOT check
 *
 * Whether the test that superseded the plan proves what the plan would have proved. A person reads that. Nor anything about the two
 * Flutter repositories, whose tests are `*_test.dart` and which a backend job cannot open.
 */
class AFinishedCardNeverAsksForATestNobodyWroteTest extends TestCase
{
    private const TRACKER = 'docs/gcc/tracker';

    /** The State words that mean the work of the card is done. Read from the trackers, which use these and no other finished form. */
    private const FINISHED = ['MERGED', 'INTEGRATED AND TESTED', 'COMPLETE IN CODE', 'CODED'];

    /** How many finished cards carried a `(10)` entry when this was written, so a changed heading cannot empty the scan in silence. */
    private const FINISHED_CARDS_WITH_A_NEXT_TASK = 49;

    /** The short name of this class, which the corrected lines all cite and which therefore proves nothing about them. */
    private const OWN_NAME = 'AFinishedCardNeverAsksForATestNobodyWroteTest';

    public function test_a_finished_cards_next_task_names_no_test_that_is_in_no_file(): void
    {
        $faults = [];

        foreach ($this->finishedCardsWithANextTask() as $card) {
            if (str_contains($card['task'], 'SUPERSEDED')) {
                continue;
            }

            foreach ($this->classesNamedIn($card['task']) as $class) {
                if (!isset($this->classesInTheTree()[$class])) {
                    $faults[] = "{$card['where']} ({$card['id']}, {$card['state']}) asks for {$class}, which is no file under tests/";
                }
            }
        }

        $this->assertSame(
            [],
            $faults,
            "These cards say their work is finished and still ask, as the next task, for a test class nobody wrote. Say on the line that\n"
            . "the plan is SUPERSEDED and name the test that did the job instead -- the card's own section (7) usually holds it -- or, if\n"
            . "the work really is outstanding, the State line is what is wrong:\n  "
            . implode("\n  ", $faults),
        );
    }

    /** A note that supersedes a plan has to name something a reader can open, or it has only changed the subject. */
    public function test_a_superseded_plan_names_a_test_that_is_in_the_tree(): void
    {
        $faults = [];

        foreach ($this->finishedCardsWithANextTask() as $card) {
            if (!str_contains($card['task'], 'SUPERSEDED')) {
                continue;
            }

            // This guard's OWN name is on every line it asked to be corrected, so it does not count as the test that did the job:
            // without this the case could never fail, which a mutation showed before it was written.
            $named = array_filter(
                $this->classesNamedIn($card['task']),
                fn (string $class): bool => $class !== self::OWN_NAME && isset($this->classesInTheTree()[$class]),
            );

            if ($named === []) {
                $faults[] = "{$card['where']} ({$card['id']}) says its plan is superseded and names no test that is in the tree";
            }
        }

        $this->assertSame([], $faults, implode("\n  ", $faults));
    }

    /** The scan has to be reading the trackers it describes: a renamed State line or a changed bullet would otherwise empty it. */
    public function test_the_scan_reads_the_finished_cards_it_describes(): void
    {
        $read = $this->finishedCardsWithANextTask();

        $this->assertGreaterThanOrEqual(
            self::FINISHED_CARDS_WITH_A_NEXT_TASK,
            count($read),
            'fewer finished cards with a next task are read than were there when this was written: the State line or the bullet moved',
        );

        $superseded = array_filter($read, static fn (array $card): bool => str_contains($card['task'], 'SUPERSEDED'));

        $this->assertGreaterThanOrEqual(
            15,
            count($superseded),
            'the fifteen plans this guard was written for no longer say they are superseded',
        );
    }

    /**
     * @return list<array{where: string, id: string, state: string, task: string}>
     */
    private function finishedCardsWithANextTask(): array
    {
        $cards = [];

        foreach ($this->trackerFiles() as $file) {
            $lines = explode("\n", (string) file_get_contents($file));
            $id = $state = null;
            $taskLine = $taskNumber = null;

            $close = function () use (&$cards, &$id, &$state, &$taskLine, &$taskNumber, $file): void {
                $finished = $state !== null && $this->isFinished($state);

                if ($id !== null && $finished && $taskLine !== null) {
                    $cards[] = [
                        'where' => basename($file) . ':' . $taskNumber,
                        'id' => $id,
                        'state' => $state,
                        'task' => $taskLine,
                    ];
                }

                $id = $state = $taskLine = $taskNumber = null;
            };

            foreach ($lines as $index => $line) {
                if (str_starts_with($line, '#### ')) {
                    $close();
                    $id = trim(explode('.', substr($line, 5))[0]);

                    continue;
                }

                if ($id === null) {
                    continue;
                }

                if ($state === null && preg_match('/\*\*State:\s*([^*|]+)/', $line, $found) === 1) {
                    $state = trim($found[1]);
                }

                if ($taskLine === null && str_starts_with(ltrim($line), '- **(10)')) {
                    $taskLine = $line;
                    $taskNumber = $index + 1;
                }
            }

            $close();
        }

        return $cards;
    }

    private function isFinished(string $state): bool
    {
        foreach (self::FINISHED as $word) {
            if (str_starts_with($state, $word)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function classesNamedIn(string $line): array
    {
        preg_match_all('/\b([A-Z][A-Za-z0-9]*Test)\b/', $line, $found);

        return array_values(array_unique($found[1]));
    }

    /** @return array<string, string> class => the file that declares it */
    private function classesInTheTree(): array
    {
        static $classes = null;

        if ($classes !== null) {
            return $classes;
        }

        $classes = [];
        /** @var iterable<SplFileInfo> $iterator */
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root() . '/tests', FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $entry) {
            if (!$entry->isFile() || !str_ends_with($entry->getFilename(), '.php')) {
                continue;
            }

            $source = (string) file_get_contents($entry->getPathname());

            if (preg_match('/^(?:final\s+|abstract\s+)*class\s+(\w+)/m', $source, $found) === 1) {
                $classes[$found[1]] = $entry->getPathname();
            }
        }

        return $classes;
    }

    /** @return list<string> */
    private function trackerFiles(): array
    {
        $files = glob($this->root() . '/' . self::TRACKER . '/axis-*.md') ?: [];
        sort($files);

        return $files;
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
