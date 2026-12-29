<?php

namespace Tests\Feature\Payments;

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
use App\Models\PaymentRoutingRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Illuminate\View\Engines\CompilerEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\ActivatesStorefront;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\DrivesTheWebsitesPaymentPage;

/**
 * An amount a payment is judged by is stored and compared in the smallest coin of its own currency (d:614).
 *
 * The gateways' half of this criterion has its own cases. This is the operator's half: the two limits of a routing rule, which take a way of
 * paying from an order of some amounts. A rule is typed on the panel's real form and judged at the two doors a customer passes, the list on the
 * website's payment page and the start of the payment, in a store that trades in riyals and in dinars. So what is measured is what one person
 * typed and what another one was offered, with the column between them.
 *
 * Three answers are pinned. A limit of 10.005 dinars is 10.005 when it is judged, and a basket one fils under it is under it. A limit finer than
 * its currency's smallest coin is sent back with the reason. And a limit typed in one currency says nothing of a basket counted in another.
 */
class ALimitOnAPaymentIsKeptAndJudgedInItsCurrencysSmallestCoinTest extends PaymentCurrencyTestCase
{
    use ActivatesStorefront;
    use ApprovesStorefrontTax;
    use BuildsStorefrontCatalog;
    use DrivesTheWebsitesPaymentPage;

    private const MIGRATION = 'migrations/2027_03_08_100100_carry_three_decimals_and_a_currency_on_payment_routing_limits.php';

    private const RULES = '/admin/marketplace/payment-routing';

    private const START = '/api/v1/digital-payment';

    /** Takes dinars and riyals as the gateway the rules name does, so a rule is seen to leave it on the list of either market. */
    private const LEFT_ALONE = 'hyper_pay';

    /** What the one line of the next basket costs, in the money of the shop it is bought in. */
    private string $priceOfTheBasket = '100';

    protected function setUp(): void
    {
        parent::setUp();

        $this->aMultiCurrencyStore(activeCodes: ['SAR', 'USD', 'KWD']);
        $this->setSetting('currency_model', 'single_currency');
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.SA.active' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.legal.grandfathered' => ['SA', 'KW'],
            // Dinars are taken by both, or neither would be on the list and no rule could be seen to act.
            'gcc.storefronts.currency.verified_three_decimal_gateways' => [self::GATEWAY, self::LEFT_ALONE],
            'gcc.payments.amount_in_the_currencys_minor_unit' => true,
            'get_payment_publish_status' => 1,
        ]);

        $this->buildTheWebPaymentPageWorld(gateways: [self::GATEWAY, self::LEFT_ALONE]);
        $this->runStorefrontCountryMigration();
        $this->approveNoTaxFor('KW');
        $this->activateStorefrontFor('KW');
        $this->runTheMigration();
        clearWebConfigCacheKeys();
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class, Localization::class, DetectMobile::class,
            ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
    }

    private function runTheMigration(): void
    {
        (require database_path(self::MIGRATION))->up();
    }

    /** The table of a server that has not run this migration yet: the two before it, and nothing typed. */
    private function theTableAsItWas(): void
    {
        Schema::drop('payment_routing_rules');
        (require database_path('migrations/2026_12_02_100000_create_payment_routing_rules_table.php'))->up();
        (require database_path('migrations/2026_12_31_100000_add_storefront_to_payment_routing_rules.php'))->up();
    }

    /** The basket both doors find: the one line the shared fixture puts there, at the price this case is about. */
    protected function aCartReadyToPay(int $callerId, bool $isGuest = false): void
    {
        parent::aCartReadyToPay($callerId, $isGuest);

        DB::table('carts')->where('customer_id', $callerId)->update(['price' => $this->priceOfTheBasket]);
    }

    // ---------------------------------------------------------------- three decimals, at both doors

    /** @return iterable<string, array{0: string, 1: string, 2: bool}> */
    public static function basketsBesideALimitOfTenDinarsAndFiveFils(): iterable
    {
        yield 'from the limit up, a basket of the limit is inside' => ['min_amount', '10.005', true];
        yield 'from the limit up, a basket a fils below is outside' => ['min_amount', '10.004', false];
        yield 'up to the limit, a basket of the limit is inside' => ['max_amount', '10.005', true];
        yield 'up to the limit, a basket a fils above is outside' => ['max_amount', '10.006', false];
    }

    #[DataProvider('basketsBesideALimitOfTenDinarsAndFiveFils')]
    public function test_a_limit_of_dinars_is_judged_to_the_fils_on_the_page_and_at_the_start(string $side, string $basket, bool $inside): void
    {
        $this->typeARule(['storefront' => 'KW', $side => '10.005'])->assertSessionHasNoErrors();

        $this->assertBothDoorsAgree(storefront: 'KW', basket: $basket, ruleActs: $inside);
    }

    /** A rule made of both limits covers what lies between them, and each of the two ends. */
    public function test_a_band_of_dinars_begins_and_ends_on_its_own_two_figures(): void
    {
        $this->typeARule(['storefront' => 'KW', 'min_amount' => '10.004', 'max_amount' => '10.005'])->assertSessionHasNoErrors();

        foreach (['10.003' => false, '10.004' => true, '10.005' => true, '10.006' => false] as $basket => $inside) {
            $this->assertSame($inside ? [self::LEFT_ALONE] : [self::LEFT_ALONE, self::GATEWAY], $this->offeredOnThePage(storefront: 'KW', basket: (string) $basket), $basket);
        }
    }

    // ---------------------------------------------------------------- what may be typed

    public function test_a_limit_is_stored_as_it_was_typed_and_says_its_currency(): void
    {
        $this->typeARule(['storefront' => 'KW', 'min_amount' => '10.005', 'max_amount' => '1234567.891'])->assertSessionHasNoErrors();
        $this->typeARule(['min_amount' => '10.05', 'max_amount' => '500'])->assertSessionHasNoErrors();
        $this->typeARule(['storefront' => 'SA', 'max_amount' => '75.5'])->assertSessionHasNoErrors();

        $this->assertSame([
            ['KW', '10.005', '1234567.891', 'KWD'],
            [null, '10.050', '500.000', 'SAR'],
            ['SA', null, '75.500', 'SAR'],
        ], $this->theRules());
    }

    /** @return iterable<string, array{0: array<string, string>, 1: string, 2: int}> */
    public static function limitsFinerThanTheirCurrency(): iterable
    {
        yield 'a third decimal of a riyal, on a rule of every shop' => [['min_amount' => '10.005'], 'SAR', 2];
        yield 'a third decimal of a riyal, on a rule of the Saudi shop' => [['storefront' => 'SA', 'max_amount' => '10.005'], 'SAR', 2];
        yield 'a fourth decimal of a dinar' => [['storefront' => 'KW', 'min_amount' => '10.0005'], 'KWD', 3];
        yield 'a riyal written with an exponent' => [['max_amount' => '10005e-3'], 'SAR', 2];
    }

    /** @param array<string, string> $typed */
    #[DataProvider('limitsFinerThanTheirCurrency')]
    public function test_a_limit_finer_than_its_currencys_smallest_coin_is_sent_back_with_the_reason(array $typed, string $currency, int $decimals): void
    {
        $field = array_key_exists('min_amount', $typed) ? 'min_amount' : 'max_amount';

        $this->typeARule($typed)->assertRedirect(self::RULES)
            ->assertSessionHasErrors([$field => "An amount in {$currency} has at most {$decimals} decimals."]);

        $this->assertSame([], $this->theRules(), 'a limit nobody typed was stored');
    }

    /** A decimal that says nothing is not a finer amount: 10.050 riyals is 10.05. */
    public function test_a_zero_after_the_smallest_coin_is_not_refused(): void
    {
        $this->typeARule(['min_amount' => '10.050', 'max_amount' => '20.0000'])->assertSessionHasNoErrors();

        $this->assertSame([[null, '10.050', '20.000', 'SAR']], $this->theRules());
    }

    /** What is not a number at all is still answered as that, and never as an amount with too many decimals. */
    public function test_a_word_and_a_debt_are_refused_as_they_were(): void
    {
        foreach (['ten' => 'validation.numeric', '-1' => 'validation.min.numeric'] as $typed => $rule) {
            $errors = $this->typeARule(['min_amount' => (string) $typed])->assertSessionHasErrors('min_amount')->getSession()->get('errors');

            $this->assertSame([trans($rule, ['attribute' => 'min amount', 'min' => 0])], $errors->get('min_amount'));
        }
    }

    public function test_an_edited_rule_is_held_to_the_currency_of_the_shop_it_now_names(): void
    {
        $this->typeARule(['storefront' => 'KW', 'min_amount' => '10.005']);
        $rule = PaymentRoutingRule::query()->sole();

        $this->typeARule(['storefront' => 'SA', 'min_amount' => '10.005'], over: $rule)->assertSessionHasErrors('min_amount');
        $this->assertSame([['KW', '10.005', null, 'KWD']], $this->theRules(), 'a refused edit changed the rule');

        $this->typeARule(['storefront' => 'SA', 'min_amount' => '10.01'], over: $rule)->assertSessionHasNoErrors();
        $this->assertSame([['SA', '10.010', null, 'SAR']], $this->theRules());
    }

    public function test_the_list_prints_each_limit_with_its_decimals_and_its_currency(): void
    {
        $this->typeARule(['name' => 'the dinars', 'storefront' => 'KW', 'min_amount' => '10.005', 'max_amount' => '20.5']);
        $this->typeARule(['name' => 'the riyals', 'min_amount' => '10.05']);

        $page = $this->theRealPageOfTheRules();

        $this->assertStringContainsString('On orders from 10.005 KWD Up to 20.500 KWD', $page);
        $this->assertMatchesRegularExpression('/On orders from 10\.05 SAR (?!Up to)/', $page, 'a rule without an end names none');
    }

    // ---------------------------------------------------------------- one currency beside another

    public function test_a_limit_says_nothing_of_a_basket_counted_in_another_currency(): void
    {
        $this->typeARule(['min_amount' => '10'])->assertSessionHasNoErrors();

        $this->assertBothDoorsAgree(storefront: 'KW', basket: '10.005', ruleActs: false);
        $this->assertBothDoorsAgree(storefront: 'SA', basket: '10.01', ruleActs: true);
    }

    /** What an operator typed as riyals stays riyals on the day the shop begins to trade in dinars. */
    public function test_a_limit_keeps_the_currency_it_was_typed_in_when_its_shop_changes_currency(): void
    {
        config(['gcc.storefronts.currency.enabled' => false]);
        $this->typeARule(['storefront' => 'KW', 'min_amount' => '10'])->assertSessionHasNoErrors();
        $this->assertSame([['KW', '10.000', null, 'SAR']], $this->theRules());
        $this->assertBothDoorsAgree(storefront: 'KW', basket: '10.01', ruleActs: true);

        config(['gcc.storefronts.currency.enabled' => true]);
        $this->assertBothDoorsAgree(storefront: 'KW', basket: '10.005', ruleActs: false);
    }

    public function test_a_rule_that_names_no_amount_acts_on_a_basket_of_any_currency(): void
    {
        $this->typeARule([])->assertSessionHasNoErrors();

        $this->assertBothDoorsAgree(storefront: 'KW', basket: '10.005', ruleActs: true);
        $this->assertBothDoorsAgree(storefront: 'SA', basket: '10.01', ruleActs: true);
    }

    /** @return iterable<string, array{0: string, 1: bool}> ten stored units at 3.75 riyals each are 37.50 */
    public static function limitsBesideABasketOfTenStoredUnits(): iterable
    {
        yield 'the basket comes to the limit' => ['37.50', true];
        yield 'the basket is a halala below it' => ['37.51', false];
    }

    /** A store that converts prices for its visitors has one figure for one order: its default currency's, whichever currency the customer browses or pays in. */
    #[DataProvider('limitsBesideABasketOfTenStoredUnits')]
    public function test_in_a_store_that_converts_both_doors_judge_the_order_in_the_shops_own_currency(string $limit, bool $inside): void
    {
        config(['gcc.storefronts.enabled' => false, 'gcc.storefronts.currency.enabled' => false]);
        $this->setSetting('currency_model', 'multi_currency');
        $this->typeARule(['min_amount' => $limit])->assertSessionHasNoErrors();

        $this->assertBothDoorsAgree(storefront: 'SA', basket: '10', ruleActs: $inside, posted: ['current_currency_code' => 'USD']);
    }

    // ---------------------------------------------------------------- rules written before the columns, and the columns

    public function test_a_rule_written_before_its_currency_was_recorded_is_read_in_the_one_its_shop_trades_in(): void
    {
        $this->typeARule(['name' => 'the Kuwaiti shop', 'storefront' => 'KW', 'min_amount' => '10.005']);
        $this->typeARule(['name' => 'every shop', 'min_amount' => '500']);
        PaymentRoutingRule::query()->update(['currency_code' => null]);

        $this->assertBothDoorsAgree(storefront: 'KW', basket: '10.005', ruleActs: true);
        $this->assertBothDoorsAgree(storefront: 'KW', basket: '10.004', ruleActs: false);
        $this->assertBothDoorsAgree(storefront: 'SA', basket: '499.99', ruleActs: false);
        $this->assertBothDoorsAgree(storefront: 'SA', basket: '500', ruleActs: true);
        $this->assertMatchesRegularExpression('/On orders from 10\.005 KWD (?!Up to)/', $this->theRealPageOfTheRules());
    }

    public function test_a_server_whose_migration_has_not_run_goes_on_judging_in_two_decimals(): void
    {
        $this->theTableAsItWas();

        $this->typeARule(['min_amount' => '10.05'])->assertSessionHasNoErrors();

        $this->assertSame([[null, '10.050', null, null]], $this->theRules());
        $this->assertBothDoorsAgree(storefront: 'SA', basket: '10.05', ruleActs: true);
        $this->assertBothDoorsAgree(storefront: 'SA', basket: '10.04', ruleActs: false);
        $this->assertMatchesRegularExpression('/On orders from 10\.05 SAR (?!Up to)/', $this->theRealPageOfTheRules());
    }

    public function test_the_migration_changes_no_limit_and_can_run_twice(): void
    {
        $this->theTableAsItWas();
        $row = ['name' => 'an old rule', 'gateway_code' => self::GATEWAY, 'action' => 'hide', 'priority' => 10, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()];
        DB::table('payment_routing_rules')->insert([
            $row + ['min_amount' => '0.01', 'max_amount' => '99999999999.99'], $row + ['min_amount' => null, 'max_amount' => '10.05'],
        ]);

        $this->runTheMigration();
        $this->runTheMigration();

        $this->assertSame([[null, '0.010', '99999999999.990', null], [null, null, '10.050', null]], $this->theRules());
        $types = collect(Schema::getColumns('payment_routing_rules'))->pluck('type', 'name');
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->assertSame(['decimal(24,3)', 'decimal(24,3)'], [$types['min_amount'], $types['max_amount']]);
        }
    }

    public function test_the_migration_leaves_a_server_without_the_table_alone(): void
    {
        Schema::drop('payment_routing_rules');

        $this->runTheMigration();

        $this->assertFalse(Schema::hasTable('payment_routing_rules'));
    }

    /** @return iterable<string, array{0: array<string, string|null>}> */
    public static function whatARollbackWouldLose(): iterable
    {
        yield 'a third decimal' => [['min_amount' => '10.005', 'currency_code' => null]];
        yield 'the third decimal of the upper limit' => [['max_amount' => '10.005', 'currency_code' => null]];
        yield 'the currency a limit was typed in' => [['min_amount' => '10', 'currency_code' => 'KWD']];
    }

    /** @param array<string, string|null> $kept */
    #[DataProvider('whatARollbackWouldLose')]
    public function test_the_migration_is_not_taken_back_while_a_rule_would_lose_what_it_says(array $kept): void
    {
        DB::table('payment_routing_rules')->insert($kept + ['name' => 'a rule', 'gateway_code' => self::GATEWAY, 'action' => 'hide', 'priority' => 10, 'status' => 'active']);
        $migration = require database_path(self::MIGRATION);

        try {
            $migration->down();
            $this->fail('the rollback went ahead');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('Rolling this migration back would lose it', $refusal->getMessage());
        }
        $this->assertTrue(Schema::hasColumn('payment_routing_rules', 'currency_code'));

        DB::table('payment_routing_rules')->delete();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('payment_routing_rules', 'currency_code'));
    }

    // ---------------------------------------------------------------- the hands that type and the ones that pay

    /** A basket belongs to the market of the goods in it, so the one product of these cases is moved into the shop that is about to sell it. */
    private function stockTheShopOf(string $storefront, string $price): void
    {
        $this->priceOfTheBasket = $price;
        DB::table('products')->updateOrInsert(['id' => 1], [
            'name' => 'Paracetamol', 'added_by' => 'admin', 'user_id' => 1, 'unit_price' => $price, 'current_stock' => 10, 'storefront_country' => $storefront,
        ]);
    }

    /** @param array<string, mixed> $typed what this case types into the form; a rule that hides the first gateway is the rest of it */
    private function typeARule(array $typed, ?PaymentRoutingRule $over = null): TestResponse
    {
        $form = $typed + ['name' => 'a rule of this case', 'gateway_code' => self::GATEWAY, 'action' => PaymentRoutingRule::ACTION_HIDE];
        $answer = $this->actingAs((new Admin())->forceFill(['id' => 1]), 'admin')->from(self::RULES)
            ->call($over === null ? 'POST' : 'PUT', self::RULES . ($over === null ? '' : '/' . $over->id), $form);
        app('auth')->forgetGuards();

        return $answer;
    }

    /** @return list<string> in the order of the alphabet, because a list no rule prefers anything on is in the order of the database */
    private function offeredOnThePage(string $storefront, string $basket): array
    {
        $this->serveAsHttpRequest(self::PAYMENT_PAGE);
        $this->stockTheShopOf($storefront, $basket);
        $offered = $this->theGatewaysOfferedOnThePage(storefront: $storefront);
        sort($offered);

        return $offered;
    }

    private function startAPayment(string $storefront, string $basket, array $posted = []): TestResponse
    {
        // One process keeps who was signed in from one request to the next, and the page was opened by another customer.
        app('auth')->forgetGuards();
        $this->flushSession();
        $this->stockTheShopOf($storefront, $basket);
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);

        return $this->asCustomer($customer)->withHeader('X-Storefront', $storefront)->postJson(self::START, $posted + [
            'payment_method' => self::GATEWAY, 'payment_platform' => 'app', 'payment_request_from' => 'app',
            'customer_id' => $customer->id, 'is_guest' => 0, 'address_id' => $address->id,
        ]);
    }

    /** @param array<string, string> $posted what the start is told beside the method and the address */
    private function assertBothDoorsAgree(string $storefront, string $basket, bool $ruleActs, array $posted = []): void
    {
        $this->assertSame($ruleActs ? [self::LEFT_ALONE] : [self::LEFT_ALONE, self::GATEWAY], $this->offeredOnThePage(storefront: $storefront, basket: $basket), 'on the page');

        $before = $this->paymentRequests();
        $started = $this->startAPayment(storefront: $storefront, basket: $basket, posted: $posted);

        if ($ruleActs) {
            $started->assertStatus(403)->assertJsonPath('errors.0.code', 'payment-method');
            $this->assertSame($before, $this->paymentRequests(), 'a payment was started that the page does not offer');

            return;
        }

        $started->assertOk();
        $this->assertSame($before + 1, $this->paymentRequests(), 'at the start');
    }

    /** @return list<array{0: string|null, 1: string|null, 2: string|null, 3: string|null}> the shop, the two limits and the currency of each rule */
    private function theRules(): array
    {
        return PaymentRoutingRule::query()->orderBy('id')->get()
            ->map(static fn (PaymentRoutingRule $rule): array => [$rule->storefront, $rule->min_amount, $rule->max_amount, $rule->currency_code])->all();
    }

    /** The panel's own page, compiled: the fixture of the payment page renders every view to nothing, which is right for a list and not for a sign. */
    /** The words of the page, one after another, as a reader meets them. */
    private function theRealPageOfTheRules(): string
    {
        $this->app->make('view.engine.resolver')->register('blade', fn (): CompilerEngine => new CompilerEngine($this->app->make('blade.compiler'), $this->app->make('files')));
        View::getFinder()->prependLocation(base_path('tests/Support/views'));

        $page = $this->actingAs((new Admin())->forceFill(['id' => 1]), 'admin')->get(self::RULES)->assertOk()->getContent();

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $page)))));
    }
}
