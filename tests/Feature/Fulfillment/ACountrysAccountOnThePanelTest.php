<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Http\Controllers\Admin\Fulfillment\IntegrationCenterController;
use App\Http\Controllers\Admin\Fulfillment\LiveVerificationController;
use App\Http\Controllers\Admin\Fulfillment\M5aznProductsController;
use App\Http\Controllers\Admin\Fulfillment\TorodMatchingController;
use App\Models\ProviderCatalogItem;
use App\Models\ProviderProductMapping;
use App\Services\Approvals\GuardedAction;
use App\Services\Approvals\PanelChange;
use App\Services\Fulfillment\AccountOfThePage;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsStaffScopeWorld;

/**
 * The provider half of g:342: "A restricted employee reaches only the gateway, channel, provider and Odoo settings of their countries or
 * companies."
 *
 * An account of a carrier is one country's company's, or it is the platform-wide one that serves every country without its own. Whoever works
 * with every market chooses between all of them. Somebody who works with Kuwait opens, changes, tests and syncs Kuwait's, and is answered
 * about any other as about a page that is not there.
 *
 * Three employees of one role: one works with every market, one with Kuwait, one with Saudi Arabia.
 */
class ACountrysAccountOnThePanelTest extends CourierShipmentsTestCase
{
    use BuildsStaffScopeWorld;

    private const EVERY_MARKET = 41;

    private const KUWAITI = 42;

    private const SAUDI = 43;

    private const PLATFORM_WIDE = ProviderConnectionManager::PLATFORM_WIDE;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheKuwaitiShop();
        $this->runStaffScopeMigration();
        foreach ([self::EVERY_MARKET => [], self::KUWAITI => ['KW'], self::SAUDI => ['SA']] as $employee => $countries) {
            DB::table('admins')->insert(['id' => $employee, 'name' => "Employee {$employee}", 'email' => "{$employee}@example.test", 'admin_role_id' => 3]);
            $this->giveCountries(adminId: $employee, countries: $countries);
        }
        $this->switchStaffScopesOn();
    }

    public function test_the_first_save_opens_an_account_that_is_off_rehearsing_and_holds_only_the_keys_typed_for_it(): void
    {
        $shared = $this->rowOf(ProviderCode::M5azn, self::PLATFORM_WIDE);
        $page = route('admin.fulfillment-providers.show', ['provider' => 'm5azn', 'account' => 'KW']);
        $this->signInAsStaff(self::KUWAITI);
        $this->get($page)->assertOk()->assertSee(translate('provider_account_not_opened_yet_help'));

        $opening = $this->during(fn () => $this->save('m5azn', 'KW', [
            'enabled' => 1, 'dispatch_enabled' => 1, 'auto_dispatch' => 1, 'dry_run' => 0, 'base_url' => 'https://m5azn.ae',
            'settlement_currencies' => ['KWD'], 'email' => self::KUWAITI_SECRETS['m5azn_email'],
        ])->assertRedirect($page));

        $this->assertSame([], $opening['requests'], 'and the carrier hears nothing of it');
        $opened = $this->accountOf(ProviderCode::M5azn, 'KW');
        $this->assertSame([false, false, false, true], [$opened->enabled, $opened->bool('dispatch_enabled'), $opened->bool('auto_dispatch'), $opened->bool('dry_run')]);
        $this->assertSame(['https://m5azn.ae', ['KWD']], [$opened->baseUrl, $opened->get('settlement_currencies')]);
        $this->assertSame(['email'], array_keys(array_filter($opened->toDisplayArray()['secrets_configured'])), 'no key of another account came with it');
        $this->assertEquals($shared, $this->rowOf(ProviderCode::M5azn, self::PLATFORM_WIDE), 'and the account beside it is what it was');

        $line = DB::table('audit_logs')->where('action', 'integration.provider_settings_updated')->latest('id')->first();
        $this->assertSame([self::KUWAITI, 'KW', 'KW', ['email']], [
            (int) $line->actor_id, $line->storefront_country, json_decode($line->context, true)['country'], json_decode($line->context, true)['secrets_changed'],
        ]);
        $this->assertStringNotContainsString(self::KUWAITI_SECRETS['m5azn_email'], json_encode($line));

        $this->save('m5azn', 'KW', ['enabled' => 1, 'dispatch_enabled' => 1, 'dry_run' => 1])->assertRedirect($page);
        $this->assertTrue($this->accountOf(ProviderCode::M5azn, 'KW')->enabled, 'it is switched on by a second save, once somebody has seen what was stored');
    }

    /** G-14: who may agree to new keys is asked of the country the account is for, and the platform-wide one's belong to no market. */
    public function test_a_change_of_an_accounts_keys_names_the_country_whose_people_may_agree_to_it(): void
    {
        foreach (['KW' => 'KW', ProviderConnectionManager::PLATFORM_WIDE => null] as $account => $country) {
            $request = Request::create(route('admin.fulfillment-providers.update', array_filter(['provider' => 'm5azn', AccountOfThePage::FIELD => $account])), 'POST', ['enabled' => 1, 'password' => 'typed-in-the-form']);
            $request->setRouteResolver(static fn (): RoutingRoute => Route::getRoutes()->match($request));

            $change = app(PanelChange::class)->of(request: $request, action: GuardedAction::CredentialChange);

            $this->assertSame($country, $change->country);
            $this->assertStringNotContainsString('typed-in-the-form', (string) json_encode($change->facts));
            $this->assertSame($country, $change->facts['shown'][AccountOfThePage::FIELD] ?? null, 'the approver reads whose account it is');
        }
    }

    /**
     * An account is opened by the first save of its form, which is what opens it switched off and rehearsing. Every other thing the page can write is
     * written on an account that is open: written before, it would open one itself, and the save would find an account already there.
     */
    public function test_nothing_but_the_first_save_opens_an_account(): void
    {
        foreach (['SA', 'KW'] as $country) {
            $this->assertNothingOpens($country);
        }
        $this->orderOf('SA', ProviderCode::TorodPoint, 6901);
        $this->sweep();
        $shipment = $this->shipmentOf(6901, ProviderCode::TorodPoint);
        $this->assertEquals([FulfillmentStatus::Submitted, self::PLATFORM_WIDE], [$shipment->status, $shipment->fulfillment_account_country], 'the shared account serves the Kingdom as before');

        $this->save('torod-point', 'SA', ['enabled' => 1, 'dispatch_enabled' => 1, 'auto_dispatch' => 1, 'dry_run' => 0, 'base_url' => 'https://' . self::SAUDI_WAREHOUSE_HOST . '/api'])->assertRedirect();
        $opened = $this->accountOf(ProviderCode::TorodPoint, 'SA');
        $this->assertSame([false, false, false, true], [$opened->enabled, $opened->bool('dispatch_enabled'), $opened->bool('auto_dispatch'), $opened->bool('dry_run')]);
        foreach ($this->whatOnlyAnOpenAccountIsWritten('SA') as $written => $write) {
            $this->get(route('admin.fulfillment-providers.show', ['provider' => 'torod-point', 'account' => 'SA']))->assertSee($this->addressOf($written, 'SA'));
            $write()->assertRedirect();
            $this->assertNotSame(translate('provider_account_not_opened_yet_help'), $this->lastThingSaid(), $written);
        }
        $this->assertTrue($this->accountOf(ProviderCode::TorodPoint, 'SA')->hasSecret('webhook_secret'), 'and an open one is written as it always was');
    }

    private function assertNothingOpens(string $country): void
    {
        $stored = DB::table('integration_settings')->orderBy('id')->get()->all();
        $page = $this->get(route('admin.fulfillment-providers.show', ['provider' => 'torod-point', 'account' => $country]))->assertOk()->assertDontSee(translate('invoice_round_trip_help'));
        foreach ($this->whatOnlyAnOpenAccountIsWritten($country) as $written => $write) {
            $page->assertDontSee($this->addressOf($written, $country));
            $write()->assertRedirect()->assertSessionMissing('webhook_secret_once');
            $this->assertSame(translate('provider_account_not_opened_yet_help'), $this->lastThingSaid(), "{$written} for {$country}");
            $this->assertEquals($stored, DB::table('integration_settings')->orderBy('id')->get()->all(), "{$written} for {$country} is not kept");
        }
    }

    private function lastThingSaid(): ?string
    {
        return collect(session('laravel-toaster-magic::messages'))->last()['message'] ?? null;
    }

    /** @return array<string, callable(): TestResponse> by the route each is posted to, in an order in which an open account takes them all */
    private function whatOnlyAnOpenAccountIsWritten(string $country): array
    {
        $statement = ['confirm' => 1, 'evidence' => 'The provider wrote that the invoice number comes back (test fixture).', 'invoice_path' => 'invoiceNumber'];

        return [
            'rotate-secret' => fn (): TestResponse => $this->post($this->addressOf('rotate-secret', $country)),
            'field-map.save' => fn (): TestResponse => $this->post($this->addressOf('field-map.save', $country), ['paths' => ['invoice_number' => 'invoiceNumber', 'reference' => 'barcode', 'status' => 'status']]),
            'torod.invoice-round-trip.confirm' => fn (): TestResponse => $this->post($this->addressOf('torod.invoice-round-trip.confirm', $country), $statement),
            'torod.invoice-round-trip.withdraw' => fn (): TestResponse => $this->post($this->addressOf('torod.invoice-round-trip.withdraw', $country)),
        ];
    }

    private function addressOf(string $route, string $country): string
    {
        $about = match ($route) {
            'rotate-secret' => ['provider' => 'torod-point'],
            'field-map.save' => ['provider' => 'torod-point', 'capability' => 'orders'],
            default => [],
        };

        return route("admin.fulfillment-providers.{$route}", $about + $this->named($country));
    }

    /**
     * Every door of an account's settings, for every employee and every account. A refused one changes nothing and asks the carrier nothing. An
     * account that is not open yet is reached like any other, and says 409 to somebody who asks it for a sample.
     */
    public function test_everybody_reaches_the_accounts_of_their_own_countries_and_no_other(): void
    {
        $this->openTheKuwaitiAccounts();

        foreach ([
            self::KUWAITI => [self::PLATFORM_WIDE => false, 'KW' => true, 'SA' => false, 'BH' => false],
            self::SAUDI => [self::PLATFORM_WIDE => false, 'KW' => false, 'SA' => true],
            self::EVERY_MARKET => [self::PLATFORM_WIDE => true, 'KW' => true, 'SA' => true, 'FR' => false],
        ] as $employee => $accounts) {
            $this->signInAsStaff($employee);
            foreach ($accounts as $country => $theirs) {
                $stored = DB::table('integration_settings')->orderBy('id')->get()->all();
                $doors = $this->theDoorsOf($country) + ($theirs || $employee === self::EVERY_MARKET ? [] : $this->everyRouteOfItsScreens($country));
                $knocking = $this->during(function () use ($employee, $country, $theirs, $doors): void {
                    foreach ($doors as $door => $knock) {
                        $this->travel(2)->minutes();
                        $status = $knock()->getStatusCode();
                        $this->assertContains($status, $theirs ? [200, 302, 409] : [404], "employee {$employee} at the account of '{$country}': {$door} answered {$status}");
                    }
                });

                if (!$theirs) {
                    $this->assertSame([], $knocking['requests']);
                    $this->assertEquals($stored, DB::table('integration_settings')->orderBy('id')->get()->all());
                }
            }
        }
    }

    /**
     * What an account supplies becomes a product of its country, so its lists are its country's. The platform-wide one's hold the products of every
     * country without an account of its own, so they are nobody's who works with some countries only.
     */
    public function test_the_lists_of_an_account_are_its_countrys(): void
    {
        $this->openTheKuwaitiAccounts();
        $offered = [self::KUWAITI => ['KW'], self::SAUDI => ['SA'], self::EVERY_MARKET => [self::PLATFORM_WIDE, ...StorefrontResolver::fromConfig()->configuredCountries()]];

        foreach ([
            self::KUWAITI => [self::PLATFORM_WIDE => false, 'KW' => true],
            self::SAUDI => [self::PLATFORM_WIDE => false, 'KW' => false, 'SA' => true],
            self::EVERY_MARKET => [self::PLATFORM_WIDE => true, 'KW' => true],
        ] as $employee => $accounts) {
            $this->signInAsStaff($employee);
            foreach ($accounts as $country => $theirs) {
                foreach (['admin.fulfillment-providers.m5azn.products', 'admin.fulfillment-providers.torod.matching'] as $page) {
                    $shown = $this->get(route($page, $this->named($country)))->assertStatus($theirs ? 200 : 404);
                    if ($theirs) {
                        $this->assertSame($offered[$employee], array_map(static fn (AccountOfThePage $choice): string => $choice->country, $shown->viewData('accountChoices')));
                    }
                }
            }
        }
    }

    /** Kuwait's product is matched in the shared list, as it is while Kuwait has no account of its own. It is no business of whoever works with Saudi Arabia. */
    public function test_the_shared_lists_show_and_change_no_product_of_another_country_for_somebody_restricted(): void
    {
        $figures = ['external_id' => '77', 'external_sku' => 'KW77', 'provider_stock' => 50, 'provider_stock_synced_at' => now()];
        $match = $this->mappedProduct(ProviderCode::TorodPoint, 32, product: ['storefront_country' => 'KW', 'name' => 'Zinc of Kuwait'], mapping: $figures);
        $stored = ProviderProductMapping::orderBy('id')->get()->toArray();
        $at = static fn (string $route, array $parameters = []): string => route("admin.fulfillment-providers.torod.{$route}", $parameters);

        $this->signInAsStaff(self::EVERY_MARKET)->get($at('matching'))->assertOk()->assertSee('Zinc of Kuwait');
        $this->signInAsStaff(self::SAUDI);
        foreach ([[], ['account' => 'KW']] as $account) {
            $this->get($at('matching', $account))->assertNotFound();
            $this->get($at('products.search', ['q' => 'Zinc'] + $account))->assertNotFound();
            $this->post($at('stock', $account), ['mapping_id' => $match->id, 'quantity' => 4321])->assertNotFound();
            $this->post($at('retire', ['mapping' => $match->id] + $account))->assertNotFound();
        }
        $this->get($at('matching', ['account' => 'SA']))->assertOk()->assertDontSee('Zinc of Kuwait');
        $this->assertSame([], $this->get($at('products.search', ['q' => 'Zinc', 'account' => 'SA']))->assertOk()->json());

        $this->assertSame($stored, ProviderProductMapping::orderBy('id')->get()->toArray());
    }

    public function test_the_hub_lists_the_accounts_a_person_may_open_and_the_platforms_own_health_to_nobody_restricted(): void
    {
        $this->openTheKuwaitiAccounts();

        $everyMarket = $this->theHubOf(self::EVERY_MARKET);
        $this->assertSame(['m5azn', 'm5azn KW', 'torod_point', 'torod_point KW'], $everyMarket['listed']);
        $this->assertNotNull($everyMarket['checks']);

        $kuwaiti = $this->theHubOf(self::KUWAITI);
        $this->assertSame(['m5azn KW', 'torod_point KW'], $kuwaiti['listed']);
        $this->assertNull($kuwaiti['checks']);
        $this->assertStringContainsString('https://m5azn.ae', $kuwaiti['page']);
        foreach (['https://' . self::SAUDI_SELLER_HOST, self::SAUDI_WAREHOUSE_HOST, route('admin.fulfillment-providers.logs')] as $anothers) {
            $this->assertStringNotContainsString($anothers, $kuwaiti['page']);
        }

        $this->assertSame(['m5azn SA', 'torod_point SA'], $this->theHubOf(self::SAUDI)['listed'], 'their own country\'s, opened or not, because this list is the way to the page that opens it');
    }

    public function test_no_page_of_an_account_shows_a_secret_or_anything_of_another_account(): void
    {
        $this->openTheKuwaitiAccounts();
        $this->signInAsStaff(self::KUWAITI);

        foreach (['m5azn', 'torod-point'] as $carrier) {
            $shown = $this->get(route('admin.fulfillment-providers.show', ['provider' => $carrier, 'account' => 'KW']))->assertOk()->getContent();
            foreach ([...array_values(self::KUWAITI_SECRETS), ...array_values(self::SECRETS), 'https://' . self::SAUDI_SELLER_HOST, 'https://' . self::SAUDI_WAREHOUSE_HOST, 'value="714"'] as $kept) {
                $this->assertStringNotContainsString($kept, $shown, "the page of Kuwait's {$carrier} account");
            }
            $this->assertStringContainsString(ProviderCode::fromSlug($carrier)->label() . ' · ', $shown, 'the page says whose account it is');
        }
    }

    /** Both accounts list an item under the same number, so a page that looked a row up by anything less than its own account would find the other's. */
    public function test_a_row_of_another_account_is_not_on_the_page(): void
    {
        $this->openTheKuwaitiAccounts();
        $this->artisan('fulfillment:sync', ['--only' => 'products'])->assertSuccessful();
        $saudi = ProviderCatalogItem::where('country', self::PLATFORM_WIDE)->pluck('id', 'provider');
        $theirs = ProviderCatalogItem::where('country', 'KW')->pluck('id', 'provider');
        $this->assertSame([2, 2], [$saudi->count(), $theirs->count()], 'the same two numbers, listed by each account');
        $mapping = ProviderProductMapping::where('provider', 'torod_point')->where('country', self::PLATFORM_WIDE)->firstOrFail();
        $before = ProviderProductMapping::orderBy('id')->get()->toArray();

        $this->signInAsStaff(self::KUWAITI);
        $this->post(route('admin.fulfillment-providers.m5azn.import', ['item' => $saudi['m5azn'], 'account' => 'KW']))->assertNotFound();
        $this->post(route('admin.fulfillment-providers.torod.approve', ['account' => 'KW']), [
            'catalog_item_id' => $saudi['torod_point'], 'product_id' => self::KUWAITI_PRODUCTS['torod_point'],
        ])->assertNotFound();
        $this->post(route('admin.fulfillment-providers.torod.retire', ['mapping' => $mapping->id, 'account' => 'KW']))->assertNotFound();
        $this->post(route('admin.fulfillment-providers.torod.stock', ['account' => 'KW']), ['mapping_id' => $mapping->id, 'quantity' => 5])->assertNotFound();
        $this->assertSame($before, ProviderProductMapping::orderBy('id')->get()->toArray());

        $own = ProviderProductMapping::where('provider', 'torod_point')->where('country', 'KW')->firstOrFail();
        DB::table('products')->where('id', $own->product_id)->update(['fulfillment_provider' => null]);
        $this->post(route('admin.fulfillment-providers.torod.retire', ['mapping' => $own->id, 'account' => 'KW']))->assertRedirect();
        $this->assertNotSame(MappingStatus::Approved, $own->refresh()->status, 'their own is theirs to change');
    }

    /** One account per carrier and no markets, which is how the platform ships: the pages are the ones there were, and nothing on them asks whose. */
    public function test_without_markets_there_is_one_account_and_nothing_to_choose(): void
    {
        config(['gcc.storefronts.enabled' => false]);

        $hub = $this->theHubOf(self::EVERY_MARKET);
        $this->assertSame(['m5azn', 'torod_point'], $hub['listed']);
        $page = $this->get(route('admin.fulfillment-providers.show', ['provider' => 'm5azn']))->assertOk();
        $this->assertSame(ProviderCode::M5azn->label(), $page->viewData('card')['label']);
        $page->assertDontSee(AccountOfThePage::FIELD . '=', escape: false)->assertDontSee(translate('all_markets_platform_default'))->assertDontSee(translate('currencies_this_account_settles_in'));
        $this->get(route('admin.fulfillment-providers.show', ['provider' => 'm5azn', 'account' => 'KW']))->assertNotFound();

        foreach ([self::KUWAITI, self::SAUDI] as $employee) {
            $this->signInAsStaff($employee);
            $this->get(route('admin.fulfillment-providers.index'))->assertNotFound();
            $this->get(route('admin.fulfillment-providers.show', ['provider' => 'm5azn']))->assertNotFound();
        }
    }

    /** @return array<string, callable(): TestResponse> each way into the settings of one country's account, or of the platform-wide one */
    private function theDoorsOf(string $country): array
    {
        $at = fn (string $route, array $parameters): string => route("admin.fulfillment-providers.{$route}", $parameters + $this->named($country));

        return [
            'its page' => fn (): TestResponse => $this->get($at('show', ['provider' => 'torod-point'])),
            'a save' => fn (): TestResponse => $this->save('m5azn', $country, ['platform_name' => 'Changed']),
            'a new webhook secret' => fn (): TestResponse => $this->post($at('rotate-secret', ['provider' => 'torod-point'])),
            'a connection test' => fn (): TestResponse => $this->post($at('test', ['provider' => 'torod-point'])),
            'a sync' => fn (): TestResponse => $this->post($at('sync', ['provider' => 'torod-point', 'task' => 'products'])),
            'a sample' => fn (): TestResponse => $this->post($at('field-map.sample', ['provider' => 'torod-point', 'capability' => 'products'])),
            'a field map' => fn (): TestResponse => $this->post($at('field-map.save', ['provider' => 'torod-point', 'capability' => 'products']), ['paths' => ['id' => 'id']]),
            'a verification' => fn (): TestResponse => $this->post($at('verification.run', ['provider' => 'm5azn'])),
        ];
    }

    /**
     * Every route of the screens that work on one account, so one that is added later is knocked at too.
     *
     * @return array<string, callable(): TestResponse>
     */
    private function everyRouteOfItsScreens(string $country): array
    {
        $screens = [IntegrationCenterController::class, LiveVerificationController::class, M5aznProductsController::class, TorodMatchingController::class];
        $values = ['provider' => 'torod-point', 'task' => 'products', 'capability' => 'products', 'run' => 'none', 'item' => 1, 'mapping' => 1];
        $routes = collect(Route::getRoutes()->getRoutes())->filter(static fn (RegisteredRoute $route): bool => in_array($route->getControllerClass(), $screens, true)
            && $route->getName() !== 'admin.fulfillment-providers.index');
        $this->assertGreaterThan(10, $routes->count());

        return $routes->mapWithKeys(fn (RegisteredRoute $route): array => [$route->getName() => fn (): TestResponse => $this->call(
            $route->methods()[0], route($route->getName(), array_intersect_key($values, array_flip($route->parameterNames())) + $this->named($country)),
        )])->all();
    }

    private function save(string $carrier, string $country, array $form): TestResponse
    {
        return $this->post(route('admin.fulfillment-providers.update', ['provider' => $carrier] + $this->named($country)), $form);
    }

    /** @return array{account?: string} */
    private function named(string $country): array
    {
        return $country === self::PLATFORM_WIDE ? [] : [AccountOfThePage::FIELD => $country];
    }

    /** @return array{listed: list<string>, checks: mixed, page: string} */
    private function theHubOf(int $employee): array
    {
        $page = $this->signInAsStaff($employee)->get(route('admin.fulfillment-providers.index'))->assertOk();

        return [
            'listed' => collect($page->viewData('cards'))->map(static fn (array $card): string => trim("{$card['code']->value} {$card['page']->country}"))->values()->all(),
            'checks' => $page->viewData('systemChecks'),
            'page' => $page->getContent(),
        ];
    }

    private function accountOf(ProviderCode $provider, string $country): ProviderConfig
    {
        return app(ProviderConnectionManager::class)->forAccount(ProviderAccount::ofCountry(provider: $provider, country: $country))->config($provider);
    }

    private function rowOf(ProviderCode $provider, string $country): object
    {
        return DB::table('integration_settings')->where('provider', $provider->value)->where('country', $country)->first();
    }
}
