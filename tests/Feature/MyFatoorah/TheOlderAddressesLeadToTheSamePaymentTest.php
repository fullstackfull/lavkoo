<?php

namespace Tests\Feature\MyFatoorah;

use App\Models\PaymentRequest;
use PHPUnit\Framework\Attributes\DataProvider;

/** An installed app and an old link still name this gateway `fatoorah`: the way there, the way back and the page between them are the same payment under both names. */
class TheOlderAddressesLeadToTheSamePaymentTest extends SeveralMerchantsTestCase
{
    /** @return array<string, array{string}> */
    public static function bothNames(): array
    {
        return ['the name of today' => ['myfatoorah'], 'the older name' => ['fatoorah']];
    }

    #[DataProvider('bothNames')]
    public function test_a_payment_is_started_waited_for_and_confirmed_under_either_name(string $name): void
    {
        ['one' => $payment] = $this->placedIn(self::SAUDI, ['one' => 120.5]);

        $this->get("/payment/{$name}/pay?payment_id={$payment}")->assertRedirect();
        $reference = $this->attemptOf($payment)->external_identifier;
        $this->assertNotEmpty($reference, 'the provider was asked for an invoice');

        $this->get("/payment/{$name}/pending?reference={$reference}")->assertOk()->assertSee($reference);
        $this->assertSame([], $this->paidPayments(), 'waiting is not paying');

        $paid = $this->theCustomerPays($payment);
        $this->get("/payment/{$name}/callback?reference={$reference}&paymentId={$paid}")->assertRedirectContains('payment-success');
        $this->assertSame([$payment], $this->paidPayments());
    }

    #[DataProvider('bothNames')]
    public function test_a_customer_who_paid_while_waiting_is_told_so_by_the_waiting_page(string $name): void
    {
        ['one' => $payment] = $this->placedIn(self::SAUDI, ['one' => 80]);
        $this->start($payment);
        $this->theCustomerPays($payment);

        $this->get("/payment/{$name}/pending?reference={$this->attemptOf($payment)->external_identifier}")->assertRedirectContains('payment-success');
        $this->assertSame([$payment], $this->paidPayments());
    }

    /** @return list<string> */
    private function paidPayments(): array
    {
        return PaymentRequest::query()->where('is_paid', 1)->pluck('id')->all();
    }
}
