<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The programme's rule about CI, as a property of the repository rather than a sentence in a handoff (M1-01, `axis-m`:24).
 *
 * Three things were agreed and only written down: CI is READ from check-runs per head, a run is never RE-RUN to get a greener
 * answer, and no status comment is posted on a pull request. All three protect the same thing -- the evidence this tracker is built
 * out of. A re-run replaces the answer that was given with a later one and loses the first, so a flake becomes invisible and a real
 * failure can be rolled until it passes; a status comment makes the pull request say what a job already says, and when the two
 * disagree a reader believes the comment.
 *
 * What a sentence in a handoff cannot do is survive the next session, so this scans the repository's OWN automation for the two
 * shapes that would break the rule, and pins the reader that keeps it.
 *
 * **Its limit, stated rather than implied:** it reads what the repository automates. It cannot see what a person types into a
 * terminal, and it is not meant to -- a re-run asked for by hand is a decision somebody is accountable for, which is exactly what
 * automating it would take away.
 */
class CiIsReadPerHeadAndNeverReRunOrCommentedOnTest extends TestCase
{
    /** Where the repository automates something. Prose and recorded evidence are not automation; see the exclusions below. */
    private const AUTOMATION = ['.github', 'scripts', 'docs/gcc/tools'];

    private const RUNNABLE = '/\.(php|py|sh|bash|yml|yaml|js|mjs|cjs)$/';

    /**
     * There is no exclusion list, and that is measured rather than assumed: the only other things under these three directories are
     * the tracker generator's `data/` -- 8 `.jsonl` journals of past sessions' tool calls and 6 `.json` inputs -- and `RUNNABLE`
     * does not match either extension, so nothing recorded as evidence is read as if it were automation. An exclusion for them was
     * written first and then taken out when dropping it changed nothing: a filter that excludes what was never included reads as a
     * judgment somebody made and is none.
     */

    /** Asking GitHub to run the jobs of a head AGAIN, in the two forms the API and the CLI take. */
    private const RE_RUNS = '#(actions/runs/[^\s"\'`]*/rerun|runs/\{[^}]*\}/rerun|rerun-failed-jobs|\bgh\s+run\s+rerun\b)#i';

    /** Writing on a pull request: a comment, a review, or either of the two actions that are used to keep one up to date. */
    private const POSTS_ON_A_PULL_REQUEST = '#(issues/[^\s"\'`]*/comments|pulls/[^\s"\'`]*/(reviews|comments)|\bgh\s+(pr|issue)\s+(comment|review)\b|create-or-update-comment|createComment|addComment)#i';

    public function test_no_automation_in_this_repository_asks_github_to_re_run_a_job(): void
    {
        $this->assertSame([], $this->matchesOf(self::RE_RUNS), 'a re-run replaces the answer a head already gave and loses it.');
    }

    public function test_no_automation_in_this_repository_posts_a_comment_or_a_review_on_a_pull_request(): void
    {
        $this->assertSame([], $this->matchesOf(self::POSTS_ON_A_PULL_REQUEST), 'a status comment restates what a job says, and is believed when the two disagree.');
    }

    public function test_the_tool_that_reports_ci_reads_check_runs_per_head_and_writes_nothing_back(): void
    {
        $tool = (string) file_get_contents($this->root() . '/docs/gcc/tools/build_ci_per_head.php');

        // The positive half of the rule: without this the two tests above would also pass in a repository that reads nothing at all.
        $this->assertStringContainsString('check-runs', $tool);
        $this->assertDoesNotMatchRegularExpression('/-X\s*(POST|PATCH|PUT|DELETE)|\brequest\(\s*[\'"](POST|PATCH|PUT|DELETE)/i', $tool);
    }

    public function test_the_scan_really_reads_the_repositorys_automation(): void
    {
        $files = $this->automationFiles();

        // A scan that found no file would pass both tests above while reading nothing, which is the failure mode of every census.
        $this->assertGreaterThan(20, count($files));
        $this->assertContains('.github/workflows/ci.yml', $files);
        $this->assertContains('docs/gcc/tools/build_ci_per_head.php', $files);
    }

    public function test_the_two_patterns_fire_on_the_shapes_they_describe_and_on_no_other(): void
    {
        foreach ([
            'the api rerun of failed jobs' => 'gh api -X POST repos/o/r/actions/runs/123/rerun-failed-jobs',
            'the api rerun of a whole run' => "gh api -X POST 'repos/o/r/actions/runs/123/rerun'",
            'the template the documentation uses' => 'repos/{owner}/{repo}/actions/runs/{run_id}/rerun',
            'the cli rerun' => 'gh run rerun 123 --failed',
        ] as $case => $line) {
            $this->assertMatchesRegularExpression(self::RE_RUNS, $line, $case);
        }

        foreach ([
            'the api comment' => 'gh api -X POST repos/o/r/issues/227/comments -f body="green"',
            'the cli comment' => 'gh pr comment 227 --body "green"',
            'the cli review' => 'gh pr review 227 --approve',
            'the action' => 'uses: peter-evans/create-or-update-comment@v4',
            'the script call' => 'github.rest.issues.createComment({ issue_number: 1 })',
        ] as $case => $line) {
            $this->assertMatchesRegularExpression(self::POSTS_ON_A_PULL_REQUEST, $line, $case);
        }

        foreach ([
            'reading the runs of a head' => 'gh api repos/o/r/commits/abc/check-runs',
            'reading one run' => 'gh api repos/o/r/actions/runs/123',
            'reading the jobs of a run' => 'gh api repos/o/r/actions/runs/123/jobs?per_page=100',
            'dispatching a run, which is not a re-run' => 'gh api -X POST repos/o/r/actions/workflows/ci.yml/dispatches -f ref=main',
            'the word in prose' => '# if the runner dies, the job is re-run by GitHub',
            'reading the comments of a pull request' => 'gh api repos/o/r/issues/227/comments --jq ".[].body"',
        ] as $case => $line) {
            $this->assertDoesNotMatchRegularExpression(self::RE_RUNS, $line, $case);
        }
    }

    /**
     * @return list<string> "path:line" of every line of the repository's automation that matches
     */
    private function matchesOf(string $pattern): array
    {
        $matches = [];
        foreach ($this->automationFiles() as $path) {
            foreach (explode("\n", (string) file_get_contents($this->root() . '/' . $path)) as $number => $line) {
                if (preg_match($pattern, $line) === 1) {
                    $matches[] = $path . ':' . ($number + 1);
                }
            }
        }

        return $matches;
    }

    /** @return list<string> every runnable file of the repository's own automation, as a path from the root */
    private function automationFiles(): array
    {
        $files = [];
        foreach (self::AUTOMATION as $directory) {
            $root = $this->root() . '/' . $directory;
            if (!is_dir($root)) {
                continue;
            }
            $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($walk as $file) {
                $path = str_replace($this->root() . '/', '', (string) $file);
                if ($file->isFile() && preg_match(self::RUNNABLE, $path) === 1) {
                    $files[] = $path;
                }
            }
        }
        sort($files);

        return $files;
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
