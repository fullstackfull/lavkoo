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
 * THIS IS NARROWER THAN THE CLASS IT COMES FROM, said here rather than implied. Eight other reads index a setting the same
 * way and are still unguarded: `LoginController:67`, `RestAPI/v1/ConfigController:62`, `:153` and `:154`,
 * `Web/UserProfileController:414`, `:417` and `:764`, and `RecaptchaTrait:14`. Three of those LOOK guarded and are not,
 * because the `??` binds after a cast or a comparison and so guards the result rather than the index -- measured, not
 * assumed: `(boolean) $null['k'] ?? 0` and `$null['k'] == 1 ?? 0` both warn, while `$null['k'] ?? 0` and
 * `$a ? $a['k'] : 0` do not. They are recorded as a finding in this round's handoff and are NOT asserted here, because the
 * settings they read -- recaptcha, and the three payment-method switches -- are, as far as a repository that does not carry
 * the platform dump can tell, rows the dump creates, which is a different risk from a row only an upload creates. An
 * assertion over all of them would be a test that fails on arrival.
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
