<?php

declare(strict_types=1);

namespace BranchProtection;

use RuntimeException;

/**
 * Says what differs between the rule `docs/gcc/BRANCH_PROTECTION.md` sets out for `main` and what GitHub has, in the three repositories
 * (axis-m:313, axis-m:376).
 *
 * Two readings, because a rule can be missing and a rule can lock the branch, and neither shows in this repository:
 *
 *  - which part of the rule is in force. The settings are not in the tree, so a document that says "applied" or "not applied" is a memory;
 *  - whether each check the rule requires is a name that the head of `main` REALLY reported. The guard beside the document
 *    (`EveryRequiredCheckNamesAJobTheWorkflowProducesTest`) reads the workflow of the branch it is on, so a job that exists on a branch and
 *    not yet on `main` passes it. Required before it is there, that name is never reported and every pull request waits for it for ever.
 *
 * Each step of the document is judged by itself, since they are applied on different days: step 2 is the ruleset body of a repository,
 * step 3 the approval that waits for a second person.
 *
 * It changes nothing. Every call is a GET through `gh api` that any account which can see the repository may make. Who may BYPASS a rule is
 * told to administrators alone, so that is said and not guessed. It is not a CI job: its answer is about the settings of a repository and
 * not about a change. Run it before a step of the document is applied, and after.
 *
 * Usage: `php docs/gcc/tools/compare_branch_protection.php`
 *
 * It exits 0 when the whole rule is in force in all three and `main` reported every check of it green, 1 when anything differs, and 2 when
 * the document or GitHub could not be read.
 */
final class WrittenRule
{
    public const DOCUMENT = 'docs/gcc/BRANCH_PROTECTION.md';

    /**
     * @param array<string, array<string, mixed>> $rules    the parameters of each rule of step 2, by its type
     * @param array<string, mixed>                $approval the values step 3 gives the `pull_request` rule
     */
    private function __construct(public readonly string $repository, private readonly array $rules, private readonly array $approval)
    {
    }

    /** @return list<self> one for every repository the document gives a body for */
    public static function inTheDocument(string $text): array
    {
        $upToItsBody = '[^\n]*\n(?:(?!#|```)[^\n]*\n)*```json\n(?<body>(?s:.*?))^```';
        preg_match_all('/^### `(?<repository>[\w-]+\/[\w.-]+)`' . $upToItsBody . '/m', $text, $bodies, PREG_SET_ORDER);
        preg_match('/^### Step 3\b' . $upToItsBody . '/m', $text, $approval);
        if ($bodies === [] || $approval === []) {
            throw new RuntimeException(self::DOCUMENT . ' has no ruleset body under the name of a repository, or no values for step 3');
        }

        $values = json_decode($approval['body'], associative: true, flags: JSON_THROW_ON_ERROR);

        return array_map(static function (array $written) use ($values): self {
            $body = json_decode($written['body'], associative: true, flags: JSON_THROW_ON_ERROR);

            return new self($written['repository'], byType($body['rules']), $values);
        }, $bodies);
    }

    /** @return list<string> the names of the required checks */
    public function checks(): array
    {
        return contextsOf($this->rules['required_status_checks'] ?? []);
    }

    /**
     * What step 2 sets and GitHub has not, or has otherwise. The approval is left out: step 3 may already have changed it.
     *
     * @param array<string, array<string, mixed>> $live
     * @return list<string>
     */
    public function differencesOfStepTwo(array $live): array
    {
        $differences = [];
        foreach ($this->rules as $type => $parameters) {
            $differences = [...$differences, ...isset($live[$type])
                ? self::differing($type, array_diff_key($parameters, $this->approval), $live[$type])
                : ["{$type}: not in force"]];
        }
        foreach (array_keys(array_diff_key($live, $this->rules)) as $type) {
            $differences[] = "{$type}: in force, and the document does not have it";
        }

        return $differences;
    }

    /**
     * @param array<string, array<string, mixed>> $live
     * @return list<string>
     */
    public function differencesOfStepThree(array $live): array
    {
        return isset($live['pull_request'])
            ? self::differing('pull_request', $this->approval, $live['pull_request'])
            : ['pull_request: not in force, so there is nothing an approval could be asked of'];
    }

    /**
     * @param array<string, mixed> $written
     * @param array<string, mixed> $live
     * @return list<string>
     */
    private static function differing(string $type, array $written, array $live): array
    {
        $differences = [];
        if (isset($written['required_status_checks'])) {
            [$required, $asked] = [contextsOf($written), contextsOf($live)];
            foreach (array_diff($required, $asked) as $context) {
                $differences[] = "{$type}: `{$context}` is not required";
            }
            foreach (array_diff($asked, $required) as $context) {
                $differences[] = "{$type}: `{$context}` is required, and the document does not name it";
            }
            unset($written['required_status_checks']);
        }
        foreach ($written as $name => $value) {
            if (($live[$name] ?? null) !== $value) {
                $differences[] = "{$type}: {$name} is " . json_encode($live[$name] ?? null) . ', and the document says ' . json_encode($value);
            }
        }

        return $differences;
    }
}

/** What GitHub answers about `main` of one repository. */
final class LiveBranch
{
    private const CHECKS_ON_A_PAGE = 100;

    /** How a check may end and still let a merge through, by GitHub's own rule for a required one. */
    private const PASSES = ['success', 'skipped', 'neutral'];

    /**
     * @param array<string, array<string, mixed>> $rules            the parameters in force, by the type of the rule
     * @param list<string>                        $olderRulesChecks the checks of a rule of the older kind, all a reader is shown of one
     * @param array<string, ?string>              $checks           how each check of the head ended, by its name
     */
    private function __construct(
        public readonly string $head,
        public readonly bool $isProtected,
        public readonly array $rules,
        public readonly array $olderRulesChecks,
        private readonly array $checks,
    ) {
    }

    public static function of(string $repository): self
    {
        $branch = self::answerTo("repos/{$repository}/branches/main");
        $head = $branch['commit']['sha'];

        return new self(
            head: $head,
            isProtected: $branch['protected'],
            rules: byType(self::answerTo("repos/{$repository}/rules/branches/main?per_page=100")),
            olderRulesChecks: $branch['protection']['required_status_checks']['contexts'] ?? [],
            checks: self::checksOf($repository, $head),
        );
    }

    public function numberOfChecks(): int
    {
        return count($this->checks);
    }

    /**
     * @param list<string> $required
     * @return list<string> the names nobody has reported on this head
     */
    public function neverReported(array $required): array
    {
        return array_values(array_filter($required, fn (string $name): bool => !array_key_exists($name, $this->checks)));
    }

    /**
     * @param list<string> $required
     * @return list<string> the checks of this head that a merge does not wait for by name
     */
    public function reportedBeside(array $required): array
    {
        return array_values(array_diff(array_keys($this->checks), $required));
    }

    /**
     * @param list<string> $required
     * @return list<string> the checks that ran on this head and would hold up a merge
     */
    public function notGreen(array $required): array
    {
        $reported = array_diff($required, $this->neverReported($required));

        return array_values(array_filter($reported, fn (string $name): bool => !in_array($this->checks[$name], self::PASSES, strict: true)));
    }

    /** @return array<string, ?string> */
    private static function checksOf(string $repository, string $head): array
    {
        $runs = [];
        $page = 0;
        do {
            $page++;
            $answer = self::answerTo("repos/{$repository}/commits/{$head}/check-runs?per_page=" . self::CHECKS_ON_A_PAGE . "&page={$page}");
            $runs = [...$runs, ...$answer['check_runs']];
        } while (count($answer['check_runs']) === self::CHECKS_ON_A_PAGE);

        // A head can be run more than once, and the last run of a name is the one GitHub asks.
        usort($runs, static fn (array $one, array $other): int => $one['id'] <=> $other['id']);

        return array_column($runs, 'conclusion', 'name');
    }

    /** @return array<mixed> */
    private static function answerTo(string $path): array
    {
        $process = proc_open(['gh', 'api', $path], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('`gh` could not be started, and it is what reads GitHub here');
        }
        $answer = (string) stream_get_contents($pipes[1]);
        $refusal = trim((string) stream_get_contents($pipes[2]));
        if (proc_close($process) !== 0) {
            throw new RuntimeException("GitHub did not answer {$path}: {$refusal}");
        }

        return json_decode($answer, associative: true, flags: JSON_THROW_ON_ERROR);
    }
}

/**
 * The parameters in force for each type of rule. Several rulesets can hold one branch, and GitHub then applies the stricter value of each.
 *
 * @param list<array{type: string, parameters?: array<string, mixed>}> $rules
 * @return array<string, array<string, mixed>>
 */
function byType(array $rules): array
{
    $inForce = [];
    foreach ($rules as $rule) {
        $parameters = $inForce[$rule['type']] ?? [];
        foreach ($rule['parameters'] ?? [] as $name => $value) {
            $parameters[$name] = match (true) {
                !isset($parameters[$name]) => $value,
                is_array($value) => [...$parameters[$name], ...$value],
                default => max($parameters[$name], $value),
            };
        }
        $inForce[$rule['type']] = $parameters;
    }

    return $inForce;
}

/**
 * @param array<string, mixed> $parameters of a `required_status_checks` rule
 * @return list<string>
 */
function contextsOf(array $parameters): array
{
    return array_values(array_unique(array_column($parameters['required_status_checks'] ?? [], 'context')));
}

/** @param list<string> $names */
function quoted(array $names): string
{
    return '`' . implode('`, `', $names) . '`';
}

/** A workflow with one job that answers for all the others reports dozens of checks beside it, and naming those says nothing. */
const NAMED_ONE_BY_ONE = 5;

const WAITS_FOR_EVER = "      A pull request without such a check waits for it for ever, and cannot be merged.\n";

/** Prints what was found about one repository, and answers whether the whole rule is in force there and can be met. */
function compare(WrittenRule $written, LiveBranch $live): bool
{
    [$two, $three] = [$written->differencesOfStepTwo($live->rules), $written->differencesOfStepThree($live->rules)];
    $required = [...contextsOf($live->rules['required_status_checks'] ?? []), ...$live->olderRulesChecks];
    $holding = $live->neverReported($required);
    $missing = $live->neverReported(array_diff($written->checks(), $required));
    $red = $live->notGreen(array_unique([...$required, ...$written->checks()]));

    echo "{$written->repository}: main is at " . substr($live->head, 0, 8) . ", with {$live->numberOfChecks()} checks reported on it\n";
    if ($live->isProtected && $live->rules === []) {
        echo "  main is protected by a rule of the older kind, which the document does not have\n"
            . '      A reader is shown the checks it requires and no more: '
            . ($live->olderRulesChecks === [] ? 'none' : quoted($live->olderRulesChecks)) . "\n";
    }

    echo $two === [] ? "  step 2 is in force: a pull request, no force push, no deletion and the required checks\n" : "  step 2 is not in force:\n";
    foreach ($two as $difference) {
        echo "      {$difference}\n";
    }
    if ($holding !== []) {
        echo '  main REQUIRES what nobody has reported on its head: ' . quoted($holding) . "\n" . WAITS_FOR_EVER;
    }
    if ($missing !== []) {
        echo '  DO NOT APPLY step 2 as it is written: it requires what nobody has reported on its head: ' . quoted($missing) . "\n" . WAITS_FOR_EVER;
    } elseif ($two !== [] && $holding === []) {
        echo "  step 2 can be applied: main's head reported each of its " . count($written->checks()) . " checks\n";
    }
    if ($red !== []) {
        echo '  not green on main, so it would hold up every merge: ' . quoted($red) . "\n";
    }
    $others = $live->reportedBeside($written->checks());
    if ($others !== []) {
        echo '  reported on it, and not a required name of the document: '
            . (count($others) > NAMED_ONE_BY_ONE ? count($others) . ' others' : quoted($others)) . "\n";
    }

    echo $three === [] ? "  step 3 is in force: one approving review, of a code owner, after the last push\n" : "  step 3 is not in force:\n";
    foreach ($three as $difference) {
        echo "      {$difference}\n";
    }
    echo "\n";

    return [...$two, ...$three, ...$holding, ...$missing, ...$red] === [];
}

function main(): int
{
    try {
        $rules = WrittenRule::inTheDocument((string) file_get_contents(dirname(__DIR__, 3) . '/' . WrittenRule::DOCUMENT));
        $isWhole = true;
        foreach ($rules as $written) {
            $isWhole = compare($written, LiveBranch::of($written->repository)) && $isWhole;
        }
    } catch (RuntimeException | \JsonException $unreadable) {
        fwrite(STDERR, 'compare-branch-protection: ' . $unreadable->getMessage() . "\n");

        return 2;
    }

    echo $isWhole
        ? 'The whole rule of ' . WrittenRule::DOCUMENT . " is in force in every repository, and each check of it is reported.\n"
        : 'The rule of ' . WrittenRule::DOCUMENT . " is not in force as it is written. Applying a step of it is an administrator's act.\n";
    echo "Who may bypass a rule is shown to administrators alone, so it was not compared: the document says nobody.\n";

    return $isWhole ? 0 : 1;
}

exit(main());
