<?php

namespace Tests\Feature\Wallet;

use App\Http\Controllers\Customer\PaymentController;
use App\Utils\Convert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

/**
 * The wallet top-up asked that an amount be THERE, never that it be a number -- and nothing below it ever asked again.
 *
 * `Customer/PaymentController::customer_add_to_fund_request()` validated `'amount' => 'required'`. Every reader under it converts
 * rather than refuses: `Convert::usdPaymentModule()` -> `WhatAPaymentIsWorth::storedUnitsFor()` ends in `floatval($amount)`, which
 * reads what it can and returns 0.0 for the rest. So a figure that is not a number was never rejected; it was re-read as a different
 * figure, and every refusal, conversion and gateway call below worked on that different figure.
 *
 * The unbounded-figure register excused this field with "refused unless it is between the minimum_add_fund_amount and
 * maximum_add_fund_amount settings". That is true, and it is why the hole was invisible: `"1,000"` is `1.0`, which is INSIDE any sane
 * range, so the range check cannot see it. The customer names a thousand on the form, the shop starts a top-up for one, and the
 * gateway is asked for one. `test_the_figure_was_being_re_read_rather_than_refused` measures that reading, so the defect is on record
 * as arithmetic rather than as an argument -- the conversion itself is unchanged and still does exactly this with the text it is given.
 *
 * The second half is the unconfigured shop. `minimum_add_fund_amount` and `maximum_add_fund_amount` are `nullable` on the admin
 * screen that writes them, and the handler reads each as `?? 0`, so a shop whose customer-settings screen has never been saved has
 * the range `0..0` -- and `0 >= 0 && 0 <= 0` passes. A word, which floatval reads as 0.0, therefore STARTED a top-up for nothing.
 * A floor of one coin is what closes that: the smallest one of the currency the amount is typed in, 0.01 of a riyal and 0.001 of a dinar.
 *
 * `required|numeric|min:` is how the other money writers of this programme ask: `SellerPayoutController` asks
 * `required|numeric|min:` its policy minimum, `DeliveryManCashCollectController` asks `required|numeric|gt:0`. This field was the odd
 * one out among the figures a customer or seller names and the platform then charges.
 */
class ATopUpAmountIsANumberNotAWordTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->walletIs(true);
        $this->settingIs('add_funds_to_wallet', '1');
        $this->settingIs('currency_model', 'single_currency');
    }

    /**
     * What `floatval()` does with each of these, which is what the whole stack below the validator did with them.
     *
     * @return iterable<string, array{string, float}>
     */
    public static function figuresThatAreNotFigures(): iterable
    {
        yield 'a thousand, written as people write it' => ['1,000', 1.0];
        yield 'a word'                                 => ['abc', 0.0];
        yield 'a figure with a word after it'          => ['12abc', 12.0];
        yield 'nothing but a currency sign'            => ['SAR', 0.0];
    }

    #[DataProvider('figuresThatAreNotFigures')]
    public function test_the_figure_was_being_re_read_rather_than_refused(string $posted, float $readAs): void
    {
        // The conversion is NOT changed by this pass: it still reads text this way, which is precisely why the validator has to be
        // the one to refuse. This measures the reading, so the claim in the commit is arithmetic rather than assertion.
        $this->assertSame($readAs, (float) Convert::usdPaymentModule($posted, 'USD'));
    }

    #[DataProvider('figuresThatAreNotFigures')]
    public function test_a_figure_that_is_not_a_number_is_refused_before_anything_reads_it(string $posted): void
    {
        $this->assertSame(['amount'], $this->whatTheTopUpRefuses($posted));
    }

    public function test_a_thousand_written_with_a_separator_is_no_longer_charged_as_one(): void
    {
        // The range is wide open, so BEFORE this pass "1,000" passed the validator, was read as 1.0, passed the range check, and a
        // top-up for one was started on a form that said a thousand. Now the figure never reaches the reading.
        $this->settingIs('minimum_add_fund_amount', '1');
        $this->settingIs('maximum_add_fund_amount', '10000');

        $this->assertSame(['amount'], $this->whatTheTopUpRefuses('1,000'));
        $this->assertSame(0, DB::table('payment_requests')->count(), 'a payment request was filed for a figure nobody named');
    }

    /** @return iterable<string, array{string}> */
    public static function figuresBelowTheFloor(): iterable
    {
        yield 'nothing'        => ['0'];
        yield 'a negative sum' => ['-5'];
        yield 'under a cent'   => ['0.001'];
    }

    #[DataProvider('figuresBelowTheFloor')]
    public function test_a_shop_with_no_configured_range_no_longer_starts_a_top_up_for_nothing(string $posted): void
    {
        // No minimum and no maximum row at all, which is the shop whose customer-settings screen nobody has saved: the handler reads
        // both as `?? 0`, so the range was 0..0 and `0 >= 0 && 0 <= 0` let a figure of nothing through.
        $this->assertSame([], DB::table('business_settings')->whereIn('type', ['minimum_add_fund_amount', 'maximum_add_fund_amount'])->pluck('type')->all());

        $this->assertSame(['amount'], $this->whatTheTopUpRefuses($posted));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function theSmallestCoinOfEachStore(): iterable
    {
        yield 'a store of dinars: one fils' => ['KWD', '0.001', '0.0009'];
        yield 'a store of riyals: one halala' => ['SAR', '0.01', '0.009'];
    }

    /** The floor is one coin and not one hundredth: a store of dinars may be asked for a fils, and nobody for less than a coin (d:614). */
    #[DataProvider('theSmallestCoinOfEachStore')]
    public function test_the_floor_is_the_smallest_coin_of_the_currency_the_amount_is_typed_in(string $currency, string $coin, string $less): void
    {
        $this->theStoreTradesIn($currency);
        $this->settingIs('minimum_add_fund_amount', '100000');
        $this->settingIs('maximum_add_fund_amount', '200000');

        $this->assertSame(202, $this->topUpOf($coin)->getStatusCode(), 'one coin was refused by the floor and not by the range');
        $this->assertSame(['amount'], $this->whatTheTopUpRefuses($less));
    }

    public function test_a_plain_figure_still_gets_past_the_validator_to_the_range_check(): void
    {
        // Measured by making the RANGE refuse it: a 202 carrying the configured minimum and maximum is only reachable once the
        // validator has accepted the figure, so this proves acceptance without needing a gateway.
        $this->settingIs('minimum_add_fund_amount', '500');
        $this->settingIs('maximum_add_fund_amount', '10000');

        $answer = $this->topUpOf('100');

        $this->assertSame(202, $answer->getStatusCode());
        $this->assertSame(
            ['minimum_amount' => '500', 'maximum_amount' => '10000'],
            (array) $answer->getData(true),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function figuresThatAreNumbers(): iterable
    {
        yield 'a whole number'            => ['100'];
        yield 'two decimal places'        => ['100.00'];
        yield 'a number in exponent form' => ['1e3'];
        yield 'exactly the floor'         => ['0.01'];
    }

    #[DataProvider('figuresThatAreNumbers')]
    public function test_every_shape_of_number_is_still_accepted(string $posted): void
    {
        $this->settingIs('minimum_add_fund_amount', '100000');
        $this->settingIs('maximum_add_fund_amount', '200000');

        // Refused by the range, not by the rule set: `numeric` is is_numeric, so each of these is a figure and only its size is wrong.
        $this->assertSame(202, $this->topUpOf($posted)->getStatusCode(), $posted . ' was refused as though it were not a number');
    }

    public function test_an_absent_amount_is_still_refused(): void
    {
        $this->assertSame(['amount'], $this->whatTheTopUpRefuses(''));
    }

    public function test_the_sibling_money_writers_ask_the_same_way(): void
    {
        foreach ([
            'app/Http/Controllers/RestAPI/v3/seller/SellerPayoutController.php' => "'amount' => 'required|numeric|min:",
            'app/Http/Controllers/RestAPI/v3/seller/DeliveryManCashCollectController.php' => "'amount' => 'required|numeric|gt:0'",
            'app/Http/Controllers/Customer/PaymentController.php' => "'amount' => 'required|numeric|min:' . smallestUnitOf(currencyCode: \$typedIn)",
        ] as $path => $rule) {
            $this->assertStringContainsString($rule, (string) file_get_contents(base_path($path)), $path . ' asks for the figure differently');
        }
    }

    /** @return list<string> the fields the rule set refused */
    private function whatTheTopUpRefuses(string $amount): array
    {
        $answer = $this->topUpOf($amount);
        $body = (array) $answer->getData(true);

        $this->assertArrayHasKey('errors', $body, 'the top-up was not refused at all: ' . $answer->getContent());

        return array_values(array_unique(array_column($body['errors'], 'code')));
    }

    private function topUpOf(string $amount): JsonResponse
    {
        $answer = app(PaymentController::class)->customer_add_to_fund_request(Request::create('/customer/wallet/add-fund', 'POST', [
            // The app path, because it answers in JSON: the website path says the same thing in a toast and a redirect.
            'payment_request_from' => 'app',
            'amount' => $amount,
            'payment_method' => 'paymob_accept',
            'payment_platform' => 'app',
        ]));

        $this->assertInstanceOf(JsonResponse::class, $answer);

        return $answer;
    }

    private function theStoreTradesIn(string $currency): void
    {
        $id = DB::table('currencies')->where('code', $currency)->value('id')
            ?? DB::table('currencies')->insertGetId(['name' => $currency, 'symbol' => $currency, 'code' => $currency, 'exchange_rate' => 1, 'status' => 1]);

        $this->settingIs('system_default_currency', (string) $id);
    }

    private function settingIs(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value, 'updated_at' => now()]);
    }
}
