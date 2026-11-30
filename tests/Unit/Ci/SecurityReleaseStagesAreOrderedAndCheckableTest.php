<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The security release ships in five stages, and two things about them were written down and checked by nobody (M1-12).
 *
 * **The order.** Four of the pull requests in the plan are only safe in one order, and the reason is not a style preference: alone, #51
 * makes the seller API v2 product list show the product whose id equals the seller's own id -- with its unapproved reviews -- to that
 * seller, and #52 is what makes that impossible. The same holds for #68, and #65 is the one that must precede the three permission changes
 * stacked on it, and #63 the upload fix #69 is cut from. The plan's stage table carries that order as prose in the "Why here" column; a
 * person reordering a row, or moving a pull request to a tidier stage, breaks a rule nothing enforced. This asserts the order the table
 * actually expresses -- stage by stage, and within a stage the order of its commits -- against the dependencies, by number.
 *
 * **What to check after each stage.** A release step with no read-only check is a release step somebody has to guess about at two in the
 * morning. Every stage has a smoke-test block; four of the six also say what the log may and may not show afterwards, and the two that do
 * not are declared here with the reason rather than left to be noticed.
 *
 * It reads one document and no database, so it sits with the other guards in tests/Unit/Ci (a new test directory has to be declared in two
 * CI guards, and this does not need one).
 */
class SecurityReleaseStagesAreOrderedAndCheckableTest extends TestCase
{
    private const PLAN = 'docs/gcc/SECURITY_RELEASE_PLAN.md';

    /**
     * What must ship before what, and why, from the plan's own "Why here" column.
     *
     * @var array<string, array{before: list<string>, because: string}>
     */
    private const MUST_SHIP_BEFORE = [
        '52' => [
            'before' => ['51', '68'],
            'because' => '#51 alone makes the seller API v2 product list show the product whose id equals the seller\'s own id, with its unapproved reviews, to that seller; #68 is stacked on #52',
        ],
        '65' => [
            'before' => ['67', '70', '73'],
            'because' => 'the three permission changes are stacked on #65',
        ],
        '63' => [
            'before' => ['69'],
            'because' => '#69 is stacked on #63',
        ],
    ];

    /** The stages whose section says nothing about the log, and why that is a decision rather than an omission. */
    private const NO_LOG_EXPECTATION = [
        0 => 'its smoke test IS a reading of the log -- "no line may carry the code, the phone number or the message text" -- so a separate "expected in the log" block would say the same thing twice',
        5 => 'it changes which public pages answer and runs no new code path: the check is two curl calls on an unpublished page and a draft post, and nothing it does is expected to reach the log at all',
    ];

    private function plan(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . self::PLAN);
    }

    /**
     * The pull requests of the stage table, in the order the release ships them: by stage, and inside a stage by the order of its commits.
     *
     * @return list<string>
     */
    private function pullRequestsInShippingOrder(): array
    {
        $byStage = [];

        foreach (preg_split('/\R/', $this->plan()) ?: [] as $line) {
            if (preg_match('/^\|\s*\*\*(\d)\.[^|]*\*\*\s*\|([^|]*)\|/', $line, $row) !== 1) {
                continue;
            }

            preg_match_all('/#(\d+)/', $row[2], $found);
            $byStage[(int) $row[1]] = $found[1];
        }

        $this->assertNotEmpty($byStage, 'no stage row was read out of ' . self::PLAN . ', so everything below means nothing');
        ksort($byStage);

        return array_merge(...array_values($byStage));
    }

    public function test_the_stage_order_respects_the_dependencies(): void
    {
        $order = $this->pullRequestsInShippingOrder();
        $wrong = [];

        foreach (self::MUST_SHIP_BEFORE as $number => $rule) {
            // PHP turns a numeric-string array key into an int, and the table is read as strings.
            $first = (string) $number;
            $firstAt = array_search($first, $order, true);

            if ($firstAt === false) {
                $wrong[] = '#' . $first . ' is in no stage of the table, and ' . count($rule['before']) . ' pull requests depend on it';

                continue;
            }

            foreach ($rule['before'] as $later) {
                $laterAt = array_search($later, $order, true);

                if ($laterAt === false) {
                    $wrong[] = '#' . $later . ' is in no stage of the table, although the plan ships it after #' . $first;

                    continue;
                }

                if ($laterAt < $firstAt) {
                    $wrong[] = '#' . $later . ' now ships BEFORE #' . $first . ': ' . $rule['because'];
                }
            }
        }

        $this->assertSame(
            [],
            $wrong,
            "The stage table no longer ships these in an order that is safe:\n  " . implode("\n  ", $wrong)
            . "\n\nThe order is stage by stage, and inside a stage the order of its commits.",
        );
    }

    /** Each pull request of a dependency is in exactly one stage: two copies, or none, and the order above means nothing. */
    public function test_every_pull_request_a_dependency_names_is_in_exactly_one_stage(): void
    {
        $order = $this->pullRequestsInShippingOrder();
        $counted = array_count_values($order);
        $wrong = [];

        foreach (self::MUST_SHIP_BEFORE as $number => $rule) {
            foreach ([(string) $number, ...$rule["before"]] as $pullRequest) {
                if (($counted[$pullRequest] ?? 0) !== 1) {
                    $wrong[] = '#' . $pullRequest . ' appears ' . ($counted[$pullRequest] ?? 0) . ' times in the stage table';
                }
            }
        }

        $this->assertSame([], $wrong, "A dependency can only be read if each of its pull requests is in one place:\n  " . implode("\n  ", $wrong));
    }

    public function test_every_stage_lists_read_only_smoke_tests(): void
    {
        $missing = [];

        foreach ($this->stageSections() as $stage => $section) {
            if (!str_contains($section, '**Smoke tests')) {
                $missing[] = 'stage ' . $stage . ' lists no smoke test, so there is nothing to read after it is applied';
            }
        }

        $this->assertSame([], $missing, implode("\n  ", $missing));
    }

    public function test_every_stage_says_what_the_log_may_show_or_is_declared_as_one_that_cannot(): void
    {
        $missing = [];

        foreach ($this->stageSections() as $stage => $section) {
            $saysSomething = str_contains($section, '**Expected in the log') || str_contains($section, 'storage/logs/laravel.log');

            if (!$saysSomething && !isset(self::NO_LOG_EXPECTATION[$stage])) {
                $missing[] = 'stage ' . $stage . ' says nothing about the log and is not declared as a stage that cannot';
            }

            if ($saysSomething && isset(self::NO_LOG_EXPECTATION[$stage]) && !str_contains($section, 'no line may carry')) {
                $missing[] = 'stage ' . $stage . ' is declared as saying nothing about the log, and now does: take the declaration off';
            }
        }

        $this->assertSame([], $missing, implode("\n  ", $missing));
    }

    /** @return array<int, string> the text of each stage's own section, by stage number */
    private function stageSections(): array
    {
        $sections = [];
        $current = null;

        foreach (preg_split('/\R/', $this->plan()) ?: [] as $line) {
            if (preg_match('/^### Stage (\d)\./', $line, $found) === 1) {
                $current = (int) $found[1];
                $sections[$current] = '';

                continue;
            }

            if (preg_match('/^## /', $line) === 1) {
                $current = null;

                continue;
            }

            if ($current !== null) {
                $sections[$current] .= $line . "\n";
            }
        }

        $this->assertSame([0, 1, 2, 3, 4, 5], array_keys($sections), 'the plan no longer has one section per stage 0 to 5');

        return $sections;
    }
}
