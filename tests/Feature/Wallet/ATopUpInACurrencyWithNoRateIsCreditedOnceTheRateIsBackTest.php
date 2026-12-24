<?php

namespace Tests\Feature\Wallet;

use App\Events\AddFundToWalletEvent;
use App\Exceptions\PaymentConversionNotSettledException;
use App\Models\PaymentRequest;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\HookOfASettledPayment;
use App\Services\Payments\WhatAPaymentIsWorth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

/** A success hook that stops for a reason of its own. */
function aHookThatStops(PaymentRequest $payment): void
{
    throw new RuntimeException('something else');
}

/**
 * A top-up in a currency that has no rate is worth no figure anybody can give, so it is not credited at the rate of another one (axis-d:811).
 *
 * The money has been taken by then. The payment stays paid, the customer is told so, an operator is told what is owed, and the credit is written once
 * when the rate is back.
 */
class ATopUpInACurrencyWithNoRateIsCreditedOnceTheRateIsBackTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        $this->installTheConfirmationRegister();
        $this->customer = $this->aCustomer();
        DB::table('currencies')->update(['exchange_rate' => 3.75]);
        DB::table('currencies')->insert([
            ['name' => 'Dollar', 'symbol' => '$', 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Dirham', 'symbol' => 'AED', 'code' => 'AED', 'exchange_rate' => 3.6725, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->theShopKeeps('multi_currency');
        config(['gcc.payments.what_a_payment_is_worth' => WhatAPaymentIsWorth::THE_RATE_OF_THE_CURRENCY_PAID]);
        Event::fake([AddFundToWalletEvent::class]);
        Log::spy();
    }

    /**
     * A conversion reads two rates: the one of the currency paid, and the one of the dollar the stored unit is quoted by.
     *
     * @return array<string, array{string, string, ?string}> the currency, its rate as it should be, and what is stored for it, or null where its row is gone
     */
    public static function noRate(): array
    {
        $cases = [];
        foreach (['AED' => '3.6725', 'USD' => '1'] as $code => $rate) {
            foreach (['the row is gone' => null, 'a rate of nothing' => '0', 'a rate below nothing' => '-1', 'no figure' => ''] as $what => $stored) {
                $cases["{$code}, {$what}"] = [$code, $rate, $stored];
            }
        }

        return $cases;
    }

    #[DataProvider('noRate')]
    public function test_the_payment_stays_paid_and_is_credited_once_when_the_rate_is_back(string $code, string $rate, ?string $stored): void
    {
        $this->theRateOf($code, $stored);
        $payment = $this->aWaitingTopUp();

        $this->assertSame(ConcludesAGatewayReturn::SUCCESS, $this->theGatewayTook($payment), 'the customer has paid and reads so');

        $this->assertSame([1, 0.0, 0], [$this->isPaid($payment), $this->walletBalanceOf($this->customer), $this->credits()]);
        Log::shouldHaveReceived('critical')->with('payments.taken_and_not_credited', Mockery::subset([
            'payment' => $payment->id, 'path' => 'wallet_top_up_credit', 'amount' => 36.725, 'currency' => 'AED', 'without_a_rate' => $code,
        ]))->once();

        $this->artisan('payments:credit-held-top-ups')->assertExitCode(1);
        $this->assertSame(0, $this->credits(), 'there is still no rate to credit it at');

        $this->theRateOf($code, $rate);
        $this->artisan('payments:credit-held-top-ups', ['--dry-run' => true]);
        $this->assertSame(0, $this->credits(), 'a dry run writes nothing');

        $this->artisan('payments:credit-held-top-ups')->assertExitCode(0);
        $this->artisan('payments:credit-held-top-ups')->assertExitCode(0);
        $this->assertSame([10.0, 1], [$this->walletBalanceOf($this->customer), $this->credits()]);
        $this->assertSame(['payment_mode' => 'web'], json_decode($payment->refresh()->additional_data, true), 'and the payment is as it was');
    }

    public function test_a_currency_with_a_rate_is_credited_at_once_and_nothing_is_held(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertSame(ConcludesAGatewayReturn::SUCCESS, $this->theGatewayTook($payment));

        $this->assertSame([10.0, 1], [$this->walletBalanceOf($this->customer), $this->credits()]);
        $this->assertSame(['held' => [], 'credited' => []], app(HookOfASettledPayment::class)->creditTheHeld(dryRun: false));
        Log::shouldNotHaveReceived('critical');
    }

    /** A payment in dollars is kept as it was paid, so it reads no rate and waits for none. */
    public function test_a_payment_in_dollars_is_credited_whatever_the_rate_of_the_dollar_says(): void
    {
        $this->theRateOf('USD', '0');
        $payment = $this->aWaitingTopUp(amount: 12, currency: 'USD');

        $this->assertSame(ConcludesAGatewayReturn::SUCCESS, $this->theGatewayTook($payment));

        $this->assertSame([12.0, 1], [$this->walletBalanceOf($this->customer), $this->credits()]);
    }

    /** A shop of one currency converts nothing, so it can say what its own money is worth and what no other is. */
    public function test_a_held_payment_stays_held_while_the_shop_keeps_one_currency_and_it_is_another(): void
    {
        $this->theRateOf('AED', null);
        $payment = $this->aWaitingTopUp();
        $this->theGatewayTook($payment);
        $this->theShopKeeps('single_currency');

        foreach ([null, '3.6725'] as $rate) {
            $this->theRateOf('AED', $rate);
            $this->artisan('payments:credit-held-top-ups')->assertExitCode(1);

            $this->assertSame([0.0, 0, 0], [$this->walletBalanceOf($this->customer), $this->credits(), DB::table('wallet_top_ups')->count()]);
            $this->assertStringContainsString('"' . HookOfASettledPayment::HELD . '"', $payment->refresh()->additional_data);
        }

        $this->theShopKeeps('multi_currency');
        $this->artisan('payments:credit-held-top-ups')->assertExitCode(0);
        $this->assertSame([10.0, 1], [$this->walletBalanceOf($this->customer), $this->credits()], 'and it can still be credited at what it is worth');
    }

    public function test_a_held_payment_in_the_shops_own_currency_is_credited_as_paid_once_the_shop_keeps_that_one(): void
    {
        $this->theRateOf('USD', '0');
        $this->theGatewayTook($this->aWaitingTopUp(amount: 100, currency: 'SAR'));
        $this->assertSame(0, $this->credits());
        $this->theShopKeeps('single_currency');

        $this->artisan('payments:credit-held-top-ups')->assertExitCode(0);

        $this->assertSame([100.0, 1], [$this->walletBalanceOf($this->customer), $this->credits()]);
    }

    /** Every market of this platform keeps one currency, converts nothing, and has no rate to miss. */
    public function test_a_shop_of_one_currency_credits_what_was_paid_whatever_its_rates_say(): void
    {
        $this->theShopKeeps('single_currency');
        DB::table('currencies')->update(['exchange_rate' => 0]);
        $payment = $this->aWaitingTopUp(amount: 100, currency: 'SAR');

        $this->assertSame(ConcludesAGatewayReturn::SUCCESS, $this->theGatewayTook($payment));

        $this->assertSame([100.0, 1], [$this->walletBalanceOf($this->customer), $this->credits()]);
    }

    /** The refusal is about a rate that is missing, under every reading of what a payment is worth. */
    public function test_the_refusal_does_not_depend_on_the_reading_and_says_what_is_missing(): void
    {
        $this->theRateOf('AED', null);
        foreach ([WhatAPaymentIsWorth::AS_TODAY, WhatAPaymentIsWorth::THE_RATE_OF_THE_CURRENCY_PAID] as $reading) {
            config(['gcc.payments.what_a_payment_is_worth' => $reading]);
            try {
                WhatAPaymentIsWorth::assertTheCurrencyPaidHasARate(amount: 5, currency: 'aed ', path: 'here');
                $this->fail('a currency with no rate was given a figure under ' . $reading);
            } catch (PaymentConversionNotSettledException $refusal) {
                $this->assertSame(['here', 5.0, 'AED', null, null], [
                    $refusal->path, $refusal->amount, $refusal->currencyCode, $refusal->asToday, $refusal->atTheRateOfTheCurrencyPaid,
                ]);
                $this->assertStringContainsString('has no rate', $refusal->getMessage());
            }
        }
    }

    /** Only this refusal is held. Whatever else goes wrong in a hook reaches whoever settled the payment, as it always has. */
    public function test_another_failure_of_a_hook_is_not_kept_quiet(): void
    {
        $payment = $this->aWaitingTopUp();
        DB::table('payment_requests')->where('id', $payment->id)->update(['success_hook' => __NAMESPACE__ . '\aHookThatStops']);

        $this->expectExceptionMessage('something else');
        $this->theGatewayTook($payment->refresh());
    }

    /** Without the register nothing can tell a second credit from a first. */
    public function test_nothing_is_credited_later_where_the_register_of_top_ups_is_missing(): void
    {
        $this->theRateOf('AED', null);
        $this->theGatewayTook($this->aWaitingTopUp());
        $this->theRateOf('AED', '3.6725');
        Schema::drop('wallet_top_ups');

        $this->artisan('payments:credit-held-top-ups')->assertExitCode(1);

        $this->assertSame(0, $this->credits());
    }

    /**
     * A gateway that ran the hook by its own hand would leave a payment it took uncredited and unlisted. The two that keep a register of their own
     * for a hook that did not finish are named; the value a start is made from carries the name of the hook, and the sweep reads whether there is one.
     */
    public function test_the_hook_of_a_settled_payment_is_run_from_one_place(): void
    {
        $runs = [];
        $asks = [];
        foreach (Finder::create()->files()->name('*.php')->in([app_path(), base_path('Modules')]) as $file) {
            if (preg_match('/->success_hook\b(?!\s*=[^=])/', $file->getContents()) !== 1) {
                continue;
            }
            $path = Str::after(str_replace('\\', '/', $file->getPathname()), base_path() . '/');
            str_contains($file->getContents(), 'call_user_func(') ? $runs[] = $path : $asks[] = $path;
        }
        sort($runs);
        sort($asks);

        $this->assertSame([
            'app/Services/MyFatoorah/PaymentSettlementService.php',
            'app/Services/Payments/Bnpl/BnplOrderRelease.php',
            'app/Services/Payments/HookOfASettledPayment.php',
        ], $runs);
        $this->assertSame(['app/Library/Payment.php', 'app/Services/Payments/UnsettledPaymentSweep.php'], $asks);
    }

    private function aWaitingTopUp(float $amount = 36.725, string $currency = 'AED'): PaymentRequest
    {
        $payment = $this->aPaidTopUp(customer: $this->customer, amount: $amount, currency: $currency);
        DB::table('payment_requests')->where('id', $payment->id)->update(['is_paid' => 0]);

        return $payment->refresh();
    }

    private function theGatewayTook(PaymentRequest $payment): string
    {
        return app(ConcludesAGatewayReturn::class)->pageFor(gateway: 'paymob_accept', payment: $payment, state: GatewayTransactionState::paid(
            reference: 'TX-' . $payment->id,
            minorUnits: (int) round((float) $payment->payment_amount * 100),
            currency: $payment->currency_code,
        ));
    }

    private function theRateOf(string $code, ?string $rate): void
    {
        DB::table('currencies')->where('code', $code)->delete();
        if ($rate !== null) {
            DB::table('currencies')->insert(['name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => $rate, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
    }

    private function theShopKeeps(string $model): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'currency_model'], ['value' => $model]);
        Cache::flush();
    }

    private function isPaid(PaymentRequest $payment): int
    {
        return (int) DB::table('payment_requests')->where('id', $payment->id)->value('is_paid');
    }

    private function credits(): int
    {
        return DB::table('wallet_transactions')->count();
    }
}
