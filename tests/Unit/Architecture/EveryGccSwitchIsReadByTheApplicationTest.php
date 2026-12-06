<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Every setting `config/gcc.php` declares is read by code a request, a command or a job can reach.
 *
 * This programme ships its behaviour behind switches that default to today's behaviour, which is the right discipline and has one
 * failure mode of its own: a switch can be declared, documented, covered by its own tests, and read by nothing the application
 * runs. The feature is then finished in every visible way and does nothing, and the next person turns the switch on and watches
 * nothing happen. The postal-code rule of H1-05 was one step from exactly that -- the service and its switch were written, and
 * `zip` was not forwarded by the REST field list or the website's input builder, so the rule was unreachable by every real
 * address until a test drove the save path instead of the reader.
 *
 * So the question this asks is not whether a key exists or whether a test sets it; it is whether any code OUTSIDE the
 * configuration and the test tree names it. **tests/ is deliberately not searched**: a switch whose only reader is its own test
 * is the defect, not the proof.
 *
 * A key is reached when it, or any ancestor of it, is named -- `config('gcc.payments.capabilities.gateways')` is how a whole
 * table of per-market gateway rows is read, and demanding that every leaf of such a table appear verbatim would measure
 * spelling rather than wiring.
 *
 * A table read with a COMPUTED suffix counts the same way, and the trailing dot is what says so:
 * `config("gcc.platform_admin.{$key}")` and `config('gcc.identity.one_time_code_lifetime.' . $kind)` leave
 * `gcc.platform_admin.` and `gcc.identity.one_time_code_lifetime.` in the source, and the code behind them really can read any
 * key in that table. The price is named rather than hidden: inside such a table this test cannot tell a leaf nobody reads from
 * one that is read, so it answers for the TABLE being wired and not for every row of it.
 *
 * `gcc.tests.*` is the harness's own subtree, named as such in its own path, and is not an exception list: nothing under it
 * describes platform behaviour, so nothing under it should be read by the platform.
 *
 * **The fix for a key this test names is to wire it or to delete it**, which is why there is no allow list.
 */
class EveryGccSwitchIsReadByTheApplicationTest extends TestCase
{
    /** Where code the application actually runs lives. `tests` is absent on purpose; see the class docblock. */
    private const ROOTS_THE_APPLICATION_RUNS = ['app', 'routes', 'database', 'Modules', 'resources/views', 'bootstrap'];

    /** The harness's own subtree of the file: declared by its path, so it is skipped by rule rather than by name. */
    private const THE_HARNESSES_OWN_SUBTREE = 'tests';

    public function test_no_gcc_setting_is_declared_where_only_a_test_can_reach_it(): void
    {
        $declared = $this->leafKeysOf($this->theGccConfiguration());
        $this->assertNotEmpty($declared, 'the configuration read as empty, so this test is measuring nothing');

        $named = $this->everyGccKeyTheApplicationNames();
        $this->assertNotEmpty($named, 'the scan found no reference to any gcc setting at all, so it is measuring nothing');

        $unread = array_values(array_filter(
            $declared,
            fn (string $key): bool => !$this->isUnderTheHarnessesSubtree($key) && !$this->isNamed($key, $named),
        ));

        $this->assertSame([], $unread, "a gcc setting is declared that no code the application runs reads. Wire it to the path it is "
            . "meant to change, or delete it -- do not add it to a list here:\n - " . implode("\n - ", $unread));
    }

    /**
     * The scanner finds a key that is there and does not find one that is not.
     *
     * Without this the test above passes whenever the scan returns everything or the match is loose, which is how an architecture
     * guard comes to assert nothing while staying green.
     */
    public function test_the_scan_answers_for_a_key_that_is_read_and_refuses_one_that_is_invented(): void
    {
        $named = $this->everyGccKeyTheApplicationNames();

        $this->assertTrue(
            $this->isNamed('storefronts.enabled', $named),
            'the switch the whole storefront chain hangs on reads as unreferenced, so the scan is not finding what is there',
        );
        $this->assertFalse(
            $this->isNamed('a_setting_no_release_has_ever_declared', $named),
            'an invented key reads as referenced, so the scan is matching too loosely to mean anything',
        );
        $this->assertFalse(
            $this->isNamed('storefronts', ['gcc.storefronts_enabled_by_mistake']),
            'a longer key answered for a shorter one, so a prefix of a different setting would count as this one being read',
        );
        $this->assertTrue(
            $this->isNamed('identity.one_time_code_lifetime.code_minutes', $named),
            'a key the code reads with a computed suffix reads as unreferenced, so every such table would be reported wrongly',
        );
    }

    /** @return array<string, mixed> */
    private function theGccConfiguration(): array
    {
        $root = dirname(__DIR__, 3);

        // Loaded without booting the framework: `env()` is the only thing the file needs and every value it returns here is the
        // shipped default, which is exactly the shape this test is about.
        if (!function_exists('env')) {
            require $root . '/vendor/laravel/framework/src/Illuminate/Foundation/helpers.php';
        }

        $config = require $root . '/config/gcc.php';

        return is_array($config) ? $config : [];
    }

    /**
     * Every path in the file that holds a value rather than another table of settings.
     *
     * A list is a value: `['SA' => ..., 'AE' => ...]` is a table and is walked into, while `['SA', 'AE']` is one setting's
     * answer and is not.
     *
     * @param  array<string, mixed>  $node
     * @return list<string>
     */
    private function leafKeysOf(array $node, string $prefix = ''): array
    {
        $leaves = [];

        foreach ($node as $key => $value) {
            if (!is_string($key)) {
                continue;
            }

            $path = $prefix === '' ? $key : $prefix . '.' . $key;

            if (is_array($value) && $value !== [] && array_keys($value) !== range(0, count($value) - 1)) {
                $leaves = array_merge($leaves, $this->leafKeysOf($value, $path));

                continue;
            }

            $leaves[] = $path;
        }

        return $leaves;
    }

    /**
     * Every `gcc.<something>` the application's own code names, read in one pass.
     *
     * @return list<string>
     */
    private function everyGccKeyTheApplicationNames(): array
    {
        $root = dirname(__DIR__, 3);
        $roots = array_values(array_filter(
            self::ROOTS_THE_APPLICATION_RUNS,
            fn (string $dir): bool => is_dir($root . '/' . $dir),
        ));

        $command = sprintf(
            'cd %s && grep -rhoI --include=%s --include=%s -E %s %s 2>/dev/null',
            escapeshellarg($root),
            escapeshellarg('*.php'),
            escapeshellarg('*.blade.php'),
            escapeshellarg('gcc\.[A-Za-z0-9_.]+'),
            implode(' ', array_map('escapeshellarg', $roots)),
        );

        $found = array_map(
            // A computed suffix leaves the table's own path and a trailing dot; the dot is the evidence of the computed read.
            static fn (string $token): string => rtrim(trim($token), '.'),
            explode("\n", (string) shell_exec($command)),
        );

        return array_values(array_unique(array_filter($found)));
    }

    /** A key is read when it, or any table it sits in, is named. @param list<string> $named */
    private function isNamed(string $key, array $named): bool
    {
        $parts = explode('.', $key);

        for ($depth = count($parts); $depth >= 1; $depth--) {
            if (in_array('gcc.' . implode('.', array_slice($parts, 0, $depth)), $named, true)) {
                return true;
            }
        }

        return false;
    }

    private function isUnderTheHarnessesSubtree(string $key): bool
    {
        return $key === self::THE_HARNESSES_OWN_SUBTREE || str_starts_with($key, self::THE_HARNESSES_OWN_SUBTREE . '.');
    }
}
