<?php

namespace Tests\Feature\PaymentEngine\Gateways;

use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\LegalEntity;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\MyFatoorah\AccountHosts;
use App\Services\MyFatoorah\CompanyConnection;
use App\Services\MyFatoorah\GatewayConfig;
use App\Services\MyFatoorah\MyFatoorahClient;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Move\MoveAsked;
use App\Services\Payments\Engine\Move\MovesAGateway;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\Gateways\AccountOfThePayment;
use App\Services\Payments\Gateways\GatewaysThatStood;
use App\Services\Payments\Gateways\WhoseAccount;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\PaymentGatewayCatalog;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\TestCase;

/**
 * The gateways that stood before, on controllers of their own, under the engine: one is offered by its assignment, its payment is frozen with that account,
 * and the controller is handed that same account. What a controller then sends is held by {@see EveryGatewayIsCalledAsTheAccountOfItsPaymentTest}.
 */
class AGatewayThatStoodIsGovernedByTheEngineTest extends TestCase
{
    use BuildsPaymentEngineWorld;

    private LegalEntity $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildThePaymentEngineWorld();
        config(['gcc.storefronts.currency.enabled' => true, 'gcc.storefronts.payment_accounts.gateways' => $this->shippedGatewayList]);
        Http::preventStrayRequests();
        $this->connectors(...iterator_to_array((new GatewaysThatStood())->gateways(), false));
        $this->company = $this->aCompanyIn('AE');
    }

    protected function tearDown(): void
    {
        $this->dropThePaymentEngineWorld();

        parent::tearDown();
    }

    /** @return array<string, array{string, string}> gateway, a currency its description takes */
    public static function gateways(): array
    {
        return ['fatoorah' => ['fatoorah', 'KWD'], ...array_map(static fn (array $case): array => [$case[0], $case[1]], EveryGatewayIsCalledAsTheAccountOfItsPaymentTest::gateways())];
    }

    #[DataProvider('gateways')]
    public function test_it_is_offered_by_its_assignment_and_takes_the_payment_through_that_account(string $gateway, string $currency): void
    {
        $account = $this->aMerchant(company: $this->company, gateway: $gateway, secrets: $this->keysOf(gateway: $gateway));
        $another = $this->aMerchant(company: $this->company, gateway: $gateway, secrets: $this->keysOf(gateway: $gateway, merchant: 'another'));
        $this->itIsAssigned(account: $account, currency: $currency);
        $this->isOffered(market: 'AE', gateway: $gateway);
        $this->isGoverned(gateway: $gateway, market: 'AE');
        $this->aCurrency(code: $currency, rate: 1.0);

        $this->assertSame($account->id, $this->decide($this->aContext('AE', $this->company, $currency))->offerOf($gateway)?->accountId);

        $payment = $this->aPaymentFor(currency: $currency, amount: 100, gateway: $gateway);
        $address = $this->inStorefront('AE', static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));

        $this->assertStringContainsString(PaymentGatewayCatalog::startRoutes()[$gateway] . '?payment_id=' . $payment->id, $address);
        $this->assertSame($account->id, app(PaymentAttempts::class)->ofPayment((string) $payment->id)?->route->accountId);
        $this->assertSame($account->id, app(PaymentAccountBinding::class)->of(PaymentRequest::query()->findOrFail($payment->id))?->accountId);

        $used = app(AccountOfThePayment::class)->of(gateway: $gateway, payment: PaymentRequest::query()->findOrFail($payment->id));
        $this->assertInstanceOf(AccountInUse::class, $used);
        $this->assertSame($account->id, $used->id);
        foreach (GatewayAccountSecrets::neededForAPayment(gateway: $gateway) as $name) {
            $this->assertSame("one-{$name}", $used->secret($name));
        }
        $this->assertNotSame($another->id, $used->id);
    }

    /** What the account said when the payment began goes on: one that is switched off afterwards is still asked about the payments it took. */
    public function test_a_payment_keeps_its_account_when_another_is_assigned_and_when_its_own_is_off(): void
    {
        $account = $this->aMerchant(company: $this->company, gateway: 'stripe', secrets: $this->keysOf(gateway: 'stripe'));
        $assignment = $this->itIsAssigned(account: $account, currency: 'AED');
        $this->isOffered(market: 'AE', gateway: 'stripe');
        $this->isGoverned(gateway: 'stripe', market: 'AE');
        $payment = $this->aPaymentFor(currency: 'AED', amount: 100, gateway: 'stripe');
        $this->inStorefront('AE', static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));

        $assignment->update(['is_on' => false]);
        $account->forceFill(['status' => false])->save();
        $this->forgetWhatWasRemembered();

        $used = app(AccountOfThePayment::class)->of(gateway: 'stripe', payment: PaymentRequest::query()->findOrFail($payment->id));
        $this->assertSame($account->id, $used instanceof AccountInUse ? $used->id : $used);

        PaymentGatewayAccount::query()->whereKey($account->id)->delete();
        $this->forgetWhatWasRemembered();
        $this->assertSame(WhoseAccount::NobodysToUse, app(AccountOfThePayment::class)->of(gateway: 'stripe', payment: PaymentRequest::query()->findOrFail($payment->id)));
    }

    public function test_a_my_fatoorah_account_that_serves_another_shop_is_called_at_its_own_country(): void
    {
        $account = $this->aMerchant(company: $this->aCompanyIn('SA'), country: 'SA', gateway: 'fatoorah', environment: 'live', secrets: $this->keysOf(gateway: 'fatoorah'));
        $connections = app(CompanyConnection::class);

        $inAnotherShop = $connections->of(account: $account, country: 'KW');

        $this->assertInstanceOf(GatewayConfig::class, $inAnotherShop);
        $this->assertSame($connections->of(account: $account)->baseUrl, $inAnotherShop->baseUrl);
        $this->assertSame(['KW', 'KWD'], [$inAnotherShop->country, $inAnotherShop->currency]);

        Http::fake(['*' => Http::response(['IsSuccess' => true, 'Data' => []])]);
        app(MyFatoorahClient::class)->get(config: $inAnotherShop, endpointKey: 'payment_methods');
        Http::assertSent(static fn (Request $sent): bool => str_starts_with($sent->url(), AccountHosts::baseUrlFor(country: 'SA', environment: 'live') . '/'));
        $this->assertNotSame(AccountHosts::baseUrlFor(country: 'KW', environment: 'live'), $inAnotherShop->baseUrl);
    }

    public function test_moving_a_market_keeps_the_gateway_on_its_page_and_taking_it_back_restores_it(): void
    {
        config(['gcc.storefronts.payment_accounts.gateways' => [...$this->shippedGatewayList, 'stripe']]);
        $this->theShopHasOn(gateway: 'stripe');
        $account = $this->anAccountFor(country: 'AE', secrets: $this->keysOf(gateway: 'stripe'), gateway: 'stripe');
        $asked = new MoveAsked(gateway: 'stripe', market: 'AE', owner: $this->company->id);
        $before = $this->decide($this->aContext('AE', $this->company, 'AED'))->offerOf('stripe');
        $this->assertNotNull($before);
        $this->assertSame([], app(MovesAGateway::class)->plan($asked)->problems);

        app(MovesAGateway::class)->move(asked: $asked, by: 7);
        $this->assertSame($account->id, $this->decide($this->aContext('AE', $this->company, 'AED'))->offerOf('stripe')?->accountId);

        app(MovesAGateway::class)->takeBack(gateway: 'stripe', market: 'AE', by: 7);
        $this->assertEquals($before, $this->decide($this->aContext('AE', $this->company, 'AED'))->offerOf('stripe'));
    }

    /** An add-on whose code is absent has an address in the catalogue, and a payment sent there would be lost. */
    public function test_an_add_on_whose_code_is_absent_is_never_offered_though_it_has_an_account_and_an_assignment(): void
    {
        foreach (array_keys(GatewaysThatStood::ADDONS) as $gateway) {
            $fields = array_map(static fn ($field): string => $field->name, app(PaymentConnectors::class)->describe($gateway)->fields);
            $keys = array_fill_keys([...$fields, ...GatewayAccountSecrets::neededToTakePayments(gateway: $gateway)], 'made-up');
            $account = $this->aMerchant(company: $this->company, gateway: $gateway, secrets: $keys);
            $this->itIsAssigned(account: $account, currency: 'AED');
            $this->isOffered(market: 'AE', gateway: $gateway);
            $this->isGoverned(gateway: $gateway, market: 'AE');

            $this->assertNull($this->decide($this->aContext('AE', $this->company, 'AED'))->offerOf($gateway), $gateway);
        }
    }

    /** Every gateway the engine may hand a payment to has an address of its own here and is among those tried above. */
    public function test_every_gateway_that_may_be_governed_is_tried_here(): void
    {
        $mayBe = array_filter(
            iterator_to_array((new GatewaysThatStood())->gateways(), false),
            static fn (GatewayDescription $gateway): bool => $gateway->can(PaymentCapability::START)
                && $gateway->can(PaymentCapability::SEVERAL_ACCOUNTS)
                && isset(PaymentGatewayCatalog::startRoutes()[$gateway->key]),
        );

        $this->assertEqualsCanonicalizing(
            array_keys(self::gateways()),
            array_map(static fn (GatewayDescription $gateway): string => $gateway->key, $mayBe),
        );
    }

    /** With the ways to pay its description names, as a move writes them. */
    private function itIsAssigned(PaymentGatewayAccount $account, string $currency): PaymentAccountAssignment
    {
        $methods = app(PaymentConnectors::class)->describe($account->gateway)->methods;

        return $this->anAssignment(account: $account, market: 'AE', company: $this->company, currency: $currency, instead: [
            'methods' => array_column($methods === [] ? PaymentMethodKind::cases() : $methods, 'value'),
        ]);
    }

    /** @return array<string, string> */
    private function keysOf(string $gateway, string $merchant = 'one'): array
    {
        $names = GatewayAccountSecrets::neededToTakePayments(gateway: $gateway);

        return array_combine($names, array_map(static fn (string $name): string => "{$merchant}-{$name}", $names));
    }

    private function theShopHasOn(string $gateway): void
    {
        $values = json_encode(['gateway' => $gateway, 'mode' => 'test', 'status' => 1, 'api_key' => 'shop', 'published_key' => 'shop']);
        DB::table('addon_settings')->insert([
            'id' => "the-{$gateway}-of-the-shop", 'key_name' => $gateway, 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'live_values' => $values, 'test_values' => $values,
        ]);
        $this->forgetWhatWasRemembered();
    }
}
