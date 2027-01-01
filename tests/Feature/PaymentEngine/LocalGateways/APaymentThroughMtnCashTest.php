<?php

namespace Tests\Feature\PaymentEngine\LocalGateways;

use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use App\Services\Payments\Local\MtnCash\MtnCashInvoice;
use App\Services\Payments\Local\MtnCash\MtnCashPhoneStep;
use App\Services\Payments\Local\MtnCash\MtnCashStep;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\NamesOfProvidersAreMadeUp;
use Tests\Support\Payments\PaysLocally;
use Tests\Support\Payments\SimulatedMtnCash;
use Tests\TestCase;

class APaymentThroughMtnCashTest extends TestCase
{
    use PaysLocally;

    private const PHONE = '0944 123 456';

    private static ?string $key = null;

    private SimulatedMtnCash $mtn;

    /** @var list<string> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$key === null) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), self::$key);
        }
        $this->mtn = SimulatedMtnCash::open(self::$key, 'TERM-1');
        Event::listen(MessageLogged::class, function (MessageLogged $line): void {
            $this->logged[] = $line->message . json_encode($line->context);
        });
    }

    /** @return array<string, array{string, string, int}> */
    public static function terminalsAndTheirCoins(): array
    {
        return ['hundredths' => ['100', '1500.50', 150050], 'whole pounds' => ['1', '1500', 1500], 'thousandths' => ['1000', '1500.50', 1500500]];
    }

    #[DataProvider('terminalsAndTheirCoins')]
    public function test_the_amount_is_counted_in_the_coins_the_terminal_said_it_counts(string $fractional, string $amount, int $coins): void
    {
        $account = $this->account(['currency_fractional' => $fractional]);
        $attempt = $this->attemptThrough($account, $amount, 'SYP', 'SY');
        $attempt = $this->after($attempt, $this->start($account, $attempt));
        $number = MtnCashInvoice::numberOf($attempt);

        $this->assertSame($coins, $this->mtn->invoices[$number]['Amount']);
        $this->mtn->invoices[$number]['Status'] = 9;
        $answer = $this->connector()->read($account, $attempt);
        $this->assertSame([PaymentState::COLLECTED, $coins], [$answer->state, $answer->units]);
        $this->assertSame($coins, $this->connector()->amountFor($account, $amount, 'SYP')->units, 'what the engine keeps of the attempt is counted as the invoice is');

        // A terminal set up anew counts otherwise, and the old invoice is read as it was made.
        $anew = $this->connector()->read($this->account(['currency_fractional' => $fractional === '1' ? '100' : '1']), $attempt);
        $this->assertSame([PaymentState::COLLECTED, $coins], [$anew->state, $anew->units]);
    }

    /** @return array<string, array{array<string, string>, string, string}> */
    public static function whatIsNotSent(): array
    {
        return [
            'how many coins make a pound was not recorded' => [['currency_fractional' => ''], '1500', 'not_sent_coins_not_recorded'],
            'a fraction at a terminal of whole pounds' => [['currency_fractional' => '1'], '12.75', 'not_sent_amount_not_exact'],
            'an address that is not safe' => [['api_url' => 'http://mtn.example/pos'], '1500', 'not_sent_address_is_not_theirs'],
            'an address of somebody else' => [['api_url' => 'https://mtn.example.other.example/pos'], '1500', 'not_sent_address_is_not_theirs'],
            'an address inside the network' => [['api_url' => 'https://169.254.169.254/latest'], '1500', 'not_sent_address_is_not_theirs'],
            'a key that is none' => [['private_key' => 'x'], '1500', 'not_sent_keys_missing'],
        ];
    }

    /** @param array<string, string> $with */
    #[DataProvider('whatIsNotSent')]
    public function test_nothing_is_sent_where_it_cannot_be_sent_exactly(array $with, string $amount, string $reason): void
    {
        $account = $this->account($with);
        $answer = $this->start($account, $this->attemptThrough($account, $amount, 'SYP', 'SY'));

        $this->assertSame([PaymentState::FAILED, $reason], [$answer->state, $answer->said]);
        $this->assertSame([], $this->mtn->asked);
    }

    public function test_while_no_host_of_mtn_is_known_nothing_is_sent_and_the_check_says_what_is_missing(): void
    {
        $this->assertSame([], (require config_path('mtn_cash.php'))['hosts'], 'a host is added from the contract with MTN, and this line with it');
        config(['mtn_cash.hosts' => []]);

        $this->assertSame('not_sent_address_of_the_contract_missing', $this->start($this->account(), $this->attempt())->said);
        $check = $this->connector()->check($this->account());
        $this->assertSame([false, false, 'mtn_check_address_of_the_contract_missing'], [$check->asked, $check->passed, $check->words]);
        $this->assertSame([], $this->mtn->asked);
    }

    public function test_a_host_of_mtn_that_leads_into_the_network_is_sent_nothing(): void
    {
        NamesOfProvidersAreMadeUp::inThisApplication(but: ['mtn.example' => ['10.0.0.7']]);

        $this->assertSame(PaymentState::UNKNOWN, $this->start($this->account(), $this->attempt())->state);
        $this->assertSame([], $this->mtn->asked);
    }

    public function test_two_presses_and_a_lost_answer_make_one_invoice(): void
    {
        $attempt = $this->attempt();
        $this->mtn->loses = ['pos_web/invoice/create'];

        // The answer is lost although the invoice was made: it is looked for, and found.
        $this->assertSame(PaymentState::WAITING, $this->start($this->account(), $attempt)->state);
        $this->assertSame(PaymentState::WAITING, $this->start($this->account(), $attempt)->state);

        $this->assertCount(1, $this->mtn->invoices);
        $this->assertSame(1, $this->mtn->countOf('pos_web/invoice/create'));
    }

    public function test_an_invoice_the_other_press_made_in_between_is_taken_and_not_called_a_failure(): void
    {
        $attempt = $this->attempt();
        $this->start($this->account(), $attempt);
        // This press looked before the other had made it.
        $this->mtn->refuses = ['pos_web/invoice/get' => 601];

        $this->assertSame(PaymentState::WAITING, $this->start($this->account(), $attempt)->state);
        $this->assertCount(1, $this->mtn->invoices);
    }

    public function test_where_mtn_cannot_be_asked_nothing_is_made_and_nothing_is_called_failed(): void
    {
        $attempt = $this->attempt();
        $this->mtn->loses = ['pos_web/invoice/get'];

        $this->assertSame(PaymentState::UNKNOWN, $this->start($this->account(), $attempt)->state);
        $this->assertSame([], $this->mtn->invoices);
        $this->assertSame(PaymentState::WAITING, $this->start($this->account(), $attempt)->state);
    }

    public function test_a_right_code_pays_and_the_invoice_says_so(): void
    {
        $attempt = $this->started();
        $sent = $this->steps()->send($this->account(), $attempt, self::PHONE);
        $this->assertTrue($sent->isDone);
        $attempt = $this->after($attempt, new ProviderAnswer(state: $attempt->state, keep: $sent->keep));

        $step = $this->confirm($attempt, SimulatedMtnCash::CODE);

        $this->assertSame([PaymentState::COLLECTED, true], [$step->answer->state, $step->isDone]);
        $this->assertSame('963944123456', $this->mtn->asked[3]['body']['Phone']);
        $this->confirm($attempt, SimulatedMtnCash::CODE);
        $this->assertSame(1, $this->mtn->countOf('pos_web/payment_phone/confirm'), 'a paid invoice is not paid again');
    }

    /** @return array<string, array{int, string}> */
    public static function whatMtnSaysOfACode(): array
    {
        return ['wrong' => [662, 'the_code_is_not_right_try_again'], 'too old' => [661, 'the_code_is_too_old_ask_for_a_new_one'], 'too often' => [660, 'the_code_was_wrong_too_often_start_again']];
    }

    #[DataProvider('whatMtnSaysOfACode')]
    public function test_a_code_that_does_not_do_is_told_in_words_and_fails_nothing(int $errno, string $words): void
    {
        $attempt = $this->started();
        $this->mtn->refuses = ['pos_web/payment_phone/confirm' => $errno];

        $step = $this->confirm($attempt, '000000');

        $this->assertSame([$words, PaymentState::WAITING, false], [$step->words, $step->answer->state, $step->isDone]);
    }

    public function test_a_lost_answer_to_the_code_is_read_from_the_invoice(): void
    {
        $attempt = $this->started();
        $this->mtn->loses = ['pos_web/payment_phone/confirm'];

        $this->assertSame(PaymentState::COLLECTED, $this->confirm($attempt, SimulatedMtnCash::CODE)->answer->state);
    }

    public function test_an_invoice_still_in_progress_asks_nobody_to_pay_again(): void
    {
        $attempt = $this->started();
        $this->mtn->isSlow = true;

        $step = $this->confirm($attempt, SimulatedMtnCash::CODE);

        $this->assertSame(['we_are_checking_your_payment_do_not_pay_again', PaymentState::WAITING], [$step->words, $step->answer->state]);
    }

    /** @return array<string, array{int, PaymentState}> */
    public static function statusesOfAnInvoice(): array
    {
        return [
            'cancelled' => [0, PaymentState::CANCELLED], 'open' => [1, PaymentState::WAITING], 'in progress' => [5, PaymentState::WAITING],
            'failed' => [8, PaymentState::FAILED], 'paid' => [9, PaymentState::COLLECTED], 'a number nobody knows' => [4, PaymentState::UNKNOWN],
        ];
    }

    #[DataProvider('statusesOfAnInvoice')]
    public function test_every_status_of_an_invoice_is_read_for_what_it_is(int $status, PaymentState $state): void
    {
        $attempt = $this->started();
        $this->mtn->invoices[MtnCashInvoice::numberOf($attempt)]['Status'] = $status;

        $this->assertSame($state, $this->connector()->read($this->account(), $attempt)->state);
    }

    public function test_an_invoice_paid_at_another_figure_is_left_for_a_person(): void
    {
        $attempt = $this->started();
        $this->mtn->invoices[MtnCashInvoice::numberOf($attempt)]['Status'] = 9;
        $this->mtn->statesMore = 1;

        $answer = $this->connector()->read($this->account(), $attempt);

        $this->assertSame([PaymentState::IN_REVIEW, 'invoice_at_another_figure', null], [$answer->state, $answer->said, $answer->units]);
    }

    public function test_an_attempt_is_asked_about_at_its_own_terminal_alone(): void
    {
        $attempt = $this->started();
        $asked = count($this->mtn->asked);
        $other = $this->accountOf(MtnCashConnector::KEY, $this->credentials(), id: 8);

        $this->assertSame('another_account', $this->connector()->read($other, $attempt)->said);
        $this->assertCount($asked, $this->mtn->asked);
    }

    public function test_neither_the_phone_nor_the_code_is_kept_or_logged(): void
    {
        $attempt = $this->started();
        $sent = $this->steps()->send($this->account(), $attempt, self::PHONE);
        $this->mtn->loses = ['pos_web/payment_phone/confirm'];
        $step = $this->confirm($attempt, SimulatedMtnCash::CODE);

        $written = json_encode([$sent, $step, $this->logged]);
        foreach ([SimulatedMtnCash::CODE, '944123456', base64_encode(hash('sha256', SimulatedMtnCash::CODE, true)), 'PRIVATE KEY'] as $secret) {
            $this->assertStringNotContainsString(trim(json_encode($secret), '"'), $written);
        }
    }

    public function test_money_is_given_back_by_hand(): void
    {
        $this->assertSame(RefundState::BY_HAND, $this->connector()->refund($this->account(), $this->started(), ExactAmount::of('5', 'SYP', 2), 'k')->state);
    }

    private function confirm(Attempt $attempt, string $code): MtnCashStep
    {
        return $this->steps()->confirm($this->account(), $attempt, self::PHONE, '88001', $code);
    }

    private function started(): Attempt
    {
        $attempt = $this->attempt();

        return $this->after($attempt, $this->start($this->account(), $attempt));
    }

    private function attempt(): Attempt
    {
        return $this->attemptThrough($this->account(), '1500.50', 'SYP', 'SY');
    }

    /** @param array<string, string> $with */
    private function account(array $with = []): AccountInUse
    {
        return $this->accountOf(MtnCashConnector::KEY, $with + $this->credentials());
    }

    /** @return array<string, string> */
    private function credentials(): array
    {
        return ['terminal_id' => 'TERM-1', 'api_url' => SimulatedMtnCash::ADDRESS, 'private_key' => self::$key, 'currency_fractional' => '100'];
    }

    private function start(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->connector()->start($account, $attempt, 'https://shop.example/back', 'https://shop.example/told');
    }

    private function connector(): MtnCashConnector
    {
        return app(MtnCashConnector::class);
    }

    private function steps(): MtnCashPhoneStep
    {
        return app(MtnCashPhoneStep::class);
    }
}
