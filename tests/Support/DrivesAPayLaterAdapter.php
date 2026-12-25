<?php

namespace Tests\Support;

use App\Models\BusinessSetting;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Bnpl\BnplAdapters;
use App\Services\Payments\Bnpl\BnplCustomer;
use App\Services\Payments\Bnpl\BnplDeliveryAddress;
use App\Services\Payments\Bnpl\BnplPaymentIntent;
use App\Services\Payments\Bnpl\BnplProvider;
use App\Services\Payments\Bnpl\BnplPurchase;
use App\Services\Payments\Bnpl\BnplPurchaseLine;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use DateTimeImmutable;
use Illuminate\Http\Client\Request as OutgoingRequest;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/**
 * One of the application's own pay-later adapters, spoken to through a company's stored account, with the provider's answers written by the test in
 * the shape its documentation gives them. Nothing here reaches a network: a request nobody wrote an answer for fails the test.
 */
trait DrivesAPayLaterAdapter
{
    use DrivesABnplPayment;

    /** @var list<string> every line this test has logged, with its context */
    protected array $logged = [];

    protected function prepareTheAdapters(): void
    {
        $this->dropTheAccountsWithTheProvider();
        $this->buildBnplSchema();
        $this->buyNowPayLaterIsPrepared();
        Http::preventStrayRequests();
        Event::listen(MessageLogged::class, function (MessageLogged $line): void {
            $this->logged[] = "{$line->level} {$line->message} " . json_encode($line->context);
        });
    }

    /** @param array<string, string> $secrets */
    protected function anAccountHolding(array $secrets, string $gateway, string $country, string $environment = 'test'): PaymentGatewayAccount
    {
        $account = $this->anAccountWithTheProvider($country, $gateway, environment: $environment);
        app(GatewayAccountSecrets::class)->put(account: $account, secrets: $secrets, clear: array_diff(['secret_key'], array_keys($secrets)));
        app(GatewayAccountRegistry::class)->flush();

        return $account->refresh();
    }

    protected function theAdapterOf(PaymentGatewayAccount $account): ?BnplProvider
    {
        return app(BnplAdapters::class)->through((string) $account->gateway, $account);
    }

    /** A visitor who reads the shop in its Arabic, which it files under a code of its own. */
    protected function theShopReadsArabicAs(string $code): void
    {
        Cache::put(CACHE_BUSINESS_SETTINGS_TABLE, collect([new BusinessSetting(['type' => 'language', 'value' => json_encode([
            ['id' => 1, 'name' => 'English', 'code' => 'en', 'status' => 1, 'default' => true],
            ['id' => 2, 'name' => 'Arabic', 'code' => $code, 'status' => 1],
        ])])]));
        app()->setLocale($code);
    }

    /** Two of one thing whose tax is inside its price, and one of another whose tax comes on top: 35.500 of goods, tax included. */
    protected function anIntent(
        string $amount = '55.000',
        string $currency = 'KWD',
        string $country = 'KW',
        ?string $email = 'buyer@example.test',
        ?DateTimeImmutable $registeredSince = new DateTimeImmutable('2025-03-02 10:00:00'),
        bool $isMadeInTheApp = false,
        string $name = 'Noura Al Salem',
    ): BnplPaymentIntent {
        return new BnplPaymentIntent(
            paymentRequestId: '8f0c0e0e-0000-4000-8000-000000000001',
            storefrontCountry: $country,
            amount: $amount,
            currency: $currency,
            returnUrl: 'https://shop.example/payment/bnpl/return/ext-1',
            purchase: new BnplPurchase(
                lines: [
                    new BnplPurchaseLine(name: 'Vitamin C', quantity: 2, unitAmount: '12.500', taxAmount: '1.190', taxIsIncluded: true, reference: 'VC-1', category: 'Supplements'),
                    new BnplPurchaseLine(name: 'Gift code', quantity: 1, unitAmount: '10.000', taxAmount: '0.500', taxIsIncluded: false, reference: '77', isDelivered: false),
                ],
                customer: new BnplCustomer(name: $name, phone: '+96550001234', email: $email, registeredSince: $registeredSince),
                deliveryAddress: new BnplDeliveryAddress(line: 'Salmiya, Block 4, Street 12', city: 'Salmiya', region: 'Hawalli', postalCode: '22005', country: 'KW'),
            ),
            isMadeInTheApp: $isMadeInTheApp,
        );
    }

    /** @return list<array{0: string, 1: string, 2: array<string, mixed>}> the method, the address and the fields of everything the adapter sent */
    protected function whatWasSent(): array
    {
        return Http::recorded()
            ->map(static fn (array $exchange): array => [$exchange[0]->method(), $exchange[0]->url(), $exchange[0]->data()])
            ->values()
            ->all();
    }

    protected function theLastRequest(): OutgoingRequest
    {
        return Http::recorded()->last()[0];
    }

    /** @param array<string, string> $headers */
    protected function aDelivery(array $body, array $headers = [], string $address = 'https://shop.example/api/payments/bnpl/provider/notification'): Request
    {
        $delivery = Request::create($address, 'POST', content: json_encode($body));
        $delivery->headers->set('Content-Type', 'application/json');
        foreach ($headers as $name => $value) {
            $delivery->headers->set($name, $value);
        }

        return $delivery;
    }
}
