<?php

namespace Tests\Feature\PaymentEngine\LocalGateways;

use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Local\Paymera\PaymeraConnector;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\PaysLocally;
use Tests\Support\Payments\SimulatedPaymera;
use Tests\TestCase;

class APaymentThroughPaymeraTest extends TestCase
{
    use PaysLocally;

    private SimulatedPaymera $paymera;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paymera = SimulatedPaymera::open([
            'TERM-1' => 'Basic ' . base64_encode('shop:made-up-token'),
            'TERM-2' => 'Bearer made-up-second',
        ]);
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function terminalsNobodyProved(): array
    {
        return [
            'no currency recorded' => [['terminal_currency' => ''], 'not_sent_terminal_currency_not_recorded_as_syp'],
            'a dollar terminal' => [['terminal_currency' => 'USD'], 'not_sent_terminal_currency_not_recorded_as_syp'],
            'no unit recorded' => [['terminal_unit' => ''], 'not_sent_terminal_unit_not_proven'],
            'a unit without what proved it' => [['unit_proof' => ' '], 'not_sent_terminal_unit_not_proven'],
            'no token' => [['token' => ''], 'not_sent_keys_missing'],
        ];
    }

    /** @param array<string, string> $with */
    #[DataProvider('terminalsNobodyProved')]
    public function test_nothing_is_sent_before_the_currency_and_the_unit_of_the_terminal_are_recorded(array $with, string $reason): void
    {
        $account = $this->account($with);

        $answer = $this->start($account, $this->attemptThrough($account, '1500', 'SYP', 'SY'));

        $this->assertSame([PaymentState::FAILED, $reason], [$answer->state, $answer->said]);
        $this->assertFalse((new PaymeraConnector())->check($account)->passed);
        $this->assertSame([], $this->paymera->asked);
    }

    public function test_an_amount_that_is_not_whole_pounds_is_refused_and_never_rounded(): void
    {
        $answer = $this->start($this->account(), $this->attemptThrough($this->account(), '12.75', 'SYP', 'SY'));

        $this->assertSame([PaymentState::FAILED, 'not_sent_amount_not_exact'], [$answer->state, $answer->said]);
        $this->assertSame([], $this->paymera->asked);
        $this->assertSame(1500, (new PaymeraConnector())->amount('1500.000', 'SYP')->units);
        $this->expectException(AmountNotExact::class);
        (new PaymeraConnector())->amount('12.75', 'SYP');
    }

    public function test_what_was_agreed_what_is_asked_and_what_is_read_are_one_figure(): void
    {
        $attempt = $this->started('150000');

        $this->assertSame([150000, 'TERM-1', 'Payment ' . $attempt->id], [$this->paymera->asked[0]['body']['amount'], $this->paymera->asked[0]['body']['terminalId'], $this->paymera->asked[0]['body']['notes']]);
        $this->assertStringStartsWith('https://egate-t.paymera.cc/', $this->paymera->asked[0]['url']);

        $this->paymera->becomes('PM-1', ['status' => 'A', 'rrn' => 'RRN-1']);
        $answer = (new PaymeraConnector())->read($this->account(), $attempt);
        $this->assertSame([PaymentState::COLLECTED, 150000, 'PM-1', 'RRN-1'], [$answer->state, $answer->units, $answer->reference, $answer->keep['paymera_rrn']]);
        $this->assertNull($answer->currency, 'Paymera names none, and none is put in its mouth');
    }

    /** @return array<string, array{array<string, mixed>, PaymentState, ?string}> */
    public static function whatPaymeraMaySay(): array
    {
        return [
            'accepted' => [['status' => 'A', 'rrn' => 'R'], PaymentState::COLLECTED, null],
            'waiting' => [['status' => 'P'], PaymentState::WAITING, null],
            'failed' => [['status' => 'F'], PaymentState::FAILED, null],
            'cancelled' => [['status' => 'C'], PaymentState::CANCELLED, null],
            'a word nobody knows' => [['status' => 'X'], PaymentState::UNKNOWN, null],
            'accepted at another figure' => [['status' => 'A', 'rrn' => 'R', 'amount' => 1501], PaymentState::IN_REVIEW, 'accepted_at_another_figure'],
            'accepted at a fraction' => [['status' => 'A', 'rrn' => 'R', 'amount' => 1500.5], PaymentState::IN_REVIEW, 'accepted_at_another_figure'],
            'accepted at another terminal' => [['status' => 'A', 'rrn' => 'R', 'terminalId' => 'TERM-9'], PaymentState::IN_REVIEW, 'accepted_at_another_terminal'],
            'accepted with no proof at all' => [['status' => 'A', 'amount' => null], PaymentState::IN_REVIEW, 'accepted_without_a_proof'],
        ];
    }

    /** @param array<string, mixed> $says */
    #[DataProvider('whatPaymeraMaySay')]
    public function test_every_state_is_read_for_what_it_is(array $says, PaymentState $state, ?string $said): void
    {
        $attempt = $this->started();
        $this->paymera->becomes('PM-1', $says);

        $answer = (new PaymeraConnector())->read($this->account(), $attempt);

        $this->assertSame([$state, $said], [$answer->state, $answer->said]);
    }

    public function test_a_payment_still_waiting_is_accepted_later_and_a_second_press_makes_no_second_payment(): void
    {
        $attempt = $this->started();
        $this->assertSame(PaymentState::WAITING, $this->start($this->account(), $attempt)->state);
        $this->assertTrue(PaymentState::WAITING->isUndecided(), 'the customer is told to wait, and not asked for money again');
        $this->assertCount(1, $this->paymera->payments);

        $this->paymera->becomes('PM-1', ['status' => 'A', 'rrn' => 'R']);
        $answers = array_map(fn (): ProviderAnswer => (new PaymeraConnector())->read($this->account(), $attempt), range(1, 10));
        $this->assertCount(1, array_unique(array_map(static fn (ProviderAnswer $one): string => $one->state->value . $one->reference . $one->units, $answers)));
    }

    public function test_a_lost_answer_stays_unknown_and_nothing_is_sent_again(): void
    {
        $attempt = $this->attemptThrough($this->account(), '1500', 'SYP', 'SY');
        $this->paymera->loseTheNextAnswer();

        $lost = $this->start($this->account(), $attempt);
        $again = $this->start($this->account(), $this->after($attempt, $lost));

        $this->assertSame([PaymentState::UNKNOWN, PaymentState::UNKNOWN], [$lost->state, $again->state]);
        $this->assertCount(1, $this->paymera->payments);
    }

    public function test_an_attempt_is_asked_about_at_its_own_terminal_alone(): void
    {
        $attempt = $this->started();
        $second = $this->accountOf(PaymeraConnector::KEY, ['terminal_id' => 'TERM-2', 'token' => 'made-up-second', 'secret_key' => 's', 'platform' => 'made-up'], id: 8);
        $asked = count($this->paymera->asked);

        $this->assertSame('another_account', (new PaymeraConnector())->read($second, $attempt)->said);
        $this->assertCount($asked, $this->paymera->asked);
    }

    /** What a terminal is recorded with decides whether a payment starts, and never how an old one is read. */
    public function test_an_old_attempt_is_read_after_the_record_of_the_terminal_was_taken_back(): void
    {
        $attempt = $this->started();
        $this->paymera->becomes('PM-1', ['status' => 'A', 'rrn' => 'R']);

        $this->assertSame(PaymentState::COLLECTED, (new PaymeraConnector())->read($this->account(['unit_proof' => '', 'terminal_currency' => 'USD']), $attempt)->state);
    }

    public function test_the_platform_name_is_sent_only_where_the_account_has_one(): void
    {
        $with = ['terminal_id' => 'TERM-2', 'token' => 'made-up-second', 'username' => '', 'secret_key' => 'made-up-key'];
        $this->start($this->account($with + ['platform' => 'made-up-platform']), $this->attemptThrough($this->account(), '5', 'SYP', 'SY'));
        $this->start($this->account($with), $this->attemptThrough($this->account(), '5', 'SYP', 'SY'));

        $this->assertSame([['made-up-platform'], null], array_map(static fn (array $one): ?array => $one['headers']['X-Platform'] ?? null, $this->paymera->asked));
    }

    public function test_nothing_it_sends_is_believed_and_nothing_is_given_back_through_it(): void
    {
        $this->assertFalse((new PaymeraConnector())->vouchesFor($this->account(), Request::create('/told', 'POST', ['status' => 'A'])));
        $refund = (new PaymeraConnector())->refund($this->account(), $this->started(), ExactAmount::of('5', 'SYP', 0), 'k');
        $this->assertSame(RefundState::BY_HAND, $refund->state);
    }

    private function started(string $amount = '1500'): Attempt
    {
        $attempt = $this->attemptThrough($this->account(), $amount, 'SYP', 'SY');

        return $this->after($attempt, $this->start($this->account(), $attempt));
    }

    /** @param array<string, string> $with */
    private function account(array $with = []): AccountInUse
    {
        return $this->accountOf(PaymeraConnector::KEY, $with + [
            'terminal_id' => 'TERM-1', 'username' => 'shop', 'token' => 'made-up-token', 'terminal_currency' => 'SYP', 'terminal_unit' => 'whole', 'unit_proof' => 'PM-TEST-77',
        ]);
    }

    private function start(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        // The language of the page is read for Paymera; no shop stands behind this test.
        $this->app->setLocale('en');

        return (new PaymeraConnector())->start($account, $attempt, 'https://shop.example/back', 'https://shop.example/told');
    }
}
