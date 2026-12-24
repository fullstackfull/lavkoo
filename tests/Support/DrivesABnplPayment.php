<?php

namespace Tests\Support;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplPaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\GatewayAccountWriter;
use App\Services\Payments\ThreeDecimalGateways;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Payments\Bnpl\ABnplProviderDouble;

/**
 * A buy-now-pay-later payment to drive: the switch on for this test, a provider bound the way an adapter is bound, a payment row as
 * the checkout writes one, and an attempt at whatever point of its life a test starts from.
 */
trait DrivesABnplPayment
{
    use BuildsBnplSchema;

    /** The path exists in this test. Shipped configuration is `off`, and BnplShipsClosedTest is what pins that. */
    protected function buyNowPayLaterIsPrepared(): void
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);
    }

    /**
     * Bound under the key an adapter is bound under, so what runs is what will run the day there is one; and listed as a gateway somebody has verified
     * for a currency of three decimals, which no gateway takes a dinar without.
     */
    protected function aProvider(string $gateway = 'tabby'): ABnplProviderDouble
    {
        $provider = new ABnplProviderDouble(gateway: $gateway);
        app()->instance("bnpl.provider.{$gateway}", $provider);
        config([ThreeDecimalGateways::SETTING => array_values(array_unique([...(array) config(ThreeDecimalGateways::SETTING), $gateway]))]);

        return $provider;
    }

    /** The installation of a day on which nothing speaks to this provider: neither the double nor the adapter the application binds. */
    protected function nothingSpeaksToTheProvider(string $gateway = 'tabby'): void
    {
        app()->offsetUnset("bnpl.provider.{$gateway}");
    }

    /** What a provider answers in writing about one market: the cell of the register, and the amounts it takes there. The figures are nobody's own. */
    protected function theProviderConfirmed(string $country, string $currency, string $minimum, string $maximum, string $gateway = 'tabby'): void
    {
        config([
            "gcc.payments.capabilities.gateways.{$gateway}.{$country}" => [
                'confirmed' => true,
                'provider' => 'a provider who confirmed in writing',
                'confirmed_on' => '2026-11-01',
                'currencies' => [$currency],
                'methods' => [BnplMode::METHOD],
            ],
            "gcc.payments.bnpl.amount_ranges.{$gateway}.{$country}.{$currency}" => ['minimum' => $minimum, 'maximum' => $maximum],
        ]);
    }

    /** The same, kept with the company's own account the way the panel keeps it. */
    protected function theProviderConfirmedFor(PaymentGatewayAccount $account, string $currency, string $minimum, string $maximum): void
    {
        app(GatewayAccountWriter::class)->recordAgreement(account: $account, currency: $currency, agreed: [
            'minimum' => $minimum,
            'maximum' => $maximum,
            'confirmed_by' => 'a provider who confirmed in writing',
            'confirmed_on' => '2026-11-01',
            'reference' => null,
        ]);
    }

    /** One storefront's own merchant account with the provider, in the table the real migrations make and written by the writer production has. */
    protected function anAccountWithTheProvider(
        string $country,
        string $gateway = 'tabby',
        bool $active = true,
        string $environment = 'test',
    ): PaymentGatewayAccount {
        if (!Schema::hasTable('payment_gateway_accounts')) {
            foreach ([
                '2026_11_27_100000_create_legal_entities_table.php',
                '2026_11_28_100000_create_payment_gateway_accounts_table.php',
                '2027_03_12_100000_keep_the_account_of_a_replaced_merchant.php',
                '2027_03_21_100000_keep_what_a_provider_agreed_to_on_its_account.php',
            ] as $migration) {
                (require database_path('migrations/' . $migration))->up();
            }
        }

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.payment_accounts.enabled' => true,
            'gcc.storefronts.payment_accounts.gateways' => [$gateway, ...array_diff((array) config('gcc.storefronts.payment_accounts.gateways'), [$gateway])],
        ]);

        $account = PaymentGatewayAccount::create([
            'storefront_country' => $country,
            'gateway' => $gateway,
            'environment' => $environment,
            'label' => "{$country} {$gateway} {$environment}",
            'webhook_path_token' => Str::random(48),
            'status' => $active,
        ]);
        app(GatewayAccountSecrets::class)->put(account: $account, secrets: ['secret_key' => "the {$environment} key of {$country}"]);
        app(GatewayAccountRegistry::class)->flush();

        return $account->refresh();
    }

    protected function dropTheAccountsWithTheProvider(): void
    {
        Schema::dropIfExists('payment_gateway_accounts');
        Schema::dropIfExists('legal_entities');
        app(GatewayAccountRegistry::class)->flush();
    }

    /** @param array<string, mixed> $overrides */
    protected function aPaymentRow(array $overrides = []): string
    {
        $row = $overrides + [
            'id' => (string) Str::uuid(),
            'payment_amount' => '100.000',
            'currency_code' => 'KWD',
            'payment_method' => 'tabby',
            'attribute' => 'order',
            'additional_data' => json_encode(['customer_id' => 7, 'is_guest' => 0]),
            'is_paid' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        DB::table('payment_requests')->insert($row);

        return $row['id'];
    }

    /** @param array<string, mixed> $overrides */
    protected function anAttempt(AttemptStatus $status = AttemptStatus::Pending, array $overrides = []): BnplPaymentAttempt
    {
        return BnplPaymentAttempt::query()->create($overrides + [
            'provider' => 'tabby',
            'payment_request_id' => $overrides['payment_request_id'] ?? $this->aPaymentRow(),
            'external_identifier' => 'ext-' . bin2hex(random_bytes(6)),
            'provider_reference' => 'prov-' . bin2hex(random_bytes(6)),
            'storefront_country' => 'KW',
            'requested_amount' => '100.000',
            'requested_currency' => 'KWD',
            'captured_amount' => '0',
            'refunded_amount' => '0',
            'status' => $status->value,
            'mode' => 'test',
        ]);
    }

    /** A promise the provider has already made, in a three-decimal currency unless told otherwise. */
    protected function anAuthorisedAttempt(string $amount = '100.000', string $currency = 'KWD', array $overrides = []): BnplPaymentAttempt
    {
        return $this->anAttempt(AttemptStatus::Authorised, $overrides + [
            'requested_amount' => $amount,
            'requested_currency' => $currency,
            'authorised_amount' => $amount,
            'authorised_currency' => $currency,
            'authorised_at' => now(),
        ]);
    }

    /** What the provider answers when it did what was asked. */
    protected function done(AttemptStatus $status = AttemptStatus::Captured, ?string $reference = null): BnplProviderOutcome
    {
        return new BnplProviderOutcome(status: $status, providerReference: $reference);
    }

    /** What the provider answers about the promise itself, which has to name the attempt's own figure to be believed. */
    protected function theProviderAuthorised(BnplPaymentAttempt $attempt, AttemptStatus $status = AttemptStatus::Authorised): BnplProviderOutcome
    {
        return new BnplProviderOutcome(
            status: $status,
            providerReference: $attempt->provider_reference,
            amount: $attempt->requested_amount,
            currency: $attempt->requested_currency,
        );
    }
}
