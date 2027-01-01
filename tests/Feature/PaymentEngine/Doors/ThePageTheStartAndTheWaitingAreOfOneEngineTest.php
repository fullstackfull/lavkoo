<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Payments\Doors\StartAtTheDoor;
use Illuminate\Testing\TestResponse;
use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\PublicAnswers\WholeShop;

/** The engine itself behind the page, with a provider that does not exist: what is shown is what starts, and what was started is what is waited for. */
class ThePageTheStartAndTheWaitingAreOfOneEngineTest extends DrawnPaymentPageTestCase
{
    use BuildsPaymentEngineWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fake = new FakeConnector();
        $this->connectors($this->fake);
        $account = $this->aMerchant(company: null, country: 'EG', facts: []);
        foreach (['EG' => 'EGP', 'AE' => 'AED'] as $market => $currency) {
            $this->anAssignment(account: $account, market: $market, company: null, currency: $currency);
        }
        $this->isOffered(market: 'EG', instead: ['names' => ['ar' => 'بطاقة بنكية', 'en' => 'Bank card'], 'is_default' => true]);
    }

    public function test_the_way_stands_on_the_page_by_the_name_the_owner_gave_it(): void
    {
        $page = $this->payingIn('EG', 'sa');

        $this->assertContains(FakeConnector::KEY, $this->waysOn($page));
        $this->assertStringContainsString('بطاقة بنكية', $page);
        $this->assertStringNotContainsString('M-', implode(' ', $this->footOf($page)));
    }

    public function test_a_connector_alone_changes_no_page_of_a_market_it_was_not_set_up_in(): void
    {
        $this->payingIn('SY', 'sa');

        $this->assertNull($this->page('SY')->viewData('waysHere'));
    }

    public function test_what_is_shown_is_what_starts_and_goes_on_when_the_customer_comes_back_late(): void
    {
        // The whole shop is opened with a row in every table.
        PaymentAttempt::query()->delete();
        PaymentRequest::query()->delete();
        $this->payingIn('EG', 'sa');
        $seen = $this->page('EG')->viewData('waysHere')->seen();

        $this->start(seen: 'AE:AED:1.00')->assertRedirect(route('checkout-payment'));
        $this->assertSame(0, PaymentAttempt::query()->count(), 'a sum the customer did not see starts nothing');

        $away = $this->start(seen: $seen);
        $attempt = PaymentAttempt::query()->sole();
        $this->assertSame($seen, implode(':', [$attempt->market, $attempt->currency, number_format((float) $attempt->amount, 2, '.', '')]));
        $away->assertRedirect(route('payments.attempt.start', ['attempt' => $attempt->id]));

        // On the page of the provider, and the browser is closed.
        $this->get(route('payments.attempt.start', ['attempt' => $attempt->id]))->assertRedirect();
        $this->assertSame(PaymentState::WAITING, $attempt->refresh()->state);
        $page = $this->page('EG');
        $this->assertSame($attempt->payment_request_id, $page->viewData('openPayment')->id);
        $this->assertFalse($page->viewData('isBasketBeingPaid'));

        // The provider says it holds the money and has not taken it: nobody pays for this basket meanwhile, and another shop shows the first one as it is.
        PaymentAttempt::query()->whereKey($attempt->id)->update(['state' => PaymentState::AUTHORISED]);
        $this->assertTrue($this->page('EG')->viewData('isBasketBeingPaid'));
        $this->start(seen: $seen)->assertRedirect(route('checkout-payment'));
        $this->assertSame(1, PaymentRequest::query()->count());
        $this->app->forgetScopedInstances();
        $this->get('/checkout-payment?storefront=SY')->assertRedirect(route('checkout-details'));
        $elsewhere = $this->payingIn('SY', 'sa');
        $this->assertMatchesRegularExpression('/EGP\s*' . preg_quote(number_format((float) $attempt->amount, 2), '/') . '/u', html_entity_decode($elsewhere));
        $this->getJson(route('payment-waiting.state', ['payment' => $attempt->payment_request_id]))->assertExactJson(['state' => 'waiting']);

        PaymentAttempt::query()->whereKey($attempt->id)->update(['state' => PaymentState::COLLECTED]);
        $this->getJson(route('payment-waiting.state', ['payment' => $attempt->payment_request_id]))->assertExactJson(['state' => 'paid']);
    }

    private function page(string $market): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->get('/checkout-payment?storefront=' . $market)->assertOk();
    }

    private function start(string $seen): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->post(route('customer.web-payment-request', ['storefront' => 'EG']), [
            'payment_method' => FakeConnector::KEY, 'payment_platform' => 'web', StartAtTheDoor::SEEN => $seen,
        ]);
    }
}
