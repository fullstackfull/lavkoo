<?php

namespace Tests\Unit\Architecture;

use App\Services\Platform\PolicyRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Every operating rule `PolicyRegistry` offers an operator is named by code that applies it.
 *
 * This platform declares its tunable behaviour in two places, and {@see EveryGccSwitchIsReadByTheApplicationTest} covers one of
 * them: the switches of `config/gcc.php`, which a release turns on. The other is this registry, whose keys are the rules an
 * OPERATOR tunes from the admin panel at any time -- `PlatformPolicyController` renders every group of it generically, saves
 * through `Policy::save()`, and stores the answer in `business_settings`. A key therefore reaches a real screen with a real
 * label and a real bound the moment it is declared here, whether or not anything reads it back.
 *
 * Which is exactly what had happened. ROUND 20 measured the 73 keys against the tree and found two:
 *
 * - `api_requests_per_minute`, labelled "api_requests_allowed_per_minute_per_client", was read by one rate limiter that NO route
 *   declared, while the `api` middleware group carried a literal ceiling of its own;
 * - `payout_holding_days`, "days an earning is held before it becomes available", was named by no file outside the registry at
 *   all. An operator could promise their sellers a fourteen-day hold on the finance tab, save it, read it back on the screen --
 *   and every earning still matured on the category's return window alone.
 *
 * Both are the same failure as H1-05's postal-code rule and of every unread `gcc.*` switch: a feature that is finished in every
 * visible way and does nothing. It is worse here than there, because a release switch is read by the people who ship it while a
 * policy is read by a person running a marketplace, who has no way to tell a figure that works from a figure that does not.
 *
 * **tests/ is deliberately not searched, and neither is `resources/views`.** A rule whose only reader is its own test is the
 * defect rather than the proof; and a screen that PRINTS a figure has not applied it -- the registry's own screen prints all 73
 * by itself. What this asks is whether code a request, a command or a job runs names the key.
 *
 * **The fix for a key this test names is to apply it or to delete it**, which is why there is no allow list. A key whose
 * behaviour the owner has not decided yet does not belong on an operator's screen in the meantime.
 */
class EveryPolicyTheRegistryOffersIsAppliedByTheApplicationTest extends TestCase
{
    /**
     * Where code the application actually runs lives.
     *
     * `tests` and `resources/views` are absent on purpose; see the class docblock.
     */
    private const ROOTS_THE_APPLICATION_RUNS = ['app', 'routes', 'database', 'Modules', 'bootstrap'];

    /** The declaration itself, which names every key by definition and so can never be the evidence that one is applied. */
    private const THE_DECLARATION_ITSELF = 'PolicyRegistry.php';

    public function test_no_policy_is_offered_to_an_operator_that_no_code_applies(): void
    {
        $declared = array_keys(PolicyRegistry::definitions());
        $this->assertNotEmpty($declared, 'the registry read as empty, so this test is measuring nothing');

        $named = $this->everyPolicyKeyTheApplicationNames($declared);
        $this->assertNotEmpty($named, 'the scan found no reference to any policy at all, so it is measuring nothing');

        $unapplied = array_values(array_diff($declared, $named));

        $this->assertSame([], $unapplied, 'a policy is offered on the operator\'s own screen that no code the application runs '
            . "names. Apply it where it belongs or take it off the screen -- do not add it to a list here:\n - "
            . implode("\n - ", $unapplied));
    }

    /**
     * The scanner finds a key that is there and does not find one that is not.
     *
     * Without this the test above passes whenever the scan returns everything or the match is loose, which is how an
     * architecture guard comes to assert nothing while staying green.
     */
    public function test_the_scan_answers_for_a_policy_that_is_applied_and_refuses_one_that_is_invented(): void
    {
        $declared = array_keys(PolicyRegistry::definitions());

        $this->assertContains(
            'payout_minimum_amount',
            $this->everyPolicyKeyTheApplicationNames($declared),
            'the smallest payout a seller may ask for reads as unapplied, though two controllers build their rule from it, '
            . 'so the scan is not finding what is there',
        );
        $this->assertNotContains(
            'a_policy_no_release_has_ever_declared',
            $this->everyPolicyKeyTheApplicationNames(['a_policy_no_release_has_ever_declared']),
            'an invented key reads as applied, so the scan is matching something other than the key',
        );
        $this->assertNotContains(
            'payout_minimum',
            $this->everyPolicyKeyTheApplicationNames(['payout_minimum']),
            'a key answered for a longer identifier that merely begins with it, so half a name would count as the whole',
        );
        $this->assertSame(
            [],
            $this->keysNamedIn("<?php\n// payout_holding_days is explained here and applied nowhere.\n\$x = 1;\n", ['payout_holding_days']),
            'a key quoted in a comment reads as applied, which is how the first draft of this test stayed green on its own defect',
        );
        $this->assertSame(
            ['payout_holding_days'],
            $this->keysNamedIn("<?php\n\$held = \$policy->int('payout_holding_days');\n", ['payout_holding_days']),
            'and the same key in code reads as unapplied, so the comment rule has gone too far',
        );
    }

    /**
     * The key-matching half of the scan, applied to source given here rather than to the tree.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function keysNamedIn(string $source, array $keys): array
    {
        $code = $this->withoutComments($source);

        return array_values(array_filter(
            $keys,
            fn (string $key): bool => preg_match('/(?<![A-Za-z0-9_])' . preg_quote($key, '/') . '(?![A-Za-z0-9_])/', $code) === 1,
        ));
    }

    /**
     * Which of these keys the application's own code names, as whole identifiers IN ITS CODE, read in two passes.
     *
     * **A comment that quotes a key is not an application of it**, and the first draft of this test counted one: the writer
     * that applies `payout_holding_days` explains itself in a docblock above the line that reads it, so taking the read away
     * left the name in the comment and this scan stayed green on the very defect it was written for. Card 276 is the same
     * lesson one surface over -- the migration register counted any file that mentioned a column name, comments included. So
     * the comments are stripped with `token_get_all()` and the match is made against what is left.
     *
     * Two passes rather than one because tokenising every PHP file of the tree costs more than this suite should spend: `grep`
     * narrows it to the few files that name a key at all, and only those are read.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function everyPolicyKeyTheApplicationNames(array $keys): array
    {
        $root = dirname(__DIR__, 3);
        $pattern = '\\b(' . implode('|', array_map(static fn (string $key): string => preg_quote($key, '/'), $keys)) . ')\\b';

        $named = [];
        foreach ($this->filesThatMightName($root, $pattern) as $relative) {
            $code = $this->withoutComments((string) file_get_contents($root . '/' . $relative));

            foreach ($keys as $key) {
                if (in_array($key, $named, true)) {
                    continue;
                }

                if (preg_match('/(?<![A-Za-z0-9_])' . preg_quote($key, '/') . '(?![A-Za-z0-9_])/', $code) === 1) {
                    $named[] = $key;
                }
            }
        }

        return $named;
    }

    /**
     * The files of the application that name any of these keys anywhere, comments included: the candidates, not the answer.
     *
     * @return list<string>
     */
    private function filesThatMightName(string $root, string $pattern): array
    {
        $roots = array_values(array_filter(
            self::ROOTS_THE_APPLICATION_RUNS,
            static fn (string $directory): bool => is_dir($root . '/' . $directory),
        ));

        $command = sprintf(
            'cd %s && grep -rlI --include=%s --exclude=%s -E %s %s 2>/dev/null',
            escapeshellarg($root),
            escapeshellarg('*.php'),
            escapeshellarg(self::THE_DECLARATION_ITSELF),
            escapeshellarg($pattern),
            implode(' ', array_map('escapeshellarg', $roots)),
        );

        return array_values(array_filter(array_map('trim', explode("\n", (string) shell_exec($command)))));
    }

    /** The source with every comment and docblock replaced by a newline, so a key quoted in prose is not read as code. */
    private function withoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $code .= "\n";

                continue;
            }

            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }
}
