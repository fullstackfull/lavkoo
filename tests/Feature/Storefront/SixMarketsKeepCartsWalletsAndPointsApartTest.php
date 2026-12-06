<?php

namespace Tests\Feature\Storefront;

use App\Enums\Wallet\MarketBalanceKind;
use App\Enums\Wallet\MarketBalanceRefusal;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Wallet\CustomerMarketBalances;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;

/**
 * M2-05's span: one customer's cart, wallet and loyalty points are the market's own, for all six markets, in ONE world.
 *
 * The three halves were each proven apart -- the cart for every ordered pair of the six ({@see StorefrontSixCountryIsolationTest}), the
 * balances for the six markets on a database built for the accounts alone ({@see \Tests\Feature\Wallet\MarketAccountIsolationTest}) -- and two
 * tests that each assume the other's half prove no span: neither says that a REAL checkout, in a world where the carts and the accounts are
 * both present, leaves the other five markets' money where it was. That is what this class says, through the v1 cash-on-delivery route the
 * app uses, with the market accounts' own migrations run on the checkout world rather than on a database built for them.
 *
 * The accounts are DORMANT as the platform ships (`gcc.storefronts.market_accounts.enabled` is off), so the key is switched on here the way a
 * market that had been switched over would run, and the last case keeps the shipped default honest.
 */
class SixMarketsKeepCartsWalletsAndPointsApartTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;

    /** The one product each market sells in this world, as the six-storefront checkout world seeds them. */
    private const PRODUCT_OF = ['SA' => 1, 'AE' => 2, 'KW' => 3, 'QA' => 4, 'BH' => 5, 'OM' => 6];

    /** The currency each market's money is kept in, which is the currency its storefront sells in. */
    private const CURRENCY_OF = ['SA' => 'SAR', 'AE' => 'AED', 'KW' => 'KWD', 'QA' => 'QAR', 'BH' => 'BHD', 'OM' => 'OMR'];

    private const MARKET_ACCOUNTS_MIGRATION = '2026_12_05_120000_create_customer_market_balance_accounts.php';

    private const SHARING_KEY_MIGRATION = '2026_12_05_140000_add_sharing_key_to_market_balance_accounts.php';

    private const COD = '/api/v1/customer/order/place';

    private CustomerMarketBalances $balances;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        $this->giveTheCustomerTheOnePointBalanceProductionKeeps();
        (require database_path('migrations/' . self::MARKET_ACCOUNTS_MIGRATION))->up();
        (require database_path('migrations/' . self::SHARING_KEY_MIGRATION))->up();
        config(['gcc.storefronts.market_accounts.enabled' => true]);

        $this->balances = app(CustomerMarketBalances::class);
    }

    /**
     * `users.loyalty_point` is what every point reader answered from before the accounts existed, and the checkout world's `users` table does
     * not have it: the shared fixture (`Tests\Support\BuildsApiAddressSchema`) declares `wallet_balance` and no point column at all. Without
     * it the dormant case -- every market reading the one balance while the key is off -- cannot be asked at all. The shape is the one
     * production has (`2026_05_07_000001_update_all_decimal_columns_to_40_20`: DECIMAL(40,20) NULL DEFAULT 0), and it is taken away again
     * when the class ends, because a real server keeps one class's tables for the next.
     */
    private function giveTheCustomerTheOnePointBalanceProductionKeeps(): void
    {
        if (Schema::hasColumn('users', 'loyalty_point')) {
            return;
        }

        Schema::table('users', fn (Blueprint $table) => $table->decimal('loyalty_point', 40, 20)->nullable()->default(0));
        $this->beforeApplicationDestroyed(static fn () => Schema::table('users', fn (Blueprint $table) => $table->dropColumn('loyalty_point')));
    }

    /** @return array<string, array{MarketBalanceKind}> */
    public static function balances(): array
    {
        return ['the wallet' => [MarketBalanceKind::Wallet], 'the loyalty points' => [MarketBalanceKind::Loyalty]];
    }

    /** @return array<string, array{string, string, MarketBalanceKind}> every ordered pair of two different markets, for each store of value */
    public static function everyOrderedPairOfMarkets(): array
    {
        $cases = [];

        foreach (self::balances() as $store => [$kind]) {
            foreach (array_keys(self::PRODUCT_OF) as $credited) {
                foreach (array_keys(self::PRODUCT_OF) as $other) {
                    if ($credited !== $other) {
                        $cases["{$store}: {$credited} credited, {$other} read"] = [$credited, $other, $kind];
                    }
                }
            }
        }

        return $cases;
    }

    /** @return array<string, array{string}> */
    public static function everyMarket(): array
    {
        return array_combine(
            array_keys(self::PRODUCT_OF),
            array_map(static fn (string $market): array => [$market], array_keys(self::PRODUCT_OF)),
        );
    }

    // ---- the balances: one market credited, the other five unmoved ------------------------------------------------------------

    #[DataProvider('everyOrderedPairOfMarkets')]
    public function test_a_credit_in_one_market_leaves_another_markets_balance_and_account_alone(string $credited, string $other, MarketBalanceKind $kind): void
    {
        $customer = $this->makeCustomer();

        $credit = $this->balances->credit(kind: $kind, customerId: $customer->id, market: $credited, amount: 40);

        $this->assertTrue($credit->applied, "a credit to {$credited} was refused: " . ($credit->refusal?->value ?? ''));
        $this->assertSame(40.0, $this->amount($kind, $customer->id, $credited));
        $this->assertSame(0.0, $this->amount($kind, $customer->id, $other));
        $this->assertFalse($this->balances->hasAccount(kind: $kind, customerId: $customer->id, market: $other), "crediting {$credited} opened an account in {$other}");
    }

    #[DataProvider('everyOrderedPairOfMarkets')]
    public function test_a_debit_naming_one_market_cannot_take_what_another_market_holds(string $debited, string $other, MarketBalanceKind $kind): void
    {
        $customer = $this->makeCustomer();
        $this->balances->credit(kind: $kind, customerId: $customer->id, market: $other, amount: 100);

        $debit = $this->balances->debit(kind: $kind, customerId: $customer->id, market: $debited, amount: 10);

        $this->assertFalse($debit->applied);
        $this->assertSame(MarketBalanceRefusal::Overdraft, $debit->refusal, 'a market with no account of its own holds nothing, however much the customer holds elsewhere');
        $this->assertSame(100.0, $this->amount($kind, $customer->id, $other));
        $this->assertSame(0.0, $this->amount($kind, $customer->id, $debited));
    }

    #[DataProvider('balances')]
    public function test_each_of_the_six_markets_holds_its_own_amount_in_its_own_currency(MarketBalanceKind $kind): void
    {
        $customer = $this->makeCustomer();
        $given = ['SA' => 10, 'AE' => 20, 'KW' => 30, 'QA' => 40, 'BH' => 50, 'OM' => 60];

        foreach ($given as $market => $amount) {
            $this->balances->credit(kind: $kind, customerId: $customer->id, market: $market, amount: $amount);
        }

        foreach ($given as $market => $amount) {
            $this->assertSame((float) $amount, $this->amount($kind, $customer->id, $market), "market {$market}");
        }

        $byMarket = self::CURRENCY_OF;
        ksort($byMarket);

        $this->assertSame(
            $byMarket,
            DB::table($kind->accountsTable())->where('customer_id', $customer->id)->orderBy('market')->pluck('currency_code', 'market')->all(),
        );
    }

    public function test_one_customer_in_six_markets_has_six_carts_six_wallets_and_six_point_accounts(): void
    {
        $customer = $this->makeCustomer();

        foreach (self::PRODUCT_OF as $market => $productId) {
            $this->fillTheCartFrom(customer: $customer, country: $market, productId: $productId);
            $this->balances->credit(kind: MarketBalanceKind::Wallet, customerId: $customer->id, market: $market, amount: 7);
            $this->balances->credit(kind: MarketBalanceKind::Loyalty, customerId: $customer->id, market: $market, amount: 3);
        }

        $this->assertSame(6, DB::table('carts')->where('customer_id', $customer->id)->distinct()->count('cart_group_id'));
        $this->assertSame(6, DB::table('customer_market_wallet_accounts')->where('customer_id', $customer->id)->count());
        $this->assertSame(6, DB::table('customer_market_loyalty_accounts')->where('customer_id', $customer->id)->count());
        $this->assertSame(array_keys(self::PRODUCT_OF), $this->marketsOfTheCartRows($customer->id));
    }

    // ---- the span: a real checkout in one market ------------------------------------------------------------------------------

    #[DataProvider('everyMarket')]
    public function test_checking_out_in_one_market_leaves_the_other_five_carts_and_balances_exactly_as_they_were(string $soldFrom): void
    {
        $this->skipInStrictModeUntilTheCouponCountIsFixed();

        $customer = $this->makeCustomer();

        foreach (self::PRODUCT_OF as $market => $productId) {
            $this->fillTheCartFrom(customer: $customer, country: $market, productId: $productId);
            $this->balances->credit(kind: MarketBalanceKind::Wallet, customerId: $customer->id, market: $market, amount: 90);
            $this->balances->credit(kind: MarketBalanceKind::Loyalty, customerId: $customer->id, market: $market, amount: 15);
        }

        $accountsBefore = $this->accountRowsOfTheOtherMarkets($customer->id, $soldFrom);

        $this->asTheApp(customer: $customer, country: $soldFrom)->getJson(self::COD)->assertOk()->assertJsonStructure(['order_ids']);

        $this->assertSame(
            array_values(array_diff(array_keys(self::PRODUCT_OF), [$soldFrom])),
            $this->marketsOfTheCartRows($customer->id),
            "checking out in {$soldFrom} emptied another market's cart",
        );
        $this->assertEquals($accountsBefore, $this->accountRowsOfTheOtherMarkets($customer->id, $soldFrom), "checking out in {$soldFrom} moved another market's money");
    }

    #[DataProvider('everyMarket')]
    public function test_a_checkout_pays_with_the_market_it_is_sold_from_and_no_balance_of_another_market_is_asked_for(string $soldFrom): void
    {
        $this->skipInStrictModeUntilTheCouponCountIsFixed();

        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: $soldFrom, productId: self::PRODUCT_OF[$soldFrom]);

        foreach (array_diff(array_keys(self::PRODUCT_OF), [$soldFrom]) as $market) {
            $this->balances->credit(kind: MarketBalanceKind::Wallet, customerId: $customer->id, market: $market, amount: 500);
        }

        $this->asTheApp(customer: $customer, country: $soldFrom)->getJson(self::COD)->assertOk()->assertJsonStructure(['order_ids']);

        $this->assertSame(0.0, $this->amount(MarketBalanceKind::Wallet, $customer->id, $soldFrom), 'the market sold from holds nothing, and the order was still placed');
        foreach (array_diff(array_keys(self::PRODUCT_OF), [$soldFrom]) as $market) {
            $this->assertSame(500.0, $this->amount(MarketBalanceKind::Wallet, $customer->id, $market), "the order sold from {$soldFrom} was paid out of {$market}");
        }
    }

    // ---- what is refused, and what the platform ships with ---------------------------------------------------------------------

    #[DataProvider('balances')]
    public function test_a_market_this_platform_does_not_serve_holds_nothing_and_opens_no_account(MarketBalanceKind $kind): void
    {
        $customer = $this->makeCustomer();

        $credit = $this->balances->credit(kind: $kind, customerId: $customer->id, market: 'EG', amount: 50);

        $this->assertFalse($credit->applied);
        $this->assertSame(MarketBalanceRefusal::UnknownMarket, $credit->refusal);
        $this->assertSame(0, DB::table($kind->accountsTable())->count());
    }

    #[DataProvider('balances')]
    public function test_the_accounts_are_dormant_as_the_platform_ships_and_every_market_reads_the_one_balance(MarketBalanceKind $kind): void
    {
        config(['gcc.storefronts.market_accounts.enabled' => false]);
        $customer = $this->makeCustomer();
        DB::table('users')->where('id', $customer->id)->update([$kind->legacyColumn() => 42]);

        foreach (array_keys(self::PRODUCT_OF) as $market) {
            $this->assertSame(42.0, $this->amount($kind, $customer->id, $market), "market {$market} reads its own account while the key is off");
        }

        $this->assertFalse($this->balances->credit(kind: $kind, customerId: $customer->id, market: 'KW', amount: 10)->applied);
        $this->assertSame(0, DB::table($kind->accountsTable())->count());
    }

    private function amount(MarketBalanceKind $kind, int $customerId, string $market): float
    {
        return $this->balances->amount(kind: $kind, customerId: $customerId, market: $market);
    }

    /** The markets whose rows the cart still holds, in the order the markets are configured. */
    private function marketsOfTheCartRows(int $customerId): array
    {
        $markets = DB::table('carts')
            ->join('products', 'products.id', '=', 'carts.product_id')
            ->where('carts.customer_id', $customerId)
            ->distinct()
            ->pluck('products.storefront_country')
            ->all();

        return array_values(array_filter(array_keys(self::PRODUCT_OF), static fn (string $market): bool => in_array($market, $markets, true)));
    }

    /**
     * Every account row of the markets this order is NOT sold from, read whole rather than as an amount: a checkout that rewrote the currency,
     * the company or the sharing key of another market's account would pass an assertion about its balance.
     *
     * @return array<string, array<int, object>>
     */
    private function accountRowsOfTheOtherMarkets(int $customerId, string $soldFrom): array
    {
        $rows = [];

        foreach (MarketBalanceKind::cases() as $kind) {
            $rows[$kind->value] = DB::table($kind->accountsTable())
                ->where('customer_id', $customerId)
                ->where('market', '!=', $soldFrom)
                ->orderBy('market')
                ->get()
                ->all();
        }

        return $rows;
    }
}
