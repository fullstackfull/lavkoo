<?php

namespace App\Services\MyFatoorah;

use App\Enums\MyFatoorah\AttemptStatus;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\MyFatoorahRefund;
use App\Services\Refund\CreditNotes;
use App\Services\Refund\MaySendBack;
use App\Services\Refund\MoneyGivenAnotherWay;
use App\Services\Refund\NotHandedOver;
use App\Services\Storefront\RefundPayout;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Refunds, full or partial, against a MyFatoorah payment.
 *
 * A MyFatoorah refund is a REQUEST, not a transfer: `POST /v3/refunds` answers with Status "Pending"
 * and their finance team executes it after review. So `requested`/`pending` and `executed` are kept
 * strictly apart here, and nothing in the store may tell a customer their money is back until the
 * status is `executed`. Conflating the two is how a customer is told they were refunded a week before
 * they were.
 *
 * Two things this class will not allow:
 *
 *  - refunding more than was actually paid, counting requests still under review. The total is summed
 *    under a row lock on the attempt, in the same transaction as the insert, so two operators clicking
 *    at once cannot each pass a check the other invalidates. How much is left is counted in the smallest
 *    coin the currency has and is never rounded upwards, because a ceiling that rounds up is not a
 *    ceiling: see {@see RefundMoney}, which also carries why the exact handling is its own class and not
 *    a wider {@see Money} (D2-10). While refunds follow the payments they are of, what the refund desk, the
 *    return of an edit or a cancellation has given back of this payment by any other way is not left
 *    either: {@see RefundPayout::leftToSendOf()} (D1-10);
 *  - refunding twice for the same decision. `external_identifier` is unique and is derived from the
 *    attempt plus a caller-supplied idempotency key, so a double-submitted form collides in the
 *    database instead of sending two refunds.
 *
 * **And a refund goes back out of the merchant account that took the payment (D2-15)**, which is
 * {@see AccountThatTookThePayment}'s answer and not this class's, the same one the payment was started and verified on: a payment with no
 * company account stamp is refunded through the one platform settings row exactly as before, and a payment stamped with an account this
 * platform can no longer authenticate as is REFUSED rather than refunded out of the platform's account.
 *
 * **What a company's account took is given back to the coin.** A dinar has three decimals, and while refunds are counted in two
 * ({@see RefundMoney::EXACT_MINOR_UNIT_SWITCH}, the owner's to turn on) the ceiling of a payment of 10.005 dinars would read 10.01. So a
 * refund of such a payment is refused until they are counted in the currency's own coin, instead of being sent a few fils wrong.
 *
 * Returning stock is deliberately NOT done here. Money going back and goods coming back are different
 * events with different evidence, and the store already has a returns workflow that owns the stock side.
 */
class RefundService
{
    public function __construct(
        private readonly MyFatoorahClient $client,
        private readonly AccountThatTookThePayment $accountThatTookIt,
        private readonly RefundPayout $payout,
        private readonly MoneyGivenAnotherWay $recorded,
    ) {
    }

    /** Whether {@see request()} would find this money given another way already, and what it would correct. Read without a lock: {@see reserve()} asks again. */
    public function judge(MyFatoorahPaymentAttempt $attempt, float|int|string $amount, string $idempotencyKey, ?NotHandedOver $said): MaySendBack
    {
        $paymentId = (string) $attempt->payment_request_id;

        return $attempt->statusEnum() !== AttemptStatus::Paid || MyFatoorahRefund::query()->where('external_identifier', $this->refundReference($attempt, $idempotencyKey))->exists()
            ? new MaySendBack(paymentId: $paymentId)
            : $this->recorded->judge(
                paymentId: $paymentId,
                orderIds: $this->recorded->ordersOf(paymentId: $paymentId),
                paid: $attempt->getRawOriginal('captured_amount') ?? $attempt->getRawOriginal('expected_amount'),
                amount: RefundMoney::asked(amount: $amount, currencyCode: $this->currencyOf($attempt))->toStorage(),
                said: $said,
            );
    }

    /**
     * Ask MyFatoorah for a refund.
     *
     * @param string|null $idempotencyKey a stable key for THIS decision (an approval id, a refund
     *                                    request id). Two calls with the same key refund once.
     *
     * @return array{ok: bool, refund?: MyFatoorahRefund, error?: string, code?: string}
     */
    public function request(
        MyFatoorahPaymentAttempt $attempt,
        float|int|string $amount,
        ?string $comment = null,
        ?int $requestedBy = null,
        ?int $refundRequestId = null,
        ?int $orderId = null,
        ?string $orderGroupId = null,
        ?string $idempotencyKey = null,
        ?NotHandedOver $said = null,
    ): array {
        if ($attempt->statusEnum() !== AttemptStatus::Paid) {
            return ['ok' => false, 'code' => 'not_paid', 'error' => 'Only a payment confirmed as paid can be refunded.'];
        }

        if (!is_string($attempt->payment_id) || $attempt->payment_id === '') {
            // `POST /v3/refunds` keys on PaymentId. Without one there is nothing to refund against.
            return ['ok' => false, 'code' => 'no_payment_id', 'error' => 'This payment has no MyFatoorah payment id to refund against.'];
        }

        // The currency the money went out in, which is also the currency it comes back in and therefore the one whose smallest coin this
        // refund is counted in. Resolved once, so the figure sent, the figure stored and the ceiling checked cannot disagree about scale.
        $currency = $this->currencyOf($attempt);
        $money = RefundMoney::asked(amount: $amount, currencyCode: $currency);

        if (!$money->isPositive()) {
            return ['ok' => false, 'code' => 'bad_amount', 'error' => 'A refund amount must be greater than zero.'];
        }

        // WHICH MERCHANT ACCOUNT the money goes back out of, resolved BEFORE the reservation (D2-15): a refund that cannot be sent
        // through the account that took the payment must not consume the headroom either, or an operator would be left with a refund
        // reserved against a payment and no way to send it. Every payment today carries no account stamp and is answered the one platform
        // settings row, exactly as before.
        $connection = $this->accountThatTookIt->connectionFor($attempt);

        if ($connection instanceof AccountRefused) {
            return ['ok' => false, 'code' => $connection->code(), 'error' => $connection->forAnOperator()];
        }

        if ($connection->isACompanyAccount() && !RefundMoney::countsEveryCoinOf($currency)) {
            return [
                'ok' => false,
                'code' => 'refund_not_exact',
                'error' => translate('switch_on_exact_gateway_refunds_before_refunding_a_currency_with_three_decimals'),
            ];
        }

        $reference = $this->refundReference($attempt, $idempotencyKey);

        // Reserve the refund and check the headroom in one transaction, under a lock on the attempt, so
        // the sum cannot change between the check and the insert.
        $reservation = $this->reserve($attempt, $money, $currency, $reference, $comment, $requestedBy, $refundRequestId, $orderId, $orderGroupId, $said);

        if (!$reservation['ok']) {
            return $reservation;
        }

        /** @var MyFatoorahRefund $refund */
        $refund = $reservation['refund'];

        if ($reservation['existing'] ?? false) {
            // Same decision, already sent. Report the refund we already have rather than sending again.
            return ['ok' => true, 'refund' => $refund];
        }

        $response = $this->client->post($connection, 'create_refund', [
            'PaymentId' => (string) $attempt->payment_id,
            'Amount' => $money->toFloat(),
            'ExternalIdentifier' => $reference,
            'Comment' => Str::limit((string) ($comment ?? ''), 200, ''),
            // The store absorbs MyFatoorah's service charge rather than deducting it from the customer's
            // refund: a customer owed 100 gets 100.
            'ServiceChargeOnCustomer' => false,
        ]);

        if (!$response->succeeded) {
            if ($response->isUnknown()) {
                /*
                 * We do not know whether MyFatoorah accepted it. The row stays `requested` — NOT failed —
                 * because marking it failed would let an operator send a second refund for the same money.
                 * `refreshStatus()` resolves it from MyFatoorah's side.
                 */
                $refund->forceFill([
                    'last_error_code' => $response->errorCode,
                    'last_error_message' => 'Could not confirm with MyFatoorah; left as requested so it is not sent twice.',
                ])->save();

                Log::error('myfatoorah.refund_unknown', ['reference' => $reference, 'attempt' => $attempt->external_identifier]);

                return ['ok' => false, 'code' => 'unknown', 'error' => 'MyFatoorah could not be reached. The refund is recorded as requested and must be checked before retrying.'];
            }

            // A definite refusal means nothing was created, so the reservation is released and the
            // headroom returns.
            $refund->forceFill([
                'status' => MyFatoorahRefund::STATUS_FAILED,
                'last_error_code' => $response->errorCode,
                'last_error_message' => $response->message,
            ])->save();

            return ['ok' => false, 'code' => $response->errorCode ?? 'refused', 'error' => $response->message];
        }

        // v3 answers with Data.Refund.{Id,Reference,Status,InvoiceId}; v2 MakeRefund answers with
        // Data.{RefundId,RefundReference,RefundInvoiceId} and no status. Both are read so the service
        // keeps working if the account is only permitted the v2 endpoint.
        $status = strtolower((string) ($response->get('Refund.Status') ?? 'pending'));

        $refund->forceFill([
            'myfatoorah_refund_id' => $this->firstString([$response->get('Refund.Id'), $response->get('RefundId')]),
            'myfatoorah_reference' => $this->firstString([$response->get('Refund.Reference'), $response->get('RefundReference')]),
            'myfatoorah_invoice_id' => $this->firstString([$response->get('Refund.InvoiceId'), $response->get('RefundInvoiceId')]),
            'status' => $this->mapStatus($status),
            'requested_at' => now(),
            'last_error_code' => null,
            'last_error_message' => null,
        ])->save();

        if ($refund->status === MyFatoorahRefund::STATUS_EXECUTED) {
            app(CreditNotes::class)->afterMoneyWasGivenBack($refund->order_id);
        }

        return ['ok' => true, 'refund' => $refund->refresh()];
    }

    /**
     * Write the refund row and confirm there is money left to refund, atomically.
     *
     * @return array{ok: bool, refund?: MyFatoorahRefund, existing?: bool, code?: string, error?: string}
     */
    private function reserve(
        MyFatoorahPaymentAttempt $attempt,
        RefundMoney $amount,
        string $currency,
        string $reference,
        ?string $comment,
        ?int $requestedBy,
        ?int $refundRequestId,
        ?int $orderId,
        ?string $orderGroupId,
        ?NotHandedOver $said,
    ): array {
        $paidFor = $this->recorded->ordersOf(paymentId: (string) $attempt->payment_request_id);

        return DB::transaction(function () use ($paidFor, $said, $attempt, $amount, $currency, $reference, $comment, $requestedBy, $refundRequestId, $orderId, $orderGroupId): array {
            /** @var MyFatoorahPaymentAttempt|null $locked */
            $locked = MyFatoorahPaymentAttempt::query()->whereKey($attempt->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                return ['ok' => false, 'code' => 'gone', 'error' => 'The payment attempt no longer exists.'];
            }

            // Before anything is read: it holds the orders, as whoever gives their money back another way does.
            $judged = $this->recorded->judge(
                paymentId: (string) $locked->payment_request_id,
                orderIds: $paidFor,
                paid: $locked->getRawOriginal('captured_amount') ?? $locked->getRawOriginal('expected_amount'),
                amount: $amount->toStorage(),
                said: $said,
            );
            $leftOfThePayment = $this->payout->leftToSendOf(paymentId: (string) $locked->payment_request_id, currency: $currency);

            $existing = MyFatoorahRefund::query()->where('external_identifier', $reference)->first();

            if ($existing !== null) {
                return ['ok' => true, 'refund' => $existing, 'existing' => true];
            }

            if ($judged->refusal !== null) {
                return ['ok' => false, 'code' => 'given_another_way', 'error' => MoneyGivenAnotherWay::inWords(refusal: $judged->refusal)];
            }

            /*
             * What the customer actually paid — the verified figure, not the one we asked for, and read PAST the model's cast.
             *
             * The cast on these columns is `decimal:2`, so a captured 10.005 would be handed over as 10.01 and the ceiling would sit five
             * fils above what was ever paid — the over-refund, reintroduced by the model after the service had been fixed. The raw column
             * value is the money. Reading it this way changes nothing for a two-place amount, which is every amount this gateway has taken,
             * and it leaves the cast — and with it the payment verification that reads `expected_amount` through it — exactly as it is.
             */
            $paid = $locked->getRawOriginal('captured_amount') ?? $locked->getRawOriginal('expected_amount');
            $alreadyAsked = MyFatoorahRefund::query()
                ->where('payment_attempt_id', $locked->getKey())
                ->whereIn('status', MyFatoorahRefund::COUNTS_AGAINST_PAID)
                ->sum('amount');

            // Exact, at the smallest coin this currency has and never rounded up: an epsilon fudge here, or a round() that lifts the
            // ceiling by half a coin, would let a refund exceed the paid amount, and repeated partial refunds would accumulate that drift.
            $headroom = RefundMoney::headroom(paid: $paid, alreadyAsked: $alreadyAsked, currencyCode: $currency);

            if ($leftOfThePayment !== null) {
                $headroom = $headroom->orLess(RefundMoney::headroom(paid: $leftOfThePayment->plus($judged->setFree())->toScale(20), alreadyAsked: null, currencyCode: $currency));
            }

            if ($amount->exceeds($headroom)) {
                return [
                    'ok' => false,
                    'code' => 'exceeds_paid',
                    'error' => 'Only ' . $headroom->forHumans() . ' ' . $locked->captured_currency . ' is left to refund on this payment.',
                ];
            }

            $row = [
                'payment_attempt_id' => $locked->getKey(),
                'refund_request_id' => $refundRequestId,
                'order_id' => $orderId,
                'external_identifier' => $reference,
                'amount' => $amount->toStorage(),
                'currency' => $currency,
                'status' => MyFatoorahRefund::STATUS_REQUESTED,
                'requested_by' => $requestedBy,
                'comment' => $comment !== null ? Str::limit($comment, 200, '') : null,
            ];

            // The checkout group, when the caller worked one out (decision 7A). The column is added by a migration of this programme's
            // own, so an installation part-way through an upgrade may not have it yet -- and the schema is asked only when there IS a
            // group to record, which is the multi-vendor case and not the common one.
            if ($orderGroupId !== null && Schema::hasColumn('myfatoorah_refunds', 'order_group_id')) {
                $row['order_group_id'] = $orderGroupId;
            }

            try {
                $refund = MyFatoorahRefund::create($row);
                $this->recorded->correct(judged: $judged);
            } catch (QueryException $e) {
                if (!$this->isDuplicate($e)) {
                    throw $e;
                }

                $refund = MyFatoorahRefund::query()->where('external_identifier', $reference)->first();

                return $refund !== null
                    ? ['ok' => true, 'refund' => $refund, 'existing' => true]
                    : ['ok' => false, 'code' => 'conflict', 'error' => 'A refund for this decision is already being created.'];
            }

            return ['ok' => true, 'refund' => $refund, 'existing' => false];
        });
    }

    /**
     * Re-read a refund's real state from MyFatoorah.
     *
     * Called when a REFUND_STATUS_CHANGED webhook arrives (whose contents we cannot authenticate, so it
     * is only a prompt) and by the reconciliation sweep.
     */
    public function refreshStatus(MyFatoorahRefund $refund): string
    {
        $attempt = $refund->attempt;

        if ($attempt === null) {
            return 'The payment for this refund no longer exists.';
        }

        // Nothing documented in the pages this integration was built from gives a refund-details path,
        // so the refund is re-read through the payment it belongs to: a fully refunded payment reports a
        // remaining value, which is enough to tell "executed" from "still pending".
        //
        // Through the account that TOOK the payment (D2-15), for the same reason the send is: a merchant's invoice is not readable with
        // another merchant's key, so reading it with the platform's would answer "no such payment" about a payment that exists.
        $connection = $this->accountThatTookIt->connectionFor($attempt);

        if ($connection instanceof AccountRefused) {
            return $connection->sentence();
        }

        $response = $this->client->get($connection, 'payment_details', ['paymentId' => (string) $attempt->payment_id]);

        if (!$response->succeeded) {
            return 'Could not reach MyFatoorah to check this refund.';
        }

        // Left as a provider-confirmed read rather than inferred: without a documented refund-status
        // endpoint, promoting a refund to `executed` from indirect evidence could tell a customer their
        // money is back when it is not. An operator confirms it from the MyFatoorah portal instead.
        $refund->forceFill([
            'status' => $refund->status === MyFatoorahRefund::STATUS_REQUESTED
                ? MyFatoorahRefund::STATUS_PENDING
                : $refund->status,
        ])->save();

        return 'Refund is still awaiting execution by MyFatoorah.';
    }

    /** Mark a refund executed. Only an operator confirming against the MyFatoorah portal may do this. */
    public function markExecuted(MyFatoorahRefund $refund, ?int $approvedBy = null): void
    {
        $refund->forceFill([
            'status' => MyFatoorahRefund::STATUS_EXECUTED,
            'approved_by' => $approvedBy,
            'executed_at' => now(),
        ])->save();

        app(CreditNotes::class)->afterMoneyWasGivenBack($refund->order_id);
    }

    /**
     * The currency a refund of this payment is in: what the gateway CAPTURED, falling back to what the attempt asked for.
     *
     * The same answer the stored row has always been given, lifted out so that the scale the amount is counted at and the currency the row
     * names are one decision rather than two that could drift apart.
     */
    private function currencyOf(MyFatoorahPaymentAttempt $attempt): string
    {
        return (string) ($attempt->captured_currency ?? $attempt->expected_currency);
    }

    /**
     * Our reference for one refund decision.
     *
     * With an idempotency key, the reference is a function of it, so the same decision always produces
     * the same reference and the unique index catches a repeat. Without one, a random suffix is used:
     * an ad-hoc refund has no natural key, and silently merging two deliberate partial refunds of the
     * same amount would be worse than sending both.
     */
    private function refundReference(MyFatoorahPaymentAttempt $attempt, ?string $idempotencyKey): string
    {
        $basis = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? trim($idempotencyKey)
            : Str::random(16);

        return 'rf-' . substr(hash('sha256', $attempt->external_identifier . '|' . $basis), 0, 40);
    }

    private function mapStatus(string $providerStatus): string
    {
        return match ($providerStatus) {
            'executed', 'completed', 'refunded', 'success' => MyFatoorahRefund::STATUS_EXECUTED,
            'rejected', 'declined', 'canceled', 'cancelled' => MyFatoorahRefund::STATUS_REJECTED,
            default => MyFatoorahRefund::STATUS_PENDING,
        };
    }

    private function firstString(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if ($candidate !== null && $candidate !== '' && !is_array($candidate)) {
                return Str::limit((string) $candidate, 64, '');
            }
        }

        return null;
    }

    private function isDuplicate(QueryException $e): bool
    {
        $code = (string) ($e->errorInfo[1] ?? '');
        $message = strtolower($e->getMessage());

        return $code === '1062' || str_contains($message, 'unique') || str_contains($message, 'duplicate');
    }
}
