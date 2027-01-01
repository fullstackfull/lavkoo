<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentRequest;
use App\Services\Payments\Doors\Shown\PageOfAPayment;
use App\Services\Payments\Doors\Shown\WhatTheAttemptKeeps;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\ShownToPay;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\WholeShop;

/** The pages themselves, drawn by the theme in a whole shop: what a customer reads, in Arabic and in English. */
class TheWaysToPayAreDrawnTest extends DrawnPaymentPageTestCase
{
    private const GATEWAY = 'zigzag_pay';

    private MadeUpEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->engine = (new MadeUpEngine())
            ->knows('cash', 'Cash', PaymentMethodKind::CASH_ON_DELIVERY)
            ->knows('stripe', 'Stripe', PaymentMethodKind::CARD)
            ->knows(self::GATEWAY, 'Zigzag', PaymentMethodKind::HOSTED_PAGE);
        foreach ([RoutesPayments::class, PaymentConnectors::class, PaymentAttempts::class] as $contract) {
            $this->app->instance($contract, $this->engine);
        }
    }

    public static function shops(): array
    {
        return [
            'Egypt, in Arabic' => ['EG', 'sa', 'dir="rtl"'],
            'Syria, in Arabic' => ['SY', 'sa', 'dir="rtl"'],
            'the Emirates, in English' => ['AE', 'en', 'dir="ltr"'],
        ];
    }

    #[DataProvider('shops')]
    public function test_the_ways_stand_on_the_page_in_their_order_with_the_marked_one_open(string $market, string $language, string $direction): void
    {
        $this->engine->offers($market, self::GATEWAY)->offers($market, 'stripe', isDefault: true);

        $page = $this->payingIn($market, $language);

        $this->assertStringContainsString($direction, $page);
        $this->assertSame([self::GATEWAY, 'stripe', 'cash_on_delivery'], $this->waysOn($page), 'cash was not moved to the new way and keeps its old rules');
        $this->assertCount(3, $this->footOf($page));
        $this->assertStringNotContainsString(MadeUpEngine::THE_OWNERS_ACCOUNT, $page);
        $this->assertStringNotContainsString('a rule nobody outside may read', $page);
    }

    public function test_an_empty_answer_is_said_in_words(): void
    {
        $this->engine->offers('EG', 'stripe')->decidesOf('EG', 'cash')->stopsOffering('EG');

        $page = $this->payingIn('EG', 'sa');

        $this->assertSame([], $this->waysOn($page));
        $this->assertSame([], $this->footOf($page));
        $this->assertStringContainsString(e(translate('payment_methods_are_not_available_at_this_time.')), $page);
    }

    public function test_a_payment_outside_the_shop_is_found_again_beside_the_basket_and_beside_the_orders(): void
    {
        $this->engine->offers('EG', 'stripe');
        $payment = PaymentRequest::query()->create([
            'payer_id' => WholeShop::CUSTOMER_ID, 'payment_amount' => 250, 'currency_code' => 'EGP', 'payment_method' => 'stripe', 'is_paid' => 0,
            'attribute' => 'order', 'additional_data' => json_encode(['is_guest' => 0]),
        ]);
        $this->engine->holds($payment->id, PaymentState::WAITING, kept: WhatTheAttemptKeeps::toKeep(new ShownToPay(as: ShownToPay::CODE, text: '9204117736')));
        $itsPage = PageOfAPayment::addressOf($this->engine->ofPayment($payment->id));

        foreach ([$this->payingIn('EG', 'sa'), $this->get(route('account-oder'))->assertOk()->getContent()] as $page) {
            $this->assertStringContainsString('href="' . $itsPage . '"', $page);
            $this->assertStringContainsString(translate('a_payment_of_yours_is_waiting'), $page);
        }
        $this->get(route('payment-waiting', ['payment' => $payment->id]))->assertRedirect($itsPage);
    }

    public function test_an_undecided_payment_is_drawn_as_waiting(): void
    {
        $this->engine->offers('EG', 'stripe')->offers('SY', 'stripe');
        $payment = PaymentRequest::query()->create([
            'payer_id' => WholeShop::CUSTOMER_ID, 'payment_amount' => 250, 'currency_code' => 'EGP', 'payment_method' => 'stripe', 'is_paid' => 0,
            'attribute' => 'order', 'additional_data' => json_encode(['is_guest' => 0]),
        ]);
        $this->engine->holds($payment->id, PaymentState::SENT);
        $beside = $this->payingIn('SY', 'sa');
        $waiting = $this->get(route('payment-waiting', ['payment' => $payment->id, 'storefront' => 'EG']))->assertOk()->getContent();

        $this->assertStringContainsString('data-lk-pay-waits', $waiting);
        foreach ([$beside, $waiting] as $page) {
            $this->assertMatchesRegularExpression('/EGP\s*250\.00/u', html_entity_decode($page), 'in the money it was started in, whatever shop the customer is in now');
        }
        $this->assertSame(['stripe', 'cash_on_delivery'], $this->waysOn($beside), 'the basket of the other shop may still be paid');
    }
}
