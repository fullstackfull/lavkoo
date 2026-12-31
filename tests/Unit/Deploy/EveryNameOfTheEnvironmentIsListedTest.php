<?php

namespace Tests\Unit\Deploy;

use PHPUnit\Framework\TestCase;

/** Whoever sets a shop up reads one list of the names `.env` may hold. It is built from the code, so a new name is on it or this is red. */
class EveryNameOfTheEnvironmentIsListedTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function test_the_list_is_what_the_code_reads_today(): void
    {
        exec('cd ' . escapeshellarg(self::ROOT) . ' && php docs/gcc/tools/build_environment_register.php --check', $said, $code);

        $this->assertSame(0, $code, 'Build it again: php docs/gcc/tools/build_environment_register.php');
    }

    public function test_it_holds_every_name_a_plain_search_of_the_configuration_finds_and_no_value(): void
    {
        $list = (string) file_get_contents(self::ROOT . '/docs/operations/environment.md');
        $found = 0;

        foreach (glob(self::ROOT . '/config/*.php') as $file) {
            preg_match_all('/^[^*\/]*?\benv\(\s*[\'"]([A-Z][A-Z0-9_]+)[\'"]/m', (string) file_get_contents($file), $names);
            foreach ($names[1] as $name) {
                $this->assertStringContainsString("- `$name`", $list, basename($file));
                $found++;
            }
        }

        $this->assertGreaterThan(300, $found);
        $this->assertDoesNotMatchRegularExpression('/`[A-Z][A-Z0-9_]+=/', $list);
    }
}
