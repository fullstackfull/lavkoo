<?php

namespace Tests\Feature\MyFatoorah;

use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\GatewayAccountDirectory;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\PaymentAccountBinding;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MyFatoorahMerchants;
use Tests\Support\ReplacesTheMerchantOfAnAccount;

/**
 * D2-07, for MyFatoorah: 'An attempt keeps its account after the account is edited or disabled; verification, settlement and refund use that account',
 * when the edit is that the company goes over to ANOTHER MERCHANT.
 *
 * The Kuwaiti company has payments at its old merchant, each at a different point of its life. An operator types the keys of a new merchant over the
 * stored ones and says that it is another one, on the panel's page or at the server's prompt. The old merchant knows the old payments and the new one
 * does not (Tests\Support\MyFatoorahMerchants), so each call about a payment has to be made as the merchant that took it.
 *
 * Which merchant a call was made as is read off the wire and compared as a digest of the key, so that a failure prints no key.
 */
class AnotherMerchantTakesOnlyTheNewPaymentsTest extends SeveralMerchantsTestCase
{
    use ReplacesTheMerchantOfAnAccount;

    private const NEW_KEY = 'kw-another-merchants-key';

    private const NEW_SECRET = 'kuwaiti-another-merchants-secret';

    private PaymentGatewayAccount $old;

    private PaymentGatewayAccount $new;

    #[DataProvider('eachDoor')]
    public function test_the_old_merchant_finishes_its_payments_and_the_new_one_takes_the_new(string $door): void
    {
        $accounts = $this->openTheCompanysAccounts();
        $this->old = $accounts[self::KUWAITI];
        $this->old->update(['label' => 'KNET - the old merchant']);
        $placed = $this->placedIn(self::KUWAITI, ['settled' => 9.125, 'returned' => 12.345, 'notified' => 3.005, 'swept' => 7.125, 'not started' => 5.5]);

        foreach (['settled', 'returned', 'notified', 'swept'] as $which) {
            $this->start($placed[$which])->assertRedirectContains('portal.myfatoorah.com');
            $paid[$which] = $this->theCustomerPays($placed[$which]);
        }
        $this->theCustomerReturns($placed['settled'], $paid['settled'])->assertRedirectContains('payment-success');
        $this->myFatoorah->calls();
        $theSaudiAccount = $accounts[self::SAUDI]->refresh()->getAttributes();

        $this->anotherMerchantTakesOver($door);

        // ---- The old merchant: what was started is confirmed by the return, by its own notification and by the sweep, and given back.
        $this->theCustomerReturns($placed['returned'], $paid['returned'])->assertRedirectContains('payment-success');
        $this->assertAskedAs(self::MERCHANTS[self::KUWAITI]['key'], ['GET /v3/payments/' . $paid['returned']]);

        $theNewAddress = '/api/payments/account/' . $this->new->webhook_path_token . '/webhook';
        $this->notified($theNewAddress, $placed['notified'], $paid['notified'], self::NEW_SECRET)->assertStatus(401);
        $this->notified(self::MERCHANTS[self::KUWAITI]['notify'], $placed['notified'], $paid['notified'], self::NEW_SECRET)->assertStatus(401);
        $this->assertSame([], $this->myFatoorah->calls(), 'the new merchant says nothing about a payment it did not take');
        $this->notified(self::MERCHANTS[self::KUWAITI]['notify'], $placed['notified'], $paid['notified'], self::MERCHANTS[self::KUWAITI]['secret'])
            ->assertOk()
            ->assertJsonPath('status', 'settled');
        $this->assertAskedAs(self::MERCHANTS[self::KUWAITI]['key'], ['GET /v3/payments/' . $paid['notified']]);

        $this->artisan('myfatoorah:reconcile')->assertSuccessful();
        $this->assertAskedAs(
            self::MERCHANTS[self::KUWAITI]['key'],
            ['GET /v3/invoices/' . $this->attemptOf($placed['swept'])->invoice_id, 'GET /v3/payments/' . $paid['swept']],
        );

        foreach (['settled' => '9.125', 'returned' => '2.345', 'swept' => '7.125'] as $which => $amount) {
            $this->refund($placed[$which], $amount);
            $this->assertAskedAs(self::MERCHANTS[self::KUWAITI]['key'], ['POST /v3/refunds'], $which);
        }

        // A payment whose link was made before the change and opened after it is the old account's still: the stamp was given when it was placed.
        $this->start($placed['not started'])->assertRedirectContains('portal.myfatoorah.com');
        $this->assertAskedAs(self::MERCHANTS[self::KUWAITI]['key'], ['POST /v3/payments']);

        // ---- The new merchant: a payment from its start to its refund.
        ['new' => $payment] = $this->placedIn(self::KUWAITI, ['new' => 4.75]);
        $this->assertSame((int) $this->new->id, $this->accountOf($payment));
        $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
        $theCall = $this->assertAskedAs(self::NEW_KEY, ['POST /v3/payments'])[0];
        $this->assertStringContainsString($theNewAddress, stripslashes($theCall['body']), 'it is told to notify the address of its own account');
        $this->theCustomerReturns($payment, $paidToTheNew = $this->theCustomerPays($payment))->assertRedirectContains('payment-success');
        $this->assertAskedAs(self::NEW_KEY, ['GET /v3/payments/' . $paidToTheNew]);
        $this->refund($payment, '4.75');
        $this->assertAskedAs(self::NEW_KEY, ['POST /v3/refunds']);

        // ---- Everything once, each in its own merchant's book, and the other country's account as it was.
        $this->assertSame([$placed['settled'], $placed['returned'], $placed['notified'], $placed['swept'], $payment], $GLOBALS['myfatoorah_success_calls']);
        $this->assertDatabaseCount('myfatoorah_refunds', 4);
        $this->assertCount(5, $this->myFatoorah->bookOf(host: MyFatoorahMerchants::KUWAIT, key: self::MERCHANTS[self::KUWAITI]['key']));
        $this->assertCount(1, $this->myFatoorah->bookOf(host: MyFatoorahMerchants::KUWAIT, key: self::NEW_KEY));
        $this->assertSame($theSaudiAccount, $accounts[self::SAUDI]->refresh()->getAttributes());
    }

    private function anotherMerchantTakesOver(string $door): void
    {
        $this->myFatoorah->open(host: MyFatoorahMerchants::KUWAIT, key: self::NEW_KEY);
        $before = $this->old->getAttributes();

        $answer = $this->theOperatorTypes($door, $this->old, ['api_key' => self::NEW_KEY, 'webhook_secret' => self::NEW_SECRET], merchant: 'another');

        $this->assertTrue($answer['changed'], $answer['told']);
        $this->new = app(GatewayAccountRegistry::class)->forStorefront(country: self::KUWAITI, gateway: 'fatoorah', environment: 'live');
        $this->old->refresh();
        $this->assertFalse($this->new->is($this->old));
        $this->assertSame([false, null, true, true], [$this->old->status, $this->old->in_use, $this->new->status, $this->new->in_use]);
        $this->assertSame($before['credentials'], $this->old->getAttributes()['credentials'], 'the old account holds what it held');
        $page = view('admin-views.third-party.payment-method.partials._company-gateway-accounts', [
            'gatewayAccounts' => app(GatewayAccountDirectory::class)->rows(gateway: 'fatoorah'),
        ])->render();
        foreach ([self::MERCHANTS[self::KUWAITI]['notify'], "/account/{$this->new->webhook_path_token}/webhook"] as $address) {
            $this->assertStringContainsString($address, $page, 'each of the two is notified at an address the page shows');
        }
        $this->assertSame(1, substr_count(
            $page,
            e(translate('another_merchant_replaced_the_one_of_this_account_which_only_finishes_the_payments_it_took')),
        ), 'and it says which of the two is not in use');
        $this->assertSame(['KNET - the old merchant', null], [$this->old->label, $this->new->label], 'the name of an account stays with its merchant');
        $this->assertNull($this->new->connection_facts, 'what was learned of the old merchant is not said of the new one');
        $this->assertSame([], $this->myFatoorah->calls(), 'and nobody was called about it');
    }

    /**
     * @param list<string> $calls every call that left since the last time this was asked: its method and its path
     *
     * @return list<array<string, mixed>>
     */
    private function assertAskedAs(string $key, array $calls, string $message = ''): array
    {
        $sent = $this->myFatoorah->calls();

        $this->assertSame(
            array_map(static fn (string $call): array => [$call, MyFatoorahMerchants::KUWAIT, hash('sha256', $key)], $calls),
            array_map(static fn (array $call): array => [
                $call['method'] . ' ' . parse_url($call['url'], PHP_URL_PATH),
                parse_url($call['url'], PHP_URL_HOST),
                hash('sha256', $call['key']),
            ], $sent),
            $message,
        );

        return $sent;
    }

    private function accountOf(string $payment): ?int
    {
        return app(PaymentAccountBinding::class)->of(payment: PaymentRequest::find($payment))?->accountId;
    }

    private function notified(string $address, string $payment, string $paid, string $secret): TestResponse
    {
        $payload = $this->webhookPayload(
            externalIdentifier: $this->referenceOf($payment),
            paymentId: $paid,
            invoiceId: (string) $this->attemptOf($payment)->invoice_id,
            eventReference: 'EV-' . $paid,
        );

        return $this->postJson($address, $payload, ['MyFatoorah-Signature' => $this->signatureFor($payload, $secret)]);
    }
}
