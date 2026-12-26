<?php

namespace Tests\Feature\Wallet;

use App\Models\Admin;
use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Loyalty\WhatAPointIsWorth;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\Loyalty\PointConversions;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * "Points-to-wallet, refund and referral credits are computed with the same helper" (e:397), asked of the wallets.
 *
 * One figure is put behind each of the three -- a refund request of 33.3355, a referral reward of 33.3355 and the points that buy
 * 33.3355 -- and each is paid through the door a shop pays it through. It has four decimals so that whatever an own conversion rounds off
 * on the way shows. Under `every_path_as_stored` all of them put 33.3355 into the wallet, in every store. As it ships they do not, and the
 * second test keeps by how much they part: what each door pays today is its own test's to pin
 * ({@see \Tests\Feature\Refund\TheRefundDeskCreditsTheStoredAmountTest}, {@see \Tests\Feature\Referral\EveryReferralWriterPaysOneFigureTest},
 * {@see \Tests\Feature\Loyalty\PointsReachTheWalletAsStoredTest}).
 *
 * The points are counted in dollars throughout (`one_dollar_per_rate`), because under the other two rules they do not name a figure in the
 * wallet's unit that a helper could be handed.
 */
class PointsARefundAndAReferralAreOneFigureTest extends TestCase
{
    use BuildsReferralRewardWorld;

    private const THE_FIGURE = 33.3355;

    /** At two thousand points to the dollar. */
    private const POINTS_WORTH_IT = 66671;

    private const POINTS_PER_DOLLAR = '2000';

    private const VENDOR_ORDER = 100;

    /** @return array<string, array{array{string, float}|null, string}> what it sells in, null for one currency, and the decimals its operator typed */
    private static function stores(): array
    {
        return [
            'riyals' => [['SAR', 3.75], '2'],
            'dirhams' => [['AED', 3.6725], '2'],
            'dinars' => [['KWD', 0.307], '3'],
            'one currency' => [null, '2'],
            'one currency, where the operator typed no decimals' => [null, '0'],
        ];
    }

    /** @return iterable<string, array{string}> */
    public static function everyStore(): iterable
    {
        foreach (array_keys(self::stores()) as $store) {
            yield $store => [$store];
        }
    }

    #[DataProvider('everyStore')]
    public function test_one_stored_figure_is_one_credit_whichever_of_the_three_pays_it(string $store): void
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED]);

        foreach ($this->whatEachDoorPuts($store) as $door => [$credited, $held]) {
            $this->assertEqualsWithDelta(self::THE_FIGURE, $credited, 0.000000001, "{$door}: what the ledger row credits");
            $this->assertEqualsWithDelta(self::THE_FIGURE, $held, 0.000000001, "{$door}: what the wallet holds");
        }
    }

    /** @return iterable<string, array{string, float, float}> what the floor leaves of the refund and of the reward, and what the points pay */
    public static function whatTheyPartByAsItShips(): iterable
    {
        yield 'riyals' => ['riyals', 125.00 / 3.75, self::THE_FIGURE];
        yield 'dirhams' => ['dirhams', 122.42 / 3.6725, self::THE_FIGURE * 3.67 / 3.6725];
        yield 'one currency' => ['one currency', 33.33, self::THE_FIGURE];
        yield 'one currency, where the operator typed no decimals' => ['one currency, where the operator typed no decimals', 33.33, self::THE_FIGURE];
    }

    /** Nothing is said about the wallet's setting here, so this is the reading a shop is given. */
    #[DataProvider('whatTheyPartByAsItShips')]
    public function test_as_it_ships_the_points_part_from_the_other_two(string $store, float $floored, float $points): void
    {
        $paid = array_map(static fn (array $door): float => $door[0], $this->whatEachDoorPuts($store));

        $this->assertEqualsWithDelta(
            ['a refund' => $floored, 'a referral' => $floored, 'points in the app' => $points, 'points on the website' => $points],
            $paid,
            0.000000001,
        );
    }

    /** @return array<string, array{float, float}> by door, the ledger row's credit and the wallet after it, each in a shop of its own */
    private function whatEachDoorPuts(string $store): array
    {
        config(['gcc.loyalty.point_value' => WhatAPointIsWorth::ONE_DOLLAR_PER_RATE]);

        return [
            'a refund' => $this->inAShopOfItsOwn($store, $this->aRefundIsPaid(...)),
            'a referral' => $this->inAShopOfItsOwn($store, $this->aReferralIsRewarded(...)),
            'points in the app' => $this->inAShopOfItsOwn($store, fn (Closure $sell) => $this->pointsAreConverted($sell, 'inTheApp')),
            'points on the website' => $this->inAShopOfItsOwn($store, fn (Closure $sell) => $this->pointsAreConverted($sell, 'onTheWebsite')),
        ];
    }

    /**
     * @param Closure(Closure(): void): void $pay builds its tables, opens the store with the closure it is given, and pays customer 1
     * @return array{float, float}
     */
    private function inAShopOfItsOwn(string $store, Closure $pay): array
    {
        WalletTables::guardTestDatabase();
        Schema::dropAllTables();

        $pay(fn () => $this->openTheStore($store));

        return [(float) DB::table('wallet_transactions')->sole()->credit, WalletTables::walletBalance(1)];
    }

    private function openTheStore(string $store): void
    {
        [$sellsIn, $decimalsShown] = self::stores()[$store];
        WalletTables::setSetting('decimal_point_settings', $decimalsShown);
        WalletTables::forgetTheRateOfTheSession();
        if ($sellsIn !== null) {
            WalletTables::sellIn(code: $sellsIn[0], perDollar: $sellsIn[1]);

            return;
        }
        WalletTables::setSetting('system_default_currency', (string) WalletTables::addCurrency('USD', 1));
    }

    private function aRefundIsPaid(Closure $openTheStore): void
    {
        RefundFlows::createTables();
        RefundFlows::seedSettingsAndCustomer();
        $openTheStore();
        RefundFlows::seedOrderLine(orderStatus: 'delivered', sellerId: 1);
        RefundFlows::seedRefundRequest();
        DB::table('refund_requests')->update(['amount' => self::THE_FIGURE]);
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1]), 'admin');

        RefundFlows::markRefunded();
    }

    private function aReferralIsRewarded(Closure $openTheStore): void
    {
        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();
        $openTheStore();
        WalletTables::setSetting('ref_earning_exchange_rate', (string) self::THE_FIGURE);
        $this->makeOrder(id: self::VENDOR_ORDER, attributes: $this->undeliveredVendorOrder());

        $this->deliverThroughVendorPanel(self::VENDOR_ORDER);
    }

    private function pointsAreConverted(Closure $openTheStore, string $screen): void
    {
        RefundFlows::createTables();
        RefundFlows::seedSettingsAndCustomer();
        $openTheStore();
        WalletTables::setSetting('loyalty_point_minimum_point', '10');
        WalletTables::setSetting('loyalty_point_exchange_rate', self::POINTS_PER_DOLLAR);
        DB::table('users')->update(['loyalty_point' => self::POINTS_WORTH_IT]);
        Mail::fake();

        PointConversions::{$screen}(customerId: RefundFlows::CUSTOMER_ID, points: self::POINTS_WORTH_IT);
    }
}
