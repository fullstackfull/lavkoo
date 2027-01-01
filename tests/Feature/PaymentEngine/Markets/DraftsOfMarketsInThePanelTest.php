<?php

namespace Tests\Feature\PaymentEngine\Markets;

use App\Enums\Markets\CustomerEmail;
use App\Enums\Markets\UnitOfTheCurrency;
use App\Models\LegalEntity;
use App\Models\Market;
use App\Services\Markets\CustomerEmailRule;
use App\Services\Markets\NewMarketAmounts;
use App\Services\Markets\UnitsOfTheCurrency;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Storefront\AdminStorefrontScreenTestCase;
use Tests\Support\BuildsWhatANewMarketNeeds;
use Tests\Support\LaysMarketDrafts;

/** The page of the drafts, the list of what a market needs with who approves it, and the amounts of a market in its own currency. */
class DraftsOfMarketsInThePanelTest extends AdminStorefrontScreenTestCase
{
    use BuildsWhatANewMarketNeeds;
    use LaysMarketDrafts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWhatANewMarketNeeds();
        $this->thisShopPrepares([$this->draftOfEgypt(), $this->jordan()]);
    }

    public function test_the_page_shows_what_would_be_added_and_the_button_adds_drafts_alone(): void
    {
        $this->signInAs(self::MASTER);
        $this->get(route('admin.storefronts.markets.index'))->assertOk()->assertSee(route('admin.storefronts.markets.drafts'));
        $this->get(route('admin.storefronts.markets.drafts'))->assertOk()
            ->assertSee('data-draft="EG" data-what="added"', false)->assertSee('data-draft="JO" data-what="added"', false)->assertSee('data-move="lay-the-drafts"', false);
        $this->assertSame(0, Market::query()->count());

        $this->post(route('admin.storefronts.markets.drafts.lay'))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertToastContains('No market was opened');
        $this->assertSame(['EG', 'JO'], Market::query()->orderBy('code')->pluck('code')->all());
        $this->assertSame([0, 0, 0], [LegalEntity::query()->count(), DB::table('inventory_locations')->count(), DB::table('payment_gateway_accounts')->count()]);
        $this->get(route('admin.storefronts.markets.drafts'))->assertOk()->assertSee('data-nothing-to-lay', false)->assertDontSee('data-move="lay-the-drafts"', false);
        $this->post(route('admin.storefronts.markets.drafts.lay'))->assertRedirect();
        $this->assertSame(2, Market::query()->count());
    }

    public function test_whoever_may_not_add_a_market_may_not_lay_a_draft(): void
    {
        foreach ([self::LEGAL_WRITER, self::CATALOG_ADMIN] as $admin) {
            $this->signInAs($admin);
            $this->post(route('admin.storefronts.markets.drafts.lay'));
            $this->assertSame(0, Market::query()->count());
        }
    }

    public function test_a_shop_that_prepares_nothing_has_no_such_page_and_no_link_to_it(): void
    {
        $this->thisShopPreparesNothing();
        $this->signInAs(self::MASTER);

        $this->get(route('admin.storefronts.markets.index'))->assertOk()->assertDontSee(route('admin.storefronts.markets.drafts'));
        $this->get(route('admin.storefronts.markets.drafts'))->assertNotFound();
        $this->post(route('admin.storefronts.markets.drafts.lay'))->assertNotFound();
        $this->assertSame([0, 0, 0], [Market::query()->count(), LegalEntity::query()->count(), DB::table('inventory_locations')->count()]);
    }

    public function test_the_setup_names_what_is_missing_and_who_approves_it_and_carries_the_note(): void
    {
        $this->drafts()->lay(by: self::PERSON);
        $this->signInAs(self::MASTER);

        $page = $this->get(route('admin.storefronts.markets.setup', ['EG', 'review']))->assertOk()->assertSee('A note');
        foreach (['tax' => 'A tax adviser of the country', 'legal_entity' => 'The owner', 'payment_account' => 'The finance manager', 'shipping' => 'The operations manager'] as $need => $approver) {
            $page->assertSeeInOrder(["data-prerequisite=\"{$need}\" data-met=\"no\"", $approver], false);
        }
        $page->assertSee('data-need="coverage_of_the_courier" data-there="unknown"', false)->assertSee('data-need="smallest_order" data-there="no"', false);
    }

    public function test_the_amounts_are_given_in_the_currency_of_the_market_and_never_taken_from_another(): void
    {
        DB::table('business_settings')->insert([['type' => 'minimum_order_amount', 'value' => '99'], ['type' => 'free_delivery_over_amount', 'value' => '250']]);
        clearWebConfigCacheKeys();
        $this->drafts()->lay(by: self::PERSON);
        $this->giveItsCurrency('EGP');
        $asked = static fn (string $market): array => app(NewMarketAmounts::class)->of($market);
        $this->assertSame([null], array_values(array_unique($asked('EG'))), 'nothing of the Saudi amounts is shown as the Egyptian ones');

        $this->signInAs(self::MASTER);
        $this->get(route('admin.storefronts.markets.setup', ['EG', 'money']))->assertOk()->assertSee('name="minimum_order_amount"', false)->assertDontSee('value="99"', false);
        $this->post(route('admin.storefronts.markets.amounts', 'EG'), ['minimum_order_amount' => '150', 'free_delivery_over_amount' => '1000.5'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['150.00', '1000.50'], [$asked('EG')['minimum_order_amount'], $asked('EG')['free_delivery_over_amount']]);
        $this->assertNull($asked('JO')['minimum_order_amount']);
        $this->assertSame('99', DB::table('business_settings')->where('type', 'minimum_order_amount')->value('value'));
        $this->assertCount(1, $this->auditLines('storefront.amounts.given'));

        $this->post(route('admin.storefronts.markets.amounts', 'EG'), ['minimum_order_amount' => '150.555']);
        $this->post(route('admin.storefronts.markets.amounts', 'KW'), ['minimum_order_amount' => '5']);
        $this->assertSame('150.00', $asked('EG')['minimum_order_amount'], 'three decimals of a currency of two are refused');
        $this->assertSame(0, DB::table('business_settings')->where('type', StorefrontCurrency::amountRowName('KW'))->count(), 'a market of the configuration is not given its amounts here');

        $this->post(route('admin.storefronts.markets.amounts', 'EG'), ['minimum_order_amount' => '', 'free_delivery_over_amount' => '']);
        $this->assertNull($asked('EG')['minimum_order_amount']);
        $this->assertSame(StorefrontLifecycle::DRAFT, app(StorefrontLifecycle::class)->statusOf('EG')['state']);
    }

    public function test_the_draft_carries_the_rule_of_the_email_and_a_person_changes_it_for_that_market_alone(): void
    {
        $this->thisShopPrepares([[...$this->draftOfEgypt(), 'customer_email' => 'always'], $this->jordan()]);
        $this->signInAs(self::MASTER);
        $rule = app(CustomerEmailRule::class);
        $this->get(route('admin.storefronts.markets.drafts'))->assertOk()->assertSee('data-customer-email="always"', false);
        $this->post(route('admin.storefronts.markets.drafts.lay'));
        $this->assertSame([CustomerEmail::ALWAYS, null, null], [$rule->of('EG'), $rule->of('JO'), $rule->of('SA')]);

        $this->get(route('admin.storefronts.markets.setup', ['EG', 'language_and_places']))->assertOk()->assertSee('data-move="customer-email"', false)->assertSee('value="always" selected', false);
        $this->post(route('admin.storefronts.markets.customer-email', 'EG'), ['customer_email' => 'not_required'])->assertSessionHasNoErrors();
        $this->assertSame(CustomerEmail::NOT_REQUIRED, $rule->of('EG'));
        $this->post(route('admin.storefronts.markets.drafts.lay'));
        $this->assertSame(CustomerEmail::NOT_REQUIRED, $rule->of('EG'), 'laying the drafts again keeps what a person decided');

        $this->post(route('admin.storefronts.markets.customer-email', 'EG'), ['customer_email' => 'sometimes'])->assertSessionHasErrors('customer_email');
        $this->post(route('admin.storefronts.markets.customer-email', 'EG'), ['customer_email' => '']);
        $this->assertNull($rule->of('EG'));
    }

    public function test_the_units_of_the_currency_are_asked_for_only_where_a_draft_says_there_are_two(): void
    {
        $this->thisShopPrepares([$this->draftOfEgypt(), [...$this->jordan(), 'currency_has_two_units' => true]]);
        $this->signInAs(self::MASTER);
        $this->post(route('admin.storefronts.markets.drafts.lay'));
        $units = app(UnitsOfTheCurrency::class);

        $this->get(route('admin.storefronts.markets.setup', ['EG', 'money']))->assertOk()->assertDontSee('data-move="units"', false);
        $this->get(route('admin.storefronts.markets.setup', ['JO', 'money']))->assertOk()->assertSee('data-move="units"', false)->assertSee('data-units-agree="no"', false);
        $this->post(route('admin.storefronts.markets.units', 'JO'), ['unit_of_the_prices' => 'both'])->assertSessionHasErrors('unit_of_the_prices');
        $this->assertNull($units->ofThePrices('JO'));
        $this->post(route('admin.storefronts.markets.units', 'JO'), ['unit_of_the_prices' => 'old', 'counted_in' => ['gateway:nobody' => 'old']])->assertSessionHasNoErrors();
        $this->assertSame(UnitOfTheCurrency::OLD, $units->ofThePrices('JO'));
        $this->assertStringNotContainsString('nobody', (string) DB::table('business_settings')->where('type', UnitsOfTheCurrency::SETTING)->value('value'));
        $this->get(route('admin.storefronts.markets.setup', ['JO', 'money']))->assertSee('value="old" selected', false);
    }

    public function test_no_amount_and_no_wallet_of_the_first_country_is_read_in_the_money_of_another(): void
    {
        DB::table('business_settings')->insert([['type' => 'minimum_order_amount', 'value' => '99'], ['type' => 'free_delivery_over_amount', 'value' => '250'], ['type' => 'wallet_status', 'value' => '1']]);
        $this->drafts()->lay(by: self::PERSON);
        $this->giveItsCurrency('EGP');
        $this->giveItsCurrency('JOD');
        $this->forgetWhatThePlatformRemembers();

        foreach (['EG', 'JO'] as $market) {
            foreach (['minimum_order_amount', 'free_delivery_over_amount', 'wallet_status'] as $setting) {
                $this->assertSame(0.0, (float) $this->servedFrom($market, static fn (): mixed => getWebConfig($setting)), "{$market} reads {$setting} of another country");
            }
        }
        $this->assertSame([99.0, 250.0, 1.0], array_map(static fn (string $setting): float => (float) getWebConfig($setting), ['minimum_order_amount', 'free_delivery_over_amount', 'wallet_status']));
    }
}
