<?php

namespace Tests\Feature\MyFatoorah;

use App\Services\MyFatoorah\Money;
use App\Services\MyFatoorah\PaymentInitiationService;
use App\Models\PaymentRequest;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsPaymentRequestsTable;
use Tests\Support\TheCountryOfThisShop;

/**
 * D2-10: amounts are stored and compared in each currency's minor unit -- and the REPRODUCER for the half that is not.
 *
 * This file measures three things and claims only what it measures.
 *
 * **1. The STORED unit is fine, and the tracker's entry for it was wrong about whose column it read.** D2-10's gap text names
 * `DECIMAL(24,2)`, which is what `Tests\Support\BuildsPaymentRequestsTable` declared -- the SHARED TEST HARNESS's column, not the
 * platform's. `2026_05_07_000001_update_all_decimal_columns_to_40_20` widens the real `payment_requests.payment_amount`, and the fixture
 * now takes its precision from that migration's own statement. A dinar's third decimal survives the INSERT and reads back whole.
 *
 * **2. THE INITIATION HALF IS A REAL DEFECT, AND THIS FILE PINS IT RATHER THAN FIXING IT.**
 * `PaymentInitiationService::start()` does `round((float) $paymentRequest->payment_amount, 2)` and then stores the attempt's
 * `expected_amount` as `number_format($amount, 2)`. For the three markets that price in thousandths -- KWD, BHD, OMR, 1,000 fils or baisa
 * to the unit (ISO 4217, and `gcc.storefronts.currency.decimals` says so) -- a payment of 10.234 KWD is sent to the gateway as 10.230 and
 * the customer is charged four fils less than they owe. MyFatoorah is a Kuwaiti gateway, so `MYFATOORAH_CURRENCY=KWD` is a configuration
 * a Kuwaiti installation would plainly use.
 *
 * **And the shortfall is INVISIBLE, which is what makes it worth a test of its own.** Two checks could have caught it and neither can:
 * `PaymentVerificationService` compares the amount the gateway captured with the attempt's `expected_amount`, and it compares what the
 * ORDER now owes with that same `expected_amount` -- both through {@see Money}, which works in whole halalas because the riyal has two
 * decimals. 10.234 and 10.23 are both 1023 halalas, so the two agree and the order is released as fully paid.
 *
 * **It is NOT fixed here, and the reason is the owner's.** The refund half of this same gateway WAS fixed ({@see RefundMoney}, behind
 * `gcc.refunds.gateway_refunds_in_the_currencys_minor_unit`, off), and that class's docblock says why `Money` was left alone: it decides
 * whether a payment is ACCEPTED, where a comparison answering wrongly releases an order that was underpaid. The initiation half cannot be
 * made exact on its own -- an exact 10.234 sent and stored would still be settled against a captured 10.23, because the comparison is the
 * same halalas -- so the two are one change and it is a financial one. Recorded as an open defect, with the figures.
 *
 * **2026-12-04: THE FIX EXISTS AND SHIPS OFF, so every figure below is still the figure.** Both halves, plus a third reader nobody had
 * named (the model's own `decimal:2` cast, which rewrote a whole dinar amount back down to two places on the way out of a column that had
 * room for three), now read `gcc.payments.myfatoorah_amounts_in_the_currencys_minor_unit`, which is off as it ships -- so this class
 * measures the shipped platform exactly as it did, and that is why none of its cases changed. What the row turns each of them into is
 * measured case for case in {@see TheMyFatoorahAmountFollowsTheCurrencysOwnCoinTest}, including the state that proves the two halves had
 * to move together: a widened check over an invoice still created short refuses every dinar payment outright. Enabling the row is the
 * owner's, as `owner-decisions.md` item 21 asks.
 *
 * **What gates it today**, measured and not assumed, so nobody reads this as an open wound on a shipped installation:
 * `GatewayCurrencyPolicy` refuses a KWD, BHD or OMR payment to any gateway not in
 * `gcc.storefronts.currency.verified_three_decimal_gateways`, which ships EMPTY -- but only while `GCC_STOREFRONT_CURRENCY` and
 * `GCC_STOREFRONTS_ENABLED` are on, and both ship off. On a shipped installation nothing refuses it; what makes it unreachable there is
 * that `myfatoorah.currency` ships `SAR`, which has two decimals. An operator who sets that one environment variable to KWD reaches it.
 *
 * Engines: SQLite (PHP 8.3) and MariaDB 10.11.14 (`phpunit.mysql.xml`, database `pharmacy_testing_id`).
 */
class AThreeDecimalPaymentIsTruncatedWhenItStartsTest extends MyFatoorahTestCase
{
    use BuildsPaymentRequestsTable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureGateway();
        $this->dinarIsTheGatewaysCurrency();
    }

    // ---- 1. the stored unit --------------------------------------------------------------------------------------------------------

    public function test_the_platform_column_holds_a_dinars_third_decimal(): void
    {
        $id = $this->makePaymentRequest(['payment_amount' => '10.234', 'currency_code' => 'KWD']);

        self::assertSame(
            '10.234',
            number_format((float) DB::table('payment_requests')->where('id', $id)->value('payment_amount'), 3, '.', ''),
            'D2-10\'s gap text named DECIMAL(24,2); that was the test harness\'s column and not the platform\'s',
        );
    }

    public function test_the_fixture_takes_its_precision_from_the_migration_that_sets_it(): void
    {
        [$precision, $scale] = self::paymentAmountScale();

        self::assertSame([40, 20], [$precision, $scale], 'the platform widened this column, and the fixture reads that migration');
        self::assertGreaterThanOrEqual(3, $scale, 'a column with fewer than three decimals cannot hold a dinar');
    }

    // ---- 2. the initiation half, pinned as the defect it is ----------------------------------------------------------------------------

    /**
     * The headline measurement: 10.234 dinars owed, 10.230 asked for.
     *
     * Read off the body that actually left the server, not off a helper, because the figure the gateway is told is the only thing that
     * decides what the customer pays.
     */
    public function test_a_dinar_payment_is_sent_to_the_gateway_four_fils_short_which_is_a_defect_and_not_the_behaviour_wanted(): void
    {
        $this->fakePaymentCreated();

        $result = app(PaymentInitiationService::class)->start(
            PaymentRequest::find($this->makePaymentRequest(['payment_amount' => '10.234', 'currency_code' => 'KWD'])),
        );

        self::assertTrue($result['ok']);
        self::assertSame(10.23, $this->theLastCreatePaymentBody()['Order']['Amount'], 'four fils of every such basket are not charged');
        self::assertSame('10.23', (string) $result['attempt']->expected_amount, 'and the attempt records the short figure as what is expected');
    }

    public function test_the_order_the_payment_is_for_still_says_ten_point_two_three_four(): void
    {
        $this->fakePaymentCreated();
        $id = $this->makePaymentRequest(['payment_amount' => '10.234', 'currency_code' => 'KWD']);

        app(PaymentInitiationService::class)->start(PaymentRequest::find($id));

        self::assertSame(
            '10.234',
            number_format((float) DB::table('payment_requests')->where('id', $id)->value('payment_amount'), 3, '.', ''),
            'the ledger and the gateway disagree about what this payment is for, and only the ledger is right',
        );
    }

    /**
     * Both checks that could have caught it compare in whole halalas, so neither of them can.
     *
     * STILL TRUE, and deliberately: this is the shipped state of `Money::SWITCH`, which is off, and every case in this class measures that
     * state. What the switch turns it into is measured in {@see TheMyFatoorahAmountFollowsTheCurrencysOwnCoinTest}, which asserts the same
     * three figures with the row on and gets 10.234, a mismatch and three decimals.
     */
    public function test_the_four_fils_shortfall_is_invisible_to_every_amount_check_on_this_path(): void
    {
        self::assertTrue(Money::equal('10.234', '10.23', 'KWD'), 'the captured amount and the expected amount read as equal');
        self::assertTrue(Money::equal('10.229', '10.234', 'KWD'), 'and a payment five fils SHORT reads as exact, which is the wider hole');
        self::assertSame('10.23', Money::format('10.234', 'KWD'), 'the figure an operator is shown is the short one too');
    }

    public function test_a_bahraini_dinar_and_an_omani_rial_are_truncated_the_same_way(): void
    {
        foreach (['BHD' => '10.234', 'OMR' => '7.555'] as $currency => $amount) {
            $this->dinarIsTheGatewaysCurrency($currency);
            $this->fakePaymentCreated();

            $result = app(PaymentInitiationService::class)->start(
                PaymentRequest::find($this->makePaymentRequest(['payment_amount' => $amount, 'currency_code' => $currency])),
            );

            self::assertTrue($result['ok'], 'the gateway accepted the payment, so the figure it was told is the measurement');
            self::assertSame(
                round((float) $amount, 2),
                $this->theLastCreatePaymentBody()['Order']['Amount'],
                "{$currency} loses its third decimal on the way out",
            );
        }
    }

    public function test_a_riyal_payment_is_unaffected_which_is_every_payment_this_platform_has_taken(): void
    {
        $this->dinarIsTheGatewaysCurrency('SAR');
        $this->fakePaymentCreated();

        $result = app(PaymentInitiationService::class)->start(
            PaymentRequest::find($this->makePaymentRequest(['payment_amount' => '150.00', 'currency_code' => 'SAR'])),
        );

        self::assertSame(150.0, $this->theLastCreatePaymentBody()['Order']['Amount']);
        self::assertSame('SAR', $this->theLastCreatePaymentBody()['Order']['Currency']);
    }

    // ---- 3. what gates it today -----------------------------------------------------------------------------------------------------

    public function test_the_three_decimal_gateway_list_ships_empty_so_the_switches_that_read_it_would_refuse_this_payment(): void
    {
        self::assertSame(
            [],
            (array) config('gcc.storefronts.currency.verified_three_decimal_gateways'),
            'no gateway has been verified for a third decimal, which is what GatewayCurrencyPolicy refuses on',
        );
        self::assertFalse((bool) config('gcc.storefronts.currency.enabled'), 'and that policy only judges while this is on');
    }

    public function test_the_gateways_own_currency_ships_as_the_riyal_so_a_shipped_installation_never_reaches_this(): void
    {
        // Read from the configuration FILE and not from the running configuration, which this class has deliberately set to the dinar.
        self::assertMatchesRegularExpression(
            "/'currency'\s*=>\s*env\('MYFATOORAH_CURRENCY',\s*\(require __DIR__ \. '\/home\.php'\)\['currency'\]\)/",
            (string) file_get_contents(config_path('myfatoorah.php')),
            'reaching the defect takes one environment variable, or a shop of a country whose money has three decimals',
        );
        self::assertStringContainsString("env('STORE_HOME_COUNTRY', '" . TheCountryOfThisShop::SHIPPED . "')", (string) file_get_contents(config_path('home.php')), 'and a shop says so itself');
        self::assertSame('SAR', (require config_path('home.php'))['currency']);
    }

}
