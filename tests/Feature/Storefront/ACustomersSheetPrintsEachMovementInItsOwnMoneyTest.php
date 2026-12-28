<?php

namespace Tests\Feature\Storefront;

use App\Enums\Wallet\MarketBalanceKind;
use App\Events\AddFundToWalletEvent;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use App\Models\PaymentRequest;
use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Wallet\CustomerMarketBalances;
use App\Utils\CustomerManager;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsLedgerWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;
use Tests\Support\Wallet\ProvesMarketAccounts;
use Tests\TestCase;

/**
 * The sheet an operator downloads of the customers' wallets and points (`admin/customer/wallet/export`, `admin/customer/loyalty/export`), opened as the operator
 * opens it.
 *
 * A wallet movement records the currency it was made in (E-05), and the sheet printed every one of them in the platform's: five dinars and a half were `SAR5.50`.
 * The amount of a sale, of what was given back for one, and of a top-up is now printed in the money its own row names. What the platform fixes in its own money (a
 * reward for a referral, a bonus) and a balance the customer has over every market print what they printed, until the market keeps a balance of its own: ten riyals
 * are not ten dinars because the order behind them was Kuwaiti. The two totals above the table are a total like any other: one figure while owner-register decision
 * §3.7 is off, and one per currency once it is on. Points are never money, and the points of two markets are not one balance either.
 */
class ACustomersSheetPrintsEachMovementInItsOwnMoneyTest extends TestCase
{
    use BuildsLedgerWorld;
    use RestoresLanguageFiles;
    use TeachesSqliteTheStringFunctionsOfMysql;
    use ProvesMarketAccounts;

    private const WALLET_SHEET = 'admin.customer.wallet.export';

    private const POINTS_SHEET = 'admin.customer.loyalty.export';

    private const FIRST_ROW_OF_THE_TABLE = 5;

    private const SAUDI_CUSTOMER = 1;

    private const KUWAITI_CUSTOMER = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => HowATotalOverManyCurrenciesIsPrinted::AS_TODAY]);
        array_push(
            $this->ledgerWorldTables,
            'storages',
            'referral_reward_grants',
            'customer_market_wallet_accounts',
            'customer_market_loyalty_accounts',
        );
        $this->buildLedgerWorld();
        $this->thePlatformShows(['decimal_point_settings' => 2, 'currency_symbol_position' => 'left', 'pagination_limit' => 25]);
        $this->ledgerCustomer(id: self::SAUDI_CUSTOMER, wallet: 1000.0, points: 500.0);
        $this->ledgerCustomer(id: self::KUWAITI_CUSTOMER, wallet: 0.0, points: 0.0);
        Event::fake([AddFundToWalletEvent::class]);
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class, Localization::class, DetectMobile::class,
            ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->actingAs((new Admin())->forceFill(['id' => 4]), 'admin');
    }

    protected function tearDown(): void
    {
        $this->dropLedgerWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_each_movement_is_printed_in_the_money_it_was_made_in(): void
    {
        [$unrecorded, $recorded, $kuwaiti] = $this->movementsOfTwoMarkets();

        $printed = $this->linesOf($this->sheet(self::WALLET_SHEET));

        $this->assertSame(["SAR\u{00A0}0.00", "SAR\u{00A0}100.50", "SAR\u{00A0}899.50"], $printed[$unrecorded], 'a sale that records no currency prints what it always printed');
        $this->assertSame(["SAR\u{00A0}0.00", "SAR\u{00A0}50.25", "SAR\u{00A0}849.25"], $printed[$recorded], 'a recorded riyal is the riyal the sheet has always printed');
        $this->assertSame(["KWD\u{00A0}5.505", "KWD\u{00A0}0.000", "SAR\u{00A0}5.50"], $printed[$kuwaiti], 'a dinar is printed as a dinar, with its three decimals');
    }

    /** Every movement the wallet's writer takes from an order: what it cost, what an edit left to pay, and the two ways money of it comes back. */
    #[DataProvider('movementsOfAnOrder')]
    public function test_whatever_an_order_moves_is_printed_in_the_money_of_the_order(string $type, array $printed): void
    {
        $this->walletMovement(customer: self::KUWAITI_CUSTOMER, type: 'add_fund_by_admin', amount: 100.0);
        $order = $this->ledgerOrder(id: 3, country: 'KW', currency: 'KWD');

        $movement = $this->walletMovement(customer: self::KUWAITI_CUSTOMER, type: $type, amount: 5.505, origin: LedgerOrigin::order(id: $order));

        $this->assertSame($printed, array_slice($this->linesOf($this->sheet(self::WALLET_SHEET))[$movement], 0, 2));
    }

    /** @return array<string, array{type: string, printed: list<string>}> */
    public static function movementsOfAnOrder(): array
    {
        [$given, $taken] = [["KWD\u{00A0}5.505", "KWD\u{00A0}0.000"], ["KWD\u{00A0}0.000", "KWD\u{00A0}5.505"]];

        return [
            'a sale' => ['type' => 'order_place', 'printed' => $taken],
            'what an edit left to pay' => ['type' => 'due_payment_for_order', 'printed' => $taken],
            'a refund' => ['type' => 'order_refund', 'printed' => $given],
            'what an edit gives back' => ['type' => 'return_order_amount_by_admin', 'printed' => $given],
        ];
    }

    /**
     * What is one balance over every market is not in the currency of the last movement: 100 riyals and 5.505 dinars are 105.505 of nothing, and the row that
     * brought the dinars in would have shown the riyals as dinars.
     */
    public function test_a_balance_over_every_market_is_never_printed_as_the_dinars_of_one_movement(): void
    {
        $this->walletMovement(customer: self::KUWAITI_CUSTOMER, type: 'add_fund_by_admin', amount: 100.0);
        $kuwaiti = $this->givenBackInDinars(amount: 5.505);

        $this->assertSame(["KWD\u{00A0}5.505", "KWD\u{00A0}0.000", "SAR\u{00A0}105.50"], $this->linesOf($this->sheet(self::WALLET_SHEET))[$kuwaiti]);
        $this->assertSame(["KWD\u{00A0}5.505", "KWD\u{00A0}0.000", "SAR\u{00A0}105.50"], $this->screen()['lines'][$kuwaiti]);
    }

    /** A market that keeps its customers' balances itself keeps them in its own money, and whatever was added to one, a reward included, was added as that money. */
    public function test_a_market_that_keeps_its_own_balance_prints_it_in_its_own_money(): void
    {
        $this->walletMovement(customer: self::KUWAITI_CUSTOMER, type: 'add_fund_by_admin', amount: 100.0);
        $this->kuwaitKeepsItsOwnBalances(opening: 40.0);
        $kuwaiti = $this->givenBackInDinars(amount: 5.505);
        $reward = $this->rewardedForAKuwaitiReferral(amount: 10.0);

        $printed = $this->linesOf($this->sheet(self::WALLET_SHEET));

        $this->assertSame(["KWD\u{00A0}5.505", "KWD\u{00A0}0.000", "KWD\u{00A0}45.505"], $printed[$kuwaiti]);
        $this->assertSame(["KWD\u{00A0}10.000", "KWD\u{00A0}0.000", "KWD\u{00A0}55.505"], $printed[$reward]);
        $this->assertSame($printed, $this->screen()['lines']);
    }

    /**
     * What a referral pays is one figure the platform sets in its own money, whatever the referred customer bought: the row says the order was Kuwaiti, and the ten
     * riyals are ten riyals.
     */
    public function test_a_reward_for_a_referral_is_printed_in_the_money_the_platform_set_it_in(): void
    {
        $this->walletMovement(customer: self::KUWAITI_CUSTOMER, type: 'add_fund_by_admin', amount: 100.0);
        $reward = $this->rewardedForAKuwaitiReferral(amount: 10.0);

        $this->assertSame('KWD', DB::table('wallet_transactions')->where('transaction_id', $reward)->value('currency_code'), 'the row names the order behind it');
        $this->assertSame(["SAR\u{00A0}10.00", "SAR\u{00A0}0.00", "SAR\u{00A0}110.00"], $this->linesOf($this->sheet(self::WALLET_SHEET))[$reward]);
        $this->assertSame(["SAR\u{00A0}10.00", "SAR\u{00A0}0.00", "SAR\u{00A0}110.00"], $this->screen()['lines'][$reward]);
    }

    public function test_a_reward_for_a_referral_is_not_added_to_the_dinars_once_the_decision_is_on(): void
    {
        $this->givenBackInDinars(amount: 5.505);
        $this->rewardedForAKuwaitiReferral(amount: 10.0);
        $this->theTotalsAreTakenApart();

        $this->assertSame("Total Credit (KWD) - KWD\u{00A0}5.505\nTotal Credit (SAR) - SAR\u{00A0}10.00", $this->totalsOf($this->sheet(self::WALLET_SHEET))[1]);
    }

    /**
     * The other half of the platform's configurations: amounts are kept in a base currency and shown at the rate of the default one. Everything the wallet's writer is
     * handed is divided by that rate there, a return of 5.505 dinars included, which is kept as 1.468 and would be told as a quarter of itself. Only the debit of a
     * checkout is handed over as it is stored ({@see \App\Services\Customer\WalletPosting::alreadyInTheStoredUnit()}), and only it is printed as its dinars.
     */
    public function test_on_a_platform_that_converts_only_what_is_kept_as_it_was_sold_is_printed_as_it_was_sold(): void
    {
        $this->thePlatformConvertsFromTheDollar();
        $order = $this->ledgerOrder(id: 3, country: 'KW', currency: 'KWD', group: 'checkout-3');
        $byHand = $this->walletMovement(customer: self::KUWAITI_CUSTOMER, type: 'add_fund_by_admin', amount: 375.0);

        CustomerManager::create_wallet_transaction(
            self::KUWAITI_CUSTOMER,
            5.505,
            'return_order_amount_by_admin',
            'add_wallet_amount',
            ['payment_method' => 'wallet'],
            origin: LedgerOrigin::order(id: $order),
        );
        $returned = $this->newestMovement(ledger: 'wallet_transactions');
        CustomerManager::create_wallet_transaction(
            self::KUWAITI_CUSTOMER,
            5.505,
            'order_place',
            'order payment',
            amountInUsd: true,
            origin: LedgerOrigin::checkout(orderIds: [$order]),
        );
        $sold = $this->newestMovement(ledger: 'wallet_transactions');

        $printed = $this->linesOf($this->sheet(self::WALLET_SHEET));

        $this->assertSame('KWD', DB::table('wallet_transactions')->where('transaction_id', $returned)->value('currency_code'), 'the row names the order behind it');
        $this->assertEqualsWithDelta(1.468, (float) DB::table('wallet_transactions')->where('transaction_id', $returned)->value('credit'), 0.000001);
        $this->assertSame("SAR\u{00A0}375.00", $printed[$byHand][0]);
        $this->assertSame(["SAR\u{00A0}5.50", "SAR\u{00A0}0.00", "SAR\u{00A0}380.50"], $printed[$returned], 'the line reads as it always has');
        $this->assertSame(["KWD\u{00A0}0.000", "KWD\u{00A0}5.505"], array_slice($printed[$sold], 0, 2));
        $this->assertStringStartsWith('SAR', $printed[$sold][2]);
    }

    /** An account of Kuwait's own is moved there by the divided figure, so what it holds is no more a number of dinars than the movement is. */
    public function test_on_a_platform_that_converts_a_balance_is_not_printed_in_the_money_of_its_market(): void
    {
        $this->thePlatformConvertsFromTheDollar();
        $this->kuwaitKeepsItsOwnBalances(opening: 40.0);

        $returned = $this->walletMovement(
            customer: self::KUWAITI_CUSTOMER,
            type: 'return_order_amount_by_admin',
            amount: 5.505,
            origin: LedgerOrigin::order(id: $this->ledgerOrder(id: 3, country: 'KW', currency: 'KWD')),
        );

        $this->assertEqualsWithDelta(41.468, (float) DB::table('wallet_transactions')->where('transaction_id', $returned)->value('balance'), 0.000001);
        $this->assertSame(["SAR\u{00A0}5.50", "SAR\u{00A0}0.00", "SAR\u{00A0}155.50"], $this->linesOf($this->sheet(self::WALLET_SHEET))[$returned]);
    }

    /**
     * A top-up names the currency the gateway took. Where nothing is converted on the way in, that is the money the wallet was credited in; where the payment is
     * divided by its rate, 100 riyals are kept as 26.67 of the base currency, and the riyal the row names is not what the 26.67 are.
     */
    #[DataProvider('topUps')]
    public function test_a_top_up_reads_as_what_was_paid(bool $converts, string $country, string $currency, float $paid, string $printed): void
    {
        $this->switchMarketsOn(currency: !$converts);

        if ($converts) {
            $this->thePlatformConvertsFromTheDollar();
        }

        $topUp = $this->topUp(customer: self::KUWAITI_CUSTOMER, country: $country, currency: $currency, paid: $paid);

        $this->assertSame(
            $currency,
            DB::table('wallet_transactions')->where('transaction_id', $topUp)->value('currency_code'),
            'the row names the currency the gateway took',
        );
        $this->assertSame($printed, $this->linesOf($this->sheet(self::WALLET_SHEET))[$topUp][0]);
    }

    /** @return array<string, array{converts: bool, country: string, currency: string, paid: float, printed: string}> */
    public static function topUps(): array
    {
        return [
            'dinars paid in Kuwait' => ['converts' => false, 'country' => 'KW', 'currency' => 'KWD', 'paid' => 25.125, 'printed' => "KWD\u{00A0}25.125"],
            'riyals paid in Saudi Arabia' => ['converts' => false, 'country' => 'SA', 'currency' => 'SAR', 'paid' => 100.0, 'printed' => "SAR\u{00A0}100.00"],
            'riyals paid on a platform that converts' => ['converts' => true, 'country' => 'SA', 'currency' => 'SAR', 'paid' => 100.0, 'printed' => "SAR\u{00A0}100.00"],
        ];
    }

    /** While the decision is off there is one figure, in no currency at all once two markets have sold, and it is the figure the sheet has always printed. */
    public function test_the_totals_are_the_one_figure_they_were_while_the_decision_is_off(): void
    {
        $this->movementsOfTwoMarkets();

        $sheet = $this->sheet(self::WALLET_SHEET);

        $this->assertSame(['Total Debit - 150.75', 'Total Credit - 5.5'], $this->totalsOf($sheet));
        $this->assertEquals(-1, $sheet->getRowDimension(3)->getRowHeight(), 'the row keeps the height every row of the sheet has');
    }

    public function test_the_totals_are_told_apart_by_currency_once_the_decision_is_on(): void
    {
        $this->movementsOfTwoMarkets();
        $this->theTotalsAreTakenApart();

        $sheet = $this->sheet(self::WALLET_SHEET);

        $this->assertSame([
            "Total Debit (KWD) - KWD\u{00A0}0.000\nTotal Debit (SAR) - SAR\u{00A0}50.25\nTotal Debit (SAR) - SAR\u{00A0}100.50",
            "Total Credit (KWD) - KWD\u{00A0}5.505\nTotal Credit (SAR) - SAR\u{00A0}0.00\nTotal Credit (SAR) - SAR\u{00A0}0.00",
        ], $this->totalsOf($sheet), 'the recorded currencies by code, and what was recorded in none last');
        $this->assertEquals(60, $sheet->getRowDimension(3)->getRowHeight(), 'three lines do not fit in the height of two');
    }

    /** One currency needs no caption, and it is printed with the decimals it was charged with. */
    public function test_a_sheet_of_one_currency_is_totalled_in_that_currency_once_the_decision_is_on(): void
    {
        $this->givenBackInDinars(amount: 5.505);
        $this->theTotalsAreTakenApart();

        $this->assertSame(["Total Debit - KWD\u{00A0}0.000", "Total Credit - KWD\u{00A0}5.505"], $this->totalsOf($this->sheet(self::WALLET_SHEET)));
    }

    /** A platform whose rows name nothing prints the sheet it has always printed, whatever was decided. */
    #[DataProvider('decisions')]
    public function test_movements_that_name_no_currency_and_no_market_are_totalled_as_they_always_were(bool $decided): void
    {
        $this->paidFromTheWallet(amount: 100.5, orderId: $this->ledgerOrder(id: 1));
        $this->points(customer: self::SAUDI_CUSTOMER, columns: ['credit' => 40, 'balance' => 540]);

        if ($decided) {
            $this->theTotalsAreTakenApart();
        }

        $this->assertSame(['Total Debit - 100.5', 'Total Credit - 0'], $this->totalsOf($this->sheet(self::WALLET_SHEET)));
        $this->assertSame(['Total Debit - 0', 'Total Credit - 40'], $this->pointsOf($this->totalsOf($this->sheet(self::POINTS_SHEET))));
    }

    /** @return array<string, array{bool}> */
    public static function decisions(): array
    {
        return ['decided' => [true], 'not decided' => [false]];
    }

    /** Points are counted and never priced, on every line of the sheet and in both readings of its totals. */
    public function test_points_are_never_money_and_the_points_of_two_markets_are_not_one_balance(): void
    {
        $saudi = $this->points(customer: self::SAUDI_CUSTOMER, columns: ['credit' => 40, 'balance' => 540]);
        $recorded = $this->points(customer: self::SAUDI_CUSTOMER, columns: ['credit' => 5, 'balance' => 545, 'storefront_country' => 'SA']);
        $kuwaiti = $this->points(customer: self::KUWAITI_CUSTOMER, columns: ['debit' => 15, 'balance' => 85, 'storefront_country' => 'KW']);

        $sheet = $this->sheet(self::POINTS_SHEET);
        $this->assertSame([$saudi => ['40', '0', '540'], $recorded => ['5', '0', '545'], $kuwaiti => ['0', '15', '85']], $this->linesOf($sheet));
        $this->assertSame(['Total Debit - 15', 'Total Credit - 45'], $this->pointsOf($this->totalsOf($sheet)));

        $this->theTotalsAreTakenApart();

        $this->assertSame([
            "Total Debit (Kuwait) - 15\nTotal Debit (Saudi Arabia) - 0",
            "Total Credit (Kuwait) - 0\nTotal Credit (Saudi Arabia) - 45",
        ], $this->totalsOf($this->sheet(self::POINTS_SHEET)), 'points that name no market are the default storefront\'s');
    }

    /** The screen the sheet is downloaded from lists the same movements, and one movement is not in two currencies on the two of them. */
    public function test_the_screen_prints_each_movement_in_the_money_the_sheet_prints_it_in(): void
    {
        $this->movementsOfTwoMarkets();

        $screen = $this->screen();

        $this->assertSame($this->linesOf($this->sheet(self::WALLET_SHEET)), $screen['lines']);
        $this->assertContains(["KWD\u{00A0}5.505", "KWD\u{00A0}0.000", "SAR\u{00A0}5.50"], $screen['lines']);
        $this->assertSame(['Came in', 'Went out', 'Balance after'], $screen['headings'], 'no one sign is the sign of every line');
    }

    /** The bonus of a top-up is worked out of figures the platform keeps in its own money, and is added to the balance as that money. */
    public function test_the_bonus_the_screen_prints_beside_a_top_up_is_in_the_money_of_the_balance_it_was_added_to(): void
    {
        $topUp = $this->theLedgerHolds(customer: self::KUWAITI_CUSTOMER, columns: [
            'credit' => 25.125, 'admin_bonus' => 10, 'balance' => 35.125, 'transaction_type' => 'add_fund', 'storefront_country' => 'KW', 'currency_code' => 'KWD',
        ]);

        $this->assertSame([$topUp => ["KWD\u{00A0}25.125 + SAR\u{00A0}10.00 Admin bonus", "KWD\u{00A0}0.000", "SAR\u{00A0}35.12"]], $this->screen()['lines']);

        $this->kuwaitKeepsItsOwnBalances(opening: 0.0);

        $this->assertSame([$topUp => ["KWD\u{00A0}25.125 + KWD\u{00A0}10.000 Admin bonus", "KWD\u{00A0}0.000", "KWD\u{00A0}35.125"]], $this->screen()['lines']);
    }

    /** A page in one currency names it at the head of its columns, as it always has. */
    #[DataProvider('riyalPages')]
    public function test_a_screen_of_riyals_is_the_screen_it_was(array $record): void
    {
        $sale = $this->theLedgerHolds(customer: self::SAUDI_CUSTOMER, columns: ['debit' => 100.505, 'balance' => 899.495] + $record);

        $this->assertSame([
            'headings' => ['Came in (SAR)', 'Went out (SAR)', 'Balance after (SAR)'],
            'lines' => [$sale => ["SAR\u{00A0}0.00", "SAR\u{00A0}100.50", "SAR\u{00A0}899.49"]],
        ], $this->screen());
    }

    /** @return array<string, array{array<string, string>}> */
    public static function riyalPages(): array
    {
        return ['that record nothing' => [[]], 'that record the riyal' => [['storefront_country' => 'SA', 'currency_code' => 'SAR']]];
    }

    /** @return array{0: string, 1: string, 2: string} a sale that recorded no currency, one that recorded the riyal, and dinars given back */
    private function movementsOfTwoMarkets(): array
    {
        return [
            $this->paidFromTheWallet(amount: 100.5, orderId: $this->ledgerOrder(id: 1)),
            $this->paidFromTheWallet(amount: 50.25, orderId: $this->ledgerOrder(id: 2, country: 'SA', currency: 'SAR')),
            $this->givenBackInDinars(amount: 5.505),
        ];
    }

    private function paidFromTheWallet(float $amount, int $orderId): string
    {
        return $this->walletMovement(customer: self::SAUDI_CUSTOMER, type: 'order_place', amount: $amount, origin: LedgerOrigin::order(id: $orderId));
    }

    private function givenBackInDinars(float $amount): string
    {
        $refund = $this->ledgerRefund(id: 1, orderId: $this->ledgerOrder(id: 3, country: 'KW', currency: 'KWD'));

        return $this->walletMovement(customer: self::KUWAITI_CUSTOMER, type: 'order_refund', amount: $amount, origin: LedgerOrigin::refund(id: $refund));
    }

    /** The first delivered order of a customer somebody referred, through the writer the panels pay the referrer with. */
    private function rewardedForAKuwaitiReferral(float $amount): string
    {
        Schema::table('orders', static function (Blueprint $table): void {
            $table->boolean('is_guest')->default(0);
            $table->string('order_status', 50)->default('pending');
            $table->string('payment_status', 15)->default('unpaid');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
        });
        Schema::table('users', static function (Blueprint $table): void {
            $table->integer('referred_by')->nullable();
        });
        (require database_path('migrations/2026_11_23_100000_create_referral_reward_grants_table.php'))->up();
        $this->thePlatformShows(['ref_earning_status' => 1, 'ref_earning_exchange_rate' => $amount]);
        DB::table('users')->where('id', self::SAUDI_CUSTOMER)->update(['referred_by' => self::KUWAITI_CUSTOMER]);
        $order = $this->ledgerOrder(id: 4, country: 'KW', currency: 'KWD');
        DB::table('orders')->where('id', $order)->update([
            'customer_id' => self::SAUDI_CUSTOMER, 'order_status' => 'delivered', 'payment_status' => 'paid',
        ]);

        OrderManager::generateReferBonusForFirstOrder(orderId: $order);

        $this->assertSame('earned_by_referral', DB::table('wallet_transactions')->orderByDesc('id')->value('reference'));

        return $this->newestMovement(ledger: 'wallet_transactions');
    }

    /** Kuwait switched over to accounts of its own, with one open for its customer. */
    private function kuwaitKeepsItsOwnBalances(float $opening): void
    {
        (require database_path('migrations/2026_12_05_120000_create_customer_market_balance_accounts.php'))->up();
        $this->switchMarketsOn(currency: true);
        config([
            'gcc.storefronts.market_accounts.enabled' => true,
            'gcc.storefronts.market_accounts.answers_for' => ['KW'],
            'gcc.storefronts.market_accounts.writes_for' => ['KW'],
        ]);
        $this->theAccountsAreProvenFor('KW');
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: self::KUWAITI_CUSTOMER, market: 'KW', amount: $opening);
    }

    private function theTotalsAreTakenApart(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY]);
    }

    /** A movement through the one writer of the wallet. */
    private function walletMovement(int $customer, string $type, float $amount, ?LedgerOrigin $origin = null): string
    {
        $this->assertNotFalse(CustomerWalletWriter::record(customerId: $customer, amount: $amount, transactionType: $type, reference: $type, origin: $origin));

        return $this->newestMovement(ledger: 'wallet_transactions');
    }

    /** A top-up through the hook every gateway calls once the money is taken. */
    private function topUp(int $customer, string $country, string $currency, float $paid): string
    {
        DB::table('payment_requests')->insert([
            'id' => '5b1c1c9a-0000-4000-8000-000000000001', 'payer_id' => (string) $customer, 'payment_amount' => $paid, 'currency_code' => $currency,
            'payment_method' => 'my_fatoorah', 'additional_data' => json_encode(['payment_mode' => 'web', 'storefront' => $country]), 'is_paid' => true,
        ]);
        add_fund_to_wallet_success(PaymentRequest::query()->sole());

        return $this->newestMovement(ledger: 'wallet_transactions');
    }

    /** @param array<string, mixed> $columns */
    private function theLedgerHolds(int $customer, array $columns): string
    {
        return $this->aRowOf(ledger: 'wallet_transactions', customer: $customer, columns: $columns);
    }

    /** @param array<string, mixed> $columns */
    private function points(int $customer, array $columns): string
    {
        return $this->aRowOf(ledger: 'loyalty_point_transactions', customer: $customer, columns: $columns);
    }

    /** @param array<string, mixed> $columns */
    private function aRowOf(string $ledger, int $customer, array $columns): string
    {
        $id = sprintf('00000000-0000-4000-8000-%012d', DB::table($ledger)->count() + 1);
        DB::table($ledger)->insert($columns + [
            'user_id' => $customer, 'transaction_id' => $id, 'transaction_type' => 'order_place', 'reference' => 'order_place',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function newestMovement(string $ledger): string
    {
        return (string) DB::table($ledger)->orderByDesc('id')->value('transaction_id');
    }

    /** @param array<string, string|int> $settings */
    private function thePlatformShows(array $settings): void
    {
        foreach ($settings as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => json_encode($value)]);
        }

        Cache::flush();
    }

    private function thePlatformConvertsFromTheDollar(): void
    {
        DB::table('currencies')->insert(['id' => 7, 'name' => 'US Dollar', 'code' => 'USD', 'symbol' => 'USD', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('currencies')->where('code', 'SAR')->update(['exchange_rate' => 3.75]);
        DB::table('currencies')->where('code', 'KWD')->update(['exchange_rate' => 0.307]);
        $this->thePlatformShows(['currency_model' => 'multi_currency']);
    }

    /** The file the route answers with, opened. */
    private function sheet(string $route): Worksheet
    {
        return IOFactory::load($this->get(route($route))->assertOk()->baseResponse->getFile()->getPathname())->getActiveSheet();
    }

    /** @return array{headings: list<string>, lines: array<string, list<string>>} credit, debit and balance of each line, by the id of its movement */
    private function screen(): array
    {
        $this->theScreenHasWhatItReadsBesideTheLedger();
        $table = Str::of((string) $this->get(route('admin.customer.wallet.report'))->assertOk()->getContent())->between('<table class="k-table', '</table>');
        $lines = [];

        foreach ($table->explode('</tr>')->filter(static fn (string $line): bool => str_contains($line, 'data-k-movement=')) as $line) {
            $lines[(string) Str::of($line)->betweenFirst('data-k-movement="', '"')] = $this->textsOf($line, cell: '<td class="k-table__num"');
        }

        ksort($lines);

        return ['headings' => $this->textsOf((string) $table, cell: '<th class="k-table__num">'), 'lines' => $lines];
    }

    private function theScreenHasWhatItReadsBesideTheLedger(): void
    {
        if (Schema::hasTable('storages')) {
            return;
        }

        $this->teachSqliteTheStringFunctionsOfMysql();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('l_name')->nullable();
            $table->string('phone')->nullable();
        });
        (require database_path('migrations/2024_05_30_101603_create_storages_table.php'))->up();
    }

    /** @return list<string> the text of every cell that opens like this one */
    private function textsOf(string $html, string $cell): array
    {
        preg_match_all('/' . preg_quote(rtrim($cell, '>'), '/') . '[^>]*>(.*?)<\/t[dh]>/s', $html, $cells);

        return array_map(static fn (string $text): string => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($text)))), $cells[1]);
    }

    /** @return array{string, string} the debit and the credit above the table */
    private function totalsOf(Worksheet $sheet): array
    {
        return [(string) $sheet->getCell('C3')->getValue(), (string) $sheet->getCell('F3')->getValue()];
    }

    /**
     * The same totals with the digits a real engine prints of a sum of decimals taken off: MariaDB answers `45.00000000000000000000` and SQLite `45`.
     *
     * @param array{string, string} $totals
     *
     * @return list<string>
     */
    private function pointsOf(array $totals): array
    {
        return array_map(static fn (string $total): string => (string) preg_replace('/\.0+$/', '', $total), $totals);
    }

    /** @return array<string, array{string, string, string}> the credit, the debit and the balance of each line, by the id of its movement */
    private function linesOf(Worksheet $sheet): array
    {
        $lines = [];

        for ($row = self::FIRST_ROW_OF_THE_TABLE; $row <= $sheet->getHighestDataRow(); $row++) {
            $lines[(string) $sheet->getCell('B' . $row)->getValue()] = array_map(
                static fn (string $column): string => (string) $sheet->getCell($column . $row)->getValue(),
                ['D', 'E', 'F'],
            );
        }

        ksort($lines);

        return $lines;
    }
}
