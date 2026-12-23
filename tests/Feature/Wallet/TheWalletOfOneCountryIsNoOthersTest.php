<?php

namespace Tests\Feature\Wallet;

use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Enums\Wallet\MarketBalanceKind;
use App\Events\AddFundToWalletEvent;
use App\Http\Controllers\Web\UserLoyaltyController;
use App\Http\Requests\Web\LoyaltyExchangeCurrencyRequest;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Customer\CustomerPointsWriter;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\WalletPosting;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Wallet\CustomerMarketBalances;
use App\Services\Wallet\MarketBalanceReader;
use App\User as GuardUser;
use App\Utils\CustomerManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsLedgerWorld;
use Tests\Support\LoadsPassportKeys;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\ProvesMarketAccounts;
use Tests\TestCase;

/**
 * One customer of two countries, each with its own company, money and points programme (E-01, E-02, E-05). Whatever is paid, earned, converted or given
 * back in Kuwait moves what the customer has in Kuwait, and what Saudi Arabia SHOWS them and lets them SPEND stays where it was. The one column of their
 * row still adds everything up, so it proves nothing here except the sum.
 *
 * With Kuwait listed alone, which is the recorded order of switching over, and with Saudi Arabia beside it. The dinar has its real rate.
 */
final class TheWalletOfOneCountryIsNoOthersTest extends TestCase
{
    use BuildsLedgerWorld;
    use LoadsPassportKeys;
    use ProvesMarketAccounts;
    use RestoresLanguageFiles;

    private const CUSTOMER = 1;

    /** What the customer brings from before the countries: a hundred riyals and eighty points. */
    private const RIYALS = 100.0;

    private const POINTS = 80.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->loadPassportKeys();
        $this->buildLedgerWorld();
        (require database_path('migrations/2026_12_05_120000_create_customer_market_balance_accounts.php'))->up();
        $this->ledgerCustomer(id: self::CUSTOMER, wallet: self::RIYALS, points: self::POINTS);
        foreach (['SAR' => '3.75', 'KWD' => '0.307'] as $code => $rate) {
            DB::table('currencies')->where('code', $code)->update(['exchange_rate' => $rate]);
        }
        DB::table('business_settings')->insert([
            // Kuwait earns 4 points in a hundred dinars and asks 50 of them for a dinar. The platform earns 10 and asks 100.
            ['type' => StorefrontCurrency::amountRowName('KW'), 'value' => json_encode([
                'currency' => 'KWD', 'loyalty_point_status' => '1', 'loyalty_point_item_purchase_point' => '4', 'loyalty_point_exchange_rate' => '50', 'loyalty_point_minimum_point' => '1',
                'maximum_add_fund_amount' => '500',
            ])],
            ['type' => 'loyalty_point_minimum_point', 'value' => '1'],
        ]);
        // Read with every signed-in customer, for where their picture is kept.
        Schema::create('storages', static function (Blueprint $table): void {
            $table->id();
            $table->string('data_type');
            $table->string('data_id', 100)->index();
            $table->string('key')->nullable();
            $table->string('value');
            $table->timestamps();
        });
        $this->switchMarketsOn(currency: true, entities: true);
        config(['gcc.storefronts.market_accounts.enabled' => true]);
        Event::fake([AddFundToWalletEvent::class]);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        foreach (MarketBalanceKind::cases() as $kind) {
            Schema::dropIfExists($kind->accountsTable());
        }
        Schema::dropIfExists('storages');
        $this->dropLedgerWorld();
        $this->removePassportKeys();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{list<string>}> */
    public static function whoeverIsListed(): array
    {
        return ['Kuwait alone' => [['KW']], 'Kuwait and Saudi Arabia' => [['KW', 'SA']]];
    }

    /** @param list<string> $listed */
    #[DataProvider('whoeverIsListed')]
    public function test_everything_that_happens_in_kuwait_happens_to_the_balances_of_kuwait(array $listed): void
    {
        $company = ['KW' => $this->registerEntity('KW')->id, 'SA' => $this->registerEntity('SA')->id];
        $this->theseCountriesKeepTheirOwn($listed);

        // A gateway top-up of 25 dinars, reported back in a request that names no storefront.
        add_fund_to_wallet_success($this->aPaidTopUp(country: 'KW', currency: 'KWD', amount: 25));
        $this->assertTheCustomerHas(dinars: 25, points: 0);
        $this->assertSame(['KW', 'KWD', $company['KW']], $this->whoseTheNewestRowIs('wallet_transactions'));
        $this->assertSame(25.0, $this->newestLedgerRow()['balance'], 'a statement of Kuwait starts with what it holds');

        // Two orders of 100 dinars earn 4 points each, through the writer of the panels and the one of the seller's API.
        foreach ([1, 2] as $order) {
            $this->ledgerOrder(id: $order, country: 'KW', currency: 'KWD', entityId: $company['KW']);
        }
        app(LoyaltyPointTransactionRepositoryInterface::class)->addLoyaltyPointTransaction(self::CUSTOMER, '1', 100, 'order_place', LedgerOrigin::order(id: 1));
        $this->assertTheCustomerHas(dinars: 25, points: 4);
        CustomerManager::create_loyalty_point_transaction(self::CUSTOMER, 2, 100, 'order_place', LedgerOrigin::order(id: 2));
        $this->assertTheCustomerHas(dinars: 25, points: 8);
        $this->assertSame(['KW', 'KWD', $company['KW']], $this->whoseTheNewestRowIs('loyalty_point_transactions'));

        // Five points are a tenth of a dinar, in the app and on the website; three are not enough for a second five.
        $this->convertInTheApp(points: 5)->assertOk();
        $this->assertTheCustomerHas(dinars: 25.1, points: 3);
        $this->convertInTheApp(points: 5)->assertStatus(422);
        $this->convertOnTheWebsite(points: 3);
        $this->assertTheCustomerHas(dinars: 25.16, points: 0);

        // An order is paid from the wallet, and a refund of it gives back what it took to the last fils.
        $this->assertNotFalse($this->pays('KW', 10.005, order: 1));
        $this->assertTheCustomerHas(dinars: 15.155, points: 0);
        $this->ledgerRefund(id: 1, orderId: 1);
        $this->assertNotFalse(CustomerWalletWriter::write(self::CUSTOMER, WalletPosting::givingBackWhatWasTaken(amount: 10.005, reference: 'order_refund'), LedgerOrigin::refund(id: 1)));
        $this->assertTheCustomerHas(dinars: 25.16, points: 0);

        // What the other country has buys nothing here, and what is here buys nothing there.
        $this->assertFalse($this->pays('KW', 25.161));
        $this->assertFalse($this->pays('SA', self::RIYALS + 0.01));
        $this->assertNotFalse($this->pays('SA', self::RIYALS));
        $this->assertSame([0.0, 25.16], [$this->shownIn('SA', MarketBalanceKind::Wallet), $this->shownIn('KW', MarketBalanceKind::Wallet)]);
        $this->assertSame(['SA', 'SAR', $company['SA']], $this->whoseTheNewestRowIs('wallet_transactions'));
    }

    /**
     * After any sequence of credits, debits, refunds, earned and converted points the accounts and what the other countries share add up to the column,
     * no wallet is below zero, and what a country shows is what its own rows add up to.
     *
     * @param list<string> $listed
     */
    #[DataProvider('whoeverIsListed')]
    public function test_the_parts_add_up_to_the_column_after_any_sequence(array $listed): void
    {
        $this->theseCountriesKeepTheirOwn($listed);
        foreach (['KW' => 'KWD', 'SA' => 'SAR', 'AE' => 'AED'] as $country => $currency) {
            foreach (range(1, 3) as $index) {
                $order = ord($country[0]) * 10 + $index;
                $this->ledgerOrder(id: $order, country: $country, currency: $currency);
                $this->ledgerRefund(id: $order, orderId: $order);
            }
        }

        mt_srand(20261223);
        foreach (range(1, 400) as $step) {
            $country = ['KW', 'SA', 'AE'][mt_rand(0, 2)];
            $order = ord($country[0]) * 10 + mt_rand(1, 3);
            $amount = mt_rand(1, 40000) / 1000;
            $points = mt_rand(1, 30);
            match (mt_rand(0, 4)) {
                0 => CustomerWalletWriter::write(self::CUSTOMER, WalletPosting::ofAStoredFigure('order_refund', $amount, 'order_refund'), LedgerOrigin::refund(id: $order)),
                1 => $this->pays($country, $amount),
                2 => CustomerWalletWriter::write(self::CUSTOMER, WalletPosting::alreadyInTheStoredUnit('order_place', $amount), LedgerOrigin::order(id: $order)),
                3 => CustomerPointsWriter::write(self::CUSTOMER, (string) $order, 0, 'order_place', LedgerOrigin::order(id: $order), pointsOfTheOrder: $points),
                4 => $this->servedFrom($country, fn (): bool => CustomerPointsWriter::write(self::CUSTOMER, 'conversion', $points, 'point_to_wallet')),
            };

            if ($step % 20 === 0) {
                foreach (MarketBalanceKind::cases() as $kind) {
                    $this->assertThePartsOf($kind, $listed, "after step {$step}");
                }
            }
        }

        $this->assertGreaterThan(60, DB::table('wallet_transactions')->where('debit', '>', 0)->count(), 'the sequence did spend');
        $this->assertGreaterThan(20, DB::table('loyalty_point_transactions')->where('debit', '>', 0)->count());
    }

    /** With no country listed, which is how it ships, the balance is the column the caller already read, and nothing is asked of the database. */
    public function test_while_no_country_is_listed_a_balance_costs_no_query(): void
    {
        $this->ledgerOrder(id: 1, country: 'KW', currency: 'KWD');
        $customer = User::query()->findOrFail(self::CUSTOMER);
        $reader = app(MarketBalanceReader::class);

        DB::enableQueryLog();
        $answers = [
            $reader->forTheOrder(kind: MarketBalanceKind::Wallet, customer: $customer, orderId: 1),
            $reader->forTheOrder(kind: MarketBalanceKind::Loyalty, customer: $customer, orderId: 1),
            $this->servedFrom('KW', static fn (): float|int|null => $reader->wallet(customer: $customer)),
            $reader->heldByTheListedMarkets(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER),
        ];

        $this->assertSame([], DB::getQueryLog());
        $this->assertEquals([self::RIYALS, self::POINTS, self::RIYALS, 0.0], $answers);
    }

    /** @param list<string> $listed */
    private function assertThePartsOf(MarketBalanceKind $kind, array $listed, string $when): void
    {
        $customer = User::query()->findOrFail(self::CUSTOMER);
        $parts = app(MarketBalanceReader::class)->ofEachMarket(kind: $kind, customer: $customer);

        $this->assertEqualsWithDelta((float) $customer->{$kind->legacyColumn()}, array_sum($parts), 0.000001, "{$kind->value} {$when}");
        $this->assertGreaterThanOrEqual(-0.000001, min($parts), "{$kind->value} {$when}");
        foreach ($listed as $country) {
            $rows = DB::table($kind->ledgerTable())->where('storefront_country', $country);
            $before = $country === 'SA' ? ($kind === MarketBalanceKind::Wallet ? self::RIYALS : self::POINTS) : 0.0;
            $this->assertEqualsWithDelta($before + (float) $rows->sum('credit') - (float) $rows->sum('debit'), (float) ($parts[$country] ?? 0), 0.000001, "{$kind->value} of {$country} {$when}");
        }
    }

    /** What each country shows, and that Saudi Arabia's never moved. */
    private function assertTheCustomerHas(float $dinars, float $points): void
    {
        $this->assertSame([$dinars, $points, self::RIYALS, self::POINTS], [
            $this->shownIn('KW', MarketBalanceKind::Wallet),
            $this->shownIn('KW', MarketBalanceKind::Loyalty),
            $this->shownIn('SA', MarketBalanceKind::Wallet),
            $this->shownIn('SA', MarketBalanceKind::Loyalty),
        ]);
    }

    /** @return array{string|null, string|null, int|null} its storefront, its currency and its company */
    private function whoseTheNewestRowIs(string $ledger): array
    {
        $row = $this->newestLedgerRow($ledger);

        return [$row['storefront_country'], $row['currency_code'], $row['legal_entity_id']];
    }

    /** What a page of this country prints as the customer's balance. */
    private function shownIn(string $country, MarketBalanceKind $kind): float
    {
        return $this->servedFrom($country, static fn (): float => round((float) app(MarketBalanceReader::class)->balance(
            kind: $kind,
            customer: User::query()->findOrFail(self::CUSTOMER),
        ), 9));
    }

    private function pays(string $country, float $amount, ?int $order = null): mixed
    {
        return $this->servedFrom($country, fn (): mixed => CustomerWalletWriter::write(
            customerId: self::CUSTOMER,
            posting: WalletPosting::ofAStoredFigure(transactionType: 'order_place', amount: $amount, reference: 'order payment'),
            origin: $order === null ? null : LedgerOrigin::order(id: $order),
        ));
    }

    private function convertInTheApp(int $points): TestResponse
    {
        return $this->actingAs(GuardUser::query()->findOrFail(self::CUSTOMER), 'api')
            ->withHeaders(['Authorization' => 'Bearer test-token', 'X-Storefront' => 'KW'])
            ->postJson('/api/v1/customer/loyalty/loyalty-exchange-currency', ['point' => $points]);
    }

    private function convertOnTheWebsite(int $points): void
    {
        $this->actingAs(User::query()->findOrFail(self::CUSTOMER), 'customer');
        $this->servedFrom('KW', static fn (): mixed => app(UserLoyaltyController::class)->getLoyaltyExchangeCurrency(
            LoyaltyExchangeCurrencyRequest::create('/loyalty-exchange-currency', 'POST', ['point' => $points]),
        ));
    }

    private function aPaidTopUp(string $country, string $currency, float $amount): PaymentRequest
    {
        $id = (string) Str::uuid();
        DB::table('payment_requests')->insert([
            'id' => $id, 'payer_id' => (string) self::CUSTOMER, 'payment_amount' => $amount, 'currency_code' => $currency, 'payment_method' => 'my_fatoorah',
            'additional_data' => json_encode(['storefront' => $country, 'payment_mode' => 'web']), 'is_paid' => true,
        ]);

        return PaymentRequest::query()->findOrFail($id);
    }

    /** @param list<string> $countries */
    private function theseCountriesKeepTheirOwn(array $countries): void
    {
        if (in_array('SA', $countries, true)) {
            // As the backfill leaves the default country: what the customer had is in its account.
            $balances = app(CustomerMarketBalances::class);
            $balances->openWith(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER, market: 'SA', amount: self::RIYALS);
            $balances->openWith(kind: MarketBalanceKind::Loyalty, customerId: self::CUSTOMER, market: 'SA', amount: self::POINTS);
        }
        config(['gcc.storefronts.market_accounts.answers_for' => $countries, 'gcc.storefronts.market_accounts.writes_for' => $countries]);
        $this->theAccountsAreProvenFor(...$countries);
        clearWebConfigCacheKeys();
    }
}
