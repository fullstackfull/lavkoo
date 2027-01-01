<?php

namespace Tests\Feature\PaymentEngine\Ziina;

use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Ziina\ZiinaConnector;
use Illuminate\Support\Str;
use Tests\Support\Payments\PaysWithZiina;
use Tests\Support\Payments\SimulatedZiina;
use Tests\TestCase;

/** On a simulator of the documentation. Nothing here was verified with Ziina. */
class ARefundThroughZiinaTest extends TestCase
{
    use PaysWithZiina;

    private SimulatedZiina $ziina;

    private ZiinaConnector $connector;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ziina = SimulatedZiina::open();
        $this->ziina->account(token: 'made-up-token');
        $this->connector = app(ZiinaConnector::class);
    }

    public function test_part_and_then_the_rest_each_with_a_state_of_its_own(): void
    {
        $paid = $this->paid('100.00', 'SAR');

        $part = $this->giveBack($paid, '30.00', 'first');
        $rest = $this->giveBack($paid, '70.00', 'second');
        $this->assertSame([RefundState::WAITING, 3000, 'SAR'], [$part->state, $part->units, $part->currency], 'asked for is not given back');
        $this->assertSame(RefundState::WAITING, $rest->state);
        $this->assertNotSame($part->reference, $rest->reference);

        $this->ziina->refundBecomes($part->reference, 'completed');
        $this->ziina->refundBecomes($rest->reference, 'failed');
        $this->assertSame(RefundState::GIVEN_BACK, $this->read($paid, $part)->state);
        $this->assertSame(RefundState::REFUSED, $this->read($paid, $rest)->state);
    }

    public function test_more_than_is_left_is_refused_by_ziina(): void
    {
        $paid = $this->paid('100.00', 'AED');
        $this->giveBack($paid, '60.00', 'first');

        $this->assertSame(RefundState::REFUSED, $this->giveBack($paid, '60.00', 'second')->state);
        $this->assertCount(1, $this->ziina->refunds());
    }

    public function test_the_same_refund_asked_for_ten_times_is_given_once(): void
    {
        $paid = $this->paid('100.00', 'AED');
        $references = [];

        foreach (range(1, 10) as $ignored) {
            $answer = $this->giveBack($paid, '20.00', 'the-same');
            $this->assertSame(RefundState::WAITING, $answer->state);
            $references[] = $answer->reference;
        }

        $this->assertCount(1, array_unique($references));
        $this->assertCount(1, $this->ziina->refunds());
    }

    public function test_a_refund_whose_answer_was_cut_off_is_found_by_our_own_number(): void
    {
        $paid = $this->paid('100.00', 'AED');
        $this->ziina->losesTheNextAnswer();

        $lost = $this->giveBack($paid, '20.00', 'cut');
        $this->assertSame(RefundState::UNKNOWN, $lost->state);
        $this->assertNotNull($lost->reference);
        $this->assertSame([RefundState::WAITING, 2000], [$this->read($paid, $lost)->state, $this->read($paid, $lost)->units]);
        $this->assertCount(1, $this->ziina->askedTo('POST', '/refund'));
    }

    public function test_a_number_that_is_already_ours_is_sent_as_it_is(): void
    {
        $key = (string) Str::uuid();

        $this->assertSame($key, $this->giveBack($this->paid('100.00', 'AED'), '20.00', $key)->reference);
        $this->assertTrue($this->ziina->askedTo('POST', '/refund')[0]['body']['test']);
    }

    public function test_nothing_is_sent_for_a_payment_that_is_not_ours_to_give_back(): void
    {
        $paid = $this->paid('100.00', 'AED');
        $dirhams = $this->connector->amount('20', 'AED');
        $asked = count($this->ziina->asked);

        $this->assertSame(RefundState::REFUSED, $this->connector->refund($this->ziinaAccount(id: 8), $paid, $dirhams, 'x')->state);
        $this->assertSame(RefundState::REFUSED, $this->connector->refund($this->ziinaAccount(), $paid, $this->connector->amount('20', 'SAR'), 'x')->state);
        $this->assertSame(RefundState::REFUSED, $this->connector->refund($this->ziinaAccount(), $this->attemptOf('100.00', 'AED'), $dirhams, 'x')->state);
        $this->assertCount($asked, $this->ziina->asked);
    }

    public function test_the_refund_of_another_payment_is_not_read_as_ours(): void
    {
        $first = $this->paid('100.00', 'AED');
        $second = $this->paid('100.00', 'AED');
        $refund = $this->giveBack($first, '20.00', 'of-the-first');
        $this->ziina->refundBecomes($refund->reference, 'completed');

        $this->assertSame(RefundState::UNKNOWN, $this->read($second, $refund)->state);
    }

    private function paid(string $amount, string $currency): Attempt
    {
        $attempt = $this->attemptOf(amount: $amount, currency: $currency);
        $attempt = $this->after($attempt, $this->connector->start($this->ziinaAccount(), $attempt, 'https://shop.example/back', ''));
        $this->ziina->becomes($attempt->providerReference, 'completed');

        return $attempt;
    }

    private function giveBack(Attempt $paid, string $amount, string $key): RefundAnswer
    {
        return $this->connector->refund(
            account: $this->ziinaAccount(),
            attempt: $paid,
            amount: $this->connector->amount(amount: $amount, currency: $paid->route->currency),
            idempotencyKey: $key,
        );
    }

    private function read(Attempt $paid, RefundAnswer $refund): RefundAnswer
    {
        return $this->connector->readRefund(account: $this->ziinaAccount(), attempt: $paid, refundReference: $refund->reference);
    }
}
