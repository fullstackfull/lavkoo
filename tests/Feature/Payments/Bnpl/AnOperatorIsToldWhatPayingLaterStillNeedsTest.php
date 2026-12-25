<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Services\Payments\ThreeDecimalGateways;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\DrivesABnplPayment;
use Tests\Support\DrivesTheWebsitesPaymentPage;
use Tests\TestCase;

/**
 * `php artisan payment:check` is where an operator reads whether a payment can be taken, so it is where they read where paying later is offered and
 * what is still missing in every other market (D2-09, first criterion). What it says is {@see \App\Services\Payments\Bnpl\BnplEligibility}'s own answer, the
 * one a checkout gets, so the report and the checkout cannot disagree.
 */
class AnOperatorIsToldWhatPayingLaterStillNeedsTest extends TestCase
{
    use DrivesABnplPayment;
    use DrivesTheWebsitesPaymentPage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dropTheAccountsWithTheProvider();
        $this->theGatewaysThePlatformOffers([self::GATEWAY]);
    }

    protected function tearDown(): void
    {
        $this->dropTheAccountsWithTheProvider();

        parent::tearDown();
    }

    /** @return array{int, string} the exit code and what was printed */
    private function report(?string $gateway = null): array
    {
        return [Artisan::call('payment:check', array_filter(['gateway' => $gateway])), Artisan::output()];
    }

    private function whatItSaysOf(string $gateway, string $country): string
    {
        [, $printed] = $this->report();
        $this->assertSame(1, preg_match("/^  {$gateway} in {$country}, in (.+)$/m", $printed, $line), $printed);

        return trim($line[1]);
    }

    public function test_with_the_switch_as_it_ships_the_report_is_the_report_of_the_platforms_own_gateways(): void
    {
        $before = $this->report();
        $this->assertStringContainsString(self::GATEWAY, $before[1]);
        $this->assertStringNotContainsStringIgnoringCase('pay later', $before[1]);

        $this->theProviderConfirmed(country: 'KW', currency: 'KWD', minimum: '10.000', maximum: '500.000');
        $this->anAccountWithTheProvider('KW');
        $this->aProvider();

        $this->assertSame($before, $this->report());
        // Asked by name, it is a gateway with no settings row, as it always was.
        [$code, $printed] = $this->report('tabby');
        $this->assertSame(1, $code);
        $this->assertStringContainsString("No configuration row exists for 'tabby'", $printed);
    }

    public function test_each_market_is_told_the_first_thing_that_is_missing_in_the_money_it_trades_in(): void
    {
        $this->buyNowPayLaterIsPrepared();
        $this->assertSame('KWD: not offered: this storefront has no active account of its own with this gateway', $this->whatItSaysOf('tabby', 'KW'));

        $this->anAccountWithTheProvider('KW');
        $this->assertSame('KWD: not offered: the entry does not carry confirmed true', $this->whatItSaysOf('tabby', 'KW'));

        $this->theProviderConfirmed(country: 'KW', currency: 'KWD', minimum: '10.000', maximum: '500.000');
        config(['gcc.payments.bnpl.amount_ranges' => []]);
        $this->assertSame('KWD: not offered: no amount range is recorded for this gateway in this market', $this->whatItSaysOf('tabby', 'KW'));

        $this->theProviderConfirmed(country: 'KW', currency: 'KWD', minimum: '10.000', maximum: '500.000');
        $this->nothingSpeaksToTheProvider();
        $this->assertSame('KWD: not offered: no adapter is registered for this gateway', $this->whatItSaysOf('tabby', 'KW'));

        $this->aProvider();
        config([ThreeDecimalGateways::SETTING => []]);
        $this->assertSame('KWD: not offered: nobody has verified this gateway for a currency of three decimals', $this->whatItSaysOf('tabby', 'KW'));

        $this->aProvider();
        $this->assertSame('KWD: offered, within the recorded amounts', $this->whatItSaysOf('tabby', 'KW'));
        // What one market has says nothing about its neighbour, or about the other provider in the same one.
        $this->assertSame('SAR: not offered: this storefront has no active account of its own with this gateway', $this->whatItSaysOf('tabby', 'SA'));
        $this->assertSame('KWD: not offered: this storefront has no active account of its own with this gateway', $this->whatItSaysOf('tamara', 'KW'));
    }

    /** What is missing is offered to nobody, so it is work to do and not a checkout that refuses somebody. */
    public function test_what_is_missing_does_not_fail_the_check_a_deploy_may_wait_for(): void
    {
        $platform = $this->report();
        $this->buyNowPayLaterIsPrepared();

        [$code, $printed] = $this->report();

        $this->assertSame($platform[0], $code);
        $this->assertStringStartsWith($platform[1], $printed, 'and the report of the platform\'s own gateways is the one it was');
        $this->assertStringContainsString('through the test accounts of the companies', $printed);
    }

    public function test_asked_about_one_provider_it_answers_about_that_one_and_never_with_a_credential(): void
    {
        $this->buyNowPayLaterIsPrepared();
        $this->theProviderConfirmed(country: 'KW', currency: 'KWD', minimum: '10.000', maximum: '500.000');
        $this->anAccountWithTheProvider('KW');
        $this->aProvider();

        [$code, $printed] = $this->report('Tabby');

        $this->assertSame(0, $code);
        $this->assertSame(6, preg_match_all('/^  tabby in [A-Z]{2}, in [A-Z]{3}: /m', $printed), $printed);
        $this->assertStringNotContainsString('tamara', $printed);
        $this->assertStringNotContainsString('No configuration row', $printed, 'there is no row to save for it');
        $this->assertStringNotContainsString('the test key of KW', $printed);
    }
}
