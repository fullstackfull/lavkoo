<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnsureWalletIsOpenInStorefront;
use App\Models\User;
use App\Services\Checkout\WaysToPay;
use App\Services\Customer\WalletMinorUnit;
use App\Services\Customer\WalletOrderDebit;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Refund\CancelsPlacedOrders;
use Tests\Support\Wallet\WalletTables;

/**
 * A dinar has a thousandth, and a cancelled order gives back every one the wallet was debited (e:331).
 *
 * Two switches count a wallet's money in the market's own unit: one for what a checkout takes, one for what a credit gives. Both ask the
 * storefront being SERVED, which a checkout has and a panel has not. So an order of 10.015 dinars, taken at three places and given back
 * from a panel, comes back as 10.02 unless the giving back asks the order what its checkout counted in, and is then left alone.
 *
 * No route reaches this today: a market that trades in its own currency has the wallet closed, at both checkouts, until balances are kept
 * per market. The door is opened here to show that the figures are right on the day it is opened, and it is the only thing that is.
 */
class ACancelledDinarWalletOrderReturnsItsDebitTest extends ApiAddressTestCase
{
    use CancelsPlacedOrders;

    private const KUWAIT = 'KW';

    private const KUWAITI_PRODUCT = 3;

    private const OPENING = 150.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheSixStorefrontsWorld();
        $this->buildWhatACancellationReads();
        $this->withoutMiddleware(EnsureWalletIsOpenInStorefront::class);
        $this->app->instance(WaysToPay::class, $this->createStub(WaysToPay::class));
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
    }

    protected function tearDown(): void
    {
        $this->dropWhatACancellationReads();
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    /** @return array{0: User, 1: int} */
    private function aKuwaitiOrderPaidFromTheWallet(float $price): array
    {
        DB::table('products')->where('id', self::KUWAITI_PRODUCT)->update(['unit_price' => $price]);
        $customer = $this->makeCustomer(['wallet_balance' => self::OPENING]);
        $this->fillTheCart($customer, self::KUWAIT, self::KUWAITI_PRODUCT);
        [$order] = $this->payFromTheWallet($customer, ['X-Storefront' => self::KUWAIT]);
        $recorded = DB::table('orders')->where('id', $order)->first(['storefront_country', 'currency_code', 'order_amount']);
        $this->assertSame(
            [self::KUWAIT, 'KWD', $price],
            [$recorded->storefront_country, $recorded->currency_code, (float) $recorded->order_amount],
            'the order says where it was sold and in what',
        );

        return [$customer, $order];
    }

    /** @return array<string, array{debits: bool, credits: bool, price: float, debit: float}> */
    public static function howTheUnitsAreCounted(): array
    {
        return [
            'both at two places, as shipped' => ['debits' => false, 'credits' => false, 'price' => 10.015, 'debit' => 10.02],
            'both at the dinar\'s three' => ['debits' => true, 'credits' => true, 'price' => 10.015, 'debit' => 10.015],
            'only the debits at three' => ['debits' => true, 'credits' => false, 'price' => 10.015, 'debit' => 10.015],
            'an amount finer than the dinar itself' => ['debits' => true, 'credits' => true, 'price' => 10.0156, 'debit' => 10.016],
        ];
    }

    #[DataProvider('howTheUnitsAreCounted')]
    public function test_a_cancellation_gives_back_the_dinars_the_checkout_took(bool $debits, bool $credits, float $price, float $debit): void
    {
        config([WalletOrderDebit::MARKET_MINOR_UNIT_SWITCH => $debits, WalletMinorUnit::CREDITS_SWITCH => $credits]);
        [$customer, $order] = $this->aKuwaitiOrderPaidFromTheWallet($price);
        $this->assertSame($debit, $this->debitedFrom($customer));
        $this->assertSame(
            round(self::OPENING - $debit, 3),
            WalletTables::walletBalance($customer->id),
            'the balance is short of the debit and of nothing else',
        );

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame([['order_cancel_' . $order, $debit]], $this->givenBackTo($customer));
        $this->assertSame(self::OPENING, WalletTables::walletBalance($customer->id));
    }
}
