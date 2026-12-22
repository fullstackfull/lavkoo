<?php

namespace Tests\Feature\Loyalty;

use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Customer\WalletMinorUnit;
use App\Services\Loyalty\WhatAPointIsWorth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\KeepsTranslateOffLanguageFiles;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\Loyalty\PointConversions;
use Tests\Support\Refund\RefundTables;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * What 333 points put into the wallet, on both screens, under both settings that have a say in it (e:396, e:397).
 *
 * `gcc.loyalty.point_value` says what a point is worth, and `gcc.wallet.how_a_stored_figure_reaches_the_wallet` says how a figure in the
 * wallet's own unit gets there. The two meet at one place only: while a rate of points buys a DOLLAR the points name such a figure, 3.33,
 * and `every_path_as_stored` puts it in as it is. Before that it went through the rate as the store's currency rounds it and back through
 * the rate as it stands, which in dirhams is 3.67 and 3.6725 and pays 3.3277. In riyals the two are one figure, 3.75, so there every reading
 * of the wallet's setting pays the same, and it is the store that sells in dirhams that tells them apart.
 *
 * While a rate of points buys a unit of the currency in force, and on the website while each path keeps its own formula, no figure in the
 * wallet's unit exists before the writer's division, and the app's own formula names one only by dropping the rounding it pays through
 * today. So the wallet's setting has nothing to move here until the point's own says that a rate of them buys a dollar.
 */
class PointsReachTheWalletAsStoredTest extends TestCase
{
    use KeepsTranslateOffLanguageFiles;

    private const CUSTOMER_ID = 1;

    private const POINTS = 333;

    private const POINTS_HELD = 10000;

    /** 333 points at a hundred to the unit. */
    private const UNITS = 3.33;

    private const DIRHAMS_PER_DOLLAR = 3.6725;

    private const RIYALS_PER_DOLLAR = 3.75;

    /** The rate as the dirham's own two places round it, which is what the app's formula multiplies by. */
    private const DIRHAMS_ROUNDED = 3.67;

    protected function setUp(): void
    {
        parent::setUp();

        WalletTables::reset();
        LoyaltyTables::create();
        RefundTables::create();
        WalletTables::setSetting('wallet_status', '1');
        WalletTables::setSetting('loyalty_point_minimum_point', '10');
        WalletTables::setSetting('decimal_point_settings', '2');
        LoyaltyTables::enableLoyaltyPoints();
        WalletTables::seedCustomer(self::CUSTOMER_ID, 0.0);
        DB::table('users')->where('id', self::CUSTOMER_ID)->update(['loyalty_point' => self::POINTS_HELD]);
        $this->keepTranslateOffLanguageFiles();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        $this->assertLanguageFilesUntouched();

        parent::tearDown();
    }

    /** @return array<string, array{string, bool}> each reading of the wallet's setting, and whether points may go in as stored under it */
    private static function readings(): array
    {
        return [
            'as each path does today' => [HowAStoredFigureReachesTheWallet::AS_EACH_PATH_DOES_TODAY, false],
            'the order edits as stored' => [HowAStoredFigureReachesTheWallet::ORDER_EDITS_AS_STORED, false],
            'every path as stored' => [HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED, true],
        ];
    }

    private const RULES = [
        WhatAPointIsWorth::AS_EACH_PATH_DOES_TODAY,
        WhatAPointIsWorth::ONE_DOLLAR_PER_RATE,
        WhatAPointIsWorth::ONE_UNIT_IN_FORCE_PER_RATE,
    ];

    /** @return iterable<string, array{string, string, string, string, float}> */
    public static function everyRuleUnderEveryReading(): iterable
    {
        $aDollar = [
            'dirhams' => self::UNITS * self::DIRHAMS_ROUNDED / self::DIRHAMS_PER_DOLLAR,
            'riyals' => self::UNITS,
            'one currency' => self::UNITS,
        ];
        $aUnitInForce = [
            'dirhams' => self::UNITS / self::DIRHAMS_PER_DOLLAR,
            'riyals' => self::UNITS / self::RIYALS_PER_DOLLAR,
            'one currency' => self::UNITS / self::RIYALS_PER_DOLLAR,
        ];

        foreach (['dirhams', 'riyals', 'one currency'] as $store) {
            foreach (self::RULES as $rule) {
                foreach (self::readings() as $name => [$reading, $asStored]) {
                    foreach (['inTheApp', 'onTheWebsite'] as $screen) {
                        $countsInDollars = $rule === WhatAPointIsWorth::ONE_DOLLAR_PER_RATE
                            || ($rule === WhatAPointIsWorth::AS_EACH_PATH_DOES_TODAY && $screen === 'inTheApp');
                        $paid = $countsInDollars ? $aDollar[$store] : $aUnitInForce[$store];

                        yield "{$store}, {$rule}, {$name}, {$screen}" => [
                            $store,
                            $rule,
                            $reading,
                            $screen,
                            $asStored && $rule === WhatAPointIsWorth::ONE_DOLLAR_PER_RATE ? self::UNITS : $paid,
                        ];
                    }
                }
            }
        }
    }

    #[DataProvider('everyRuleUnderEveryReading')]
    public function test_the_points_pay_what_the_two_settings_say_together(
        string $store,
        string $rule,
        string $reading,
        string $screen,
        float $paid,
    ): void {
        config(['gcc.loyalty.point_value' => $rule, HowAStoredFigureReachesTheWallet::SETTING => $reading]);
        $this->openTheStore($store);

        PointConversions::{$screen}(customerId: self::CUSTOMER_ID, points: self::POINTS);

        $this->assertTheConversionPaid($paid);
    }

    /** There is no floor on this path for a reading to give back: the decimals a shop shows change none of these figures. */
    public function test_the_decimals_a_shop_shows_never_touch_what_points_pay(): void
    {
        $this->openTheStore('dirhams');

        foreach (self::RULES as $rule) {
            config(['gcc.loyalty.point_value' => $rule]);
            foreach (['inTheApp', 'onTheWebsite'] as $screen) {
                $paid = [];
                foreach (['0', '2', '3'] as $decimalsShown) {
                    WalletTables::setSetting('decimal_point_settings', $decimalsShown);
                    PointConversions::{$screen}(customerId: self::CUSTOMER_ID, points: self::POINTS);
                    $paid[] = (string) DB::table('wallet_transactions')->orderByDesc('id')->value('credit');
                }

                $this->assertCount(1, array_unique($paid), "{$rule}, {$screen}: " . implode(', ', $paid));
            }
        }
    }

    public function test_points_are_counted_in_the_smallest_coin_where_that_switch_is_on(): void
    {
        config([
            'gcc.loyalty.point_value' => WhatAPointIsWorth::ONE_DOLLAR_PER_RATE,
            HowAStoredFigureReachesTheWallet::SETTING => HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED,
            WalletMinorUnit::CREDITS_SWITCH => true,
        ]);
        WalletTables::setSetting('loyalty_point_exchange_rate', '1000');
        $this->openTheStore('dirhams');

        PointConversions::inTheApp(customerId: self::CUSTOMER_ID, points: self::POINTS);

        $this->assertTheConversionPaid(0.33);
    }

    private function openTheStore(string $store): void
    {
        [$code, $rate] = $store === 'dirhams' ? ['AED', self::DIRHAMS_PER_DOLLAR] : ['SAR', self::RIYALS_PER_DOLLAR];
        WalletTables::sellIn(code: $code, perDollar: $rate);
        if ($store === 'one currency') {
            WalletTables::setSetting('currency_model', 'single_currency');
        }
        session(['currency_code' => $code, 'currency_exchange_rate' => $rate]);
    }

    private function assertTheConversionPaid(float $paid): void
    {
        $row = DB::table('wallet_transactions')->sole();

        $this->assertSame('loyalty_point', $row->transaction_type);
        $this->assertEqualsWithDelta($paid, (float) $row->credit, 0.000000001, 'what the ledger row credits');
        $this->assertSame([0.0, 0.0], [(float) $row->debit, (float) $row->admin_bonus]);
        $this->assertEqualsWithDelta($paid, (float) $row->balance, 0.000000001, 'what the ledger row says the wallet holds');
        $this->assertEqualsWithDelta($paid, WalletTables::walletBalance(self::CUSTOMER_ID), 0.000000001, 'and what it holds');

        $this->assertSame((float) self::POINTS, (float) DB::table('loyalty_point_transactions')->sole()->debit, 'the points paid for it');
        $this->assertSame((float) (self::POINTS_HELD - self::POINTS), LoyaltyTables::loyaltyPointsOf(self::CUSTOMER_ID));
    }
}
