<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The storefront runbook still states the four things an operator needs, and everything it tells them to run or read still exists
 * (GCC-02/03, GCC-11).
 *
 * The criterion asks for a runbook stating the preconditions, the order of the migrations, the kill switch and what to watch. A document
 * satisfies that on the day it is written and stops satisfying it silently: a command gets renamed, a config key moves, a test it names as
 * the pin of a behaviour is deleted, and the runbook still READS like a runbook while being impossible to follow. So nothing here quotes
 * the document at itself -- every check recomputes against the tree:
 *
 *   - every `gcc:` command it tells an operator to run has to be declared by a command class;
 *   - every `gcc.` config key it names has to resolve in `config/gcc.php`, with `<CC>` standing for a configured country;
 *   - every `...Test` it names as pinning a behaviour has to be a file under `tests/`.
 *
 * And one check is about the content rather than the references, because this document's own history is the reason it exists: the flag was
 * read as a kill switch, and turning it off with a second market's rows in the database merges every country's catalogue into the Saudi
 * one. The runbook has to keep SAYING that the flag is not a kill switch and keep naming what closes a market instead, or an operator
 * reading it reaches for the one lever that does the damage.
 *
 * Teeth, each confirmed red before this was committed: a renamed command in the preconditions; `gcc.storefronts.countries` changed to a key
 * that is not in the configuration; `StorefrontKillSwitchTest` renamed in the text; the sentence that the flag is not a kill switch removed;
 * the "What to watch" heading removed; the line saying nothing was run on the pilot removed.
 */
class TheStorefrontRunbookStillTellsAnOperatorWhatToDoTest extends TestCase
{
    private const RUNBOOK = 'docs/gcc/STOREFRONT_FLAG_RUNBOOK.md';

    /** The four things the criterion asks for, and the heading each is stated under. */
    private const WHAT_AN_OPERATOR_NEEDS = [
        'the preconditions' => '## Before turning it on',
        'the order of the migrations' => '## Before turning it on',
        'how a market is closed' => '## Switching a country off',
        'what to watch' => '## What to watch',
    ];

    /** A section that says one word under its heading is a heading, not a statement. */
    private const A_SECTION_THAT_SAYS_SOMETHING = 300;

    private function runbook(): string
    {
        $path = dirname(__DIR__, 3) . '/' . self::RUNBOOK;
        $this->assertFileExists($path, 'the runbook the criterion is about is gone');

        return (string) file_get_contents($path);
    }

    /** The body under one heading, up to the next heading of the same level. */
    private function sectionOf(string $heading): string
    {
        $runbook = $this->runbook();
        $start = strpos($runbook, $heading . "\n");
        $this->assertNotFalse($start, "the runbook no longer carries the heading {$heading}, so it no longer states what lived under it");

        $body = substr($runbook, $start + strlen($heading));
        $next = strpos($body, "\n## ");

        return $next === false ? $body : substr($body, 0, $next);
    }

    public function test_the_runbook_states_each_of_the_four_things_an_operator_needs(): void
    {
        foreach (self::WHAT_AN_OPERATOR_NEEDS as $what => $heading) {
            $this->assertGreaterThan(
                self::A_SECTION_THAT_SAYS_SOMETHING,
                strlen(trim($this->sectionOf($heading))),
                "the runbook's section on {$what} is now too short to state it",
            );
        }
    }

    public function test_the_preconditions_are_a_list_and_one_of_them_is_the_order_the_migrations_go_in(): void
    {
        $preconditions = $this->sectionOf(self::WHAT_AN_OPERATOR_NEEDS['the preconditions']);
        $this->assertGreaterThanOrEqual(
            5,
            preg_match_all('/^\d+\. \*\*/m', $preconditions),
            'the preconditions are no longer a numbered list of stated conditions',
        );

        $ordered = array_values(array_filter(
            preg_split('/^(?=\d+\. )/m', $preconditions) ?: [],
            static fn (string $item): bool => str_contains($item, 'in order'),
        ));
        $this->assertNotSame([], $ordered, 'no precondition states the order anything goes in, which is one of the four things the criterion asks for');
        $this->assertGreaterThanOrEqual(
            5,
            preg_match_all('/#\d+/', implode('', $ordered)),
            'the precondition that states an order no longer names the changes that go in it',
        );
    }

    public function test_every_command_the_runbook_tells_an_operator_to_run_exists(): void
    {
        preg_match_all('/`?(gcc:[a-z0-9:-]+)/', $this->runbook(), $named);
        $commands = array_values(array_unique($named[1]));
        $this->assertNotSame([], $commands, 'the runbook names no command of this programme at all');

        $declared = $this->everySignatureDeclaredByACommandClass();
        foreach ($commands as $command) {
            $this->assertContains(
                $command,
                $declared,
                "the runbook tells an operator to run {$command} and no command class declares it, so the runbook cannot be followed",
            );
        }
    }

    /** @return list<string> the command name of every `$signature` any console command declares */
    private function everySignatureDeclaredByACommandClass(): array
    {
        $signatures = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/app/Console/Commands'));

        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                preg_match_all('/\$signature\s*=\s*\x27([^\x27\s{]+)/', (string) file_get_contents($file->getPathname()), $declared);
                $signatures = [...$signatures, ...$declared[1]];
            }
        }

        return array_values(array_unique($signatures));
    }

    public function test_every_config_key_the_runbook_names_is_a_key_the_configuration_has(): void
    {
        $configuration = require dirname(__DIR__, 3) . '/config/gcc.php';
        $aConfiguredCountry = array_key_first($configuration['storefronts']['countries']);

        preg_match_all('/`(gcc\.[a-z0-9_.]+(?:<CC>)?[a-z0-9_.]*)`/', $this->runbook(), $named);
        $keys = array_values(array_unique($named[1]));
        $this->assertNotSame([], $keys, 'the runbook names no configuration key at all');

        foreach ($keys as $key) {
            $path = explode('.', substr(str_replace('<CC>', (string) $aConfiguredCountry, $key), strlen('gcc.')));
            $value = $configuration;
            foreach ($path as $step) {
                $this->assertIsArray($value, "the runbook names {$key} and the configuration has nothing under it");
                $this->assertArrayHasKey($step, $value, "the runbook names {$key} and the configuration has no such key, so an operator setting it sets nothing");
                $value = $value[$step];
            }
        }
    }

    public function test_every_test_the_runbook_says_pins_a_behaviour_exists(): void
    {
        preg_match_all('/`([A-Z][A-Za-z0-9]*Test)`/', $this->runbook(), $named);
        $pins = array_values(array_unique($named[1]));
        $this->assertNotSame([], $pins, 'the runbook names no test as the pin of any behaviour it describes');

        foreach ($pins as $pin) {
            $this->assertNotSame(
                [],
                glob(dirname(__DIR__, 3) . '/tests/**/**/' . $pin . '.php') ?: glob(dirname(__DIR__, 3) . '/tests/**/' . $pin . '.php') ?: [],
                "the runbook says {$pin} pins a behaviour it describes and there is no such file",
            );
        }
    }

    public function test_the_runbook_still_says_the_flag_is_not_a_kill_switch_and_names_what_closes_a_market_instead(): void
    {
        $closing = $this->sectionOf(self::WHAT_AN_OPERATOR_NEEDS['how a market is closed']);

        $this->assertStringContainsString(
            'not a kill switch',
            $closing,
            'the runbook has stopped saying that the flag is not a kill switch, which is the one sentence that keeps an operator off the lever that merges every country catalogue into the Saudi one',
        );
        $this->assertStringContainsString('.active', $closing, 'the runbook no longer names the per-country setting that does close a market');
        $this->assertStringContainsString('gcc:storefront:safety', $closing, 'the runbook no longer names the command that says whether the platform is in the state where the flag must not be turned off');
    }

    public function test_the_runbook_still_says_nothing_in_it_was_run_on_the_pilot_or_on_production(): void
    {
        $this->assertMatchesRegularExpression(
            '/Nothing here has been run on the pilot server or on production/',
            $this->runbook(),
            'the runbook has stopped saying that nothing in it was run on a real server, which is the sentence that keeps it a plan rather than a report',
        );
    }
}
