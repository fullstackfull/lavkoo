<?php

namespace Tests\Feature\Payments;

use App\Events\AddFundToWalletEvent;
use App\Exceptions\PaymentConversionNotSettledException;
use App\Http\Controllers\Customer\PaymentController;
use App\Services\Payments\WalletTopUpRegister;
use App\Services\Payments\WhatAPaymentIsWorth;
use App\Utils\Convert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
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
 * so a new money path cannot reach the conversion without naming the guard -- and, for the one listed caller that reads the
 * figure unguarded on purpose, an assertion that it still runs after the guard rather than before it; the refusal itself, with
 * nothing written and the payment still creditable afterwards; and the configurations that pass through untouched -- which are
 * every configuration this platform runs in, so no live figure moves.
 *
 * **The decision was taken on 2026-12-20 and this file did not become a record of the past.** The correction is the shipped
 * default now, and the old reading stays selectable -- so the refusal behind it has to keep standing, or a store put back to
 * the old reading would store 3.75 times what was paid instead of refusing. Every case below that is about the refusal selects
 * the old reading in its first line, through {@see aMultiCurrencyStoreOnTheOldReading()}, which is why the method says so in
 * its name. The result is that no value of the setting lets a disagreed figure move money: one names the figure, the other
 * refuses it.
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
        'app/Http/Controllers/Customer/PaymentController.php' => 'the top-up start, and the minimum and maximum checks downstream of it -- the word downstream is asserted, not assumed: test_the_add_fund_bound_check_is_downstream_of_the_guard',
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

    /**
     * The add-fund minimum and maximum check takes its figure through `Convert::usdPaymentModule` directly, and the inventory above
     * excuses it as the checks "downstream of" the top-up start. That word is the whole of its soundness: under `multi_currency` the
     * guard earlier in the same method has already thrown for a figure the two readings disagree about, so the bound check is reached
     * only where the direct call answers the same digits -- a dollar payment, a dollar default currency, or `single_currency`, where
     * the two readings are one identity.
     *
     * Move the bound check above the guard and that excuse becomes false while every other case in this file stays green: the refusal
     * cases still refuse, the inventory still lists the same files, and a customer's top-up would be judged against a minimum read at
     * `default_rate` times the figure the minimum is stated in. So the ORDER is asserted here rather than described in a comment.
     */
    public function test_the_add_fund_bound_check_is_downstream_of_the_guard(): void
    {
        $method = new ReflectionMethod(PaymentController::class, 'customer_add_to_fund_request');
        $body = implode("\n", array_slice(
            (array) file((string) $method->getFileName(), FILE_IGNORE_NEW_LINES),
            $method->getStartLine() - 1,
            $method->getEndLine() - $method->getStartLine() + 1,
        ));

        $guard = strpos($this->withoutComments($body), 'storedUnitsWhereMoneyMoves');
        $bound = strpos($this->withoutComments($body), 'Convert::usdPaymentModule');

        $this->assertIsInt($guard, 'the top-up start no longer asks for its figure through the guard, so nothing refuses before the bound check');
        $this->assertIsInt($bound, 'the minimum and maximum check no longer reads what the payment is worth; if it moved, move this case with it');
        $this->assertLessThan(
            $bound,
            $guard,
            'the add-fund minimum and maximum check now runs BEFORE the guard, so it judges a top-up against a figure nobody has '
            . 'decided. Either put it back after the guard, or hand it the guarded figure.',
        );
    }

    public function test_a_riyal_top_up_is_refused_rather_than_credited_at_a_figure_nobody_decided(): void
    {
        $this->aMultiCurrencyStoreOnTheOldReading('SAR');

        $refusal = $this->theRefusalOfATopUp(self::PAID);

        $this->assertInstanceOf(PaymentConversionNotSettledException::class, $refusal, 'the credit went through at a figure nobody decided');
        $this->assertSame(self::ALREADY_IN_THE_WALLET, $this->balance(), 'the balance was touched by a refused credit');
        $this->assertSame(0, DB::table('wallet_transactions')->count(), 'a refused credit left a ledger row');
        $this->assertSame(0, DB::table(WalletTopUpRegister::TABLE)->count(), 'a refused credit left the payment marked as credited');
    }

    public function test_the_refusal_carries_both_readings_of_the_payment_it_refused(): void
    {
        $this->aMultiCurrencyStoreOnTheOldReading('SAR');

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
        $this->aMultiCurrencyStoreOnTheOldReading('SAR');
        Log::spy();

        $this->theRefusalOfATopUp(self::PAID);

        Log::shouldHaveReceived('critical')->withArgs(fn (string $event, array $context): bool => $event === 'payments.stored_unit_is_not_settled'
            && $context['path'] === 'wallet_top_up_credit'
            && $context[WhatAPaymentIsWorth::AS_TODAY] === self::PAID
            && round($context[WhatAPaymentIsWorth::THE_RATE_OF_THE_CURRENCY_PAID], 2) === self::WHAT_A_HUNDRED_RIYALS_IS_WORTH)->once();
    }

    public function test_the_payment_it_refused_is_still_creditable_once_the_reading_is_settled(): void
    {
        $this->aMultiCurrencyStoreOnTheOldReading('SAR');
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
        $this->aMultiCurrencyStoreOnTheOldReading('SAR');

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: self::PAID, currency: 'USD'));

        $this->assertSame(
            self::ALREADY_IN_THE_WALLET + self::PAID,
            round($this->balance(), 2),
            'a payment taken in the stored unit has nothing to convert, so there is nothing for the two readings to disagree about',
        );
    }

    public function test_a_store_whose_default_currency_is_the_dollar_is_not_refused(): void
    {
        $this->aMultiCurrencyStoreOnTheOldReading('USD');

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: self::PAID));

        $this->assertSame(
            round(self::ALREADY_IN_THE_WALLET + self::PAID / self::SAR_PER_USD, 2),
            round($this->balance(), 2),
            "a dollar store's own early branch IS the correction, so the readings agree and the riyals are credited at their worth",
        );
    }

    public function test_reading_the_catalogue_is_not_refused(): void
    {
        $this->aMultiCurrencyStoreOnTheOldReading('SAR');

        $this->assertSame(
            10.0,
            Convert::usdPaymentModule(10.0, 'SAR'),
            'the price-range filter keeps answering: a bound that misreads shows the wrong products and moves no money',
        );
    }

    /**
     * The one caller whose ANSWER the decision of 2026-12-20 changes, and it is not a money path.
     *
     * The catalogue's price-range filter reads the figure unguarded, on purpose, so on a `multi_currency` store its bounds now
     * come back as the correction instead of as the old reading: a customer asking for products under 10 riyals is asking for
     * products under what 10 riyals is worth, which is the bound they meant. Nothing is charged either way and nothing is
     * refused either way -- which is why it was left unguarded in the first place.
     *
     * Nothing is configured here: the reading under test is the one the repository ships.
     */
    public function test_as_it_ships_the_catalogue_bound_is_the_correction_and_is_still_not_refused(): void
    {
        $this->aMultiCurrencyStore('SAR');

        $this->assertSame(
            WhatAPaymentIsWorth::THE_RATE_OF_THE_CURRENCY_PAID,
            WhatAPaymentIsWorth::rule(),
            'this case is about what ships; if the default moved back it is measuring the old reading under a new name',
        );
        $this->assertSame(
            round(10.0 / self::SAR_PER_USD, 6),
            round((float) Convert::usdPaymentModule(10.0, 'SAR'), 6),
            'a bound of 10 riyals is what 10 riyals is worth, and the old reading answered 10',
        );
    }

    /**
     * And the whole point of the decision: on a `multi_currency` store a top-up is credited now, where it was refused.
     *
     * This is the state the ruling was taken to end. Before it, a store with a non-dollar default currency could not take a
     * wallet top-up at all -- the refusal was a holding state and not an answer. Nothing is configured here either.
     */
    public function test_as_it_ships_a_riyal_top_up_is_credited_at_what_the_riyals_are_worth(): void
    {
        $this->aMultiCurrencyStore('SAR');

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: self::PAID));

        $this->assertSame(
            round(self::ALREADY_IN_THE_WALLET + self::PAID / self::SAR_PER_USD, 2),
            round($this->balance(), 2),
            'the top-up the old reading refused is credited at the correction',
        );
        $this->assertSame(1, DB::table('wallet_transactions')->count(), 'and it wrote its one ledger row');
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

    /**
     * The same code with its comments taken out, so that a name WRITTEN ABOUT is not read as a call.
     *
     * The validator above the guard explains in a comment why `amount` is `numeric` and names both
     * `Convert::usdPaymentModule` and `WhatAPaymentIsWorth::storedUnitsFor` while doing so. A plain `strpos` over the body
     * finds that sentence first and reports the bound check as running before the guard, which it does not: measured here,
     * the comment put the match at offset 608 and the real call at 3,567. `token_get_all()` is a lexer and does not parse,
     * so it tokenises a method body lifted out of its class without complaint.
     */
    private function withoutComments(string $code): string
    {
        $kept = '';
        foreach (token_get_all('<?php ' . $code) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }
                $kept .= $token[1];
                continue;
            }
            $kept .= $token;
        }

        return $kept;
    }

    private function balance(): float
    {
        return (float) DB::table('users')->where('id', $this->customer)->value('wallet_balance');
    }

    /**
     * A `multi_currency` store with this default currency, put back to the reading the platform ran on until 2026-12-20.
     *
     * Both halves are the case's subject. The store has to be `multi_currency` or the two readings are the same identity and
     * there is nothing to refuse; and the old reading has to be selected, because the correction is what ships and under the
     * correction there is no disagreement left to refuse either. A case that configures neither is about what ships.
     */
    private function aMultiCurrencyStoreOnTheOldReading(string $code): void
    {
        config(['gcc.payments.what_a_payment_is_worth' => WhatAPaymentIsWorth::AS_TODAY]);
        $this->aMultiCurrencyStore($code);
    }

    /** The same store on whatever reading the repository ships, for the cases that are about that. */
    private function aMultiCurrencyStore(string $code): void
    {
        $this->setting(type: 'currency_model', value: 'multi_currency');
        $this->setting(type: 'system_default_currency', value: (string) DB::table('currencies')->where('code', $code)->value('id'));
        $this->setting(type: 'decimal_point_settings', value: '2');
        Cache::flush();
        clearWebConfigCacheKeys();
        session()->forget(['default', 'usd', 'system_default_currency_info', 'currency_code', 'currency_symbol', 'currency_exchange_rate']);
    }
}
