<?php

namespace Tests\Feature\Money;

use App\Exports\VendorWithdrawRequest;
use App\Models\OrderTransaction;
use App\Models\VendorLedgerEntry;
use App\Services\Marketplace\PlatformWalletChain;
use App\Services\Marketplace\VendorLedger;
use App\Services\Money\WhatABalanceIsCountedIn;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSellerWithdrawSchema;
use Tests\Support\BuildsTheSettlementTables;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;

/**
 * A running balance is written with a currency while every sale in it was made in that one, and with none once it adds two (d:144).
 *
 * A shop's wallet and the platform's are each one row that every sale adds to, whatever market it was made in. The first two tests sell through the
 * checkout and deliver from the panel, so the row is the one a shop really has; the others write the settlement of a sale as the delivery leaves it.
 * What is read is the page or the document a person is served.
 */
class ABalanceNamesACurrencyOnlyWhileItIsCountedInOneTest extends ApiAddressTestCase
{
    use BuildsSellerWithdrawSchema;
    use BuildsTheSettlementTables;
    use FollowsASaleThroughTheSellersAccounts;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const MIGRATION = 'migrations/2027_03_08_100200_add_currency_code_to_withdraw_requests_table.php';

    private const BANK = 1;

    private const APPROVED = 1;

    private const REFUSED = 2;

    private const ADDS_SEVERAL = '(Several currencies added together)';

    /** How the line of a wallet begins that adds the dinars and the riyals. */
    private const BOTH_ADDED = 'KWD + SAR Several currencies added together';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->createTheSettlementTables();
        foreach (['withdraw_requests', 'withdrawal_methods'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->createTheWithdrawalTables();
        $this->insertWithdrawalMethod(id: self::BANK, name: 'Bank');
        (require database_path(self::MIGRATION))->up();

        DB::table('seller_wallets')->update(['total_earning' => 0]);
        DB::table('admin_wallets')->update(['inhouse_earning' => 0]);
        $this->openTheTablesThePagesRead();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ---------------------------------------------------------------- the wallets

    public function test_a_shop_that_sold_only_in_kuwait_is_shown_dinars_with_their_three_decimals(): void
    {
        $this->deliverTheOrder($this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 30.005));

        $this->assertSame(27.755, round((float) $this->shopsWallet()->total_earning, 6), 'the premise: 30.005 less the commission of 2.250');
        $this->assertStringContainsString('This is yours now 27.755KD', $this->vendorPage('vendor.business-settings.withdraw.index'));

        $dashboard = $this->vendorPage('vendor.dashboard.index');
        $this->assertStringContainsString('27.755KD Withdrawable balance', $dashboard);
        $this->assertStringContainsString('Total Commission 2.250KD', $dashboard);

        $shop = $this->adminPage('admin.vendors.view', ['id' => self::TILL_SELLER]);
        $this->assertStringContainsString('The shop may ask for this now 27.755KD', $shop);
        $this->assertStringContainsString('Total Commission given 2.250KD', $shop);

        $platform = $this->adminPage('admin.dashboard.index');
        $this->assertSame(['0.000KD', '2.250KD', '0.000KD', '0.000KD', '0.000KD'], $this->lineOfTheWallet($platform, 'KWD'), "the platform's own wallet holds the commission of that one sale");
        $this->assertStringContainsString('The till shop 1order 27.755KD', $platform, 'the list of the shops that sell most');
    }

    /** @return iterable<string, array{0: string}> */
    public static function howTheStoreHoldsItsMoney(): iterable
    {
        yield 'a store of one currency in each market' => ['single_currency'];
        yield 'a store that converts by rates' => ['multi_currency'];
    }

    #[DataProvider('howTheStoreHoldsItsMoney')]
    public function test_a_shop_that_sold_in_two_countries_is_shown_a_number_without_a_sign_that_says_what_it_adds(string $model): void
    {
        $this->setSetting(type: 'currency_model', value: $model);
        foreach (['KW' => [self::KUWAITI_PRODUCT, 30.005], 'SA' => [self::SAUDI_PRODUCT, 100.55]] as $country => [$product, $price]) {
            app('auth')->forgetGuards();
            $this->asAFreshVisitor();
            $this->deliverTheOrder($this->sellThroughTheCheckout(country: $country, productId: $product, price: $price));
        }
        $wallet = $this->shopsWallet();
        $balance = number_format((float) $wallet->total_earning, 3) . ' ' . self::ADDS_SEVERAL;

        $this->assertStringContainsString(
            'The wallet with all currencies added together Wallet balance' . number_format((float) $wallet->total_earning, 3) . ' Asked for', $this->vendorPage('vendor.business-settings.withdraw.index'), 'said once, over the figures of the wallet',
        );
        $this->assertStringContainsString($balance . ' Withdrawable balance', $this->vendorPage('vendor.dashboard.index'));

        $shop = $this->adminPage('admin.vendors.view', ['id' => self::TILL_SELLER]);
        $this->assertStringContainsString(
            'The shop may ask for this now ' . number_format((float) $wallet->total_earning, 3) . ' ' . trim(self::ADDS_SEVERAL, '()'), $shop, 'said once, over all the figures of the wallet',
        );
        $this->assertStringContainsString('Total Commission given ' . number_format((float) $wallet->commission_given, 3) . ' ', $shop);

        $platform = $this->adminPage('admin.dashboard.index');
        $this->assertSame(number_format((float) $wallet->commission_given, 3), $this->lineOfTheWallet($platform, self::BOTH_ADDED)[1], 'the line names both currencies, says once that it adds them, and its figures carry no sign');
        $this->assertStringContainsString('The till shop 2orders ' . $balance, $platform);
    }

    /** The one number that adds them is no money, so the seller is shown what the account holds in each, and what was earned in each is a chart of its own. */
    public function test_a_shop_that_sold_in_two_countries_is_shown_what_it_holds_and_earned_in_each_currency(): void
    {
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        foreach (['KW' => [self::KUWAITI_PRODUCT, 30.005], 'SA' => [self::SAUDI_PRODUCT, 100.55]] as $country => [$product, $price]) {
            app('auth')->forgetGuards();
            $this->asAFreshVisitor();
            $this->deliverTheOrder($this->sellThroughTheCheckout(country: $country, productId: $product, price: $price));
        }
        $account = app(VendorLedger::class)->account(self::TILL_SELLER);
        $this->assertSame(['KWD', 'SAR'], array_keys($account));

        $page = $this->actingAsTheShop()->get(route('vendor.dashboard.index'))->assertOk();
        $dashboard = $this->textOf($page->getContent());
        foreach ($account as $code => $held) {
            $this->assertStringContainsString("Vendor Wallet ({$code}) " . str_replace("\u{00A0}", '', accountMoney($code, $held['withdrawable'])) . ' Withdrawable now', $dashboard);
        }

        $earnings = collect($page->viewData('earnings'))->keyBy(fn (array $earning): string => $earning['money']->currencyCode());
        $this->assertSame(['KWD', 'SAR'], $earnings->keys()->sort()->values()->all());
        $this->assertEqualsWithDelta(27.755, array_sum($earnings['KWD']['income']), 0.0005);
        $this->assertEqualsWithDelta(2.25, array_sum($earnings['KWD']['commission']), 0.0005);
        $this->assertSame(['KD', 3], [$earnings['KWD']['money']->sign(), $earnings['KWD']['money']->decimals()]);
        $this->assertEqualsWithDelta(
            (float) OrderTransaction::query()->where('currency_code', 'SAR')->sum('seller_amount'), array_sum($earnings['SAR']['income']), 0.0005,
        );

        $this->assertStringContainsString('data-target="#balance-modal"', $page->getContent(), 'the one wallet can be drawn from while balances are not kept apart');
        config(['gcc.ledgers.keyed_by_entity_and_currency' => true]);
        $apart = $this->actingAsTheShop()->get(route('vendor.dashboard.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('balance-modal', $apart, 'a window whose request is refused is not opened');
        $this->assertStringContainsString(e(translate('this_account_holds_more_than_one_balance_so_ask_for_a_payout_from_one_of_them')), $apart);
        $this->assertStringContainsString('href="' . route('vendor.business-settings.payouts.index') . '"', $apart);
    }

    /** What these pages wrote before any balance was asked what it is in, for a shop that sells where the store does. */
    #[DataProvider('howTheStoreHoldsItsMoney')]
    public function test_a_shop_of_the_stores_own_market_reads_what_it_always_read(string $model): void
    {
        $this->setSetting(type: 'currency_model', value: $model);
        $this->aSaleIsSettled(orderId: 501, currency: null);
        $this->theWalletHolds(total: 1234.567, pending: 50.5);
        $this->insertRequest(id: 71, sellerId: self::TILL_SELLER, amount: 50.5, approved: 0);
        $asEver = static fn (float $amount): string => str_replace("\u{00A0}", '', setCurrencySymbol(
            amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode(type: 'default'),
        ));

        $withdrawals = $this->vendorPage('vendor.business-settings.withdraw.index');
        $this->assertStringContainsString('This is yours now ' . $asEver(1234.567), $withdrawals);
        $this->assertStringContainsString('Asked for, not with you yet' . $asEver(50.5), $withdrawals);
        $this->assertStringContainsString($asEver(1234.567) . ' Withdrawable balance', $this->vendorPage('vendor.dashboard.index'));
        $this->assertStringContainsString('The shop may ask for this now ' . $asEver(1234.567), $this->adminPage('admin.vendors.view', ['id' => self::TILL_SELLER]));
        $this->assertStringContainsString($asEver(50.5), $this->adminPage('admin.vendors.withdraw_list'));
    }

    /** Where a request reads only the sales of an employee's own country, the balance is still one that adds the others. */
    public function test_a_request_narrowed_to_one_country_does_not_make_a_balance_say_that_one(): void
    {
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        $this->aSaleIsSettled(orderId: 501, currency: 'SAR');
        $this->aSaleIsSettled(orderId: 502, currency: 'KWD');
        request()->attributes->set('staff_country_scope', ['SA']);
        app(StaffCountryScope::class)->narrowTo(request: request(), subjects: [StaffCountryScope::SUBJECT_ORDER_TRANSACTIONS]);

        $this->assertSame(0, OrderTransaction::query()->count(), 'the premise: neither sale has an order of that country, so none is listed');
        $this->assertTrue(app(WhatABalanceIsCountedIn::class)->theWalletOfTheShop(sellerId: self::TILL_SELLER)->addsSeveralCurrencies());
    }

    /**
     * Until the platform keeps its currencies apart its one row adds them all. From then a currency has a row of its own, and the row this dashboard
     * shows is the store's again, unless it had already taken in some of the other.
     */
    public function test_the_platforms_row_is_the_stores_own_only_when_no_other_currency_ever_went_into_it(): void
    {
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        (require database_path('migrations/2027_01_24_100001_add_company_and_currency_to_admin_wallets_table.php'))->up();
        config(['gcc.ledgers.platform_wallet_keyed_by_entity_and_currency' => true]);
        $this->aSaleIsSettled(orderId: 501, currency: 'SAR');
        $this->deliverTheOrder($this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 30.005));

        $this->assertSame(
            2.25,
            round((float) DB::table('admin_wallets')->where(PlatformWalletChain::CURRENCY_COLUMN, 'KWD')->value('commission_earned'), 6),
            'the premise: the dinars have a row of their own',
        );
        $this->assertSame('0.00SAR', $this->lineOfTheWallet($this->adminPage('admin.dashboard.index'), 'SAR')[1]);

        $this->aSaleIsSettled(orderId: 400, currency: 'KWD', on: now()->subMonth());
        $this->assertSame('0.000', $this->lineOfTheWallet($this->adminPage('admin.dashboard.index'), self::BOTH_ADDED)[1]);
    }

    /** Kept apart, the platform holds a row per company and currency, and each currency is a card of its own: nothing is left out and no two are added. */
    public function test_the_platforms_wallet_is_a_card_for_each_currency_it_is_kept_in(): void
    {
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        (require database_path('migrations/2027_01_24_100001_add_company_and_currency_to_admin_wallets_table.php'))->up();
        config(['gcc.ledgers.platform_wallet_keyed_by_entity_and_currency' => true]);
        DB::table('admin_wallets')->delete();
        $figures = ['delivery_charge_earned' => 0, 'pending_amount' => 0, 'total_tax_collected' => 0, 'withdrawn' => 0, 'admin_id' => 1, 'created_at' => now(), 'updated_at' => now()];
        DB::table('admin_wallets')->insert([
            ['legal_entity_id' => null, 'currency_code' => null, 'inhouse_earning' => 100.5, 'commission_earned' => 10] + $figures,
            ['legal_entity_id' => 1, 'currency_code' => null, 'inhouse_earning' => 20.25, 'commission_earned' => 5] + $figures,
            ['legal_entity_id' => 3, 'currency_code' => 'KWD', 'inhouse_earning' => 7.125, 'commission_earned' => 2.005] + $figures,
            ['legal_entity_id' => 2, 'currency_code' => 'AED', 'inhouse_earning' => 9, 'commission_earned' => 0] + $figures,
        ]);

        $page = $this->adminPage('admin.dashboard.index');

        $this->assertSame(['120.75SAR', '15.00SAR'], array_slice($this->lineOfTheWallet($page, 'SAR'), 0, 2));
        $this->assertStringContainsString('9.00', $this->lineOfTheWallet($page, 'AED')[0]);
        $this->assertSame(['7.125KD', '2.005KD'], array_slice($this->lineOfTheWallet($page, 'KWD'), 0, 2));
        $this->assertStringNotContainsStringIgnoringCase(trim(self::ADDS_SEVERAL, '()'), $page);
    }

    /** An order paid in advance waits in the platform's row from the day it is placed. It is in the shop's from the day it is settled. */
    public function test_a_sale_on_hold_counts_in_the_platforms_row_and_not_yet_in_the_shops(): void
    {
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        $this->aSaleIsSettled(orderId: 501, currency: 'SAR');
        $this->aSaleIsSettled(orderId: 502, currency: 'KWD', status: 'hold');
        $this->theWalletHolds(total: 40);

        $this->assertStringContainsString('40.00SAR Withdrawable balance', $this->vendorPage('vendor.dashboard.index'));
        $this->assertSame('0.000', $this->lineOfTheWallet($this->adminPage('admin.dashboard.index'), self::BOTH_ADDED)[1]);
    }

    // ---------------------------------------------------------------- the withdrawals

    /** @return iterable<string, array{0: list<?string>, 1: ?string}> what the shop sold in, and what a request on its wallet says it is in */
    public static function whatARequestSays(): iterable
    {
        yield 'a shop of Kuwait' => [['KWD'], 'KWD'];
        yield 'a shop of Riyadh' => [['SAR'], 'SAR'];
        yield 'a shop of Riyadh whose sales are from before an order had a currency' => [[null], 'SAR'];
        yield 'a shop of both' => [['SAR', 'KWD'], null];
    }

    /** @param list<?string> $soldIn */
    #[DataProvider('whatARequestSays')]
    public function test_a_request_records_the_one_currency_it_is_drawn_in_from_every_door(array $soldIn, ?string $says): void
    {
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        foreach ($soldIn as $index => $currency) {
            $this->aSaleIsSettled(orderId: 501 + $index, currency: $currency);
        }
        $this->theWalletHolds(total: 100);
        $lastRequest = static fn (): object => DB::table('withdraw_requests')->latest('id')->first(['amount', 'currency_code']);

        $this->askInThePanel('vendor.dashboard.withdraw-request', ['amount' => '12.5']);
        $this->assertEquals((object) ['amount' => 12.5, 'currency_code' => $says], $lastRequest(), 'filed in the panel');

        DB::table('withdraw_requests')->update(['currency_code' => null]);
        $this->askInThePanel('vendor.dashboard.withdraw-request-update', ['amount' => '10', 'withdraw_request_id' => DB::table('withdraw_requests')->value('id')]);
        $this->assertEquals((object) ['amount' => 10, 'currency_code' => $says], $lastRequest(), 'rewritten in the panel');

        $this->sellerApp(method: 'post', uri: 'balance-withdraw', data: ['amount' => '7.5', 'withdraw_method_id' => self::BANK])->assertOk();
        $this->assertEquals((object) ['amount' => 7.5, 'currency_code' => $says], $lastRequest(), 'filed in the seller app');

        DB::table('withdraw_requests')->update(['currency_code' => null]);
        $this->sellerApp(method: 'post', uri: 'balance-withdraw-update', data: [
            'amount' => '6', 'withdraw_method_id' => self::BANK, 'withdraw_request_id' => DB::table('withdraw_requests')->max('id'),
        ])->assertOk();
        $this->assertEquals((object) ['amount' => 6, 'currency_code' => $says], $lastRequest(), 'rewritten in the seller app');

        $this->theOldSellerAppAsksFor('5');
        $this->assertEquals((object) ['amount' => 5, 'currency_code' => $says], $lastRequest(), 'filed in the older seller app');
    }

    /** A store that converts shows a Kuwaiti shop its dinars, and what the shop types beside them is dinars too. */
    public function test_an_amount_typed_beside_the_dinar_is_taken_in_dinars(): void
    {
        $this->aSaleIsSettled(orderId: 501, currency: 'KWD');
        $this->theWalletHolds(total: 27.755);
        $this->thePayoutMethodAsksForAnAccount();

        $form = $this->actingAsTheShop()->postJson(route('vendor.business-settings.withdraw.render-withdraw-method-infos'), [
            'method_type' => 'other', 'method_id' => self::BANK,
        ])->assertOk()->json('htmlView');
        $this->assertStringContainsString('Withdraw Amount * KD', $this->textOf($form));
        $this->assertStringContainsString('max="27.755"', $form);

        $this->askInThePanel('vendor.dashboard.withdraw-request', ['amount' => '27.755']);
        $this->assertSame(27.755, (float) DB::table('withdraw_requests')->value('amount'));
        $this->assertSame([0.0, 27.755], [(float) $this->shopsWallet()->total_earning, (float) $this->shopsWallet()->pending_withdraw]);
    }

    /** The window of a withdrawal still answers when the platform took the chosen method away meanwhile: it says so, and has no field to fill. */
    public function test_a_payout_method_the_platform_took_away_is_told_in_the_window_of_the_withdrawal(): void
    {
        $this->theWalletHolds(total: 27.755);
        $this->thePayoutMethodAsksForAnAccount();
        $fieldsOfTheWindow = fn (): string => $this->actingAsTheShop()->postJson(route('vendor.business-settings.withdraw.render-withdraw-method-infos'), [
            'method_type' => 'other', 'method_id' => self::BANK,
        ])->assertOk()->json('htmlView');
        $this->assertStringContainsString('name="amount"', $fieldsOfTheWindow());

        DB::table('withdrawal_methods')->where('id', self::BANK)->delete();

        $this->assertStringContainsString(translate('payout_method_is_no_longer_offered'), $this->textOf($fieldsOfTheWindow()));
        $this->assertStringNotContainsString('name="amount"', $fieldsOfTheWindow());
    }

    /** What was asked for in dinars stays dinars on the day its shop first sells in Riyadh, whether the request recorded it or not. */
    public function test_a_request_is_shown_in_what_it_was_asked_in_on_every_list_and_document(): void
    {
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        $this->aSaleIsSettled(orderId: 501, currency: 'KWD', on: now()->subMonth());
        $this->insertRequest(id: 71, sellerId: self::TILL_SELLER, amount: 5.255, approved: 0);
        $this->insertRequest(id: 72, sellerId: self::TILL_SELLER, amount: 6.125, approved: 0);
        DB::table('withdraw_requests')->where('id', 71)->update(['currency_code' => 'KWD']);
        DB::table('withdraw_requests')->where('id', 72)->update(['created_at' => now()->subWeek()]);
        $this->aSaleIsSettled(orderId: 502, currency: 'SAR', on: now()->subDay());
        $this->insertRequest(id: 73, sellerId: self::TILL_SELLER, amount: 80.5, approved: 0);
        $each = ['5.255KD', '6.125KD', '80.500 ' . self::ADDS_SEVERAL];

        foreach ([
            "the shop's page" => $this->vendorPage('vendor.business-settings.withdraw.index'),
            "the shop's filter" => $this->textOf(
                $this->actingAsTheShop()->postJson(route('vendor.business-settings.withdraw.index'), ['status' => 'all'])->assertOk()->json('view'),
            ),
            "the shop's file" => $this->fileOf(fn () => $this->actingAsTheShop()->get(route('vendor.business-settings.withdraw.export-withdraw-list'))),
            "the platform's list" => $this->adminPage('admin.vendors.withdraw_list'),
            "the platform's file" => $this->fileOf(fn () => $this->openTheAdminPanel()->get(route('admin.vendors.withdraw-list-export-excel'))),
        ] as $where => $text) {
            foreach ($each as $amount) {
                $this->assertStringContainsString($amount, $text, $where);
            }
        }
        foreach (array_combine([71, 72, 73], $each) as $id => $amount) {
            $page = $this->adminPage('admin.vendors.withdraw_view', ['withdrawId' => $id, 'vendorId' => self::TILL_SELLER]);
            $this->assertStringContainsString($amount, $page, 'the page of the one request');
        }
    }

    // ---------------------------------------------------------------- the decision on a withdrawal

    /** @return iterable<string, array{0: bool}> */
    public static function whetherTheRequestSaysItsCurrency(): iterable
    {
        yield 'a request that recorded its currency' => [true];
        yield 'a request filed before there was a column to record it in' => [false];
    }

    /** What was asked for in dinars is taken off the dinars the shop is owed, also when it has sold in Riyadh by the day it is paid. */
    #[DataProvider('whetherTheRequestSaysItsCurrency')]
    public function test_a_request_is_paid_in_the_currency_it_was_asked_in(bool $isRecorded): void
    {
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        $this->deliverTheOrder($this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 30.005));
        $this->askInThePanel('vendor.dashboard.withdraw-request', ['amount' => '20']);
        $this->assertSame('KWD', DB::table('withdraw_requests')->value('currency_code'), 'the premise: the wallet holds dinars on that day');
        if (!$isRecorded) {
            DB::table('withdraw_requests')->update(['currency_code' => null]);
        }

        Carbon::setTestNow(now()->addDay());
        app('auth')->forgetGuards();
        $this->asAFreshVisitor();
        $this->deliverTheOrder($this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55));
        $owed = app(VendorLedger::class)->balancesByCurrency(sellerId: self::TILL_SELLER);
        $this->assertSame(['KWD', 'SAR'], array_keys($owed), 'the premise: the account holds two currencies when the request is decided');

        $this->decide(requestId: (int) DB::table('withdraw_requests')->value('id'), decision: self::APPROVED);

        $payout = DB::table('vendor_ledger_entries')->where('entry_type', VendorLedgerEntry::TYPE_PAYOUT)->sole();
        $this->assertSame(['KWD', 20.0], [$payout->currency, (float) $payout->debit]);
        $left = app(VendorLedger::class)->balancesByCurrency(sellerId: self::TILL_SELLER);
        $this->assertEqualsWithDelta($owed['KWD']['balance'] - 20, $left['KWD']['balance'], 0.00005, 'the dinars are paid');
        $this->assertSame($owed['SAR'], $left['SAR'], 'and no riyal is');
        $this->assertSame([20.0, 0.0], [(float) $this->shopsWallet()->withdrawn, (float) $this->shopsWallet()->pending_withdraw]);
    }

    /** @return iterable<string, array{0: int, 1: string}> */
    public static function whatIsDecidedInEachStore(): iterable
    {
        foreach (self::howTheStoreHoldsItsMoney() as $store => [$model]) {
            yield 'approved, ' . $store => [self::APPROVED, $model];
            yield 'refused, ' . $store => [self::REFUSED, $model];
        }
    }

    /** A request from before the column was asked for in the store's own money, and the platform's answer to it does not make it anything else. */
    #[DataProvider('whatIsDecidedInEachStore')]
    public function test_a_decision_does_not_change_what_an_older_request_was_asked_in(int $decision, string $model): void
    {
        $this->setSetting(type: 'currency_model', value: $model);
        $this->aSaleIsSettled(orderId: 501, currency: null, on: now()->subMonths(3));
        $this->theWalletHolds(total: 1000, pending: 500);
        $this->insertRequest(id: 71, sellerId: self::TILL_SELLER, amount: 500, approved: 0);
        DB::table('withdraw_requests')->update(['created_at' => now()->subMonths(2), 'updated_at' => now()->subMonths(2)]);
        $this->aSaleIsSettled(orderId: 502, currency: 'KWD', on: now()->subDay());
        $asAsked = str_replace("\u{00A0}", '', setCurrencySymbol(amount: usdToDefaultCurrency(amount: 500), currencyCode: getCurrencyCode(type: 'default')));

        foreach (['before the decision', 'after it'] as $when) {
            foreach ([
                'the page of the request' => $this->adminPage('admin.vendors.withdraw_view', ['withdrawId' => 71, 'vendorId' => self::TILL_SELLER]),
                "the platform's list" => $this->adminPage('admin.vendors.withdraw_list'),
                "the platform's file" => $this->fileOf(fn () => $this->openTheAdminPanel()->get(route('admin.vendors.withdraw-list-export-excel'))),
            ] as $where => $text) {
                $this->assertStringContainsString($asAsked, $text, $where . ', ' . $when);
                $this->assertStringNotContainsString(self::ADDS_SEVERAL, $text, $where . ', ' . $when);
            }

            if ($when === 'before the decision') {
                $this->decide(requestId: 71, decision: $decision);
            }
        }
    }

    /** The seller app rewrites a request in place. One rewritten on a wallet that adds two currencies is in neither, whatever it was in at first. */
    public function test_a_request_rewritten_in_the_app_on_a_wallet_of_two_currencies_is_no_longer_in_the_first(): void
    {
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        $this->aSaleIsSettled(orderId: 501, currency: 'KWD', on: now()->subMonth());
        $this->theWalletHolds(total: 100, pending: 5);
        $this->insertRequest(id: 71, sellerId: self::TILL_SELLER, amount: 5, approved: 0);
        DB::table('withdraw_requests')->update(['currency_code' => 'KWD', 'created_at' => now()->subWeek(), 'updated_at' => now()->subWeek()]);
        $this->aSaleIsSettled(orderId: 502, currency: 'SAR', on: now()->subDay());

        $this->sellerApp(method: 'post', uri: 'balance-withdraw-update', data: [
            'amount' => '6', 'withdraw_method_id' => self::BANK, 'withdraw_request_id' => 71,
        ])->assertOk();

        $this->assertStringContainsString('6.000 ' . self::ADDS_SEVERAL, $this->adminPage('admin.vendors.withdraw_list'));
        $this->decide(requestId: 71, decision: self::REFUSED);
        $this->assertStringContainsString('6.000 ' . self::ADDS_SEVERAL, $this->adminPage('admin.vendors.withdraw_list'));
    }

    // ---------------------------------------------------------------- the migration

    public function test_before_the_migration_a_request_is_filed_and_shown_all_the_same(): void
    {
        (require database_path(self::MIGRATION))->down();
        $this->aSaleIsSettled(orderId: 501, currency: 'KWD');
        $this->theWalletHolds(total: 20);

        $this->askInThePanel('vendor.dashboard.withdraw-request', ['amount' => '12.345']);

        $this->assertSame(12.345, (float) DB::table('withdraw_requests')->value('amount'));
        $this->assertStringContainsString('12.345KD', $this->adminPage('admin.vendors.withdraw_list'));
    }

    public function test_the_migration_passes_by_a_column_that_is_there_and_a_table_that_is_not(): void
    {
        $columns = Schema::getColumnListing('withdraw_requests');
        (require database_path(self::MIGRATION))->up();
        $this->assertSame($columns, Schema::getColumnListing('withdraw_requests'));

        Schema::drop('withdraw_requests');
        (require database_path(self::MIGRATION))->up();
        (require database_path(self::MIGRATION))->down();
        $this->assertFalse(Schema::hasTable('withdraw_requests'));
    }

    public function test_the_column_is_not_taken_back_while_a_request_names_its_currency(): void
    {
        $this->insertRequest(id: 71, sellerId: self::TILL_SELLER, amount: 5, approved: 0);
        DB::table('withdraw_requests')->update(['currency_code' => 'KWD']);

        try {
            (require database_path(self::MIGRATION))->down();
            $this->fail('the rollback has to be refused');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('names the currency of its amount', $refusal->getMessage());
        }
        $this->assertSame('KWD', DB::table('withdraw_requests')->value('currency_code'));

        DB::table('withdraw_requests')->update(['currency_code' => null]);
        (require database_path(self::MIGRATION))->down();
        $this->assertFalse(Schema::hasColumn('withdraw_requests', 'currency_code'));
    }

    // ---------------------------------------------------------------- the world

    /** What the pages around these figures read and a sale does not. */
    private function thePayoutMethodAsksForAnAccount(): void
    {
        DB::table('withdrawal_methods')->update(['method_fields' => json_encode([
            ['input_name' => 'account', 'input_type' => 'string', 'placeholder' => 'account', 'is_required' => 1],
        ])]);
    }

    private function openTheTablesThePagesRead(): void
    {
        $this->teachSqliteTheDateFunctionsOfMysql();
        if (!Schema::hasTable('vendor_withdraw_method_infos')) {
            (require database_path('migrations/2025_05_27_202411_create_vendor_withdraw_method_infos_table.php'))->up();
        }
        if (!Schema::hasTable('wishlists')) {
            Schema::create('wishlists', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->timestamps();
            });
        }
        Schema::table('shops', static function (Blueprint $table): void {
            $table->json('setup_guide')->nullable();
            $table->string('slug')->default('the-till-shop');
            $table->string('contact')->nullable();
            $table->string('address')->nullable();
        });
        Schema::table('sellers', static function (Blueprint $table): void {
            $table->string('bank_name')->default('Bank');
            $table->string('account_no')->default('SA00');
        });

        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        View::flushFinderCache();
    }

    /** One sale of the shop as its delivery leaves it in the books, or as its checkout does while it waits. */
    private function aSaleIsSettled(int $orderId, ?string $currency, string $status = 'disburse', ?Carbon $on = null): void
    {
        DB::table('order_transactions')->insert([
            'transaction_id' => 'sale-' . $orderId, 'order_id' => $orderId, 'seller_id' => self::TILL_SELLER, 'seller_is' => 'seller', 'status' => $status,
            'order_amount' => 10, 'seller_amount' => 10, 'admin_commission' => 0, 'currency_code' => $currency, 'currency_rate' => $currency === null ? null : 1,
            'created_at' => $on ?? now(), 'updated_at' => $on ?? now(),
        ]);
    }

    private function theWalletHolds(float $total, float $pending = 0): void
    {
        $this->setWallet(sellerId: self::TILL_SELLER, totalEarning: $total, pendingWithdraw: $pending);
    }

    private function shopsWallet(): object
    {
        return DB::table('seller_wallets')->where('seller_id', self::TILL_SELLER)->sole();
    }

    private function actingAsTheShop(): static
    {
        app('auth')->forgetGuards();

        return $this->openTheVendorPanel(vendorId: self::TILL_SELLER);
    }

    private function vendorPage(string $route): string
    {
        return $this->textOf($this->actingAsTheShop()->get(route($route))->assertOk()->getContent());
    }

    private function adminPage(string $route, array $parameters = []): string
    {
        app('auth')->forgetGuards();

        return $this->textOf($this->openTheAdminPanel()->get(route($route, $parameters))->assertOk()->getContent());
    }

    /** The document itself, not that one was offered: the export is caught and its own view printed. */
    private function fileOf(callable $download): string
    {
        app('auth')->forgetGuards();
        Excel::fake();
        $download()->assertOk();

        $text = '';
        Excel::assertDownloaded('Vendor-Withdraw-Request.xlsx', function (VendorWithdrawRequest $export) use (&$text): bool {
            $text = $this->textOf($export->view()->render());

            return true;
        });

        return $text;
    }

    private function askInThePanel(string $route, array $fields): void
    {
        $this->actingAsTheShop()->from('/vendor')->post(route($route), ['withdraw_method' => self::BANK, 'account' => 'SA00', ...$fields])->assertRedirect();
    }

    /** Days later, as a decision is, so that what it writes on the row is not the moment the row was made. */
    private function decide(int $requestId, int $decision): void
    {
        Carbon::setTestNow(now()->addDays(2));
        app('auth')->forgetGuards();
        $this->openTheAdminPanel()->post(route('admin.vendors.withdraw_status', ['id' => $requestId]), ['approved' => $decision, 'note' => 'decided'])
            ->assertRedirect(route('admin.vendors.withdraw_list'));
        $this->assertSame($decision, (int) DB::table('withdraw_requests')->where('id', $requestId)->value('approved'), 'the premise: the decision stands');
    }

    private function theOldSellerAppAsksFor(string $amount): void
    {
        $this->flushSession();
        app('auth')->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . self::SELLER_APP_TOKEN, 'Accept' => 'application/json'])
            ->postJson('/api/v2/seller/balance-withdraw', ['amount' => $amount])->assertOk();
        $this->flushHeaders();
    }

    /** @return list<string> the five figures of one line of the platform's wallet, as the dashboard writes them */
    private function lineOfTheWallet(string $page, string $head): array
    {
        $said = strstr($page, 'Admin Wallet Currency');
        $this->assertNotFalse($said, 'the dashboard shows the wallet of the platform');
        $this->assertSame(1, preg_match('~ ' . preg_quote($head, '~') . '((?: [\d,.]+[A-Z]*){5})~', $said, $line), "a line that begins with {$head}: " . substr($said, 0, 400));

        return explode(' ', trim($line[1]));
    }

    private function textOf(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", '', html_entity_decode(strip_tags($html)))));
    }
}
