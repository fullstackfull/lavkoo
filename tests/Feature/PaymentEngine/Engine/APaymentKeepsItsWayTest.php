<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAccountWay;
use App\Models\PaymentAttempt;
use App\Models\PaymentFollowUp;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\FollowsAttempts;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\Routing\PlanMark;
use App\Services\Payments\Engine\StartsAPayment;
use DomainException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\FakeConnectorOfManyWays;

/** The way a customer chose, from the choice to the money given back. */
final class APaymentKeepsItsWayTest extends PaymentEngineTestCase
{
    private const PAYER = ['address' => 'somebody@instapay', 'agreed' => true];

    private FakeConnectorOfManyWays $connector;

    private PaymentGatewayAccount $account;

    private int $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connect();
        $this->account = $this->aShopThatCollects();
        $this->account->refresh();
        $this->assignmentOpens('instapay', 'pay_code', 'pay_later', 'hosted_page');
        $this->carries('instapay', more: ['integration' => '5001']);
        $this->carries('pay_code', 'fawry');
        $this->carries('pay_later', 'valu', ['integration' => '5002']);
        $this->order = $this->anOrderOf('AE', (int) $this->account->legal_entity_id);
    }

    public function test_what_was_chosen_is_frozen_and_the_server_alone_says_through_what(): void
    {
        $attempt = $this->begun(['kind' => 'pay_later', 'programme' => 'valu', 'integration' => '9999', 'account_id' => 77, 'amount' => 1]);
        PaymentAccountWay::query()->where('programme', 'valu')->update(['integration' => '6666', 'pays' => false]);
        $this->start($attempt);

        $handed = $this->connector->started[0]->route;
        self::assertEquals(new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'valu', integration: '5002'), $handed->way);
        self::assertSame([$this->account->id, '100', PaymentState::WAITING], [$handed->accountId, (string) (float) $handed->amount, $this->rowOf($attempt)->state], 'What was begun goes on after its programme was stopped.');
        $this->expectException(\LogicException::class);
        $this->rowOf($attempt)->update(['programme' => 'forsa']);
    }

    /** @param mixed $way */
    #[DataProvider('choicesThatAreNone')]
    public function test_a_choice_that_is_none_starts_nothing(mixed $way): void
    {
        try {
            $this->begun($way);
            self::fail('It was begun.');
        } catch (PaymentWayNotOfferedException) {
            self::assertSame([0, []], [PaymentAttempt::query()->count(), $this->connector->provider->calls]);
        }
    }

    /** @return array<string, array{mixed}> */
    public static function choicesThatAreNone(): array
    {
        return [
            'none named where there are several' => [null],
            'no such way' => [['kind' => 'barter']],
            'a word instead of a choice' => ['instapay'],
            'a programme nobody switched on' => [['kind' => 'pay_later', 'programme' => 'forsa']],
            'a name that is no name' => [['kind' => 'pay_later', 'programme' => "valu' or 1=1"]],
            'a lender without its name' => [['kind' => 'pay_later']],
            'a plan nobody gave out' => [['kind' => 'pay_later', 'programme' => 'valu', 'plan' => '12']],
        ];
    }

    public function test_the_plan_is_asked_for_again_before_anything_is_sent(): void
    {
        $this->connector->plans = ['12'];
        $first = $this->begun($this->withPlan('12'));
        $this->start($first);
        self::assertSame(['12', ['plan', 'start']], [$this->connector->started[0]->route->way->plan, $this->connector->provider->calls]);

        $this->order = $this->anOrderOf('AE', (int) $this->account->legal_entity_id);
        $this->connector->plans = [];
        $gone = $this->begun($this->withPlan('12'));
        $this->start($gone);
        self::assertSame([PaymentState::FAILED, 1], [$this->rowOf($gone)->state, $this->connector->provider->timesCalled('start')]);

        $this->connector->plans = ['12'];
        $unheard = $this->begun($this->withPlan('12'));
        $this->connector->provider->isDown = true;
        $this->start($unheard);
        self::assertSame([PaymentState::CREATED, 1], [$this->rowOf($unheard)->state, $this->connector->provider->timesCalled('start')]);
        $this->connector->provider->isDown = false;
        $this->start($unheard);
        self::assertSame(PaymentState::WAITING, $this->rowOf($unheard)->state);
    }

    public function test_the_same_code_is_shown_again_and_proves_nothing(): void
    {
        $this->shows(ShownToPay::CODE, '770011');
        $attempt = $this->sent(['kind' => 'pay_code', 'programme' => 'fawry']);
        $this->shows(ShownToPay::CODE, '770022');

        $this->start($attempt);
        $address = $this->addressOf(['kind' => 'pay_code', 'programme' => 'fawry']);

        self::assertSame(route(StartsAPayment::START, ['attempt' => $attempt->id]), $address);
        self::assertSame([1, 1], [PaymentAttempt::query()->count(), $this->connector->provider->timesCalled('start')]);
        $known = app(PaymentAttempts::class)->ofPayment($attempt->paymentRequestId);
        self::assertSame(['770011', PaymentState::WAITING, []], [$known->shown->text, $known->state, CountsWhatWasPaidFor::$times]);
    }

    public function test_another_way_opens_when_the_provider_ended_the_first(): void
    {
        $this->shows(ShownToPay::QR, 'a-picture');
        $first = $this->sent(['kind' => 'instapay']);

        $second = $this->sent(['kind' => 'pay_code', 'programme' => 'fawry']);

        self::assertSame([PaymentState::CANCELLED, PaymentState::WAITING], [$this->rowOf($first)->state, $this->rowOf($second)->state]);
        self::assertSame(1, $this->connector->provider->timesCalled('end'));
    }

    public function test_another_way_stays_closed_while_the_first_may_still_be_paid(): void
    {
        $this->shows(ShownToPay::QR, 'a-picture', now()->addMinutes(10)->toIso8601String());
        $first = $this->sent(['kind' => 'instapay']);
        $this->connector->endsAs = PaymentState::WAITING;
        $other = ['kind' => 'pay_code', 'programme' => 'fawry'];

        $this->staysClosed($other, isTaken: false);
        $this->connector->provider->isDown = true;
        $this->staysClosed($other, isTaken: false);
        $this->connector->provider->isDown = false;
        self::assertSame(1, $this->connector->provider->timesCalled('start'));

        $this->travel(11)->minutes();
        self::assertSame(PaymentState::WAITING, $this->rowOf($this->sent($other))->state, 'It ended by its own clock.');
        self::assertSame(PaymentState::WAITING, $this->rowOf($first)->state);
    }

    public function test_one_paid_while_it_was_taken_back_is_money_and_nothing_else_opens(): void
    {
        $this->shows(ShownToPay::REQUEST_SENT);
        $first = $this->sent(['kind' => 'instapay']);
        $this->connector->endsAs = PaymentState::COLLECTED;

        $this->staysClosed(['kind' => 'pay_code', 'programme' => 'fawry'], isTaken: true);

        self::assertSame([PaymentState::COLLECTED, [$first->paymentRequestId => 1]], [$this->rowOf($first)->state, CountsWhatWasPaidFor::$times]);
    }

    public function test_from_a_picture_to_a_request_on_the_phone_ends_the_picture_first(): void
    {
        $this->shows(ShownToPay::QR, 'a-picture');
        $picture = $this->sent(['kind' => 'instapay']);
        $this->shows(ShownToPay::REQUEST_SENT, 'Sent to somebody@instapay');

        $request = $this->sent(['kind' => 'instapay'], self::PAYER);

        self::assertSame(['start', 'read', 'end', 'read', 'start'], $this->connector->provider->calls);
        self::assertSame([PaymentState::CANCELLED, PaymentState::WAITING], [$this->rowOf($picture)->state, $this->rowOf($request)->state]);
        self::assertSame([null, 'somebody@instapay'], [$this->connector->started[0]->paysFrom, $this->connector->started[1]->paysFrom?->address]);
        self::assertNotNull($this->connector->started[1]->paysFrom->agreedAt);
        self::assertSame(route(StartsAPayment::START, ['attempt' => $request->id]), $this->addressOf(['kind' => 'instapay'], self::PAYER), 'The same address is not asked twice.');
        self::assertNotSame(route(StartsAPayment::START, ['attempt' => $request->id]), $this->addressOf(['kind' => 'instapay'], [...self::PAYER, 'address' => 'another@instapay']));
    }

    public function test_no_request_is_sent_while_nobody_knows_that_the_picture_ended(): void
    {
        $this->shows(ShownToPay::QR, 'a-picture');
        $picture = $this->sent(['kind' => 'instapay']);
        foreach ([PaymentState::WAITING, PaymentState::UNKNOWN, PaymentState::COLLECTED] as $endsAs) {
            $this->connector->provider->become($picture->id, PaymentState::WAITING);
            $this->connector->endsAs = $endsAs;
            $this->staysClosed(['kind' => 'instapay'], isTaken: $endsAs === PaymentState::COLLECTED, paysFrom: self::PAYER);
        }
        self::assertSame(1, $this->connector->provider->timesCalled('start'));
    }

    public function test_the_address_of_the_customer_is_written_nowhere_in_clear_and_forgotten_when_it_was_used(): void
    {
        $this->shows(ShownToPay::REQUEST_SENT, 'Sent to somebody@instapay');
        $attempt = $this->begun(['kind' => 'instapay'], self::PAYER);
        $stored = fn (): string => json_encode([DB::table('payment_attempts')->get(), DB::table('payment_requests')->get(), DB::table('payment_attempt_events')->get()]);

        self::assertNotNull(DB::table('payment_attempts')->value('pays_from'));
        self::assertStringNotContainsString('somebody', $stored());
        self::assertArrayNotHasKey('pays_from', $this->rowOf($attempt)->toArray());
        $this->start($attempt);

        self::assertNull(DB::table('payment_attempts')->value('pays_from'));
        self::assertStringNotContainsString('somebody', $stored());
        self::assertSame('Sent to s***@instapay', $this->rowOf($attempt)->toAttempt()->shown->text);
    }

    public function test_an_address_nobody_went_on_with_is_forgotten_and_no_other_thing_is_opened_for_it(): void
    {
        $attempt = $this->begun(['kind' => 'instapay'], self::PAYER);
        $this->travel(25)->hours();
        app(FollowsAttempts::class)->follow();
        self::assertNull($this->rowOf($attempt)->pays_from);

        $this->start($attempt);

        self::assertSame([PaymentState::FAILED, 0], [$this->rowOf($attempt)->state, $this->connector->provider->timesCalled('start')]);
    }

    /** @param array<string, mixed> $paysFrom */
    #[DataProvider('payersThatAreNone')]
    public function test_without_an_address_and_a_yes_nobody_is_asked(array $paysFrom): void
    {
        $this->expectException(PaymentWayNotOfferedException::class);
        $this->begun(['kind' => 'instapay'], $paysFrom);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function payersThatAreNone(): array
    {
        return [
            'no yes' => [['address' => 'somebody@instapay']],
            'a no' => [['address' => 'somebody@instapay', 'agreed' => false]],
            'no address' => [['agreed' => true]],
            'a sentence' => [['address' => 'call me please', 'agreed' => true]],
        ];
    }

    /** Some providers deal in one currency and never name it. */
    public function test_money_without_a_currency_counts_only_where_the_provider_deals_in_one(): void
    {
        $outcome = function (?string $onlyCurrency): array {
            $this->connect(['onlyCurrency' => $onlyCurrency]);
            $attempt = $this->sent(['kind' => 'pay_code', 'programme' => 'fawry']);
            $this->connector->provider->collect($attempt->id, ['currency' => null]);
            app(AsksTheProvider::class)->read(attemptId: $attempt->id);
            $this->order = $this->anOrderOf('AE', (int) $this->account->legal_entity_id);

            return [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised];
        };

        self::assertSame([PaymentState::COLLECTED, null], $outcome('AED'));
        self::assertSame([PaymentState::IN_REVIEW, AttemptRaised::AMOUNT_NOT_TOLD], $outcome(null));
        self::assertSame([PaymentState::IN_REVIEW, AttemptRaised::AMOUNT_NOT_TOLD], $outcome('EGP'));
    }

    /** One that was paid after it had run out, and the one the customer went on with. */
    public function test_two_ways_that_both_took_money_give_one_parcel_one_case_and_no_refund(): void
    {
        $this->shows(ShownToPay::CODE, '770011', now()->addMinutes(5)->toIso8601String());
        $this->connector->endsAs = PaymentState::WAITING;
        $first = $this->sent(['kind' => 'pay_code', 'programme' => 'fawry']);
        $this->travel(6)->minutes();
        $second = $this->sent(['kind' => 'instapay']);
        foreach ([$second, $first, $first] as $attempt) {
            $this->connector->provider->collect($attempt->id);
            app(AsksTheProvider::class)->read(attemptId: $attempt->id);
        }

        self::assertSame([$second->paymentRequestId => 1], CountsWhatWasPaidFor::$times);
        self::assertSame(2, PaymentAttempt::query()->where('raised', AttemptRaised::COLLECTED_TWICE)->count());
        self::assertSame([1, 0], [PaymentFollowUp::query()->count(), $this->connector->provider->timesCalled('refund')]);
    }

    public function test_part_of_a_way_that_goes_back_whole_waits_for_a_person(): void
    {
        $this->connect(['givesBackWhole' => ['pay_later:valu']]);
        $paid = $this->paid(['kind' => 'pay_later', 'programme' => 'valu']);
        $part = new RefundAsked(attempt: $paid, amount: '40', askedAs: 'one', by: 4, orderId: $this->order);

        $this->refuses('this_gateway_gives_back_the_whole_payment_only', fn () => $this->refunds()->ask($part));
        $claim = $this->refunds()->claim($part);

        self::assertSame([RefundState::CLAIMED, '100', 0], [$claim->state, $this->refunds()->left($paid), $this->connector->provider->timesCalled('refund')]);
        self::assertSame($claim->id, $this->refunds()->claim($part)->id, 'One decision is one claim.');
        $closed = $this->refunds()->settleClaim(refund: $claim, wasGivenBack: true, evidence: 'Transfer 11', by: 5);
        self::assertSame([RefundState::BY_HAND, '60'], [$closed->state, $this->refunds()->left($paid)]);
        $this->refuses('what_became_of_this_refund_is_known', fn () => $this->refunds()->settleClaim(refund: $claim, wasGivenBack: false, evidence: 'Again', by: 5));
    }

    public function test_a_claim_is_not_closed_with_more_than_what_is_left_by_then(): void
    {
        $this->connect(['givesBackWhole' => ['pay_later:valu']]);
        $paid = $this->paid(['kind' => 'pay_later', 'programme' => 'valu']);
        $claim = $this->refunds()->claim(new RefundAsked(attempt: $paid, amount: '40', askedAs: 'one'));
        $this->refunds()->ask(new RefundAsked(attempt: $paid, amount: '100', askedAs: 'all'));

        $this->refuses('this_is_more_than_what_is_left_to_give_back', fn () => $this->refunds()->settleClaim(refund: $claim, wasGivenBack: true, evidence: 'Transfer 12', by: 5));
        self::assertSame(RefundState::REFUSED, $this->refunds()->settleClaim(refund: $claim, wasGivenBack: false, evidence: 'It went back whole', by: 5)->state);
    }

    public function test_refunds_have_a_switch_of_their_own(): void
    {
        $paid = $this->paid(['kind' => 'instapay']);
        $all = new RefundAsked(attempt: $paid, amount: '100', askedAs: 'all');
        PaymentAccountWay::query()->where('kind', 'instapay')->update(['refunds' => false]);
        $this->refuses('giving_back_is_switched_off_for_this_way_to_pay', fn () => $this->refunds()->ask($all));

        PaymentAccountWay::query()->where('kind', 'instapay')->update(['refunds' => true, 'pays' => false, 'shows' => false]);
        self::assertSame(RefundState::GIVEN_BACK, $this->refunds()->ask($all)->state, 'New payments are stopped, and the old ones go on.');
    }

    public function test_a_way_that_does_not_go_back_through_its_gateway_is_never_sent(): void
    {
        $this->connect(['givesNothingBack' => ['pay_code']]);
        $paid = $this->paid(['kind' => 'pay_code', 'programme' => 'fawry']);

        $this->refuses('money_paid_this_way_does_not_go_back_through_the_gateway', fn () => $this->refunds()->ask(new RefundAsked(attempt: $paid, amount: '100', askedAs: 'all')));
        self::assertSame(0, $this->connector->provider->timesCalled('refund'));
    }

    public function test_an_attempt_from_before_there_were_ways_has_none(): void
    {
        PaymentAccountWay::query()->delete();
        $this->assignmentOpens('card');

        $attempt = $this->begun(null);

        self::assertNull($attempt->route->way);
        self::assertNull($attempt->shown);
    }

    private function connect(array $described = []): void
    {
        $this->connectors($this->fake = $this->connector = new FakeConnectorOfManyWays(['methods' => PaymentMethodKind::cases(), ...$described], isset($this->connector) ? $this->connector->provider : null));
    }

    private function assignmentOpens(string ...$ways): void
    {
        PaymentAccountAssignment::query()->where('account_id', $this->account->id)->update(['methods' => json_encode($ways)]);
    }

    /** @param array<string, mixed> $more */
    private function carries(string $kind, string $programme = '', array $more = []): void
    {
        PaymentAccountWay::query()->create([
            'account_id' => $this->account->id, 'market' => 'AE', 'company_id' => $this->account->legal_entity_id, 'currency' => 'AED',
            'kind' => $kind, 'programme' => $programme, 'pays' => true, 'shows' => true, ...$more,
        ]);
    }

    private function shows(string $as, ?string $text = null, ?string $endsAt = null): void
    {
        $this->connector->shows = new ShownToPay(as: $as, text: $text, endsAt: $endsAt);
    }

    /** @return array<string, string> */
    private function withPlan(string $plan): array
    {
        $way = new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'valu');
        $context = $this->aContext('AE', (int) $this->account->legal_entity_id, 'AED', '100');

        return ['kind' => 'pay_later', 'programme' => 'valu', 'plan' => app(PlanMark::class)->onto(plan: $plan, accountId: $this->account->id, context: $context, way: $way)];
    }

    private function addressOf(mixed $way, ?array $paysFrom = null): string
    {
        $payment = $this->aPaymentFor(currency: 'AED', amount: 100, order: $this->order);
        $payment->additional_data = json_encode([...json_decode($payment->additional_data, true), StartsAPayment::WAY => $way, StartsAPayment::PAYS_FROM => $paysFrom]);

        return $this->inStorefront('AE', static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));
    }

    private function begun(mixed $way, ?array $paysFrom = null): Attempt
    {
        $address = $this->addressOf($way, $paysFrom);

        return PaymentAttempt::query()->findOrFail(basename($address))->toAttempt();
    }

    private function start(Attempt $attempt): void
    {
        app(AsksTheProvider::class)->start(attemptId: $attempt->id, returnTo: 'https://shop.test/back', notifyAt: '');
    }

    private function sent(mixed $way, ?array $paysFrom = null): Attempt
    {
        $attempt = $this->begun($way, $paysFrom);
        $this->start($attempt);

        return $attempt;
    }

    private function paid(mixed $way): PaymentAttempt
    {
        $attempt = $this->sent($way);
        $this->connector->provider->collect($attempt->id);
        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        return $this->rowOf($attempt);
    }

    private function staysClosed(mixed $way, bool $isTaken, ?array $paysFrom = null): void
    {
        try {
            $this->begun($way, $paysFrom);
            self::fail('A second way was opened beside the first.');
        } catch (PaymentIsStillDecidedException $held) {
            self::assertSame($isTaken, $held->isTaken);
        }
    }

    private function refunds(): GivesMoneyBack
    {
        return app(GivesMoneyBack::class);
    }

    private function refuses(string $words, callable $act): void
    {
        try {
            $act();
            self::fail('It was let through.');
        } catch (DomainException $refused) {
            self::assertSame($words, $refused->getMessage());
        }
    }
}
