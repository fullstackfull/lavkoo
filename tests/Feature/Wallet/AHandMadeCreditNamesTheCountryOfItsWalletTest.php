<?php

namespace Tests\Feature\Wallet;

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
use App\Services\AuditLogger;
use App\Services\CustomerWalletService;
use App\Services\Wallet\MarketsOfAHandMadeCredit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\Support\BuildsLedgerWorld;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\ProvesMarketAccounts;
use Tests\TestCase;

/**
 * Money an administrator puts into a wallet by hand (E-01, F-14). While there is one balance nobody is asked whose it is. Once a country keeps
 * wallets of its own the credit names the country, in the money of that country, and an employee names one of their own.
 *
 * Kuwait keeps its own here. Saudi Arabia shares the one balance, and the Emirates sell in dirhams with no wallet to put them into.
 */
class AHandMadeCreditNamesTheCountryOfItsWalletTest extends TestCase
{
    use BuildsLedgerWorld;
    use BuildsMarketAccountSchema;
    use BuildsStaffScopeWorld;
    use ProvesMarketAccounts;
    use RestoresLanguageFiles;

    private const ROUTE = 'admin.customer.wallet.add-fund';

    private const CUSTOMER = 1;

    private const EMPLOYEE = 6;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildLedgerWorld();
        $this->ledgerCustomer(id: self::CUSTOMER, wallet: 50.0);
        // The countries of an employee are asked only where a product has a country.
        $this->ledgerOrderLines(99, 'SA');
        $this->buildStaffAdminTables();
        $this->runStaffScopeMigration();
        Event::fake([AddFundToWalletEvent::class]);
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class, Localization::class, DetectMobile::class,
            ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->dropLedgerWorld();
        foreach (['admin_country_scopes', 'admin_roles', 'admins', 'audit_logs'] as $table) {
            Schema::dropIfExists($table);
        }
        AuditLogger::forget();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function kuwaitKeepsItsOwnWallets(): void
    {
        $this->switchMarketsOn(currency: true, entities: true);
        $this->registerEntity(country: 'KW');
        $this->runMarketAccountMigration();
        config([
            'gcc.storefronts.market_accounts.enabled' => true,
            'gcc.storefronts.market_accounts.answers_for' => ['KW'],
            'gcc.storefronts.market_accounts.writes_for' => ['KW'],
        ]);
        $this->theAccountsAreProvenFor('KW');
    }

    /** @param array<string, mixed> $input */
    private function credit(array $input): TestResponse
    {
        return $this->postJson(route(self::ROUTE), $input + ['customer_id' => self::CUSTOMER, 'amount' => 5.255]);
    }

    private function column(): float
    {
        return round((float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'), 6);
    }

    /** @return array<string, string> */
    private function offered(): array
    {
        return app(MarketsOfAHandMadeCredit::class)->offeredTo(admin: auth('admin')->user());
    }

    private function theForm(): string
    {
        return view('admin-views.customer.partials.offcanvas._add-fund-offcanvas', ['sidebarCustomers' => [], 'creditMarkets' => $this->offered()])->render();
    }

    public function test_while_there_is_one_balance_nobody_is_asked(): void
    {
        $this->assertStringNotContainsString('name="market"', $this->theForm());

        $this->switchMarketsOn(currency: true);
        $this->assertSame([], $this->offered());
        $this->assertStringNotContainsString('name="market"', $this->theForm());

        $this->credit([])->assertJsonPath('message', translate('transaction_successful'));
        $this->assertSame(55.255, $this->column());
    }

    public function test_the_form_offers_the_countries_that_have_a_wallet_each_with_its_money(): void
    {
        $this->kuwaitKeepsItsOwnWallets();

        $this->assertEquals(['SA' => 'SAR', 'KW' => 'KWD'], $this->offered(), 'the Emirates have no wallet to put dirhams into');

        $form = $this->theForm();
        $this->assertStringContainsString('<option value="KW" data-currency="KWD">Kuwait (KWD)</option>', $form);
        $this->assertStringContainsString('<option value="SA" data-currency="SAR">Saudi Arabia (SAR)</option>', $form);
    }

    public function test_a_credit_that_names_no_country_or_one_without_a_wallet_is_refused_and_moves_nothing(): void
    {
        $this->kuwaitKeepsItsOwnWallets();

        foreach ([[], ['market' => ''], ['market' => 'AE'], ['market' => 'XX'], ['market' => ['KW']]] as $input) {
            $this->credit($input)->assertJsonPath('errors.0.error_code', 'market');
        }

        $this->assertSame([50.0, 0], [$this->column(), DB::table('wallet_transactions')->count()]);
    }

    public function test_dinars_go_into_the_wallet_of_kuwait_and_are_nobody_elses(): void
    {
        $this->kuwaitKeepsItsOwnWallets();
        $this->signInAsStaff(adminId: self::EMPLOYEE);

        $this->credit(['market' => 'KW'])->assertJsonPath('message', translate('transaction_successful'));

        $row = $this->newestLedgerRow();
        $this->assertSame(['KW', 'KWD', 'admin', self::EMPLOYEE], [$row['storefront_country'], $row['currency_code'], $row['actor_type'], $row['actor_id']]);
        $this->assertNotNull($row['legal_entity_id']);
        $this->assertEqualsWithDelta(5.255, $this->marketWalletBalance(self::CUSTOMER, 'KW'), 0.0000001, 'the wallet of a customer who had none there is opened by the credit');
        $this->assertEqualsWithDelta(5.255, $row['balance'], 0.0000001);

        $this->credit(['market' => 'SA', 'amount' => 10])->assertJsonPath('message', translate('transaction_successful'));

        $row = $this->newestLedgerRow();
        $this->assertSame(['SA', 'SAR'], [$row['storefront_country'], $row['currency_code']]);
        $this->assertEqualsWithDelta(60.0, $row['balance'], 0.0000001, 'the dinars are no part of what the other countries share');
        $this->assertEqualsWithDelta(5.255, $this->marketWalletBalance(self::CUSTOMER, 'KW'), 0.0000001);
    }

    public function test_an_employee_puts_money_into_the_wallets_of_their_own_countries_only(): void
    {
        $this->kuwaitKeepsItsOwnWallets();
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::EMPLOYEE, countries: ['KW']);
        $this->signInAsStaff(adminId: self::EMPLOYEE);

        $this->assertSame(['KW' => 'KWD'], $this->offered());
        $this->assertStringNotContainsString('disabled selected>' . translate('choose_the_country_whose_wallet_the_fund_goes_into'), $this->theForm(), 'one country is not a question');

        $this->credit(['market' => 'SA'])->assertJsonPath('errors.0.error_code', 'market');
        $this->credit(['market' => 'KW'])->assertJsonPath('message', translate('transaction_successful'));
    }

    /** The customer was told before anybody asked whether the money had arrived. */
    public function test_a_customer_is_told_of_the_money_only_when_it_arrived(): void
    {
        $this->kuwaitKeepsItsOwnWallets();
        $this->anAccountThatRefusesEveryMovement(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER, country: 'KW');
        $this->mock(CustomerWalletService::class, fn (MockInterface $service) => $service->shouldReceive('sendPushNotificationMessage')->once()->andReturnTrue());

        $this->credit(['market' => 'KW'])->assertJsonPath('errors.message', translate('failed_to_create_transaction'));
        Event::assertNotDispatched(AddFundToWalletEvent::class);

        $this->credit(['market' => 'SA'])->assertJsonPath('message', translate('transaction_successful'));
        Event::assertDispatched(AddFundToWalletEvent::class, 1);
    }
}
