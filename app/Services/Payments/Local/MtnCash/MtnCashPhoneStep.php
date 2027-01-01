<?php

namespace App\Services\Payments\Local\MtnCash;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use SensitiveParameter;

/**
 * The phone of the wallet, the code MTN sends to it, and what became of the invoice.
 *
 * Before every step the invoice is read, so nobody is sent a code for one that is paid or closed. The phone and the code pass through and are kept nowhere:
 * a code of six figures can be guessed back from its digest, so the digest is as secret as the code.
 */
final class MtnCashPhoneStep
{
    public const KEPT_OPERATION = 'mtn_operation';

    private const PAID = '409';

    private const WORDS = [
        '302' => 'mtn_cash_is_not_available_choose_another_way',
        '403' => 'this_wallet_is_stopped_for_now_ask_mtn',
        '404' => 'this_number_has_no_mtn_cash_wallet',
        '603' => 'the_time_for_this_payment_is_over_start_again',
        '609' => 'the_time_for_this_payment_is_over_start_again',
        '660' => 'the_code_was_wrong_too_often_start_again',
        '661' => 'the_code_is_too_old_ask_for_a_new_one',
        '662' => 'the_code_is_not_right_try_again',
    ];

    public function __construct(private readonly MtnCashConnector $connector, private readonly MtnCashClient $mtn)
    {
    }

    public function send(AccountInUse $account, Attempt $attempt, #[SensitiveParameter] string $phone): MtnCashStep
    {
        $wallet = self::walletOf(phone: $phone);

        if ($wallet === null) {
            return new MtnCashStep(words: 'write_an_mtn_number_that_begins_with_09');
        }

        $standing = $this->connector->read(account: $account, attempt: $attempt);

        if ($standing->state !== PaymentState::WAITING) {
            return new MtnCashStep(words: self::wordsFor(state: $standing->state), answer: $standing);
        }

        $reply = $this->mtn->ask(account: $account, name: 'pos_web/payment_phone/initiate', body: [
            'Phone' => $wallet,
            'Invoice' => MtnCashInvoice::numberOf(attempt: $attempt),
            'Guid' => MtnCashInvoice::guidOf(attempt: $attempt),
        ]);
        $errno = $reply?->text('Errno') ?: '0';

        if ($reply?->isGood() !== true) {
            return new MtnCashStep(words: 'mtn_did_not_answer_wait_a_little_and_try_again');
        }

        if ($errno === self::PAID) {
            return $this->whatBecameOf(account: $account, attempt: $attempt);
        }

        $operation = $reply->text('OperationNumber');

        return $errno === '0' && $operation !== ''
            ? new MtnCashStep(words: 'the_code_is_on_its_way_to_your_phone', isDone: true, keep: [self::KEPT_OPERATION => $operation])
            : new MtnCashStep(words: self::WORDS[$errno] ?? 'the_code_could_not_be_sent');
    }

    public function confirm(AccountInUse $account, Attempt $attempt, #[SensitiveParameter] string $phone, string $operation, #[SensitiveParameter] string $code): MtnCashStep
    {
        $wallet = self::walletOf(phone: $phone);

        if ($wallet === null || $operation === '' || preg_match('/^\d{6}$/D', $code) !== 1) {
            return new MtnCashStep(words: 'the_code_has_6_figures');
        }

        $standing = $this->connector->read(account: $account, attempt: $attempt);

        if ($standing->state !== PaymentState::WAITING) {
            return new MtnCashStep(words: self::wordsFor(state: $standing->state), answer: $standing, isDone: $standing->state->isMoneyTaken());
        }

        $reply = $this->mtn->ask(account: $account, name: 'pos_web/payment_phone/confirm', body: [
            'Phone' => $wallet,
            'Guid' => MtnCashInvoice::guidOf(attempt: $attempt),
            'OperationNumber' => ctype_digit($operation) ? (int) $operation : $operation,
            'Invoice' => MtnCashInvoice::numberOf(attempt: $attempt),
            'Code' => base64_encode(hash('sha256', $code, true)),
        ]);
        $step = $this->whatBecameOf(account: $account, attempt: $attempt);
        $errno = $reply?->isGood() === true ? $reply->text('Errno') : '';

        // The invoice decides. What MTN said of the code is told only while the invoice still waits for the right one.
        return $step->answer?->state === PaymentState::WAITING && isset(self::WORDS[$errno])
            ? new MtnCashStep(words: self::WORDS[$errno], answer: $step->answer)
            : $step;
    }

    private function whatBecameOf(AccountInUse $account, Attempt $attempt): MtnCashStep
    {
        $answer = $this->connector->read(account: $account, attempt: $attempt);

        return new MtnCashStep(words: self::wordsFor(state: $answer->state), answer: $answer, isDone: $answer->state->isMoneyTaken());
    }

    private static function wordsFor(PaymentState $state): string
    {
        return match ($state) {
            PaymentState::COLLECTED => 'the_payment_is_done',
            PaymentState::FAILED => 'the_payment_did_not_go_through_no_money_was_taken',
            PaymentState::CANCELLED, PaymentState::EXPIRED => 'the_time_for_this_payment_is_over_start_again',
            default => 'we_are_checking_your_payment_do_not_pay_again',
        };
    }

    /** A Syrian mobile as MTN writes it, 9639 and eight more, from any of the ways people write one. */
    private static function walletOf(#[SensitiveParameter] string $phone): ?string
    {
        $digits = preg_replace('/^(00963|963|0)/', '', (string) preg_replace('/\D+/', '', $phone));

        return preg_match('/^9\d{8}$/D', (string) $digits) === 1 ? '963' . $digits : null;
    }
}
