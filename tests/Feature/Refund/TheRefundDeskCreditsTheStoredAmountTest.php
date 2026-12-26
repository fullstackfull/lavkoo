<?php

namespace Tests\Feature\Refund;

use App\Models\Admin;
use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Customer\WalletMinorUnit;
use App\Services\RefundStatusService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\KeepsTranslateOffLanguageFiles;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * What marking a refund paid puts into the wallet, against what the books give up for it (e:396, e:397).
 *
 * The refund request's amount is kept in the unit the wallet is kept in. The desk multiplies it by the rate, cuts the product at the decimals
 * the shop SHOWS and has the writer divide it again, so all the pair does is lose what the cut took -- and more than that where the rate has
 * moved since the administrator's session read it, because only the division reads the new one. The platform's earnings and the refund
 * transaction are lowered by the whole amount either way, and the difference is the customer's.
 *
 * That is what every shop does today and what ships goes on doing, because giving the difference back moves a Saudi figure.
 * `every_path_as_stored` is the reading that gives it back. Where the original payment answers instead, the desk is not asked at all:
 * {@see \Tests\Feature\Storefront\RefundGivesBackTheOriginalPaymentTest}.
 */
class TheRefundDeskCreditsTheStoredAmountTest extends TestCase
{
    use KeepsTranslateOffLanguageFiles;

    private const OPENING_BALANCE = 7.005;

    private const EARNING = 1000.0;

    protected function setUp(): void
    {
        parent::setUp();

        RefundFlows::createTables();
        RefundFlows::seedSettingsAndCustomer();
        DB::table('users')->where('id', RefundFlows::CUSTOMER_ID)->update(['wallet_balance' => self::OPENING_BALANCE]);
        $this->keepTranslateOffLanguageFiles();
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1]), 'admin');
    }

    protected function tearDown(): void
    {
        $this->assertLanguageFilesUntouched();
        RefundFlows::dropTables();

        parent::tearDown();
    }

    /** @return array<string, array{?float, string, float, float}> the rate, the decimals shown, the stored amount, and what the pair leaves of it */
    private static function stores(): array
    {
        return [
            'riyals, two decimals shown' => [3.75, '2', 100.50, 376.87 / 3.75],
            'riyals, and no decimals typed by the operator' => [3.75, '0', 100.50, 376.87 / 3.75],
            'one currency, two decimals shown' => [null, '2', 33.3355, 33.33],
            'one currency, no decimals shown' => [null, '0', 100.50, 100.0],
            'one currency, and an amount its two decimals can hold' => [null, '2', 40.25, 40.25],
        ];
    }

    /** @return iterable<string, array{string, ?float, string, float, float}> */
    public static function everyReadingInEachStore(): iterable
    {
        $readings = [
            HowAStoredFigureReachesTheWallet::AS_EACH_PATH_DOES_TODAY => false,
            HowAStoredFigureReachesTheWallet::ORDER_EDITS_AS_STORED => false,
            'every_path_as_stord' => false,
            HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED => true,
        ];

        foreach (self::stores() as $store => [$rate, $decimalsShown, $stored, $today]) {
            foreach ($readings as $reading => $asStored) {
                yield "{$store}, {$reading}" => [$reading, $rate, $decimalsShown, $stored, $asStored ? $stored : $today];
            }
        }
    }

    #[DataProvider('everyReadingInEachStore')]
    public function test_the_desk_credits_what_its_reading_says_and_the_books_give_up_the_whole_amount(
        string $reading,
        ?float $rate,
        string $decimalsShown,
        float $stored,
        float $credited,
    ): void {
        config([HowAStoredFigureReachesTheWallet::SETTING => $reading]);
        $this->openTheShop(rate: $rate, decimalsShown: $decimalsShown);

        $this->refund($stored);

        $this->assertTheRefundMoved(credited: $credited, givenUp: $stored);
    }

    /** @return array<string, array{string, float}> */
    public static function whatFortyBecomesOnceTheRateHasMoved(): array
    {
        return [
            'as it ships' => [HowAStoredFigureReachesTheWallet::ORDER_EDITS_AS_STORED, 40.0 * 3.75 / 4.0],
            'every path as stored' => [HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED, 40.0],
        ];
    }

    #[DataProvider('whatFortyBecomesOnceTheRateHasMoved')]
    public function test_a_rate_moved_since_the_session_read_it_reaches_one_half_of_the_pair(string $reading, float $credited): void
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => $reading]);
        $this->openTheShop(rate: 3.75, decimalsShown: '2');
        $this->assertSame(3.75, defaultCurrencyRate(), 'the rate the session keeps from here on');
        DB::table('currencies')->where('code', 'SAR')->update(['exchange_rate' => 4.0]);

        $this->refund(40.0);

        $this->assertTheRefundMoved(credited: $credited, givenUp: 40.0);
    }

    /** Counted in whole coins, the credit is the stored amount's own rounding and no longer the rounding of what the cut left. */
    public function test_a_refund_is_counted_in_the_smallest_coin_where_that_switch_is_on(): void
    {
        config([
            HowAStoredFigureReachesTheWallet::SETTING => HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED,
            WalletMinorUnit::CREDITS_SWITCH => true,
        ]);
        $this->openTheShop(rate: 3.75, decimalsShown: '2');

        $this->refund(33.3355);

        $this->assertTheRefundMoved(credited: 33.34, givenUp: 33.3355);
    }

    private function openTheShop(?float $rate, string $decimalsShown): void
    {
        WalletTables::setSetting('decimal_point_settings', $decimalsShown);
        if ($rate !== null) {
            WalletTables::sellIn(code: 'SAR', perDollar: $rate);
        }
    }

    private function refund(float $stored): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'delivered', sellerId: 1);
        RefundFlows::seedRefundRequest();
        DB::table('refund_requests')->where('id', RefundFlows::REFUND_ID)->update(['amount' => $stored]);

        $this->assertArrayNotHasKey('error', RefundFlows::markRefunded());
    }

    private function assertTheRefundMoved(float $credited, float $givenUp): void
    {
        $row = DB::table('wallet_transactions')->sole();
        $held = self::OPENING_BALANCE + $credited;

        $this->assertSame('order_refund', $row->transaction_type);
        $this->assertSame(RefundStatusService::REFUND_REFERENCE_PREFIX . RefundFlows::REFUND_ID, $row->reference);
        $this->assertEqualsWithDelta($credited, (float) $row->credit, 0.000000001, 'what the ledger row credits');
        $this->assertSame([0.0, 0.0], [(float) $row->debit, (float) $row->admin_bonus]);
        $this->assertEqualsWithDelta($held, (float) $row->balance, 0.000000001, 'what the ledger row says the wallet holds');
        $this->assertEqualsWithDelta($held, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID), 0.000000001, 'and what it holds');

        $earning = (float) DB::table('admin_wallets')->where('admin_id', 1)->value('inhouse_earning');
        $recorded = (float) DB::table('refund_transactions')->sole()->amount;
        $this->assertEqualsWithDelta(self::EARNING - $givenUp, $earning, 0.000000001, 'what the platform earned is lowered by the whole amount');
        $this->assertEqualsWithDelta($givenUp, $recorded, 0.000000001, 'and so says the refund itself');
    }
}
