<?php

namespace Tests\Feature\MyFatoorah;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\Admin;
use App\Models\LegalEntity;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\MyFatoorah\GatewayAvailability;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\MyFatoorah\Money;
use App\Services\MyFatoorah\PaymentInitiationService;
use App\Services\MyFatoorah\RefundMoney;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\ThreeDecimalGateways;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Base for the tests of per-company gateway accounts on this gateway (D2-09): the tables from their real migrations, the registry switched on, and an
 * account of one company with a key, a secret and an address of its own, whose payments are in the currency of its own market.
 *
 * Shared by the notification-address tests, the admin-screen tests and the tests of the calls a payment makes, which need the same world and ask
 * different questions of it. Nothing is written by hand that production writes: the credentials go in through
 * App\Services\Payments\GatewayAccountSecrets, and the account rows come from the real migrations rather than from a schema invented here.
 */
abstract class CompanyAccountsTestCase extends MyFatoorahTestCase
{
    /**
     * The gateways config/gcc.php SHIPS as configurable per company, read before any test widens it.
     *
     * A server on the day the master flag is turned on is in exactly this configuration, so a test that wants to measure the shipped behaviour sets the
     * list back to this rather than to a list of its own.
     *
     * @var list<string>
     */
    protected array $shippedGatewayList = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->shippedGatewayList = array_values((array) config('gcc.storefronts.payment_accounts.gateways'));
    }

    protected function installTheCompanyAndAccountTables(): void
    {
        Schema::dropIfExists('payment_gateway_accounts');
        Schema::dropIfExists('legal_entities');

        foreach ([
            '2026_11_27_100000_create_legal_entities_table.php',
            '2026_11_28_100000_create_payment_gateway_accounts_table.php',
            '2027_02_21_143700_add_connection_facts_to_payment_gateway_accounts_table.php',
            '2027_03_12_100000_keep_the_account_of_a_replaced_merchant.php',
        ] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
    }

    protected function dropTheCompanyAndAccountTables(): void
    {
        Schema::dropIfExists('payment_gateway_accounts');
        Schema::dropIfExists('legal_entities');
        app(LegalEntityRegistry::class)->flush();
        app(GatewayAccountRegistry::class)->flush();
    }

    /** Six markets served, companies registered, and per-company accounts switched on for this gateway and for Paymob. */
    protected function turnCompanyAccountsOn(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.legal_entities.enabled' => true,
            'gcc.storefronts.payment_accounts.enabled' => true,
            'gcc.storefronts.payment_accounts.gateways' => [GatewayConfigRepository::KEY, 'paymob_accept'],
            'gcc.storefronts.countries.AE.active' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.countries.QA.active' => true,
            'gcc.storefronts.countries.BH.active' => true,
            'gcc.storefronts.countries.OM.active' => true,
        ]);
        $this->openTheMarketsOwnCurrencies();
        $this->flushTheAccountRegistries();
    }

    /**
     * The currencies of the six markets, opened for this gateway the way an operator opens them before an account of one of them sells: each storefront
     * charging in its own, each currency active on the platform, and the three-decimal ones counted to their own smallest coin when a payment is charged,
     * when it is compared and when it is refunded.
     *
     * The repository ships every one of those settings closed, and a test of what a closed one does closes it again for itself.
     */
    protected function openTheMarketsOwnCurrencies(): void
    {
        foreach (['AED', 'KWD', 'QAR', 'BHD', 'OMR'] as $code) {
            DB::table('currencies')->updateOrInsert(
                ['code' => $code],
                ['name' => $code, 'symbol' => $code, 'exchange_rate' => 1, 'status' => 1, 'updated_at' => now()],
            );
        }

        config([
            'gcc.storefronts.currency.enabled' => true,
            ThreeDecimalGateways::SETTING => [GatewayConfigRepository::KEY],
            Money::SWITCH => true,
            RefundMoney::EXACT_MINOR_UNIT_SWITCH => true,
        ]);
        GatewayAvailability::flushCurrencyCache();
    }

    protected function flushTheAccountRegistries(): void
    {
        app(LegalEntityRegistry::class)->flush();
        app(GatewayAccountRegistry::class)->flush();
    }

    /**
     * The operator's routes, opened to a master administrator.
     *
     * Who may open them -- the administrator's guard, the licence check, the staff country scope -- is measured by tests of their own, and those gates
     * are stood down here.
     */
    protected function anAdministratorIsSignedIn(): void
    {
        $this->installTheAdministratorTables();
        DB::table('admin_roles')->insert(['id' => 1, 'name' => 'Master Admin', 'module_access' => null, 'status' => 1]);
        DB::table('admins')->insert(['id' => 1, 'name' => 'Admin', 'email' => 'master@example.test', 'admin_role_id' => 1]);

        $this->withoutMiddleware([AdminMiddleware::class, ActivationCheckMiddleware::class, ScopeIntegrationsToStaffCountries::class]);
        $this->actingAs(Admin::findOrFail(1), 'admin');
    }

    protected function installTheAdministratorTables(): void
    {
        Schema::dropIfExists('admins');
        Schema::dropIfExists('admin_roles');

        Schema::create('admin_roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->text('module_access')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        Schema::create('admins', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedBigInteger('admin_role_id')->default(1);
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
    }

    /** The key an account of this market is given here. One per market, so a request says by its key whose merchant account it was sent as. */
    protected function theKeyOf(string $country): string
    {
        return strtolower($country) . '-merchant-key';
    }

    /** One company's own account. It holds the key of theKeyOf() unless it is asked to hold none. */
    protected function anAccountFor(
        string $country,
        ?string $webhookSecret,
        string $token,
        string $gateway = GatewayConfigRepository::KEY,
        string $environment = 'test',
        bool $holdsAKey = true,
    ): PaymentGatewayAccount {
        // A country has one company, whose test account and live account are two rows of one table.
        $company = LegalEntity::firstOrCreate(['country' => $country], [
            'legal_name' => "Lavkoo {$country} Trading Co.",
            'invoice_series_key' => "INV-{$country}",
            'status' => true,
        ]);

        $account = PaymentGatewayAccount::create([
            'storefront_country' => $country,
            'gateway' => $gateway,
            'environment' => $environment,
            'legal_entity_id' => (int) $company->id,
            'webhook_path_token' => $token,
            'status' => true,
        ]);

        app(GatewayAccountSecrets::class)->put(account: $account, secrets: [
            'api_key' => $holdsAKey ? $this->theKeyOf($country) : null,
            GatewayAccountSecrets::WEBHOOK_SECRET => $webhookSecret,
        ]);
        $this->flushTheAccountRegistries();

        return $account->refresh();
    }

    /** The currency of the market this account sells in, read where the application reads it. */
    protected function theCurrencyOf(PaymentGatewayAccount $account): string
    {
        return StorefrontResolver::fromConfig()->currencyOf((string) $account->storefront_country);
    }

    /**
     * A MyFatoorah attempt whose payment is stamped with THIS account, in the currency of its market.
     *
     * Both halves written by production: the stamp by App\Services\Payments\PaymentAccountBinding, the attempt by the real initiation service.
     */
    protected function anAttemptStampedWith(PaymentGatewayAccount $account): MyFatoorahPaymentAttempt
    {
        $payment = $this->aPaymentStampedWith($account);
        app(PaymentInitiationService::class)->start(PaymentRequest::find($payment));

        return MyFatoorahPaymentAttempt::query()->where('payment_request_id', $payment)->firstOrFail();
    }

    /** A payment of this account's market, in its currency and stamped with the account, that nobody has started yet. */
    protected function aPaymentStampedWith(PaymentGatewayAccount $account, array $overrides = []): string
    {
        return $this->makePaymentRequest(array_merge([
            'currency_code' => $this->theCurrencyOf($account),
            'additional_data' => $this->stampedForTheMarketOf($account, gateway: (string) $account->gateway),
        ], $overrides));
    }

    /**
     * The additional data a payment of this account's market carries, written by the production writer inside that market's storefront.
     *
     * App\Services\Payments\PaymentAccountBinding is the same writer every gateway's payment goes through (App\Traits\Payment::generate_link calls
     * it), so the stamp these tests rest on is the one production writes and not a shape invented here.
     */
    protected function stampedForTheMarketOf(PaymentGatewayAccount $account, string $gateway = GatewayConfigRepository::KEY): string
    {
        $stamped = $this->theProductionWriterRunFor($account, gateway: $gateway);

        $this->assertSame(
            (int) $account->id,
            app(PaymentAccountBinding::class)->of(payment: ['additional_data' => $stamped])?->accountId,
            'the stamp the production writer produced names the account this payment is meant to belong to',
        );

        return $stamped;
    }

    /**
     * The same production writer run, with nothing assumed about whether it wrote a stamp.
     *
     * Separate from `stampedForTheMarketOf()` because a configuration in which the writer records NOTHING is a state worth measuring too — a gateway
     * the owner has not listed, a market with no account — and a helper that asserts a stamp cannot be used to measure its absence.
     */
    protected function theProductionWriterRunFor(PaymentGatewayAccount $account, string $gateway = GatewayConfigRepository::KEY): string
    {
        return (string) json_encode(StorefrontResolver::fromConfig()
            ->context(explicitChoice: (string) $account->storefront_country)
            ->serve(fn (): array => app(PaymentAccountBinding::class)->record(
                additionalData: ['customer_id' => 7, 'order_note' => null],
                gateway: $gateway,
                currencyCode: $this->theCurrencyOf($account),
            )));
    }
}
