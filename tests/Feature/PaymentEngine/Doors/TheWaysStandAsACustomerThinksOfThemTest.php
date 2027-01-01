<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Engine\Contracts\ListsWaysToPay;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;

/** One card, one entry of wallets and every company once, whoever carries them. */
class TheWaysStandAsACustomerThinksOfThemTest extends DrawnPaymentPageTestCase
{
    private MadeUpEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->engine = (new MadeUpEngine())
            ->knows('stripe', 'Stripe', PaymentMethodKind::CARD)
            ->knows('paytabs', 'PayTabs', PaymentMethodKind::CARD)
            ->knows('tap', 'Tap', PaymentMethodKind::CARD, PaymentMethodKind::APPLE_PAY)
            ->knows('orange_cash', 'Orange Cash', PaymentMethodKind::MOBILE_WALLET)
            ->knows('we_pay', 'WE Pay', PaymentMethodKind::MOBILE_WALLET);
        foreach ([ListsWaysToPay::class, RoutesPayments::class, PaymentConnectors::class, PaymentAttempts::class] as $contract) {
            $this->app->instance($contract, $this->engine);
        }
    }

    public function test_a_second_gateway_that_takes_the_same_cards_is_not_beside_the_first(): void
    {
        $this->engine->offers('EG', 'stripe')->offers('EG', 'paytabs', isDefault: true);

        $page = $this->payingIn('EG', 'sa');

        $this->assertSame(['stripe', 'cash_on_delivery'], $this->waysOn($page));
        $this->assertMatchesRegularExpression('/id="stripe"[^>]*checked/', $page, 'the card was the way to begin with, and still is');
    }

    public function test_one_that_takes_more_than_cards_stays(): void
    {
        $this->engine->offers('EG', 'stripe')->offers('EG', 'tap');

        $this->assertSame(['stripe', 'tap', 'cash_on_delivery'], $this->waysOn($this->payingIn('EG', 'sa')));
    }

    public function test_the_wallets_are_one_entry(): void
    {
        $this->engine->offers('EG', 'orange_cash')->offers('EG', 'stripe')->offers('EG', 'we_pay');

        $together = $this->payingIn('EG', 'sa');

        $this->assertSame(1, substr_count($together, 'class="lk-wallets"'));
        $this->assertSame(['orange_cash', 'we_pay', 'stripe', 'cash_on_delivery'], $this->waysOn($together));
    }

    public function test_a_single_wallet_stands_by_itself(): void
    {
        $this->engine->offers('SY', 'orange_cash');

        $this->assertStringNotContainsString('class="lk-wallets"', $this->payingIn('SY', 'sa'));
    }
}
