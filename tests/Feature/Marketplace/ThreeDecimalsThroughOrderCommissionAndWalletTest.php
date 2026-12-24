<?php

namespace Tests\Feature\Marketplace;

use App\Contracts\Repositories\CustomerMarketWalletAccountRepositoryInterface;
use App\Models\User;
use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\ThreeDecimalGateways;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsLedgerTables;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;
use Tests\Support\KeepsOrderDebugLogClean;
use Tests\Support\PaysAtAnHonestGateway;
use Tests\Support\Wallet\ProvesMarketAccounts;

/**
 * d:146, "KWD, BHD and OMR amounts keep three decimals through order, wallet and commission", measured as the one sentence it is. The three tills are
 * {@see \Tests\Feature\Pos\ASaleOfThreeDecimalsAtTheTillTest}.
 *
 * A PRICE, A DISCOUNT AND A SHIPPING COST ARE TYPED, 12.447 less 0.107 and 1.237 to send it, and one customer lives through two orders:
 *
 *  1. three units paid on delivery. The order is saved again by its seller, from the app, which serves no storefront; it is delivered; and the refund
 *     desk gives the money back into the customer's wallet of that market.
 *  2. one unit paid at a gateway. Its seller makes it two, and the customer pays what that leaves due out of that wallet. It is delivered and given back
 *     too, into a wallet that holds money already.
 *
 * Every other figure is the platform's, read where it put it: the order, its line, its tax and the row that tax is reported from; the commission as it
 * is recorded at the sale, after the edit, on the settlement of the delivery, on the seller's balance, in the seller's statement and, with the shipping,
 * in the platform's own books; and the balance before, the movement and the balance after, on the account of the market and on its ledger. The
 * commission is 7.6 %, which leaves a fourth and a fifth decimal behind that are more than half a coin: 2.81352 is 2.814. Cut and not rounded it would
 * be 2.813, and in a money of two decimals 2.81.
 *
 * THE SWITCHES that carry the third decimal, all of which ship off: `gcc.storefronts.enabled`, `gcc.storefronts.currency.enabled` and the market's own
 * `active`; `gcc.wallet.how_a_stored_figure_reaches_the_wallet`, on every path as stored; `gcc.storefronts.market_accounts.*` for a wallet of the
 * market's own; and for the gateway of the second order `gcc.storefronts.currency.verified_three_decimal_gateways` with
 * `gcc.payments.amount_in_the_currencys_minor_unit`. With all of them as shipped a Saudi customer lives through the same two orders, and the figures are
 * the ones the platform always had. `gcc.storefronts.currency.how_many_decimals_a_conversion_keeps` is left as it ships: no figure here is converted.
 *
 * The figures of the sales are ones whose tax is a whole number of fils. Where it is not, the platform keeps the fraction of a coin on the order, in
 * riyals as in dinars; how such a total is settled is not this criterion's.
 */
class ThreeDecimalsThroughOrderCommissionAndWalletTest extends ApiAddressTestCase
{
    use BuildsLedgerTables;
    use BuildsMarketAccountSchema;
    use FollowsASaleThroughTheSellersAccounts;
    use KeepsOrderDebugLogClean;
    use PaysAtAnHonestGateway;
    use ProvesMarketAccounts;

    private const COMMISSION = '7.6';

    /** What is typed for one unit, in each market: its product, its price, its discount and what it costs to send. */
    private const TYPED = [
        'SA' => ['product' => self::SAUDI_PRODUCT, 'price' => 100.55, 'discount' => 2.15, 'tax' => self::VAT],
        'KW' => ['product' => self::KUWAITI_PRODUCT, 'price' => 12.447, 'discount' => 0.107, 'tax' => self::MUNICIPALITY_FEE],
        'BH' => ['product' => self::BAHRAINI_PRODUCT, 'price' => 12.447, 'discount' => 0.107, 'tax' => self::MUNICIPALITY_FEE],
        'OM' => ['product' => self::OMANI_PRODUCT, 'price' => 12.447, 'discount' => 0.107, 'tax' => self::MUNICIPALITY_FEE],
    ];

    /** Whatever the units: the cost typed on the product, which is how a storefront of its own money charges it. Saudi Arabia has a method of 25. */
    private const SHIPPING = 1.237;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberOrderDebugLog();
        $this->buildTheWorldOfASellersSale(commissionPercentage: self::COMMISSION);
        $this->createWalletAndLoyaltyLedgers();
        $this->ledgerMigration()->up();
        $this->runMarketAccountMigration();

        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        DB::table('shipping_methods')->insert(['id' => 1, 'creator_id' => 1, 'creator_type' => 'admin', 'title' => 'Company vehicle', 'cost' => 25, 'status' => 1]);
        DB::table('products')->where('storefront_country', '!=', 'SA')->update(['shipping_cost' => self::SHIPPING]);
        $this->setSetting('wallet_status', '1');
        $this->setSetting('wallet_add_refund', '1');
        foreach (['BHD' => 0.376, 'OMR' => 0.385] as $code => $perDollar) {
            DB::table('currencies')->where('code', $code)->update(['exchange_rate' => $perDollar]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    /** @return array<string, array{string, string}> */
    public static function theMoneysOfThreeDecimals(): array
    {
        return ['Kuwaiti dinars' => ['KW', 'KWD'], 'Bahraini dinars' => ['BH', 'BHD'], 'Omani rials' => ['OM', 'OMR']];
    }

    #[DataProvider('theMoneysOfThreeDecimals')]
    public function test_an_order_keeps_its_third_decimal_and_so_does_its_commission_as_far_as_the_sellers_statement(string $country, string $currency): void
    {
        $this->countEveryCoin();
        $order = $this->threeUnitsPaidOnDelivery($country);

        $asSold = [
            'price' => 12.447, 'discount' => 0.321, 'tax' => 1.851, 'tax row' => 1.851, 'shipping' => 1.237, 'total' => 40.108,
            'commission' => 2.814, 'currency' => $currency,
        ];
        $this->assertSame($asSold, $this->theOrder($order));
        $taxed = DB::table('order_taxes')->sole();
        $this->assertSame([37.02, 38.871], [$this->figure($taxed->before_tax_amount), $this->figure($taxed->after_tax_amount)], 'the goods, and with their tax');

        $this->saveTheOrderFromTheSellerApp($order);
        $this->assertSame($asSold, $this->theOrder($order), 'and as its seller saved it again, from a place that serves no storefront');

        $this->deliverTheOrder($order);
        $this->assertSame($this->whatEveryPlaceSays(sale: 37.02, tax: 1.851, commission: 2.814, net: 34.206, total: 40.108, shipping: 1.237), $this->whatEveryPlaceSaysOf($order));
        $this->assertSame([$currency], DB::table('order_transactions')->pluck('currency_code')->all());
    }

    #[DataProvider('theMoneysOfThreeDecimals')]
    public function test_a_wallet_is_credited_debited_and_left_with_its_third_decimal(string $country, string $currency): void
    {
        $this->countEveryCoin();
        $first = $this->threeUnitsPaidOnDelivery($country);
        $this->deliverTheOrder($first);
        $this->givesItsCustomersAWalletOfItsOwn($country, $currency, $first->customer);
        $this->assertSame(0.0, $this->marketWalletBalance($first->customer->id, $country), 'before');

        $this->theRefundDeskCreditsTheWallet($first);
        $this->assertSame(38.871, $this->marketWalletBalance($first->customer->id, $country), 'three units and their tax');

        $second = $this->aSecondUnitIsPaidFromTheWallet($first->customer, $country, wire: ['amount' => 14.194, 'currency' => $currency], due: 12.957);

        $this->assertSame(25.914, $this->marketWalletBalance($first->customer->id, $country), 'after');
        $this->assertSame(
            [
                'price' => 12.447, 'discount' => 0.214, 'tax' => 1.234, 'tax row' => 1.234, 'shipping' => 1.237, 'total' => 27.151,
                'commission' => 1.876, 'currency' => $currency,
            ],
            $this->theOrder($second),
        );

        $this->deliverTheOrder($second);
        $this->theRefundDeskCreditsTheWallet($second);
        $this->assertSame(51.828, $this->marketWalletBalance($first->customer->id, $country), 'two units and their tax, on top of what was left');
        $this->assertSame(51.828, $this->figure($first->customer->fresh()->wallet_balance), 'on the customer, who had nothing in any other market');
        $this->assertSame(
            [
                ['credit' => 38.871, 'debit' => 0.0, 'balance' => 38.871, 'market' => $country, 'currency' => $currency],
                ['credit' => 0.0, 'debit' => 12.957, 'balance' => 25.914, 'market' => $country, 'currency' => $currency],
                ['credit' => 25.914, 'debit' => 0.0, 'balance' => 51.828, 'market' => $country, 'currency' => $currency],
            ],
            $this->theMovements(),
        );
    }

    /** Every figure is one that the platform wrote before any of those switches existed: riyals and halalas, no currency on the row, and the line's commission recorded unrounded. */
    public function test_with_every_switch_as_shipped_a_saudi_order_is_charged_and_settled_as_it_always_was(): void
    {
        $this->everySwitchIsAsItShips();
        $order = $this->threeUnitsPaidOnDelivery('SA');

        $asSold = [
            'price' => 100.55, 'discount' => 6.45, 'tax' => 44.28, 'tax row' => 44.28, 'shipping' => 25.0, 'total' => 364.48,
            'commission' => 22.44, 'currency' => null,
        ];
        $this->assertSame($asSold, $this->theOrder($order));
        $this->saveTheOrderFromTheSellerApp($order);
        $this->assertSame($asSold, $this->theOrder($order));

        $this->deliverTheOrder($order);
        $this->assertSame(
            $this->whatEveryPlaceSays(sale: 295.2, tax: 44.28, commission: 22.44, net: 272.76, total: 364.48, shipping: 25.0, recorded: 22.4352),
            $this->whatEveryPlaceSaysOf($order),
        );
    }

    /** There is one wallet then, the customer's, and what a Saudi order gives back and takes is written to it. */
    public function test_with_every_switch_as_shipped_a_saudi_wallet_moves_as_it_always_did(): void
    {
        $this->everySwitchIsAsItShips();
        $first = $this->threeUnitsPaidOnDelivery('SA');
        $this->deliverTheOrder($first);

        $this->theRefundDeskCreditsTheWallet($first);
        $second = $this->aSecondUnitIsPaidFromTheWallet($first->customer, 'SA', wire: ['amount' => 138.16, 'currency' => 'SAR'], due: 113.16);
        $this->deliverTheOrder($second);
        $this->theRefundDeskCreditsTheWallet($second);

        $this->assertSame(
            [
                ['credit' => 339.48, 'debit' => 0.0, 'balance' => 339.48],
                ['credit' => 0.0, 'debit' => 113.16, 'balance' => 226.32],
                ['credit' => 226.32, 'debit' => 0.0, 'balance' => 452.64],
            ],
            array_map(static fn (array $movement): array => array_slice($movement, 0, 3), $this->theMovements()),
        );
        $this->assertSame(452.64, $this->figure($first->customer->fresh()->wallet_balance));
        $this->assertSame(0, DB::table('customer_market_wallet_accounts')->count());
    }

    // ---- the two orders ---------------------------------------------------------------------------------------------------------------

    private function threeUnitsPaidOnDelivery(string $country): object
    {
        ['product' => $product, 'price' => $price, 'discount' => $discount, 'tax' => $tax] = self::TYPED[$country];

        return $this->sellThroughTheCheckout(country: $country, productId: $product, price: $price, discount: $discount, tax: $tax, quantity: 3);
    }

    private function theRefundDeskCreditsTheWallet(object $order): void
    {
        $this->approveTheRefund($this->fileRefundOn(order: $order, customer: $order->customer), paymentMethod: 'customer_wallet');
        $this->flushHeaders();
    }

    /**
     * One unit, paid at the gateway; made two by its seller; and what that leaves due, paid by the customer from their wallet in the app.
     *
     * @param array{amount: float, currency: string} $wire what the gateway has to be asked for
     */
    private function aSecondUnitIsPaidFromTheWallet(User $customer, string $country, array $wire, float $due): object
    {
        $this->openTheGateways();
        ['product' => $product, 'price' => $price, 'discount' => $discount] = self::TYPED[$country];
        $this->putTheLineInTheCartOf($customer, country: $country, productId: $product, price: $price, discount: $discount);
        $this->theCustomerPaysAt(self::PAYTABS, $this->theAppStartsAPayment($customer, $country, self::PAYTABS));
        $this->assertSame($wire, $this->whatTheGatewayWasAskedToTake(self::PAYTABS));

        $order = $this->theOrderJustPlacedBy($customer);
        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
        $this->assertSame($due, $this->figure(DB::table('orders')->where('id', $order->id)->value('edit_due_amount')));

        $this->asCustomer($customer->fresh())
            ->postJson('/api/v1/edit-order/due-payment-by-wallet', ['order_id' => $order->id, 'payment_method' => 'wallet'])
            ->assertOk();
        $this->flushHeaders();

        return $order;
    }

    // ---- what is said of them -----------------------------------------------------------------------------------------------------------

    /** @return array<string, float|string|null> the tax row is what the tax of the order is reported from */
    private function theOrder(object $order): array
    {
        $saved = DB::table('orders')->where('id', $order->id)->sole();
        $line = DB::table('order_details')->where('order_id', $order->id)->sole();
        $this->assertSame($this->figure($saved->total_tax_amount), $this->figure($line->tax), 'the line says the tax its order states');
        $this->assertSame($saved->currency_code, $line->currency_code, 'and is in the currency its order is in');

        return [
            'price' => $this->figure($line->price), 'discount' => $this->figure($line->discount), 'tax' => $this->figure($line->tax),
            'tax row' => $this->figure(DB::table('order_taxes')->where('order_id', $order->id)->sole()->tax_amount),
            'shipping' => $this->figure($saved->shipping_cost), 'total' => $this->figure($saved->order_amount),
            'commission' => $this->figure($saved->admin_commission), 'currency' => $saved->currency_code,
        ];
    }

    /**
     * The commission, and what it leaves the seller, wherever a delivered sale is written down or shown to the seller who made it.
     *
     * @param float|null $recorded what the record of the line and the ledger hold, where that is not the commission the order settles
     * @return array<string, array<string, float>>
     */
    private function whatEveryPlaceSays(float $sale, float $tax, float $commission, float $net, float $total, float $shipping, ?float $recorded = null): array
    {
        $recorded ??= $commission;
        $recordedNet = $this->figure($sale - $recorded);

        return [
            'the commission recorded for the line' => ['sale' => $sale, 'commission' => $recorded, 'net' => $recordedNet],
            'the ledger' => ['sale' => $sale, 'commission' => $recorded, 'net' => $recordedNet],
            'the payment' => ['total' => $total, 'tax' => $tax, 'commission' => $commission, 'net' => $net],
            'the wallet' => ['tax' => $tax, 'commission' => $commission, 'net' => $net],
            'the books of the platform' => ['commission' => $commission, 'shipping' => $shipping, 'shipping of the payment' => $shipping],
            'the rule in the breakdown' => ['sale' => $sale, 'commission' => $commission],
            'the lines of the statement' => ['sale' => $sale, 'commission' => $commission, 'net' => $net],
            'the totals of the statement' => ['credits' => $sale, 'debits' => $commission, 'credits less debits' => $net, 'balance' => $net],
            'the reconciliation' => ['delivered' => $sale, 'commission' => $commission, 'net' => $net, 'credited' => $net],
            'the payout screen' => ['balance' => $recordedNet],
        ];
    }

    /** @return array<string, array<string, float|null>> */
    private function whatEveryPlaceSaysOf(object $order): array
    {
        $said = $this->whatIsSaidOfTheSale($order);
        $books = DB::table('admin_wallets')->sole();
        $said['the books of the platform'] = array_map($this->figure(...), [
            'commission' => $books->commission_earned,
            'shipping' => $books->delivery_charge_earned,
            'shipping of the payment' => DB::table('order_transactions')->where('order_id', $order->id)->sole()->delivery_charge,
        ]);
        $places = array_keys($this->whatEveryPlaceSays(sale: 0, tax: 0, commission: 0, net: 0, total: 0, shipping: 0));

        return array_combine($places, array_map(static fn (string $place): array => $said[$place], $places));
    }

    /** @return list<array<string, float|string|null>> the ledger of the wallet, oldest first */
    private function theMovements(): array
    {
        return DB::table('wallet_transactions')->orderBy('id')->get()->map(fn (object $row): array => [
            'credit' => $this->figure($row->credit), 'debit' => $this->figure($row->debit), 'balance' => $this->figure($row->balance),
            'market' => $row->storefront_country, 'currency' => $row->currency_code,
        ])->all();
    }

    /** Six decimals are three more than any coin has: what they drop is the noise of the machine's arithmetic and never money. */
    private function figure(float|int|string $amount): float
    {
        return round((float) $amount, 6);
    }

    // ---- the switches -------------------------------------------------------------------------------------------------------------------

    /** The switches of the docblock, beside the storefronts and their currency, which the checkout world has on. */
    private function countEveryCoin(): void
    {
        config([
            HowAStoredFigureReachesTheWallet::SETTING => HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED,
            ThreeDecimalGateways::SETTING => [self::PAYTABS],
            CurrencyMinorUnit::SWITCH => true,
        ]);
    }

    private function givesItsCustomersAWalletOfItsOwn(string $country, string $currency, User $customer): void
    {
        app(CustomerMarketWalletAccountRepositoryInterface::class)->open($customer->id, $country, $currency, null);
        config([
            'gcc.storefronts.market_accounts.enabled' => true,
            'gcc.storefronts.market_accounts.answers_for' => [$country],
            'gcc.storefronts.market_accounts.writes_for' => [$country],
        ]);
        $this->theAccountsAreProvenFor($country);
    }

    /** And a platform whose own money the riyal is, so that the amounts are riyals wherever they stand. */
    private function everySwitchIsAsItShips(): void
    {
        $this->setSetting('currency_model', 'single_currency');
        config(['gcc' => require config_path('gcc.php')]);
        StorefrontCatalog::flush();
    }
}
