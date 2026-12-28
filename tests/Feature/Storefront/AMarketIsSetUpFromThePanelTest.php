<?php

namespace Tests\Feature\Storefront;

use App\Models\LegalEntity;
use App\Models\Market;
use App\Services\Markets\MarketConfirmations;
use App\Services\Markets\MarketRegister;
use App\Services\Markets\MarketSetup;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Services\Storefront\StorefrontPreflight;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontTaxApproval;
use App\Services\Storefront\StorefrontTaxWriter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsWhatANewMarketNeeds;

/**
 * A market from nothing to a shop that sells, by the forms of the panel alone: the real routes, role checks, requests, services and templates. Egypt first,
 * then Jordan, then a second shop in Egypt, so that what is proven is the setup and not one country.
 */
class AMarketIsSetUpFromThePanelTest extends AdminStorefrontScreenTestCase
{
    use BuildsStaffScopeWorld;
    use BuildsWhatANewMarketNeeds;

    private const REASON = 'Decision of the launch meeting';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWhatANewMarketNeeds();
        config([
            'gcc.storefronts.lifecycle.enforced' => true,
            'gcc.storefronts.countries.KW.active' => false,
        ]);
    }

    /** Before the admins go: a real engine keeps the table of the employees while a scope names one. */
    protected function tearDown(): void
    {
        if (Schema::hasTable('admin_country_scopes')) {
            $this->rollBackStaffScopeMigration();
        }

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function formOfEgypt(): array
    {
        return [
            'country' => 'eg', 'name' => 'Egypt', 'names' => ['en' => 'Egypt', 'sa' => 'مصر'], 'path' => 'eg', 'currency' => 'egp', 'decimals' => '2',
            'timezone' => 'Africa/Cairo', 'languages' => ['sa', 'en'], 'default_language' => 'sa', 'dialling_code' => '20', 'national_length' => '10', 'trunk_zero' => '1',
            'mobile_beginnings' => '10 11, 12 15', 'postal_digits' => '5', 'address_places' => 'free_text',
        ];
    }

    /** @return array<string, mixed> */
    private function formOfJordan(): array
    {
        return [
            'country' => 'JO', 'name' => 'Jordan', 'path' => 'jo', 'currency' => 'JOD', 'decimals' => '3', 'timezone' => 'Asia/Amman', 'languages' => ['sa'], 'default_language' => 'sa',
            'dialling_code' => '962', 'national_length' => '9', 'trunk_zero' => '1', 'mobile_beginnings' => '7', 'postal_digits' => '', 'address_places' => 'from_the_list',
        ];
    }

    /** @return array<string, mixed> */
    private function formOfASecondShopInEgypt(): array
    {
        return ['country' => 'EG', 'name' => 'Egypt wholesale', 'path' => 'eg-wholesale', 'timezone' => 'Africa/Cairo', 'default_language' => 'sa'];
    }

    /** @param array<string, mixed> $form */
    private function addFromThePanel(array $form): Market
    {
        $this->signInAs(self::MASTER);
        $this->post(route('admin.storefronts.markets.store'), $form)->assertSessionHasNoErrors();
        $this->assertToastContains('The market was added as a draft');

        return Market::query()->latest('id')->firstOrFail();
    }

    /** @return array<string, string> */
    private function confirmation(array $more = []): array
    {
        return ['confirmed_by' => 'The provider of the test world', 'reference' => 'Contract 7', 'confirmed_on' => now()->subDay()->toDateString(), ...$more];
    }

    private function take(string $route, mixed $parameters, array $form = []): void
    {
        $this->post(route("admin.storefronts.{$route}", $parameters), $form)->assertRedirect()->assertSessionHasNoErrors();
    }

    /** Every step after the market is described, by the person whose step it is. */
    private function prepareFromThePanel(string $code): void
    {
        $country = StorefrontCountry::of($code);
        $isTheFirstShop = $country === $code;

        if ($isTheFirstShop) {
            $this->giveItsCurrency(StorefrontResolver::fromConfig()->currencyOf($code));
            $this->signInAs(self::LEGAL_WRITER);
            $this->take('markets.company', $code, ['legal_name' => "Example {$country} Trading", 'invoice_series_key' => "INV-{$country}"]);
            $this->take('markets.tax', $code, ['type' => StorefrontTaxWriter::ORDER_WISE, 'is_included' => '0', 'rates' => [['name' => 'VAT', 'rate' => '14'], ['name' => '', 'rate' => '']]]);
            $this->signInAs(self::LEGAL_APPROVER);
            $this->take('markets.tax.approve', $code, ['decision' => StorefrontTaxApproval::DECISION_SETUP, 'confirmed_by' => 'The tax adviser', 'reference' => 'Opinion 1']);
            $this->signInAs(self::LIFECYCLE_ADMIN);
            $this->take('markets.confirm', [$code, StorefrontPaymentMethods::CASH_ON_DELIVERY], $this->confirmation());
        }

        $this->giveItsLegalTexts($code);
        $this->signInAs(self::LEGAL_APPROVER);
        $this->take('markets.legal-review', $code, $this->confirmation());
        $this->signInAs(self::LIFECYCLE_ADMIN);
        $this->take('markets.warehouse', $code);
        $method = $this->giveItsShippingMethod($code);
        $this->signInAs(self::LIFECYCLE_ADMIN);
        $this->take('markets.confirm', [$code, MarketConfirmations::SHIPPING], $this->confirmation(['shipping_method_id' => (string) $method]));
        $this->giveItsProduct($code);
        $this->forgetWhatThePlatformRemembers();
    }

    private function giveItsShippingMethod(string $code): int
    {
        $this->signInAs(self::MASTER);
        $this->post(route('admin.business-settings.shipping-method.index'), ['title' => "Courier of {$code}", 'duration' => '2 days', 'cost' => '50', 'storefront_country' => $code])->assertSessionHasNoErrors();
        $method = DB::table('shipping_methods')->where('title', "Courier of {$code}")->sole();
        $shown = app(StorefrontCurrency::class)->within(country: $code, callback: static fn (): float => round((float) usdToDefaultCurrency(amount: $method->cost), 2));
        $isCountedAsTheDefaultStorefrontCounts = StorefrontCountry::of($code) === StorefrontResolver::fromConfig()->defaultCountry();
        $this->assertSame([$code, 50.0], [$method->storefront_country, $shown]);
        $this->assertSame(!$isCountedAsTheDefaultStorefrontCounts, (float) $method->cost === 50.0, 'a cost is kept in the money of its market, and in Saudi Arabia as the Saudi ones are');

        return $method->id;
    }

    private function stateOf(string $code): string
    {
        return app(StorefrontLifecycle::class)->statusOf($code)['state'];
    }

    public function test_a_country_is_added_prepared_and_opened_by_the_forms_of_the_panel_and_then_another_and_then_a_second_shop(): void
    {
        $this->giveThePlatformATheme();

        foreach ([$this->formOfEgypt(), $this->formOfJordan(), $this->formOfASecondShopInEgypt()] as $form) {
            $code = $this->addFromThePanel($form)->code;
            $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf($code));
            $this->signInAs(self::LIFECYCLE_ADMIN);
            $this->post(route('admin.storefronts.ready', $code), ['reason' => self::REASON]);
            $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf($code), "{$code} was marked ready with everything missing");

            $this->prepareFromThePanel($code);
            $this->assertSame([], $this->whatIsMissingIn($code), $this->toasts());

            $this->signInAs(self::LIFECYCLE_ADMIN);
            $this->take('ready', $code, ['reason' => self::REASON]);
            $this->take('activate', $code, ['reason' => self::REASON, 'reference' => 'Minutes of the launch meeting']);
            $this->assertSame(StorefrontLifecycle::ACTIVE, $this->stateOf($code), $this->toasts());
        }

        $this->assertSame(['EG', 'JO', 'XA'], Market::query()->orderBy('id')->pluck('code')->all());
        $this->assertSame('EGP', StorefrontResolver::fromConfig()->currencyOf('XA'));
    }

    public function test_a_warehouse_and_wallets_of_a_market_ask_for_the_password_again_and_leave_their_line(): void
    {
        $this->addFromThePanel($this->formOfEgypt());
        $this->signInAs(self::LIFECYCLE_ADMIN);
        config(['gcc.staff.step_up' => ['enabled' => true, 'minutes' => 10, 'attempts_per_minute' => 5]]);
        $step = $this->get(route('admin.storefronts.markets.setup', ['EG', 'stock_prices_and_products']))->assertOk();
        $step->assertSee('step_up_password', false);

        foreach (['markets.warehouse', 'markets.balances'] as $act) {
            $this->post(route("admin.storefronts.{$act}", 'EG'));
            $this->assertContains('second_approver:store_switch', Route::getRoutes()->getByName("admin.storefronts.{$act}")->gatherMiddleware());
        }
        $this->assertSame(0, DB::table('inventory_locations')->count(), 'a warehouse was made by who did not say who they are');
        $this->assertSame([], $this->auditLines('storefront.balances.opened'));

        config(['gcc.staff.step_up.enabled' => false]);
        $this->take('markets.warehouse', 'EG');
        $this->take('markets.warehouse', 'EG');
        $line = $this->auditLines('storefront.warehouse.made');
        $this->assertCount(1, $line, 'one line for the warehouse that was made, and none for the one that was there');
        $this->assertSame((string) DB::table('inventory_locations')->sole()->id, (string) $line[0]->subject_id);
    }

    private function buildTheTablesOfTheShippingScreen(): void
    {
        $missing = array_filter(['categories', 'category_shipping_costs', 'shipping_types', 'cart_shippings'], static fn (string $table): bool => !Schema::hasTable($table));
        $this->beforeApplicationDestroyed(static fn (): array => array_map(Schema::dropIfExists(...), $missing));
        $this->createOnce('categories', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->integer('position')->default(0);
        });
        $this->createOnce('category_shipping_costs', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->double('cost')->nullable();
        });
        $this->createOnce('shipping_types', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('shipping_type')->nullable();
        });
        $this->createOnce('cart_shippings', static function (Blueprint $table): void {
            $table->id();
            $table->string('cart_group_id')->nullable();
            $table->unsignedBigInteger('shipping_method_id')->nullable();
            $table->double('shipping_cost')->default(0);
            $table->timestamps();
        });
    }

    public function test_the_shipping_form_names_a_market_only_where_one_was_added(): void
    {
        $form = route('admin.business-settings.shipping-method.index');
        $courier = ['title' => 'Courier', 'duration' => '2 days', 'cost' => '50'];
        $this->buildTheTablesOfTheShippingScreen();
        $this->signInAs(self::MASTER);
        $this->get($form)->assertOk()->assertDontSee('name="storefront_country"', false);
        $this->post($form, [...$courier, 'storefront_country' => 'KW'])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('shipping_methods')->sole()->storefront_country, 'a method is made as it always was while no market was added');

        $this->addFromThePanel($this->formOfEgypt());
        $this->get($form)->assertOk()->assertSee('<option value="EG"', false)->assertDontSee('<option value="KW"', false);
        $this->post($form, [...$courier, 'storefront_country' => 'KW'])->assertSessionHasErrors('storefront_country');
        $this->post($form, [...$courier, 'storefront_country' => 'EG'])->assertSessionHasErrors('storefront_country');
        $this->assertSame(1, DB::table('shipping_methods')->count(), 'a cost was kept before the currency of the market was in force');

        $this->giveItsCurrency('EGP');
        $this->post($form, [...$courier, 'storefront_country' => 'EG'])->assertSessionHasNoErrors();
        $this->post($form, [...$courier, 'storefront_country' => 'EG'])->assertSessionHasErrors();
        $this->assertSame(1, DB::table('shipping_methods')->where('storefront_country', 'EG')->count());
    }

    public function test_who_works_for_one_added_market_gives_a_method_to_that_market_and_to_no_other(): void
    {
        $this->addFromThePanel($this->formOfEgypt());
        $this->addFromThePanel($this->formOfJordan());
        $this->buildTheTablesOfTheShippingScreen();
        DB::table('admin_roles')->where('id', DB::table('admins')->where('id', self::LIFECYCLE_ADMIN)->value('admin_role_id'))->update(['module_access' => json_encode(['business_settings', 'storefront_lifecycle'])]);
        $this->restrictTo(admin: self::LIFECYCLE_ADMIN, country: 'EG');
        $this->signInAs(self::LIFECYCLE_ADMIN);
        $form = route('admin.business-settings.shipping-method.index');
        $courier = ['title' => 'Courier', 'duration' => '2 days', 'cost' => '50'];

        $this->get($form)->assertOk()->assertSee('<option value="EG"', false)->assertDontSee('<option value="JO"', false)->assertDontSee('<option value=""', false);
        $this->post($form, $courier)->assertSessionHasErrors('storefront_country');
        $this->giveItsCurrency('EGP');
        $this->post($form, [...$courier, 'storefront_country' => 'JO'])->assertSessionHasErrors('storefront_country');
        $this->post($form, $courier)->assertSessionHasNoErrors();

        $method = DB::table('shipping_methods')->sole();
        $this->assertSame(['EG', 50.0], [$method->storefront_country, (float) $method->cost]);
    }

    public function test_the_cost_of_a_method_is_changed_and_shown_in_the_money_of_its_market(): void
    {
        $this->addFromThePanel($this->formOfJordan());
        $this->giveItsCurrency('JOD');
        $this->buildTheTablesOfTheShippingScreen();
        $method = $this->giveItsShippingMethod('JO');
        DB::table('cart_shippings')->insert(['cart_group_id' => 'cart-of-jordan', 'shipping_method_id' => $method, 'shipping_cost' => 50]);

        $this->get(route('admin.business-settings.shipping-method.update', $method))->assertOk()->assertSee('value="50"', false);
        $this->post(route('admin.business-settings.shipping-method.update', $method), ['title' => 'Courier of JO', 'duration' => '2 days', 'cost' => '2.125'])->assertSessionHasNoErrors();

        $kept = DB::table('shipping_methods')->find($method);
        $this->assertSame(['JO', 2.125], [$kept->storefront_country, (float) $kept->cost]);
        $this->assertSame(2.125, (float) DB::table('cart_shippings')->sole()->shipping_cost, 'a cart that chose it pays the new cost');
        $this->get(route('admin.business-settings.shipping-method.index'))->assertOk()->assertSee('2.125')->assertSee('JOD')->assertSee('data-market-of-the-method="JO"', false);

        DB::table('currencies')->where('code', 'JOD')->update(['status' => 0]);
        $this->forgetWhatThePlatformRemembers();
        $this->post(route('admin.business-settings.shipping-method.update', $method), ['title' => 'Courier of JO', 'duration' => '2 days', 'cost' => '3'])->assertSessionHasErrors('storefront_country');
        $this->assertSame(2.125, (float) DB::table('shipping_methods')->find($method)->cost, 'a cost was converted at the rates of another currency');
    }

    /** A market that was there from the first day trades in its own money too, and may name its ways as the other markets name theirs. */
    public function test_a_method_of_a_market_of_the_configuration_goes_through_its_form_unchanged(): void
    {
        $this->giveItsCurrency('KWD');
        $this->buildTheTablesOfTheShippingScreen();
        $this->signInAs(self::MASTER);
        $sold = ['title' => 'Standard delivery', 'duration' => '2 days', 'creator_type' => 'admin', 'creator_id' => self::MASTER, 'status' => 1];
        DB::table('shipping_methods')->insert([...$sold, 'cost' => 5, 'storefront_country' => 'SA']);
        $method = DB::table('shipping_methods')->insertGetId([...$sold, 'cost' => 1.475, 'storefront_country' => 'KW']);

        $this->get(route('admin.business-settings.shipping-method.index'))->assertOk()->assertSee('KWD')->assertSee('1.475');
        $this->get(route('admin.business-settings.shipping-method.update', $method))->assertOk()->assertSee('value="1.475"', false)->assertSee('step="0.001"', false);
        $this->post(route('admin.business-settings.shipping-method.update', $method), ['title' => 'Standard delivery', 'duration' => '2 days', 'cost' => '1.475'])->assertSessionHasNoErrors();
        $this->assertSame(1.475, (float) DB::table('shipping_methods')->find($method)->cost);
    }

    public function test_what_was_written_in_words_is_kept_as_the_rules_the_platform_matches_with(): void
    {
        $egypt = $this->addFromThePanel($this->formOfEgypt());

        $this->assertSame(['EG', 'EGP', 2, 'Africa/Cairo'], [$egypt->country, $egypt->currency, $egypt->decimals, $egypt->timezone]);
        $this->assertSame('/^(?:10\d{8}|11\d{8}|12\d{8}|15\d{8})$/', $egypt->phone['pattern']);
        $this->assertSame('/^\d{5}$/', $egypt->postal_code_pattern);
        $this->assertSame(1, preg_match($egypt->phone['pattern'], '1012345678'));
        $this->assertSame(0, preg_match($egypt->phone['pattern'], '1312345678'));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function formsThatAreRefused(): array
    {
        return [
            'a path that is another market\'s' => [['path' => 'sa'], 'path'],
            'an offset for a time zone' => [['timezone' => '+02:00'], 'time zone'],
            'a currency with other decimals than it has here' => [['currency' => 'KWD', 'decimals' => '2'], 'decimals'],
            'a dialling code of another country' => [['dialling_code' => '966'], '966'],
        ];
    }

    /** @param array<string, mixed> $wrong */
    #[DataProvider('formsThatAreRefused')]
    public function test_a_market_that_contradicts_another_is_refused_with_the_reason_and_is_not_kept(array $wrong, string $said): void
    {
        $this->post(route('admin.storefronts.markets.store'), [...$this->formOfEgypt(), ...$wrong])->assertRedirect();

        $this->assertStringContainsString($said, $this->toasts());
        $this->assertSame(0, Market::query()->count());
        $this->assertSame([], $this->auditLines('storefront.market.added'));
    }

    public function test_a_form_with_a_field_missing_comes_back_with_the_field_named(): void
    {
        $this->post(route('admin.storefronts.markets.store'), [...$this->formOfEgypt(), 'country' => '', 'timezone' => ''])->assertSessionHasErrors(['country', 'timezone']);

        $this->assertSame(0, Market::query()->count());
    }

    public function test_only_who_holds_the_lifecycle_for_the_whole_platform_adds_a_market(): void
    {
        foreach ([self::LEGAL_WRITER, self::LEGAL_APPROVER, self::DEFAULT_MOVER, self::CATALOG_ADMIN, self::ADMIN_OF_A_SWITCHED_OFF_ROLE] as $admin) {
            $this->signInAs($admin);
            $this->post(route('admin.storefronts.markets.store'), $this->formOfEgypt())->assertRedirect(route('admin.dashboard.index'));
        }

        $this->signInAs(self::LIFECYCLE_ADMIN);
        $this->get(route('admin.storefronts.markets.create'))->assertOk();
        $this->restrictTo(admin: self::LIFECYCLE_ADMIN, country: 'SA');
        $this->get(route('admin.storefronts.markets.create'))->assertForbidden();
        $this->post(route('admin.storefronts.markets.store'), $this->formOfEgypt())->assertForbidden();

        $this->assertSame(0, Market::query()->count());
    }

    public function test_an_employee_of_one_country_sees_and_changes_the_markets_of_that_country_only(): void
    {
        $this->addFromThePanel($this->formOfEgypt());
        $this->addFromThePanel($this->formOfJordan());
        $this->restrictTo(admin: self::LIFECYCLE_ADMIN, country: 'EG');
        $this->signInAs(self::LIFECYCLE_ADMIN);

        $this->get(route('admin.storefronts.markets.index'))->assertOk()->assertSee('data-market="EG"', false)->assertDontSee('data-market="JO"', false)->assertDontSee('data-market="SA"', false);
        $this->get(route('admin.storefronts.markets.setup', 'EG'))->assertOk();
        $this->get(route('admin.storefronts.markets.setup', 'JO'))->assertStatus(302);
        $this->post(route('admin.storefronts.markets.update', 'JO'), ['parts' => ['identity'], 'name' => 'Taken', 'path' => 'jo']);
        $this->assertSame('Jordan', Market::query()->where('code', 'JO')->value('name'));
    }

    public function test_a_second_shop_in_a_country_of_the_configuration_is_prepared_from_the_panel_and_changes_nothing_of_that_country(): void
    {
        $this->giveThePlatformATheme();
        $code = $this->addFromThePanel(['country' => 'SA', 'name' => 'Saudi wholesale', 'path' => 'sa-wholesale', 'timezone' => 'Asia/Riyadh', 'default_language' => 'sa'])->code;
        $step = fn (string $step): TestResponse => $this->get(route('admin.storefronts.markets.setup', [$code, $step]))->assertOk();

        $step('company_and_tax')->assertDontSee(route('admin.storefronts.markets.company', $code) . '"', false)->assertDontSee(route('admin.storefronts.markets.tax', $code) . '"', false)
            ->assertSee(route('admin.storefronts.markets.legal-review', $code) . '"', false);
        $step('payment_and_shipping')->assertSee('data-confirmation="' . MarketConfirmations::SHIPPING . '"', false)->assertDontSee('data-confirmation="' . StorefrontPaymentMethods::CASH_ON_DELIVERY . '"', false);
        $step('stock_prices_and_products')->assertSee(route('admin.storefronts.markets.warehouse', $code) . '"', false);

        $this->post(route('admin.storefronts.markets.company', $code), ['legal_name' => 'Somebody else']);
        $this->assertToastContains('SA was not added from the panel');
        $this->post(route('admin.storefronts.markets.tax', $code), ['type' => StorefrontTaxWriter::PRODUCT_WISE, 'is_included' => '1']);
        $this->post(route('admin.storefronts.markets.tax.approve', $code), ['decision' => StorefrontTaxApproval::DECISION_NO_TAX, 'confirmed_by' => 'Somebody else', 'reference' => 'None']);
        $this->post(route('admin.storefronts.markets.confirm', [$code, StorefrontPaymentMethods::CASH_ON_DELIVERY]), $this->confirmation());
        $this->post(route('admin.storefronts.markets.balances', $code));
        $this->assertSame(0, LegalEntity::query()->count());
        $this->assertSame(0, DB::table('business_settings')->where('type', 'like', '%\\_sa')->whereNot('type', 'like', 'storefront_lifecycle%')->count());

        $this->prepareFromThePanel($code);
        $this->assertSame([], $this->whatIsMissingIn($code), $this->toasts());
        $this->take('ready', $code, ['reason' => self::REASON]);
        $this->take('activate', $code, ['reason' => self::REASON, 'reference' => 'Minutes of the launch meeting']);
        $this->assertSame(StorefrontLifecycle::ACTIVE, $this->stateOf($code), $this->toasts());
    }

    /** @return array<string, array{string, string}> each step of the setup that writes, and an admin who does not hold it */
    public static function stepsAndWhoMayNotTakeThem(): array
    {
        return [
            'the company, by who approves' => ['markets.company', 'approver'],
            'the tax, by who holds the lifecycle' => ['markets.tax', 'lifecycle'],
            'the approval of the tax, by who wrote it' => ['markets.tax.approve', 'writer'],
            'the review of the texts, by who wrote them' => ['markets.legal-review', 'writer'],
            'a confirmation, by who writes the legal side' => ['markets.confirm', 'writer'],
            'the retirement, by who approves the legal side' => ['markets.retire', 'approver'],
        ];
    }

    #[DataProvider('stepsAndWhoMayNotTakeThem')]
    public function test_each_step_is_taken_by_who_holds_it_and_nobody_else(string $route, string $who): void
    {
        $this->addFromThePanel($this->formOfEgypt());
        $lines = DB::table('audit_logs')->count();
        $this->signInAs(['approver' => self::LEGAL_APPROVER, 'writer' => self::LEGAL_WRITER, 'lifecycle' => self::LIFECYCLE_ADMIN][$who]);

        $this->post(route("admin.storefronts.{$route}", $route === 'markets.confirm' ? ['EG', MarketConfirmations::SHIPPING] : 'EG'), $this->confirmation(['legal_name' => 'X', 'type' => 'order_wise', 'reason' => 'x']))
            ->assertRedirect(route('admin.dashboard.index'));

        $this->assertSame($lines, DB::table('audit_logs')->count());
    }

    public function test_every_step_of_the_setup_opens_for_an_added_market_and_for_one_of_the_configuration(): void
    {
        $this->addFromThePanel($this->formOfEgypt());

        foreach (['EG', 'SA', 'KW'] as $code) {
            foreach (array_keys(MarketSetup::STEPS) as $step) {
                $this->get(route('admin.storefronts.markets.setup', [$code, $step]))->assertOk()->assertSee('data-step="' . $step . '"', false);
            }
        }

        $this->get(route('admin.storefronts.markets.setup', ['EG', 'nonsense']))->assertNotFound();
        $this->get(route('admin.storefronts.markets.setup', 'ZZ'))->assertNotFound();
    }

    public function test_the_review_names_everything_that_is_missing_with_the_step_that_mends_it(): void
    {
        $this->addFromThePanel($this->formOfEgypt());
        $page = $this->get(route('admin.storefronts.markets.setup', ['EG', MarketSetup::REVIEW]))->assertOk();

        foreach ($this->whatIsMissingIn('EG') as $prerequisite) {
            $page->assertSee('data-prerequisite="' . $prerequisite . '" data-met="no"', false);
            $this->assertNotSame($prerequisite, StorefrontPreflight::label(prerequisite: $prerequisite), 'the screens have no words for it');
        }
        $this->assertCount(10, $this->whatIsMissingIn('EG'));
        $mends = array_merge(...array_values(MarketSetup::STEPS));
        $this->assertSame([], array_diff($this->whatIsMissingIn('EG'), $mends), 'a prerequisite that belongs to no step');

        $cards = (string) $this->get(route('admin.storefronts.index'))->assertOk()->getContent();
        $cardOfEgypt = Str::between($cards, 'id="storefront-EG"', '</ul>');
        $this->assertSame(10, substr_count($cardOfEgypt, 'data-prerequisite='), 'the card lists each of the ten once');
        $this->assertStringNotContainsString('<code>', $cardOfEgypt, 'and says each in words');
    }

    public function test_a_step_that_is_saved_changes_its_own_part_and_nothing_else(): void
    {
        $this->addFromThePanel($this->formOfEgypt());
        $this->take('markets.update', 'EG', ['parts' => ['identity'], 'name' => 'Arab Republic of Egypt', 'path' => 'eg', 'names' => ['en' => 'Egypt']]);
        $egypt = Market::query()->where('code', 'EG')->firstOrFail();

        $this->assertSame(['Arab Republic of Egypt', 'EGP', 'Africa/Cairo', '20'], [$egypt->name, $egypt->currency, $egypt->timezone, $egypt->phone['country_code']]);
        $this->assertCount(1, $this->auditLines('storefront.market.changed'));
    }

    public function test_a_market_of_the_configuration_keeps_its_country_its_currency_and_its_company_whatever_is_posted(): void
    {
        $before = config('gcc.storefronts.countries.SA');
        $this->post(route('admin.storefronts.markets.update', 'SA'), ['parts' => ['money'], 'currency' => 'USD', 'decimals' => '2']);
        $this->assertToastContains('SA');
        $this->post(route('admin.storefronts.markets.company', 'SA'), ['legal_name' => 'Somebody else']);
        $this->assertToastContains('was not added from the panel');
        $this->post(route('admin.storefronts.markets.confirm', ['SA', StorefrontPaymentMethods::CASH_ON_DELIVERY]), $this->confirmation());
        $this->post(route('admin.storefronts.markets.balances', 'SA'));

        $this->assertSame(0, LegalEntity::query()->count());
        $this->assertSame(0, Market::query()->count());
        $this->assertSame($before, config('gcc.storefronts.countries.SA'));
    }

    public function test_a_hand_written_rule_of_a_configured_market_stays_when_its_step_is_saved(): void
    {
        config(['gcc.storefronts.postal_code.markets.BH' => '/^\d{3,4}$/']);
        $this->take('markets.update', 'BH', ['parts' => ['language_and_places'], 'timezone' => 'Asia/Bahrain', 'dialling_code' => '973', 'national_length' => '8', 'trunk_zero' => '0', 'postal_digits' => '']);
        $bahrain = Market::query()->where('code', 'BH')->first();

        $this->assertNotNull($bahrain, $this->toasts());
        $this->assertSame(['Asia/Bahrain', '/^\d{3,4}$/'], [$bahrain->timezone, $bahrain->postal_code_pattern]);
    }

    public function test_a_market_is_retired_taken_back_and_deleted_from_the_panel_and_a_named_one_is_not_deleted(): void
    {
        $this->addFromThePanel($this->formOfEgypt());
        $this->addFromThePanel($this->formOfJordan());
        $this->giveItsProduct('EG');

        $this->take('markets.retire', 'EG', ['reason' => self::REASON]);
        $this->assertTrue(MarketRegister::isRetired('EG'));
        $this->get(route('admin.storefronts.markets.setup', 'EG'))->assertOk()->assertSee('data-retired', false);
        $this->take('markets.restore', 'EG', ['reason' => self::REASON]);
        $this->assertFalse(MarketRegister::isRetired('EG'));
        $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf('EG'));

        $this->take('markets.delete', 'EG', ['reason' => self::REASON]);
        $this->assertToastContains('products');
        $this->post(route('admin.storefronts.markets.delete', 'JO'), ['reason' => self::REASON])->assertRedirect(route('admin.storefronts.markets.index'));
        $this->assertSame(['EG'], Market::query()->pluck('code')->all());
    }

    public function test_the_register_says_it_is_switched_off_and_offers_nothing_to_add(): void
    {
        config([MarketRegister::SWITCH => false]);

        $this->get(route('admin.storefronts.markets.index'))->assertOk()->assertSee('data-register="off"', false)->assertDontSee(route('admin.storefronts.markets.create'), false);
        $this->get(route('admin.storefronts.index'))->assertOk()->assertDontSee(route('admin.storefronts.markets.index'), false);
        $this->post(route('admin.storefronts.markets.store'), $this->formOfEgypt())->assertRedirect();
        $this->assertSame(0, Market::query()->count());
    }

    private function restrictTo(int $admin, string $country): void
    {
        $this->runStaffScopeMigration();
        $this->switchCountryRolesOn();
        $this->giveCountryWithRole(adminId: $admin, country: $country, roleId: 11);
    }
}
