<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\WorksInAThrowawayRepository;
use Tests\Support\WritesAReviewRegister;

/**
 * Everything that goes into `main` has a row in the register of the reviews: the head, the reviews it touches and whether they were open
 * on that day (M1-13).
 *
 * A gate nobody opened leaves no trace by itself. The register went on saying that no review had been requested while the work of all six
 * went into `main`, and no reader of it could have told. `docs/gcc/tools/build_review_merge_table.php` reads the rows off the history and
 * its `--check` is red when one is missing or says something else, so the record cannot stop at the day it was first written.
 *
 * What is asked for is what a branch can know: the steps of `main` its own history holds. A merge cannot carry its own row, and a branch
 * that has not taken a merge in is not made red by it.
 *
 * Every case drives the real tool over real git in a throwaway repository, because which commits are steps of `main`, which head went in
 * with each and what it changed are the whole of what the tool has to get right. The clones CI makes for the tests are one commit deep;
 * the job `review-gates-touched` clones the history and runs `--check` on this repository's own register.
 */
class EveryMergeIntoMainHasItsRowInTheReviewRegisterTest extends TestCase
{
    use WorksInAThrowawayRepository;
    use WritesAReviewRegister;

    private const TOOL = __DIR__ . '/../../../docs/gcc/tools/build_review_merge_table.php';

    private const MARKS = "\n## What went into main\n\n<!-- merge table: written by docs/gcc/tools/build_review_merge_table.php -->\n"
        . "<!-- end of the merge table -->\n";

    private const SELLER_FILE = 'app/Http/Controllers/RestAPI/v3/seller/ProductController.php';

    private const LIST_OF_PULL_REQUESTS = 'docs/gcc/tools/tracker-generator/data/lavkoo-pulls.json';

    private const TAX_FILE = 'app/Services/Tax/Rate.php';

    /** The commit the table starts after. */
    private string $since;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startARepository();
        $this->since = $this->commit([...$this->registerNaming(tail: self::MARKS), ...$this->sixEmptyPacks()], 'the register', '2026-11-12');
    }

    protected function tearDown(): void
    {
        $this->removeTheRepository();
        parent::tearDown();
    }

    public function test_a_merge_without_a_row_is_found_by_the_next_branch_and_the_tool_writes_it(): void
    {
        [$merge, $head] = $this->mergeASellersChange();
        $this->nextBranch();
        $row = '| 2026-11-23 | `' . substr($merge, 0, 8) . '` | `' . substr($head, 0, 8) . '` | PR 7 | R1 | merged with the gate open |';

        $missing = $this->tool('--check');
        $this->assertSame(1, $missing->getExitCode(), $missing->getOutput() . $missing->getErrorOutput());
        $this->assertStringContainsString($row, $missing->getOutput(), 'the row that is missing is not named');
        $this->assertStringContainsString('php docs/gcc/tools/build_review_merge_table.php', $missing->getOutput(), 'nor what writes it');
        $this->assertStringNotContainsString($row, $this->register(), '--check wrote into the document');

        $this->assertSame(0, $this->tool()->getExitCode());
        $this->assertStringContainsString($row, $this->register());
        $this->assertStringContainsString('1 steps of `main`. 1 of them touch a review (R1 1, R2 0', $this->register());
        $this->assertSame(0, $this->tool('--check')->getExitCode());
    }

    public function test_a_merge_is_not_asked_for_its_own_row_and_a_branch_not_for_a_merge_it_does_not_hold(): void
    {
        $this->git('branch', 'cut-before-the-merge');
        $this->mergeASellersChange();
        $this->assertSame(0, $this->tool()->getExitCode());

        $this->assertStringNotContainsString('PR 7', $this->register(), 'a merge cannot carry its own row: it would have to hold its own name');
        $this->assertSame(0, $this->tool('--check')->getExitCode());

        $this->git('checkout', '-q', '-f', 'cut-before-the-merge');
        $this->commit(['README.md' => "older\n"], 'work that has not taken the merge in');
        $this->assertSame(0, $this->tool()->getExitCode());
        $this->assertStringNotContainsString('PR 7', $this->register());
    }

    public function test_a_squashed_pull_request_and_a_push_onto_main_have_their_rows_too(): void
    {
        $squash = $this->commit([self::TAX_FILE => "<?php\n"], 'feat(tax): a rate (#8)', '2026-12-06');
        $push = $this->commit([self::SELLER_FILE => "<?php\n"], 'fix: straight onto main', '2026-12-07');
        $quiet = $this->commit(['README.md' => "words\n"], 'docs: nothing a review reads', '2026-12-08');
        $this->nextBranch();

        $rows = $this->rowsWritten();

        $this->assertSame([
            ['2026-12-06', $this->short($squash), 'not known here', 'PR 8, squashed', 'R6',
                'merged, and no reading can be looked for without its head'],
            ['2026-12-07', $this->short($push), $this->short($push), 'a push', 'R1', 'pushed with the gate open'],
            ['2026-12-08', $this->short($quiet), $this->short($quiet), 'a push', 'none', 'no review reads it'],
        ], $rows);
    }

    public function test_a_squashed_pull_request_is_named_with_the_head_that_github_gave_it(): void
    {
        $head = str_repeat('ab12', 10);
        $this->commit([
            self::LIST_OF_PULL_REQUESTS => $this->pulls([8 => $head]),
            self::TAX_FILE => "<?php\n",
        ], 'feat(tax): a rate (#8)', '2026-12-06');
        $this->nextBranch();

        $this->assertSame($this->short($head), $this->rowsWritten()[0][2], 'the commit on main is not the head a reviewer would have read');
    }

    public function test_a_head_nobody_knows_is_said_and_not_replaced_by_the_commit_on_main(): void
    {
        // GitHub's list was written while the pull request was open, and its head went on moving.
        $squash = $this->commit([
            self::LIST_OF_PULL_REQUESTS => $this->pulls([8 => str_repeat('ab12', 10)], merged: false),
            self::TAX_FILE => "<?php\n",
        ], 'feat(tax): a rate (#8)', '2026-12-06');
        $this->nextBranch();
        $this->writeOutcomes(['R6' => $this->outcome(reviewer: 'A. Reader', head: $squash, day: '2026-12-05')]);
        $row = '| not known here | PR 8, squashed | R6 | merged, and no reading can be looked for without its head |';

        $this->assertSame(0, $this->tool()->getExitCode());
        $this->assertStringContainsString($row, $this->register(), 'the head in an open pull request\'s row is not the head that went in');

        file_put_contents("{$this->repository}/" . self::LIST_OF_PULL_REQUESTS, '[]');
        $this->assertSame(0, $this->tool()->getExitCode());
        $this->assertStringContainsString($row, $this->register(), 'a commit no reviewer could have read stands where the head belongs');
        $this->assertStringContainsString('1 of those went in with a gate open', $this->register());
    }

    public function test_the_list_of_another_repository_names_its_pull_requests(): void
    {
        $this->git('checkout', '-q', '-b', 'the-work');
        $head = $this->commit([self::TAX_FILE => "<?php\n"], 'the change', '2026-12-06');
        $this->git('checkout', '-q', 'main');
        $this->dated('2026-12-06', 'merge', '-q', '--no-ff', '-m', 'Merge branch \'the-work\'', 'the-work');
        $list = "{$this->repository}/pulls-of-an-app.json";
        file_put_contents($list, $this->pulls([21 => $head]));

        $withoutAList = $this->tool('--print', "--history={$this->repository}")->getOutput();
        $withItsList = $this->tool('--print', "--history={$this->repository}", "--pulls={$list}")->getOutput();

        $this->assertStringContainsString('` | a branch | R6 |', $withoutAList);
        $this->assertStringContainsString('` | PR 21 | R6 |', $withItsList);
    }

    public function test_a_line_pushed_with_main_merged_into_it_adds_its_row_and_takes_none_of_the_others_away(): void
    {
        [$merge, $head] = $this->mergeASellersChange();
        $this->nextBranch();
        $this->assertCount(1, $this->rowsWritten());

        // Git's first parent of the merge that is pushed here is the line that was pushed, and not main as it was.
        $this->git('checkout', '-q', '-b', 'a-line-of-ones-own', $this->since);
        $pushed = $this->commit([self::TAX_FILE => "<?php\n"], 'work of that line', '2026-12-22');
        $sync = $this->dated('2026-12-22', 'merge', '-q', '--no-ff', '-m', 'Merge remote-tracking branch \'origin/main\'', 'main');
        $this->git('branch', '-f', 'main', $sync);
        $this->commit([], 'work that is cut from the new main');

        $this->assertSame(1, $this->tool('--check')->getExitCode());
        $this->assertSame([
            ['2026-11-23', $this->short($merge), $this->short($head), 'PR 7', 'R1', 'merged with the gate open'],
            ['2026-12-22', $this->short($sync), $this->short($pushed), 'a branch', 'R6', 'merged with the gate open'],
        ], $this->rowsWritten());
        $this->assertSame(0, $this->tool('--check')->getExitCode(), 'the row that was just written is not the one the next run gives');
    }

    public function test_a_head_a_pack_is_about_is_read_by_that_review_even_when_main_already_held_its_work(): void
    {
        // The morning of 23 November: one branch carries the work of many, and the heads the packs name are merged behind it, changing nothing.
        $this->git('checkout', '-q', '-b', 'the-work');
        $work = [self::TAX_FILE => "<?php\n"];
        $named = $this->commit($work, 'the head the pack names', '2026-11-22');
        $this->git('checkout', '-q', 'main');
        $pack = $this->packSaying(review: 'R2', about: 'It is about `' . $this->short($named) . '`.');
        $this->commit([...$pack, ...$work], 'carried in', '2026-11-23');
        $this->dated('2026-11-23', 'merge', '-q', '--no-ff', '-X', 'ours', '-m', 'merge: work main already carries', 'the-work');
        $this->nextBranch();

        $merged = $this->rowsWritten()[1];

        $this->assertSame($this->short($named), $merged[2]);
        $this->assertSame(['a branch', 'R2, R6', 'merged with the gate open'], array_slice($merged, 3));
    }

    public function test_a_head_merged_behind_the_branch_that_carried_it_is_read_by_the_reviews_of_what_it_had_changed(): void
    {
        $head = $this->carryAHeadInInsideABranch();
        // `git merge` calls such a head up to date and makes no commit, so the merge is written the way those of that morning were.
        $merge = $this->git('commit-tree', 'main^{tree}', '-p', 'main', '-p', $head, '-m', 'Merge pull request #58 from a/branch');
        $this->git('reset', '-q', '--hard', $merge);
        $this->nextBranch();

        [$carrier, $behind] = $this->rowsWritten();

        $this->assertSame(['a branch', 'R1, R6'], array_slice($carrier, 3, 2));
        $this->assertSame([$this->short($head), 'PR 58', 'R1', 'merged with the gate open'], array_slice($behind, 2), 'main held this '
            . 'head before its own merge and no pack names it: what it had changed is everything since it left the line of main');
    }

    public function test_what_a_head_took_from_main_is_not_what_it_changed(): void
    {
        $this->commit([self::SELLER_FILE => "<?php\n"], 'on main before the branch was cut', '2026-12-01');
        $this->git('checkout', '-q', '-b', 'the-work');
        $this->commit([self::TAX_FILE => "<?php\n"], 'the change', '2026-12-02');
        $this->git('checkout', '-q', 'main');
        $this->commit(['routes/rest_api/platform_admin.php' => "<?php\n"], 'on main while it was written', '2026-12-02');
        $this->git('checkout', '-q', 'the-work');
        $this->dated('2026-12-03', 'merge', '-q', '--no-ff', '-m', 'take main in', 'main');
        $this->git('checkout', '-q', 'main');
        $this->dated('2026-12-04', 'merge', '-q', '--no-ff', '-m', 'Merge pull request #9 from a/branch', 'the-work');
        $this->nextBranch();

        $this->assertSame(['PR 9', 'R6', 'merged with the gate open'], array_slice($this->rowsWritten()[2], 3));
    }

    public function test_a_pull_request_that_went_in_inside_another_step_is_named_with_the_step_that_carried_it(): void
    {
        $head = $this->carryAHeadInInsideABranch();
        $carrier = $this->git('rev-parse', 'main');
        $this->git('checkout', '-q', '-b', 'never-merged');
        $elsewhere = $this->commit([self::TAX_FILE => "<?php\n\n// more\n"], 'work main does not hold');
        $this->git('checkout', '-q', 'main');
        $this->commit([self::LIST_OF_PULL_REQUESTS => $this->pulls([58 => $head, 59 => $elsewhere])], 'GitHub\'s list', '2026-11-24');
        $this->nextBranch();

        $this->assertSame(0, $this->tool()->getExitCode());
        $this->assertStringContainsString("| PR 58 | `{$this->short($head)}` | `{$this->short($carrier)}` | 2026-11-23 | merged | R1 | "
            . 'merged with the gate open |', $this->register());
        $this->assertStringContainsString('1 more pull requests went in inside one of these steps. 1 of them touch a review (R1 1, R2 0',
            $this->register());
        $this->assertStringNotContainsString('PR 59', $this->register(), 'main does not hold its head');

        $this->writeRegister(preg_replace('/^\| PR 58 .*\n/m', '', $this->register()));
        $this->assertSame(1, $this->tool('--check')->getExitCode(), 'the row of a pull request inside a step can be taken away');
    }

    public function test_main_is_not_red_for_the_steps_nobody_could_have_written_down(): void
    {
        $this->assertSame(0, $this->tool()->getExitCode());
        [$first] = $this->mergeASellersChange();
        $second = $this->commit([self::TAX_FILE => "<?php\n"], 'feat(tax): merged right behind it (#8)', '2026-11-24');
        $this->commit([], 'and a third step');

        $onMain = $this->tool('--check');
        $this->assertSame(0, $onMain->getExitCode(), $onMain->getOutput() . $onMain->getErrorOutput());
        $this->assertStringContainsString('2 step(s) went in after the last row was written: ' . $this->short($first) . ', ' . $this->short($second),
            $onMain->getOutput(), 'main does not say what the next branch has to write');

        $this->nextBranch();
        $this->assertSame(1, $this->tool('--check')->getExitCode(), 'a branch can write the rows, so it is asked for them');
        $this->assertSame(0, $this->tool()->getExitCode());
        $this->commit([], 'the rows');
        $this->git('branch', '-f', 'main', 'HEAD');

        $this->assertSame(0, $this->tool('--check')->getExitCode());
        $this->writeRegister(str_replace('| R6 |', '| none |', $this->register()));
        $this->assertSame(1, $this->tool('--check')->getExitCode(), 'a row that was written and is wrong is refused on main as well');
    }

    public function test_what_was_settled_in_the_merge_itself_is_read_like_what_it_brought(): void
    {
        $this->git('checkout', '-q', '-b', 'the-work');
        $this->commit([self::TAX_FILE => "<?php\n"], 'the change', '2026-11-23');
        $this->git('checkout', '-q', 'main');
        $this->git('merge', '-q', '--no-ff', '--no-commit', 'the-work');
        $this->commit([self::SELLER_FILE => "<?php\n"], 'Merge pull request #9 from a/branch', '2026-11-23');
        $this->nextBranch();

        $this->assertSame(['PR 9', 'R1, R6', 'merged with the gate open'], array_slice($this->rowsWritten()[0], 3));
    }

    public function test_only_an_approval_of_that_head_on_or_before_the_day_closes_a_gate(): void
    {
        $this->git('checkout', '-q', '-b', 'the-work');
        $head = $this->commit([self::SELLER_FILE => "<?php\n", self::TAX_FILE => "<?php\n"], 'the change', '2026-12-01');
        $this->git('checkout', '-q', 'main');
        $this->dated('2026-12-03', 'merge', '-q', '--no-ff', '-m', 'Merge pull request #9 from a/branch', 'the-work');
        $this->nextBranch();

        $this->writeOutcomes(['R1' => $this->outcome(reviewer: 'A. Reader', head: $this->since, day: '2026-12-02')]);
        $this->assertSame('merged with the gate open', $this->rowsWritten()[0][5], 'the reading of another head was taken for a reading of this one');

        $this->writeOutcomes(['R1' => $this->outcome(reviewer: 'A. Reader', head: $head, day: '2026-12-02')]);
        $this->assertSame('merged with R6 open', $this->rowsWritten()[0][5]);

        $this->writeOutcomes(['R6' => $this->outcome(reviewer: 'B. Reader', head: $head, day: '2026-12-04')]);
        $this->assertSame('merged with R6 open', $this->rowsWritten()[0][5], 'a reading after the merge was taken for one before it');

        $this->writeOutcomes(['R6' => $this->outcome(reviewer: 'B. Reader', head: $head, decision: 'refused', day: '2026-12-03')]);
        $this->assertSame('merged with R6 open', $this->rowsWritten()[0][5]);

        $this->writeOutcomes(['R6' => $this->outcome(reviewer: 'B. Reader', head: $head, day: '2026-12-03')]);
        $this->assertSame('approved before it went in', $this->rowsWritten()[0][5]);
    }

    public function test_a_row_that_says_something_else_than_the_history_is_found(): void
    {
        $this->mergeASellersChange();
        $this->nextBranch();
        $this->tool();

        $changes = ['merged with the gate open' => 'approved before it went in', '| R1 |' => '| none |', '2026-11-23' => '2026-11-24'];
        foreach ($changes as $written => $rewritten) {
            $truth = $this->register();
            $this->assertStringContainsString($written, $truth);
            $this->writeRegister(str_replace($written, $rewritten, $truth));

            $this->assertSame(1, $this->tool('--check')->getExitCode(), "'{$rewritten}' in the place of '{$written}' was not found");
            $this->writeRegister($truth);
        }
    }

    public function test_a_history_or_a_register_it_cannot_read_stops_the_tool(): void
    {
        // The clone holds the commit the table starts after, so nothing but its being shallow says that a part of the history is missing.
        $this->since = $this->commit([self::SELLER_FILE => "<?php\n"], 'a step');
        $this->commit([self::TAX_FILE => "<?php\n"], 'the next one');
        $this->git('clone', '-q', '--depth', '2', 'file://' . $this->repository, $this->repository . '/shallow');
        $shallow = $this->tool('--check', "--history={$this->repository}/shallow");
        $this->assertSame(2, $shallow->getExitCode(), 'a table read off half a history would say that the rest was never merged');
        $this->assertStringContainsString('this is a shallow clone', $shallow->getErrorOutput());

        $this->writeRegister(str_replace('<!-- end of the merge table -->', '', $this->register()));
        $unmarked = $this->tool('--check');
        $this->assertSame(2, $unmarked->getExitCode());
        $this->assertStringContainsString('two marks', $unmarked->getErrorOutput());
    }

    public function test_the_register_of_this_repository_is_held_to_its_history_by_a_job_that_has_it(): void
    {
        $job = Yaml::parseFile(dirname(__DIR__, 3) . '/.github/workflows/ci.yml')['jobs']['review-gates-touched'];
        $steps = array_column($job['steps'], null, 'run');
        $command = 'php docs/gcc/tools/build_review_merge_table.php --check';

        $this->assertArrayHasKey($command, $steps, 'no step compares the register with the history of main');
        $this->assertSame('always()', $steps[$command]['if'], 'a gate that refuses must not hide a merge that has no row');
        $this->assertSame(0, $job['steps'][0]['with']['fetch-depth'], 'the history of main is not in the clone');
    }

    public function test_the_register_holds_the_merges_that_went_in_before_anybody_kept_a_record(): void
    {
        $register = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/gcc/REVIEW_GATES.md');

        $rows = [
            '`ebe35e87` | `05f8d250` | a branch | R1, R2, R4, R5, R6',
            '`2829432e` | `fafa1a2e` | PR 78 | R1, R2, R4, R5, R6',
            '`ca4f68e0` | `bc397906` | a branch | R1, R2, R6',
            '`d6ab662b` | `c101383f` | PR 230 | R1, R5, R6',
            '`1684e835` | `cdb194dc` | PR 232 | R1, R4, R6',
            '`e6d77753` | `40020ae5` | PR 58 | R1',
            'PR 83 | `8ff34109` | `ebe35e87` | 2026-11-23 | merged | R1, R2, R5, R6',
            'PR 71 | `b83a8151` | `ebe35e87` | 2026-11-23 | not merged | R1, R2, R5, R6',
            '`0ef7f9c8` | `30657461` | PR 31, squashed',
            '`2fba4835` | `ca722974` | PR 21 | R3, R5',
            'PR 4 | `716f84d9` | `2fba4835` | 2026-11-23 | merged | R3, R5',
        ];

        foreach ($rows as $row) {
            $this->assertStringContainsString("| {$row}", $register);
        }
        $this->assertStringNotContainsString('approved before it went in |', $register);
        $this->assertStringContainsString('**No reviewer was named on any of these days and no outcome was written', $register);
    }

    public function test_each_pack_says_that_its_work_is_on_main_and_names_a_head_for_every_pull_request_of_its_review(): void
    {
        $documents = dirname(__DIR__, 3) . '/docs/gcc/';
        $row = '/^\| \[(R\d)\]\((reviews\/[\w-]+\.md)\) \|(?:[^|]*\|){2}([^|]*)\|/m';
        $this->assertSame(6, preg_match_all($row, (string) file_get_contents($documents . 'REVIEW_GATES.md'), $rows, PREG_SET_ORDER));

        foreach ($rows as [, $review, $path, $requests]) {
            $pack = (string) file_get_contents($documents . $path);
            $this->assertMatchesRegularExpression('/`main` all the same[:,] (?:it was )?merged with this gate open/', $pack, $review);

            preg_match_all('/\(https:\/\/github\.com\/[\w\/-]+\/pull\/\d+\)/', $requests, $links);
            $this->assertNotEmpty($links[0], "{$review} names no pull request");
            foreach ($links[0] as $link) {
                $named = '/' . preg_quote($link, '/') . '(?: \|)? `[0-9a-f]{8}`/';
                $this->assertMatchesRegularExpression($named, $pack, "{$review}: the pack does not say which head of {$link} it is about");
            }
        }
    }

    /** @return array{0: string, 1: string} the merge of a pull request that review R1 reads, and the head that went in */
    private function mergeASellersChange(): array
    {
        $this->git('checkout', '-q', '-b', 'a-branch');
        $head = $this->commit([self::SELLER_FILE => "<?php\n"], 'the change', '2026-11-23');
        $this->git('checkout', '-q', 'main');

        return [$this->dated('2026-11-23', 'merge', '-q', '--no-ff', '-m', 'Merge pull request #7 from a/branch', 'a-branch'), $head];
    }

    /** One branch carries a seller's change and a tax into main; answers the head of the seller's change, which is a commit of that branch. */
    private function carryAHeadInInsideABranch(): string
    {
        $this->git('checkout', '-q', '-b', 'the-integration');
        $head = $this->commit([self::SELLER_FILE => "<?php\n"], 'the change of one pull request', '2026-11-22');
        $this->commit([self::TAX_FILE => "<?php\n"], 'the change of another', '2026-11-22');
        $this->git('checkout', '-q', 'main');
        $this->dated('2026-11-23', 'merge', '-q', '--no-ff', '-m', 'merge: the integration branch', 'the-integration');

        return $head;
    }

    /** @param array<int, string> $heads number => head */
    private function pulls(array $heads, bool $merged = true): string
    {
        return json_encode(array_map(
            static fn (int $number, string $head): array => ['number' => $number, 'sha' => $head, 'merged' => $merged],
            array_keys($heads),
            $heads,
        ), JSON_THROW_ON_ERROR);
    }

    /** A branch cut from main as it is now, with a commit of its own: the first that can be asked for main's rows. */
    private function nextBranch(): void
    {
        $this->git('checkout', '-q', '-b', 'the-next-branch');
        $this->commit([], 'work that is cut from the new main');
    }

    /** @param array<string, string> $rows review => the rows of its pack */
    private function writeOutcomes(array $rows): void
    {
        foreach ($rows as $review => $written) {
            foreach ($this->packSaying(review: $review, rows: $written) as $path => $contents) {
                file_put_contents("{$this->repository}/{$path}", $contents);
            }
        }
    }

    /** @return list<list<string>> the cells of every row the tool writes */
    private function rowsWritten(): array
    {
        $this->assertSame(0, $this->tool()->getExitCode());
        $row = '/^\| (\d{4}-\d\d-\d\d) \| `(\w+)` \| `?([\w ]+?)`? \| ([^|]+) \| ([^|]+) \| ([^|]+) \|$/m';
        preg_match_all($row, $this->register(), $cells, PREG_SET_ORDER);

        return array_map(static fn (array $row): array => array_slice($row, 1), $cells);
    }

    private function register(): string
    {
        return (string) file_get_contents($this->repository . '/docs/gcc/REVIEW_GATES.md');
    }

    private function writeRegister(string $text): void
    {
        file_put_contents($this->repository . '/docs/gcc/REVIEW_GATES.md', $text);
    }

    private function short(string $commit): string
    {
        return substr($commit, 0, 8);
    }

    private function tool(string ...$arguments): Process
    {
        $run = $this->runInTheRepository(['php', self::TOOL, "--root={$this->repository}", '--main=main', "--since={$this->since}", ...$arguments]);
        $run->run();

        return $run;
    }
}
