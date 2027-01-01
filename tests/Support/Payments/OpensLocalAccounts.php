<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use App\Services\Payments\Local\Paymera\PaymeraConnector;
use App\Services\Payments\Local\Paymob\PaymobConnector;

/** Shops of the engine's world that collect through Paymob, Paymera and MTN Cash, beside {@see BuildsPaymentEngineWorld}. Every name and key is made up. */
trait OpensLocalAccounts
{
    /** @param array<string, string> $secrets @param array<string, mixed> $facts */
    protected function aLocalShop(string $market, string $currency, string $gateway, string $merchant, array $secrets, array $facts = [], array $methods = [PaymentMethodKind::CARD]): PaymentGatewayAccount
    {
        $this->aCurrency(code: $currency, rate: 1);
        config(["gcc.storefronts.countries.{$market}" => ['path' => strtolower($market), 'currency' => $currency, 'active' => true, 'name' => $market, 'timezone' => 'UTC']]);
        $company = $this->aCompanyIn($market);
        $account = $this->aMerchant(company: $company, country: $market, gateway: $gateway, merchant: $merchant, secrets: $secrets, facts: $facts);
        $this->anAssignment(account: $account, market: $market, company: $company, currency: $currency, instead: ['methods' => array_column($methods, 'value')]);
        $this->isOffered(market: $market, gateway: $gateway);
        $this->isGoverned(gateway: $gateway, market: $market);

        return $account;
    }

    protected function anMtnTerminal(): SimulatedMtnCash
    {
        $this->connectors(app(MtnCashConnector::class));
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $key);
        $mtn = SimulatedMtnCash::open($key, 'TERM-1');
        $this->aLocalShop(
            market: 'SY',
            currency: 'SYP',
            gateway: MtnCashConnector::KEY,
            merchant: 'TERM-1',
            secrets: ['terminal_id' => 'TERM-1', 'api_url' => SimulatedMtnCash::ADDRESS, 'private_key' => $key, 'currency_fractional' => '100'],
            methods: [PaymentMethodKind::MOBILE_WALLET],
        );

        return $mtn;
    }

    /** @param array<string, string> $instead */
    protected function aPaymeraTerminal(array $instead = []): SimulatedPaymera
    {
        $this->connectors(app(PaymeraConnector::class));
        $paymera = SimulatedPaymera::open(['T-1' => 'Bearer made-up-token']);
        $this->aLocalShop(market: 'SY', currency: 'SYP', gateway: PaymeraConnector::KEY, merchant: 'T-1', secrets: [
            'terminal_id' => 'T-1', 'token' => 'made-up-token', 'secret_key' => 'made-up-secret', 'terminal_currency' => 'SYP',
            'terminal_unit' => 'whole', 'unit_proof' => 'a letter that does not exist', ...$instead,
        ]);

        return $paymera;
    }

    /** One merchant in Egypt and one in Saudi Arabia, each at the host of its own region. */
    protected function paymobInEgyptAndSaudiArabia(): SimulatedPaymob
    {
        $this->connectors(app(PaymobConnector::class));
        $paymob = SimulatedPaymob::open();
        $shops = [
            ['EG', 'EGP', 'egypt', '501', 'https://accept.paymob.com', 'egy', 11],
            ['SA', 'SAR', 'saudi_arabia', '601', 'https://ksa.paymob.com', 'sau', 31],
        ];
        foreach ($shops as [$market, $currency, $region, $merchant, $host, $prefix, $integration]) {
            $paymob->merchant($merchant, $host, $prefix . '_sk_test_1', 'api-' . $prefix, 'hmac-' . $prefix, [$integration => ['currency' => $currency, 'live' => false]]);
            $this->aLocalShop(market: $market, currency: $currency, gateway: PaymobConnector::KEY, merchant: $merchant, secrets: [
                'public_key' => $prefix . '_pk_test_1', 'secret_key' => $prefix . '_sk_test_1', 'api_key' => 'api-' . $prefix, 'hmac' => 'hmac-' . $prefix, 'integration_id' => (string) $integration,
            ], facts: ['region' => $region]);
        }

        return $paymob;
    }
}
