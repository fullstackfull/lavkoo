<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use App\Services\Payments\Local\Paymera\PaymeraConnector;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use Illuminate\Support\Facades\Http;

/** Shops of the engine's world that collect through Paymob, Paymera and MTN Cash, beside {@see BuildsPaymentEngineWorld}. Every name and key is made up. */
trait OpensLocalAccounts
{
    protected string $mtnKey = '';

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

    protected function anMtnTerminal(string $coins = '100'): SimulatedMtnCash
    {
        $this->connectors(app(MtnCashConnector::class));
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $key);
        $this->mtnKey = $key;
        $mtn = SimulatedMtnCash::open($key, 'TERM-1');
        $this->aLocalShop(
            market: 'SY',
            currency: 'SYP',
            gateway: MtnCashConnector::KEY,
            merchant: 'TERM-1',
            secrets: ['terminal_id' => 'TERM-1', 'api_url' => SimulatedMtnCash::ADDRESS, 'private_key' => $key, 'currency_fractional' => $coins],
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
        Http::preventStrayRequests();
        $paymob = SimulatedPaymob::open();
        foreach ($this->paymobShops() as $place => $shop) {
            $paymob->merchant(...$shop);
            [$market, $region] = explode(' ', $place);
            $number = array_key_first($shop['integrations']);
            $this->aLocalShop(market: $market, currency: $shop['integrations'][$number]['currency'], gateway: PaymobConnector::KEY, merchant: $shop['id'], secrets: [
                'public_key' => str_replace('_sk_', '_pk_', $shop['secret']), 'secret_key' => $shop['secret'], 'api_key' => $shop['api'], 'hmac' => $shop['hmac'], 'integration_id' => (string) $number,
            ], facts: ['region' => $region]);
        }

        return $paymob;
    }

    /** @return array<string, array{id: string, host: string, secret: string, api: string, hmac: string, integrations: array<int, array{currency: string, live: bool}>}> by market and region */
    protected function paymobShops(): array
    {
        return [
            'EG egypt' => ['id' => '501', 'host' => 'https://accept.paymob.com', 'secret' => 'egy_sk_test_1', 'api' => 'api-egy', 'hmac' => 'hmac-egy', 'integrations' => [11 => ['currency' => 'EGP', 'live' => false]]],
            'SA saudi_arabia' => ['id' => '601', 'host' => 'https://ksa.paymob.com', 'secret' => 'sau_sk_test_1', 'api' => 'api-sau', 'hmac' => 'hmac-sau', 'integrations' => [31 => ['currency' => 'SAR', 'live' => false]]],
        ];
    }
}
