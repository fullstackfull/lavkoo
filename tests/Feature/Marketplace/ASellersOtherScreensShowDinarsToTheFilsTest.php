<?php

namespace Tests\Feature\Marketplace;

use App\Models\VendorLedgerEntry;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\TestCase;

/**
 * The seller app's screens beside the statement: the shelf, the day's briefing, the overview, the payouts and the fee preview (d:146).
 *
 * Each cut its money to two decimals on its own, as the statement did. And the briefing said what it was in from the store's settings and not from the
 * account: a shop that sells only in Kuwait was told that it holds so many riyals.
 */
class ASellersOtherScreensShowDinarsToTheFilsTest extends TestCase
{
    use BuildsSellerLedgerWorld;
    use GrantsSellerMarkets;
    use SellsInSeveralCurrencies;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildASellerSellingInAnyCurrency();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->giveOrdersTheColumnsItsWritersWrite();
        Schema::table('sellers', static fn (Blueprint $table) => $table->decimal('sales_commission_percentage', 40, 20)->nullable());
        foreach (['vendor_ledger_entries', 'order_item_commissions'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->createSellerLedgerTables();
        $this->createThePayoutRequestsTable();
    }

    protected function tearDown(): void
    {
        foreach (['vendor_ledger_entries', 'order_item_commissions', 'vendor_payout_requests'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->dropTheMarketGrantTable();
        $this->tearDownTheSellerSellingInAnyCurrency();

        parent::tearDown();
    }

    public function test_the_shelf_of_a_market_is_worth_what_its_prices_come_to(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'KW');
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $this->insertSellerProduct(id: 901, sellerId: self::SELLER, market: 'KW', stock: 3, unitPrice: 12.345);
        $this->insertSellerProduct(id: 902, sellerId: self::SELLER, market: 'KW', stock: 1, unitPrice: 0.331);
        $this->insertSellerProduct(id: 903, sellerId: self::SELLER, market: 'SA', stock: 3, unitPrice: 10.258);

        $worth = $this->sellerApi('get', 'seller-center/inventory/overview')->assertOk()->json('stock_value_by_currency');

        $this->assertEqualsCanonicalizing([
            ['currency_code' => 'KWD', 'stock_value' => 37.366],
            ['currency_code' => 'SAR', 'stock_value' => 30.77],
        ], $worth);
    }

    /** @return iterable<string, array{0: string, 1: float, 2: float, 3: float, 4?: string}> */
    public static function accountsOfOneCurrency(): iterable
    {
        yield 'dinars' => ['KWD', 12.22, 0.917, 11.303];
        yield 'riyals' => ['SAR', 98.4, 7.38, 91.02];
        yield 'riyals the ledger once labelled with the dinars their customer was browsing in' => ['SAR', 98.4, 7.38, 91.02, 'KWD'];
    }

    #[DataProvider('accountsOfOneCurrency')]
    public function test_an_account_is_briefed_in_the_money_it_is_in(string $currency, float $sale, float $commission, float $net, ?string $label = null): void
    {
        $this->earn(currency: $currency, sale: $sale, commission: $commission);
        DB::table('vendor_ledger_entries')->update(['currency' => $label ?? $currency]);

        $this->assertEquals(
            ['currency' => $currency, 'pending' => 0, 'withdrawable' => $net],
            $this->sellerApi('get', 'seller-center/control-tower/briefing')->assertOk()->json('balance'),
        );
        $this->assertEquals($net, $this->sellerApi('get', 'seller-center/overview')->assertOk()->json('finance.withdrawable'));
        $this->assertEquals($net, $this->sellerApi('get', 'seller-center/payouts')->assertOk()->json('withdrawable'));
    }

    public function test_an_account_with_nothing_on_it_is_briefed_in_the_stores_own_money_as_it_was(): void
    {
        $this->assertEquals(
            ['currency' => 'SAR', 'pending' => 0, 'withdrawable' => 0],
            $this->sellerApi('get', 'seller-center/control-tower/briefing')->assertOk()->json('balance'),
        );
    }

    /** An installation that has not said what its money is labels no entry and no order, and an answer goes on saying that it does not know. */
    public function test_a_store_that_has_named_no_currency_is_told_none_as_it_was(): void
    {
        DB::table('business_settings')->where('type', 'system_default_currency')->delete();
        Cache::flush();
        $this->earn(currency: null, sale: 98.4, commission: 7.38);
        $this->aDeliveredSale(orderId: 1, amount: 98.4, currency: null, on: now());

        $balance = $this->sellerApi('get', 'seller-center/control-tower/briefing')->assertOk()->json('balance');
        $fees = $this->sellerApi('get', 'orders/1/breakdown')->assertOk()->json('fees');

        $this->assertSame([null, 91.02], [$balance['currency'], $balance['withdrawable']]);
        $this->assertSame([null, 98.4], [$fees['currency'], $fees['items']['price']]);
    }

    public function test_a_day_of_sales_in_dinars_is_briefed_to_the_fils(): void
    {
        $this->turnTheCurrencyNamingOn();
        $this->aDeliveredSale(orderId: 1, amount: 12.831, currency: 'KWD', on: now());
        $this->aDeliveredSale(orderId: 2, amount: 0.335, currency: 'KWD', on: now());

        $today = $this->sellerApi('get', 'seller-center/control-tower/briefing')->assertOk()->json('today');

        $this->assertEquals([13.166, 'KWD'], [$today['revenue'], $today['currency_code']]);
    }

    /**
     * A price typed in with no product is previewed in the market the seller works in, and to the cent where none is named: the store's own money, as before.
     *
     * @return iterable<string, array{?string, array<string, float>}>
     */
    public static function marketsASellerWorksIn(): iterable
    {
        yield 'Kuwait' => ['KW', [
            'unit_price' => 12.345, 'discount_per_unit' => 0.125, 'gross' => 24.69,
            'commissionable_amount' => 24.44, 'commission_amount' => 1.833, 'seller_receives' => 22.607,
        ]];
        yield 'none' => [null, [
            'unit_price' => 12.35, 'discount_per_unit' => 0.13, 'gross' => 24.69,
            'commissionable_amount' => 24.44, 'commission_amount' => 1.83, 'seller_receives' => 22.61,
        ]];
    }

    /** @param array<string, float> $preview */
    #[DataProvider('marketsASellerWorksIn')]
    public function test_a_typed_price_is_previewed_in_the_market_it_would_be_sold_in(?string $market, array $preview): void
    {
        DB::table('currencies')->insert(['code' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->insert(['type' => 'sales_commission', 'value' => '7.5']);
        Cache::flush();
        if ($market !== null) {
            $this->switchMarketScopesOn();
            config(['gcc.storefronts.currency.enabled' => true]);
            $this->grantMarket(sellerId: self::SELLER, market: $market);
        }

        $answer = $this->sellerApi('get', 'seller-center/finance/fee-simulator?unit_price=12.345&discount=0.125&quantity=2')->assertOk()->json();

        $this->assertEquals($preview, array_intersect_key($answer, $preview));
    }

    /** @return iterable<string, array{string, array<string, float>}> */
    public static function discountsThatEndInsideAFils(): iterable
    {
        yield '10% of 12.345, shown as what lies between the price and the sale' => [
            'unit_price=12.345&discount=1.2345&quantity=1',
            ['unit_price' => 12.345, 'discount_per_unit' => 1.234, 'gross' => 12.345, 'commissionable_amount' => 11.111],
        ];
        yield 'three at 15% off 4.337, settled once and not three times' => [
            'unit_price=4.337&discount=0.65055&quantity=3',
            ['unit_price' => 4.337, 'discount_per_unit' => 0.651, 'gross' => 13.011, 'commissionable_amount' => 11.059],
        ];
    }

    /** @param array<string, float> $preview */
    #[DataProvider('discountsThatEndInsideAFils')]
    public function test_the_fee_preview_of_a_percentage_discount_is_the_sale_the_books_would_keep(string $sale, array $preview): void
    {
        DB::table('currencies')->insert(['code' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => 1, 'status' => 1]);
        Cache::flush();
        $this->switchMarketScopesOn();
        config(['gcc.storefronts.currency.enabled' => true]);
        $this->grantMarket(sellerId: self::SELLER, market: 'KW');

        $answer = $this->sellerApi('get', 'seller-center/finance/fee-simulator?' . $sale)->assertOk()->json();

        $this->assertEquals($preview, array_intersect_key($answer, $preview));
    }

    /** One sale as the checkout leaves it, past the days a return may take: the record of its commission, its earning and the charge. */
    private function earn(?string $currency, float $sale, float $commission): void
    {
        $this->recordTheCommissionOf(self::SELLER, orderId: 1, orderLine: 1, currency: $currency, sale: $sale, commission: $commission);

        $entries = [[VendorLedgerEntry::TYPE_ORDER_EARNING, $sale, 0.0], [VendorLedgerEntry::TYPE_COMMISSION_CHARGE, 0.0, $commission]];

        foreach ($entries as [$type, $credit, $debit]) {
            app(VendorLedger::class)->record(
                sellerId: self::SELLER,
                entryType: $type,
                credit: $credit,
                debit: $debit,
                status: VendorLedgerEntry::STATUS_AVAILABLE,
                referenceType: 'order_details',
                referenceId: 1,
                currency: $currency,
            );
        }
    }
}
