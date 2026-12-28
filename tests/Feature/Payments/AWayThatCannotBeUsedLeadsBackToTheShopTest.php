<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

/**
 * A provider that is not set up, or does not take the currency of a payment, has a page of its own that says so. Whoever stands on it gets a way
 * back: to where any payment that fails is taken, on the website and in the app that opened the page.
 */
class AWayThatCannotBeUsedLeadsBackToTheShopTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWalletTopUpWorld();
    }

    /** @return array<string, array{0: array<string, ?string>, 1: string}> */
    public static function payments(): array
    {
        return [
            'one of the app or the website' => [['payment_platform' => 'app', 'external_redirect_link' => 'https://shop.test/web-payment'], 'https://shop.test/web-payment?flag=fail'],
            'one that names no way back' => [['payment_platform' => null, 'external_redirect_link' => null], '/payment-fail'],
        ];
    }

    #[DataProvider('payments')]
    public function test_senang_pay_without_its_keys_sends_no_form_and_shows_the_way_back(array $payment, string $back): void
    {
        $html = view('payment.senang-pay', ['config' => null, 'payer' => null, 'payment_data' => $this->payment($payment)])->render();

        $this->assertStringContainsString("$back\"", $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('.submit()', $html);
    }

    #[DataProvider('payments')]
    public function test_mtn_cash_asks_for_no_number_and_shows_the_way_back(array $payment, string $back): void
    {
        $html = view('payment-methods.mtn-cash.payment', ['payment' => $this->payment($payment), 'fatalError' => 'Not now'])->render();

        $this->assertStringContainsString("$back\"", $html);
        $this->assertStringContainsString('id="phone-section" class="hidden"', $html);
        $this->assertStringNotContainsString(translate('write_the_mtn_number_your_wallet_belongs_to'), $html);
    }

    public function test_mtn_cash_that_can_be_used_shows_no_way_out(): void
    {
        $html = view('payment-methods.mtn-cash.payment', ['payment' => $this->payment(['payment_platform' => 'web']), 'fatalError' => null])->render();

        $this->assertStringContainsString(translate('write_the_mtn_number_your_wallet_belongs_to'), $html);
        $this->assertStringNotContainsString(translate('back_to_the_shop_to_pay_another_way'), $html);
    }

    private function payment(array $with): PaymentRequest
    {
        return (new PaymentRequest())->forceFill(['id' => 'payment-1', 'payment_amount' => 10, 'currency_code' => 'SYP'] + $with);
    }
}
