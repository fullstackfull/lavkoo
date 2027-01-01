<?php

namespace App\Services\Payments\Kashier;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Local\ProviderReply;

/**
 * What became of a payment, by the order Kashier keeps under our reference. Only a captured order is money; a code that was made, a request that was sent
 * and a customer who came back are none.
 */
final class ReadsAKashierPayment
{
    /** Where the number of the page is kept with the attempt. */
    public const KEPT_SESSION = 'kashier_session';

    private const ORDERS = [
        'INITIATED' => PaymentState::WAITING,
        'AUTHORIZED' => PaymentState::AUTHORISED,
        'CAPTURED' => PaymentState::COLLECTED,
        'FAILED' => PaymentState::FAILED,
        'REJECTED' => PaymentState::FAILED,
        'CANCELLED' => PaymentState::CANCELLED,
        'REVERSED' => PaymentState::CANCELLED,
        'EXPIRED' => PaymentState::EXPIRED,
    ];

    /** A page that says it was paid proves nothing while its order is not found, so those words are not here. */
    private const PAGES = [
        'CREATED' => PaymentState::WAITING,
        'OPENED' => PaymentState::WAITING,
        'PENDING' => PaymentState::WAITING,
        'ABANDONED' => PaymentState::CANCELLED,
        'VOIDED' => PaymentState::CANCELLED,
        'REVERSED' => PaymentState::CANCELLED,
        'EXPIRED' => PaymentState::EXPIRED,
        'FAILED' => PaymentState::FAILED,
        'REJECTED' => PaymentState::FAILED,
    ];

    public function __construct(private readonly KashierClient $kashier)
    {
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $answer = $this->byItsOrder(account: $account, attempt: $attempt);
        $flow = self::flowOf(attempt: $attempt);

        if ($flow === KashierFlow::WALLET && $answer->state === PaymentState::WAITING && $answer->reference !== null) {
            return $this->afterTheWalletWasAsked(account: $account, attempt: $attempt, before: $answer);
        }

        return $flow === KashierFlow::PAGE && !$answer->state->isMoneyTaken() && $answer->state !== PaymentState::AUTHORISED && $answer->state !== PaymentState::IN_REVIEW
            ? $this->byItsPage(account: $account, attempt: $attempt, order: $answer)
            : $answer;
    }

    /** @return ProviderReply|string the one order of this payment that says most of it, or why there is none */
    public function orderOf(AccountInUse $account, Attempt $attempt): ProviderReply|string
    {
        $reply = $this->kashier->orders(account: $account, search: $attempt->id);

        if (!$reply->isGood() || !is_array($reply->field('data'))) {
            return $reply->isGood() ? 'orders_not_listed' : $reply->said('orders');
        }

        // The search finds parts of a reference and ignores case; whose order it is, is decided here.
        $ours = array_values(array_filter($reply->field('data'), static fn (mixed $one): bool => is_array($one) && ($one['merchantOrderId'] ?? null) === $attempt->id));
        $paid = array_values(array_filter($ours, static fn (array $one): bool => in_array($one['status'] ?? null, ['CAPTURED', 'AUTHORIZED', 'PARTIALLY_REFUNDED'], true)));

        return match (true) {
            $ours === [] => 'no_such_order',
            count(array_unique(array_column($paid, 'orderId'))) > 1 => 'two_orders_were_paid',
            default => ProviderReply::holding(fields: $paid[0] ?? $ours[0]),
        };
    }

    /** As it was begun, and by what was chosen where the answer that says so was lost. */
    public static function flowOf(Attempt $attempt): KashierFlow
    {
        return KashierFlow::tryFrom((string) ($attempt->kept[KashierFlow::KEPT] ?? '')) ?? match ($attempt->route->way?->kind) {
            PaymentMethodKind::INSTAPAY => KashierFlow::INSTAPAY,
            PaymentMethodKind::PAY_CODE => KashierFlow::BASATA,
            PaymentMethodKind::MOBILE_WALLET => KashierFlow::WALLET,
            default => KashierFlow::PAGE,
        };
    }

    /** Its answer was lost and its order is there: the customer may hold the request on their phone, so it counts as shown. */
    private static function requestThatMayHaveArrived(Attempt $attempt): ?ShownToPay
    {
        return ($attempt->kept[KashierFlow::KEPT_OPERATION] ?? null) === AsksWithoutAPage::REQUEST ? new ShownToPay(as: ShownToPay::REQUEST_SENT) : null;
    }

    private function byItsOrder(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $order = $this->orderOf(account: $account, attempt: $attempt);

        if (is_string($order)) {
            return new ProviderAnswer(state: $order === 'two_orders_were_paid' ? PaymentState::IN_REVIEW : PaymentState::UNKNOWN, said: $order);
        }

        $state = self::ORDERS[$order->text('status')] ?? PaymentState::UNKNOWN;
        $isMoney = $state->isMoneyTaken() || $state === PaymentState::AUTHORISED;
        $captured = KashierMoney::unitsIn(said: $order, path: 'totalCapturedAmount');

        // Heard of for the first time after some of it went back: whether the order is let go of is not for a program to say.
        if ($isMoney && $attempt->state !== PaymentState::COLLECTED && (KashierMoney::unitsIn(said: $order, path: 'totalRefundedAmount') ?? 0) > 0) {
            return new ProviderAnswer(state: PaymentState::IN_REVIEW, reference: $order->text('orderId') ?: null, ourReference: $attempt->id, said: 'some_of_it_went_back_already');
        }

        return new ProviderAnswer(
            state: $state,
            // A page lets a customer try again and may open an order for each try, so a try that took nothing does not name the payment.
            reference: $isMoney || self::flowOf(attempt: $attempt) !== KashierFlow::PAGE ? $order->text('orderId') ?: null : null,
            units: $state->isMoneyTaken() && $captured !== null ? $captured : KashierMoney::unitsIn(said: $order, path: 'order.amount'),
            currency: strtoupper($order->text('order.currency')) ?: null,
            externalMerchant: $order->text('merchantId') ?: null,
            ourReference: $attempt->id,
            said: 'order_' . strtolower($order->text('status')),
            shown: $state === PaymentState::WAITING ? $attempt->shown ?? self::requestThatMayHaveArrived(attempt: $attempt) : null,
        );
    }

    /** A try that was declined is not the end of a page that takes another one, and a page nobody opened has no order at all. */
    private function byItsPage(AccountInUse $account, Attempt $attempt, ProviderAnswer $order): ProviderAnswer
    {
        $sessionId = (string) ($attempt->kept[self::KEPT_SESSION] ?? '');

        if ($sessionId === '') {
            // The address of the page is in the one answer that was lost, so nobody was sent to it and nobody can pay there.
            return $order->said === 'no_such_order' && $attempt->state === PaymentState::UNKNOWN
                ? new ProviderAnswer(state: PaymentState::FAILED, said: 'page_reached_nobody')
                : $order;
        }

        $page = $this->kashier->session(account: $account, sessionId: $sessionId);

        if (!$page->isGood() || $page->text('data.merchantOrderId') !== $attempt->id) {
            return new ProviderAnswer(state: PaymentState::UNKNOWN, said: $page->isGood() ? 'another_page' : $page->said('page'));
        }

        // An order whose outcome Kashier does not know yet is not ended by the page around it.
        $state = $order->state === PaymentState::WAITING ? PaymentState::WAITING : self::PAGES[$page->text('data.status')] ?? PaymentState::UNKNOWN;

        return new ProviderAnswer(state: $state, ourReference: $attempt->id, said: 'page_' . strtolower($page->text('data.status')), shown: $state === PaymentState::WAITING ? $attempt->shown : null);
    }

    /** What the wallet says moves the order at Kashier, and the order is what counts. Only a refusal is taken from here, where the order still waits. */
    private function afterTheWalletWasAsked(AccountInUse $account, Attempt $attempt, ProviderAnswer $before): ProviderAnswer
    {
        $wallet = $this->kashier->askTheWallet(account: $account, orderId: $before->reference);
        $said = $wallet->text('response.status') ?: $wallet->text('status');

        if (!in_array($said, ['SUCCESS', 'FAILURE'], true)) {
            return $before;
        }

        $after = $this->byItsOrder(account: $account, attempt: $attempt);

        return $said === 'FAILURE' && $after->state === PaymentState::WAITING && $wallet->status === 400
            ? new ProviderAnswer(state: PaymentState::FAILED, reference: $before->reference, ourReference: $attempt->id, said: 'wallet_declined')
            : $after;
    }
}
