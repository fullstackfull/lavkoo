<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\BnplPaymentAttempt;
use App\Models\LegalEntity;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayMove;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\Bnpl\Connectors\DeemaConnector;
use App\Services\Payments\Bnpl\Connectors\MadfuConnector;
use App\Services\Payments\Bnpl\Connectors\TabbyConnector;
use App\Services\Payments\Bnpl\Connectors\TamaraConnector;
use App\Services\Payments\Bnpl\Connectors\TalyConnector;
use App\Services\Payments\Bnpl\Providers\TabbyProvider;
use App\Services\Payments\Bnpl\Providers\TamaraProvider;
use App\Services\Payments\Engine\Abilities\GatewayAbilities;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\GatewayAbility;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\GatewayAccountSecrets;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsAPayLaterCheckout;

/**
 * The checkout of six storefronts that customers run, with the engine choosing the account and Tabby and Tamara simulated behind it. Two companies and two
 * platforms at the same moment, which is what one release has to hold.
 */
trait BuildsAPayLaterShop
{
    use BuildsAPayLaterCheckout, BuildsPaymentEngineWorld {
        BuildsPaymentEngineWorld::anAttempt insteadof BuildsAPayLaterCheckout;
        BuildsPaymentEngineWorld::inStorefront insteadof BuildsAPayLaterCheckout;
    }

    protected const SAID_BETWEEN_US = 'said-between-us';

    /** @var array<string, int> the one product of each storefront of this world */
    private const PRODUCTS = ['SA' => 1, 'AE' => 2, 'KW' => 3, 'BH' => 5, 'OM' => 6];

    private const COUNTRIES = ['SA' => 'Saudi Arabia', 'AE' => 'United Arab Emirates', 'KW' => 'Kuwait', 'BH' => 'Bahrain', 'OM' => 'Oman'];

    private const PHONES = ['SA' => '0551234567', 'AE' => '+971501234567', 'KW' => '+96550001234', 'BH' => '+97336001234', 'OM' => '+96892001234'];

    private const PAGES = [
        'tabby' => 'https://checkout.tabby.', 'tamara' => 'https://checkout.tamara.co/', 'deema' => 'https://sandbox-pay.deema.me/',
        'madfu' => 'https://checkout-staging.madfu.com.sa/', 'taly' => 'https://www.dev-taly.io/checkout/',
    ];

    protected SimulatedTabby $tabby;

    protected SimulatedTamara $tamara;

    protected SimulatedInstalments $instalments;

    protected function openThePayLaterShop(): void
    {
        $this->buildAPayLaterCheckout();
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_methods')->insert(['creator_id' => 1, 'creator_type' => 'admin', 'title' => 'Courier', 'cost' => 25, 'status' => 1]);
        $this->createInvoicePageTables();
        $this->createOrderScreenTables();
        $this->createRefundWorld();
        $this->runOrderMoneyRowCurrencyMigration();
        $this->buildAuditLogTable();

        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', static function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            foreach (['key_name', 'settings_type', 'live_values', 'test_values', 'additional_data'] as $column) {
                $table->text($column)->nullable();
            }
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->timestamps();
        });
        $this->installTheCompanyAndAccountTables();
        foreach (self::MIGRATIONS as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
        $this->installTheTablesOfTheEngine();
        $this->turnCompanyAccountsOn();
        foreach (['tabby', 'tamara'] as $gateway) {
            app()->offsetUnset("bnpl.provider.{$gateway}");
        }
        app()->bind('bnpl.provider.tabby', TabbyProvider::class);
        app()->bind('bnpl.provider.tamara', TamaraProvider::class);
        $this->theConnectorsAreRegistered();

        $this->tabby = new SimulatedTabby();
        $this->tamara = new SimulatedTamara();
        $this->instalments = new SimulatedInstalments();
        Http::preventStrayRequests();
        Http::fake(fn (Sent $request) => $this->tabby->answers($request) ?? $this->tamara->answers($request) ?? $this->instalments->answers($request));
    }

    /** As at the start of a process: each gateway is described once in it. */
    protected function theConnectorsAreRegistered(): void
    {
        $this->connectors(...array_map(app(...), [TabbyConnector::class, TamaraConnector::class, DeemaConnector::class, MadfuConnector::class, TalyConnector::class]));
    }

    /** A merchant of Tabby on the platform of its region, and a key that says for which environment it is. */
    protected function aTabbyMerchant(LegalEntity $company, string $region, string $environment = 'test', ?string $key = null, ?string $code = null, ?string $worksIn = null): PaymentGatewayAccount
    {
        $worksIn ??= $region;
        $key ??= "sk_{$environment}_of-" . strtolower($region);
        $this->tabby->merchant(region: $region, key: $key);

        return $this->aMerchant(company: $company, country: $region, gateway: 'tabby', merchant: $code ?? "lavkoo_{$region}", environment: $environment, secrets: [
            'secret_key' => $key, 'merchant_id' => $code ?? "lavkoo_{$region}", GatewayAccountSecrets::WEBHOOK_SECRET => self::SAID_BETWEEN_US . $worksIn,
        ], facts: ['region' => strtolower($region), 'merchant_country' => $worksIn]);
    }

    protected function aTamaraMerchant(LegalEntity $company, string $country, string $environment = 'test', ?string $key = null, ?string $code = null): PaymentGatewayAccount
    {
        $key ??= "token-of-{$country}-{$environment}";
        $this->tamara->merchant(environment: $environment, key: $key);

        return $this->aMerchant(company: $company, country: $country, gateway: 'tamara', merchant: $code ?? "tamara-{$country}", environment: $environment, secrets: [
            'api_key' => $key, GatewayAccountSecrets::WEBHOOK_SECRET => self::SAID_BETWEEN_US . $country,
        ], facts: ['merchant_country' => $country]);
    }

    /** What a person writes in the panel: a country that the provider says it works in, with the page that says so. @param list<string> $countries of the order */
    protected function isProvedInThePanel(string $gateway, string $country, string $currency, string $protocol, ?string $region = null, array $countries = [], ?string $provedOn = '2026-12-31'): GatewayAbility
    {
        return app(GatewayAbilities::class)->write(ability: new GatewayAbility(
            gateway: $gateway,
            country: $country,
            region: $region,
            orderCountries: $countries ?: [$country],
            currencies: array_fill_keys(explode(' ', $currency), []),
            channels: array_column(PaymentChannel::cases(), 'value'),
            protocol: $protocol,
            source: 'A letter of the provider',
            provedOn: $provedOn,
        ), by: 1, approvedBy: 2);
    }

    /** What the panel does: the account takes this currency in this market, and the gateway is on there. @param array<string, mixed> $instead */
    protected function takes(PaymentGatewayAccount $account, string $market, LegalEntity $company, string $currency, array $instead = []): void
    {
        $this->anAssignment(account: $account, market: $market, company: $company, currency: $currency, instead: ['methods' => [PaymentMethodKind::PAY_LATER->value], ...$instead]);
        PaymentGatewayOffer::query()->firstOrCreate(
            ['gateway' => $account->gateway, 'market' => $market],
            ['is_on' => true, 'environment' => $account->environment],
        );
        if (in_array($account->gateway, ['tabby', 'tamara'], true) && !PaymentGatewayMove::query()->where(['gateway' => $account->gateway, 'market' => $market])->exists()) {
            $this->isGoverned(gateway: $account->gateway, market: $market);
        }
    }

    /** The start of a payment in the app for the one basket of this storefront, as the app sends it. */
    protected function asksToPayLater(string $gateway, string $market, ?User $customer = null, ?string $deliverTo = null): TestResponse
    {
        $customer ??= $this->makeCustomer();
        $customer->forceFill(['phone' => self::PHONES[$market]])->save();
        $this->fillTheCartFrom(customer: $customer, country: $market, productId: self::PRODUCTS[$market]);
        $address = $this->makeLegacyAddress($customer->id, overrides: ['country' => self::COUNTRIES[$deliverTo ?? $market], 'phone' => self::PHONES[$deliverTo ?? $market]]);

        return $this->startInTheApp($customer, $market, ['payment_method' => $gateway, 'address_id' => $address->id]);
    }

    /** A customer who is on the page of the provider. */
    protected function goesToTheProvider(string $gateway, string $market): Attempt
    {
        $this->asksToPayLater(gateway: $gateway, market: $market)->assertOk();
        $row = PaymentAttempt::query()->latest('created_at')->latest('id')->firstOrFail();
        $page = $this->get(route(StartsAPayment::START, ['attempt' => $row->id]));
        $this->assertStringStartsWith(self::PAGES[$gateway], (string) $page->headers->get('location'), json_encode(DB::table('payment_attempt_events')->where('attempt_id', $row->id)->get()));

        return $row->refresh()->toAttempt();
    }

    /** The provider writes to the address of this account, with the account's own proof of who it is. */
    protected function notifies(PaymentGatewayAccount $account, Attempt $attempt, ?string $secret = null): ?Attempt
    {
        $secret ??= self::SAID_BETWEEN_US . $account->merchant_country;
        $connector = app(PaymentConnectors::class)->connector($account->gateway);
        $delivery = $account->gateway === 'tabby'
            ? $this->aTabbyDelivery(attempt: $attempt, secret: $secret)
            : $this->aTamaraDelivery(attempt: $attempt, secret: $secret);

        if (!$connector->vouchesFor(account: app(MerchantAccounts::class)->open(account: $account), notification: $delivery)) {
            return null;
        }

        return app(AsksTheProvider::class)->hearANotice(account: $account, notice: $connector->noticeOf(notification: $delivery));
    }

    /** The customer agreed, and the provider said so. */
    protected function isPromised(PaymentGatewayAccount $account, Attempt $attempt): BnplPaymentAttempt
    {
        ($account->gateway === 'tabby' ? $this->tabby : $this->tamara)->agrees($attempt->id);
        $this->notifies(account: $account, attempt: $attempt);

        return BnplPaymentAttempt::query()->where('external_identifier', $attempt->id)->firstOrFail();
    }

    protected function paymentOf(Attempt $attempt): PaymentRequest
    {
        return PaymentRequest::query()->findOrFail($attempt->paymentRequestId);
    }

    private function aTabbyDelivery(Attempt $attempt, string $secret): Request
    {
        $payment = $this->tabby->payments[$this->tabby->idOf($attempt->id)];
        $delivery = Request::create('https://shop.example/notified', 'POST', content: json_encode(['id' => $payment['id'], 'status' => strtolower($payment['status']), 'order' => $payment['order']]));
        $delivery->headers->set('Content-Type', 'application/json');
        $delivery->headers->set(TabbyProvider::NOTIFICATION_HEADER, $secret);

        return $delivery;
    }

    private function aTamaraDelivery(Attempt $attempt, string $secret): Request
    {
        $part = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $signed = $part('{"alg":"HS256","typ":"JWT"}') . '.' . $part(json_encode(['iss' => 'Tamara', 'exp' => now()->getTimestamp() + 300]));
        $order = $this->tamara->orders[$this->tamara->idOf($attempt->id)];
        $delivery = Request::create('https://shop.example/notified', 'POST', content: json_encode(['order_id' => $order['order_id'], 'order_reference_id' => $attempt->id, 'event_type' => 'order_' . $order['status']]));
        $delivery->headers->set('Content-Type', 'application/json');
        $delivery->headers->set('Authorization', "Bearer {$signed}." . $part(hash_hmac('sha256', $signed, $secret, true)));

        return $delivery;
    }
}
