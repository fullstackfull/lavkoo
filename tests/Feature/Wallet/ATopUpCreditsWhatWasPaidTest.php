<?php

namespace Tests\Feature\Wallet;

use App\Events\AddFundToWalletEvent;
use App\Exceptions\PaymentConversionNotSettledException;
use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Customer\WalletMinorUnit;
use App\Services\Customer\WalletPosting;
use App\Services\Payments\WhatAPaymentIsWorth;
use App\Utils\Convert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * E-V1: a gateway top-up credits the wallet the amount the gateway took, to the minor unit.
 *
 * It did not. `add_fund_to_wallet_success` used to put the payment through three conversions, and the middle one --
 * `usdToDefaultCurrency` -- ended in `floor($value * $factor) / $factor`. `floor()` of a binary double is not idempotent: the double
 * nearest 0.58 sits a shade below it, so `0.58 * 100` is 57.99999999999999289 and the floor made it 0.57. A top-up could therefore credit
 * a minor unit LESS than the customer was charged, on a single-currency platform too, and nothing anywhere said so.
 *
 * The repair -- rounding at six digits below the minor unit before flooring, the grain `PosSaleTotal` already uses -- is in place. This
 * is the measurement of it, and it is a measurement rather than a claim: the sweep counts how many figures the bare floor loses and
 * then asserts the function in force loses none of them, and the hook itself is driven on the figures the bare floor lost so the
 * caller, not only the helper, is what the credit is read from.
 *
 * One conversion is left of the three (e:396). What the payment is worth is asked once, and it is in the wallet's unit already, so it goes
 * in as it is under every reading of the wallet's own setting. What the other two cost while they were there -- the decimals a shop shows,
 * and a rate moved while the customer was paying -- is at the foot of this file.
 *
 * `multi_currency` was a different and LARGER defect: a 100 riyal top-up stored 100 and read back as 375 riyals. That was decided on
 * 2026-12-20 and 26.67 is what it stores now; the case that selects the old reading is kept below.
 */
class ATopUpCreditsWhatWasPaidTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    /** The sweep the axis card measured its figures over: every exact two-decimal amount from 0.01 to 50.00. */
    private const SWEEP_UNITS = 5000;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        $this->customer = $this->aCustomer(balance: 0.0);
        Event::fake([AddFundToWalletEvent::class]);
    }

    /** @return list<float> the exact minor-unit amounts a bare `floor($amount * 100) / 100` does not return unchanged */
    private function figuresTheBareFloorLoses(): array
    {
        $lost = [];
        for ($units = 1; $units <= self::SWEEP_UNITS; $units++) {
            // (float), because `100 / 100` is the INTEGER 1 in PHP and `1 !== 1.0`: without the cast the sweep would flag every whole
            // riyal as lost by a floor that returned it exactly.
            $amount = (float) ($units / 100);
            if (floor($amount * 100) / 100 !== $amount) {
                $lost[] = $amount;
            }
        }

        return $lost;
    }

    public function test_the_bare_floor_this_conversion_used_to_end_in_really_does_lose_minor_units(): void
    {
        $lost = $this->figuresTheBareFloorLoses();

        $this->assertNotSame([], $lost, 'if this is empty the sweep is measuring nothing and the test below proves nothing');
        $this->assertGreaterThan(
            100,
            count($lost),
            'the arithmetic the conversion used to end in loses ' . count($lost) . ' of the ' . self::SWEEP_UNITS . ' exact two-decimal amounts up to 50.00',
        );
        $this->assertContains(0.58, $lost, 'the figure the repair was found on');
        $this->assertContains(4.35, $lost, 'and the one the coupon form was found on');
    }

    public function test_the_conversion_in_force_returns_every_exact_minor_unit_amount_it_is_handed(): void
    {
        $lost = [];
        foreach ($this->figuresTheBareFloorLoses() as $amount) {
            if (usdToDefaultCurrency(amount: $amount) !== $amount) {
                $lost[] = $amount;
            }
        }

        $this->assertSame([], $lost, 'these amounts come back smaller than they went in');
    }

    public function test_an_amount_finer_than_the_currency_holds_is_still_cut_down_and_never_rounded_up(): void
    {
        $this->assertSame(4.99, usdToDefaultCurrency(amount: 4.999), 'a genuinely fractional figure still truncates, as the platform has always truncated it');
        $this->assertSame(272.84, usdToDefaultCurrency(amount: 272.849));
    }

    public function test_the_hook_credits_the_wallet_the_whole_of_every_amount_the_old_arithmetic_cut(): void
    {
        $credited = [];
        $paid = array_slice($this->figuresTheBareFloorLoses(), 0, 12);

        foreach ($paid as $amount) {
            $customer = $this->aCustomerFor($amount);
            add_fund_to_wallet_success($this->aPaidTopUp(customer: $customer, amount: $amount));
            $credited[] = round((float) DB::table('users')->where('id', $customer)->value('wallet_balance'), 2);
        }

        $this->assertSame($paid, $credited, 'the wallet was credited exactly what the gateway took, for every amount');
    }

    public function test_the_ledger_row_of_a_top_up_carries_the_amount_that_was_paid(): void
    {
        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: 0.58));

        $row = DB::table('wallet_transactions')->where('user_id', $this->customer)->first();
        $this->assertSame(0.58, round((float) $row->credit, 2), 'the row credits what was paid, not a minor unit less');
        $this->assertSame(0.58, round((float) $row->balance, 2));
    }

    /**
     * NOT ENDORSED, and the reason this criterion is not closed by the repair above.
     *
     * Under `multi_currency` the three conversions of a top-up stop being identities, and the first of them --
     * `Convert::usdPaymentModule($amount, $currency)` -- reads a payment made in the store's OWN default currency as though it were
     * already dollars: with the riyal at 3.75 and the dollar at 1, `default / current` is 1, so 100 riyals in is 100 "dollars" out.
     * The wallet then stores 100 where 26.67 is what 100 riyals is worth, and every reader that puts a stored amount back into the
     * currency in force multiplies by 3.75 again: the customer paid 100 and the account is worth 375.
     *
     * It was pinned and not fixed on purpose. `usdPaymentModule` is the conversion EVERY gateway payment on this platform goes
     * through, not only a top-up, so changing it moves money on paths nobody has asked about -- the lesson of the `shipping_method`
     * default in docs/gcc/EXECUTION_STATE.md. What it was NOT allowed to do is reach a wallet: the credit of a top-up asks for its
     * figure through {@see \App\Services\Payments\WhatAPaymentIsWorth::storedUnitsWhereMoneyMoves()}, which refuses a figure the
     * two readings disagree about (E-V2). So the figures below are still read -- off the arithmetic, where they are unchanged -- and
     * the account is not written at them. Today's platform is single-currency, where the guard is dormant and nothing is refused.
     *
     * **The owner settled this on 2026-12-20 and the correction is now the shipped default.** The old reading did not stop being
     * reachable, so the refusal behind it has to keep standing, and that is what this case is: the first line selects the old
     * reading, because a case that selects nothing is a case about what ships.
     * {@see \Tests\Feature\Payments\NoMoneyMovesAtAnUndecidedFigureTest::test_as_it_ships_a_riyal_top_up_is_credited_at_what_the_riyals_are_worth}
     * is the same world under the default, where the top-up is credited at 26.67 instead of refused.
     */
    public function test_put_back_to_the_old_reading_a_riyal_top_up_is_refused_rather_than_stored_as_though_the_riyals_were_dollars(): void
    {
        config(['gcc.payments.what_a_payment_is_worth' => WhatAPaymentIsWorth::AS_TODAY]);
        $this->sellInRiyals(perDollar: 3.75);

        $wouldStore = round((float) Convert::usdPaymentModule(100.0, 'SAR'), 2);
        $this->assertSame(100.0, $wouldStore, 'the reading takes the riyals it was paid as though they were dollars');
        $this->assertSame(26.67, round(100.0 / 3.75, 2), 'and 26.67 is what 100 riyals is worth in the money the account is kept in');
        $this->assertSame(375.0, round((float) Convert::default($wouldStore), 2), 'so putting that figure back into riyals gives 375 for a 100 riyal payment');

        $refused = false;
        try {
            add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: 100.0));
        } catch (PaymentConversionNotSettledException) {
            $refused = true;
        }

        $this->assertTrue($refused, 'the credit was written at a figure nobody decided');
        $this->assertSame(0.0, (float) DB::table('users')->where('id', $this->customer)->value('wallet_balance'), 'and the account was left alone');
    }

    /**
     * E-V1, and axis E line 371: the credit of a top-up is no longer cut to the number of decimals the operator chose to DISPLAY
     * amounts with.
     *
     * The hook converted the payment into the default currency and the writer converted it straight back
     * (`usdToDefaultCurrency()` then `Convert::usd()` inside `create_wallet_transaction`), which is the double conversion E04-F05
     * names. Conversions two and three cancel exactly, so all the pair did was carry the FLOOR inside `usdToDefaultCurrency()`. At
     * `decimal_point_settings` of 2 that floor is an identity, because `payment_requests.payment_amount` is `decimal(24,2)` and there
     * is nothing finer to lose -- which is why this never showed. The admin field's minimum is 0
     * (resources/views/admin-views/business-settings/website-info.blade.php:388), and at 0 a customer charged 100.50 riyals was
     * credited 100.
     *
     * The repair is in the CALLER and not in the writer, which is why it is narrow enough to make: the hook hands the writer the
     * figure the writer stores and names it as one (`WalletPosting::ofAStoredFigure()`). No till, no admin page and no checkout changes,
     * the writer's arithmetic is untouched, and what a stored unit is worth -- open financial decision 1 -- is not answered here. The
     * last case of the three is the control that says so: at the two decimals this platform runs on, the figure is the same one it has
     * always been.
     */
    public function test_a_top_up_credits_every_halala_even_when_the_operator_displays_no_decimals(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'decimal_point_settings'], ['value' => '0', 'updated_at' => now()]);
        Cache::flush();
        session()->flush();

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: 100.5));

        $this->assertSame(
            100.5,
            round((float) DB::table('users')->where('id', $this->customer)->value('wallet_balance'), 2),
            'the customer was charged 100.50 and the account holds 100.50: how many decimals an operator SHOWS is not how much money was taken',
        );
    }

    /** And the ledger row of that same top-up says the same thing, because a statement is read off the row and not off the account. */
    public function test_the_row_of_that_top_up_carries_every_halala_too(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'decimal_point_settings'], ['value' => '0', 'updated_at' => now()]);
        Cache::flush();
        session()->flush();

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: 100.5));

        $row = DB::table('wallet_transactions')->where('user_id', $this->customer)->sole();
        $this->assertSame(100.5, round((float) $row->credit, 2));
        $this->assertSame(100.5, round((float) $row->balance, 2));
    }

    /**
     * What the lost halalas cost beside themselves: the bonus BAND is read at the credited figure, so a top-up cut down to a whole
     * riyal fell under a band that the payment really did reach. A customer charged 100.50 against a band that starts at 100.50 was
     * credited 100 and earned nothing.
     */
    public function test_a_top_up_reaches_the_bonus_band_its_payment_reaches(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'decimal_point_settings'], ['value' => '0', 'updated_at' => now()]);
        $this->aTopUpBonus(bonus: 5.0, fromAmount: 100.5);
        Cache::flush();
        session()->flush();

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: 100.5));

        $row = DB::table('wallet_transactions')->where('user_id', $this->customer)->sole();
        $this->assertSame(5.0, round((float) $row->admin_bonus, 2), 'the payment reached the band, so the bonus is owed');
        $this->assertSame(105.5, round((float) DB::table('users')->where('id', $this->customer)->value('wallet_balance'), 2));
    }

    /** The same payment at the two decimals the platform runs on, which is the control: nothing is lost. */
    public function test_at_two_decimals_the_same_payment_keeps_its_halalas(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'decimal_point_settings'], ['value' => '2', 'updated_at' => now()]);
        Cache::flush();
        session()->flush();

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: 100.5));

        $this->assertSame(100.5, round((float) DB::table('users')->where('id', $this->customer)->value('wallet_balance'), 2));
    }

    /**
     * An operator moves the rate while a customer is at the gateway's page (e:396).
     *
     * The session goes on answering the rate its first price was shown at, and the writer reads the row. So multiplying by the one for
     * the writer to divide by the other was a pair that came apart: a payment worth 25 was credited 23.4375.
     */
    public function test_a_rate_moved_while_the_customer_was_paying_is_applied_once(): void
    {
        $this->sellInRiyals(perDollar: 3.75);
        $this->assertSame(3.75, usdToDefaultCurrency(amount: 1.0), 'a price shown before the payment, which is when the session takes the rate');

        DB::table('currencies')->where('code', 'SAR')->update(['exchange_rate' => 4.0]);
        Cache::flush();
        $this->assertSame(3.75, usdToDefaultCurrency(amount: 1.0), 'and the session goes on answering it');

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: 100.0));

        $this->assertTheTopUpPut(credit: 25.0, bonus: 0.0);
    }

    /** @return iterable<string, array{string, ?float, float, float}> the setting, the riyals to the dollar or none, what is paid, what it is worth */
    public static function everyReadingInBothKindsOfStore(): iterable
    {
        $readings = [
            HowAStoredFigureReachesTheWallet::AS_EACH_PATH_DOES_TODAY,
            HowAStoredFigureReachesTheWallet::ORDER_EDITS_AS_STORED,
            HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED,
            'a reading nobody declared',
        ];

        foreach ($readings as $reading) {
            yield "riyals, {$reading}" => [$reading, 3.75, 100.0, 100.0 / 3.75];
            yield "one currency, {$reading}" => [$reading, null, 100.58, 100.58];
        }
    }

    /** The wallet's setting is about figures that used to be converted on the way in, and this one has nothing left to convert. */
    #[DataProvider('everyReadingInBothKindsOfStore')]
    public function test_the_wallets_setting_has_no_say_in_a_top_up(string $reading, ?float $riyalsPerDollar, float $paid, float $worth): void
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => $reading]);
        if ($riyalsPerDollar !== null) {
            $this->sellInRiyals(perDollar: $riyalsPerDollar);
        }

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: $paid));

        $this->assertTheTopUpPut(credit: $worth, bonus: 0.0);
    }

    public function test_a_top_up_is_counted_in_the_smallest_coin_where_that_switch_is_on(): void
    {
        config([WalletMinorUnit::CREDITS_SWITCH => true]);
        $this->sellInRiyals(perDollar: 3.75);

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: 100.0));

        $this->assertTheTopUpPut(credit: 26.67, bonus: 0.0);
    }

    /** Two bands in dollars: five from 40, and a tenth from 100 with no more than fifteen. */
    private function aFlatBandAndAPercentage(): void
    {
        WalletTables::addFundBonus(bonusType: 'fixed', amount: 5.0, minimumAmount: 40.0, maximumBonus: 0.0);
        WalletTables::addFundBonus(bonusType: 'percentage', amount: 10.0, minimumAmount: 100.0, maximumBonus: 15.0);
    }

    /** @return iterable<string, array{?float, float, float, float}> the riyals to the dollar or none, what is paid, its worth, its bonus */
    public static function paymentsOnBothSidesOfEachBand(): iterable
    {
        yield 'riyals, a halala short of the flat band' => [3.75, 149.99, 149.99 / 3.75, 0.0];
        yield 'riyals, on its edge' => [3.75, 150.0, 40.0, 5.0];
        yield 'riyals, a halala short of the percentage' => [3.75, 374.99, 374.99 / 3.75, 5.0];
        yield 'riyals, on its edge as well' => [3.75, 375.0, 100.0, 10.0];
        yield 'riyals, past its ceiling' => [3.75, 1000.0, 1000.0 / 3.75, 15.0];
        yield 'one currency, a halala short of the flat band' => [null, 39.99, 39.99, 0.0];
        yield 'one currency, on its edge' => [null, 40.0, 40.0, 5.0];
        yield 'one currency, a halala short of the percentage' => [null, 99.99, 99.99, 5.0];
        yield 'one currency, inside the percentage' => [null, 100.01, 100.01, 10.001];
    }

    #[DataProvider('paymentsOnBothSidesOfEachBand')]
    public function test_the_bonus_is_read_off_what_the_payment_is_worth(?float $riyalsPerDollar, float $paid, float $worth, float $bonus): void
    {
        if ($riyalsPerDollar !== null) {
            $this->sellInRiyals(perDollar: $riyalsPerDollar);
        }
        $this->aFlatBandAndAPercentage();

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: $paid));

        $this->assertTheTopUpPut(credit: $worth, bonus: $bonus);
    }

    /** @return array<string, array{?float}> */
    public static function bothKindsOfStore(): array
    {
        return ['riyals at 3.75' => [3.75], 'one currency' => [null]];
    }

    /** What was dropped was a pair, so nobody's credit and nobody's bonus moved: the posting it used to make is made again beside the new one. */
    #[DataProvider('bothKindsOfStore')]
    public function test_the_credit_and_the_bonus_are_the_ones_the_pair_of_conversions_gave(?float $riyalsPerDollar): void
    {
        if ($riyalsPerDollar !== null) {
            $this->sellInRiyals(perDollar: $riyalsPerDollar);
        }
        $this->aFlatBandAndAPercentage();

        $earned = [];
        for ($halalas = 1; $halalas <= 60000; $halalas += 149) {
            $worth = (float) WhatAPaymentIsWorth::storedUnitsWhereMoneyMoves(amount: $halalas / 100, currency: 'SAR', path: 'a test');
            $asItIs = WalletPosting::ofAStoredFigure(transactionType: 'add_fund', amount: $worth);
            $thereAndBack = WalletPosting::of(transactionType: 'add_fund', amount: $worth * defaultCurrencyRate());

            $this->assertEqualsWithDelta($thereAndBack->credit, $asItIs->credit, 0.000000001, "{$halalas} halalas: the credit");
            $this->assertEqualsWithDelta($thereAndBack->bonus, $asItIs->bonus, 0.000000001, "{$halalas} halalas: the bonus");
            $earned[] = $asItIs->bonus;
        }

        $this->assertContains(0.0, $earned, 'the spread starts below the bands');
        $this->assertContains(5.0, $earned, 'and crosses the flat one');
        $this->assertContains(15.0, $earned, 'and the ceiling of the percentage');
    }

    private function sellInRiyals(float $perDollar): void
    {
        DB::table('currencies')->where('code', 'SAR')->update(['exchange_rate' => $perDollar]);
        WalletTables::addCurrency(code: 'USD', exchangeRate: 1.0);
        WalletTables::setSetting('currency_model', 'multi_currency');
        session()->flush();
    }

    private function assertTheTopUpPut(float $credit, float $bonus): void
    {
        $row = DB::table('wallet_transactions')->where('user_id', $this->customer)->sole();
        $held = $credit + $bonus;

        $this->assertSame('add_fund', $row->transaction_type);
        $this->assertEqualsWithDelta($credit, (float) $row->credit, 0.000000001, 'what the ledger row credits');
        $this->assertEqualsWithDelta($bonus, (float) $row->admin_bonus, 0.000000001, 'and the bonus beside it');
        $this->assertSame(0.0, (float) $row->debit);
        $this->assertEqualsWithDelta($held, (float) $row->balance, 0.000000001, 'what the ledger row says the wallet holds');
        $this->assertEqualsWithDelta($held, $this->walletBalanceOf($this->customer), 0.000000001, 'and what it holds');
    }

    /** A customer of their own per amount, so each credit is read from an account that started at nothing. */
    private function aCustomerFor(float $amount): int
    {
        return DB::table('users')->insertGetId([
            'f_name' => 'Payer', 'l_name' => (string) $amount, 'email' => 'payer-' . str_replace('.', '-', (string) $amount) . '@example.test',
            'wallet_balance' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
