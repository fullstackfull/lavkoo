<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * How soon a one-time code may be asked for again is read from `business_settings` in ONE place, and every gate asks that place.
 *
 * Measured 2026-12-14, in the same family as card #286's page size. `otp_resend_time` was read at **46 sites across 12 files** in
 * `app/`, with three different fallbacks for the one setting:
 *
 * | shape | reads | what an absent row gave it |
 * | --- | --- | --- |
 * | `getWebConfig(name: 'otp_resend_time') ?? 60` | 15 | sixty seconds -- among them `RestAPI/v1/ConfigController`, the figure a
 *   mobile app is TOLD to count down from |
 * | `getWebConfig(...) > 0 ? getWebConfig(...) : 0` | 12 | nought: no wait at all, and the setting read twice to decide it |
 * | `getWebConfig(name: 'otp_resend_time') ?? 1` | 7 | ONE second -- five of them the server paths that refuse an early resend |
 *
 * `installation/backup/database.sql` carries no row for it, so that is the state of a fresh install, not an edge case: the app
 * showed a customer sixty seconds while the server let the next code be asked for after one. `OneTimeCodeResendInterval` now owns
 * the answer and `WHAT_THE_APPS_ARE_TOLD` is the sixty the configuration endpoint already published, so advertised and enforced are
 * the same number. {@see \Tests\Feature\Security\OneTimeCodeResendIntervalTest} drives what it answers.
 *
 * The reader here walks PHP TOKENS, so the setting's name inside a comment, a docblock or a variable name is not a read -- this
 * file's own prose names it repeatedly, the owner's docblock names it, and eight controllers hold a `$otp_resend_time` variable
 * that this census must not count. It reads its own eyes first
 * ({@see self::test_the_reader_finds_the_name_only_where_it_is_written_as_a_string()}): a census whose reader has gone blind reads
 * as green.
 */
class EveryResendIntervalComesFromTheOneOwnerTest extends TestCase
{
    /** The setting, by the name `business_settings.type` holds it under. */
    private const THE_SETTING = 'otp_resend_time';

    /** The owner: the one class that turns the stored row into an interval. */
    private const THE_OWNER = 'app/Services/Identity/OneTimeCodeResendInterval.php';

    /**
     * Every file that may write the setting's name as a string, and why each one may.
     *
     * None of the four beside the owner is a gate asking how long to wait. `ConfigController` names it as the FIELD of its
     * response -- the key a mobile app reads -- and takes the figure from the owner. `SystemLoginSetupController` shows an
     * operator the figure stored in the box they are editing and stores what they type. `OtpSetupRequest` names it as the field
     * it checks and as the key of the refusal it returns. `UpdateClass` seeds it once, in its `14.0` branch.
     */
    private const THE_FILES_THAT_MAY_NAME_IT = [
        'app/Http/Controllers/Admin/SystemSetup/SystemLoginSetupController.php',
        'app/Http/Controllers/RestAPI/v1/ConfigController.php',
        'app/Http/Requests/Admin/OtpSetupRequest.php',
        'app/Services/Identity/OneTimeCodeResendInterval.php',
        'app/Traits/UpdateClass.php',
    ];

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * Every line of this source that writes the setting's name as a string literal.
     *
     * @return array<int, int>
     */
    private function namesOfTheSetting(string $source): array
    {
        $lines = [];

        foreach (token_get_all($source) as $token) {
            if (is_array($token)
                && $token[0] === T_CONSTANT_ENCAPSED_STRING
                && trim($token[1], "'\"") === self::THE_SETTING) {
                $lines[] = $token[2];
            }
        }

        return $lines;
    }

    /** @return array<int, string> */
    private function everyPhpFile(): array
    {
        $found = [];

        foreach (['app', 'Modules'] as $directory) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->repositoryRoot() . '/' . $directory, \FilesystemIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $found[] = str_replace($this->repositoryRoot() . '/', '', $file->getPathname());
                }
            }
        }

        sort($found);

        return $found;
    }

    public function test_only_the_owner_and_the_four_screens_that_name_the_field_mention_the_setting(): void
    {
        $naming = [];

        foreach ($this->everyPhpFile() as $file) {
            $lines = $this->namesOfTheSetting((string) file_get_contents($this->repositoryRoot() . '/' . $file));

            if ($lines !== []) {
                $naming[$file] = $lines;
            }
        }

        $strangers = array_diff_key($naming, array_flip(self::THE_FILES_THAT_MAY_NAME_IT));

        $this->assertSame(
            [],
            $strangers,
            "these files read `otp_resend_time` themselves instead of asking OneTimeCodeResendInterval::seconds():\n" .
            implode("\n", array_map(
                static fn (string $file, array $lines): string => "  {$file}:" . implode(',', $lines),
                array_keys($strangers),
                $strangers,
            )),
        );

        $this->assertSame(
            self::THE_FILES_THAT_MAY_NAME_IT,
            array_keys($naming),
            'a file on the list has stopped naming the setting, so this census now proves less than it says',
        );
    }

    /** The owner is the only one of the five that asks `getWebConfig()` for it; the other four go through a repository or a key. */
    public function test_the_owner_is_the_only_file_that_asks_the_settings_table_for_it(): void
    {
        foreach (self::THE_FILES_THAT_MAY_NAME_IT as $file) {
            $source = (string) file_get_contents($this->repositoryRoot() . '/' . $file);
            $asks = str_contains($source, "getWebConfig(name: '" . self::THE_SETTING . "')")
                || str_contains($source, "getWebConfig('" . self::THE_SETTING . "')");

            $this->assertSame(
                $file === self::THE_OWNER,
                $asks,
                $file === self::THE_OWNER
                    ? 'the owner no longer reads the setting it owns'
                    : "{$file} reads the setting through getWebConfig() again instead of asking the owner",
            );
        }
    }

    /**
     * What the apps are told is what the owner answers.
     *
     * This is the whole point of the card: `ConfigController` published `?? 60` while five server gates enforced `?? 1`, so a
     * customer was shown a countdown the server did not keep. The two may not drift apart again.
     */
    public function test_the_figure_published_to_the_apps_is_the_owners_answer(): void
    {
        $source = (string) file_get_contents(
            $this->repositoryRoot() . '/app/Http/Controllers/RestAPI/v1/ConfigController.php',
        );

        $this->assertStringContainsString(
            "'otp_resend_time' => app(OneTimeCodeResendInterval::class)->seconds(),",
            $source,
            'the configuration endpoint publishes a figure of its own again, so what a customer is shown and what the server '
            . 'enforces are two numbers',
        );
    }

    /** Every file that asks the owner imports it, so no mechanical edit leaves a call that cannot resolve. */
    public function test_every_file_that_asks_the_owner_imports_it(): void
    {
        $missing = [];
        $asking = [];

        foreach ($this->everyPhpFile() as $file) {
            if ($file === self::THE_OWNER) {
                continue;
            }

            $source = (string) file_get_contents($this->repositoryRoot() . '/' . $file);

            if (!str_contains($source, 'OneTimeCodeResendInterval::class')) {
                continue;
            }

            $asking[] = $file;

            if (preg_match('/^use App\\\\Services\\\\Identity\\\\OneTimeCodeResendInterval;$/m', $source) !== 1) {
                $missing[] = $file;
            }
        }

        $this->assertSame([], $missing, 'these files call the owner without importing it: ' . implode(', ', $missing));
        $this->assertGreaterThanOrEqual(
            12,
            count($asking),
            'the twelve files that used to read the setting no longer ask the owner, so the routing has been undone',
        );
    }

    /** The reader's own check: it sees the name where it is a string and nowhere else. */
    public function test_the_reader_finds_the_name_only_where_it_is_written_as_a_string(): void
    {
        $seen = [
            'a named argument' => "<?php \$a = getWebConfig(name: 'otp_resend_time');",
            'a positional argument' => "<?php \$a = getWebConfig('otp_resend_time');",
            'a repository parameter' => "<?php \$a = \$r->getFirstWhere(params: ['type' => 'otp_resend_time'])->value;",
            'a response field' => "<?php return ['otp_resend_time' => 60];",
            'a validation rule' => "<?php return ['otp_resend_time' => 'required|numeric|min:0'];",
            'a double-quoted string' => "<?php \$a = getWebConfig(name: \"otp_resend_time\");",
        ];

        foreach ($seen as $name => $source) {
            $this->assertNotSame([], $this->namesOfTheSetting($source), "the reader no longer sees {$name}");
        }

        $blind = [
            'a line comment' => "<?php // otp_resend_time used to be read here\n\$a = 1;",
            'a docblock' => "<?php /** Was `otp_resend_time`. */\n\$a = 1;",
            'a variable of that name' => "<?php \$otp_resend_time = 60; return ['resend_time' => \$otp_resend_time];",
            'another setting' => "<?php \$a = getWebConfig(name: 'otp_expire_time');",
            'the name inside a longer string' => "<?php \$a = 'the otp_resend_time setting';",
        ];

        foreach ($blind as $name => $source) {
            $this->assertSame([], $this->namesOfTheSetting($source), "the reader reads {$name} as a mention of the setting");
        }
    }
}
