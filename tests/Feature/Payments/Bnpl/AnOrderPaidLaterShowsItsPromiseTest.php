<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplPaymentAttempt;
use App\Models\Order;
use App\Services\Payments\Bnpl\BnplMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAnOrderPaidLater;

/**
 * What the order page says about an order that is paid later: what the provider promised, what was taken and sent back, what is left of both, what
 * each request came to -- and only the forms that can do something now (D2-09, third criterion).
 *
 * The card is drawn here by itself. That it stands on the page an operator opens is APayLaterOrderFromCheckoutToRefundTest's to show.
 */
class AnOrderPaidLaterShowsItsPromiseTest extends ApiAddressTestCase
{
    use BuildsAnOrderPaidLater;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheDeskOfOrdersPaidLater();
    }

    private function draw(Order $order): string
    {
        return View::make('admin-views.order._pay-later-card', ['order' => $order])->render();
    }

    /** @return array<string, string> the figures of the card, by the name they stand under */
    private function figuresOn(string $card): array
    {
        preg_match_all('~<span class="w-120 flex-shrink-0">([^<]+)</span>\s*<span>:</span>\s*<span class="fw-semibold">\s*(.*?)\s*</span>~s', $card, $found);

        return array_combine($found[1], array_map(static fn (string $text): string => trim((string) preg_replace('/\s+/', ' ', strip_tags($text))), $found[2]));
    }

    /** @return array<string, array<string, string>> the forms of the card by what they ask for, each with the attributes of its amount */
    private function formsOn(string $card): array
    {
        preg_match_all('~<form method="POST" action="[^"]*/pay-later/\d+/(\w+)".*?</form>~s', $card, $forms);
        $found = [];
        foreach ($forms[1] as $index => $operation) {
            preg_match('~<input class="form-control" type="number"[^>]*>~s', $forms[0][$index], $box);
            preg_match_all('~(step|min|max|value)="([^"]*)"~', $box[0] ?? '', $attributes);
            $found[$operation] = array_combine($attributes[1], $attributes[2]);
        }

        return $found;
    }

    public function test_a_promise_nobody_has_touched_offers_to_take_all_of_it(): void
    {
        $promise = $this->aPromiseWithAPaidPayment(overrides: ['expires_at' => '2027-01-20 10:00:00']);

        $card = $this->draw($this->anOrderPaidBy($promise));

        $this->assertStringContainsString('Buy now, pay later <small dir="auto">tabby</small>', $card);
        $this->assertSame([
            'Promised by the provider' => '100.000 KWD',
            'Captured so far' => '0.000 KWD',
            'Refunded so far' => '0.000 KWD',
            'Left to capture' => '100.000 KWD',
            'Left to refund' => '0.000 KWD',
            'Valid until' => '20 Jan, 2027 10:00 AM',
        ], $this->figuresOn($card));
        $this->assertSame(['capture' => ['step' => '0.001', 'min' => '0.001', 'max' => '100.000', 'value' => '100.000']], $this->formsOn($card));
        $this->assertStringNotContainsString('This payment covers', $card);
    }

    public function test_what_was_taken_and_what_went_back_is_shown_and_neither_form_goes_beyond_what_is_left(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->wasCapturedBefore($promise, amount: '60.000', refunded: '15.250');

        $card = $this->draw($this->anOrderPaidBy($promise));

        $this->assertStringContainsString('Partly captured', $card);
        $this->assertSame(['100.000 KWD', '60.000 KWD', '15.250 KWD', '40.000 KWD', '44.750 KWD'], array_values($this->figuresOn($card)));
        $this->assertSame([
            'capture' => ['step' => '0.001', 'min' => '0.001', 'max' => '40.000', 'value' => '40.000'],
            'refund' => ['step' => '0.001', 'min' => '0.001', 'max' => '44.750'],
            'cancel' => [],
        ], $this->formsOn($card), 'the rest is taken or given up, and how much goes back is a decision, so no amount is proposed for it');
        $this->assertMatchesRegularExpression(
            '~Capture\s+60\.000 KWD.*?Confirmed.*?Refund\s+15\.250 KWD.*?Confirmed~s',
            $card,
            'each request with what became of it',
        );
    }

    public function test_when_all_of_it_was_taken_only_a_refund_is_left_and_when_all_went_back_nothing_is(): void
    {
        $promise = $this->aPromiseWithAPaidPayment('80.00', 'SAR');
        $order = $this->anOrderPaidBy($promise);
        $this->wasCapturedBefore($promise, amount: '80.00');

        $card = $this->draw($order);
        $this->assertStringContainsString('Captured in full', $card);
        $this->assertSame(['refund' => ['step' => '0.01', 'min' => '0.01', 'max' => '80.00']], $this->formsOn($card), 'in steps of the money it is in');

        $promise->update(['refunded_amount' => '80.00']);
        $this->assertSame([], $this->formsOn($this->draw($order)));
    }

    public function test_the_promise_of_a_cancelled_order_can_only_be_given_up_and_after_that_nothing_can_be_done_with_it(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $order = $this->anOrderPaidBy($promise, status: 'canceled');

        $card = $this->draw($order);
        $this->assertSame(['cancel' => []], $this->formsOn($card));
        $this->assertStringContainsString('Cancel this payment at the provider', $card);

        $promise->update(['status' => AttemptStatus::Cancelled->value]);
        $card = $this->draw($order);
        $this->assertSame([], $this->formsOn($card));
        $this->assertStringContainsString('Cancelled at the provider', $card);
    }

    /** A capture nobody answered may have taken the money, and a cancel nobody answered may have been the end of it. */
    #[TestWith(['capture'])]
    #[TestWith(['cancel'])]
    public function test_the_promise_of_a_cancelled_order_is_not_offered_to_be_given_up_while_an_answer_is_out(string $asked): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $order = $this->anOrderPaidBy($promise, status: 'canceled');
        $waiting = $promise->operations()->create([
            'operation' => $asked, 'idempotency_key' => 'waiting', 'amount' => '1.000', 'currency' => 'KWD', 'state' => 'requested',
        ]);

        $this->assertSame([], $this->formsOn($this->draw($order)));

        $waiting->update(['state' => 'failed']);
        $this->assertSame(['cancel' => []], $this->formsOn($this->draw($order)));
    }

    /** One cart of two sellers is two orders and one payment: 40 and 60 of what the platform keeps are 40.000 and 60.000 of what was paid. */
    public function test_an_order_that_shares_its_payment_is_proposed_its_own_share_and_names_the_others(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $first = $this->anOrderPaidBy($promise, id: 101, amount: '40');
        $second = $this->anOrderPaidBy($promise, id: 102, amount: '60');

        $this->assertSame('102', $this->figuresOn($this->draw($first))['Other orders this payment covers']);
        $this->assertSame('101', $this->figuresOn($this->draw($second))['Other orders this payment covers']);
        $this->assertSame('40.000', $this->formsOn($this->draw($first))['capture']['value']);
        $this->assertSame('60.000', $this->formsOn($this->draw($second))['capture']['value']);

        $this->wasCapturedBefore($promise, amount: '70.000');
        $this->assertSame('30.000', $this->formsOn($this->draw($second))['capture']['value'], 'and never more than there is left to take');
    }

    /** The orders under one reference that do not describe one cart tell no share, and an amount that is only a guess is not proposed. */
    public function test_where_the_share_of_an_order_cannot_be_told_no_amount_is_proposed(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $order = $this->anOrderPaidBy($promise, id: 101, amount: '40', overrides: ['order_group_id' => 'one-cart']);
        $this->anOrderPaidBy($promise, id: 102, amount: '60', overrides: ['order_group_id' => 'another-cart']);

        $this->assertSame('', $this->formsOn($this->draw($order))['capture']['value']);
    }

    public function test_a_request_without_an_answer_is_shown_waiting_and_what_it_holds_is_not_offered_again(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $order = $this->anOrderPaidBy($promise);
        $promise->operations()->create([
            'operation' => 'capture', 'idempotency_key' => 'waiting', 'amount' => '30.000', 'currency' => 'KWD', 'state' => 'requested',
        ]);
        $promise->operations()->create([
            'operation' => 'capture', 'idempotency_key' => 'refused', 'amount' => '99.000', 'currency' => 'KWD', 'state' => 'failed',
            'last_error_code' => 'limit_reached',
        ]);

        $card = $this->draw($order);

        $this->assertMatchesRegularExpression('~Capture\s+30\.000 KWD.*?Waiting for the provider.*?Capture\s+99\.000 KWD.*?limit_reached.*?Failed~s', $card);
        $this->assertSame('70.000', $this->formsOn($card)['capture']['max']);

        $promise->operations()->create([
            'operation' => 'cancel', 'idempotency_key' => 'given-up', 'amount' => '0', 'currency' => 'KWD', 'state' => 'requested',
        ]);
        $this->assertSame([], $this->formsOn($this->draw($order)), 'a promise that may have been given up already is neither taken nor given up');
    }

    /** What tells a second click from a second decision. */
    public function test_every_form_of_every_drawing_has_a_key_of_its_own(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $order = $this->anOrderPaidBy($promise);
        $this->wasCapturedBefore($promise, amount: '60.000');

        preg_match_all('~name="request_key" value="([0-9a-f-]{36})"~', $this->draw($order) . $this->draw($order), $keys);

        $this->assertCount(6, $keys[1]);
        $this->assertCount(6, array_unique($keys[1]));
    }

    public function test_an_order_paid_any_other_way_shows_nothing_and_nothing_is_asked_about_it(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $paidLater = $this->anOrderPaidBy($promise);
        $paidAtTheDoor = $this->anOrderPaidBy($promise, id: 102, overrides: ['payment_method' => 'cash_on_delivery']);

        DB::enableQueryLog();
        $this->assertSame('', trim($this->draw($paidAtTheDoor)));
        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);
        $this->assertSame('', trim($this->draw($paidLater)));

        $this->assertSame([], DB::getQueryLog());
        $this->assertSame(1, BnplPaymentAttempt::query()->count(), 'although the promise is there');
    }
}
