<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\LegalEntity;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayMove;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\ConnectorRegistry;
use App\Services\Payments\Engine\Contracts\DescribesGateways;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\Data\RoutingExclusion;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\SettlesAConfirmedPayment;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\BuildsCompanyGatewayAccounts;

/**
 * Shops, companies, accounts and assignments of the payments engine, on the tables its real migrations make, with a connector of a provider that does not
 * exist. Every part may use it: a test of a part says which connectors there are, and starts, reads and settles through the code customers run.
 *
 * Call `buildThePaymentEngineWorld()` in setUp() and `dropThePaymentEngineWorld()` in tearDown().
 */
trait BuildsPaymentEngineWorld
{
    use BuildsCompanyGatewayAccounts;

    private const MIGRATIONS = [
        '2026_11_23_100000_create_wallet_top_ups_table.php',
        '2026_11_23_100001_create_gateway_confirmations_table.php',
        '2026_12_02_100000_create_payment_routing_rules_table.php',
        '2026_12_31_100000_add_storefront_to_payment_routing_rules.php',
        '2027_03_08_100100_carry_three_decimals_and_a_currency_on_payment_routing_limits.php',
        '2027_04_02_100000_create_payment_follow_ups_table.php',
        '2027_04_03_100100_create_checkout_holds_table.php',
    ];

    private const ENGINE_TABLES = [
        'payment_account_assignments', 'payment_seller_appointments', 'payment_collection_mandates', 'payment_gateway_offers', 'payment_settings_versions',
        'payment_gateway_moves', 'payment_gateway_stops', 'payment_attempts', 'payment_attempt_events', 'payment_attempt_refunds', 'payment_gateway_abilities',
        'payment_account_ways', 'payment_way_places', 'payment_attempt_decisions',
    ];

    protected FakeConnector $fake;

    protected function buildThePaymentEngineWorld(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            array_map(Schema::dropIfExists(...), [...self::ENGINE_TABLES, 'payment_routing_rules', 'payment_follow_ups', 'checkout_holds']);
        }
        $this->buildWalletTopUpWorld();
        $this->installTheCompanyAndAccountTables();
        Schema::table('orders', static function (Blueprint $table): void {
            $table->string('order_group_id')->default('def-order-group');
            $table->string('order_status')->default('pending');
            $table->string('storefront_country', 2)->nullable();
            $table->unsignedBigInteger('legal_entity_id')->nullable();
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->text('shipping_address_data')->nullable();
        });
        foreach (self::MIGRATIONS as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
        $this->installTheTablesOfTheEngine();
        $this->turnCompanyAccountsOn();
        $this->setting(type: 'digital_payment', value: json_encode(['status' => 1]));
        foreach (['AED' => 1.02, 'KWD' => 12.2, 'QAR' => 1.03] as $code => $rate) {
            $this->aCurrency(code: $code, rate: $rate);
        }
        $this->fake = new FakeConnector();
        $this->connectors($this->fake);
    }

    protected function installTheTablesOfTheEngine(): void
    {
        foreach (glob(database_path('migrations/2027_08_01_100*.php')) as $migration) {
            (require $migration)->up();
        }
        app()->forgetInstance(EngineTables::class);
    }

    protected function dropThePaymentEngineWorld(): void
    {
        array_map(Schema::dropIfExists(...), self::ENGINE_TABLES);
        $this->dropTheCompanyAndAccountTables();
    }

    /** These connectors and no others, and beside them what a list says of gateways that have none. */
    protected function connectors(PaymentConnector|GatewayDescription ...$known): void
    {
        $described = array_values(array_filter($known, static fn (object $one): bool => $one instanceof GatewayDescription));
        foreach ([RoutesPayments::class, PaymentAttempts::class] as $contract) {
            app()->forgetInstance(app()->getAlias($contract));
        }
        $this->forgetTheEngine();
        app()->instance(PaymentConnectors::class, new ConnectorRegistry(
            tagged: array_values(array_filter($known, static fn (object $one): bool => $one instanceof PaymentConnector)),
            described: [new class ($described) implements DescribesGateways {
                public function __construct(private readonly array $described)
                {
                }

                public function gateways(): array
                {
                    return $this->described;
                }
            }],
        ));
    }

    /**
     * An account of the new way that may take money at once: it holds its key, was verified and is on.
     *
     * @param array<string, mixed> $facts
     */
    protected function aMerchant(
        LegalEntity|int|null $company,
        string $country = 'AE',
        string $gateway = FakeConnector::KEY,
        ?string $merchant = null,
        string $environment = 'test',
        array $secrets = [FakeConnector::SECRET => 'a-made-up-key'],
        array $facts = [],
    ): PaymentGatewayAccount {
        $accounts = app(MerchantAccounts::class);
        $account = $accounts->add(
            gateway: $gateway,
            environment: $environment,
            country: $country,
            companyId: $company instanceof LegalEntity ? (int) $company->id : $company,
            externalMerchant: $merchant ?? 'M-' . Str::random(8),
            secrets: $secrets,
            facts: $facts,
        );

        return $accounts->switch(account: $accounts->verify(account: $account, by: 1), on: true);
    }

    /** @param array<string, mixed> $instead columns of the assignment */
    protected function anAssignment(PaymentGatewayAccount $account, string $market, LegalEntity|int|null $company, string $currency, array $instead = []): PaymentAccountAssignment
    {
        return PaymentAccountAssignment::query()->create([
            'account_id' => $account->id,
            'gateway' => $account->gateway,
            'market' => $market,
            'company_id' => $company instanceof LegalEntity ? (int) $company->id : (int) $company,
            'currency' => $currency,
            'channels' => array_column(PaymentChannel::cases(), 'value'),
            'methods' => [PaymentMethodKind::CARD->value],
            'priority' => 100,
            'is_on' => true,
            ...$instead,
        ]);
    }

    /** The gateway is on in this market. @param array<string, mixed> $instead columns of the row */
    protected function isOffered(string $market, string $gateway = FakeConnector::KEY, array $instead = []): PaymentGatewayOffer
    {
        return PaymentGatewayOffer::query()->create(['gateway' => $gateway, 'market' => $market, 'is_on' => true, 'environment' => 'test', ...$instead]);
    }

    /** The new way governs a gateway that ran another way before. */
    protected function isGoverned(string $gateway, string $market): PaymentGatewayMove
    {
        return PaymentGatewayMove::query()->create(['gateway' => $gateway, 'market' => $market, 'is_governed' => true, 'moved_at' => now()]);
    }

    /** One company, one account and one assignment in its own market, offered and ready. */
    protected function aShopThatCollects(string $market = 'AE', string $currency = 'AED', ?string $merchant = null): PaymentGatewayAccount
    {
        $company = LegalEntity::query()->where('country', $market)->first() ?? $this->aCompanyIn($market);
        $account = $this->aMerchant(company: $company, country: $market, merchant: $merchant);
        $this->anAssignment(account: $account, market: $market, company: $company, currency: $currency);
        $this->isOffered(market: $market);

        return $account;
    }

    protected function aContext(
        string $market,
        LegalEntity|int|null $company,
        string $currency,
        ?string $amount = '100.00',
        PaymentChannel $channel = PaymentChannel::WEB,
        ?string $gateway = null,
        ?string $deliverTo = null,
    ): PaymentContext {
        return new PaymentContext(
            market: $market,
            company: $company instanceof LegalEntity ? (int) $company->id : $company,
            currency: $currency,
            amount: $amount,
            channel: $channel,
            deliverTo: $deliverTo,
            gateway: $gateway,
        );
    }

    protected function decide(PaymentContext $context): RoutingDecision
    {
        return app(RoutesPayments::class)->decide($context);
    }

    /** @return list<string> */
    protected function offered(RoutingDecision $decision): array
    {
        return array_column($decision->offers, 'gateway');
    }

    /** @return array<string, string> account or gateway => reason */
    protected function reasons(RoutingDecision $decision): array
    {
        return array_column(array_map(
            static fn (RoutingExclusion $one): array => [(string) ($one->accountId ?? $one->gateway), $one->reason->value],
            $decision->excluded,
        ), 1, 0);
    }

    /**
     * A payment begun as every door begins one, and its attempt. `order` pays for an order that stands, `lines` for a basket of these cart lines; with
     * neither it is money for a wallet.
     *
     * @param list<int> $lines
     */
    protected function anAttempt(string $market = 'AE', string $currency = 'AED', float $amount = 100, ?int $order = null, array $lines = [], string $gateway = FakeConnector::KEY): Attempt
    {
        $payment = $this->aPaymentFor(currency: $currency, amount: $amount, order: $order, lines: $lines, gateway: $gateway);
        $this->inStorefront($market, static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));

        return app(PaymentAttempts::class)->ofPayment((string) $payment->id);
    }

    /** @param list<int> $lines */
    protected function aPaymentFor(string $currency, float $amount, ?int $order = null, array $lines = [], string $gateway = FakeConnector::KEY): PaymentRequest
    {
        $kept = array_map(static fn (int $line): array => ['row' => ['id' => $line, 'customer_id' => 1, 'is_guest' => 0]], $lines);
        $payment = new PaymentRequest();
        $payment->forceFill([
            'payer_id' => '1',
            'payment_amount' => $amount,
            'currency_code' => $currency,
            'payment_method' => $gateway,
            'payment_platform' => 'web',
            'success_hook' => CountsWhatWasPaidFor::HOOK,
            'failure_hook' => CountsWhatWasPaidFor::HOOK . '_not',
            'attribute' => $order === null ? 'add_funds_to_wallet' : 'order',
            'additional_data' => json_encode(array_filter(['order_id' => $order, 'basket' => $kept === [] ? null : ['groups' => [['cart_list' => $kept]]]])),
        ]);

        return $payment;
    }

    protected function anOrderOf(string $market, LegalEntity|int|null $company, float $amount = 100, string $status = 'pending'): int
    {
        return DB::table('orders')->insertGetId([
            'order_group_id' => 'G-' . Str::random(6), 'order_status' => $status, 'storefront_country' => $market,
            'legal_entity_id' => $company instanceof LegalEntity ? $company->id : $company, 'order_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function rowOf(Attempt $attempt): PaymentAttempt
    {
        return PaymentAttempt::query()->findOrFail($attempt->id);
    }

    /** What an engine service remembers belongs to the connectors it was made with. */
    private function forgetTheEngine(): void
    {
        foreach (glob(app_path('Services/Payments/Engine/{,*/}*.php'), GLOB_BRACE) as $file) {
            app()->forgetInstance('App\\' . str_replace([app_path() . '/', '/', '.php'], ['', '\\', ''], $file));
        }
        app()->forgetInstance(SettlesAConfirmedPayment::class);
    }
}
