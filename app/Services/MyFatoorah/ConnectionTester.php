<?php

namespace App\Services\MyFatoorah;

use App\Models\PaymentGatewayAccount;

/**
 * The admin panel's "test connection" button, and the same test of one company's own account
 * (`myfatoorah:test-account`).
 *
 * Deliberately a READ: `GET /v3/payment-methods` proves the API key is valid, is for the right country
 * and has permission, and it returns the catalogue of methods the account can actually take — which is
 * the other thing an operator wants to see. Creating a test invoice would prove the same thing while
 * leaving litter in the merchant's dashboard, and on a live account it would be a real invoice.
 *
 * The result is stored per mode, so testing the sandbox key never overwrites what we know about live, and
 * a company's beside its own account (ConnectionFacts), so it is never read as the platform's or as
 * another company's.
 */
class ConnectionTester
{
    public function __construct(
        private readonly GatewayConfigRepository $configRepo,
        private readonly PaymentMethodCatalog $catalog,
        private readonly GatewayAvailability $availability,
        private readonly CompanyConnection $companies,
        private readonly ConnectionFacts $facts,
    ) {
    }

    /**
     * Test the platform's own account in one mode.
     *
     * @return array{ok: bool, message: string, methods: list<array<string,mixed>>}
     */
    public function test(string $mode): array
    {
        return $this->run(connection: $this->configRepo->forMode($mode));
    }

    /**
     * Test one company's own account, on its own host and with its own key.
     *
     * An account that cannot be called at all is answered with the reason and nothing is recorded on it: no connection was tested.
     *
     * @return array{ok: bool, message: string, methods: list<array<string,mixed>>}
     */
    public function testAccount(PaymentGatewayAccount $account): array
    {
        $connection = $this->companies->of(account: $account);

        return $connection instanceof AccountRefused
            ? ['ok' => false, 'message' => $connection->sentence(), 'methods' => []]
            : $this->run(connection: $connection);
    }

    /**
     * @return array{ok: bool, message: string, methods: list<array<string,mixed>>}
     */
    private function run(GatewayConfig $connection): array
    {
        if (!$this->availability->environmentEnabled()) {
            // No outbound call while the kill switch is off, not even a read.
            return $this->failed(
                connection: $connection,
                message: 'MyFatoorah is switched off for this deployment (MYFATOORAH_ENABLED), so no connection test was made.',
            );
        }

        if (!$connection->hasApiKey()) {
            return $this->failed(connection: $connection, message: 'No API key is saved for ' . $connection->mode . ' mode.');
        }

        $result = $this->catalog->refreshFor(connection: $connection);

        if (!$result['ok']) {
            return $this->failed(connection: $connection, message: (string) ($result['error'] ?? 'The connection test failed.'));
        }

        $methods = $result['methods'];
        $currency = $connection->currency;

        // A key that works but an account that cannot settle in the currency its payments are in is a
        // problem worth naming now rather than at the first checkout.
        $currencies = array_values(array_unique(array_filter(array_column($methods, 'currency'))));
        $supportsCurrency = $currencies === [] || in_array($currency, $currencies, true);

        $message = $supportsCurrency
            ? 'Connected. ' . count($methods) . ' payment method(s) are enabled on this MyFatoorah account.'
            : 'Connected, but this account reports no ' . $currency . ' payment methods. Ask MyFatoorah to enable ' . $currency . '.';

        $this->facts->tested(
            connection: $connection,
            ok: $supportsCurrency,
            message: $message,
            accountStatus: $supportsCurrency ? 'active' : 'currency_not_enabled',
        );

        return ['ok' => $supportsCurrency, 'message' => $message, 'methods' => $methods];
    }

    /**
     * @return array{ok: false, message: string, methods: array{}}
     */
    private function failed(GatewayConfig $connection, string $message): array
    {
        $this->facts->tested(connection: $connection, ok: false, message: $message);

        return ['ok' => false, 'message' => $message, 'methods' => []];
    }
}
