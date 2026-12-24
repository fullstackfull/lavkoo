<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every status check `docs/gcc/BRANCH_PROTECTION.md` would require is reported by a job that always reports it (M1-16, DR-4).
 *
 * ## The failure this ends
 *
 * The document's own line said it -- "A check name that no workflow produces any more blocks merging forever: when a job is renamed or a
 * matrix changes, change this list in the same pull request" -- and nothing was checking it. On the day this class was written the rule a
 * person was told to apply would have made `main` unmergeable, in two independent ways:
 *
 *   - **A rename.** Three of the ten required names name no job. `Tests, SQLite (PHP 8.2)` and `Tests, SQLite (PHP 8.3)` lost their
 *     meaning when that job gained a `shard` axis (run 877, where the unsharded suite stopped finishing inside its bound), and
 *     `Strict-mode tests, MariaDB 11.4.2` when that job gained a `group` axis. A required check that nothing reports stays pending for
 *     ever, and a pull request with a pending required check cannot be merged.
 *   - **A skipped matrix.** Measured on the check-runs endpoint of `1684e835`: `alter-time-measurement` was skipped by its `if:` and
 *     GitHub reported ONE check run named `The storefront-flag ALTER on ${{ matrix.engine }} (measurement, migrates nothing)` -- the
 *     template, with the placeholder unfilled. Four more of the ten required names were cells of `tests-mysql` and one of
 *     `tests-strict-mode`, both of which carry the documentation-only `if:`, so on a documentation-only change those names do not
 *     exist either. Requiring them would have blocked exactly the cheap pull requests the path filter was added for.
 *
 * ## The rule, and what is checked
 *
 * **A required check must come from a job that always reports.** That is the one rule behind both failures, and it is why the required
 * list is three names: the `every-gate-passed` aggregate, which needs every other job but the two overlay ones and runs `if: always()`,
 * and the two gates that carry no `if:` at all.
 *
 * The names GitHub shows are a job's `name:` with `${{ matrix.* }}` filled in per matrix cell, so that is what this builds: the cartesian
 * product of the base axes, minus `exclude`, with `include` applied the way GitHub documents it -- an entry is merged into every cell
 * whose values it does not contradict and becomes a cell of its own if it contradicts them all, which is also what makes a matrix of
 * nothing but `include` one cell per entry. Checked against the real check-run names of run `49930026615` before it was committed: the
 * expansion and that run agree on all 64 names of the jobs that ran.
 *
 * Against that set:
 *
 *   - every `context` of the ruleset JSON, and every name in the prose list above it, is producible;
 *   - the two lists agree, so the thing a person reads and the thing they paste cannot drift apart;
 *   - every required check's job either carries no `if:` or carries `always()`, so none of them can vanish on a change class;
 *   - the aggregate needs every job but the two it names, so a job added to the workflow is either in the merge gate or deliberately out
 *     of it, and its step counts only `success` and `skipped` as a pass -- `cancelled`, which is how GitHub reports a job killed by its
 *     own ceiling, is a failure here;
 *   - the one check named as never required is itself a real name, so the warning keeps meaning something;
 *   - `.github/CODEOWNERS` exists, covers `*`, and names only paths in the tree. A CODEOWNERS entry whose path matches nothing is
 *     ignored in silence, which is the same failure one directory down.
 *
 * ## What this cannot prove
 *
 * That the rule is applied. It is not: DR-4 is open, the session's network cannot read the settings endpoints, and the charter does not
 * let a session change a repository setting. This checks that the rule a person would apply is applicable -- that the names they would
 * paste are names GitHub will report, on every change -- which is the half that can be checked from a worktree, and the half that was
 * wrong.
 *
 * It also says nothing about whether a required check PASSES. `EveryCiIdTheTrackerCitesIsRealAndGreenTest` is the guard for that.
 *
 * Teeth, each confirmed red before this was committed: the three stale names left in the prose list; the same three left in the ruleset
 * JSON; a fourth `context` added to the JSON and not to the prose; `tests-mysql` put back in the required list, which the always-reports
 * rule catches; a job removed from the aggregate's `needs`; `always()` struck from the aggregate; a path that is not in the tree added to
 * CODEOWNERS; the CODEOWNERS sentence put back into `COVERAGE_GAPS.md`.
 */
class EveryRequiredCheckNamesAJobTheWorkflowProducesTest extends TestCase
{
    private const WORKFLOW = '.github/workflows/ci.yml';

    private const RULE = 'docs/gcc/BRANCH_PROTECTION.md';

    private const CODE_OWNERS = '.github/CODEOWNERS';

    /** The heading whose bullets are the required list; the section ends at the next `## `. */
    private const REQUIRED_HEADING = '## Required status checks (the names GitHub shows)';

    /** The four rule types the table promises, by the name the rulesets API gives each. */
    private const RULE_TYPES = ['deletion', 'non_fast_forward', 'pull_request', 'required_status_checks'];

    /** The job that stands for the whole workflow, and the only required check that is allowed an `if:`. */
    private const AGGREGATE = 'every-gate-passed';

    /**
     * The jobs the aggregate deliberately does not need, and so the only jobs a change may add to the workflow without putting them in
     * the merge gate. The overlay compares a head with the server baseline and is red by design for every branch that is not the
     * baseline hotfix line; the signal job reads its artifact. Both decide how a release is packaged, not whether a change is correct.
     *
     * @var list<string>
     */
    private const OUTSIDE_THE_GATE = ['build-overlay', 'overlay-signal'];

    /**
     * The live documents that describe the state of the review gate. A sentence saying there is no CODEOWNERS file was true until
     * `faa06167` and false afterwards, and it outlived the change in six of them. Dated records are deliberately not here: an audit
     * under `docs/gcc/audits/`, a handoff, the pull-request ledger and the per-head CI record are what was true on their date, and
     * correcting one would falsify the record rather than the claim.
     *
     * @var list<string>
     */
    private const LIVE_DOCUMENTS_ABOUT_THE_GATE = [
        'docs/gcc/BRANCH_PROTECTION.md',
        'docs/gcc/COVERAGE_GAPS.md',
        'docs/gcc/DEFERRED_RISKS.md',
        'docs/gcc/MASTER_IMPLEMENTATION_TRACKER.md',
        'docs/gcc/REVIEW_GATES.md',
        'docs/gcc/tracker/axis-m-security-tests-and-deployment.md',
    ];

    public function test_the_ruleset_body_is_valid_json_and_names_the_four_rule_types(): void
    {
        $ruleset = $this->ruleset();

        $this->assertSame('branch', $ruleset['target'] ?? null, 'the ruleset must target a branch');
        $this->assertSame(
            ['refs/heads/main'],
            $ruleset['conditions']['ref_name']['include'] ?? null,
            'the ruleset must target main and nothing else',
        );

        $types = array_column($ruleset['rules'] ?? [], 'type');
        sort($types);

        $this->assertSame(
            self::RULE_TYPES,
            $types,
            'the table above promises four rules; the ruleset body must hold the same four',
        );
    }

    public function test_the_required_list_and_the_ruleset_name_the_same_checks(): void
    {
        $prose = $this->requiredFromTheProse();
        $json = $this->requiredFromTheRuleset();

        sort($prose);
        sort($json);

        $this->assertNotEmpty($prose, 'no required check was read from the prose, so this guard proved nothing');
        $this->assertSame(
            $json,
            $prose,
            "the list a person reads and the ruleset they paste name different checks:\n  only in the prose: "
                . implode(', ', array_diff($prose, $json)) . "\n  only in the ruleset: " . implode(', ', array_diff($json, $prose)),
        );
    }

    public function test_every_required_check_names_a_job_this_workflow_produces(): void
    {
        $produced = $this->namesTheWorkflowProduces();

        foreach ($this->requiredFromTheRuleset() as $context) {
            $this->assertContains(
                $context,
                array_keys($produced),
                "the ruleset requires `$context`, which no job of " . self::WORKFLOW . ' produces. A required check that is never '
                    . 'reported stays pending for ever and blocks every merge. Change ' . self::RULE . ' in the same pull request as '
                    . 'the rename. Closest names the workflow does produce: '
                    . implode('; ', $this->closestTo(name: $context, produced: array_keys($produced))),
            );
        }
    }

    public function test_every_required_check_comes_from_a_job_that_always_reports(): void
    {
        $produced = $this->namesTheWorkflowProduces();
        $jobs = $this->jobs();

        foreach ($this->requiredFromTheRuleset() as $context) {
            $id = $produced[$context] ?? null;

            $this->assertNotNull($id, "`$context` is required and no job produces it");

            $condition = $jobs[$id]['if'] ?? null;

            if ($condition === null) {
                continue;
            }

            $this->assertSame(
                'always()',
                $condition,
                "`$context` is required, and its job `$id` runs only `if: $condition`. A job that can be skipped reports a check run "
                    . 'named with its `${{ matrix.* }}` placeholders unfilled when it is skipped (measured on the check-runs endpoint '
                    . 'of `1684e835`), so on the change class that skips it this required check does not exist and the pull request '
                    . 'can never be merged. Require `' . self::AGGREGATE . '` instead, which needs that job and runs `if: always()`.',
            );
        }
    }

    public function test_the_aggregate_needs_every_job_but_the_two_it_leaves_out(): void
    {
        $jobs = $this->jobs();

        $this->assertArrayHasKey(
            self::AGGREGATE,
            $jobs,
            'the one check branch protection requires is this job; without it the rule requires a name nothing reports',
        );

        $aggregate = $jobs[self::AGGREGATE];

        $this->assertSame(
            'always()',
            $aggregate['if'] ?? null,
            'without `if: always()` this job is itself skipped when a job it needs is skipped, and a skipped required check counts as '
                . 'satisfied -- the same hole one level up',
        );

        $needed = (array) ($aggregate['needs'] ?? []);
        $accountedFor = array_merge($needed, self::OUTSIDE_THE_GATE, [self::AGGREGATE]);
        $missing = array_diff(array_keys($jobs), $accountedFor);

        $this->assertSame(
            [],
            array_values($missing),
            'these jobs are in neither the aggregate\'s `needs` nor the list it deliberately leaves out, so they run and nothing makes '
                . 'a merge wait for them: ' . implode(', ', $missing),
        );
        $this->assertSame(
            [],
            array_values(array_diff($needed, array_keys($jobs))),
            'the aggregate needs a job the workflow does not have, which makes the whole workflow invalid: '
                . implode(', ', array_diff($needed, array_keys($jobs))),
        );
        $this->assertSame(
            [],
            array_values(array_intersect($needed, self::OUTSIDE_THE_GATE)),
            'a job named as outside the gate is also needed by the aggregate; decide which it is',
        );

        $step = json_encode($aggregate['steps'] ?? [], JSON_THROW_ON_ERROR);

        foreach (['success', 'skipped'] as $passes) {
            $this->assertStringContainsString(
                $passes,
                $step,
                "the aggregate's step must name `$passes` as a result that passes",
            );
        }
    }

    public function test_the_check_that_is_never_required_is_a_name_the_workflow_produces(): void
    {
        $paragraph = $this->paragraphStartingWith(opening: '**Never required:');

        $this->assertSame(
            1,
            preg_match('/^\*\*Never required: `([^`]+)`/', $paragraph, $match),
            'the never-required paragraph must open by naming the check, in backticks',
        );

        $named = $match[1];

        $this->assertContains(
            $named,
            array_keys($this->namesTheWorkflowProduces()),
            "`$named` is named as never required, but no job produces it. A warning about a job that does not exist tells a reader "
                . 'nothing, and the job it was about would then be required by omission.',
        );
        $this->assertNotContains(
            $named,
            $this->requiredFromTheRuleset(),
            'the check named as never required must not be in the ruleset',
        );
    }

    public function test_the_expansion_produces_a_name_for_every_job(): void
    {
        $jobs = $this->jobs();

        $this->assertGreaterThan(15, count($jobs), 'the workflow was not read, so every assertion above would pass vacuously');

        foreach ($jobs as $id => $job) {
            $names = $this->namesOf(id: $id, job: $job);

            $this->assertNotEmpty($names, "job `$id` produced no name at all");

            foreach ($names as $name) {
                $this->assertStringNotContainsString(
                    '${{',
                    $name,
                    "job `$id` has a name this guard cannot fill in: `$name`. A placeholder it cannot resolve is a check name it "
                        . 'cannot check, so teach it that expression rather than leaving the name unproved.',
                );
            }
        }
    }

    public function test_the_code_owners_file_exists_and_names_only_paths_in_the_tree(): void
    {
        $this->assertFileExists(
            self::CODE_OWNERS,
            'the ruleset requires review from code owners, which does nothing without this file',
        );

        $owned = [];
        foreach (explode("\n", (string) file_get_contents(self::CODE_OWNERS)) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line) ?? '');
            if ($line === '') {
                continue;
            }

            $parts = preg_split('/\s+/', $line) ?: [];
            $owned[array_shift($parts)] = $parts;
        }

        $this->assertArrayHasKey('*', $owned, 'a path with no owner is merged with no code-owner review; `*` is the floor');
        $this->assertNotEmpty($owned['*'], '`*` must name an owner');

        foreach ($owned as $path => $owners) {
            $this->assertNotEmpty($owners, "`$path` names no owner, so the entry does nothing");

            if ($path === '*') {
                continue;
            }

            $this->assertFileExists(
                ltrim(rtrim($path, '/'), '/'),
                "CODEOWNERS claims `$path`, which is not in the tree. GitHub ignores an entry that matches nothing, in silence, so "
                    . 'the money path a reader believes is covered would not be.',
            );
        }
    }

    public function test_no_live_document_says_there_is_no_code_owners_file(): void
    {
        $this->assertFileExists(self::CODE_OWNERS);

        foreach (self::LIVE_DOCUMENTS_ABOUT_THE_GATE as $document) {
            $this->assertFileExists($document);

            foreach (explode("\n", (string) file_get_contents($document)) as $number => $line) {
                $this->assertDoesNotMatchRegularExpression(
                    '/\bno CODEOWNERS\b/i',
                    $line,
                    $document . ':' . ($number + 1) . ' says there is no CODEOWNERS file. There has been one since `faa06167`; what '
                        . 'is open is the required-review RULE, which is a repository setting (DR-4) and not a missing file.',
                );
            }
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function jobs(): array
    {
        $this->assertTrue(
            class_exists(Yaml::class),
            'the workflow is read with ' . Yaml::class . ', which composer no longer installs. Keep a yaml parser in the dev '
                . 'requirements or teach this guard to read the file another way; do not let it pass without reading the workflow.',
        );

        $workflow = Yaml::parseFile(self::WORKFLOW);

        $this->assertIsArray($workflow['jobs'] ?? null, self::WORKFLOW . ' has no jobs');

        return $workflow['jobs'];
    }

    /**
     * The display names GitHub would show, each mapped to the job that produces it.
     *
     * @return array<string, string>
     */
    private function namesTheWorkflowProduces(): array
    {
        $names = [];
        foreach ($this->jobs() as $id => $job) {
            foreach ($this->namesOf(id: $id, job: $job) as $name) {
                $names[$name] = $id;
            }
        }

        return $names;
    }

    /**
     * @param array<string, mixed> $job
     *
     * @return list<string>
     */
    private function namesOf(string $id, array $job): array
    {
        $template = (string) ($job['name'] ?? $id);
        $names = [];
        foreach ($this->cellsOf(job: $job) as $cell) {
            $names[] = $this->fill(template: $template, cell: $cell);
        }

        return array_values(array_unique($names));
    }

    /**
     * The matrix cells of a job, GitHub's way round: the product of the base axes, then `exclude`, then `include`.
     *
     * @param array<string, mixed> $job
     *
     * @return list<array<string, mixed>>
     */
    private function cellsOf(array $job): array
    {
        $matrix = $job['strategy']['matrix'] ?? null;

        if (!is_array($matrix)) {
            return [[]];
        }

        $axes = array_diff_key($matrix, array_flip(['include', 'exclude']));
        $include = array_map(static fn ($entry) => (array) $entry, (array) ($matrix['include'] ?? []));
        $excluded = array_map(static fn ($entry) => (array) $entry, (array) ($matrix['exclude'] ?? []));

        if ($axes === []) {
            return array_values($include);
        }

        $cells = [[]];
        foreach ($axes as $key => $values) {
            $next = [];
            foreach ($cells as $cell) {
                foreach ((array) $values as $value) {
                    $next[] = $cell + [$key => $value];
                }
            }
            $cells = $next;
        }

        $cells = array_values(array_filter(
            $cells,
            static function (array $cell) use ($excluded): bool {
                foreach ($excluded as $entry) {
                    if (array_intersect_assoc($entry, $cell) === $entry) {
                        return false;
                    }
                }

                return true;
            },
        ));

        foreach ($include as $entry) {
            $merged = false;
            foreach ($cells as $index => $cell) {
                if (array_intersect_key($entry, $axes) !== array_intersect_key(array_intersect_assoc($entry, $cell), $axes)) {
                    continue;
                }

                $cells[$index] = $cell + $entry;
                $merged = true;
            }

            if (!$merged) {
                $cells[] = $entry;
            }
        }

        return $cells;
    }

    /** @param array<string, mixed> $cell */
    private function fill(string $template, array $cell): string
    {
        foreach ($cell as $key => $value) {
            if (!is_scalar($value)) {
                continue;
            }

            $template = (string) preg_replace(
                '/\$\{\{\s*matrix\.' . preg_quote((string) $key, '/') . '\s*\}\}/',
                (string) $value,
                $template,
            );
        }

        return $template;
    }

    /** @return array<string, mixed> */
    private function ruleset(): array
    {
        $rule = (string) file_get_contents(self::RULE);

        $this->assertSame(
            1,
            preg_match('/```json\n(.+?)\n```/s', $rule, $match),
            self::RULE . ' must carry exactly one json block, the ruleset body a person pastes',
        );

        $ruleset = json_decode($match[1], true);

        $this->assertIsArray($ruleset, 'the ruleset body is not valid json: ' . json_last_error_msg());

        return $ruleset;
    }

    /** @return list<string> */
    private function requiredFromTheRuleset(): array
    {
        foreach ($this->ruleset()['rules'] ?? [] as $rule) {
            if (($rule['type'] ?? null) === 'required_status_checks') {
                return array_column($rule['parameters']['required_status_checks'] ?? [], 'context');
            }
        }

        $this->fail('the ruleset names no required status checks');
    }

    /**
     * The required checks a person reads: a bullet whose whole content is one quoted name. The section's other bullets explain why the
     * list is three names and quote parts of job names to do it, which is why the shape is pinned rather than every quoted word taken.
     *
     * @return list<string>
     */
    private function requiredFromTheProse(): array
    {
        $names = [];
        foreach (explode("\n", $this->sectionOf(heading: self::REQUIRED_HEADING)) as $line) {
            if (preg_match('/^- `([^`]+)`$/', $line, $match) === 1) {
                $names[] = $match[1];
            }
        }

        return $names;
    }

    private function sectionOf(string $heading): string
    {
        $rule = (string) file_get_contents(self::RULE);
        $start = strpos($rule, $heading);

        $this->assertNotFalse($start, self::RULE . " has lost its `$heading` section");

        $start += strlen($heading);
        $end = strpos($rule, "\n## ", $start);

        return substr($rule, $start, $end === false ? null : $end - $start);
    }

    private function paragraphStartingWith(string $opening): string
    {
        foreach (explode("\n\n", $this->sectionOf(heading: self::REQUIRED_HEADING)) as $paragraph) {
            if (str_starts_with(trim($paragraph), $opening)) {
                return trim($paragraph);
            }
        }

        $this->fail(self::RULE . " has lost the paragraph that opens `$opening`");
    }

    /** @return list<string> */
    private function quotedIn(string $text): array
    {
        preg_match_all('/`([^`]+)`/', $text, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * @param list<string> $produced
     *
     * @return list<string>
     */
    private function closestTo(string $name, array $produced): array
    {
        $byDistance = [];
        foreach ($produced as $candidate) {
            $byDistance[$candidate] = levenshtein($name, $candidate);
        }
        asort($byDistance);

        return array_slice(array_keys($byDistance), 0, 3);
    }
}
