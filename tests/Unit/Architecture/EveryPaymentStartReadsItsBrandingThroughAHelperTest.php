<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * The three payment starts read the shop's name and logo through a helper that answers for a shop that has none.
 *
 * `company_name` and `company_web_logo` are written by the admin panel's website-setup screen and by nothing else -- no
 * migration and no seeder creates either row -- so on an install whose operator has not opened that screen there is no row
 * to read. `getWebConfig()` answers null for a setting with no row, and indexing null is an ErrorException under Laravel's
 * error handler, which is a 500 at the moment a customer presses pay. Two of the three starts did exactly that, and the
 * third did not, which is how it stayed invisible: the behaviour is pinned by
 * {@see \Tests\Feature\Payments\EveryPaymentStartSurvivesAMissingBrandingRowTest}, which was red on four counts before the
 * reads were changed.
 *
 * WHY A SOURCE SCAN AS WELL. The behaviour test covers the three starts that exist. This one covers the fourth: a payment
 * start written next year, in one of these same files, that reaches for the setting the short way. It reads text, so it
 * proves nothing about what the code DOES -- the behaviour test is what does that -- and the two are deliberately a pair.
 *
 * IT IS NO LONGER NARROWER THAN THE CLASS IT COMES FROM. It used to say so: eight other reads indexed a setting the same way
 * and were left, because asserting over all of them would have been a test that failed on arrival, and because the settings
 * they read -- recaptcha, and the three payment-method switches -- looked like rows the platform dump creates, a different
 * risk from a row only an upload creates. Round 23 closed every one of them, so the assertion now passes on arrival and
 * {@see test_no_read_of_a_setting_anywhere_indexes_it_without_a_guard} holds the whole application to the rule instead of
 * these two files. What became of the eight: `LoginController:67` had already stopped indexing before this round;
 * `RestAPI/v1/ConfigController` had three, and its `colors` read a fourth that this list never named, all four guarded now
 * and each driven by a case of `ConfigAnswersWithoutItsLoginSettingsTest`; `Web/UserProfileController`'s three are guarded,
 * with the tracking page of the three driven by `PagesAnswerWithoutTheirPaymentSettingsTest`; and `RecaptchaTrait` is gone,
 * being a dead copy of `RecaptchaService`, which carried the guard all along. A ninth the list never saw, in the storefront
 * partial that offers the ways to pay, is guarded too.
 *
 * WHICH FORMS COUNT AS A GUARD, measured rather than assumed, because three of those eight LOOKED guarded and were not: the
 * `??` binds after a cast or a comparison and so guards the result rather than the index. `(boolean) $null['k'] ?? 0` and
 * `$null['k'] == 1 ?? 0` both warn; `$null['k'] ?? 0`, `($null['k'] ?? 0)` and `$a ? $a['k'] : 0` do not.
 */
class EveryPaymentStartReadsItsBrandingThroughAHelperTest extends TestCase
{
    /** The file holding each payment start, and the method in it, so a moved start fails here rather than going unscanned. */
    private const STARTS = [
        'app/Http/Controllers/Customer/PaymentController.php' => ['getCustomerPaymentRequest', 'customer_add_to_fund_request'],
        'app/Traits/OrderEditManager.php' => ['payEditOrderDueByDigitalPayment'],
    ];

    /** Both halves of the branding a gateway is handed: a start that stopped sending either would also stop crashing. */
    private const BRANDING = ['business_name', 'business_logo'];

    /** Everything that can run and read a setting: the application, the modules, and both view trees. */
    private const SCANNED_TREES = ['app', 'Modules', 'resources/views', 'resources/themes'];

    public function test_no_payment_start_indexes_a_setting_it_has_not_checked(): void
    {
        $found = [];
        foreach (self::STARTS as $file => $methods) {
            foreach ($this->linesOf($file) as $number => $line) {
                if (preg_match('/getWebConfig\s*\([^)]*\)\s*\[/', $line) === 1) {
                    $found[] = $file . ':' . $number . ' ' . trim($line);
                }
            }
        }

        $this->assertSame([], $found, "A payment start indexes getWebConfig() directly. It answers null for a setting with no row, so this is a 500 for a shop that never set it. Read it through getStorageImages() for an image, or keep the whole value:\n" . implode("\n", $found));
    }

    public function test_no_payment_start_reads_a_setting_row_off_a_query_that_may_find_none(): void
    {
        $found = [];
        foreach (self::STARTS as $file => $methods) {
            foreach ($this->linesOf($file) as $number => $line) {
                if (preg_match('/BusinessSetting::[^;]*->first\(\)\s*->/', $line) === 1) {
                    $found[] = $file . ':' . $number . ' ' . trim($line);
                }
            }
        }

        $this->assertSame([], $found, "A payment start reads a property off BusinessSetting::...->first(), which is null when the row is absent. getWebConfig() answers the same value from the cached table and answers null instead of raising:\n" . implode("\n", $found));
    }

    /** Anti-vacuity: the files are the ones that carry the starts, and they still hand a gateway both halves of the branding. */
    public function test_the_files_scanned_are_the_payment_starts_and_they_still_send_the_branding(): void
    {
        foreach (self::STARTS as $file => $methods) {
            $source = $this->sourceOf($file);
            foreach ($methods as $method) {
                $this->assertStringContainsString('function ' . $method . '(', $source, "{$file} no longer holds {$method}: the scan above is no longer reading a payment start.");
            }
            foreach (self::BRANDING as $key) {
                $this->assertStringContainsString("'" . $key . "' =>", $source, "{$file} no longer sends {$key} to a gateway, so this scan guards nothing.");
            }
        }
    }

    /**
     * Every index of a setting in the application, not only the payment starts.
     *
     * The shape is the one the two scans above look for, applied to every file that can run: a `getWebConfig()` or
     * `getLoginConfig()` call followed by `[`. A line counts as guarded when the index itself is the left operand of a `??`,
     * or when the same line tests the value before indexing it -- the two forms measured in this class's docblock. A cast or
     * a comparison between the index and the `??` does not count, because that is the mistake this guard exists to catch.
     */
    public function test_no_read_of_a_setting_anywhere_indexes_it_without_a_guard(): void
    {
        $bare = [];
        foreach (self::SCANNED_TREES as $tree) {
            foreach ($this->phpFilesUnder($tree) as $file) {
                foreach (explode("\n", (string) file_get_contents($file)) as $index => $line) {
                    if (preg_match('/get(?:WebConfig|LoginConfig)\s*\([^)]*\)\s*\[/', $line) !== 1) {
                        continue;
                    }
                    if (preg_match('/\)\s*\[[^\]]*\]\s*\?\?/', $line) === 1) {
                        continue;
                    }
                    if (preg_match('/get(?:WebConfig|LoginConfig)\s*\([^)]*\)\s*\?/', $line) === 1) {
                        continue;
                    }
                    $bare[] = $this->repositoryPathOf($file) . ':' . ($index + 1) . ' ' . trim($line);
                }
            }
        }
        sort($bare);

        $this->assertSame([], $bare, "A setting is indexed with nothing in front of it. getWebConfig() and getLoginConfig() both answer null for a row that is not there, and indexing null is a 500 under this application's error handler. Write the index as the left operand of ?? -- `getWebConfig(name: 'x')['k'] ?? 0`, with the parentheses INSIDE any cast:\n" . implode("\n", $bare));
    }

    /** Anti-vacuity for the scan above: the trees it walks exist and hold the guarded reads it is meant to be reading. */
    public function test_the_trees_scanned_hold_the_reads_this_guard_is_about(): void
    {
        $guarded = 0;
        foreach (self::SCANNED_TREES as $tree) {
            $this->assertDirectoryExists(dirname(__DIR__, 3) . '/' . $tree, "{$tree} is not in the tree, so the scan above walks nothing.");
            foreach ($this->phpFilesUnder($tree) as $file) {
                $guarded += preg_match_all('/get(?:WebConfig|LoginConfig)\s*\([^)]*\)\s*\[/', (string) file_get_contents($file));
            }
        }

        $this->assertGreaterThanOrEqual(10, $guarded, 'The trees hold almost no indexed setting read at all, so a scan that finds none unguarded proves nothing.');
    }

    /** @return array<int, string> absolute paths */
    private function phpFilesUnder(string $tree): array
    {
        $files = [];
        $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/' . $tree));
        foreach ($walk as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    private function repositoryPathOf(string $absolute): string
    {
        return str_replace(dirname(__DIR__, 3) . '/', '', $absolute);
    }

    private function sourceOf(string $file): string
    {
        $path = dirname(__DIR__, 3) . '/' . $file;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    /** @return array<int, string> one-based line number => line */
    private function linesOf(string $file): array
    {
        $lines = [];
        foreach (explode("\n", $this->sourceOf($file)) as $index => $line) {
            $lines[$index + 1] = $line;
        }

        return $lines;
    }
}
