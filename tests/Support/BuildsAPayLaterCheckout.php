<?php

namespace Tests\Support;

use App\Enums\Bnpl\AttemptStatus;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\BnplPaymentAttempt;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Payments\Bnpl\ABnplProviderDouble;

/**
 * The six storefronts, and a Kuwaiti one that may be paid later: the provider confirmed the method for dinars between ten and five hundred, the
 * storefront has an account of its own with it, and an adapter is bound. For a test case that extends ApiAddressTestCase.
 *
 * Every payment here is started through the route the app or the website calls and every page is the one a customer opens, so what the tests read is
 * what production wrote. The provider is the double, because there is no other.
 */
trait BuildsAPayLaterCheckout
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;
    use DrivesABnplPayment;

    /** The Kuwaiti storefront's one product, at 30.000, which costs 25.000 to deliver. */
    protected const THE_KUWAITI_PRODUCT = 3;

    protected const THE_PROVIDERS_PAGE = 'https://checkout.provider.example/session/1';

    protected ABnplProviderDouble $provider;

    protected function buildAPayLaterCheckout(): void
    {
        $this->buildSixStorefrontCheckoutWorld();
        $this->buildBnplSchema();
        $this->dropTheAccountsWithTheProvider();
        $this->setSetting('digital_payment', '{"status":1}');

        $this->buyNowPayLaterIsPrepared();
        $this->theProviderConfirmed(country: 'KW', currency: 'KWD', minimum: '10.000', maximum: '500.000');
        $this->anAccountWithTheProvider('KW');
        $this->provider = $this->aProvider()->willAnswerTo('start', $this->thePageOfTheProvider());
    }

    /** What a provider answers when it took the request: its name for the payment, and the page to send the customer to. */
    protected function thePageOfTheProvider(string $reference = 'prov-1', string $page = self::THE_PROVIDERS_PAGE): BnplProviderOutcome
    {
        return new BnplProviderOutcome(status: AttemptStatus::Created, providerReference: $reference, redirectUrl: $page);
    }

    /** From now on the provider says this about the payment, with the figures the attempt was started for unless told otherwise. */
    protected function theProviderSays(AttemptStatus $status, ?string $amount = null, ?string $currency = null): void
    {
        $attempt = $this->theLastAttempt();

        $this->provider->willAnswerTo('read', new BnplProviderOutcome(
            status: $status,
            providerReference: $attempt->provider_reference,
            amount: $amount ?? (string) $attempt->requested_amount,
            currency: $currency ?? (string) $attempt->requested_currency,
        ));
    }

    protected function aCustomerWithAKuwaitiBasket(): User
    {
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: 'KW', productId: self::THE_KUWAITI_PRODUCT);

        return $customer;
    }

    /** The payment start of the app, as the app sends it. */
    protected function startInTheApp(User $customer, string $country = 'KW', array $overrides = []): TestResponse
    {
        return $this->asTheApp(customer: $customer, country: $country)->postJson('/api/v1/digital-payment', $overrides + [
            'payment_method' => 'tabby', 'payment_platform' => 'app', 'payment_request_from' => 'app', 'customer_id' => $customer->id, 'is_guest' => 0,
        ]);
    }

    /** The payment start of the website, as its payment page posts it. */
    protected function startOnTheWebsite(User $customer, string $country = 'KW', array $overrides = []): TestResponse
    {
        $address = $this->makeLegacyAddress($customer->id);
        $this->withoutTheMiddlewareThatReadsTheRestOfTheShop();

        return $this->actingAs($customer, 'customer')
            ->withHeader('X-Storefront', $country)
            ->withSession(['address_id' => $address->id, 'billing_address_id' => $address->id])
            ->from('/checkout-payment')
            ->post('/customer/web-payment-request', $overrides + ['payment_method' => 'tabby', 'payment_platform' => 'web']);
    }

    protected function withoutTheMiddlewareThatReadsTheRestOfTheShop(): void
    {
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
    }

    /** A Kuwaiti payment of the app, up to the moment the customer opens its address. */
    protected function aStartedPayment(?User $customer = null): PaymentRequest
    {
        return $this->thePaymentOf($this->startInTheApp($customer ?? $this->aCustomerWithAKuwaitiBasket())->assertOk());
    }

    /** The payment a start wrote, read out of the address the customer was given. */
    protected function thePaymentOf(TestResponse $started): PaymentRequest
    {
        parse_str((string) parse_url((string) ($started->headers->get('location') ?? $started->json('redirect_link')), PHP_URL_QUERY), $query);

        return PaymentRequest::query()->findOrFail($query['payment_id']);
    }

    /** The customer opens the payment's own address: in the app's web view, or in the browser the website sent there. */
    protected function openThePayPageOf(PaymentRequest $payment): TestResponse
    {
        return $this->get('/payment/bnpl/pay?payment_id=' . $payment->id);
    }

    /** The provider sends the customer back. */
    protected function comeBackFrom(BnplPaymentAttempt $attempt): TestResponse
    {
        return $this->get('/payment/bnpl/return?reference=' . $attempt->external_identifier);
    }

    protected function theLastAttempt(): BnplPaymentAttempt
    {
        return BnplPaymentAttempt::query()->orderByDesc('id')->firstOrFail();
    }

    protected function ordersPlaced(): int
    {
        return DB::table('orders')->count();
    }
}
