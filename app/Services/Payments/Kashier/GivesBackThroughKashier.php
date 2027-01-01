<?php

namespace App\Services\Payments\Kashier;

use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Local\ProviderReply;

/**
 * Gives money back on the order it came by. Kashier documents no key that makes a repeated request one, so a call whose answer was lost is not known and is
 * never sent again. A part is asked for only where the payment was by card; a whole refund never takes its place.
 */
final class GivesBackThroughKashier
{
    /** As the order names the way. Every other way waits for the contract to say that a part can be given back. */
    private const GIVES_BACK_A_PART = ['card'];

    /** The page on refunds names no way, and only those of cards and InstaPay say that they give back. Money of these is given back by hand until the contract says more. */
    public const WAITS_FOR_THE_CONTRACT = ['mobile_wallet', 'pay_code', 'bank_instalments', 'pay_later'];

    private const IN_PROGRESS = ['20308', '20310'];

    /** The provider could not say, or says that it was given back before, perhaps by the very request whose answer was lost. */
    private const NOT_KNOWN = ['20302', '20904', '20999'];

    /** Whether an order is called otherwise after a part of it went back is not clear from the documentation, so both words are taken. */
    private const HOLDS_MONEY = ['CAPTURED', 'PARTIALLY_REFUNDED'];

    private const STATES = [
        'SUCCESS' => RefundState::GIVEN_BACK,
        'PENDING' => RefundState::WAITING,
        'INITIATED' => RefundState::WAITING,
        'FAILURE' => RefundState::REFUSED,
        'EXPIRED' => RefundState::REFUSED,
        'CANCEL' => RefundState::REFUSED,
        'REVOKED' => RefundState::REFUSED,
    ];

    public function __construct(private readonly KashierClient $kashier, private readonly ReadsAKashierPayment $payments)
    {
    }

    public function give(AccountInUse $account, Attempt $attempt, ExactAmount $amount, ?string $reason): RefundAnswer
    {
        $order = $this->payments->orderOf(account: $account, attempt: $attempt);
        $whole = KashierMoney::of(amount: $attempt->route->amount, currency: $attempt->route->currency);
        $number = KashierMoney::number(amount: $amount);
        $isAPart = $amount->units < $whole->units;

        $refusal = match (true) {
            $amount->currency !== $whole->currency => 'another_currency',
            $amount->units < 1 || $amount->units > $whole->units || $number === null => 'amount',
            is_string($order) => $order,
            $order->text('orderId') === '' || $order->text('orderId') !== $attempt->providerReference => 'another_order',
            !in_array($order->text('status'), self::HOLDS_MONEY, true) => 'order_is_not_captured',
            in_array($attempt->route->way?->kind->value, self::WAITS_FOR_THE_CONTRACT, true) => 'a_refund_of_this_way_needs_the_contract',
            $isAPart && !in_array($order->text('method'), self::GIVES_BACK_A_PART, true) => 'a_part_needs_the_contract',
            default => null,
        };

        if ($refusal !== null) {
            return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $refusal);
        }

        $reply = $this->kashier->changeOrder(account: $account, orderId: $attempt->providerReference, operation: [
            'apiOperation' => 'REFUND',
            'transaction' => ['amount' => $number],
            ...($reason === null || trim($reason) === '' ? [] : ['reason' => mb_substr(trim($reason), 0, 100)]),
        ]);

        return $this->answeredBy(reply: $reply);
    }

    /** The refund stands among the transactions of the order, by the number Kashier gave it. */
    public function read(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        $order = $this->payments->orderOf(account: $account, attempt: $attempt);

        if (is_string($order)) {
            return new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: $order);
        }

        $all = is_array($order->field('transactions')) ? $order->field('transactions') : [];
        $found = array_values(array_filter($all, static fn (mixed $one): bool => is_array($one) && ($one['transactionId'] ?? null) === $refundReference && str_contains(strtolower((string) ($one['operation'] ?? '')), 'refund')));

        if (count($found) !== 1) {
            return new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: 'no_such_refund');
        }

        $refund = ProviderReply::holding(fields: $found[0]);

        return new RefundAnswer(
            state: self::STATES[$refund->text('status')] ?? RefundState::UNKNOWN,
            reference: $refundReference,
            units: KashierMoney::unitsIn(said: $refund, path: 'amount'),
            currency: strtoupper($refund->text('currency')) ?: null,
            said: 'refund_' . strtolower($refund->text('status')),
        );
    }

    private function answeredBy(ProviderReply $reply): RefundAnswer
    {
        $code = $reply->text('response.transactionResponseCode');
        $status = $reply->text('status');

        $state = match (true) {
            in_array($code, self::IN_PROGRESS, true) => RefundState::WAITING,
            in_array($code, self::NOT_KNOWN, true) => RefundState::UNKNOWN,
            $reply->isGood() => self::STATES[$status] ?? RefundState::UNKNOWN,
            $reply->isTurnedDown() => RefundState::REFUSED,
            default => RefundState::UNKNOWN,
        };

        return new RefundAnswer(
            state: $state,
            reference: $reply->text('response.transactionId') ?: null,
            units: KashierMoney::unitsIn(said: $reply, path: 'response.amount'),
            currency: strtoupper($reply->text('response.currency')) ?: null,
            said: $code === '' ? $reply->said('refund') : 'code_' . $code,
        );
    }
}
