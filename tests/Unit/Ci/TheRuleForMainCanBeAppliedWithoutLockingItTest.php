<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * The rule for `main` can be put on in the order the document gives, and what is in force is read from GitHub (`axis-m`:313, `axis-m`:376).
 *
 * `docs/gcc/BRANCH_PROTECTION.md` is read by a person who pastes a body into a settings page, once. Two bodies would have closed `main` for
 * good: one that requires a check nobody reports yet, and one that asks for the approval of a code owner while the only code owner is the
 * only author. So the body that is there to be pasted must be one that can be met today, and what waits for something stands apart from it.
 *
 * `docs/gcc/tools/compare_branch_protection.php` is what says whether it can be met: a guard over this branch's workflow cannot see that a
 * job is not on `main` yet. It is driven here as it is run, with GitHub replaced by a `gh` that answers from files and writes down what it
 * was asked, so nothing leaves this machine and "it only reads" is something that was looked at.
 */
class TheRuleForMainCanBeAppliedWithoutLockingItTest extends TestCase
{
    private const DOCUMENT = 'docs/gcc/BRANCH_PROTECTION.md';

    private const REPOSITORIES = ['fullstackfull/lavkoo', 'fullstackfull/lavkooapp', 'fullstackfull/lavkooappseller'];

    private const HEAD = 'a1b2c3d4a1b2c3d4a1b2c3d4a1b2c3d4a1b2c3d4';

    /** `gh` as the tool calls it: one answer per path, and the refusal GitHub gives for a path it does not answer. */
    private const GITHUB_THAT_ANSWERS_FROM_FILES = <<<'SHELL'
        #!/bin/bash
        here=$(dirname "$0")
        printf '%s\n' "$*" >> "$here/calls"
        answer="$here/$(printf '%s' "$2" | md5sum | cut -d ' ' -f 1)"
        [ -f "$answer" ] && exec cat "$answer"
        echo 'gh: Resource not accessible by integration (HTTP 403)' >&2
        exit 1
        SHELL;

    private string $gitHub;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gitHub = sys_get_temp_dir() . '/github-' . bin2hex(random_bytes(6));
        mkdir($this->gitHub);
        file_put_contents($this->gitHub . '/gh', self::GITHUB_THAT_ANSWERS_FROM_FILES);
        chmod($this->gitHub . '/gh', 0755);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->gitHub]))->run();
        parent::tearDown();
    }

    public function test_the_body_a_person_pastes_asks_for_no_approval_while_nobody_could_give_one(): void
    {
        preg_match_all('/@[\w-]+/', (string) preg_replace('/#.*$/m', '', $this->read('.github/CODEOWNERS')), $owners);
        $this->assertNotEmpty($owners[0], 'no owner was read, so nothing was held');

        foreach ($this->bodies() as $repository => $body) {
            $this->assertSame([], $body['bypass_actors'], "{$repository}: the document says that nobody may bypass the rule");
            if (count(array_unique($owners[0])) > 1) {
                continue;
            }

            $asked = array_intersect_key($this->rulesOf($body)['pull_request'], $this->approval());
            $this->assertSame(
                ['required_approving_review_count' => 0, 'require_code_owner_review' => false, 'require_last_push_approval' => false],
                $asked,
                "{$repository}: one account owns every path and opens every pull request, GitHub does not take an author's own approval and nobody "
                . 'may bypass the rule, so this body closes main for good. The approval belongs in step 3, which waits for a second person',
            );
        }
    }

    public function test_step_three_is_the_approval_the_owner_approved(): void
    {
        $this->assertSame(
            ['required_approving_review_count' => 1, 'require_code_owner_review' => true, 'require_last_push_approval' => true],
            $this->approval(),
            'decision 40 approved one approving review and the review of a code owner. Step 2 is not the whole of it',
        );
        $rows = ['Required approving reviews | **1**', 'Require review from Code Owners | on', 'Require approval of the most recent push | on'];
        foreach ($rows as $row) {
            $this->assertMatchesRegularExpression('/^\| ' . preg_quote($row, '/') . '.*\| 3 \|$/m', $this->read(self::DOCUMENT));
        }
    }

    public function test_each_repository_has_the_four_rules_and_the_checks_its_own_list_names(): void
    {
        $this->assertSame(self::REPOSITORIES, array_keys($this->bodies()));
        foreach ($this->bodies() as $repository => $body) {
            $rules = $this->rulesOf($body);
            $this->assertSame(['deletion', 'non_fast_forward', 'pull_request', 'required_status_checks'], array_keys($rules), $repository);
            $this->assertSame(['refs/heads/main'], $body['conditions']['ref_name']['include'], $repository);
            $this->assertTrue($rules['required_status_checks']['strict_required_status_checks_policy'], $repository);
            $this->assertSame($this->listOf($repository), $this->contextsOf($body), "{$repository}: the list and the body to paste differ");
        }
    }

    public function test_it_says_which_required_name_nobody_reports_before_the_rule_is_put_on(): void
    {
        $bodies = $this->bodies();
        $missing = 'Every test and gate passed or was skipped';
        $this->answerFor('fullstackfull/lavkoo', rules: [], checks: array_diff($this->contextsOf($bodies['fullstackfull/lavkoo']), [$missing]));
        $this->answerFor('fullstackfull/lavkooapp', rules: [], checks: $this->contextsOf($bodies['fullstackfull/lavkooapp']));
        $this->answerFor('fullstackfull/lavkooappseller', rules: [], checks: $this->contextsOf($bodies['fullstackfull/lavkooappseller']));

        $run = $this->compare();

        $this->assertSame(1, $run->getExitCode(), $run->getErrorOutput());
        [$own, $customerApp, $sellerApp] = $this->partsOf($run);
        $this->assertStringContainsString('DO NOT APPLY step 2 as it is written', $own);
        $this->assertStringContainsString("it requires what nobody has reported on its head: `{$missing}`", $own);
        foreach ([$customerApp, $sellerApp] as $app) {
            $this->assertStringContainsString("step 2 can be applied: main's head reported each of its", $app);
        }
        foreach (['deletion', 'non_fast_forward', 'pull_request', 'required_status_checks'] as $rule) {
            $this->assertSame(3, substr_count($run->getOutput(), "      {$rule}: not in force\n"), "{$rule} is not named in each repository");
        }
    }

    public function test_after_step_two_the_approval_is_all_that_is_left(): void
    {
        foreach ($this->bodies() as $repository => $body) {
            $this->answerFor($repository, rules: $body['rules'], checks: $this->contextsOf($body));
        }

        $run = $this->compare();

        $this->assertSame(1, $run->getExitCode(), 'step 2 is not the whole rule');
        $this->assertSame(3, substr_count($run->getOutput(), 'step 2 is in force'), $run->getOutput());
        preg_match_all('/^      (.*)$/m', $run->getOutput(), $differences);
        $this->assertSame([
            'pull_request: required_approving_review_count is 0, and the document says 1',
            'pull_request: require_code_owner_review is false, and the document says true',
            'pull_request: require_last_push_approval is false, and the document says true',
        ], array_values(array_unique($differences[1])));
    }

    public function test_the_whole_rule_ends_green_and_the_stricter_of_two_rulesets_counts(): void
    {
        foreach ($this->bodies() as $repository => $body) {
            $approval = ['type' => 'pull_request', 'parameters' => $this->approval()];
            $this->answerFor($repository, rules: [$approval, ...$body['rules']], checks: $this->contextsOf($body));
        }

        $run = $this->compare();

        $this->assertSame(0, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
        $this->assertStringContainsString('is in force in every repository', $run->getOutput());
        $this->assertStringContainsString('Who may bypass a rule is shown to administrators alone', $run->getOutput(), 'it hides what it left out');
    }

    /** @return array<string, array{0: callable(array<string, mixed>): array<mixed>, 1: string}> what became of the live rules, and the line for it */
    public static function rulesThatMoved(): array
    {
        $without = static fn (string $type) => static fn (array $rules): array => array_diff_key($rules, [$type => true]);
        $with = static fn (string $type, string $name, mixed $value) => static function (array $rules) use ($type, $name, $value): array {
            $rules[$type]['parameters'][$name] = $value;

            return $rules;
        };

        return [
            'main can be deleted' => [$without('deletion'), 'deletion: not in force'],
            'main can be force-pushed' => [$without('non_fast_forward'), 'non_fast_forward: not in force'],
            'main can be pushed to' => [$without('pull_request'), 'pull_request: not in force'],
            'an old branch may be merged' => [
                $with('required_status_checks', 'strict_required_status_checks_policy', false),
                'required_status_checks: strict_required_status_checks_policy is false, and the document says true',
            ],
            'a check is no longer required' => [
                $with('required_status_checks', 'required_status_checks', [['context' => 'Every test and gate passed or was skipped']]),
                'required_status_checks: `No secret or personal data added` is not required',
            ],
            'an old approval outlives a push' => [
                $with('pull_request', 'dismiss_stale_reviews_on_push', false),
                'pull_request: dismiss_stale_reviews_on_push is false, and the document says true',
            ],
            'the approval was taken off again' => [
                $with('pull_request', 'required_approving_review_count', 0),
                'pull_request: required_approving_review_count is 0, and the document says 1',
            ],
            'a rule nobody wrote down' => [
                static fn (array $rules): array => [...$rules, 'required_signatures' => ['type' => 'required_signatures']],
                'required_signatures: in force, and the document does not have it',
            ],
        ];
    }

    /** @param callable(array<string, mixed>): array<mixed> $moved */
    #[DataProvider('rulesThatMoved')]
    public function test_a_rule_that_is_not_what_the_document_says_is_named(callable $moved, string $line): void
    {
        $this->applyTheWholeRule();
        $body = $this->bodies()['fullstackfull/lavkoo'];
        $rules = array_column($this->withTheApproval($body), null, 'type');
        $this->answerFor('fullstackfull/lavkoo', rules: array_values($moved($rules)), checks: $this->contextsOf($body));

        $run = $this->compare();

        $this->assertSame(1, $run->getExitCode(), $run->getOutput());
        $this->assertStringContainsString("      {$line}\n", $this->partsOf($run)[0]);
    }

    public function test_a_check_required_beside_the_documents_own_is_named_and_so_is_that_nobody_reports_it(): void
    {
        $this->applyTheWholeRule();
        $body = $this->bodies()['fullstackfull/lavkooapp'];
        $rules = array_column($this->withTheApproval($body), null, 'type');
        $rules['required_status_checks']['parameters']['required_status_checks'][] = ['context' => 'a job that was renamed'];
        [$unreported, $reported] = [$this->contextsOf($body)[0], array_slice($this->contextsOf($body), 1)];
        $this->answerFor('fullstackfull/lavkooapp', rules: array_values($rules), checks: $reported);

        $app = $this->partsOf($this->compare())[1];

        $this->assertStringContainsString('`a job that was renamed` is required, and the document does not name it', $app);
        $this->assertStringContainsString("main REQUIRES what nobody has reported on its head: `{$unreported}`, `a job that was renamed`", $app);
        $this->assertStringNotContainsString('can be applied', $app, 'a rule that holds every merge was called applicable');
    }

    public function test_a_required_check_that_is_red_on_main_is_named_and_the_last_run_of_a_name_decides(): void
    {
        $this->applyTheWholeRule();
        $seller = 'fullstackfull/lavkooappseller';
        $rules = $this->withTheApproval($this->bodies()[$seller]);
        $checks = $this->contextsOf($this->bodies()[$seller]);

        $this->answerFor($seller, rules: $rules, checks: $checks, runs: [['id' => 9000, 'name' => 'build-android', 'conclusion' => 'failure']]);
        $red = $this->compare();
        $this->assertSame(1, $red->getExitCode());
        $this->assertStringContainsString('not green on main, so it would hold up every merge: `build-android`', $this->partsOf($red)[2]);

        $this->answerFor($seller, rules: $rules, checks: $checks, runs: [['id' => 1, 'name' => 'build-android', 'conclusion' => 'failure']]);
        $this->assertSame(0, $this->compare()->getExitCode(), 'an earlier run of the same name was read as its answer');
    }

    public function test_a_job_an_app_gained_since_the_list_was_written_is_named(): void
    {
        $this->applyTheWholeRule();
        $body = $this->bodies()['fullstackfull/lavkooapp'];
        $checks = [...$this->contextsOf($body), 'a job added yesterday'];
        $this->answerFor('fullstackfull/lavkooapp', rules: $this->withTheApproval($body), checks: $checks);

        $run = $this->compare();

        $this->assertStringContainsString('not a required name of the document: `a job added yesterday`', $this->partsOf($run)[1]);
        $this->assertSame(0, $run->getExitCode(), 'a check nobody requires holds up nothing');
    }

    public function test_a_check_beyond_the_first_hundred_is_found(): void
    {
        $this->applyTheWholeRule();
        $body = $this->bodies()['fullstackfull/lavkoo'];
        $others = array_map(static fn (int $number): string => "another job {$number}", range(1, 100));
        $this->answerFor('fullstackfull/lavkoo', rules: $this->withTheApproval($body), checks: [...$others, ...$this->contextsOf($body)]);

        $run = $this->compare();

        $this->assertSame(0, $run->getExitCode(), $run->getOutput());
        $this->assertStringContainsString('with 103 checks reported on it', $this->partsOf($run)[0]);
        $this->assertStringContainsString('not a required name of the document: 100 others', $this->partsOf($run)[0]);
    }

    public function test_a_rule_of_the_older_kind_is_said_with_the_checks_it_requires(): void
    {
        $this->applyTheWholeRule();
        $body = $this->bodies()['fullstackfull/lavkoo'];
        $this->answerFor('fullstackfull/lavkoo', rules: [], checks: $this->contextsOf($body), olderRulesChecks: ['a job that was renamed']);

        $own = $this->partsOf($this->compare())[0];

        $this->assertStringContainsString('protected by a rule of the older kind, which the document does not have', $own);
        $this->assertStringContainsString('the checks it requires and no more: `a job that was renamed`', $own);
        $this->assertStringContainsString('main REQUIRES what nobody has reported on its head: `a job that was renamed`', $own);
    }

    public function test_a_refusal_of_github_is_not_read_as_a_branch_without_a_rule(): void
    {
        $run = $this->compare();

        $this->assertSame(2, $run->getExitCode());
        $this->assertStringContainsString('GitHub did not answer repos/fullstackfull/lavkoo/branches/main', $run->getErrorOutput());
        $this->assertStringNotContainsString('not in force', $run->getOutput());
    }

    public function test_it_asks_github_and_tells_it_nothing(): void
    {
        $this->applyTheWholeRule();
        $this->compare();

        $calls = explode("\n", trim((string) file_get_contents($this->gitHub . '/calls')));
        $this->assertCount(9, $calls);
        foreach ($calls as $call) {
            $this->assertMatchesRegularExpression(
                '#^api repos/fullstackfull/lavkoo(app|appseller)?/(branches/main|rules/branches/main\?per_page=100|commits/' . self::HEAD
                . '/check-runs\?per_page=100&page=1)$#',
                $call,
                'a method, a field or a body makes a call that is no longer a read',
            );
        }
    }

    private function applyTheWholeRule(): void
    {
        foreach ($this->bodies() as $repository => $body) {
            $this->answerFor($repository, rules: $this->withTheApproval($body), checks: $this->contextsOf($body));
        }
    }

    /**
     * @param array<string, mixed> $body
     * @return list<array<string, mixed>> the rules of a body as GitHub answers them after step 3
     */
    private function withTheApproval(array $body): array
    {
        return array_map(fn (array $rule): array => $rule['type'] === 'pull_request'
            ? ['type' => 'pull_request', 'parameters' => [...$rule['parameters'], ...$this->approval(), 'allowed_merge_methods' => ['merge']]]
            : $rule, $body['rules']);
    }

    /**
     * What GitHub answers about one repository: a green run for each check, then the runs given one by one.
     *
     * @param list<array<string, mixed>> $rules
     * @param array<string> $checks
     * @param list<array{id: int, name: string, conclusion: string}> $runs
     * @param list<string> $olderRulesChecks what a rule of the older kind requires, when there is one
     */
    private function answerFor(string $repository, array $rules, array $checks, array $runs = [], array $olderRulesChecks = []): void
    {
        $green = array_map(
            static fn (int $id, string $name): array => ['id' => $id, 'name' => $name, 'conclusion' => 'success'],
            range(101, 100 + count($checks)),
            array_values($checks),
        );
        $this->answer("repos/{$repository}/branches/main", [
            'commit' => ['sha' => self::HEAD],
            'protected' => $rules !== [] || $olderRulesChecks !== [],
            'protection' => ['enabled' => $olderRulesChecks !== [], 'required_status_checks' => ['contexts' => $olderRulesChecks]],
        ]);
        $this->answer("repos/{$repository}/rules/branches/main?per_page=100", $rules);
        foreach (array_chunk([...$green, ...$runs], 100) as $page => $onIt) {
            $this->answer("repos/{$repository}/commits/" . self::HEAD . '/check-runs?per_page=100&page=' . ($page + 1), ['check_runs' => $onIt]);
        }
    }

    /** @param array<mixed> $body */
    private function answer(string $path, array $body): void
    {
        file_put_contents($this->gitHub . '/' . md5($path), json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function compare(): Process
    {
        $run = new Process(
            command: ['php', $this->root() . '/docs/gcc/tools/compare_branch_protection.php'],
            env: ['PATH' => $this->gitHub . ':' . getenv('PATH')],
        );
        $run->run();

        return $run;
    }

    /** @return list<string> what it printed about each repository, every line whole */
    private function partsOf(Process $run): array
    {
        return array_map(static fn (string $part): string => $part . "\n", explode("\n\n", $run->getOutput()));
    }

    /** @return array<string, array<string, mixed>> the ruleset body under the name of each repository */
    private function bodies(): array
    {
        preg_match_all('/^### `(fullstackfull\/\w+)`[^\n]*\n[^#]*?^```json\n(.*?)^```/ms', $this->read(self::DOCUMENT), $written);

        return array_combine($written[1], array_map(
            static fn (string $body): array => json_decode($body, associative: true, flags: JSON_THROW_ON_ERROR),
            $written[2],
        ));
    }

    /** @return array<string, mixed> the values of step 3 */
    private function approval(): array
    {
        preg_match('/^### Step 3\b[^#]*?^```json\n(.*?)^```/ms', $this->read(self::DOCUMENT), $written);
        $this->assertCount(2, $written, 'the document gives no values for step 3');

        return json_decode($written[1], associative: true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<string> the names the document lists for a repository, in the words above its body */
    private function listOf(string $repository): array
    {
        $heading = $repository === self::REPOSITORIES[0] ? '## Required status checks' : "### `{$repository}`";
        [, $section] = explode($heading, $this->read(self::DOCUMENT), 2);
        preg_match_all('/^- `([^`]+)`$/m', explode($repository === self::REPOSITORIES[0] ? "\n## " : '```json', $section)[0], $names);

        return $names[1];
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, array<string, mixed>>
     */
    private function rulesOf(array $body): array
    {
        return array_map(static fn (array $rule): array => $rule['parameters'] ?? [], array_column($body['rules'], null, 'type'));
    }

    /**
     * @param array<string, mixed> $body
     * @return list<string>
     */
    private function contextsOf(array $body): array
    {
        return array_column($this->rulesOf($body)['required_status_checks']['required_status_checks'], 'context');
    }

    private function read(string $path): string
    {
        return (string) file_get_contents($this->root() . '/' . $path);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
