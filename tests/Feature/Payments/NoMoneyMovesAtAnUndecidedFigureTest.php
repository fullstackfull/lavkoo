<?php

namespace Tests\Feature\Payments;

use App\Events\AddFundToWalletEvent;
use App\Exceptions\PaymentConversionNotSettledException;
use App\Services\Payments\WalletTopUpRegister;
use App\Services\Payments\WhatAPaymentIsWorth;
use App\Utils\Convert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

/**
 * E-V2: the conversion whose answer nobody has decided does not reach a wallet, a ledger row or a gateway.
 *
 * {@see WhatAPaymentIsWorth} holds two readings of what a payment a gateway took is worth in the unit this platform stores
 * money in, and under `multi_currency` they disagree by the rate of the store's default currency: today's reading stores 100
 * for a 100 riyal top-up where 26.67 is what 100 riyals is worth, so every screen reads the account back as 375
 * ({@see WhatAPaymentIsWorthTest}, {@see \Tests\Feature\Wallet\ATopUpCreditsWhatWasPaidTest}). Which reading is right says
 * what a stored unit is worth and what happens to balances already written at the old one, so it is the owner's decision.
 *
 * Until it is taken, the money paths refuse rather than guess. This file is the proof of that, in three parts: an inventory,
 * so a new money path cannot reach the conversion without naming the guard; the refusal itself, with nothing written and the
 * payment still creditable afterwards; and the configurations that pass through untouched -- which are every configuration
 * this platform runs in, so no live figure moves.
 */
class NoMoneyMovesAtAnUndecidedFigureTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    private const SAR_PER_USD = 3.75;

    private const PAID = 100.0;

    private const ALREADY_IN_THE_WALLET = 40.0;

    /** 100 riyals at 3.75, which is what the correction stores and what today's reading does not. */
    private const WHAT_A_HUNDRED_RIYALS_IS_WORTH = 26.67;

    /** Every file that may name either reading of a payment, and why it may. */
    private const MAY_CONVERT_A_PAYMENT = [
        'app/Services/Payments/WhatAPaymentIsWorth.php' => 'the two readings themselves, and the guard',
        'app/Utils/Convert.php' => 'the facade: the unguarded reading, which is the one a catalogue bound uses',
        'app/Utils/ProductManager.php' => "the catalogue's price-range filter on the website: a bound, which moves no money",
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php' => 'the same filter in the seller API',
        'app/Http/Controllers/Customer/PaymentController.php' => 'the top-up start, and the minimum and maximum checks downstream of it',
    ];

    /** The paths that MOVE money with the figure. Each must ask for it through the guard. */
    private const MONEY_PATHS = [
        'app/Utils/module-helper.php' => 'the credit of a confirmed top-up',
        'app/Http/Controllers/Customer/PaymentController.php' => 'the amount a top-up hands the gateway',
    ];

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        $this->customer = $this->aCustomer(balance: self::ALREADY_IN_THE_WALLET);
        Event::fake([AddFundToWalletEvent::class]);

        DB::table('currencies')->where('code', 'SAR')->update(['exchange_rate' => self::SAR_PER_USD]);
        DB::table('currencies')->insert([
            'name' => 'US Dollar', 'symbol' => '$', 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_no_file_converts_a_payment_outside_the_inventory(): void
    {
        $unlisted = array_values(array_diff($this->filesThatConvertAPayment(), array_keys(self::MAY_CONVERT_A_PAYMENT)));

        $this->assertSame(
            [],
            $unlisted,
            "these files read what a payment is worth and are not in this file's inventory. If one of them moves money it must ask "
            . 'through WhatAPaymentIsWorth::storedUnitsWhereMoneyMoves(); if it only reads a bound, list it here with the reason.',
        );
    }

    public function test_every_money_path_asks_for_its_figure_through_the_guard(): void
    {
        foreach (self::MONEY_PATHS as $file => $what) {
            $this->assertStringContainsString(
                'storedUnitsWhereMoneyMoves',
                (string) file_get_contents(base_path($file)),
                "{$file} moves money ({$what}) and must not take the figure unguarded",
            );
        }
    }

    public function test_a_riyal_top_up_is_refused_rather_than_credited_at_a_figure_nobody_decided(): void
    {
        $this->theDefaultCurrencyIs('SAR');

        $refusal = $this->theRefusalOfATopUp(self::PAID);

        $this->assertInstanceOf(PaymentConversionNotSettledException::class, $refusal, 'the credit went through at a figure nobody decided');
        $this->assertSame(self::ALREADY_IN_THE_WALLET, $this->balance(), 'the balance was touched by a refused credit');
        $this->assertSame(0, DB::table('wallet_transactions')->count(), 'a refused credit left a ledger row');
        $this->assertSame(0, DB::table(WalletTopUpRegister::TABLE)->count(), 'a refused credit left the payment marked as credited');
    }

    public function test_the_refusal_carries_both_readings_of_the_payment_it_refused(): void
    {
        $this->theDefaultCurrencyIs('SAR');

        $refusal = $this->theRefusalOfATopUp(self::PAID);

        $this->assertSame('wallet_top_up_credit', $refusal->path);
        $this->assertSame(self::PAID, $refusal->amount);
        $this->assertSame('SAR', $refusal->currencyCode);
        $this->assertSame(self::PAID, $refusal->asToday, "today's reading of 100 riyals is 100 of the stored unit, and that is the defect");
        $this->assertSame(
            self::WHAT_A_HUNDRED_RIYALS_IS_WORTH,
            round($refusal->atTheRateOfTheCurrencyPaid, 2),
            'and the correction reads the same payment as 26.67',
        );
    }

    public function test_the_refusal_is_logged_loudly(): void
    {
        $this->theDefaultCurrencyIs('SAR');
        Log::spy();

        $this->theRefusalOfATopUp(self::PAID);

        Log::shouldHaveReceived('critical')->withArgs(fn (string $event, array $context): bool => $event === 'payments.stored_unit_is_not_settled'
            && $context['path'] === 'wallet_top_up_credit'
            && $context[WhatAPaymentIsWorth::AS_TODAY] === self::PAID
            && round($context[WhatAPaymentIsWorth::THE_RATE_OF_THE_CURRENCY_PAID], 2) === self::WHAT_A_HUNDRED_RIYALS_IS_WORTH)->once();
    }

    public function test_the_payment_it_refused_is_still_creditable_once_the_reading_is_settled(): void
    {
        $this->theDefaultCurrencyIs('SAR');
        $payment = $this->aPaidTopUp(customer: $this->customer, amount: self::PAID);

        try {
            add_fund_to_wallet_success($payment);
            $this->fail('the credit was not refused');
        } catch (PaymentConversionNotSettledException) {
            // The refusal under test. What matters is what the same payment does next.
        }

        config(['gcc.payments.what_a_payment_is_worth' => WhatAPaymentIsWorth::THE_RATE_OF_THE_CURRENCY_PAID]);
        add_fund_to_wallet_success($payment);

        $this->assertSame(
            round(self::ALREADY_IN_THE_WALLET + self::PAID / self::SAR_PER_USD, 2),
            round($this->balance(), 2),
            'the refusal left the payment uncreditable: its register entry was not taken back with it',
        );
        $this->assertSame(1, DB::table('wallet_transactions')->count(), 'and it is credited once, not twice');
    }

    public function test_the_platform_as_it_ships_credits_a_top_up_untouched(): void
    {
        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: self::PAID));

        $this->assertSame(
            self::ALREADY_IN_THE_WALLET + self::PAID,
            round($this->balance(), 2),
            'the guard is dormant on a single-currency platform, where the two readings are the same identity',
        );
    }

    public function test_a_payment_taken_in_dollars_is_not_refused(): void
    {
        $this->theDefaultCurrencyIs('SAR');

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: self::PAID, currency: 'USD'));

        $this->assertSame(
            self::ALREADY_IN_THE_WALLET + self::PAID,
            round($this->balance(), 2),
            'a payment taken in the stored unit has nothing to convert, so there is nothing for the two readings to disagree about',
        );
    }

    public function test_a_store_whose_default_currency_is_the_dollar_is_not_refused(): void
    {
        $this->theDefaultCurrencyIs('USD');

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: self::PAID));

        $this->assertSame(
            round(self::ALREADY_IN_THE_WALLET + self::PAID / self::SAR_PER_USD, 2),
            round($this->balance(), 2),
            "a dollar store's own early branch IS the correction, so the readings agree and the riyals are credited at their worth",
        );
    }

    public function test_reading_the_catalogue_is_not_refused(): void
    {
        $this->theDefaultCurrencyIs('SAR');

        $this->assertSame(
            10.0,
            Convert::usdPaymentModule(10.0, 'SAR'),
            'the price-range filter keeps answering: a bound that misreads shows the wrong products and moves no money',
        );
    }

    private function theRefusalOfATopUp(float $amount): ?PaymentConversionNotSettledException
    {
        try {
            add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: $amount));

            return null;
        } catch (PaymentConversionNotSettledException $refusal) {
            return $refusal;
        }
    }

    /** @return list<string> every file under app/ and Modules/ that names either reading of a payment, as a repository path */
    private function filesThatConvertAPayment(): array
    {
        $found = [];
        foreach (['app', 'Modules'] as $tree) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($tree)));
            /** @var SplFileInfo $file */
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $contents = (string) file_get_contents($file->getPathname());
                if (str_contains($contents, 'Convert::usdPaymentModule(') || str_contains($contents, 'WhatAPaymentIsWorth::storedUnitsFor(')) {
                    $found[] = str_replace(base_path() . '/', '', $file->getPathname());
                }
            }
        }
        sort($found);

        return $found;
    }

    private function balance(): float
    {
        return (float) DB::table('users')->where('id', $this->customer)->value('wallet_balance');
    }

    private function theDefaultCurrencyIs(string $code): void
    {
        $this->setting(type: 'currency_model', value: 'multi_currency');
        $this->setting(type: 'system_default_currency', value: (string) DB::table('currencies')->where('code', $code)->value('id'));
        $this->setting(type: 'decimal_point_settings', value: '2');
        Cache::flush();
        clearWebConfigCacheKeys();
        session()->forget(['default', 'usd', 'system_default_currency_info', 'currency_code', 'currency_symbol', 'currency_exchange_rate']);
    }
}
