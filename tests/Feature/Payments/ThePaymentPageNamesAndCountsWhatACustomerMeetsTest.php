<?php

namespace Tests\Feature\Payments;

use App\Services\Payments\NameOfAGateway;
use App\Services\Payments\WaysToPayInEachMarket;

/** What the head of the payment page prints: one name for one provider, and a door in test mode never counted among those a customer can pay through. */
class ThePaymentPageNamesAndCountsWhatACustomerMeetsTest extends PaymentCurrencyTestCase
{
    public function test_myfatoorah_is_called_by_one_name_under_both_of_its_keys(): void
    {
        $this->assertSame('MyFatoorah', NameOfAGateway::shown(key: 'fatoorah'));
        $this->assertSame('MyFatoorah', NameOfAGateway::shown(key: 'myfatoorah'));
        $this->assertSame('Ssl Commerz', NameOfAGateway::shown(key: 'ssl_commerz'));
    }

    public function test_a_door_that_only_rehearses_is_not_told_as_one_a_customer_can_pay_through(): void
    {
        $door = static fn (string $way): string => view('admin-views.third-party.payment-method._ways-in-each-market', [
            'waysToPay' => [
                ['market' => 'SA', 'currency' => 'SAR', 'ways' => ['cash' => WaysToPayInEachMarket::WORKS, 'card' => $way, 'transfer' => WaysToPayInEachMarket::SHUT, 'wallet' => WaysToPayInEachMarket::SHUT], 'gateways' => [], 'transfers' => [], 'can_pay' => true],
            ],
            'cashOnDelivery' => ['status' => 1],
            'digitalPayment' => ['status' => 1],
            'offlinePayment' => ['status' => 0],
        ])->render();

        $this->assertStringContainsString('is-on-trial', $door(WaysToPayInEachMarket::REHEARSES));
        $this->assertStringNotContainsString('is-on-trial', $door(WaysToPayInEachMarket::WORKS));
    }
}
