<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Models\Order;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplReconciliation;
use App\Services\Payments\Bnpl\BnplSettlement;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAnOrderPaidLater;

/**
 * Money a pay-later provider took of a confirmed promise without having been asked is on record as the capture it is (D2-09, third criterion).
 *
 * A provider may take for the shop what nobody captured within some weeks, and somebody may take it at the provider's own desk. What can be given
 * back is measured against what was captured, so money that is not on record is money no refund could ever reach.
 */
class WhatAProviderTookByItselfIsOnRecordTest extends ApiAddressTestCase
{
    use BuildsAnOrderPaidLater;

    private BnplPaymentAttempt $promise;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheDeskOfOrdersPaidLater();
        $this->promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($this->promise);
    }

    /** From now on the provider says this of the promise, and that so much of it was taken in all. */
    private function theProviderSays(AttemptStatus $status, ?string $taken, string $currency = 'KWD', ?string $reference = null): void
    {
        $this->provider->willAnswerTo('read', new BnplProviderOutcome(
            status: $status,
            providerReference: $reference ?? $this->promise->provider_reference,
            amount: '100.000',
            currency: $currency,
            capturedAmount: $taken,
        ));
    }

    private function theProviderBringsNews(): void
    {
        $this->postJson('/api/payments/bnpl/tabby/notification', ['external_identifier' => $this->promise->external_identifier])->assertOk();
    }

    /** @return list<array{string, string, ?string}> what was moved, how much, and who asked for it */
    private function whatIsOnRecord(): array
    {
        return $this->promise->refresh()->operations()->orderBy('id')->get()
            ->map(static fn (BnplAttemptOperation $row): array => [$row->operation, $row->amount, $row->requested_by_type])
            ->all();
    }

    /** @return array{string, string} */
    private function whatTheAttemptSays(): array
    {
        return array_values($this->promise->refresh()->only(['status', 'captured_amount']));
    }

    public function test_the_whole_of_it_is_one_capture_however_often_the_news_comes_and_can_be_given_back(): void
    {
        $this->theProviderSays(AttemptStatus::Captured, taken: null);

        $this->theProviderBringsNews();
        $this->theProviderBringsNews();

        $this->assertSame([['capture', '100.000', 'provider']], $this->whatIsOnRecord());
        $this->assertSame([['captured', '100.000'], '100.000'], [$this->whatTheAttemptSays(), $this->promise->refundableRemainder()]);
        $desk = app(BnplOrderDesk::class);
        $refund = $desk->refund(paid: $desk->open(Order::withoutGlobalScopes()->findOrFail(101)), amount: '40.000', reason: null, requestKey: 'by-a-person', by: 1);
        $this->assertTrue($refund->isDone());
        $this->assertSame('60.000', $this->promise->refresh()->refundableRemainder());
    }

    public function test_beside_what_was_taken_here_only_the_difference_is_recorded(): void
    {
        $this->wasCapturedBefore($this->promise, amount: '30.000');

        $this->theProviderSays(AttemptStatus::PartlyCaptured, taken: '45.500');
        $this->theProviderBringsNews();
        $this->theProviderSays(AttemptStatus::Captured, taken: '100.000');
        $this->theProviderBringsNews();

        $this->assertSame([['capture', '30.000', null], ['capture', '15.500', 'provider'], ['capture', '54.500', 'provider']], $this->whatIsOnRecord());
        $this->assertSame(['captured', '100.000'], $this->whatTheAttemptSays());
    }

    public function test_the_sweep_hears_of_it_within_a_day(): void
    {
        $this->theProviderSays(AttemptStatus::Captured, taken: '100.000');

        $this->travel(25)->hours();
        app(BnplReconciliation::class)->sweep();

        $this->assertSame(['captured', '100.000'], $this->whatTheAttemptSays());
    }

    /** It took a part and gave the rest up: both are what happened, and what was taken stays the shop's. */
    public function test_what_it_took_before_it_ended_the_promise_is_recorded_with_the_end(): void
    {
        $this->theProviderSays(AttemptStatus::Cancelled, taken: '30.000');

        $this->theProviderBringsNews();

        $this->assertSame([['capture', '30.000', 'provider'], ['cancel', '0.000', 'provider']], $this->whatIsOnRecord());
        $this->assertSame(['partly_captured', '30.000'], $this->whatTheAttemptSays());
        $this->assertSame(['0.000', '30.000'], [$this->promise->capturableRemainder(), $this->promise->refundableRemainder()]);
    }

    /** @return array<string, array{?string, string, ?string}> what it says was taken, in which currency, and of whose payment */
    public static function whatIsNoNewsOfMoney(): array
    {
        return [
            'nothing more than is on record' => ['30.000', 'KWD', null],
            'less than is on record' => ['20.000', 'KWD', null],
            'a figure in another currency' => ['100.000', 'SAR', null],
            'a figure no dinar has' => ['100.0001', 'KWD', null],
            'nothing at all' => [null, 'KWD', null],
            'the money of another payment' => ['100.000', 'KWD', 'somebody-elses'],
        ];
    }

    #[DataProvider('whatIsNoNewsOfMoney')]
    public function test_what_is_no_news_of_this_promises_money_records_nothing(?string $taken, string $currency, ?string $reference): void
    {
        $this->wasCapturedBefore($this->promise, amount: '30.000');
        $this->theProviderSays(AttemptStatus::PartlyCaptured, taken: $taken, currency: $currency, reference: $reference);

        $this->theProviderBringsNews();

        $this->assertSame([['capture', '30.000', null]], $this->whatIsOnRecord());
        $this->assertSame(['partly_captured', '30.000'], $this->whatTheAttemptSays());
    }

    /** The difference may be the very one that was asked for here and never answered, and that one has a row of its own to be recorded on. */
    public function test_nothing_is_recorded_while_a_capture_of_ours_has_no_answer(): void
    {
        $this->promise->operations()->create([
            'operation' => 'capture', 'idempotency_key' => 'asked-here', 'amount' => '100.000', 'currency' => 'KWD', 'state' => BnplAttemptOperation::REQUESTED,
        ]);

        app(BnplSettlement::class)->recordWhatTheProviderTook($this->promise, inAll: '100.000');

        $this->assertSame([['capture', '100.000', null]], $this->whatIsOnRecord());
        $this->assertSame(['authorised', '0.000'], $this->whatTheAttemptSays());
    }

    /** A promise that is not the one that was asked for waits for a person, and money taken of it does not turn it into one that may be sold on. */
    public function test_a_promise_that_waits_for_a_person_is_not_moved_by_it(): void
    {
        $this->promise->update(['status' => AttemptStatus::Mismatch->value]);

        app(BnplSettlement::class)->recordWhatTheProviderTook($this->promise, inAll: '100.000');

        $this->assertSame([[], ['mismatch', '0.000']], [$this->whatIsOnRecord(), $this->whatTheAttemptSays()]);
    }
}
