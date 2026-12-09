<?php

namespace Tests\Unit\Localization;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * A refusal this application hands a reader is asked for in their language, not written as English in the source (I2-03, M1-09).
 *
 * The sibling instrument beside this one -- {@see NoWordIsAskedForInASpellingNoTranslatorWroteTest} -- asks whether a key `translate()`
 * is GIVEN is spelled the way the translators wrote it. It cannot see a sentence that is never given to `translate()` at all: a validator
 * message written as a plain literal is handed to the reader exactly as typed, in every locale, and no language file, no translator and no
 * spelling check is involved. 72 were on this tree when this was first measured, and the two surfaces that showed it worst were the ones a
 * seller uses to earn: the seller app's product EDIT screen answered eight refusals in English while its product ADD screen answered the
 * same eight through `translate()`, and the seller app's coupon screens answered twelve. An Arabic seller met one screen in Arabic and the
 * next, for the same rule, in English.
 *
 * **What is asked about: only a validator's messages.** A message array is the third argument of `Validator::make()`, the second of
 * `validate()`, or the body of a FormRequest's `messages()`, and this reads the lines inside those regions alone. The shape
 * `'key.rule' => 'prose'` occurs elsewhere -- `IntegrationTemplateController::availableFields()` maps `'customer.phone'` to the label
 * `'Customer Phone'`, and `PlatformHealthService` maps a figure's name to a paragraph describing it -- and neither is a refusal anybody is
 * handed. Both were false positives of a first draft that read whole files, which is why the region rule is in the instrument rather than
 * remembered.
 *
 * **A literal with no space is left alone**, because it is a language-file key (`out_of_stock`) looked up elsewhere, not prose.
 *
 * The one file deliberately exempt is named below with its reason, measured rather than assumed.
 */
class NoRefusalIsWrittenInEnglishForEveryReaderTest extends TestCase
{
    /** @var list<string> every directory whose PHP refuses a request */
    private const DIRECTORIES_THAT_REFUSE = ['app', 'Modules'];

    /**
     * The one message array left in English, with the reason it may not be translated.
     *
     * `translate()` resolves the active locale through `getDefaultLanguage()`, which reads the `language` business setting through
     * `getWebConfig()`, which runs `BusinessSetting::all()`. The installer's purchase-code step runs BEFORE that table exists, so the
     * query raises -- and `translate()`'s own try/catch wraps the language-file read, not the locale read, so the refusal would fatal the
     * installer instead of printing. The screen also has no reader language to print in: the locale is chosen after installation. Its
     * second caller, `UpdateController::updateSoftware`, runs in a booted application and would be fine; the class is shared, so the
     * safe answer is to leave both in English.
     *
     * @var array<string, string>
     */
    private const LEFT_IN_ENGLISH_ON_PURPOSE = [
        'app/Http/Requests/UpdatePurchaseCodeRequest.php'
            => 'the installer runs before business_settings exists, so translate() cannot resolve a locale there',
    ];

    public function test_no_validation_refusal_is_written_as_english_in_the_source(): void
    {
        $inEnglish = [];

        foreach ($this->filesThatRefuse() as $file) {
            $relative = $this->relativePath($file);

            if (array_key_exists($relative, self::LEFT_IN_ENGLISH_ON_PURPOSE)) {
                continue;
            }

            foreach ($this->englishRefusalsIn($file) as $line => $text) {
                $inEnglish[] = $relative . ':' . $line . '  ' . $text;
            }
        }

        sort($inEnglish);

        $this->assertSame([], $inEnglish, count($inEnglish) . ' validator message(s) are written as English literals, so every reader'
            . " is handed them in English whatever their language. Wrap each in translate():\n  " . implode("\n  ", $inEnglish));
    }

    public function test_the_file_left_in_english_on_purpose_is_still_the_installer_and_still_in_english(): void
    {
        foreach (self::LEFT_IN_ENGLISH_ON_PURPOSE as $relative => $reason) {
            $path = base_path($relative);

            $this->assertFileExists($path, $relative . ' is exempt from the rule above but is not in the tree: either the exemption or'
                . ' the path is stale.');

            $this->assertNotSame([], $this->englishRefusalsIn($path), $relative . ' is exempt because ' . $reason . ', but it now holds'
                . ' no English refusal at all. Remove the exemption rather than leave a rule nothing needs.');
        }
    }

    /**
     * The shape this rule looks for occurs outside a message array, and there it is not a refusal.
     *
     * Both files named here hold lines of the form `'a.dotted.key' => 'Some Prose'` and neither is a refusal anybody is handed: one maps a
     * template variable to the label an operator picks it by, the other maps a health figure to the paragraph describing what it counts.
     * A first draft of this instrument read whole files and reported all 27 of them. This pins the region rule that excludes them, so a
     * later loosening of the scan fails here rather than filing 27 corrections nobody needs.
     *
     * @return array<string, string>
     */
    public static function filesWhoseDottedKeysAreNotRefusals(): array
    {
        return [
            'a template variable mapped to its operator label' => ['app/Http/Controllers/Admin/IntegrationTemplateController.php'],
            'a health figure mapped to what it counts' => ['app/Services/PlatformAdmin/PlatformHealthService.php'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('filesWhoseDottedKeysAreNotRefusals')]
    public function test_a_dotted_key_outside_a_message_array_is_not_read_as_a_refusal(string $relative): void
    {
        $path = base_path($relative);

        $this->assertFileExists($path, $relative . ' is named as a file whose dotted keys are not refusals, but it is not in the tree.');

        $lines = file($path);
        $shaped = 0;

        foreach ($lines as $line) {
            if (preg_match('/^\s*\'[a-zA-Z0-9_.]+\.[a-zA-Z_]+\'\s*=>\s*$/', $line) || preg_match(
                '/^\s*\'[a-zA-Z0-9_.]+\.[a-zA-Z_]+\'\s*=>\s*\'[^\']*[a-zA-Z][^\']* [^\']*\'/',
                $line,
            )) {
                $shaped++;
            }
        }

        $this->assertGreaterThan(0, $shaped, $relative . ' no longer holds a dotted key with prose beside it, so it can no longer show'
            . ' that the region rule is what excludes such a line. Name another file that does, or drop this case.');

        $this->assertSame([], $this->englishRefusalsIn($path), $relative . ' holds ' . $shaped . ' dotted key(s) with prose beside them'
            . ' and none of them is a validator message, yet the scan reported some. The region rule has been loosened.');
    }

    /**
     * The English literals inside a file's validator message arrays, keyed by line number.
     *
     * @return array<int, string>
     */
    private function englishRefusalsIn(string $path): array
    {
        $lines = file($path);
        $found = [];

        foreach ($this->messageRegionsOf($lines) as [$from, $to]) {
            for ($i = $from; $i <= $to; $i++) {
                if (!preg_match('/^\s*\'[a-zA-Z0-9_.*\[\]]+\.[a-zA-Z_]+\'\s*=>\s*\'([^\']*[a-zA-Z][^\']*)\'/', $lines[$i], $literal)) {
                    continue;
                }

                if (!str_contains($literal[1], ' ')) {
                    continue;
                }

                $found[$i + 1] = trim($lines[$i]);
            }
        }

        return $found;
    }

    /**
     * Where a file's validator message arrays begin and end, as inclusive zero-based line spans.
     *
     * Two openings are read, because the application writes messages in two shapes and only two: `], [` on its own line opens the
     * messages argument of `Validator::make()` and of `validate()`, and `return [` inside a `messages()` method opens a FormRequest's.
     * Each is closed by the line where the bracket depth returns to zero, so a nested array of rules inside the messages does not end it.
     *
     * @param list<string> $lines
     * @return list<array{0: int, 1: int}>
     */
    private function messageRegionsOf(array $lines): array
    {
        $regions = [];
        $openedAt = null;
        $depth = 0;
        $inMessagesMethod = false;

        foreach ($lines as $i => $line) {
            if ($openedAt === null) {
                if (preg_match('/function\s+messages\s*\(/', $line)) {
                    $inMessagesMethod = true;
                    continue;
                }

                if ($inMessagesMethod && preg_match('/return\s*\[\s*$/', $line)) {
                    $openedAt = $i + 1;
                    $depth = 1;
                    $inMessagesMethod = false;
                    continue;
                }

                if (preg_match('/^\s*\],\s*\[\s*$/', $line)) {
                    $openedAt = $i + 1;
                    $depth = 1;
                }

                continue;
            }

            $depth += substr_count($line, '[') - substr_count($line, ']');

            if ($depth <= 0) {
                $regions[] = [$openedAt, $i];
                $openedAt = null;
            }
        }

        return $regions;
    }

    /** @return list<string> */
    private function filesThatRefuse(): array
    {
        $files = [];

        foreach (self::DIRECTORIES_THAT_REFUSE as $directory) {
            $root = base_path($directory);

            if (!is_dir($root)) {
                continue;
            }

            $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

            foreach ($walk as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }

        sort($files);

        return $files;
    }

    private function relativePath(string $path): string
    {
        return str_replace(base_path() . DIRECTORY_SEPARATOR, '', $path);
    }
}
