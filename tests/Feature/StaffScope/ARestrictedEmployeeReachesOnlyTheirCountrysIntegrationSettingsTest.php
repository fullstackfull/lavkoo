<?php

namespace Tests\Feature\StaffScope;

use App\Http\Controllers\Admin\Accounting\OdooConnectionController;
use App\Http\Controllers\Admin\Accounting\OdooMappingController;
use App\Http\Controllers\Admin\Accounting\OdooOutboxController;
use App\Http\Controllers\Admin\Accounting\OdooReconciliationController;
use App\Http\Controllers\Admin\Fulfillment\IntegrationCenterController;
use App\Http\Controllers\Admin\SalesChannels\ChannelAccountController;
use App\Http\Controllers\Admin\SalesChannels\ChannelAccountOperationsController;
use App\Http\Controllers\Admin\ThirdParty\GatewayAccountController;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\OdooAccountMapping;
use App\Models\OdooPosting;
use App\Models\OdooReconciliation;
use App\Models\PaymentGatewayAccount;
use App\Models\SalesChannelAccount;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\SalesChannels\ChannelAccountService;
use App\Services\SalesChannels\Listings\ChannelTaxonomyMap;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use App\Services\Staff\StaffGatewayRoutes;
use App\Services\Staff\StaffIntegrationRoutes;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\BuildsStaffScopeWorld;

/**
 * g:342 -- "A restricted employee reaches only the gateway, channel, provider and Odoo settings of their countries or companies."
 *
 * Kuwait and Saudi Arabia each have a company of their own, and each company has its account at a payment gateway, its account at a marketplace and its
 * Odoo connection with a mapping, a queued entry and a reconciliation. Beside them stands what belongs to no country: a marketplace account that names
 * no market, and the platform-wide Odoo connection with its rows.
 *
 * EVERY action of these screens is asked for all three, as an employee of Kuwait, as one of Saudi Arabia and as one nobody restricts -- all of one role --
 * through the real routes with the sign-in, the permission and the scope left standing. That the list of actions is the whole list is asserted from the two
 * registries, so an action added to one of these controllers has to be asked here before this file is green again.
 *
 * What the platform's one shared gateway page answers is `StaffGatewaySettingsTest`'s, and what the gateway account page shows and stores is
 * `TheGatewayAccountsOfTheCompaniesTest`'s; what an Odoo row's company decides beyond the panel is `AnOdooRowBelongsToTheCompanyOfItsBooksTest`'s.
 */
class ARestrictedEmployeeReachesOnlyTheirCountrysIntegrationSettingsTest extends AdminPagesTestCase
{
    use BuildsCompanyGatewayAccounts;
    use BuildsOdooWorld;
    use BuildsStaffScopeWorld;

    private const KUWAITI_STAFF = 41;

    private const UNRESTRICTED_STAFF = 42;

    private const SAUDI_STAFF = 43;

    /** What belongs to no company and to no country. */
    private const PLATFORM = 'platform';

    private const OWNERS = ['KW', 'SA', self::PLATFORM];

    /** The number each owner's company has in its own Odoo, which is also what its seller numbers end in. */
    private const NUMBERS = ['KW' => 70, 'SA' => 71, self::PLATFORM => 72];

    /** The controllers whose every action is asked here. */
    private const CONTROLLERS = [
        ChannelAccountController::class,
        ChannelAccountOperationsController::class,
        OdooConnectionController::class,
        OdooMappingController::class,
        OdooOutboxController::class,
        OdooReconciliationController::class,
    ];

    /** The tables a request to one of these screens can write. */
    private const TABLES = ['payment_gateway_accounts', 'sales_channel_accounts', 'odoo_account_mappings', 'odoo_posting_queue', 'odoo_reconciliations'];

    /** The four pages of the books. One that names no company is not about the platform's: it opens on the employee's own. */
    private const PAGES_OF_THE_BOOKS = ['OdooConnectionController@index', 'OdooMappingController@index', 'OdooOutboxController@index', 'OdooReconciliationController@index'];

    /** @var array<string, int> the company of each country, by its code */
    private array $companies = [];

    /** @var array<string, array<string, int>> the row each owner has in each place */
    private array $rows = [];

    /** The guards in front of these screens are what this file is about, so only the shell and the licence check are stood down, and the rate limit. */
    protected function middlewareToDisable(): array
    {
        return [
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ThrottleRequests::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The scopes wait for the market of a product, so without its column they would restrict nobody and every refusal here would be missing.
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        $this->runStaffScopeMigration();
        $this->installTheCompanyAndAccountTables();
        $this->buildOdooSchema();
        $this->turnCompanyAccountsOn();
        foreach (glob(database_path('migrations/*channel_taxonom*.php')) as $migration) {
            (require $migration)->up();
        }
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        app(ChannelTaxonomyMap::class)->forget();
        Http::fake();

        DB::table('admin_roles')->insert(['id' => 40, 'name' => 'Integrations', 'module_access' => json_encode(['3rd_party_setup', 'sales_channels', 'operational_costs']), 'status' => 1]);
        foreach ([self::KUWAITI_STAFF, self::UNRESTRICTED_STAFF, self::SAUDI_STAFF] as $id) {
            DB::table('admins')->insert(['id' => $id, 'name' => "Hand {$id}", 'email' => "hand{$id}@example.test", 'admin_role_id' => 40]);
        }
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->giveCountries(adminId: self::SAUDI_STAFF, countries: ['SA']);

        foreach (['KW', 'SA'] as $country) {
            $this->companies[$country] = (int) $this->aCompanyIn($country)->id;
            $this->rows[$country]['gateway'] = (int) $this->anAccountFor(country: $country, secrets: ['secret_key' => "sk-{$country}"], company: $this->companies[$country])->id;
        }
        foreach (self::OWNERS as $owner) {
            $this->rows[$owner] = [...$this->rows[$owner] ?? [], ...$this->channelAccountsOf($owner), ...$this->booksOf($owner)];
        }
    }

    protected function tearDown(): void
    {
        $this->dropTheCompanyAndAccountTables();

        parent::tearDown();
    }

    /* ----------------------------------------------------------------------------- whose settings they reach */

    public function test_every_action_on_another_countrys_or_the_platforms_is_answered_as_if_it_did_not_exist_and_writes_nothing(): void
    {
        $before = $this->everythingStored();
        $answeredOtherwise = [];

        // The Saudi employee is asked too, because the platform's own settings were the Saudi shop's before there was any other: they are not theirs.
        foreach ([[self::KUWAITI_STAFF, 'SA'], [self::KUWAITI_STAFF, self::PLATFORM], [self::SAUDI_STAFF, self::PLATFORM]] as [$adminId, $owner]) {
            foreach ($this->everyActionOn($owner) as $action => $request) {
                $status = $owner === self::PLATFORM && in_array($action, self::PAGES_OF_THE_BOOKS, true) ? 404 : $this->ask($adminId, $request)->getStatusCode();
                if ($status !== 404) {
                    $answeredOtherwise["{$action} for {$owner} as employee {$adminId}"] = $status;
                }
            }
        }

        $this->assertSame([], $answeredOtherwise);
        $this->assertSame($before, $this->everythingStored());
        Http::assertNothingSent();
    }

    public function test_every_action_on_what_belongs_to_their_own_country_is_served(): void
    {
        $this->assertSame([], $this->notServed(self::KUWAITI_STAFF, ['KW']));
    }

    public function test_an_employee_nobody_restricts_is_served_every_action_on_all_of_them(): void
    {
        $this->assertSame([], $this->notServed(self::UNRESTRICTED_STAFF, self::OWNERS));
    }

    /** As it ships: the scopes are off, so the countries an employee was given narrow nothing, and every one of these answers as it did before there were any. */
    public function test_with_the_staff_scopes_off_an_employee_with_a_country_is_served_every_action_on_all_of_them(): void
    {
        config(['gcc.staff.country_scopes' => false]);

        $this->assertSame([], $this->notServed(self::KUWAITI_STAFF, self::OWNERS));
    }

    /** The registries name the actions there are, so what this file asks is every one of them and not the ones somebody thought of. */
    public function test_the_actions_asked_here_are_every_action_of_these_screens(): void
    {
        $expected = array_map(static fn (string $method): string => 'GatewayAccountController@' . $method, array_keys(StaffGatewayRoutes::rulesOf(controller: GatewayAccountController::class)));
        foreach (self::CONTROLLERS as $controller) {
            foreach (array_keys(StaffIntegrationRoutes::rulesOf(controller: $controller)) as $method) {
                $expected[] = class_basename($controller) . '@' . $method;
            }
        }
        // The list of the companies' own accounts and the empty form of a new channel account name no owner, so they are not asked for one.
        $asked = [...array_keys($this->everyActionOn('KW')), 'GatewayAccountController@index', 'ChannelAccountController@create'];
        sort($expected);
        sort($asked);

        $this->assertSame($expected, $asked);
    }

    /* ------------------------------------------------------------------------------- what they change there */

    public function test_an_employee_of_kuwait_changes_kuwaits_gateway_account_and_channel_account(): void
    {
        $asKuwait = fn (string $action, array $fields = []): TestResponse => $this->ask(self::KUWAITI_STAFF, $this->everyActionOn('KW', $fields)[$action]);

        $asKuwait('GatewayAccountController@update', ['label' => 'Kuwait, renamed', 'secrets' => ['secret_key' => 'sk-replaced']]);
        $account = PaymentGatewayAccount::query()->findOrFail($this->rows['KW']['gateway']);
        $this->assertSame(['Kuwait, renamed', 'sk-replaced'], [$account->label, app(GatewayAccountSecrets::class)->read(account: $account, name: 'secret_key')]);

        $asKuwait('ChannelAccountController@update', ['name' => 'Trendyol Kuwait, renamed']);
        $asKuwait('ChannelAccountController@toggle');
        $channel = SalesChannelAccount::query()->findOrFail($this->rows['KW']['channel']);
        $this->assertSame(['Trendyol Kuwait, renamed', true], [$channel->name, $channel->enabled]);
    }

    public function test_an_employee_of_kuwait_changes_the_books_of_kuwaits_company(): void
    {
        $company = $this->companies['KW'];
        $asKuwait = fn (string $action, array $fields = []): TestResponse => $this->ask(self::KUWAITI_STAFF, $this->everyActionOn('KW', $fields)[$action]);

        $asKuwait('OdooConnectionController@settings', ['base_url' => 'https://books-kw.example.test', 'database' => 'renamed']);
        $asKuwait('OdooConnectionController@key', ['api_key' => 'kuwaits-own-api-key']);
        $connection = SalesChannelAccount::query()->findOrFail($this->rows['KW']['connection']);
        $this->assertSame(['renamed', $company], [$connection->setting('database'), $connection->legal_entity_id]);
        $this->assertSame('kuwaits-own-api-key', app(ChannelCredentialStore::class)->get($connection)->secret('api_key'));

        $asKuwait('OdooMappingController@store', ['fact_code' => 'commission', 'odoo_account_id' => 64]);
        $mapping = OdooAccountMapping::query()->withoutGlobalScopes()->where('fact_code', 'commission')->sole();
        $this->assertSame([$company, 70, 64], [$mapping->legal_entity_id, $mapping->odoo_company_id, $mapping->odoo_account_id]);
        $asKuwait('OdooMappingController@approve');
        $this->assertSame(self::KUWAITI_STAFF, (int) $this->stored('odoo_account_mappings', 'mapping')->approved_by);
        $asKuwait('OdooMappingController@destroy');
        $this->assertNull($this->stored('odoo_account_mappings', 'mapping'));

        $asKuwait('OdooOutboxController@found');
        $this->assertSame([OdooPosting::POSTED, self::KUWAITI_STAFF], [$this->stored('odoo_posting_queue', 'posting')->state, (int) $this->stored('odoo_posting_queue', 'posting')->reviewed_by]);

        $asKuwait('OdooReconciliationController@build');
        $built = OdooReconciliation::query()->withoutGlobalScopes()->whereDate('period_start', '2026-10-01')->get();
        $this->assertNotCount(0, $built);
        $this->assertSame([$company], $built->pluck('legal_entity_id')->unique()->values()->all());
    }

    /** What decides whose an account is cannot be typed over: an account handed to a market its employee does not hold would be an account opened there. */
    public function test_an_account_is_not_handed_to_a_country_the_employee_does_not_hold(): void
    {
        $changing = fn (array $settings): TestResponse => $this->ask(self::KUWAITI_STAFF, $this->everyActionOn('KW', ['settings' => $settings])['ChannelAccountController@update']);
        foreach (['another country\'s' => 'SA', 'nobody\'s' => ''] as $whose => $market) {
            $this->assertSame(404, $changing(['storefront_code' => $market] + $this->trendyolSettings('KW'))->getStatusCode(), "an account made {$whose}");
            $this->assertSame('KW', $this->stored('sales_channel_accounts', 'channel')->storefront_country);
        }
        $this->assertServed($changing(array_diff_key($this->trendyolSettings('KW'), ['storefront_code' => null])), 'a form that says nothing of the market leaves the account in its own');
        $this->assertSame('KW', $this->stored('sales_channel_accounts', 'channel')->storefront_country);

        $this->ask(self::KUWAITI_STAFF, $this->everyActionOn('KW', ['company' => $this->companies['SA']])['GatewayAccountController@update']);
        $this->assertSame($this->companies['KW'], (int) $this->stored('payment_gateway_accounts', 'gateway')->legal_entity_id);
    }

    /* ----------------------------------------------------------------------------------- what they are shown */

    public function test_the_lists_hold_only_the_rows_of_their_countries_companies(): void
    {
        $lists = [
            'mapping' => [[], static fn (string $owner): string => "account-of-{$owner}"],
            'outbox' => [[], static fn (string $owner): string => "ref-of-{$owner}"],
            'reconciliation' => [['from' => '2026-11-01', 'to' => '2026-11-30'], static fn (string $owner): string => self::NUMBERS[$owner] . '.111111'],
        ];
        $shown = [];
        foreach ([self::KUWAITI_STAFF, self::SAUDI_STAFF, self::UNRESTRICTED_STAFF] as $adminId) {
            foreach ($lists as $list => [$query, $mark]) {
                $shown[$adminId][$list] = $this->ownersWhoseMarkIsOn($this->page($adminId, "admin.accounting.odoo.{$list}.index", $query), $mark);
            }
        }

        $this->assertSame([
            self::KUWAITI_STAFF => array_fill_keys(array_keys($lists), ['KW']),
            self::SAUDI_STAFF => array_fill_keys(array_keys($lists), ['SA']),
            self::UNRESTRICTED_STAFF => array_fill_keys(array_keys($lists), self::OWNERS),
        ], $shown);

        $this->assertSame(1, $this->waitingRowsCountedFor(self::KUWAITI_STAFF), 'and the figure above the queue counts what the list holds');
        $this->assertSame(3, $this->waitingRowsCountedFor(self::UNRESTRICTED_STAFF));
    }

    public function test_what_waits_for_a_person_and_what_was_said_to_the_channels_are_their_countries(): void
    {
        foreach (self::OWNERS as $owner) {
            DB::table('sales_channel_api_logs')->insert([
                'account_id' => $this->rows[$owner]['channel'], 'channel' => 'trendyol', 'operation' => "call-of-{$owner}", 'correlation_id' => $owner, 'method' => 'GET', 'url' => 'https://channel.example.test/orders',
                'created_at' => now(),
            ]);
        }

        $shown = [];
        foreach ([self::KUWAITI_STAFF, self::UNRESTRICTED_STAFF] as $adminId) {
            $shown[$adminId] = [
                'waiting' => $this->ownersWhoseMarkIsOn($this->page($adminId, 'admin.sales-channels.attention'), static fn (string $owner): string => "ref-of-{$owner}"),
                'calls' => $this->ownersWhoseMarkIsOn($this->page($adminId, 'admin.sales-channels.logs.index'), static fn (string $owner): string => "call-of-{$owner}"),
            ];
        }

        $this->assertSame([
            self::KUWAITI_STAFF => ['waiting' => ['KW'], 'calls' => ['KW']],
            self::UNRESTRICTED_STAFF => ['waiting' => self::OWNERS, 'calls' => self::OWNERS],
        ], $shown);
    }

    /** A link or a bookmark of a page of the books need not name a company. It never opens on the platform's books for somebody they are not theirs. */
    public function test_a_page_that_names_no_company_opens_on_the_employees_own_books(): void
    {
        $mine = $this->page(self::KUWAITI_STAFF, 'admin.accounting.odoo.index');
        $this->assertStringContainsString('https://kw.books.example.test', $mine);
        $this->assertStringNotContainsString('https://platform.books.example.test', $mine);
        $this->assertStringContainsString(e(route('admin.accounting.odoo.mapping.index', ['entity' => $this->companies['KW']])), $mine, 'and its links stay on those books');
        $this->assertStringNotContainsString('Lavkoo SA Trading Co.', $mine, 'no other company is offered');
        $this->assertStringNotContainsString(e(translate('odoo_the_platform_wide_books')), $mine, 'nor are the books of the platform');

        $everybodys = $this->page(self::UNRESTRICTED_STAFF, 'admin.accounting.odoo.index');
        $this->assertStringContainsString('https://platform.books.example.test', $everybodys, 'an employee nobody restricts opens the platform\'s, as before');
        $this->assertStringContainsString('Lavkoo SA Trading Co.', $everybodys);

        SalesChannelAccount::query()->whereKey($this->rows['KW']['connection'])->delete();
        $none = $this->page(self::KUWAITI_STAFF, 'admin.accounting.odoo.index');
        $this->assertStringNotContainsString('books.example.test', $none, 'a company with no connection is shown none, and never the platform\'s in its place');
        $this->ask(self::KUWAITI_STAFF, $this->everyActionOn('KW')['OdooConnectionController@key']);
        $platforms = SalesChannelAccount::query()->withoutGlobalScopes()->findOrFail($this->rows[self::PLATFORM]['connection']);
        $this->assertNull(app(ChannelCredentialStore::class)->get($platforms)->secret('api_key'), 'and a key they save is not stored on it either');
    }

    public function test_an_employee_of_two_countries_reaches_both_and_nothing_of_the_platforms(): void
    {
        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['SA']);

        $this->assertSame([], $this->notServed(self::KUWAITI_STAFF, ['KW', 'SA']));
        $this->assertSame(404, $this->ask(self::KUWAITI_STAFF, $this->everyActionOn(self::PLATFORM)['OdooConnectionController@key'])->getStatusCode());
        $this->assertSame(404, $this->ask(self::KUWAITI_STAFF, $this->everyActionOn(self::PLATFORM)['ChannelAccountController@show'])->getStatusCode());

        SalesChannelAccount::query()->whereKey($this->rows['KW']['connection'])->delete();
        $kuwaits = $this->page(self::KUWAITI_STAFF, 'admin.accounting.odoo.index', ['entity' => $this->companies['KW']]);
        $this->assertStringNotContainsString('books.example.test', $kuwaits, 'a company with no connection is not shown another of theirs in its place');
    }

    /** One company means one set of books, everybody's: while there is no registry of companies nobody with a country is served any of these screens. */
    public function test_while_companies_are_off_no_employee_with_a_country_is_served_the_one_set_of_books(): void
    {
        config(['gcc.storefronts.legal_entities.enabled' => false]);
        $this->forgetWhatWasRemembered();

        foreach (self::PAGES_OF_THE_BOOKS as $page) {
            $this->assertSame(404, $this->ask(self::KUWAITI_STAFF, $this->everyActionOn(self::PLATFORM)[$page])->getStatusCode(), $page);
            $this->assertServed($this->ask(self::UNRESTRICTED_STAFF, $this->everyActionOn(self::PLATFORM)[$page]), $page);
        }
    }

    /**
     * The PROVIDER HUB, the fourth word of the criterion. A carrier or a supplier has an account of each country beside the platform-wide one, and a
     * page of it is judged by the one its address names. Every action of the hub is driven for every account and employee, with the accounts open, in
     * {@see \Tests\Feature\Fulfillment\ACountrysAccountOnThePanelTest}; held here is that no action of it is judged by anything else.
     */
    public function test_every_action_of_the_provider_hub_is_judged_by_the_account_it_names(): void
    {
        foreach (StaffIntegrationRoutes::rulesOf(controller: IntegrationCenterController::class) as $action => $rule) {
            $this->assertSame([$action === 'index' ? 'carrier_accounts' : 'carrier_account'], $rule, $action);
        }

        // No country has an account of a carrier in this world, so there is nothing to show to somebody of one country.
        $this->ask(self::KUWAITI_STAFF, ['GET', route('admin.fulfillment-providers.index'), []])->assertNotFound();
        $this->assertServed($this->ask(self::UNRESTRICTED_STAFF, ['GET', route('admin.fulfillment-providers.index'), []]), 'the provider hub');
    }

    /* --------------------------------------------------------------------------------------- every action */

    /**
     * Every action of these screens that names an account, a company or a row, asked for what this owner has. `platform` is asked by naming no company,
     * and has no gateway account: the accounts of that table are countries', and the platform's own settings are another page.
     *
     * @param array<string, mixed> $fields what this request sends instead of what is written here
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}> the verb, the address and the fields, by controller and action
     */
    private function everyActionOn(string $owner, array $fields = []): array
    {
        $rows = $this->rows[$owner];
        $books = isset($this->companies[$owner]) ? ['entity' => $this->companies[$owner]] : [];
        $channel = fn (string $action, array $with = []): string => route('admin.sales-channels.accounts.' . $action, ['account' => $rows['channel']] + $with);
        $odoo = fn (string $action, array $with = []): string => route('admin.accounting.odoo.' . $action, $with);

        $gateway = isset($rows['gateway']) ? [
            'GatewayAccountController@store' => ['POST', route('admin.third-party.payment-method.accounts.store'), ['country' => $owner, 'gateway' => self::PAYMOB, 'environment' => 'live']],
            'GatewayAccountController@update' => ['PUT', route('admin.third-party.payment-method.accounts.update', $rows['gateway']), ['label' => 'Renamed']],
            'GatewayAccountController@updateStatus' => ['PUT', route('admin.third-party.payment-method.accounts.status', $rows['gateway']), ['status' => 0]],
            'GatewayAccountController@updateAgreement' => ['PUT', route('admin.third-party.payment-method.accounts.agreement', $rows['gateway']), ['status' => 0, 'currency' => 'USD']],
        ] : [];

        $actions = $gateway + [
            'ChannelAccountController@store' => ['POST', route('admin.sales-channels.accounts.store'), $this->trendyolForm($owner, sellerId: '9' . self::NUMBERS[$owner])],
            'ChannelAccountController@show' => ['GET', $channel('show'), []],
            'ChannelAccountController@update' => ['POST', $channel('update'), $this->trendyolForm($owner, sellerId: '1' . self::NUMBERS[$owner])],
            'ChannelAccountController@toggle' => ['POST', $channel('toggle', ['action' => 'enable']), []],
            'ChannelAccountController@capability' => ['POST', $channel('capability', ['capability' => 'connection_test', 'action' => 'enable']), []],
            'ChannelAccountController@approval' => ['POST', $channel('approval', ['scope' => 'webhook_management', 'action' => 'revoke']), []],
            'ChannelAccountController@writes' => ['POST', $channel('writes'), ['allowed' => 0]],
            'ChannelAccountController@dryRun' => ['POST', $channel('dry-run'), ['dry_run' => 1]],

            'ChannelAccountOperationsController@test' => ['POST', $channel('test'), []],
            'ChannelAccountOperationsController@sync' => ['POST', $channel('sync', ['resource' => 'orders']), []],
            'ChannelAccountOperationsController@publish' => ['POST', $channel('publish', ['kind' => 'stock']), []],
            'ChannelAccountOperationsController@webhook' => ['POST', $channel('webhook'), []],
            'ChannelAccountOperationsController@listWebhooks' => ['POST', $channel('webhook.list'), []],
            'ChannelAccountOperationsController@lookup' => ['POST', $channel('lookup', ['kind' => 'carrier-codes']), []],
            'ChannelAccountOperationsController@productTypes' => ['POST', $channel('product-types'), []],
            // Answered by its own form for a field left out: a whole one signs in to noon first, which is not what is asked here.
            'ChannelAccountOperationsController@addGroupMembers' => ['POST', route('admin.sales-channels.accounts.product-group.members', ['account' => $rows['noon']]), ['group_ref' => 'g']],

            'OdooConnectionController@index' => ['GET', $odoo('index', $books), []],
            'OdooConnectionController@settings' => ['POST', $odoo('settings'), ['base_url' => 'https://' . strtolower($owner) . '.books.example.test', 'legal_entity_id' => $this->companies[$owner] ?? null]],
            'OdooConnectionController@key' => ['POST', $odoo('key', $books), ['api_key' => 'an-api-key-of-somebody']],
            'OdooConnectionController@test' => ['POST', $odoo('test', $books), []],

            'OdooMappingController@index' => ['GET', $odoo('mapping.index', $books), []],
            'OdooMappingController@read' => ['POST', $odoo('mapping.read', $books), []],
            'OdooMappingController@store' => ['POST', $odoo('mapping.store', $books), ['fact_kind' => 'cost_component', 'fact_code' => 'shipping', 'odoo_account_id' => 41, 'odoo_journal_id' => 7]],
            'OdooMappingController@approve' => ['POST', $odoo('mapping.approve', ['mapping' => $rows['mapping']]), []],
            'OdooMappingController@unapprove' => ['POST', $odoo('mapping.unapprove', ['mapping' => $rows['mapping']]), []],
            'OdooMappingController@destroy' => ['DELETE', $odoo('mapping.destroy', ['mapping' => $rows['mapping']]), []],

            'OdooOutboxController@index' => ['GET', $odoo('outbox.index', $books), []],
            'OdooOutboxController@drain' => ['POST', $odoo('outbox.drain', $books), []],
            'OdooOutboxController@found' => ['POST', $odoo('outbox.found', ['row' => $rows['posting']]), ['odoo_move_id' => 9, 'reason' => 'looked for it']],
            'OdooOutboxController@closed' => ['POST', $odoo('outbox.closed', ['row' => $rows['posting']]), ['reason' => 'looked for it']],

            'OdooReconciliationController@index' => ['GET', $odoo('reconciliation.index', $books), []],
            'OdooReconciliationController@build' => ['POST', $odoo('reconciliation.build', $books), ['from' => '2026-10-01', 'to' => '2026-10-31', 'currency' => 'SAR']],
        ];

        return array_map(static fn (array $request): array => [$request[0], $request[1], $fields + $request[2]], $actions);
    }

    /** @param array{0: string, 1: string, 2: array<string, mixed>} $request */
    private function ask(int $adminId, array $request): TestResponse
    {
        $this->forgetWhatWasRemembered();
        $this->forgetToasts();
        [$verb, $address, $fields] = $request;

        return $this->signInAsStaff(adminId: $adminId)->call($verb, $address, $fields);
    }

    /** @param array<string, mixed> $query */
    private function page(int $adminId, string $route, array $query = []): string
    {
        $response = $this->ask($adminId, ['GET', route($route, $query), []]);
        $this->assertServed($response, $route);

        return (string) $response->getContent();
    }

    private function assertServed(TestResponse $response, string $what): void
    {
        $this->assertNull($this->whyNotServed($response), $what);
    }

    /**
     * @param list<string> $owners
     *
     * @return array<string, string> every action on what these owners have that did not reach its controller, with what was answered instead
     */
    private function notServed(int $adminId, array $owners): array
    {
        $refused = [];
        foreach ($owners as $owner) {
            foreach ($this->everyActionOn($owner) as $action => $request) {
                $refused["{$action} for {$owner}"] = $this->whyNotServed($this->ask($adminId, $request));
            }
        }

        return array_filter($refused, static fn (?string $why): bool => $why !== null);
    }

    /** Null for an answer of the controller itself. A refused permission is a redirect too, and leads to the dashboard. */
    private function whyNotServed(TestResponse $response): ?string
    {
        return match (true) {
            !in_array($response->getStatusCode(), [200, 302], true) => $response->getStatusCode() . ' ' . $response->exception?->getMessage(),
            $response->headers->get('Location') === route('admin.dashboard.index') => 'refused for want of the permission',
            default => null,
        };
    }

    /**
     * @param callable(string): string $mark what a row of this owner prints that no other row does
     *
     * @return list<string>
     */
    private function ownersWhoseMarkIsOn(string $page, callable $mark): array
    {
        return array_values(array_filter(self::OWNERS, static fn (string $owner): bool => str_contains($page, $mark($owner))));
    }

    /** The figure the queue's page puts above the rows waiting for a person. */
    private function waitingRowsCountedFor(int $adminId): int
    {
        return (int) $this->ask($adminId, ['GET', route('admin.accounting.odoo.outbox.index'), []])->viewData('counts')[OdooPosting::NEEDS_REVIEW];
    }

    /* -------------------------------------------------------------------------------------------- the world */

    /** @return array{channel: int, noon: int} */
    private function channelAccountsOf(string $owner): array
    {
        $market = $owner === self::PLATFORM ? '' : $owner;
        $trendyol = app(ChannelAccountService::class)->create(
            ['channel' => 'trendyol', 'name' => "Trendyol {$owner}", 'external_account_id' => '1' . self::NUMBERS[$owner], 'currency' => 'SAR', 'settings' => ['storefront_code' => $market, 'integration_name' => 'PharmacyHub', 'carrier_codes' => []]],
            ['api_key' => 'key-abc-123', 'api_secret' => 'secret-xyz-789'],
            adminId: 1,
        );
        $noon = SalesChannelAccount::create(['channel' => 'noon', 'name' => "noon {$owner}", 'external_account_id' => "partner-{$owner}", 'settings' => ['country_code' => strtolower($market)]]);

        return ['channel' => (int) $trendyol->id, 'noon' => (int) $noon->id];
    }

    /** @return array{connection: int, mapping: int, posting: int} */
    private function booksOf(string $owner): array
    {
        $company = $this->companies[$owner] ?? null;
        $odooNumber = self::NUMBERS[$owner];
        $connection = SalesChannelAccount::create([
            'channel' => 'odoo',
            'name' => "Odoo {$owner}",
            'accounting_destination' => 'odoo',
            'capabilities' => ['connection_test', 'financial_reconciliation'],
            'settings' => ['base_url' => 'https://' . strtolower($owner) . '.books.example.test', 'company_id' => $odooNumber],
        ]);
        $connection->forceFill(['legal_entity_id' => $company])->save();
        $mapping = OdooAccountMapping::create([
            'legal_entity_id' => $company ?? 0, 'odoo_company_id' => $odooNumber, 'fact_kind' => OdooAccountMapping::KIND_COUNTERPART, 'fact_code' => OdooAccountMapping::CODE_DEFAULT,
            'odoo_account_id' => 52, 'odoo_account_code' => "account-of-{$owner}", 'odoo_journal_id' => 7,
        ]);
        $posting = OdooPosting::create([
            'legal_entity_id' => $company, 'odoo_company_id' => $odooNumber, 'source_type' => 'operational_cost_entry', 'source_id' => $odooNumber, 'source_version' => 'v1',
            'odoo_ref' => "ref-of-{$owner}", 'state' => OdooPosting::NEEDS_REVIEW, 'needs_review_since' => now(),
        ]);
        OdooReconciliation::create([
            'legal_entity_id' => $company ?? 0, 'odoo_company_id' => $odooNumber, 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'currency' => 'SAR',
            'fact_kind' => 'shipping', 'source_amount' => "{$odooNumber}.111111", 'ledger_amount' => "{$odooNumber}.111111",
        ]);

        return ['connection' => (int) $connection->id, 'mapping' => (int) $mapping->id, 'posting' => (int) $posting->id];
    }

    /** @return array<string, mixed> */
    private function trendyolForm(string $owner, string $sellerId): array
    {
        return [
            'channel' => 'trendyol', 'name' => "Trendyol {$owner}", 'environment' => 'production', 'seller_id' => 0, 'external_account_id' => $sellerId, 'currency' => 'SAR',
            'settings' => $this->trendyolSettings($owner),
            'secrets' => ['api_key' => 'key-new-123', 'api_secret' => 'secret-new-789'],
        ];
    }

    /** @return array<string, mixed> */
    private function trendyolSettings(string $owner): array
    {
        return [
            'storefront_code' => $owner === self::PLATFORM ? '' : $owner, 'integration_name' => 'PharmacyHub', 'accept_language' => 'ar', 'torod_reference_field' => 'order_number',
            'auto_link_exact_barcode' => 0, 'prices_include_tax' => 1, 'route_cod_orders' => 0, 'carrier_codes' => '',
        ];
    }

    private function stored(string $table, string $row): ?object
    {
        return DB::table($table)->where('id', $this->rows['KW'][$row])->first();
    }

    /** @return array<string, list<array<string, mixed>>> every row a request to these screens could have written, as it is stored */
    private function everythingStored(): array
    {
        return collect(self::TABLES)
            ->mapWithKeys(static fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all()])
            ->all();
    }
}
